<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

use Joomla\Database\DatabaseInterface;

defined('_JEXEC') or die;

/** Aggregates raw and archived rankings before applying display limits. */
final class RankedReportService
{
	/** @var array<string,array<string,string>> Allowed sort fields per report. */
	private const FIELDS = [
		'pages' => ['count' => 'count', 'label' => 'label'],
		'automationpaths' => ['visitors' => 'visitors', 'pageviews' => 'pageviews', 'label' => 'label'],
		'notfound' => ['total' => 'total', 'path' => 'path', 'human' => 'human', 'automated' => 'automated',
			'bots' => 'bots', 'referrer' => 'top_referrer', 'first_seen' => 'first_seen', 'last_seen' => 'last_seen'],
		'networks' => ['human_visits' => 'human_visits', 'asn' => 'asn_number', 'organization' => 'organization',
			'human_pageviews' => 'human_pageviews', 'automated_visits' => 'automated_visits',
			'automated_pageviews' => 'automated_pageviews', 'bot_pageviews' => 'bot_pageviews',
			'total_pageviews' => 'total_pageviews', 'human_404' => 'human_404', 'automated_404' => 'automated_404',
			'bot_404' => 'bot_404', 'errors' => 'errors', 'rate' => 'rate'],
		'automationnetworks' => ['automated_visits' => 'automated_visits', 'asn' => 'asn_number',
			'organization' => 'organization', 'automated_pageviews' => 'automated_pageviews'],
	];

	/** @param DatabaseInterface $db Reporting database. */
	public function __construct(private DatabaseInterface $db)
	{
	}

	/** @return bool Whether this ranking supports database pagination. */
	public static function supports(string $report): bool
	{
		return isset(self::FIELDS[$report]);
	}

	/**
	 * @param string $report Supported report identifier.
	 * @param string $raw Date predicate for raw rows (alias e).
	 * @param string $archive Date predicate for archive rows (alias a).
	 * @param array $page Validated or user-supplied sorting and pagination.
	 * @return array<string,mixed> Rows, total before pagination, and resolved sort.
	 */
	public function read(string $report, string $raw, string $archive, array $page): array
	{
		$fields = self::FIELDS[$report];
		$sort = $page['sort'] ?? '';
		$direction = $page['direction'] ?? '';
		if (!isset($fields[$sort]))
		{
			$sort = array_key_first($fields);
			$direction = 'desc';
		}
		$field = $fields[$sort];
		if (!in_array($direction, ['asc', 'desc'], true))
		{
			$direction = in_array($field, ['label', 'path', 'organization', 'top_referrer', 'first_seen', 'last_seen'], true)
				? 'asc' : 'desc';
		}
		$offset = max(0, (int) ($page['start'] ?? 0));
		$limit = max(0, (int) ($page['limit'] ?? 0));
		$sql = match ($report)
		{
			'pages' => $this->pages($raw, $archive),
			'automationpaths' => $this->paths($raw, $archive),
			'notfound' => $this->notFound($raw, $archive),
			default => $this->networks($raw, $archive),
		};
		$filter = $report === 'automationnetworks' ? ' WHERE automated_pageviews > 0' : '';
		$tie = match ($report)
		{
			'networks' => 'human_visits DESC, human_pageviews DESC, automated_pageviews DESC, asn_number',
			'automationnetworks' => 'automated_visits DESC, automated_pageviews DESC, asn_number',
			'automationpaths' => 'visitors DESC, pageviews DESC, label',
			'notfound' => 'total DESC, last_seen DESC, path',
			default => 'count DESC, label',
		};
		// Organization names live in a local JSON file, outside the SQL database.
		$nameSort = $field === 'organization';
		$order = $nameSort ? $tie : $this->db->quoteName($field) . ' ' . strtoupper($direction) . ', ' . $tie;
		$bounds = $limit && !$nameSort ? " LIMIT $limit OFFSET $offset" : '';
		$window = $limit && !$nameSort ? ', COUNT(*) OVER () AS ranking_total' : '';
		$this->db->setQuery("SELECT ranking.*$window FROM ($sql) ranking$filter ORDER BY $order$bounds");
		$rows = $this->db->loadObjectList();
		$total = (int) ($rows[0]->ranking_total ?? count($rows));
		if (!$rows && $offset)
		{
			$this->db->setQuery("SELECT COUNT(*) FROM ($sql) ranking$filter");
			$total = (int) $this->db->loadResult();
		}
		if (in_array($report, ['networks', 'automationnetworks'], true))
		{
			$names = new AsnDatabaseService();
			foreach ($rows as $row)
			{
				$row->organization = $names->getOrganization((int) $row->asn_number);
			}
		}
		if ($nameSort)
		{
			$sign = $direction === 'asc' ? 1 : -1;
			usort($rows, static fn(object $a, object $b): int =>
				$sign * strnatcasecmp($a->organization, $b->organization) ?: ($a->asn_number <=> $b->asn_number));
			if ($limit)
			{
				$rows = array_slice($rows, $offset, $limit);
			}
		}
		return compact('rows', 'total', 'sort', 'direction');
	}

	/** @return string Select detail for days awaiting a summary or an exact rolling window. */
	private function unprepared(string $raw, string $archive): string
	{
		return $archive === '1 = 0' ? $raw : "$raw AND e.visit_date IN (
			SELECT d.visit_date FROM #__pungaanalytics_rank_days d WHERE d.ready=0)";
	}

	/**
	 * Combines every item before applying a display limit. Zero returns the full export.
	 * @param string $eventType Configured event type.
	 * @param string $raw Raw-event date predicate.
	 * @param string $archive Daily date predicate.
	 * @param int $limit Maximum items to return.
	 * @return array<int,object>
	 */
	public function items(string $eventType, string $raw, string $archive, int $limit): array
	{
		$type = $this->db->quote($eventType);
		$raw = $this->unprepared($raw, $archive);
		$sql = <<<SQL
SELECT item_title,item_id,item_type,path,SUM(n) AS count FROM (
 SELECT e.item_title,e.item_id,e.item_type,e.path,COUNT(*) AS n FROM #__pungaanalytics_events e
 WHERE $raw AND e.is_bot=0 AND e.is_automated=0 AND e.event_type=$type GROUP BY e.item_title,e.item_id,e.item_type,e.path
 UNION ALL
 SELECT a.item_title,a.item_id,a.item_type,a.path,a.hits FROM #__pungaanalytics_rank_rows a
 JOIN #__pungaanalytics_rank_days d ON d.visit_date=a.visit_date AND d.ready=1
 WHERE $archive AND a.kind='item' AND a.event_type=$type
 UNION ALL
 SELECT a.item_title,a.item_id,a.item_type,a.path,a.event_count FROM #__pungaanalytics_daily_items a
 WHERE $archive AND a.event_type=$type
) parts GROUP BY item_title,item_id,item_type,path ORDER BY count DESC,item_title,item_id,item_type,path
SQL;
		if ($limit > 0)
		{
			$sql .= ' LIMIT ' . $limit;
		}
		return $this->db->setQuery($sql)->loadObjectList();
	}

	/** @return string Ranking of paths whose latest known status is successful. */
	private function pages(string $raw, string $archive): string
	{
		$raw = $this->unprepared($raw, $archive);
		return <<<SQL
SELECT grouped.label, SUM(grouped.n) AS count FROM (
 SELECT MIN(label) AS label, SUM(n) AS n FROM (
  SELECT MIN(e.path) AS label, COUNT(*) AS n FROM #__pungaanalytics_events e
  WHERE $raw AND e.event_type='pageview' AND e.is_bot=0 AND e.is_automated=0
  AND e.http_status BETWEEN 200 AND 399 GROUP BY CAST(e.path AS BINARY)
  UNION ALL
  SELECT a.path, a.hits FROM #__pungaanalytics_rank_rows a JOIN #__pungaanalytics_rank_days d
   ON d.visit_date=a.visit_date AND d.ready=1 WHERE $archive AND a.kind='page'
  UNION ALL
  SELECT a.path, a.pageview_count FROM #__pungaanalytics_daily_pages a WHERE $archive
 ) parts GROUP BY CAST(label AS BINARY)
) grouped WHERE EXISTS (
 SELECT 1 FROM #__pungaanalytics_page_status s WHERE s.path_hash IN (
  CONVERT(SHA2(grouped.label, 256) USING ascii) COLLATE ascii_bin,
  CONVERT(UPPER(SHA2(grouped.label, 256)) USING ascii) COLLATE ascii_bin
 ) AND CAST(s.path AS BINARY)=CAST(grouped.label AS BINARY) AND s.last_status BETWEEN 200 AND 399
) GROUP BY grouped.label
SQL;
	}

	/** @return string Suspected automated pageviews and visitor-days by path. */
	private function paths(string $raw, string $archive): string
	{
		return <<<SQL
SELECT label, SUM(v) AS visitors, SUM(n) AS pageviews FROM (
 SELECT e.path AS label, COUNT(DISTINCT CONCAT(e.visit_date, ':', e.visitor_hash)) AS v, COUNT(*) AS n
 FROM #__pungaanalytics_events e WHERE $raw AND e.event_type = 'pageview'
 AND e.is_bot = 0 AND e.is_automated = 1 AND e.path <> '' GROUP BY e.path
 UNION ALL
 SELECT a.label, SUM(a.visitor_count), SUM(a.pageview_count) FROM #__pungaanalytics_daily_automation a
 WHERE $archive AND a.dimension_key = 'path' AND a.label <> '' GROUP BY a.label
) parts GROUP BY label
SQL;
	}

	/** @return string Merged errors with the highest-volume external referrer per path. */
	private function notFound(string $raw, string $archive): string
	{
		$raw = $this->unprepared($raw, $archive);
		return <<<SQL
SELECT path, SUM(human) AS human, SUM(automated) AS automated, SUM(bots) AS bots, SUM(n) AS total,
 MAX(CASE WHEN ref_rank = 1 THEN referrer_host ELSE '' END) AS top_referrer,
 MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen
FROM (
 SELECT path, referrer_host, SUM(CASE WHEN is_bot = 0 AND is_automated = 0 THEN n ELSE 0 END) AS human,
 SUM(CASE WHEN is_bot = 0 AND is_automated = 1 THEN n ELSE 0 END) AS automated,
 SUM(CASE WHEN is_bot = 1 THEN n ELSE 0 END) AS bots, SUM(n) AS n,
 MIN(start_at) AS first_seen, MAX(end_at) AS last_seen,
 ROW_NUMBER() OVER (PARTITION BY path ORDER BY (referrer_host <> '') DESC, SUM(parts.n) DESC, referrer_host) AS ref_rank
 FROM (
  SELECT e.path, e.referrer_host, e.is_bot, e.is_automated, COUNT(*) AS n,
  MIN(e.visited_at) AS start_at, MAX(e.visited_at) AS end_at FROM #__pungaanalytics_events e
  WHERE $raw AND e.event_type = 'pageview' AND e.http_status = 404 AND e.path <> ''
  GROUP BY e.path, e.referrer_host, e.is_bot, e.is_automated
  UNION ALL
  SELECT a.path, a.referrer_host, a.is_bot, a.is_automated, a.hits, a.first_seen, a.last_seen
  FROM #__pungaanalytics_rank_rows a JOIN #__pungaanalytics_rank_days d
   ON d.visit_date=a.visit_date AND d.ready=1 WHERE $archive AND a.kind='404'
  UNION ALL
  SELECT a.path, a.referrer_host, a.is_bot, a.is_automated, a.request_count, a.first_seen, a.last_seen
  FROM #__pungaanalytics_daily_404 a WHERE $archive AND a.path <> ''
 ) parts GROUP BY path, referrer_host
) referrers GROUP BY path
SQL;
	}

	/** @return string Network totals with HTTP status coverage for pre-upgrade archives. */
	private function networks(string $raw, string $archive): string
	{
		return <<<SQL
SELECT asn_number, SUM(hv) AS human_visits, SUM(hp) AS human_pageviews, SUM(av) AS automated_visits,
 SUM(ap) AS automated_pageviews, SUM(bp) AS bot_pageviews, SUM(positive_hits) AS positive_pageviews, SUM(hp+ap+bp) AS total_pageviews,
 SUM(h) AS human_404, SUM(t) AS automated_404, SUM(b) AS bot_404, SUM(h+t+b) AS errors,
 SUM(covered) AS covered, ROUND(100.0 * SUM(h+t+b) / NULLIF(SUM(covered), 0), 2) AS rate
FROM (
 SELECT e.asn_number,
 COUNT(DISTINCT CASE WHEN is_bot=0 AND is_automated=0 THEN CONCAT(visit_date, ':', visitor_hash) END) AS hv,
 SUM(is_bot=0 AND is_automated=0) AS hp,
 COUNT(DISTINCT CASE WHEN is_bot=0 AND is_automated=1 THEN CONCAT(visit_date, ':', visitor_hash) END) AS av,
 SUM(is_bot=0 AND is_automated=1) AS ap, SUM(is_bot=1) AS bp,
 SUM(is_bot=0 AND human_likely=1) AS positive_hits,
 SUM(is_bot=0 AND is_automated=0 AND http_status=404) AS h,
 SUM(is_bot=0 AND is_automated=1 AND http_status=404) AS t,
 SUM(is_bot=1 AND http_status=404) AS b, COUNT(*) AS covered
 FROM #__pungaanalytics_events e WHERE $raw AND e.event_type='pageview' AND e.asn_number>0 GROUP BY e.asn_number
 UNION ALL
 SELECT a.asn_number, a.human_visits, a.human_pageviews, a.automated_visits, a.automated_pageviews,
 a.bot_pageviews, 0, a.human_404, a.automated_404, a.bot_404, a.covered FROM #__pungaanalytics_daily_networks a
 WHERE $archive AND a.asn_number>0
) parts GROUP BY asn_number
SQL;
	}
}
