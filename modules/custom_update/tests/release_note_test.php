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

$package = ['name' => 'custom_update-0.9.0.zip', 'to_version' => 90, 'to_version_display' => '0.9.0'];
$block   = function (array $module, $coreDataIgnored = false) {
    return Custom_update_resolver::renderUpdateBlocks([
        'modules'           => ['custom_update' => $module],
        'core_data_ignored' => $coreDataIgnored,
    ]);
};

$pending = $block(['current' => '0.8.9', 'latest' => '0.9.0', 'has_newer' => true, 'package' => $package, 'note' => "Module note\nline2"]);
check('module block has versions, package and note', strpos($pending, 'custom_update module</p>') !== false && strpos($pending, '0.8.9') !== false && strpos($pending, '0.9.0') !== false && strpos($pending, 'custom_update-0.9.0.zip') !== false && strpos($pending, 'Module note<br') !== false);
check('no core block or priority notice', strpos($pending, 'Core</p>') === false && strpos($pending, 'Priority:') === false);
check('no core data note by default', strpos($pending, 'core data') === false);

$upToDate = $block(['current' => '0.9.0', 'latest' => '0.9.0', 'has_newer' => false, 'package' => [], 'note' => 'Hidden note']);
check('up to date shows no notes', strpos($upToDate, 'already using the latest version.') !== false && strpos($upToDate, 'Hidden note') === false);

$markdown = $block(['current' => '0.8.9', 'latest' => '0.9.0', 'has_newer' => true, 'package' => $package,
    'note' => "### Changed\n\n- **Bold**, *italic* and `inline`.\n- <script>alert(1)</script>"]);
check('module release notes render changelog headings, lists and inline formatting', strpos($markdown, '<h4>Changed</h4>') !== false && strpos($markdown, '<ul>') !== false && strpos($markdown, '<strong>Bold</strong>') !== false && strpos($markdown, '<em>italic</em>') !== false && strpos($markdown, '<code>inline</code>') !== false);
check('module release notes escape embedded HTML', strpos($markdown, '<script>') === false && strpos($markdown, '&lt;script&gt;') !== false);

$noPkg = $block(['current' => '0.8.9', 'latest' => '0.9.0', 'has_newer' => true, 'package' => [], 'note' => '']);
check('newer module without package warns', strpos($noPkg, 'No compatible package') !== false && strpos($noPkg, 'alert-warning') !== false);

$withCore = $block(['current' => '0.9.0', 'latest' => '0.9.0', 'has_newer' => false, 'package' => [], 'note' => ''], true);
check('core data note is shown before the module block', strpos($withCore, 'This channel also publishes core data, which is ignored.') !== false
    && strpos($withCore, 'core data') < strpos($withCore, 'custom_update module</p>'));

exit($fail ? 1 : 0);
