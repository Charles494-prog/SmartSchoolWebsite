<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class InstallerUpdateTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/installer-test-'.uniqid();
        mkdir($this->dir.'/bin', 0755, true);
        mkdir($this->dir.'/home', 0755, true);
        touch($this->dir.'/calls');
        $this->stub('php', 'case "$1" in
-r) exec '.escapeshellarg(PHP_BINARY).' "$@" ;;
-m) printf "%s\n" sqlite3 mbstring xml gd zip intl curl pdo_mysql ;;
artisan) echo "$2" >> "$CALLS"
  if [ -n "${FAIL_ONCE:-}" ] && [ ! -e "$CALLS.failed" ]; then case "$2 ${3:-}" in "$FAIL_ONCE"*) touch "$CALLS.failed"; exit 1 ;; esac; fi
  if [ "$2" = eschool:update ]; then
    state=storage/app/private/backups/update-state.json
    case "${3:-}" in
      --restore) [ ! -e opened-by-hand ] || exit 3
        if [ -f "$state" ]; then echo records > database/database.sqlite; rm -f "$state"; fi
        if grep -qx updated-records database/database.sqlite && ! grep -qx 2.php "${4#--known=}"; then exit 3; fi ;;
      --finish) rm -f "$state" ;;
      *) [ -z "${FAIL_UPDATE:-}" ] || exit 1; echo updated-records > database/database.sqlite; echo {} > "$state" ;;
    esac
  fi ;;
esac');
        $this->stub('composer', 'mkdir -p vendor; cp version vendor/autoload.php');
        $this->stub('npm', 'if [ "$1" = run ]; then [ -z "${FAIL_BUILD:-}" ] || { echo "build broke"; exit 1; }; mkdir -p public/build; cp version public/build/manifest.json; fi');
        foreach (['sudo', 'pkill', 'sleep', 'nohup', 'xdg-open', 'xdg-user-dir', 'gio', 'ufw', 'crontab', 'update-desktop-database', 'node', 'unzip'] as $name) {
            $this->stub($name, 'exit 0');
        }

        $this->sh('git init -q -b main origin && cd origin && git config user.name t && git config user.email t@t.test
            mkdir -p app/Console/Commands bootstrap/cache database/migrations public/images storage/logs storage/framework/views storage/app/private/backups
            touch artisan app/Console/Commands/UpdateSchool.php bootstrap/cache/.gitignore database/migrations/1.php storage/logs/.gitignore public/images/smartschool-icon.png
            printf "%s\n" .env /vendor /public/build "/storage/app/*" "/bootstrap/cache/*.php" "*.sqlite" > .gitignore
            echo developer > smartschool-start.sh; echo old > version; echo old > page.txt; echo SMARTSCHOOL_MODE=lan > .env.example
            git add -A -f . && git commit -qm old');
        $this->sh('git clone -q origin school && cd school && mkdir -p vendor public/build storage/app/private/backups storage/framework/views
            cp .env.example .env; echo DB_CONNECTION=sqlite >> .env; echo records > database/database.sqlite
            cp version vendor/autoload.php; cp version public/build/manifest.json; echo stale > bootstrap/cache/config.php
            printf "#!/bin/sh\necho school-own-start\n" > smartschool-start.sh; chmod +x smartschool-start.sh');
        $this->sh('cd origin && git rm -q smartschool-start.sh && echo new > version && echo new > page.txt && touch database/migrations/2.php && git add -A && git commit -qm new');
    }

    protected function tearDown(): void
    {
        $this->sh('rm -rf '.escapeshellarg($this->dir), '/');
    }

    private function stub(string $name, string $body): void
    {
        file_put_contents($this->dir.'/bin/'.$name, "#!/usr/bin/env bash\n".$body."\n");
        chmod($this->dir.'/bin/'.$name, 0755);
    }

    private function sh(string $script, ?string $cwd = null): void
    {
        (new Process(['bash', '-ec', $script], $cwd ?? $this->dir))->mustRun();
    }

    private function update(array $env = []): Process
    {
        $p = new Process(['bash', '-c', 'cat "$0" | bash', dirname(__DIR__, 2).'/install.sh'], $this->dir, $env + [
            'PATH' => $this->dir.'/bin:/usr/bin:/bin', 'HOME' => $this->dir.'/home', 'SMARTSCHOOL_DIR' => $this->dir.'/school', 'CALLS' => $this->dir.'/calls',
        ], null, 60);
        $p->run();

        return $p;
    }

    private function school(string $file): string
    {
        return trim((string) @file_get_contents($this->dir.'/school/'.$file));
    }

    private function assertVersion(string $version): void
    {
        foreach (['version', 'page.txt', 'vendor/autoload.php', 'public/build/manifest.json'] as $file) {
            $this->assertSame($version, $this->school($file), $file);
        }
        $this->assertSame($version === 'new' ? 'updated-records' : 'records', $this->school('database/database.sqlite'));
        $this->assertFileDoesNotExist($this->dir.'/school/storage/app/private/backups/update-state.json');
        $this->assertDirectoryDoesNotExist($this->dir.'/school/.update');
    }

    public function test_update_works_when_the_start_script_was_rewritten_by_the_installer(): void
    {
        $p = $this->update();
        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $this->assertVersion('new');
        $this->assertStringContainsString('updated and ready', $p->getOutput());
        $this->assertStringContainsString($this->dir.'/school', $this->school('smartschool-start.sh'));
        $calls = file($this->dir.'/calls', FILE_IGNORE_NEW_LINES);
        $this->assertLessThan(array_search('eschool:update', $calls), array_search('down', $calls));
        $this->assertGreaterThan(array_search('eschool:update', $calls), array_search('up', $calls));
        $this->assertNotContains('db:seed', $calls);
    }

    public function test_update_works_when_the_start_script_was_never_part_of_the_download(): void
    {
        $this->sh('cd school && git rm -q --cached smartschool-start.sh && git -c user.name=t -c user.email=t@t.test commit -qm x && cd ../origin && git fetch -q ../school main && git -c user.name=t -c user.email=t@t.test merge -q --no-edit -s ours FETCH_HEAD');
        $this->assertSame(0, $this->update()->getExitCode());
        $this->assertVersion('new');
    }

    public function test_broken_build_stops_before_anything_changes(): void
    {
        $p = $this->update(['FAIL_BUILD' => '1']);
        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('Nothing was changed', $p->getErrorOutput());
        $this->assertStringNotContainsString('ready!', $p->getOutput());
        $this->assertVersion('old');
        $this->assertNotContains('down', file($this->dir.'/calls', FILE_IGNORE_NEW_LINES));
    }

    public function test_failed_database_update_puts_the_earlier_version_back(): void
    {
        $p = $this->update(['FAIL_UPDATE' => '1']);
        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('your earlier version was put back', $p->getErrorOutput());
        $this->assertVersion('old');
        $this->assertStringContainsString('school-own-start', $this->school('smartschool-start.sh'));
        $this->assertContains('up', file($this->dir.'/calls', FILE_IGNORE_NEW_LINES));
    }

    public function test_half_finished_file_swap_is_undone_and_local_changes_are_kept(): void
    {
        $this->sh('echo "# our own note" >> school/.env.example; chmod 555 school/database/migrations');
        $p = $this->update();
        $this->sh('chmod 755 school/database/migrations');
        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('your earlier version was put back', $p->getErrorOutput());
        $this->assertVersion('old');
        $this->assertStringContainsString('our own note', $this->school('.env.example'));
        $this->assertSame(0, $this->update()->getExitCode());
        $this->assertVersion('new');
    }

    public function test_power_cut_during_the_file_swap_is_put_back_on_the_next_run(): void
    {
        $this->sh('d=$PWD; cd school; w=.update/old; mkdir -p $w/database $w/public ../kept
            git rev-parse HEAD > $w/commit; git -C ../origin rev-parse HEAD > $w/new-commit; : > $w/local.patch; : > $w/added; echo vendor > $w/entries
            git fetch -q origin; echo new > page.txt; touch database/migrations/2.php .git/index.lock; mv ../origin ../gone');
        $p = $this->update();
        $this->assertSame(1, $p->getExitCode());
        $this->assertVersion('old');
        $this->assertFileDoesNotExist($this->dir.'/school/database/migrations/2.php');
    }

    public function test_school_opened_by_hand_after_a_cut_off_update_keeps_the_new_program_with_the_new_database(): void
    {
        $this->sh('cd school; w=.update/old; mkdir -p $w/database $w/public $w/vendor storage/app/private/backups
            git rev-parse HEAD > $w/commit; git -C ../origin rev-parse HEAD > $w/new-commit; : > $w/local.patch; : > $w/added; printf "vendor\npublic/build\n" > $w/entries
            mv vendor $w/; mv public/build $w/public/; git fetch -q origin; git checkout -q HEAD -- smartschool-start.sh; git merge -q --ff-only origin/main
            mkdir -p vendor public/build; echo new > vendor/autoload.php; echo new > public/build/manifest.json; echo updated-records > database/database.sqlite
            echo {} > storage/app/private/backups/update-state.json; touch opened-by-hand; echo opened-by-hand >> .git/info/exclude; mv ../origin ../gone');
        $p = $this->update();
        $this->assertSame(1, $p->getExitCode());
        $this->assertVersion('new');
    }

    public function test_update_finished_by_hand_after_a_cut_off_keeps_the_new_program_without_a_state_file(): void
    {
        $this->sh('cd school; w=.update/old; mkdir -p $w/database $w/public $w/vendor
            git rev-parse HEAD > $w/commit; git -C ../origin rev-parse HEAD > $w/new-commit; : > $w/local.patch; : > $w/added; printf "vendor\npublic/build\n" > $w/entries
            echo 1.php > $w/migrations; touch $w/swapped
            mv vendor $w/; mv public/build $w/public/; git fetch -q origin; git checkout -q HEAD -- smartschool-start.sh; git merge -q --ff-only origin/main
            mkdir -p vendor public/build; echo new > vendor/autoload.php; echo new > public/build/manifest.json; echo updated-records > database/database.sqlite; mv ../origin ../gone');
        $this->assertSame(1, $this->update()->getExitCode());
        $this->assertVersion('new');
    }

    public function test_school_left_closed_before_any_file_moved_is_opened_again_without_internet(): void
    {
        $this->sh('mkdir -p school/.update; touch school/.update/closing; mv origin gone');
        $p = $this->update();
        $this->assertSame(1, $p->getExitCode());
        $this->assertVersion('old');
        $this->assertContains('up', file($this->dir.'/calls', FILE_IGNORE_NEW_LINES));
    }

    public function test_stop_after_the_database_step_puts_program_and_database_back_together(): void
    {
        $p = $this->update(['FAIL_ONCE' => 'route:cache']);
        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('your earlier version was put back', $p->getErrorOutput());
        $this->assertVersion('old');
    }

    public function test_stop_after_the_update_was_accepted_keeps_program_and_database_new(): void
    {
        $p = $this->update(['FAIL_ONCE' => 'eschool:update --finish']);
        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
        $this->assertStringContainsString('already complete', $p->getOutput());
        $this->assertVersion('new');
    }

    public function test_changed_program_file_stops_the_update_and_is_kept(): void
    {
        $this->sh('echo mine > school/page.txt');
        $p = $this->update();
        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('page.txt', $p->getErrorOutput());
        $this->assertSame('mine', $this->school('page.txt'));
        $this->assertSame('old', $this->school('version'));
    }

    public function test_download_without_internet_says_so(): void
    {
        $this->sh('mv origin gone');
        $p = $this->update();
        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('Check the internet connection', $p->getErrorOutput());
        $this->assertVersion('old');
    }
}
