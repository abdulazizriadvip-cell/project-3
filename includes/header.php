<?php
$pageTitle = $pageTitle ?? 'لوحة التحكم';
$activePage = $activePage ?? '';
$user = current_user();
$settings = ['currency' => 'EGP', 'theme' => 'light'];
if ($user) {
    $stmt = db()->prepare('SELECT currency, theme FROM user_settings WHERE user_id = ?');
    $stmt->execute([(int)$user['id']]);
    $settings = $stmt->fetch() ?: $settings;
}
?>
<!doctype html>
<html lang="ar" dir="rtl" data-theme="<?= e($settings['theme']) ?>" data-app-mode="server">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f5f7fb">
  <title><?= e($pageTitle) ?> | ميزانيتي</title>
  <link rel="stylesheet" href="public/css/style.css">
</head>
<body>
<?php if ($user): ?>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="index.php"><span class="brand-icon">م</span><span><b>ميزانيتي</b><small>إدارة أموالك بوعي</small></span></a>
    <div class="profile-mini"><span class="avatar">م</span><span><b><?= e($user['name']) ?></b><small>حساب شخصي</small></span></div>
    <nav class="side-nav">
      <a class="<?= $activePage === 'dashboard' ? 'active' : '' ?>" href="index.php"><i>▦</i>لوحة التحكم</a>
      <a class="<?= $activePage === 'income' ? 'active' : '' ?>" href="transactions.php?type=income"><i>↙</i>الدخل</a>
      <a class="<?= $activePage === 'expense' ? 'active' : '' ?>" href="transactions.php?type=expense"><i>↗</i>المصروفات</a>
      <a class="<?= $activePage === 'budget' ? 'active' : '' ?>" href="budget.php"><i>◷</i>الميزانية</a>
      <a class="<?= $activePage === 'goals' ? 'active' : '' ?>" href="goals.php"><i>◎</i>أهداف الادخار</a>
      <a class="<?= $activePage === 'reports' ? 'active' : '' ?>" href="reports.php"><i>▤</i>التقارير</a>
      <a class="<?= $activePage === 'assistant' ? 'active' : '' ?>" href="assistant.php"><i>✦</i>المساعد الذكي</a>
      <a class="<?= $activePage === 'settings' ? 'active' : '' ?>" href="settings.php"><i>⚙</i>الإعدادات</a>
    </nav>
    <form class="logout-form" action="auth.php" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="logout-link" type="submit">↩ تسجيل الخروج</button></form>
  </aside>
  <main class="main-content">
    <header class="topbar"><button class="icon-button mobile-menu" type="button" data-menu-toggle aria-label="فتح القائمة">☰</button><div><span class="eyebrow">مساحة أموالك الشخصية</span><h1><?= e($pageTitle) ?></h1></div><div class="top-actions"><a class="icon-button notification-button" href="notifications.php" aria-label="الإشعارات">♧</a><button class="icon-button" type="button" data-theme-toggle aria-label="تبديل الوضع">◐</button></div></header>
    <?php if ($message = take_flash()): ?><div class="alert alert-<?= e($message['type']) ?>"><?= e($message['message']) ?></div><?php endif; ?>
<?php else: ?>
<main class="auth-shell">
<?php endif; ?>
