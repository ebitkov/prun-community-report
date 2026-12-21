<?php

namespace App\Sites;

use RuntimeException;

/**
 * A planet's Sites request failed; the planet is not observed that day.
 */
final class SiteRequestFailed extends RuntimeException
{
}
