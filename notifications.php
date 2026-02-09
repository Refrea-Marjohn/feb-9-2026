<?php
$notification_items = $notification_items ?? [];
$notification_count = $notification_count ?? 0;

$notif_conn = null;
if (defined('DB_HOST') && defined('DB_USER') && defined('DB_PASS') && defined('DB_NAME')) {
    $notif_conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
}

if ($notif_conn && isset($_SESSION['user_id']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int) $_SESSION['user_id'];
    $action = $_POST['action'] ?? '';
    $is_ajax = isset($_POST['ajax']) && $_POST['ajax'] === '1';
    $success = false;

    if ($action === 'mark_all_read' || isset($_POST['mark_all_read'])) {
        $mark_stmt = $notif_conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        if ($mark_stmt) {
            $mark_stmt->bind_param("i", $user_id);
            $success = $mark_stmt->execute();
            $mark_stmt->close();
        }
    } elseif ($action === 'mark_one_read' && isset($_POST['notification_id'])) {
        $notification_id = (int) $_POST['notification_id'];
        if ($notification_id > 0) {
            $mark_stmt = $notif_conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id = ?");
            if ($mark_stmt) {
                $mark_stmt->bind_param("ii", $user_id, $notification_id);
                $success = $mark_stmt->execute();
                $mark_stmt->close();
            }
        }
    }

    if ($is_ajax && $action !== '') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => (bool) $success
        ]);
        exit;
    }
}

if ($notif_conn && isset($_SESSION['user_id'])) {
    $user_id = (int) $_SESSION['user_id'];
    $count_stmt = $notif_conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0");
    if ($count_stmt) {
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $notification_count = (int) ($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();
    }

    $list_stmt = $notif_conn->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    if ($list_stmt) {
        $list_stmt->bind_param("i", $user_id);
        $list_stmt->execute();
        $result = $list_stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $notification_items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => $row['title'] ?? '',
                'message' => $row['message'] ?? '',
                'time' => !empty($row['created_at']) ? date('M d, Y h:i A', strtotime($row['created_at'])) : '',
                'is_read' => (int) ($row['is_read'] ?? 0) === 1
            ];
        }
        $list_stmt->close();
    }
}

$notification_count = max(0, (int) $notification_count);
?>
<button class="icon-button notification-button" title="Notifications" type="button" aria-label="Notifications">
    <i class="fas fa-bell"></i>
    <?php if ($notification_count > 0): ?>
        <span class="notification-badge"><?php echo $notification_count; ?></span>
    <?php endif; ?>
</button>
<div class="notification-panel" id="notificationPanel">
    <div class="notification-header">
        <div class="notification-title-row">
            <i class="fas fa-bell"></i> Notifications
        </div>
        <div class="notification-actions">
            <button type="button" class="notification-mark-btn" data-action="mark_all_read">
                <i class="fas fa-check-double"></i> Mark all as read
            </button>
        </div>
    </div>
    <?php if (empty($notification_items)): ?>
        <div class="notification-empty">No notifications yet.</div>
    <?php else: ?>
        <?php foreach ($notification_items as $item): ?>
            <div class="notification-item <?php echo !empty($item['is_read']) ? 'is-read' : 'is-unread'; ?>" data-notification-id="<?php echo (int) ($item['id'] ?? 0); ?>">
                <div class="notification-item-top">
                    <div class="notification-title"><?php echo htmlspecialchars($item['title'] ?? ''); ?></div>
                    <?php if (empty($item['is_read'])): ?>
                        <button type="button" class="notification-item-mark" data-mark-read title="Mark as read" aria-label="Mark as read">
                            <i class="fas fa-check"></i>
                        </button>
                    <?php endif; ?>
                </div>
                <div class="notification-message"><?php echo htmlspecialchars($item['message'] ?? ''); ?></div>
                <div class="notification-time"><?php echo htmlspecialchars($item['time'] ?? ''); ?></div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
