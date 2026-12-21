<?php

namespace App;

/**
 * The five workforce tiers of a planet's population, lowest first.
 */
enum Tier: string
{
    case Pioneer = 'pioneer';
    case Settler = 'settler';
    case Technician = 'technician';
    case Engineer = 'engineer';
    case Scientist = 'scientist';

    /**
     * @return list<string> the tiers' values, lowest first
     */
    public static function values(): array
    {
        return array_map(static fn (self $tier): string => $tier->value, self::cases());
    }
}
