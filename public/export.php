<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$user = require_auth();
$pdo = get_db();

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

$sql = 'SELECT t.transaction_date, t.type, COALESCE(c.name, "Uncategorized") AS category,
               t.description, t.amount
        FROM transactions t
        LEFT JOIN categories c ON c.id = t.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.transaction_date DESC, t.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filename = 'transactions-' . ($filterMonth === 'all' ? 'all' : $filterMonth) . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fputcsv($out, ['Date', 'Type', 'Category', 'Description', 'Amount']);

foreach ($rows as $row) {
    $desc = (string) $row['description'];
    // Prevent CSV formula injection in spreadsheet apps
    if ($desc !== '' && in_array($desc[0], ['=', '+', '-', '@'], true)) {
        $desc = "'" . $desc;
    }
    fputcsv($out, [
        $row['transaction_date'],
        ucfirst((string) $row['type']),
        $row['category'],
        $desc,
        number_format((float) $row['amount'], 2, '.', ''),
    ]);
}

fclose($out);
exit;
