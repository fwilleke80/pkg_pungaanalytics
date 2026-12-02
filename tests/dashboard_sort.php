<?php
/** Regression test for canonical administrator navigation and persisted sort state. */
declare(strict_types=1);
namespace Joomla\CMS\Component
{
    class ComponentHelper
    {
        public static function getParams(string $name): object
        {
            return new class { public function get(string $key, mixed $default): mixed { return $default; } };
        }
    }
}
namespace Joomla\CMS
{
    class Factory
    {
        public static object $app;
        public static function getApplication(): object { return self::$app; }
    }
}
namespace Joomla\CMS\Language
{
    class Text { public static function _(string $key): string { return $key; } }
}
namespace Joomla\CMS\Router
{
    class Route { public static function _(string $url, bool $xhtml = true): string { return $url; } }
}
namespace Joomla\CMS\Toolbar
{
    class ToolbarHelper
    {
        public static function title(string $title, string $icon): void {}
        public static function preferences(string $component): void {}
    }
}
namespace Joomla\CMS\WebAsset
{
    class WebAssetManager
    {
        public function assetExists(string $type, string $name): bool { return $type === 'script' && $name === 'bootstrap.popover'; }
        public function registerAndUseStyle(mixed ...$args): void {}
        public function registerAndUseScript(mixed ...$args): void {}
    }
}
namespace Joomla\CMS\MVC\View
{
    class HtmlView
    {
        public function getModel(): object
        {
            return new class {
                public function getDashboardData(mixed ...$args): array { return ['args' => $args]; }
                public function getInstalledVersion(): string { return '0.15.4'; }
            };
        }
        public function display($tpl = null): void {}
    }
}
namespace Punga\Component\PungaAnalytics\Administrator\Service
{
    class CustomEventDefinitionService
    {
        public function getDefinitions(object $params): array { return [['show_ranking' => true, 'table_key' => 'rank_media']]; }
    }
    class AsnDatabaseService { public function getStatus(): array { return []; } }
    class CountryDatabaseService { public function getStatus(): array { return []; } }
}
namespace
{
    use Joomla\CMS\Factory;
    use Punga\Component\PungaAnalytics\Administrator\View\Dashboard\HtmlView;
    define('_JEXEC', 1);
    require __DIR__ . '/../com_pungaanalytics/admin/src/Service/ChartAssets.php';
    require __DIR__ . '/../com_pungaanalytics/admin/src/View/Dashboard/HtmlView.php';

    /** @param bool $ok Assertion. @param string $name Test case. */
    function check(bool $ok, string $name): void
    {
        if (!$ok) { throw new RuntimeException('FAIL: ' . $name); }
        echo 'PASS: ' . $name . PHP_EOL;
    }
    class Input
    {
        public array $data = [];
        public function getCmd(string $key, string $default): string { return $this->data[$key] ?? $default; }
    }
    class App
    {
        public Input $input;
        public array $state = [];
        public string $redirect = '';
        public function __construct() { $this->input = new Input(); }
        public function getUserState(string $key, mixed $default): mixed { return $this->state[$key] ?? $default; }
        public function setUserState(string $key, mixed $value): void { $this->state[$key] = $value; }
        public function redirect(string $url): void { $this->redirect = $url; }
        public function getDocument(): object
        {
            return new class {
                public function getWebAssetManager(): object
                {
                    return new \Joomla\CMS\WebAsset\WebAssetManager();
                }
            };
        }
        public function getIdentity(): object
        {
            return new class { public function authorise(string $action, string $asset): bool { return false; } };
        }
    }
    $app = Factory::$app = new App();
    /** @return HtmlView Render a view with fresh input and shared administrator state. */
    function render(array $params): HtmlView
    {
        Factory::$app->input->data = $params;
        Factory::$app->redirect = '';
        $view = new HtmlView();
        $view->display();
        return $view;
    }
    $v = render(['dashboardview' => 'traffic', 'trafficview' => 'acquisition', 'sort_table' => 'referrers', 'sort' => 'count', 'direction' => 'asc', 'days' => '30']);
    check($app->redirect === 'index.php?option=com_pungaanalytics&dashboardview=traffic#pa-table-referrers' && $v->data === [], 'Sorting canonicalizes URL before running statistics queries');
    $v = render(['dashboardview' => 'traffic']);
    check($app->redirect === '' && $v->sortTable === 'referrers' && $v->sort === 'count' && $v->direction === 'asc' && $v->range === '30' && $v->navigation['activeTrafficView'] === 'acquisition', 'Canonical URL restores sorting, range and tab');
    $v = render(['dashboardview' => 'traffic', 'trafficview' => 'sessions', 'days' => '30']);
    check($app->redirect === 'index.php?option=com_pungaanalytics&dashboardview=traffic', 'Tab switching preserves existing canonical redirect');
    $v = render(['dashboardview' => 'traffic']);
    check($v->sortTable === '' && $v->navigation['activeTrafficView'] === 'sessions', 'Old acquisition sort cannot reopen acquisition tab');
    render(['dashboardview' => 'audience', 'audienceview' => 'networks', 'sort_table' => 'networks', 'sort' => 'asn', 'direction' => 'desc']);
    $v = render(['dashboardview' => 'audience']);
    check($v->navigation['activeAudienceView'] === 'networks' && $v->data['args'][4] === ['sort' => 'asn', 'direction' => 'desc'], 'Server-side network sorting survives canonical redirect');
    render(['dashboardview' => 'content', 'contentview' => 'engagement', 'sort_table' => 'rank_media', 'sort' => 'count', 'direction' => 'asc']);
    $v = render(['dashboardview' => 'content']);
    check($v->sortTable === 'rank_media' && $v->navigation['activeContentView'] === 'engagement', 'Custom event ranking uses same sort restoration');
    render(['dashboardview' => 'quality', 'qualityview' => 'bots', 'sort_table' => 'bots', 'sort' => 'label', 'direction' => 'desc']);
    $v = render(['dashboardview' => 'quality']);
    check($v->sortTable === 'bots' && $v->navigation['activeQualityView'] === 'bots', 'Traffic Quality bot sorting restores canonical menu and tab');
    $v = render(['dashboardview' => 'traffic']);
    check($v->sortTable === '' && $v->navigation['activeTrafficView'] === 'sessions', 'Sort state is isolated per dashboard page');
}
