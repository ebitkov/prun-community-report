# Report core Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Stored Live and Closed Reports (Region × month) materialized after every non-failed sync, closed on schedule,
and rendered by the Report page, proven with the Figure Planets in Region.

**Architecture:** `Report` + `ReportFigure` Doctrine entities; Figures are tagged services computing pure
`FigureResult`s from a read-only `ReportInput` that `ReportInputLoader` builds; sync phases 5 (Materialize) and 6
(Close) drive them; the controller renders stored records only, deriving the stale mark and the Data gaps note at
render.

**Tech Stack:** PHP 8.4, Symfony 8.2, Doctrine ORM (SQLite), Twig, PHPUnit, PHPStan level 6.

**Spec:** `docs/superpowers/specs/2026-12-21-report-core-design.md` (read it with this plan).

## Global Constraints

- Branch `report-core` (stacked on `sites-ingestion`). One commit per task; messages in the repo's style
  ("Add …"), ending with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- All dates are UTC calendar days (`date_immutable`, `Y-m-d`); a Report's `month` is its first day.
- Close rule: first sync whose log entry is ok and whose own run status is ok, on or after the **3rd of the following
  month**. Never on a failed or degraded run.
- Stale Sites: a planet whose last FIO upload stamp (`SitesUpload.uploadedAt`) is **more than 30 days** before D.
- Stale month-end value: an `asOf` date **more than 7 days** before min(today, month's last day); empty `asOf` is stale.
- Thresholds live as class constants and reach translations only as ICU parameters.
- Terms per `GLOSSARY.md`: Report, Live Report, Closed Report, Figure, Section, Methodology note, Base, Region.
- Checks before each commit: `vendor/bin/phpunit` green, `vendor/bin/phpstan analyse` clean (no new baseline entries).
- Migrations are generated with `bin/console make:migration` and committed; never hand-edit older ones.

## Review Focus

1. **The 1st and 2nd of a month:** last month is still Live and must be materialized with its own last day as
   reference date, while the new month's Reports are created. → Task 4, `testOnTheFirstBothMonthsAreMaterialized`.
2. **A Base first seen after the reference date** (opened 1 Dec) must not count as settled in November, even when
   November is materialized on 2 Dec. → Task 2, `testABaseFirstSeenAfterDIsNotSettled`.
3. **Year boundary:** December closes on 3 January of the next year; prev/next and archive links cross the year. →
   Task 1 `testClosesOnIsTheThirdOfTheFollowingMonth` (Dec, Feb rows), Task 5 `testDecemberClosesInJanuary`, Task 8
   `testMonthBarCrossesTheYear`.
4. **A second run on the day a month closed** (e.g. a rerun or a `--phase=materialize`) must not throw on the now
   Closed Report. → Task 5, `testARerunAfterTheCloseLeavesTheClosedReportAlone`.
5. **A Region with no planets or no Bases** renders 0 / 0, not an error. → Task 2 `testNoPlanets`, Task 8
   `testAllSixRegionsRenderTheCurrentMonth` (fixture leaves one Region empty).

---

### Task 1: Report and ReportFigure entities

**Files:**
- Create: `src/Report/ReportStatus.php`, `src/Report/ReportClosed.php`, `src/Report/FigureResult.php`,
  `src/Report/Flag.php`, `src/Entity/Report.php`, `src/Entity/ReportFigure.php`,
  `src/Repository/ReportRepository.php`, `migrations/Version2026122…php` (generated)
- Test: `tests/Report/ReportTest.php` (plain `TestCase`), `tests/Report/ReportRepositoryTest.php` (`DatabaseTestCase`)

**Interfaces:**
- Produces:
  - `enum ReportStatus: string { Live = 'live'; Closed = 'closed'; }`
  - `final class ReportClosed extends \LogicException`
  - `final readonly class Flag { __construct(public string $key, public array $params = []) }` (`array<string, int|string>`)
  - `final readonly class FigureResult { __construct(public array $value, public array $asOf, public array $flags = []) }`
    — `$asOf`: `array<string, DateTimeImmutable>` by source; `$flags`: `list<Flag>`
  - `Report::__construct(Region $region, DateTimeImmutable $month)` (normalises to the 1st, 00:00 UTC); `getRegion()`,
    `getMonth()`, `getStatus()`, `isLive(): bool`, `getClosedOn(): ?DateTimeImmutable`, `lastDay(): DateTimeImmutable`,
    `closesOn(): DateTimeImmutable`, `record(string $figure, FigureResult $result, DateTimeImmutable $computedAt): void`,
    `close(DateTimeImmutable $on): void`, `figure(string $key): ?ReportFigure`, `getFigures(): list<ReportFigure>`
  - `ReportFigure`: `getFigure(): string`, `getValue(): array`, `getComputedAt()`, `getAsOf(): array<string, string>`
    (`Y-m-d`), `getFlags(): list<array{key: string, params: array<string, int|string>}>`; constructor and `overwrite()`
    are `@internal`, called only by `Report::record()`
  - `ReportRepository::findOne(Region $region, DateTimeImmutable $month): ?Report`, `findLive(): list<Report>`,
    `findByRegion(Region $region): list<Report>` (month ascending)

- [ ] **Step 1: Write the failing tests**

`ReportTest`:
- `testRecordStoresTheResult`: `record('planets-in-region', new FigureResult(['settled' => 2], ['sites' => new DateTimeImmutable('2026-12-20')], [new Flag('stale_sites', ['count' => 1])]), $at)` → `figure('planets-in-region')` has value `['settled' => 2]`, asOf `['sites' => '2026-12-20']`, flags `[['key' => 'stale_sites', 'params' => ['count' => 1]]]`, computedAt `$at`.
- `testRecordOverwritesTheSameFigure`: two `record()` calls with the same key → `count(getFigures()) === 1`, second value wins.
- `testAClosedReportRefusesRecord`: `close(2027-01-03)` then `record(...)` → `expectException(ReportClosed::class)`; figures unchanged.
- `testAClosedReportRefusesASecondClose`.
- `testClosesOnIsTheThirdOfTheFollowingMonth` (data provider): `2026-12` → `2027-01-03`; `2027-02` → `2027-03-03`; `2026-11` → `2026-12-03`.
- `testLastDay`: `2027-02` → `2027-02-28`; `2028-02` → `2028-02-29`.
- `testTheMonthIsNormalisedToItsFirstDay`: `new Report(Region::Hortus, new DateTimeImmutable('2026-12-21 13:00'))` → `getMonth()` is `2026-12-01`.

`ReportRepositoryTest`:
- `testOneReportPerRegionAndMonth`: persisting two Reports for Hortus/2026-12 throws `UniqueConstraintViolationException`.
- `testFindLiveAndByRegion`: Closed + Live Reports → `findLive()` only Live; `findByRegion()` months ascending.
- `testRecordsSurviveAReload`: record, flush, `clear()`, reload → value/asOf/flags equal.

- [ ] **Step 2: Run them to see them fail**

Run: `vendor/bin/phpunit tests/Report`
Expected: FAIL, class `App\Entity\Report` not found.

- [ ] **Step 3: Implement the entities, value objects and repository**

`Report` unique constraint on (region, month); `ReportFigure` unique on (report, figure), `ManyToOne` to Report with
`onDelete: CASCADE`; JSON columns for value, asOf, flags. `Report::figures` one-to-many, `cascade: ['persist']`,
indexed by figure key is optional. Docblocks per the repo style (one-line class docblock saying what it is).

- [ ] **Step 4: Generate the migration**

Run: `bin/console make:migration` and inspect: two new tables only.

- [ ] **Step 5: Run the tests and phpstan**

Run: `vendor/bin/phpunit && vendor/bin/phpstan analyse`
Expected: PASS, no errors.

- [ ] **Step 6: Commit** — "Add Reports and their stored Figure records"

---

### Task 2: Figure contract, ReportInput and Planets in Region

**Files:**
- Create: `src/Report/Figure.php`, `src/Report/Section.php`, `src/Report/Shape.php`, `src/Report/ReportInput.php`,
  `src/Report/BaseSpan.php`, `src/Report/Figures.php`, `src/Report/Figure/PlanetsInRegion.php`
- Test: `tests/Report/Figure/PlanetsInRegionTest.php` (plain `TestCase`), `tests/Report/ReportInputTest.php`,
  `tests/Report/FiguresTest.php` (`KernelTestCase`)

**Interfaces:**
- Consumes: `FigureResult`, `Flag` (Task 1); `App\Sync\SyncStatus`.
- Produces:
  - `#[AutoconfigureTag] interface Figure { key(): string; section(): Section; shape(): Shape; unit(): string; sources(): list<string>; methodologyParameters(): array<string, int|string>; compute(ReportInput $input): FigureResult; }`
  - `enum Section: string { Planets = 'planets'; Demography = 'demography'; Players = 'players'; Markets = 'markets'; label(): string }` — case order is report order
  - `enum Shape: string { DailySeries = 'daily-series'; WeeklySeries = 'weekly-series'; MonthEnd = 'month-end'; label(): string }` — labels "Daily series", "Weekly series", "Month-end value"
  - `final readonly class BaseSpan { __construct(int $planetId, int $companyId, bool $ghost, DateTimeImmutable $firstSeenOn, DateTimeImmutable $lastSeenOn, ?DateTimeImmutable $closedOn); validOn(DateTimeImmutable $day): bool }` — `firstSeenOn <= day && (closedOn === null || closedOn > day)`
  - `final readonly class ReportInput { __construct(Region $region, DateTimeImmutable $month, DateTimeImmutable $referenceDate, list<int> $planets, list<BaseSpan> $bases, array<int, DateTimeImmutable> $lastUploadOn, array<string, array<string, SyncStatus>> $days); latestObservedDay(string $dataset): ?DateTimeImmutable }` — `$days` keyed `Y-m-d` → dataset → status, every logged day ≤ referenceDate; `latestObservedDay` = latest day ≤ referenceDate whose dataset is Ok or Degraded
  - `Figures::__construct(#[AutowireIterator(Figure::class)] iterable $figures)`; `all(): list<Figure>` ordered by Section case order, then registration order; `bySection(): array<string, list<Figure>>` (non-empty Sections only); `get(string $key): Figure`; throws `LogicException` on duplicate keys
  - `PlanetsInRegion`: key `planets-in-region`, Section Planets, Shape MonthEnd, unit `planets`, sources `['sites']`, `public const int STALE_SITES_DAYS = 30`, `methodologyParameters()` → `['stale_sites_days' => 30]`

- [ ] **Step 1: Write the failing tests**

`PlanetsInRegionTest` (build `ReportInput`s inline; helper `input(array $planets, array $bases, array $days, array $uploads = [], string $reference = '2026-12-20')`):
- `testSettledAndUnsettledAtTheLatestObservedDay`: planets 1,2,3; Base on 1 valid on 12-18; days 12-18 sites ok, 12-19/12-20 absent → value `['settled' => 1, 'unsettled' => 2]`, asOf `['sites' => 2026-12-18]`.
- `testDegradedCountsAsObserved`: latest day degraded → it is D.
- `testABaseClosedOnDIsNotSettled`: `closedOn == D` → unsettled.
- `testABaseFirstSeenAfterDIsNotSettled`: November input, reference 2026-11-30, days through 11-30 ok, Base first seen 2026-12-01 → settled 0.
- `testSeveralBasesOnOnePlanetCountOnce`.
- `testGhostBasesCount`.
- `testNoObservedDayInTheMonthFallsBackToTheLatestBefore`: only 2026-11-28 ok, month December → asOf `2026-11-28`.
- `testNoSitesDataAtAll`: no ok day → all unsettled, `asOf === []`.
- `testNoPlanets`: → `['settled' => 0, 'unsettled' => 0]`.
- `testStaleSitesFlag`: D = 12-20; settled planet A last upload 11-19 (31 days), B 11-20 (30 days) → flags `[new Flag('stale_sites', ['count' => 1])]`; with no stale planet → `[]`.

`ReportInputTest`: `testLatestObservedDayIgnoresFailedAndLaterDays`.

`FiguresTest`: `testPlanetsInRegionIsRegistered` (`get('planets-in-region')` is a `PlanetsInRegion`; `bySection()` keys `['planets']`).

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Report` → FAIL, classes missing.

- [ ] **Step 3: Implement** the files above. `compute()` reads only its input; no services, no clock.

- [ ] **Step 4: Run tests and phpstan** — PASS.

- [ ] **Step 5: Commit** — "Add the Figure contract and Planets in Region"

---

### Task 3: ReportInputLoader

**Files:**
- Create: `src/Report/ReportInputLoader.php`
- Modify: `src/Repository/BaseIntervalRepository.php` (add a query), `src/Repository/Planet/SitesUploadRepository.php` (add a query)
- Test: `tests/Report/ReportInputLoaderTest.php` (`DatabaseTestCase`), `tests/Report/ReportWorld.php` (fixture helper)

**Interfaces:**
- Consumes: `ReportInput`, `BaseSpan` (Task 2); entities `Planet`, `Company`, `BaseInterval`, `SitesUpload`, `SyncRun`.
- Produces:
  - `ReportInputLoader::load(Region $region, DateTimeImmutable $month, DateTimeImmutable $referenceDate): ReportInput`
  - `BaseIntervalRepository::findOverlapping(list<int> $planetIds, DateTimeImmutable $from, DateTimeImmutable $to): list<BaseInterval>` — `firstSeenOn <= to AND (closedOn IS NULL OR closedOn > from)`
  - `SitesUploadRepository::latestUploadByPlanet(list<int> $planetIds, DateTimeImmutable $observedBy): array<int, DateTimeImmutable>` — per planet, the max `uploadedAt` among uploads with `observedOn <= observedBy`, returned as its UTC day
  - Test helper `ReportWorld` (used by Tasks 3–8): `__construct(EntityManagerInterface)`; `planet(string $naturalId, ?Region $region): Planet`; `company(string $fioId): Company`; `base(Planet, Company, string $firstSeenOn, ?string $closedOn = null, bool $ghost = false): BaseInterval`; `upload(Planet, string $uploadedAt, string $observedOn): SitesUpload`; `logDay(string $date, SyncStatus $sites, ?SyncStatus $overall = null): SyncRun` (overall defaults to `$sites`); `flush()`

- [ ] **Step 1: Write the failing tests**
- `testOnlyPlanetsCurrentlyInTheRegion`: planets in Hortus, Antares, none → `planets` lists only the Hortus one; after `setRegion(Region::Antares)` on it and reload → empty.
- `testBasesOverlappingTheMonth`: intervals closed 2026-11-30 (excluded for December), closed 2026-12-01 (included), open, first seen 2027-01-02 (excluded with reference 2026-12-31) → exactly the included ones, as `BaseSpan`s with the right dates.
- `testLastUploadUsesFiosStamp`: upload `uploadedAt 2026-10-01 08:00`, `observedOn 2026-12-01` → `lastUploadOn[id] == 2026-10-01`.
- `testUploadsObservedAfterTheReferenceAreIgnored`.
- `testDaysHoldTheDatasetStatusesUpToTheReference`: log 12-19 (sites ok), 12-20 (sites failed), 12-22 → `days` has `2026-12-19`, `2026-12-20`, not 12-22.

- [ ] **Step 2: Run them to see them fail.**
- [ ] **Step 3: Implement** (one query each for planets, intervals, uploads, sync runs with datasets; map to value objects; ids not entities).
- [ ] **Step 4: Run tests and phpstan** — PASS.
- [ ] **Step 5: Commit** — "Add the loader of a Report's input"

---

### Task 4: Materialize phase

**Files:**
- Create: `src/Report/Materializer.php`
- Modify: `src/Sync/Phase/MaterializePhase.php`, `src/Sync/SyncRunLog.php` (add `statusOf`)
- Test: `tests/Report/MaterializePhaseTest.php` (`DatabaseTestCase`), extend `tests/Sync/SyncRunLogTest.php`

**Interfaces:**
- Consumes: Tasks 1–3.
- Produces:
  - `SyncRunLog::statusOf(DateTimeImmutable $date): ?SyncStatus`
  - `Materializer::compute(ReportInput $input): array<string, FigureResult>` keyed by Figure key, in `Figures::all()` order
  - `MaterializePhase::run(Run $run)`: log status of `$run->date` null or Failed → return. Else create missing Live
    Reports for every Region for `$run->date`'s month; for each `findLive()` Report, reference date =
    min(`$run->date`, `lastDay()`), load, compute, `record()` with `computedAt = $clock->now()`; one flush.

- [ ] **Step 1: Write the failing tests** (use `ReportWorld`, `self::mockTime()`, call the phase service directly with `new Run(date)` or `new Run(date, logged: false)`)
- `testAFailedDayMaterializesNothing`: log 12-21 failed → no `Report` rows.
- `testAnOkDayCreatesAndFillsTheMonthsReports`: log ok → 6 Reports for 2026-12, each with a `planets-in-region` record.
- `testADegradedDayMaterializes`.
- `testADebugRunAfterAFailedDayMaterializesNothing`: log 12-21 failed, `new Run(12-21, logged: false)` → nothing.
- `testOnTheFirstBothMonthsAreMaterialized`: November Live exists; run 2026-12-01 ok → November record asOf ≤ 11-30 computed with reference 11-30 (a Base first seen 12-01 not counted), December created.
- `testARegionCorrectionRestatesTheLiveMonthOnly`: Closed November Hortus with settled 1; planet moves to Antares; materialize 12-21 → December Hortus settled 0, Antares 1; November value unchanged.
- `testDeterminism`: materialize twice (clock advanced) → values, asOf, flags identical; only computedAt differs.
- `SyncRunLogTest::testStatusOf` (null for an unlogged day).

- [ ] **Step 2: Run them to see them fail.**
- [ ] **Step 3: Implement** `Materializer` and the phase; keep the phase's docblock in the style of its neighbours.
- [ ] **Step 4: Run tests and phpstan** — PASS. Also `tests/Sync` still green (the phase now runs in `SyncCommandTest`).
- [ ] **Step 5: Commit** — "Materialize every Live Report after a sync"

---

### Task 5: Close phase

**Files:**
- Modify: `src/Sync/Phase/ClosePhase.php`
- Test: `tests/Report/ClosePhaseTest.php` (`DatabaseTestCase`)

**Interfaces:**
- Consumes: `ReportRepository::findLive()`, `Report::close()`, `Report::closesOn()`, `SyncRunLog::statusOf()`.
- Produces: `ClosePhase::run(Run $run)`: if `statusOf($run->date)` is Ok and `$run->status()` is Ok, close each Live
  Report with `getMonth() < first day of $run->date's month` and `$run->date >= closesOn()`, `closedOn = $run->date`;
  flush.

- [ ] **Step 1: Write the failing tests** (drive whole days through `SyncRunner` with `RecordingPhase`-style fakes or
  set up Reports + log directly and call Materialize then Close; use `self::mockTime()`)
- `testClosesOnTheFirstOkRunOnOrAfterTheThird`: November Live; ok run 12-02 → Live; ok run 12-03 → Closed, closedOn 12-03.
- `testAFailedRunNeverCloses` and `testADegradedRunNeverCloses` (log entry degraded on 12-03).
- `testARunWhoseMaterializeFailedDoesNotClose`: log ok, `$run->record('materialize', SyncStatus::Failed)` → Live.
- `testAFailingStreakAcrossTheThirdClosesOnTheFirstOkRun`: 12-02..12-05 failed, 12-06 ok → closed on 12-06.
- `testFebruaryClosesOnTheThirdOfMarch`: February 2027 Live; ok runs 03-02 (Live), 03-03 (Closed).
- `testDecemberClosesInJanuary`: ok run 2027-01-03 closes December 2026.
- `testTheCurrentMonthNeverCloses`.
- `testAClosedReportIgnoresLateData`: close November, then add a Base first seen 11-15 and materialize 12-10 → November value unchanged.
- `testAFigureAddedLaterIsNotAddedToAClosedReport`: close November; register a test-only Figure (`tests/Report/Fake/LateFigure.php`, registered only under `when@test` in `config/services.yaml`) and materialize → December has it, November doesn't.
- `testARerunAfterTheCloseLeavesTheClosedReportAlone`: after closing on 12-03, run Materialize + Close again on 12-03 → no exception, November unchanged.
- `testADebugCloseRunAfterAFailedDayClosesNothing`: log 12-03 failed, `new Run(12-03, logged: false)` → Live.

- [ ] **Step 2: Run them to see them fail.**
- [ ] **Step 3: Implement** the phase.
- [ ] **Step 4: Run tests and phpstan** — PASS.
- [ ] **Step 5: Commit** — "Close a month on the first ok sync on or after the 3rd"

---

### Task 6: Staleness and the Data gaps note

**Files:**
- Create: `src/Report/Staleness.php`, `src/Report/DataGaps.php`, `src/Report/DataGapsNote.php`
- Test: `tests/Report/StalenessTest.php` (plain), `tests/Report/DataGapsTest.php` (`DatabaseTestCase`)

**Interfaces:**
- Consumes: `Report`, `ReportFigure`, `Figures`, `SyncRun`.
- Produces:
  - `final class Staleness { public const int MAX_AGE_DAYS = 7; public static function isStale(Report $report, array $asOf, DateTimeImmutable $today): bool }` — `$asOf` as stored (`array<string, string>`); reference = min(today, `lastDay()`); stale when `$asOf === []` or any date < reference − 7 days
  - `final readonly class DataGapsNote { __construct(list<DateTimeImmutable> $notObservedDays, list<string> $flaggedFigures); isEmpty(): bool }`
  - `DataGaps::for(Report $report, DateTimeImmutable $today): ?DataGapsNote` — null unless the Report is Closed;
    not-observed days = days 1..lastDay with no log entry, or with any dataset in the union of `Figures::all()` sources
    missing or Failed; flagged = Figure keys whose record has flags or `Staleness::isStale` (month-end shape only),
    in `Figures::all()` order

- [ ] **Step 1: Write the failing tests**
- `StalenessTest` (provider): Live December, today 12-21: asOf 12-14 → not stale (7 days), 12-13 → stale; Closed November: asOf 11-23 → not stale, 11-22 → stale, regardless of today 2027-06-01; Live November on 12-15 with asOf 11-30 → not stale; `[]` → stale.
- `DataGapsTest`: `testALiveReportHasNoNote`; `testNotObservedDaysAreMissingOrFailedSitesDays` (log ok every day but 11-04 failed and 11-05 missing → days `[11-04, 11-05]`); `testFlaggedFiguresAreListed` (record with a `stale_sites` flag → `['planets-in-region']`); `testACleanMonthGivesAnEmptyNote`.

- [ ] **Step 2: Run them to see them fail.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run tests and phpstan** — PASS.
- [ ] **Step 5: Commit** — "Add the stale mark and the Data gaps note"

---

### Task 7: Methodology translations and their gate

**Files:**
- Create: `translations/methodology+intl-icu.en.yaml`
- Test: `tests/Report/MethodologyTest.php` (`KernelTestCase`)

**Interfaces:**
- Consumes: `Figures`, `Figure::methodologyParameters()`, `PlanetsInRegion::STALE_SITES_DAYS`, `Staleness::MAX_AGE_DAYS`.
- Produces: domain `methodology` with keys
  - `planets-in-region.what|source|gaps|caveats`, `planets-in-region.flags.stale_sites` (`{count}`)
  - `about.region`, `about.sync`, `about.gaps_legend`, `about.live`, `about.closed`
  - `data_gaps.title` ("Data gaps this month"), `data_gaps.days` (`{days}`), `data_gaps.figures`
  - `report.live_banner` (`{as_of}`, `{closes_on}`), `report.closed_banner` (`{closed_on}`), `report.provisional`,
    `report.stale` (`{max_age_days}`), `report.not_available`, `report.not_computed`, `report.how_measured`
  - Parameters available to every methodology message: `stale_sites_days`, `max_age_days` (from the constants)

Content of Planets in Region per the spec's Methodology section; banner wording exactly as in #19 (copied in the spec).
`report.*` sits in this domain so all Report copy is in one file.

- [ ] **Step 1: Write the failing test**
- `testEveryFigureHasWhatSourceAndGaps`: for each `Figures::all()` and each of `what`, `source`, `gaps`: `$translator->trans("$key.$field", $figure->methodologyParameters() + ['max_age_days' => 7], 'methodology')` is non-empty and `!== "$key.$field"`.
- `testThresholdsComeFromTheConstants`: `planets-in-region.caveats` contains `(string) PlanetsInRegion::STALE_SITES_DAYS`; `planets-in-region.gaps` contains `(string) Staleness::MAX_AGE_DAYS`; the YAML file itself contains neither `30` nor `7` as a literal word (grep the file).
- [ ] **Step 2: Run it to see it fail.**
- [ ] **Step 3: Write the YAML.**
- [ ] **Step 4: Run tests** — PASS. Also `bin/console lint:yaml translations`.
- [ ] **Step 5: Commit** — "Add the methodology notes and their gate"

---

### Task 8: The Report page

**Files:**
- Modify: `src/Controller/ReportController.php`, `templates/report/dashboard.html.twig`,
  `templates/report/template.html.twig`, `src/Nav.php` (remove the `report` menu)
- Create: `templates/report/_month_bar.html.twig`, `templates/report/_sidebar.html.twig`,
  `templates/report/_figure.html.twig`, `templates/report/_about.html.twig`,
  `templates/report/figure/planets-in-region.html.twig`
- Test: `tests/Controller/ReportPageTest.php` (`WebTestCase`, schema reset as in `PagesTest`, `ReportWorld`, `ClockSensitiveTrait`)

**Interfaces:**
- Consumes: `ReportRepository`, `Figures`, `Staleness`, `DataGaps`, `ClockInterface`.
- Produces (template variables of `report/dashboard.html.twig`): `report: Report`, `regions: list<Region>`,
  `archive: list<Report>` (this Region, month ascending), `previous: ?Report`, `next: ?Report`,
  `sections: array<string, list<Figure>>`, `records: array<string, ReportFigure>`, `stale: array<string, bool>`,
  `asOf: ?DateTimeImmutable` (latest date over all records' asOf), `gaps: ?DataGapsNote`,
  `methodologyParameters: array<string, int|string>` (merged from all Figures plus `max_age_days`).

Behaviour:
- `/report/{region}` → 302 to the newest Report's `month`/`year` (current UTC month if none); unknown Region → 404
  (`createNotFoundException`, replacing the `BadRequestException`). A month with no Report → 404. Route path and name
  unchanged.
- Sidebar (override `{% block sidebar %}` in `dashboard.html.twig` with `_sidebar.html.twig`): outline (Section links,
  Figures nested, then "About this Report" → `#about`), then the six Regions linking to the same month/year.
- `template.html.twig` stops setting `sidebar_menu = 'report'`; `Nav::$menus['report']` goes. The `main` menu is untouched.
- The two old chart components are no longer rendered; their classes and templates stay.
- Banners, badges, chart box, fold-out, gaps note and About per the spec's Page section; all copy from the
  `methodology` domain (Task 7), month names from `datetime`.

- [ ] **Step 1: Write the failing tests**
- `testALiveReport`: mock time 2026-12-21, Live Hortus December with a record → 200; `h1` text `Hortus · December 2026`; `.alert-warning` contains "provisional" and the closes-on date 3 January 2027 (in whatever date format the template uses); `#planets-in-region .badge` contains "provisional"; the chart box reads "Month-end value · planets"; settled/unsettled numbers shown; a `stale_sites` flag on the record renders its message under the Figure.
- `testAStaleValueIsMarked`: Live December, today 12-21, record asOf `sites: 2026-12-10` → the stale mark appears in the Figure heading; with asOf 12-20 it does not.
- `testAClosedReport`: Closed November with log gap on 11-04 → `.alert-light` contains "Closed on"; `#data-gaps` lists 4 November; no provisional badge.
- `testAFigureWithoutRecordOnAClosedReportIsNotAvailable`.
- `testUnknownRegionIs404` (`/report/atlantis/12/2026`) and `testAMonthWithoutReportIs404` (`/report/hortus/01/2020`).
- `testTheBareRegionUrlRedirectsToTheNewestReport`.
- `testMonthBarCrossesTheYear`: Reports Hortus 2026-12 (Closed) and 2027-01 (Live) → on January, "‹ Previous month" links `/report/hortus/12/2026`, archive shows `Dec` and `Jan•`, no "Next month ›" link.
- `testRegionLinksKeepTheMonth`: sidebar link for Antares is `/report/antares/12/2026`.
- `testAllSixRegionsRenderTheCurrentMonth`: run `MaterializePhase` for an ok day 2026-12-21 (Antares has no planets) → each of the six URLs 200 with the Figure heading.
- `testTheOldChartsAreGone`: no `[data-live-name-value="chart:planets"]`, no `chart:workforce-costs` on the page.
- Keep `PagesTest` green.

- [ ] **Step 2: Run them to see them fail.**
- [ ] **Step 3: Implement the controller and templates.** Reuse variant A's markup from branch `prototype/report-page` (`git show prototype/report-page:templates/report/prototype/variant-a.html.twig`) without its prototype data or switcher.
- [ ] **Step 4: Run all tests and phpstan** — PASS.
- [ ] **Step 5: Look at it** — `symfony serve` (or `bin/console server:start` equivalent), open `/report/hortus` after `bin/console app:sync --phase=materialize` on a dev database; check Live banner, outline, About.
- [ ] **Step 6: Commit** — "Render Live and Closed Reports on the Report page"
