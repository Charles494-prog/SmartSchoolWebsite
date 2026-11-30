<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Section 1.9: the identity data forms, ID cards and certificates need, entered once.
 * Shared fields belong to the whole school; head, ID, permit and signatures belong to each division
 * (Principal + DepEd School ID for basic education, Dean + CHED code for tertiary).
 * Read per-division values through School::profile().
 */
class SchoolProfile
{
    /** Shared by every division. key => label */
    public const FIELDS = [
        'school_name' => 'School name',
        'school_region' => 'Region',
        'school_division' => 'Division',
        'school_district' => 'District',
        'school_address' => 'Full address',
        'school_phone' => 'Contact number',
        'school_email' => 'School email',
    ];

    /** Per-division field => Setting key. Basic keeps the original keys so older code keeps working. */
    public const DIVISION_KEYS = [
        'basic' => ['head' => 'school_head', 'head_position' => 'school_head_position', 'school_id' => 'school_id', 'permit_no' => 'school_permit_no', 'sig_head' => 'sig_head', 'sig_registrar' => 'sig_registrar'],
        'tertiary' => ['head' => 'tertiary_head', 'head_position' => 'tertiary_head_position', 'school_id' => 'tertiary_school_id', 'permit_no' => 'tertiary_permit_no', 'sig_head' => 'sig_tertiary_head', 'sig_registrar' => 'sig_tertiary_registrar'],
    ];

    public const SIGNATURE_KEYS = ['sig_head', 'sig_registrar', 'sig_tertiary_head', 'sig_tertiary_registrar'];

    /** Labels per division for the form. */
    public static function labels(string $div): array
    {
        $ph = CountryPack::current() === 'ph';

        return $div === 'tertiary'
            ? ['head' => 'Dean or college head', 'head_position' => 'Position', 'school_id' => $ph ? 'CHED institution code' : 'Institution code', 'permit_no' => 'Government recognition number', 'sig_head' => 'Signature of the dean or college head', 'sig_registrar' => 'Signature of the college registrar']
            : ['head' => 'Principal', 'head_position' => 'Position', 'school_id' => $ph ? 'DepEd School ID' : 'School ID', 'permit_no' => 'Permit or recognition number', 'sig_head' => 'Signature of the principal', 'sig_registrar' => 'Signature of the registrar'];
    }

    /** Official forms per division => [division field or shared key, ...]. */
    public const FORM_NEEDS = [
        'basic' => [
            'SF1 School register' => ['school_id', 'school_name', 'school_region', 'school_division', 'school_district'],
            'SF2 Daily attendance' => ['school_id', 'school_name', 'school_region', 'school_division', 'head'],
            'SF9 Report card' => ['school_name', 'school_region', 'school_division', 'head', 'sig_head'],
            'SF10 Permanent record' => ['school_id', 'school_name', 'school_region', 'school_division', 'school_address', 'sig_registrar'],
            'Certificates' => ['school_name', 'head', 'head_position', 'sig_head'],
        ],
        'tertiary' => [
            'Transcript of records' => ['school_id', 'school_name', 'school_address', 'sig_registrar'],
            'Certificates' => ['school_name', 'head', 'head_position', 'sig_head'],
        ],
    ];

    public static function rules(): array
    {
        $ph = CountryPack::current() === 'ph';
        $rules = ['school_name' => 'required|max:150', 'school_region' => 'nullable|max:80', 'school_division' => 'nullable|max:80', 'school_district' => 'nullable|max:80',
            'school_address' => 'nullable|max:255', 'school_phone' => 'nullable|max:50', 'school_email' => 'nullable|email|max:150'];
        foreach (School::divisions() as $div) {
            $k = self::DIVISION_KEYS[$div];
            $rules[$k['head']] = 'nullable|max:150';
            $rules[$k['head_position']] = 'nullable|max:80';
            $rules[$k['school_id']] = ['nullable', $ph && $div === 'basic' ? 'regex:/^\d{6}$/' : 'regex:/^[A-Za-z0-9-]{1,20}$/'];
            $rules[$k['permit_no']] = 'nullable|max:60';
            $rules[$k['sig_head']] = 'nullable|file|mimes:png,jpg,jpeg|max:1024';
            $rules[$k['sig_registrar']] = 'nullable|file|mimes:png,jpg,jpeg|max:1024';
        }

        return $rules;
    }

    public static function messages(): array
    {
        $m = [];
        foreach (self::DIVISION_KEYS as $div => $k) {
            $m[$k['school_id'].'.regex'] = $div === 'basic' && CountryPack::current() === 'ph' ? 'The DepEd School ID has exactly 6 digits.' : 'Use letters, numbers and dashes only (up to 20).';
            $m[$k['sig_head'].'.*'] = $m[$k['sig_registrar'].'.*'] = 'Upload the signature as a PNG or JPG up to 1 MB.';
        }

        return $m;
    }

    /** Saves validated profile data and any signature uploads (kept on the private disk). */
    public static function save(array $data, array $files = []): void
    {
        $text = array_keys(self::FIELDS);
        foreach (self::DIVISION_KEYS as $k) {
            array_push($text, $k['head'], $k['head_position'], $k['school_id'], $k['permit_no']);
        }
        foreach ($text as $key) {
            if (array_key_exists($key, $data)) {
                Setting::put($key, trim((string) $data[$key]));
            }
        }
        foreach (self::SIGNATURE_KEYS as $k) {
            if (($files[$k] ?? null) instanceof UploadedFile) {
                self::storeSignature($k, $files[$k]);
            }
        }
    }

    private static function storeSignature(string $key, UploadedFile $file): void
    {
        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($img === false) {
            throw ValidationException::withMessages([$key => 'This picture could not be read. Save it as PNG or JPG and try again.']);
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img, null, 9); // re-encoded: strips metadata
        $path = 'signatures/'.$key.'-'.Str::random(12).'.png';
        Storage::disk('local')->put($path, (string) ob_get_clean());
        $old = Setting::get($key.'_path');
        Setting::put($key.'_path', $path);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    /** Is a shared key or a division field filled in (signatures: uploaded)? */
    public static function has(string $key, ?string $div = null): bool
    {
        if ($div !== null && isset(self::DIVISION_KEYS[$div][$key])) {
            return trim((string) School::profile($div, $key)) !== '';
        }
        if (in_array($key, self::SIGNATURE_KEYS, true)) {
            return (string) Setting::get($key.'_path') !== '';
        }

        return trim((string) Setting::get($key)) !== '' && ! ($key === 'school_name' && Setting::get($key) === 'My School');
    }

    /** division => [form => missing labels]; only divisions this install runs and whose forms are on. */
    public static function blockedForms(): array
    {
        $out = [];
        foreach (School::divisions() as $div) {
            $on = $div === 'basic'
                ? School::module('official_forms') && CountryPack::current() === 'ph'
                : School::module('official_forms') || School::module('custom_templates');
            if (! $on) {
                continue;
            }
            $labels = self::FIELDS + self::labels($div);
            foreach (self::FORM_NEEDS[$div] as $form => $keys) {
                $missing = collect($keys)->reject(fn ($k) => self::has($k, isset(self::DIVISION_KEYS[$div][$k]) ? $div : null))->map(fn ($k) => $labels[$k])->values()->all();
                if ($missing) {
                    $out[$div][$form] = $missing;
                }
            }
        }

        return $out;
    }

    /** Share of the profile filled in, 0-100. */
    public static function completeness(): int
    {
        $checks = collect(array_keys(self::FIELDS))->map(fn ($k) => self::has($k));
        foreach (School::divisions() as $div) {
            foreach (['head', 'head_position', 'school_id', 'sig_head', 'sig_registrar'] as $f) {
                $checks->push(self::has($f, $div));
            }
        }

        return (int) round($checks->filter()->count() / max(1, $checks->count()) * 100);
    }
}
