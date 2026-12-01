<?php

declare(strict_types=1);

namespace Punga\Plugin\Task\PungaAnalytics\Extension;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;
use Punga\Component\PungaAnalytics\Administrator\Service\AsnDatabaseService;
use Punga\Component\PungaAnalytics\Administrator\Service\CountryDatabaseService;

\defined('_JEXEC') or die;

/**
 * Offers independent scheduled updates for the local IP lookup databases.
 */
final class PungaAnalytics extends CMSPlugin implements SubscriberInterface
{
	use TaskPluginTrait;

	/** @var bool Load translations when Joomla loads the plugin. */
	protected $autoloadLanguage = true;

	/** @var array<string,array<string,string>> Supported scheduler routines. */
	protected const TASKS_MAP = [
		'pungaanalytics.country.update' => [
			'langConstPrefix' => 'PLG_TASK_PUNGAANALYTICS_COUNTRY',
			'method' => 'updateCountry',
		],
		'pungaanalytics.asn.update' => [
			'langConstPrefix' => 'PLG_TASK_PUNGAANALYTICS_ASN',
			'method' => 'updateAsn',
		],
	];

	/**
	 * Registers the Joomla Scheduler event handlers.
	 *
	 * @return array<string,string> Event-to-method map.
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onTaskOptionsList' => 'advertiseRoutines',
			'onExecuteTask' => 'standardRoutineHandler',
		];
	}

	/**
	 * Updates the country database if necessary.
	 *
	 * @param ExecuteTaskEvent $event Scheduler event.
	 * @return int Task exit status.
	 */
	protected function updateCountry(ExecuteTaskEvent $event): int
	{
		return $this->updateDatabase('COUNTRY', static fn (): array => (new CountryDatabaseService())->update(true));
	}

	/**
	 * Updates the ASN database if necessary.
	 *
	 * @param ExecuteTaskEvent $event Scheduler event.
	 * @return int Task exit status.
	 */
	protected function updateAsn(ExecuteTaskEvent $event): int
	{
		return $this->updateDatabase('ASN', static fn (): array => (new AsnDatabaseService())->update(true));
	}

	/**
	 * Executes the shared component updater and reports the result to Joomla.
	 *
	 * @param string $kind Localized database identifier suffix.
	 * @param callable $update Database update operation.
	 * @return int Task exit status.
	 */
	private function updateDatabase(string $kind, callable $update): int
	{
		$label = Text::_('PLG_TASK_PUNGAANALYTICS_' . $kind . '_LABEL');
		try
		{
			$result = $update();
			$release = (string) $result['release'];
			if ($result['skipped'] ?? false)
			{
				$this->logTask(Text::sprintf('PLG_TASK_PUNGAANALYTICS_CURRENT', $label, $release));
			}
			else
			{
				$this->logTask(Text::sprintf('PLG_TASK_PUNGAANALYTICS_UPDATED', $label, $release, (int) $result['ipv4_count'], (int) $result['ipv6_count']));
				if ($release !== gmdate('Y-m'))
				{
					$this->logTask(Text::sprintf('PLG_TASK_PUNGAANALYTICS_FALLBACK', $release), 'warning');
				}
			}
			return Status::OK;
		}
		catch (\Throwable $exception)
		{
			$this->logTask(Text::sprintf('PLG_TASK_PUNGAANALYTICS_FAILED', $label, $exception->getMessage()), 'error');
			return Status::KNOCKOUT;
		}
	}
}
