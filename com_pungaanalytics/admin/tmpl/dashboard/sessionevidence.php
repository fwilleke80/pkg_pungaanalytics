<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Punga\Component\PungaAnalytics\Administrator\Service\InteractionEvidence;

\defined('_JEXEC') or die;

/** @var array $evidenceRows Rows from the retained-session diagnostic. */
?>
<p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_SESSION_EVIDENCE_NOTE'); ?></p>
<?php if ($evidenceRows === []) : ?>
	<div class="pa-empty"><?php echo Text::_('COM_PUNGAANALYTICS_NO_DATA'); ?></div>
<?php else : ?>
<div class="table-responsive">
<table class="table pa-table mb-0" id="pa-report-table">
	<thead><tr>
		<?php echo $evidenceHeading('date', Text::_('COM_PUNGAANALYTICS_DATE'), 'desc'); ?>
		<th><?php echo Text::_('COM_PUNGAANALYTICS_ASN'); ?></th>
		<?php echo $evidenceHeading('pageviews', Text::_('COM_PUNGAANALYTICS_PAGEVIEWS'), 'desc', 'text-end'); ?>
		<?php echo $evidenceHeading('engagement', Text::_('COM_PUNGAANALYTICS_ENGAGEMENT_EVENTS'), 'desc', 'text-end'); ?>
		<?php echo $evidenceHeading('raw', Text::_('COM_PUNGAANALYTICS_RAW_SCORE'), 'desc', 'text-end'); ?>
		<?php echo $evidenceHeading('human', Text::_('COM_PUNGAANALYTICS_HUMAN_SCORE'), 'desc', 'text-end'); ?>
		<?php echo $evidenceHeading('score', Text::_('COM_PUNGAANALYTICS_EFFECTIVE_SCORE'), 'desc', 'text-end'); ?>
		<th><?php echo Text::_('COM_PUNGAANALYTICS_CLASSIFICATION'); ?></th>
		<th><?php echo Text::_('COM_PUNGAANALYTICS_AUTOMATION_SIGNALS'); ?></th>
		<th><?php echo Text::_('COM_PUNGAANALYTICS_POSITIVE_SIGNALS'); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ($evidenceRows as $row) : ?>
		<?php $evaluated = (int) $row->session_start_id > 0; ?>
		<tr>
			<td class="text-nowrap"><?php echo $escape($row->visit_date); ?><div class="small text-muted"><?php echo $escape(substr((string) $row->first_seen, 11, 8)); ?> UTC</div></td>
			<td class="text-break"><?php echo (int) $row->asn_number ? 'AS' . (int) $row->asn_number : '—'; ?><div class="small text-muted"><?php echo $escape($row->organization); ?></div></td>
			<td class="text-end"><?php echo $number($row->pageviews); ?></td>
			<td class="text-end"><?php echo $number($row->engagement_events); ?></td>
			<td class="text-end"><?php echo $evaluated ? (int) $row->automation_raw_score : '—'; ?></td>
			<td class="text-end"><?php echo $evaluated ? (int) $row->human_score : '—'; ?></td>
			<td class="text-end"><?php echo (int) $row->automation_score; ?></td>
			<td><?php echo Text::_(InteractionEvidence::classificationKey($row)); ?></td>
			<td class="text-break"><?php echo $escape($automationSignalLabel((string) $row->automation_reason) ?: '—'); ?></td>
			<td class="text-break"><?php echo $escape(strtr((string) $row->human_reason, [
				'diverse_interactions' => Text::_('COM_PUNGAANALYTICS_DIVERSE_INTERACTIONS'),
				'plausible_navigation' => Text::_('COM_PUNGAANALYTICS_PLAUSIBLE_NAVIGATION'),
				'additional_types' => Text::_('COM_PUNGAANALYTICS_ADDITIONAL_TYPES'),
			]) ?: '—'); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
<?php endif; ?>
