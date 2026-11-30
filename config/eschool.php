<?php

// Product name lives here only. E-Skwela is the brand; E-School is the English gloss.
return [
    'name' => env('ESCHOOL_NAME', 'E-Skwela'),
    'gloss' => env('ESCHOOL_GLOSS', 'E-School'),
    'full_name' => env('ESCHOOL_NAME', 'E-Skwela').' · '.env('ESCHOOL_GLOSS', 'E-School'),
];
