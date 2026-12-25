<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\SchoolYear;
use App\Models\Setting;

/**
 * The single place that answers "how is this school set up?" – deployment mode,
 * feature flags and setup state. Read mode/flags only through this class.
 */
class School
{
    public const HOSTED = 'hosted';

    public const LAN = 'lan';

    /** On the school network, but the server can reach the internet (email, Google sign-in, polling a gateway). */
    public const LAN_OUTBOUND = 'lan_outbound';

    public const MODES = [
        self::LAN => ['Offline on school Wi-Fi (LAN)', 'Everything works inside the school network. Internet features are hidden.'],
        self::LAN_OUTBOUND => ['School network, with internet going out', 'Works inside the school. The server can send email and SMS and check payments, but no one can reach it from outside.'],
        self::HOSTED => ['Online (reachable from anywhere)', 'Parents and students use it from home, online applications, the mobile app and payment webhooks.'],
    ];

    /**
     * Capability registry: what network each feature needs.
     * none = works on the school network alone; outbound = the server must reach the internet;
     * inbound = people or providers must reach the server from outside.
     */
    public const NEEDS = [
        'student_accounts' => 'inbound',
        'parent_accounts' => 'inbound',
        'online_application' => 'inbound',
        'classwork' => 'inbound',              // class cards are used from home
        'student_section_choice' => 'inbound',
        'configurable_message_retention' => 'inbound',
        'payment_webhooks' => 'inbound',
        'mobile_app' => 'inbound',
        'online_payments' => 'inbound',
        'email_notifications' => 'outbound',
        'student_reminders' => 'outbound',
        'sms' => 'outbound',
        'google_signin' => 'outbound',
        'online_backup' => 'outbound',
        'gateway_polling' => 'outbound',
        'update_checks' => 'outbound',
    ];

    /** What each mode provides. */
    private const PROVIDES = [
        self::LAN => ['none'],
        self::LAN_OUTBOUND => ['none', 'outbound'],
        self::HOSTED => ['none', 'outbound', 'inbound'],
    ];

    /** Optional modules (Section 1.2). Off = hidden from navigation and its routes answer 404. */
    public const MODULES = [
        'finance' => ['Payments and finance', 'Fees, payment plans, receipts and balances'],
        'online_payments' => ['Online payments', 'Families pay by GCash, bank or card and send proof'],
        'bookstore' => ['Bookstore and inventory', 'Books, uniforms and school items with orders'],
        'payroll' => ['Payroll and HR', 'Employees, salaries and payslips'],
        'clinic' => ['Clinic', 'Clinic visits and health records'],
        'library' => ['Library', 'Catalogue, borrowing and returns'],
        'guidance' => ['Guidance and discipline', 'Counseling notes with strict privacy'],
        'gate' => ['Gate and visitors', 'QR gate scanning and visitor passes'],
        'document_requests' => ['Document requests', 'TOR, certificates and forms students can request'],
        'official_forms' => ['Official school forms', 'DepEd forms filled from your records'],
        'custom_templates' => ['Custom document templates', 'Staff make their own forms from Word or Excel'],
        'assets' => ['School property', 'Equipment and furniture inventory with custodians'],
        'alumni' => ['Alumni', 'Graduates who agreed to stay in touch'],
        'substitution' => ['Teacher substitution', 'Mark a teacher absent and assign free substitutes'],
        'conferences' => ['Parent-teacher conferences', 'Teachers open times, parents book them'],
        'discipline' => ['Discipline records', 'Incidents and sanctions, restricted and access-logged'],
    ];

    /** Recommended modules per school type; public schools usually skip finance and the bookstore. */
    public const MODULE_DEFAULTS = [
        'private' => ['finance', 'online_payments', 'bookstore', 'payroll', 'clinic', 'library', 'guidance', 'gate', 'document_requests', 'official_forms', 'substitution', 'conferences', 'discipline'],
        'public' => ['clinic', 'library', 'guidance', 'gate', 'document_requests', 'official_forms', 'substitution', 'conferences', 'discipline'],
        'tertiary' => ['finance', 'online_payments', 'bookstore', 'payroll', 'clinic', 'library', 'guidance', 'gate', 'document_requests', 'custom_templates', 'substitution', 'conferences', 'discipline'],
    ];

    /**
     * Section 1.1: one install normally runs ONE division (basic education or college). Big integrated
     * schools may run several in one install ("advanced"). Each division is public or private.
     */
    public const DIVISIONS = [
        'basic' => ['Basic education (Kindergarten to Grade 12)', 'DepEd levels, quarters and DepEd school forms.'],
        'tertiary' => ['Tertiary (college or university)', 'Colleges, programs and year levels, CHED conventions, custom schedules with gaps.'],
    ];

    public const SECTORS = ['private' => 'Private', 'public' => 'Public'];

    /** @return list<string> divisions this install runs, e.g. ['basic'] or ['basic', 'tertiary']. */
    public static function divisions(): array
    {
        $saved = json_decode((string) Setting::get('divisions'), true);
        if (is_array($saved) && ($saved = array_values(array_intersect(array_keys(self::DIVISIONS), $saved)))) {
            return $saved;
        }

        // Not chosen yet (older installs): infer from levels that already hold sections or enrollments.
        $used = collect(PerRequest::remember('school.used_divisions', fn () => GradeLevel::where(fn ($q) => $q->whereHas('sections')->orWhereExists(fn ($e) => $e->from('enrollments')->whereColumn('enrollments.grade_level_id', 'grade_levels.id')))
            ->distinct()->pluck('department')->map(fn ($d) => $d === 'college' ? 'tertiary' : ($d === 'other' ? null : 'basic'))->filter()->unique()->values()->all()));
        if ($used->isNotEmpty()) {
            return array_values(array_intersect(array_keys(self::DIVISIONS), $used->all()));
        }

        return [Setting::get('school_type') === 'tertiary' ? 'tertiary' : 'basic'];
    }

    public static function offers(string $division): bool
    {
        return in_array($division, self::divisions(), true);
    }

    public static function offersBasic(): bool
    {
        return self::offers('basic');
    }

    public static function offersTertiary(): bool
    {
        return self::offers('tertiary');
    }

    public static function isMultiDivision(): bool
    {
        return count(self::divisions()) > 1;
    }

    /** public or private for one division. */
    public static function sector(string $division): string
    {
        $s = (string) Setting::get('sector_'.$division);
        if (isset(self::SECTORS[$s])) {
            return $s;
        }

        return $division === 'basic' && Setting::get('school_type') === 'public' ? 'public' : 'private';
    }

    /**
     * One division's profile value: head, head_position, school_id, permit_no, sig_head or sig_registrar
     * (signatures return the private storage path). The college registrar falls back to the shared one.
     */
    public static function profile(string $division, string $field): ?string
    {
        $key = SchoolProfile::DIVISION_KEYS[$division][$field] ?? null;
        if ($key === null) {
            return null;
        }
        if (str_starts_with($field, 'sig_')) {
            $v = (string) Setting::get($key.'_path');

            return $v !== '' ? $v : ($field === 'sig_registrar' && $division !== 'basic' ? self::profile('basic', 'sig_registrar') : null);
        }
        $v = trim((string) Setting::get($key));

        return $v !== '' ? $v : null;
    }

    /** Division a grade level belongs to: college levels are tertiary, everything else basic. */
    public static function divisionOf(?GradeLevel $level): string
    {
        return $level?->department === 'college' ? 'tertiary' : 'basic';
    }

    /** Grade level departments that belong to the divisions this install runs. */
    public static function departments(): array
    {
        return array_values(array_merge(
            self::offersBasic() ? ['kinder', 'elementary', 'jhs', 'shs'] : [],
            self::offersTertiary() ? ['college'] : [],
            ['other'],
        ));
    }

    /** Recommended modules: the union of each division's recommendation. */
    public static function recommendedModules(): array
    {
        $out = [];
        foreach (self::divisions() as $d) {
            $out = array_merge($out, self::MODULE_DEFAULTS[$d === 'tertiary' ? 'tertiary' : self::sector('basic')]);
        }

        return array_values(array_intersect(array_keys(self::MODULES), array_unique($out)));
    }

    public static function mode(): string
    {
        // One source of truth: the mode chosen in the installer (SMARTSCHOOL_MODE in .env),
        // unless the Superadmin later changed it in settings.
        $m = Setting::get('deployment_mode') ?: config('smartschool.mode');

        return array_key_exists((string) $m, self::MODES) ? $m : self::HOSTED;
    }

    /** Not reachable from outside the school (LAN, with or without internet going out). */
    public static function isLan(): bool
    {
        return self::mode() !== self::HOSTED;
    }

    public static function isHosted(): bool
    {
        return self::mode() === self::HOSTED;
    }

    /** Grading period names by how many there are in a year: 4 = quarters, 3 = trimesters, 2 = semesters. */
    public static function periodName(int $count): string
    {
        return match ($count) {
            3 => 'Trimester', 2 => 'Semester', default => 'Quarter'
        };
    }

    /** Short label for one grading period, e.g. Q1, T2, S1. */
    public static function term(int $t, int $count = 4): string
    {
        return self::periodName($count)[0].$t;
    }

    /** The period count most grade levels use (what the admin picked in Settings). */
    public static function periods(): int
    {
        return PerRequest::remember('school.periods', fn () => (int) (GradeLevel::selectRaw('terms, count(*) n')->groupBy('terms')->orderByDesc('n')->value('terms') ?: 4));
    }

    /** Is a network-dependent feature available in the current mode? Unknown features are off. */
    public static function allows(string $feature): bool
    {
        if (isset(self::MODULES[$feature])) {
            return self::module($feature); // optional modules answer through the same door
        }

        return isset(self::NEEDS[$feature]) && self::reaches($feature);
    }

    public static function reaches(string $feature, ?string $mode = null): bool
    {
        return in_array(self::NEEDS[$feature] ?? 'none', self::PROVIDES[$mode ?? self::mode()], true);
    }

    public static function modeChange(string $from, string $to): array
    {
        $names = fn (string $with, string $without) => array_values(array_map(fn ($feature) => __('modes.items.'.$feature), array_filter(
            array_keys(trans('modes.items')),
            fn ($feature) => self::reaches($feature, $with) && ! self::reaches($feature, $without) && (! isset(self::MODULES[$feature]) || self::chosen($feature)),
        )));

        return ['hidden' => $names($from, $to), 'shown' => $names($to, $from)];
    }

    public static function modeMessage(string $from, string $to): string
    {
        $change = self::modeChange($from, $to);

        return trim(implode(' ', array_filter([
            $change['hidden'] ? __('modes.hidden', ['items' => implode(', ', $change['hidden'])]) : '',
            $change['shown'] ? __('modes.shown', ['items' => implode(', ', $change['shown'])]) : '',
        ])));
    }

    /** Is an optional module turned on? Modules not yet chosen follow the school type's recommendation. */
    public static function module(string $key): bool
    {
        return self::reaches($key) && self::chosen($key);
    }

    public static function payText(string $key): string
    {
        return self::module('online_payments') ? $key : $key.'_at_school';
    }

    private static function chosen(string $key): bool
    {
        $chosen = Setting::get('modules');
        if ($chosen === null || $chosen === '') {
            return in_array($key, self::recommendedModules(), true);
        }

        return in_array($key, json_decode((string) $chosen, true) ?: [], true);
    }

    /** @return list<string> */
    public static function modules(): array
    {
        return array_values(array_filter(array_keys(self::MODULES), fn ($k) => self::chosen($k)));
    }

    /** Is first-run setup (mode + Superadmin) finished? */
    public static function isSetUp(): bool
    {
        return Setting::get('setup_completed_at') !== null && Setting::get('setup_completed_at') !== '';
    }

    /**
     * Sandbox / demo mode: a practice copy filled with sample data that can be wiped and refilled.
     * Turned on only by whoever installed it (SMARTSCHOOL_SANDBOX=true), never from the web,
     * so a live school's records can never be reset by accident.
     */
    public static function isSandbox(): bool
    {
        return (bool) config('smartschool.sandbox');
    }

    /** Size tiers by students enrolled this school year: below the first number = small, below the second = medium. */
    public const TIERS = ['small' => 500, 'medium' => 2000];

    /** small / medium / large, from enrolled students in the current school year (counted once per request). */
    public static function tier(): string
    {
        return once(function () {
            $sy = SchoolYear::current();
            $n = $sy ? Enrollment::where('school_year_id', $sy->id)->where('status', 'enrolled')->count() : 0;

            return $n < self::TIERS['small'] ? 'small' : ($n < self::TIERS['medium'] ? 'medium' : 'large');
        });
    }

    /** List page size for the school's tier. */
    public static function perPage(): int
    {
        return ['small' => 25, 'medium' => 50, 'large' => 100][self::tier()];
    }

    public static function publicUrl(): string
    {
        return PhoneAddress::current();
    }

    public static function name(): string
    {
        return (string) Setting::get('school_name');
    }

    /**
     * A link other devices can open. On LAN, when this page was opened as localhost/127.0.0.1,
     * swap in this computer's Wi-Fi address so phones and the registrar's PCs can reach it.
     */
    public static function shareableUrl(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (self::mode() !== self::LAN || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return $url;
        }
        $ip = self::lanIp();

        return $ip ? preg_replace('#//(127\.0\.0\.1|localhost|\[::1\])#', '//'.$ip, $url, 1) : $url;
    }

    public static function lanIp(): ?string
    {
        // Opening a UDP "connection" sends nothing; it only asks the OS which local address it would use.
        $sock = @stream_socket_client('udp://10.255.255.255:1', $errno, $err, 1);
        $ip = $sock ? explode(':', (string) stream_socket_get_name($sock, false))[0] : null;
        if ($sock) {
            fclose($sock);
        }
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || str_starts_with($ip, '127.')) {
            $ip = gethostbyname(gethostname());
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! str_starts_with($ip, '127.') ? $ip : null;
    }
}
