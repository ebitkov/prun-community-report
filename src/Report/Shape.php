<?php

namespace App\Report;

/**
 * How a Figure's value is laid out over the month.
 */
enum Shape: string
{
    case DailySeries = 'daily-series';
    case WeeklySeries = 'weekly-series';
    case MonthEnd = 'month-end';

    public function label(): string
    {
        return match ($this) {
            self::DailySeries => 'Daily series',
            self::WeeklySeries => 'Weekly series',
            self::MonthEnd => 'Month-end value',
        };
    }
}
