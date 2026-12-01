<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Punga\Component\PungaAnalytics\Administrator\Service\AsnDatabaseService;
use Punga\Component\PungaAnalytics\Administrator\Service\SentinelIntegration;

\defined('_JEXEC') or die;

$sentinelDashboard = $activeDashboardView === 'overview';
$sentinelStats = SentinelIntegration::statistics((string) $this->range, $sentinelDashboard);
if ($sentinelStats === null)
{
    return;
}
$sentinelMode = SentinelIntegration::mode();
$sentinelNote = Text::_('COM_PUNGAANALYTICS_SENTINEL_SUMMARY_NOTE');
?>
<section class="pa-panel pa-panel--wide mb-3 pa-sentinel">
    <header class="pa-panel__header">
        <h3><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_TITLE'); ?></h3>
        <div class="pa-panel__tools">
            <?php if ($sentinelDashboard) : ?>
                <details class="pa-sentinel-info">
                    <summary title="<?php echo $escape($sentinelNote); ?>"><span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_INFO'); ?></span></summary>
                    <div class="pa-sentinel-info__text"><?php echo $escape($sentinelNote); ?></div>
                </details>
            <?php endif; ?>
            <a class="pa-view-all" href="<?php echo Route::_('index.php?option=com_pungasentinel'); ?>"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_OPEN'); ?></a>
        </div>
    </header>
    <div class="pa-panel__body">
        <?php if ($sentinelMode === 'off') : ?>
            <p class="alert alert-warning"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_INACTIVE'); ?></p>
        <?php endif; ?>
        <?php if ($sentinelDashboard) : ?>
            <p class="pa-sentinel-status"><span class="icon-<?php echo $sentinelMode === 'enforce' ? 'shield' : ($sentinelMode === 'observe' ? 'eye' : 'warning'); ?>" aria-hidden="true"></span> <strong><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_MODE_' . strtoupper($sentinelMode)); ?></strong></p>
            <div class="pa-summary-metrics mb-3">
                <?php foreach (['blocked' => 'BLOCKED', 'would_block' => 'WOULD_BLOCK', 'networks' => 'NETWORK_COUNT', 'bots' => 'BOT_COUNT'] as $key => $label) : ?>
                    <div class="pa-summary-metric">
                        <span class="pa-summary-metric__label"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_' . $label); ?></span>
                        <strong><?php echo $number($sentinelStats[$key]); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php require __DIR__ . '/sentinelchart.php'; ?>
            <div class="pa-grid mt-3">
                <?php $asnService = new AsnDatabaseService(); ?>
                <?php foreach (['top_bots' => 'TOP_BOTS', 'top_networks' => 'TOP_NETWORKS', 'reasons' => 'REASONS'] as $key => $label) : ?>
                    <?php $rankingRows = $sentinelStats[$key]; $rankingMax = max(1, (int) ($rankingRows[0]['requests'] ?? 0)); ?>
                    <section class="pa-panel<?php echo $key === 'reasons' ? ' pa-panel--wide' : ''; ?>">
                        <header class="pa-panel__header"><h3><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_' . $label); ?></h3></header>
                        <div class="pa-panel__body">
                            <?php if ($rankingRows === []) : ?><div class="pa-empty"><?php echo Text::_('COM_PUNGAANALYTICS_NO_DATA'); ?></div><?php else : ?>
                                <ul class="pa-sentinel-ranking">
                                    <?php foreach ($rankingRows as $row) :
                                        $name = (string) $row['label'];
                                        if ($key === 'top_networks')
                                        {
                                            $asn = (int) $row['label'];
                                            $organization = $asnService->getOrganization($asn);
                                            $name = 'AS' . $asn . ($organization !== '' ? ' · ' . $organization : '');
                                        }
                                        elseif ($key === 'reasons')
                                        {
                                            $name = SentinelIntegration::reasonLabel($name);
                                        }
                                        $count = (int) $row['requests'];
                                    ?>
                                        <li><div class="pa-sentinel-ranking__label"><span class="text-break"><?php echo $escape($name); ?></span><strong><?php echo $number($count); ?></strong></div>
                                        <meter class="pa-sentinel-ranking__meter" min="0" max="<?php echo $rankingMax; ?>" value="<?php echo $count; ?>" aria-label="<?php echo $escape($name . ': ' . $number($count)); ?>"></meter></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php else : ?>
            <p><strong><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_BLOCKED'); ?>:</strong> <?php echo $number($sentinelStats['blocked']); ?> &nbsp; <strong><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_WOULD_BLOCK'); ?>:</strong> <?php echo $number($sentinelStats['would_block']); ?></p>
            <p class="pa-panel-note"><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_NOTE'); ?></p>
            <?php if ($sentinelStats['rows'] !== []) : ?>
                <div class="table-responsive"><table class="table pa-table mb-0"><thead><tr><th><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_OUTCOME'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_TABLE_BOT'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_ASN'); ?></th><th><?php echo Text::_('COM_PUNGAANALYTICS_SENTINEL_REASON'); ?></th><th class="text-end"><?php echo Text::_('COM_PUNGAANALYTICS_CSV_COUNT'); ?></th></tr></thead><tbody>
                <?php foreach ($sentinelStats['rows'] as $row) : ?><tr><td><?php echo Text::_($row->outcome === 'blocked' ? 'COM_PUNGAANALYTICS_SENTINEL_BLOCKED' : 'COM_PUNGAANALYTICS_SENTINEL_WOULD_BLOCK'); ?></td><td><?php echo $escape($row->bot ?: '—'); ?></td><td><?php echo $row->asn ? 'AS' . (int) $row->asn : '—'; ?></td><td><?php echo $escape(SentinelIntegration::reasonLabel((string) $row->reason)); ?></td><td class="text-end"><?php echo $number($row->requests); ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
