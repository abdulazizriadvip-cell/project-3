<?php
declare(strict_types=1);

function seed_user_defaults(PDO $pdo, int $userId): void
{
    $defaults = [
        'income' => ['راتب شهري', 'عمل حر', 'دخل إضافي', 'مكافآت', 'دخل آخر'],
        'expense' => ['الطعام والشراب', 'المواصلات', 'السكن والإيجار', 'الفواتير', 'التسوق', 'الصحة والأدوية', 'التعليم', 'الترفيه', 'الاتصالات والإنترنت', 'مصروفات أخرى'],
    ];
    $insert = $pdo->prepare(
        'INSERT IGNORE INTO categories (user_id, name, type, is_default) VALUES (?, ?, ?, 1)'
    );
    foreach ($defaults as $type => $names) {
        foreach ($names as $name) {
            $insert->execute([$userId, $name, $type]);
        }
    }
    $settings = $pdo->prepare('INSERT IGNORE INTO user_settings (user_id) VALUES (?)');
    $settings->execute([$userId]);
}

function categories_for(PDO $pdo, int $userId, string $type): array
{
    $stmt = $pdo->prepare(
        'SELECT id, name FROM categories WHERE user_id = ? AND type = ? AND is_active = 1 ORDER BY is_default DESC, name'
    );
    $stmt->execute([$userId, $type]);
    return $stmt->fetchAll();
}

function currency_for(PDO $pdo, int $userId): string
{
    $stmt = $pdo->prepare('SELECT currency FROM user_settings WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (string)($stmt->fetchColumn() ?: 'EGP');
}

function financial_month_key(PDO $pdo, int $userId, ?string $date = null): string
{
    $stmt = $pdo->prepare('SELECT month_start_day FROM user_settings WHERE user_id = ?');
    $stmt->execute([$userId]);
    $startDay = (int)($stmt->fetchColumn() ?: 1);
    $anchor = new DateTimeImmutable($date ?: date('Y-m-d'));
    $month = $anchor->modify('first day of this month');
    if ((int)$anchor->format('j') < $startDay) {
        $month = $month->modify('-1 month');
    }
    return $month->format('Y-m');
}

function financial_month_bounds(PDO $pdo, int $userId, string $month): array
{
    $stmt = $pdo->prepare('SELECT month_start_day FROM user_settings WHERE user_id = ?');
    $stmt->execute([$userId]);
    $startDay = (int)($stmt->fetchColumn() ?: 1);
    $firstDay = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
    if (!$firstDay || $firstDay->format('Y-m') !== $month) {
        throw new InvalidArgumentException('الشهر المالي المحدد غير صالح.');
    }
    $start = $firstDay->modify('+' . ($startDay - 1) . ' days');
    return [$start->format('Y-m-d'), $start->modify('+1 month')->format('Y-m-d')];
}

function financial_summary(PDO $pdo, int $userId, string $start, string $endExclusive): array
{
    $income = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM income WHERE user_id = ? AND transaction_date >= ? AND transaction_date < ?');
    $income->execute([$userId, $start, $endExclusive]);
    $expenses = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ? AND transaction_date >= ? AND transaction_date < ?');
    $expenses->execute([$userId, $start, $endExclusive]);
    return ['income' => (float)$income->fetchColumn(), 'expenses' => (float)$expenses->fetchColumn()];
}

function create_budget_notification(PDO $pdo, int $userId, int $budgetId, float $budget, float $spent): void
{
    if ($budget <= 0) {
        return;
    }
    $ratio = $spent / $budget;
    $type = $ratio >= 1 ? 'budget_exceeded' : ($ratio >= .9 ? 'budget_90' : ($ratio >= .75 ? 'budget_75' : null));
    if ($type === null) {
        return;
    }
    $exists = $pdo->prepare(
        'SELECT id FROM notifications WHERE user_id = ? AND type = ? AND DATE(created_at) = CURRENT_DATE() LIMIT 1'
    );
    $exists->execute([$userId, $type]);
    if ($exists->fetchColumn()) {
        return;
    }
    $text = $ratio >= 1 ? 'تجاوزت ميزانيتك الشهرية المحددة.' : 'استهلكت ' . (int)round($ratio * 100) . '% من ميزانيتك الشهرية.';
    $insert = $pdo->prepare('INSERT INTO notifications (user_id, type, message) VALUES (?, ?, ?)');
    $insert->execute([$userId, $type, $text]);
}

function create_category_budget_notification(PDO $pdo, int $userId, int $categoryId, string $categoryName, float $budget, float $spent): void
{
    if ($budget <= 0) {
        return;
    }
    $ratio = $spent / $budget;
    $threshold = $ratio >= 1 ? 'over' : ($ratio >= .9 ? '90' : ($ratio >= .75 ? '75' : null));
    if ($threshold === null) {
        return;
    }
    $type = 'category_' . $categoryId . '_' . $threshold;
    $exists = $pdo->prepare('SELECT id FROM notifications WHERE user_id = ? AND type = ? AND DATE(created_at) = CURRENT_DATE() LIMIT 1');
    $exists->execute([$userId, $type]);
    if ($exists->fetchColumn()) {
        return;
    }
    $percentage = (int)round($ratio * 100);
    $insert = $pdo->prepare('INSERT INTO notifications (user_id, type, message) VALUES (?, ?, ?)');
    $insert->execute([$userId, $type, 'استهلكت ' . $percentage . '% من ميزانية تصنيف ' . $categoryName . '.']);
}

function notify_budget_usage(PDO $pdo, int $userId, string $date, int $categoryId): void
{
    $alerts = $pdo->prepare('SELECT budget_alerts FROM user_settings WHERE user_id = ?');
    $alerts->execute([$userId]);
    if (!(bool)$alerts->fetchColumn()) {
        return;
    }
    [$start, $end] = financial_month_bounds($pdo, $userId, financial_month_key($pdo, $userId, $date));
    $budgetQuery = $pdo->prepare('SELECT id, total_amount FROM budgets WHERE user_id = ? AND month_start = ?');
    $budgetQuery->execute([$userId, $start]);
    $budget = $budgetQuery->fetch();
    if (!$budget) {
        return;
    }
    $totalQuery = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ? AND transaction_date >= ? AND transaction_date < ?');
    $totalQuery->execute([$userId, $start, $end]);
    create_budget_notification($pdo, $userId, (int)$budget['id'], (float)$budget['total_amount'], (float)$totalQuery->fetchColumn());
    if ($categoryId < 1) {
        return;
    }
    $categoryBudget = $pdo->prepare('SELECT bc.amount, c.name FROM budget_categories bc JOIN categories c ON c.id = bc.category_id AND c.user_id = ? WHERE bc.budget_id = ? AND bc.category_id = ?');
    $categoryBudget->execute([$userId, (int)$budget['id'], $categoryId]);
    $cap = $categoryBudget->fetch();
    if (!$cap) {
        return;
    }
    $categoryTotal = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ? AND category_id = ? AND transaction_date >= ? AND transaction_date < ?');
    $categoryTotal->execute([$userId, $categoryId, $start, $end]);
    create_category_budget_notification($pdo, $userId, $categoryId, $cap['name'], (float)$cap['amount'], (float)$categoryTotal->fetchColumn());
}
