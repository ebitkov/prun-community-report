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
        $world->upload($hortus, '2026-12-01 08:00', '2026-12-01');
        $world->cogcPeriod($hortus, '2026-12-14 00:00', '2026-12-21 00:00', 'ADVERTISING_CHEMISTRY');
        $world->populationReport($hortus, 1, '2026-12-03 10:00', ['pioneer' => 500, 'settler' => 120]);
        $world->populationReport($hortus, 2, '2026-12-10 10:00', ['pioneer' => 520, 'settler' => 130]);
        $world->logDay('2026-12-21', SyncStatus::Ok, others: ['planets' => SyncStatus::Ok, 'cogc' => SyncStatus::Ok, 'popr' => SyncStatus::Ok]);
        $world->flush();
        $phase = self::getContainer()->get(MaterializePhase::class);
        self::assertInstanceOf(MaterializePhase::class, $phase);
        $phase->run(new Run(new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC'))));

        foreach (Region::cases() as $region) {
            $crawler = $this->client->request('GET', '/report/' . $region->value . '/12/2026');
            self::assertResponseIsSuccessful($region->value);
            foreach (['planets-in-region', 'environment-distribution', 'cogc-programs', 'population', 'populous-planets', 'unemployment-open-jobs', 'players-in-region', 'bases-in-region', 'bases-per-player', 'players-gained-lost'] as $key) {
                self::assertSame(1, $crawler->filter('h3#' . $key)->count(), $region->value . ' ' . $key);
                self::assertSame(1, $crawler->filter('#' . $key . '-value')->count(), $region->value . ' ' . $key);
                self::assertStringContainsString('How this is measured', $crawler->filter('h3#' . $key)->nextAll()->filter('details')->first()->text());
            }
        }

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');
        self::assertSame(['Planets', 'Demography', 'Players'], $crawler->filter('h2[id]')->each(static fn ($h2) => $h2->text()));
        self::assertSame('650', $crawler->filter('#population-value tr[data-tier="total"] td')->eq(1)->text());
        self::assertSame('1 planet', $crawler->filter('#populous-planets-value tr[data-tier="settler"] .planets')->text());
        // Snapshot history starts with the upload on the 1st; only the 21st was logged, so the days before are bridged.
        self::assertSame(21, $crawler->filter('#players-in-region-value circle.point')->count());
        self::assertSame(20, $crawler->filter('#players-in-region-value circle.not-observed')->count());
        self::assertSame('1', $crawler->filter('#players-in-region-value .series-latest')->text());
        self::assertSame(
            ['Planets in Region', 'Environment distribution', 'COGC programs', 'Population', 'Populous planets', 'Unemployment and open jobs', 'Players in Region', 'Bases in Region', 'Bases per player', 'Players gained and lost'],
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

    public function testTheDailySnapshotSeriesShowGaps(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $points = [];
        foreach (range(1, 20) as $day) {
            $points[sprintf('2026-12-%02d', $day)] = ['value' => 100 + $day, 'observed' => !in_array($day, [5, 6], true), 'stale_share' => 20 === $day ? 0.125 : 0.0];
        }
        $this->record(Region::Hortus, '2026-12-01', 'players-in-region', ['sites' => '2026-12-20'], [
            'days' => $this->decemberDays(),
            'reference' => '2026-12-20',
            'points' => $points,
        ], [new Flag('stale_sites', ['days' => 1, 'max_percent' => 13])]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Daily series · players', $crawler->filter('#players-in-region-box')->text());
        self::assertSame('120', $crawler->filter('#players-in-region-value .series-latest')->text());
        self::assertStringContainsString('players on 20 December', $crawler->filter('#players-in-region-value')->text());
        self::assertStringContainsString('13% of Bases on stale planets', $crawler->filter('#players-in-region-value')->text());
        self::assertSame(20, $crawler->filter('#players-in-region-value circle.point')->count());
        self::assertSame(['2026-12-05', '2026-12-06'], $crawler->filter('#players-in-region-value circle.not-observed')->each(static fn ($c) => $c->attr('data-day')));
        // The segments into, between and out of the two bridged days are dashed.
        self::assertSame(3, $crawler->filter('#players-in-region-value line.segment.bridged')->count());
        self::assertSame(19, $crawler->filter('#players-in-region-value line.segment')->count());
        self::assertSame(1, $crawler->filter('#players-in-region-value rect.not-reached')->count());
        self::assertStringContainsString('some Bases were on planets whose Sites data is older than 30 days (at most 13%)', $crawler->filter('h3#players-in-region')->nextAll()->filter('.figure-flags')->first()->text());
        $note = $crawler->filter('h3#players-in-region')->nextAll()->filter('details')->first()->text();
        self::assertStringContainsString('bridged', $note);
        self::assertStringContainsString('older than 30 days is stale', $note);
    }

    public function testPlayersGainedAndLostShowTheirSpans(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $points = [];
        foreach (range(2, 20) as $day) {
            $points[sprintf('2026-12-%02d', $day)] = ['gained' => 0, 'lost' => 0, 'observed' => !in_array($day, [4, 5, 6], true), 'from' => null];
        }
        $points['2026-12-07'] = ['gained' => 2, 'lost' => 1, 'observed' => true, 'from' => '2026-12-04'];
        $points['2026-12-10']['gained'] = 1;
        $this->record(Region::Hortus, '2026-12-01', 'players-gained-lost', ['sites' => '2026-12-20'], [
            'days' => $this->decemberDays(),
            'reference' => '2026-12-20',
            'points' => $points,
        ]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('3 gained, 1 lost this month', $crawler->filter('#players-gained-lost-value .series-totals')->text());
        self::assertSame(2, $crawler->filter('#players-gained-lost-value rect.bar.gained')->count());
        self::assertSame(1, $crawler->filter('#players-gained-lost-value rect.bar.lost')->count());
        self::assertSame(3, $crawler->filter('#players-gained-lost-value g.day.not-observed')->count());
        self::assertSame(1, $crawler->filter('#players-gained-lost-value g.spanned line.span')->count());
        self::assertSame('7 Dec: 2 gained, 1 lost, covers 4 Dec – 7 Dec', $crawler->filter('#players-gained-lost-value .spans li')->text());
        self::assertSame(1, $crawler->filter('#players-gained-lost-value rect.not-reached')->count());
        $note = $crawler->filter('h3#players-gained-lost')->nextAll()->filter('details')->first()->text();
        self::assertStringContainsString('moved within the Region on the same day is neither', $note);
        self::assertStringContainsString('earliest Live Report', $note);
    }

    public function testBasesPerPlayer(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->record(Region::Hortus, '2026-12-01', 'bases-per-player', ['sites' => '2026-12-20'], [
            'distribution' => [['bases' => 1, 'players' => 12], ['bases' => 2, 'players' => 3], ['bases' => 5, 'players' => 1]],
            'players' => 16,
            'bases' => 23,
        ]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Month-end value · players', $crawler->filter('#bases-per-player-box')->text());
        self::assertStringContainsString('16 players hold 23 Bases in the Region.', $crawler->filter('#bases-per-player-value')->text());
        self::assertSame(['1 Base', '2 Bases', '5 Bases'], $crawler->filter('#bases-per-player-value tr th')->each(static fn ($th) => $th->text()));
        self::assertSame('12 players', $crawler->filter('#bases-per-player-value tr[data-bases="1"] .players')->text());
        self::assertSame('1 player', $crawler->filter('#bases-per-player-value tr[data-bases="5"] .players')->text());
        self::assertSame(0, $crawler->filter('h3#bases-per-player .stale-mark')->count());
    }

    public function testThePopulation(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->record(Region::Hortus, '2026-12-01', 'population', ['popr' => '2026-12-21'], [
            'days' => ['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22'],
            'weeks' => [
                '2026-12-01' => ['tiers' => ['pioneer' => 1500, 'settler' => 20, 'technician' => 0, 'engineer' => 0, 'scientist' => 3], 'total' => 1523, 'planets' => 2, 'carried' => 0],
                '2026-12-08' => ['tiers' => ['pioneer' => 1500, 'settler' => 25, 'technician' => 0, 'engineer' => 0, 'scientist' => 4], 'total' => 1529, 'planets' => 2, 'carried' => 1],
                '2026-12-15' => ['tiers' => ['pioneer' => 1490, 'settler' => 25, 'technician' => 0, 'engineer' => 0, 'scientist' => 4], 'total' => 1519, 'planets' => 2, 'carried' => 0],
            ],
        ], [new Flag('carried_forward', ['week' => '8 December', 'count' => 1])]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Weekly series · people', $crawler->filter('#population-box')->text());
        self::assertSame(
            ['Tier', '1 Dec', '8 Dec*', '15 Dec', '22 Dec'],
            $crawler->filter('#population-value thead th')->each(static fn ($th) => $th->text()),
        );
        self::assertSame('includes 1 carried-forward planet', $crawler->filter('#population-value thead .carried')->attr('title'));
        self::assertSame(
            ['Pioneers', '1,500', '1,500', '1,490', '·'],
            $crawler->filter('#population-value tr[data-tier="pioneer"] > *')->each(static fn ($cell) => $cell->text()),
        );
        self::assertSame(
            ['Total', '1,523', '1,529', '1,519', '·'],
            $crawler->filter('#population-value tr[data-tier="total"] > *')->each(static fn ($cell) => $cell->text()),
        );
        self::assertSame(
            'The week of 8 December includes 1 carried-forward planet.',
            $crawler->filter('h3#population')->nextAll()->filter('.figure-flags')->first()->text(),
        );
        $note = $crawler->filter('h3#population')->nextAll()->filter('details')->first()->text();
        self::assertStringContainsString('every 7 days after it; the month has 4 weeks', $note);
        self::assertStringContainsString('for up to 4 weeks', $note);
    }

    public function testThePopulousPlanets(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $this->record(Region::Hortus, '2026-12-01', 'populous-planets', ['popr' => '2026-12-21'], [
            'tiers' => ['pioneer' => 12, 'settler' => 5, 'technician' => 1, 'engineer' => 0, 'scientist' => 0],
            'reporting' => 14,
        ]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Month-end value · planets', $crawler->filter('#populous-planets-box')->text());
        self::assertStringContainsString('14 planets of the Region reported this month. Planets with more than 100 people of each tier:', $crawler->filter('#populous-planets-value')->text());
        self::assertSame(['Pioneers', 'Settlers', 'Technicians', 'Engineers', 'Scientists'], $crawler->filter('#populous-planets-value tr th')->each(static fn ($th) => $th->text()));
        self::assertSame('12 planets', $crawler->filter('#populous-planets-value tr[data-tier="pioneer"] .planets')->text());
        self::assertSame('1 planet', $crawler->filter('#populous-planets-value tr[data-tier="technician"] .planets')->text());
        self::assertSame(0, $crawler->filter('h3#populous-planets .stale-mark')->count());
        self::assertStringContainsString('more than 100 people', $crawler->filter('h3#populous-planets')->nextAll()->filter('details')->first()->text());
    }

    public function testTheUnemploymentAndOpenJobs(): void
    {
        self::mockTime('2026-12-21 10:00:00');
        $none = ['pioneer' => 0, 'settler' => 0, 'technician' => 0, 'engineer' => 0, 'scientist' => 0];
        $this->record(Region::Hortus, '2026-12-01', 'unemployment-open-jobs', ['popr' => '2026-12-21'], [
            'days' => ['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22'],
            'weeks' => [
                '2026-12-01' => ['unemployment' => ['pioneer' => 0.14, 'settler' => 0.2, 'technician' => null, 'engineer' => null, 'scientist' => null], 'total' => 0.145455, 'open_jobs' => ['pioneer' => 1200] + $none, 'carried' => 0],
            ],
        ]);

        $crawler = $this->client->request('GET', '/report/hortus/12/2026');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Pioneers', '14.0%', '·', '·', '·'],
            $crawler->filter('#unemployment-open-jobs-value tr[data-unemployment="pioneer"] > *')->each(static fn ($cell) => $cell->text()),
        );
        self::assertSame('–', $crawler->filter('#unemployment-open-jobs-value tr[data-unemployment="scientist"] td')->first()->text());
        self::assertSame('14.5%', $crawler->filter('#unemployment-open-jobs-value tr[data-unemployment="total"] td')->first()->text());
        self::assertSame('1,200', $crawler->filter('#unemployment-open-jobs-value tr[data-open-jobs="pioneer"] td')->first()->text());
        self::assertStringContainsString('weighted by their population', $crawler->filter('h3#unemployment-open-jobs')->nextAll()->filter('details')->first()->text());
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
     * @param list<Flag>            $flags
     */
    private function record(Region $region, string $month, string $figure, array $asOf, array $value, array $flags = []): void
    {
        $utc = new DateTimeZone('UTC');
        $this->client->getKernel()->boot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $report = new Report($region, new DateTimeImmutable($month, $utc));
        $report->record($figure, new FigureResult(
            $value,
            array_map(static fn (string $d) => new DateTimeImmutable($d, $utc), $asOf),
            $flags,
        ), new DateTimeImmutable('now', $utc));
        $entityManager->persist($report);
        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * @return list<string>
     */
    private function decemberDays(): array
    {
        return array_map(static fn (int $day) => sprintf('2026-12-%02d', $day), range(1, 31));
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
