<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Many step forms post a hidden field named "action". In the DOM that field shadows form.action,
 * so scripts must read the attribute instead (bug: "Wala na ang item na ito" / 404 on document request steps).
 */
class FormActionShadowTest extends TestCase
{
    public function test_scripts_never_read_form_action_property(): void
    {
        foreach (glob(__DIR__.'/../../resources/js/*.js') as $file) {
            $this->assertDoesNotMatchRegularExpression('/\bform\.action\b(?!\s*=)/', (string) file_get_contents($file), basename($file).' reads form.action');
        }
    }
}
