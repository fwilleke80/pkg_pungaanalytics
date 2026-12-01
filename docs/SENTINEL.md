# Punga Sentinel integration

Punga Analytics is standalone. Install Punga Sentinel separately if protection and policy handoffs are wanted. Analytics 0.14.1 and later detects an installed, enabled compatible component without requiring it. The system plugin should run before page-cache plugins; static files or requests rejected upstream do not reach either plugin.

## Protection summary and reports

The **Dashboard** (formerly Overview) shows a Punga Sentinel panel at the end of the page when Sentinel is available, the administrator has `core.manage` for `com_pungasentinel`, and statistics can be read. The protection status reflects the current configuration independently of the selected date range. An inactive plugin or Off mode does not erase historical data.

Since 0.15.2 the panel shows:

- Current protection mode: Enforce, Observe or Off.
- Blocked and would-block HTTP request counts, distinct nonzero ASNs, and distinct nonempty bot signatures across both outcomes.
- Protection activity with separate series for both outcomes. Short ranges (Today, Yesterday and Last 24 hours) use UTC hourly buckets. Longer ranges use UTC days; all-time ranges spanning more than 366 days use UTC months. Empty periods are filled with zero; exact counts are available via Show chart data.
- Top five actually blocked bots and ASNs, from the entire retained aggregate dataset in the selected range. ASN organization names are resolved using Analytics' installed ASN metadata where available.
- Rule-type breakdown across actual and hypothetical denials. Referrer rules and recognized rule types are localized; unfamiliar reason codes remain visible.

The Dashboard's aggregate query results can be cached for up to three minutes. If Joomla cache storage is unavailable, the integration reads the aggregate table directly. The existing **Traffic Quality** panel retains the top 20 denial groups and exact total counts. The Dashboard summary is not derived from those 20 groups.

## Policy shortcuts

Each shortcut requires Sentinel `core.admin`. Analytics uses Sentinel's own `PolicyEngine::validate()` to verify the kind and value. The links open a prefilled Block form via GET; they never save, mutate policies or change counters. Review the scope and press Save in Sentinel. Sentinel owns ACL, CSRF, policy persistence and enforcement.

| Analytics report | Shortcut | Scope |
| --- | --- | --- |
| Traffic Quality → Detected bots; full report | Block bot | Identified bot signature |
| Traffic Quality → Suspected automation network rows; full report | Review network rule | ASN, potentially affecting many legitimate visitors |
| Traffic → Acquisition → Referrers and Referrer pages; full reports and referrer history | Block referrer | Exact normalized referring hostname (Sentinel 0.1.7+) |

Network rows show non-suspected and probable-human page views. Probable-human counts cover retained evaluated events only. A mixed network is not a recommendation to block all traffic.

Referrer links are shown only for valid domain targets. The stored hostname is used directly; for detail rows the stored host-plus-path is parsed as a URL, and for full HTTP(S) URLs only the actual host is used. Direct/unknown/malformed targets, wildcard and non-domain targets are not linked. Older Sentinel versions that reject the referrer rule kind do not show these actions. No collector or enforcement changes are required in Analytics.

A referrer shortcut never widens the target to `*.example.com` and never creates URL-prefix rules. Sentinel supports exact domains, explicit subdomain wildcards (not including the apex), and exact-origin literal path prefixes in its own rule editor. It applies referrer rules to frontend requests behind explicit CIDR/ASN/User-Agent/bot/category rules, ahead of the global bot fallback. Referrer headers are spoofable and may be absent or reduced to the origin; they are not authentication.

## Counters and limitations

Sentinel's `#__pungasentinel_hourly` preaggregates are the sole source of denial figures. Referrer denials (`reason=referrer`) appear in the existing actual and hypothetical denial totals. The separate optional `#__pungasentinel_referrers` table overlaps these counts and is deliberately not queried or added to the totals. None of these counters are inserted into Analytics event, page-view, visitor, session or engagement tables. Sentinel owns retention; removing Sentinel removes its counters. Hourly UTC buckets approximate date range boundaries that fall within an hour. No percentage of Analytics page views blocked is calculated.

Sentinel does not rewrite Analytics traffic. Shared classifier labels apply to future allowed requests only, not archived data. Analytics 0.15.0 adds its own session-evidence columns; Sentinel retains ownership of its existing schema.

## Verification

Run `php tests/sentinel_integration.php` for standalone contract, ACL, normalization, summary-query and trend tests. On a Joomla staging installation verify the panel's mode and ACL, date ranges, cache, full reports and referrer links with Sentinel 0.1.7, an older version and no Sentinel. Verify that opening a shortcut changes no rules; saving in Sentinel creates the intended exact-domain rule. Compare actual and hypothetical referrer denial totals with Sentinel and confirm that Analytics' independent page views and engagement are not incremented by denials. See Sentinel's documentation for further configuration and safety considerations.
