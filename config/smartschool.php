<?php

return [
    // Set by the installer (install.sh / Windows launcher). The Superadmin can change it later in settings.
    'mode' => env('SMARTSCHOOL_MODE', 'hosted'),

    // Dev mode: a toolbar to switch LAN/Online and sign in as demo accounts. For testing only.
    'dev' => (bool) env('SMARTSCHOOL_DEV', false),
    'dev_password_hash' => env('SMARTSCHOOL_DEV_PASSWORD_HASH', ''),

    // Sandbox / demo copy: shows a banner and allows `php artisan school:sandbox-reset`. Never set on a live school.
    'sandbox' => (bool) env('SMARTSCHOOL_SANDBOX', false),

    // Interface languages people can pick in their account menu (files in lang/<code>).
    'locales' => ['en' => 'English', 'fil' => 'Filipino'],
];
