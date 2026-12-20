<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

use app\services\zip\Unzip;

class Custom_update extends AdminController
{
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
                'allowed_download_hosts' => $this->input->post('allowed_download_hosts', false),
                'url'           => $this->input->post('url', false),
                'purchase_code' => $this->input->post('purchase_code', false),
                'enabled'       => $this->input->post('enabled', false),
            ], $existingConfig);

            $this->custom_update_channels_model->save($data, $id);

            return $this->jsonSuccess(['channels_html' => $this->renderChannelsTable()]);
        } catch (Exception $e) {
            return $this->jsonError(Custom_update_exception::localize($e));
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

            $installedModules = $this->getInstalledModules();

            if (!$this->input->post('force')) {
                $cached = Custom_update_check_cache::get($channel, $installedModules, self::CHECK_CACHE_TTL);

                if ($cached !== null) {
                    return $this->jsonSuccess(array_merge($cached, [
                        'channel_id'    => (int) $channel['id'],
                        'channels_html' => $this->renderChannelsTable(),
                        'cached'        => true,
                    ]));
                }
            }

            $context    = $provider->fetchContext();
            $resolution = (new Custom_update_resolver($provider))->resolve($context, $installedModules);
            $offers     = array_map([$this, 'presentOffer'], $resolution['offers']);

            if (!empty($resolution['update_available'])) {
                $status = 'update_available';
            } elseif ($offers !== []) {
                $status = 'no_package';
            } else {
                $status = 'up_to_date';
            }

            $result = [
                'installed_modules' => Custom_update_resolver::normalizeInventory($installedModules),
                'update_available'  => $resolution['update_available'],
                'offers'            => $offers,
                'skipped'           => array_map([$this, 'presentSkipped'], $resolution['skipped']),
                'unattributed'      => (int) $resolution['unattributed'],
            ];

            $this->custom_update_channels_model->record_check($channel['id'], $status, null, Custom_update_check_cache::prepare($result));

            return $this->jsonSuccess(array_merge($result, [
                'channel_id'    => (int) $channel['id'],
                'channels_html' => $this->renderChannelsTable(),
                'cached'        => false,
            ]));
        } catch (Exception $e) {
            if ($channel) {
                $this->custom_update_channels_model->record_check($channel['id'], 'error', Custom_update_exception::localize($e));
            }

            return $this->jsonError(Custom_update_exception::localize($e), 400, $channel ? ['channels_html' => $this->renderChannelsTable()] : []);
        }
    }

    public function apply_remote_update()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('zip')) {
            return $this->jsonError(_l('custom_update_msg_ext_zip'));
        }

        $lock    = null;
        $zipFile = null;
        $channel = null;
        $module  = '';
        $from    = '';
        $to      = '';

        try {
            if (!extension_loaded('curl')) {
                throw new Exception(_l('custom_update_msg_ext_curl'));
            }

            $tmpDir = rtrim($this->getWritableTempDir(), '/');
            $lock   = $this->acquireUpdateLock($tmpDir);

            if ($lock === null) {
                return $this->jsonError(_l('custom_update_msg_update_in_progress'), 409);
            }

            [$channel, $provider] = $this->resolveChannelProvider();

            // The browser only names the confirmed offer; everything else is resolved again under the lock.
            $module = (string) $this->input->post('module');
            $from   = (string) $this->input->post('from_version');
            $to     = (string) $this->input->post('to_version');

            if (!Custom_update_resolver::isValidModuleName($module)
                || Custom_update_resolver::parseVersion($from) === null
                || Custom_update_resolver::parseVersion($to) === null) {
                $module = '';
                $to     = '';

                throw new Exception(_l('custom_update_msg_check_first'));
            }

            $installedModules = $this->getInstalledModules();
            $installed        = Custom_update_resolver::normalizeInventory($installedModules)[$module]['version'] ?? null;
            $context          = $provider->fetchContext();
            $resolution       = (new Custom_update_resolver($provider))->resolve($context, $installedModules);
            $package          = $installed === $from ? Custom_update_resolver::findOffer($resolution['offers'], $module, $from, $to) : null;

            if ($package === null || empty($package['download_url'])) {
                throw new Exception(_l('custom_update_msg_offer_changed'));
            }

            if ($package['blocked']) {
                throw new Exception(sprintf(
                    _l('custom_update_msg_offer_blocked'),
                    implode(' ', array_column($this->presentOffer($package)['reasons'], 'text'))
                ));
            }

            $this->checkWritePermissions(FCPATH . 'modules/' . $module);

            $zipFile = $tmpDir . '/custom-update-' . uniqid() . '-' . $module . '.zip';

            $provider->download($package['download_url'], $zipFile);

            Custom_update_integrity::verify(
                $zipFile,
                $package,
                $this->custom_update_channels_model->reveal($channel)['config']
            );

            Custom_update_package_installer::validateModulePackage($zipFile, $module, $to, $this->getPerfexVersion());

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($zipFile, FCPATH);

            $this->postUpdateFinalize();

            $this->upgradeModuleDatabase($module, $to);

            $this->logActivity(sprintf(
                'custom_update: module %s updated from %s to %s via channel "%s".',
                $module,
                $from,
                $to,
                $channel['name'] ?? ''
            ));

            if ($this->userAgentWarning !== '') {
                $this->session->set_userdata('custom_update_user_agent_warning', true);
            } else {
                $this->session->unset_userdata('custom_update_user_agent_warning');
            }

            return $this->jsonSuccess([
                'message'      => sprintf(_l('custom_update_msg_module_updated'), $module, $to),
                'reload'       => true,
                'redirect_url' => admin_url() . '?custom_update_refresh=' . time(),
            ]);
        } catch (Exception $e) {
            if ($channel !== null) {
                $this->logActivity(sprintf(
                    'custom_update: update of %s to %s via channel "%s" failed: %s',
                    $module !== '' ? $module : CUSTOM_UPDATE_MODULE_NAME,
                    $to !== '' ? $to : '-',
                    $channel['name'] ?? '',
                    $e->getMessage()
                ));
            }

            return $this->jsonError(Custom_update_exception::localize($e));
        } finally {
            if ($zipFile !== null && file_exists($zipFile)) {
                @unlink($zipFile);
            }

            if ($lock !== null) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Non-blocking exclusive lock; the operating system releases it if the PHP process ends.
     *
     * @return resource|null Null when another update holds the lock
     */
    private function acquireUpdateLock($tmpDir)
    {
        $handle = fopen($tmpDir . '/custom_update.lock', 'c');

        if ($handle === false) {
            throw new Custom_update_exception('custom_update_err_lock_file_failed', 'Unable to create the update lock file in %s', [$tmpDir]);
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    /**
     * Every module present in Perfex, activated or not, with the version of its files.
     * A module whose files and database versions differ has an incomplete update (D4b).
     *
     * @return array<string, array{version: string, active: bool, incomplete: bool}>
     */
    private function getInstalledModules()
    {
        $inventory = [];
        $modules   = isset($this->app_modules) ? $this->app_modules->get() : [];

        foreach (is_array($modules) ? $modules : [] as $module) {
            $name = (string) ($module['system_name'] ?? '');

            if (!Custom_update_resolver::isValidModuleName($name)) {
                continue;
            }

            $incomplete = false;
            if (($module['installed_version'] ?? false) !== false && method_exists($this->app_modules, 'is_database_upgrade_required')) {
                $incomplete = (bool) $this->app_modules->is_database_upgrade_required($name);
            }

            $inventory[$name] = [
                'version'    => is_string($module['headers']['version'] ?? null) ? trim($module['headers']['version']) : '',
                'active'     => (int) ($module['activated'] ?? 0) === 1,
                'incomplete' => $incomplete,
            ];
        }

        if (!isset($inventory[CUSTOM_UPDATE_MODULE_NAME])) {
            $inventory[CUSTOM_UPDATE_MODULE_NAME] = ['version' => (string) $this->getCurrentModuleVersion(), 'active' => true, 'incomplete' => false];
        }

        return Custom_update_resolver::normalizeInventory($inventory);
    }

    /**
     * Browser-facing offer: no download URL, checksum or signature; reasons and notes ready to display.
     */
    private function presentOffer(array $offer)
    {
        $reasons = [];
        foreach ($offer['reasons'] as $reason) {
            $reasons[] = $reason + ['text' => $this->describeReason($reason, $offer['module'])];
        }

        $warnings = [];
        foreach ($offer['warnings'] as $warning) {
            $warnings[] = $warning + ['text' => sprintf(_l('custom_update_offer_warning_inactive'), $warning['module'], $offer['module'])];
        }

        return [
            'module'       => $offer['module'],
            'from_version' => $offer['from_version'],
            'to_version'   => $offer['to_version'],
            'name'         => $offer['name'],
            'release_url'  => $offer['release_url'],
            'note_html'    => Custom_update_resolver::renderReleaseNote($offer['additional_data'] ?? ''),
            'active'       => $offer['active'],
            'blocked'      => $offer['blocked'],
            'reasons'      => $reasons,
            'warnings'     => $warnings,
        ];
    }

    private function describeReason(array $reason, $module)
    {
        switch ($reason['code']) {
            case 'incomplete':
                return sprintf(_l('custom_update_offer_reason_incomplete'), $module);
            case 'requires_incomplete':
                return sprintf(_l('custom_update_offer_reason_requires_incomplete'), $reason['module']);
            case 'requires_missing':
                return sprintf(_l('custom_update_offer_reason_requires_missing'), $reason['module'], $reason['min_version']);
        }

        if ($reason['max_version_exclusive'] !== null) {
            return sprintf(_l('custom_update_offer_reason_requires_range'), $reason['module'], $reason['min_version'], $reason['max_version_exclusive'], $reason['installed']);
        }

        return sprintf(_l('custom_update_offer_reason_requires_min'), $reason['module'], $reason['min_version'], $reason['installed']);
    }

    private function presentSkipped(array $skipped)
    {
        return $skipped + ['text' => _l('custom_update_skip_reason_' . $skipped['reason'])];
    }

    /**
     * Running Perfex CRM version (X.Y.Z), compared with the "Requires at least" header of a package.
     */
    private function getPerfexVersion()
    {
        if (function_exists('get_app_version')) {
            return (string) get_app_version();
        }

        return isset($this->current_db_version) ? wordwrap((string) $this->current_db_version, 1, '.', true) : null;
    }

    private function logActivity($message)
    {
        if (function_exists('log_activity')) {
            log_activity($message);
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
                throw new Custom_update_exception('custom_update_err_no_enabled_channel', 'No enabled update channel is configured.');
            }
        }

        if ((int) $channel['enabled'] !== 1) {
            throw new Custom_update_exception('custom_update_err_channel_disabled', 'Update channel is disabled.');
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
            throw new Custom_update_exception('custom_update_err_temp_dir_not_writable', 'Temporary directory not writable: %s', [$tmpDir]);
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

    /**
     * Every file and folder of the module being updated must be writable; nothing outside it is checked.
     */
    private function checkWritePermissions($directory)
    {
        $directory = rtrim($directory, '/');

        if (!is_dir($directory)) {
            throw new Exception(sprintf(_l('custom_update_msg_write_permissions'), $directory, $directory . '/'));
        }

        $paths = [new SplFileInfo($directory)];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $paths[] = $file;
        }

        foreach ($paths as $file) {
            if (!$file->isWritable() && strpos($file->getPathname(), '.git') === false) {
                throw new Exception(sprintf(
                    _l('custom_update_msg_write_permissions'),
                    $file->getPathname(),
                    $directory . '/'
                ));
            }
        }
    }

    /**
     * Applies the module migrations of the files that were just extracted.
     * A failure leaves an incomplete update (new files, old database version) and is reported as an error;
     * Perfex then offers "Upgrade database" for the module and further updates stay blocked until it is resolved.
     */
    private function upgradeModuleDatabase($moduleName, $toVersion)
    {
        if (!isset($this->app_modules)) {
            return;
        }

        $module = $this->app_modules->get($moduleName);

        // Never activated through Perfex Modules yet: its migrations run on first activation.
        if (!is_array($module) || ($module['installed_version'] ?? false) === false) {
            return;
        }

        require_once __DIR__ . '/../libraries/custom_update/Custom_update_module_migration.php';

        try {
            $result = Custom_update_module_migration::upgrade($moduleName);
        } catch (Throwable $e) {
            $result = $e->getMessage();
        }

        if ($result !== true) {
            $message = sprintf(
                html_entity_decode(_l('custom_update_msg_migration_failed'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                $moduleName,
                $toVersion,
                (string) $result
            );
            throw new Exception($message);
        }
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
