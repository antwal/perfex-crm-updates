<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>

<hr />
<div id="custom_update_channel_wrapper">
    <h4 class="bold">
        <?= _l('custom_update_channel_title'); ?>
    </h4>
    <p class="text-muted">
        <?= _l('custom_update_channel_description'); ?>
    </p>

    <div class="row">
        <div class="col-md-6 text-center">
            <div class="alert custom-update-current-version-box" id="custom_update_current_version_box">
                <h4 class="tw-font-bold !tw-text-base tw-mb-1">
                    <?= _l('custom_update_custom_version'); ?>
                </h4>
                <p class="tw-font-semibold tw-mb-0" id="custom_update_current_version_text">
                    <?= wordwrap($custom_update_current_version, 1, '.', true); ?>
                </p>
            </div>
        </div>
        <div class="col-md-6 text-center">
            <div class="alert alert-info" id="custom_update_latest_version_box">
                <h4 class="tw-font-bold !tw-text-base tw-mb-1">
                    <?= _l('latest_version'); ?>
                </h4>
                <p class="tw-font-semibold tw-mb-0" id="custom_update_latest_version_text">
                    -
                </p>
            </div>
        </div>
    </div>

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
                <?= _l('custom_update_tab_manual'); ?>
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
            <div id="custom_update_remote_additional_data" class="mtop15"></div>
        </div>

        <div role="tabpanel" class="tab-pane pt15" id="custom_update_manual_tab">
            <h5 class="bold"><?= _l('custom_update_upload_title'); ?></h5>
            <p class="text-muted"><?= _l('custom_update_upload_description'); ?></p>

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

<style>
    #custom_update_current_version_box.custom-update-current-version-box {
        background-color: #fff4e5;
        border: 1px solid #ffd7a8;
        border-left: 4px solid #ff9800;
        color: #8c4b00;
    }

    #custom_update_current_version_box.custom-update-current-version-box h4,
    #custom_update_current_version_box.custom-update-current-version-box p {
        color: #8c4b00;
    }
</style>

<script>
    function initCustomUpdateBindings($) {
        function formatVersion(version) {
            return String(version).split('').join('.');
        }

        function showMessage(container, type, message) {
            $(container).html('<div class="alert alert-' + type + '">' + message + '</div>');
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
            $('#custom_update_remote_btn').addClass('disabled');
            $('#custom_update_latest_version_text').text('-');
            $('#custom_update_latest_version_box').removeClass('alert-success').addClass('alert-info');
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

        function applyCheckResponse(channelId, response) {
            $('input[name="custom_update_channel_id"]').val(channelId);
            $('input[name="custom_update_latest_version"]').val(response.latest_version);
            $('input[name="custom_update_apply_available"]').val(response.apply_available ? '1' : '0');
            var latestVersionDisplay = response.latest_version_display
                ? response.latest_version_display
                : formatVersion(response.latest_version);
            $('#custom_update_latest_version_text').text(latestVersionDisplay);

            if (response.update_available && response.apply_available) {
                $('#custom_update_latest_version_box').removeClass('alert-info').addClass('alert-success');
                $('#custom_update_remote_btn').removeClass('disabled');
                var packageLabel = response.package_label ? ' (' + response.package_label + ')' : '';
                showMessage('#custom_update_remote_messages', 'warning', '<?= e(_l('custom_update_msg_available')); ?>' + packageLabel);
            } else if (response.update_available && !response.apply_available) {
                $('#custom_update_remote_btn').addClass('disabled');
                showMessage('#custom_update_remote_messages', 'warning', '<?= e(_l('custom_update_msg_dependency_required')); ?>');
            } else {
                $('#custom_update_remote_btn').addClass('disabled');
                showMessage('#custom_update_remote_messages', 'success', '<?= e(_l('custom_update_msg_latest')); ?>');
            }

            renderRemoteAdditionalData(response.additional_data || '');
        }

        // force=true always contacts the channel; otherwise a fresh cached result is reused.
        function checkChannel(channelId, force) {
            selectedChannelId = channelId;
            resetApplyState();

            return $.post(admin_url + 'custom_update/check_update_info', {
                channel_id: channelId,
                force: force ? 1 : 0
            }).done(function(response) {
                replaceTable(response.channels_html);

                if (!response.success) {
                    showMessage('#custom_update_remote_messages', 'danger', response.message || 'Unable to check custom updates.');
                    return;
                }

                applyCheckResponse(channelId, response);
            }).fail(function(xhr) {
                if (xhr.responseJSON && xhr.responseJSON.channels_html) {
                    replaceTable(xhr.responseJSON.channels_html);
                }
                showMessage('#custom_update_remote_messages', 'danger', parseError(xhr, '<?= e(_l('custom_update_msg_check_failed')); ?>'));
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
            checkChannel(rowId($(this)), false);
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

            var found = [];
            var failed = 0;
            var chain = $.Deferred().resolve();

            // One request per channel, sequentially, so a slow server cannot hit the PHP time limit.
            ids.forEach(function(id) {
                chain = chain.then(function() {
                    var d = $.Deferred();
                    $.post(admin_url + 'custom_update/check_update_info', {channel_id: id, force: 0}).done(function(response) {
                        replaceTable(response.channels_html);
                        if (response.success && response.update_available && response.apply_available) {
                            found.push(id);
                        }
                    }).fail(function(xhr) {
                        failed++;
                        if (xhr.responseJSON && xhr.responseJSON.channels_html) {
                            replaceTable(xhr.responseJSON.channels_html);
                        }
                    }).always(function() {
                        d.resolve();
                    });

                    return d.promise();
                });
            });

            chain.always(function() {
                $btn.removeClass('disabled');

                // Channels are listed by priority, so the first one with an applicable update wins.
                if (found.length) {
                    checkChannel(found[0], false);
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

            $.post(admin_url + 'custom_update/apply_remote_update', {
                latest_version: latestVersion,
                channel_id: channelId
            }).done(function(response) {
                showMessage('#custom_update_remote_messages', 'success', response.message || '<?= e(_l('custom_update_msg_remote_applied')); ?>');
                if (response.reload) {
                    navigateAfterApply(response);
                }
            }).fail(function(xhr) {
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
