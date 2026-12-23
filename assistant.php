<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$periodKey = financial_month_key($pdo, $userId);
[$monthStart, $nextMonth] = financial_month_bounds($pdo, $userId, $periodKey);
$previousPeriod = (new DateTimeImmutable($periodKey . '-01'))->modify('-1 month')->format('Y-m');
[$previousStart] = financial_month_bounds($pdo, $userId, $previousPeriod);
$currency = currency_for($pdo, $userId);
$expenseStmt = $pdo->prepare('SELECT e.title, e.amount, e.transaction_date, COALESCE(c.name, "بدون تصنيف") AS category FROM expenses e LEFT JOIN categories c ON c.id = e.category_id AND c.user_id = e.user_id WHERE e.user_id = ? AND e.transaction_date >= ? AND e.transaction_date < ? ORDER BY e.transaction_date');
$expenseStmt->execute([$userId, $monthStart, $nextMonth]);
$expenses = $expenseStmt->fetchAll();
$previousStmt = $pdo->prepare('SELECT e.title, e.amount, e.transaction_date, COALESCE(c.name, "بدون تصنيف") AS category FROM expenses e LEFT JOIN categories c ON c.id = e.category_id AND c.user_id = e.user_id WHERE e.user_id = ? AND e.transaction_date >= ? AND e.transaction_date < ?');
$previousStmt->execute([$userId, $previousStart, $monthStart]);
$previousExpenses = $previousStmt->fetchAll();
$incomeSummary = financial_summary($pdo, $userId, $monthStart, $nextMonth);
$budgetStmt = $pdo->prepare('SELECT total_amount FROM budgets WHERE user_id = ? AND month_start = ?');
$budgetStmt->execute([$userId, $monthStart]);
$budget = (float)($budgetStmt->fetchColumn() ?: 0);

$analysis = null;
$analysisError = '';
if (!function_exists('proc_open')) {
    $analysisError = 'تشغيل Python غير متاح في إعداد PHP الحالي؛ فعّل proc_open على XAMPP.';
} else {
    global $config;
    $command = [$config['python_bin'], __DIR__ . '/python/financial_assistant.py'];
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__);
    if (!is_resource($process)) {
        $analysisError = 'تعذر تشغيل Python. تحقق من تثبيت Python وضبط PYTHON_BIN.';
    } else {
        $payload = json_encode([
            'today' => date('Y-m-d'),
            'period_start' => $monthStart,
            'period_end' => $nextMonth,
            'previous_period_start' => $previousStart,
            'previous_period_end' => $monthStart,
            'monthly_income' => $incomeSummary['income'],
            'budget' => $budget,
            'expenses' => $expenses,
            'previous_expenses' => $previousExpenses,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        fwrite($pipes[0], $payload);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            $analysisError = trim($stderr) ?: 'أعاد محلل Python حالة خطأ. راجع البيانات ومتطلبات التشغيل.';
        } else {
            $analysis = json_decode($stdout, true);
            if (!is_array($analysis) || isset($analysis['error'])) {
                $analysisError = is_array($analysis) ? (string)$analysis['error'] : 'استجابة محلل Python ليست بصيغة JSON صحيحة.';
            }
        }
    }
}
$activePage = 'assistant';
$pageTitle = 'المساعد المالي الذكي';
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow">تحليل فعلي من بياناتك</span><h2>مساعدك المالي الذكي</h2><p class="muted">يستخدم قواعد حسابية واضحة عبر Python. لا يستخدم نصائح عشوائية أو بيانات مستخدمين آخرين.</p></div><span class="python-badge">✦ Python</span></section>
<?php if ($analysisError): ?><div class="alert alert-error"><b>لم يعمل التحليل بعد.</b> <?= e($analysisError) ?><br><small>راجع README لتشغيل Python وربطه بـ PHP.</small></div><?php elseif ($analysis): ?>
<div class="alert alert-info">كل المؤشرات التالية تعتمد على معاملاتك حتى تاريخ <?= e(date('Y-m-d')) ?>. <?= e($analysis['note']) ?></div>
<section class="stat-grid three-col">
  <article class="stat-card"><div class="stat-label"><span>متوسط الإنفاق اليومي</span><span class="stat-icon blue">◷</span></div><strong><?= money($analysis['average_daily'], $currency) ?></strong><small>متوسط حتى اليوم، لا يمثل ضمانًا للمستقبل</small></article>
  <article class="stat-card"><div class="stat-label"><span>المتوقع حتى نهاية الشهر</span><span class="stat-icon violet">⌁</span></div><strong><?= money($analysis['projected_month_end'], $currency) ?></strong><small>تقدير حسب متوسط الإنفاق الحالي</small></article>
  <article class="stat-card"><div class="stat-label"><span>إنفاق الشهر الحالي</span><span class="stat-icon coral">↗</span></div><strong><?= money($analysis['month_spending'], $currency) ?></strong><small>الشهر السابق: <?= money($analysis['previous_month_spending'], $currency) ?></small></article>
</section>
<section class="dashboard-grid assistant-grid">
  <article class="panel span-all"><div class="panel-heading"><div><span class="eyebrow">ملخص الشهر</span><h3>اقتراحات قابلة للتفسير</h3></div><span class="python-badge">تحليل Python</span></div><?php if ($analysis['insights']): ?><div class="insight-list"><?php foreach ($analysis['insights'] as $index => $insight): ?><div class="insight-row"><span class="insight-index"><?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></span><p><?= e($insight) ?></p></div><?php endforeach; ?></div><?php else: ?><div class="empty-state">سجّل دخلًا ومصروفات ليتمكن المساعد من تحليلها.</div><?php endif; ?></article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">مراقبة الميزانية</span><h3>تنبيهات ذكية</h3></div></div><?php if ($analysis['alerts']): foreach ($analysis['alerts'] as $alert): ?><div class="alert alert-<?= $alert['level'] === 'danger' ? 'error' : 'warning' ?>"><?= e($alert['text']) ?></div><?php endforeach; else: ?><div class="empty-state compact">لا توجد إشارات تجاوز ملحوظة حسب البيانات المسجلة.</div><?php endif; ?></article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">مراجعة العادات</span><h3>مصروفات متكررة</h3></div></div><?php if ($analysis['repeated_expenses']): ?><div class="chip-list"><?php foreach ($analysis['repeated_expenses'] as $item): ?><span class="chip"><?= e($item) ?></span><?php endforeach; ?></div><p class="muted">تكرار الاسم لا يعني بالضرورة أن المصروف غير ضروري.</p><?php else: ?><div class="empty-state compact">لا توجد أسماء عمليات متكررة أكثر من مرة هذا الشهر.</div><?php endif; ?></article>
  <article class="panel span-all"><div class="panel-heading"><div><span class="eyebrow">مقارنة مع الشهر السابق</span><h3>التصنيفات التي زاد إنفاقها</h3></div></div><?php if ($analysis['category_increases']): ?><div class="category-increase-list"><?php foreach ($analysis['category_increases'] as $increase): ?><div class="category-increase"><span><?= e($increase['name']) ?></span><b>+<?= e($increase['percent']) ?>%</b><small><?= money($increase['total'], $currency) ?> هذا الشهر</small></div><?php endforeach; ?></div><?php else: ?><div class="empty-state compact">لا توجد زيادة قابلة للمقارنة، أو لا تتوفر مصروفات للشهر السابق.</div><?php endif; ?></article>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
