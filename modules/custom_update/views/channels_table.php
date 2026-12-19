<?php defined('BASEPATH') or exit('No direct script access allowed');

$statusClasses = [
    'update_available' => 'warning',
    'up_to_date'       => 'success',
    'no_package'       => 'info',
    'error'            => 'danger',
];
$total = count($custom_update_channels);
?>
<?php if ($total === 0) { ?>
<div class="alert alert-warning"><?= _l('custom_update_channels_none'); ?></div>
<?php return; } ?>
<div class="table-responsive">
    <table class="table table-condensed custom-update-channels-table">
        <thead>
            <tr>
                <th>#</th>
                <th><?= _l('custom_update_channel_name'); ?></th>
                <th><?= _l('custom_update_channel_type'); ?></th>
                <th><?= _l('custom_update_channel_source'); ?></th>
                <th><?= _l('custom_update_channel_status'); ?></th>
                <th><?= _l('custom_update_channel_last_check'); ?></th>
                <th class="text-right"><?= _l('custom_update_channel_actions'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($custom_update_channels as $index => $channel) {
            $config  = Custom_update_channel_factory::decodeConfig($channel['config']);
            $allowedDownloadHosts = is_array($config['allowed_download_hosts'] ?? null)
                ? array_diff($config['allowed_download_hosts'], Custom_update_github_provider::DEFAULT_DOWNLOAD_HOSTS)
                : [];
            $enabled = (int) $channel['enabled'] === 1;
            $status  = $channel['last_status'];
            $result  = $channel['last_result'] ? json_decode($channel['last_result'], true) : null;
            $isUpdate = $enabled && $status === 'update_available' && is_array($result);
            $available = 0;
            foreach (is_array($result['offers'] ?? null) ? $result['offers'] : [] as $offer) {
                $available += empty($offer['blocked']) ? 1 : 0;
            }
            $skipped = is_array($result['skipped'] ?? null) ? count($result['skipped']) : 0;
            $statusTitle = $status === 'error' ? (string) $channel['last_message'] : ($skipped > 0 ? sprintf(_l('custom_update_channel_skipped_title'), $skipped) : '');
            ?>
            <tr class="custom-update-channel-row<?= $enabled ? '' : ' text-muted'; ?>"
                data-id="<?= (int) $channel['id']; ?>"
                data-name="<?= html_escape($channel['name']); ?>"
                data-type="<?= html_escape($channel['type']); ?>"
                data-owner="<?= html_escape($config['owner'] ?? ''); ?>"
                data-repo="<?= html_escape($config['repo'] ?? ''); ?>"
                data-allowed-download-hosts="<?= html_escape(implode("\n", $allowedDownloadHosts)); ?>"
                data-require-checksum="<?= !empty($config['require_checksum']) ? 1 : 0; ?>"
                data-public-key="<?= html_escape($config['public_key'] ?? ''); ?>"
                data-url="<?= html_escape($config['url'] ?? ''); ?>"
                data-enabled="<?= $enabled ? 1 : 0; ?>">
                <td><?= (int) ($index + 1); ?></td>
                <td><?= html_escape($channel['name']); ?>
                    <?php if (!empty($config['public_key'])) { ?>
                        <i class="fa-solid fa-shield-halved text-success" title="<?= _l('custom_update_channel_signed'); ?>"></i>
                    <?php } elseif (!empty($config['require_checksum'])) { ?>
                        <i class="fa-solid fa-hashtag text-info" title="<?= _l('custom_update_channel_checksum_required'); ?>"></i>
                    <?php } ?>
                    <?php if (!empty($channel['owner_module'])) { ?>
                        <br><small class="text-muted"><?= html_escape(_l('custom_update_channel_added_by', $channel['owner_module'])); ?><?php
                        if (!get_instance()->app_modules->get($channel['owner_module'])) { ?> <?= _l('custom_update_channel_owner_missing'); ?><?php } ?></small>
                    <?php } ?>
                </td>
                <td><?= nl2br(html_escape(preg_replace('/\s+\(/', "\n(", _l('custom_update_channel_type_' . $channel['type']), 1)), false); ?></td>
                <td><?= html_escape(Custom_update_channel_factory::sourceLabel($channel['type'], $config)); ?></td>
                <td>
                    <?php if (!$enabled) { ?>
                        <span class="label label-default"><?= _l('custom_update_channel_disabled'); ?></span>
                    <?php } elseif ($status) { ?>
                        <span class="label label-<?= $statusClasses[$status] ?? 'default'; ?>"
                            <?= $statusTitle !== '' ? 'title="' . html_escape($statusTitle) . '"' : ''; ?>>
                            <?= $status === 'update_available' && $available > 1 ? html_escape(sprintf(_l('custom_update_channel_status_updates_available'), $available)) : _l('custom_update_channel_status_' . $status); ?>
                        </span>
                    <?php } else { ?>
                        <span class="label label-default"><?= _l('custom_update_channel_never'); ?></span>
                    <?php } ?>
                </td>
                <td><?= $channel['last_checked_at'] ? _dt($channel['last_checked_at']) : '-'; ?></td>
                <td class="text-right text-nowrap custom-update-actions">
                    <?php if ($isUpdate) { ?>
                        <a href="#" class="btn btn-success btn-xs custom-update-channel-select" title="<?= _l('custom_update_channel_select'); ?>"><i class="fa-solid fa-download"></i></a>
                    <?php } ?>
                    <a href="#" class="btn btn-default btn-xs custom-update-channel-check<?= $enabled ? '' : ' disabled'; ?>" title="<?= _l('custom_update_check_updates'); ?>"><i class="fa-solid fa-rotate"></i></a>
                    <a href="#" class="btn btn-default btn-xs custom-update-channel-edit" title="<?= _l('custom_update_channel_edit'); ?>"><i class="fa-regular fa-pen-to-square"></i></a>
                    <a href="#" class="btn btn-default btn-xs custom-update-channel-move<?= $index === 0 ? ' disabled' : ''; ?>" data-direction="up" title="<?= _l('custom_update_channel_move_up'); ?>"><i class="fa-solid fa-arrow-up"></i></a>
                    <a href="#" class="btn btn-default btn-xs custom-update-channel-move<?= $index === $total - 1 ? ' disabled' : ''; ?>" data-direction="down" title="<?= _l('custom_update_channel_move_down'); ?>"><i class="fa-solid fa-arrow-down"></i></a>
                    <a href="#" class="btn btn-default btn-xs custom-update-channel-toggle" title="<?= _l($enabled ? 'custom_update_channel_disable' : 'custom_update_channel_enable'); ?>"><i class="fa-solid <?= $enabled ? 'fa-toggle-on' : 'fa-toggle-off'; ?>"></i></a>
                    <a href="#" class="btn btn-danger btn-xs custom-update-channel-delete" title="<?= _l('delete'); ?>"><i class="fa-regular fa-trash-can"></i></a>
                </td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
