<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

use Joomla\Database\DatabaseInterface;

defined('_JEXEC') or die;

/** Builds replaceable summaries of retained events for completed site-local days. */
final class RankingSummaryService
{
	/** @param DatabaseInterface $db Analytics connection. */
	public function __construct(private DatabaseInterface $db)
	{
	}

	/**
	 * Publishes an event mutation and its invalidation atomically.
	 * @param string $date Site-local date affected by the mutation.
	 * @param callable $write Event insert or visitor reclassification.
	 */
	public function write(string $date, callable $write): void
	{
		$db = $this->db;
		for ($attempt = 1; $attempt <= 3; ++$attempt)
		{
			$db->transactionStart();
			try
			{
				$write();
				$db->setQuery('INSERT INTO #__pungaanalytics_rank_days (visit_date, revision, ready) VALUES ('
					. $db->quote($date) . ', 1, 0) ON DUPLICATE KEY UPDATE revision = revision + 1, ready = 0')->execute();
				$db->transactionCommit();
				return;
			}
			catch (\Throwable $error)
			{
				$db->transactionRollback();
				// Retry transactions selected as an InnoDB deadlock victim.
				if ($attempt >= 3 || !in_array((string) $error->getCode(), ['1213', '40001'], true))
				{
					throw $error;
				}
			}
		}
	}

	/**
	 * Builds at most one pending day. A concurrent change discards this attempt.
	 * @param string $today Current site-local date.
	 */
	public function prepareNext(string $today): void
	{
		$db = $this->db;
		$db->setQuery('SELECT visit_date, revision FROM #__pungaanalytics_rank_days WHERE ready = 0 AND visit_date < '
			. $db->quote($today) . ' ORDER BY visit_date DESC LIMIT 1');
		$day = $db->loadObject();
		if (!$day)
		{
			return;
		}
		$lock = $db->quote(StatisticsArchiveService::lockName($db));
		if ((int) $db->setQuery("SELECT GET_LOCK($lock, 0)")->loadResult() !== 1)
		{
			return;
		}
		try
		{
			$date = $db->quote($day->visit_date);
			$revision = (int) $day->revision;
			$db->transactionStart();
			try
			{
				$db->setQuery("DELETE FROM #__pungaanalytics_rank_rows WHERE visit_date = $date")->execute();
				$this->buildDay($date);
				$db->setQuery("UPDATE #__pungaanalytics_rank_days SET ready = 1 WHERE visit_date = $date
					AND ready = 0 AND revision = $revision")->execute();
				if (!$db->getAffectedRows())
				{
					$db->transactionRollback();
					return;
				}
				$db->transactionCommit();
			}
			catch (\Throwable $error)
			{
				$db->transactionRollback();
				throw $error;
			}
		}
		finally
		{
			$db->setQuery("SELECT RELEASE_LOCK($lock)")->execute();
		}
	}

	/** @param string $date Database-quoted date being rebuilt. */
	private function buildDay(string $date): void
	{
		$db = $this->db;
		$db->setQuery("INSERT INTO #__pungaanalytics_rank_rows (visit_date, kind, path, hits)
			SELECT $date, 'page', MIN(path), COUNT(*) FROM #__pungaanalytics_events
			WHERE visit_date = $date AND event_type = 'pageview' AND is_bot = 0 AND is_automated = 0
			AND http_status BETWEEN 200 AND 399 GROUP BY CAST(path AS BINARY)")->execute();
		$db->setQuery("INSERT INTO #__pungaanalytics_rank_rows
			(visit_date, kind, path, referrer_host, is_bot, is_automated, first_seen, last_seen, hits)
			SELECT $date, '404', path, referrer_host, is_bot, is_automated, MIN(visited_at), MAX(visited_at), COUNT(*)
			FROM #__pungaanalytics_events WHERE visit_date = $date AND event_type = 'pageview' AND http_status = 404
			AND path <> '' GROUP BY path, referrer_host, is_bot, is_automated")->execute();
		$db->setQuery("INSERT INTO #__pungaanalytics_rank_rows
			(visit_date, kind, event_type, item_type, item_id, item_title, path, hits)
			SELECT $date, 'item', event_type, item_type, item_id, item_title, path, COUNT(*)
			FROM #__pungaanalytics_events WHERE visit_date = $date AND event_type <> 'pageview'
			AND is_bot = 0 AND is_automated = 0 GROUP BY event_type, item_type, item_id, item_title, path")->execute();
	}
}
