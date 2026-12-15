<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Score;
use App\Models\Submission;
use App\Support\LiveReports;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quizzes: GIFT import/export (Moodle's plain-text question format) and automatic grading.
 *
 * Question data by type:
 *  mc / multi : ['options' => [['text', 'weight' (percent, may be negative), 'feedback'], ...]]
 *  tf         : ['answer' => bool, 'feedback_true', 'feedback_false']
 *  short      : ['answers' => [['text', 'weight'], ...]]            (not case-sensitive)
 *  numeric    : ['answers' => [['value', 'tolerance', 'weight'], ...]]
 *  matching   : ['pairs' => [['left', 'right'], ...]]
 *  essay      : []                                                   (teacher gives the points)
 */
class Quiz
{
    // ------------------------------------------------------------------ GIFT import

    /** @return array<int, array{type: string, title: ?string, text: string, data: array, feedback: ?string}> */
    public static function parseGift(string $gift): array
    {
        $gift = str_replace(["\r\n", "\r"], "\n", $gift);
        // Drop comment lines and $CATEGORY lines.
        $lines = array_filter(explode("\n", $gift), fn ($l) => ! preg_match('~^\s*\$CATEGORY:~', $l) && (! preg_match('~^\s*//~', $l) || preg_match('~^\s*//\s*\[keep-order\]\s*$~', $l)));
        $blocks = preg_split("/\n\s*\n/", trim(implode("\n", $lines)));
        $out = [];
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $keep = (bool) preg_match('~^\s*//\s*\[keep-order\]\s*$~m', $block);
            $block = trim(implode("\n", array_filter(explode("\n", $block), fn ($l) => ! preg_match('~^\s*//~', $l))));
            if ($block === '') {
                continue;
            }
            if ($q = self::parseGiftQuestion($block)) {
                if ($keep && in_array($q['type'], ['mc', 'multi'], true)) {
                    $q['data']['keep_order'] = true;
                }
                $out[] = $q;
            }
        }

        return $out;
    }

    public static function parseGiftWithParts(string $gift): array
    {
        $gift = str_replace(["\r\n", "\r"], "\n", $gift);
        $chunks = preg_split('/^[ \t]*\$CATEGORY:(.*)$/m', $gift, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = [];
        $part = null;
        foreach ($chunks as $i => $chunk) {
            if ($i % 2 === 1) {
                $part = self::categoryName($chunk);

                continue;
            }
            foreach (self::parseGift($chunk) as $q) {
                $out[] = ['question' => $q, 'part' => $part];
            }
        }

        return $out;
    }

    public static function previewGift(string $gift, ?string $part = null): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $gift));
        $blocks = [];
        $cur = null;
        $group = 0;
        $flush = function () use (&$cur, &$blocks) {
            if ($cur !== null && trim(implode("\n", $cur['lines'])) !== '') {
                $blocks[] = $cur;
            }
            $cur = null;
        };
        foreach ($lines as $i => $line) {
            if (preg_match('/^[ \t]*\$CATEGORY:(.*)$/', $line, $m)) {
                $flush();
                $part = self::categoryName($m[1]);
                $group++;

                continue;
            }
            if (trim($line) === '') {
                $flush();

                continue;
            }
            $cur ??= ['line' => null, 'lines' => [], 'part' => $part, 'group' => $group];
            $cur['line'] ??= preg_match('~^\s*//~', $line) ? null : $i + 1;
            $cur['lines'][] = $line;
        }
        $flush();
        $out = [];
        foreach ($blocks as $b) {
            $source = implode("\n", $b['lines']);
            $body = trim(implode("\n", array_filter($b['lines'], fn ($l) => ! preg_match('~^\s*//~', $l))));
            if ($body === '') {
                continue;
            }
            $parsed = self::parseGift($source);
            $q = count($parsed) === 1 ? $parsed[0] : null;
            $out[] = ['line' => $b['line'], 'source' => $source, 'part' => $b['part'], 'group' => $b['group'], 'question' => $q, 'problem' => self::giftProblem($body, $q)];
        }

        return $out;
    }

    private static function giftProblem(string $body, ?array $q): ?string
    {
        $stripped = preg_replace('/^::.*?::/s', '', $body);
        $open = self::findUnescaped($stripped, '{');
        if ($open === null) {
            if (self::findUnescaped($stripped, '}') !== null) {
                return 'stray_close';
            }
            if (preg_match('/^\s*[=~]|\s~\S/m', $stripped)) {
                return 'no_open';
            }
        } elseif (self::findUnescaped($stripped, '}', $open) === null) {
            return 'no_close';
        } elseif (self::findUnescaped($stripped, '{', $open + 1) !== null) {
            return 'two_blocks';
        }
        if ($q === null) {
            return 'unreadable';
        }
        if (trim($q['text']) === '' || trim($q['text']) === '_____') {
            return 'no_text';
        }
        $d = $q['data'];
        if (in_array($q['type'], ['mc', 'multi'], true)) {
            if (collect($d['options'])->contains(fn ($o) => trim($o['text']) === '')) {
                return 'empty_choice';
            }
            if (count($d['options']) < 2) {
                return 'one_choice';
            }
            if (! collect($d['options'])->contains(fn ($o) => $o['weight'] > 0)) {
                return 'no_correct';
            }
        }
        if ($q['type'] === 'short' && collect($d['answers'])->contains(fn ($a) => trim($a['text']) === '')) {
            return 'empty_choice';
        }
        if ($q['type'] === 'numeric' && ! $d['answers']) {
            return 'bad_number';
        }
        if ($q['type'] === 'matching') {
            if (collect($d['pairs'])->contains(fn ($p) => $p['left'] === '' || $p['right'] === '')) {
                return 'empty_pair';
            }
            if (count($d['pairs']) < 2) {
                return 'few_pairs';
            }
        }

        return null;
    }

    private static function categoryName(string $raw): string
    {
        $name = trim($raw);
        if (preg_match('~^(\$course\$|\$system\$|\$module\$|top)/~', $name)) {
            $segments = explode('/', $name);
            $name = (string) end($segments);
        }
        $name = trim(self::unescape($name));

        return preg_match('/^part\s*\d+$/i', $name) ? '' : $name;
    }

    private static function parseGiftQuestion(string $b): ?array
    {
        $title = null;
        if (preg_match('/^::(.*?)::/s', $b, $m)) {
            $title = self::unescape(trim($m[1]));
            $b = substr($b, strlen($m[0]));
        }
        $b = preg_replace('/^\[(html|moodle|plain|markdown)\]/i', '', trim($b));
        $open = self::findUnescaped($b, '{');
        if ($open === null) {
            return ['type' => 'essay', 'title' => $title, 'text' => self::unescape(trim($b)), 'data' => [], 'feedback' => null]; // description-only: treat as essay prompt
        }
        $close = self::findUnescaped($b, '}', $open);
        if ($close === null) {
            return null;
        }
        $text = trim(substr($b, 0, $open).' '.($close + 1 < strlen($b) ? '_____ '.substr($b, $close + 1) : ''));
        $text = trim(preg_replace('/\s+_____\s*$/', '', $text));
        $ans = trim(substr($b, $open + 1, $close - $open - 1));
        $q = ['title' => $title, 'text' => self::unescape($text), 'feedback' => null];

        // General feedback: ####...
        if (($p = strpos($ans, '####')) !== false) {
            $q['feedback'] = self::unescape(trim(substr($ans, $p + 4)));
            $ans = trim(substr($ans, 0, $p));
        }

        if ($ans === '') {
            return $q + ['type' => 'essay', 'data' => []];
        }
        if (preg_match('/^(T|TRUE|F|FALSE)\b(.*)$/is', $ans, $m)) {
            $fb = self::splitTokens($m[2], '#');

            return $q + ['type' => 'tf', 'data' => ['answer' => in_array(strtoupper($m[1]), ['T', 'TRUE'], true), 'feedback_wrong' => isset($fb[1]) ? self::unescape(trim($fb[1])) : null, 'feedback_right' => isset($fb[2]) ? self::unescape(trim($fb[2])) : null]];
        }
        if (str_starts_with($ans, '#')) {
            $answers = [];
            foreach (self::answerTokens(substr($ans, 1), true) as [$mark, $weight, $body, $fb]) {
                $body = trim($body);
                if (preg_match('/^(-?[\d.]+)\.\.(-?[\d.]+)$/', $body, $r)) {
                    $answers[] = ['value' => ((float) $r[1] + (float) $r[2]) / 2, 'tolerance' => abs((float) $r[2] - (float) $r[1]) / 2, 'weight' => $weight];
                } elseif (preg_match('/^(-?[\d.]+)(?::([\d.]+))?$/', $body, $r)) {
                    $answers[] = ['value' => (float) $r[1], 'tolerance' => (float) ($r[2] ?? 0), 'weight' => $weight];
                }
            }

            return $q + ['type' => 'numeric', 'data' => ['answers' => $answers]];
        }
        $tokens = self::answerTokens($ans);
        if ($tokens && collect($tokens)->every(fn ($t) => $t[0] === '=' && str_contains($t[2], '->'))) {
            $pairs = array_map(fn ($t) => array_map(fn ($s) => self::unescape(trim($s)), explode('->', $t[2], 2)), $tokens);

            return $q + ['type' => 'matching', 'data' => ['pairs' => array_map(fn ($p) => ['left' => $p[0], 'right' => $p[1]], $pairs)]];
        }
        $hasWrong = collect($tokens)->contains(fn ($t) => $t[0] === '~');
        if (! $hasWrong) {
            return $q + ['type' => 'short', 'data' => ['answers' => array_map(fn ($t) => ['text' => self::unescape(trim($t[2])), 'weight' => $t[1]], $tokens)]];
        }
        $options = array_map(fn ($t) => ['text' => self::unescape(trim($t[2])), 'weight' => $t[1], 'feedback' => $t[3] !== null ? self::unescape(trim($t[3])) : null], $tokens);
        $full = collect($options)->where('weight', 100)->count();
        $partial = collect($options)->contains(fn ($o) => $o['weight'] > 0 && $o['weight'] < 100);
        if (! $partial && $full >= 1) {
            // Like Moodle: several "=" answers means any one of them is right (still pick one).
            return $q + ['type' => 'mc', 'data' => ['options' => $options, 'any_correct' => $full > 1]];
        }

        return $q + ['type' => 'multi', 'data' => ['options' => $options]];
    }

    /** Split "=a ~b ~%50%c#fb" into [mark, weight, body, feedback]. */
    private static function answerTokens(string $s, bool $numeric = false): array
    {
        $out = [];
        $len = strlen($s);
        $cur = null;
        for ($i = 0; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\' && $i + 1 < $len) {
                if ($cur !== null) {
                    $cur[2] .= $c.$s[$i + 1];
                }
                $i++;

                continue;
            }
            if ($c === '=' || $c === '~') {
                // '=' inside a matching answer "a -> b" is never a separator before '->'; treat = / ~ as new answer.
                if ($cur !== null) {
                    $out[] = $cur;
                }
                $cur = [$c, $c === '=' ? 100 : 0, '', null];

                continue;
            }
            if ($cur === null) {
                if ($numeric && trim($c) !== '') {
                    $cur = ['=', 100, '', null];
                } else {
                    continue;
                }
            }
            $cur[2] .= $c;
        }
        if ($cur !== null) {
            $out[] = $cur;
        }
        foreach ($out as &$t) {
            if (preg_match('/^\s*%(-?[\d.]+)%(.*)$/s', $t[2], $m)) {
                $t[1] = (float) $m[1];
                $t[2] = $m[2];
            }
            $parts = self::splitTokens($t[2], '#');
            $t[2] = $parts[0];
            $t[3] = $parts[1] ?? null;
        }

        return $out;
    }

    private static function splitTokens(string $s, string $sep): array
    {
        $parts = [''];
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            if ($s[$i] === '\\' && $i + 1 < $n) {
                $parts[count($parts) - 1] .= $s[$i].$s[++$i];
            } elseif ($s[$i] === $sep) {
                $parts[] = '';
            } else {
                $parts[count($parts) - 1] .= $s[$i];
            }
        }

        return $parts;
    }

    private static function findUnescaped(string $s, string $ch, int $from = 0): ?int
    {
        for ($i = $from, $n = strlen($s); $i < $n; $i++) {
            if ($s[$i] === '\\') {
                $i++;
            } elseif ($s[$i] === $ch) {
                return $i;
            }
        }

        return null;
    }

    private static function unescape(string $s): string
    {
        return preg_replace('/\\\\([~=#{}:\\\\])/', '$1', str_replace('\n', "\n", $s));
    }

    private static function esc(string $s): string
    {
        return addcslashes($s, '~=#{}:\\');
    }

    // ------------------------------------------------------------------ GIFT export

    public static function toGift(Assignment $a): string
    {
        $out = ['// '.$a->title.' – exported from E-Skwela', ''];
        $withParts = self::hasParts($a);
        foreach (self::groups($a, $a->questions) as $g) {
            if ($withParts) {
                $out[] = '$CATEGORY: '.str_replace(["\n", "\r"], ' ', $g['name'] !== '' ? $g['name'] : __('quizparts.part_n', ['n' => $g['index'] + 1], 'en'));
                if ($g['instructions'] !== '') {
                    $out[] = '// '.str_replace(["\r\n", "\n", "\r"], ' ', $g['instructions']);
                }
                $out[] = '';
            }
            foreach ($g['questions'] as $q) {
                $out = array_merge($out, self::giftQuestion($q));
            }
        }

        return implode("\n", $out);
    }

    private static function giftQuestion(QuizQuestion $q): array
    {
        $out = [];
        $head = ($q->title ? '::'.self::esc($q->title).':: ' : '').self::esc($q->text).' ';
        $d = $q->data;
        $body = match ($q->type) {
            'mc', 'multi' => implode(' ', array_map(fn ($o) => ($q->type === 'mc' && $o['weight'] == 100 ? '=' : '~'.($q->type === 'multi' || ($o['weight'] != 0 && $o['weight'] != 100) ? '%'.rtrim(rtrim(number_format($o['weight'], 5, '.', ''), '0'), '.').'%' : ''))
                .self::esc($o['text']).(! empty($o['feedback']) ? '#'.self::esc($o['feedback']) : ''), $d['options'] ?? [])),
            'tf' => ($d['answer'] ? 'TRUE' : 'FALSE'),
            'short' => implode(' ', array_map(fn ($x) => '='.(($x['weight'] ?? 100) != 100 ? '%'.$x['weight'].'%' : '').self::esc($x['text']), $d['answers'] ?? [])),
            'numeric' => '#'.implode(' ', array_map(fn ($x) => '='.(($x['weight'] ?? 100) != 100 ? '%'.$x['weight'].'%' : '').$x['value'].($x['tolerance'] ? ':'.$x['tolerance'] : ''), $d['answers'] ?? [])),
            'matching' => implode(' ', array_map(fn ($p) => '='.self::esc($p['left']).' -> '.self::esc($p['right']), $d['pairs'] ?? [])),
            default => '',
        };
        $fb = $q->feedback ? ' ####'.self::esc($q->feedback) : '';
        if (in_array($q->type, ['mc', 'multi'], true) && ! empty($d['keep_order'])) {
            $out[] = '// [keep-order]';
        }
        $out[] = $head.'{'.($body !== '' ? ' '.$body : '').$fb.($body !== '' ? ' ' : '').'}';
        $out[] = '';

        return $out;
    }

    public static function partList(Assignment $a): array
    {
        $parts = [];
        foreach ((array) ($a->quiz_parts ?? []) as $p) {
            if (is_array($p)) {
                $parts[] = ['name' => trim((string) ($p['name'] ?? '')), 'instructions' => trim((string) ($p['instructions'] ?? ''))];
            }
        }

        return $parts ?: [['name' => '', 'instructions' => '']];
    }

    public static function hasParts(Assignment $a): bool
    {
        return ! empty($a->quiz_parts);
    }

    public static function partLabel(int $index, string $name): string
    {
        $base = __('quizparts.part_n', ['n' => $index + 1]);

        return $name === '' ? $base : $base.': '.$name;
    }

    public static function groups(Assignment $a, Collection $questions): array
    {
        $list = self::partList($a);
        $last = count($list) - 1;
        $groups = [];
        foreach ($list as $i => $p) {
            $groups[$i] = $p + ['index' => $i, 'label' => self::partLabel($i, $p['name']), 'questions' => collect()];
        }
        foreach ($questions as $q) {
            $groups[min(max(0, (int) $q->part), $last)]['questions']->push($q);
        }

        return $groups;
    }

    public static function newOrder(Assignment $a, Collection $questions): array
    {
        return collect(self::groups($a, $questions))
            ->flatMap(fn ($g) => $a->shuffle_questions ? $g['questions']->pluck('id')->shuffle()->all() : $g['questions']->pluck('id')->all())
            ->values()->all();
    }

    public static function partScores(Assignment $a, Collection $questions, ?array $marks): array
    {
        return array_map(fn ($g) => [
            'label' => $g['label'],
            'earned' => round((float) $g['questions']->sum(fn ($q) => (float) ($marks[$q->id] ?? 0)), 2),
            'total' => round((float) $g['questions']->sum('points'), 2),
            'pending' => $g['questions']->contains(fn ($q) => ($marks[$q->id] ?? null) === null),
        ], array_values(array_filter(self::groups($a, $questions), fn ($g) => $g['questions']->isNotEmpty())));
    }

    // ------------------------------------------------------------------ grading

    /** Points earned for one answer (null = needs the teacher, e.g. essays). */
    public static function mark(QuizQuestion $q, mixed $answer): ?float
    {
        $d = $q->data;
        $pts = (float) $q->points;
        if (self::blank($answer)) {
            return 0.0;
        }
        $frac = match ($q->type) {
            'mc' => is_numeric($answer) ? (float) (($d['options'][(int) $answer]['weight'] ?? 0) / 100) : 0,
            'multi' => self::markMulti($d, collect((array) $answer)->reject(fn ($i) => self::blank($i) || ! is_numeric($i))->map(fn ($i) => (int) $i)->unique()->values()->all()),
            'tf' => (filter_var($answer, FILTER_VALIDATE_BOOLEAN) === (bool) $d['answer']) ? 1 : 0,
            'short' => (float) (collect($d['answers'] ?? [])->filter(fn ($x) => trim((string) $x['text']) !== '' && Str::lower(trim((string) $x['text'])) === Str::lower(trim((string) $answer)))->max('weight') ?? 0) / 100,
            'numeric' => is_numeric($answer) ? (float) (collect($d['answers'] ?? [])->filter(fn ($x) => abs((float) $answer - (float) $x['value']) <= (float) $x['tolerance'] + 1e-9)->max('weight') ?? 0) / 100 : 0,
            'matching' => ($n = count($d['pairs'] ?? [])) && is_array($answer) ? collect($d['pairs'])->filter(fn ($p, $i) => ! self::blank($answer[$i] ?? null) && ($answer[$i] ?? null) === $p['right'])->count() / $n : 0,
            default => null,
        };

        return $frac === null ? null : round(min(1, $frac) * $pts, 2);
    }

    public static function blank(mixed $answer): bool
    {
        if (is_array($answer)) {
            return collect($answer)->every(fn ($v) => self::blank($v));
        }

        return $answer === null || (is_string($answer) && trim($answer) === '');
    }

    private static function markMulti(array $d, array $picked): float
    {
        if ($picked === []) {
            return 0;
        }
        if (! empty($d['all_or_nothing'])) {
            $right = collect($d['options'] ?? [])->filter(fn ($o) => $o['weight'] > 0)->keys()->sort()->values()->all();

            return collect($picked)->sort()->values()->all() === $right ? 1 : 0;
        }

        return max(0, array_sum(array_map(fn ($i) => (float) ($d['options'][$i]['weight'] ?? 0), $picked)) / 100);
    }

    /** Grade a finished attempt; then copy the best score to the submission and the gradebook. */
    public static function finish(QuizAttempt $attempt): QuizAttempt
    {
        $a = $attempt->assignment;
        $questions = $a->questions()->get()->keyBy('id');
        $marks = [];
        $review = false;
        foreach ($questions as $id => $q) {
            $m = self::mark($q, $attempt->answers[$id] ?? null);
            $review = $review || $m === null;
            $marks[$id] = $m;
        }
        $attempt->update(['marks' => $marks, 'needs_review' => $review, 'finished_at' => $attempt->finished_at ?? now(), 'score' => self::scale($a, array_sum(array_filter($marks)))]);
        self::syncBest($a, $attempt->student_id);

        return $attempt;
    }

    /** Raw quiz points → the assignment's points (e.g. 12 of 15 questions → 16 of 20). */
    public static function scale(Assignment $a, float $raw): float
    {
        $total = (float) $a->questions()->sum('points');

        return $total > 0 ? round($raw / $total * (float) $a->max_score, 2) : 0;
    }

    /**
     * Which score counts when a student takes a quiz more than once (the quiz's "attempt grading" rule).
     * Returns [score|null, needs review, label], or null when nothing is finished.
     */
    public static function chosenScore(Assignment $a, Collection $finished): ?array
    {
        if ($finished->isEmpty()) {
            return null;
        }
        $finished = $finished->sortBy('attempt_no')->values();
        switch ($a->attempt_grading ?: 'highest') {
            case 'average':
                $review = $finished->contains(fn ($t) => (bool) $t->needs_review);

                return [$review ? null : round((float) $finished->avg('score'), 2), $review, 'Average of '.$finished->count().' '.Str::plural('attempt', $finished->count())];
            case 'latest':
                $pick = $finished->last();
                break;
            case 'first':
                $pick = $finished->first();
                break;
            default:
                $pick = $finished->sortByDesc('score')->first();
        }

        return [$pick->needs_review ? null : $pick->score, (bool) $pick->needs_review, 'Quiz attempt '.$pick->attempt_no];
    }

    public static function syncBest(Assignment $a, int $studentId): void
    {
        $finished = QuizAttempt::with('student')->where('assignment_id', $a->id)->where('student_id', $studentId)->whereNotNull('finished_at')->get();
        $chosen = self::chosenScore($a, $finished);
        if (! $chosen) {
            return;
        }
        [$score, $review, $label] = $chosen;
        $last = $finished->sortBy('attempt_no')->last();
        DB::transaction(function () use ($a, $studentId, $score, $review, $label, $last) {
            $sub = Submission::firstOrNew(['assignment_id' => $a->id, 'student_id' => $studentId]);
            $sub->fill(['body' => $label, 'submitted_at' => $last->finished_at, 'score' => $score])->save();
            if (! $review) {
                LiveReports::send($last->student, $a->title.' (quiz)', $score.'/'.$a->max_score);
            }
            if ($a->assessment_id && ! $review && ! $a->classSubject->isLocked((int) $a->term)) {
                Score::updateOrCreate(['assessment_id' => $a->assessment_id, 'student_id' => $studentId], ['score' => $score]);
            }
        });
    }

    /** When the student may start the next attempt (null = now). */
    public static function nextAttemptAt(Assignment $a, Collection $attempts): ?Carbon
    {
        $last = $attempts->whereNotNull('finished_at')->sortBy('finished_at')->last();
        if (! $a->attempt_cooldown || ! $last) {
            return null;
        }
        $at = $last->finished_at->copy()->addMinutes((int) $a->attempt_cooldown);

        return $at->isFuture() ? Carbon::instance($at) : null;
    }
}
