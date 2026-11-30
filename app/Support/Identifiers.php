<?php

namespace App\Support;

use App\Models\IdentifierType;
use App\Models\PersonIdentifier;
use Illuminate\Database\Eloquent\Model;

/**
 * The only place identifier rules live. No code outside the Philippines pack and the DepEd form
 * mappings should mention "LRN"; ask this class for the identifiers a school has turned on.
 */
class Identifiers
{
    /** Plain-language problem with a value, or null when it is fine. */
    public static function problem(IdentifierType $t, ?string $value, ?Model $owner = null): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $len = mb_strlen($value);
        $exact = $t->min_length && $t->min_length === $t->max_length;
        if ($t->digits_only && ! ctype_digit($value)) {
            return "Use numbers only for the {$t->label}.";
        }
        if ($exact && $len !== $t->min_length) {
            return "Enter a {$t->min_length}-digit {$t->label}.";
        }
        if ($t->min_length && $len < $t->min_length) {
            return "The {$t->label} needs at least {$t->min_length} characters.";
        }
        if ($t->max_length && $len > $t->max_length) {
            return "The {$t->label} can have at most {$t->max_length} characters.";
        }
        if ($t->pattern && @preg_match('/^(?:'.$t->pattern.')$/u', $value) !== 1) {
            return "This doesn't look like a valid {$t->label}.";
        }
        if ($t->checksum && ! self::checksumOk($t->checksum, $value)) {
            return "The {$t->label} has a typo (its check digit doesn't match).";
        }
        if ($t->unique_scope !== 'none') {
            $dupe = PersonIdentifier::where('identifier_type_id', $t->id)->where('value', $value)
                ->when($owner, fn ($q) => $q->where(fn ($w) => $w->where('person_type', $owner::class)->where('person_id', '!=', $owner->getKey())->orWhere('person_type', '!=', $owner::class)))
                ->exists();
            if ($dupe) {
                return "Another person already has this {$t->label}.";
            }
        }

        return null;
    }

    public static function checksumOk(string $scheme, string $value): bool
    {
        if (! ctype_digit($value)) {
            return false;
        }
        $d = array_map('intval', str_split($value));
        if ($scheme === 'luhn') {
            $sum = 0;
            foreach (array_reverse($d) as $i => $n) {
                $n = $i % 2 ? $n * 2 : $n;
                $sum += $n > 9 ? $n - 9 : $n;
            }

            return $sum % 10 === 0;
        }
        if ($scheme === 'mod11') {
            $check = array_pop($d);
            $sum = 0;
            foreach (array_reverse($d) as $i => $n) {
                $sum += $n * ($i % 6 + 2);
            }

            return (11 - $sum % 11) % 11 % 10 === $check;
        }

        return true;
    }

    /** Laravel rule closure for a form field. */
    public static function rule(IdentifierType $t, ?Model $owner = null): \Closure
    {
        return function (string $attr, mixed $value, \Closure $fail) use ($t, $owner) {
            if ($msg = self::problem($t, is_scalar($value) ? (string) $value : null, $owner)) {
                $fail($msg);
            }
        };
    }

    public static function set(Model $person, IdentifierType $t, ?string $value): void
    {
        $value = trim((string) $value);
        if ($value === '') {
            PersonIdentifier::where(['identifier_type_id' => $t->id, 'person_type' => $person::class, 'person_id' => $person->getKey()])->delete();

            return;
        }
        PersonIdentifier::updateOrCreate(['identifier_type_id' => $t->id, 'person_type' => $person::class, 'person_id' => $person->getKey()], ['value' => $value]);
    }

    public static function get(Model $person, string $key): ?string
    {
        return PersonIdentifier::whereHas('type', fn ($q) => $q->where('key', $key))
            ->where(['person_type' => $person::class, 'person_id' => $person->getKey()])->value('value');
    }
}
