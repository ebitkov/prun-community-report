<?php

namespace App\Tests\Controller;

use App\Entity\Report;
use App\Region;
use App\Report\FigureResult;
use App\Report\Flag;
use App\Sync\Phase\MaterializePhase;
use App\Sync\Run;
use App\Sync\SyncStatus;
use App\Tests\Report\ReportWorld;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class ReportPageTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    public function testALiveReport(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-20'], ['settled' => 3, 'unsettled' => 5], [new Flag('stale_sites', ['count' => 2])]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertSame('Hortus · December 2026', trim($crawler->filter('h1')->text()));
        self::assertStringContainsString('provisional', $crawler->filter('.alert-warning')->text());
        self::assertStringContainsString('3 January 2027', $crawler->filter('.alert-warning')->text());
        self::assertStringContainsString('20 December 2026', $crawler->filter('.alert-warning')->text());
        self::assertStringContainsString('provisional', $crawler->filter('#planets-in-region .badge')->text());
        self::assertStringContainsString('Month-end value · planets', $crawler->filter('.chart-wrapper')->text());
        self::assertSelectorTextContains('#planets-in-region-value', '3');
        self::assertSelectorTextContains('#planets-in-region-value', '5');
        self::assertSelectorTextContains('.figure-flags', '2 settled planets have Sites data older than 30 days');
        self::assertSelectorExists('#about');
        self::assertSelectorExists('details');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonUtcTimezones(): iterable
    {
        yield 'west of UTC' => ['America/New_York'];
        yield 'east of UTC' => ['Asia/Tokyo'];
    }

    #[DataProvider('nonUtcTimezones')]
    public function testTheBannersShowUtcDaysWhateverTheServerTimezone(string $timezone): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set($timezone);
        try {
            self::mockTime('2026-12-21 10:00:00 UTC');
            $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-20'], ['settled' => 1, 'unsettled' => 1]);
            $this->report(Region::Hortus, '2026-11-01', ['sites' => '2026-11-30'], ['settled' => 1, 'unsettled' => 1], [], '2026-12-03');

            $crawler = $this->client->request('GET', '/report/hortus/12/2026');
            self::assertSame('Hortus · December 2026', trim($crawler->filter('h1')->text()));
            self::assertStringContainsString('3 January 2027', $crawler->filter('.alert-warning')->text());
            self::assertStringContainsString('20 December 2026', $crawler->filter('.alert-warning')->text());

            $crawler = $this->client->request('GET', '/report/hortus/11/2026');
            self::assertSame('Hortus · November 2026', trim($crawler->filter('h1')->text()));
            self::assertStringContainsString('3 December 2026', $crawler->filter('.alert-light')->text());
            self::assertStringContainsString('1 November, 2 November', $crawler->filter('#data-gaps')->text());
            self::assertStringContainsString('29 November, 30 November', $crawler->filter('#data-gaps')->text());
            self::assertStringNotContainsString('October', $crawler->filter('#data-gaps')->text());
            self::assertStringNotContainsString('December', $crawler->filter('#data-gaps')->text());
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testAStaleValueIsMarked(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-10'], ['settled' => 1, 'unsettled' => 1]);
        $crawler = $this->client->request('GET', '/report/hortus/12/2026');
        self::assertSame(1, $crawler->filter('h3#planets-in-region .stale-mark')->count());

        $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-20'], ['settled' => 1, 'unsettled' => 1]);
        $crawler = $this->client->request('GET', '/report/hortus/12/2026');
        self::assertSame(0, $crawler->filter('h3#planets-in-region .stale-mark')->count());
    }

    public function testAClosedReport(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $world = new ReportWorld($this->entityManager);
        foreach (range(1, 30) as $day) {
            if (4 !== $day) {
                $world->logDay(sprintf('2026-11-%02d', $day), SyncStatus::Ok);
            }
        }
        $world->flush();
        $this->report(Region::Hortus, '2026-11-01', ['sites' => '2026-11-30'], ['settled' => 1, 'unsettled' => 1], [], '2026-12-03');

        $crawler = $this->client->request('GET', '/report/hortus/11/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Closed on', $crawler->filter('.alert-light')->text());
        self::assertStringContainsString('3 December 2026', $crawler->filter('.alert-light')->text());
        self::assertStringContainsString('4 November', $crawler->filter('#data-gaps')->text());
        self::assertSame(0, $crawler->filter('.badge')->count());
    }

    public function testAFigureWithoutRecordOnAClosedReportIsNotAvailable(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-11-01', new DateTimeZone('UTC')));
        $report->close(new DateTimeImmutable('2026-12-03', new DateTimeZone('UTC')));
        $this->entityManager->persist($report);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/report/hortus/11/2026');

        self::assertStringContainsString('Not available for this month.', $crawler->filter('#planets-in-region-box')->text());
    }

    public function testALiveFigureWithoutRecordIsNotComputed(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->entityManager->persist(new Report(Region::Hortus, new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC'))));
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertStringContainsString('Not computed yet.', $crawler->filter('#planets-in-region-box')->text());
        self::assertStringContainsString('—', $crawler->filter('.alert-warning')->text());
    }

    public function testUnknownRegionIs404(): void
    {
        $this->client->request('GET', '/report/atlantis/12/2026');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAMonthWithoutReportIs404(): void
    {
        $this->client->request('GET', '/report/hortus/01/2020');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheBareRegionUrlRedirectsToTheNewestReport(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->client->request('GET', '/report/hortus');
        self::assertResponseRedirects('/report/hortus/12/2026');

        $this->report(Region::Hortus, '2026-11-01', [], ['settled' => 0, 'unsettled' => 0]);
        $this->client->request('GET', '/report/hortus');
        self::assertResponseRedirects('/report/hortus/11/2026');
    }

    public function testMonthBarCrossesTheYear(): void
    {
        self::mockTime('2027-01-05 10:00:00');
        $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-31'], ['settled' => 1, 'unsettled' => 0], [], '2027-01-03');
        $this->report(Region::Hortus, '2027-01-01', ['sites' => '2027-01-04'], ['settled' => 1, 'unsettled' => 0]);

        $crawler = $this->client->request('GET', '/report/hortus/01/2027');

        self::assertResponseIsSuccessful();
        self::assertSame('/report/hortus/12/2026', $crawler->selectLink('‹ Previous month')->attr('href'));
        self::assertSame(0, $crawler->selectLink('Next month ›')->count());
        $archive = $crawler->filter('.month-bar .archive')->text();
        self::assertStringContainsString('Dec', $archive);
        self::assertStringContainsString('Jan•', preg_replace('/\s+/', '', $archive) ?? '');
    }

    public function testRegionLinksKeepTheMonth(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-20'], ['settled' => 1, 'unsettled' => 1]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertSame('/report/antares/12/2026', $crawler->selectLink('Antares')->attr('href'));
    }

    public function testAllSixRegionsRenderTheCurrentMonth(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $world = new ReportWorld($this->entityManager);
        $hortus = $world->planet('HX-1', Region::Hortus);
        $world->base($hortus, $world->company('c1'), '2026-12-01');
        $world->cogcPeriod($hortus, '2026-12-14 00:00', '2026-12-21 00:00', 'ADVERTISING_CHEMISTRY');
        $world->logDay('2026-12-21', SyncStatus::Ok, others: ['planets' => SyncStatus::Ok, 'cogc' => SyncStatus::Ok]);
        $world->flush();
        $phase = self::getContainer()->get(MaterializePhase::class);
        self::assertInstanceOf(MaterializePhase::class, $phase);
        $phase->run(new Run(new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC'))));

        foreach (Region::cases() as $region) {
            $crawler = $this->client->request('GET', '/report/' . $region->value . '/12/2026');
            self::assertResponseIsSuccessful($region->value);
            foreach (['planets-in-region', 'environment-distribution', 'cogc-programs'] as $key) {
                self::assertSame(1, $crawler->filter('h3#' . $key)->count(), $region->value . ' ' . $key);
                self::assertSame(1, $crawler->filter('#' . $key . '-value')->count(), $region->value . ' ' . $key);
                self::assertStringContainsString('How this is measured', $crawler->filter('h3#' . $key)->nextAll()->filter('details')->first()->text());
            }
        }

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');
        self::assertSame(
            ['Planets in Region', 'Environment distribution', 'COGC programs'],
            $crawler->filter('h3')->each(static fn ($h3) => trim(explode('provisional', $h3->text())[0])),
        );
    }

    public function testTheEnvironmentDistribution(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->record(Region::Hortus, '2026-12-01', 'environment-distribution', ['planets' => '2026-12-20'], [
            'surface' => ['rocky' => 3, 'gaseous' => 1],
            'temperature' => ['low' => 1, 'normal' => 2, 'high' => 1],
            'gravity' => ['low' => 0, 'normal' => 4, 'high' => 0],
            'pressure' => ['low' => 2, 'normal' => 2, 'high' => 0],
            'fertility' => ['infertile' => 2, 'low' => 1, 'normal' => 0, 'high' => 1],
        ]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Month-end value · planets', $crawler->filter('#environment-distribution-box')->text());
        self::assertSame('3 rocky', $crawler->filter('[data-dimension="surface"] [data-bucket="rocky"]')->text());
        self::assertSame('2 not fertile', $crawler->filter('[data-dimension="fertility"] [data-bucket="infertile"]')->text());
        self::assertSame(5, $crawler->filter('#environment-distribution-value .environment-dimension')->count());
        $note = $crawler->filter('h3#environment-distribution')->nextAll()->filter('details')->first()->text();
        self::assertStringContainsString('below -25 °C', $note);
        self::assertStringContainsString('above 2.5 g', $note);
        self::assertStringContainsString('below 80%', $note);
    }

    public function testTheCogcPrograms(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->record(Region::Hortus, '2026-12-01', 'cogc-programs', ['cogc' => '2026-12-20'], [
            'days' => ['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29'],
            'counts' => [
                '2026-12-01' => ['ADVERTISING_CHEMISTRY' => 2],
                '2026-12-08' => ['ADVERTISING_CHEMISTRY' => 1, 'WORKFORCE_PIONEERS' => 3],
                '2026-12-15' => [],
            ],
        ]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Weekly series · planets', $crawler->filter('#cogc-programs-box')->text());
        self::assertSame(
            ['Program', '1 Dec', '8 Dec', '15 Dec', '22 Dec', '29 Dec'],
            $crawler->filter('#cogc-programs-value thead th')->each(static fn ($th) => $th->text()),
        );
        self::assertSame(
            ['Chemistry', '2', '1', '0', '·', '·'],
            $crawler->filter('#cogc-programs-value [data-program="ADVERTISING_CHEMISTRY"] > *')->each(static fn ($cell) => $cell->text()),
        );
        self::assertSame(
            ['Pioneers', '0', '3', '0', '·', '·'],
            $crawler->filter('#cogc-programs-value [data-program="WORKFORCE_PIONEERS"] > *')->each(static fn ($cell) => $cell->text()),
        );
        self::assertSame(0, $crawler->filter('h3#cogc-programs .stale-mark')->count());
        self::assertStringContainsString('every 7 days', $crawler->filter('h3#cogc-programs')->nextAll()->filter('details')->first()->text());
    }

    public function testTheOldChartsAreGone(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->report(Region::Hortus, '2026-12-01', ['sites' => '2026-12-20'], ['settled' => 1, 'unsettled' => 1]);

        $this->client->request('GET', '/report/hortus/12/2026');

        self::assertSelectorNotExists('[data-live-name-value="chart:planets"]');
        self::assertSelectorNotExists('[data-live-name-value="chart:workforce-costs"]');
    }

    /**
     * @param array<string, string> $asOf
     * @param array<string, mixed>  $value
     */
    private function record(Region $region, string $month, string $figure, array $asOf, array $value): void
    {
        $utc = new DateTimeZone('UTC');
        $this->client->getKernel()->boot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $report = new Report($region, new DateTimeImmutable($month, $utc));
        $report->record($figure, new FigureResult(
            $value,
            array_map(static fn (string $d) => new DateTimeImmutable($d, $utc), $asOf),
        ), new DateTimeImmutable('now', $utc));
        $entityManager->persist($report);
        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * @param array<string, string> $asOf
     * @param array<string, int>    $value
     * @param list<Flag>            $flags
     */
    private function report(Region $region, string $month, array $asOf, array $value, array $flags = [], ?string $closedOn = null): void
    {
        $utc = new DateTimeZone('UTC');
        $this->client->getKernel()->boot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        $existing = $this->entityManager->getRepository(Report::class)->findOneBy(['region' => $region, 'month' => new DateTimeImmutable($month, $utc)]);
        if (null !== $existing) {
            $this->entityManager->remove($existing);
            $this->entityManager->flush();
        }
        $report = new Report($region, new DateTimeImmutable($month, $utc));
        $report->record('planets-in-region', new FigureResult(
            $value,
            array_map(static fn (string $d) => new DateTimeImmutable($d, $utc), $asOf),
            $flags,
        ), new DateTimeImmutable('now', $utc));
        if (null !== $closedOn) {
            $report->close(new DateTimeImmutable($closedOn, $utc));
        }
        $this->entityManager->persist($report);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
