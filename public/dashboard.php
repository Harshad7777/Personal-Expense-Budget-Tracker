<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$user = require_auth();
$pdo = get_db();

// Selected month (YYYY-MM), defaults to current month
$selectedMonth = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$startDate = $selectedMonth . '-01';
$endDate = date('Y-m-t', strtotime($startDate));

// Monthly totals (income & expense)
$totalsStmt = $pdo->prepare(
    'SELECT type, COALESCE(SUM(amount), 0) AS total
     FROM transactions
     WHERE user_id = :uid AND transaction_date BETWEEN :start AND :end
     GROUP BY type'
);
$totalsStmt->execute([
    ':uid'   => $user['id'],
    ':start' => $startDate,
    ':end'   => $endDate,
]);

$totalIncome = 0.0;
$totalExpense = 0.0;
foreach ($totalsStmt->fetchAll() as $row) {
    if ($row['type'] === 'income') {
        $totalIncome = (float) $row['total'];
    } elseif ($row['type'] === 'expense') {
        $totalExpense = (float) $row['total'];
    }
}
$netBalance = $totalIncome - $totalExpense;

// Category breakdown for expenses in selected month
$catStmt = $pdo->prepare(
    'SELECT COALESCE(c.name, "Uncategorized") AS category_name,
            COALESCE(c.color, "#64748b") AS category_color,
            SUM(t.amount) AS total
     FROM transactions t
     LEFT JOIN categories c ON c.id = t.category_id
     WHERE t.user_id = :uid
       AND t.type = "expense"
       AND t.transaction_date BETWEEN :start AND :end
     GROUP BY c.id, c.name, c.color
     ORDER BY total DESC'
);
$catStmt->execute([
    ':uid'   => $user['id'],
    ':start' => $startDate,
    ':end'   => $endDate,
]);
$categorySpending = $catStmt->fetchAll();

// Budget progress for selected month
$budgetStmt = $pdo->prepare(
    'SELECT b.limit_amount,
            c.name AS category_name,
            c.color AS category_color,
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
     ORDER BY (COALESCE(SUM(t.amount), 0) / b.limit_amount) DESC'
);
$budgetStmt->execute([
    ':uid'   => $user['id'],
    ':month' => $selectedMonth,
    ':start' => $startDate,
    ':end'   => $endDate,
]);
$budgets = $budgetStmt->fetchAll();

// Recent transactions
$recentStmt = $pdo->prepare(
    'SELECT t.id, t.type, t.amount, t.description, t.transaction_date,
            COALESCE(c.name, "Uncategorized") AS category_name,
            COALESCE(c.color, "#64748b") AS category_color
     FROM transactions t
     LEFT JOIN categories c ON c.id = t.category_id
     WHERE t.user_id = :uid AND t.transaction_date BETWEEN :start AND :end
     ORDER BY t.transaction_date DESC, t.id DESC
     LIMIT 8'
);
$recentStmt->execute([
    ':uid'   => $user['id'],
    ':start' => $startDate,
    ':end'   => $endDate,
]);
$recentTransactions = $recentStmt->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Dashboard</h1>
        <p class="muted">Overview for <?= e(date('F Y', strtotime($startDate))) ?></p>
    </div>
    <div class="page-actions">
        <form method="get" action="dashboard.php" class="inline-form">
            <input type="month" name="month" value="<?= e($selectedMonth) ?>" onchange="this.form.submit()">
        </form>
        <a href="transactions.php?action=new" class="btn btn-primary">+ Add Transaction</a>
    </div>
</div>

<section class="stats-grid">
    <div class="card stat-card">
        <span class="stat-label">Total Income</span>
        <span class="stat-value text-success"><?= e(format_money($totalIncome)) ?></span>
    </div>
    <div class="card stat-card">
        <span class="stat-label">Total Expenses</span>
        <span class="stat-value text-danger"><?= e(format_money($totalExpense)) ?></span>
    </div>
    <div class="card stat-card">
        <span class="stat-label">Net Balance</span>
        <span class="stat-value <?= $netBalance >= 0 ? 'text-success' : 'text-danger' ?>">
            <?= ($netBalance < 0 ? '-' : '') . e(format_money(abs($netBalance))) ?>
        </span>
    </div>
</section>

<section class="dashboard-grid">
    <div class="card">
        <div class="card-header">
            <h2>Spending by Category</h2>
        </div>
        <?php if (empty($categorySpending)): ?>
            <p class="empty-state">No expenses recorded for this month yet.</p>
        <?php else: ?>
            <div class="chart-container">
                <canvas id="spendingChart"></canvas>
            </div>
            <ul class="legend-list">
                <?php foreach ($categorySpending as $item): ?>
                    <li>
                        <span class="dot" style="background: <?= e($item['category_color']) ?>"></span>
                        <span class="legend-name"><?= e($item['category_name']) ?></span>
                        <span class="legend-val"><?= e(format_money((float) $item['total'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Budget Progress</h2>
            <a href="budgets.php?month=<?= e($selectedMonth) ?>" class="btn btn-sm btn-outline">Manage</a>
        </div>
        <?php if (empty($budgets)): ?>
            <p class="empty-state">
                No budgets set for this month.
                <a href="budgets.php?month=<?= e($selectedMonth) ?>">Set a budget</a>
            </p>
        <?php else: ?>
            <div class="budget-list">
                <?php foreach ($budgets as $b):
                    $limit = (float) $b['limit_amount'];
                    $spent = (float) $b['spent'];
                    $pct = $limit > 0 ? min(100, round(($spent / $limit) * 100, 1)) : 0;
                    $isOver = $spent > $limit;
                    $isWarn = !$isOver && $pct >= 80;
                ?>
                    <div class="budget-item">
                        <div class="budget-meta">
                            <span>
                                <span class="dot" style="background: <?= e($b['category_color']) ?>"></span>
                                <strong><?= e($b['category_name']) ?></strong>
                            </span>
                            <span class="<?= $isOver ? 'text-danger' : 'muted' ?>">
                                <?= e(format_money($spent)) ?> / <?= e(format_money($limit)) ?>
                                (<?= $isOver ? 'Over!' : $pct . '%' ?>)
                            </span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill <?= $isOver ? 'over' : ($isWarn ? 'warn' : '') ?>"
                                 style="width: <?= e((string) $pct) ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Recent Transactions</h2>
        <a href="transactions.php?month=<?= e($selectedMonth) ?>" class="btn btn-sm btn-outline">View All</a>
    </div>
    <?php if (empty($recentTransactions)): ?>
        <p class="empty-state">No transactions for this month.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentTransactions as $tx): ?>
                        <tr>
                            <td><?= e($tx['transaction_date']) ?></td>
                            <td>
                                <span class="badge" style="--badge-color: <?= e($tx['category_color']) ?>">
                                    <?= e($tx['category_name']) ?>
                                </span>
                            </td>
                            <td><?= e($tx['description'] ?: '—') ?></td>
                            <td class="text-right <?= $tx['type'] === 'income' ? 'text-success' : 'text-danger' ?>">
                                <?= $tx['type'] === 'income' ? '+' : '-' ?><?= e(format_money((float) $tx['amount'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (!empty($categorySpending)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    const ctx = document.getElementById('spendingChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode(array_column($categorySpending, 'category_name')) ?>,
                datasets: [{
                    data: <?= json_encode(array_map('floatval', array_column($categorySpending, 'total'))) ?>,
                    backgroundColor: <?= json_encode(array_column($categorySpending, 'category_color')) ?>,
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                }
            }
        });
    }
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
