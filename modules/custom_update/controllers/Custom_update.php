<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

use app\services\zip\Unzip;

class Custom_update extends AdminController
{
    public function __construct()
    {
        parent::__construct();

        if (!is_admin()) {
            access_denied('Custom Update');
        }
    }

    public function check_update_info()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('curl')) {
            return $this->jsonError('CURL extension is not enabled.');
        }

        try {
            $provider = $this->buildProvider();

            $currentVersion       = (int) $this->current_db_version;
            $currentModuleVersion = $this->getCurrentModuleVersion();
            $context              = $provider->fetchContext();
            $resolution           = (new Custom_update_resolver($provider))->resolve($context, $currentVersion, $currentModuleVersion);

            return $this->jsonSuccess([
                'current_version'        => $currentVersion,
                'current_module_version' => $currentModuleVersion,
                'latest_version'         => $resolution['latest_version'],
                'latest_version_display' => $resolution['latest_version_display'],
                'update_available'       => $resolution['update_available'],
                'apply_available'        => !empty($resolution['package']),
                'package_label'          => $resolution['package']['name'] ?? '',
                'update_target'          => $resolution['target'],
                'additional_data'        => $provider->describe($context, $resolution, $currentVersion, $currentModuleVersion),
            ]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    public function apply_remote_update()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('zip')) {
            return $this->jsonError('ZIP extension is not enabled.');
        }

        try {
            if (!extension_loaded('curl')) {
                throw new Exception('CURL extension is not enabled.');
            }

            $provider = $this->buildProvider();

            $this->checkWritePermissions();

            $currentVersion       = (int) $this->current_db_version;
            $currentModuleVersion = $this->getCurrentModuleVersion();
            $context              = $provider->fetchContext();
            $resolution           = (new Custom_update_resolver($provider))->resolve($context, $currentVersion, $currentModuleVersion);

            if (empty($resolution['package']) || empty($resolution['package']['download_url'])) {
                return $this->jsonError('No compatible update package was found for your current version.');
            }

            hooks()->do_action('before_perform_update', $resolution['latest_version']);

            $tmpDir = $this->getWritableTempDir();
            $zipFile = rtrim($tmpDir, '/') . '/custom-update-' . uniqid() . '-' . $resolution['latest_version'] . '.zip';

            $provider->download($resolution['package']['download_url'], $zipFile);
            $this->validateZipForCoreFilesOnly($zipFile);

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($zipFile, FCPATH);

            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }

            $this->postUpdateFinalize();

            $packageName = isset($resolution['package']['name']) ? $resolution['package']['name'] : basename($resolution['package']['download_url']);

            $targetLabel = $resolution['target'] === 'module' ? 'module' : 'core';

            return $this->jsonSuccess([
                'message'      => 'Custom ' . $targetLabel . ' update package "' . html_escape($packageName) . '" extracted successfully.',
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
            return $this->jsonError('ZIP extension is not enabled.');
        }

        if (!isset($_FILES['custom_update_zip'])) {
            return $this->jsonError('No ZIP file was uploaded.');
        }

        if (_perfex_upload_error($_FILES['custom_update_zip']['error'])) {
            return $this->jsonError(_perfex_upload_error($_FILES['custom_update_zip']['error']));
        }

        $originalName = (string) $_FILES['custom_update_zip']['name'];
        $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension !== 'zip') {
            return $this->jsonError('Only ZIP files are allowed.');
        }

        $tmpZipPath = rtrim($this->getWritableTempDir(), '/') . '/custom-update-' . uniqid() . '.zip';

        if (!move_uploaded_file($_FILES['custom_update_zip']['tmp_name'], $tmpZipPath)) {
            return $this->jsonError('Failed to move uploaded ZIP file.');
        }

        try {
            $this->checkWritePermissions();
            $this->validateZipForCoreFilesOnly($tmpZipPath);

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($tmpZipPath, FCPATH);

            $this->postUpdateFinalize();

            return $this->jsonSuccess([
                'message'      => 'ZIP package extracted successfully.',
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

    private function buildProvider()
    {
        $owner = trim((string) $this->input->post('github_owner', false));
        $repo  = trim((string) $this->input->post('github_repo', false));

        if ($owner === '') {
            $owner = trim((string) get_option('custom_update_github_owner'));
        }

        if ($repo === '') {
            $repo = trim((string) get_option('custom_update_github_repo'));
        }

        Custom_update_github_provider::validateRepositoryInput($owner, $repo);

        return new Custom_update_github_provider(
            $owner,
            $repo,
            'Perfex-Custom-Update/' . $this->current_db_version . ' (' . site_url() . ')'
        );
    }

    private function validateZipForCoreFilesOnly($zipFile)
    {
        Custom_update_package_installer::validateZipForCoreFilesOnly($zipFile, uninstallable_modules());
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
        $eMessage = 'The application could not write data into <strong>' . FCPATH;
        $eMessage .= '</strong> folder. Please give your web server user (<strong>' . get_current_user();
        $eMessage .= '</strong>) write permissions in <code>' . FCPATH . '</code> folder:<br/><br/>';
        $eMessage .= '<pre style="background: #f0f0f0;padding: 15px;width: 50%;  margin-top:0px; border-radius: 4px;">sudo chgrp ' . get_current_user() . ' ';
        $eMessage .= FCPATH . '<br/>sudo chmod ug+rwx ' . FCPATH . '</pre>';

        $directoryIterator = new RecursiveDirectoryIterator(FCPATH);

        foreach (new RecursiveIteratorIterator($directoryIterator) as $file) {
            if ($file->isFile() && !$file->isWritable() && strpos($file->getPathName(), '.git') === false) {
                throw new Exception($eMessage);
            }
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
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array_merge(['success' => true], $payload)));
    }

    private function jsonError($message, $status = 400)
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'success' => false,
                'message' => $message,
            ]));
    }
}
