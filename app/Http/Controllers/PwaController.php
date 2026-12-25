<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;

class PwaController extends Controller
{
    public function manifest(Request $request)
    {
        $name = $request->query('name') === 'app' ? 'E-Skwela' : (Setting::get('school_name') ?: 'E-Skwela');
        $logo = Setting::logoUrl();
        $icons = [
            ['src' => asset('images/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('images/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('images/icon-maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => asset('images/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ];
        if ($logo) {
            array_unshift($icons, ['src' => $logo, 'sizes' => 'any', 'purpose' => 'any']);
        }

        return response()->json([
            'name' => $name,
            'short_name' => $this->shortName($name),
            'id' => '/',
            'start_url' => '/?source=homescreen',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#F7F7F5',
            'theme_color' => '#F7F7F5',
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    public function offline(Request $request)
    {
        if (in_array($request->query('lang'), ['en', 'fil'], true)) {
            app()->setLocale($request->query('lang'));
        }

        return response()->view('pwa.offline')->header('Cache-Control', 'no-cache');
    }

    private function shortName(string $name): string
    {
        if (mb_strlen($name) <= 12) {
            return $name;
        }
        $short = '';
        foreach (preg_split('/\s+/u', trim($name)) as $word) {
            $next = $short === '' ? $word : $short.' '.$word;
            if (mb_strlen($next) > 12) {
                break;
            }
            $short = $next;
        }

        return $short !== '' ? $short : mb_substr($name, 0, 12);
    }
}
