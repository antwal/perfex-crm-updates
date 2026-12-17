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

$render = [Custom_update_resolver::class, 'renderReleaseNote'];

check('plain note keeps line breaks', $render("Module note\nline2") === "Module note<br />\nline2");
check('empty note renders nothing', $render("  \n ") === '');

$markdown = $render("### Changed\n\n- **Bold**, *italic* and `inline`.\n- <script>alert(1)</script>");
check('release notes render changelog headings, lists and inline formatting', strpos($markdown, '<h4>Changed</h4>') !== false && strpos($markdown, '<ul>') !== false && strpos($markdown, '<strong>Bold</strong>') !== false && strpos($markdown, '<em>italic</em>') !== false && strpos($markdown, '<code>inline</code>') !== false);
check('release notes escape embedded HTML', strpos($markdown, '<script>') === false && strpos($markdown, '&lt;script&gt;') !== false);
check('plain notes escape embedded HTML', $render('<b>x</b>') === '&lt;b&gt;x&lt;/b&gt;');

exit($fail ? 1 : 0);
