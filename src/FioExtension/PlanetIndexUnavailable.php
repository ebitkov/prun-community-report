<?php

namespace App\FioExtension;

use RuntimeException;
use Throwable;

/**
 * fio-extension's planet index couldn't be fetched, or what came back isn't a planet index.
 */
final class PlanetIndexUnavailable extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
