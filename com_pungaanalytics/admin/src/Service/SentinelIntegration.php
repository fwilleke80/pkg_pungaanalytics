<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

/** Optional read-only integration; Sentinel remains the owner of access policies and counters. */
final class SentinelIntegration
{
    /** @return bool Whether the optional component is installed and enabled. */
    public static function available(): bool
    {
        return ComponentHelper::isEnabled('com_pungasentinel')
            && class_exists(\Punga\Component\PungaSentinel\Administrator\Service\PolicyEngine::class);
    }

    /** @return bool Whether protection is active or in observation mode. */
    public static function active(): bool
    {
        return self::available() && PluginHelper::isEnabled('system', 'pungasentinel')
            && ComponentHelper::getParams('com_pungasentinel')->get('mode', 'observe') !== 'off';
    }

    /**
     * Produces an administrator link to a prefilled rule; GET never changes configuration.
     * @param string $kind Rule dimension. @param string $value Rule target. @return string HTML or empty string.
     */
    public static function action(string $kind, string $value): string
    {
        if (!self::available() || !Factory::getApplication()->getIdentity()->authorise('core.admin', 'com_pungasentinel'))
        {
            return '';
        }
        try
        {
            $value = \Punga\Component\PungaSentinel\Administrator\Service\PolicyEngine::validate($kind, $value);
        }
        catch (\InvalidArgumentException)
        {
            return '';
        }
        $url = Route::_('index.php?option=com_pungasentinel&kind=' . rawurlencode($kind) . '&value=' . rawurlencode($value));
        $text = Text::_($kind === 'asn' ? 'COM_PUNGAANALYTICS_SENTINEL_REVIEW_NETWORK' : 'COM_PUNGAANALYTICS_SENTINEL_BLOCK_BOT');
        return ' <a class="btn btn-sm ' . ($kind === 'asn' ? 'btn-outline-secondary' : 'btn-outline-danger')
            . ' ms-1" href="' . $url . '"' . ($kind === 'asn' ? ' title="'
            . htmlspecialchars(Text::_('COM_PUNGAANALYTICS_NETWORK_CAUTION'), ENT_QUOTES, 'UTF-8') . '"' : '') . '>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    /**
     * Reads actual and hypothetical denials from hourly preaggregates, not page views.
     * @param string $range Analytics range identifier. @return array|null Null if unavailable.
     */
    public static function statistics(string $range): ?array
    {
        if (!self::available() || !Factory::getApplication()->getIdentity()->authorise('core.manage', 'com_pungasentinel'))
        {
            return null;
        }
        try
        {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $now = new \DateTimeImmutable('now', new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC')));
            $utc = new \DateTimeZone('UTC');
            $from = match ($range)
            {
                'all', '0' => null,
                'today' => $now->setTime(0, 0),
                'yesterday' => $now->modify('-1 day')->setTime(0, 0),
                'last24' => $now->setTimestamp($now->getTimestamp() - 86400),
                default => $now->setTime(0, 0)->modify('-' . (max(1, (int) $range) - 1) . ' days'),
            };
            $to = $range === 'yesterday' ? $now->setTime(0, 0) : null;
            $query = $db->getQuery(true)->from($db->quoteName('#__pungasentinel_hourly'))
                ->where('outcome IN (' . $db->quote('blocked') . ',' . $db->quote('would_block') . ')');
            if ($from !== null)
            {
                $query->where('hour_utc >= ' . $db->quote($from->setTimezone($utc)->format('Y-m-d H:00:00')));
            }
            if ($to !== null)
            {
                $query->where('hour_utc < ' . $db->quote($to->setTimezone($utc)->format('Y-m-d H:00:00')));
            }
            $totals = $db->setQuery((clone $query)->select('outcome, SUM(requests) AS requests')->group('outcome'))->loadAssocList('outcome', 'requests');
            $rows = $db->setQuery((clone $query)->select('outcome, bot, asn, reason, SUM(requests) AS requests')
                ->group('outcome, bot, asn, reason')->order('requests DESC'), 0, 20)->loadObjectList();
            return ['blocked' => (int) ($totals['blocked'] ?? 0), 'would_block' => (int) ($totals['would_block'] ?? 0), 'rows' => $rows];
        }
        catch (\Throwable)
        {
            // Optional installation or schema may be incomplete. Never break Analytics.
            return null;
        }
    }
}
