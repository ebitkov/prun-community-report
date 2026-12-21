<?php

namespace App\Tests\Report\Fake;

use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;

/**
 * A Figure added after a Report was closed, to show that the closed Report does not gain it.
 */
final class LateFigure implements Figure
{
    public function key(): string
    {
        return 'late-figure';
    }

    public function section(): Section
    {
        return Section::Planets;
    }

    public function shape(): Shape
    {
        return Shape::MonthEnd;
    }

    public function unit(): string
    {
        return 'things';
    }

    public function sources(): array
    {
        return ['history'];
    }

    public function methodologyParameters(): array
    {
        return [];
    }

    public function compute(ReportInput $input): FigureResult
    {
        return new FigureResult(['count' => 1], []);
    }
}
