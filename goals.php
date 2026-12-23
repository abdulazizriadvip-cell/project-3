<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$currency = currency_for($pdo, $userId);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if ($action === 'delete' && $id > 0) {
        $deleted = with_transaction($pdo, static function () use ($pdo, $id, $userId): bool {
            $delete = $pdo->prepare('DELETE FROM savings_goals WHERE id = ? AND user_id = ?');
            $delete->execute([$id, $userId]);
            if ($delete->rowCount()) {
                audit($pdo, $userId, 'delete', 'savings_goal', $id);
                return true;
            }
            return false;
        });
        flash($deleted ? 'تم حذف الهدف ومساهماته.' : 'لم يتم العثور على الهدف.', $deleted ? 'success' : 'error');
        redirect('goals.php');
    }
    if ($action === 'contribute' && $id > 0) {
        $amount = valid_amount($_POST['amount'] ?? null);
        $date = valid_date($_POST['transaction_date'] ?? null);
        $notes = trim((string)($_POST['notes'] ?? ''));
        if (!$amount || !$date || strlen($notes) > 300) {
            $error = 'المبلغ أو التاريخ غير صالح أو أن الهدف لا يتبع حسابك.';
        } else {
            $saved = with_transaction($pdo, static function () use ($pdo, $userId, $id, $amount, $date, $notes): bool {
                $goal = $pdo->prepare('SELECT name, target_amount FROM savings_goals WHERE id = ? AND user_id = ? FOR UPDATE');
                $goal->execute([$id, $userId]);
                $goalRow = $goal->fetch();
                if (!$goalRow) {
                    return false;
                }
                $savedStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM savings_transactions WHERE user_id = ? AND goal_id = ?');
                $savedStmt->execute([$userId, $id]);
                $savedBefore = (float)$savedStmt->fetchColumn();
                $insert = $pdo->prepare('INSERT INTO savings_transactions (user_id, goal_id, amount, transaction_date, notes) VALUES (?, ?, ?, ?, ?)');
                $insert->execute([$userId, $id, $amount, $date, $notes ?: null]);
                $savedNow = $savedBefore + (float)$amount;
                audit($pdo, $userId, 'contribute', 'savings_goal', $id);
                if ($savedBefore < (float)$goalRow['target_amount'] && $savedNow >= (float)$goalRow['target_amount']) {
                    $notification = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'goal_reached', ?)");
                    $notification->execute([$userId, 'تهانينا! وصلت إلى هدف الادخار: ' . $goalRow['name']]);
                } else {
                    $notification = $pdo->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, 'saving_added', ?)");
                    $notification->execute([$userId, 'تم تسجيل مساهمة ادخار جديدة لهدف ' . $goalRow['name']]);
                }
                return true;
            });
            flash($saved ? 'تم تسجيل مبلغ الادخار.' : 'لم يتم العثور على الهدف المالي.', $saved ? 'success' : 'error');
            redirect('goals.php');
        }
    }
    if ($action === 'save') {
        $name = trim((string)($_POST['name'] ?? ''));
        $target = valid_amount($_POST['target_amount'] ?? null);
        $date = ($_POST['target_date'] ?? '') === '' ? null : valid_date($_POST['target_date']);
        $description = trim((string)($_POST['description'] ?? ''));
        if ($name === '' || strlen($name) > 150 || !$target || (($_POST['target_date'] ?? '') !== '' && !$date) || strlen($description) > 500) {
            $error = 'تحقق من اسم الهدف والمبلغ والتاريخ.';
        } elseif ($id > 0) {
            $save = $pdo->prepare('UPDATE savings_goals SET name = ?, target_amount = ?, target_date = ?, description = ? WHERE id = ? AND user_id = ?');
            $save->execute([$name, $target, $date, $description ?: null, $id, $userId]);
            $exists = $pdo->prepare('SELECT id FROM savings_goals WHERE id = ? AND user_id = ?');
            $exists->execute([$id, $userId]);
            if ($exists->fetchColumn()) {
                audit($pdo, $userId, 'update', 'savings_goal', $id);
                flash($save->rowCount() > 0 ? 'تم تحديث الهدف المالي.' : 'لم تتغير بيانات الهدف.');
                redirect('goals.php');
            } else {
                flash('لم يتم العثور على الهدف المالي.', 'error');
            }
            redirect('goals.php');
        } else {
            $save = $pdo->prepare('INSERT INTO savings_goals (user_id, name, target_amount, target_date, description) VALUES (?, ?, ?, ?, ?)');
            $save->execute([$userId, $name, $target, $date, $description ?: null]);
            $newId = (int)$pdo->lastInsertId();
            audit($pdo, $userId, 'create', 'savings_goal', $newId);
            flash('تم إنشاء هدفك المالي.');
            redirect('goals.php');
        }
    }
}

$goalsStmt = $pdo->prepare('SELECT g.id, g.name, g.target_amount, g.target_date, g.description, g.created_at, COALESCE(SUM(s.amount),0) AS saved FROM savings_goals g LEFT JOIN savings_transactions s ON s.goal_id = g.id AND s.user_id = g.user_id WHERE g.user_id = ? GROUP BY g.id ORDER BY g.created_at DESC');
$goalsStmt->execute([$userId]);
$goals = $goalsStmt->fetchAll();
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$editing = null;
if ($editId) {
    $edit = $pdo->prepare('SELECT id, name, target_amount, target_date, description FROM savings_goals WHERE id = ? AND user_id = ?');
    $edit->execute([$editId, $userId]);
    $editing = $edit->fetch() ?: null;
}
$activePage = 'goals';
$pageTitle = 'أهداف الادخار';
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow">خطط لما يهمك</span><h2>اجعل أهدافك أقرب</h2><p class="muted">أنشئ هدفًا، أضف إليه مساهمات، وتابع تقدمك الفعلي.</p></div><a class="button button-primary" href="goals.php?new=1">＋ هدف جديد</a></section>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['new']) || $editing): ?><section class="panel form-panel" id="goal-form"><div class="panel-heading"><div><span class="eyebrow"><?= $editing ? 'تحديث' : 'خطوة جديدة' ?></span><h3><?= $editing ? 'تعديل الهدف' : 'إنشاء هدف ادخار' ?></h3></div><a href="goals.php">إغلاق</a></div><form class="form-grid" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>"><label>اسم الهدف<input name="name" maxlength="150" value="<?= e($editing['name'] ?? '') ?>" required placeholder="مثل: صندوق الطوارئ"></label><label>المبلغ المستهدف<input type="number" name="target_amount" min="0.01" step="0.01" value="<?= e($editing['target_amount'] ?? '') ?>" required></label><label>التاريخ المستهدف <span class="muted">(اختياري)</span><input type="date" name="target_date" value="<?= e($editing['target_date'] ?? '') ?>"></label><label class="span-2">الوصف <span class="muted">(اختياري)</span><textarea name="description" rows="2" maxlength="500"><?= e($editing['description'] ?? '') ?></textarea></label><div class="form-actions"><button class="button button-primary" type="submit">حفظ الهدف</button><a class="button button-quiet" href="goals.php">إلغاء</a></div></form></section><?php endif; ?>
<section class="goal-grid"><?php foreach ($goals as $goal): $percent = min(100, (float)$goal['saved'] / (float)$goal['target_amount'] * 100); $left = max(0, (float)$goal['target_amount'] - (float)$goal['saved']); ?><article class="panel goal-card"><div class="goal-card-top"><span class="goal-badge">◎</span><div class="row-actions"><a class="icon-button small" href="goals.php?edit=<?= (int)$goal['id'] ?>" aria-label="تعديل الهدف">✎</a><form method="post" onsubmit="return confirm('سيتم حذف الهدف ومساهماته. هل تريد المتابعة؟')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$goal['id'] ?>"><button class="icon-button small danger-icon" aria-label="حذف الهدف">×</button></form></div></div><h3><?= e($goal['name']) ?></h3><p class="muted"><?= e($goal['description'] ?: 'هدفك القادم يبدأ بخطوة صغيرة.') ?></p><div class="budget-amount"><strong><?= money($goal['saved'], $currency) ?></strong><span>من <?= money($goal['target_amount'], $currency) ?></span></div><div class="progress-track large"><span class="violet-fill" style="width:<?= e($percent) ?>%"></span></div><div class="progress-caption"><span><?= number_format($percent, 1) ?>% مكتمل</span><span>المتبقي <?= money($left, $currency) ?></span></div><div class="goal-deadline"><?= $goal['target_date'] ? 'التاريخ المستهدف: ' . e($goal['target_date']) : 'لم يحدد تاريخ مستهدف' ?></div><details class="contribution-details"><summary>＋ تسجيل مبلغ ادخار</summary><form method="post" class="form-grid compact-form"><?= csrf_field() ?><input type="hidden" name="action" value="contribute"><input type="hidden" name="id" value="<?= (int)$goal['id'] ?>"><label>المبلغ<input type="number" name="amount" min="0.01" step="0.01" required></label><label>التاريخ<input type="date" name="transaction_date" value="<?= e(date('Y-m-d')) ?>" required></label><label class="span-2">ملاحظة<input name="notes" maxlength="300"></label><button class="button button-secondary" type="submit">إضافة للهدف</button></form></details></article><?php endforeach; ?>
<?php if (!$goals): ?><div class="panel empty-state empty-wide"><span class="empty-icon">◎</span><h3>ابدأ بهدف ادخار واضح</h3><p>خطط للطوارئ أو السفر أو أي شيء تطمح إليه، ثم تابع تقدمك خطوة بخطوة.</p><a class="button button-primary" href="goals.php?new=1">إنشاء أول هدف</a></div><?php endif; ?></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
