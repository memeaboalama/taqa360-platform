<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class DriverBirthDate implements ValidationRule
{
    public static function latest(): string
    {
        return today('Asia/Riyadh')->subYearsNoOverflow(18)->toDateString();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date)
            || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])
            || $value < '1000-01-01' || $value > self::latest()) {
            $fail(app()->getLocale() === 'ar'
                ? 'أدخل تاريخ ميلاد صحيحًا. يجب أن يكون عمر السائق 18 سنة على الأقل.'
                : 'Enter a valid birth date. Drivers must be at least 18 years old.');
        }
    }
}
