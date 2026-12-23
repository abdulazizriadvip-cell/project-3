<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'login';
    $pdo = db();

    if ($action === 'register') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');

        if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'أدخل اسمًا صحيحًا وبريدًا إلكترونيًا صالحًا.';
        } elseif (strlen($password) < 8) {
            $error = 'يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.';
        } elseif ($password !== $confirm) {
            $error = 'كلمتا المرور غير متطابقتين.';
        } else {
            $pdo->beginTransaction();
            try {
                $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
                $insert->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $userId = (int)$pdo->lastInsertId();
                seed_user_defaults($pdo, $userId);
                audit($pdo, $userId, 'register', 'user', $userId);
                $pdo->commit();
                session_regenerate_id(true);
                $_SESSION['user'] = ['id' => $userId, 'name' => $name, 'email' => $email];
                redirect('index.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $exception->getCode() === '23000'
                    ? 'هذا البريد مسجل بالفعل.'
                    : 'تعذر إنشاء الحساب. تحقق من اتصال قاعدة البيانات وحاول مرة أخرى.';
            }
        }
    } elseif ($action === 'login') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $account = $stmt->fetch();
        if (!$account || !password_verify($password, $account['password_hash'])) {
            $error = 'البريد الإلكتروني أو كلمة المرور غير صحيحة.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int)$account['id'],
                'name' => $account['name'],
                'email' => $account['email'],
            ];
            audit($pdo, (int)$account['id'], 'login', 'user', (int)$account['id']);
            redirect('index.php');
        }
    } elseif ($action === 'logout') {
        if (isset($_SESSION['user']['id'])) {
            audit($pdo, (int)$_SESSION['user']['id'], 'logout', 'user', (int)$_SESSION['user']['id']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        redirect('auth.php');
    }
}

$pageTitle = 'تسجيل الدخول';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-card">
  <a class="brand auth-brand" href="index.html"><span class="brand-icon">م</span><span><b>ميزانيتي</b><small>إدارة أموالك بوعي</small></span></a>
  <div class="auth-heading"><span class="eyebrow">أهلاً بك</span><h1>مساحة مالية أهدأ وأوضح</h1><p>سجّل دخولك أو أنشئ حسابًا لتبدأ متابعة أموالك.</p></div>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <div class="auth-tabs" role="tablist"><button class="auth-tab active" type="button" data-auth-tab="login">تسجيل الدخول</button><button class="auth-tab" type="button" data-auth-tab="register">إنشاء حساب</button></div>
  <form class="auth-form" method="post" data-auth-form="login">
    <?= csrf_field() ?><input type="hidden" name="action" value="login">
    <label>البريد الإلكتروني<input type="email" name="email" autocomplete="email" required></label>
    <label>كلمة المرور<input type="password" name="password" autocomplete="current-password" required></label>
    <button class="button button-primary full-width" type="submit">تسجيل الدخول <span>←</span></button>
  </form>
  <form class="auth-form hidden" method="post" data-auth-form="register">
    <?= csrf_field() ?><input type="hidden" name="action" value="register">
    <label>الاسم الكامل<input type="text" name="name" maxlength="120" autocomplete="name" required></label>
    <label>البريد الإلكتروني<input type="email" name="email" autocomplete="email" required></label>
    <label>كلمة المرور<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
    <label>تأكيد كلمة المرور<input type="password" name="password_confirm" minlength="8" autocomplete="new-password" required></label>
    <button class="button button-primary full-width" type="submit">إنشاء حساب آمن <span>←</span></button>
  </form>
  <p class="auth-note">تُحفظ بياناتك المالية في حسابك فقط ولا يمكن للمستخدمين الآخرين الاطلاع عليها.</p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
