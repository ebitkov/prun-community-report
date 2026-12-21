<?php

namespace App\Report;

/**
 * Whether a Report is still being recomputed (live) or has been frozen (closed).
 */
enum ReportStatus: string
{
    case Live = 'live';
    case Closed = 'closed';
}
