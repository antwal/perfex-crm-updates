<?php

/**
 * Isolated controller regression. Usage: php tests/write_permissions_test.php
 */

define('BASEPATH', __DIR__);

class AdminController
{
}

require dirname(__DIR__) . '/language/english/custom_update_lang.php';

function _l($key)
{
    global $lang;

    return $lang[$key] ?? $key;
}

require_once dirname(__DIR__) . '/controllers/Custom_update.php';

$fixture = sys_get_temp_dir() . '/custom-update-permissions-' . bin2hex(random_bytes(8));
$moduleDir = $fixture . '/modules/custom_update';
$nested = $moduleDir . '/nested';
$locked = $nested . '/locked & "quoted".txt';
$ignored = $nested . '/ignored.git.txt';
$outside = $fixture . '/application/core-file.php';
define('FCPATH', $fixture . '/');

if (!mkdir($nested, 0700, true) || !mkdir(dirname($outside), 0700, true)) {
    throw new RuntimeException('Unable to create permission-test fixture.');
}

try {
    if (file_put_contents($locked, 'fixture') === false || file_put_contents($ignored, 'fixture') === false
        || file_put_contents($outside, 'fixture') === false) {
        throw new RuntimeException('Unable to write permission-test fixture.');
    }

    $controller = (new ReflectionClass('Custom_update'))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod($controller, 'checkWritePermissions');
    $method->setAccessible(true);

    $method->invoke($controller, $moduleDir);
    echo "PASS  Writable files allow the permission check to complete.\n";

    if (!chmod($outside, 0444)) {
        throw new RuntimeException('Unable to set fixture permissions.');
    }
    clearstatcache(true);
    $method->invoke($controller, $moduleDir);
    echo "PASS  Files outside the module folder are not checked.\n";

    $missing = null;
    try {
        $method->invoke($controller, $fixture . '/modules/missing_module');
    } catch (Exception $e) {
        $missing = $e;
    }
    if ($missing === null) {
        throw new RuntimeException('A missing module folder must stop the permission check.');
    }
    echo "PASS  A missing module folder stops the permission check.\n";

    if (!chmod($locked, 0444) || !chmod($ignored, 0444)) {
        throw new RuntimeException('Unable to set fixture permissions.');
    }
    clearstatcache(true);

    if ((new SplFileInfo($locked))->isWritable() || (new SplFileInfo($ignored))->isWritable()) {
        echo "SKIP  Non-writable-file cases: the current process can still write the locked fixtures.\n";
    } else {
        $caught = null;
        try {
            $method->invoke($controller, $moduleDir);
        } catch (Exception $e) {
            $caught = $e;
        }

        if ($caught === null) {
            throw new RuntimeException('A non-writable file did not stop the permission check.');
        }

        $template = $lang['custom_update_msg_write_permissions'] ?? null;
        if (!is_string($template) || strpos($template, "\n") === false) {
            throw new RuntimeException('The permission message must use the multiline English translation.');
        }
        $expected = sprintf($template, $locked, $moduleDir . '/');
        if ($caught->getMessage() !== $expected
            || strpos($expected, $locked) === false
            || strpos($expected, $moduleDir . '/') === false
            || strip_tags($expected) !== $expected
            || strpos($expected, 'sudo ') !== false) {
            throw new RuntimeException('Expected a localized plain-text error naming the non-writable file and application directory.');
        }
        echo "PASS  Non-writable file produces the localized multiline error with literal paths.\n";

        if (!chmod($locked, 0644)) {
            throw new RuntimeException('Unable to restore writable fixture.');
        }
        clearstatcache(true);
        $method->invoke($controller, $moduleDir);
        echo "PASS  Existing .git substring exclusion is preserved.\n";
    }
} finally {
    foreach ([$locked, $ignored, $outside] as $path) {
        if (file_exists($path)) {
            chmod($path, 0644);
            unlink($path);
        }
    }
    foreach ([$nested, $moduleDir, $fixture . '/modules', dirname($outside), $fixture] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
