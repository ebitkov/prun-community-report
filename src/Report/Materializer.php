<?php

namespace App\Report;

/**
 * Computes every Figure of a Report from its input, in report order.
 */
final readonly class Materializer
{
    public function __construct(private Figures $figures)
    {
    }

    /**
     * @return array<string, FigureResult> by Figure key
     */
    public function compute(ReportInput $input): array
    {
        $results = [];
        foreach ($this->figures->all() as $figure) {
            $results[$figure->key()] = $figure->compute($input);
        }

        return $results;
    }
}
