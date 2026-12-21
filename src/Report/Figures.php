<?php

namespace App\Report;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The registry of Figures, in report order.
 */
final readonly class Figures
{
    /** @var list<Figure> */
    private array $figures;

    /**
     * @param iterable<Figure> $figures
     */
    public function __construct(#[AutowireIterator(Figure::class)] iterable $figures)
    {
        $keys = [];
        foreach ($figures as $figure) {
            if (isset($keys[$figure->key()])) {
                throw new LogicException(sprintf('Two services implement the figure "%s".', $figure->key()));
            }
            $keys[$figure->key()] = $figure;
        }

        $ordered = [];
        foreach (Section::cases() as $section) {
            foreach ($keys as $figure) {
                if ($figure->section() === $section) {
                    $ordered[] = $figure;
                }
            }
        }
        $this->figures = $ordered;
    }

    /**
     * @return list<Figure>
     */
    public function all(): array
    {
        return $this->figures;
    }

    /**
     * @return array<string, list<Figure>> by Section value, only Sections that have Figures
     */
    public function bySection(): array
    {
        $grouped = [];
        foreach ($this->figures as $figure) {
            $grouped[$figure->section()->value][] = $figure;
        }

        return $grouped;
    }

    public function get(string $key): Figure
    {
        foreach ($this->figures as $figure) {
            if ($figure->key() === $key) {
                return $figure;
            }
        }

        throw new LogicException(sprintf('No figure "%s".', $key));
    }
}
