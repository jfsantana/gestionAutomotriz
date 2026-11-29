<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class VenezuelanMobilePhone implements ValidationRule
{
    public const MESSAGE = 'Introduce un celular venezolano válido: 58 + 412, 414, 424, 416, 426 o 422 + siete dígitos.';

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::normalize($value) === null) {
            $fail(self::MESSAGE);
        }
    }

    public static function normalize(string $phone): ?string
    {
        if (! preg_match('/^[+0-9\s().-]+$/D', $phone)) {
            return null;
        }

        $number = preg_replace('/[\s().-]/', '', $phone);
        if (str_starts_with($number, '+58')) {
            $number = substr($number, 1);
        } elseif (str_starts_with($number, '0')) {
            $number = '58'.substr($number, 1);
        }

        return preg_match('/^58(?:412|414|424|416|426|422)[0-9]{7}$/D', $number) ? $number : null;
    }
}
