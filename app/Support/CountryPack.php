<?php

namespace App\Support;

use App\Models\IdentifierType;
use App\Models\Setting;

/**
 * Country packs are data presets (database/packs/*.json), never code paths. Applying one only adds
 * or updates presets; it never deletes identifiers, data or settings already in use.
 */
class CountryPack
{
    public static function all(): array
    {
        return collect(glob(database_path('packs/*.json')))
            ->mapWithKeys(fn ($f) => [basename($f, '.json') => json_decode((string) file_get_contents($f), true)])
            ->all();
    }

    public static function current(): string
    {
        return (string) (Setting::get('country_pack') ?: 'ph');
    }

    /** What applying a pack would change, for the confirmation screen. */
    public static function preview(string $key): array
    {
        $pack = self::all()[$key] ?? abort(404);
        $changes = [];
        foreach ($pack['settings'] as $k => $v) {
            if ((string) Setting::get($k) !== (string) $v) {
                $changes[] = ['setting' => $k, 'from' => (string) Setting::get($k), 'to' => (string) $v];
            }
        }
        $newIds = collect($pack['identifiers'])->reject(fn ($i) => IdentifierType::where('key', $i['key'])->exists())->pluck('label')->all();

        return ['pack' => $pack, 'changes' => $changes, 'new_identifiers' => $newIds];
    }

    public static function apply(string $key): void
    {
        $pack = self::all()[$key] ?? abort(404);
        foreach ($pack['settings'] as $k => $v) {
            Setting::put($k, $v);
        }
        foreach ($pack['identifiers'] as $i => $def) {
            IdentifierType::firstOrCreate(['key' => $def['key']], $def + ['sort_order' => $i + 1]);
        }
        Setting::put('country_pack', $key);
    }
}
