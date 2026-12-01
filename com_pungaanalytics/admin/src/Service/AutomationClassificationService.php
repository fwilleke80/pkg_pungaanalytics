<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

/**
 * Classifies retained non-bot traffic conservatively as suspected automation.
 *
 * Session boundaries are inferred within a visitor-day because Punga Analytics deliberately
 * rotates its privacy-preserving visitor hash at local midnight. A hosting or
 * cloud network is only a signal; it is never sufficient by itself.
 */
final class AutomationClassificationService
{
	/** @var array<int, true>|null */
	private static ?array $hostingAsns = null;

	/**
	 * Creates the classifier.
	 *
	 * @param DatabaseInterface $database Database connection.
	 */
	public function __construct(private DatabaseInterface $database)
	{
	}

	/**
	 * Re-evaluates inferred sessions within one anonymous visitor-day. Bot rows are never modified.
	 * @param string $visitDate Site-local date.
	 * @param string $visitorHash Daily anonymous visitor hash.
	 */
	public function refreshVisitor(string $visitDate, string $visitorHash): void
	{
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDate) !== 1
			|| preg_match('/^[a-f0-9]{32}$/', $visitorHash) !== 1)
		{
			return;
		}
		$db = $this->database;
		$params = ComponentHelper::getParams('com_pungaanalytics');
		$enabled = (bool) $params->get('automation_detection', 1);
		$definitions = (new CustomEventDefinitionService())->getDefinitionsByType($params);
		// Use the existing visitor/session scan index. A locking read avoids stale evidence
		// when simultaneous requests are logged; RankingSummaryService retries deadlocks.
		$query = $db->getQuery(true)->select([
			'id', 'visited_at', 'event_type', 'path', 'component', 'item_type', 'item_id', 'http_status', 'asn_number',
			'session_start_id', 'is_automated', 'automation_score', 'automation_raw_score', 'automation_reason',
			'human_score', 'human_reason', 'human_likely',
		])->from($db->quoteName('#__pungaanalytics_events'))
			->where('is_bot = 0')->where('visit_date = ' . $db->quote($visitDate))
			->where('visitor_hash = ' . $db->quote($visitorHash))->order('visited_at ASC, id ASC');
		$db->setQuery((string) $query . ' FOR UPDATE');
		foreach (InteractionEvidence::sessions($db->loadObjectList()) as $session)
		{
			$hosting = false;
			foreach ($session as $event)
			{
				$hosting = $hosting || $this->isHostingAsn((int) $event->asn_number);
			}
			$score = $enabled ? InteractionEvidence::score($session, $definitions, $hosting,
				(int) $params->get('automation_threshold', 4), (int) $params->get('human_threshold', 3),
				(int) $params->get('human_navigation_weight', 2)) : [
				'raw' => 0, 'human' => 0, 'effective' => 0, 'automated' => false, 'likely' => false,
				'negative' => '', 'positive' => '',
			];
			$this->applySession($session, $score, $enabled);
		}
	}

	/** @return int Number of retained visitor-days evaluated. */
	public function reclassifyRetained(): int
	{
		$db = $this->database;
		$summaries = new RankingSummaryService($db);
		$count = 0;
		$lastDate = '1000-01-01';
		$lastHash = '';
		do
		{
			$query = $db->getQuery(true)->select(['visit_date', 'visitor_hash'])
				->from($db->quoteName('#__pungaanalytics_events'))->where('is_bot = 0')
				->where('(visit_date > ' . $db->quote($lastDate) . ' OR (visit_date = ' . $db->quote($lastDate)
					. ' AND visitor_hash > ' . $db->quote($lastHash) . '))')
				->group(['visit_date', 'visitor_hash'])->order('visit_date ASC, visitor_hash ASC');
			$rows = $db->setQuery($query, 0, 250)->loadObjectList();
			foreach ($rows as $row)
			{
				$lastDate = (string) $row->visit_date;
				$lastHash = (string) $row->visitor_hash;
				$summaries->write($lastDate, function () use ($lastDate, $lastHash): void
				{
					$this->refreshVisitor($lastDate, $lastHash);
				});
				++$count;
			}
		}
		while (count($rows) === 250);
		return $count;
	}

	/**
	 * Persists only changed rows; a late interaction can change earlier events in its session.
	 * @param array<int, object> $session Ordered event rows.
	 * @param array $score Computed evidence.
	 * @param bool $enabled Whether classification is enabled.
	 */
	private function applySession(array $session, array $score, bool $enabled): void
	{
		$db = $this->database;
		$values = [
			'session_start_id' => $enabled ? (int) $session[0]->id : 0,
			'is_automated' => (int) $score['automated'],
			'automation_score' => $score['effective'],
			'automation_raw_score' => $score['raw'],
			'automation_reason' => $score['negative'],
			'human_score' => $score['human'],
			'human_reason' => $score['positive'],
			'human_likely' => (int) $score['likely'],
		];
		$ids = [];
		foreach ($session as $event)
		{
			foreach ($values as $key => $value)
			{
				if ((string) $event->$key !== (string) $value)
				{
					$ids[] = (int) $event->id;
					break;
				}
			}
		}
		foreach (array_chunk($ids, 500) as $chunk)
		{
			$query = $db->getQuery(true)->update($db->quoteName('#__pungaanalytics_events'))
				->where('is_bot = 0')->where('id IN (' . implode(',', $chunk) . ')');
			foreach ($values as $key => $value)
			{
				$query->set($db->quoteName($key) . ' = ' . (is_int($value) ? $value : $db->quote($value)));
			}
			$db->setQuery($query)->execute();
		}
	}

	/**
	 * Returns whether an ASN has been identified as hosting/cloud infrastructure.
	 *
	 * @param int $asn Autonomous System number.
	 *
	 * @return bool
	 */
	private function isHostingAsn(int $asn): bool
	{
		if ($asn <= 0)
		{
			return false;
		}

		if (self::$hostingAsns === null)
		{
			self::$hostingAsns = [];
			$path = JPATH_ROOT . '/cache/com_pungaanalytics/asn-automation-signals.json';

			if (is_file($path) && is_readable($path))
			{
				$data = json_decode((string) file_get_contents($path), true);

				if (is_array($data))
				{
					foreach ($data as $key => $value)
					{
						if ($value && ctype_digit((string) $key))
						{
							self::$hostingAsns[(int) $key] = true;
						}
					}
				}
			}

			foreach ([8075, 14061, 14618, 16276, 16509, 20473, 24940, 31898, 45102, 51167, 63949, 132203, 396982] as $knownAsn)
			{
				self::$hostingAsns[$knownAsn] = true;
			}
		}

		return isset(self::$hostingAsns[$asn]);
	}
}
