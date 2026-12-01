<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Punga\Component\PungaAnalytics\Administrator\Service\StatisticsQueryService;

\defined('_JEXEC') or die;

/**
 * Full statistics report model.
 */
final class ReportModel extends BaseDatabaseModel
{
	/**
	 * Allowed sort keys, backing row properties, and report defaults.
	 *
	 * @var array<string, array{
	 *   default:string,
	 *   direction:string,
	 *   fields:array<string, string>
	 * }>
	 */
	private const REPORT_SORTS = [
		'sessions' => [
			'default' => 'period',
			'direction' => 'desc',
			'fields' => [
				'period' => 'period_start',
				'sessions' => 'sessions',
				'pageviews' => 'pageviews',
				'custom_events' => 'custom_events',
				'duration' => 'duration_seconds',
				'single_page' => 'single_page_sessions',
			],
		],
		'sessionevents' => [
			'default' => 'sessions',
			'direction' => 'desc',
			'fields' => [
				'title' => 'title',
				'events' => 'event_count',
				'sessions' => 'session_count',
				'multiple' => 'multi_event_sessions',
			],
		],
		'activity' => [
			'default' => 'period',
			'direction' => 'desc',
			'fields' => [
				'period' => 'period_start',
				'visits' => 'visits',
				'pageviews' => 'pageviews',
				'automated' => 'automated',
				'bots' => 'bots',
			],
		],
		'hours' => [
			'default' => 'hour',
			'direction' => 'asc',
			'fields' => [
				'hour' => 'bucket',
				'visits' => 'visits',
				'pageviews' => 'pageviews',
				'automated' => 'automated',
				'bots' => 'bots',
			],
		],
		'weekdays' => [
			'default' => 'weekday',
			'direction' => 'asc',
			'fields' => [
				'weekday' => 'bucket',
				'visits' => 'visits',
				'pageviews' => 'pageviews',
				'automated' => 'automated',
				'bots' => 'bots',
			],
		],
		'event' => [
			'default' => 'count',
			'direction' => 'desc',
			'fields' => [
				'title' => 'item_label',
				'item_id' => 'item_id',
				'item_type' => 'item_type',
				'path' => 'path',
				'count' => 'count',
			],
		],
		'networks' => [
			'default' => 'human_visits',
			'direction' => 'desc',
			'fields' => [
				'asn' => 'asn_number',
				'organization' => 'organization',
				'human_visits' => 'human_visits',
				'human_pageviews' => 'human_pageviews',
				'automated_visits' => 'automated_visits',
				'automated_pageviews' => 'automated_pageviews',
				'bot_pageviews' => 'bot_pageviews',
				'total_pageviews' => 'total_pageviews',
			],
		],
		'referrerdetails' => [
			'default' => 'count',
			'direction' => 'desc',
			'fields' => ['label' => 'label', 'count' => 'count'],
		],
		'humanoutliers' => [
			'default' => 'pageviews',
			'direction' => 'desc',
			'fields' => [
				'date' => 'visit_date',
				'pageviews' => 'pageviews',
				'paths' => 'unique_paths',
				'engagement' => 'engagement_events',
				'asn' => 'asn_number',
				'score' => 'automation_score',
				'duration' => 'duration_seconds',
			],
		],
		'sessionevidence' => [
			'default' => 'raw',
			'direction' => 'desc',
			'fields' => [
				'date' => 'visit_date',
				'pageviews' => 'pageviews',
				'paths' => 'unique_paths',
				'engagement' => 'engagement_events',
				'asn' => 'asn_number',
				'score' => 'automation_score',
				'duration' => 'duration_seconds',
				'raw' => 'automation_raw_score',
				'human' => 'human_score',
			],
		],
		'notfound' => [
			'default' => 'total',
			'direction' => 'desc',
			'fields' => [
				'path' => 'path',
				'human' => 'human',
				'automated' => 'automated',
				'bots' => 'bots',
				'total' => 'total',
				'referrer' => 'top_referrer',
				'first_seen' => 'first_seen',
				'last_seen' => 'last_seen',
			],
		],
		'automationcountries' => [
			'default' => 'visitors',
			'direction' => 'desc',
			'fields' => ['label' => 'label', 'visitors' => 'visitors', 'pageviews' => 'pageviews'],
		],
		'automationpaths' => [
			'default' => 'visitors',
			'direction' => 'desc',
			'fields' => ['label' => 'label', 'visitors' => 'visitors', 'pageviews' => 'pageviews'],
		],
		'automationreasons' => [
			'default' => 'visitors',
			'direction' => 'desc',
			'fields' => ['label' => 'label', 'visitors' => 'visitors', 'pageviews' => 'pageviews'],
		],
		'automationnetworks' => [
			'default' => 'automated_visits',
			'direction' => 'desc',
			'fields' => [
				'asn' => 'asn_number',
				'organization' => 'organization',
				'automated_visits' => 'automated_visits',
				'automated_pageviews' => 'automated_pageviews',
			],
		],
		'history' => [
			'default' => 'period',
			'direction' => 'asc',
			'fields' => [
				'period' => 'period_start',
				'count' => 'count',
			],
		],
	];

	/** @var array<string, string> */
	private const DIMENSION_SORTS = [
		'label' => 'label',
		'count' => 'count',
	];

	/** @var array<int, string> */
	private const NUMERIC_PROPERTIES = [
		'bucket',
		'visits',
		'pageviews',
		'visitors',
		'automated_pageviews',
		'automated_visits',
		'automated',
		'bots',
		'count',
		'sessions',
		'duration_seconds',
		'custom_events',
		'single_page_sessions',
		'event_count',
		'session_count',
		'multi_event_sessions',
		'human',
		'human_visits',
		'human_pageviews',
		'bot_pageviews',
		'total_pageviews',
		'asn_number',
		'total',
		'unique_paths',
		'engagement_events',
		'automation_score',
	];

	/**
	 * Returns one paginated full report.
	 *
	 * @param string $report    Report identifier.
	 * @param int|string $range Reporting range identifier.
	 * @param int    $start     First row offset.
	 * @param int    $limit     Rows per page.
	 * @param string $sort      Requested sort key.
	 * @param string $direction asc or desc.
	 * @param string $eventType Custom event identifier for a generic event report.
	 * @param array<string, string> $history History dimension arguments.
	 *
	 * @return array<string, mixed>
	 */
	public function getReportData(
		string $report,
		int|string $range,
		int $start,
		int $limit,
		string $sort,
		string $direction,
		string $eventType = '',
		array $history = []
	): array
	{
		$data = $this->getQueryService()->getReportData($report, $range, $eventType, $history,
			compact('start', 'limit', 'sort', 'direction'));
		if (isset($data['total']))
		{
			return $data;
		}

		$data = $this->sortReportData($data, $sort, $direction);
		$data['total'] = \count($data['rows']);

		if ($report !== 'history')
		{
			$data['rows'] = array_slice($data['rows'], max(0, $start), max(1, $limit));
		}

		return $data;
	}

	/**
	 * Returns one complete report for export.
	 *
	 * @param string $report    Report identifier.
	 * @param int|string $range Reporting range identifier.
	 * @param string $sort      Requested sort key.
	 * @param string $direction asc or desc.
	 * @param string $eventType Custom event identifier for a generic event report.
	 * @param array<string, string> $history History dimension arguments.
	 *
	 * @return array<string, mixed>
	 */
	public function getExportData(
		string $report,
		int|string $range,
		string $sort,
		string $direction,
		string $eventType = '',
		array $history = []
	): array
	{
		$data = $this->getQueryService()->getReportData($report, $range, $eventType, $history, compact('sort', 'direction'));
		return isset($data['total']) ? $data : $this->sortReportData($data, $sort, $direction);
	}

	/**
	 * Returns whether a report identifier is supported.
	 *
	 * @param string $report    Report identifier.
	 * @param string $eventType Custom event identifier for a generic event report.
	 * @param array<string, string> $history History dimension arguments.
	 *
	 * @return bool
	 */
	public function isSupportedReport(
		string $report,
		string $eventType = '',
		array $history = []
	): bool
	{
		return $this->getQueryService()->isSupportedReport($report, $eventType, $history);
	}

	/**
	 * Sorts a complete report before pagination or CSV generation.
	 *
	 * @param array<string, mixed> $data      Complete report data.
	 * @param string               $sort      Requested sort key.
	 * @param string               $direction asc or desc.
	 *
	 * @return array<string, mixed>
	 */
	private function sortReportData(array $data, string $sort, string $direction): array
	{
		$report = (string) $data['report'];
		$configuration = self::REPORT_SORTS[$report] ?? [
			'default' => 'count',
			'direction' => 'desc',
			'fields' => self::DIMENSION_SORTS,
		];
		$fields = $configuration['fields'];

		if (\in_array($report, ['activity', 'hours', 'weekdays'], true))
		{
			$flag = $report === 'activity' ? 'show_trend' : 'show_time';

			foreach ($data['customEventDefinitions'] ?? [] as $definition)
			{
				if ((bool) ($definition[$flag] ?? false))
				{
					$fields[(string) $definition['key']] = 'event:' . (string) $definition['event_type'];
				}
			}
		}

		if (!isset($fields[$sort]))
		{
			$sort = $configuration['default'];
			$direction = $configuration['direction'];
		}
		elseif (!\in_array($direction, ['asc', 'desc'], true))
		{
			$direction = $this->getDefaultDirection((string) $fields[$sort]);
		}

		$property = (string) $fields[$sort];
		$numeric = \in_array($property, self::NUMERIC_PROPERTIES, true)
			|| str_starts_with($property, 'event:');
		$multiplier = $direction === 'desc' ? -1 : 1;

		usort(
			$data['rows'],
			static function (object $left, object $right) use ($property, $numeric, $multiplier): int
			{
				$leftValue = self::getSortValue($left, $property);
				$rightValue = self::getSortValue($right, $property);
				$comparison = $numeric
					? ((int) $leftValue <=> (int) $rightValue)
					: strnatcasecmp((string) $leftValue, (string) $rightValue);

				return $comparison * $multiplier;
			}
		);

		$data['sort'] = $sort;
		$data['direction'] = $direction;

		return $data;
	}

	/**
	 * Returns the natural direction for a newly selected row property.
	 *
	 * @param string $property Backing row property.
	 *
	 * @return string
	 */
	private function getDefaultDirection(string $property): string
	{
		if ($property === 'period_start'
			|| \in_array($property, self::NUMERIC_PROPERTIES, true)
			|| str_starts_with($property, 'event:'))
		{
			return $property === 'bucket' ? 'asc' : 'desc';
		}

		return 'asc';
	}

	/**
	 * Extracts one comparable row value.
	 *
	 * @param object $row      Report row.
	 * @param string $property Backing row property.
	 *
	 * @return int|string
	 */
	private static function getSortValue(object $row, string $property): int|string
	{
		if ($property === 'item_label')
		{
			foreach (['item_title', 'item_id', 'path'] as $candidate)
			{
				$value = trim((string) ($row->{$candidate} ?? ''));

				if ($value !== '')
				{
					return $value;
				}
			}

			return '';
		}

		if (str_starts_with($property, 'event:'))
		{
			$eventType = substr($property, 6);

			return (int) (($row->events ?? [])[$eventType] ?? 0);
		}

		return $row->{$property} ?? '';
	}

	/**
	 * Creates the shared statistics query service.
	 *
	 * @return StatisticsQueryService
	 */
	private function getQueryService(): StatisticsQueryService
	{
		return new StatisticsQueryService(
			$this->getDatabase(),
			(string) Factory::getApplication()->get('offset', 'UTC')
		);
	}
}
