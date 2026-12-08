<?php

declare(strict_types=1);

namespace Concilio;

final class Districts
{
    public const MAX = 7;
    public const LEGACY_MAP = [
        1=>1, 2=>1, 3=>3, 4=>3, 5=>3, 6=>2, 7=>2, 8=>4, 9=>5,
        10=>5, 11=>4, 12=>6, 13=>6, 14=>4, 15=>7, 16=>7, 17=>4,
    ];

    public static function options(): array
    {
        $districts = range(1, self::MAX);
        return array_combine($districts, $districts);
    }
}
