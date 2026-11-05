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
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    $fail += $ok ? 0 : 1;
}

$manifest = ['additional_data' => 'Core <b>note</b>', 'module_additional_data' => "Module note\nline2"];

$core = Custom_update_resolver::releaseNoteHtml(['target' => 'core', 'manifest' => $manifest, 'package' => ['from_version' => 342, 'to_version' => 343]]);
check('core note title and escaped body', strpos($core, 'Core update: 3.4.2 → 3.4.3') !== false && strpos($core, 'Core &lt;b&gt;note') !== false && strpos($core, 'Module note') === false);

$module = Custom_update_resolver::releaseNoteHtml(['target' => 'module', 'manifest' => $manifest, 'package' => ['from_version' => 62, 'to_version' => 63]]);
check('module note title and body', strpos($module, 'custom_update module update: 0.6.2 → 0.6.3') !== false && strpos($module, 'Module note<br') !== false && strpos($module, 'Core') === false);

check('no note for module without module_additional_data', Custom_update_resolver::releaseNoteHtml(['target' => 'module', 'manifest' => ['additional_data' => 'x'], 'package' => ['to_version' => 63]]) === '');
check('no package no note', Custom_update_resolver::releaseNoteHtml(['target' => 'core', 'manifest' => $manifest]) === '');

exit($fail ? 1 : 0);
