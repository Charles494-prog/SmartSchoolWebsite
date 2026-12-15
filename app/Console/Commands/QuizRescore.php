<?php

namespace App\Console\Commands;

use App\Models\QuizAttempt;
use App\Services\Quiz;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class QuizRescore extends Command
{
    protected $signature = 'eschool:quiz-rescore {--dry-run : List the attempts that would change (default)} {--apply : Save the new scores} {--examples=10 : How many examples to print}';

    protected $description = 'Find finished quiz attempts where a blank answer was given points, and optionally fix their scores';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply') && ! $this->option('dry-run');
        $changes = [];
        QuizAttempt::with('assignment')->whereNotNull('finished_at')->orderBy('id')->chunkById(200, function ($attempts) use (&$changes) {
            foreach ($attempts as $attempt) {
                if ($change = $this->check($attempt)) {
                    $changes[] = $change;
                }
            }
        });

        $this->info(count($changes).' '.str('attempt')->plural(count($changes)).' would change.');
        $rows = array_map(fn ($c) => [$c['attempt']->id, $c['attempt']->assignment?->title, $c['attempt']->student_id, $c['attempt']->attempt_no, implode(', ', $c['questions']), $c['old'], $c['new']], array_slice($changes, 0, max(0, (int) $this->option('examples'))));
        if ($rows) {
            $this->table(['Attempt', 'Quiz', 'Student', 'Try', 'Blank questions', 'Old score', 'New score'], $rows);
        }

        if (! $apply) {
            $this->line('Dry run: nothing was saved. Run with --apply to save the new scores.');

            return self::SUCCESS;
        }

        foreach ($changes as $c) {
            DB::transaction(function () use ($c) {
                $c['attempt']->update(['marks' => $c['marks'], 'score' => $c['new']]);
                Quiz::syncBest($c['attempt']->assignment, $c['attempt']->student_id);
            });
        }
        $this->info('Saved '.count($changes).' '.str('attempt')->plural(count($changes)).'.');

        return self::SUCCESS;
    }

    private function check(QuizAttempt $attempt): ?array
    {
        $a = $attempt->assignment;
        if (! $a) {
            return null;
        }
        $questions = $a->questions()->get()->keyBy('id');
        $marks = $attempt->marks ?? [];
        $answers = $attempt->answers ?? [];
        $fixed = [];
        foreach ($marks as $qid => $m) {
            $q = $questions[$qid] ?? null;
            if (! $q || $q->type === 'essay' || $m === null || (float) $m <= 0 || ! Quiz::blank($answers[$qid] ?? null)) {
                continue;
            }
            $marks[$qid] = 0.0;
            $fixed[] = $qid;
        }
        if (! $fixed) {
            return null;
        }
        $new = Quiz::scale($a, array_sum(array_filter($marks)));

        return ['attempt' => $attempt, 'marks' => $marks, 'questions' => $fixed, 'old' => (float) $attempt->score, 'new' => $new];
    }
}
