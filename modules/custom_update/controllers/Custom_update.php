<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

use app\services\zip\Unzip;

class Custom_update extends AdminController
{
    private const MAX_CHANNELS = 25;

    // Seconds a successful check stays valid for non-forced requests.
    private const CHECK_CACHE_TTL = 900;

    private $userAgentWarning = '';

    public function __construct()
    {
        parent::__construct();

        if (!is_admin()) {
            access_denied('Custom Update');
        }

        $this->load->model('custom_update/custom_update_channels_model');
    }

    public function save_channel()
    {
        $this->ensureCanManageSettings();

        try {
            $id       = (int) $this->input->post('id');
            $existing = $id > 0 ? $this->custom_update_channels_model->get($id) : null;

            if ($id > 0 && !$existing) {
                throw new Exception(_l('custom_update_msg_channel_not_found'));
            }

            $existingConfig = [];
            if ($existing && $existing['type'] === $this->input->post('type', false)) {
                $existingConfig = $this->custom_update_channels_model->reveal($existing)['config'];
            }

            $data = Custom_update_channel_factory::normalizeInput([
                'name'          => $this->input->post('name', false),
                'type'          => $this->input->post('type', false),
                'owner'            => $this->input->post('owner', false),
                'require_checksum' => $this->input->post('require_checksum', false),
                'public_key'       => $this->input->post('public_key', false),
                'repo'          => $this->input->post('repo', false),
                'scope'         => $this->input->post('scope', false),
                'allowed_download_hosts' => $this->input->post('allowed_download_hosts', false),
                'url'           => $this->input->post('url', false),
                'purchase_code' => $this->input->post('purchase_code', false),
                'enabled'       => $this->input->post('enabled', false),
            ], $existingConfig);

            if ($id === 0 && count($this->custom_update_channels_model->get_all()) >= self::MAX_CHANNELS) {
                throw new Exception('Maximum number of update channels reached (' . self::MAX_CHANNELS . ').');
            }

            $this->custom_update_channels_model->save($data, $id);

            return $this->jsonSuccess(['channels_html' => $this->renderChannelsTable()]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    public function delete_channel()
    {
        $this->ensureCanManageSettings();

        $id = (int) $this->input->post('id');

        if ($id <= 0 || !$this->custom_update_channels_model->get($id)) {
            return $this->jsonError(_l('custom_update_msg_channel_not_found'), 404);
        }

        $this->custom_update_channels_model->delete($id);

        return $this->jsonSuccess(['channels_html' => $this->renderChannelsTable()]);
    }

    public function toggle_channel()
    {
        $this->ensureCanManageSettings();

        $id = (int) $this->input->post('id');

        $channel = $id > 0 ? $this->custom_update_channels_model->get($id) : null;
        if (!$channel) {
            return $this->jsonError(_l('custom_update_msg_channel_not_found'), 404);
        }

        $this->custom_update_channels_model->set_enabled($id, (int) $channel['enabled'] !== 1);

        return $this->jsonSuccess(['channels_html' => $this->renderChannelsTable()]);
    }

    public function move_channel()
    {
        $this->ensureCanManageSettings();

        $id        = (int) $this->input->post('id');
        $direction = $this->input->post('direction') === 'up' ? 'up' : 'down';

        if (!$this->custom_update_channels_model->move($id, $direction)) {
            return $this->jsonError(_l('custom_update_msg_channel_not_found'), 404);
        }

        return $this->jsonSuccess(['channels_html' => $this->renderChannelsTable()]);
    }

    public function check_update_info()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('curl')) {
            return $this->jsonError(_l('custom_update_msg_ext_curl'));
        }

        $channel = null;

        try {
            [$channel, $provider] = $this->resolveChannelProvider();

            $currentVersion       = (int) $this->current_db_version;
            $currentModuleVersion = $this->getCurrentModuleVersion();

            if (!$this->input->post('force')) {
                $cached = Custom_update_check_cache::get($channel, $currentVersion, $currentModuleVersion, self::CHECK_CACHE_TTL);

                if ($cached !== null) {
                    return $this->jsonSuccess(array_merge($cached, [
                        'channel_id'    => (int) $channel['id'],
                        'channels_html' => $this->renderChannelsTable(),
                        'cached'        => true,
                    ]));
                }
            }

            $context              = $provider->fetchContext();
            $resolution           = (new Custom_update_resolver($provider))->resolve($context, $currentVersion, $currentModuleVersion);

            if (!empty($resolution['package'])) {
                $status = 'update_available';
            } elseif (!empty($resolution['update_available'])) {
                $status = 'no_package';
            } else {
                $status = 'up_to_date';
            }

            $result = [
                'current_version'        => $currentVersion,
                'current_module_version' => $currentModuleVersion,
                'latest_version'         => $resolution['latest_version'],
                'latest_version_display' => $resolution['latest_version_display'],
                'update_available'       => $resolution['update_available'],
                'apply_available'        => !empty($resolution['package']),
                'package_label'          => $resolution['package']['name'] ?? '',
                'update_target'          => $resolution['target'],
                'additional_data'        => $provider->describe($context, $resolution, $currentVersion, $currentModuleVersion),
            ];

            $this->custom_update_channels_model->record_check($channel['id'], $status, null, Custom_update_check_cache::prepare($result));

            return $this->jsonSuccess(array_merge($result, [
                'channel_id'    => (int) $channel['id'],
                'channels_html' => $this->renderChannelsTable(),
                'cached'        => false,
            ]));
        } catch (Exception $e) {
            if ($channel) {
                $this->custom_update_channels_model->record_check($channel['id'], 'error', $e->getMessage());
            }

            return $this->jsonError($e->getMessage(), 400, $channel ? ['channels_html' => $this->renderChannelsTable()] : []);
        }
    }

    public function apply_remote_update()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('zip')) {
            return $this->jsonError(_l('custom_update_msg_ext_zip'));
        }

        try {
            if (!extension_loaded('curl')) {
                throw new Exception(_l('custom_update_msg_ext_curl'));
            }

            [$channel, $provider] = $this->resolveChannelProvider();

            $this->checkWritePermissions();

            $currentVersion       = (int) $this->current_db_version;
            $currentModuleVersion = $this->getCurrentModuleVersion();
            $context              = $provider->fetchContext();
            $resolution           = (new Custom_update_resolver($provider))->resolve($context, $currentVersion, $currentModuleVersion);

            if (empty($resolution['package']) || empty($resolution['package']['download_url'])) {
                return $this->jsonError(_l('custom_update_msg_no_package_found'));
            }

            hooks()->do_action('before_perform_update', $resolution['latest_version']);

            $tmpDir = $this->getWritableTempDir();
            $zipFile = rtrim($tmpDir, '/') . '/custom-update-' . uniqid() . '-' . $resolution['latest_version'] . '.zip';

            $provider->download($resolution['package']['download_url'], $zipFile);

            try {
                Custom_update_integrity::verify(
                    $zipFile,
                    $resolution['package'],
                    $this->custom_update_channels_model->reveal($channel)['config']
                );
            } catch (Exception $e) {
                if (file_exists($zipFile)) {
                    @unlink($zipFile);
                }

                throw $e;
            }

            $this->validateZipForCoreFilesOnly($zipFile);

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($zipFile, FCPATH);

            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }

            $this->postUpdateFinalize();

            $databaseNote = '';

            if ($resolution['target'] === 'module') {
                $databaseNote = $this->upgradeModuleDatabase();
            }

            $packageName = isset($resolution['package']['name']) ? $resolution['package']['name'] : basename($resolution['package']['download_url']);

            $targetLabel = $resolution['target'] === 'module' ? _l('custom_update_target_module') : _l('custom_update_target_core');

            if ($this->userAgentWarning !== '') {
                $this->session->set_userdata('custom_update_user_agent_warning', true);
            } else {
                $this->session->unset_userdata('custom_update_user_agent_warning');
            }

            return $this->jsonSuccess([
                'message'      => sprintf(_l('custom_update_msg_package_extracted'), $targetLabel, html_escape($packageName)) . $databaseNote,
                'reload'       => true,
                'redirect_url' => admin_url() . '?custom_update_refresh=' . time(),
            ]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    public function apply_uploaded_zip()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('zip')) {
            return $this->jsonError(_l('custom_update_msg_ext_zip'));
        }

        if (!isset($_FILES['custom_update_zip'])) {
            return $this->jsonError(_l('custom_update_msg_no_file'));
        }

        if (_perfex_upload_error($_FILES['custom_update_zip']['error'])) {
            return $this->jsonError(_perfex_upload_error($_FILES['custom_update_zip']['error']));
        }

        $originalName = (string) $_FILES['custom_update_zip']['name'];
        $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension !== 'zip') {
            return $this->jsonError(_l('custom_update_msg_only_zip'));
        }

        $tmpZipPath = rtrim($this->getWritableTempDir(), '/') . '/custom-update-' . uniqid() . '.zip';

        if (!move_uploaded_file($_FILES['custom_update_zip']['tmp_name'], $tmpZipPath)) {
            return $this->jsonError(_l('custom_update_msg_move_failed'));
        }

        try {
            $this->checkWritePermissions();
            $this->validateZipForCoreFilesOnly($tmpZipPath, true);

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($tmpZipPath, FCPATH);

            $this->postUpdateFinalize();

            return $this->jsonSuccess([
                'message'      => _l('custom_update_msg_zip_applied'),
                'reload'       => true,
                'redirect_url' => admin_url() . '?custom_update_refresh=' . time(),
            ]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        } finally {
            if (file_exists($tmpZipPath)) {
                @unlink($tmpZipPath);
            }
        }
    }

    /**
     * Resolve the channel selected via the "channel_id" POST field (or the first enabled one) and build its provider.
     *
     * @return array{0:array,1:Custom_update_provider_interface}
     */
    private function resolveChannelProvider()
    {
        $channelId = (int) $this->input->post('channel_id');

        if ($channelId > 0) {
            $channel = $this->custom_update_channels_model->get($channelId);

            if (!$channel) {
                throw new Exception(_l('custom_update_msg_channel_not_found'));
            }
        } else {
            $channel = $this->custom_update_channels_model->get_default();

            if (!$channel) {
                throw new Exception('No enabled update channel is configured.');
            }
        }

        if ((int) $channel['enabled'] !== 1) {
            throw new Exception('Update channel is disabled.');
        }

        $provider = Custom_update_channel_factory::createProvider(
            $this->custom_update_channels_model->reveal($channel),
            $this->getChannelUserAgent(),
            site_url()
        );

        return [$channel, $provider];
    }

    private function renderChannelsTable()
    {
        custom_update_load_language_fallbacks();

        return $this->load->view('custom_update/channels_table', [
            'custom_update_channels' => $this->custom_update_channels_model->get_all(),
        ], true);
    }

    /**
     * Manual uploads are core only: Perfex core files and the preinstalled modules, never custom_update or other installed modules.
     */
    private function validateZipForCoreFilesOnly($zipFile, $coreOnly = false)
    {
        if ($coreOnly) {
            Custom_update_package_installer::validateZipForCoreFilesOnly($zipFile, uninstallable_modules(), false);
            return;
        }

        Custom_update_package_installer::validateZipForCoreFilesOnly($zipFile, $this->allowedModuleFolders());
    }

    /**
     * Module folders a package may write to: the preinstalled core modules plus every module installed here.
     * No further checks are made on their content (see the README security notice).
     */
    private function allowedModuleFolders()
    {
        $installed = isset($this->app_modules) ? array_column($this->app_modules->get(), 'system_name') : [];

        return array_values(array_unique(array_merge(uninstallable_modules(), array_filter($installed))));
    }

    private function getCurrentModuleVersion()
    {
        if (isset($this->app_modules) && defined('CUSTOM_UPDATE_MODULE_NAME')) {
            $module = $this->app_modules->get(CUSTOM_UPDATE_MODULE_NAME);
            if (is_array($module) && isset($module['headers']['version'])) {
                $version = trim((string) $module['headers']['version']);
                if ($version !== '') {
                    return $version;
                }
            }
        }

        return $this->getModuleFileVersion();
    }

    private function getChannelUserAgent()
    {
        $this->userAgentWarning = '';
        $version = $this->getCurrentModuleVersion();
        if ($version !== null && !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $version)) {
            $version = $this->getModuleFileVersion();
        }

        if ($version === null) {
            $this->userAgentWarning = _l('custom_update_msg_user_agent_version_unavailable');
            return Custom_update_provider_interface::USER_AGENT_NAME;
        }

        return Custom_update_provider_interface::USER_AGENT_NAME . '/' . $version;
    }

    private function getModuleFileVersion()
    {
        $moduleInitFile = dirname(__DIR__) . '/custom_update.php';
        if (!file_exists($moduleInitFile)) {
            return null;
        }

        $contents = file_get_contents($moduleInitFile);
        if ($contents === false) {
            return null;
        }

        if (preg_match('/^Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/mi', $contents, $matches)) {
            return trim((string) $matches[1]);
        }

        return null;
    }

    private function getWritableTempDir()
    {
        $tmpDir = get_temp_dir();

        if (!$tmpDir || !is_writable($tmpDir)) {
            $tmpDir = app_temp_dir();
        }

        if (!is_writable($tmpDir)) {
            throw new Exception('Temporary directory not writable: ' . $tmpDir);
        }

        return $tmpDir;
    }

    private function ensureCanManageSettings()
    {
        if (staff_cant('edit', 'settings')) {
            if ($this->input->is_ajax_request()) {
                ajax_access_denied();
            }

            access_denied('settings');
        }
    }

    private function checkWritePermissions()
    {
        $directoryIterator = new RecursiveDirectoryIterator(FCPATH);

        foreach (new RecursiveIteratorIterator($directoryIterator) as $file) {
            if ($file->isFile() && !$file->isWritable() && strpos($file->getPathName(), '.git') === false) {
                throw new Exception(sprintf(
                    _l('custom_update_msg_write_permissions'),
                    $file->getPathName(),
                    FCPATH
                ));
            }
        }
    }

    /**
     * Applies the module migrations of the files that were just extracted.
     *
     * @return string Empty on success, a warning message otherwise
     */
    private function upgradeModuleDatabase()
    {
        if (!defined('CUSTOM_UPDATE_MODULE_NAME') || !isset($this->app_modules)) {
            return '';
        }

        $module = $this->app_modules->get(CUSTOM_UPDATE_MODULE_NAME);

        // Not installed through Perfex Modules yet: nothing to upgrade.
        if (!is_array($module) || ($module['installed_version'] ?? false) === false) {
            return '';
        }

        require_once __DIR__ . '/../libraries/custom_update/Custom_update_module_migration.php';

        try {
            $result = Custom_update_module_migration::upgrade(CUSTOM_UPDATE_MODULE_NAME);
        } catch (Throwable $e) {
            $result = $e->getMessage();
        }

        if ($result === true) {
            return ' Module database upgraded.';
        }

        return ' Warning: the module database upgrade failed (' . html_escape((string) $result) . '). Run "Upgrade database" from Setup > Modules.';
    }

    private function postUpdateFinalize()
    {
        clearstatcache(true);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function jsonSuccess($payload = [])
    {
        if ($this->userAgentWarning !== '') {
            $payload['user_agent_warning'] = $this->userAgentWarning;
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array_merge(['success' => true], $payload)));
    }

    private function jsonError($message, $status = 400, array $extra = [])
    {
        if ($this->userAgentWarning !== '') {
            $extra['user_agent_warning'] = $this->userAgentWarning;
        }

        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode(array_merge([
                'success' => false,
                'message' => $message,
            ], $extra)));
    }
}
