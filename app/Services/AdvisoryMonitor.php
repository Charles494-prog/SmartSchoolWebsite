<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Section;
use App\Models\Setting;
use Illuminate\Support\Collection;

class AdvisoryMonitor
{
    public const LATE_DAYS = 5;

    public static function rule(): array
    {
        return ['absent' => max(1, (int) Setting::get('ew_absences')), 'late' => self::LATE_DAYS];
    }

    public static function needsAttention(int $absentDays, int $lateDays, ?array $rule = null): bool
    {
        $rule ??= self::rule();

        return $absentDays >= $rule['absent'] || $lateDays >= $rule['late'];
    }

    public static function sort(Collection $rows): Collection
    {
        return $rows->sort(fn ($a, $b) => [$b['attention'], $b['absent_days'], $b['late_days'], $a['name']] <=> [$a['attention'], $a['absent_days'], $a['late_days'], $b['name']])->values();
    }

    public static function defaultSection(Collection $sections, int $userId, int $days): ?Section
    {
        $own = $sections->where('adviser_id', $userId);
        $pool = $own->isNotEmpty() ? $own : $sections;
        $active = AttendanceRecord::whereIn('section_id', $pool->pluck('id'))->whereNotNull('class_subject_id')
            ->where('date', '>=', today()->subDays($days)->toDateString())->distinct()->pluck('section_id')->all();

        return $pool->sortBy(fn ($s) => [in_array($s->id, $active) ? 0 : 1, $s->label()])->first();
    }

    public function build(Section $section, int $days): array
    {
        $rule = self::rule();
        $subjects = $section->classSubjects()->with('subject')->get()->sortBy('subject.name')->values();
        $names = $subjects->mapWithKeys(fn ($c) => [$c->id => $c->subject?->name ?? '—']);
        $from = today()->subDays($days)->toDateString();
        $base = AttendanceRecord::where('section_id', $section->id)->whereNotNull('class_subject_id')->where('date', '>=', $from);
        $taken = (clone $base)->exists();
        $records = (clone $base)->whereIn('status', ['absent', 'late'])->orderBy('date')
            ->get(['student_id', 'class_subject_id', 'status', 'date'])->groupBy('student_id');

        $rows = $section->enrollments()->with('student')->get()->pluck('student')->filter()->map(function ($s) use ($records, $rule, $names) {
            $mine = $records->get($s->id, collect());
            $absent = $mine->where('status', 'absent');
            $late = $mine->where('status', 'late');
            $absentDays = $absent->pluck('date')->map->toDateString()->unique()->count();
            $lateDays = $late->pluck('date')->map->toDateString()->unique()->count();
            $cells = $mine->groupBy('class_subject_id')->map(fn ($g) => [
                'absent' => $g->where('status', 'absent')->count(),
                'late' => $g->where('status', 'late')->count(),
                'dates' => $g->map(fn ($r) => ['date' => $r->date, 'status' => $r->status])->values(),
            ]);
            $attention = self::needsAttention($absentDays, $lateDays, $rule);
            $top = fn ($status) => $cells->filter(fn ($c) => $c[$status] > 0)->sortByDesc($status)->keys()->take(2)->map(fn ($id) => $names[$id] ?? '—')->values()->all();
            $reason = null;
            if ($attention) {
                $reason = $absentDays >= $rule['absent']
                    ? trans_choice('advisory.reason_absent', $absentDays, ['subjects' => implode(' & ', $top('absent'))])
                    : trans_choice('advisory.reason_late', $lateDays, ['subjects' => implode(' & ', $top('late'))]);
            }

            return ['student' => $s, 'name' => $s->last_name.' '.$s->first_name, 'absent_days' => $absentDays, 'late_days' => $lateDays,
                'absent' => $absent->count(), 'late' => $late->count(), 'cells' => $cells, 'attention' => $attention,
                'by' => $attention ? ($absentDays >= $rule['absent'] ? 'absent' : 'late') : null, 'reason' => $reason];
        });

        $rows = self::sort($rows);
        $flagged = $rows->where('attention', true);

        return ['rows' => $rows, 'subjects' => $subjects, 'taken' => $taken, 'rule' => $rule,
            'attention' => $flagged->count(), 'main' => $flagged->where('by', 'absent')->count() >= $flagged->where('by', 'late')->count() ? 'absent' : 'late'];
    }
}
