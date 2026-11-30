<?php

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

$loginLabel = static fn(string $key): string => Text::_('COM_PUNGAANALYTICS_LOGIN_' . strtoupper($key));
?>
<?php foreach (['loginRows' => 'RECENT', 'loginDays' => 'DAILY'] as $list => $heading) : ?>
<section class="pa-panel mb-3">
	<header class="pa-panel__header"><h3><?php echo $loginLabel($heading); ?></h3></header>
	<div class="pa-panel__body table-responsive">
	<?php if (!$this->data[$list]) : ?>
		<p><?php echo Text::_('COM_PUNGAANALYTICS_NO_DATA'); ?></p>
	<?php else : ?>
	<table class="table pa-table">
		<thead><tr>
			<th><?php echo $loginLabel($list === 'loginRows' ? 'TIME' : 'DATE'); ?></th>
			<th><?php echo $loginLabel('CLIENT'); ?></th><th><?php echo $loginLabel('OUTCOME'); ?></th>
			<?php if ($list === 'loginRows') : ?>
				<th><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_COUNTRY'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_NETWORK'); ?></th>
			<?php else : ?><th><?php echo Text::_('COM_PUNGAANALYTICS_CSV_COUNT'); ?></th><?php endif; ?>
		</tr></thead>
		<tbody>
		<?php foreach ($this->data[$list] as $row) : ?>
			<tr>
				<td><?php echo $escape($list === 'loginRows' ? $formatUtcTimestamp($row->visited_at) : $row->visit_date); ?></td>
				<td><?php echo $escape($loginLabel($row->client)); ?></td><td><?php echo $escape($loginLabel($row->outcome)); ?></td>
				<?php if ($list === 'loginRows') : ?>
					<td><?php echo $countryLabel($row->country_code); ?></td>
					<td><?php echo $row->asn_number ? 'AS' . (int) $row->asn_number . ' ' . $escape($row->organization) : Text::_('COM_PUNGAANALYTICS_UNKNOWN'); ?></td>
				<?php else : ?><td><?php echo $number($row->attempts); ?></td><?php endif; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>
	<?php if ($list === 'loginRows') : ?>
		<?php foreach ([-50 => 'JPREVIOUS', 50 => 'JNEXT'] as $step => $label) : ?>
			<?php if ($step < 0 ? $this->data['loginStart'] > 0 : $this->data['loginMore']) : ?>
				<a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_pungaanalytics&dashboardview=logins&days=' . rawurlencode($selectedRange) . '&loginstart=' . max(0, $this->data['loginStart'] + $step)); ?>"><?php echo Text::_($label); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
	</div>
</section>
<?php endforeach; ?>
