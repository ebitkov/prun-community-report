# Report core: Live and Closed Reports with Planets in Region

Issue: [#35](https://github.com/ebitkov/prun-community-report/issues/35). Decisions it builds on: #16, #18, #19, #21, #23.
Terms follow `GLOSSARY.md` (Report, Live Report, Closed Report, Figure, Section, Methodology note, Base, Region).

## Intent

Turn the Report from a page that queries the database on every view into a stored, dated object: one per Region and
calendar month, Live while its month is open and frozen once it closes. A Closed Report must never change, whatever
happens to the raw data later; that promise is the point of the work. One real Figure, **Planets in Region**, proves
the whole path: sync → materialize → close → page.

## Goals

- `Report` (Region × month, Live or Closed) and one stored record per Report × Figure.
- Sync phase 5 (Materialize) and phase 6 (Close) filled in.
- Aggregation as pure code over in-memory input; Live and Closed Reports share it.
- The Report page per #19 variant A, with methodology fold-outs from a translation file and an About block.
- Planets in Region, complete, with its methodology note.
- The owned tests listed in #35.

## Non-goals

- Any other Figure. Series rendering (hatching for days not yet reached, not-observed styling) comes with the first
  series Figure; this slice has only a month-end value, so there is nothing to hatch yet. *(Builder's call, noted.)*
- The Absolute / Relative % toggle (price series only).
- Backfilling Reports for months before the first materialization.

## Anti-goals

- A Closed Report whose numbers can change: no query-on-render data on the Report page, no cache standing in for
  stored records.
- A failed run that writes or closes anything.

## Decided with the user (this conversation)

- **The two existing charts leave the Report page** (the Planets doughnut `chart:planets` and `chart:workforce-costs`).
  Their components stay in the codebase; their own issues turn them into Figures. The page shows only stored Figures.
- **Approach:** a `Report` entity plus one `ReportFigure` row per Report × Figure; Figures are tagged services; the
  Materialize phase loads everything once into a read-only input that each Figure computes from.

### Approaches considered

| Approach | Trade-off | Verdict |
|---|---|---|
| Compute on render, cache | Little storage; but a Closed Report then depends on a cache and on raw data staying put | Rejected: contradicts #18 |
| One JSON blob per Report | One row; but no per-Figure "not available for this month", and #35 asks for a record per Report × Figure | Rejected |
| Figures query repositories themselves | Less loading code; but not pure, determinism and clock tests need a database | Rejected: #35 says aggregation is pure |
| **Report + ReportFigure rows, Figures as tagged services over an in-memory input** | Some loading code | **Chosen** |

## Design

Work happens on branch `report-core`, stacked on `sites-ingestion` (not yet merged), so Planets in Region counts real
Bases from the start.

### Model

**`Report`** (`src/Entity/Report.php`): `region` (Region enum), `month` (`date_immutable`, first day of the month,
UTC), `status` (`ReportStatus`: `live` | `closed`), `closedOn` (`date_immutable`, nullable). Unique on
(region, month). Holds its `ReportFigure`s (one-to-many, cascade persist).

- `record(string $figure, FigureResult $result, DateTimeImmutable $computedAt)`: creates or overwrites that Figure's
  row. Throws `ReportClosed` when the Report is closed. This is the only way to write a Figure record: `ReportFigure`
  has no public setters. That is "refuses writes at the model level".
- `close(DateTimeImmutable $on)`: Live → Closed, sets `closedOn`. Throws `ReportClosed` if already closed.
- `closesOn()`: the 3rd of the following month (the earliest possible close; shown in the Live banner).
- `figure(string $key): ?ReportFigure`.

**`ReportFigure`** (`src/Entity/ReportFigure.php`): `report`, `figure` (key string), `value` (JSON), `computedAt`,
`asOf` (JSON map source → `Y-m-d`, e.g. `{"sites": "2026-12-20"}`), `flags` (JSON list of `{key, params}`, rendered
through the methodology translations). Unique on (report, figure).

A migration adds both tables.

### Figures

`src/Report/Figure.php` (interface, autoconfigured tag, collected with `#[AutowireIterator]` like the sync phases):

- `key(): string` (`planets-in-region`; also the HTML anchor and the methodology key prefix)
- `section(): Section` (enum in report order: Planets, Demography, Players, Markets; label via translations)
- `shape(): Shape` (`DailySeries` | `WeeklySeries` | `MonthEnd`)
- `unit(): string`
- `sources(): list<string>` (e.g. `['sites']`, the sync-log dataset names it reads)
- `compute(ReportInput $input): FigureResult`, pure.

`FigureResult` (readonly): `value` (array, JSON-able), `asOf` (array<source, date>), `flags` (list).

A `Figures` registry service orders them by Section, then by registration order, and serves the page outline.

### Input and aggregation

`ReportInput` (readonly, no Doctrine objects) for one Region × month:

- `region`, `month`, `referenceDate`: the month's last day for a past month; today (run date) for the current month.
- `planets`: list of planet ids whose **current** Region is this one. Resolving Regions here, at every
  materialization, is what makes a Region correction restate Live months.
- `bases`: value objects (`planetId`, `companyId`, `ghost`, `firstSeenOn`, `lastSeenOn`, `closedOn`) for Base intervals
  on those planets that overlap the month.
- `lastUploadOn`: per planet, the UTC date of FIO's stamp (`SitesUpload.uploadedAt`) of the latest upload observed on or
  before referenceDate (for staleness; #21 dates staleness by FIO's upload, not by when we first saw it).
- `days`: per day of the month up to referenceDate, the sync-log status of each dataset (absent day = not observed).

`ReportInputLoader` (`src/Report/ReportInputLoader.php`) builds it with a few queries per Region. Everything after it
is pure: `Materializer::compute(ReportInput): array<key, FigureResult>`.

### Planets in Region

Month-end value. `value = {settled: int, unsettled: int}`.

- **As-of date D** for source `sites`: the latest day ≤ referenceDate whose sync-log entry has dataset `sites` ok or
  degraded (degraded still observes Sites, per #18). No such day in the month → the latest such day before it; none
  at all → D = null and the value is all-unsettled with an empty `asOf`.
- **Settled** at D: a Region planet with at least one Base interval valid on D: `firstSeenOn ≤ D` and
  (`closedOn` null or `closedOn > D`). Ghost-plot Bases count: they are Bases a Company holds. *(Builder's call,
  noted.)* **Unsettled** = Region planets − settled. With D null the Figure is stale by the empty-`asOf` rule below, so it is never shown as
  current and the Data gaps note names it.
- **Flag** `stale_sites` with `{count}` when settled planets' last upload is older than 30 days at D (the threshold
  from #21, a class constant).

### Materialize (phase 5)

In `MaterializePhase::run(Run $run)`:

1. Read the run date's sync-run log entry (written by phase 4). If it is missing or failed, do nothing; degraded
   proceeds. Reading the log rather than `$run->status()` means a one-phase debug run (`app:sync --phase=materialize`,
   not logged, its own status always ok) acts on the day's real outcome and can't write after a failed day.
   *(Builder's call, noted.)*
2. Ensure a Live Report exists for every Region for the run date's month (created on first materialization; this
   is how months come into being).
3. For every Live Report (current month and, in the first days of a month, the previous one): load the input, compute
   every Figure, `record()` each result with `computedAt = clock now`. Closed Reports are never loaded for writing.
4. One flush. A throw is caught by `SyncRunner` and recorded as the failed dataset `materialize`.

### Close (phase 6)

In `ClosePhase::run(Run $run)`: if the run date's sync-run log entry is ok **and** this run's own `$run->status()` is
ok (the latter includes Materialize having succeeded, so the frozen records are this run's; the former stops a
one-phase `--phase=close` debug run from closing after a failed day), close every Live Report whose month is before the run date's month and for which
run date ≥ `closesOn()`. `closedOn` = run date. A failed or degraded run closes nothing. The month stays Live through a
failing streak and closes on the first ok run afterwards.

Late data needs no handling: Closed Reports are never written again, and a Figure added later simply has no row in
them.

### Staleness (month-end values)

A pure function `Staleness::isStale(Report, ReportFigure, DateTimeImmutable $today)`: stale when any `asOf` date is
more than 7 days before the Report's reference date: the earlier of today and the month's last day. For the current
month that is today, as #21 says; for a past month (Live or Closed) it is the month's end, so the mark does not flip
when the Report closes. An empty `asOf` (no source data at all) is stale. Evaluated at render, so a Live Report kept
stale by a failing streak shows it; for a Closed Report it depends only on frozen data.
*(Builder's call: derive at render rather than store as a flag, noted.)* The 7-day threshold is a constant.

### Data gaps note (Closed Reports)

Derived at render from the sync log and the Report's records: the days of the month whose entry is missing or has a
failed `sites` dataset (the not-observed days for the Snapshot sources the Report's Figures use), and the Figures with
flags or a stale mark. Shown only on a Closed Report, only if non-empty. The sync log is never rewritten for past
days, so this stays fixed. *(Builder's call.)*

### Page

`ReportController` (`/report/{region}/{month}/{year}`, existing route shape):

- Unknown Region → **404** (today 400).
- No month given → redirect to the newest Report's month for that Region (fallback: current month).
- A month with no Report → 404.
- Loads the Report, its records, the archive (all Reports of the Region, newest last), the registered Figures.

`templates/report/dashboard.html.twig`, extending `report/template.html.twig`, following prototype variant A:

- **Month bar** above the title: "‹ Previous month" / archive strip (every month with a Report; `•` marks Live;
  current one bold) / "Next month ›". Previous/next link to the neighbouring Report and are hidden if none. Region
  kept.
- **Title** `<Region> · <Month> <Year>`.
- **Banner:** Live: yellow, "Figures are provisional and update daily. Data as of <latest asOf>. This Report closes on
  <closesOn>; after that its figures are frozen." Closed: neutral, "Closed on <closedOn>. These figures are frozen and
  will not change."
- Per Section an `<h2 id>`; per Figure an `<h3 id="<key>">` with a "provisional" badge on Live Reports and a stale
  mark when stale; a chart box with "<shape> · <unit>" and the Figure's own partial
  (`templates/report/figure/<key>.html.twig`); flags listed under it; a "How this is measured" `<details>` with the
  methodology fields. No record: "not available for this month" on a Closed Report, "not computed yet" on a Live one.
- Planets in Region renders as two numbers (settled, unsettled) and a proportional bar in plain HTML/CSS, no Chart.js.
  *(Builder's call.)*
- **Data gaps this month** note on Closed Reports (above).
- **About this Report** block at the end (`id="about"`): Region definition, daily UTC sync, gap-styling legend, what
  Live and Closed mean, all from `about.*`.
- **Sidebar:** the outline (Sections, Figures nested, then About), then the six Regions (month kept). The hard-coded
  `report` menu in `src/Nav.php` gives way to this; the `main` menu is unchanged.

### Methodology

`translations/methodology+intl-icu.en.yaml`, domain `methodology` (the `+intl-icu` suffix is how Symfony enables ICU
messages; #35 writes `methodology.en.yaml`). Keys `<figure>.what|source|gaps|caveats`, `about.*`, `data_gaps.*`,
flag messages under `<figure>.flags.<flag>`. Thresholds (30 days stale Sites, 7 days stale month-end) passed as ICU
parameters from the classes' constants, never written into the text.

Planets in Region's note: what (settled = at least one Base at the month's last observed day; unsettled = the
rest of the Region's planets), source (FIO v2 planet Sites, daily, dated by FIO's upload stamp), gaps (not-observed days
carry the last observation; stale mark after 7 days), caveats (stale planets counted at their last known state;
ghost plots count; Region membership as of today).

### Tests

- **Model:** `record()` and `close()` on a Closed Report throw.
- **Materialize:** a failed run writes nothing; an ok and a degraded run write every Figure for every Live Report;
  a Region correction restates the Live month and leaves a Closed one untouched; determinism (same raw data twice →
  identical value, asOf and flags).
- **Close** (with `MockClock`): closes on the first ok run on or after the 3rd; not on the 2nd; not on a failed or
  degraded run; a failing streak across the 3rd closes on the first ok run after; February → closes 3 March; a
  Closed Report ignores later data; a Figure registered later is absent from a Closed Report.
- **Staleness:** a month-end value is stale after 7 days, for the current month (against today) and a past month
  (against its end, unchanged by closing); an empty `asOf` is stale.
- **Debug runs:** `--phase=materialize` and `--phase=close` after a failed day write and close nothing.
- **Planets in Region:** settled/unsettled at D, interval boundaries (`closedOn == D` is not valid), no Bases,
  ghosts, stale-sites flag.
- **Methodology gate:** every registered Figure has non-empty `what`, `source`, `gaps`.
- **Page** (`WebTestCase`): Live Report (banner, provisional badge), Closed Report (banner, Data gaps note), unknown
  Region 404, all six Regions render the current month.

## Left to the builder

Class and file names beyond those above, query shapes in `ReportInputLoader`, CSS of the bar and badges, the exact
wording of `about.*` (within #19 and #21), and how the sidebar template is restructured.
