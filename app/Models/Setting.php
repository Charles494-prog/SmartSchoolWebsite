<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Setting extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public const DEFAULTS = [
        'country_pack' => 'ph',
        'discount_stacking' => 'stack',
        'discount_cap_percent' => '100',
        'discount_scholarship_stacks' => '1',
        'plan_choice_by_family' => '1',
        'heads_approve_first' => '1',
        'teacher_assign_by' => 'heads',
        'attendance_grace_minutes' => '10',
        'currency_code' => 'PHP',
        'payment_confirmation' => 'both',
        'currency_symbol' => '₱',
        'student_no_pattern' => '{YEAR}-{SEQ:5}',
        'student_no_reset' => 'year',
        'school_name' => 'My School',
        'school_type' => 'private',
        'tuition_mode' => 'per_level',
        'college_term_system' => 'semester',
        'college_summer' => '1',
        'college_min_units' => '',
        'college_max_units' => '26',
        'college_enlistment_mode' => 'block',
        'college_approval' => 'none',
        'tuition_per_unit' => '0',
        'tuition_lecture_rate' => '0',
        'tuition_lab_rate' => '0',
        'school_id' => '',
        'school_address' => '',
        'school_head' => '',
        'school_email' => '',
        'school_phone' => '',
        'logo_path' => '',
        'brand_color' => '#2f6f62',
        'use_transmutation' => '0',
        'transmutation_table' => '',
        'passing_grade' => '75',
        'grade_scale' => '',
        'grade_scale_show' => 'number',
        'honors_with_highest' => '98',
        'honors_with_high' => '95',
        'honors_with' => '90',
        'late_after' => '07:30',
        'visitor_pass_hours' => '8',
        'visitor_pass_max_hours' => '24',
        'notify_absent' => '1',
        'notify_late' => '1',
        'library_fine_per_day' => '5',
        'library_loan_days' => '7',
        'backup_keep_days' => '365',
        'trash_retention_days' => '30',
        'ew_frequency' => 'weekly',
        'ew_window_days' => '14',
        'ew_absences' => '3',
        'ew_grade_drop' => '10',
        'ew_missing_work' => '2',
        'ew_email' => '1',
        'message_retention_days' => '365',
        'audit_retention_days' => '730',
        'notification_retention_days' => '90',
        'visitor_pass_retention_days' => '30',
        'access_log_retention' => 'forever', // forever, or years: 1, 3, 5, 10
        'graduate_retention' => 'full', // full, minimal, delete
        'graduate_retention_years' => '5',
        'backup_max_age_hours' => '36',
        'privacy_notice' => 'We collect personal information of students and their guardians only for enrollment, academic records, school services and legally required reports, in line with the Data Privacy Act of 2012 (RA 10173). Records are kept securely, shown only to authorized school personnel and the student\'s own guardians, and are never sold or shared without consent unless required by law.',
    ];

    /** All settings loaded with one query per request; kept in sync by put(). */
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        if (app()->runningUnitTests()) {
            self::$cache = null;
        }
        self::$cache ??= static::query()->pluck('value', 'key')->all();

        return self::$cache[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }

    /** Forget the per-request copy (e.g. between queued jobs in a long-running worker). */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Saves a newly uploaded school logo and removes the one it replaces. */
    /** Largest logo the server accepts, in KB (the PHP upload limit, capped at 8 MB). */
    public static function logoMaxKb(): int
    {
        $v = trim((string) ini_get('upload_max_filesize'));
        $n = (int) $v;
        $kb = match (strtoupper(substr($v, -1))) {
            'G' => $n * 1048576, 'M' => $n * 1024, 'K' => $n, default => intdiv($n, 1024)
        };

        return max(256, min(8192, $kb ?: 2048));
    }

    public static function logoRules(): array
    {
        return ['logo' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:'.self::logoMaxKb()];
    }

    public static function logoMessages(): array
    {
        $mb = round(self::logoMaxKb() / 1024, 1);

        return [
            'logo.uploaded' => "The logo did not upload. It is probably larger than {$mb} MB; use a smaller PNG or JPG.",
            'logo.max' => "The logo must be {$mb} MB or smaller.",
            'logo.mimes' => 'Upload the logo as PNG, JPG or WebP.',
        ];
    }

    public static function storeLogo(UploadedFile $file): void
    {
        $old = self::get('logo_path');
        // Re-encode to a PNG of at most 512px: strips metadata and anything hidden in the file.
        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($img === false) {
            throw ValidationException::withMessages(['logo' => 'This picture could not be read. Save it as PNG or JPG and try again.']);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 512 / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagepng($out, null, 9);
        $path = 'branding/logo-'.Str::random(12).'.png';
        Storage::disk('local')->put($path, (string) ob_get_clean());
        self::put('logo_path', $path);
        if ($old && $old !== self::get('logo_path')) {
            Storage::disk('local')->delete($old);
        }
    }

    /** URL of the school logo with a version so browsers refetch after a new upload, or null. */
    public static function logoUrl(): ?string
    {
        $p = self::get('logo_path');

        return $p ? route('school.logo', ['v' => substr(md5($p), 0, 8)]) : null;
    }
}
