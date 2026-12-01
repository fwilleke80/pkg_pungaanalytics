# Human interaction evidence (0.15.0)

## Configure after upgrading

1. In Options → Custom Events, assign weights to existing semantic events. Weight 0 (the default, including existing definitions) means no evidence. Suggested starting weights: deliberate Like/Dislike or completed media milestone = 3; explicit media play, search or filter change = 2; weak interaction = 1. Do not assign positive weights to automatic page-load, heartbeat, autoplay or generic JavaScript execution events. These examples are not built-in event identifiers or dependencies.
2. In Options → Collection, the defaults are automation threshold 4 (range 3–15), probable-human threshold 3 (range 1–8), and navigation maximum 2 (range 0–2).
3. System → Reclassify retained traffic recomputes retained visitor-days using the new session rules and invalidates affected ranking summaries. Existing data are not reclassified automatically on install. This synchronous maintenance operation may be expensive for a large retained dataset; it is safe to repeat after timeout or interrupted execution. Archived aggregates cannot be reconstructed.

## Rules

Events are ordered by UTC timestamp and ID within the existing daily anonymous visitor hash. A gap greater than 1,800 seconds starts a new session. Midnight is a hard boundary. The first event ID identifies the session internally; no new tracking cookie, IP address or cross-day identifier is stored. The hash is an estimate based on IP and User-Agent, so simultaneous users behind shared NAT using the same UA can still be merged. This cannot distinguish every individual visitor.

Automation points (additive): hosting ASN +2; at least six page views across at least five distinct paths within 120 seconds +3; at least ten page views within 300 seconds +2; volume of at least 30, 100, and 250 page views +2 each. Rates use the page-view span, not the timestamp of a later custom event. Lack of engagement is not itself a negative signal. The strongest existing rule set scores 13 before mitigation.

Positive points: the first occurrence of an explicitly weighted event contributes its weight (1–3). Identical repetitions never contribute again. One different target (path/item type/item ID) at least ten seconds after the first occurrence adds at most one point for weights 2–3. Multiple weighted event types in a session lasting at least ten seconds add one diversity point. Each two transitions to previously unseen successful page-view paths with intervals of 3–120 seconds adds one navigation point, capped at the configured maximum. The score is capped at eight. The report lists up to twelve weighted event types plus the diversity and navigation signals; contributions are shown before the global cap. No playback-duration payload is currently recorded; use a separately dispatched meaningful playback milestone to capture duration evidence. This applies equally to any Joomla extension using the existing event bridge.

Effective automation = max(0, raw automation − min(4, human evidence)). If it reaches the configured automation threshold, the session is suspected automation regardless of its human score. Otherwise the session is probable human if its positive score reaches the human threshold, or inconclusive/non-suspected if it does not. These are heuristic labels, not proof of humanity. Known bot labels are handled independently by the existing bot detection; those rows never enter the scorer. Existing user-agent labels are not necessarily independently verified identities.

## Reporting and retention

The Suspected automation page previews the 15 retained sessions with signals, ranked by raw automation score. View all opens a paginated, sortable report with raw/human/effective scores, classification, timestamps, ASN, configured-event count and reasons. CSV is available, also included in the combined report ZIP. The Human traffic outliers report remains accessible. Legacy rows are labelled separately until reclassified. The rolling last-24-hours filter clips displayed event counts, while the stored scores refer to their entire inferred session.

Existing human traffic metrics continue to include all non-bot, non-suspected requests. Because a visitor-day can contain different session classifications, it may contribute to both visitor-day categories; those distinct counts should not be summed to infer unique people. Session scores and their reasons are retained only with raw events; existing archival preserves classified traffic totals. Ranking summaries are invalidated transactionally when events change.

Network rows show non-suspected page views (including archived counts) and probable-human page views (retained evaluated data only). Zero positive evidence is not proof of automation. Sentinel network links are explicitly review actions; no rule is installed automatically. Detected-bot rule links retain their prior behaviour. The integration does not change Sentinel's own policy engine.

## Performance and testing

The classifier uses the existing indexed visitor-day scan and ranking-write transaction. It fetches the event sequence rather than issuing per-event queries, and only updates rows whose stored classification or evidence changed (in bounded ID batches). It does not scan the whole site on each request. Long sessions or shared visitor hashes can still be expensive; benchmark on production-like traffic before drawing latency conclusions. Diagnostics read retained rows only when the quality page or the full report is requested.

Run `php tests/interaction_evidence.php` for standalone scoring and session tests. Joomla/MySQL/MariaDB installation, concurrency, dashboard rendering, database upgrade and Sentinel policy handoff should additionally be tested on a staging installation. See the regression cases in the test file.
