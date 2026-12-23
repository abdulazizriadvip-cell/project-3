<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$currency = currency_for($pdo, $userId);
$month = (string)($_GET['month'] ?? financial_month_key($pdo, $userId));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = financial_month_key($pdo, $userId);
}
[$start, $end] = financial_month_bounds($pdo, $userId, $month);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postedMonth = (string)($_POST['month'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $postedMonth)) {
        $error = 'الشهر المحدد غير صالح.';
    } else {
        [$postedStart] = financial_month_bounds($pdo, $userId, $postedMonth);
        $totalAmount = valid_amount($_POST['total_amount'] ?? null, true);
        $categoryAmounts = $_POST['category_amounts'] ?? [];
        if ($totalAmount === null || !is_array($categoryAmounts)) {
            $error = 'أدخل مبلغ الميزانية بصيغة صحيحة.';
        } else {
            $pdo->beginTransaction();
            try {
                $currentStmt = $pdo->prepare('SELECT id, total_amount FROM budgets WHERE user_id = ? AND month_start = ? FOR UPDATE');
                $currentStmt->execute([$userId, $postedStart]);
                $current = $currentStmt->fetch();
                if ($current) {
                    $save = $pdo->prepare('UPDATE budgets SET total_amount = ? WHERE id = ? AND user_id = ?');
                    $save->execute([$totalAmount, (int)$current['id'], $userId]);
                    $budgetId = (int)$current['id'];
                } else {
                    $save = $pdo->prepare('INSERT INTO budgets (user_id, month_start, total_amount) VALUES (?, ?, ?)');
                    $save->execute([$userId, $postedStart, $totalAmount]);
                    $budgetId = (int)$pdo->lastInsertId();
                }
                $history = $pdo->prepare('INSERT INTO budget_history (user_id, budget_id, old_amount, new_amount) VALUES (?, ?, ?, ?)');
                $history->execute([$userId, $budgetId, $current['total_amount'] ?? null, $totalAmount]);
                $ownedCategory = $pdo->prepare("SELECT id FROM categories WHERE id = ? AND user_id = ? AND type = 'expense' AND is_active = 1");
                $saveCategory = $pdo->prepare('INSERT INTO budget_categories (budget_id, category_id, amount) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE amount = VALUES(amount)');
                foreach ($categoryAmounts as $categoryId => $rawAmount) {
                    if ($rawAmount === '') {
                        continue;
                    }
                    $categoryId = filter_var($categoryId, FILTER_VALIDATE_INT);
                    $amount = valid_amount($rawAmount, true);
                    if (!$categoryId || $amount === null) {
                        throw new InvalidArgumentException('إحدى ميزانيات التصنيفات غير صالحة.');
                    }
                    $ownedCategory->execute([$categoryId, $userId]);
                    if (!$ownedCategory->fetchColumn()) {
                        throw new InvalidArgumentException('لا يمكن تغيير ميزانية تصنيف لا يتبع حسابك.');
                    }
                    $saveCategory->execute([$budgetId, $categoryId, $amount]);
                }
                audit($pdo, $userId, 'save', 'budget', $budgetId);
                $pdo->commit();
                flash('تم حفظ الميزانية وسجل تعديلها.');
                redirect('budget.php?month=' . urlencode($postedMonth));
            } catch (InvalidArgumentException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }
    }
}

$budgetStmt = $pdo->prepare('SELECT id, total_amount FROM budgets WHERE user_id = ? AND month_start = ?');
$budgetStmt->execute([$userId, $start]);
$budget = $budgetStmt->fetch() ?: ['id' => null, 'total_amount' => 0];
$spentStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ? AND transaction_date >= ? AND transaction_date < ?');
$spentStmt->execute([$userId, $start, $end]);
$spent = (float)$spentStmt->fetchColumn();
$categories = categories_for($pdo, $userId, 'expense');
$categoryBudgets = [];
$categorySpend = [];
if ($budget['id']) {
    $categoryBudgetStmt = $pdo->prepare('SELECT category_id, amount FROM budget_categories WHERE budget_id = ?');
    $categoryBudgetStmt->execute([(int)$budget['id']]);
    foreach ($categoryBudgetStmt->fetchAll() as $item) {
        $categoryBudgets[(int)$item['category_id']] = (float)$item['amount'];
    }
}
$categorySpendStmt = $pdo->prepare('SELECT category_id, COALESCE(SUM(amount),0) AS total FROM expenses WHERE user_id = ? AND transaction_date >= ? AND transaction_date < ? GROUP BY category_id');
$categorySpendStmt->execute([$userId, $start, $end]);
foreach ($categorySpendStmt->fetchAll() as $item) {
    $categorySpend[(int)$item['category_id']] = (float)$item['total'];
}
$historyStmt = $pdo->prepare('SELECT old_amount, new_amount, changed_at FROM budget_history WHERE user_id = ? AND budget_id = ? ORDER BY changed_at DESC LIMIT 10');
$historyStmt->execute([$userId, $budget['id']]);
$history = $budget['id'] ? $historyStmt->fetchAll() : [];
$ratio = (float)$budget['total_amount'] > 0 ? min(100, $spent / (float)$budget['total_amount'] * 100) : 0;
$activePage = 'budget';
$pageTitle = 'الميزانية الشهرية';
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow"><?= e($month) ?></span><h2>خطتك المالية لهذا الشهر</h2><p class="muted">تابع الاستهلاك العام والتصنيفات، ويمكنك الرجوع إلى سجل التعديلات.</p></div><form class="month-picker" method="get"><input type="month" name="month" value="<?= e($month) ?>"><button class="button button-secondary" type="submit">عرض الشهر</button></form></section>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<section class="stat-grid three-col">
  <article class="stat-card"><div class="stat-label"><span>الميزانية المحددة</span><span class="stat-icon violet">◷</span></div><strong><?= money($budget['total_amount'], $currency) ?></strong><small>قابلة للتعديل في أي وقت</small></article>
  <article class="stat-card"><div class="stat-label"><span>المصروف حتى الآن</span><span class="stat-icon coral">↗</span></div><strong><?= money($spent, $currency) ?></strong><small><?= number_format($ratio, 1) ?>% من الميزانية</small></article>
  <article class="stat-card"><div class="stat-label"><span>المتبقي</span><span class="stat-icon green">◎</span></div><strong><?= money(max(0, (float)$budget['total_amount'] - $spent), $currency) ?></strong><small><?= $spent > (float)$budget['total_amount'] && (float)$budget['total_amount'] > 0 ? 'تجاوزت الحد المحدد' : 'استمر في متابعة إنفاقك' ?></small></article>
</section>
<section class="dashboard-grid budget-layout">
  <article class="panel budget-panel"><div class="panel-heading"><div><span class="eyebrow">نسبة الاستهلاك</span><h3>الإنفاق مقابل خطتك</h3></div></div><div class="budget-amount"><strong><?= number_format($ratio, 0) ?>%</strong><span>من الميزانية</span></div><div class="progress-track large"><span class="<?= $ratio >= 100 ? 'danger' : ($ratio >= 75 ? 'warning' : '') ?>" style="width:<?= e($ratio) ?>%"></span></div><div class="progress-caption"><span>من <?= money($budget['total_amount'], $currency) ?></span><span><?= money($spent, $currency) ?> مستخدمة</span></div>
  <?php if ($ratio >= 100 && (float)$budget['total_amount'] > 0): ?><div class="alert alert-error inline-alert">تم تجاوز الميزانية. راجع المصروفات قبل إضافة التزامات جديدة.</div><?php elseif ($ratio >= 90): ?><div class="alert alert-warning inline-alert">تنبيه: استهلكت 90% أو أكثر من ميزانيتك.</div><?php elseif ($ratio >= 75): ?><div class="alert alert-warning inline-alert">تنبيه: تجاوز استهلاك الميزانية 75%.</div><?php endif; ?>
  </article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">حدّد خطتك</span><h3>تعديل الميزانية</h3></div></div>
    <form method="post" class="form-grid one-column"><?= csrf_field() ?><input type="hidden" name="month" value="<?= e($month) ?>"><label>الميزانية الشهرية الإجمالية<input type="number" name="total_amount" min="0" step="0.01" value="<?= e($budget['total_amount']) ?>" required></label><div class="category-budget-list"><h4>ميزانيات التصنيفات <small class="muted">(اختياري)</small></h4><?php foreach ($categories as $category): ?><label class="category-budget-row"><span><?= e($category['name']) ?></span><input type="number" name="category_amounts[<?= (int)$category['id'] ?>]" min="0" step="0.01" value="<?= e($categoryBudgets[(int)$category['id']] ?? '') ?>" placeholder="بدون حد"></label><?php endforeach; ?></div><button class="button button-primary" type="submit">حفظ الميزانية</button></form>
  </article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">حسب التصنيف</span><h3>الاستهلاك التفصيلي</h3></div></div>
    <?php if ($categories): foreach ($categories as $category): $cid = (int)$category['id']; $cap = $categoryBudgets[$cid] ?? 0; $actual = $categorySpend[$cid] ?? 0; $percent = $cap > 0 ? min(100, $actual / $cap * 100) : 0; ?><div class="category-usage"><div class="goal-line-head"><b><?= e($category['name']) ?></b><span><?= money($actual, $currency) ?><?= $cap > 0 ? ' / ' . money($cap, $currency) : '' ?></span></div><?php if ($cap > 0): ?><div class="progress-track"><span class="<?= $percent >= 100 ? 'danger' : '' ?>" style="width:<?= e($percent) ?>%"></span></div><?php else: ?><div class="progress-track"><span style="width:0"></span></div><?php endif; ?></div><?php endforeach; else: ?><div class="empty-state">أضف تصنيفات مصروفاتك من الإعدادات.</div><?php endif; ?>
  </article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">التغييرات المحفوظة</span><h3>سجل الميزانية</h3></div></div><?php if ($history): ?><div class="transaction-list"><?php foreach ($history as $item): ?><div class="transaction-row"><span class="transaction-symbol positive">↻</span><span class="transaction-title"><b><?= money($item['new_amount'], $currency) ?></b><small><?= $item['old_amount'] === null ? 'إنشاء الميزانية' : 'السابق: ' . money($item['old_amount'], $currency) ?> · <?= e($item['changed_at']) ?></small></span></div><?php endforeach; ?></div><?php else: ?><div class="empty-state compact">لا توجد تعديلات محفوظة لهذا الشهر.</div><?php endif; ?></article>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
