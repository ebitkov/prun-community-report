<?php

namespace App\Report;

/**
 * Thrown when a closed Report is asked to change.
 */
final class ReportClosed extends \LogicException
{
}
