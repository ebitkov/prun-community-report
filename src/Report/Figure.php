<?php

namespace App\Report;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One number or series of a Report, computed from a ReportInput alone.
 */
#[AutoconfigureTag]
interface Figure
{
    public function key(): string;

    public function section(): Section;

    public function shape(): Shape;

    public function unit(): string;

    /**
     * The datasets the Figure is computed from.
     *
     * @return list<string>
     */
    public function sources(): array;

    /**
     * The constants that shape the result, for the methodology note.
     *
     * @return array<string, int|string>
     */
    public function methodologyParameters(): array;

    public function compute(ReportInput $input): FigureResult;
}
