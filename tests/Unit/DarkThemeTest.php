<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DarkThemeTest extends TestCase
{
    private function css(): string
    {
        return file_get_contents(__DIR__.'/../../resources/css/app.css');
    }

    public function test_dark_palette_is_near_black_and_monochrome(): void
    {
        preg_match('/\n\.dark \{\s*color-scheme: dark;(.*?)\n\}/s', $this->css(), $m);
        $this->assertNotEmpty($m, 'dark palette block missing');
        $block = $m[1];

        $this->assertStringContainsString('--color-slate-950: #0a0a0a', $block);
        $this->assertStringContainsString('--dark-bg: #0a0a0a', $block);
        $this->assertStringContainsString('--dark-text: #e5e5e5', $block);
        $this->assertStringContainsString('--dark-muted: #a3a3a3', $block);
        $this->assertStringContainsString('--color-brand-600: #ededed', $block);
        $this->assertDoesNotMatchRegularExpression('/#(6fb3a3|8cc7b8|a3d3c6|2f6f62)/i', $block);
        $this->assertStringContainsString('--radius-2xl: 6px', $block);
    }

    public function test_dark_primary_button_is_light_with_dark_text_and_flat(): void
    {
        $css = $this->css();
        $tail = substr($css, strpos($css, 'Vercel-style flat theme'));
        $this->assertMatchesRegularExpression('/\.dark :is\(\.btn-primary[^{]*\{ background-color: var\(--dark-accent\); color: var\(--dark-on-accent\)/', $tail);
        $this->assertStringContainsString('--tw-shadow: 0 0 #0000 !important', $tail);
        $this->assertDoesNotMatchRegularExpression('/rgb\(111 179 163/', $tail);
    }

    public function test_dark_audit_fixes_are_present(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');
        $this->assertStringContainsString('.dark :is(.dark\:bg-white) { background-color: var(--dark-accent); color: var(--dark-on-accent); }', $css);
        $this->assertStringContainsString('.dark .btn:not(.btn-primary):not(.btn-danger) {', $css);
        $this->assertStringContainsString('.dark .btn-danger { background-color: #b4473f;', $css);
        $this->assertStringContainsString('.dark [role=switch].bg-slate-300', $css);
        $this->assertStringContainsString('a[data-nav-key][aria-current=page]', $css);
    }
}
