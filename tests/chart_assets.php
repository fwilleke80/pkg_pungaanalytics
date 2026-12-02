<?php
/** Regression test for chart asset registration on different Joomla registries. */
declare(strict_types=1);
namespace Joomla\CMS\WebAsset
{
    class WebAssetManager
    {
        public array $registered = [];

        public function __construct(private array $available) {}

        public function assetExists(string $type, string $name): bool
        {
            return $type === 'script' && in_array($name, $this->available, true);
        }

        public function registerAndUseScript(string $name, string $uri, array $options, array $attributes, array $dependencies): void
        {
            foreach ($dependencies as $dependency)
            {
                if (!$this->assetExists('script', $dependency))
                {
                    throw new \RuntimeException('Unsatisfied dependency ' . $dependency);
                }
            }
            $this->registered = compact('name', 'uri', 'options', 'attributes', 'dependencies');
        }
    }
}
namespace
{
    use Joomla\CMS\WebAsset\WebAssetManager;
    use Punga\Component\PungaAnalytics\Administrator\Service\ChartAssets;

    define('_JEXEC', 1);
    require __DIR__ . '/../com_pungaanalytics/admin/src/Service/ChartAssets.php';

    foreach ([
        'Combined Joomla provider' => [['bootstrap.popover'], ['bootstrap.popover']],
        'Separate tooltip provider' => [['bootstrap.tooltip'], ['bootstrap.tooltip']],
        'Both providers' => [['bootstrap.tooltip', 'bootstrap.popover'], ['bootstrap.popover']],
        'Neither provider' => [['bootstrap.modal'], []],
        'Empty registry' => [[], []],
    ] as $label => [$available, $expected])
    {
        $assets = new WebAssetManager($available);
        ChartAssets::register($assets);
        if ($assets->registered['dependencies'] !== $expected
            || $assets->registered['attributes'] !== ['defer' => true]
            || !is_file(__DIR__ . '/../com_pungaanalytics/media/js/' . basename($assets->registered['uri'])))
        {
            throw new RuntimeException('FAIL: ' . $label);
        }
        echo 'PASS: ' . $label . PHP_EOL;
    }
}
