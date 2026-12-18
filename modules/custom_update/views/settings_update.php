<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>

<hr />
<div id="custom_update_channel_wrapper">
    <h4 class="bold">
        <?= _l('custom_update_channel_title'); ?>
    </h4>
    <p class="text-muted">
        <?= _l('custom_update_channel_description'); ?>
    </p>

    <div class="mtop10 mbot10">
        <a href="#" class="btn btn-primary btn-sm" id="custom_update_channel_add_btn">
            <i class="fa-solid fa-plus"></i> <?= _l('custom_update_channel_add'); ?>
        </a>
        <a href="#" class="btn btn-default btn-sm" id="custom_update_check_all_btn">
            <i class="fa-solid fa-rotate"></i> <?= _l('custom_update_check_all'); ?>
        </a>
    </div>
    <div id="custom_update_channels_container">
        <?php get_instance()->load->view('custom_update/channels_table', ['custom_update_channels' => $custom_update_channels]); ?>
    </div>
    <?= form_hidden('custom_update_channel_id', ''); ?>

    <div class="text-center mtop10">
        <a href="#" class="btn btn-success disabled" id="custom_update_remote_btn">
            <?= _l('custom_update_apply_remote'); ?>
        </a>
    </div>

    <div id="custom_update_remote_messages" class="mtop15"></div>
    <div id="custom_update_offer_notice"></div>
    <div id="custom_update_user_agent_warning" class="mtop15" aria-live="polite" aria-atomic="true"></div>
    <div id="custom_update_remote_additional_data" class="mtop15"></div>
</div>

<div class="modal fade" id="custom_update_channel_modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="custom_update_channel_modal_title"><?= _l('custom_update_channel_add'); ?></h4>
            </div>
            <div class="modal-body">
                <input type="hidden" id="custom_update_channel_form_id" value="0">
                <div id="custom_update_channel_form_messages"></div>
                <div class="form-group">
                    <label for="custom_update_channel_form_name"><?= _l('custom_update_channel_name'); ?></label>
                    <input type="text" class="form-control" id="custom_update_channel_form_name" maxlength="100" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="custom_update_channel_form_type"><?= _l('custom_update_channel_type'); ?></label>
                    <select class="form-control" id="custom_update_channel_form_type">
                        <?php foreach (Custom_update_channel_factory::types() as $typeKey => $typeLabel) { ?>
                            <option value="<?= html_escape($typeKey); ?>"><?= _l($typeLabel); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="custom-update-fields custom-update-fields-http" style="display:none;">
                    <div class="form-group">
                        <label for="custom_update_channel_form_url"><?= _l('custom_update_channel_url'); ?></label>
                        <input type="url" class="form-control" id="custom_update_channel_form_url" autocomplete="off" placeholder="https://updates.example.com/perfex">
                        <p class="text-muted mtop5"><?= _l('custom_update_channel_url_help'); ?></p>
                    </div>
                </div>
                <div class="custom-update-fields custom-update-fields-license" style="display:none;">
                    <div class="form-group">
                        <label for="custom_update_channel_form_code"><?= _l('custom_update_channel_purchase_code'); ?></label>
                        <input type="password" class="form-control" id="custom_update_channel_form_code" autocomplete="new-password">
                        <p class="text-muted mtop5" id="custom_update_channel_form_code_help"><?= _l('custom_update_channel_purchase_code_help'); ?></p>
                    </div>
                </div>
                <div class="row custom-update-fields custom-update-fields-github">
                    <div class="col-md-6 form-group">
                        <label for="custom_update_channel_form_owner"><?= _l('custom_update_github_owner'); ?></label>
                        <input type="text" class="form-control" id="custom_update_channel_form_owner" autocomplete="off" placeholder="antwal">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="custom_update_channel_form_repo"><?= _l('custom_update_github_repo'); ?></label>
                        <input type="text" class="form-control" id="custom_update_channel_form_repo" autocomplete="off" placeholder="perfex-crm-updates">
                    </div>
                </div>
                <div class="form-group custom-update-fields custom-update-fields-github">
                    <label for="custom_update_channel_form_allowed_download_hosts"><?= _l('custom_update_channel_allowed_download_hosts'); ?></label>
                    <textarea class="form-control" id="custom_update_channel_form_allowed_download_hosts" rows="3" autocomplete="off"></textarea>
                    <p class="text-muted mtop5"><?= _l('custom_update_channel_allowed_download_hosts_help'); ?></p>
                </div>
                <div class="checkbox checkbox-info">
                    <input type="checkbox" id="custom_update_channel_form_checksum">
                    <label for="custom_update_channel_form_checksum"><?= _l('custom_update_channel_require_checksum'); ?></label>
                </div>
                <div class="form-group">
                    <label for="custom_update_channel_form_pubkey"><?= _l('custom_update_channel_public_key'); ?></label>
                    <input type="text" class="form-control" id="custom_update_channel_form_pubkey" autocomplete="off">
                    <p class="text-muted mtop5"><?= _l('custom_update_channel_public_key_help'); ?></p>
                </div>
                <div class="checkbox checkbox-primary">
                    <input type="checkbox" id="custom_update_channel_form_enabled" checked>
                    <label for="custom_update_channel_form_enabled"><?= _l('custom_update_channel_enabled'); ?></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal"><?= _l('cancel'); ?></button>
                <button type="button" class="btn btn-primary" id="custom_update_channel_form_save"><?= _l('save'); ?></button>
            </div>
        </div>
    </div>
</div>

<?php
$custom_update_js_keys = [
    'custom_update_card_select',
    'custom_update_card_selected',
    'custom_update_channel_add',
    'custom_update_channel_delete_confirm',
    'custom_update_channel_disabled',
    'custom_update_channel_edit',
    'custom_update_channel_save_failed',
    'custom_update_check_all_summary',
    'custom_update_confirm_module_update',
    'custom_update_msg_check_failed',
    'custom_update_msg_check_first',
    'custom_update_msg_no_offers',
    'custom_update_msg_remote_applied',
    'custom_update_msg_remote_failed',
    'custom_update_msg_update_custom_update_first',
    'custom_update_offer_also_offered',
    'custom_update_offer_available_in',
    'custom_update_offer_blocked',
    'custom_update_offer_disabled_title',
    'custom_update_offer_hide_notes',
    'custom_update_offer_show_notes',
    'custom_update_offers_module',
    'custom_update_offers_notes',
    'custom_update_offers_version',
    'custom_update_skipped_title',
    'custom_update_skipped_unattributed',
];
$custom_update_js_text = [];
// Raw lines: _l() runs sprintf() and would strip the %s placeholders the script fills in.
foreach ($custom_update_js_keys as $custom_update_js_key) {
    $custom_update_js_line = get_instance()->lang->line($custom_update_js_key, false);
    $custom_update_js_text[$custom_update_js_key] = is_string($custom_update_js_line) ? $custom_update_js_line : $custom_update_js_key;
}
?>
<script>
    function initCustomUpdateBindings($) {
        var i18n = <?= json_encode($custom_update_js_text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
        var customUpdateModule = <?= json_encode(CUSTOM_UPDATE_MODULE_NAME); ?>;

        function t(key) {
            return Object.prototype.hasOwnProperty.call(i18n, key) ? i18n[key] : key;
        }

        function showMessage(container, type, message) {
            var $message = $('<div></div>').addClass('alert alert-' + type).css('white-space', 'pre-line').text(String(message));
            $(container).empty().append($message);
        }

        function showUserAgentWarning(response) {
            if (response && typeof response.user_agent_warning === 'string' && response.user_agent_warning !== '') {
                showMessage('#custom_update_user_agent_warning', 'warning', response.user_agent_warning);
            }
        }

        function parseError(xhr, fallbackMessage) {
            if (xhr.responseJSON && xhr.responseJSON.message) {
                return xhr.responseJSON.message;
            }

            if (xhr.responseText) {
                try {
                    var parsed = JSON.parse(xhr.responseText);
                    if (parsed.message) {
                        return parsed.message;
                    }
                } catch (e) {}
            }

            return fallbackMessage;
        }

        var applyLabel = $('#custom_update_remote_btn').text();
        var results = {};
        var order = [];
        var selection = null;
        var openNotes = {};

        function esc(value) {
            return String(value === undefined || value === null ? '' : value)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function offersOf(id) {
            var r = results[id];

            return r && r.response && $.isArray(r.response.offers) ? r.response.offers : [];
        }

        function selectableOffers(id) {
            return offersOf(id).filter(function(offer) {
                return !offer.blocked;
            });
        }

        function channelIds() {
            return $container.find('tr[data-id]').map(function() {
                return String($(this).data('id'));
            }).get();
        }

        function priorityOf(id) {
            return channelIds().indexOf(String(id));
        }

        function isSelected(id, offer) {
            return !!selection && String(selection.channel) === String(id)
                && selection.module === offer.module && selection.to === offer.to_version;
        }

        function storeResult(channelId, response, error) {
            var $row = $container.find('tr[data-id="' + channelId + '"]');
            results[channelId] = {
                id: channelId,
                name: String($row.data('name') || ''),
                source: $.trim($row.children().eq(3).text()),
                statusHtml: $row.children().eq(4).html() || '',
                response: response || null,
                error: error || ''
            };

            if (order.indexOf(channelId) === -1) {
                order.push(channelId);
            }
        }

        // A higher-priority channel that also offers the module; the choice stays free (P1).
        function higherPriorityChannel(id, module) {
            var found = '';

            order.forEach(function(other) {
                if (found === '' && String(other) !== String(id) && priorityOf(other) < priorityOf(id)
                    && selectableOffers(other).some(function(offer) { return offer.module === module; })) {
                    found = results[other].name;
                }
            });

            return found;
        }

        // Channels whose installable offers would satisfy an unmet version requirement.
        function requirementSources(reason) {
            if (reason.code !== 'requires_version') {
                return [];
            }

            var names = [];
            order.forEach(function(id) {
                var match = selectableOffers(id).some(function(offer) {
                    return offer.module === reason.module && offer.to_version >= reason.min_version
                        && (!reason.max_version_exclusive || offer.to_version < reason.max_version_exclusive);
                });

                if (match && names.indexOf(results[id].name) === -1) {
                    names.push(results[id].name);
                }
            });

            return names;
        }

        function offerRow(id, offer) {
            var key = id + ':' + offer.module + ':' + offer.to_version;
            var selected = isSelected(id, offer);
            var better = higherPriorityChannel(id, offer.module);
            var module = '<strong>' + esc(offer.module) + '</strong>';
            var version = esc(offer.from_version) + ' <i class="fa-solid fa-arrow-right text-muted"></i> <strong>'
                + (offer.release_url
                    ? '<a href="' + esc(offer.release_url) + '" target="_blank" rel="noopener noreferrer">' + esc(offer.to_version) + '</a>'
                    : esc(offer.to_version)) + '</strong>';
            var action;

            if (!offer.active) {
                module += ' <span class="label label-default" title="' + esc(t('custom_update_offer_disabled_title')) + '">' + esc(t('custom_update_channel_disabled')) + '</span>';
            }

            if (better !== '') {
                module += '<br><small class="text-muted">' + esc(t('custom_update_offer_also_offered').replace('%s', better)) + '</small>';
            }

            (offer.reasons || []).forEach(function(reason) {
                var sources = requirementSources(reason);
                module += '<br><small class="text-muted">' + esc(reason.text)
                    + (sources.length ? ' ' + esc(t('custom_update_offer_available_in').replace('%s', sources.join(', '))) : '')
                    + '</small>';
            });

            (offer.warnings || []).forEach(function(warning) {
                module += '<br><small class="text-warning"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(warning.text) + '</small>';
            });

            if (offer.blocked) {
                action = '<span class="label label-default">' + esc(t('custom_update_offer_blocked')) + '</span>';
            } else if (selected) {
                action = '<span class="label label-success">' + esc(t('custom_update_card_selected')) + '</span>';
            } else {
                action = '<a href="#" class="btn btn-default btn-xs custom-update-offer-select" data-module="' + esc(offer.module)
                    + '" data-to="' + esc(offer.to_version) + '">' + esc(t('custom_update_card_select')) + '</a>';
            }

            var html = '<tr' + (selected ? ' class="info"' : '') + '><td>' + module + '</td><td class="text-nowrap">' + version + '</td><td>'
                + (offer.note_html ? '<a href="#" class="custom-update-offer-note" data-key="' + esc(key) + '">'
                    + (openNotes[key] ? t('custom_update_offer_hide_notes') : t('custom_update_offer_show_notes')) + '</a>' : '')
                + '</td><td class="text-right">' + action + '</td></tr>';

            if (offer.note_html && openNotes[key]) {
                html += '<tr><td colspan="4">' + offer.note_html + '</td></tr>';
            }

            return html;
        }

        function skippedAlert(response) {
            var skipped = $.isArray(response.skipped) ? response.skipped : [];
            var unattributed = parseInt(response.unattributed, 10) || 0;

            if (!skipped.length && !unattributed) {
                return '';
            }

            var html = '<div class="alert alert-warning tw-mt-2 mbot0">';

            if (skipped.length) {
                html += '<p class="bold">' + esc(t('custom_update_skipped_title').replace('%s', skipped.length)) + '</p><ul class="tw-list-disc tw-pl-5">';
                skipped.forEach(function(item) {
                    var versions = item.from_version !== '' ? item.from_version + ' → ' + item.to_version : item.to_version;
                    html += '<li>' + esc(item.module + (versions !== '' ? ' ' + versions : '') + ': ' + item.text) + '</li>';
                });
                html += '</ul>';
            }

            if (unattributed) {
                html += '<p class="mbot0">' + esc(t('custom_update_skipped_unattributed').replace('%s', unattributed)) + '</p>';
            }

            return html + '</div>';
        }

        function renderCards() {
            var $out = $('#custom_update_remote_additional_data').empty();
            var customUpdateOffered = false;

            order.forEach(function(id) {
                var r = results[id];
                var offers = offersOf(id);
                var selectedCard = !!selection && String(selection.channel) === String(id);
                var head = '<div class="tw-flex tw-items-center tw-flex-wrap tw-gap-2"><strong>' + esc(r.name) + ':</strong>'
                    + '<span class="text-muted tw-break-words">' + esc(r.source) + '</span>'
                    + '<span class="tw-ml-auto">' + r.statusHtml + '</span></div>';
                var body = '';

                if (r.error !== '') {
                    body = '<p class="text-danger mbot0 tw-mt-2">' + esc(r.error) + '</p>';
                } else if (offers.length) {
                    body = '<table class="table table-condensed tw-mt-2 mbot0"><thead><tr><th>' + esc(t('custom_update_offers_module')) + '</th>'
                        + '<th>' + esc(t('custom_update_offers_version')) + '</th><th>' + esc(t('custom_update_offers_notes')) + '</th><th></th></tr></thead><tbody>'
                        + offers.map(function(offer) { return offerRow(id, offer); }).join('') + '</tbody></table>';
                } else {
                    body = '<p class="text-muted mbot0 tw-mt-2">' + esc(t('custom_update_msg_no_offers')) + '</p>';
                }

                if (r.response) {
                    body += skippedAlert(r.response);
                }

                customUpdateOffered = customUpdateOffered || selectableOffers(id).some(function(offer) {
                    return offer.module === customUpdateModule;
                });

                $out.append($('<div class="custom-update-card tw-border-solid tw-rounded-lg tw-bg-white tw-px-3 tw-py-2 tw-mb-2"></div>')
                    .addClass(selectedCard ? 'tw-border-2 tw-border-primary-600' : 'tw-border tw-border-neutral-200')
                    .attr('data-id', id)
                    .html(head + body));
            });

            var $notice = $('#custom_update_offer_notice').empty();
            if (customUpdateOffered && (!selection || selection.module !== customUpdateModule)) {
                showMessage($notice, 'info', t('custom_update_msg_update_custom_update_first'));
            }
        }

        function selectOffer(channelId, module, toVersion) {
            var offer = selectableOffers(channelId).filter(function(item) {
                return item.module === module && item.to_version === toVersion;
            })[0];

            if (!offer) {
                return;
            }

            selection = {channel: channelId, module: offer.module, from: offer.from_version, to: offer.to_version};
            $('input[name="custom_update_channel_id"]').val(channelId);
            $('#custom_update_remote_btn').removeClass('disabled')
                .text(applyLabel + ': ' + offer.module + ' ' + offer.from_version + ' → ' + offer.to_version + ' (' + results[channelId].name + ')');
            $container.find('tr').removeClass('info');
            $container.find('tr[data-id="' + channelId + '"]').addClass('info');
            renderCards();
        }

        // S1: custom_update first, otherwise the first installable offer of the highest-priority channel.
        function autoSelect(ids) {
            var ranked = ids.slice().sort(function(a, b) { return priorityOf(a) - priorityOf(b); });
            var choice = null;

            ranked.forEach(function(id) {
                selectableOffers(id).forEach(function(offer) {
                    if (offer.module === customUpdateModule && (!choice || choice.offer.module !== offer.module)) {
                        choice = {id: id, offer: offer};
                    }
                });
            });

            ranked.forEach(function(id) {
                if (!choice && selectableOffers(id).length) {
                    choice = {id: id, offer: selectableOffers(id)[0]};
                }
            });

            if (choice) {
                selectOffer(choice.id, choice.offer.module, choice.offer.to_version);
            } else {
                renderCards();
            }

            return !!choice;
        }

        function navigateAfterApply(response) {
            if (response && response.redirect_url) {
                window.location.href = response.redirect_url;
                return;
            }

            var separator = window.location.href.indexOf('?') !== -1 ? '&' : '?';
            window.location.href = window.location.href + separator + 'custom_update_refresh=' + Date.now();
        }

        var $container = $('#custom_update_channels_container');
        var $modal = $('#custom_update_channel_modal').appendTo('body');

        function resetApplyState() {
            selection = null;
            $('input[name="custom_update_channel_id"]').val('');
            $('#custom_update_remote_btn').addClass('disabled').text(applyLabel);
            results = {};
            order = [];
            $('#custom_update_remote_additional_data').empty();
            $('#custom_update_offer_notice').empty();
        }

        function replaceTable(html) {
            if (typeof html !== 'string') {
                return;
            }

            $container.html(html);

            if (selection) {
                $container.find('tr[data-id="' + selection.channel + '"]').addClass('info');
            }
        }

        function channelPost(action, data, onDone) {
            return $.post(admin_url + 'custom_update/' + action, data).done(function(response) {
                replaceTable(response.channels_html);
                if (onDone) {
                    onDone(response);
                }
            }).fail(function(xhr) {
                showMessage('#custom_update_remote_messages', 'danger', parseError(xhr, t('custom_update_channel_save_failed')));
            });
        }

        function syncChannelFields() {
            var type = $('#custom_update_channel_form_type').val();
            $('.custom-update-fields').hide();
            $('.custom-update-fields-' + (type === 'github' ? 'github' : 'http')).show();
            $('.custom-update-fields-license').toggle(type === 'license');
        }

        $('#custom_update_channel_form_type').on('change', syncChannelFields);

        function rowId($el) {
            return $el.closest('tr').data('id');
        }

        $('#custom_update_channel_add_btn').on('click', function(e) {
            e.preventDefault();
            $('#custom_update_channel_modal_title').text(t('custom_update_channel_add'));
            $('#custom_update_channel_form_id').val('0');
            $('#custom_update_channel_form_name').val('');
            $('#custom_update_channel_form_type').val($('#custom_update_channel_form_type option:first').val());
            $('#custom_update_channel_form_owner').val('');
            $('#custom_update_channel_form_repo').val('');
            $('#custom_update_channel_form_allowed_download_hosts').val('');
            $('#custom_update_channel_form_url').val('');
            $('#custom_update_channel_form_code').val('');
            $('#custom_update_channel_form_checksum').prop('checked', false);
            $('#custom_update_channel_form_pubkey').val('');
            $('#custom_update_channel_form_enabled').prop('checked', true);
            $('#custom_update_channel_form_messages').empty();
            syncChannelFields();
            $modal.modal('show');
        });

        $container.on('click', '.custom-update-channel-edit', function(e) {
            e.preventDefault();
            var $row = $(this).closest('tr');
            $('#custom_update_channel_modal_title').text(t('custom_update_channel_edit'));
            $('#custom_update_channel_form_id').val($row.data('id'));
            $('#custom_update_channel_form_name').val($row.attr('data-name'));
            $('#custom_update_channel_form_type').val($row.attr('data-type'));
            $('#custom_update_channel_form_owner').val($row.attr('data-owner'));
            $('#custom_update_channel_form_repo').val($row.attr('data-repo'));
            $('#custom_update_channel_form_allowed_download_hosts').val($row.attr('data-allowed-download-hosts') || '');
            $('#custom_update_channel_form_url').val($row.attr('data-url'));
            $('#custom_update_channel_form_code').val('');
            $('#custom_update_channel_form_checksum').prop('checked', String($row.attr('data-require-checksum')) === '1');
            $('#custom_update_channel_form_pubkey').val($row.attr('data-public-key'));
            $('#custom_update_channel_form_enabled').prop('checked', String($row.attr('data-enabled')) === '1');
            $('#custom_update_channel_form_messages').empty();
            syncChannelFields();
            $modal.modal('show');
        });

        $('#custom_update_channel_form_save').on('click', function() {
            var $btn = $(this).prop('disabled', true);
            var payload = {
                id: $('#custom_update_channel_form_id').val(),
                name: $('#custom_update_channel_form_name').val(),
                type: $('#custom_update_channel_form_type').val(),
                owner: $('#custom_update_channel_form_owner').val(),
                repo: $('#custom_update_channel_form_repo').val(),
                allowed_download_hosts: $('#custom_update_channel_form_allowed_download_hosts').val(),
                url: $('#custom_update_channel_form_url').val(),
                purchase_code: $('#custom_update_channel_form_code').val(),
                require_checksum: $('#custom_update_channel_form_checksum').is(':checked') ? 1 : 0,
                public_key: $('#custom_update_channel_form_pubkey').val(),
                enabled: $('#custom_update_channel_form_enabled').is(':checked') ? 1 : 0
            };

            $.post(admin_url + 'custom_update/save_channel', payload).done(function(response) {
                replaceTable(response.channels_html);
                $modal.modal('hide');
            }).fail(function(xhr) {
                showMessage('#custom_update_channel_form_messages', 'danger', parseError(xhr, t('custom_update_channel_save_failed')));
            }).always(function() {
                $btn.prop('disabled', false);
            });
        });

        $container.on('click', '.custom-update-channel-delete', function(e) {
            e.preventDefault();
            var id = rowId($(this));

            if (!window.confirm(t('custom_update_channel_delete_confirm'))) {
                return;
            }

            channelPost('delete_channel', {id: id}, function() {
                if (results[id]) {
                    resetApplyState();
                }
            });
        });

        $container.on('click', '.custom-update-channel-toggle', function(e) {
            e.preventDefault();
            var id = rowId($(this));

            channelPost('toggle_channel', {id: id}, function() {
                if (results[id]) {
                    resetApplyState();
                }
            });
        });

        $container.on('click', '.custom-update-channel-move', function(e) {
            e.preventDefault();

            if ($(this).hasClass('disabled')) {
                return;
            }

            channelPost('move_channel', {id: rowId($(this)), direction: $(this).data('direction')}, renderCards);
        });

        // force=true always contacts the channel; otherwise a fresh cached result is reused.
        function checkChannel(channelId, force) {
            resetApplyState();
            $('#custom_update_remote_messages').empty();
            $('#custom_update_user_agent_warning').empty();

            return $.post(admin_url + 'custom_update/check_update_info', {
                channel_id: channelId,
                force: force ? 1 : 0
            }).done(function(response) {
                showUserAgentWarning(response);
                replaceTable(response.channels_html);

                if (!response.success) {
                    storeResult(channelId, null, response.message || t('custom_update_msg_check_failed'));
                    renderCards();
                    return;
                }

                storeResult(channelId, response, '');
                autoSelect([channelId]);
            }).fail(function(xhr) {
                showUserAgentWarning(xhr.responseJSON);
                if (xhr.responseJSON && xhr.responseJSON.channels_html) {
                    replaceTable(xhr.responseJSON.channels_html);
                }
                storeResult(channelId, null, parseError(xhr, t('custom_update_msg_check_failed')));
                renderCards();
            });
        }

        $container.on('click', '.custom-update-channel-check', function(e) {
            e.preventDefault();

            var $btn = $(this);

            if ($btn.hasClass('disabled')) {
                return;
            }

            $btn.addClass('disabled');
            checkChannel(rowId($btn), true).always(function() {
                $btn.removeClass('disabled');
            });
        });

        $container.on('click', '.custom-update-channel-select', function(e) {
            e.preventDefault();
            var id = rowId($(this));

            if (selectableOffers(id).length) {
                autoSelect([id]);
                return;
            }

            checkChannel(id, false);
        });

        $('#custom_update_remote_additional_data').on('click', '.custom-update-offer-select', function(e) {
            e.preventDefault();
            selectOffer($(this).closest('.custom-update-card').data('id'), String($(this).data('module')), String($(this).data('to')));
        }).on('click', '.custom-update-offer-note', function(e) {
            e.preventDefault();
            var key = String($(this).data('key'));
            openNotes[key] = !openNotes[key];
            renderCards();
        });

        $('#custom_update_check_all_btn').on('click', function(e) {
            e.preventDefault();

            var $btn = $(this);

            if ($btn.hasClass('disabled')) {
                return;
            }

            var ids = $container.find('tr[data-enabled="1"]').map(function() {
                return $(this).data('id');
            }).get();

            if (!ids.length) {
                return;
            }

            $btn.addClass('disabled');
            resetApplyState();

            $('#custom_update_remote_messages').empty();
            $('#custom_update_user_agent_warning').empty();
            var found = 0;
            var failed = 0;
            var chain = $.Deferred().resolve();

            // One request per channel, sequentially, so a slow server cannot hit the PHP time limit.
            ids.forEach(function(id) {
                chain = chain.then(function() {
                    var d = $.Deferred();
                    $.post(admin_url + 'custom_update/check_update_info', {channel_id: id, force: 0}).done(function(response) {
                        showUserAgentWarning(response);
                        replaceTable(response.channels_html);
                        storeResult(id, response, '');
                        if (selectableOffers(id).length) {
                            found++;
                        }
                    }).fail(function(xhr) {
                        showUserAgentWarning(xhr.responseJSON);
                        failed++;
                        if (xhr.responseJSON && xhr.responseJSON.channels_html) {
                            replaceTable(xhr.responseJSON.channels_html);
                        }
                        storeResult(id, null, parseError(xhr, t('custom_update_msg_check_failed')));
                    }).always(function() {
                        d.resolve();
                    });

                    return d.promise();
                });
            });

            chain.always(function() {
                $btn.removeClass('disabled');
                autoSelect(ids);

                var text = t('custom_update_check_all_summary')
                    .replace('%1', found)
                    .replace('%2', ids.length)
                    .replace('%3', failed);
                showMessage('#custom_update_remote_messages', found ? 'warning' : (failed ? 'danger' : 'success'), text);
            });
        });

        $('#custom_update_remote_btn').on('click', function(e) {
            e.preventDefault();

            var $btn = $(this);

            if ($btn.hasClass('disabled')) {
                return;
            }

            if (!selection) {
                showMessage('#custom_update_remote_messages', 'danger', t('custom_update_msg_check_first'));
                return;
            }

            var confirmText = t('custom_update_confirm_module_update')
                .replace('%1', selection.module)
                .replace('%2', selection.from)
                .replace('%3', selection.to)
                .replace('%4', results[selection.channel] ? results[selection.channel].name : '');

            if (!window.confirm(confirmText)) {
                return;
            }

            $btn.addClass('disabled');

            $('#custom_update_user_agent_warning').empty();
            $.post(admin_url + 'custom_update/apply_remote_update', {
                channel_id: selection.channel,
                module: selection.module,
                from_version: selection.from,
                to_version: selection.to
            }).done(function(response) {
                showUserAgentWarning(response);
                showMessage('#custom_update_remote_messages', 'success', response.message || t('custom_update_msg_remote_applied'));
                if (response.reload) {
                    navigateAfterApply(response);
                }
            }).fail(function(xhr) {
                showUserAgentWarning(xhr.responseJSON);
                showMessage('#custom_update_remote_messages', 'danger', parseError(xhr, t('custom_update_msg_remote_failed')));
            }).always(function() {
                $btn.removeClass('disabled');
            });
        });
    }

    (function() {
        if (typeof window.jQuery === 'undefined') {
            if (!window.deferAfterjQueryLoaded) {
                window.deferAfterjQueryLoaded = [];
            }

            window.deferAfterjQueryLoaded.push(function() {
                initCustomUpdateBindings(window.jQuery);
            });

            return;
        }

        initCustomUpdateBindings(window.jQuery);
    })();
</script>
