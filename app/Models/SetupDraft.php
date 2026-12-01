<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Unsaved answers for one wizard part. Not audited: drafts change while typing
 * and are deleted once the part is saved (the save itself is audited).
 */
class SetupDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array'];

    /** Largest draft kept, in bytes of JSON. */
    public const MAX_BYTES = 65536;

    /**
     * Drops anything that must never sit in a draft (passwords, tokens, keys) and non-text values.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function clean(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($depth > 4 || preg_match('/^_|pass|secret|token|key$/i', (string) $k)) {
                continue;
            }
            if (is_array($v)) {
                $v = self::clean($v, $depth + 1);
            } elseif (is_string($v)) {
                $v = mb_substr($v, 0, 2000);
            } elseif (! is_scalar($v) && $v !== null) {
                continue;
            }
            $out[$k] = $v;
        }

        return $out;
    }
}
