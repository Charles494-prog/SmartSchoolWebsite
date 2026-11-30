<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Records that matter for money, grades, accounts and settings: kept even on the "critical only" level. */
    public const CRITICAL = ['Payment', 'PaymentAllocation', 'AccountCharge', 'AccountDiscount', 'StudentAccount', 'GradeSubmission', 'Score', 'User', 'Setting', 'IdentifierType', 'PersonIdentifier', 'Student', 'Enrollment', 'Transfer', 'Payroll', 'PayrollItem'];

    /** Routine record changes follow the activity-log setting; security events (sign-ins, exports, backups…) are always kept. */
    public static function shouldRecord(string $action, ?Model $model): bool
    {
        if (! in_array($action, ['created', 'updated', 'deleted'], true)) {
            return true;
        }
        $level = (string) (Setting::get('audit_level') ?: 'all');

        return match ($level) {
            'off' => false,
            'critical' => $model && in_array(class_basename($model), self::CRITICAL, true),
            default => true,
        };
    }

    public static function record(string $action, ?Model $model = null, array $old = [], array $new = [], ?string $description = null): void
    {
        if (! static::shouldRecord($action, $model)) {
            return;
        }
        static::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $model ? class_basename($model) : null,
            'auditable_id' => is_numeric($model?->getKey()) ? $model->getKey() : null,
            'description' => $description ?? (! is_numeric($model?->getKey()) ? $model?->getKey() : null),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
