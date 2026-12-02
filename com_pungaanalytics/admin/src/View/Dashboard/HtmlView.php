<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\View\Dashboard;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Punga\Component\PungaAnalytics\Administrator\Service\ChartAssets;
use Punga\Component\PungaAnalytics\Administrator\Service\AsnDatabaseService;
use Punga\Component\PungaAnalytics\Administrator\Service\CountryDatabaseService;
use Punga\Component\PungaAnalytics\Administrator\Service\CustomEventDefinitionService;

\defined('_JEXEC') or die;

/**
 * Statistics dashboard view.
 */
final class HtmlView extends BaseHtmlView
{
	/** @var array<string,string> Resolved report navigation. */
	public array $navigation = [];

	/** @var array<string, mixed> */
	public array $data = [];

	/** @var array<string, mixed> */
	public array $countryStatus = [];

	/** @var array<string, mixed> */
	public array $asnStatus = [];

	/** @var string */
	public string $version = 'unknown';

	/** @var string */
	public string $range = '7';

	/** @var int */
	public int $retentionDays = 180;

	/** @var int */
	public int $activityTableRows = 8;

	/** @var string */
	public string $sortTable = '';

	/** @var string */
	public string $sort = '';

	/** @var string */
	public string $direction = '';

	/**
	 * Displays the administrator dashboard.
	 *
	 * @param string|null $tpl Layout name.
	 *
	 * @return void
	 */
	public function display($tpl = null): void
	{
		$app = Factory::getApplication();
		$allowedRanges = ['today', 'yesterday', 'last24', '7', '30', '90', '365', 'all', '0'];
		$requestedRange = strtolower($app->input->getCmd('days', ''));

		if ($requestedRange === '')
		{
			$requestedRange = strtolower((string) $app->getUserState('com_pungaanalytics.dashboard.days', '7'));
		}

		$this->range = \in_array($requestedRange, $allowedRanges, true) ? $requestedRange : '7';
		$this->range = $this->range === '0' ? 'all' : $this->range;
		$app->setUserState('com_pungaanalytics.dashboard.days', $this->range);
		$params = ComponentHelper::getParams('com_pungaanalytics');
		$this->retentionDays = (int) $params->get('retention_days', 180);
		$this->activityTableRows = min(100, max(0, (int) $params->get('dashboard_activity_rows', 8)));
		$allowedSortTables = [
			'activity',
			'hours',
			'weekdays',
			'pages',
			'notfound',
			'countries',
			'networks',
			'referrers',
			'referrerdetails',
			'sources',
			'languages',
			'devices',
			'browsers',
			'bots',
			'events',
			'automationcountries',
			'automationnetworks',
			'automationpaths',
			'automationreasons',
		];

		$definitions = (new CustomEventDefinitionService())->getDefinitions($params);
		$rankingDefinitions = array_filter($definitions, static fn(array $definition): bool => (bool) $definition['show_ranking']);
		$rankingTableKeys = array_column($rankingDefinitions, 'table_key');
		$allowedSortTables = array_merge($allowedSortTables, $rankingTableKeys);
		$requestedView = strtolower($app->input->getCmd('dashboardview', 'overview'));
		$sortStateKey = 'com_pungaanalytics.dashboard.sort.' . $requestedView;
		$hasSortRequest = $app->input->getCmd('sort_table', '') !== '';
		$hasChildRequest = in_array($requestedView, ['traffic', 'content', 'audience', 'quality'], true)
			&& $app->input->getCmd($requestedView . 'view', '') !== '';
		$storedSort = [];
		if (!$hasSortRequest && !$hasChildRequest && in_array($requestedView, ['overview', 'traffic', 'content', 'audience', 'quality'], true))
		{
			$storedSort = (array) $app->getUserState($sortStateKey, []);
			$storedChild = (string) $app->getUserState('com_pungaanalytics.dashboard.' . $requestedView . 'view', '');
			if (($storedSort['child'] ?? '') !== $storedChild)
			{
				$storedSort = [];
			}
		}
		if ($hasChildRequest && !$hasSortRequest)
		{
			$app->setUserState($sortStateKey, []);
		}
		$requestedSortTable = strtolower($app->input->getCmd('sort_table', (string) ($storedSort['table'] ?? '')));
		$this->sortTable = \in_array($requestedSortTable, $allowedSortTables, true)
			? $requestedSortTable
			: '';
		$this->sort = strtolower($app->input->getCmd('sort', (string) ($storedSort['field'] ?? '')));
		$requestedDirection = strtolower($app->input->getCmd('direction', (string) ($storedSort['direction'] ?? '')));
		$this->direction = \in_array($requestedDirection, ['asc', 'desc'], true)
			? $requestedDirection
			: '';

		/** @var \Punga\Component\PungaAnalytics\Administrator\Model\DashboardModel $model */
		$model = $this->getModel();
		$sortTableViews = [
			'activity' => 'traffic',
			'hours' => 'traffic',
			'weekdays' => 'traffic',
			'sources' => 'traffic',
			'referrers' => 'traffic',
			'referrerdetails' => 'traffic',
			'pages' => 'content',
			'notfound' => 'content',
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
		];

		foreach ($rankingTableKeys as $rankingTableKey)
		{
			$sortTableViews[(string) $rankingTableKey] = 'content';
		}

		$requestedDashboardView = strtolower(Factory::getApplication()->input->getCmd('dashboardview', ''));
		$activeDashboardView = in_array($requestedDashboardView, ['overview', 'traffic', 'content', 'audience', 'quality', 'system', 'logins'], true)
			? $requestedDashboardView
			: ($sortTableViews[$this->sortTable] ?? 'overview');

		$app = Factory::getApplication();
		$requestedTrafficView = strtolower($app->input->getCmd('trafficview', ''));
		if ($requestedTrafficView === '')
		{
			$requestedTrafficView = strtolower((string) $app->getUserState('com_pungaanalytics.dashboard.trafficview', 'activity'));
		}
		$activeTrafficView = match (true)
		{
			\in_array($this->sortTable, ['activity', 'hours', 'weekdays'], true) => 'activity',
			\in_array($this->sortTable, ['sources', 'referrers', 'referrerdetails'], true) => 'acquisition',
			\in_array($requestedTrafficView, ['activity', 'sessions', 'acquisition'], true) => $requestedTrafficView,
			default => 'activity',
		};
		$requestedContentView = strtolower($app->input->getCmd('contentview', ''));
		if ($requestedContentView === '')
		{
			$requestedContentView = strtolower((string) $app->getUserState('com_pungaanalytics.dashboard.contentview', 'pages'));
		}
		$activeContentView = match (true)
		{
			\in_array($this->sortTable, ['pages', 'notfound'], true) => 'pages',
			\in_array($this->sortTable, $rankingTableKeys, true) => 'engagement',
			$this->sortTable === 'events' => 'events',
			$requestedContentView === 'engagement' && $rankingDefinitions === [] => 'pages',
			\in_array($requestedContentView, ['pages', 'engagement', 'events'], true) => $requestedContentView,
			default => 'pages',
		};
		$audienceViews = ['countries', 'networks', 'languages', 'devices', 'browsers'];
		$requestedAudienceView = strtolower($app->input->getCmd('audienceview', ''));
		if ($requestedAudienceView === '')
		{
			$requestedAudienceView = strtolower((string) $app->getUserState('com_pungaanalytics.dashboard.audienceview', 'countries'));
		}
		$activeAudienceView = \in_array($this->sortTable, $audienceViews, true)
			? $this->sortTable
			: (\in_array($requestedAudienceView, $audienceViews, true) ? $requestedAudienceView : 'countries');
		$requestedQualityView = strtolower($app->input->getCmd('qualityview', ''));
		if ($requestedQualityView === '')
		{
			$requestedQualityView = strtolower((string) $app->getUserState('com_pungaanalytics.dashboard.qualityview', 'automated'));
		}
		$activeQualityView = $this->sortTable === 'bots'
			? 'bots'
			: (str_starts_with($this->sortTable, 'automation') || $this->sortTable === 'humanoutliers'
				? 'automated'
				: (\in_array($requestedQualityView, ['automated', 'bots'], true) ? $requestedQualityView : 'automated'));

		$app->setUserState('com_pungaanalytics.dashboard.trafficview', $activeTrafficView);
		$app->setUserState('com_pungaanalytics.dashboard.contentview', $activeContentView);
		$app->setUserState('com_pungaanalytics.dashboard.audienceview', $activeAudienceView);
		$app->setUserState('com_pungaanalytics.dashboard.qualityview', $activeQualityView);
		$this->navigation = compact('activeDashboardView', 'activeTrafficView', 'activeContentView', 'activeAudienceView', 'activeQualityView');
		$child = $this->navigation['active' . ucfirst($activeDashboardView) . 'View'] ?? '';
		// Store sorting outside the URL so Atum recognises the active submenu after a sort.
		if ($hasSortRequest && $this->sortTable !== '')
		{
			$app->setUserState('com_pungaanalytics.dashboard.sort.' . $activeDashboardView, [
				'table' => $this->sortTable, 'field' => $this->sort, 'direction' => $this->direction, 'child' => $child,
			]);
			$app->redirect(Route::_('index.php?option=com_pungaanalytics&dashboardview=' . $activeDashboardView, false)
				. '#pa-table-' . rawurlencode($this->sortTable));
			return;
		}
		// After storing the selected child and date range, use Joomla's exact sidebar URL.
		if (in_array($activeDashboardView, ['traffic', 'content', 'audience', 'quality'], true)
			&& $app->input->getCmd($activeDashboardView . 'view', '') !== ''
			&& $this->sortTable === '')
		{
			$app->redirect(Route::_('index.php?option=com_pungaanalytics&dashboardview=' . $activeDashboardView, false));
			return;
		}

		$this->data = $model->getDashboardData($this->range, $this->activityTableRows, $activeDashboardView, $child,
			$this->sortTable === 'networks' ? ['sort' => $this->sort, 'direction' => $this->direction] : []);
		$this->countryStatus = (new CountryDatabaseService())->getStatus();
		$this->asnStatus = (new AsnDatabaseService())->getStatus();
		$this->version = $model->getInstalledVersion();

		$document = $app->getDocument();
		$webAssetManager = $document->getWebAssetManager();
		$webAssetManager->registerAndUseStyle(
			'com_pungaanalytics.admin.0.15.4',
			'com_pungaanalytics/admin-0.15.4.css',
			['version' => '0.15.4']
		);
		$webAssetManager->registerAndUseScript(
			'com_pungaanalytics.dashboard.0.13.0',
			'com_pungaanalytics/admin-0.13.0.js',
			['version' => '0.13.0'],
			['defer' => true]
		);

		ChartAssets::register($webAssetManager);

		$this->addToolbar();
		parent::display($tpl);
	}

	/**
	 * Configures the administrator toolbar.
	 *
	 * @return void
	 */
	private function addToolbar(): void
	{
		ToolbarHelper::title(Text::_('COM_PUNGAANALYTICS'), 'chart');

		if (Factory::getApplication()->getIdentity()->authorise('core.admin', 'com_pungaanalytics'))
		{
			ToolbarHelper::preferences('com_pungaanalytics');
		}
	}
}
