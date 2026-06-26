<?php
/**
 * ChinulaPDF - 100% Self-Hosted PDF API
 * No iLovePDF. No API keys. No third-party services.
 * Powered by FPDI + TCPDF + Ghostscript on Render.com
 */

define('ROOT',    dirname(__DIR__));
define('TMP_DIR', ROOT . '/tmp');
define('UP_DIR',  ROOT . '/uploads');
define('MAX_MB',  50);

// ── Autoload ─────────────────────────────────────────────────────────────────
require ROOT . '/vendor/autoload.php';
use ChinulaPDF\PdfProcessor;

// ── CORS ─────────────────────────────────────────────────────────────────────
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// Ensure dirs exist
foreach ([TMP_DIR, UP_DIR] as $d) {
    if (!is_dir($d)) mkdir($d, 0755, true);
}

// Parse URI
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri    = rtrim($uri, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'];

// ── Serve frontend ────────────────────────────────────────────────────────────
if ($uri === '/') {
    $fp = ROOT . '/frontend/index.html';
    header('Content-Type: text/html; charset=utf-8');
    if (file_exists($fp)) readfile($fp);
    else echo '<h1>ChinulaPDF API is running</h1><p>Visit <a href="/api/test">/api/test</a> for diagnostics.</p>';
    exit;
}

// ── JSON helper ───────────────────────────────────────────────────────────────
header('Content-Type: application/json');
function ok($d)     { echo json_encode(['ok'=>true,'data'=>$d]); exit; }
function fail($m,$c=400){ http_response_code($c); echo json_encode(['ok'=>false,'error'=>$m]); exit; }

// ── Upload helpers ────────────────────────────────────────────────────────────
function saveUpload(string $key, string $exts='pdf'): string {
    if (empty($_FILES[$key])) fail("No file in field '$key'");
    $f = $_FILES[$key];
    if ($f['error'] !== UPLOAD_ERR_OK) fail('Upload error: ' . $f['error']);
    if ($f['size'] > MAX_MB*1048576) fail('File too large. Max '.MAX_MB.'MB');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, array_map('trim', explode(',', $exts)))) fail(".$ext not allowed");
    $path = UP_DIR.'/'.uniqid('up_',true).'.'.$ext;
    if (!move_uploaded_file($f['tmp_name'], $path)) fail('Could not save file');
    return $path;
}

function saveUploads(string $key, string $exts='pdf'): array {
    if (empty($_FILES[$key])) fail("No files in field '$key'");
    $files   = $_FILES[$key];
    $allowed = array_map('trim', explode(',', $exts));
    $paths   = [];
    $n       = is_array($files['name']) ? count($files['name']) : 1;
    for ($i=0; $i<$n; $i++) {
        $name = is_array($files['name'])     ? $files['name'][$i]     : $files['name'];
        $tmp  = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
        $err  = is_array($files['error'])    ? $files['error'][$i]    : $files['error'];
        $sz   = is_array($files['size'])     ? $files['size'][$i]     : $files['size'];
        if ($err !== UPLOAD_ERR_OK) fail("Error on file $i: code $err");
        if ($sz  > MAX_MB*1048576)  fail("File $name exceeds ".MAX_MB."MB");
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) fail(".$ext not allowed");
        $path = UP_DIR.'/'.uniqid('up_',true).'.'.$ext;
        if (!move_uploaded_file($tmp, $path)) fail("Could not save $name");
        $paths[] = $path;
    }
    return $paths;
}

function stream(string $path, string $name, string $mime='application/pdf'): void {
    if (!file_exists($path)) fail('Output file missing');
    header('Content-Type: '.$mime);
    header('Content-Disposition: attachment; filename="'.addslashes($name).'"');
    header('Content-Length: '.filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    @unlink($path);
    exit;
}

// ── Health ────────────────────────────────────────────────────────────────────
if ($uri === '/api/health') {
    $gs = shell_exec('gs --version 2>/dev/null');
    ok([
        'status'      => 'online',
        'php'         => PHP_VERSION,
        'ghostscript' => $gs ? trim($gs) : 'not found',
        'imagick'     => class_exists('\Imagick') ? 'yes' : 'no',
        'tmp'         => is_writable(TMP_DIR) ? 'writable' : 'NOT writable',
        'uploads'     => is_writable(UP_DIR)  ? 'writable' : 'NOT writable',
    ]);
}

// ── Diagnostics ───────────────────────────────────────────────────────────────
if ($uri === '/api/test') {
    header('Content-Type: text/plain; charset=utf-8');
    $gs  = shell_exec('gs --version 2>/dev/null');
    $im  = class_exists('\Imagick') ? 'available ✓' : 'not installed (PDF→JPG limited)';
    $fpdi= class_exists('\setasign\Fpdi\Fpdi') ? 'loaded ✓' : 'MISSING ✗ (run composer install)';
    $tcp = class_exists('\TCPDF') ? 'loaded ✓' : 'MISSING ✗ (run composer install)';
    echo "=== ChinulaPDF Self-Hosted Diagnostics ===\n\n";
    echo str_pad('Status',               30).': ONLINE ✓'."\n";
    echo str_pad('PHP version',          30).': '.PHP_VERSION."\n";
    echo str_pad('FPDI (merge/split)',   30).': '.$fpdi."\n";
    echo str_pad('TCPDF (image→pdf)',    30).': '.$tcp."\n";
    echo str_pad('Ghostscript',          30).': '.($gs ? 'v'.trim($gs).' ✓' : 'not found – compress & pdf→jpg limited')."\n";
    echo str_pad('Imagick',              30).': '.$im."\n";
    echo str_pad('tmp/ writable',        30).': '.(is_writable(TMP_DIR) ? 'yes ✓' : 'NO ✗')."\n";
    echo str_pad('uploads/ writable',    30).': '.(is_writable(UP_DIR)  ? 'yes ✓' : 'NO ✗')."\n";
    echo str_pad('upload_max_filesize',  30).': '.ini_get('upload_max_filesize')."\n";
    echo str_pad('post_max_size',        30).': '.ini_get('post_max_size')."\n";
    echo str_pad('memory_limit',         30).': '.ini_get('memory_limit')."\n";
    echo str_pad('max_execution_time',   30).': '.ini_get('max_execution_time')."s\n";
    echo "\n── Available Endpoints ────────────────────\n";
    echo "POST /api/merge         files[]=file1&files[]=file2\n";
    echo "POST /api/split         file=pdf [ranges=1,3-5]\n";
    echo "POST /api/compress      file=pdf [level=recommended|extreme|low]\n";
    echo "POST /api/rotate        file=pdf [angle=90|180|270]\n";
    echo "POST /api/watermark     file=pdf [text=...] [color=#hex] [opacity=0.25]\n";
    echo "POST /api/pagenumber    file=pdf\n";
    echo "POST /api/image-to-pdf  files[]=img1&files[]=img2\n";
    echo "POST /api/pdf-to-jpg    file=pdf [dpi=150]\n";
    echo "POST /api/extract       file=pdf ranges=1,3-5\n";
    echo "POST /api/repair        file=pdf\n";
    echo "\n✓ No API keys. No third party. 100% self-hosted.\n";
    exit;
}

// ── PDF Tool Routes ───────────────────────────────────────────────────────────
$proc = new PdfProcessor(TMP_DIR);

try {
    switch ($uri) {

        case '/api/merge':
            $paths  = saveUploads('files', 'pdf');
            $result = $proc->merge($paths);
            foreach ($paths as $p) @unlink($p);
            stream($result, 'chinulapdf_merged.pdf');
            break;

        case '/api/split':
            $path   = saveUpload('file', 'pdf');
            $ranges = $_POST['ranges'] ?? '';
            $result = $proc->split($path, $ranges);
            @unlink($path);
            stream($result, 'chinulapdf_split.zip', 'application/zip');
            break;

        case '/api/compress':
            $path   = saveUpload('file', 'pdf');
            $level  = $_POST['level'] ?? 'recommended';
            $result = $proc->compress($path, $level);
            @unlink($path);
            stream($result, 'chinulapdf_compressed.pdf');
            break;

        case '/api/rotate':
            $path   = saveUpload('file', 'pdf');
            $angle  = (int)($_POST['angle'] ?? 90);
            $result = $proc->rotate($path, $angle);
            @unlink($path);
            stream($result, 'chinulapdf_rotated.pdf');
            break;

        case '/api/watermark':
            $path    = saveUpload('file', 'pdf');
            $text    = $_POST['text']    ?? 'ChinulaPDF';
            $color   = $_POST['color']   ?? '#4efa8c';
            $opacity = (float)($_POST['opacity'] ?? 0.25);
            $result  = $proc->watermark($path, $text, $color, $opacity);
            @unlink($path);
            stream($result, 'chinulapdf_watermarked.pdf');
            break;

        case '/api/pagenumber':
            $path   = saveUpload('file', 'pdf');
            $result = $proc->addPageNumbers($path);
            @unlink($path);
            stream($result, 'chinulapdf_numbered.pdf');
            break;

        case '/api/image-to-pdf':
            $paths  = saveUploads('files', 'jpg,jpeg,png,gif,bmp,tiff,webp');
            $result = $proc->imageToPdf($paths);
            foreach ($paths as $p) @unlink($p);
            stream($result, 'chinulapdf_from_images.pdf');
            break;

        case '/api/pdf-to-jpg':
            $path   = saveUpload('file', 'pdf');
            $dpi    = (int)($_POST['dpi'] ?? 150);
            $result = $proc->pdfToImages($path, $dpi);
            @unlink($path);
            stream($result, 'chinulapdf_images.zip', 'application/zip');
            break;

        case '/api/extract':
            $path   = saveUpload('file', 'pdf');
            $ranges = $_POST['ranges'] ?? '';
            if (!$ranges) fail('Specify page ranges e.g. 1,3-5');
            $result = $proc->extractPages($path, $ranges);
            @unlink($path);
            stream($result, 'chinulapdf_extracted.pdf');
            break;

        case '/api/repair':
            $path   = saveUpload('file', 'pdf');
            $result = $proc->repair($path);
            @unlink($path);
            stream($result, 'chinulapdf_repaired.pdf');
            break;

        default:
            fail("Unknown endpoint: $uri", 404);
    }
} catch (\Exception $e) {
    fail($e->getMessage());
}
