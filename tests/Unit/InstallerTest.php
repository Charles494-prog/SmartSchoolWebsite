<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class InstallerTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    public function test_linux_installer_adds_desktop_and_menu_icon(): void
    {
        $sh = $this->file('install.sh');
        $this->assertStringContainsString('.local/share/applications', $sh);
        $this->assertStringContainsString('smartschool.desktop', $sh);
        $this->assertStringContainsString('metadata::trusted true', $sh);
        $this->assertStringContainsString('smartschool-open.sh', $sh);
        $this->assertStringContainsString('xdg-open', $sh);
    }

    public function test_windows_shortcuts_and_icons_exist(): void
    {
        $this->assertStringContainsString('WScript.Shell', $this->file('installer/windows/SmartSchool.ps1'));
        $nsi = $this->file('installer/windows/SmartSchool.nsi');
        $this->assertStringContainsString('$DESKTOP\SmartSchool.lnk', $nsi);
        $this->assertStringContainsString('Delete "$DESKTOP\SmartSchool.lnk"', $nsi);
        $this->assertSame("\x00\x00\x01\x00", substr($this->file('public/favicon.ico'), 0, 4), 'favicon.ico must be a real icon');
        $this->assertSame("\x89PNG", substr($this->file('public/images/smartschool-icon.png'), 0, 4));
    }

    public function test_start_script_made_by_the_installer_is_not_part_of_the_download(): void
    {
        $this->assertStringContainsString("/smartschool-start.sh\n", $this->file('.gitignore'));
    }

    public function test_windows_update_goes_through_the_safe_update_command(): void
    {
        $ps = $this->file('installer/windows/SmartSchool.ps1');
        $this->assertStringContainsString("Artisan @('eschool:update') 'update'", $ps);
        $this->assertStringContainsString('$result = Update-School', $ps);
        $this->assertStringNotContainsString("'migrate'", $ps);
        $nsi = $this->file('installer/windows/SmartSchool.nsi');
        $this->assertLessThan(strpos($nsi, 'File /r "build\app"'), strpos($nsi, 'Call KeepOldVersion'));
        foreach (glob(dirname(__DIR__, 2).'/database/*', GLOB_ONLYDIR) as $folder) {
            $this->assertStringContainsString('"database\\'.basename($folder).'"', $nsi);
        }
    }

    public function test_old_installer_scripts_do_not_trip_over_cached_settings(): void
    {
        $composer = json_decode($this->file('composer.json'), true);
        $this->assertStringContainsString('bootstrap/cache/*.php', $composer['scripts']['pre-install-cmd'][0]);
    }
}
