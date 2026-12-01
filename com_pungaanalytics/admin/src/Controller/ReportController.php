<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Controller;

use DateTimeImmutable;
use DateTimeZone;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;

\defined('_JEXEC') or die;

/**
 * Full report actions.
 */
final class ReportController extends BaseController
{
	/**
	 * Downloads one complete report as a UTF-8 CSV file.
	 *
	 * @return void
	 */
	public function exportCsv(): void
	{
		if (!Session::checkToken('get'))
		{
			throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
		}

		$this->assertManagePermission();
		$range = $this->getRange();
		$report = strtolower($this->input->getCmd('report', 'pages'));
		$eventType = strtolower($this->input->getCmd('event_type', ''));
		$history = $this->getHistoryArguments();
		$sort = strtolower($this->input->getCmd('sort', ''));
		$direction = strtolower($this->input->getCmd('direction', ''));

		/** @var \Punga\Component\PungaAnalytics\Administrator\Model\ReportModel $model */
		$model = $this->getModel('Report');

		if (!$model->isSupportedReport($report, $eventType, $history))
		{
			throw new \InvalidArgumentException(Text::_('COM_PUNGAANALYTICS_REPORT_INVALID'), 404);
		}

		$data = $model->getExportData($report, $range, $sort, $direction, $eventType, $history);
		$csv = $this->createCsv($data);

		$filename = sprintf(
			'punga-analytics-%s-%s-%s.csv',
			$report === 'event'
				? 'event-' . str_replace('.', '-', $eventType)
				: ($report === 'history'
					? 'history-' . $this->sanitiseFilenamePart((string) ($history['dimension'] ?? 'row'))
					: $report),
			(string) $data['from'],
			(string) $data['to']
		);
		$app = Factory::getApplication();
		$app->setHeader('Content-Type', 'text/csv; charset=utf-8', true);
		$app->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"', true);
		$app->setHeader('Content-Length', (string) strlen($csv), true);
		$app->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
		$app->sendHeaders();
		echo $csv;
		$app->close();
	}

	/**
	 * Downloads every core CSV and configured item-ranking CSV in one ZIP.
	 *
	 * @return void
	 */
	public function exportAllCsv(): void
	{
		if (!Session::checkToken('get'))
		{
			throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
		}

		$this->assertManagePermission();

		if (!class_exists(\ZipArchive::class))
		{
			throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_ZIP_UNAVAILABLE'));
		}

		$range = $this->getRange();

		/** @var \Punga\Component\PungaAnalytics\Administrator\Model\ReportModel $model */
		$model = $this->getModel('Report');
		$requests = [
			['activity', ''],
			['sessions', ''],
			['sessionevents', ''],
			['hours', ''],
			['weekdays', ''],
			['pages', ''],
			['notfound', ''],
			['countries', ''],
			['networks', ''],
			['referrers', ''],
			['referrerdetails', ''],
			['sources', ''],
			['languages', ''],
			['devices', ''],
			['browsers', ''],
			['bots', ''],
			['events', ''],
			['automationcountries', ''],
			['automationnetworks', ''],
			['automationpaths', ''],
			['automationreasons', ''],
			['humanoutliers', ''],
			['sessionevidence', ''],
		];
		$activityData = $model->getExportData('activity', $range, '', '');

		foreach ($activityData['customEventDefinitions'] ?? [] as $definition)
		{
			if ((bool) ($definition['show_ranking'] ?? false))
			{
				$requests[] = ['event', (string) $definition['event_type']];
			}
		}

		$temporaryPath = tempnam(JPATH_CACHE, 'punga-analytics-');

		if ($temporaryPath === false)
		{
			throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_ZIP_FAILED'));
		}

		$zip = new \ZipArchive();
		$opened = $zip->open($temporaryPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
		$zipIsOpen = $opened === true;

		if (!$zipIsOpen)
		{
			@unlink($temporaryPath);
			throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_ZIP_FAILED'));
		}

		try
		{
			foreach ($requests as [$report, $eventType])
			{
				$data = $report === 'activity' && $eventType === ''
					? $activityData
					: $model->getExportData($report, $range, '', '', $eventType);
				$identifier = $report === 'event'
					? 'event-' . $this->sanitiseFilenamePart($eventType)
					: $report;
				$filename = sprintf(
					'punga-analytics-%s-%s-%s.csv',
					$identifier,
					(string) $data['from'],
					(string) $data['to']
				);

				if (!$zip->addFromString($filename, $this->createCsv($data)))
				{
					throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_ZIP_FAILED'));
				}
			}

			$closed = $zip->close();
			$zipIsOpen = false;

			if (!$closed)
			{
				throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_ZIP_FAILED'));
			}

			$filename = sprintf(
				'punga-analytics-csv-%s-%s.zip',
				(string) $activityData['from'],
				(string) $activityData['to']
			);
			$size = filesize($temporaryPath);
			$app = Factory::getApplication();
			$app->setHeader('Content-Type', 'application/zip', true);
			$app->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"', true);

			if ($size !== false)
			{
				$app->setHeader('Content-Length', (string) $size, true);
			}

			$app->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
			$app->sendHeaders();
			readfile($temporaryPath);
			@unlink($temporaryPath);
			$app->close();
		}
		catch (\Throwable $exception)
		{
			if ($zipIsOpen)
			{
				$zip->close();
			}

			@unlink($temporaryPath);
			throw $exception;
		}
	}

	/**
	 * Creates one complete UTF-8 CSV document.
	 *
	 * @param array<string, mixed> $data Report data.
	 *
	 * @return string
	 */
	private function createCsv(array $data): string
	{
		$stream = fopen('php://temp', 'w+b');

		if ($stream === false)
		{
			throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_CSV_FAILED'));
		}

		fwrite($stream, "\xEF\xBB\xBF");
		$this->writeCsvRows($stream, $data);
		rewind($stream);
		$csv = stream_get_contents($stream);
		fclose($stream);

		if ($csv === false)
		{
			throw new \RuntimeException(Text::_('COM_PUNGAANALYTICS_CSV_FAILED'));
		}

		return $csv;
	}

	/**
	 * Converts an event identifier into a safe filename segment.
	 *
	 * @param string $value Event identifier.
	 *
	 * @return string
	 */
	private function sanitiseFilenamePart(string $value): string
	{
		$safe = (string) preg_replace('/[^a-z0-9._-]+/', '-', strtolower($value));

		return trim($safe, '.-') ?: 'custom';
	}

	/**
	 * Returns a validated reporting range identifier.
	 *
	 * @return string
	 */
	private function getRange(): string
	{
		$allowed = ['today', 'yesterday', 'last24', '7', '30', '90', '365', 'all', '0'];
		$range = strtolower($this->input->getCmd('days', '7'));
		$range = \in_array($range, $allowed, true) ? $range : '7';

		return $range === '0' ? 'all' : $range;
	}

	/**
	 * Returns the row-history arguments supplied with an export request.
	 *
	 * @return array<string, string>
	 */
	private function getHistoryArguments(): array
	{
		return [
			'dimension' => strtolower($this->input->getCmd('dimension', '')),
			'value' => $this->input->getString('value', ''),
			'event_type' => strtolower($this->input->getCmd('history_event_type', '')),
			'item_type' => $this->input->getString('item_type', ''),
			'item_id' => $this->input->getString('item_id', ''),
			'item_title' => $this->input->getString('item_title', ''),
			'path' => $this->input->getString('path', ''),
		];
	}

	/**
	 * Writes report-specific CSV headings and rows.
	 *
	 * @param resource             $stream Writable stream.
	 * @param array<string, mixed> $data   Report data.
	 *
	 * @return void
	 */
	private function writeCsvRows($stream, array $data): void
	{
		$kind = (string) $data['kind'];

		if (\in_array($kind, ['trend', 'hour', 'weekday'], true))
		{
			$weekdayLabels = [
				1 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_1'),
				2 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_2'),
				3 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_3'),
				4 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_4'),
				5 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_5'),
				6 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_6'),
				7 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_7'),
			];
			$definitionFlag = $kind === 'trend' ? 'show_trend' : 'show_time';
			$definitions = array_values(array_filter(
				$data['customEventDefinitions'] ?? [],
				static fn(array $definition): bool => (bool) ($definition[$definitionFlag] ?? false)
			));
			$headings = [
				match ($kind)
				{
					'hour' => Text::_('COM_PUNGAANALYTICS_HOUR'),
					'weekday' => Text::_('COM_PUNGAANALYTICS_WEEKDAY'),
					default => Text::_('COM_PUNGAANALYTICS_PERIOD'),
				},
				Text::_('COM_PUNGAANALYTICS_VISITS'),
				Text::_('COM_PUNGAANALYTICS_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_SUSPECTED_AUTOMATED'),
			];

			foreach ($definitions as $definition)
			{
				$headings[] = (string) $definition['title'];
			}

			$headings[] = Text::_('COM_PUNGAANALYTICS_BOTS');
			fputcsv($stream, $headings);

			foreach ($data['rows'] as $row)
			{
				$label = match ($kind)
				{
					'hour' => sprintf('%02d:00–%02d:00', (int) $row->bucket, ((int) $row->bucket + 1) % 24),
					'weekday' => $weekdayLabels[(int) $row->bucket] ?? (string) $row->bucket,
					default => (string) $row->period_label,
				};
				$values = [
					$label,
					(int) $row->visits,
					(int) $row->pageviews,
					(int) ($row->automated ?? 0),
				];

				foreach ($definitions as $definition)
				{
					$values[] = (int) (($row->events ?? [])[(string) $definition['event_type']] ?? 0);
				}

				$values[] = (int) $row->bots;
				fputcsv($stream, $values);
			}

			return;
		}


		if ($kind === 'sessions')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_PERIOD'),
				Text::_('COM_PUNGAANALYTICS_SESSIONS'),
				Text::_('COM_PUNGAANALYTICS_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_CUSTOM_EVENT_OCCURRENCES'),
				Text::_('COM_PUNGAANALYTICS_TOTAL_SESSION_DURATION_SECONDS'),
				Text::_('COM_PUNGAANALYTICS_PAGEVIEWS_PER_SESSION'),
				Text::_('COM_PUNGAANALYTICS_CUSTOM_EVENTS_PER_SESSION'),
				Text::_('COM_PUNGAANALYTICS_AVG_SESSION_DURATION_SECONDS'),
				Text::_('COM_PUNGAANALYTICS_SINGLE_PAGE_SESSIONS'),
				Text::_('COM_PUNGAANALYTICS_SINGLE_PAGE_RATE'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					(string) $row->period_label,
					(int) $row->sessions,
					(int) $row->pageviews,
					(int) $row->custom_events,
					(int) $row->duration_seconds,
					number_format((float) $row->pageviews_per_session, 4, '.', ''),
					number_format((float) $row->custom_events_per_session, 4, '.', ''),
					(int) $row->average_duration_seconds,
					(int) $row->single_page_sessions,
					number_format((float) $row->single_page_rate, 2, '.', ''),
				]);
			}

			return;
		}

		if ($kind === 'sessionevents')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_EVENT'),
				Text::_('COM_PUNGAANALYTICS_EVENTS'),
				Text::_('COM_PUNGAANALYTICS_SESSIONS_WITH_EVENT'),
				Text::_('COM_PUNGAANALYTICS_SESSION_SHARE'),
				Text::_('COM_PUNGAANALYTICS_SESSIONS_WITH_MULTIPLE'),
				Text::_('COM_PUNGAANALYTICS_EVENTS_PER_MATCHING_SESSION'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					(string) $row->title,
					(int) $row->event_count,
					(int) $row->session_count,
					number_format((float) $row->session_share, 2, '.', ''),
					(int) $row->multi_event_sessions,
					number_format((float) $row->events_per_matching_session, 4, '.', ''),
				]);
			}

			return;
		}

		if ($kind === 'items')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_CSV_TITLE'),
				Text::_('COM_PUNGAANALYTICS_CSV_ITEM_ID'),
				Text::_('COM_PUNGAANALYTICS_CSV_ITEM_TYPE'),
				Text::_('COM_PUNGAANALYTICS_CSV_PATH'),
				Text::_('COM_PUNGAANALYTICS_CSV_COUNT'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					(string) $row->item_title,
					(string) $row->item_id,
					(string) $row->item_type,
					(string) $row->path,
					(int) $row->count,
				]);
			}

			return;
		}

		if ($kind === 'history')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_PERIOD'),
				Text::_((string) (($data['history'] ?? [])['metric'] ?? 'COM_PUNGAANALYTICS_CSV_COUNT')),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [(string) $row->period_label, (int) $row->count]);
			}

			return;
		}

		if ($kind === 'network')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_ASN'),
				Text::_('COM_PUNGAANALYTICS_NETWORK_ORGANIZATION'),
				Text::_('COM_PUNGAANALYTICS_HUMAN_VISITS'),
				Text::_('COM_PUNGAANALYTICS_HUMAN_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_SUSPECTED_AUTOMATED_VISITS'),
				Text::_('COM_PUNGAANALYTICS_SUSPECTED_AUTOMATED_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_KNOWN_BOT_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_TOTAL_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_NET_HUMAN_404'),
				Text::_('COM_PUNGAANALYTICS_NET_AUTOMATED_404'),
				Text::_('COM_PUNGAANALYTICS_NET_BOT_404'),
				Text::_('COM_PUNGAANALYTICS_NET_ERRORS'),
				Text::_('COM_PUNGAANALYTICS_NET_RATE'),
				Text::_('COM_PUNGAANALYTICS_NET_COVERED'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					'AS' . (int) $row->asn_number,
					(string) $row->organization,
					(int) $row->human_visits,
					(int) $row->human_pageviews,
					(int) ($row->automated_visits ?? 0),
					(int) ($row->automated_pageviews ?? 0),
					(int) $row->bot_pageviews,
					(int) $row->total_pageviews,
					(int) $row->covered ? $row->human_404 : '',
					(int) $row->covered ? $row->automated_404 : '',
					(int) $row->covered ? $row->bot_404 : '',
					(int) $row->covered ? $row->errors : '',
					(int) $row->covered ? $row->rate : '',
					(int) $row->covered,
				]);
			}

			return;
		}

		if ($kind === 'referrerdetail')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_REFERRER_PAGE'),
				Text::_('COM_PUNGAANALYTICS_CSV_COUNT'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [(string) $row->label, (int) $row->count]);
			}

			return;
		}

		if ($kind === 'sessionevidence')
		{
			fputcsv($stream, array_map(static fn(string $key): string => Text::_('COM_PUNGAANALYTICS_' . $key), [
				'DATE', 'FIRST_SEEN', 'ASN', 'NETWORK_ORGANIZATION', 'PAGEVIEWS', 'ENGAGEMENT_EVENTS',
				'RAW_SCORE', 'HUMAN_SCORE', 'EFFECTIVE_SCORE', 'CLASSIFICATION', 'AUTOMATION_SIGNALS', 'POSITIVE_SIGNALS',
			]));
			foreach ($data['rows'] as $row)
			{
				$evaluated = (int) $row->session_start_id > 0;
				fputcsv($stream, [$row->visit_date, $row->first_seen, (int) $row->asn_number, $row->organization,
					(int) $row->pageviews, (int) $row->engagement_events, $evaluated ? (int) $row->automation_raw_score : '',
					$evaluated ? (int) $row->human_score : '', (int) $row->automation_score,
					Text::_(\Punga\Component\PungaAnalytics\Administrator\Service\InteractionEvidence::classificationKey($row)),
					$row->automation_reason, $row->human_reason]);
			}
			return;
		}

		if ($kind === 'humanoutliers')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_DATE'),
				Text::_('COM_PUNGAANALYTICS_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_UNIQUE_PATHS'),
				Text::_('COM_PUNGAANALYTICS_ENGAGEMENT_EVENTS'),
				Text::_('COM_PUNGAANALYTICS_ASN'),
				Text::_('COM_PUNGAANALYTICS_NETWORK_ORGANIZATION'),
				Text::_('COM_PUNGAANALYTICS_AUTOMATION_SCORE'),
				Text::_('COM_PUNGAANALYTICS_AUTOMATION_SIGNALS'),
				Text::_('COM_PUNGAANALYTICS_DURATION_SECONDS'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					(string) $row->visit_date,
					(int) $row->pageviews,
					(int) $row->unique_paths,
					(int) $row->engagement_events,
					(int) $row->asn_number > 0 ? 'AS' . (int) $row->asn_number : '',
					(string) $row->organization,
					(int) $row->automation_score,
					(string) $row->automation_reason,
					(int) $row->duration_seconds,
				]);
			}

			return;
		}

		if ($kind === 'automationnetwork')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_ASN'),
				Text::_('COM_PUNGAANALYTICS_NETWORK_ORGANIZATION'),
				Text::_('COM_PUNGAANALYTICS_SUSPECTED_AUTOMATED_VISITS'),
				Text::_('COM_PUNGAANALYTICS_SUSPECTED_AUTOMATED_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_HUMAN_PAGEVIEWS'),
				Text::_('COM_PUNGAANALYTICS_POSITIVE_PAGEVIEWS'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					'AS' . (int) $row->asn_number,
					(string) $row->organization,
					(int) $row->automated_visits,
					(int) $row->automated_pageviews,
					(int) $row->human_pageviews,
					(int) $row->positive_pageviews,
				]);
			}

			return;
		}

		if ($kind === 'automation')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_CSV_LABEL'),
				Text::_('COM_PUNGAANALYTICS_VISITORS'),
				Text::_('COM_PUNGAANALYTICS_PAGEVIEWS'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [(string) $row->label, (int) $row->visitors, (int) $row->pageviews]);
			}

			return;
		}

		if ($kind === 'notfound')
		{
			fputcsv($stream, [
				Text::_('COM_PUNGAANALYTICS_CSV_PATH'),
				Text::_('COM_PUNGAANALYTICS_HUMAN_REQUESTS'),
				Text::_('COM_PUNGAANALYTICS_AUTOMATED_REQUESTS'),
				Text::_('COM_PUNGAANALYTICS_BOT_REQUESTS'),
				Text::_('COM_PUNGAANALYTICS_REQUESTS'),
				Text::_('COM_PUNGAANALYTICS_TOP_REFERRER'),
				Text::_('COM_PUNGAANALYTICS_FIRST_SEEN'),
				Text::_('COM_PUNGAANALYTICS_LAST_SEEN'),
			]);

			foreach ($data['rows'] as $row)
			{
				fputcsv($stream, [
					(string) $row->path,
					(int) $row->human,
					(int) ($row->automated ?? 0),
					(int) $row->bots,
					(int) $row->total,
					(string) $row->top_referrer,
					$this->formatUtcTimestamp((string) $row->first_seen),
					$this->formatUtcTimestamp((string) $row->last_seen),
				]);
			}

			return;
		}

		fputcsv($stream, [
			$kind === 'country' ? Text::_('COM_PUNGAANALYTICS_CSV_COUNTRY_CODE') : Text::_('COM_PUNGAANALYTICS_CSV_LABEL'),
			Text::_('COM_PUNGAANALYTICS_CSV_COUNT'),
		]);

		foreach ($data['rows'] as $row)
		{
			$label = (string) $row->label;

			if ($kind === 'source')
			{
				$label = Text::_(
					[
						'direct' => 'COM_PUNGAANALYTICS_SOURCE_DIRECT',
						'search' => 'COM_PUNGAANALYTICS_SOURCE_SEARCH',
						'social' => 'COM_PUNGAANALYTICS_SOURCE_SOCIAL',
						'ai' => 'COM_PUNGAANALYTICS_SOURCE_AI',
						'referral' => 'COM_PUNGAANALYTICS_SOURCE_REFERRAL',
					][$label] ?? $label
				);
			}

			fputcsv($stream, [$label, (int) $row->count]);
		}
	}

	/**
	 * Formats a stored UTC timestamp in the configured Joomla site timezone.
	 *
	 * @param string $value UTC SQL timestamp.
	 *
	 * @return string Site-local timestamp suitable for CSV output.
	 */
	private function formatUtcTimestamp(string $value): string
	{
		$value = trim($value);

		if ($value === '')
		{
			return '';
		}

		try
		{
			$siteTimezone = new DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));

			return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
				->setTimezone($siteTimezone)
				->format('Y-m-d H:i');
		}
		catch (\Throwable)
		{
			return $value;
		}
	}

	/**
	 * Verifies component management permission.
	 *
	 * @return void
	 */
	private function assertManagePermission(): void
	{
		if (!Factory::getApplication()->getIdentity()->authorise('core.manage', 'com_pungaanalytics'))
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
	}
}
