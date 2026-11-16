<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>

<hr />
<div id="custom_update_channel_wrapper">
    <h4 class="bold">
        <?= _l('custom_update_channel_title'); ?>
    </h4>
    <p class="text-muted">
        <?= _l('custom_update_channel_description'); ?>
    </p>

    <?= form_hidden('custom_update_latest_version', ''); ?>
    <?= form_hidden('custom_update_apply_available', '0'); ?>

    <ul class="nav nav-tabs mtop10" role="tablist">
        <li role="presentation" class="active">
            <a href="#custom_update_remote_tab" aria-controls="custom_update_remote_tab" role="tab" data-toggle="tab">
                <?= _l('custom_update_tab_remote'); ?>
            </a>
        </li>
        <li role="presentation">
            <a href="#custom_update_manual_tab" aria-controls="custom_update_manual_tab" role="tab" data-toggle="tab">
                <?= _l('custom_update_tab_manual_core'); ?>
            </a>
        </li>
    </ul>

    <div class="tab-content">
        <div role="tabpanel" class="tab-pane active pt15" id="custom_update_remote_tab">
            <div class="mbot10">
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
            <div id="custom_update_user_agent_warning" class="mtop15" aria-live="polite" aria-atomic="true"></div>
            <div id="custom_update_remote_additional_data" class="mtop15"></div>
        </div>

        <div role="tabpanel" class="tab-pane pt15" id="custom_update_manual_tab">
            <h5 class="bold"><?= _l('custom_update_upload_title'); ?></h5>
            <p class="text-muted"><?= _l('custom_update_upload_description_core'); ?></p>

            <div class="row">
                <div class="col-md-8">
                    <input type="file" id="custom_update_zip" accept=".zip" class="form-control">
                </div>
                <div class="col-md-4">
                    <a href="#" class="btn btn-primary btn-block" id="custom_update_upload_btn">
                        <?= _l('custom_update_apply_zip'); ?>
                    </a>
                </div>
            </div>

            <div id="custom_update_upload_messages" class="mtop15"></div>
        </div>
    </div>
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
                    <label for="custom_update_channel_form_scope"><?= _l('custom_update_channel_scope'); ?></label>
                    <select class="form-control" id="custom_update_channel_form_scope">
                        <option value=""><?= _l('custom_update_channel_scope_all'); ?></option>
                        <option value="core"><?= _l('custom_update_channel_scope_core'); ?></option>
                        <option value="modules"><?= _l('custom_update_channel_scope_modules'); ?></option>
                    </select>
                    <p class="text-muted mtop5"><?= _l('custom_update_channel_scope_help'); ?></p>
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

<script>
    function initCustomUpdateBindings($) {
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

        function isApplicable(response) {
            return !!(response && response.success && response.update_available && response.apply_available);
        }

        function storeResult(channelId, response, error) {
            var $row = $container.find('tr[data-id="' + channelId + '"]');
            results[channelId] = {
                id: channelId,
                name: String($row.data('name') || ''),
                source: $.trim($row.children().eq(3).text()),
                repository: String($row.data('type')) === 'github' ? $row.data('owner') + '/' + $row.data('repo') : String($row.data('url') || ''),
                statusHtml: $row.children().eq(4).html() || '',
                response: response || null,
                error: error || '',
                open: false
            };

            if (order.indexOf(channelId) === -1) {
                order.push(channelId);
            }
        }

        function renderCards() {
            var $out = $('#custom_update_remote_additional_data').empty();

            order.forEach(function(id) {
                var r = results[id];
                var applicable = isApplicable(r.response);
                var selected = applicable && String(selectedChannelId) === String(id);
                var hasBody = r.error !== '' || (r.response && r.response.update_available);
                var $card = $('<div class="custom-update-card"></div>')
                    .toggleClass('custom-update-card-selected', selected)
                    .attr('data-id', id);
                var $head = $('<div class="custom-update-card-head"></div>').toggleClass('custom-update-card-toggle', hasBody);

                $head.append($('<strong></strong>').text(r.name + ':'));
                $head.append($('<span class="text-muted"></span>').text(r.source));
                $head.append($('<span class="custom-update-card-status"></span>').html(r.statusHtml));

                if (selected) {
                    $head.append($('<span class="label label-success"></span>').text('<?= e(_l('custom_update_card_selected')); ?>'));
                } else if (applicable) {
                    $head.append($('<a href="#" class="btn btn-default btn-xs custom-update-card-select"></a>').text('<?= e(_l('custom_update_card_select')); ?>'));
                }

                $card.append($head);

                if (hasBody) {
                    var $body = $('<div class="custom-update-card-body"></div>');

                    if (r.error !== '') {
                        $body.append($('<p class="text-danger mbot0"></p>').text(r.error));
                    } else {
                        $body.html(r.response.additional_data || '');
                    }

                    $body.toggle(selected || r.open || order.length === 1);
                    $card.append($body);
                }

                $out.append($card);
            });
        }

        function selectChannel(channelId) {
            var r = results[channelId];

            if (!r || !isApplicable(r.response)) {
                return;
            }

            selectedChannelId = channelId;
            $('input[name="custom_update_channel_id"]').val(channelId);
            $('input[name="custom_update_latest_version"]').val(r.response.latest_version);
            $('input[name="custom_update_apply_available"]').val('1');
            $('#custom_update_remote_btn').removeClass('disabled').text(applyLabel + ' (' + r.name + ')');
            $container.find('tr').removeClass('info');
            $container.find('tr[data-id="' + channelId + '"]').addClass('info');
            renderCards();
        }

        function renderRemoteAdditionalData(additionalData) {
            var $container = $('#custom_update_remote_additional_data');
            $container.empty();

            if (!additionalData) {
                return;
            }

            $container.html(additionalData);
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
        var selectedChannelId = '';

        function resetApplyState() {
            $('input[name="custom_update_apply_available"]').val('0');
            $('input[name="custom_update_latest_version"]').val('');
            $('input[name="custom_update_channel_id"]').val('');
            $('#custom_update_remote_btn').addClass('disabled').text(applyLabel);
            results = {};
            order = [];
            renderRemoteAdditionalData('');
        }

        function replaceTable(html) {
            if (typeof html !== 'string') {
                return;
            }

            $container.html(html);

            if (selectedChannelId) {
                $container.find('tr[data-id="' + selectedChannelId + '"]').addClass('info');
            }
        }

        function channelPost(action, data, onDone) {
            return $.post(admin_url + 'custom_update/' + action, data).done(function(response) {
                replaceTable(response.channels_html);
                if (onDone) {
                    onDone(response);
                }
            }).fail(function(xhr) {
                showMessage('#custom_update_remote_messages', 'danger', parseError(xhr, '<?= e(_l('custom_update_channel_save_failed')); ?>'));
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
            $('#custom_update_channel_modal_title').text('<?= e(_l('custom_update_channel_add')); ?>');
            $('#custom_update_channel_form_id').val('0');
            $('#custom_update_channel_form_name').val('');
            $('#custom_update_channel_form_type').val($('#custom_update_channel_form_type option:first').val());
            $('#custom_update_channel_form_owner').val('');
            $('#custom_update_channel_form_repo').val('');
            $('#custom_update_channel_form_scope').val('');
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
            $('#custom_update_channel_modal_title').text('<?= e(_l('custom_update_channel_edit')); ?>');
            $('#custom_update_channel_form_id').val($row.data('id'));
            $('#custom_update_channel_form_name').val($row.attr('data-name'));
            $('#custom_update_channel_form_type').val($row.attr('data-type'));
            $('#custom_update_channel_form_owner').val($row.attr('data-owner'));
            $('#custom_update_channel_form_repo').val($row.attr('data-repo'));
            $('#custom_update_channel_form_scope').val($row.attr('data-scope') || '');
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
                scope: $('#custom_update_channel_form_scope').val(),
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
                showMessage('#custom_update_channel_form_messages', 'danger', parseError(xhr, '<?= e(_l('custom_update_channel_save_failed')); ?>'));
            }).always(function() {
                $btn.prop('disabled', false);
            });
        });

        $container.on('click', '.custom-update-channel-delete', function(e) {
            e.preventDefault();
            var id = rowId($(this));

            if (!window.confirm('<?= e(_l('custom_update_channel_delete_confirm')); ?>')) {
                return;
            }

            channelPost('delete_channel', {id: id}, function() {
                if (String(selectedChannelId) === String(id)) {
                    selectedChannelId = '';
                    resetApplyState();
                }
            });
        });

        $container.on('click', '.custom-update-channel-toggle', function(e) {
            e.preventDefault();
            var id = rowId($(this));

            channelPost('toggle_channel', {id: id}, function() {
                if (String(selectedChannelId) === String(id)) {
                    selectedChannelId = '';
                    resetApplyState();
                }
            });
        });

        $container.on('click', '.custom-update-channel-move', function(e) {
            e.preventDefault();

            if ($(this).hasClass('disabled')) {
                return;
            }

            channelPost('move_channel', {id: rowId($(this)), direction: $(this).data('direction')});
        });

        // force=true always contacts the channel; otherwise a fresh cached result is reused.
        function checkChannel(channelId, force) {
            selectedChannelId = channelId;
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
                    storeResult(channelId, null, response.message || '<?= e(_l('custom_update_msg_check_failed')); ?>');
                    renderCards();
                    return;
                }

                $('input[name="custom_update_latest_version"]').val(response.latest_version);
                storeResult(channelId, response, '');

                if (isApplicable(response)) {
                    selectChannel(channelId);
                } else {
                    if (response.update_available) {
                        showMessage('#custom_update_remote_messages', 'warning', '<?= e(_l('custom_update_msg_dependency_required')); ?>');
                    }
                    renderCards();
                }
            }).fail(function(xhr) {
                showUserAgentWarning(xhr.responseJSON);
                if (xhr.responseJSON && xhr.responseJSON.channels_html) {
                    replaceTable(xhr.responseJSON.channels_html);
                }
                storeResult(channelId, null, parseError(xhr, '<?= e(_l('custom_update_msg_check_failed')); ?>'));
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

            if (results[id] && isApplicable(results[id].response)) {
                selectChannel(id);
                return;
            }

            checkChannel(id, false);
        });

        $('#custom_update_remote_additional_data').on('click', '.custom-update-card-select', function(e) {
            e.preventDefault();
            selectChannel($(this).closest('.custom-update-card').data('id'));
        }).on('click', '.custom-update-card-toggle', function(e) {
            if ($(e.target).closest('a').length) {
                return;
            }

            var r = results[$(this).closest('.custom-update-card').data('id')];
            r.open = !r.open;
            $(this).next('.custom-update-card-body').toggle(r.open || (isApplicable(r.response) && String(selectedChannelId) === String(r.id)));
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
            selectedChannelId = '';

            $('#custom_update_remote_messages').empty();
            $('#custom_update_user_agent_warning').empty();
            var found = [];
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
                        if (isApplicable(response)) {
                            found.push(id);
                        }
                    }).fail(function(xhr) {
                        showUserAgentWarning(xhr.responseJSON);
                        failed++;
                        if (xhr.responseJSON && xhr.responseJSON.channels_html) {
                            replaceTable(xhr.responseJSON.channels_html);
                        }
                        storeResult(id, null, parseError(xhr, '<?= e(_l('custom_update_msg_check_failed')); ?>'));
                    }).always(function() {
                        d.resolve();
                    });

                    return d.promise();
                });
            });

            chain.always(function() {
                $btn.removeClass('disabled');

                // Channels are listed by priority, so the first one with an applicable update is selected.
                selectedChannelId = found.length ? found[0] : '';
                if (found.length) {
                    selectChannel(found[0]);
                } else {
                    renderCards();
                }

                var text = '<?= e(_l('custom_update_check_all_summary')); ?>'
                    .replace('%1', found.length)
                    .replace('%2', ids.length)
                    .replace('%3', failed);
                showMessage('#custom_update_remote_messages', found.length ? 'warning' : (failed ? 'danger' : 'success'), text);
            });
        });

        $('#custom_update_remote_btn').on('click', function(e) {
            e.preventDefault();

            var $btn = $(this);

            if ($btn.hasClass('disabled')) {
                return;
            }

            var latestVersion = $('input[name="custom_update_latest_version"]').val();
            var applyAvailable = $('input[name="custom_update_apply_available"]').val();
            var channelId = $('input[name="custom_update_channel_id"]').val();

            if (!channelId) {
                showMessage('#custom_update_remote_messages', 'danger', '<?= e(_l('custom_update_msg_select_channel')); ?>');
                return;
            }

            if (!latestVersion || applyAvailable !== '1') {
                showMessage('#custom_update_remote_messages', 'danger', '<?= e(_l('custom_update_msg_check_first')); ?>');
                return;
            }

            $btn.addClass('disabled');

            $('#custom_update_user_agent_warning').empty();
            $.post(admin_url + 'custom_update/apply_remote_update', {
                latest_version: latestVersion,
                channel_id: channelId
            }).done(function(response) {
                showUserAgentWarning(response);
                showMessage('#custom_update_remote_messages', 'success', response.message || '<?= e(_l('custom_update_msg_remote_applied')); ?>');
                if (response.reload) {
                    navigateAfterApply(response);
                }
            }).fail(function(xhr) {
                showUserAgentWarning(xhr.responseJSON);
                showMessage('#custom_update_remote_messages', 'danger', parseError(xhr, '<?= e(_l('custom_update_msg_remote_failed')); ?>'));
            }).always(function() {
                $btn.removeClass('disabled');
            });
        });

        $('#custom_update_upload_btn').on('click', function(e) {
            e.preventDefault();

            var $btn = $(this);
            var input = document.getElementById('custom_update_zip');

            if (!input.files || input.files.length === 0) {
                showMessage('#custom_update_upload_messages', 'warning', '<?= e(_l('custom_update_msg_select_zip')); ?>');
                return;
            }

            var formData = new FormData();
            formData.append('custom_update_zip', input.files[0]);

            if (typeof csrfData !== 'undefined') {
                formData.append(csrfData.token_name, csrfData.hash);
            }

            $btn.addClass('disabled');

            $.ajax({
                url: admin_url + 'custom_update/apply_uploaded_zip',
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false
            }).done(function(response) {
                showMessage('#custom_update_upload_messages', 'success', response.message || '<?= e(_l('custom_update_msg_zip_applied')); ?>');
                if (response.reload) {
                    navigateAfterApply(response);
                }
            }).fail(function(xhr) {
                showMessage('#custom_update_upload_messages', 'danger', parseError(xhr, '<?= e(_l('custom_update_msg_zip_failed')); ?>'));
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
<style>
    .custom-update-card { border: 1px solid #e5e7eb; border-radius: 4px; margin-bottom: 10px; background: #fff; }
    .custom-update-card-selected { border-color: #3b82f6; box-shadow: 0 0 0 1px #3b82f6; }
    .custom-update-card-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 8px 12px; }
    .custom-update-card-toggle { cursor: pointer; }
    .custom-update-card-status { margin-left: auto; }
    .custom-update-card-body { padding: 0 12px 12px; }
    .custom-update-card-body .alert { margin-bottom: 8px; }
</style>
