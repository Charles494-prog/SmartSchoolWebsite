<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Safe image uploads (QR codes, proof of payment): the validation rules check extension, real MIME type and size;
 * store() decodes the picture and re-encodes it, which drops EXIF/GPS data and anything hidden after the pixels.
 * Saved on the private disk only.
 */
class SafeImage
{
    public const MAX_KB = 5120;

    public const MAX_SIDE = 2000;

    /** Validation rules for an optional/required image field. */
    public static function rules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'max:'.self::MAX_KB, 'extensions:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp'];
    }

    public static function store(UploadedFile $file, string $dir, string $field = 'image'): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $out = self::reencode($bytes);
        if ($out === null) {
            throw ValidationException::withMessages([$field => __('payments.image_unreadable')]);
        }
        $path = trim($dir, '/').'/'.Str::random(40).'.'.$out['ext'];
        Storage::disk('local')->put($path, $out['data']);

        return $path;
    }

    /** @return array{data: string, ext: string}|null */
    public static function reencode(string $bytes): ?array
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40_000_000) {
            return null;
        }
        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($bytes);
            if (! $img) {
                return null;
            }
            [$w, $h] = [imagesx($img), imagesy($img)];
            $scale = min(1, self::MAX_SIDE / max($w, $h));
            if ($scale < 1) {
                $img = imagescale($img, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            }
            ob_start();
            if ($info[2] === IMAGETYPE_JPEG) {
                imagejpeg($img, null, 88);
                $ext = 'jpg';
            } else {
                imagesavealpha($img, true);
                imagepng($img, null, 6); // QR codes stay sharp as PNG
                $ext = 'png';
            }

            return ['data' => (string) ob_get_clean(), 'ext' => $ext];
        }
        if (class_exists(\Imagick::class)) {
            $im = new \Imagick;
            $im->readImageBlob($bytes);
            $im->stripImage();
            $im->thumbnailImage(self::MAX_SIDE, self::MAX_SIDE, true, false);
            $ext = $info[2] === IMAGETYPE_JPEG ? 'jpg' : 'png';
            $im->setImageFormat($ext === 'jpg' ? 'jpeg' : 'png');

            return ['data' => $im->getImageBlob(), 'ext' => $ext];
        }

        return null; // no image library: refuse rather than store unchecked bytes
    }
}
