<?php

session_start();

require_once __DIR__ . '/pdo_obconn.php';
require_once __DIR__ . '/includes/admin_access_helpers.php';
require_once __DIR__ . '/includes/help_support_helpers.php';

admin_ensure_session_role($obconn);
help_support_ensure_schema($obconn);
help_support_require_page_access($obconn);

if (empty(help_support_action_permissions($obconn)['export_excel'])) {
    header('Location: access_denied.php');
    exit;
}

$canViewAll = help_support_can_view_all();
$scope = help_support_visibility_sql('h');

$allowedOrderColumns = ['id', 'category', 'title', 'qty', 'status'];
if ($canViewAll) {
    $allowedOrderColumns[] = 'added_by';
}
$allowedOrderColumns[] = 'created_at';

$orderColumn = trim((string) ($_GET['order_column'] ?? 'created_at'));
if (!in_array($orderColumn, $allowedOrderColumns, true)) {
    $orderColumn = 'created_at';
}
$orderDir = strtolower(trim((string) ($_GET['order_dir'] ?? 'desc'))) === 'asc' ? 'ASC' : 'DESC';

$baseFrom = '
    FROM help_support h
    LEFT JOIN user_master um
        ON TRIM(um.username) = TRIM(h.created_by)
       AND um.deleted_at IS NULL
';
$filterWhere = 'h.deleted_at IS NULL' . $scope['sql'];
$filterParams = $scope['params'];

$searchValue = trim((string) ($_GET['search'] ?? ''));
if (strlen($searchValue) > 200) {
    $searchValue = substr($searchValue, 0, 200);
}
if ($searchValue !== '') {
    $searchFilter = help_support_search_filter($searchValue);
    $filterWhere .= ' AND ' . $searchFilter['sql'];
    $filterParams = array_merge($filterParams, $searchFilter['params']);
}

$orderSqlMap = [
    'id' => 'h.id',
    'category' => 'h.category',
    'title' => 'h.title',
    'qty' => 'h.qty',
    'status' => 'h.approval_status',
    'added_by' => "COALESCE(NULLIF(TRIM(um.name), ''), h.created_by)",
    'created_at' => 'h.created_at',
];
$orderSql = $orderSqlMap[$orderColumn] ?? 'h.created_at';

$stmt = $obconn->prepare("
    SELECT
        h.id,
        h.category,
        h.title,
        h.qty,
        h.approval_status,
        h.attachment_name,
        h.resource_url,
        h.created_by,
        h.created_at,
        um.name AS added_by_name
    {$baseFrom}
    WHERE {$filterWhere}
    ORDER BY {$orderSql} {$orderDir}, h.id DESC
");
foreach ($filterParams as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$filename = 'Help_Support_' . date('YmdHis') . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";
echo "<table border='1'>";
echo "<tr style='font-weight:bold;background:#D9EAD3;'>";
echo '<th>ID</th><th>Category</th><th>Title</th><th>Qty</th><th>Approval Status</th>';
if ($canViewAll) {
    echo '<th>Added By</th>';
}
echo '<th>Created At</th><th>Attachment</th>';
echo '</tr>';

foreach ($rows as $row) {
    $attachment = trim((string) ($row['attachment_name'] ?? ''));
    $url = trim((string) ($row['resource_url'] ?? ''));
    if ($attachment === '' && $url !== '') {
        $attachment = $url;
    } elseif ($attachment !== '' && $url !== '') {
        $attachment .= "\n" . $url;
    }
    if ($attachment === '') {
        $attachment = '-';
    }

    echo '<tr>';
    echo '<td>' . (int) $row['id'] . '</td>';
    echo '<td>' . htmlspecialchars(help_support_category_label((string) ($row['category'] ?? '')), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . htmlspecialchars((string) ($row['title'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . (int) ($row['qty'] ?? 0) . '</td>';
    echo '<td>' . htmlspecialchars(help_support_status_label((string) ($row['approval_status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') . '</td>';
    if ($canViewAll) {
        echo '<td>' . htmlspecialchars(help_support_added_by_label($row), ENT_QUOTES, 'UTF-8') . '</td>';
    }
    echo '<td>' . htmlspecialchars(rbac_format_datetime($row['created_at'] ?? null), ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>' . nl2br(htmlspecialchars($attachment, ENT_QUOTES, 'UTF-8')) . '</td>';
    echo '</tr>';
}

echo '</table>';
exit;
