<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $value = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $value;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(403);
        exit('انتهت صلاحية الطلب. حدّث الصفحة ثم حاول مرة أخرى.');
    }
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('auth.php');
    }
    return $user;
}

function valid_amount(mixed $value, bool $allowZero = false): ?string
{
    if (!is_scalar($value) || !is_numeric((string)$value)) {
        return null;
    }
    $amount = (float)$value;
    if (!is_finite($amount) || $amount > 9999999999.99 || ($allowZero ? $amount < 0 : $amount <= 0)) {
        return null;
    }
    return number_format($amount, 2, '.', '');
}

function valid_date(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function audit(PDO $pdo, int $userId, string $action, string $entity, ?int $entityId = null): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $action, $entity, $entityId]);
}

function with_transaction(PDO $pdo, callable $callback): mixed
{
    $pdo->beginTransaction();
    try {
        $result = $callback();
        $pdo->commit();
        return $result;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function money(mixed $amount, ?string $currency = null): string
{
    $currency = $currency ?: 'EGP';
    return number_format((float)$amount, 2) . ' ' . e($currency);
}

function month_bounds(string $month): array
{
    $date = DateTimeImmutable::createFromFormat('!Y-m', $month);
    if (!$date || $date->format('Y-m') !== $month) {
        $date = new DateTimeImmutable('first day of this month');
    }
    return [$date->format('Y-m-01'), $date->modify('first day of next month')->format('Y-m-d')];
}
