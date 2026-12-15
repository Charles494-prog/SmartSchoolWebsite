<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Services\MobileConnect;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Email + password + device name → a bearer token. Same lockout as the web sign-in. */
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255', 'device_name' => 'required|string|max:100']);
        $key = 'api|'.Str::lower($data['email']).'|'.$request->ip();
        $ipKey = 'login-ip|'.$request->ip();
        foreach ([$key => 5, $ipKey => 30] as $k => $max) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($k).' seconds.']);
            }
        }
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($ipKey, 600);
            throw ValidationException::withMessages(['email' => __('mobile.wrong_login')]);
        }
        RateLimiter::clear($key);
        if (! $user->is_active) {
            abort(403, __('mobile.deactivated'));
        }
        if ($user->must_change_password || TwoStep::requiredFor($user)) {
            abort(403, __('mobile.finish_on_web'));
        }
        $tokens = MobileConnect::issue($user, $data['device_name']);
        $user->updateQuietly(['last_login_at' => now()]);
        AuditLog::record('login', $user, [], ['device' => mb_substr(strip_tags($data['device_name']), 0, 100)], 'Signed in on the mobile app');

        return response()->json($tokens + ['user' => new UserResource($user)], 201);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        $device = MobileConnect::deviceForToken($token);
        $device ? MobileConnect::revoke($device, 'logout') : $token?->delete();
        Log::info('api.logout', ['user_id' => $request->user()->id]);

        return response()->noContent();
    }

    /** The signed-in user and the students they may see (themselves, or a parent's children). */
    public function me(Request $request)
    {
        $u = $request->user();
        $students = match ($u->role) {
            'student' => Student::where('user_id', $u->id)->get(),
            'parent' => $u->children()->get(),
            default => collect(),
        };

        return response()->json(['user' => new UserResource($u), 'students' => StudentResource::collection($students)]);
    }
}
