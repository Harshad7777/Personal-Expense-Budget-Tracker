<?php

declare(strict_types=1);

$user = current_user();
$flash = get_flash();
$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'Expense Tracker';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — ExpenseFlow</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="navbar">
    <div class="container navbar-inner">
        <a href="<?= $user ? 'dashboard.php' : 'login.php' ?>" class="brand">
            <span class="brand-icon">$</span>
            <span>ExpenseFlow</span>
        </a>
        <?php if ($user): ?>
            <nav class="nav-links">
                <a href="dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">Dashboard</a>
                <a href="transactions.php" class="<?= $currentPage === 'transactions.php' ? 'active' : '' ?>">Transactions</a>
                <a href="budgets.php" class="<?= $currentPage === 'budgets.php' ? 'active' : '' ?>">Budgets</a>
            </nav>
            <div class="nav-user">
                <span class="user-name"><?= e($user['name']) ?></span>
                <form action="logout.php" method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline">Logout</button>
                </form>
            </div>
        <?php else: ?>
            <nav class="nav-links">
                <a href="login.php" class="<?= $currentPage === 'login.php' ? 'active' : '' ?>">Sign In</a>
                <a href="register.php" class="<?= $currentPage === 'register.php' ? 'active' : '' ?>">Register</a>
            </nav>
        <?php endif; ?>
    </div>
</header>

<main class="container main-content">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
