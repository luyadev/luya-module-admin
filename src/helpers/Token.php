<?php

namespace luya\admin\helpers;

/**
 * @internal Checks opaque credentials before lookup and after database comparisons.
 */
final class Token
{
    public static function isNonEmptyString($value): bool
    {
        return is_string($value) && $value !== '';
    }

    public static function matches($stored, $value): bool
    {
        return self::isNonEmptyString($stored) && is_string($value) && hash_equals($stored, $value);
    }

    public static function matchesSha1($digest, $value): bool
    {
        return self::isNonEmptyString($value) && self::matches($digest, sha1($value));
    }
}
