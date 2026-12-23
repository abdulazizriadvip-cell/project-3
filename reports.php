<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$currency = currency_for($pdo, $userId);
$today = date('Y-m-d');
$from = valid_date($_GET['from'] ?? null) ?: date('Y-m-01');
$to = valid_date($_GET['to'] ?? null) ?: $today;
$error = $from > $to ? 'تاريخ البداية يجب أن يسبق تاريخ النهاية.' : '';
$incomeTotal = 0.0;
$expenseTotal = 0.0;
$rows = [];
$byCategory = [];
$dailySeries = [];
$goals = [];
if (!$error) {
    $incomeStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM income WHERE user_id = ? AND transaction_date BETWEEN ? AND ?');
    $incomeStmt->execute([$userId, $from, $to]);
    $incomeTotal = (float)$incomeStmt->fetchColumn();
    $expenseStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ? AND transaction_date BETWEEN ? AND ?');
    $expenseStmt->execute([$userId, $from, $to]);
    $expenseTotal = (float)$expenseStmt->fetchColumn();
    $transactions = $pdo->prepare('(SELECT i.id, i.source AS title, i.amount, i.transaction_date, "income" AS kind, c.name AS category FROM income i LEFT JOIN categories c ON c.id = i.category_id WHERE i.user_id = ? AND i.transaction_date BETWEEN ? AND ?) UNION ALL (SELECT e.id, e.title, e.amount, e.transaction_date, "expense" AS kind, c.name AS category FROM expenses e LEFT JOIN categories c ON c.id = e.category_id WHERE e.user_id = ? AND e.transaction_date BETWEEN ? AND ?) ORDER BY transaction_date DESC, id DESC');
    $transactions->execute([$userId, $from, $to, $userId, $from, $to]);
    $rows = $transactions->fetchAll();
    $categoryStmt = $pdo->prepare('SELECT c.name, COALESCE(SUM(e.amount),0) AS total FROM expenses e LEFT JOIN categories c ON c.id = e.category_id WHERE e.user_id = ? AND e.transaction_date BETWEEN ? AND ? GROUP BY e.category_id, c.name ORDER BY total DESC');
    $categoryStmt->execute([$userId, $from, $to]);
    $byCategory = $categoryStmt->fetchAll();
    $dailyStmt = $pdo->prepare('SELECT transaction_date, COALESCE(SUM(amount),0) AS total FROM expenses WHERE user_id = ? AND transaction_date BETWEEN ? AND ? GROUP BY transaction_date ORDER BY transaction_date');
    $dailyStmt->execute([$userId, $from, $to]);
    $dailySeries = $dailyStmt->fetchAll();
    $goalStmt = $pdo->prepare('SELECT g.name, g.target_amount, COALESCE(SUM(s.amount),0) AS saved FROM savings_goals g LEFT JOIN savings_transactions s ON s.goal_id = g.id AND s.user_id = g.user_id AND s.transaction_date BETWEEN ? AND ? WHERE g.user_id = ? GROUP BY g.id');
    $goalStmt->execute([$from, $to, $userId]);
    $goals = $goalStmt->fetchAll();
}
$daily = financial_summary($pdo, $userId, $today, date('Y-m-d', strtotime('tomorrow')));
$monthStart = date('Y-m-01');
$monthSummary = financial_summary($pdo, $userId, $monthStart, date('Y-m-d', strtotime('tomorrow')));
$yearStart = date('Y-01-01');
$yearSummary = financial_summary($pdo, $userId, $yearStart, date('Y-m-d', strtotime('tomorrow')));

if (($_GET['export'] ?? '') === 'csv' && !$error) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="finance-report-' . $from . '-to-' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');
    fputcsv($output, ['العملية', 'النوع', 'التصنيف', 'المبلغ', 'التاريخ']);
    foreach ($rows as $row) {
        $title = (string)$row['title'];
        if (preg_match('/^[=+\-@]/u', $title)) {
            $title = "'" . $title;
        }
        fputcsv($output, [$title, $row['kind'] === 'income' ? 'دخل' : 'مصروف', $row['category'] ?: 'بدون تصنيف', $row['amount'], $row['transaction_date']]);
    }
    fclose($output);
    exit;
}

$activePage = 'reports';
$pageTitle = 'التقارير والتحليلات';
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow">أرقام تساعدك على القرار</span><h2>تقاريرك المالية</h2><p class="muted">اختر فترة زمنية لمراجعة الدخل والمصروفات والادخار.</p></div><div class="report-actions"><button class="button button-secondary" type="button" onclick="window.print()">طباعة / حفظ PDF</button><a class="button button-primary" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=csv">تصدير Excel (CSV)</a></div></section>
<section class="panel"><form class="filter-form report-filter" method="get"><label>من<input type="date" name="from" value="<?= e($from) ?>" required></label><label>إلى<input type="date" name="to" value="<?= e($to) ?>" required></label><button class="button button-secondary" type="submit">إنشاء التقرير</button></form></section>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php else: ?>
<section class="stat-grid three-col">
  <article class="stat-card"><div class="stat-label"><span>اليوم</span><span class="stat-icon blue">◷</span></div><strong><?= money($daily['income'] - $daily['expenses'], $currency) ?></strong><small>دخل <?= money($daily['income'], $currency) ?> · مصروف <?= money($daily['expenses'], $currency) ?></small></article>
  <article class="stat-card"><div class="stat-label"><span>هذا الشهر</span><span class="stat-icon green">↙</span></div><strong><?= money($monthSummary['income'] - $monthSummary['expenses'], $currency) ?></strong><small>دخل <?= money($monthSummary['income'], $currency) ?> · مصروف <?= money($monthSummary['expenses'], $currency) ?></small></article>
  <article class="stat-card"><div class="stat-label"><span>هذا العام</span><span class="stat-icon violet">▤</span></div><strong><?= money($yearSummary['income'] - $yearSummary['expenses'], $currency) ?></strong><small>دخل <?= money($yearSummary['income'], $currency) ?> · مصروف <?= money($yearSummary['expenses'], $currency) ?></small></article>
</section>
<section class="dashboard-grid reports-grid">
  <article class="panel chart-panel"><div class="panel-heading"><div><span class="eyebrow"><?= e($from) ?> — <?= e($to) ?></span><h3>مقارنة الدخل والمصروفات</h3></div></div><div class="report-total-grid"><div><small>إجمالي الدخل</small><b class="text-income"><?= money($incomeTotal, $currency) ?></b></div><div><small>إجمالي المصروفات</small><b class="text-expense"><?= money($expenseTotal, $currency) ?></b></div><div><small>صافي الفترة</small><b><?= money($incomeTotal - $expenseTotal, $currency) ?></b></div></div><canvas id="incomeExpenseChart" height="180" data-income="<?= e($incomeTotal) ?>" data-expense="<?= e($expenseTotal) ?>"></canvas></article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">توزيع الإنفاق</span><h3>حسب التصنيف</h3></div></div><?php if ($byCategory): ?><canvas id="categoryChart" height="220" data-labels="<?= e(json_encode(array_column($byCategory, 'name'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>" data-values="<?= e(json_encode(array_map('floatval', array_column($byCategory, 'total')))) ?>"></canvas><?php else: ?><div class="empty-state compact">لا توجد مصروفات في هذه الفترة.</div><?php endif; ?></article>
  <article class="panel chart-panel"><div class="panel-heading"><div><span class="eyebrow">المصروفات اليومية</span><h3>تطور الصرف خلال الفترة</h3></div></div><?php if ($dailySeries): ?><canvas id="dailyExpenseChart" height="210" data-labels="<?= e(json_encode(array_column($dailySeries, 'transaction_date'))) ?>" data-values="<?= e(json_encode(array_map('floatval', array_column($dailySeries, 'total')))) ?>"></canvas><?php else: ?><div class="empty-state compact">أضف مصروفات حتى يظهر اتجاه الإنفاق.</div><?php endif; ?></article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">ادخار مرتبط بالأهداف</span><h3>مساهمات الفترة</h3></div></div><?php if ($goals): ?><div class="transaction-list"><?php foreach ($goals as $goal): ?><div class="transaction-row"><span class="transaction-symbol positive">◎</span><span class="transaction-title"><b><?= e($goal['name']) ?></b><small>من الهدف <?= money($goal['target_amount'], $currency) ?></small></span><strong class="text-income"><?= money($goal['saved'], $currency) ?></strong></div><?php endforeach; ?></div><?php else: ?><div class="empty-state compact">لم تسجل مساهمات ادخار بهذه الفترة.</div><?php endif; ?></article>
  <article class="panel span-all"><div class="panel-heading"><div><span class="eyebrow">سجل الفترة</span><h3>العمليات المالية (<?= count($rows) ?>)</h3></div><button class="button button-quiet print-hide" type="button" onclick="window.print()">طباعة هذا التقرير</button></div><div class="table-wrap"><table><thead><tr><th>العملية</th><th>النوع</th><th>التصنيف</th><th>المبلغ</th><th>التاريخ</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= e($row['title']) ?></td><td><?= $row['kind'] === 'income' ? 'دخل' : 'مصروف' ?></td><td><?= e($row['category'] ?: 'بدون تصنيف') ?></td><td class="<?= $row['kind'] === 'income' ? 'text-income' : 'text-expense' ?>"><?= money($row['amount'], $currency) ?></td><td><?= e($row['transaction_date']) ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state">لا توجد بيانات في الفترة المختارة.</div></td></tr><?php endif; ?></tbody></table></div></article>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
