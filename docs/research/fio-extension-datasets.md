# What fio-extension collects today, and how it runs

Research for issue #13. State as of 2026-12-18.

Sources read (primary only):

- `ebitkov/fio-extension` (public, the data repo), HEAD `9a6a628`: `README.md`, the `csv/` tree, git history.
- `ebitkov/fio-extension-aggregator` (private, the collector), HEAD `b7fc6e4`: `.github/workflows/*`, `bin/daily`, `.github/save_*`, `src/Command/*`, `src/FIO/Client.php`, `src/FIO/JumpCalculator.php`, `src/Globals.php`, `fio_data/`.
- This repo: `src/Command/FioSyncCommand.php`, `src/PrUn.php`, `src/FIO/Resource/Extension/PlanetIndexEntry.php`, `src/Twig/Components/Chart/WorkforceCosts.php`.

I read the code and did not run it.

## TL;DR

- fio-extension holds only output. A private Symfony app, **fio-extension-aggregator**, does all the work. It runs on GitHub Actions cron, calls the public FIO REST API (`rest.fnar.net`), writes CSVs into a checkout of fio-extension (a git submodule at `extension/`) and commits them as "Github Actions Bot" (`.github/save_reports`).
- It publishes 8 datasets. Only 4 of them are real time series inside the file: population consumption index, regional player counts, regional and per-planet site counts, and one player's site list. The others are snapshots that each run overwrites. The git history of fio-extension is the only record of their past values.
- **The most valuable historic asset is not published.** The aggregator's private repo keeps a raw copy of FIO `/csv/prices` every 6 hours since **2024-07-27**: 3,024 files, covering every material on all 6 CXs. Snapshots before 2025-04 were back-filled from "Historic data by Razenpok" (commit 2025-04-10). None of the published files except the PCI uses this history.
- All the daily series have one big hole: **2025-07-12/16 to about 2025-10-19, 95 days**. The raw price archive is also empty for 2025-08 and 2025-09. There is a second, 30-day hole in the player and site series (2025-12-11 to 2026-01-10), and many 1–7 day gaps.
- Coverage by Section: **Planets** is partly covered (snapshot only), **Demography** is thin (no population time series), **Players** is the best covered, **Markets** has only the PCI published (rich raw data is held back privately), and **Production** has only a current-day COGM snapshot.

## How it runs

| Workflow (aggregator `.github/workflows/`) | Cron (UTC) | What it does |
|---|---|---|
| `fio-collect-csv-prices.yaml` | `0 */6 * * *` (every 6 h) | `curl https://rest.fnar.net/csv/prices` → `fio_data/csv/prices/YYYY-MM-DD-HH-MM.csv` in the **aggregator** repo (`.github/save_data`) |
| `daily-aggregation.yaml` | `0 10 * * *` | Runs `bin/daily`: planet-sites (per region), collect players, player-count (per region), player sites for `Euu`, recipe COGM (6 CXs). Commit message "Daily Aggregation" |
| `weekly-aggregation.yaml` | `0 12 * * 0` (Sundays) | PCI (6 CXs, last 7 days of raw price files), `aggregate:planets --region X` ×6, `aggregate:planet-index`, `aggregate:planet:players --all`. Commit message "Weekly Aggregation" |
| `fio-ship-flights.yaml.disabled` | was hourly | Disabled. It left `fio_data/ship/flights/` with data for 2025-03-30 to 2025-05-25, for one user only (authenticated `/ship/flights/{user}`) |
| `delete-old-workflow-runs.yaml` | daily | Housekeeping only |

How a run works: PHP 8.5 and `symfony console`. It checks out fio-extension with the secret `EXTENSION_TOKEN`. It commits to fio-extension only when the CSVs changed, and then bumps the submodule pointer in the aggregator. Run logs are kept for 7 days.

FIO endpoints it uses (`src/FIO/Client.php`): `/csv/prices`, `/csv/planets`, `/planet/{id}`, `/planet/sites/{id}`, `/csv/infrastructure/report/{id}`, `/global/workforceneeds`, `/building/allbuildings`, `/systemstars`, `/systemstars/jumpcount/…`, `/company/all`, `/user/{name}` (authenticated). Most responses are cached for 24 h or forever.

Regions (`src/Globals.php`): antares=AI1 (ZV-307), benten=CI1 (UV-351), arclight=CI2 (AM-783), moria=NC1 (OT-580), hortus=IC1 (VH-331), **hubur="IC2" (TD-203)**. The aggregator calls Hubur's CX `IC2`, but this app calls it `NC2` (`src/PrUn.php`). See "Data-quality caveats".

## Dataset inventory

"Kind" says whether a file is a **series** (rows are appended over time) or a **snapshot** (each run overwrites it, so its past exists only in git history).

| Dataset (path under `csv/`) | Source (FIO) | Cadence | Kind | History (first → last) | Shape |
|---|---|---|---|---|---|
| `planets/index.csv` | `/csv/planets`, local jump graph from `/systemstars`, `/planet/sites` | weekly (scheduled) | snapshot | **only 2 commits: 2025-06-07 and 2026-02-15**, so its `playerSites` column is stale even though the weekly job succeeds | 4,576 rows: `planetNaturalId,planetName,jumpsToAI1,jumpsToCI1,jumpsToCI2,jumpsToIC1,jumpsToIC2,jumpsToNC1,playerSites` |
| `planets/<region>.csv` (×6) | `/planet/{id}`, last row of `/csv/infrastructure/report/{id}`, `/planet/sites/{id}` | weekly | snapshot | 2025-04-08 → 2026-12-14 (74 commits, about weekly; few in 2025-07 to 2025-10) | about 630–720 rows: environment (surface/gravity/temperature/pressure bucketed low/normal/high), population, difference and open jobs for each of the 5 tiers, `cogcStatus,cogcProgram,playerSites,jumpsTo*` |
| `population-consumption-index/<CX>.csv` (×6) | raw `/csv/prices` archive (mean of ask and bid) and `/global/workforceneeds` | weekly batch, **one row per day** | series | **2024-07-27** → 2026-12-13, about 760 rows | `dateEpoch` (12:00 UTC), cost of 100 workers per day for each tier (`pioneer…scientist`), and the daily mean price of 24 consumables (`DW,RAT,OVE,…,NST`) |
| `player/count/<region>.csv` (×6) | `/planet/sites` on that region's planets | daily | series | 2025-06-16 → 2026-12-17, about 400 rows | `date,total,unique`. **`total` counts players (companies) with at least one base in the region, not bases** (the README is wrong here). `unique` counts players found in no other region |
| `planet-sites/<region>.csv` (×6) | `/planet/sites` (sites without an owner, such as infrastructure, are excluded) | daily | series | 2025-06-14 → 2026-12-17, about 408 rows | `date,siteCount`. **The region here is every planet ≤5 jumps from that CX, so regions overlap.** This is not the nearest-CX rule. Some dates appear twice |
| `planet-sites/<PLANET>.csv` (639 files) | `/planet/sites/{id}` | daily | series | 2025-06-07 → today | `date,siteCount`. A planet gets a file only once someone has a base there, and no row is written for days with 0 sites |
| `planet-players/<PLANET>.csv` (848 files) | `/planet/sites/{id}`, `/company/all` | weekly | snapshot with a first-seen date | 2026-10-09 → 2026-12-14 (11 runs) | `date,player,companyName,companyCode`. `date` is the first run that saw the company there. A company that leaves is dropped without a trace, so departures are lost |
| `player/sites/euu.csv` | `/user/Euu` (authenticated) | daily | series (new planets only) | 2026-04-18 → 2026-08-20 | `date,planetNaturalId`, for one hard-coded player. Not a community dataset |
| `recipe/cogm/<CX>.csv` (×6) | `/building/allbuildings`, `/csv/prices` (**ask**), `/global/workforceneeds` | daily | snapshot | 2026-08-27 → 2026-12-17 (106 commits) | about 394 recipes: `buildingRecipeId,buildingTicker,recipeName,outputTicker,outputAmount,inputCost,workforceCost,depreciationCost,totalCogm,cogmPerUnit,marketPrice,margin,marginPercent`. Assumes 160.5 % efficiency, a 180-day depreciation and the rocky-surface building cost |
| `building/construction_costs/AI1.csv` | `/building/allbuildings`, AI1 ask | one-off | snapshot | only 2025-04-16 (1 commit) | 84 buildings: `ticker,name,baseCosts,surfaceIsRocky,…,pressureHigh` (environment surcharges) |

Not published (private aggregator repo only):

| Raw archive | Cadence | History | Shape |
|---|---|---|---|
| `fio_data/csv/prices/*.csv` | every 6 h | **2024-07-27 → 2026-12-18**, 3,024 snapshots; none for 2025-08 and 2025-09; 2025-07 and 2025-10 half-filled | the FIO `/csv/prices` table as is: `Ticker,MMBuy,MMSell` and, for each CX, `Average,AskAmt,AskPrice,AskAvail,BidAmt,BidPrice,BidAvail`; about 370 materials |
| `fio_data/ship/flights/` | hourly (disabled) | 2025-03-30 → 2025-05-25 | YAML, one user's flights |

## What this app uses today

Only `csv/planets/index.csv` (`FioSyncCommand`, region filter `jumpsTo<CX> <= 5`) and `csv/population-consumption-index/<CX>.csv` (`WorkforceCosts` chart).

## Coverage against candidate Sections

| Section | What exists | Gaps |
|---|---|---|
| **Planets** | Weekly snapshot per region: environment, COGC status and program, site count, distances. A daily site-count series per planet and per region | No series of COGC program changes (only the current one, and past ones only through git history). The planet's fertility, resources and faction are not exported. The per-region site series uses the overlapping ≤5-jump rule, not the nearest-CX rule. |
| **Demography** | Population, change and open jobs for each tier, from the latest POPR, in the weekly region snapshot. The PCI gives the cost of keeping workers fed | **No population time series** (weekly snapshots exist only in git history, with a gap from 2025-07 to 2025-10). No happiness or needs fulfilment, unemployment or POPR history, and no infrastructure (HB/LIB…) levels. |
| **Players** | Daily player count per region (total and unique), daily base counts, first-seen dates per planet since 2026-10 | Departures are not recorded. No churn or new-player figures. Player data is identified by name only, with no corp or faction. `player/count` counts players although its README says bases. |
| **Markets** | The PCI: daily cost per tier and daily mean price of 24 consumables on all 6 CXs since 2024-07 | **Nothing else from the 6-hourly price archive is published**, although it covers every material and CX since 2024-07-27. No traded volume (FIO `/csv/prices` has none; it would need `/exchange/…` CXPC history), no spreads or depth series, no MM buy/sell history. |
| **Production** | Daily COGM and margin per recipe and CX, as a snapshot. Building construction costs on AI1 (one-off, 2025-04) | No COGM history inside the files (only git history since 2026-08-27). No production volumes and no counts of buildings per region (FIO `/planet/sites` holds the buildings, but nobody aggregates them). Construction costs exist only for AI1 and are stale. |

## Data-quality caveats (for anyone consuming these)

1. **The Hubur CX label differs.** The aggregator and `index.csv` call TD-203 `IC2` (`jumpsToIC2`), and `index.csv` has no `jumpsToNC2` column. This app maps hubur to `NC2` (`src/PrUn.php`), so `FioSyncCommand --region hubur` reads `$planet->jumpsToNC2`, a property that `PlanetIndexEntry` does not define. The regional `planets/*.csv` files also have no `IC2`/`NC2` distance column.
2. **421 planets have `-1` for every distance.** `JumpCalculator` returns -1 when it cannot map a planet's system. Because `-1 <= 5` and nothing is less than -1, **all 421 end up in every region's `planets/<region>.csv`**, and this app's `<= 5` filter would also import them for every region.
3. The PCI averages ask and bid and counts a missing price as 0. Example: in the latest 30 rows for NC2, `MEA` and `LC` are 0, which pulls the scientist cost down to about 7.4k against about 49.6k on AI1. Rows are written in a weekly batch, so the newest data can be up to 7 days old.
4. Gaps: a 95-day hole in all daily series (PCI 2025-07-12 to 2025-10-15; player and site series 2025-07-16 to 2025-10-19), another 30 days (2025-12-11 to 2026-01-10) in the player and site series, and many 1–7 day gaps. Regional `planet-sites` files contain duplicate dates.
5. Per-planet `planet-sites` files write no row on days with 0 sites, so a gap could mean "empty" or "the collector did not run".
6. COGM and construction costs use **ask** prices. The PCI uses the mean of ask and bid. The README describes construction costs for all buildings but only AI1 exists.

## Obvious next steps (input for later tickets, not decisions)

- Fix the Hubur `IC2`/`NC2` label and the `-1` region leak at the source (in the aggregator).
- Publish aggregates of the private price archive, for example a daily VWAP-like mean, ask and bid per material and CX, as a series. This covers Markets back to 2024-07 at little cost.
- Turn the snapshots that matter into series by appending dated rows: regional population per tier, COGC program per planet, COGM per recipe. Git history could back-fill them to 2025-04 (planets) and 2026-08 (COGM).
- Record departures in `planet-players`, or switch to a dated event log.
- Add building counts per type and region (from `/planet/sites` buildings) to give Production a base.
