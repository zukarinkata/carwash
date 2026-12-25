<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/notifications.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

switch ($action) {
    case 'list':
        $notifications = getRecentNotifications(20);
        $unreadCount = getUnreadNotificationCount();
        echo json_encode([
            'ok' => true,
            'unread' => $unreadCount,
            'notifications' => $notifications,
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'unread_count':
        echo json_encode([
            'ok' => true,
            'unread' => getUnreadNotificationCount(),
        ]);
        break;

    case 'mark_read':
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            markNotificationRead($id);
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'ID نامعتبر']);
        }
        break;

    case 'mark_all_read':
        markAllNotificationsRead();
        echo json_encode(['ok' => true]);
        break;

    default:
        echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
        break;
}
