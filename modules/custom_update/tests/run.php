<?php

/**
 * Characterization tests for the custom_update resolver/provider/installer.
 *
 * Usage (from the module directory):
 *   php tests/run.php                                  compare current code with tests/golden.json
 *   php tests/run.php --generate /path/Original.php    regenerate golden.json from a legacy monolithic controller
 *
 * This folder is a development aid and is excluded from release ZIPs.
 */

define('BASEPATH', __DIR__);

class AdminController
{
}

if (!function_exists('html_escape')) {
    function html_escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$allowedModules = ['surveys', 'theme_style', 'goals'];

if (!function_exists('uninstallable_modules')) {
    function uninstallable_modules()
    {
        return ['surveys', 'theme_style', 'goals'];
    }
}

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

$scenarios = require __DIR__ . '/scenarios.php';

$pathCases = [
    'pipe.php', 'application', 'assets', 'system', 'modules', 'application/config/migration.php',
    'assets/js/app.js', 'system/core/CodeIgniter.php', 'modules/custom_update', 'modules/custom_update/libraries/x.php',
    'modules/surveys/surveys.php', 'modules/other/other.php', 'modules/', 'index.php', 'uploads/shell.php',
    '/etc/passwd', 'C:/x.php', '../evil.php', 'application/../../evil.php', 'application\\x.php',
];

$result = ['scenarios' => [], 'paths' => [], 'zips' => []];

function route_http(array $routes, $url)
{
    if (!array_key_exists($url, $routes)) {
        throw new Exception('GitHub API returned HTTP 404 for ' . $url);
    }

    return ['body' => is_string($routes[$url]) ? $routes[$url] : json_encode($routes[$url]), 'status_code' => 200];
}

function run_new(array $scenario)
{
    $routes   = $scenario['routes'];
    $provider = new Custom_update_github_provider('o', 'r', 'ua', function ($url) use ($routes) {
        return route_http($routes, $url);
    });

    try {
        $context    = $provider->fetchContext();
        $resolution = (new Custom_update_resolver($provider))->resolve($context, $scenario['current'], $scenario['module']);

        return [
            'resolution' => $resolution,
            'html'       => $provider->describe($context, $resolution, $scenario['current'], $scenario['module']),
        ];
    } catch (Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

function run_old($controller, array $scenario)
{
    $GLOBALS['__http_routes'] = $scenario['routes'];
    $call = function ($method, ...$args) use ($controller) {
        $reflection = new ReflectionMethod($controller, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($controller, ...$args);
    };

    try {
        $latest     = $call('requestGithubLatestRelease', 'o', 'r');
        $list       = $call('requestGithubReleaseList', 'o', 'r', 4, 1);
        $manifest   = $call('fetchReleaseManifest', $latest);
        $resolution = $call('resolveGithubPackage', 'o', 'r', $scenario['current'], $scenario['module'], $latest, $manifest, $list);

        return [
            'resolution' => $resolution,
            'html'       => $call('buildGithubAdditionalData', 'o', 'r', $resolution, $list, $scenario['current'], $scenario['module']),
        ];
    } catch (Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

function build_zip(array $entries)
{
    $file = tempnam(sys_get_temp_dir(), 'cu');
    $zip  = new ZipArchive();
    $zip->open($file, ZipArchive::OVERWRITE);
    foreach ($entries as $name) {
        if (substr($name, -1) === '/') {
            $zip->addEmptyDir(rtrim($name, '/'));
        } else {
            $zip->addFromString($name, 'x');
        }
    }
    $zip->close();

    return $file;
}

$zipCases = [
    'valid_core'      => ['application/config/migration.php', 'assets/a.js'],
    'valid_module'    => ['modules/custom_update/custom_update.php', 'modules/custom_update/libraries/a.php'],
    'disallowed_root' => ['application/a.php', 'uploads/shell.php'],
    'disallowed_mod'  => ['modules/other/o.php'],
    'only_junk'       => ['__MACOSX/x', 'application/.DS_Store'],
    'traversal'       => ['application/../../x.php'],
    'empty_dirs'      => ['application/', 'assets/'],
];

function new_zip_result($file)
{
    try {
        Custom_update_package_installer::validateZipForCoreFilesOnly($file, uninstallable_modules());

        return 'ok';
    } catch (Exception $e) {
        return $e->getMessage();
    }
}

$generate = isset($argv[1]) && $argv[1] === '--generate';

if ($generate) {
    $source = file_get_contents($argv[2]);
    $source = preg_replace('/^<\?php/', '', $source);
    $source = str_replace('class Custom_update extends', 'class Original_custom_update extends', $source);
    $source = str_replace(
        "private function requestHttpResponse(\$url)\n    {",
        "private function requestHttpResponse(\$url)\n    {\n        return route_http(\$GLOBALS['__http_routes'], \$url);",
        $source
    );
    eval($source);

    $controller = (new ReflectionClass('Original_custom_update'))->newInstanceWithoutConstructor();

    foreach ($scenarios as $name => $scenario) {
        $result['scenarios'][$name] = run_old($controller, $scenario);
    }

    $isAllowed = new ReflectionMethod($controller, 'isAllowedCorePath');
    $isAllowed->setAccessible(true);
    $isValid = new ReflectionMethod($controller, 'isValidZipPath');
    $isValid->setAccessible(true);

    foreach ($pathCases as $path) {
        $result['paths'][$path] = [
            'valid'   => $isValid->invoke($controller, $path),
            'allowed' => $isAllowed->invoke($controller, $path, $allowedModules),
        ];
    }

    $validate = new ReflectionMethod($controller, 'validateZipForCoreFilesOnly');
    $validate->setAccessible(true);

    foreach ($zipCases as $name => $entries) {
        $file = build_zip($entries);
        try {
            $validate->invoke($controller, $file);
            $result['zips'][$name] = 'ok';
        } catch (Exception $e) {
            $result['zips'][$name] = $e->getMessage();
        }
        unlink($file);
    }

    file_put_contents(__DIR__ . '/golden.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    echo "golden.json generated (" . count($result['scenarios']) . " scenarios)\n";
    exit(0);
}

$golden   = json_decode(file_get_contents(__DIR__ . '/golden.json'), true);
$failures = 0;

function check($label, $expected, $actual, &$failures)
{
    if (json_encode($expected) === json_encode($actual)) {
        echo "PASS  {$label}\n";

        return;
    }

    $failures++;
    echo "FAIL  {$label}\n  expected: " . json_encode($expected) . "\n  actual:   " . json_encode($actual) . "\n";
}

foreach ($scenarios as $name => $scenario) {
    $actual = json_decode(json_encode(run_new($scenario)), true);
    $expected = $golden['scenarios'][$name];
    // The HTML layout was redesigned on purpose; it is covered by release_note_test.php.
    unset($actual['html'], $expected['html']);
    check('scenario ' . $name, $expected, $actual, $failures);
}

foreach ($pathCases as $path) {
    $actual = [
        'valid'   => Custom_update_package_installer::isValidZipPath($path),
        'allowed' => Custom_update_package_installer::isAllowedCorePath($path, $allowedModules),
    ];
    check('path ' . $path, $golden['paths'][$path], $actual, $failures);
}

foreach ($zipCases as $name => $entries) {
    $file = build_zip($entries);
    check('zip ' . $name, $golden['zips'][$name], new_zip_result($file), $failures);
    unlink($file);
}

echo $failures === 0 ? "\nAll checks passed.\n" : "\n{$failures} check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
