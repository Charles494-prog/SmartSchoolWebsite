<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EveryWordExistsTest extends TestCase
{
    private const ONLY_IN_FILIPINO = ['nav.labels'];

    public static function languages(): array
    {
        return ['English' => ['en'], 'Filipino' => ['fil']];
    }

    #[DataProvider('languages')]
    public function test_every_word_a_screen_asks_for_exists(string $language): void
    {
        $groups = array_map(fn ($file) => $file->getFilenameWithoutExtension(), File::files(lang_path('en')));
        $missing = [];
        $checked = 0;

        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
            preg_match_all('/(?:__|trans_choice|trans|@lang)\(\s*[\'"]([a-z_]+)\.([A-Za-z0-9_.-]*[A-Za-z0-9_-])[\'"]\s*[,)]/', $file->getContents(), $found, PREG_SET_ORDER);
            foreach ($found as [, $group, $key]) {
                if (! in_array($group, $groups, true)) {
                    continue;
                }
                if ($language === 'en' && in_array("$group.$key", self::ONLY_IN_FILIPINO, true)) {
                    continue;
                }
                $checked++;
                if (! app('translator')->has("$group.$key", $language, false)) {
                    $missing["$group.$key"] = $file->getRelativePathname();
                }
            }
        }

        $this->assertGreaterThan(500, $checked);
        $this->assertSame([], $missing);
    }
}
