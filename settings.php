<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$userId = (int)$user['id'];
$error = '';
$currencies = ['EGP' => 'جنيه مصري', 'USD' => 'دولار أمريكي', 'EUR' => 'يورو', 'SAR' => 'ريال سعودي', 'AED' => 'درهم إماراتي'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'profile') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'أدخل اسمًا صحيحًا وبريدًا إلكترونيًا صالحًا.';
        } else {
            try {
                $save = $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
                $save->execute([$name, $email, $userId]);
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                audit($pdo, $userId, 'update_profile', 'user', $userId);
                flash('تم تحديث بيانات الحساب.');
                redirect('settings.php');
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = 'هذا البريد مستخدم بالفعل في حساب آخر.';
                } else {
                    throw $exception;
                }
            }
        }
    } elseif ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $check = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $check->execute([$userId]);
        $hash = (string)$check->fetchColumn();
        if (!password_verify($current, $hash)) {
            $error = 'كلمة المرور الحالية غير صحيحة.';
        } elseif (strlen($newPassword) < 8 || $newPassword !== $confirm) {
            $error = 'كلمة المرور الجديدة يجب أن تتكون من 8 أحرف على الأقل وتتطابق مع التأكيد.';
        } else {
            $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
            audit($pdo, $userId, 'change_password', 'user', $userId);
            flash('تم تغيير كلمة المرور.');
            redirect('settings.php');
        }
    } elseif ($action === 'preferences') {
        $currency = (string)($_POST['currency'] ?? '');
        $monthStartDay = filter_var($_POST['month_start_day'] ?? null, FILTER_VALIDATE_INT);
        $theme = (string)($_POST['theme'] ?? '');
        $alerts = isset($_POST['budget_alerts']) ? 1 : 0;
        $reminders = isset($_POST['daily_reminders']) ? 1 : 0;
        if (!isset($currencies[$currency]) || !$monthStartDay || $monthStartDay > 28 || !in_array($theme, ['light', 'dark'], true)) {
            $error = 'تحقق من العملة وبداية الشهر واختيار المظهر.';
        } else {
            $save = $pdo->prepare('UPDATE user_settings SET currency = ?, month_start_day = ?, theme = ?, budget_alerts = ?, daily_reminders = ? WHERE user_id = ?');
            $save->execute([$currency, $monthStartDay, $theme, $alerts, $reminders, $userId]);
            audit($pdo, $userId, 'update_settings', 'user_settings', $userId);
            flash('تم حفظ إعداداتك.');
            redirect('settings.php');
        }
    } elseif ($action === 'category') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string)($_POST['name'] ?? ''));
        $type = (string)($_POST['type'] ?? '');
        if ($name === '' || strlen($name) > 100 || !in_array($type, ['income', 'expense'], true)) {
            $error = 'أدخل اسم تصنيف صحيحًا واختر نوعه.';
        } else {
            try {
                if ($id > 0) {
                    $save = $pdo->prepare('UPDATE categories SET name = ? WHERE id = ? AND user_id = ? AND type = ? AND is_active = 1');
                    $save->execute([$name, $id, $userId, $type]);
                    if (!$save->rowCount()) {
                        $exists = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND user_id = ? AND type = ? AND is_active = 1');
                        $exists->execute([$id, $userId, $type]);
                        if (!$exists->fetchColumn()) {
                            $error = 'التصنيف المطلوب غير موجود في حسابك.';
                        } else {
                            flash('لم يتغير اسم التصنيف.');
                            redirect('settings.php');
                        }
                    }
                    if (!$error) {
                        audit($pdo, $userId, 'rename', 'category', $id);
                        flash('تم تعديل التصنيف.');
                        redirect('settings.php');
                    }
                } else {
                    $insert = $pdo->prepare('INSERT INTO categories (user_id, name, type, is_default) VALUES (?, ?, ?, 0)');
                    $insert->execute([$userId, $name, $type]);
                    $newId = (int)$pdo->lastInsertId();
                    audit($pdo, $userId, 'create', 'category', $newId);
                    flash('تمت إضافة التصنيف.');
                    redirect('settings.php');
                }
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = 'يوجد تصنيف بهذا الاسم والنوع بالفعل.';
                } else {
                    throw $exception;
                }
            }
        }
    } elseif ($action === 'archive_category') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $archive = $pdo->prepare('UPDATE categories SET is_active = 0 WHERE id = ? AND user_id = ? AND is_default = 0');
        $archive->execute([$id, $userId]);
        if ($archive->rowCount()) {
            audit($pdo, $userId, 'archive', 'category', $id);
            flash('تم إخفاء التصنيف. تبقى العمليات السابقة محفوظة.');
        } else {
            flash('لا يمكن العثور على التصنيف أو إخفاء تصنيف افتراضي.', 'error');
        }
        redirect('settings.php');
    }
}

$userStmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ?');
$userStmt->execute([$userId]);
$account = $userStmt->fetch();
$settingsStmt = $pdo->prepare('SELECT currency, month_start_day, theme, budget_alerts, daily_reminders FROM user_settings WHERE user_id = ?');
$settingsStmt->execute([$userId]);
$settings = $settingsStmt->fetch();
$categoriesStmt = $pdo->prepare('SELECT id, name, type, is_default FROM categories WHERE user_id = ? AND is_active = 1 ORDER BY type, is_default DESC, name');
$categoriesStmt->execute([$userId]);
$categories = $categoriesStmt->fetchAll();
$editCategoryId = filter_var($_GET['edit_category'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$editingCategory = null;
if ($editCategoryId) {
    $edit = $pdo->prepare('SELECT id, name, type FROM categories WHERE id = ? AND user_id = ? AND is_active = 1');
    $edit->execute([$editCategoryId, $userId]);
    $editingCategory = $edit->fetch() ?: null;
}
$activePage = 'settings';
$pageTitle = 'الإعدادات والملف الشخصي';
require __DIR__ . '/includes/header.php';
?>
<section class="page-intro"><div><span class="eyebrow">حسابك كما تحب</span><h2>إعدادات المنصة</h2><p class="muted">غيّر بياناتك وتفضيلات العرض والتصنيفات الخاصة بك.</p></div></section>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<section class="settings-grid">
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">معلومات الحساب</span><h3>البيانات الشخصية</h3></div></div><form method="post" class="form-grid one-column"><?= csrf_field() ?><input type="hidden" name="action" value="profile"><label>الاسم الكامل<input name="name" maxlength="120" value="<?= e($account['name']) ?>" required></label><label>البريد الإلكتروني<input type="email" name="email" value="<?= e($account['email']) ?>" required></label><button class="button button-primary" type="submit">حفظ البيانات</button></form></article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">حماية الحساب</span><h3>تغيير كلمة المرور</h3></div></div><form method="post" class="form-grid one-column"><?= csrf_field() ?><input type="hidden" name="action" value="password"><label>كلمة المرور الحالية<input type="password" name="current_password" required autocomplete="current-password"></label><label>كلمة المرور الجديدة<input type="password" name="new_password" minlength="8" required autocomplete="new-password"></label><label>تأكيد كلمة المرور<input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label><button class="button button-secondary" type="submit">تحديث كلمة المرور</button></form></article>
  <article class="panel"><div class="panel-heading"><div><span class="eyebrow">تفضيلات العرض</span><h3>العملة والمظهر والتنبيهات</h3></div></div><form method="post" class="form-grid one-column"><?= csrf_field() ?><input type="hidden" name="action" value="preferences"><label>العملة الأساسية<select name="currency"><?php foreach ($currencies as $code => $label): ?><option value="<?= e($code) ?>" <?= $settings['currency'] === $code ? 'selected' : '' ?>><?= e($label . ' (' . $code . ')') ?></option><?php endforeach; ?></select></label><label>بداية الشهر المالي<select name="month_start_day"><?php for ($day = 1; $day <= 28; $day++): ?><option value="<?= $day ?>" <?= (int)$settings['month_start_day'] === $day ? 'selected' : '' ?>>اليوم <?= $day ?> من كل شهر</option><?php endfor; ?></select></label><label>المظهر<select name="theme"><option value="light" <?= $settings['theme'] === 'light' ? 'selected' : '' ?>>نهاري</option><option value="dark" <?= $settings['theme'] === 'dark' ? 'selected' : '' ?>>ليلي</option></select></label><label class="check-label"><input type="checkbox" name="budget_alerts" value="1" <?= $settings['budget_alerts'] ? 'checked' : '' ?>> تفعيل تنبيهات الميزانية</label><label class="check-label"><input type="checkbox" name="daily_reminders" value="1" <?= $settings['daily_reminders'] ? 'checked' : '' ?>> تفعيل تذكير يومي داخل المنصة</label><button class="button button-primary" type="submit">حفظ التفضيلات</button></form></article>
  <article class="panel span-all"><div class="panel-heading"><div><span class="eyebrow">تصنيفاتك</span><h3>إدارة تصنيفات الدخل والمصروفات</h3></div></div>
    <form method="post" class="form-grid category-create"><?= csrf_field() ?><input type="hidden" name="action" value="category"><input type="hidden" name="id" value="<?= (int)($editingCategory['id'] ?? 0) ?>"><label>اسم التصنيف<input name="name" maxlength="100" value="<?= e($editingCategory['name'] ?? '') ?>" required></label><label>النوع<select name="type" <?= $editingCategory ? 'disabled' : '' ?>><option value="income" <?= ($editingCategory['type'] ?? '') === 'income' ? 'selected' : '' ?>>دخل</option><option value="expense" <?= ($editingCategory['type'] ?? 'expense') === 'expense' ? 'selected' : '' ?>>مصروف</option></select><?php if ($editingCategory): ?><input type="hidden" name="type" value="<?= e($editingCategory['type']) ?>"><?php endif; ?></label><button class="button button-primary" type="submit"><?= $editingCategory ? 'حفظ الاسم' : '＋ إضافة تصنيف' ?></button><?php if ($editingCategory): ?><a class="button button-quiet" href="settings.php">إلغاء</a><?php endif; ?></form>
    <div class="category-admin-list"><?php foreach ($categories as $category): ?><div class="category-admin-row"><span class="category-type"><?= $category['type'] === 'income' ? 'دخل' : 'مصروف' ?></span><b><?= e($category['name']) ?></b><?= $category['is_default'] ? '<span class="muted">افتراضي</span>' : '<div class="row-actions"><a class="icon-button small" href="settings.php?edit_category=' . (int)$category['id'] . '" aria-label="تعديل">✎</a><form method="post" onsubmit="return confirm(\'سيتم إخفاء التصنيف مع الاحتفاظ بالعمليات القديمة، متابعة؟\')">' . csrf_field() . '<input type="hidden" name="action" value="archive_category"><input type="hidden" name="id" value="' . (int)$category['id'] . '"><button class="icon-button small danger-icon" type="submit" aria-label="إخفاء">×</button></form></div>' ?></div><?php endforeach; ?></div>
  </article>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
