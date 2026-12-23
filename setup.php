<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit('صفحة الإعداد متاحة محليًا فقط.');
}

$pdo = db();
$email = 'demo@finance.local';
$password = 'Demo123!';
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $userId = (int)$stmt->fetchColumn();
    if (!$userId) {
        $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $insert->execute(['مستخدم تجريبي', $email, password_hash($password, PASSWORD_DEFAULT)]);
        $userId = (int)$pdo->lastInsertId();
    }
    seed_user_defaults($pdo, $userId);
    $exists = $pdo->prepare('SELECT id FROM income WHERE user_id = ? LIMIT 1');
    $exists->execute([$userId]);
    if (!$exists->fetchColumn()) {
        $food = $pdo->prepare("SELECT id FROM categories WHERE user_id = ? AND type = 'expense' AND name = 'الطعام والشراب'");
        $food->execute([$userId]);
        $transport = $pdo->prepare("SELECT id FROM categories WHERE user_id = ? AND type = 'expense' AND name = 'المواصلات'");
        $transport->execute([$userId]);
        $salary = $pdo->prepare("SELECT id FROM categories WHERE user_id = ? AND type = 'income' AND name = 'راتب شهري'");
        $salary->execute([$userId]);
        $date = date('Y-m-d');
        $income = $pdo->prepare('INSERT INTO income (user_id, category_id, source, amount, income_type, transaction_date) VALUES (?, ?, ?, ?, ?, ?)');
        $income->execute([$userId, $salary->fetchColumn(), 'راتب شهري', 18000, 'fixed', $date]);
        $expense = $pdo->prepare('INSERT INTO expenses (user_id, category_id, title, amount, transaction_date, payment_method) VALUES (?, ?, ?, ?, ?, ?)');
        $expense->execute([$userId, $food->fetchColumn(), 'مشتريات المنزل', 1850, $date, 'card']);
        $expense->execute([$userId, $transport->fetchColumn(), 'مواصلات أسبوعية', 620, $date, 'cash']);
        $month = date('Y-m-01');
        $budget = $pdo->prepare('INSERT INTO budgets (user_id, month_start, total_amount) VALUES (?, ?, ?)');
        $budget->execute([$userId, $month, 10000]);
        $goal = $pdo->prepare('INSERT INTO savings_goals (user_id, name, target_amount, target_date, description) VALUES (?, ?, ?, ?, ?)');
        $goal->execute([$userId, 'صندوق الطوارئ', 25000, date('Y-m-d', strtotime('+6 months')), 'هدف ادخار تجريبي']);
        $goalId = (int)$pdo->lastInsertId();
        $saving = $pdo->prepare('INSERT INTO savings_transactions (user_id, goal_id, amount, transaction_date, notes) VALUES (?, ?, ?, ?, ?)');
        $saving->execute([$userId, $goalId, 4500, $date, 'مبلغ البداية']);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$pageTitle = 'الحساب التجريبي جاهز';
require __DIR__ . '/includes/header.php';
?>
<section class="panel setup-result">
  <span class="eyebrow">تم الإعداد على هذا الجهاز</span><h2>الحساب التجريبي جاهز للتجربة</h2>
  <p>البريد: <b>demo@finance.local</b></p><p>كلمة المرور: <b>Demo123!</b></p>
  <p class="muted">غيّر كلمة المرور عند استخدام النظام خارج العرض الجامعي.</p>
  <a class="button button-primary" href="auth.php">الدخول إلى المنصة</a>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
