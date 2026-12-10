<?php
// ============================================================
// ajax/get_vendor_doc.php  -  View Layer: opens one copy of a vendor bus (UC003 Vendor Bus)
// GET id=<vendor_bus_id>&type=grant|permit|licence[&download=1]
// Only the Administrative Assistant and the Head of Admin can open it (they assign and approve the vendor bus).
// ============================================================
require_once '../config/database.php';
requireRoles([User::AA, User::HOA]);

function vendorDocError(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $message;
    exit();
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$col = ['grant' => 'grant_copy_path', 'permit' => 'permit_copy_path', 'licence' => 'licence_copy_path'][(string)($_GET['type'] ?? '')] ?? null;
$bus = $id ? VendorBus::findByID($id) : null;
if (!$bus || !$col) { vendorDocError(404, 'Not found'); }

$root = realpath(__DIR__ . '/../uploads/documents');
$path = (string)$bus[$col];
$real = ($root !== false && $path !== '' && strpos($path, "\0") === false) ? realpath(__DIR__ . '/../' . $path) : false;
if ($real === false || !is_file($real) || !is_readable($real) || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0
    || in_array(basename($real), ['.htaccess', '.gitkeep'], true)) {
    vendorDocError(404, 'Not found');
}

$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
$mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream';
$disposition = ($mime !== 'application/octet-stream' && ($_GET['download'] ?? '') !== '1') ? 'inline' : 'attachment';
session_write_close();
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: ' . $disposition . '; filename="vendor-bus-' . $id . '-' . $_GET['type'] . '.' . $ext . '"');
header('Content-Length: ' . filesize($real));
header('Cache-Control: private, no-store');
readfile($real);
exit();
