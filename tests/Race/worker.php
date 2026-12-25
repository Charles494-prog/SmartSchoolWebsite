<?php

use App\Models\OnlineCheckout;
use App\Services\Payments\CheckoutSettlement;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
[, $userId, $path, $json, $startAt] = $argv;
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
PreventRequestForgery::except(['*']);
Http::preventStrayRequests();
Http::fake(['api.paymongo.com/*' => function () {
    usleep(150000);
    $id = 'cs_'.bin2hex(random_bytes(6));

    return Http::response(['data' => ['id' => $id, 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/'.$id]]]);
}]);
$request = Request::create($path, 'POST', json_decode($json, true), [], [], ['HTTP_ACCEPT' => 'text/html', 'HTTP_REFERER' => 'http://localhost/dashboard']);
$app->instance('request', $request);
Auth::onceUsingId((int) $userId);
while (microtime(true) < (float) $startAt) {
    usleep(200);
}
if (str_starts_with($path, 'settle:')) {
    [, $id, $reference] = explode(':', $path);
    try {
        echo json_encode(['status' => 200, 'ok' => CheckoutSettlement::settle(OnlineCheckout::findOrFail((int) $id), $reference)]).PHP_EOL;
    } catch (Throwable $e) {
        echo json_encode(['status' => 500, 'why' => mb_substr($e->getMessage(), 0, 120)]).PHP_EOL;
    }
    exit;
}
$response = $kernel->handle($request);
$session = $request->hasSession() ? $request->session() : null;
$errors = $session?->get('errors');
$firstError = is_array($errors) ? collect($errors['default']['messages'] ?? $errors)->flatten()->first() : $errors?->first();
echo json_encode([
    'status' => $response->getStatusCode(),
    'to' => $response->headers->get('Location'),
    'ok' => $session?->get('ok'),
    'error' => $session?->get('error') ?? $firstError,
    'why' => $response->getStatusCode() >= 500 ? mb_substr($response->exception?->getMessage() ?? '', 0, 120) : null,
]).PHP_EOL;
