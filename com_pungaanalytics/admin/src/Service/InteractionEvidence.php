<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

\defined('_JEXEC') or die;

/** Pure scoring of privacy-preserving, inactivity-delimited request sequences. */
final class InteractionEvidence
{
	public const SESSION_TIMEOUT_SECONDS = 1800;

	/**
	 * Splits chronologically ordered non-bot events at the existing inactivity boundary.
	 * @param iterable<object> $events Events from one daily visitor hash, ordered by UTC time and ID.
	 * @return \Generator<int, array<int, object>> Inferred sessions.
	 */
	public static function sessions(iterable $events): \Generator
	{
		$session = [];
		$previous = null;
		foreach ($events as $event)
		{
			if (!empty($event->is_bot))
			{
				continue;
			}
			$time = self::timestamp($event);
			if ($previous !== null && $time - $previous > self::SESSION_TIMEOUT_SECONDS)
			{
				yield $session;
				$session = [];
			}
			$session[] = $event;
			$previous = $time;
		}
		if ($session !== [])
		{
			yield $session;
		}
	}

	/**
	 * Scores one inferred session. Positive evidence is deliberately bounded and never verifies identity.
	 * @param array<int, object> $events Ordered non-bot events.
	 * @param array<string, array> $definitions Normalised custom-event definitions.
	 * @param bool $hosting Whether any event belongs to recognised hosting infrastructure.
	 * @param int $automationThreshold Minimum effective automation score.
	 * @param int $humanThreshold Minimum positive score for the probable-human label.
	 * @param int $navigationWeight Maximum navigation credit (0–2).
	 * @return array{raw:int,human:int,effective:int,automated:bool,likely:bool,negative:string,positive:string}
	 */
	public static function score(array $events, array $definitions, bool $hosting, int $automationThreshold = 4, int $humanThreshold = 3, int $navigationWeight = 2): array
	{
		$paths = [];
		$navigationPaths = [];
		$pageviews = 0;
		$lastPage = null;
		$firstRequest = null;
		$lastRequest = null;
		$transitions = 0;
		$types = [];
		$first = self::timestamp($events[0]);
		$elapsed = self::timestamp($events[count($events) - 1]) - $first;
		foreach ($events as $event)
		{
			$time = self::timestamp($event);
			$type = (string) $event->event_type;
			if ($type === 'pageview')
			{
				++$pageviews;
				$firstRequest ??= $time;
				$lastRequest = $time;
				$path = (string) $event->path;
				$paths[$path] = true;
				if ((int) $event->http_status >= 200 && (int) $event->http_status < 400)
				{
					if ($lastPage !== null && !isset($navigationPaths[$path]) && $time - $lastPage >= 3 && $time - $lastPage <= 120)
					{
						++$transitions;
					}
					$navigationPaths[$path] = true;
					$lastPage = $time;
				}
				continue;
			}
			$definition = $definitions[$type] ?? [];
			$weight = max(0, min(3, (int) ($definition['human_weight'] ?? 0)));
			$component = (string) ($definition['source_component'] ?? '');
			if ($weight === 0 || empty($definition['record']) || ($component !== '' && $component !== (string) $event->component))
			{
				continue;
			}
			$target = hash('sha256', (string) $event->path . "\n" . (string) $event->item_type . "\n" . (string) $event->item_id);
			if (!isset($types[$type]))
			{
				$types[$type] = ['weight' => $weight, 'target' => $target, 'time' => $time, 'bonus' => 0];
			}
			else
			{
				// Identical interactions never earn additional points. One different target,
				// at least ten seconds later, can earn only one extra point per type.
				if ($weight >= 2 && $target !== $types[$type]['target'] && $time - $types[$type]['time'] >= 10)
				{
					$types[$type]['bonus'] = 1;
				}
			}
		}

		$pageSpan = ($lastRequest ?? 0) - ($firstRequest ?? 0);
		$raw = 0;
		$negative = [];
		foreach ([
			'hosting_network' => [$hosting, 2],
			'rapid_enumeration' => [$pageviews >= 6 && count($paths) >= 5 && $pageSpan <= 120, 3],
			'high_request_rate' => [$pageviews >= 10 && $pageSpan <= 300, 2],
			'high_volume' => [$pageviews >= 30, 2],
			'very_high_volume' => [$pageviews >= 100, 2],
			'extreme_volume' => [$pageviews >= 250, 2],
		] as $reason => [$applies, $points])
		{
			if ($applies)
			{
				$raw += $points;
				$negative[] = $reason;
			}
		}
		// Lack of engagement is not evidence of automation: viral visitors often only read.
		$human = 0;
		$positive = [];
		foreach ($types as $type => $evidence)
		{
			$points = $evidence['weight'] + $evidence['bonus'];
			$human += $points;
			if (count($positive) < 12)
			{
				$positive[] = $type . ' (+' . $points . ')';
			}
		}
		if (count($types) >= 2 && $elapsed >= 10)
		{
			++$human;
			$positive[] = 'diverse_interactions (+1)';
		}
		$navigation = min(max(0, min(2, $navigationWeight)), intdiv($transitions, 2));
		if ($navigation > 0)
		{
			$human += $navigation;
			$positive[] = 'plausible_navigation (+' . $navigation . ')';
		}
		if (count($types) > 12)
		{
			$positive[] = 'additional_types';
		}
		$human = min(8, $human);
		$effective = max(0, $raw - min(4, $human));
		$automated = $effective >= max(3, min(15, $automationThreshold));
		$likely = !$automated && $human >= max(1, min(8, $humanThreshold));
		return ['raw' => $raw, 'human' => $human, 'effective' => $effective, 'automated' => $automated,
			'likely' => $likely, 'negative' => implode(',', $negative), 'positive' => implode('; ', $positive)];
	}

	/**
	 * Returns the translation key for a stored session classification.
	 * @param object $row Report row carrying stored classification flags.
	 * @return string Language key.
	 */
	public static function classificationKey(object $row): string
	{
		if ((int) $row->session_start_id === 0)
		{
			return (int) $row->is_automated ? 'COM_PUNGAANALYTICS_LEGACY_AUTOMATED' : 'COM_PUNGAANALYTICS_NOT_EVALUATED';
		}
		return (int) $row->is_automated ? 'COM_PUNGAANALYTICS_SUSPECTED_AUTOMATION'
			: ((int) $row->human_likely ? 'COM_PUNGAANALYTICS_PROBABLE_HUMAN' : 'COM_PUNGAANALYTICS_INCONCLUSIVE');
	}

	/** @param object $event Event with a UTC SQL timestamp. @return int Unix time. */
	private static function timestamp(object $event): int
	{
		return (int) strtotime((string) $event->visited_at . ' UTC');
	}
}
