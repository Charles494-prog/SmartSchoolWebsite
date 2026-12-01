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
}
