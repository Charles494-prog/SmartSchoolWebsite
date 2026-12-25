<?php

namespace App\Services;

use App\Console\Commands\BackupDatabase;
use App\Http\Middleware\LanOnlyAccess;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Support\AdminAlerts;
use App\Support\ChatDelivery;
use App\Support\CountryPack;
use App\Support\Hierarchy;
use App\Support\IdPattern;
use App\Support\Role;
use App\Support\School;
use App\Support\SchoolProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Section 1 setup screens that appear both in the setup wizard and in Settings.
 * One save method and one partial (resources/views/setup/partials/{key}) per section,
 * so the two places can never drift apart.
 */
class SetupSections
{
    /** key => [title, short description] in wizard order. */
    public const SECTIONS = [
        'connect' => ['Internet and network', 'Which internet features can work at your school.'],
        'country' => ['Country and ID numbers', 'Country conventions and how student numbers look.'],
        'type' => ['School type', 'Private, public or college.'],
        'modules' => ['Modules', 'The parts of E-Skwela your school uses.'],
        'profile' => ['School profile', 'Details printed on forms, ID cards and certificates.'],
        'access' => ['Sign-in and alerts', 'Where students may sign in and what you are told about.'],
        'chat' => ['Chat delivery', 'How chat messages reach people.'],
        'data' => ['Data and backups', 'Activity log, backups and how long things are kept.'],
        'roles' => ['Roles and heads', 'Who reports to whom, and department heads.'],
    ];

    public static function save(string $key, Request $r): string
    {
        abort_unless(isset(self::SECTIONS[$key]), 404);
        $old = self::snapshot();
        $msg = self::{'save'.ucfirst($key)}($r);
        $new = array_diff_assoc(self::snapshot(), $old);
        if ($new) {
            AuditLog::record('setup_'.$key, null, array_intersect_key($old, $new), $new, self::SECTIONS[$key][0].' changed');
        }

        return $msg;
    }

    /** Settings rows (secrets excluded) for the audit trail. */
    private static function snapshot(): array
    {
        return Setting::whereNotIn('key', ['google_client_secret', 'mail_password', 'admin_digest_queue', 'chat.ws_secret', 'chat.reverb_secret'])->pluck('value', 'key')->map(fn ($v) => (string) $v)->all();
    }

    /** Variables each partial needs. */
    public static function data(string $key): array
    {
        return match ($key) {
            'data' => self::dataStats(),
            'modules' => ['modules' => array_filter(School::MODULES, fn ($module) => School::reaches($module), ARRAY_FILTER_USE_KEY), 'on' => School::modules(), 'recommended' => School::recommendedModules()],
            'roles' => [
                'departments' => Departments::list(),
                'people' => Departments::people(),
            ],
            'country' => ['packs' => CountryPack::all(), 'current' => CountryPack::current()],
            default => [],
        };
    }

    private static function dataStats(): array
    {
        $disk = Storage::disk('local');
        $files = collect($disk->files('backups'))->filter(fn ($f) => BackupDatabase::isBackup($f));

        return [
            'avgBackup' => $files->isEmpty() ? 0 : (int) $files->avg(fn ($f) => $disk->size($f)),
            'backupCount' => $files->count(),
            'logsPerDay' => (int) round(AuditLog::where('created_at', '>=', now()->subDays(7))->count() / 7),
            'freeDisk' => @disk_free_space(storage_path()) ?: null,
        ];
    }

    private static function saveConnect(Request $r): string
    {
        $m = $r->validate(['deployment_mode' => ['required', Rule::in(array_keys(School::MODES))]])['deployment_mode'];
        $change = School::modeMessage(School::mode(), $m);
        Setting::put('deployment_mode', $m); // features that need more are paused, never deleted

        return trim('Saved: '.School::MODES[$m][0].'. '.$change);
    }

    private static function saveCountry(Request $r): string
    {
        $d = $r->validate([
            'pack' => ['required', Rule::in(array_keys(CountryPack::all()))],
            'student_no_pattern' => ['required', 'max:60', fn ($a, $v, $fail) => IdPattern::valid((string) $v) ? null : $fail('The pattern must include {SEQ} (for example {YEAR}-{SEQ:5}) and only use {YEAR}, {YY}, {LEVEL}, {CAMPUS} and {SEQ:n}.')],
            'student_no_reset' => ['required', 'in:year,level,never', fn ($a, $v, $fail) => self::resetUnsafe((string) $r->input('student_no_pattern'), (string) $v) ? $fail(self::resetUnsafe((string) $r->input('student_no_pattern'), (string) $v)) : null],
        ]);
        if ($d['pack'] !== CountryPack::current()) {
            CountryPack::apply($d['pack']); // adds presets only; never deletes data
        }
        Setting::put('student_no_pattern', $d['student_no_pattern']); // only new numbers use it
        Setting::put('student_no_reset', $d['student_no_reset']);

        return 'Country settings saved. New student numbers will look like '.IdPattern::render($d['student_no_pattern'], 41, now()->format('Y'), ['level' => '7', 'campus' => 'MAIN']).'.';
    }

    /** Why a counter reset would produce repeated numbers with this pattern, or null when it is safe. */
    public static function resetUnsafe(string $pattern, string $reset): ?string
    {
        return match (true) {
            $reset === 'year' && ! preg_match('/\{(YEAR|YY)\}/', $pattern) => 'Add Year to the pattern, or numbers will repeat when the counter goes back to 1 each year.',
            $reset === 'level' && ! str_contains($pattern, '{LEVEL}') => 'Add Grade level to the pattern, or numbers will repeat across grade levels.',
            default => null,
        };
    }

    private static function saveType(Request $r): string
    {
        $divs = array_keys(School::DIVISIONS);
        $sectors = implode(',', array_keys(School::SECTORS));
        $d = $r->validate([
            'multi' => 'nullable|boolean',
            'division' => ['exclude_if:multi,1', 'required', Rule::in($divs)],
            'sector' => 'exclude_if:multi,1|required|in:'.$sectors,
            'divisions' => 'exclude_unless:multi,1|required|array|min:1', 'divisions.*' => Rule::in($divs),
            'sectors' => 'exclude_unless:multi,1|array', 'sectors.*' => 'in:'.$sectors,
            'has_bookstore' => 'nullable|boolean', 'keep_finance' => 'nullable|boolean', 'auto_payroll' => 'nullable|boolean',
        ], ['divisions.required' => 'Tick at least one division.']);
        if ($r->boolean('multi')) {
            $chosen = array_values(array_intersect($divs, $d['divisions']));
            $sec = collect($chosen)->mapWithKeys(fn ($v) => [$v => $d['sectors'][$v] ?? 'private'])->all();
        } else {
            $chosen = [$d['division']];
            $sec = [$d['division'] => $d['sector']];
        }
        Setting::put('divisions', json_encode($chosen));
        foreach ($sec as $div => $s) {
            Setting::put('sector_'.$div, $s);
        }
        // Older code reads school_type; keep it in step (basic sector wins; college-only = tertiary).
        Setting::put('school_type', in_array('basic', $chosen, true) ? $sec['basic'] : 'tertiary');
        if (in_array('public', $sec, true)) {
            $on = collect(School::modules());
            foreach (['has_bookstore' => ['bookstore'], 'keep_finance' => ['finance', 'online_payments'], 'auto_payroll' => ['payroll']] as $q => $mods) {
                if ($r->has($q)) {
                    $on = $r->boolean($q) ? $on->merge($mods) : $on->diff($mods);
                }
            }
            Setting::put('modules', json_encode($on->unique()->values()->all()));
        }
        if ($chosen === ['tertiary'] && ! Setting::get('hierarchy_preset')) {
            Setting::put('hierarchy_preset', 'ched');
        }

        return 'Saved: '.collect($chosen)->map(fn ($v) => School::SECTORS[$sec[$v]].' '.strtolower(explode(' (', School::DIVISIONS[$v][0])[0]))->implode(' and ').'.';
    }

    private static function saveModules(Request $r): string
    {
        $d = $r->validate(['modules' => 'array', 'modules.*' => [Rule::in(array_keys(School::MODULES))], 'recommended' => 'nullable|boolean']);
        $after = $r->boolean('recommended') ? School::recommendedModules() : array_values($d['modules'] ?? []);
        $after = array_unique([...$after, ...array_filter(School::modules(), fn ($module) => ! School::reaches($module))]);
        Setting::put('modules', json_encode(array_values($after)));

        return 'Modules saved. Turned-off modules are hidden; their records are kept.';
    }

    private static function saveProfile(Request $r): string
    {
        $d = $r->validate(SchoolProfile::rules() + ['brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']], SchoolProfile::messages() + ['brand_color.regex' => __('settings.brand_invalid')]);
        if (! empty($d['brand_color'])) {
            Setting::put('brand_color', strtolower($d['brand_color']));
        }
        SchoolProfile::save($d, array_filter(collect(SchoolProfile::SIGNATURE_KEYS)->mapWithKeys(fn ($k) => [$k => $r->file($k)])->all()));
        $blocked = collect(SchoolProfile::blockedForms())->flatten(1)->count();

        return $blocked ? "School profile saved. {$blocked} form(s) still need a missing detail." : 'School profile saved.';
    }

    private static function saveAccess(Request $r): string
    {
        $d = $r->validate(AdminAlerts::rules() + [
            'student_lan_only' => 'nullable|boolean', 'parent_lan_only' => 'nullable|boolean',
            'school_subnets' => ['nullable', 'max:500', function ($a, $v, $fail) {
                foreach (array_filter(preg_split('/[\s,]+/', (string) $v)) as $net) {
                    [$ip, $bits] = array_pad(explode('/', $net, 2), 2, null);
                    if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > (str_contains($ip, ':') ? 128 : 32)))) {
                        return $fail("\"{$net}\" is not a network address. Use addresses like 192.168.1.0/24.");
                    }
                }
            }],
            'google_signin' => 'nullable|boolean',
            'google_client_id' => 'nullable|required_if:google_signin,1|max:200',
            'google_client_secret' => 'nullable|max:200',
            'google_domains' => ['nullable', 'max:300', 'regex:/^\s*([a-z0-9-]+(\.[a-z0-9-]+)+)(\s*,\s*[a-z0-9-]+(\.[a-z0-9-]+)+)*\s*$/i'],
        ], ['google_domains.regex' => 'List email domains separated by commas, like yourschool.edu.ph.', 'google_client_id.required_if' => 'Enter the Google client ID to turn on Google sign-in.']);
        $subnets = trim((string) ($d['school_subnets'] ?? '')) ?: LanOnlyAccess::DEFAULT_SUBNETS;
        $outside = $r->boolean('student_lan_only') && ! IpUtils::checkIp((string) $r->ip(), array_values(array_filter(preg_split('/[\s,]+/', $subnets))));
        $outside = $outside && School::isHosted();
        if (School::isHosted()) {
            Setting::put('student_lan_only', $r->boolean('student_lan_only') ? '1' : '0');
            Setting::put('parent_lan_only', $r->boolean('parent_lan_only') ? '1' : '0');
            Setting::put('school_subnets', $subnets);
        }
        if ($r->has('google_signin')) {
            Setting::put('google_signin', $r->boolean('google_signin') ? '1' : '0');
            Setting::put('google_client_id', (string) ($d['google_client_id'] ?? ''));
            Setting::put('google_domains', strtolower(preg_replace('/\s+/', '', (string) ($d['google_domains'] ?? ''))));
            if (! empty($d['google_client_secret'])) {
                Setting::put('google_client_secret', Crypt::encryptString($d['google_client_secret']));
            }
        }
        AdminAlerts::save($d['alerts'] ?? []);

        return 'Sign-in and alert settings saved.'.($outside ? ' Note: this computer is outside the school networks you listed, so students here could not sign in.' : '');
    }

    /** Validation for "Your own WebSocket service" (also used by Test connection). */
    public static function chatRules(bool $requireSecret): array
    {
        return [
            'ws_host' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'ws_port' => 'nullable|integer|between:1,65535',
            'ws_app_id' => 'required|string|max:100',
            'ws_key' => 'required|string|max:190',
            'ws_secret' => [$requireSecret ? 'required' : 'nullable', 'string', 'max:190'],
            'ws_tls' => 'nullable|boolean',
        ];
    }

    private static function saveChat(Request $r): string
    {
        $mode = $r->validate(['chat_delivery' => ['required', Rule::in(ChatDelivery::OPTIONS)]])['chat_delivery'];
        if ($mode === 'custom') {
            $d = $r->validate(self::chatRules(ChatDelivery::secret() === ''));
            Setting::put('chat.ws_host', strtolower($d['ws_host']));
            Setting::put('chat.ws_port', (string) ($d['ws_port'] ?? ''));
            Setting::put('chat.ws_app_id', $d['ws_app_id']);
            Setting::put('chat.ws_key', $d['ws_key']);
            Setting::put('chat.ws_tls', $r->boolean('ws_tls') ? '1' : '0');
            if (! empty($d['ws_secret'])) {
                ChatDelivery::putSecret($d['ws_secret']); // never shown back
            }
        }
        if ($mode === 'reverb') {
            ChatDelivery::ensureReverbKeys();
        }
        Setting::put('chat.delivery', $mode);
        if ($mode === 'reverb' && School::isLan()) {
            app(BackgroundWorkers::class)->start('reverb');
        }

        return __('chat.saved_'.$mode);
    }

    private static function saveData(Request $r): string
    {
        $d = $r->validate([
            'audit_level' => 'required|in:all,critical,off',
            'audit_retention_days' => 'required|integer|min:30|max:3650',
            'backup_keep_days' => 'required|integer|min:7|max:730',
            'message_retention_days' => 'required|integer|min:30|max:3650',
        ]);
        foreach ($d as $k => $v) {
            Setting::put($k, (string) $v);
        }

        return 'Saved. Older backups, messages and activity rows are removed each night by these rules.';
    }

    private static function saveRoles(Request $r): string
    {
        $d = $r->validate([
            'hierarchy_preset' => ['required', Rule::in(array_keys(Hierarchy::PRESETS))],
            'titles' => 'nullable|array|size:6', 'titles.*' => 'required|string|max:100',
            'seed_departments' => 'nullable|boolean',
            'heads' => 'nullable|array', 'heads.*' => 'nullable|integer|exists:users,id',
            'teacher_assign_by' => ['required', Rule::in(array_keys(Hierarchy::TEACHER_ASSIGN))],
            'heads_approve_first' => 'nullable|boolean',
        ]);
        Setting::put('hierarchy_preset', $d['hierarchy_preset']);
        $titles = empty($d['titles']) ? Hierarchy::PRESETS[$d['hierarchy_preset']]['levels'] : array_values($d['titles']);
        Setting::put('hierarchy_titles', json_encode($titles));
        Setting::put('teacher_assign_by', $d['teacher_assign_by']);
        Setting::put('heads_approve_first', $r->boolean('heads_approve_first') ? '1' : '0');
        $added = $r->boolean('seed_departments') ? Hierarchy::seedDepartments($d['hierarchy_preset']) : 0;
        $eligible = User::whereIn('role', [Role::TEACHER, Role::HEAD, Role::PRINCIPAL, Role::DEAN])->pluck('id')->all();
        foreach ($d['heads'] ?? [] as $deptId => $userId) {
            $userId = $userId ? (int) $userId : null;
            if ($userId !== null && ! in_array($userId, $eligible, true)) {
                continue; // only teaching staff can head a department
            }
            Department::whereKey((int) $deptId)->first()?->update(['head_id' => $userId]);
        }

        return 'Roles saved.'.($added ? " Added {$added} department(s)." : '');
    }
}
