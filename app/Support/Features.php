<?php

namespace App\Support;

/** Product switches from config/features.php. */
class Features
{
    public static function aiAllAccess(): bool
    {
        return (bool) config('features.ai_all_access', false);
    }

    /** Product category slugs that are hidden from the site and cannot be bought right now. */
    public static function hiddenCategories(): array
    {
        return self::aiAllAccess() ? [] : ['ai-all-access'];
    }

    /** Header / drawer / footer product groups without the hidden products. */
    public static function navProducts(): array
    {
        $groups = config('navigation.products', []);
        if (self::aiAllAccess()) {
            return $groups;
        }
        foreach ($groups as $name => $group) {
            $groups[$name]['links'] = array_values(array_filter($group['links'], fn ($l) => $l[1] !== 'ai-all-access'));
        }

        return $groups;
    }

    /** Product comparison keys without the hidden products. */
    public static function matrixKeys(array $keys): array
    {
        return self::aiAllAccess() ? $keys : array_values(array_diff($keys, ['ai-all-access']));
    }
}
