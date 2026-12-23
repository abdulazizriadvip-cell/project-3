<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$type = (string)($_GET['type'] ?? $_POST['type'] ?? 'expense');
if (!in_array($type, ['income', 'expense'], true)) {
    http_response_code(400);
    exit('نوع العملية غير صالح.');
}
$isIncome = $type === 'income';
$table = $isIncome ? 'income' : 'expenses';
$typeLabel = $isIncome ? 'الدخل' : 'المصروفات';
$currency = currency_for($pdo, $userId);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if (!in_array($action, ['create', 'update', 'delete'], true) || ($action !== 'create' && $id < 1)) {
        http_response_code(400);
        exit('العملية المطلوبة غير صالحة.');
    }
    if ($action === 'delete') {
        $deleted = with_transaction($pdo, static function () use ($pdo, $table, $id, $userId, $type): bool {
            $delete = $pdo->prepare("DELETE FROM {$table} WHERE id = ? AND user_id = ?");
            $delete->execute([$id, $userId]);
            if ($delete->rowCount()) {
                audit($pdo, $userId, 'delete', $type, $id);
                return true;
            }
            return false;
        });
        flash($deleted ? 'تم حذف العملية بنجاح.' : 'لم يتم العثور على العملية المطلوبة.', $deleted ? 'success' : 'error');
        redirect('transactions.php?type=' . $type);
    }

    $title = trim((string)($_POST['title'] ?? ''));
    $amount = valid_amount($_POST['amount'] ?? null);
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $date = valid_date($_POST['transaction_date'] ?? null);
    $notes = trim((string)($_POST['notes'] ?? ''));
    $category = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND user_id = ? AND type = ? AND is_active = 1');
    $category->execute([$categoryId, $userId, $type]);
    $validCategory = $categoryId === 0 || (bool)$category->fetchColumn();

    if ($title === '' || strlen($title) > 150 || !$amount || !$date || !$validCategory || strlen($notes) > 500) {
        $error = 'تحقق من الاسم والمبلغ والتاريخ والتصنيف، ثم حاول مجددًا.';
    } elseif ($isIncome) {
        $incomeType = (string)($_POST['income_type'] ?? 'extra');
        if (!in_array($incomeType, ['fixed', 'extra'], true)) {
            $error = 'نوع الدخل المحدد غير صالح.';
        } elseif ($action === 'update') {
            $saved = with_transaction($pdo, static function () use ($pdo, $categoryId, $title, $amount, $incomeType, $date, $notes, $id, $userId): bool {
                $exists = $pdo->prepare('SELECT id FROM income WHERE id = ? AND user_id = ?');
                $exists->execute([$id, $userId]);
                if (!$exists->fetchColumn()) {
                    return false;
                }
                $update = $pdo->prepare('UPDATE income SET category_id = ?, source = ?, amount = ?, income_type = ?, transaction_date = ?, notes = ? WHERE id = ? AND user_id = ?');
                $update->execute([$categoryId ?: null, $title, $amount, $incomeType, $date, $notes ?: null, $id, $userId]);
                audit($pdo, $userId, 'update', 'income', $id);
                $notification = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'transaction_updated', ?)");
                $notification->execute([$userId, 'تم تحديث عملية دخل: ' . $title]);
                return true;
            });
            flash($saved ? 'تم تعديل عملية الدخل.' : 'لم يتم العثور على عملية الدخل المطلوبة.', $saved ? 'success' : 'error');
            redirect('transactions.php?type=income');
        } else {
            with_transaction($pdo, static function () use ($pdo, $userId, $categoryId, $title, $amount, $incomeType, $date, $notes): void {
                $insert = $pdo->prepare('INSERT INTO income (user_id, category_id, source, amount, income_type, transaction_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $insert->execute([$userId, $categoryId ?: null, $title, $amount, $incomeType, $date, $notes ?: null]);
                $newId = (int)$pdo->lastInsertId();
                audit($pdo, $userId, 'create', 'income', $newId);
                $notification = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'transaction_added', ?)");
                $notification->execute([$userId, 'تم تسجيل مصدر دخل جديد: ' . $title]);
            });
            flash('تم تسجيل الدخل بنجاح.');
            redirect('transactions.php?type=income');
        }
    } else {
        $paymentMethod = (string)($_POST['payment_method'] ?? 'cash');
        if (!in_array($paymentMethod, ['cash', 'card', 'bank', 'wallet', 'other'], true)) {
            $error = 'طريقة الدفع المحددة غير صالحة.';
        } elseif ($action === 'update') {
            $saved = with_transaction($pdo, static function () use ($pdo, $categoryId, $title, $amount, $paymentMethod, $date, $notes, $id, $userId): bool {
                $exists = $pdo->prepare('SELECT id FROM expenses WHERE id = ? AND user_id = ?');
                $exists->execute([$id, $userId]);
                if (!$exists->fetchColumn()) {
                    return false;
                }
                $update = $pdo->prepare('UPDATE expenses SET category_id = ?, title = ?, amount = ?, payment_method = ?, transaction_date = ?, notes = ? WHERE id = ? AND user_id = ?');
                $update->execute([$categoryId ?: null, $title, $amount, $paymentMethod, $date, $notes ?: null, $id, $userId]);
                audit($pdo, $userId, 'update', 'expense', $id);
                $notification = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'transaction_updated', ?)");
                $notification->execute([$userId, 'تم تحديث مصروف: ' . $title]);
                notify_budget_usage($pdo, $userId, $date, $categoryId);
                return true;
            });
            flash($saved ? 'تم تعديل المصروف.' : 'لم يتم العثور على المصروف المطلوب.', $saved ? 'success' : 'error');
            redirect('transactions.php?type=expense');
        } else {
            with_transaction($pdo, static function () use ($pdo, $userId, $categoryId, $title, $amount, $paymentMethod, $date, $notes): void {
                $insert = $pdo->prepare('INSERT INTO expenses (user_id, category_id, title, amount, payment_method, transaction_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $insert->execute([$userId, $categoryId ?: null, $title, $amount, $paymentMethod, $date, $notes ?: null]);
                $newId = (int)$pdo->lastInsertId();
                audit($pdo, $userId, 'create', 'expense', $newId);
                $notification = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'transaction_added', ?)");
                $notification->execute([$userId, 'تم تسجيل مصروف جديد: ' . $title]);
                notify_budget_usage($pdo, $userId, $date, $categoryId);
            });
            flash('تم تسجيل المصروف بنجاح.');
            redirect('transactions.php?type=expense');
        }
    }
}

$categories = categories_for($pdo, $userId, $type);
$search = trim((string)($_GET['q'] ?? ''));
$categoryFilter = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$from = valid_date($_GET['from'] ?? null);
$to = valid_date($_GET['to'] ?? null);
$conditions = ['t.user_id = ?'];
$params = [$userId];
if ($search !== '') {
    $conditions[] = $isIncome ? 't.source LIKE ?' : 't.title LIKE ?';
    $params[] = '%' . $search . '%';
}
if ($categoryFilter > 0) {
    $conditions[] = 't.category_id = ?';
    $params[] = $categoryFilter;
}
if ($from) {
    $conditions[] = 't.transaction_date >= ?';
    $params[] = $from;
}
if ($to) {
    $conditions[] = 't.transaction_date <= ?';
    $params[] = $to;
}
$titleColumn = $isIncome ? 't.source' : 't.title';
$selectExtra = $isIncome ? 't.income_type AS detail' : 't.payment_method AS detail';
$query = $pdo->prepare("SELECT t.id, {$titleColumn} AS title, t.amount, t.transaction_date, t.category_id, t.notes, {$selectExtra}, c.name AS category_name FROM {$table} t LEFT JOIN categories c ON c.id = t.category_id WHERE " . implode(' AND ', $conditions) . ' ORDER BY t.transaction_date DESC, t.id DESC LIMIT 300');
$query->execute($params);
$rows = $query->fetchAll();
$total = array_sum(array_map(static fn(array $row): float => (float)$row['amount'], $rows));
$editingId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$editing = null;
if ($editingId) {
    $editQuery = $pdo->prepare("SELECT id, {$titleColumn} AS title, amount, transaction_date, category_id, notes, {$selectExtra} FROM {$table} t WHERE t.id = ? AND t.user_id = ?");
    $editQuery->execute([$editingId, $userId]);
    $editing = $editQuery->fetch() ?: null;
}
$activePage = $type;
$pageTitle = 'إدارة ' . $typeLabel;
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow">سجّل كل عملية في وقتها</span><h2><?= e($typeLabel) ?> بشكل أوضح</h2><p class="muted">أضف وعدّل وابحث في عملياتك المالية، وكل سجل مرتبط بحسابك.</p></div><a class="button button-primary" href="transactions.php?type=<?= e($type) ?>&new=1">＋ إضافة <?= e($isIncome ? 'دخل' : 'مصروف') ?></a></section>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['new']) || $editing): ?>
<section class="panel form-panel" id="entry-form"><div class="panel-heading"><div><span class="eyebrow"><?= $editing ? 'تحديث السجل' : 'عملية جديدة' ?></span><h3><?= $editing ? 'تعديل البيانات' : 'إضافة ' . e($isIncome ? 'دخل' : 'مصروف') ?></h3></div><a href="transactions.php?type=<?= e($type) ?>">إغلاق</a></div>
  <form class="form-grid" method="post" action="transactions.php">
    <?= csrf_field() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>"><?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
    <label>اسم العملية<input name="title" maxlength="150" value="<?= e($editing['title'] ?? '') ?>" required></label>
    <label>المبلغ بالجنيه<input type="number" name="amount" min="0.01" step="0.01" value="<?= e($editing['amount'] ?? '') ?>" required></label>
    <label>التصنيف<select name="category_id"><option value="0">بدون تصنيف</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= (int)($editing['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label>
    <label>التاريخ<input type="date" name="transaction_date" value="<?= e($editing['transaction_date'] ?? date('Y-m-d')) ?>" required></label>
    <?php if ($isIncome): ?><label>نوع الدخل<select name="income_type"><option value="fixed" <?= ($editing['detail'] ?? '') === 'fixed' ? 'selected' : '' ?>>ثابت</option><option value="extra" <?= ($editing['detail'] ?? 'extra') === 'extra' ? 'selected' : '' ?>>إضافي</option></select></label><?php else: ?><label>طريقة الدفع<select name="payment_method"><?php foreach (['cash' => 'نقدًا', 'card' => 'بطاقة', 'bank' => 'تحويل بنكي', 'wallet' => 'محفظة إلكترونية', 'other' => 'أخرى'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($editing['detail'] ?? 'cash') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label class="span-2">ملاحظات <span class="muted">(اختياري)</span><textarea name="notes" rows="2" maxlength="500"><?= e($editing['notes'] ?? '') ?></textarea></label>
    <div class="form-actions"><button class="button button-primary" type="submit"><?= $editing ? 'حفظ التعديلات' : 'حفظ العملية' ?></button><a class="button button-quiet" href="transactions.php?type=<?= e($type) ?>">إلغاء</a></div>
  </form>
</section>
<?php endif; ?>
<section class="panel table-panel"><div class="panel-heading"><div><span class="eyebrow">الفترة المحددة</span><h3>إجمالي العمليات: <?= money($total, $currency) ?></h3></div><span class="result-count"><?= count($rows) ?> سجل</span></div>
  <form class="filter-form" method="get"><input type="hidden" name="type" value="<?= e($type) ?>"><label class="filter-search">بحث<input name="q" value="<?= e($search) ?>" placeholder="ابحث باسم العملية"></label><label>التصنيف<select name="category"><option value="">كل التصنيفات</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= $categoryFilter === (int)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label><label>من<input type="date" name="from" value="<?= e($from ?? '') ?>"></label><label>إلى<input type="date" name="to" value="<?= e($to ?? '') ?>"></label><button class="button button-secondary" type="submit">تصفية</button></form>
  <div class="table-wrap"><table><thead><tr><th>العملية</th><th>التصنيف</th><th>المبلغ</th><th>التاريخ</th><th><?= $isIncome ? 'النوع' : 'طريقة الدفع' ?></th><th>الإجراءات</th></tr></thead><tbody>
  <?php foreach ($rows as $row): ?><tr><td><b><?= e($row['title']) ?></b><?php if ($row['notes']): ?><small class="table-sub"><?= e($row['notes']) ?></small><?php endif; ?></td><td><?= e($row['category_name'] ?: 'بدون تصنيف') ?></td><td class="<?= $isIncome ? 'text-income' : 'text-expense' ?>"><?= $isIncome ? '+' : '−' ?><?= money($row['amount'], $currency) ?></td><td><?= e($row['transaction_date']) ?></td><td><?= e($isIncome ? ($row['detail'] === 'fixed' ? 'ثابت' : 'إضافي') : ['cash'=>'نقدًا','card'=>'بطاقة','bank'=>'تحويل بنكي','wallet'=>'محفظة','other'=>'أخرى'][$row['detail']]) ?></td><td><div class="row-actions"><a class="icon-button small" href="transactions.php?type=<?= e($type) ?>&edit=<?= (int)$row['id'] ?>" aria-label="تعديل">✎</a><form method="post" onsubmit="return confirm('هل تريد حذف هذه العملية؟')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="icon-button small danger-icon" type="submit" aria-label="حذف">×</button></form></div></td></tr><?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6"><div class="empty-state">لا توجد عمليات تطابق البحث. أضف عملية جديدة أو غيّر عوامل التصفية.</div></td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
