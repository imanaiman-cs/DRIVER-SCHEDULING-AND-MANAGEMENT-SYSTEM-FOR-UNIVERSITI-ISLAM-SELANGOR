<?php
// ============================================================
// ajax/notifications.php  -  NotificationUI (SDD_CLASS_111) actions from the bell menu (includes/sidebar.php)
//   POST action=delete&id=<notification_id>   removes one of the user's notifications
//   POST action=delete_read                   removes all the user's read notifications
//   POST action=delete_all                    removes all the user's notifications
//   POST action=read_all                      marks all the user's notifications as read
// Answers JSON: {"success": true, "unread": <count>, "removed": <count>}
// ============================================================
require_once '../config/database.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!isLoggedIn()) { http_response_code(401); echo json_encode(['success' => false, 'message' => 'Please sign in again.']); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['success' => false, 'message' => 'POST only.']); exit(); }

$uid = (int)$_SESSION['user_id'];
$ns = new NotificationService();
$act = (string)($_POST['action'] ?? '');
$removed = 0;
if ($act === 'delete') {
    $removed = $ns->deleteNotification((int)($_POST['id'] ?? 0), $uid) ? 1 : 0;
} elseif ($act === 'delete_read') {
    $removed = $ns->deleteRead($uid);
} elseif ($act === 'delete_all') {
    $removed = $ns->deleteAll($uid);
} elseif ($act === 'read_all') {
    $ns->markAllRead($uid);
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit();
}
$list = $ns->listForUser($uid, 1, 0);
echo json_encode(['success' => true, 'removed' => $removed, 'unread' => (int)$list['unread'],
                  'all_read_removed' => (int)$list['total'] - (int)$list['unread'] === 0]);
