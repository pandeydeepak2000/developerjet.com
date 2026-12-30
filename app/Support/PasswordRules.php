<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Customer password rule used by sign-up, reset and profile. Staff keep the stricter StaffPasswordController::rule(). */
class PasswordRules
{
    public const MIN = 12;

    public const HINT = '12+ characters with a letter, a number and a special character';

    public static function customer(): Password
    {
        return Password::min(self::MIN)->letters()->numbers()->symbols();
    }
}
