<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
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
        return self::mode() !== 'off';
    }

    /** @return string Current protection mode, independent of cached counters. */
    public static function mode(): string
    {
        if (!self::available() || !PluginHelper::isEnabled('system', 'pungasentinel'))
        {
            return 'off';
        }
        $mode = (string) ComponentHelper::getParams('com_pungasentinel')->get('mode', 'observe');
        return in_array($mode, ['enforce', 'observe'], true) ? $mode : 'off';
    }

    /**
     * Creates an exact-host shortcut from a stored hostname or hostname/path detail.
     * @param string $target Stored referrer dimension, not a display label.
     * @param bool $detail Whether the stored dimension concatenates host and path.
     * @return string HTML or empty string.
     */
    public static function referrerAction(string $target, bool $detail = false): string
    {
        $target = trim($target);
        if ($target === '' || preg_match('/[\x00-\x20\x7f]/', $target) || !self::available())
        {
            return '';
        }
        $helper = \Punga\Component\PungaSentinel\Administrator\Service\Referrer::class;
        try
        {
            if (preg_match('~^https?://~i', $target) || $detail)
            {
                // Detail values are stored as host + absolute path (scheme is not stored).
                $url = preg_match('~^https?://~i', $target) ? $target : 'https://' . $target;
                $parts = parse_url($url);
                if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']))
                {
                    return '';
                }
                $host = class_exists($helper) ? ($helper::parse($url)['host'] ?? '') : ($parts['host'] ?? '');
            }
            else
            {
                // Do not turn arbitrary labels, wildcard rules or path prefixes into domains.
                if (strpbrk($target, '/?#@*\\:') !== false)
                {
                    return '';
                }
                $host = $target;
            }
            if (!is_string($host) || $host === '' || strpbrk($host, '/*?#@\\') !== false)
            {
                return '';
            }
            $host = class_exists($helper) ? $helper::host($host) : strtolower(rtrim($host, '.'));
            if (!is_string($host) || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)
                || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
            {
                return '';
            }
            return self::action('referrer', $host);
        }
        catch (\Throwable)
        {
            return '';
        }
    }

    /** @param string $reason Sentinel reason code. @return string Localized reason or original code. */
    public static function reasonLabel(string $reason): string
    {
        return match ($reason)
        {
            'referrer', 'asn', 'bot', 'cidr', 'user_agent', 'category', 'global' => Text::_('COM_PUNGAANALYTICS_SENTINEL_REASON_' . strtoupper($reason)),
            '' => '—',
            default => $reason,
        };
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
            if ($kind === 'referrer' && (strpbrk($value, '/*?#@\\:') !== false || !filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)))
            {
                return '';
            }
        }
        catch (\InvalidArgumentException)
        {
            return '';
        }
        $url = Route::_('index.php?option=com_pungasentinel&kind=' . rawurlencode($kind) . '&value=' . rawurlencode($value), false);
        $text = Text::_(match ($kind)
        {
            'asn' => 'COM_PUNGAANALYTICS_SENTINEL_REVIEW_NETWORK',
            'referrer' => 'COM_PUNGAANALYTICS_SENTINEL_BLOCK_REFERRER',
            default => 'COM_PUNGAANALYTICS_SENTINEL_BLOCK_BOT',
        });
        return ' <a class="btn btn-sm ' . ($kind === 'asn' ? 'btn-outline-secondary' : 'btn-outline-danger')
            . ' ms-1" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . ($kind === 'asn' ? ' title="'
            . htmlspecialchars(Text::_('COM_PUNGAANALYTICS_NETWORK_CAUTION'), ENT_QUOTES, 'UTF-8') . '"' : '') . '>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    /**
     * Reads actual and hypothetical denials from hourly preaggregates, not page views.
     * @param string $range Analytics range identifier.
     * @param bool $dashboard Whether to include the richer Dashboard summary.
     * @return array|null Null if unavailable.
     */
    public static function statistics(string $range, bool $dashboard = false): ?array
    {
        if (!self::available() || !Factory::getApplication()->getIdentity()->authorise('core.manage', 'com_pungasentinel'))
        {
            return null;
        }
        try
        {
            $zone = (string) Factory::getApplication()->get('offset', 'UTC');
            $now = new \DateTimeImmutable('now', new \DateTimeZone($zone));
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
            $fromHour = $from?->setTimezone($utc)->format('Y-m-d H:00:00');
            $toHour = $to?->setTimezone($utc)->format('Y-m-d H:00:00');
            $nowHour = $now->setTimezone($utc)->format('Y-m-d H:00:00');
            $hourly = in_array($range, ['today', 'yesterday', 'last24'], true);
            // ACL is checked above, before consulting the shared aggregate cache.
            if ($dashboard)
            {
                try
                {
                    $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('callback', [
                        'defaultgroup' => 'com_pungaanalytics.sentinel',
                        'lifetime' => 3,
                        'caching' => true,
                    ]);
                    $key = hash('sha256', serialize([$fromHour, $toHour, $nowHour, $hourly]));
                    $result = $cache->get([self::class, 'readStatistics'], [$fromHour, $toHour, $nowHour, $hourly, true], $key);
                    if (is_array($result))
                    {
                        return $result;
                    }
                }
                catch (\Throwable)
                {
                    // Cache storage is optional; fall back to the same read-only query.
                }
            }
            return self::readStatistics($fromHour, $toHour, $nowHour, $hourly, $dashboard);
        }
        catch (\Throwable)
        {
            return null;
        }
    }

    /**
     * Cache callback. Caller must check component availability and read ACL first.
     * @param string|null $from Inclusive UTC hour. @param string|null $to Exclusive UTC hour.
     * @param string $now Current UTC hour. @param bool $hourly Hourly chart buckets.
     * @param bool $dashboard Include full aggregate rankings rather than denial groups.
     * @return array Counts from the existing Sentinel denial table only.
     */
    public static function readStatistics(?string $from, ?string $to, string $now, bool $hourly, bool $dashboard): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)->from($db->quoteName('#__pungasentinel_hourly'))
            ->where('outcome IN (' . $db->quote('blocked') . ',' . $db->quote('would_block') . ')');
        if ($from !== null)
        {
            $query->where('hour_utc >= ' . $db->quote($from));
        }
        if ($to !== null)
        {
            $query->where('hour_utc < ' . $db->quote($to));
        }
        $totals = $db->setQuery((clone $query)->select('outcome, SUM(requests) AS requests')->group('outcome'))->loadAssocList('outcome', 'requests');
        $result = ['blocked' => (int) ($totals['blocked'] ?? 0), 'would_block' => (int) ($totals['would_block'] ?? 0), 'rows' => []];
        if (!$dashboard)
        {
            $result['rows'] = $db->setQuery((clone $query)->select('outcome, bot, asn, reason, SUM(requests) AS requests')
                ->group('outcome, bot, asn, reason')->order('requests DESC'), 0, 20)->loadObjectList();
            return $result;
        }
        $distinct = $db->setQuery((clone $query)->select("COUNT(DISTINCT CASE WHEN asn > 0 THEN asn END) AS networks, COUNT(DISTINCT NULLIF(bot, '')) AS bots"))->loadAssoc();
        $result['networks'] = (int) ($distinct['networks'] ?? 0);
        $result['bots'] = (int) ($distinct['bots'] ?? 0);
        $blocked = (clone $query)->where('outcome = ' . $db->quote('blocked'));
        $result['top_bots'] = $db->setQuery((clone $blocked)->select('bot AS label, SUM(requests) AS requests')
            ->where("bot <> ''")->group('bot')->order('requests DESC, bot ASC'), 0, 5)->loadAssocList();
        $result['top_networks'] = $db->setQuery((clone $blocked)->select('asn AS label, SUM(requests) AS requests')
            ->where('asn > 0')->group('asn')->order('requests DESC, asn ASC'), 0, 5)->loadAssocList();
        $result['reasons'] = $db->setQuery((clone $query)->select('reason AS label, SUM(requests) AS requests')
            ->group('reason')->order('requests DESC, reason ASC'))->loadAssocList();
        // Daily UTC buckets for longer ranges; monthly buckets keep very long all-time charts bounded.
        $firstHour = $from;
        if ($firstHour === null)
        {
            $firstHour = $db->setQuery((clone $query)->select('MIN(hour_utc)'))->loadResult() ?: $now;
        }
        $monthly = !$hourly && $from === null && strtotime($now . ' UTC') - strtotime($firstHour . ' UTC') > 366 * 86400;
        $bucket = $hourly ? 'hour_utc' : ($monthly ? "DATE_FORMAT(hour_utc, '%Y-%m-01')" : 'DATE(hour_utc)');
        $rows = $db->setQuery((clone $query)->select($bucket . ' AS bucket, outcome, SUM(requests) AS requests')
            ->group([$bucket, 'outcome'])->order('bucket ASC'))->loadAssocList();
        $result['trend'] = self::trend($rows, $firstHour, $to, $now, $hourly, $monthly);
        $result['granularity'] = $hourly ? 'hour' : ($monthly ? 'month' : 'day');
        return $result;
    }

    /**
     * Fill empty UTC periods with zeros, retaining chronological spacing.
     * @param array $rows Aggregated outcome rows. @param string $from First UTC hour.
     * @param string|null $to Exclusive UTC hour. @param string $now Current UTC hour.
     * @param bool $hourly Hour buckets. @param bool $monthly Month buckets.
     * @return array<string,array<string,int>> Series keyed by ISO period.
     */
    public static function trend(array $rows, string $from, ?string $to, string $now, bool $hourly, bool $monthly): array
    {
        $utc = new \DateTimeZone('UTC');
        $start = new \DateTimeImmutable($from, $utc);
        $end = $to === null ? new \DateTimeImmutable($now, $utc) : (new \DateTimeImmutable($to, $utc))->modify('-1 second');
        $format = $hourly ? 'Y-m-d H:00:00' : ($monthly ? 'Y-m-01' : 'Y-m-d');
        $step = $hourly ? '+1 hour' : ($monthly ? '+1 month' : '+1 day');
        $start = new \DateTimeImmutable($start->format($format), $utc);
        $series = [];
        for ($date = $start; $date <= $end; $date = $date->modify($step))
        {
            $series[$date->format($format)] = ['blocked' => 0, 'would_block' => 0];
        }
        foreach ($rows as $row)
        {
            $key = (new \DateTimeImmutable($row['bucket'], $utc))->format($format);
            if (isset($series[$key][$row['outcome']]))
            {
                $series[$key][$row['outcome']] += (int) $row['requests'];
            }
        }
        return $series;
    }
}
