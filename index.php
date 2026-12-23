<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$currency = currency_for($pdo, $userId);
$month = financial_month_key($pdo, $userId);
[$monthStart, $monthEnd] = financial_month_bounds($pdo, $userId, $month);
$monthSummary = financial_summary($pdo, $userId, $monthStart, $monthEnd);
$allSummary = financial_summary($pdo, $userId, '1000-01-01', date('Y-m-d', strtotime('tomorrow')));
$budgetStmt = $pdo->prepare('SELECT id, total_amount FROM budgets WHERE user_id = ? AND month_start = ?');
$budgetStmt->execute([$userId, $monthStart]);
$budget = $budgetStmt->fetch() ?: ['id' => null, 'total_amount' => 0];
$monthExpenses = $monthSummary['expenses'];
$budgetRemaining = max(0, (float)$budget['total_amount'] - $monthExpenses);
$transactionCount = $pdo->prepare('(SELECT COUNT(*) FROM income WHERE user_id = ?) + (SELECT COUNT(*) FROM expenses WHERE user_id = ?)');
$transactionCount->execute([$userId, $userId]);
$count = (int)$transactionCount->fetchColumn();
$savingRate = $monthSummary['income'] > 0
    ? max(0, ($monthSummary['income'] - $monthExpenses) / $monthSummary['income'] * 100)
    : 0;
$goalsStmt = $pdo->prepare('SELECT g.id, g.name, g.target_amount, COALESCE(SUM(s.amount),0) AS saved FROM savings_goals g LEFT JOIN savings_transactions s ON s.goal_id = g.id AND s.user_id = g.user_id WHERE g.user_id = ? GROUP BY g.id ORDER BY g.created_at DESC LIMIT 3');
$goalsStmt->execute([$userId]);
$goals = $goalsStmt->fetchAll();
$reminders = $pdo->prepare('SELECT daily_reminders FROM user_settings WHERE user_id = ?');
$reminders->execute([$userId]);
if ((bool)$reminders->fetchColumn()) {
    $todayActivity = $pdo->prepare('(SELECT COUNT(*) FROM income WHERE user_id = ? AND transaction_date = CURRENT_DATE()) + (SELECT COUNT(*) FROM expenses WHERE user_id = ? AND transaction_date = CURRENT_DATE())');
    $todayActivity->execute([$userId, $userId]);
    $hasActivity = (int)$todayActivity->fetchColumn() > 0;
    $todayReminder = $pdo->prepare("SELECT id FROM notifications WHERE user_id = ? AND type = 'daily_reminder' AND DATE(created_at) = CURRENT_DATE() LIMIT 1");
    $todayReminder->execute([$userId]);
    if (!$hasActivity && !$todayReminder->fetchColumn()) {
        $insertReminder = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'daily_reminder', ?)");
        $insertReminder->execute([$userId, 'تذكير لطيف: سجّل دخل اليوم ومصروفاته لتحصل على ملخص مالي أدق.']);
    }
}
$expenseByCategory = $pdo->prepare('SELECT c.name, COALESCE(SUM(e.amount),0) AS total FROM categories c LEFT JOIN expenses e ON e.category_id = c.id AND e.user_id = ? AND e.transaction_date >= ? AND e.transaction_date < ? WHERE c.user_id = ? AND c.type = "expense" AND c.is_active = 1 GROUP BY c.id ORDER BY total DESC LIMIT 6');
$expenseByCategory->execute([$userId, $monthStart, $monthEnd, $userId]);
$categoryRows = $expenseByCategory->fetchAll();
$trendLabels = [];
$incomeTrend = [];
$expenseTrend = [];
for ($offset = 5; $offset >= 0; $offset--) {
    $monthTimestamp = strtotime('-' . $offset . ' months', strtotime($monthStart));
    $trendMonth = date('Y-m', $monthTimestamp);
    [$trendStart, $trendEnd] = financial_month_bounds($pdo, $userId, $trendMonth);
    $trend = financial_summary($pdo, $userId, $trendStart, $trendEnd);
    $trendLabels[] = date('m/Y', strtotime($trendStart));
    $incomeTrend[] = $trend['income'];
    $expenseTrend[] = $trend['expenses'];
}
$recent = $pdo->prepare('(SELECT i.id, i.source AS title, i.amount, i.transaction_date, "income" AS kind, c.name AS category FROM income i LEFT JOIN categories c ON c.id = i.category_id WHERE i.user_id = ?) UNION ALL (SELECT e.id, e.title, e.amount, e.transaction_date, "expense" AS kind, c.name AS category FROM expenses e LEFT JOIN categories c ON c.id = e.category_id WHERE e.user_id = ?) ORDER BY transaction_date DESC, id DESC LIMIT 7');
$recent->execute([$userId, $userId]);
$recentRows = $recent->fetchAll();
$unreadStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
$unreadStmt->execute([$userId]);
$unread = (int)$unreadStmt->fetchColumn();
$categoryNames = array_column($categoryRows, 'name');
$categoryValues = array_map('floatval', array_column($categoryRows, 'total'));
$pageTitle = 'لوحة التحكم';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="welcome-row">
  <div><span class="eyebrow">ملخص شهر <?= e(date('F Y')) ?></span><h2>أهلاً <?= e($user['name']) ?>، هذه صورتك المالية الآن.</h2><p class="muted">الأرقام محسوبة من العمليات المسجلة في حسابك.</p></div>
  <a class="button button-primary" href="transactions.php?type=expense&new=1">＋ أضف مصروفًا</a>
</section>
<section class="stat-grid">
  <article class="stat-card stat-balance"><div class="stat-label"><span>الرصيد التقديري</span><span class="stat-icon">◈</span></div><strong><?= money($allSummary['income'] - $allSummary['expenses'], $currency) ?></strong><small>إجمالي الدخل ناقص المصروفات المسجلة</small></article>
  <article class="stat-card"><div class="stat-label"><span>دخل هذا الشهر</span><span class="stat-icon green">↙</span></div><strong><?= money($monthSummary['income'], $currency) ?></strong><small>من <?= e(date('Y-m-01')) ?> إلى اليوم</small></article>
  <article class="stat-card"><div class="stat-label"><span>مصروفات هذا الشهر</span><span class="stat-icon coral">↗</span></div><strong><?= money($monthExpenses, $currency) ?></strong><small>تتبع الإنفاق حسب التصنيف</small></article>
  <article class="stat-card"><div class="stat-label"><span>المتبقي من الميزانية</span><span class="stat-icon violet">◷</span></div><strong><?= money($budgetRemaining, $currency) ?></strong><small><?= $budget['total_amount'] > 0 ? e(number_format($monthExpenses / (float)$budget['total_amount'] * 100, 0)) . '% مستهلكة' : 'حدّد ميزانيتك الشهرية' ?></small></article>
  <article class="stat-card"><div class="stat-label"><span>نسبة الادخار</span><span class="stat-icon green">◎</span></div><strong><?= number_format($savingRate, 1) ?>%</strong><small>من صافي دخل هذا الشهر</small></article>
  <article class="stat-card"><div class="stat-label"><span>العمليات المسجلة</span><span class="stat-icon blue">▤</span></div><strong><?= number_format($count) ?></strong><small>دخل ومصروفات</small></article>
</section>
<section class="dashboard-grid">
  <article class="panel chart-panel"><div class="panel-heading"><div><span class="eyebrow">نظرة شهرية</span><h3>الدخل مقابل المصروفات</h3></div><span class="chart-legend"><i class="legend-income"></i>دخل <i class="legend-expense"></i>مصروفات</span></div><canvas id="incomeExpenseChart" height="220" data-income="<?= e($monthSummary['income']) ?>" data-expense="<?= e($monthExpenses) ?>"></canvas></article>
  <article class="panel chart-panel"><div class="panel-heading"><div><span class="eyebrow">آخر ستة أشهر</span><h3>تطور الدخل والإنفاق</h3></div></div><canvas id="sixMonthChart" height="205" data-labels="<?= e(json_encode($trendLabels)) ?>" data-income="<?= e(json_encode($incomeTrend)) ?>" data-expense="<?= e(json_encode($expenseTrend)) ?>"></canvas></article>
  <article class="panel budget-panel"><div class="panel-heading"><div><span class="eyebrow">خطتك لهذا الشهر</span><h3>استهلاك الميزانية</h3></div><a href="budget.php">التفاصيل ←</a></div>
    <?php $budgetRatio = (float)$budget['total_amount'] > 0 ? min(100, $monthExpenses / (float)$budget['total_amount'] * 100) : 0; ?>
    <div class="budget-amount"><strong><?= money($monthExpenses, $currency) ?></strong><span>من <?= money($budget['total_amount'], $currency) ?></span></div>
    <div class="progress-track"><span class="<?= $budgetRatio >= 90 ? 'danger' : '' ?>" style="width:<?= e($budgetRatio) ?>%"></span></div><div class="progress-caption"><span><?= number_format($budgetRatio, 0) ?>% مستخدم</span><span><?= money($budgetRemaining, $currency) ?> متبقية</span></div>
    <p class="soft-note"><?= $budget['total_amount'] > 0 ? ($budgetRatio >= 90 ? 'اقتربت من الحد الشهري، راجع إنفاقك قبل أي عملية جديدة.' : 'أنت تتابع ميزانيتك بشكل جيد. استمر على هذا النهج.') : 'أنشئ ميزانية شهرية لتفعيل متابعة الاستهلاك والتنبيهات.' ?></p>
  </article>
  <article class="panel category-panel"><div class="panel-heading"><div><span class="eyebrow">أين يذهب إنفاقك؟</span><h3>المصروفات حسب التصنيف</h3></div><a href="reports.php">التقرير ←</a></div>
    <?php if (array_sum($categoryValues) > 0): ?><canvas id="categoryChart" height="220" data-labels="<?= e(json_encode($categoryNames, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>" data-values="<?= e(json_encode($categoryValues)) ?>"></canvas><?php else: ?><div class="empty-state compact">أضف مصروفاتك لعرض توزيعها هنا.</div><?php endif; ?>
  </article>
  <article class="panel transactions-panel"><div class="panel-heading"><div><span class="eyebrow">آخر ما سجلته</span><h3>أحدث العمليات</h3></div><a href="reports.php">عرض الكل ←</a></div>
    <?php if ($recentRows): ?><div class="transaction-list"><?php foreach ($recentRows as $row): ?><div class="transaction-row"><span class="transaction-symbol <?= $row['kind'] === 'income' ? 'positive' : 'negative' ?>"><?= $row['kind'] === 'income' ? '↙' : '↗' ?></span><span class="transaction-title"><b><?= e($row['title']) ?></b><small><?= e($row['category'] ?: 'بدون تصنيف') ?> · <?= e($row['transaction_date']) ?></small></span><strong class="<?= $row['kind'] === 'income' ? 'text-income' : 'text-expense' ?>"><?= $row['kind'] === 'income' ? '+' : '−' ?><?= money($row['amount'], $currency) ?></strong></div><?php endforeach; ?></div><?php else: ?><div class="empty-state compact">لا توجد عمليات بعد. ابدأ بإضافة أول دخل أو مصروف.</div><?php endif; ?>
  </article>
  <article class="panel goals-panel"><div class="panel-heading"><div><span class="eyebrow">خطوات صغيرة تصنع فرقًا</span><h3>أهداف الادخار</h3></div><a href="goals.php">كل الأهداف ←</a></div>
    <?php if ($goals): foreach ($goals as $goal): $percent = min(100, (float)$goal['saved'] / (float)$goal['target_amount'] * 100); ?><div class="goal-line"><div class="goal-line-head"><b><?= e($goal['name']) ?></b><span><?= number_format($percent, 0) ?>%</span></div><div class="progress-track"><span class="violet-fill" style="width:<?= e($percent) ?>%"></span></div><small><?= money($goal['saved'], $currency) ?> من <?= money($goal['target_amount'], $currency) ?></small></div><?php endforeach; else: ?><div class="empty-state compact">أضف هدفًا للادخار واجعله أقرب خطوة بخطوة.</div><?php endif; ?>
  </article>
  <article class="panel notifications-panel"><div class="panel-heading"><div><span class="eyebrow">ابقَ على اطلاع</span><h3>التنبيهات المالية</h3></div><a href="notifications.php">عرض (<?= $unread ?>) ←</a></div>
    <?php if ($unread): ?><p class="notification-summary">لديك <?= $unread ?> تنبيه غير مقروء. راجع الميزانية والتحديثات الخاصة بحسابك.</p><?php else: ?><div class="empty-state compact">لا توجد تنبيهات جديدة.</div><?php endif; ?>
  </article>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
