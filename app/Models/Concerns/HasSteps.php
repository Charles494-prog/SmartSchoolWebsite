<?php

namespace App\Models\Concerns;

use App\Exceptions\IllegalStep;
use App\Support\RowLock;
use Closure;

trait HasSteps
{
    private static bool $stepsUnchecked = false;

    public static function bootHasSteps(): void
    {
        static::updating(function (self $m) {
            if (! self::$stepsUnchecked && $m->isDirty('status')) {
                $m->assertStep($m->getOriginal('status'), (string) $m->status);
            }
        });
    }

    public static function withoutStepChecks(Closure $work): mixed
    {
        $before = self::$stepsUnchecked;
        self::$stepsUnchecked = true;
        try {
            return $work();
        } finally {
            self::$stepsUnchecked = $before;
        }
    }

    public function canMoveTo(string $to): bool
    {
        return $this->allowsStep($this->status ?? array_key_first(self::TRANSITIONS), $to);
    }

    public function moveTo(string $to, array $changes = []): static
    {
        return RowLock::transaction(function () use ($to, $changes) {
            RowLock::take($this);
            $this->assertStep($this->status, $to);
            $this->update(['status' => $to] + $changes);

            return $this;
        });
    }

    protected function allowsStep(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    private function assertStep(?string $from, string $to): void
    {
        if (! $this->allowsStep($from ?? array_key_first(self::TRANSITIONS), $to)) {
            throw new IllegalStep(static::class, $from, $to);
        }
    }
}
