<?php
/**
 * Local PHP built-in server router for REAL IOMAD 5.1 / Moodle 5.1 (/public webroot).
 * Mirrors Nginx's `try_files $uri $uri/ /r.php$is_args$args;` + PHP slash-arguments (`PATH_INFO`).
 */

$docRoot = realpath(__DIR__ . '/../.runtime/iomad/public');
if ($docRoot === false) {
    http_response_code(500);
    echo 'Local real IOMAD directory (.runtime/iomad/public) not found.';
    exit;
}

$uriPath = rawurldecode(parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');

// Preserve incoming school subdomain host header for local_yerhschools.
if (! empty($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_X_YERH_SCHOOL_HOST'] = $_SERVER['HTTP_HOST'];
}

// 1. Direct existing file (static asset or plain .php without PATH_INFO).
$candidate = realpath($docRoot . $uriPath);
if ($candidate !== false && str_starts_with($candidate, $docRoot) && is_file($candidate)) {
    return false;
}

// 2. Directory with index.php.
if ($candidate !== false && str_starts_with($candidate, $docRoot) && is_dir($candidate)) {
    $index = $candidate . DIRECTORY_SEPARATOR . 'index.php';
    if (is_file($index)) {
        $_SERVER['SCRIPT_FILENAME'] = $index;
        $_SERVER['SCRIPT_NAME'] = rtrim($uriPath, '/') . '/index.php';
        $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
        chdir($candidate);
        require $index;
        return true;
    }
}

// 3. Moodle slash-arguments: /theme/styles.php/boost/12345/all, /pluginfile.php/...
if (preg_match('#^(/.+?\.php)(/.*)$#', $uriPath, $matches)) {
    $scriptRel = $matches[1];
    $pathInfo = $matches[2];
    $scriptAbs = realpath($docRoot . $scriptRel);
    if ($scriptAbs !== false && str_starts_with($scriptAbs, $docRoot) && is_file($scriptAbs)) {
        $_SERVER['SCRIPT_FILENAME'] = $scriptAbs;
        $_SERVER['SCRIPT_NAME'] = $scriptRel;
        $_SERVER['PATH_INFO'] = $pathInfo;
        $_SERVER['PHP_SELF'] = $scriptRel . $pathInfo;
        chdir(dirname($scriptAbs));
        require $scriptAbs;
        return true;
    }
}

// 4. Moodle 5.1 front router fallback (/r.php).
$router = $docRoot . DIRECTORY_SEPARATOR . 'r.php';
if (is_file($router)) {
    $_SERVER['SCRIPT_FILENAME'] = $router;
    $_SERVER['SCRIPT_NAME'] = '/r.php';
    $_SERVER['PATH_INFO'] = $uriPath;
    $_SERVER['PHP_SELF'] = '/r.php' . $uriPath;
    chdir($docRoot);
    require $router;
    return true;
}

http_response_code(404);
echo 'Not Found';
