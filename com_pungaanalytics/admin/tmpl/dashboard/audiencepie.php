<?php

declare(strict_types=1);

\defined('_JEXEC') or die;

$pieTotal = array_sum(array_map(static fn(object $row): int => (int) $row->count, $rows));
$pieOffset = 0.0;
?>
<div class="pa-pie-wrap">
	<div class="pa-pie-chart">
		<svg width="200" height="200" viewBox="0 0 120 120" role="group" aria-label="<?php echo $escape($title); ?>">
			<circle class="pa-pie-chart__track" cx="60" cy="60" r="30" pathLength="100"></circle>
			<?php foreach ($rows as $rowIndex => $row) :
				$piePercentage = $pieTotal > 0 ? (((int) $row->count / $pieTotal) * 100.0) : 0.0;
				$rowLabel = $isCountry ? $countryName((string) $row->label) : (string) $row->label;
			?>
				<?php if ($piePercentage > 0.0) :
					// Real sector paths give each slice its own painted hit area and bounding box.
					$pieTip = $rowLabel . ': ' . $number($row->count) . ' (' . number_format($piePercentage, 1) . '%)';
					$pieFill = $piePalette[$rowIndex % \count($piePalette)];
					$pieStart = deg2rad($pieOffset * 3.6 - 90.0);
					$pieEnd = deg2rad(($pieOffset + $piePercentage) * 3.6 - 90.0);
					$piePoint = static fn(float $angle): string => number_format(60.0 + 60.0 * cos($angle), 8, '.', '') . ' ' . number_format(60.0 + 60.0 * sin($angle), 8, '.', '');
				?>
					<?php if ($piePercentage >= 100.0) : ?>
						<circle class="pa-chart-datum" role="img" tabindex="0" cx="60" cy="60" r="60" fill="<?php echo $escape($pieFill); ?>"><title><?php echo $escape($pieTip); ?></title></circle>
					<?php else : ?>
						<path class="pa-chart-datum" role="img" tabindex="0" fill="<?php echo $escape($pieFill); ?>" d="M 60 60 L <?php echo $piePoint($pieStart); ?> A 60 60 0 <?php echo $piePercentage > 50.0 ? 1 : 0; ?> 1 <?php echo $piePoint($pieEnd); ?> Z"><title><?php echo $escape($pieTip); ?></title></path>
					<?php endif; ?>
				<?php endif; ?>
			<?php
				$pieOffset += $piePercentage;
			endforeach;
			?>
		</svg>
	</div>
	<ul class="pa-pie-legend">
		<?php foreach ($rows as $rowIndex => $row) :
			$piePercentage = $pieTotal > 0 ? (((int) $row->count / $pieTotal) * 100.0) : 0.0;
			$pieColor = $piePalette[$rowIndex % \count($piePalette)];
			$rowLabel = $isCountry ? $countryName((string) $row->label) : (string) $row->label;
		?>
			<li>
				<svg class="pa-pie-legend__swatch" width="11" height="11" viewBox="0 0 11 11" aria-hidden="true" focusable="false">
					<circle cx="5.5" cy="5.5" r="5" fill="<?php echo $escape($pieColor); ?>"></circle>
				</svg>
				<span><?php echo $escape($rowLabel); ?></span>
				<strong><?php echo number_format($piePercentage, 1); ?>%</strong>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
