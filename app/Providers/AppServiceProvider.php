<?php

namespace App\Providers;

use App\Contracts\ProcessStarter;
use App\Models\Setting;
use App\Services\Push\DisabledPush;
use App\Services\Push\PushProvider;
use App\Services\Push\RelayPush;
use App\Services\SystemProcessStarter;
use App\Support\ChatDelivery;
use App\Support\EnvCheck;
use App\Support\SchoolMail;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PushProvider::class, function () {
            if (Setting::get('push_provider') !== 'relay') {
                return new DisabledPush;
            }
            try {
                $key = Setting::get('push_relay_key') ? Crypt::decryptString((string) Setting::get('push_relay_key')) : '';
            } catch (\Throwable) {
                $key = '';
            }

            return new RelayPush((string) Setting::get('push_relay_url'), $key);
        });
        $this->app->bind(ProcessStarter::class, SystemProcessStarter::class);
    }

    public function boot(): void
    {
        ChatDelivery::configure();
        Blade::directive('idem', fn () => '<input type="hidden" name="_idem" value="<?php echo (string) \Illuminate\Support\Str::uuid(); ?>">');
        // Stamp each web sign-in so "Sign out all devices" can end sessions on any session driver.
        Event::listen(Login::class, function (Login $e) {
            if (request()->hasSession()) {
                request()->session()->put('auth_at', now()->getTimestamp());
            }
        });
        // Checked when serving web requests (console commands such as package:discover
        // must still work before .env exists, e.g. during install or CI).
        if (! $this->app->runningInConsole()) {
            EnvCheck::assert();
        }

        // Spot N+1 queries while developing: log them instead of breaking the page.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::handleLazyLoadingViolationUsing(function ($model, string $relation) {
            if (env('STRICT_N_PLUS_ONE')) {
                file_put_contents(storage_path('logs/n1.txt'), $model::class.'::'.$relation.' @ '.request()->path()."\n", FILE_APPEND);
            }
            logger()->warning('N+1 lazy load', ['model' => $model::class, 'relation' => $relation]);
        });

        // Outgoing email uses the SMTP settings saved in School settings (Online mode only).
        SchoolMail::apply();

        // Queue workers live for hours: reload settings before each job so changes made in the app apply.
        Queue::looping(function () {
            Setting::flush();
            SchoolMail::apply();
        });

        // Every signed-in change (POST/PUT/PATCH/DELETE) shares one generous per-user budget.
        RateLimiter::for('writes', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
    }
}
