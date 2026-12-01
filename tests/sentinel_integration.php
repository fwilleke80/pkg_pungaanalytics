<?php
/** Standalone Sentinel contract and query tests with a simulated Joomla/Sentinel installation. */
declare(strict_types=1);

namespace Joomla\CMS\Component
{
    class ComponentHelper
    {
        public static bool $enabled = true;
        public static string $mode = 'enforce';
        public static function isEnabled(string $component): bool { return self::$enabled; }
        public static function getParams(string $component): object
        {
            return new class { public function get(string $key, mixed $default): mixed { return ComponentHelper::$mode; } };
        }
    }
}
namespace Joomla\CMS\Plugin
{
    class PluginHelper
    {
        public static bool $enabled = true;
        public static function isEnabled(string $group, string $name): bool { return self::$enabled; }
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
namespace Joomla\CMS
{
    class Factory
    {
        public static bool $admin = true;
        public static bool $manage = true;
        public static object $db;
        public static function getApplication(): object
        {
            return new class {
                public function getIdentity(): object
                {
                    return new class { public function authorise(string $action, string $asset): bool { return $action === 'core.admin' ? Factory::$admin : Factory::$manage; } };
                }
                public function get(string $key, mixed $default): mixed { return 'UTC'; }
            };
        }
        public static function getContainer(): object
        {
            return new class {
                public function get(string $id): object
                {
                    if ($id === 'Joomla\\Database\\DatabaseInterface') { return Factory::$db; }
                    throw new \RuntimeException('Cache unavailable in test');
                }
            };
        }
    }
}
namespace Punga\Component\PungaSentinel\Administrator\Service
{
    class PolicyEngine
    {
        public static bool $supportsReferrer = true;
        public static function validate(string $kind, string $value): string
        {
            if ($kind === 'referrer' && !self::$supportsReferrer) { throw new \InvalidArgumentException('Unsupported'); }
            if ($kind === 'referrer' && !filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) { throw new \InvalidArgumentException('Invalid'); }
            return $value;
        }
    }
    class Referrer
    {
        public static function parse(string $url): ?array
        {
            $host = parse_url($url, PHP_URL_HOST);
            return is_string($host) ? ['host' => self::host($host), 'origin' => '', 'path' => ''] : null;
        }
        public static function host(string $host): string { return strtolower(rtrim($host, '.')); }
    }
}
namespace Punga\Component\PungaAnalytics\Administrator\Service
{
    class AsnDatabaseService
    {
        public function getOrganization(int $asn): string { return $asn === 123 ? 'Example Network' : ''; }
    }
}
namespace
{
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Plugin\PluginHelper;
    use Punga\Component\PungaAnalytics\Administrator\Service\SentinelIntegration as Integration;
    use Punga\Component\PungaSentinel\Administrator\Service\PolicyEngine;

    define('_JEXEC', 1);
    require __DIR__ . '/../com_pungaanalytics/admin/src/Service/SentinelIntegration.php';

    /** @param bool $ok Assertion. @param string $name Test case. */
    function check(bool $ok, string $name): void
    {
        if (!$ok) { throw new \RuntimeException('FAIL: ' . $name); }
        echo 'PASS: ' . $name . PHP_EOL;
    }
    /** @return array Parsed prefill parameters, not a save operation. */
    function target(string $html): array
    {
        preg_match('/href="([^"]+)"/', $html, $matches);
        parse_str((string) parse_url(html_entity_decode($matches[1] ?? ''), PHP_URL_QUERY), $params);
        return $params;
    }
    $link = Integration::referrerAction('WWW.Example.com.');
    check(target($link) === ['option' => 'com_pungasentinel', 'kind' => 'referrer', 'value' => 'www.example.com'] && str_contains($link, 'BLOCK_REFERRER'), 'Exact normalized hostname, read-only prefill, no automatic wildcard');
    check(target(Integration::referrerAction('https://Example.com:8443/path?q=evil.com#test'))['value'] === 'example.com', 'Full HTTP URL uses actual host, not port/path/query');
    check(target(Integration::referrerAction('sub.example.com/article/other.com', true))['value'] === 'sub.example.com', 'Stored host/path detail targets host only');
    foreach (['', '(direct)', 'unknown', 'Google Search', '*.example.com', 'bad..example.com', 'example.com/path', 'https://example.com@evil.com/', 'https://[::1]/', 'https://127.0.0.1/', 'https://example.com\\evil.com/', 'ftp://example.com', 'a_b.example.com'] as $bad)
    {
        check(Integration::referrerAction($bad) === '', 'Reject invalid/non-domain target ' . var_export($bad, true));
    }
    check(Integration::referrerAction('example.com@evil.com/path', true) === '', 'Reject credentials in detail labels');
    Factory::$admin = false;
    check(Integration::referrerAction('example.com') === '' && Integration::action('bot', 'Crawler') === '', 'Rule ACL suppresses all shortcuts');
    Factory::$admin = true;
    PolicyEngine::$supportsReferrer = false;
    check(Integration::referrerAction('example.com') === '' && target(Integration::action('bot', 'Crawler'))['kind'] === 'bot' && target(Integration::action('asn', '123'))['kind'] === 'asn', 'Older Sentinel hides referrer but preserves bot and ASN actions');
    PolicyEngine::$supportsReferrer = true;
    ComponentHelper::$enabled = false;
    check(Integration::referrerAction('example.com') === '' && Integration::statistics('7', true) === null, 'Absent/disabled Sentinel remains optional');
    ComponentHelper::$enabled = true;
    Factory::$manage = false;
    check(Integration::statistics('7', true) === null, 'Read ACL checked before cache/query');
    Factory::$manage = true;
    check(Integration::mode() === 'enforce' && Integration::active(), 'Enforce status');
    ComponentHelper::$mode = 'observe';
    check(Integration::mode() === 'observe' && Integration::active(), 'Observe status');
    PluginHelper::$enabled = false;
    check(Integration::mode() === 'off' && !Integration::active(), 'Disabled plugin status');
    PluginHelper::$enabled = true;
    check(str_contains(Integration::reasonLabel('referrer'), 'REASON_REFERRER'), 'Referrer reason localized');
    check(Integration::reasonLabel('future_reason') === 'future_reason', 'Unknown reason retained');

    $rows = [
        ['bucket' => '2026-11-30 23:00:00', 'outcome' => 'blocked', 'requests' => 3],
        ['bucket' => '2026-12-01 01:00:00', 'outcome' => 'would_block', 'requests' => 7],
    ];
    $trend = Integration::trend($rows, '2026-11-30 23:00:00', '2026-12-01 02:00:00', '2026-12-01 02:00:00', true, false);
    check(count($trend) === 3 && $trend['2026-12-01 00:00:00'] === ['blocked' => 0, 'would_block' => 0] && $trend['2026-12-01 01:00:00']['would_block'] === 7, 'Hourly periods fill gaps and respect exclusive end');
    $days = Integration::trend([['bucket' => '2026-11-30', 'outcome' => 'blocked', 'requests' => 10]], '2026-11-29 12:00:00', null, '2026-12-01 12:00:00', false, false);
    check(count($days) === 3 && $days['2026-11-30']['blocked'] === 10, 'Daily UTC period fill');
    $months = Integration::trend([], '2025-01-31 13:00:00', null, '2026-12-01 00:00:00', false, true);
    check(count($months) === 24 && isset($months['2025-02-01']), 'Long all-time periods use first-of-month buckets');

    // Query contract test: the SQL builder is mocked, not a live MySQL server.
    class Query
    {
        public string $table = '';
        public array $where = [];
        public string $select = '';
        public array $groups = [];
        public function from(string $table): self { $this->table = $table; return $this; }
        public function where(string $expression): self { $this->where[] = $expression; return $this; }
        public function select(string $expression): self { $this->select = $expression; return $this; }
        public function group(string|array $expression): self { $this->groups = (array) $expression; return $this; }
        public function order(string $expression): self { return $this; }
    }
    class Database
    {
        public array $queries = [];
        public Query $current;
        public function getQuery(bool $fresh): Query { return new Query(); }
        public function quoteName(string $value): string { return $value; }
        public function quote(string $value): string { return "'" . $value . "'"; }
        public function setQuery(Query $query, int $offset = 0, int $limit = 0): self
        {
            $this->current = $query;
            $this->queries[] = [$query, $limit];
            return $this;
        }
        public function loadAssocList(string $key = '', string $value = ''): array
        {
            if ($key === 'outcome') { return ['blocked' => 1000, 'would_block' => 50]; }
            if (str_starts_with($this->current->select, 'bot AS')) { return [['label' => 'Crawler', 'requests' => 900]]; }
            if (str_starts_with($this->current->select, 'asn AS')) { return [['label' => '123', 'requests' => 750]]; }
            if (str_starts_with($this->current->select, 'reason AS')) { return [['label' => 'referrer', 'requests' => 300], ['label' => 'bot', 'requests' => 750]]; }
            return [['bucket' => '2026-12-01', 'outcome' => 'blocked', 'requests' => 1000], ['bucket' => '2026-12-01', 'outcome' => 'would_block', 'requests' => 50]];
        }
        public function loadAssoc(): array { return ['networks' => 24, 'bots' => 12]; }
        public function loadObjectList(): array { return [(object) ['reason' => 'referrer', 'requests' => 300]]; }
        public function loadResult(): string { return '2026-12-01 00:00:00'; }
    }
    $db = Factory::$db = new Database();
    $summary = Integration::readStatistics('2026-11-25 00:00:00', null, '2026-12-01 12:00:00', false, true);
    check($summary['blocked'] === 1000 && $summary['would_block'] === 50 && $summary['networks'] === 24 && $summary['bots'] === 12, 'Summary keeps request totals and distinct counts separate');
    check($summary['trend']['2026-12-01']['blocked'] === 1000 && $summary['reasons'][0]['label'] === 'referrer', 'Referrer denials in existing breakdown and activity');
    check(count($db->queries) === 6 && array_column($db->queries, 1) === [0, 0, 5, 5, 0, 0], 'Only rankings limited to top five, totals and reasons use full aggregates');
    foreach ($db->queries as [$query, $limit])
    {
        if ($query->table !== '#__pungasentinel_hourly' || !str_contains(implode(' ', $query->where), 'hour_utc >=')) { throw new \RuntimeException('Wrong table or scope'); }
    }
    check(true, 'All summary queries use the same hourly denial table and date scope');
    check(str_contains(implode(' ', $db->queries[2][0]->where), "outcome = 'blocked'") && str_contains(implode(' ', $db->queries[3][0]->where), "outcome = 'blocked'"), 'Top bot and network rankings use actual blocks only');
    $db->queries = [];
    $quality = Integration::readStatistics(null, null, '2026-12-01 12:00:00', false, false);
    check($quality['blocked'] === 1000 && $quality['rows'][0]->reason === 'referrer' && count($db->queries) === 2 && $db->queries[1][1] === 20, 'Traffic Quality retains existing limited groups and full totals');
    check(Integration::statistics('7', true)['blocked'] === 1000, 'Unavailable cache falls back to aggregate queries');
    // Execute the actual Dashboard panel and chart templates with simulated data.
    $view = new class {
        public string $range = '7';
        public function panel(): string
        {
            $activeDashboardView = 'overview';
            $escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            $number = static fn(mixed $value): string => number_format((int) $value);
            ob_start();
            require __DIR__ . '/../com_pungaanalytics/admin/tmpl/dashboard/sentinel.php';
            return (string) ob_get_clean();
        }
    };
    $html = $view->panel();
    check(str_contains($html, 'AS123 · Example Network') && str_contains($html, 'SENTINEL_REASON_REFERRER') && str_contains($html, 'pa-sentinel-chart__svg') && str_contains($html, '1,000'), 'Dashboard panel renders chart, ASN names, translated reasons and counters');
    Factory::$manage = false;
    check($view->panel() === '', 'No dashboard panel rendered without Sentinel read ACL');
}
