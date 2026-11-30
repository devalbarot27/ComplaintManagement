<?php
session_start();
include('pdo_obconn.php');
require_once __DIR__ . '/includes/admin_access_helpers.php';
require_once __DIR__ . '/includes/rbac_access_helpers.php';
require_once __DIR__ . '/includes/order_approval_helpers.php';

if (empty($_SESSION['usr_name'])) {
    header('Location: login.php');
    exit;
}

admin_refresh_session_role($obconn);
order_approval_ensure_schema($obconn);

$roModule = 'recent-orders';
$canListRecentOrders = rbac_user_can($obconn, $roModule, 'list');
$canExportRecentOrders = rbac_user_can($obconn, $roModule, 'export-excel');
$canViewRecentOrders = rbac_user_can($obconn, $roModule, 'view');
$showAddedByColumn = is_system_admin() || is_management_user() || is_ccs_admin_user()
    || user_is_associated_dealer_approver($obconn);

if (!$canListRecentOrders) {
    header('Location: access_denied.php');
    exit;
}

$refNo = trim((string) ($_GET['order_no'] ?? ''));
$recentOrderRefNoJson = json_encode(
    htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8'),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
if (!is_string($recentOrderRefNoJson)) {
    $recentOrderRefNoJson = '""';
}
// Columns: Ref, Customer Name, AO, Category, Order Type, PO, Payment, Transporter, [Added By], Status, Approval Status, Order Date, Action
$orderDateColumnIndex = $showAddedByColumn ? 11 : 10;
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Dealer - Recent Orders</title>

    <?php include('header_css.php'); ?>

    <link href="css/order_acknowledge_style.css" rel="stylesheet" />
    <link href="css/orderbook_style.css" rel="stylesheet" />
    <style>
button.btn.btn-repush:disabled,
        button.btn.btn-repush[disabled] {
            pointer-events: auto !important;
            cursor: not-allowed !important;
            opacity: 0.65;
        }    </style>
</head>

<body>

    <div class="main-wrapper" id="mainWrapper">

        <!-- SIDEBAR -->
        <?php include('sidebar.php'); ?>
        <!-- CONTENT -->
        <div class="content">
            <div class="row">
                <div class="col-md-12">
                    <div class="card shadow-sm" style="border:1px solid #dbe2ea !important;">
                        <div class="card-body">
                            <div class="page-header mb-3">
                                <div class="header-flex">
                                    <?php if ($canExportRecentOrders) { ?>
                                    <button id="btnExcel" type="button" class="add-item-btn btn-sm">
                                        <i class="fa fa-file-excel"></i>
                                        Export to Excel
                                    </button>
                                    <?php } ?>
                                </div>
                            </div>
                            <!-- TABLE -->
                            <div class="table-responsive">
                                <table id="orderTable" class="table table-hover align-middle w-100">
                                    <thead>
                                        <tr>
                                            <th width="15%">Ref No</th>
                                            <th width="16%">Customer</th>
                                            <th width="12%">AO Number</th>
                                            <th width="12%">Category</th>
                                            <th>Order Type</th>
                                            <th width="12%">PO Number</th>
                                            <th width="12%">Payment Term</th>
                                            <th width="15%">Transporter</th>
                                            <?php if ($showAddedByColumn) { ?>
                                            <th width="12%">Added By</th>
                                            <?php } ?>
                                            <th width="10%">Order Status</th>
                                            <th width="12%">Approval Status</th>
                                            <th width="10%">Order Date</th>
                                            <th width="12%">Action</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- MODAL -->
    <div class="modal fade" id="lineModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">

                    <h5 class="page-subtitle mb-0" id="lineModalLabel">
                        Recent Order List
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary add-item-btn" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
<?php include('script_js.php'); ?>
<script>
    const canViewRecentOrders = <?php echo htmlspecialchars($canViewRecentOrders ? 'true' : 'false', ENT_QUOTES, 'UTF-8'); ?>;
    const recentOrderRefNo = <?php echo $recentOrderRefNoJson; ?>;
    const orderDateColumnIndex = <?php echo (int) $orderDateColumnIndex; ?>;

    $(document).ready(function() {

        var table = $('#orderTable').DataTable({
            processing: true,
            serverSide: true,
            scrollX: true,
            autoWidth: false,
            pageLength: 10,
            order: [[orderDateColumnIndex, 'desc']],
            ajax: {
                url: 'orderRequest.php',
                type: 'POST',
                data: {
                    action: 'getRecentOrders'
                }
            },

            columns: [{
                    data: 'ref_no'
                },
                {
                    data: 'customer_name'
                },
                {
                    data: 'order_no'
                },
                {
                    data: 'category'
                },
                {
                    data: 'order_type'
                },
                {
                    data: 'po_number'
                },
                {
                    data: 'payment_term'
                },
                {
                    data: 'transporter'
                },
                <?php if ($showAddedByColumn) { ?>
                {
                    data: 'added_by'
                },
                <?php } ?>
                {
                    data: 'order_status'
                },
                {
                    data: 'approval_status'
                },
                {
                    data: 'order_date'
                },
                {
                    data: 'lines',
                    orderable: false,
                    searchable: false
                },
            ],
            drawCallback: function() {
                if (!canViewRecentOrders) {
                    $('#orderTable tbody button[onclick*="openLineItems"]').remove();
                    $('#orderTable tbody a[href*="recent_order_details.php"]').remove();
                }
                initRepushCooldowns(table);
            }
        });

        window.recentOrdersTable = table;

        if (recentOrderRefNo !== '') {
            table.search(recentOrderRefNo).draw();
        }

        $('#btnExcel').on('click', function () {
            var params = new URLSearchParams();
            var search = table.search() || '';
            if (search !== '') {
                params.set('search', search);
            }
            var order = table.order();
            if (order.length) {
                var dataKey = table.column(order[0][0]).dataSrc();
                if (typeof dataKey === 'string' && dataKey !== '' && dataKey !== 'lines') {
                    params.set('order_column', dataKey);
                    params.set('order_dir', order[0][1] === 'asc' ? 'asc' : 'desc');
                }
            }
            var query = params.toString();
            window.location.href = 'export_recent_orders.php' + (query ? '?' + query : '');
        });
    });

    function openLineItems(orderNo) {
        if (!canViewRecentOrders) {
            return;
        }

        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: {
                orderNo: orderNo,
                action: "getRecentOrderLine"
            },
            dataType: "HTML",
            success: function(res) {
                $("#lineModal").modal('toggle');
                $(".modal-body").html(res);
            }
        })
    }

    function rePushOrder(refNo, btn) {
        if (!refNo) {
            return;
        }

        var $btn = btn ? $(btn) : $('.btn-repush').filter(function() {
            return String($(this).attr('onclick') || '').indexOf(refNo) !== -1;
        }).first();

        if ($btn.length && $btn.prop('disabled')) {
            return;
        }

        if ($btn.length) {
            $btn.prop('disabled', true);
        }

        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'rePushOrder',
                refno: refNo
            },
            success: function(res) {
                if (!res || typeof res !== 'object') {
                    alert('Re-Push failed. Please try again.');
                    if ($btn.length) {
                        $btn.prop('disabled', false);
                    }
                    return;
                }

                if (res.status === 'success') {
                    alert(res.message || 'Re-Push request submitted successfully. Please wait 5 minutes before trying again.');
                    if ($btn.length) {
                        startRepushCooldown($btn, res.cooldown_until || (Math.floor(Date.now() / 1000) + 300));
                    }
                    return;
                }

                if (res.status === 'ao_generated') {
                    alert(res.message || 'AO Number has already been generated for this order.');
                    if ($btn.length) {
                        $btn.remove();
                    }
                    if (window.recentOrdersTable) {
                        window.recentOrdersTable.ajax.reload(null, false);
                    }
                    return;
                }

                alert(res.message || 'Re-Push failed. Please try again.');
                if ($btn.length) {
                    if (res.cooldown_until) {
                        startRepushCooldown($btn, res.cooldown_until);
                    } else {
                        $btn.prop('disabled', false);
                    }
                }
            },
            error: function() {
                alert('Re-Push failed. Please try again.');
                if ($btn.length) {
                    $btn.prop('disabled', false);
                }
            }
        });
    }

    function startRepushCooldown($btn, untilTs) {
        if (!$btn || !$btn.length) {
            return;
        }

        untilTs = parseInt(untilTs, 10);
        if (!untilTs) {
            $btn.prop('disabled', false);
            return;
        }

        $btn.attr('data-repush-until', untilTs);
        $btn.prop('disabled', true);

        if ($btn.data('repushTimer')) {
            clearTimeout($btn.data('repushTimer'));
        }

        var tick = function() {
            var now = Math.floor(Date.now() / 1000);
            if (now >= untilTs) {
                $btn.removeAttr('data-repush-until');
                $btn.data('repushTimer', null);
                if (window.recentOrdersTable) {
                    window.recentOrdersTable.ajax.reload(null, false);
                } else {
                    $btn.prop('disabled', false);
                }
                return;
            }
            $btn.prop('disabled', true);
            var timerId = setTimeout(tick, 1000);
            $btn.data('repushTimer', timerId);
        };

        tick();
    }

    function initRepushCooldowns(table) {
        $('.btn-repush[data-repush-until]').each(function() {
            var $btn = $(this);
            var untilTs = parseInt($btn.attr('data-repush-until'), 10);
            if (!untilTs) {
                return;
            }
            var now = Math.floor(Date.now() / 1000);
            if (now >= untilTs) {
                $btn.removeAttr('data-repush-until');
                $btn.prop('disabled', false);
                return;
            }
            startRepushCooldown($btn, untilTs);
        });
    }
</script>