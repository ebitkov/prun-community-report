<?php

namespace App;

/**
 * The six Regions, by slug. Each is anchored by one CX and named after it.
 */
enum Region: string
{
    case Antares = 'antares';
    case Arclight = 'arclight';
    case Benten = 'benten';
    case Hortus = 'hortus';
    case Hubur = 'hubur';
    case Moria = 'moria';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The code of the CX that anchors the Region.
     */
    public function cx(): string
    {
        return match ($this) {
            self::Antares => 'AI1',
            self::Arclight => 'CI2',
            self::Benten => 'CI1',
            self::Hortus => 'IC1',
            self::Hubur => 'NC2',
            self::Moria => 'NC1',
        };
    }
}
