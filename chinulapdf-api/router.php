<?php
/**
 * ChinulaPDF Router
 * Routes requests for PHP built-in server.
 * Static files served directly; everything else → public/index.php
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Serve static files from /frontend if they exist
$frontendFile = __DIR__ . '/frontend' . $uri;
if ($uri !== '/' && file_exists($frontendFile) && !is_dir($frontendFile)) {
    return false; // Let PHP serve it
}

// Everything else goes through the API handler
require_once __DIR__ . '/public/index.php';
