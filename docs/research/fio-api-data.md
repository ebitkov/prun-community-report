# What economic data does the FIO API expose, live vs. historic?

Research for issue #12. Checked 2026-12-18.

## Sources

- **[S1] FIO REST OpenAPI spec (v1)**: https://doc.fnar.net/api.json, which the Swagger UI at https://doc.fnar.net/ loads.
- **[S2] FIORest source (v1 server, runs rest.fnar.net)**: https://gitlab.com/fnar/fio/fiorest, commit `f40301f2` (2026-12-05). The project is listed in the FNAR GitLab group, which https://fnar.net/page/about links to.
- **[S3] FIOAPI source (v2 server, runs api.fnar.net)**: https://gitlab.com/fnar/fio/fioapi, plus its live spec at https://api.fnar.net/swagger/v1/swagger.json.
- **[L] Live probes**: about 30 unauthenticated GET requests against rest.fnar.net and api.fnar.net on 2026-12-18, spaced 1 to 2 s apart. Sizes and history depths quoted below come from these responses.
- **[R] This repo**: `src/FIO/Client.php`, `src/Command/*`, `config/packages/http_client.yaml`, and the planet index in `ebitkov/fio-extension` (`csv/planets/index.csv`).

## Key facts that frame everything

1. **FIO is crowd-sourced.** Players' browser extensions upload what the game shows them. Each record carries `UserNameSubmitted` and `Timestamp` [S2, L], so a record is only as fresh as the last time some FIO user opened that screen. In `/planet/allplanets/full`, 3,426 of 4,576 planet records were last updated in 2024, 554 in 2025 and 596 in 2026 [L]. Montem's `/planet` record dates from 2025-06-17, while its infrastructure record dates from today [L]. **Every dataset needs a staleness check.**
2. **"History" in FIO means one of two things.** Either the game itself sends a time series (population reports, CXPC price candles, COGC program lists), and FIO upserts it by period so it builds up over time. Or there is no history: FIO overwrites the snapshot in place. Examples of overwritten snapshots are planet details, sites, exchange order books, local-market ads and company data [S2, L].
3. **There are two servers.** v1 `rest.fnar.net` is what this repo uses and what doc.fnar.net documents. v2 `api.fnar.net` is "the starting point for a new, improved FIO API" [S3 README]. v1 forwards incoming data to v2 (`FIOAPIForwarder.cs` [S2]). v2 has better query parameters (several planets per request, time ranges), but less back-history. Montem has 52 population reports in v2 (periods 251 to 302) against 287 in v1 (periods 16 to 302) [L].

## Data by Section area

"Snapshot" means current state only. "History" means a time series is returned.

### Planets

| Endpoint (v1 unless noted) | Granularity | Live / history | Notes |
|---|---|---|---|
| `/planet/allplanets/full` | all 4,576 planets, 1 request | snapshot | Same fields as `/planet/{id}`: environment, resources, `ProductionFees`, `COGCPrograms`, `COGCVotes`, `COGCUpkeep`, faction, LM/COGC/ADM/WAR/SHY flags, `PlanetTier`. About 35 MB, `max-age=86400` [L]. Not used by the repo yet. |
| `/planet/{id}` | per planet | snapshot. `COGCPrograms` holds the last ~10 weekly programs (short history) | Used by the repo (`getPlanet`) [R]. |
| `/planet/sites/{id}` | per planet, one row per plot | snapshot | Owner company (`OwnerCode`/`OwnerName`) and plot only. **No buildings or production** [L]. Used by the repo [R]. |
| `/planet/sites/all` (undocumented) | all planets | snapshot | Only `{PlanetNaturalId, SitesCount}` [S2, L]. |
| `/planet/allplanets/settled`, `/planet/basecount` (undocumented) | all planets / all companies | snapshot | Base count per planet with ADM/LM/COGC flags and governor, and base count per company [S2, L]. |
| `/infrastructure/{id}` → `InfrastructurePrograms` | per planet, weekly | **history**. Montem: 234 programs back to period 11 | Full log of the planet's COGC programs [L]. |
| `/infrastructure/{id}` → `InfrastructureProjects` | per planet, per project, per simulation period | **history** (stored as `{projectId}-{period}` [S2]) | Planetary-project levels and upkeep over time. 3,016 rows for Montem [L]. |
| v2 `/admincenter/{id}`, `/terms`, `/motions` | per planet ADM | **history** of terms (governor, parliament, candidates) and motions with votes | Only in v2 [S3, L]. |
| `/csv/planets`, `/csv/planetdetail`, `/csv/planetresources`, `/csv/planetproductionfees` | all planets | snapshot | Bulk CSV versions [S1]. |

### Demography

| Endpoint | Granularity | Live / history | Notes |
|---|---|---|---|
| `/infrastructure/{id}` → `InfrastructureReports` | per planet, **weekly** (one simulation period = 7 days) | **history**. Montem: periods 16 to 302 with no gaps, 2021-06-23 to 2026-12-16 [L] | For each of the 5 tiers: `NextPopulation*`, `PopulationDifference*`, `AverageHappiness*`, `UnemploymentRate*`, `OpenJobs*`, plus the six `NeedFulfillment*` values. This is the best historic dataset FIO has. Used by the repo [R]. |
| `/infrastructure/all` (undocumented) | all 4,576 planets in 1 request | **history** (all reports) | 14 MB gzip, about 51 s to serve, `max-age=3600`. 1,032 planets have reports, up to 288 periods each [L]. |
| `/csv/infrastructure/allreports` | all planets, CSV | **history** | 32 MB, 152,825 rows, `max-age=86400` [L]. |
| `/csv/infrastructure/allinfos` | all planets, CSV | per-period project rows | 31 MB, about 33 s [L]. |
| v2 `/csv/planetreports?planet=..&count=-1` | several planets per request | history (shorter, see above) | [S3, L] |
| `/global/workforceneeds` | global | static reference | Consumption per workforce tier. Used by the repo [R]. |

### Players

| Endpoint | Granularity | Live / history | Notes |
|---|---|---|---|
| `/company/all` (undocumented) | 43,227 companies in 1 request | snapshot | Each company has its `Planets` list, HQ planet and level, base permits, country/faction, corporation, `CreatedEpochMs` and ratings. 6 MB gzip, `max-age=3600` [S2, L]. |
| `/company/code/{code}`, `/company/name/{name}` | per company | snapshot | The spec marks these as auth-required [S1], but the server no longer enforces it [S2 `CompanyModule.cs`, L: HTTP 200 without a key]. |
| `/planet/sites/{id}` | per planet | snapshot | Which companies have bases on which planet. Base counts per region can be derived from this. |
| `/user/*`, `/sites/{user}`, `/workforce/{user}`, `/storage/{user}`, `/ship/*`, `/cxos/*` | per FIO user | snapshot | **Auth plus the user's permission grant** [S1]. Not usable for a public report. |

Player numbers over time (for example "new companies per month in region X") are **not** in FIO. They have to be built by diffing daily snapshots, or by bucketing `CreatedEpochMs` and the HQ planet.

### Markets

| Endpoint | Granularity | Live / history | Notes |
|---|---|---|---|
| `/exchange/cxpc/{MAT.CX}` | per ticker | **history** | Candles with `Open/Close/High/Low/Volume/Traded`. RAT.CI1: `DAY_ONE`/`DAY_THREE` back to 2023-07-24. `HOUR_*` intervals cover the last ~30 days, `MINUTE_*` the last ~7 days [L]. FIO keeps older entries on update [S2 `ExchangeModule.cs`], but the intraday data is still short. `max-age=3600`. |
| `/exchange/cxpc/{MAT.CX}/{epochMs}` | per ticker, since a timestamp | history | For incremental pulls [S1]. |
| `/exchange/cxpc/full` (undocumented) | all 2,214 tickers in 1 request | **history** | 23 MB gzip, about 28 s, `max-age=86400`. About 1.67 M candles [L]. |
| v2 `/cx/cxpc?ticker=..&from_time=..&to_time=..&interval=..` | filterable | history | [S3] |
| `/exchange/all` | all 2,214 tickers | snapshot | Ask/bid, supply/demand, average price. `max-age=900` [L]. |
| `/exchange/{MAT.CX}`, `/exchange/full` | per ticker / all with orders | snapshot | Order book, `Traded`, `VolumeAmount`, price bands, all-time high/low [L]. |
| `/csv/prices`, `/csv/orders`, `/csv/bids`, `/rain/prices` | all | snapshot | [S1] |
| `/localmarket/planet/{id}`, `/csv/localmarket/*` | per planet | snapshot | Open LM buy, sell and shipping ads only. Completed deals are not exposed [S1, L]. |
| v2 `/fx` | currency exchange | snapshot | [S3] |

CX volume and price per day are fully historic. CX-level data maps directly to Regions, since each Region is defined by its nearest CX.

### Production

There is **no public production dataset**. Production lines (`/production/{user}`, `/rain/userplanetproduction*`, v2 `/productionline`) all need auth plus a per-user permission grant [S1, S3]. Planet sites list owners, not buildings [L]. Public proxies:

- CX traded volume per material (CXPC, historic).
- Static recipes and buildings (`/recipes/{ticker}`, `/building/allbuildings`, `/csv/buildingrecipes`). `/recipes/allrecipes` is auth-only [S1].
- Planet resources and production fees.
- Workforce counts from the population reports (employment = population × (1 − unemployment)) as a rough measure of industrial activity.

## Auth

- Every read endpoint the report needs works **without a key** [L].
- The spec marks `/systemstars*` and `/company/*` as auth-required [S1]. The current v1 source does not enforce that, and both return 200 anonymously [S2, L]. The repo already calls them without a key [R]. Because the spec and the code disagree, the enforcement could come back.
- v1 auth is an `Authorization: <AuthToken>` header, with the token from `POST /auth/login` [S1]. v2 accepts `Authorization: FIOAPIKey <key>` or a Bearer JWT [S3]. A key only unlocks other users' data where they granted permission, so it adds nothing to a public report.

## Rate limits and etiquette

- **v1**: a leaky bucket of **30 requests per second per client IP** (keyed on X-Forwarded-For). Requests beyond that get **HTTP 429** [S2 `FIORestBootstrapper.cs`, `Nancy.LeakyBucket/LeakyBucketRateLimiter.cs`]. The server sits behind Cloudflare [L]. Writes to some shared endpoints are also throttled (`SharedRateLimitAttribute`, `EndpointLimiter`), but that does not affect reads.
- **v2** uses the same `SharedRateLimit` idea on its controllers [S3]. I did not find a global read limit in it.
- **No written usage policy was found**: none at doc.fnar.net, the fnar.net about page or in the READMEs. Sensible etiquette from what the server signals:
  - Honour `Cache-Control`. Planet, infrastructure, CXPC-full and CSV endpoints send `max-age=86400`, and `/exchange/all` sends 900 s [L]. Pulling these more than once a day gains nothing.
  - Prefer the bulk endpoints over thousands of per-planet calls.
  - Send `Accept-Encoding: gzip`.
  - Identify the app. The server's CORS whitelist includes an `X-FIO-Application` header [S2, S3].
  - Stay well under 30 requests per second. The repo's retry config (5 retries, 1 s delay [R]) would also retry on 429s.

## Request volume for a daily sync

From the `fio-extension` planet index, **1,880 of 4,576 planets** are within 5 jumps of at least one of the six CXs (587 of them have player sites) [R, L].

| Strategy | Requests per day | Payload |
|---|---|---|
| **Current repo pattern**: `fio:sync` queues `planet`, `planet-sites` and `infrastructure-report` for each planet [R] | 1,880 × 3 = **5,640**, plus about 5 global calls | `/infrastructure/{id}` is up to ~3 MB uncompressed for a busy planet (Montem), plus `/planet` about 10 KB and `/planet/sites` up to about 100 KB each. Expect hundreds of MB uncompressed per day, of which almost all is unchanged history. At about 1 request per second, serial, this takes about 1.5 h, comfortably under the limit. |
| **Bulk pattern**: `/planet/allplanets/full`, `/infrastructure/all` (or `/csv/infrastructure/allreports`), `/company/all`, `/exchange/all`, `/exchange/cxpc/full`, plus the existing static imports. Filter to Region planets locally. | **about 10** | About 35 + 14 + 6 + 0.4 + 23 MB (gzip where measured), roughly 80 MB in about 2 minutes |
| Bulk plus per-plot owners: add `/planet/sites/{id}` only for the 587 Region planets with player sites (or derive owners from `/company/all` → `Planets`) | about 600 | Small |

A daily pull only makes sense for snapshot data. The historic series (population reports, CXPC daily candles, COGC programs) arrive in full with every pull, so a weekly or monthly pull loses nothing except freshness. What does need a daily pull is the set of snapshots we want to turn into history ourselves: base and site ownership, company lists, CX order-book depth and LM ads.

## Side findings in this repo (not fixed)

- `ebitkov/fio-extension` `csv/planets/index.csv` has the columns `jumpsToAI1, CI1, CI2, IC1, IC2, NC1`. There is **no `jumpsToNC2`** [L], and `PlanetIndexEntry` mirrors that [R]. `FioSyncCommand` builds the property name `"jumpsTo" . PrUn::MARKETS[$region]`, and `hubur` maps to `NC2`, so `--region hubur` reads a property that doesn't exist. The `IC2` column is Hubur with the wrong label: every TD-203 planet (Hubur's system) has `jumpsToIC2 = 0` [L].
- `FioSyncCommand` queues planet imports only when `--region` is given. Without it, `$distanceToCx` stays `null` and nothing is queued [R].
