<?php

namespace App\Support;

use App\Models\User;

/**
 * First-login checklist per role. Progress lives in the person's own preferences
 * (onboarding.done = list of item keys, onboarding.dismissed = true), so it is remembered across devices.
 */
class Onboarding
{
    /** key => [lang key in onboarding.php, route name, route params] */
    private const COMMON = [
        'profile' => ['profile', 'profile.edit'],
        // Picked right in the checklist (EN / Filipino buttons) - no page to visit.
        'language' => ['language', 'locale.update', [], 'inline' => 'language'],
        'guide' => ['guide', 'guide'],
    ];

    private const BY_ROLE = [
        Role::ADMIN => ['setup' => ['setup', 'setup.wizard'], 'staff' => ['staff', 'crud.index', ['resource' => 'users']], 'schedules' => ['schedules', 'schedules.edit']],
        Role::TEACHER => ['classes' => ['classes', 'gradebook.index'], 'messages' => ['messages', 'messages.index']],
        Role::REGISTRAR => ['students' => ['students', 'students.index'], 'applications' => ['applications', 'applications.index']],
        Role::CASHIER => ['finance' => ['finance', 'finance.index']],
        Role::GUARD => ['scanner' => ['scanner', 'attendance.scan']],
        Role::STUDENT => ['grades' => ['grades', 'portal.grades'], 'schedule' => ['schedule', 'portal.schedule']],
        Role::PARENT => ['grades' => ['grades', 'portal.grades'], 'messages' => ['messages', 'messages.index']],
    ];

    /** @return array<string, array{label: string, url: string, done: bool, inline: ?string}> */
    public static function items(User $u): array
    {
        $done = (array) $u->pref('onboarding.done', []);
        $defs = (self::BY_ROLE[$u->role] ?? []) + self::COMMON;
        if ($u->role === Role::GUARD) {
            unset($defs['guide']);
        }
        $out = [];
        foreach ($defs as $key => $d) {
            if (! \Route::has($d[1])) {
                continue;
            }
            $out[$key] = ['label' => __('onboarding.items.'.$d[0]), 'url' => route($d[1], $d[2] ?? []), 'done' => in_array($key, $done, true), 'inline' => $d['inline'] ?? null];
        }

        return $out;
    }

    public static function visible(User $u): bool
    {
        if ($u->pref('onboarding.dismissed')) {
            return false;
        }
        $items = self::items($u);

        return $items && collect($items)->contains('done', false);
    }

    public static function markDone(User $u, string $key): void
    {
        abort_unless(array_key_exists($key, self::items($u)), 404);
        $prefs = $u->preferences ?? [];
        $done = (array) data_get($prefs, 'onboarding.done', []);
        if (! in_array($key, $done, true)) {
            $done[] = $key;
        }
        data_set($prefs, 'onboarding.done', array_values($done));
        $u->update(['preferences' => $prefs]);
    }

    public static function dismiss(User $u): void
    {
        $prefs = $u->preferences ?? [];
        data_set($prefs, 'onboarding.dismissed', true);
        $u->update(['preferences' => $prefs]);
    }
}
