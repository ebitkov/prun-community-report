# Prosperous Universe Community Report

This is an unofficial economic report for [Prosperous Universe](https://prosperousuniverse.com/), made by the community,
with data from the [FNAR FIO API](https://doc.fnar.net/).

> [!NOTE]
> This project is still in development. The code, design and features can change drastically.

## Development

### Stack

- **PHP 8.4**
- **Symfony 8.2**, which includes i. a.:
    - **[Twig](https://twig.symfony.com/)** for templating
    - **[Doctrine](https://www.doctrine-project.org/)** for database object management
    - **[AssetMapper](https://www.doctrine-project.org/)** for asset management
    - **[Stimulus](https://ux.symfony.com/stimulus)** for interactive components
    - **[Chart.js](https://symfony.com/bundles/ux-chartjs/current/index.html)** for the graphs

### Installation

You'll need to have PHP and [Composer](https://getcomposer.org/) installed.

After cloning the repository:

1. Run `composer install` to install the dependencies
2. Run `php bin/console doctrine:migrations:migrate` to setup the local database (SQLite).
3. Run `php bin/console app:sync` to sync the data sources (see [Syncing](#syncing))
4. Run `php bin/console server:run` to start the local web server. After that, you can access the application at
   `http://localhost:8000`.

### Syncing

`app:sync` syncs every data source in fixed phases: reference data, Snapshots, history series, sync-run log,
materialize and close. Cron runs it every 15 minutes, but it runs at most once successfully per UTC day:

- it does nothing before 01:00 UTC, or once the day's run is ok;
- after a failed or degraded run it runs again on the next tick, and merges into the same day in the sync-run log;
- a lock keeps two syncs from running at once: a tick that finds it held exits quietly.

The reference-data phase takes materials, systems, planets, buildings and workforce needs from FIO's bulk endpoints, and
each planet's Region from [fio-extension](https://github.com/ebitkov/fio-extension)'s `csv/planets/index.csv`. If
fio-extension can't be reached, the run keeps the stored Regions and is degraded; before any Region is stored, it fails.

The Snapshots phase turns Sites from FIO v2 into Base intervals: one request per Region planet that has player Sites
(from `/planet/sitecount`) or an open Base interval, a few per second. Dates come from each planet's FIO upload stamp; a
planet whose stamp hasn't moved, or whose request failed, is not observed that day and keeps its intervals as they are.
Bases FIO flags as ghost plots are stored with that flag. The Sites dataset fails, writing nothing, when an answer
has the wrong shape, more than 10% of the planet requests fail, or one sync would close more than 20% of a Region's
open Bases; fewer failed requests degrade it.

The history-series phase keeps append-only raw series of the sources that hold their own history; each succeeds or
fails on its own. So far it holds:

- COGC: every planet's Chamber of Global Commerce program periods from FIO's `/planet/allplanets/full`, upserted by
  planet and period start. While no period is stored, it loads every period FIO holds (the launch backfill); after
  that it upserts only the periods that started in the last 28 days.
- POPR: every planet's weekly population reports from FIO's `/csv/infrastructure/allreports`, upserted by planet and
  simulation period. While no report is stored, it loads every report FIO holds (about 150,000), in one transaction so
  that a backfill that breaks off leaves nothing and runs again; after that it upserts only the reports of the last
  28 days. In the dev environment, run the first backfill with `--no-debug` (after
  `php bin/console cache:clear --no-debug`): Doctrine's debug log of every query doesn't fit in memory.

A correction from FIO overwrites the stored row, and a planet that is not stored degrades the dataset.

The materialize phase (phase 5) runs after every sync whose day isn't failed in the sync-run log: it creates the
month's Live Reports for all six Regions and recomputes the Figures of every Live Report. The close phase (phase 6)
closes past months: the first fully ok run (the day's log entry ok and the run's own status ok) on or after the 3rd of
the following month closes that month's Live Reports, which then never change. A degraded or failed run never closes.

After deploying the Reports for the first time, `php bin/console app:sync --phase=materialize` creates the current
month's Reports without waiting for the next sync; it goes by the day's real status in the sync-run log.

It prints nothing on success and errors on failure, so cron mail fires only when something breaks. To debug one
phase, run it on its own with `--phase`, e.g. `php bin/console app:sync --phase=reference-data`: it skips the daily
gate and doesn't write the sync-run log.

Set `FIO_API_KEY` in `.env.local` to send an FIO API key with every FIO request; without it, the app stays anonymous.

### Testing

Run `vendor/bin/phpunit` for the tests and `vendor/bin/phpstan analyse` for static analysis. The tests run against a
real SQLite database (`var/data_test.db`), with a mocked clock and a fake FIO (`tests/Fake/FakeFio.php`) in place of
any HTTP source. It answers from trimmed recordings of the real responses (`tests/Fixtures/recordings`), with anything
that names a user removed.

### Contribution

Contributions are welcome! Please review the issues for current tasks and projects and feel free to open a new issue or
pull request.
