<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if ($id > 0) {
        $read = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $read->execute([$id, $userId]);
    } elseif (($_POST['action'] ?? '') === 'read_all') {
        $read = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $read->execute([$userId]);
    }
    flash('تم تحديث حالة الإشعارات.');
    redirect('notifications.php');
}
$stmt = $pdo->prepare('SELECT id, type, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100');
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();
$activePage = '';
$pageTitle = 'الإشعارات';
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow">متابعة حسابك</span><h2>الإشعارات المالية</h2><p class="muted">تنبيهات ميزانيتك وتحديثات عملياتك وأهدافك.</p></div><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="button button-secondary" type="submit">تحديد الكل كمقروء</button></form></section>
<section class="panel notification-list"><?php foreach ($notifications as $notification): ?><article class="notification-item <?= $notification['is_read'] ? 'read' : '' ?>"><span class="notification-dot"></span><div class="notification-body"><p><?= e($notification['message']) ?></p><small><?= e($notification['created_at']) ?></small></div><?php if (!$notification['is_read']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$notification['id'] ?>"><button class="button button-quiet" type="submit">تحديد كمقروء</button></form><?php else: ?><span class="muted">مقروء</span><?php endif; ?></article><?php endforeach; ?><?php if (!$notifications): ?><div class="empty-state">لا توجد إشعارات بعد. ستظهر تنبيهات الميزانية والأهداف هنا.</div><?php endif; ?></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
