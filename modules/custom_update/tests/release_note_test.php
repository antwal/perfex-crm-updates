<?php

define('BASEPATH', true);
require __DIR__ . '/../libraries/custom_update/bootstrap.php';

if (!function_exists('html_escape')) {
    function html_escape($v)
    {
        return htmlspecialchars((string) $v, ENT_QUOTES);
    }
}

$fail = 0;
function check($name, $ok)
{
    global $fail;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . "\n";
    $fail += $ok ? 0 : 1;
}

$manifest = ['additional_data' => 'Core <b>note</b>', 'module_additional_data' => "Module note\nline2"];
$core     = ['name' => 'core.zip', 'to_version' => 343];
$module   = ['name' => 'mod.zip', 'to_version' => 65, 'to_version_display' => '0.6.5'];

$both = Custom_update_resolver::renderUpdateBlocks(['latest_version' => 343, 'core_package' => $core, 'module_package' => $module, 'module_latest_version' => '0.6.5', 'manifest' => $manifest], 342, '0.2.8');
check('core block has versions, package and escaped note', strpos($both, 'Core</p>') !== false && strpos($both, '3.4.2') !== false && strpos($both, '3.4.3') !== false && strpos($both, 'core.zip') !== false && strpos($both, 'Core &lt;b&gt;note') !== false);
check('module block has versions, package and note', strpos($both, 'custom_update module</p>') !== false && strpos($both, '0.2.8') !== false && strpos($both, '0.6.5') !== false && strpos($both, 'mod.zip') !== false && strpos($both, 'Module note<br') !== false);
check('priority notice when both pending', strpos($both, 'Priority:') !== false);
check('core block comes before module block', strpos($both, 'Core</p>') < strpos($both, 'custom_update module</p>'));

$modOnly = Custom_update_resolver::renderUpdateBlocks(['latest_version' => 343, 'core_package' => [], 'module_package' => $module, 'module_latest_version' => '0.6.5', 'manifest' => $manifest], 343, '0.6.4');
check('core up to date, no core note, no priority', strpos($modOnly, 'already using the latest version.') !== false && strpos($modOnly, 'Core &lt;b&gt;') === false && strpos($modOnly, 'Priority:') === false && strpos($modOnly, 'Module note') !== false);

$none = Custom_update_resolver::renderUpdateBlocks(['latest_version' => 343, 'core_package' => [], 'module_package' => [], 'module_latest_version' => '0.6.5', 'manifest' => $manifest], 343, '0.6.5');
check('everything up to date shows no notes', substr_count($none, 'already using the latest version.') === 2 && strpos($none, 'note') === false);

$markdown = Custom_update_resolver::renderUpdateBlocks([
    'latest_version' => 343,
    'core_package' => [],
    'module_package' => array_merge($module, [
        'additional_data' => "### Changed\n\n- **Bold**, *italic* and `inline`.\n- <script>alert(1)</script>",
    ]),
    'module_latest_version' => '0.6.5',
    'manifest' => [],
], 343, '0.6.4');
check('module release notes render changelog headings, lists and inline formatting', strpos($markdown, '<h4>Changed</h4>') !== false && strpos($markdown, '<ul>') !== false && strpos($markdown, '<strong>Bold</strong>') !== false && strpos($markdown, '<em>italic</em>') !== false && strpos($markdown, '<code>inline</code>') !== false);
check('module release notes escape embedded HTML', strpos($markdown, '<script>') === false && strpos($markdown, '&lt;script&gt;') !== false);

$noPkg = Custom_update_resolver::renderUpdateBlocks(['latest_version' => 343, 'core_package' => [], 'module_package' => [], 'module_latest_version' => '0.6.5', 'manifest' => []], 341, '0.6.5');
check('newer core without package warns', strpos($noPkg, 'No compatible package') !== false);

$base = ['latest_version' => 343, 'core_package' => $core, 'module_package' => $module, 'module_latest_version' => '0.6.5', 'manifest' => $manifest];
$coreScope = Custom_update_resolver::renderUpdateBlocks($base + ['scope' => 'core'], 342, '0.2.8');
check('core scope hides the module block', strpos($coreScope, 'Core</p>') !== false && strpos($coreScope, 'custom_update module') === false && strpos($coreScope, 'Priority:') === false);
$modScope = Custom_update_resolver::renderUpdateBlocks($base + ['scope' => 'modules'], 342, '0.2.8');
check('modules scope hides the core block', strpos($modScope, 'Core</p>') === false && strpos($modScope, 'custom_update module</p>') !== false);
$allScope = Custom_update_resolver::renderUpdateBlocks($base + ['scope' => 'all'], 342, '0.2.8');
check('all scope shows both blocks', strpos($allScope, 'Core</p>') !== false && strpos($allScope, 'custom_update module</p>') !== false);

exit($fail ? 1 : 0);
