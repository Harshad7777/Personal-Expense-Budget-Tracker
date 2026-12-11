<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$user = require_auth();
$pdo = get_db();

$selectedMonth = (string) ($_GET['month'] ?? $_POST['month_year'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

// Fetch user's categories
$catStmt = $pdo->prepare('SELECT id, name, color FROM categories WHERE user_id = :uid ORDER BY name ASC');
$catStmt->execute([':uid' => $user['id']]);
$categories = $catStmt->fetchAll();
$categoryIds = array_map('intval', array_column($categories, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid form submission.');
        header('Location: budgets.php?month=' . urlencode($selectedMonth));
        exit;
    }

    $action = (string) ($_POST['form_action'] ?? '');

    if ($action === 'save_budget') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $limit = (float) ($_POST['limit_amount'] ?? 0);

        if (!in_array($categoryId, $categoryIds, true) || $limit <= 0) {
            set_flash('error', 'Please choose a valid category and a positive budget limit.');
        } else {
            // Check if budget already exists for this user, category, and month
            $check = $pdo->prepare(
                'SELECT id FROM budgets WHERE user_id = :uid AND category_id = :cid AND month_year = :month LIMIT 1'
            );
            $check->execute([
                ':uid'   => $user['id'],
                ':cid'   => $categoryId,
                ':month' => $selectedMonth,
            ]);
            $existing = $check->fetch();

            if ($existing) {
                $upd = $pdo->prepare('UPDATE budgets SET limit_amount = :limit WHERE id = :id AND user_id = :uid');
                $upd->execute([
                    ':limit' => round($limit, 2),
                    ':id'    => (int) $existing['id'],
                    ':uid'   => $user['id'],
                ]);
                set_flash('success', 'Budget updated.');
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO budgets (user_id, category_id, month_year, limit_amount)
                     VALUES (:uid, :cid, :month, :limit)'
                );
                $ins->execute([
                    ':uid'   => $user['id'],
                    ':cid'   => $categoryId,
                    ':month' => $selectedMonth,
                    ':limit' => round($limit, 2),
                ]);
                set_flash('success', 'Budget saved.');
            }
        }
        header('Location: budgets.php?month=' . urlencode($selectedMonth));
        exit;
    }

    if ($action === 'delete_budget') {
        $budgetId = (int) ($_POST['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM budgets WHERE id = :id AND user_id = :uid');
        $del->execute([':id' => $budgetId, ':uid' => $user['id']]);
        set_flash('success', 'Budget removed.');
        header('Location: budgets.php?month=' . urlencode($selectedMonth));
        exit;
    }

    if ($action === 'add_category') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $color = trim((string) ($_POST['color'] ?? '#6366f1'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#6366f1';
        }

        if ($name === '') {
            set_flash('error', 'Category name cannot be empty.');
        } else {
            try {
                $ins = $pdo->prepare('INSERT INTO categories (user_id, name, color) VALUES (:uid, :name, :color)');
                $ins->execute([
                    ':uid'   => $user['id'],
                    ':name'  => mb_substr($name, 0, 80),
                    ':color' => $color,
                ]);
                set_flash('success', 'Category "' . $name . '" created.');
            } catch (PDOException $e) {
                set_flash('error', 'That category already exists.');
            }
        }
        header('Location: budgets.php?month=' . urlencode($selectedMonth));
        exit;
    }
}

$startDate = $selectedMonth . '-01';
$endDate = date('Y-m-t', strtotime($startDate));

$budgetStmt = $pdo->prepare(
    'SELECT b.id, b.limit_amount, c.name AS category_name, c.color AS category_color,
            COALESCE(SUM(t.amount), 0) AS spent
     FROM budgets b
     INNER JOIN categories c ON c.id = b.category_id
     LEFT JOIN transactions t
       ON t.category_id = b.category_id
      AND t.user_id = b.user_id
      AND t.type = "expense"
      AND t.transaction_date BETWEEN :start AND :end
     WHERE b.user_id = :uid AND b.month_year = :month
     GROUP BY b.id, b.limit_amount, c.name, c.color
     ORDER BY c.name ASC'
);
$budgetStmt->execute([
    ':uid'   => $user['id'],
    ':month' => $selectedMonth,
    ':start' => $startDate,
    ':end'   => $endDate,
]);
$budgets = $budgetStmt->fetchAll();

$pageTitle = 'Budgets & Categories';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Budgets &amp; Categories</h1>
        <p class="muted">Set monthly spending limits for <?= e(date('F Y', strtotime($startDate))) ?></p>
    </div>
    <div class="page-actions">
        <form method="get" action="budgets.php" class="inline-form">
            <input type="month" name="month" value="<?= e($selectedMonth) ?>" onchange="this.form.submit()">
        </form>
    </div>
</div>

<section class="dashboard-grid">
    <div class="card">
        <div class="card-header">
            <h2>Set Monthly Budget</h2>
        </div>
        <form method="post" action="budgets.php" class="stack-form">
            <?= csrf_field() ?>
            <input type="hidden" name="form_action" value="save_budget">
            <input type="hidden" name="month_year" value="<?= e($selectedMonth) ?>">

            <div class="form-group">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>"><?= e($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="limit_amount">Monthly Limit ($)</label>
                <input type="number" id="limit_amount" name="limit_amount" step="0.01" min="1" required>
            </div>
            <button type="submit" class="btn btn-primary">Save Budget</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Add Custom Category</h2>
        </div>
        <form method="post" action="budgets.php" class="stack-form">
            <?= csrf_field() ?>
            <input type="hidden" name="form_action" value="add_category">
            <input type="hidden" name="month_year" value="<?= e($selectedMonth) ?>">

            <div class="form-group">
                <label for="cat_name">Category Name</label>
                <input type="text" id="cat_name" name="name" maxlength="80" placeholder="e.g., Subscriptions" required>
            </div>
            <div class="form-group">
                <label for="cat_color">Badge Color</label>
                <input type="color" id="cat_color" name="color" value="#6366f1">
            </div>
            <button type="submit" class="btn btn-outline">Add Category</button>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Active Budgets (<?= e(date('F Y', strtotime($startDate))) ?>)</h2>
    </div>
    <?php if (empty($budgets)): ?>
        <p class="empty-state">No budgets configured for this month yet.</p>
    <?php else: ?>
        <div class="budget-list">
            <?php foreach ($budgets as $b):
                $limit = (float) $b['limit_amount'];
                $spent = (float) $b['spent'];
                $pct = $limit > 0 ? min(100, round(($spent / $limit) * 100, 1)) : 0;
                $isOver = $spent > $limit;
                $isWarn = !$isOver && $pct >= 80;
            ?>
                <div class="budget-row">
                    <div class="budget-item">
                        <div class="budget-meta">
                            <span>
                                <span class="dot" style="background: <?= e($b['category_color']) ?>"></span>
                                <strong><?= e($b['category_name']) ?></strong>
                            </span>
                            <span class="<?= $isOver ? 'text-danger' : 'muted' ?>">
                                <?= e(format_money($spent)) ?> / <?= e(format_money($limit)) ?>
                                (<?= $isOver ? 'Over by ' . e(format_money($spent - $limit)) : $pct . '%' ?>)
                            </span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill <?= $isOver ? 'over' : ($isWarn ? 'warn' : '') ?>"
                                 style="width: <?= e((string) $pct) ?>%"></div>
                        </div>
                    </div>
                    <form method="post" action="budgets.php" class="inline-form"
                          onsubmit="return confirm('Remove this budget?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="form_action" value="delete_budget">
                        <input type="hidden" name="month_year" value="<?= e($selectedMonth) ?>">
                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
