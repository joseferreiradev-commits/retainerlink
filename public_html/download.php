<?php
/**
 * Secure PDF Download Handler
 * Serves PDFs from outside public_html directory
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/utils.php';

$linkId = sanitizeInput($_GET['id'] ?? '');
$fileType = sanitizeInput($_GET['type'] ?? 'signed'); // 'signed' or 'unsigned'

if (empty($linkId)) {
    http_response_code(400);
    die('Invalid request');
}

// Fetch retainer
$stmt = $pdo->prepare('SELECT * FROM retainers WHERE unique_link_id = ? LIMIT 1');
$stmt->execute([$linkId]);
$retainer = $stmt->fetch();

if (!$retainer) {
    http_response_code(404);
    die('Retainer not found');
}

// Determine which file to serve
if ($fileType === 'signed' && !empty($retainer['signed_pdf_path'])) {
    $filePath = $retainer['signed_pdf_path'];
    $fileName = 'retainer_' . $linkId . '_signed.pdf';
} elseif ($fileType === 'unsigned' && !empty($retainer['unsigned_pdf_path'])) {
    $filePath = $retainer['unsigned_pdf_path'];
    $fileName = 'retainer_' . $linkId . '.pdf';
} else {
    http_response_code(404);
    die('File not available');
}

// Security: Verify file exists and is within storage directory
if (!file_exists($filePath) || !is_file($filePath)) {
    http_response_code(404);
    die('File not found');
}

// Ensure the file is within the storage directory (prevent directory traversal)
$realPath = realpath($filePath);
$storagePath = realpath(STORAGE_PATH . 'pdfs/');
if ($realPath === false || strpos($realPath, $storagePath) !== 0) {
    http_response_code(403);
    die('Access denied');
}

// Verify file is a valid PDF
if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) !== 'pdf') {
    http_response_code(400);
    die('Invalid file type');
}

// Serve the file
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Read and output file in chunks for large files
$handle = fopen($filePath, 'rb');
if ($handle) {
    while (!feof($handle)) {
        echo fread($handle, 8192);
        flush();
    }
    fclose($handle);
} else {
    http_response_code(500);
    die('Failed to read file');
}

exit;
?>
