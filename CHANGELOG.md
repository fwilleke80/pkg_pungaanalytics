# Changelog

## 0.15.4 — 2026-12-02

- Fix administrator rendering failure caused by the unregistered `bootstrap.tooltip` script dependency. Detect Joomla’s combined `bootstrap.popover` provider (or a separately registered tooltip provider) and retain native SVG titles when neither exists. Preserve chart highlighting and report interactions.
- Add asset registration regression coverage for combined, separate and missing providers.

## 0.15.3 — 2026-12-02

- Use Joomla Bootstrap tooltips for all administrator SVG chart data, with a short hover delay, plain-text labels and keyboard focus support; retain native SVG titles when JavaScript or Bootstrap is unavailable.
- Highlight hovered/focused bars and pie slices immediately, dim surrounding data, and respect reduced-motion preferences. Pie tooltips include counts and percentages; sector paths provide individual hit areas.
- Reinitialise chart interactions after in-place full-report sorting and dispose active tooltips before replacing the report.

## 0.15.2 — 2026-12-01

- Preserve the Joomla administrator submenu when sorting dashboard tables; full reports sort in place with normal navigation as a fallback.
- Keep sort indicators attached to the final word of table headings without forcing long labels onto a single line.
- Expand the optional Punga Sentinel Dashboard summary with live protection status, aggregate counters, UTC activity chart, top blocked bots and networks, and rule-type breakdown; briefly cache the read-only summary.
- Add exact-host Block referrer shortcuts for Sentinel 0.1.7+ in acquisition, full referrer/detail and referrer history reports; feature-detect validation and respect Sentinel ACL. Localize referrer denial reasons in English and German.
- Document Sentinel integration, permissions, rule scope, counter overlap and limitations.

## 0.15.1 — 2026-12-01

- Add optional Joomla Scheduled Tasks for independent country and ASN updates, with current-release skipping and shared update routines.
- Validate gzip integrity, serialize database writers, stage replacements and roll back ordinary publication failures. Show release age in System.
- Rename Overview to Dashboard, automatically load cached highlights, and place the renamed Punga Sentinel panel at the bottom of the Dashboard.

## 0.15.0 — 2026-11-30

- Infer automation classifications per cookieless session, retain raw/effective automation and human evidence scores, and re-evaluate earlier requests as meaningful interaction arrives.
- Add configurable event weights, thresholds and navigation evidence, with bounded repeat credit and independent detected-bot classification.
- Add session evidence diagnostics, sortable full report and CSV; retain the high-volume outlier report.
- Show mixed-traffic evidence on network rows and replace block-network shortcuts with review links.
- Wrap backend table panels into at most two columns with narrow-container stacking and horizontal overflow handling.
- Add upgrade schema repair and classifier regression tests.

## 0.14.1 — 2026-11-30

- Optional Punga Sentinel integration: independent denied-request counters and rule shortcuts in traffic quality reports.
- Share bot labels when Sentinel is installed. No Analytics database schema change.

## 0.14.0 — 2026-11-30

- Prepare daily Top Pages, 404 and engagement item counts for completed days while detailed events are still available. Changes to a visitor classification invalidate the affected day.
- Top Pages checks the latest HTTP status after grouping by exact path. Engagement applies ranking limits in SQL.

## 0.13.2 — 2026-11-29

- Overview loads its summary counters first. Show highlights calculates the top page, source, country and engagement cards for the selected range.
- Overview skips distinct counts used by other reports and reads totals for the events configured for its summary.
- Dashboard child-tab links store the selected tab and range and redirect to the canonical Joomla sidebar URL.

## 0.13.1 — 2026-11-29

- Fixed SQL error 1270 on Top Pages and screens or exports that include it. The page-status join converts both computed SHA-256 strings to the stored hash column’s ASCII binary collation before comparison.

## 0.13.0 — 2026-11-29

- Dashboard navigation loads the selected page and subview. ASN names are decoded once per request and the outlier preview selects its top 15 in SQL.
- Pages, 404s, Networks, Automated Networks and Automated Paths combine retained and archived statistics before sorting and pagination. The raw-only Human Outliers report also paginates in SQL. Network-name sorting uses the installed local ASN mapping.
- Networks shows sortable human, suspected automated and known-bot 404 counts, the combined total, and the error percentage among covered views. CSV includes the coverage denominator.
- Login Activity records failed site and administrator logins, explicit authorisation denials and successful administrator logins. Detailed attempts expire independently of permanent daily counters.

## 0.12.1 — 2026-11-24

- Fixed all System maintenance actions appearing to do nothing because the Reporting range form was invalidly nested inside Joomla's main `adminForm`.
- Separated the Reporting range selector into its own independent form and explicitly associated its range buttons with that form.
- Restored unambiguous Joomla controller task submission for country/ASN database updates, retained-traffic reclassification, raw-data archival, and statistics reset.
- Added explicit Joomla error messages for retained-traffic reclassification, raw-data archival, and statistics reset failures, matching the existing country/ASN update behavior.
- Preserved child-tab and reporting-range state while removing duplicate competing `task` fields from the browser's parsed form structure.
- Added a 0.12.1 schema marker and refreshed versioned administrator assets.

## 0.12.0 — 2026-11-23

- Added privacy-minimised detailed external referrer capture: stores the external hostname and path when supplied by the browser, while never storing referrer query strings or fragments.
- Added **Traffic → Acquisition → Referrer pages** with sortable dashboard preview, full report, CSV export, all-report ZIP inclusion, and permanent daily aggregation.
- Documented that modern referrer policies may expose only the origin, so detailed source pages are best-effort; hostname-level Referrers remain complete for every referrer header Punga Analytics receives.
- Reworked suspected-automation engagement weighting so one isolated configured event no longer removes a fixed three points regardless of hundreds of page views.
- Added stronger 100-page and 250-page visitor-day volume signals while preserving the existing conservative multi-signal threshold.
- Retained positive automation signal codes for human-classified visitor-days as well, enabling diagnostics without changing their classification.
- Added **Traffic Quality → Suspected automation → Human traffic outliers**, showing high-volume retained human visitor-days with page views, unique paths, configured engagement events, ASN/network, score, signals, and duration; added a sortable full report and CSV export.
- Changed administrator table-header wrapping to break only at normal word boundaries; short headings such as Count, Automated, and Auto visitors no longer split into disjoint letters.
- Added the `referrer_path` raw-event field and permanent `referrer_detail` daily dimension; existing historical referrer paths cannot be reconstructed because complete referrer URLs were never stored.
- Updated manifests, schema repair, release metadata, administrator assets, English/German language files, README, and source-package build metadata.

## 0.11.4 — 2026-11-17

- Fixed the Joomla administrator sidebar collapsing after changing the reporting range.
- Changed dashboard range selection to store the selected range in Joomla user state and redirect back to the canonical sidebar URL without transient query parameters.
- Preserved the active child tab when changing the reporting range, including child tabs selected client-side immediately before the range change.
- Changed System maintenance redirects to use the same canonical sidebar URL while preserving the selected reporting range in user state.
- Added the 0.11.4 database schema marker and refreshed versioned administrator assets.

## 0.11.4 — 2026-11-16

- Fixed administrator maintenance buttons after the 0.11.2 sidebar navigation refactor.
- Removed the obsolete JavaScript early exit that required the former top-level dashboard tab element.
- Restored Reclassify retained traffic, country/ASN database updates, raw-data archival, and statistics reset actions.
- Restored child-tab URL state and reporting-range state handling on the new separate dashboard pages.
- Updated release metadata and versioned administrator assets.

## 0.11.2 — 2026-11-16

- Promoted Overview, Traffic, Content & Engagement, Audience, Traffic Quality, and System from top-level dashboard tabs to Joomla administrator sidebar submenu entries.
- Kept the existing child-tab navigation inside Traffic, Content & Engagement, Audience, and Traffic Quality.
- Rendered only the selected top-level dashboard section and changed the dashboard hero title to the active sidebar page.
- Persisted the selected reporting range across sidebar navigation.
- Tuned suspected-automation scoring so hosting/cloud traffic with no configured engagement can be classified provisionally when semantic engagement events are available; a later engagement event automatically re-evaluates and can restore the visitor-day to human traffic.
- Lowered the rapid-enumeration, high-request-rate, high-volume, and generic no-engagement thresholds slightly to catch obvious automated browsing earlier while keeping hosting infrastructure alone insufficient.
- Added an explainable “Hosting/cloud network without configured engagement” classification signal.
- Updated manifests, administrator assets, language files, and documentation.

## 0.11.1 — 2026-11-15

- Renamed the Traffic Quality child tab from **Known bots** to **Detected bots**, reflecting that bot detection includes both named crawlers and strong generic User-Agent signatures.
- Replaced the `Other bot` fallback for newly recorded traffic with specific categories for generic bots/crawlers/spiders, headless browsers, Python Requests, cURL, Wget, Yahoo Slurp, and requests without a User-Agent.
- Relabeled existing `Other bot` statistics as **Unclassified bot (legacy)**; older rows cannot be split further because complete User-Agent strings were deliberately never stored.
- Stacked **Activity by hour** and **Activity by weekday** vertically so each chart and table uses the full dashboard width.
- Increased the fixed-bucket chart legend text now that the hour and weekday panels no longer share a row.
- Renamed the misleading **Dashboard table rows** option to **Dashboard preview rows** and documented exactly which three preview-table groups it limits.
- Added Joomla inline-help descriptions for every component option and every custom-event-definition setting; descriptions remain hidden until **Toggle Inline Help** is enabled.
- Updated versioned administrator assets and release metadata.

## 0.11.0 — 2026-11-15

- Added a three-way traffic-quality model: **Human**, **Suspected automated**, and **Known bot**.
- Added conservative visitor-day automation scoring using multiple infrastructure and behavioural signals; a hosting/cloud ASN alone is deliberately insufficient to classify traffic as automated.
- Reduced suspicion when configured custom-event engagement is present, keeping automation detection generic rather than hard-coding any producer or event identifier.
- Excluded suspected automation from normal human visitor, page-view, page, country, acquisition, session, and configured-event totals while retaining every request for diagnostics.
- Added permanent suspected-automation totals to daily, time-distribution, network, and 404 aggregates plus dedicated country, network, page, and detection-reason aggregates.
- Added **Traffic Quality** with separate **Suspected automation** and **Known bots** child tabs, sortable full reports, CSV export, and all-report ZIP entries.
- Added **Reclassify retained traffic** to System so current ASN information, configured engagement events, and heuristics can be applied again to retained raw visitor-days.
- Extended ASN database compilation with a conservative local hosting/cloud signal map without storing or exporting visitor IP addresses.
- Reorganised dashboard navigation into **Overview**, **Traffic**, **Content & Engagement**, **Audience**, **Traffic Quality**, and **System**, with coherent child tabs and report/range navigation that preserves the selected section.
- Added suspected-automation columns to activity, time, 404, and network tables and an optional suspected-automation metric to the administrator Home Dashboard module.
- Documented that traffic archived before 0.11.0 cannot be retrospectively separated into human and suspected-automated categories because older privacy-minimised aggregates no longer contain visitor-level request sequences.
- Updated schema repair, manifests, release metadata, administrator assets, language files, README, and source-package build metadata.

## 0.10.1 — 2026-11-15

- Merged the separate **Country detection** and **Network detection** component-option tabs into **Location & Network**.
- Added the proper Joomla component configuration title **Punga Analytics: Options** instead of exposing the untranslated `com_pungaanalytics_configuration` key.
- Shortened verbose administrator table headings where appropriate and made table-header typography smaller, lighter, non-uppercase, and wrap-friendly to reduce unnecessary horizontal width.
- Audited date/time handling so reporting ranges, calendar bucketing, session date grouping, displayed 404 timestamps, CSV timestamps, and database-maintenance timestamps consistently use the configured Joomla site timezone.
- Made **Last 24 hours** an exact rolling 86,400-second interval while still displaying its bounds in the configured Joomla site timezone.
- Updated manifests, release metadata, administrator assets, language files, and documentation.

## 0.10.0 — 2026-11-15

- Added privacy-preserving local ASN/network detection using the monthly DB-IP ASN
  Lite database; event rows store only the resolved numeric ASN and never retain
  the visitor IP address.
- Added **Networks / ASNs** under Audience & technology with network/organization
  names, human visitor-days, human page views, known-bot page views, and total
  page views.
- Added sortable paginated network full reports, CSV export, inclusion in the
  all-reports ZIP, and daily row history for each ASN.
- Kept ASN diagnostics separate from bot classification: traffic already
  classified as human remains human even when it originates from hosting or
  cloud infrastructure.
- Added a local ASN database status panel and **Update ASN database** maintenance
  action to the System tab, alongside the existing country database controls.
- Added permanent `#__pungaanalytics_daily_networks` aggregates so resolved
  network statistics survive raw-event archival.
- Added a raw-event ASN column and supporting index through the installer-managed
  schema repair path for MySQL/MariaDB compatibility.
- Documented that ASN attribution is forward-only because Punga Analytics does
  not retain raw source IP addresses, so pre-0.10.0 events cannot be backfilled.
- Updated manifests, release metadata, administrator assets, language files, and
  documentation.

## 0.9.0 — 2026-11-15

- Added privacy-preserving, cookieless session analytics derived from the existing
  daily visitor hash and recorded human events.
- A new session begins after 30 minutes of inactivity; the daily visitor-hash
  rotation also prevents sessions from crossing site-local midnight.
- Added a dedicated Sessions dashboard tab with total sessions, average duration,
  page views per session, custom events per session, and single-page-session rate.
- Added adaptive sessions-over-time data plus full paginated report and CSV export.
- Added generic configured-event session participation showing total events,
  sessions containing each event, session share, sessions with multiple
  occurrences, and events per matching session. No event identifier is hard-coded.
- Added permanent daily session and per-event session aggregate tables so session
  statistics survive future raw-event archival.
- Documented that days already purged before 0.9.0 cannot be retrospectively
  sessionised because their event ordering is no longer available.
- Added the session reports to the all-reports CSV ZIP export.
- Added a composite raw-event index for efficient session window queries.
- Made the fixed 24-hour and seven-weekday charts fit normal dashboard panels
  without horizontal scrolling, using substantially wider bars and minimal gaps.
- Updated manifests, release metadata, administrator assets, and documentation.

## 0.8.12 — 2026-07-29

- Fixed configured custom-event item histories returning zero for every date
  because multiple Joomla database parameters were bound through one reused
  loop variable.
- Bound `event_type`, `item_type`, `item_id`, `item_title`, and `path` through
  stable values for both retained raw events and permanent daily item reports.
- Restored exact daily history totals for ranked items such as `audio.play`
  clips without requiring a database migration, statistics reset, or data
  reconstruction.
- Updated all extension manifests, release metadata, documentation, and
  versioned administrator assets.

## 0.8.11 — 2026-07-29

- Fixed full-report pagination by providing Joomla's required `adminForm`,
  `limitstart` field, and preserved report, range, sorting, and filter state.
- Changed the date-range selector menu to use an opaque, theme-aware background.
- Moved **Update country database**, **Archive expired raw data**, and
  **Reset all statistics** from the main toolbar into the dashboard's
  **System** tab.
- Preserved the selected reporting range and returned to the System tab after a
  maintenance action.
- Left only the Joomla **Options** action in the main component toolbar.
- Updated all extension manifests, release metadata, documentation, and
  versioned administrator assets.

## 0.8.1 — 2026-07-26

- Fixed Joomla error-document status detection by reading the final `Status`
  response header before falling back to the PSR-7 response status code.
- Restored recording and reporting of newly requested 404 paths for both human
  and bot traffic; Joomla can send a 404 error document while its response
  object's status code still reports 200.
- Retained safe PSR-7 and `http_response_code()` fallbacks for responses that do
  not expose Joomla's special status header.
- Documented that 404 requests misclassified by version 0.8.0 cannot be
  reconstructed retrospectively.
- Updated all extension manifests, release metadata, documentation, and
  versioned administrator assets.

## 0.8.0 — 2026-07-25

- Added Today, Yesterday, and exact rolling Last 24 hours ranges to the
  component dashboard, reports, CSV exports, and administrator module.
- Added row-level history charts and exact tables for pages, 404 paths,
  countries, sources, referrers, languages, devices, browsers, bots, event
  types, and configured event items.
- Added broad privacy-minimising traffic-source categories for direct, search,
  social, AI-assistant, and external referral traffic while keeping full
  referrer URLs unrecorded.
- Added a dedicated 404 dashboard panel, full report, CSV export, all-report ZIP
  entry, and permanent daily archive with separate human and bot totals.
- Moved ordinary page-view recording to Joomla's pre-response event so the
  collector can store the final HTTP status.
- Raised the effective detailed-event retention minimum to two complete days so
  the rolling Last 24 hours range remains exact.
- Added update-time categorisation for archived external referrer hostnames and
  documented the limits of reconstructing pre-0.8.0 direct/internal sources
  and 404 responses.
- Updated all extension manifests, documentation, database schemas, language
  files, release assets, and cache-busting versions.

## 0.7.6 — 2026-07-25

- Added a full-width divider between the Home Dashboard module title and its content.
- Added a consistent one-rem content inset so the module no longer touches its outer card border.
- Updated the module asset cache version and all extension release metadata.

## 0.7.5 — 2026-07-25

- Corrected administrator Web Asset Manager URIs so component and Home Dashboard module styles resolve from their installed media directories.
- Improved Home Dashboard module spacing and arranged metric cards in a compact two-column layout.
- Reduced the visual prominence of the Most viewed pages heading.
- Made every most-viewed-page entry a direct link to its frontend URL.
- Replaced the single hard-coded custom-event switch with a checkbox list generated from every globally configured custom-event definition.
- Added independent event selections per module instance.
- Preserved the former Overview-event behaviour for existing modules until an explicit per-module selection is saved.
- Updated all extension manifests, release documentation, and cache-busting asset versions.

## 0.7.4 — 2026-07-24

- Matched the hour-of-day and weekday charts to the Activity over time chart's exact `1200 × 240` SVG geometry.
- Reused its plot margins, 190-unit plot height, and seven-unit maximum bar width.
- Corrected the aspect ratio that had made the time charts taller and enlarged their axis text inside half-width panels.

## 0.7.3 — 2026-07-24

- Restyled the hour-of-day and weekday visitor charts to use the existing Activity over time chart markup and CSS.
- Reused the same chart container, legend with SVG swatch, horizontal viewport, grid lines, axes, tick labels, visitor-series color, bar radius, and responsive behavior.
- Removed the separate time-chart CSS so the three bar-chart surfaces cannot drift apart visually.
- Registered a new versioned administrator stylesheet to prevent stale cached styling after update.

## 0.7.2 — 2026-07-24

- Restored human-visitor bar charts above the Activity by hour and Activity by weekday tables.
- Kept the complete sortable tables and full reports alongside the restored visual summaries.
- Changed the default dashboard, direct full-report, and export fallback range from 30 days to 7 days.
- Gave collapsible dashboard-card titles a distinct accent color.
- Audited the remaining dashboard features against the established requirements; trend, summary, ranking, pie-chart, export, sorting, retention, country-status, and reset features remain present.
- Registered a new versioned administrator stylesheet so the restored charts and title color cannot be hidden by stale caches.

## 0.7.1 — 2026-07-24

- Added a compact Punga Analytics administrator module for the Joomla Home Dashboard.
- Added configurable reporting range, custom-event totals, bot traffic, and most-viewed-page display options.
- Added a direct link from the module to the full dashboard with the selected range preserved.
- Automatically completes Joomla's unconfigured module instance or creates and publishes one `cpanel` instance when none exists, while preserving existing configured instances and settings on update.
- Reused the component's raw-plus-aggregate reporting service so dashboard-module totals remain correct after raw-event archival.
- Added English and German module language files and responsive administrator styling.

## 0.7.0 — 2026-07-24

- Rebranded the package, component, plugin, dashboard, assets, language keys, database identifiers, and documentation as Punga Analytics.
- Moved PHP namespaces from `Willeke\...` to `Punga\Component\PungaAnalytics` and `Punga\Plugin\System\PungaAnalytics`.
- Added an automatic migration for existing SimpleStats tables, parameters, compiled country data, and extension records.
- Added the `onPungaAnalyticsRecord` bridge and retained `onSimpleStatsRecord` as a backward-compatible listener for existing integrations.
- Replaced the plain date-range links with a native no-script dropdown that clearly displays the selected range.
- Added a dashboard download that packages all core CSV reports and configured event-ranking CSVs into one ZIP.
- Expanded the event-definition summary-icon choices.
- Removed the duplicate version badge from the dashboard header; version information remains in System.

## 0.6.0 — 2026-07-24

- Added repeatable generic custom-event definitions in the component options.
- Added open or configured-only recording policies, per-event recording switches, and optional source-component restrictions.
- Made Overview totals, activity chart/table series, hour and weekday columns, item-ranking cards, full reports, sorting, and CSV exports independently configurable per event.
- Added the generic `#__pungaanalytics_daily_event_time` archive so configured event time reports survive raw-event cleanup.
- Migrated already-recorded custom event types into editable generic ranking definitions on update.
- Removed runtime Audio Archive special cases; Audio Archive now uses the same public bridge and configuration model as every other producer.
- Documented the complete definition workflow and producer payload contract.

## 0.5.6 — 2026-07-24

- Reorganized Overview, Traffic, Time distribution, Content, Engagement, Audience and technology, and System into clean collapsible cards.
- Used native `details` and `summary` elements so every card works with keyboard and assistive technology without JavaScript.
- Kept Overview and Traffic open initially while leaving detailed report groups compact.
- Automatically reopened the relevant card after sorting one of its tables.
- Automatically opened System when the country database is missing or unreadable.
- Added distinct section icons, modern card headers, clear focus states, responsive spacing, and contained inner report panels.
- Removed an extra malformed table closing tag from the Top pages panel.
- Registered a fresh versioned stylesheet so the redesigned dashboard loads immediately.

## 0.5.5 — 2026-07-24

- Rendered the active ascending or descending arrow directly in each sortable heading instead of relying on generated CSS content.
- Used one shared group-center coordinate for every activity bar cluster, date tick, and date label.
- Distributed up to eight X-axis labels across the complete plot and reserved enough space to prevent the first or last date from being clipped.
- Added a contained horizontal chart viewport on narrow screens so labels remain legible without overflowing the dashboard.
- Registered a fresh versioned stylesheet so the corrected arrows and chart geometry load immediately.

## 0.5.4 — 2026-07-24

- Replaced dashboard JavaScript sorting with server-side sorting controlled by table, column, and direction URL parameters.
- Made every dashboard sort link reload directly at its table instead of navigating to the top of the page.
- Rendered the active ascending or descending indicator and `aria-sort` state on the server.
- Removed the dashboard sorting script and its Joomla asset registration completely.
- Kept the existing server-side full-report sorting, pagination, and CSV ordering intact.

## 0.5.3 — 2026-07-24

- Replaced button-like sortable headers with plain table-heading links and compact direction arrows.
- Made the dashboard sorter initialize both before and after `DOMContentLoaded`, fixing inactive headers on Joomla pages that load the asset late.
- Replaced embedded eyebrow labels with standalone semantic section headings for Overview, Traffic, Time distribution, Content, Engagement, Audience and technology, and System.
- Promoted the dashboard and full-report hero titles to proper top-level headings.
- Registered fresh versioned administrator assets so the corrected markup, JavaScript, and heading design cannot be hidden by stale caches.

## 0.5.2 — 2026-07-24

- Made every dashboard data table sortable by clicking its column headings.
- Added server-side full-report sorting before pagination, with the selected order preserved in CSV exports.
- Defaulted Activity over time to newest-first while retaining ascending hour and weekday order.
- Removed the redundant full-report link from the complete seven-row weekday panel.
- Applied the configurable dashboard row count to the optional audio-play and audio-download tables.
- Reworked eyebrow labels into unmistakable section markers and added a fresh versioned stylesheet.
- Relabeled and restyled dashboard report links as “Full report / CSV” so the existing reporting and export features are easy to find.

## 0.5.1 — 2026-07-24

- Prevented adjacent final date labels from overlapping by distributing at most eight labels evenly across the activity chart.
- Added a configurable dashboard limit for the recent rows shown beneath the activity chart; the default is eight and zero shows the complete range.
- Replaced the misleading hour and weekday page-view meters with exact numeric values.
- Restyled dashboard eyebrow labels as visible section headings with a strong accent marker.
- Converted the country, language, device, and browser doughnut charts into solid pie charts without a center hole.
- Made audio-play and audio-download metrics self-activating optional reports, based on the corresponding custom event types in raw or archived data.
- Registered a new version-specific administrator stylesheet so the fixes are not hidden by browser or Joomla asset caches.

## 0.5.0 — 2026-07-24

- Added adaptive activity trends: daily buckets up to 90 days, ISO-week buckets up to one year, and monthly buckets for longer and all-time ranges.
- Added exact site-local hour-of-day and weekday reports for visitors, page views, audio plays, downloads, and bots.
- Added permanent hourly and weekday aggregates so time-of-day reports survive raw-event cleanup.
- Added full paginated reports for activity, time, pages, audio items, countries, referrers, languages, devices, browsers, bots, and custom event types.
- Added UTF-8 CSV export for every full report and the complete selected date range.
- Added `pungaanalytics_recorded` bridge acknowledgement for diagnostics and verified the custom-event dispatch, validation, insertion, archival, and reporting path.
- Reconstructed weekdays for existing raw events and permanent daily reports while leaving historical hour values explicitly unknown.
- Updated the package, component, plugin, administrator assets, language strings, schema, and documentation to version 0.5.0.

## 0.4.0 — 2026-07-23

- Added transactional archival of expired raw events into permanent daily totals, dimension breakdowns, and custom-event item reports.
- Serialised maintenance with a site-specific database advisory lock to prevent concurrent cleanup requests from aggregating the same events twice.
- Updated every dashboard query to combine retained raw events with archived reports, preserving all-time totals, charts, countries, top pages, referrers, device/browser data, and audio engagement statistics after cleanup.
- Changed automatic and manual cleanup to remove raw rows only after their aggregates have been stored successfully.
- Extended Reset all statistics and uninstallation to remove the aggregate tables as well as raw events.
- Clarified the raw-event retention and cleanup-probability settings in English and German.
- Added Unicode country flags beside localized country names in the Countries table.
- Standardised component and plugin namespaces on the `Punga` vendor prefix used by Audio Archive.
- Added a 0.4.0 schema update that creates the three permanent report tables without altering existing event data.

## 0.3.4 — 2026-07-23

- Added a compact doughnut chart with color-and-percentage legend to the Countries panel.
- Used localized country names in chart tooltips and legends while retaining ISO country codes in the detailed table.

## 0.3.3 — 2026-07-23

- Registered the administrator stylesheet under a version-specific asset name to bypass stale Joomla asset-registry entries.
- Fixed doughnut charts at 12.5 rem (normally 200 × 200 pixels), with intrinsic SVG dimensions as a cache-resistant fallback.
- Added compact color-and-percentage legends below the browser-language, device, and browser charts.
- Added intrinsic SVG color swatches to the daily chart legend and dimension tables.

## 0.3.2 — 2026-07-23

- Replaced inline-CSS doughnut charts with server-rendered SVG charts so browser languages, devices, and browsers render reliably under Joomla's content security policy.
- Arranged the daily-chart legend in five evenly spaced columns and colored every label to match its bar series.
- Styled section-category cues as compact badges so they are visually distinct from the actual heading hierarchy.
- Renamed the administrator stylesheet again to ensure the chart fixes load immediately after updating.

## 0.3.1 — 2026-07-23

- Renamed the administrator stylesheet to force browsers and intermediate caches to load the chart styles after updating.
- Expanded the daily activity chart across the complete dashboard width and increased its plot height and bar spacing.
- Added a confirmed **Reset all statistics** toolbar action that permanently removes all collected events while preserving configuration and the country database.
- Added a clear Countries-panel note that only newly recorded events can receive country codes after a database update.

## 0.3.0 — 2026-07-23

- Replaced the six tall overview cards with one compact, responsive statistics table.
- Added a grouped daily-activity bar chart while retaining the exact daily table.
- Added doughnut charts with exact legends for browser languages, devices, and browsers.
- Normalised IPv4-mapped IPv6 visitor addresses before country lookup.
- Added a safe automatic `X-Forwarded-For` fallback when `REMOTE_ADDR` is private or reserved.
- Added validation of compiled country lookup files and clearer diagnostics for all-Unknown reports.
- Explained that existing Unknown rows cannot be backfilled because raw visitor IP addresses are never stored.
- Expanded the custom-event documentation with a complete, dependency-free Audio Archive integration example and the correct play/download hook locations.
- Fixed the Joomla database schema-check warning by using `MODIFY event_type` rather than `MODIFY COLUMN event_type`.
- Added the 0.3.0 schema update marker without removing collected data.

## 0.2.1 — 2026-07-17

- Fixed DB-IP Country Lite CSV parsing. The official file contains three fields (`ip_start`, `ip_end`, `country`), while version 0.2.0 incorrectly expected a fourth field and rejected every valid row.
- Added UTF-8 BOM handling for the first IP field.
- Improved malformed-database diagnostics with read, accepted, and rejected row counts.
- Added compiler and binary-lookup tests covering IPv4 and IPv6 records.

## 0.2.0 — 2026-07-17

- Added local all-country detection through the monthly DB-IP Country Lite CSV database.
- Added generic `onPungaAnalyticsRecord` custom events for integrations such as audio plays and downloads.
- Added custom-event fields for event type, item type, item ID, and item title.
- Counted authenticated frontend visitors by default while retaining configurable user exclusions.
- Redesigned the administrator dashboard and added the installed extension version.
- Added country, authenticated-traffic, custom-event, most-played, and most-downloaded reports.
- Preserved all existing page-view data during the schema update.

## 0.1.2 — 2026-07-17

- Fixed the Joomla update schema path. Update schema paths are resolved relative to the installed administrator component directory and therefore must use `sql/updates/mysql`, not `admin/sql/updates/mysql`.
- Retained source-package-relative paths for initial install and uninstall SQL files.
- Added a 0.1.2 schema update file as an additional repair path for missing installations.

## 0.1.1 — 2026-07-17

- Initial Joomla 6 package.
- Added privacy-minimal frontend page-view collection.
- Added daily rotating visitor hashes without raw IP storage.
- Added human and bot classification.
- Added top pages, referrers, languages, devices, browsers, and bot reports.
- Added local Germany-only IP range matching for IPv4 and IPv6.
- Added configurable exclusions, retention, Do Not Track handling, and cleanup.
- Added English and German administrator language files.
