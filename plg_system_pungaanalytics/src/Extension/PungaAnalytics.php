<?php

declare(strict_types=1);

namespace Punga\Plugin\System\PungaAnalytics\Extension;

use Punga\Component\PungaAnalytics\Administrator\Service\RankingSummaryService;
use Punga\Component\PungaAnalytics\Administrator\Service\StatisticsArchiveService;
use Punga\Component\PungaAnalytics\Administrator\Service\AutomationClassificationService;
use Punga\Component\PungaAnalytics\Administrator\Service\CustomEventDefinitionService;
use Punga\Plugin\System\PungaAnalytics\Service\AsnDatabaseMatcher;
use Punga\Plugin\System\PungaAnalytics\Service\CountryDatabaseMatcher;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Privacy-conscious server-side statistics collector.
 */
final class PungaAnalytics extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	/** @var bool */
	protected $autoloadLanguage = true;

	/**
	 * Declares subscribed Joomla events.
	 *
	 * @return array<string, string>
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onUserLoginFailure' => 'onLoginFailure',
			'onUserAuthorisationFailure' => 'onLoginDenied',
			'onUserAfterLogin' => 'onLoginSuccess',
			'onAfterRespond' => 'onAfterRespond',
			'onBeforeRespond' => 'onBeforeRespond',
			'onPungaAnalyticsRecord' => 'onPungaAnalyticsRecord',
			'onSimpleStatsRecord' => 'onSimpleStatsRecord',
		];
	}

	/** @return void Records a failed Joomla login. */
	public function onLoginFailure(): void
	{
		$this->recordLogin('failed');
	}

	/** @return void Records an explicit Joomla authorisation denial. */
	public function onLoginDenied(): void
	{
		$this->recordLogin('denied');
	}

	/** @return void Records a successful administrator login. */
	public function onLoginSuccess(): void
	{
		$this->recordLogin('success');
	}

	/**
	 * Stores the outcome and its daily counter in the same transaction.
	 * @param string $outcome Outcome supplied by the event handler.
	 */
	private function recordLogin(string $outcome): void
	{
		try
		{
			$app = $this->getApplication();
			$admin = $app->isClient('administrator');
			$params = ComponentHelper::getParams('com_pungaanalytics');
			if ((!$admin && (!$app->isClient('site') || $outcome === 'success'))
				|| !(bool) $params->get('enabled', 1) || !(bool) $params->get('log_logins', 1))
			{
				return;
			}

			$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
			$ip = $this->getClientIp((string) $params->get('trusted_ip_header', ''));
			$row = (object) [
				'visited_at' => $now->format('Y-m-d H:i:s'),
				'visit_date' => $now->setTimezone(new \DateTimeZone((string) $app->get('offset', 'UTC')))->format('Y-m-d'),
				'client' => $admin ? 'administrator' : 'site',
				'outcome' => $outcome,
				'country_code' => $this->getCountryCode($ip, (string) $params->get('country_detection', 'local_dbip'),
					(string) $params->get('trusted_country_header', 'HTTP_CF_IPCOUNTRY')),
				'asn_number' => $this->getAsnNumber($ip, (string) $params->get('asn_detection', 'local_dbip')),
			];
			$db = $this->getDatabase();
			$db->transactionStart();
			try
			{
				$db->insertObject('#__pungaanalytics_logins', $row);
				$db->setQuery('INSERT INTO `#__pungaanalytics_daily_logins` (visit_date, client, outcome, attempts) VALUES ('
					. $db->quote($row->visit_date) . ', ' . $db->quote($row->client) . ', ' . $db->quote($outcome)
					. ', 1) ON DUPLICATE KEY UPDATE attempts = attempts + 1')->execute();
				$db->transactionCommit();
			}
			catch (\Throwable $exception)
			{
				$db->transactionRollback();
				throw $exception;
			}
		}
		catch (\Throwable $exception)
		{
			$this->logFailure($exception);
		}
	}

	/** @return void Prepare one completed day after an eligible response. */
	public function onAfterRespond(): void
	{
		try
		{
			$app = $this->getApplication();
			$analytics = $app->isClient('administrator') && $app->input->getCmd('option') === 'com_pungaanalytics';
			if (!$analytics && (!$app->isClient('site') || random_int(1, 100) !== 1))
			{
				return;
			}
			$today = new \DateTimeImmutable('now', new \DateTimeZone((string) $app->get('offset', 'UTC')));
			(new RankingSummaryService($this->getDatabase()))->prepareNext($today->format('Y-m-d'));
		}
		catch (\Throwable $exception)
		{
			$this->logFailure($exception);
		}
	}

	/**
	 * Records an eligible frontend page view after Joomla has produced the response.
	 *
	 * Waiting until this event makes the final HTTP status available, which allows
	 * real 404 responses to be reported without guessing from the routed path.
	 *
	 * @return void
	 */
	public function onBeforeRespond(): void
	{
		try
		{
			$this->collectPageView();
		}
		catch (\Throwable $exception)
		{
			$this->logFailure($exception);
		}
	}

	/**
	 * Records a custom event emitted by another Joomla extension.
	 *
	 * Supported arguments:
	 * - event_type: required machine name, for example audio.play
	 * - component: source component, for example com_audioarchive
	 * - view_name: optional Joomla view name
	 * - path: optional public page path associated with the event
	 * - item_type: optional entity type, for example audioarchive.clip
	 * - item_id: optional stable entity identifier
	 * - item_title: optional human-readable entity title
	 *
	 * @param Event $event Joomla event.
	 *
	 * @return void
	 */
	public function onPungaAnalyticsRecord(Event $event): void
	{
		$this->recordCustomEvent($event, 'pungaanalytics_recorded');
	}

	/**
	 * Accepts the pre-0.7 event name so existing integrations keep working.
	 *
	 * @param Event $event Joomla event.
	 *
	 * @return void
	 *
	 * @deprecated 0.7.0 Dispatch onPungaAnalyticsRecord instead.
	 */
	public function onSimpleStatsRecord(Event $event): void
	{
		$this->recordCustomEvent($event, 'simplestats_recorded');
	}

	/**
	 * Records a custom event and writes its acknowledgement argument.
	 *
	 * @param Event  $event              Joomla event.
	 * @param string $acknowledgementKey Result argument name.
	 *
	 * @return void
	 */
	private function recordCustomEvent(Event $event, string $acknowledgementKey): void
	{
		try
		{
			$event->setArgument($acknowledgementKey, $this->collectCustomEvent($event->getArguments()));
		}
		catch (\Throwable $exception)
		{
			$event->setArgument($acknowledgementKey, false);
			$this->logFailure($exception);
		}
	}

	/**
	 * Performs page-view collection.
	 *
	 * @return void
	 */
	private function collectPageView(): void
	{
		$app = $this->getApplication();

		if (!$app->isClient('site'))
		{
			return;
		}

		$params = ComponentHelper::getParams('com_pungaanalytics');

		if (!$this->isRequestTrackable($params, true))
		{
			return;
		}

		$input = $app->input;
		$component = $input->getCmd('option', '');
		$excludedComponents = $this->parseCommaList((string) $params->get('exclude_components', 'com_ajax,com_users,com_pungaanalytics'));

		if ($component !== '' && \in_array(strtolower($component), $excludedComponents, true))
		{
			return;
		}

		$uri = Uri::getInstance();
		$path = '/' . ltrim((string) $uri->getPath(), '/');

		if ($this->isExcludedPath($path, (string) $params->get('exclude_paths', "/administrator\n/api")))
		{
			return;
		}

		if ((bool) $params->get('store_query', 0))
		{
			$path = $this->appendSafeQuery($path, $uri);
		}

		$httpStatus = $this->getResponseStatus();

		$this->insertEvent(
			$params,
			[
				'event_type' => 'pageview',
				'path' => $path,
				'component' => $component,
				'view_name' => $input->getCmd('view', ''),
				'item_type' => '',
				'item_id' => '',
				'item_title' => '',
				'http_status' => (string) $httpStatus,
			],
			true
		);
	}

	/**
	 * Performs custom-event collection.
	 *
	 * @param array<string, mixed> $arguments Event arguments.
	 *
	 * @return bool Whether the event was accepted and stored.
	 */
	private function collectCustomEvent(array $arguments): bool
	{
		$app = $this->getApplication();

		if (!$app->isClient('site'))
		{
			return false;
		}

		$params = ComponentHelper::getParams('com_pungaanalytics');

		if (!$this->isRequestTrackable($params, false))
		{
			return false;
		}

		$eventType = strtolower(trim((string) ($arguments['event_type'] ?? '')));
		$definitionService = new CustomEventDefinitionService();

		if (!$definitionService->isValidEventType($eventType))
		{
			return false;
		}

		$input = $app->input;
		$component = strtolower(trim((string) ($arguments['component'] ?? $input->getCmd('option', ''))));

		if (!$definitionService->isRecordingAllowed($params, $eventType, $component))
		{
			return false;
		}

		$path = $this->normaliseEventPath((string) ($arguments['path'] ?? ''));

		if ($path === '')
		{
			$path = $this->getInternalReferrerPath();
		}

		if ($path === '')
		{
			$path = '/' . ltrim((string) Uri::getInstance()->getPath(), '/');
		}

		$this->insertEvent(
			$params,
			[
				'event_type' => $eventType,
				'path' => $path,
				'component' => $component,
				'view_name' => (string) ($arguments['view_name'] ?? $input->getCmd('view', '')),
				'item_type' => (string) ($arguments['item_type'] ?? ''),
				'item_id' => (string) ($arguments['item_id'] ?? ''),
				'item_title' => (string) ($arguments['item_title'] ?? ''),
				'http_status' => '0',
			],
			false
		);

		return true;
	}

	/**
	 * Returns whether collection is allowed for the current request and user.
	 *
	 * @param Registry $params          Component parameters.
	 * @param bool     $requirePageView Whether ordinary page-view request rules apply.
	 *
	 * @return bool
	 */
	private function isRequestTrackable(Registry $params, bool $requirePageView): bool
	{
		if (!(bool) $params->get('enabled', 1))
		{
			return false;
		}

		$app = $this->getApplication();
		$input = $app->input;

		if ((bool) $params->get('respect_dnt', 1) && $input->server->getString('HTTP_DNT') === '1')
		{
			return false;
		}

		$user = $app->getIdentity();

		if (!$user->guest)
		{
			if (!(bool) $params->get('track_authenticated', 1))
			{
				return false;
			}

			$excludedUserIds = $this->parseIntegerList((string) $params->get('excluded_user_ids', ''));

			if (\in_array((int) $user->id, $excludedUserIds, true))
			{
				return false;
			}
		}

		if (!$requirePageView)
		{
			return true;
		}

		$method = strtoupper($input->server->getString('REQUEST_METHOD', 'GET'));

		if ($method !== 'GET' || $input->getCmd('task', '') !== '')
		{
			return false;
		}

		$format = strtolower($input->getCmd('format', 'html'));

		return \in_array($format, ['', 'html'], true);
	}

	/**
	 * Inserts one event using privacy-minimal request context.
	 *
	 * @param Registry             $params          Component parameters.
	 * @param array<string,string> $eventData       Event-specific values.
	 * @param bool                 $includeReferrer Whether to store an external referrer.
	 *
	 * @return void
	 */
	private function insertEvent(Registry $params, array $eventData, bool $includeReferrer): void
	{
		$app = $this->getApplication();
		$input = $app->input;
		$ipAddress = $this->getClientIp((string) $params->get('trusted_ip_header', ''));
		$userAgent = substr($input->server->getString('HTTP_USER_AGENT', ''), 0, 2048);
		[$isBot, $botName] = $this->classifyBot($userAgent);
		$siteTimezone = (string) $app->get('offset', 'UTC');
		$localDate = new Date('now', $siteTimezone);
		$visitDate = $localDate->format('Y-m-d');
		$secret = (string) $app->get('secret', '');
		$visitorHash = substr(hash_hmac('sha256', $ipAddress . "\n" . $userAgent . "\n" . $visitDate, $secret), 0, 32);
		$currentUri = Uri::getInstance();
		[$referrerHost, $referrerPath, $trafficSource] = $includeReferrer
			? $this->getReferrerContext($currentUri)
			: ['', '', ''];

		$row = (object) [
			'visited_at' => Factory::getDate('now', 'UTC')->toSql(),
			'visit_date' => $visitDate,
			'visit_hour' => (int) $localDate->format('G'),
			'visit_weekday' => (int) $localDate->format('N'),
			'visitor_hash' => $visitorHash,
			'path' => mb_substr((string) $eventData['path'], 0, 1024),
			'component' => mb_substr((string) $eventData['component'], 0, 100),
			'view_name' => mb_substr((string) $eventData['view_name'], 0, 100),
			'referrer_host' => $referrerHost,
			'referrer_path' => $referrerPath,
			'traffic_source' => $trafficSource,
			'country_code' => $this->getCountryCode(
				$ipAddress,
				(string) $params->get('country_detection', 'local_dbip'),
				(string) $params->get('trusted_country_header', 'HTTP_CF_IPCOUNTRY')
			),
			'asn_number' => $this->getAsnNumber(
				$ipAddress,
				(string) $params->get('asn_detection', 'local_dbip')
			),
			'language_code' => $this->getPrimaryLanguage(),
			'device_type' => $this->classifyDevice($userAgent, $isBot),
			'browser_family' => $this->classifyBrowser($userAgent),
			'is_authenticated' => $app->getIdentity()->guest ? 0 : 1,
			'is_bot' => $isBot ? 1 : 0,
			'is_automated' => 0,
			'automation_score' => 0,
			'automation_reason' => '',
			'session_start_id' => 0,
			'automation_raw_score' => 0,
			'human_score' => 0,
			'human_reason' => '',
			'human_likely' => 0,
			'bot_name' => mb_substr($botName, 0, 64),
			'event_type' => mb_substr((string) $eventData['event_type'], 0, 64),
			'item_type' => mb_substr((string) $eventData['item_type'], 0, 64),
			'item_id' => mb_substr((string) $eventData['item_id'], 0, 128),
			'item_title' => mb_substr((string) $eventData['item_title'], 0, 255),
			'http_status' => max(0, min(599, (int) ($eventData['http_status'] ?? 0))),
		];

		$db = $this->getDatabase();
		(new RankingSummaryService($db))->write($row->visit_date, function () use ($db, $row, $isBot): void
		{
			$db->insertObject('#__pungaanalytics_events', $row);
			if (!$isBot)
			{
				(new AutomationClassificationService($db))->refreshVisitor($row->visit_date, $row->visitor_hash);
			}
		});

		if ($row->event_type === 'pageview')
		{
			$this->updatePageStatus($row->path, $row->http_status, $row->visited_at);
		}

		$this->maybePurgeExpired((int) $params->get('retention_days', 180), (int) $params->get('cleanup_probability', 2));
	}

	/**
	 * Stores the latest known response status for a public path.
	 *
	 * @param string $path       Public request path.
	 * @param int    $status     HTTP response status.
	 * @param string $visitedAt UTC event timestamp.
	 *
	 * @return void
	 */
	private function updatePageStatus(string $path, int $status, string $visitedAt): void
	{
		if ($path === '' || $status < 100 || $status > 599)
		{
			return;
		}

		$db = $this->getDatabase();
		$table = $db->quoteName($db->replacePrefix('#__pungaanalytics_page_status'));
		$sql = 'INSERT INTO ' . $table . ' ('
			. $db->quoteName('path_hash') . ', '
			. $db->quoteName('path') . ', '
			. $db->quoteName('last_status') . ', '
			. $db->quoteName('last_seen_at')
			. ') VALUES ('
			. $db->quote(hash('sha256', $path)) . ', '
			. $db->quote($path) . ', '
			. $status . ', '
			. $db->quote($visitedAt)
			. ') ON DUPLICATE KEY UPDATE '
			. $db->quoteName('path') . ' = IF(VALUES(' . $db->quoteName('last_seen_at') . ') >= '
			. $db->quoteName('last_seen_at') . ', VALUES(' . $db->quoteName('path') . '), '
			. $db->quoteName('path') . '), '
			. $db->quoteName('last_status') . ' = IF(VALUES(' . $db->quoteName('last_seen_at') . ') >= '
			. $db->quoteName('last_seen_at') . ', VALUES(' . $db->quoteName('last_status') . '), '
			. $db->quoteName('last_status') . '), '
			. $db->quoteName('last_seen_at') . ' = GREATEST('
			. $db->quoteName('last_seen_at') . ', VALUES(' . $db->quoteName('last_seen_at') . '))';

		$db->setQuery($sql)->execute();
	}

	/**
	 * Returns the request IP, optionally from one explicitly trusted proxy header.
	 *
	 * @param string $trustedHeader Server variable name.
	 *
	 * @return string
	 */
	private function getClientIp(string $trustedHeader): string
	{
		$input = $this->getApplication()->input;
		$candidate = $input->server->getString('REMOTE_ADDR', '0.0.0.0');
		$trustedHeader = strtoupper(trim($trustedHeader));

		if ($trustedHeader !== '')
		{
			$headerValue = $input->server->getString($trustedHeader, '');
			$firstValue = trim(explode(',', $headerValue, 2)[0]);

			if (filter_var($firstValue, FILTER_VALIDATE_IP) !== false)
			{
				$candidate = $firstValue;
			}
		}
		elseif (!$this->isPublicIp($candidate))
		{
			$forwarded = $input->server->getString('HTTP_X_FORWARDED_FOR', '');

			foreach (array_reverse(explode(',', $forwarded)) as $forwardedAddress)
			{
				$forwardedAddress = trim($forwardedAddress);

				if ($this->isPublicIp($forwardedAddress))
				{
					$candidate = $forwardedAddress;
					break;
				}
			}
		}

		return filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : '0.0.0.0';
	}

	/**
	 * Returns whether an address is publicly routable.
	 *
	 * The automatic X-Forwarded-For fallback is used only when Joomla sees a
	 * private or reserved reverse-proxy address as REMOTE_ADDR. Sites whose
	 * public proxy address supplies a client-IP header must still explicitly
	 * configure that trusted header.
	 *
	 * @param string $ipAddress Candidate IP address.
	 *
	 * @return bool
	 */
	private function isPublicIp(string $ipAddress): bool
	{
		return filter_var(
			$ipAddress,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		) !== false;
	}

	/**
	 * Returns a two-letter country code without calling an external API.
	 *
	 * @param string $ipAddress  Visitor IP address.
	 * @param string $method     Detection method.
	 * @param string $headerName Trusted country server variable.
	 *
	 * @return string
	 */
	private function getCountryCode(string $ipAddress, string $method, string $headerName): string
	{
		if ($method === 'header')
		{
			$value = strtoupper(trim($this->getApplication()->input->server->getString(strtoupper(trim($headerName)), '')));

			return preg_match('/^[A-Z]{2}$/', $value) === 1 ? $value : 'ZZ';
		}

		if (\in_array($method, ['local_dbip', 'local_de'], true))
		{
			return (new CountryDatabaseMatcher())->lookup($ipAddress);
		}

		return 'ZZ';
	}

	/**
	 * Returns the first browser language token.
	 *
	 * @return string
	 */
	/**
	 * Returns an Autonomous System number without calling an external API.
	 *
	 * @param string $ipAddress Visitor IP address.
	 * @param string $method    Detection method.
	 *
	 * @return int AS number, or zero when unknown/disabled.
	 */
	private function getAsnNumber(string $ipAddress, string $method): int
	{
		if ($method === 'local_dbip')
		{
			return (new AsnDatabaseMatcher())->lookup($ipAddress);
		}

		return 0;
	}

	private function getPrimaryLanguage(): string
	{
		$header = strtolower($this->getApplication()->input->server->getString('HTTP_ACCEPT_LANGUAGE', ''));
		$token = trim(explode(',', $header, 2)[0]);
		$token = trim(explode(';', $token, 2)[0]);

		return preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $token) === 1 ? substr($token, 0, 16) : '';
	}

	/**
	 * Detects common bots and crawlers.
	 *
	 * @param string $userAgent User-Agent header.
	 *
	 * @return array{0:bool, 1:string}
	 */
	private function classifyBot(string $userAgent): array
	{
		// Share claimed bot labels when Sentinel is available; preserve standalone behavior otherwise.
		if (ComponentHelper::isEnabled('com_pungasentinel') && class_exists(\Punga\Component\PungaSentinel\Administrator\Service\PolicyEngine::class))
		{
			[$label] = \Punga\Component\PungaSentinel\Administrator\Service\PolicyEngine::classify($userAgent);

			return [$label !== '', $label];
		}

		$rules = [
			'googlebot' => 'Googlebot',
			'bingbot' => 'Bingbot',
			'duckduckbot' => 'DuckDuckBot',
			'baiduspider' => 'Baiduspider',
			'yandexbot' => 'YandexBot',
			'applebot' => 'Applebot',
			'facebookexternalhit' => 'Facebook',
			'twitterbot' => 'Twitterbot',
			'linkedinbot' => 'LinkedInBot',
			'chatgpt-user' => 'ChatGPT',
			'gptbot' => 'GPTBot',
			'claudebot' => 'ClaudeBot',
			'perplexitybot' => 'PerplexityBot',
			'ahrefsbot' => 'AhrefsBot',
			'semrushbot' => 'SemrushBot',
			'mj12bot' => 'MJ12bot',
		];
		$lower = strtolower($userAgent);

		foreach ($rules as $needle => $name)
		{
			if (str_contains($lower, $needle))
			{
				return [true, $name];
			}
		}

		if ($lower === '')
		{
			return [true, 'No User-Agent'];
		}

		$fallbackRules = [
			'python-requests' => 'Python Requests',
			'curl/' => 'cURL',
			'wget/' => 'Wget',
			'headless' => 'Headless browser',
			'crawler' => 'Generic crawler',
			'spider' => 'Generic spider',
			'slurp' => 'Yahoo Slurp',
			'bot' => 'Generic bot',
		];

		foreach ($fallbackRules as $needle => $name)
		{
			if (str_contains($lower, $needle))
			{
				return [true, $name];
			}
		}

		return [false, ''];
	}

	/**
	 * Returns a broad browser family without storing the complete User-Agent.
	 *
	 * @param string $userAgent User-Agent header.
	 *
	 * @return string
	 */
	private function classifyBrowser(string $userAgent): string
	{
		$rules = [
			'/Edg\//i' => 'Edge',
			'/OPR\//i' => 'Opera',
			'/Firefox\//i' => 'Firefox',
			'/CriOS\//i' => 'Chrome iOS',
			'/Chrome\//i' => 'Chrome',
			'/FxiOS\//i' => 'Firefox iOS',
			'/Safari\//i' => 'Safari',
		];

		foreach ($rules as $pattern => $name)
		{
			if (preg_match($pattern, $userAgent) === 1)
			{
				return $name;
			}
		}

		return 'Other';
	}

	/**
	 * Returns a broad device category.
	 *
	 * @param string $userAgent User-Agent header.
	 * @param bool   $isBot     Whether the request is a bot.
	 *
	 * @return string
	 */
	private function classifyDevice(string $userAgent, bool $isBot): string
	{
		if ($isBot)
		{
			return 'bot';
		}

		if (preg_match('/iPad|Tablet|Nexus 7|Nexus 9|SM-T|Kindle/i', $userAgent) === 1)
		{
			return 'tablet';
		}

		if (preg_match('/Mobile|Android|iPhone|iPod|IEMobile|Opera Mini/i', $userAgent) === 1)
		{
			return 'mobile';
		}

		return 'desktop';
	}

	/**
	 * Returns privacy-minimal referrer and traffic-source information.
	 *
	 * @param Uri $currentUri Current request URI.
	 *
	 * @return array{0:string, 1:string, 2:string} External hostname, privacy-minimised path, and source category.
	 */
	private function getReferrerContext(Uri $currentUri): array
	{
		$referrer = $this->getApplication()->input->server->getString('HTTP_REFERER', '');

		if ($referrer === '')
		{
			return ['', '', 'direct'];
		}

		$host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
		$currentHost = strtolower((string) $currentUri->getHost());

		if ($host === '')
		{
			return ['', '', 'direct'];
		}

		$comparisonHost = preg_replace('/^www\./', '', $host) ?: $host;
		$comparisonCurrentHost = preg_replace('/^www\./', '', $currentHost) ?: $currentHost;

		if ($comparisonHost === $comparisonCurrentHost)
		{
			return ['', '', 'internal'];
		}

		$host = mb_substr($host, 0, 255);
		$path = (string) parse_url($referrer, PHP_URL_PATH);
		$path = preg_replace('/[\x00-\x1F\x7F]/u', '', $path) ?? '';
		$path = $path === '/' ? '' : $path;

		if ($path !== '' && !str_starts_with($path, '/'))
		{
			$path = '/' . $path;
		}

		$path = mb_substr($path, 0, 1024);

		return [$host, $path, $this->classifyTrafficSource($host)];
	}

	/**
	 * Classifies one external referrer hostname into a broad acquisition source.
	 *
	 * @param string $host Lower-case external hostname.
	 *
	 * @return string search, social, ai, or referral.
	 */
	private function classifyTrafficSource(string $host): string
	{
		$host = preg_replace('/^www\./', '', strtolower(trim($host))) ?: '';
		$aiHosts = [
			'chatgpt.com',
			'openai.com',
			'perplexity.ai',
			'claude.ai',
			'gemini.google.com',
			'copilot.microsoft.com',
			'poe.com',
			'you.com',
			'phind.com',
			'mistral.ai',
		];
		$socialHosts = [
			'facebook.com',
			'instagram.com',
			'threads.net',
			'twitter.com',
			'x.com',
			't.co',
			'linkedin.com',
			'reddit.com',
			'pinterest.com',
			'bsky.app',
			'youtube.com',
			'tiktok.com',
			't.me',
			'telegram.me',
			'whatsapp.com',
		];
		$searchHosts = [
			'google.',
			'bing.com',
			'duckduckgo.com',
			'search.yahoo.',
			'yandex.',
			'ecosia.org',
			'startpage.com',
			'search.brave.com',
			'baidu.com',
			'qwant.com',
		];

		if ($this->hostMatches($host, $aiHosts))
		{
			return 'ai';
		}

		if ($this->hostMatches($host, $socialHosts))
		{
			return 'social';
		}

		if ($this->hostMatches($host, $searchHosts))
		{
			return 'search';
		}

		return 'referral';
	}

	/**
	 * Returns whether a hostname matches one of the supplied domain markers.
	 *
	 * A marker ending in a dot is treated as a substring so country-specific
	 * search-engine domains such as google.de and google.co.uk are recognised.
	 *
	 * @param string             $host    Normalised hostname.
	 * @param array<int, string> $markers Domain names or substring markers.
	 *
	 * @return bool
	 */
	private function hostMatches(string $host, array $markers): bool
	{
		foreach ($markers as $marker)
		{
			if (str_ends_with($marker, '.'))
			{
				if (str_contains($host, $marker))
				{
					return true;
				}

				continue;
			}

			if ($host === $marker || str_ends_with($host, '.' . $marker))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns Joomla's final HTTP response status.
	 *
	 * Joomla error documents store their status in the special Status header
	 * without changing the PSR-7 response object's status code.
	 *
	 * @return int Status code from 100 through 599.
	 */
	private function getResponseStatus(): int
	{
		$app = $this->getApplication();

		if (method_exists($app, 'getDocument'))
		{
			$document = $app->getDocument();
			$error = \is_object($document) && isset($document->error)
				? $document->error
				: null;

			if ($error instanceof \Throwable)
			{
				$status = (int) $error->getCode();

				if ($status >= 400 && $status <= 599)
				{
					return $status;
				}
			}
		}

		if (method_exists($app, 'getResponse'))
		{
			$response = $app->getResponse();

			if (\is_object($response) && method_exists($response, 'getHeader'))
			{
				$statuses = [];

				foreach ((array) $response->getHeader('Status') as $statusHeader)
				{
					if (preg_match('/^([1-5][0-9]{2})\b/', trim((string) $statusHeader), $matches) === 1)
					{
						$statuses[] = (int) $matches[1];
					}
				}

				foreach (array_reverse($statuses) as $status)
				{
					if ($status >= 400)
					{
						return $status;
					}
				}

				if ($statuses !== [])
				{
					return $statuses[array_key_last($statuses)];
				}
			}

			if (\is_object($response) && method_exists($response, 'getStatusCode'))
			{
				$status = (int) $response->getStatusCode();

				if ($status >= 100 && $status <= 599)
				{
					return $status;
				}
			}
		}

		$status = (int) http_response_code();

		return $status >= 100 && $status <= 599 ? $status : 200;
	}

	/**
	 * Returns the public path of an internal referrer.
	 *
	 * @return string
	 */
	private function getInternalReferrerPath(): string
	{
		$referrer = $this->getApplication()->input->server->getString('HTTP_REFERER', '');

		if ($referrer === '')
		{
			return '';
		}

		$host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
		$currentHost = strtolower((string) Uri::getInstance()->getHost());
		$host = preg_replace('/^www\./', '', $host) ?: $host;
		$currentHost = preg_replace('/^www\./', '', $currentHost) ?: $currentHost;

		if ($host === '' || $host !== $currentHost)
		{
			return '';
		}

		$path = (string) parse_url($referrer, PHP_URL_PATH);

		return $path === '' ? '/' : '/' . ltrim($path, '/');
	}

	/**
	 * Sanitises a page path supplied with a custom event.
	 *
	 * @param string $value Supplied path or same-site URL.
	 *
	 * @return string
	 */
	private function normaliseEventPath(string $value): string
	{
		$value = trim($value);

		if ($value === '')
		{
			return '';
		}

		$host = (string) parse_url($value, PHP_URL_HOST);

		if ($host !== '' && strtolower($host) !== strtolower((string) Uri::getInstance()->getHost()))
		{
			return '';
		}

		$path = (string) parse_url($value, PHP_URL_PATH);

		if ($path === '')
		{
			$path = $value;
		}

		return '/' . ltrim($path, '/');
	}

	/**
	 * Tests path exclusions.
	 *
	 * @param string $path       Request path.
	 * @param string $configured Newline-separated prefixes.
	 *
	 * @return bool
	 */
	private function isExcludedPath(string $path, string $configured): bool
	{
		foreach (preg_split('/\R/', $configured) ?: [] as $prefix)
		{
			$prefix = trim($prefix);

			if ($prefix !== '' && str_starts_with($path, $prefix))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Parses a lower-case comma-separated list.
	 *
	 * @param string $value Configured value.
	 *
	 * @return array<int, string>
	 */
	private function parseCommaList(string $value): array
	{
		return array_values(array_filter(array_map(
			static fn(string $item): string => strtolower(trim($item)),
			explode(',', $value)
		)));
	}

	/**
	 * Parses a comma-separated positive integer list.
	 *
	 * @param string $value Configured value.
	 *
	 * @return array<int, int>
	 */
	private function parseIntegerList(string $value): array
	{
		$result = [];

		foreach (preg_split('/[\s,;]+/', trim($value)) ?: [] as $item)
		{
			$id = (int) $item;

			if ($id > 0)
			{
				$result[] = $id;
			}
		}

		return array_values(array_unique($result));
	}

	/**
	 * Appends a query string after removing sensitive parameter names.
	 *
	 * @param string $path Path without query.
	 * @param Uri    $uri  Current URI.
	 *
	 * @return string
	 */
	private function appendSafeQuery(string $path, Uri $uri): string
	{
		$query = $uri->getQuery(true);
		$sensitive = ['token', 'password', 'passwd', 'pass', 'secret', 'key', 'api_key', 'apikey', 'auth', 'authorization'];

		foreach (array_keys($query) as $name)
		{
			if (\in_array(strtolower((string) $name), $sensitive, true))
			{
				unset($query[$name]);
			}
		}

		$queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

		return $queryString === '' ? $path : $path . '?' . $queryString;
	}

	/**
	 * Occasionally archives and removes raw rows older than the retention period.
	 *
	 * @param int $retentionDays Retention in days.
	 * @param int $probability   Percentage chance per recorded event.
	 *
	 * @return void
	 */
	private function maybePurgeExpired(int $retentionDays, int $probability): void
	{
		$probability = max(0, min(100, $probability));

		if ($probability === 0 || random_int(1, 100) > $probability)
		{
			return;
		}

		(new StatisticsArchiveService($this->getDatabase()))->archiveExpired(
			$retentionDays,
			(string) $this->getApplication()->get('offset', 'UTC')
		);
	}

	/**
	 * Writes a non-fatal collection error to Joomla logging.
	 *
	 * @param \Throwable $exception Failure.
	 *
	 * @return void
	 */
	private function logFailure(\Throwable $exception): void
	{
		Log::add(
			'Punga Analytics collection failed: ' . $exception->getMessage(),
			Log::WARNING,
			'plg_system_pungaanalytics'
		);
	}
}
