<?php

namespace App\Report;

/**
 * The parts of a Report a Figure belongs to; case order is report order.
 */
enum Section: string
{
    case Planets = 'planets';
    case Demography = 'demography';
    case Players = 'players';
    case Markets = 'markets';

    public function label(): string
    {
        return match ($this) {
            self::Planets => 'Planets',
            self::Demography => 'Demography',
            self::Players => 'Players',
            self::Markets => 'Markets',
        };
    }
}
