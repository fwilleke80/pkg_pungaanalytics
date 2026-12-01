<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Punga\Component\PungaAnalytics\Administrator\Service\SentinelIntegration;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

\defined('_JEXEC') or die;

$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$number = static fn(mixed $value): string => number_format((int) $value);
$siteTimezone = new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));
$formatUtcTimestamp = static function (mixed $value) use ($siteTimezone): string
{
	$value = trim((string) $value);

	if ($value === '')
	{
		return '';
	}

	try
	{
		return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
			->setTimezone($siteTimezone)
			->format('Y-m-d H:i');
	}
	catch (\Throwable)
	{
		return $value;
	}
};
$decimal = static fn(mixed $value): string => number_format((float) $value, 2);
$duration = static function (mixed $seconds): string
{
	$seconds = max(0, (int) $seconds);
	$hours = intdiv($seconds, 3600);
	$minutes = intdiv($seconds % 3600, 60);
	$remaining = $seconds % 60;

	return $hours > 0
		? sprintf('%d:%02d:%02d', $hours, $minutes, $remaining)
		: sprintf('%d:%02d', $minutes, $remaining);
};
$siteRoot = rtrim(Uri::root(), '/');
$rangeOptions = [
	'today' => Text::_('COM_PUNGAANALYTICS_RANGE_TODAY'),
	'yesterday' => Text::_('COM_PUNGAANALYTICS_RANGE_YESTERDAY'),
	'last24' => Text::_('COM_PUNGAANALYTICS_RANGE_LAST24'),
	'7' => Text::_('COM_PUNGAANALYTICS_RANGE_7'),
	'30' => Text::_('COM_PUNGAANALYTICS_RANGE_30'),
	'90' => Text::_('COM_PUNGAANALYTICS_RANGE_90'),
	'365' => Text::_('COM_PUNGAANALYTICS_RANGE_365'),
	'all' => Text::_('COM_PUNGAANALYTICS_RANGE_ALL'),
];
$displayLocale = str_replace('-', '_', Factory::getApplication()->getLanguage()->getTag());
$countryName = static function (string $code) use ($displayLocale): string
{
	$code = strtoupper(trim($code));

	if ($code === '' || $code === 'ZZ')
	{
		return Text::_('COM_PUNGAANALYTICS_COUNTRY_UNKNOWN');
	}

	$name = class_exists(Locale::class)
		? (string) Locale::getDisplayRegion('-' . $code, $displayLocale)
		: '';

	return $name !== '' && $name !== $code ? $name : $code;
};
$countryFlag = static function (string $code): string
{
	$code = strtoupper(trim($code));

	if (preg_match('/^[A-Z]{2}$/', $code) !== 1 || $code === 'ZZ')
	{
		return '';
	}

	return mb_chr(0x1F1E6 + ord($code[0]) - ord('A'), 'UTF-8')
		. mb_chr(0x1F1E6 + ord($code[1]) - ord('A'), 'UTF-8');
};
$hourLabel = static fn(int $hour): string => sprintf('%02d:00–%02d:00', $hour, ($hour + 1) % 24);
$weekdayLabels = [
	1 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_1'),
	2 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_2'),
	3 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_3'),
	4 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_4'),
	5 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_5'),
	6 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_6'),
	7 => Text::_('COM_PUNGAANALYTICS_WEEKDAY_7'),
];
$report = (string) $this->data['report'];
$kind = (string) $this->data['kind'];
$eventType = $this->eventType;
$history = \is_array($this->data['history'] ?? null) ? $this->data['history'] : [];
$sourceLabels = [
	'direct' => Text::_('COM_PUNGAANALYTICS_SOURCE_DIRECT'),
	'search' => Text::_('COM_PUNGAANALYTICS_SOURCE_SEARCH'),
	'social' => Text::_('COM_PUNGAANALYTICS_SOURCE_SOCIAL'),
	'ai' => Text::_('COM_PUNGAANALYTICS_SOURCE_AI'),
	'referral' => Text::_('COM_PUNGAANALYTICS_SOURCE_REFERRAL'),
];
$automationSignalLabel = static function (string $value): string
{
	$labels = [
		'hosting_network' => Text::_('COM_PUNGAANALYTICS_SIGNAL_HOSTING_NETWORK'),
	'hosting_no_engagement' => Text::_('COM_PUNGAANALYTICS_SIGNAL_HOSTING_NO_ENGAGEMENT'),
		'rapid_enumeration' => Text::_('COM_PUNGAANALYTICS_SIGNAL_RAPID_ENUMERATION'),
		'high_request_rate' => Text::_('COM_PUNGAANALYTICS_SIGNAL_HIGH_REQUEST_RATE'),
		'high_volume' => Text::_('COM_PUNGAANALYTICS_SIGNAL_HIGH_VOLUME'),
		'very_high_volume' => Text::_('COM_PUNGAANALYTICS_SIGNAL_VERY_HIGH_VOLUME'),
		'extreme_volume' => Text::_('COM_PUNGAANALYTICS_SIGNAL_EXTREME_VOLUME'),
		'no_engagement' => Text::_('COM_PUNGAANALYTICS_SIGNAL_NO_ENGAGEMENT'),
	];

	$parts = array_filter(array_map('trim', explode(',', $value)));

	return implode(', ', array_map(
		static fn(string $part): string => $labels[$part] ?? $part,
		$parts
	));
};
$definitionFlag = $kind === 'trend' ? 'show_trend' : 'show_time';
$eventDefinitions = \in_array($kind, ['trend', 'hour', 'weekday'], true)
	? array_values(array_filter(
		$this->data['customEventDefinitions'] ?? [],
		static fn(array $definition): bool => (bool) ($definition[$definitionFlag] ?? false)
	))
	: [];
$eventQuery = $eventType === '' ? '' : '&event_type=' . rawurlencode($eventType);
$historyParameters = [];

if ($history !== [])
{
	$historyParameters = [
		'dimension' => (string) ($history['dimension'] ?? ''),
		'value' => (string) ($history['value'] ?? ''),
		'history_event_type' => (string) ($history['event_type'] ?? ''),
		'item_type' => (string) ($history['item_type'] ?? ''),
		'item_id' => (string) ($history['item_id'] ?? ''),
		'item_title' => (string) ($history['item_title'] ?? ''),
		'path' => (string) ($history['path'] ?? ''),
	];
	$historyParameters = array_filter(
		$historyParameters,
		static fn(string $value): bool => $value !== ''
	);
}

$historyQuery = $historyParameters === []
	? ''
	: '&' . http_build_query($historyParameters, '', '&', PHP_QUERY_RFC3986);
$reportQuery = $eventQuery . $historyQuery;
$token = Session::getFormToken();
$exportUrl = Route::_(
	'index.php?option=com_pungaanalytics&task=report.exportCsv&report='
	. rawurlencode($report)
	. $reportQuery
	. '&days=' . rawurlencode($this->range)
	. '&sort=' . rawurlencode($this->sort)
	. '&direction=' . rawurlencode($this->direction)
	. '&' . $token . '=1'
);
$currentSort = $this->sort;
$currentDirection = $this->direction;
$currentRange = $this->range;
$currentLimit = $this->limit;
$selectedRangeLabel = $rangeOptions[$currentRange] ?? $rangeOptions['7'];
$historyDisplayValue = (string) ($history['value'] ?? '');

if (($history['dimension'] ?? '') === 'source')
{
	$historyDisplayValue = $sourceLabels[$historyDisplayValue] ?? $historyDisplayValue;
}
elseif (($history['dimension'] ?? '') === 'country')
{
	$historyDisplayValue = $countryName($historyDisplayValue);
}
elseif (($history['dimension'] ?? '') === 'network')
{
	$historyAsn = (int) $historyDisplayValue;
	$historyOrganization = (new \Punga\Component\PungaAnalytics\Administrator\Service\AsnDatabaseService())
		->getOrganization($historyAsn);
	$historyDisplayValue = 'AS' . $historyAsn
		. ($historyOrganization !== '' ? ' — ' . $historyOrganization : '');
}

$displayTitle = $kind === 'history'
	? Text::sprintf('COM_PUNGAANALYTICS_HISTORY_TITLE', $historyDisplayValue)
	: Text::_((string) $this->data['title']);
$dashboardViewByReport = [
	'activity' => 'traffic',
	'hours' => 'traffic',
	'weekdays' => 'traffic',
	'sessions' => 'traffic',
	'sessionevents' => 'traffic',
	'sources' => 'traffic',
	'referrers' => 'traffic',
	'referrerdetails' => 'traffic',
	'pages' => 'content',
	'notfound' => 'content',
	'event' => 'content',
	'events' => 'content',
	'countries' => 'audience',
	'networks' => 'audience',
	'languages' => 'audience',
	'devices' => 'audience',
	'browsers' => 'audience',
	'bots' => 'quality',
	'automationcountries' => 'quality',
	'automationnetworks' => 'quality',
	'automationpaths' => 'quality',
	'automationreasons' => 'quality',
	'humanoutliers' => 'quality',
	'sessionevidence' => 'quality',
];
$historyDashboardView = match ((string) ($history['dimension'] ?? ''))
{
	'page', 'notfound', 'event_item', 'event' => 'content',
	'source', 'referrer' => 'traffic',
	'country', 'network', 'language', 'device', 'browser' => 'audience',
	'bot' => 'quality',
	default => 'overview',
};
$dashboardView = $report === 'history'
	? $historyDashboardView
	: ($dashboardViewByReport[$report] ?? 'overview');
$trafficView = match (true)
{
	$report === 'history' && \in_array((string) ($history['dimension'] ?? ''), ['source', 'referrer'], true) => 'acquisition',
	\in_array($report, ['sessions', 'sessionevents'], true) => 'sessions',
	\in_array($report, ['sources', 'referrers', 'referrerdetails'], true) => 'acquisition',
	default => 'activity',
};
$contentView = match (true)
{
	$report === 'history' && (string) ($history['dimension'] ?? '') === 'event_item' => 'engagement',
	$report === 'history' && (string) ($history['dimension'] ?? '') === 'event' => 'events',
	$report === 'event' => 'engagement',
	$report === 'events' => 'events',
	default => 'pages',
};
$audienceView = match ((string) ($history['dimension'] ?? ''))
{
	'country' => 'countries',
	'network' => 'networks',
	'language' => 'languages',
	'device' => 'devices',
	'browser' => 'browsers',
	default => \in_array($report, ['countries', 'networks', 'languages', 'devices', 'browsers'], true)
		? $report
		: '',
};
$qualityView = $report === 'bots' || ($report === 'history' && (string) ($history['dimension'] ?? '') === 'bot')
	? 'bots'
	: 'automated';
$dashboardBackUrl = Route::_(
	'index.php?option=com_pungaanalytics'
	. '&days=' . rawurlencode($this->range)
	. '&dashboardview=' . rawurlencode($dashboardView)
	. ($dashboardView === 'traffic' ? '&trafficview=' . rawurlencode($trafficView) : '')
	. ($dashboardView === 'content' ? '&contentview=' . rawurlencode($contentView) : '')
	. ($dashboardView === 'audience' && $audienceView !== '' ? '&audienceview=' . rawurlencode($audienceView) : '')
	. ($dashboardView === 'quality' ? '&qualityview=' . rawurlencode($qualityView) : '')
);
$historyDimensionByReport = [
	'pages' => 'page',
	'countries' => 'country',
	'referrers' => 'referrer',
	'sources' => 'source',
	'languages' => 'language',
	'devices' => 'device',
	'browsers' => 'browser',
	'bots' => 'bot',
	'events' => 'event',
];
$sortHeading = static function (
	string $field,
	string $label,
	string $defaultDirection,
	string $className = ''
) use ($escape, $report, $reportQuery, $currentSort, $currentDirection, $currentRange, $currentLimit): string
{
	$active = $currentSort === $field;
	$nextDirection = $active
		? ($currentDirection === 'asc' ? 'desc' : 'asc')
		: $defaultDirection;
	$ariaAttribute = $active
		? ' aria-sort="' . ($currentDirection === 'desc' ? 'descending' : 'ascending') . '"'
		: '';
	$indicator = $active
		? '<span class="pa-sort-indicator" aria-hidden="true">'
			. ($currentDirection === 'desc' ? '▼' : '▲')
			. '</span>'
		: '';
	// Wrap the final word and its sort indicator together, not the entire long heading.
	$labelParts = preg_split('/\s+(?=\S+$)/u', trim($label), 2);
	$labelMarkup = count($labelParts) === 2 ? $escape($labelParts[0]) . ' ' : '';
	$labelMarkup .= '<span class="pa-sort-tail">' . $escape($labelParts[count($labelParts) - 1]) . $indicator . '</span>';
	$classAttribute = $className === '' ? '' : ' class="' . $escape($className) . '"';
	$url = Route::_(
		'index.php?option=com_pungaanalytics&view=report&report=' . rawurlencode($report)
		. $reportQuery
		. '&days=' . rawurlencode($currentRange)
		. '&limit=' . $currentLimit
		. '&sort=' . rawurlencode($field)
		. '&direction=' . rawurlencode($nextDirection),
		false
	) . '#pa-report-table';

	return '<th scope="col"' . $classAttribute . $ariaAttribute
		. '><a class="pa-sort-link" href="' . $escape($url)
		. '" title="' . $escape(Text::sprintf('COM_PUNGAANALYTICS_SORT_BY', $label)) . '">'
		. $labelMarkup . '</a></th>';
};
?>
<form action="<?php echo Route::_('index.php'); ?>" method="get" id="adminForm" name="adminForm">
	<input type="hidden" name="option" value="com_pungaanalytics">
	<input type="hidden" name="view" value="report">
	<input type="hidden" name="task" value="">
	<input type="hidden" name="report" value="<?php echo $escape($report); ?>">
	<?php if ($eventType !== '') : ?>
		<input type="hidden" name="event_type" value="<?php echo $escape($eventType); ?>">
	<?php endif; ?>
	<?php foreach ($historyParameters as $name => $value) : ?>
		<input type="hidden" name="<?php echo $escape($name); ?>" value="<?php echo $escape($value); ?>">
	<?php endforeach; ?>
	<input type="hidden" name="days" value="<?php echo $escape($this->range); ?>">
	<input type="hidden" name="limit" value="<?php echo (int) $this->limit; ?>">
	<input type="hidden" name="sort" value="<?php echo $escape($this->sort); ?>">
	<input type="hidden" name="direction" value="<?php echo $escape($this->direction); ?>">
	<input type="hidden" name="limitstart" value="<?php echo (int) $this->start; ?>">

	<div class="pa-dashboard pa-report">
		<header class="pa-hero">
			<div class="pa-hero__copy">
				<h1 class="pa-hero__title"><?php echo $escape($displayTitle); ?></h1>
				<h2 class="pa-section-heading pa-section-heading--hero"><?php echo Text::_('COM_PUNGAANALYTICS_FULL_REPORT'); ?></h2>
				<p><?php echo Text::sprintf('COM_PUNGAANALYTICS_DATE_RANGE', $escape($this->data['displayFrom']), $escape($this->data['displayTo'])); ?></p>
			</div>
		<div class="pa-report__actions">
			<a class="btn btn-secondary" href="<?php echo $dashboardBackUrl; ?>">
				<span class="icon-arrow-left" aria-hidden="true"></span>
				<?php echo Text::_('COM_PUNGAANALYTICS_BACK_TO_DASHBOARD'); ?>
			</a>
			<a class="btn btn-primary" href="<?php echo $exportUrl; ?>">
				<span class="icon-download" aria-hidden="true"></span>
				<?php echo Text::_('COM_PUNGAANALYTICS_EXPORT_CSV'); ?>
			</a>
		</div>
	</header>

	<div class="pa-report-controls">
		<details class="pa-range-picker">
			<summary>
				<span class="icon-calendar" aria-hidden="true"></span>
				<span class="pa-range-picker__label"><?php echo Text::_('COM_PUNGAANALYTICS_RANGE'); ?></span>
				<strong><?php echo $escape($selectedRangeLabel); ?></strong>
				<span class="pa-range-picker__chevron" aria-hidden="true"></span>
			</summary>
			<div class="pa-range-picker__menu">
				<?php foreach ($rangeOptions as $value => $label) : ?>
					<a class="<?php echo $currentRange === $value ? 'is-active' : ''; ?>"
						<?php echo $currentRange === $value ? 'aria-current="page"' : ''; ?>
						href="<?php echo Route::_(
							'index.php?option=com_pungaanalytics&view=report&report=' . rawurlencode($report)
							. $reportQuery
							. '&days=' . rawurlencode((string) $value)
							. '&limit=' . $this->limit
							. '&sort=' . rawurlencode($this->sort)
							. '&direction=' . rawurlencode($this->direction)
						); ?>">
						<span><?php echo $escape($label); ?></span>
						<?php if ($currentRange === $value) : ?>
							<span class="icon-check" aria-hidden="true"></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</div>
		</details>
	</div>

	<section class="pa-panel">
			<header class="pa-panel__header">
				<h3><?php echo $escape($displayTitle); ?><?php if ($kind === 'history' && ($history['dimension'] ?? '') === 'referrer') : echo SentinelIntegration::referrerAction((string) ($history['value'] ?? '')); endif; ?></h3>
				<span class="pa-panel__meta"><?php echo Text::sprintf('COM_PUNGAANALYTICS_REPORT_ROWS', (int) $this->data['total']); ?></span>
			</header>
			<?php if ($kind === 'hour') : ?>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_HOUR_HISTORY_NOTE'); ?></p>
			<?php endif; ?>
			<div class="table-responsive">
			<?php if ($this->data['rows'] === []) : ?>
				<div class="pa-empty"><?php echo Text::_('COM_PUNGAANALYTICS_NO_DATA'); ?></div>
			<?php elseif (\in_array($kind, ['trend', 'hour', 'weekday'], true)) : ?>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php
							$bucketSort = match ($kind)
							{
								'hour' => ['hour', Text::_('COM_PUNGAANALYTICS_HOUR')],
								'weekday' => ['weekday', Text::_('COM_PUNGAANALYTICS_WEEKDAY')],
								default => ['period', Text::_('COM_PUNGAANALYTICS_PERIOD')],
							};
							echo $sortHeading(
								$bucketSort[0],
								$bucketSort[1],
								$kind === 'trend' ? 'desc' : 'asc'
							);
							?>
							<?php echo $sortHeading('visits', Text::_('COM_PUNGAANALYTICS_VISITS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_PAGES'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('automated', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED'), 'desc', 'text-end'); ?>
							<?php foreach ($eventDefinitions as $definition) : ?>
								<?php echo $sortHeading((string) $definition['key'], (string) $definition['title'], 'desc', 'text-end'); ?>
							<?php endforeach; ?>
							<?php echo $sortHeading('bots', Text::_('COM_PUNGAANALYTICS_BOTS'), 'desc', 'text-end'); ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->data['rows'] as $row) :
							$label = match ($kind)
							{
								'hour' => $hourLabel((int) $row->bucket),
								'weekday' => $weekdayLabels[(int) $row->bucket] ?? (string) $row->bucket,
								default => (string) $row->period_label,
							};
						?>
							<tr>
									<td class="text-nowrap"><?php echo $escape($label); ?></td>
									<td class="text-end"><?php echo $number($row->visits); ?></td>
									<td class="text-end"><?php echo $number($row->pageviews); ?></td>
									<td class="text-end"><?php echo $number($row->automated ?? 0); ?></td>
									<?php foreach ($eventDefinitions as $definition) : ?>
										<td class="text-end"><?php echo $number(($row->events ?? [])[(string) $definition['event_type']] ?? 0); ?></td>
									<?php endforeach; ?>
									<td class="text-end"><?php echo $number($row->bots); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

			<?php elseif ($kind === 'sessions') : ?>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading('period', Text::_('COM_PUNGAANALYTICS_PERIOD'), 'desc'); ?>
							<?php echo $sortHeading('sessions', Text::_('COM_PUNGAANALYTICS_SESSIONS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_PAGES'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('custom_events', Text::_('COM_PUNGAANALYTICS_TABLE_EVENTS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('duration', Text::_('COM_PUNGAANALYTICS_TABLE_DURATION'), 'desc', 'text-end'); ?>
							<th scope="col" class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_PAGES_PER_SESSION'); ?></th>
							<th scope="col" class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_EVENTS_PER_SESSION'); ?></th>
							<th scope="col" class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_AVG_DURATION'); ?></th>
							<?php echo $sortHeading('single_page', Text::_('COM_PUNGAANALYTICS_TABLE_SINGLE_PAGE_SESSIONS'), 'desc', 'text-end'); ?>
							<th scope="col" class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_SINGLE_PAGE_RATE'); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($this->data['rows'] as $row) : ?>
						<tr>
							<td class="text-nowrap"><?php echo $escape($row->period_label); ?></td>
							<td class="text-end"><?php echo $number($row->sessions); ?></td>
							<td class="text-end"><?php echo $number($row->pageviews); ?></td>
							<td class="text-end"><?php echo $number($row->custom_events); ?></td>
							<td class="text-end"><?php echo $escape($duration($row->duration_seconds)); ?></td>
							<td class="text-end"><?php echo $decimal($row->pageviews_per_session); ?></td>
							<td class="text-end"><?php echo $decimal($row->custom_events_per_session); ?></td>
							<td class="text-end"><?php echo $escape($duration($row->average_duration_seconds)); ?></td>
							<td class="text-end"><?php echo $number($row->single_page_sessions); ?></td>
							<td class="text-end"><?php echo number_format((float) $row->single_page_rate, 1); ?>%</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ($kind === 'sessionevents') : ?>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_SESSION_EVENTS_NOTE'); ?></p>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading('title', Text::_('COM_PUNGAANALYTICS_EVENT'), 'asc'); ?>
							<?php echo $sortHeading('events', Text::_('COM_PUNGAANALYTICS_EVENTS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('sessions', Text::_('COM_PUNGAANALYTICS_TABLE_SESSIONS_WITH_EVENT'), 'desc', 'text-end'); ?>
							<th scope="col" class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_SESSION_SHARE'); ?></th>
							<?php echo $sortHeading('multiple', Text::_('COM_PUNGAANALYTICS_TABLE_MULTI_EVENT_SESSIONS'), 'desc', 'text-end'); ?>
							<th scope="col" class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_EVENTS_PER_SESSION'); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($this->data['rows'] as $row) : ?>
						<tr>
							<td>
								<svg class="pa-legend-dot" width="11" height="11" viewBox="0 0 11 11" aria-hidden="true" focusable="false">
									<circle cx="5.5" cy="5.5" r="5" fill="<?php echo $escape($row->color); ?>"></circle>
								</svg>
								<?php echo $escape($row->title); ?>
							</td>
							<td class="text-end"><?php echo $number($row->event_count); ?></td>
							<td class="text-end"><?php echo $number($row->session_count); ?></td>
							<td class="text-end"><?php echo number_format((float) $row->session_share, 1); ?>%</td>
							<td class="text-end"><?php echo $number($row->multi_event_sessions); ?></td>
							<td class="text-end"><?php echo $decimal($row->events_per_matching_session); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ($kind === 'history') :
				$historyMetric = Text::_((string) ($history['metric'] ?? 'COM_PUNGAANALYTICS_CSV_COUNT'));
				$historyChartRows = $this->data['rows'];
				usort(
					$historyChartRows,
					static fn(object $left, object $right): int =>
						strcmp((string) $left->period_start, (string) $right->period_start)
				);
				$historyLabels = [];
				$historyTickLabels = [];
				$historyRowCount = \count($historyChartRows);
				$historyTickCount = min(8, $historyRowCount);
				$historyTickIndexes = [];

				if ($historyTickCount === 1)
				{
					$historyTickIndexes[0] = true;
				}
				elseif ($historyTickCount > 1)
				{
					for ($tick = 0; $tick < $historyTickCount; $tick++)
					{
						$historyTickIndexes[(int) round(($tick * ($historyRowCount - 1)) / ($historyTickCount - 1))] = true;
					}
				}

				foreach ($historyChartRows as $index => $row)
				{
					$historyLabels[$index] = (string) $row->period_label;
					$historyTickLabels[$index] = isset($historyTickIndexes[$index])
						? (string) $row->period_label
						: '';
				}
			?>
				<?php echo LayoutHelper::render(
					'visitsbarchart',
					[
						'rows' => $historyChartRows,
						'labels' => $historyLabels,
						'tickLabels' => $historyTickLabels,
						'ariaLabel' => Text::sprintf(
							'COM_PUNGAANALYTICS_HISTORY_CHART_LABEL',
							(string) ($history['value'] ?? '')
						),
						'valueProperty' => 'count',
						'seriesLabel' => $historyMetric,
						'seriesColor' => '#2a69b8',
					],
					JPATH_COMPONENT_ADMINISTRATOR . '/layouts'
				); ?>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading('period', Text::_('COM_PUNGAANALYTICS_PERIOD'), 'asc'); ?>
							<?php echo $sortHeading('count', $historyMetric, 'desc', 'text-end'); ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->data['rows'] as $row) : ?>
							<tr>
								<td class="text-nowrap"><?php echo $escape($row->period_label); ?></td>
								<td class="text-end pa-count"><?php echo $number($row->count); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ($kind === 'network') : ?>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_NETWORKS_NOTE') . ' ' . Text::_('COM_PUNGAANALYTICS_NET_COVERAGE_NOTE'); ?></p>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading('asn', Text::_('COM_PUNGAANALYTICS_ASN'), 'asc'); ?>
							<?php echo $sortHeading('organization', Text::_('COM_PUNGAANALYTICS_TABLE_NETWORK'), 'asc'); ?>
							<?php echo $sortHeading('human_visits', Text::_('COM_PUNGAANALYTICS_TABLE_VISITORS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('human_pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_PAGEVIEWS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('automated_visits', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED_VISITORS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('automated_pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('bot_pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_BOT_VIEWS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('human_404', Text::_('COM_PUNGAANALYTICS_NET_HUMAN_404'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('automated_404', Text::_('COM_PUNGAANALYTICS_NET_AUTOMATED_404'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('bot_404', Text::_('COM_PUNGAANALYTICS_NET_BOT_404'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('errors', Text::_('COM_PUNGAANALYTICS_NET_ERRORS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('rate', Text::_('COM_PUNGAANALYTICS_NET_RATE'), 'desc', 'text-end'); ?>
							<th class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_NET_COVERED'); ?></th>
							<?php echo $sortHeading('total_pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_TOTAL_VIEWS'), 'desc', 'text-end'); ?>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($this->data['rows'] as $row) : ?>
						<tr>
							<td class="text-nowrap">
								AS<?php echo (int) $row->asn_number; ?>
								<a class="pa-history-link"
									href="<?php echo Route::_(
										'index.php?option=com_pungaanalytics&view=report&report=history'
										. '&dimension=network&value=' . rawurlencode((string) $row->asn_number)
										. '&days=' . rawurlencode($currentRange)
									); ?>"
									title="<?php echo $escape(Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY')); ?>">
									<span class="icon-chart" aria-hidden="true"></span>
									<span class="visually-hidden"><?php echo Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY'); ?></span>
								</a>
							</td>
							<td class="text-break"><?php echo $row->organization !== '' ? $escape($row->organization) : Text::_('COM_PUNGAANALYTICS_UNKNOWN'); ?></td>
							<td class="text-end"><?php echo $number($row->human_visits); ?></td>
							<td class="text-end"><?php echo $number($row->human_pageviews); ?></td>
							<td class="text-end"><?php echo $number($row->automated_visits ?? 0); ?></td>
							<td class="text-end"><?php echo $number($row->automated_pageviews ?? 0); ?></td>
							<td class="text-end"><?php echo $number($row->bot_pageviews); ?></td>
							<td class="text-end"><?php echo (int) $row->covered > 0 ? $number($row->human_404) : '—'; ?></td>
							<td class="text-end"><?php echo (int) $row->covered > 0 ? $number($row->automated_404) : '—'; ?></td>
							<td class="text-end"><?php echo (int) $row->covered > 0 ? $number($row->bot_404) : '—'; ?></td>
							<td class="text-end"><?php echo (int) $row->covered > 0 ? $number($row->errors) : '—'; ?></td>
							<td class="text-end"><?php echo (int) $row->covered > 0 ? number_format((float) $row->rate, 2) . '%' : '—'; ?></td>
							<td class="text-end"><?php echo $number($row->covered); ?></td>
							<td class="text-end pa-count"><?php echo $number($row->total_pageviews); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="small text-muted mt-3 mb-0"><?php echo Text::_('COM_PUNGAANALYTICS_DBIP_ASN_ATTRIBUTION'); ?></p>
			<?php elseif ($kind === 'referrerdetail') : ?>
				<table class="table pa-table mb-0">
					<thead><tr><?php echo $sortHeading('label', Text::_('COM_PUNGAANALYTICS_REFERRER_PAGE'), 'asc'); ?><?php echo $sortHeading('count', Text::_('COM_PUNGAANALYTICS_CSV_COUNT'), 'desc', 'text-end'); ?></tr></thead>
					<tbody><?php foreach ($this->data['rows'] as $row) : ?><tr><td class="text-break"><a href="<?php echo $escape('https://' . ltrim((string) $row->label, '/')); ?>" target="_blank" rel="noopener noreferrer"><?php echo $escape($row->label); ?></a><?php echo SentinelIntegration::referrerAction((string) $row->label, true); ?></td><td class="text-end pa-count"><?php echo $number($row->count); ?></td></tr><?php endforeach; ?></tbody>
				</table>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_REFERRER_PAGES_NOTE'); ?></p>
			<?php elseif ($kind === 'sessionevidence') : ?>
				<?php $evidenceRows = $this->data['rows']; $evidenceHeading = $sortHeading; require __DIR__ . '/../dashboard/sessionevidence.php'; ?>
			<?php elseif ($kind === 'humanoutliers') : ?>
				<table class="table pa-table mb-0">
					<thead><tr><?php echo $sortHeading('date', Text::_('COM_PUNGAANALYTICS_DATE'), 'desc'); ?><?php echo $sortHeading('pageviews', Text::_('COM_PUNGAANALYTICS_PAGEVIEWS'), 'desc', 'text-end'); ?><?php echo $sortHeading('paths', Text::_('COM_PUNGAANALYTICS_UNIQUE_PATHS'), 'desc', 'text-end'); ?><?php echo $sortHeading('engagement', Text::_('COM_PUNGAANALYTICS_ENGAGEMENT_EVENTS'), 'desc', 'text-end'); ?><?php echo $sortHeading('asn', Text::_('COM_PUNGAANALYTICS_ASN'), 'asc'); ?><th><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_NETWORK'); ?></th><?php echo $sortHeading('score', Text::_('COM_PUNGAANALYTICS_AUTOMATION_SCORE'), 'desc', 'text-end'); ?><th><?php echo Text::_('COM_PUNGAANALYTICS_AUTOMATION_SIGNALS'); ?></th><?php echo $sortHeading('duration', Text::_('COM_PUNGAANALYTICS_DURATION'), 'desc', 'text-end'); ?></tr></thead>
					<tbody><?php foreach ($this->data['rows'] as $row) : ?><tr><td><?php echo $escape($row->visit_date); ?></td><td class="text-end"><?php echo $number($row->pageviews); ?></td><td class="text-end"><?php echo $number($row->unique_paths); ?></td><td class="text-end"><?php echo $number($row->engagement_events); ?></td><td><?php echo (int) $row->asn_number > 0 ? 'AS' . (int) $row->asn_number : '—'; ?></td><td class="text-break"><?php echo $row->organization !== '' ? $escape($row->organization) : '—'; ?></td><td class="text-end"><?php echo (int) $row->automation_score; ?></td><td class="text-break"><?php echo $escape($automationSignalLabel((string) $row->automation_reason)); ?></td><td class="text-end"><?php echo $escape($duration($row->duration_seconds)); ?></td></tr><?php endforeach; ?></tbody>
				</table>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_HUMAN_OUTLIERS_NOTE'); ?></p>
			<?php elseif ($kind === 'automationnetwork') : ?>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_NETWORK_CAUTION'); ?></p>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead><tr>
						<?php echo $sortHeading('asn', Text::_('COM_PUNGAANALYTICS_ASN'), 'asc'); ?>
						<?php echo $sortHeading('organization', Text::_('COM_PUNGAANALYTICS_TABLE_NETWORK'), 'asc'); ?>
						<?php echo $sortHeading('automated_visits', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED_VISITORS'), 'desc', 'text-end'); ?>
						<?php echo $sortHeading('automated_pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED'), 'desc', 'text-end'); ?>
					</tr></thead>
					<tbody>
					<?php foreach ($this->data['rows'] as $row) : ?>
						<tr>
							<td class="text-nowrap">AS<?php echo (int) $row->asn_number; ?></td>
							<td class="text-break"><?php echo $row->organization !== '' ? $escape($row->organization) : Text::_('COM_PUNGAANALYTICS_UNKNOWN'); ?><div class="small text-muted"><?php echo Text::sprintf('COM_PUNGAANALYTICS_NETWORK_EVIDENCE', $number($row->human_pageviews), $number($row->positive_pageviews)); ?></div><?php echo SentinelIntegration::action('asn', (string) $row->asn_number); ?></td>
							<td class="text-end"><?php echo $number($row->automated_visits); ?></td>
							<td class="text-end pa-count"><?php echo $number($row->automated_pageviews); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ($kind === 'automation') : ?>
				<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_AUTOMATION_NOTE'); ?></p>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead><tr>
						<?php echo $sortHeading('label', Text::_('COM_PUNGAANALYTICS_CSV_LABEL'), 'asc'); ?>
						<?php echo $sortHeading('visitors', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED_VISITORS'), 'desc', 'text-end'); ?>
						<?php echo $sortHeading('pageviews', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED'), 'desc', 'text-end'); ?>
					</tr></thead>
					<tbody>
					<?php foreach ($this->data['rows'] as $row) : ?>
						<tr>
							<td class="text-break">
							<?php if ($report === 'automationcountries') : ?>
								<?php echo $escape($countryName((string) $row->label)); ?>
							<?php elseif ($report === 'automationreasons') : ?>
								<?php echo $escape($automationSignalLabel((string) $row->label)); ?>
							<?php else : ?>
								<?php echo $escape($row->label); ?>
							<?php endif; ?>
							</td>
							<td class="text-end"><?php echo $number($row->visitors); ?></td>
							<td class="text-end pa-count"><?php echo $number($row->pageviews); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ($kind === 'notfound') : ?>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading('path', Text::_('COM_PUNGAANALYTICS_CSV_PATH'), 'asc'); ?>
							<?php echo $sortHeading('human', Text::_('COM_PUNGAANALYTICS_TABLE_HUMAN_REQUESTS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('automated', Text::_('COM_PUNGAANALYTICS_TABLE_AUTOMATED_REQUESTS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('bots', Text::_('COM_PUNGAANALYTICS_TABLE_BOT_REQUESTS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('total', Text::_('COM_PUNGAANALYTICS_TABLE_TOTAL_REQUESTS'), 'desc', 'text-end'); ?>
							<?php echo $sortHeading('referrer', Text::_('COM_PUNGAANALYTICS_TOP_REFERRER'), 'asc'); ?>
							<?php echo $sortHeading('first_seen', Text::_('COM_PUNGAANALYTICS_FIRST_SEEN'), 'desc'); ?>
							<?php echo $sortHeading('last_seen', Text::_('COM_PUNGAANALYTICS_LAST_SEEN'), 'desc'); ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->data['rows'] as $row) : ?>
							<tr>
								<td class="text-break">
									<a href="<?php echo $escape($siteRoot . (string) $row->path); ?>" target="_blank" rel="noopener noreferrer"><?php echo $escape($row->path); ?></a>
									<a class="pa-history-link"
										href="<?php echo Route::_(
											'index.php?option=com_pungaanalytics&view=report&report=history'
											. '&dimension=notfound&value=' . rawurlencode((string) $row->path)
											. '&days=' . rawurlencode($currentRange)
										); ?>"
										title="<?php echo $escape(Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY')); ?>">
										<span class="icon-chart" aria-hidden="true"></span>
										<span class="visually-hidden"><?php echo Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY'); ?></span>
									</a>
								</td>
								<td class="text-end"><?php echo $number($row->human); ?></td>
								<td class="text-end"><?php echo $number($row->automated ?? 0); ?></td>
								<td class="text-end"><?php echo $number($row->bots); ?></td>
								<td class="text-end pa-count"><?php echo $number($row->total); ?></td>
								<td class="text-break"><?php echo $row->top_referrer !== '' ? $escape($row->top_referrer) : '—'; ?></td>
								<td class="text-nowrap"><?php echo $row->first_seen !== '' ? $escape($formatUtcTimestamp($row->first_seen)) : '—'; ?></td>
								<td class="text-nowrap"><?php echo $row->last_seen !== '' ? $escape($formatUtcTimestamp($row->last_seen)) : '—'; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ($kind === 'items') : ?>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading('title', Text::_('COM_PUNGAANALYTICS_CSV_TITLE'), 'asc'); ?>
							<?php echo $sortHeading('item_id', Text::_('COM_PUNGAANALYTICS_CSV_ITEM_ID'), 'asc'); ?>
							<?php echo $sortHeading('item_type', Text::_('COM_PUNGAANALYTICS_CSV_ITEM_TYPE'), 'asc'); ?>
							<?php echo $sortHeading('path', Text::_('COM_PUNGAANALYTICS_CSV_PATH'), 'asc'); ?>
							<?php echo $sortHeading('count', Text::_('COM_PUNGAANALYTICS_CSV_COUNT'), 'desc', 'text-end'); ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->data['rows'] as $row) : ?>
							<tr>
								<td class="text-break">
									<?php echo $escape($row->item_title !== '' ? $row->item_title : Text::_('COM_PUNGAANALYTICS_UNKNOWN_ITEM')); ?>
									<a class="pa-history-link"
										href="<?php echo Route::_(
											'index.php?' . http_build_query(
												[
													'option' => 'com_pungaanalytics',
													'view' => 'report',
													'report' => 'history',
													'dimension' => 'event_item',
													'value' => $row->item_title !== '' ? (string) $row->item_title : (string) $row->item_id,
													'history_event_type' => $eventType,
													'item_type' => (string) $row->item_type,
													'item_id' => (string) $row->item_id,
													'item_title' => (string) $row->item_title,
													'path' => (string) $row->path,
													'days' => $currentRange,
												],
												'',
												'&',
												PHP_QUERY_RFC3986
											)
										); ?>"
										title="<?php echo $escape(Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY')); ?>">
										<span class="icon-chart" aria-hidden="true"></span>
										<span class="visually-hidden"><?php echo Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY'); ?></span>
									</a>
								</td>
								<td class="text-break"><?php echo $escape($row->item_id); ?></td>
								<td class="text-break"><?php echo $escape($row->item_type); ?></td>
								<td class="text-break"><?php echo $escape($row->path); ?></td>
								<td class="text-end pa-count"><?php echo $number($row->count); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<table class="table pa-table mb-0" id="pa-report-table">
					<thead>
						<tr>
							<?php echo $sortHeading(
								'label',
								match ($kind)
								{
									'country' => Text::_('COM_PUNGAANALYTICS_COUNTRIES'),
									'source' => Text::_('COM_PUNGAANALYTICS_TRAFFIC_SOURCES'),
									default => Text::_('COM_PUNGAANALYTICS_CSV_LABEL'),
								},
								'asc'
							); ?>
							<?php echo $sortHeading('count', Text::_('COM_PUNGAANALYTICS_CSV_COUNT'), 'desc', 'text-end'); ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->data['rows'] as $row) : ?>
							<tr>
								<td class="text-break">
									<?php if ($kind === 'country') : ?>
										<?php echo $escape($countryName((string) $row->label)); ?>
										<?php $flag = $countryFlag((string) $row->label); ?>
										<?php if ($flag !== '') : ?><span class="pa-country-flag" aria-hidden="true"><?php echo $escape($flag); ?></span><?php endif; ?>
										<span class="pa-code"><?php echo $escape(strtoupper((string) $row->label)); ?></span>
									<?php elseif ($report === 'pages') : ?>
										<a href="<?php echo $escape($siteRoot . (string) $row->label); ?>" target="_blank" rel="noopener noreferrer"><?php echo $escape($row->label); ?></a>
									<?php elseif ($kind === 'source') : ?>
										<?php echo $escape($sourceLabels[(string) $row->label] ?? (string) $row->label); ?>
									<?php else : ?>
										<?php echo $escape($row->label); ?>
									<?php endif; ?>
									<?php if ($report === 'bots') : echo SentinelIntegration::action('bot', (string) $row->label); elseif ($report === 'referrers') : echo SentinelIntegration::referrerAction((string) $row->label); endif; ?>
									<?php if (isset($historyDimensionByReport[$report])) : ?>
										<a class="pa-history-link"
											href="<?php echo Route::_(
												'index.php?option=com_pungaanalytics&view=report&report=history'
												. '&dimension=' . rawurlencode($historyDimensionByReport[$report])
												. '&value=' . rawurlencode((string) $row->label)
												. '&days=' . rawurlencode($currentRange)
											); ?>"
											title="<?php echo $escape(Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY')); ?>">
											<span class="icon-chart" aria-hidden="true"></span>
											<span class="visually-hidden"><?php echo Text::_('COM_PUNGAANALYTICS_VIEW_HISTORY'); ?></span>
										</a>
									<?php endif; ?>
								</td>
								<td class="text-end pa-count"><?php echo $number($row->count); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php if ($kind !== 'history' && (int) $this->data['total'] > $this->limit) : ?>
			<footer class="pa-report__pagination">
				<?php echo $this->pagination->getPagesLinks(); ?>
			</footer>
		<?php endif; ?>
	</section>
	</div>
</form>
