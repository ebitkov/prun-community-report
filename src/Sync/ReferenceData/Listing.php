<?php

namespace App\Sync\ReferenceData;

/**
 * Lists names for a sync-run log message, cut short so that a message stays readable.
 */
final class Listing
{
    private const int MAX = 20;

    /**
     * @param list<string> $names
     */
    public static function of(array $names): string
    {
        $listed = implode(', ', array_slice($names, 0, self::MAX));
        $more = count($names) - self::MAX;

        return $more > 0 ? sprintf('%s and %d more', $listed, $more) : $listed;
    }
}
