<?php

namespace App\Sync;

/**
 * The phases of app:sync, in the order they run.
 */
enum Phase: string
{
    /** Materials, buildings, systems, planets and each planet's Region. */
    case ReferenceData = 'reference-data';
    /** Sites become Base intervals; Companies are stored as current state. */
    case Snapshots = 'snapshots';
    /** POPR, CXPC and COGC. */
    case HistorySeries = 'history-series';
    /** One entry per dataset, for the UTC day of the run. */
    case SyncRunLog = 'sync-run-log';
    /** Every Live Report's Figures, after an ok or degraded run. */
    case Materialize = 'materialize';
    /** Any month that is due. */
    case Close = 'close';
}
