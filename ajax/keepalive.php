<?php
// ============================================================
// ajax/keepalive.php  -  pinged every 10 minutes by the signed-in pages (includes/sidebar.php)
// so the PHP session is not deleted while a page stays open.
// ============================================================
require_once '../config/database.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['success' => isLoggedIn()]);
