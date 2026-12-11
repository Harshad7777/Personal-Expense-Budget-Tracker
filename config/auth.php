<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}

require_once __DIR__ . '/database.php';

/**
 * Escape output for safe HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format currency value.
 */
function format_money(float $amount): string
{
    return '$' . number_format($amount, 2);
}

/**
 * Generate or return the current CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render a hidden CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify a submitted CSRF token.
 */
function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Set or retrieve a one-time flash message.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Get the currently logged-in user array, or null if guest.
 */
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id'    => (int) $_SESSION['user_id'],
        'name'  => (string) ($_SESSION['user_name'] ?? ''),
        'email' => (string) ($_SESSION['user_email'] ?? ''),
    ];
}

/**
 * Require authentication; redirect to login.php if not signed in.
 */
function require_auth(): array
{
    $user = current_user();
    if ($user === null) {
        set_flash('error', 'Please sign in to continue.');
        header('Location: login.php');
        exit;
    }
    return $user;
}

/**
 * Seed default categories for a newly registered user.
 */
function seed_default_categories(PDO $pdo, int $userId): void
{
    $defaults = [
        ['Food & Dining', '#ef4444'],
        ['Transport', '#f97316'],
        ['Housing & Rent', '#8b5cf6'],
        ['Utilities', '#06b6d4'],
        ['Shopping', '#ec4899'],
        ['Entertainment', '#eab308'],
        ['Health', '#10b981'],
        ['Salary & Income', '#22c55e'],
        ['Other', '#64748b'],
    ];

    $stmt = $pdo->prepare('INSERT INTO categories (user_id, name, color) VALUES (:uid, :name, :color)');
    foreach ($defaults as [$name, $color]) {
        $stmt->execute([
            ':uid'   => $userId,
            ':name'  => $name,
            ':color' => $color,
        ]);
    }
}
