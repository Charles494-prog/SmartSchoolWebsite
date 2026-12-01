<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\GradeComponent;
use App\Models\GradeLevel;
use App\Models\Room;
use App\Models\SchoolYear;
use App\Models\SessionTemplate;
use App\Models\Setting;
use App\Models\Subject;
use App\Support\CountryPack;
use App\Support\GradeComponents;
use App\Support\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Setup presets: the school's setup (not its people) saved as a versioned JSON file and loaded back.
 *
 * Everything that goes into the file is on an explicit allowlist below. Passwords, mail and OAuth
 * credentials, API keys, staff or student records and audit logs are never read, so they cannot leak.
 * Imports are merged (nothing is deleted), validated strictly and applied in one transaction.
 */
class SetupPreset
{
    public const FORMAT = 'eskwela-preset';

    public const VERSION = 1;

    /** Format versions this build can read. */
    public const READS = [1];

    public const MAX_KB = 512;

    /** Scalar settings a preset may carry, with the rule each value must pass on import. */
    public const SETTINGS = [
        'school_name' => 'required|string|max:150',
        'school_address' => 'nullable|string|max:255',
        'school_phone' => 'nullable|string|max:50',
        'school_email' => 'nullable|email|max:150',
        'school_type' => 'nullable|in:public,private',
        'tuition_mode' => 'nullable|in:same,per_level',
        'country_pack' => 'nullable|string|max:10',
        'currency_code' => 'nullable|string|max:3',
        'currency_symbol' => 'nullable|string|max:5',
        'student_no_pattern' => 'nullable|string|max:60',
        'student_no_reset' => 'nullable|in:year,level,never',
        'use_transmutation' => 'nullable|in:0,1',
        'passing_grade' => 'nullable|numeric|between:50,100',
        'grade_scale_show' => 'nullable|in:number,scale,both',
        'honors_with_highest' => 'nullable|numeric|between:0,100',
        'honors_with_high' => 'nullable|numeric|between:0,100',
        'honors_with' => 'nullable|numeric|between:0,100',
        'honors_titles_when' => 'nullable|in:each_period,year_end',
        'honors_top_n' => 'nullable|integer|between:3,100',
        'late_after' => 'nullable|date_format:H:i',
        'attendance_grace_minutes' => 'nullable|integer|between:0,240',
        'notify_absent' => 'nullable|in:0,1',
        'notify_late' => 'nullable|in:0,1',
        'visitor_pass_hours' => 'nullable|integer|between:1,72',
        'library_fine_per_day' => 'nullable|numeric|between:0,10000',
        'library_loan_days' => 'nullable|integer|between:1,365',
        'discount_stacking' => 'nullable|string|max:20|alpha_dash',
        'discount_cap_percent' => 'nullable|numeric|between:0,100',
        'discount_scholarship_stacks' => 'nullable|in:0,1',
        'plan_choice_by_family' => 'nullable|in:0,1',
        'heads_approve_first' => 'nullable|in:0,1',
        'backup_keep_days' => 'nullable|integer|between:1,3650',
        'message_retention_days' => 'nullable|integer|between:1,36500',
        'audit_retention_days' => 'nullable|integer|between:1,36500',
        'notification_retention_days' => 'nullable|integer|between:1,36500',
        'visitor_pass_retention_days' => 'nullable|integer|between:1,36500',
        'privacy_notice' => 'nullable|string|max:5000',
    ];

    /** Top-level keys of the "data" block. */
    private const DATA_KEYS = ['settings', 'grade_scale', 'modules', 'application_documents', 'honors_titles_levels', 'session_templates', 'grade_levels', 'grade_components', 'rooms', 'departments'];

    private const LEVEL_KEYS = ['name', 'department', 'sort_order', 'terms', 'numeric_grades', 'grade_scale', 'passing_grade', 'session_template', 'next', 'honors_top_n', 'tuition', 'weights'];

    /** Wizard steps a preset fills in; they are marked done after an import. */
    public const STEPS = ['school', 'levels', 'rooms', 'subjects', 'fees', 'documents'];

    // ------------------------------------------------------------------ export

    public function export(): array
    {
        $levels = GradeLevel::with('next')->orderBy('sort_order')->get();
        $levelName = $levels->pluck('name', 'id');
        $templates = SessionTemplate::orderBy('id')->get();
        $components = GradeComponent::orderBy('sort_order')->orderBy('id')->get();
        $tuition = Tuition::current();
        $weights = Subject::whereNotNull('grade_level_id')->orderBy('id')->get(['grade_level_id', 'ww_weight', 'pt_weight', 'qa_weight', 'at_weight', 'extra_weights'])
            ->groupBy('grade_level_id')->map->first();

        $settings = [];
        foreach (array_keys(self::SETTINGS) as $k) {
            $settings[$k] = Setting::get($k);
        }

        $data = [
            'settings' => $settings,
            'grade_scale' => self::decode(Setting::get('grade_scale')),
            'modules' => School::modules(),
            'application_documents' => array_map(fn ($d) => ['key' => (string) $d['key'], 'label' => (string) $d['label'], 'required' => (bool) ($d['required'] ?? false)], self::decode(Setting::get('application_documents')) ?? []),
            'honors_titles_levels' => collect(explode(',', (string) Setting::get('honors_titles_levels')))->filter()->map(fn ($id) => $levelName[(int) $id] ?? null)->filter()->values()->all(),
            'session_templates' => $templates->map(fn ($t) => [
                'name' => $t->name, 'day_start' => $t->day_start, 'day_end' => $t->day_end, 'period_minutes' => (int) $t->period_minutes,
                'breaks' => SchoolDay::storeBreaks($t->breaks ?? []), 'is_default' => (bool) $t->is_default,
            ])->all(),
            'grade_levels' => $levels->map(function ($l) use ($templates, $tuition, $weights, $components) {
                $w = $weights[$l->id] ?? null;
                $extra = $w ? (is_array($w->extra_weights) ? $w->extra_weights : (self::decode($w->extra_weights) ?? [])) : [];

                return [
                    'name' => $l->name,
                    'department' => $l->department,
                    'sort_order' => (int) $l->sort_order,
                    'terms' => (int) $l->terms,
                    'numeric_grades' => (bool) $l->numeric_grades,
                    'grade_scale' => is_string($l->grade_scale) ? self::decode($l->grade_scale) : ($l->grade_scale ?: null),
                    'passing_grade' => $l->passing_grade === null ? null : (float) $l->passing_grade,
                    'session_template' => $templates->firstWhere('id', $l->session_template_id)?->name,
                    'next' => $l->next?->name,
                    'honors_top_n' => ($n = Setting::get('honors_top_n_level_'.$l->id)) !== null && $n !== '' ? (int) $n : null,
                    'tuition' => isset($tuition[$l->id]) ? (float) $tuition[$l->id] : null,
                    'weights' => $w ? [
                        'ww' => (int) $w->ww_weight, 'pt' => (int) $w->pt_weight, 'qa' => (int) $w->qa_weight, 'at' => (int) $w->at_weight,
                        'extra' => collect($extra)->mapWithKeys(fn ($v, $key) => [($components->firstWhere('key', $key)?->label ?? $key) => (int) $v])->all(),
                    ] : null,
                ];
            })->all(),
            'grade_components' => $components->map(fn ($c) => ['label' => $c->label, 'level' => $levelName[$c->grade_level_id] ?? null, 'sort_order' => (int) $c->sort_order])->all(),
            'rooms' => Room::orderBy('name')->get()->map(fn ($r) => ['name' => $r->name, 'building' => $r->building, 'capacity' => (int) $r->capacity, 'is_active' => (bool) $r->is_active])->all(),
            'departments' => Department::with('parent')->orderBy('id')->get()->map(fn ($d) => ['name' => $d->name, 'kind' => $d->kind, 'parent' => $d->parent?->name])->all(),
        ];

        $file = [
            'format' => self::FORMAT,
            'format_version' => self::VERSION,
            'app_version' => (string) config('app.version'),
            'exported_at' => now()->toIso8601String(),
            'data' => $data,
        ];
        $file['checksum'] = self::checksum($file);
        AuditLog::record('preset_exported', null, [], ['checksum' => $file['checksum']], 'Saved the school setup as a preset file');

        return $file;
    }

    public function filename(): string
    {
        $slug = Str::slug((string) Setting::get('school_name')) ?: 'school';

        return 'eskwela-preset-'.Str::limit($slug, 40, '').'-'.now()->format('Y-m-d').'.json';
    }

    public static function encode(array $file): string
    {
        return json_encode($file, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /** SHA-256 over the canonical form of everything except the checksum itself. */
    public static function checksum(array $file): string
    {
        unset($file['checksum']);

        return hash('sha256', json_encode(self::canonical($file), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function canonical(mixed $v): mixed
    {
        if (! is_array($v)) {
            return is_int($v) ? (float) $v : $v; // 75 and 75.0 hash the same
        }
        if (! array_is_list($v)) {
            ksort($v);
        }

        return array_map(self::canonical(...), $v);
    }

    private static function decode(?string $json): ?array
    {
        $v = json_decode((string) $json, true);

        return is_array($v) ? $v : null;
    }

    // ------------------------------------------------------------------ import

    /**
     * Read and validate an uploaded preset. Returns the "data" block, or throws a ValidationException
     * with a plain-language reason on the "preset" field.
     */
    public function parse(string $raw): array
    {
        $fail = fn (string $msg) => throw ValidationException::withMessages(['preset' => $msg]);
        if (strlen($raw) > self::MAX_KB * 1024) {
            $fail('This file is too large to be a preset (the limit is '.self::MAX_KB.' KB).');
        }
        try {
            $file = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $fail('This file could not be read. Choose a preset file saved from E-Skwela.');
        }
        if (! is_array($file) || ($file['format'] ?? null) !== self::FORMAT) {
            $fail('This is not an E-Skwela preset file.');
        }
        self::onlyKeys($file, ['format', 'format_version', 'app_version', 'exported_at', 'data', 'checksum'], 'file', $fail);
        if (! is_int($file['format_version'] ?? null) || ! in_array($file['format_version'], self::READS, true)) {
            $fail('This preset was made with a different version of E-Skwela and cannot be loaded here. Update E-Skwela and try again.');
        }
        if (! is_string($file['checksum'] ?? null) || ! hash_equals(self::checksum($file), $file['checksum'])) {
            $fail('This preset file was changed after it was saved, so it cannot be trusted. Save a fresh copy and try again.');
        }
        $data = $file['data'] ?? null;
        if (! is_array($data) || array_is_list($data)) {
            $fail('This preset file has no setup inside.');
        }
        self::onlyKeys($data, self::DATA_KEYS, 'data', $fail);
        if (isset($data['settings'])) {
            if (! is_array($data['settings']) || ($data['settings'] !== [] && array_is_list($data['settings']))) {
                $fail('The settings in this preset are not in the right shape.');
            }
            self::onlyKeys($data['settings'], array_keys(self::SETTINGS), 'settings', $fail);
        }
        foreach (['session_templates' => ['name', 'day_start', 'day_end', 'period_minutes', 'breaks', 'is_default'], 'grade_levels' => self::LEVEL_KEYS,
            'grade_components' => ['label', 'level', 'sort_order'], 'rooms' => ['name', 'building', 'capacity', 'is_active'], 'departments' => ['name', 'kind', 'parent']] as $list => $keys) {
            foreach ((array) ($data[$list] ?? []) as $i => $row) {
                is_array($row) || $fail('Item '.($i + 1)." in {$list} is not in the right shape.");
                self::onlyKeys($row, $keys, $list, $fail);
            }
        }
        foreach ((array) ($data['grade_levels'] ?? []) as $row) {
            if (is_array($row['weights'] ?? null)) {
                self::onlyKeys($row['weights'], ['ww', 'pt', 'qa', 'at', 'extra'], 'weights', $fail);
            }
        }

        $v = Validator::make($data, [
            'settings' => 'sometimes|array',
            'grade_scale' => 'nullable|array|min:2|max:20', 'grade_scale.*' => 'array:min,label,desc', 'grade_scale.*.min' => 'required|numeric|between:0,100', 'grade_scale.*.label' => 'nullable|string|max:12', 'grade_scale.*.desc' => 'nullable|string|max:40',
            'modules' => 'sometimes|array|max:50', 'modules.*' => 'string|in:'.implode(',', array_keys(School::MODULES)),
            'application_documents' => 'sometimes|array|max:20', 'application_documents.*' => 'array:key,label,required', 'application_documents.*.key' => 'nullable|string|max:40', 'application_documents.*.label' => 'required|string|max:80', 'application_documents.*.required' => 'boolean',
            'honors_titles_levels' => 'sometimes|array|max:200', 'honors_titles_levels.*' => 'string|max:60',
            'session_templates' => 'sometimes|array|max:20', 'session_templates.*.name' => 'required|string|max:60', 'session_templates.*.day_start' => 'required|date_format:H:i', 'session_templates.*.day_end' => 'required|date_format:H:i',
            'session_templates.*.period_minutes' => 'required|integer|between:10,240', 'session_templates.*.breaks' => 'nullable|array|max:10', 'session_templates.*.breaks.*' => 'array:label,start_time,duration_minutes,name,start,end',
            // New files: {label, start_time, duration_minutes}; files from before Dec 2026: {name, start, end}.
            'session_templates.*.breaks.*.label' => 'required_without:session_templates.*.breaks.*.name|string|max:40', 'session_templates.*.breaks.*.start_time' => 'required_without:session_templates.*.breaks.*.start|date_format:H:i',
            'session_templates.*.breaks.*.duration_minutes' => 'required_without:session_templates.*.breaks.*.end|integer|between:5,240',
            'session_templates.*.breaks.*.name' => 'sometimes|string|max:40', 'session_templates.*.breaks.*.start' => 'sometimes|date_format:H:i', 'session_templates.*.breaks.*.end' => 'sometimes|date_format:H:i', 'session_templates.*.is_default' => 'boolean',
            'grade_levels' => 'sometimes|array|max:200', 'grade_levels.*.name' => 'required|string|max:40|distinct', 'grade_levels.*.department' => 'required|in:'.implode(',', array_keys(GradeLevel::DEPARTMENTS)),
            'grade_levels.*.sort_order' => 'required|integer|between:0,65535', 'grade_levels.*.terms' => 'required|integer|between:1,6', 'grade_levels.*.numeric_grades' => 'boolean',
            'grade_levels.*.grade_scale' => 'nullable|array|max:20', 'grade_levels.*.grade_scale.*' => 'array:min,label,desc', 'grade_levels.*.grade_scale.*.min' => 'required|numeric|between:0,100', 'grade_levels.*.grade_scale.*.label' => 'nullable|string|max:12', 'grade_levels.*.grade_scale.*.desc' => 'nullable|string|max:40',
            'grade_levels.*.passing_grade' => 'nullable|numeric|between:50,100', 'grade_levels.*.session_template' => 'nullable|string|max:60', 'grade_levels.*.next' => 'nullable|string|max:40',
            'grade_levels.*.honors_top_n' => 'nullable|integer|between:3,100', 'grade_levels.*.tuition' => 'nullable|numeric|between:0,10000000',
            'grade_levels.*.weights' => 'nullable|array', 'grade_levels.*.weights.ww' => 'required_with:grade_levels.*.weights|integer|between:0,100', 'grade_levels.*.weights.pt' => 'required_with:grade_levels.*.weights|integer|between:0,100',
            'grade_levels.*.weights.qa' => 'required_with:grade_levels.*.weights|integer|between:0,100', 'grade_levels.*.weights.at' => 'nullable|integer|between:0,100', 'grade_levels.*.weights.extra' => 'nullable|array|max:10', 'grade_levels.*.weights.extra.*' => 'integer|between:0,100',
            'grade_components' => 'sometimes|array|max:50', 'grade_components.*.label' => 'required|string|max:60', 'grade_components.*.level' => 'nullable|string|max:40', 'grade_components.*.sort_order' => 'nullable|integer|between:0,65535',
            'rooms' => 'sometimes|array|max:500', 'rooms.*.name' => 'required|string|max:40|distinct', 'rooms.*.building' => 'nullable|string|max:80', 'rooms.*.capacity' => 'required|integer|between:1,500', 'rooms.*.is_active' => 'boolean',
            'departments' => 'sometimes|array|max:200', 'departments.*.name' => 'required|string|max:100|distinct', 'departments.*.kind' => 'required|in:'.implode(',', array_keys(Department::KINDS)), 'departments.*.parent' => 'nullable|string|max:100',
        ]);
        if ($v->fails()) {
            $fail('This preset has a value E-Skwela cannot use: '.$v->errors()->first());
        }
        $s = Validator::make($data['settings'] ?? [], array_map(fn ($r) => str_replace('required|', 'sometimes|required|', $r), self::SETTINGS));
        if ($s->fails()) {
            $fail('This preset has a setting E-Skwela cannot use: '.$s->errors()->first());
        }
        if (isset($data['settings']['country_pack']) && ! array_key_exists($data['settings']['country_pack'], CountryPack::all())) {
            $fail('This preset uses a country pack this E-Skwela does not have.');
        }
        foreach ((array) ($data['grade_levels'] ?? []) as $l) {
            if (is_array($l['weights'] ?? null) && array_sum([$l['weights']['ww'], $l['weights']['pt'], $l['weights']['qa'], $l['weights']['at'] ?? 0, ...array_values($l['weights']['extra'] ?? [])]) !== 100) {
                $fail("The grade weights for {$l['name']} do not add up to 100%.");
            }
        }

        return $data;
    }

    private static function onlyKeys(array $row, array $allowed, string $where, callable $fail): void
    {
        $unknown = array_diff(array_map('strval', array_keys($row)), $allowed);
        if ($unknown) {
            $fail('This preset has something E-Skwela does not recognise ('.Str::limit(implode(', ', $unknown), 60).' in '.$where.'), so it was not loaded.');
        }
    }

    /**
     * What an import would change, in plain words. Nothing is deleted by an import, so only additions
     * and changes are listed. @return list<array{area: string, label: string, from: ?string, to: string}>
     */
    public function diff(array $data): array
    {
        $rows = [];
        $add = function (string $area, string $label, ?string $from, string $to) use (&$rows) {
            $rows[] = compact('area', 'label', 'from', 'to');
        };
        $show = fn ($v) => $v === null || $v === '' ? '(blank)' : Str::limit((string) $v, 80);
        foreach ($data['settings'] ?? [] as $k => $v) {
            if ((string) Setting::get($k) !== (string) $v) {
                $add('Settings', Str::headline($k), $show(Setting::get($k)), $show($v));
            }
        }
        if (isset($data['grade_scale']) && self::decode(Setting::get('grade_scale')) != $data['grade_scale']) {
            $add('Grading', 'Grading scale', null, count($data['grade_scale']).' bands');
        }
        if (isset($data['modules']) && collect(School::modules())->sort()->values()->all() !== collect($data['modules'])->sort()->values()->all()) {
            $add('Modules', 'Turned on', implode(', ', School::modules()) ?: '(none)', implode(', ', $data['modules']) ?: '(none)');
        }
        if (isset($data['application_documents']) && collect(self::decode(Setting::get('application_documents')) ?? [])->pluck('label')->all() !== collect($data['application_documents'])->pluck('label')->all()) {
            $add('Admission', 'Documents families submit', null, collect($data['application_documents'])->pluck('label')->implode(', ') ?: '(none)');
        }
        $lists = [
            'session_templates' => ['Class schedules', SessionTemplate::pluck('name')],
            'grade_levels' => ['Grade levels', GradeLevel::pluck('name')],
            'rooms' => ['Rooms', Room::pluck('name')],
            'departments' => ['Departments', Department::pluck('name')],
            'grade_components' => ['Grade categories', GradeComponent::pluck('label')],
        ];
        foreach ($lists as $key => [$area, $have]) {
            $names = collect($data[$key] ?? [])->pluck($key === 'grade_components' ? 'label' : 'name');
            $new = $names->diff($have);
            $existing = $names->intersect($have);
            if ($new->isNotEmpty()) {
                $add($area, 'Add '.$new->count(), null, Str::limit($new->implode(', '), 160));
            }
            if ($existing->isNotEmpty()) {
                $add($area, 'Update '.$existing->count().' to match the file', null, Str::limit($existing->implode(', '), 160));
            }
        }

        return $rows;
    }

    /** Apply a validated preset in one transaction; returns how many things it wrote. */
    public function apply(array $data, string $checksum = ''): void
    {
        DB::transaction(function () use ($data) {
            foreach ($data['settings'] ?? [] as $k => $v) {
                Setting::put($k, $v === null ? null : (string) $v);
            }
            if (array_key_exists('grade_scale', $data)) {
                Setting::put('grade_scale', $data['grade_scale'] ? json_encode($data['grade_scale']) : '');
            }
            if (isset($data['modules'])) {
                Setting::put('modules', json_encode(array_values($data['modules'])));
            }
            if (isset($data['application_documents'])) {
                Setting::put('application_documents', json_encode(array_values($data['application_documents'])));
            }
            $templates = [];
            foreach ($data['session_templates'] ?? [] as $t) {
                $templates[$t['name']] = SessionTemplate::updateOrCreate(['name' => $t['name']], [
                    'day_start' => $t['day_start'], 'day_end' => $t['day_end'], 'period_minutes' => $t['period_minutes'], 'breaks' => SchoolDay::storeBreaks($t['breaks'] ?? []), 'is_default' => (bool) ($t['is_default'] ?? false),
                ])->id;
            }
            if (collect($data['session_templates'] ?? [])->contains('is_default', true)) {
                $default = collect($data['session_templates'])->firstWhere('is_default', true)['name'];
                SessionTemplate::where('name', '!=', $default)->where('is_default', true)->get()->each->update(['is_default' => false]);
            }
            foreach ($data['grade_levels'] ?? [] as $l) {
                GradeLevel::updateOrCreate(['name' => $l['name']], [
                    'department' => $l['department'], 'sort_order' => $l['sort_order'], 'terms' => $l['terms'], 'numeric_grades' => (bool) ($l['numeric_grades'] ?? true),
                    'grade_scale' => $l['grade_scale'] ?: null, 'passing_grade' => $l['passing_grade'] ?? null,
                    'session_template_id' => isset($l['session_template']) ? ($templates[$l['session_template']] ?? SessionTemplate::where('name', $l['session_template'])->value('id')) : null,
                ]);
            }
            $levelIds = GradeLevel::pluck('id', 'name');
            foreach ($data['grade_levels'] ?? [] as $l) {
                GradeLevel::whereKey($levelIds[$l['name']])->first()->update(['next_grade_level_id' => isset($l['next']) ? ($levelIds[$l['next']] ?? null) : null]);
                if (array_key_exists('honors_top_n', $l)) {
                    Setting::put('honors_top_n_level_'.$levelIds[$l['name']], $l['honors_top_n'] === null ? '' : (string) $l['honors_top_n']);
                }
            }
            if (isset($data['honors_titles_levels'])) {
                Setting::put('honors_titles_levels', collect($data['honors_titles_levels'])->map(fn ($n) => $levelIds[$n] ?? null)->filter()->implode(','));
            }
            foreach ($data['grade_components'] ?? [] as $i => $c) {
                $level = isset($c['level']) ? ($levelIds[$c['level']] ?? null) : null;
                $comp = GradeComponent::where('label', $c['label'])->where('grade_level_id', $level)->first();
                if ($comp) {
                    $comp->update(['sort_order' => $c['sort_order'] ?? $i]);
                } else {
                    $comp = GradeComponent::create(['key' => 'tmp'.Str::random(5), 'label' => $c['label'], 'grade_level_id' => $level, 'sort_order' => $c['sort_order'] ?? $i]);
                    $comp->update(['key' => 'c'.$comp->id]);
                }
            }
            GradeComponents::flush();
            $compKeys = GradeComponent::pluck('key', 'label');
            foreach ($data['grade_levels'] ?? [] as $l) {
                if (is_array($l['weights'] ?? null)) {
                    $w = $l['weights'];
                    $extra = collect($w['extra'] ?? [])->mapWithKeys(fn ($v, $label) => [($compKeys[$label] ?? null) => (int) $v])->filter(fn ($v, $k) => $k !== '')->all();
                    Subject::where('grade_level_id', $levelIds[$l['name']])->update([
                        'ww_weight' => $w['ww'], 'pt_weight' => $w['pt'], 'qa_weight' => $w['qa'], 'at_weight' => $w['at'] ?? 0, 'extra_weights' => $extra ? json_encode($extra) : null,
                    ]);
                }
            }
            foreach ($data['rooms'] ?? [] as $r) {
                Room::updateOrCreate(['name' => $r['name']], ['building' => $r['building'] ?? null, 'capacity' => $r['capacity'], 'is_active' => (bool) ($r['is_active'] ?? true)]);
            }
            foreach ($data['departments'] ?? [] as $d) {
                Department::updateOrCreate(['name' => $d['name']], ['kind' => $d['kind']]);
            }
            $deptIds = Department::pluck('id', 'name');
            foreach ($data['departments'] ?? [] as $d) {
                $parent = isset($d['parent']) ? ($deptIds[$d['parent']] ?? null) : null;
                Department::whereKey($deptIds[$d['name']])->first()->update(['parent_id' => $parent === $deptIds[$d['name']] ? null : $parent]);
            }
            $type = $data['settings']['school_type'] ?? null;
            $perLevel = collect($data['grade_levels'] ?? [])->filter(fn ($l) => isset($l['tuition']))->mapWithKeys(fn ($l) => [$levelIds[$l['name']] => (float) $l['tuition']])->all();
            if (SchoolYear::current() && ($type === 'public' || $perLevel)) {
                Tuition::save($type ?: (string) Setting::get('school_type'), 'per_level', null, $perLevel);
                Setting::put('tuition_mode', $data['settings']['tuition_mode'] ?? (string) Setting::get('tuition_mode'));
            }
            self::markDone(self::STEPS);
        });
        AuditLog::record('preset_imported', null, [], ['checksum' => $checksum, 'grade_levels' => count($data['grade_levels'] ?? []), 'settings' => count($data['settings'] ?? [])], 'Loaded a setup preset file');
    }

    // ------------------------------------------------------------------ wizard progress

    /** @return list<string> wizard steps saved at least once (or filled by a preset) */
    public static function done(): array
    {
        return self::decode(Setting::get('setup_steps_done')) ?? [];
    }

    public static function markDone(array $steps): void
    {
        $all = array_values(array_unique([...self::done(), ...$steps]));
        if ($all !== self::done()) {
            Setting::put('setup_steps_done', json_encode($all));
        }
    }
}
