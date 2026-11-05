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
            <div class="row">
                <div class="col-md-6">
                    <?= render_input('settings[custom_update_github_owner]', 'custom_update_github_owner', get_option('custom_update_github_owner'), 'text', ['autocomplete' => 'off', 'placeholder' => 'antwal']); ?>
                </div>
                <div class="col-md-6">
                    <?= render_input('settings[custom_update_github_repo]', 'custom_update_github_repo', get_option('custom_update_github_repo'), 'text', ['autocomplete' => 'off', 'placeholder' => 'perfex-crm-updates']); ?>
                </div>
            </div>

            <div class="text-center mtop10">
                <a href="#" class="btn btn-default" id="custom_update_check_btn">
                    <?= _l('custom_update_check_updates'); ?>
                </a>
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

        $('#custom_update_check_btn').on('click', function(e) {
            e.preventDefault();

            var $btn = $(this);
            var githubOwner = $('input[name="settings[custom_update_github_owner]"]').val();
            var githubRepo = $('input[name="settings[custom_update_github_repo]"]').val();

            $btn.addClass('disabled');

            $.post(admin_url + 'custom_update/check_update_info', {
                github_owner: githubOwner,
                github_repo: githubRepo
            }).done(function(response) {
                if (!response.success) {
                    showMessage('#custom_update_remote_messages', 'danger', response.message || 'Unable to check custom updates.');
                    $('input[name="custom_update_apply_available"]').val('0');
                    $('#custom_update_remote_btn').addClass('disabled');
                    renderRemoteAdditionalData('');
                    return;
                }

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
                    $('#custom_update_latest_version_box').removeClass('alert-success').addClass('alert-info');
                    $('#custom_update_remote_btn').addClass('disabled');
                    showMessage('#custom_update_remote_messages', 'warning', '<?= e(_l('custom_update_msg_dependency_required')); ?>');
                } else {
                    $('#custom_update_latest_version_box').removeClass('alert-success').addClass('alert-info');
                    $('#custom_update_remote_btn').addClass('disabled');
                    showMessage('#custom_update_remote_messages', 'success', '<?= e(_l('custom_update_msg_latest')); ?>');
                }

                renderRemoteAdditionalData(response.additional_data || '');
            }).fail(function(xhr) {
                renderRemoteAdditionalData('');
                showMessage('#custom_update_remote_messages', 'danger', parseError(xhr, '<?= e(_l('custom_update_msg_check_failed')); ?>'));
            }).always(function() {
                $btn.removeClass('disabled');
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
            var githubOwner = $('input[name="settings[custom_update_github_owner]"]').val();
            var githubRepo = $('input[name="settings[custom_update_github_repo]"]').val();

            if (!latestVersion || applyAvailable !== '1') {
                showMessage('#custom_update_remote_messages', 'danger', '<?= e(_l('custom_update_msg_check_first')); ?>');
                return;
            }

            $btn.addClass('disabled');

            $.post(admin_url + 'custom_update/apply_remote_update', {
                latest_version: latestVersion,
                github_owner: githubOwner,
                github_repo: githubRepo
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
