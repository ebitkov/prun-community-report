<?php

namespace App\Controller;

use App\Entity\ReportFigure;
use App\Region;
use App\Repository\ReportRepository;
use App\Report\DataGaps;
use App\Report\Figures;
use App\Report\Section;
use App\Report\Shape;
use App\Report\Staleness;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    '/report/{region}/{month<\d{2}?>}/{year<\d{4}?>}',
    name: 'app_report_',
    defaults: ['month' => null, 'year' => null],
)]
final class ReportController extends AbstractController
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly Figures $figures,
        private readonly DataGaps $dataGaps,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'dashboard')]
    public function index(string $region, ?string $month, ?string $year): Response
    {
        $regionCase = Region::tryFrom($region) ?? throw $this->createNotFoundException('Unknown Region.');
        $archive = $this->reports->findByRegion($regionCase);

        if (null === $month || null === $year) {
            $newest = [] === $archive ? $this->today() : $archive[array_key_last($archive)]->getMonth();

            return $this->redirectToRoute('app_report_dashboard', [
                'region' => $region,
                'month' => $newest->format('m'),
                'year' => $newest->format('Y'),
            ]);
        }

        $index = null;
        foreach ($archive as $i => $candidate) {
            if ($candidate->getMonth()->format('mY') === $month . $year) {
                $index = $i;
            }
        }
        if (null === $index) {
            throw $this->createNotFoundException('No such Report.');
        }
        $report = $archive[$index];
        $today = $this->today();

        $records = [];
        $stale = [];
        $asOf = null;
        $parameters = ['max_age_days' => Staleness::MAX_AGE_DAYS];
        foreach ($this->figures->all() as $figure) {
            $parameters += $figure->methodologyParameters();
            $record = $report->figure($figure->key());
            if (null === $record) {
                continue;
            }
            $records[$figure->key()] = $record;
            $stale[$figure->key()] = Shape::MonthEnd === $figure->shape()
                && Staleness::isStale($report, $record->getAsOf(), $today);
            $asOf = $this->latest($asOf, $record);
        }

        return $this->render('report/dashboard.html.twig', [
            'report' => $report,
            'regions' => Region::cases(),
            'archive' => $archive,
            'previous' => $archive[$index - 1] ?? null,
            'next' => $archive[$index + 1] ?? null,
            'sections' => $this->figures->bySection(),
            'section_labels' => array_column(
                array_map(static fn (Section $s): array => ['k' => $s->value, 'v' => $s->label()], Section::cases()),
                'v',
                'k',
            ),
            'records' => $records,
            'stale' => $stale,
            'asOf' => $asOf,
            'gaps' => $this->dataGaps->for($report, $today),
            'methodologyParameters' => $parameters,
        ]);
    }

    private function today(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->clock->now())
            ->setTimezone(new DateTimeZone('UTC'))
            ->setTime(0, 0);
    }

    private function latest(?DateTimeImmutable $latest, ReportFigure $record): ?DateTimeImmutable
    {
        foreach ($record->getAsOf() as $day) {
            $date = new DateTimeImmutable($day, new DateTimeZone('UTC'));
            if (null === $latest || $date > $latest) {
                $latest = $date;
            }
        }

        return $latest;
    }
}
