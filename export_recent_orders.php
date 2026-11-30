<?php

session_start();

include 'pdo_obconn.php';
require_once __DIR__ . '/includes/admin_access_helpers.php';
require_once __DIR__ . '/includes/rbac_access_helpers.php';
require_once __DIR__ . '/includes/order_approval_helpers.php';

if (empty($_SESSION['usr_name'])) {
    header('Location: login.php');
    exit;
}

admin_refresh_session_role($obconn);
order_approval_ensure_schema($obconn);

if (!rbac_user_can($obconn, 'recent-orders', 'list') || !rbac_user_can($obconn, 'recent-orders', 'export-excel')) {
    header('Location: access_denied.php');
    exit;
}

$search = trim((string) ($_GET['search'] ?? ''));
if (strlen($search) > 200) {
    $search = substr($search, 0, 200);
}

$allowedOrderColumns = [
    'ref_no',
    'customer_name',
    'order_no',
    'category',
    'order_type',
    'po_number',
    'payment_term',
    'transporter',
    'added_by',
    'order_status',
    'approval_status',
    'order_date',
];
$orderColumn = trim((string) ($_GET['order_column'] ?? 'order_date'));
if (!in_array($orderColumn, $allowedOrderColumns, true)) {
    $orderColumn = 'order_date';
}
$orderDir = strtolower(trim((string) ($_GET['order_dir'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';

require_once __DIR__ . '/orderClass.php';

$orders = new orderClass($obconn, $dpconn);
$export = $orders->exportRecentOrders($search, $orderColumn, $orderDir);
$showAddedBy = !empty($export['show_added_by']);
$rows = is_array($export['rows'] ?? null) ? $export['rows'] : [];

$filename = 'Recent_Orders_' . date('YmdHis') . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";
echo "<table border='1'>";
echo "<tr style='font-weight:bold;background:#D9EAD3;'>";
echo '<th>Ref No</th><th>Customer</th><th>AO Number</th><th>Category</th><th>Order Type</th>';
echo '<th>PO Number</th><th>Payment Term</th><th>Transporter</th>';
if ($showAddedBy) {
    echo '<th>Added By</th>';
}
echo '<th>Order Status</th><th>Approval Status</th><th>Order Date</th>';
echo '</tr>';

foreach ($rows as $row) {
    echo '<tr>';
    echo '<td>' . htmlspecialchars((string) ($row['ref_no'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['customer_name'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['order_no'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['category'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['order_type'] ?? 'Units'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['po_number'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['payment_term'] ?? '100% Advance'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['transporter'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    if ($showAddedBy) {
        echo '<td>' . htmlspecialchars((string) ($row['added_by'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    }
    echo '<td>' . htmlspecialchars((string) ($row['order_status'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['approval_status'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['order_date'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '</tr>';
}

echo '</table>';
exit;
