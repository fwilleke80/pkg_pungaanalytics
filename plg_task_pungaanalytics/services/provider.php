<?php

declare(strict_types=1);

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Punga\Plugin\Task\PungaAnalytics\Extension\PungaAnalytics;

\defined('_JEXEC') or die;

return new class implements ServiceProviderInterface
{
	/**
	 * Registers the scheduled task plugin.
	 *
	 * @param Container $container Dependency injection container.
	 *
	 * @return void
	 */
	public function register(Container $container): void
	{
		$container->set(
			PluginInterface::class,
			static function (Container $container): PluginInterface
			{
				$plugin = new PungaAnalytics(
					(array) PluginHelper::getPlugin('task', 'pungaanalytics')
				);
				$plugin->setApplication(Factory::getApplication());

				return $plugin;
			}
		);
	}
};
