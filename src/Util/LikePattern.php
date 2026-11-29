<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Case-insensitive "contains" search in DQL: compare LOWER(field) LIKE the returned pattern.
 */
final class LikePattern
{
    /**
     * $search lower-cased, its LIKE wildcards (% _ \) escaped, between two %.
     */
    public static function contains(string $search): string
    {
        return '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
    }
}
