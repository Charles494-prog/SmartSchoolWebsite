<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Global confirm dialog + centered feedback, Taglish glossary and lang parity, dev theme preview. */
class FeedbackI18nTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_renders_the_dialog_and_centered_flash(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin'])->fresh());
        $r = $this->withSession(['ok' => 'Section saved.'])->get('/settings')->assertOk();
        $html = $r->getContent();
        $this->assertStringContainsString('id="app-dialog"', $html);
        $this->assertStringContainsString('role="alertdialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertMatchesRegularExpression('/aria-live="polite"[^>]*role="status"/', $html);
        $this->assertStringContainsString('data-ok="Section saved."', $html);
        $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit|input)="/', $html);
    }

    public function test_status_and_success_flash_keys_use_the_same_message(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin'])->fresh());
        $this->withSession(['success' => 'Approved and locked.'])->get('/settings')->assertSee('data-ok="Approved and locked."', false);
        $this->withSession(['status' => 'Language saved.'])->get('/settings')->assertSee('data-ok="Language saved."', false);
    }

    public function test_dialog_strings_are_localized(): void
    {
        app()->setLocale('fil');
        $this->assertSame('Kanselahin', __('ui.cancel'));
        $this->assertSame('Cancel', trans('ui.cancel', [], 'en'));
    }

    public function test_no_native_confirm_alert_or_prompt_left(): void
    {
        $files = Finder::create()->files()->in([resource_path('views'), resource_path('js')])->name(['*.blade.php', '*.js']);
        foreach ($files as $f) {
            $src = $f->getContents();
            $this->assertDoesNotMatchRegularExpression('/(?<![\w.$])(window\.)?(confirm|alert|prompt)\(/', $src, 'native dialog in '.$f->getRelativePathname());
        }
    }

    public function test_every_english_key_exists_in_filipino(): void
    {
        foreach (glob(lang_path('en').'/*.php') as $file) {
            $name = basename($file);
            $this->assertFileExists(lang_path('fil/'.$name), "lang/fil/$name is missing");
            // An empty array in English (e.g. nav labels keyed by English text) needs no Filipino keys.
            $en = array_keys(array_filter(Arr::dot(require $file), fn ($v) => $v !== []));
            $fil = array_keys(Arr::dot(require lang_path('fil/'.$name)));
            $missing = array_diff($en, $fil);
            $this->assertSame([], array_values($missing), "lang/fil/$name is missing keys");
        }
    }

    public function test_filipino_follows_the_glossary(): void
    {
        $g = json_decode(file_get_contents(base_path('docs/i18n-glossary.json')), true);
        $this->assertNotEmpty($g['keep_english']);
        foreach (glob(lang_path('fil').'/*.php') as $file) {
            foreach (Arr::dot(require $file) as $key => $text) {
                if (! is_string($text)) {
                    continue;
                }
                foreach ($g['forbidden'] as $bad => $use) {
                    $this->assertDoesNotMatchRegularExpression('/\b'.preg_quote($bad, '/').'\b/iu', $text, basename($file).": $key uses \"$bad\"; use \"$use\"");
                }
                // English verbs take hyphenated affixes: i-save, mag-upload (never "isave").
                $this->assertDoesNotMatchRegularExpression('/\b(i|mag|na|ma)(save|upload|download|export|import|reset|check|delete|login)\b/iu', $text, basename($file).": $key needs a hyphen");
            }
        }
    }

    public function test_theme_preview_is_dev_only(): void
    {
        $this->get('/dev/theme-preview')->assertNotFound();

        $this->app['env'] = 'local';
        $r = $this->get('/dev/theme-preview')->assertOk();
        foreach (['Figtree', 'Plus Jakarta Sans', 'Bricolage Grotesque', 'Atkinson Hyperlegible'] as $font) {
            $r->assertSee($font);
        }
        $r->assertDontSee('fonts.googleapis.com');
        $r->assertSee('/fonts/figtree-600-latin.woff2', false);
    }
}
