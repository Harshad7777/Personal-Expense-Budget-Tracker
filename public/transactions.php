<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$user = require_auth();
$pdo = get_db();

// Fetch user's categories
$catStmt = $pdo->prepare('SELECT id, name, color FROM categories WHERE user_id = :uid ORDER BY name ASC');
$catStmt->execute([':uid' => $user['id']]);
$categories = $catStmt->fetchAll();
$categoryIds = array_map('intval', array_column($categories, 'id'));

// Handle POST actions (create, update, delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid form submission.');
        header('Location: transactions.php');
        exit;
    }

    $action = (string) ($_POST['form_action'] ?? '');

    if ($action === 'delete') {
        $txId = (int) ($_POST['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM transactions WHERE id = :id AND user_id = :uid');
        $del->execute([':id' => $txId, ':uid' => $user['id']]);
        set_flash('success', 'Transaction deleted.');
        header('Location: transactions.php');
        exit;
    }

    if ($action === 'create' || $action === 'update') {
        $type = (string) ($_POST['type'] ?? 'expense');
        $amount = (float) ($_POST['amount'] ?? 0);
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $date = (string) ($_POST['transaction_date'] ?? date('Y-m-d'));
        $description = trim((string) ($_POST['description'] ?? ''));

        $errors = [];
        if (!in_array($type, ['expense', 'income'], true)) {
            $errors[] = 'Invalid transaction type.';
        }
        if ($amount <= 0) {
            $errors[] = 'Amount must be greater than zero.';
        }
        if ($categoryId > 0 && !in_array($categoryId, $categoryIds, true)) {
            $errors[] = 'Invalid category selected.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = 'Invalid date format.';
        }

        if (!empty($errors)) {
            set_flash('error', implode(' ', $errors));
            header('Location: transactions.php');
            exit;
        }

        $catVal = $categoryId > 0 ? $categoryId : null;

        if ($action === 'create') {
            $ins = $pdo->prepare(
                'INSERT INTO transactions (user_id, category_id, type, amount, description, transaction_date)
                 VALUES (:uid, :cid, :type, :amount, :desc, :tdate)'
            );
            $ins->execute([
                ':uid'    => $user['id'],
                ':cid'    => $catVal,
                ':type'   => $type,
                ':amount' => round($amount, 2),
                ':desc'   => mb_substr($description, 0, 255),
                ':tdate'  => $date,
            ]);
            set_flash('success', 'Transaction added.');
        } else {
            $txId = (int) ($_POST['id'] ?? 0);
            $upd = $pdo->prepare(
                'UPDATE transactions
                 SET category_id = :cid, type = :type, amount = :amount,
                     description = :desc, transaction_date = :tdate
                 WHERE id = :id AND user_id = :uid'
            );
            $upd->execute([
                ':cid'    => $catVal,
                ':type'   => $type,
                ':amount' => round($amount, 2),
                ':desc'   => mb_substr($description, 0, 255),
                ':tdate'  => $date,
                ':id'     => $txId,
                ':uid'    => $user['id'],
            ]);
            set_flash('success', 'Transaction updated.');
        }

        header('Location: transactions.php?month=' . urlencode(substr($date, 0, 7)));
        exit;
    }
}

// Check if editing an existing transaction
$editingTx = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $editStmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id AND user_id = :uid LIMIT 1');
    $editStmt->execute([':id' => $editId, ':uid' => $user['id']]);
    $editingTx = $editStmt->fetch() ?: null;
}

// Filters
$filterMonth = (string) ($_GET['month'] ?? date('Y-m'));
if ($filterMonth !== 'all' && !preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
    $filterMonth = date('Y-m');
}
$filterType = (string) ($_GET['type'] ?? 'all');
$filterCategory = (int) ($_GET['category_id'] ?? 0);
$search = trim((string) ($_GET['q'] ?? ''));

$where = ['t.user_id = :uid'];
$params = [':uid' => $user['id']];

if ($filterMonth !== 'all') {
    $where[] = 't.transaction_date BETWEEN :start AND :end';
    $params[':start'] = $filterMonth . '-01';
    $params[':end'] = date('Y-m-t', strtotime($filterMonth . '-01'));
}
if (in_array($filterType, ['expense', 'income'], true)) {
    $where[] = 't.type = :type';
    $params[':type'] = $filterType;
}
if ($filterCategory > 0) {
    $where[] = 't.category_id = :cid';
    $params[':cid'] = $filterCategory;
}
if ($search !== '') {
    $where[] = 't.description LIKE :q';
    $params[':q'] = '%' . $search . '%';
}

$sql = 'SELECT t.*, COALESCE(c.name, "Uncategorized") AS category_name,
               COALESCE(c.color, "#64748b") AS category_color
        FROM transactions t
        LEFT JOIN categories c ON c.id = t.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.transaction_date DESC, t.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$exportQuery = http_build_query([
    'month'       => $filterMonth,
    'type'        => $filterType,
    'category_id' => $filterCategory,
    'q'           => $search,
]);

$pageTitle = 'Transactions';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Transactions</h1>
        <p class="muted">Record, filter, and manage your income and expenses.</p>
    </div>
    <div class="page-actions">
        <a href="export.php?<?= e($exportQuery) ?>" class="btn btn-outline">Export CSV</a>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2><?= $editingTx ? 'Edit Transaction' : 'Add Transaction' ?></h2>
        <?php if ($editingTx): ?>
            <a href="transactions.php" class="btn btn-sm btn-outline">Cancel Edit</a>
        <?php endif; ?>
    </div>
    <form method="post" action="transactions.php" class="grid-form">
        <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="<?= $editingTx ? 'update' : 'create' ?>">
        <?php if ($editingTx): ?>
            <input type="hidden" name="id" value="<?= (int) $editingTx['id'] ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="type">Type</label>
            <select id="type" name="type" required>
                <option value="expense" <?= ($editingTx['type'] ?? 'expense') === 'expense' ? 'selected' : '' ?>>Expense</option>
                <option value="income" <?= ($editingTx['type'] ?? '') === 'income' ? 'selected' : '' ?>>Income</option>
            </select>
        </div>

        <div class="form-group">
            <label for="amount">Amount ($)</label>
            <input type="number" id="amount" name="amount" step="0.01" min="0.01"
                   value="<?= e($editingTx ? (string) $editingTx['amount'] : '') ?>" required>
        </div>

        <div class="form-group">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="0">Uncategorized</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>"
                        <?= (int) ($editingTx['category_id'] ?? 0) === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="transaction_date">Date</label>
            <input type="date" id="transaction_date" name="transaction_date"
                   value="<?= e($editingTx['transaction_date'] ?? date('Y-m-d')) ?>" required>
        </div>

        <div class="form-group span-2">
            <label for="description">Description</label>
            <input type="text" id="description" name="description" maxlength="255"
                   placeholder="e.g., Grocery run, Monthly salary"
                   value="<?= e($editingTx['description'] ?? '') ?>">
        </div>

        <div class="form-group form-submit">
            <button type="submit" class="btn btn-primary">
                <?= $editingTx ? 'Update Transaction' : 'Add Transaction' ?>
            </button>
        </div>
    </form>
</section>

<section class="card">
    <form method="get" action="transactions.php" class="filter-bar">
        <div class="form-group">
            <label for="f_month">Month</label>
            <input type="month" id="f_month" name="month"
                   value="<?= $filterMonth === 'all' ? '' : e($filterMonth) ?>">
        </div>
        <div class="form-group">
            <label for="f_type">Type</label>
            <select id="f_type" name="type">
                <option value="all" <?= $filterType === 'all' ? 'selected' : '' ?>>All</option>
                <option value="expense" <?= $filterType === 'expense' ? 'selected' : '' ?>>Expenses</option>
                <option value="income" <?= $filterType === 'income' ? 'selected' : '' ?>>Income</option>
            </select>
        </div>
        <div class="form-group">
            <label for="f_cat">Category</label>
            <select id="f_cat" name="category_id">
                <option value="0">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filterCategory === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="f_q">Search</label>
            <input type="text" id="f_q" name="q" placeholder="Description..." value="<?= e($search) ?>">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="transactions.php?month=all" class="btn btn-outline btn-sm">Show All</a>
        </div>
    </form>

    <?php if (empty($transactions)): ?>
        <p class="empty-state">No transactions match your current filters.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th class="text-right">Amount</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): ?>
                        <tr>
                            <td><?= e($tx['transaction_date']) ?></td>
                            <td>
                                <span class="pill <?= $tx['type'] === 'income' ? 'pill-income' : 'pill-expense' ?>">
                                    <?= e(ucfirst($tx['type'])) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge" style="--badge-color: <?= e($tx['category_color']) ?>">
                                    <?= e($tx['category_name']) ?>
                                </span>
                            </td>
                            <td><?= e($tx['description'] ?: '—') ?></td>
                            <td class="text-right <?= $tx['type'] === 'income' ? 'text-success' : 'text-danger' ?>">
                                <?= $tx['type'] === 'income' ? '+' : '-' ?><?= e(format_money((float) $tx['amount'])) ?>
                            </td>
                            <td class="text-right actions-cell">
                                <a href="transactions.php?edit=<?= (int) $tx['id'] ?>" class="btn btn-sm btn-outline">Edit</a>
                                <form method="post" action="transactions.php" class="inline-form"
                                      onsubmit="return confirm('Delete this transaction?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="form_action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $tx['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
