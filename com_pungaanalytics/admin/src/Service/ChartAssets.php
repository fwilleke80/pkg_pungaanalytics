<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

use Joomla\CMS\WebAsset\WebAssetManager;

\defined('_JEXEC') or die;

/**
 * Registers shared SVG chart interactions with the available Joomla core assets.
 */
final class ChartAssets
{
	/**
	 * Load Joomla's tooltip provider only when registered. The combined popover
	 * module exposes both Bootstrap Popover and Tooltip. Native SVG titles
	 * remain available when neither asset is registered.
	 *
	 * @param WebAssetManager $assets Administrator document asset manager.
	 * @return void
	 */
	public static function register(WebAssetManager $assets): void
	{
		$dependencies = [];
		foreach (['bootstrap.popover', 'bootstrap.tooltip'] as $candidate)
		{
			if ($assets->assetExists('script', $candidate))
			{
				$dependencies[] = $candidate;
				break;
			}
		}

		$assets->registerAndUseScript(
			'com_pungaanalytics.chart-interaction.0.15.4',
			'com_pungaanalytics/chart-interaction-0.15.4.js',
			['version' => '0.15.4'],
			['defer' => true],
			$dependencies
		);
	}
}
