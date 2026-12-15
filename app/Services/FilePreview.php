<?php

namespace App\Services;

use App\Jobs\MakeFilePreview;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class FilePreview
{
    public const OFFICE = ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'];

    public static function binary(): string
    {
        return (string) config('services.soffice.path', '/usr/bin/soffice');
    }

    public static function available(): bool
    {
        $bin = static::binary();

        return $bin !== '' && is_file($bin) && is_executable($bin);
    }

    public static function kind(?string $path): ?string
    {
        $ext = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return $ext === 'pdf' ? 'pdf' : (in_array($ext, self::OFFICE, true) ? 'office' : null);
    }

    public static function previewPath(string $path): string
    {
        return $path.'.preview.pdf';
    }

    public static function failedPath(string $path): string
    {
        return $path.'.preview.failed';
    }

    public static function status(?string $path): ?string
    {
        $kind = static::kind($path);
        if ($kind === null) {
            return null;
        }
        if ($kind === 'pdf') {
            return 'ready';
        }
        $disk = Storage::disk('local');
        if ($disk->exists(static::previewPath($path))) {
            return 'ready';
        }
        if ($disk->exists(static::failedPath($path))) {
            return 'failed';
        }

        return static::available() ? 'pending' : 'unavailable';
    }

    public static function needsPreview(?string $path): bool
    {
        return static::kind($path) === 'office'
            && Storage::disk('local')->exists($path)
            && ! Storage::disk('local')->exists(static::previewPath($path));
    }

    public static function queue(?string $path): void
    {
        if (static::kind($path) === 'office') {
            MakeFilePreview::dispatch($path);
        }
    }

    public static function forget(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete([static::previewPath($path), static::failedPath($path)]);
        }
    }

    public static function convert(string $path, int $timeout = 120): bool
    {
        $disk = Storage::disk('local');
        if (static::kind($path) !== 'office' || ! $disk->exists($path)) {
            return false;
        }
        if (! static::available()) {
            return false;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $tmp = storage_path('app/preview-tmp/'.bin2hex(random_bytes(8)));
        try {
            File::ensureDirectoryExists($tmp.'/profile/user');
            File::ensureDirectoryExists($tmp.'/out');
            File::put($tmp.'/profile/user/registrymodifications.xcu', static::lockedProfile());
            $source = $tmp.'/source.'.$ext;
            File::put($source, $disk->get($path));
            $process = new Process([
                static::binary(), '--headless', '--norestore', '--nolockcheck', '--nodefault', '--nologo',
                '-env:UserInstallation=file://'.$tmp.'/profile',
                '--convert-to', 'pdf', '--outdir', $tmp.'/out', $source,
            ], $tmp, ['HOME' => $tmp]);
            $process->setTimeout($timeout);
            $process->run();
            $pdf = $tmp.'/out/source.pdf';
            if ($process->isSuccessful() && is_file($pdf) && filesize($pdf) > 0) {
                $disk->put(static::previewPath($path), File::get($pdf));
                $disk->delete(static::failedPath($path));

                return true;
            }
        } catch (Throwable) {
        } finally {
            File::deleteDirectory($tmp);
        }
        $disk->put(static::failedPath($path), now()->toIso8601String());

        return false;
    }

    private static function lockedProfile(): string
    {
        $items = [
            ['/org.openoffice.Office.Common/Security/Scripting', 'MacroSecurityLevel', 'int', '3'],
            ['/org.openoffice.Office.Common/Security/Scripting', 'DisableMacrosExecution', 'boolean', 'true'],
            ['/org.openoffice.Office.Common/Security/Scripting', 'BlockUntrustedRefererLinks', 'boolean', 'true'],
            ['/org.openoffice.Office.Common/Misc', 'FirstRun', 'boolean', 'false'],
        ];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<oor:items xmlns:oor="http://openoffice.org/2001/registry" xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'."\n";
        foreach ($items as [$node, $name, $type, $value]) {
            $xml .= '<item oor:path="'.$node.'"><prop oor:name="'.$name.'" oor:op="fuse"><value>'.$value.'</value></prop></item>'."\n";
        }

        return $xml.'</oor:items>'."\n";
    }
}
