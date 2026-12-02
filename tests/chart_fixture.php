<?php
/**
 * Render the shipped chart templates with deterministic test data.
 * @package PungaAnalytics
 */
declare(strict_types=1);

namespace Joomla\CMS\Language
{
    final class Text
    {
        public static function _(string $key): string
        {
            return match ($key)
            {
                'COM_PUNGAANALYTICS_SENTINEL_BLOCKED' => 'Blocked',
                'COM_PUNGAANALYTICS_SENTINEL_WOULD_BLOCK' => 'Would block',
                default => $key,
            };
        }
    }
}

namespace
{
    define('_JEXEC', 1);
    $templates = dirname(__DIR__) . '/com_pungaanalytics/admin/tmpl/dashboard/';
    $layout = dirname(__DIR__) . '/com_pungaanalytics/admin/layouts/visitsbarchart.php';
    $escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $number = static fn(mixed $value): string => number_format((int) $value);
    $title = 'Audience';
    $isCountry = false;
    $countryName = static fn(string $label): string => $label;
    $piePalette = ['#2a69b8', '#d99000', '#198754', '#6f42c1'];
    $displayData = [
        'rows' => [(object) ['visits' => 80], (object) ['visits' => 50], (object) ['visits' => 0]],
        'labels' => ['Monday', 'Tuesday', 'Wednesday'],
        'tickLabels' => ['Mon', 'Tue', 'Wed'],
        'seriesLabel' => 'Visits',
        'ariaLabel' => 'Activity',
        'compact' => true,
    ];
    $rows = [(object) ['label' => '<b>Chrome</b>', 'count' => 60], (object) ['label' => 'Safari', 'count' => 25], (object) ['label' => 'Other', 'count' => 15], (object) ['label' => 'None', 'count' => 0]];
    echo '<div id="bars">';
    (static function (string $layout, array $displayData): void
    {
        require $layout;
    })($layout, $displayData);
    echo '</div><div id="pie">';
    require $templates . 'audiencepie.php';
    echo '</div><div id="single">';
    $rows = [(object) ['label' => 'Only', 'count' => 10], (object) ['label' => 'Zero', 'count' => 0]];
    require $templates . 'audiencepie.php';
    echo '</div><div id="sentinel">';
    $sentinelStats = ['trend' => ['2026-12-01' => ['blocked' => 80, 'would_block' => 20]], 'granularity' => 'day', 'blocked' => 80, 'would_block' => 20];
    require $templates . 'sentinelchart.php';
    echo '</div>';
}
