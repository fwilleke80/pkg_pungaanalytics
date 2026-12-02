<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

$sentinelTrend = $sentinelStats['trend'];
$sentinelGranularity = $sentinelStats['granularity'];
$sentinelChartTitle = Text::_('COM_PUNGAANALYTICS_SENTINEL_ACTIVITY_' . strtoupper($sentinelGranularity));
$sentinelSeriesLabels = ['blocked' => Text::_('COM_PUNGAANALYTICS_SENTINEL_BLOCKED'), 'would_block' => Text::_('COM_PUNGAANALYTICS_SENTINEL_WOULD_BLOCK')];
$sentinelPeak = 1;
foreach ($sentinelTrend as $period => $values)
{
    $sentinelPeak = max($sentinelPeak, $values['blocked'], $values['would_block']);
}
$sentinelWidth = 1000;
$sentinelLeft = 76;
$sentinelRight = 30;
$sentinelTop = 12;
$sentinelHeight = 140;
$sentinelGroupWidth = ($sentinelWidth - $sentinelLeft - $sentinelRight) / max(1, count($sentinelTrend));
$sentinelBarWidth = min(38, $sentinelGroupWidth * .4);
$sentinelTickInterval = max(1, (int) ceil(count($sentinelTrend) / 8));
$sentinelFormat = static fn(string $period): string => match ($sentinelGranularity)
{
    'hour' => substr($period, 5, 11),
    'month' => substr($period, 0, 7),
    default => substr($period, 0, 10),
};
$svgNumber = static fn(float $value): string => number_format($value, 2, '.', '');
?>
<section class="pa-panel pa-sentinel-chart">
    <header class="pa-panel__header"><h3><?php echo $escape($sentinelChartTitle); ?></h3></header>
    <div class="pa-panel__body">
        <div class="pa-chart-legend">
            <?php foreach ($sentinelSeriesLabels as $key => $label) : ?>
                <span><span class="pa-sentinel-swatch pa-sentinel-<?php echo $key; ?>" aria-hidden="true"></span> <?php echo $escape($label); ?></span>
            <?php endforeach; ?>
        </div>
        <?php if ($sentinelStats['blocked'] + $sentinelStats['would_block'] === 0) : ?>
            <p class="pa-empty"><?php echo Text::_('COM_PUNGAANALYTICS_NO_DATA'); ?></p>
        <?php else : ?>
            <div class="pa-chart-scroll">
                <svg class="pa-sentinel-chart__svg" viewBox="0 0 <?php echo $sentinelWidth; ?> 190" role="group" aria-label="<?php echo $escape($sentinelChartTitle); ?>">
                    <?php for ($line = 0; $line <= 4; $line++) : $y = $sentinelTop + $sentinelHeight * $line / 4; ?>
                        <line class="pa-chart-gridline" x1="<?php echo $sentinelLeft; ?>" x2="<?php echo $sentinelWidth - $sentinelRight; ?>" y1="<?php echo $y; ?>" y2="<?php echo $y; ?>"/>
                        <text class="pa-chart-axis-label" x="<?php echo $sentinelLeft - 7; ?>" y="<?php echo $y + 4; ?>" text-anchor="end"><?php echo $number((int) round($sentinelPeak * (4 - $line) / 4)); ?></text>
                    <?php endfor; ?>
                    <?php $index = 0; foreach ($sentinelTrend as $period => $values) :
                        $center = $sentinelLeft + ($index + .5) * $sentinelGroupWidth;
                        foreach (array_keys($sentinelSeriesLabels) as $seriesIndex => $key) :
                            $value = $values[$key];
                            $height = $value > 0 ? max(.7, $value / $sentinelPeak * $sentinelHeight) : 0;
                            $x = $center + ($seriesIndex - 1) * $sentinelBarWidth;
                    ?>
                        <rect class="pa-chart-datum pa-sentinel-<?php echo $key; ?>" role="img"<?php echo $value > 0 ? ' tabindex="0"' : ''; ?> x="<?php echo $svgNumber($x); ?>" y="<?php echo $svgNumber($sentinelTop + $sentinelHeight - $height); ?>" width="<?php echo $svgNumber($sentinelBarWidth); ?>" height="<?php echo $svgNumber($height); ?>"><title><?php echo $escape($period . ' UTC · ' . $sentinelSeriesLabels[$key] . ': ' . $number($value)); ?></title></rect>
                        <?php endforeach; ?>
                        <?php if ($index % $sentinelTickInterval === 0) : ?>
                            <text class="pa-chart-date-label" x="<?php echo $svgNumber($center); ?>" y="172" text-anchor="middle"><?php echo $escape($sentinelFormat($period)); ?></text>
                        <?php endif; $index++; endforeach; ?>
                </svg>
            </div>
            <details class="mt-2">
                <summary><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_CHART_DATA'); ?></summary>
                <div class="table-responsive"><table class="table pa-table mb-0"><thead><tr><th scope="col"><?php echo Text::_('COM_PUNGAANALYTICS_PERIOD'); ?> (UTC)</th><th scope="col" class="text-end"><?php echo $escape($sentinelSeriesLabels['blocked']); ?></th><th scope="col" class="text-end"><?php echo $escape($sentinelSeriesLabels['would_block']); ?></th></tr></thead><tbody>
                    <?php foreach ($sentinelTrend as $period => $values) : ?><tr><th scope="row"><?php echo $escape($period); ?></th><td class="text-end"><?php echo $number($values['blocked']); ?></td><td class="text-end"><?php echo $number($values['would_block']); ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            </details>
        <?php endif; ?>
    </div>
</section>
