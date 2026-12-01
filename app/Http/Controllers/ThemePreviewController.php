<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Dev-only page to choose the app's type direction. Shows real components in three heading fonts
 * (self-hosted in public/fonts, no CDN because of the CSP). Not reachable outside APP_ENV=local.
 */
class ThemePreviewController extends Controller
{
    public const DIRECTIONS = [
        'a' => ['name' => 'Figtree', 'heading' => 'Figtree', 'note' => 'Friendly and round. Calm, modern, very readable at small sizes.'],
        'b' => ['name' => 'Plus Jakarta Sans', 'heading' => 'Plus Jakarta Sans', 'note' => 'Crisp and professional. Slightly wider, confident headings.'],
        'c' => ['name' => 'Bricolage Grotesque', 'heading' => 'Bricolage Grotesque', 'note' => 'Characterful headings with personality; body stays plain.'],
        'd' => ['name' => 'Bitter (chosen)', 'heading' => 'Bitter', 'note' => 'Current app pick: sturdy slab headings over an Atkinson Hyperlegible body.'],
    ];

    public function show(): View
    {
        abort_unless(app()->environment('local'), 404);

        return view('dev.theme-preview', ['directions' => self::DIRECTIONS]);
    }
}
