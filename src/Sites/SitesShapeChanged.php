<?php

namespace App\Sites;

use RuntimeException;

/**
 * An answer about Sites is missing a required field, or has one of the wrong type: the source changed its shape.
 */
final class SitesShapeChanged extends RuntimeException
{
}
