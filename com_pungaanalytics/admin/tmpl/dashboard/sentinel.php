<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Punga\Component\PungaAnalytics\Administrator\Service\SentinelIntegration;

\defined('_JEXEC') or die;

$sentinelStats = SentinelIntegration::statistics((string) $this->range);
if ($sentinelStats === null)
{
    return;
}
?>
<section class="pa-panel pa-panel--wide mb-3">
    <header class="pa-panel__header"><h3><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_TITLE'); ?></h3><a class="pa-view-all" href="<?php echo Route::_('index.php?option=com_pungasentinel'); ?>">Punga Sentinel</a></header>
    <div class="pa-panel__body">
        <?php if (!SentinelIntegration::active()) : ?><p class="alert alert-warning"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_INACTIVE'); ?></p><?php endif; ?>
        <p><strong><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_BLOCKED'); ?>:</strong> <?php echo $number($sentinelStats['blocked']); ?> &nbsp; <strong><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_WOULD_BLOCK'); ?>:</strong> <?php echo $number($sentinelStats['would_block']); ?></p>
        <p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_NOTE'); ?></p>
        <?php if ($activeDashboardView === 'quality' && $sentinelStats['rows'] !== []) : ?>
        <div class="table-responsive"><table class="table pa-table mb-0"><thead><tr><th><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_TITLE'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_BOT'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_ASN'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_REASON'); ?></th><th class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_CSV_COUNT'); ?></th></tr></thead><tbody>
        <?php foreach ($sentinelStats['rows'] as $row) : ?><tr><td><?php echo Text::_($row->outcome === 'blocked' ? 'COM_PUNGAANALYTICS_SENTINEL_BLOCKED' : 'COM_PUNGAANALYTICS_SENTINEL_WOULD_BLOCK'); ?></td><td><?php echo $escape($row->bot ?: '—'); ?></td><td><?php echo $row->asn ? 'AS' . (int) $row->asn : '—'; ?></td><td><?php echo $escape($row->reason); ?></td><td class="text-end"><?php echo $number($row->requests); ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </div>
</section>
