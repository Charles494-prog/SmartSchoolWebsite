<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 6: breaks become ordered {label, start_time, duration_minutes} instead of {name, start, end}.
 * Backfills session_templates.breaks and grade_levels.break_overrides; JSON columns stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->convert(fn (array $b) => self::toNew($b));
    }

    public function down(): void
    {
        $this->convert(fn (array $b) => self::toOld($b));
    }

    private function convert(callable $map): void
    {
        foreach ([['session_templates', 'breaks'], ['grade_levels', 'break_overrides']] as [$table, $col]) {
            DB::table($table)->whereNotNull($col)->orderBy('id')->each(function ($row) use ($table, $col, $map) {
                $list = json_decode((string) $row->{$col}, true);
                if (! is_array($list)) {
                    return;
                }
                $new = array_values(array_filter(array_map(fn ($b) => is_array($b) ? $map($b) : null, $list)));
                usort($new, fn ($a, $b) => strcmp($a['start_time'] ?? $a['start'], $b['start_time'] ?? $b['start']));
                DB::table($table)->where('id', $row->id)->update([$col => json_encode($new)]);
            });
        }
    }

    private static function min(string $t): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($t, 0, 5)));

        return $h * 60 + $m;
    }

    private static function toNew(array $b): ?array
    {
        if (isset($b['start_time'], $b['duration_minutes'])) {
            return $b;
        }
        if (! isset($b['start'], $b['end'])) {
            return null;
        }
        $len = self::min($b['end']) - self::min($b['start']);

        return $len > 0 ? ['label' => (string) ($b['name'] ?? 'Break'), 'start_time' => substr($b['start'], 0, 5), 'duration_minutes' => $len] : null;
    }

    private static function toOld(array $b): ?array
    {
        if (isset($b['start'], $b['end'])) {
            return $b;
        }
        $end = self::min($b['start_time']) + (int) $b['duration_minutes'];

        return ['name' => $b['label'] ?? 'Break', 'start' => $b['start_time'], 'end' => sprintf('%02d:%02d', intdiv($end, 60), $end % 60)];
    }
};
