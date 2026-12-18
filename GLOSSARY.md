# Prosperous Universe Community Report

An unofficial, community-made report on the economic development of the game Prosperous Universe, built from data the
community has access to.

## Language

**Commodity Exchange (CX)**:
One of the six player markets (AI1, CI1, CI2, IC1, NC1, NC2), each anchoring one Region.
_Avoid_: Market (when meaning the exchange itself), station

**Region**:
The set of planets at most 5 FTL jumps from a CX for which that CX is the nearest, named after it (Antares,
Arclight, Benten, Hortus, Hubur, Moria). When two CXs are equally near, the planet belongs to the one whose faction
issues the planet's currency; if both share that faction, to the one closer in straight-line distance. A planet
belongs to at most one Region, and never changes Region; planets further than 5 jumps from every CX belong to none.
_Avoid_: Sector, area

**Void Pocket**:
A group of systems with no FTL connection to any CX; its planets belong to no Region.
_Avoid_: Unreachable planets, orphan systems

**Report**:
The economic report for one Region over one calendar month.
_Avoid_: Dashboard, monthly overview

**Live Report**:
A Report that has not closed yet: the current month's, and for the first days of a month also the previous month's
until it closes. Its figures are provisional and update as data arrives.
_Avoid_: Draft, current report

**Closed Report**:
A Report whose month has ended and that has closed, a few days into the following month to let late data arrive; its
figures are frozen and never change afterwards, even if source data is later corrected, and Figures added later are
not added to it.
_Avoid_: Archived report, final report

**Snapshot**:
One day's observation of data the game exposes only as its current state (e.g. which Company holds which Base),
recorded by the report itself because no source keeps that history.
_Avoid_: Backup, dump

**Section**:
A themed part of a Report (e.g. Planets, Demography) presenting a set of related figures.
_Avoid_: Chapter, page, widget

**Player**:
A person playing the game; in role-play, the CEO of exactly one Company.
_Avoid_: User

**Company**:
The in-game business a Player manages; one per Player, so counting Companies counts Players. It claims Bases.
_Avoid_: Corporation (a group of Companies), player (when meaning the business)

**Plot**:
A building slot on a planet; it belongs to the planet, whether claimed or not.
_Avoid_: Slot

**Site**:
A claimed Plot, claimed either by a Company or by the planet's infrastructure.
_Avoid_: Plot (when meaning a claimed one)

**Base**:
A Site claimed by a Company.
_Avoid_: Site (when meaning only players' Sites), outpost

**Figure**:
One measured quantity in a Section, computed for one Region. It is either a **series** (one point per day, or per
week where the game reports weekly, across the Report's month) or a **month-end value** (a single value or
distribution as of the month's last data; in a Live Report, as of the latest data).
_Avoid_: Metric, KPI, stat, chart (a chart is how a Figure is drawn)

**Methodology note**:
The explanation attached to a Figure of how it is measured: its definition, source, how gaps appear and its known
caveats. It describes the Figure, not one Report's data.
_Avoid_: Footnote, docs, help text
