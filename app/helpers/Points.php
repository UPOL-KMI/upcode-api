<?php

namespace App\Helpers;

use App\Exceptions\InvalidApiArgumentException;

/**
 * Points a person types in (overridden, bonus, shadow assignment points) may carry up to three
 * decimal places. A whole number is always reported as an int, so that a deployment where nobody
 * types a fraction answers exactly what it answered when the columns were integers.
 */
class Points
{
    public const SCALE = 3;

    public static function normalize(int|float|string|null $value): int|float|null
    {
        if ($value === null) {
            return null;
        }
        $rounded = round((float)$value, self::SCALE);
        if ($rounded == floor($rounded) && abs($rounded) < PHP_INT_MAX) {
            return (int)$rounded;
        }
        return $rounded;
    }

    /**
     * The form Doctrine reads a decimal column back in, so that setting an unchanged value
     * does not count as a change.
     */
    public static function toColumn(int|float|null $value): ?string
    {
        return $value === null ? null : number_format((float)$value, self::SCALE, '.', '');
    }

    public static function sum(iterable $values): int|float
    {
        $total = 0.0;
        foreach ($values as $value) {
            $total += (float)($value ?? 0);
        }
        return self::normalize($total);
    }

    /**
     * Points as a reader expects them written: 18,125 in Czech, 18.125 otherwise, 18 for a whole number.
     */
    public static function format(int|float|string|null $value, string $locale): string
    {
        $normalized = self::normalize($value) ?? 0;
        $text = (string)$normalized;
        return $locale === 'cs' ? str_replace('.', ',', $text) : $text;
    }

    /**
     * Parse a value received from a request. Accepts ints, floats and numeric strings
     * (a decimal comma too), with at most three decimal places.
     * @throws InvalidApiArgumentException
     */
    public static function parse(string $field, mixed $value): int|float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            throw new InvalidApiArgumentException($field, "The value is not a number");
        }
        $number = (float)$value;
        if (!is_finite($number) || abs($number) >= 1000000) {
            throw new InvalidApiArgumentException($field, "The value is out of range");
        }
        if (abs($number - round($number, self::SCALE)) > 1e-9) {
            throw new InvalidApiArgumentException($field, "Points can have at most three decimal places");
        }
        return self::normalize($number);
    }
}
