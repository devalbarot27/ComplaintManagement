<?php
session_start();
$username = $_SESSION['usr_name'];
// Check assigned permission
include('pdo_obconn.php');
require_once __DIR__ . '/includes/admin_access_helpers.php';
require_once __DIR__ . '/includes/rbac_access_helpers.php';

if (empty($_SESSION['usr_name'])) {
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['role'])) {
    admin_refresh_session_role($obconn);
}

if (!rbac_user_can($obconn, 'order-booking', 'create-order')) {
    header('Location: access_denied.php');
    exit;
}

require_once __DIR__ . '/includes/customer_master_helpers.php';
customer_master_ensure_rbac($obconn);
$canAddCustomerMaster = customer_master_action_permissions($obconn)['add'];
//end
$freightPercentage = 4;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dealer - Order Booking</title>
    <?php include('header_css.php'); ?>
    <link href="css/orderbook_style.css" rel="stylesheet" />
    <link href="css/success_modal.css" rel="stylesheet" />
    <link href="css/select2_change.css" rel="stylesheet" />
    <link href="css/complaint_form.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://code.jquery.com/ui/1.14.2/themes/base/jquery-ui.css">
    <style>
        .select2-selection__rendered {
            font-size: 14px !important;
            color: #94a3b8;
        }

        #dealerAddressDiv,
        #endCustomerAddressDiv {
            display: none;
        }

        #dealerAddressDiv,
#endCustomerAddressDiv {
    display: none;
}

#dealerAddressDiv.is-visible,
#endCustomerAddressDiv.is-visible {
    display: grid;
    gap: 16px;
    width: 100%;
    min-width: 0;
    align-items: start;
}

#dealerAddressDiv .form-group,
#endCustomerAddressDiv .form-group {
    min-width: 0;
    width: 100%;
    margin-bottom: 0;
}

       #dealerFullAddress {
    resize: none;
    width: 100%;
    height: 100px;
    min-height: 100px;
    max-height: 100px;
    box-sizing: border-box;
    background-color: #ededed;
    overflow-y: auto;
    overflow-x: hidden;
    overflow-wrap: anywhere;
}

        .delivery-date-group {
            position: relative;
        }

         .delivery-date-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 8px;
            padding: 6px 10px;
            width: fit-content;
            max-width: 100%;
            font-size: 12px;
            font-weight: 500;
            line-height: 1.3;
            color: #721c24;
            background: #f8d7da;
            border: 1px solid #f8d7da;
            border-radius: 8px;
        }

        .delivery-date-note .bi {
            font-size: 13px;
            color: #721c24;
            flex-shrink: 0;
        }

        /* Delivery Date: keep jQuery UI datepicker readable above the form */
        #ui-datepicker-div,
        .ui-datepicker {
            z-index: 3000 !important;
            background: #ffffff !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 10px !important;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.18) !important;
            padding: 10px !important;
            width: auto !important;
        }

        .ui-datepicker .ui-datepicker-header {
            position: relative !important;
            background: #f8fafc !important;
            border: 0 !important;
            border-radius: 8px !important;
            padding: 8px 36px !important;
            margin-bottom: 6px;
            min-height: 36px;
        }

        .ui-datepicker .ui-datepicker-title {
            color: #0f172a !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            line-height: 1.4 !important;
            margin: 0 !important;
            text-align: center !important;
        }

        .ui-datepicker .ui-datepicker-prev,
        .ui-datepicker .ui-datepicker-next {
            position: absolute !important;
            top: 50% !important;
            width: 28px !important;
            height: 28px !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 6px !important;
            background: #ffffff !important;
            cursor: pointer !important;
            transform: translateY(-50%);
            text-decoration: none !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
        }

        .ui-datepicker .ui-datepicker-prev {
            left: 6px !important;
            right: auto !important;
        }

        .ui-datepicker .ui-datepicker-next {
            right: 6px !important;
            left: auto !important;
        }

        .ui-datepicker .ui-datepicker-prev span,
        .ui-datepicker .ui-datepicker-next span {
            display: none !important;
        }

        .ui-datepicker .ui-datepicker-prev::before,
        .ui-datepicker .ui-datepicker-next::before {
            font-size: 16px;
            font-weight: 700;
            line-height: 1;
            color: #0f172a;
            font-family: Arial, Helvetica, sans-serif;
        }

        .ui-datepicker .ui-datepicker-prev::before {
            content: '<';
        }

        .ui-datepicker .ui-datepicker-next::before {
            content: '>';
        }

        .ui-datepicker .ui-datepicker-prev:hover,
        .ui-datepicker .ui-datepicker-next:hover {
            background: #e2e8f0 !important;
        }

        .ui-datepicker .ui-datepicker-prev.ui-state-disabled,
        .ui-datepicker .ui-datepicker-next.ui-state-disabled {
            opacity: 0.4;
            cursor: default !important;
        }

        .ui-datepicker table {
            background: #ffffff !important;
            border-collapse: separate !important;
            width: 100% !important;
            margin: 0 !important;
        }

        .ui-datepicker th {
            color: #64748b !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            padding: 4px !important;
            background: transparent !important;
        }

        .ui-datepicker td {
            padding: 2px !important;
            background: transparent !important;
        }

        .ui-datepicker td span,
        .ui-datepicker td a {
            display: block !important;
            text-align: center !important;
            text-decoration: none !important;
            color: #0f172a !important;
            border: 0 !important;
            border-radius: 6px !important;
            padding: 6px !important;
            background: #ffffff !important;
        }

        .ui-datepicker td a:hover {
            background: #e2e8f0 !important;
            color: #0f172a !important;
        }

        .ui-datepicker td.ui-datepicker-today a,
        .ui-datepicker td.ui-datepicker-today span {
            background: #dbeafe !important;
            font-weight: 600 !important;
        }

        .ui-datepicker td.ui-datepicker-current-day a {
            background: #1565d8 !important;
            color: #ffffff !important;
        }

        .ui-datepicker td.ui-state-disabled span {
            color: #94a3b8 !important;
            background: #f8fafc !important;
        }

        /* Customer master Select2 */
#customer_master + .select2-container {
    width: 100% !important;
    min-width: 0 !important;
    max-width: 100% !important;
}

#customer_master + .select2-container .select2-selection--single {
    height: 38px !important;
    overflow: hidden;
    box-sizing: border-box;
}

#customer_master + .select2-container .select2-selection__rendered {
    display: block !important;
    max-width: 100%;
    overflow: hidden !important;
    white-space: nowrap !important;
    text-overflow: ellipsis !important;
    line-height: 36px !important;
}

#customer_master + .select2-container .select2-selection__arrow {
    height: 36px !important;
}
    </style>
</head>

<body>
    <div class="main-wrapper" id="mainWrapper">

        <!-- SIDEBAR -->
        <?php include('sidebar.php'); ?>

        <!-- CONTENT -->
        <div class="content">
            <div class="order-form-card" id="orderFormCard">
                <div class="order-form-grid" id="orderBookingForm">
                    <div class="form-group">
                        <label>Order Category <span class="text-danger">*</span></label>
                        <select class="form-control" id="orderCategory" readonly style="cursor: not-allowed;pointer-events: none;background-color: #ededed;">
                            <option value="1">Standard</option>
                            <?php /* Temp comment
 				<option value="">Select</option>
                            <?php
                            $getCateList = $obconn->prepare("SELECT id,order_category FROM tbl_vayu_order_category WHERE status=1");
                            $getCateList->execute();
                            while ($getList = $getCateList->fetch(PDO::FETCH_ASSOC)) {
                            ?>
                                <option value="<?php echo $getList['id']; ?>"><?php echo $getList['order_category']; ?></option>
                            <?php

                            } */ ?>

                        </select>
                    </div>
                    <div class="form-group">
                        <label>Area <span class="text-danger">*</span></label>
                        <?php
                        $rs = $obconn->prepare("SELECT * FROM area WHERE area_code IN('011','012','013','014','021','022','023','024','031','032','033','034','035','036','041','042','043','045','051','052','053','054','058')");
                        $rs->execute();
                        ?>
                        <select class="form-control" name="area" id="areaCode">
                            <option value="">Select Area</option>
                            <?php while ($rowArea = $rs->fetch(PDO::FETCH_ASSOC)) { ?>
                                <option value="<?php echo htmlspecialchars(trim($rowArea['area_code'])); ?>">
                                    <?php echo htmlspecialchars(trim($rowArea['area_desc'])); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>PO Number <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="pono" placeholder="PO Number" />
                    </div>
                    <div class="form-group delivery-date-group">
                        <label>Delivery Date <span class="text-danger">*</span> <span id="deliveryDateNote" class="delivery-date-note" aria-live="polite">
                                <i class="bi bi-info-circle" aria-hidden="true"></i>
                                Subject to availability
                            </span></label>
                        <input type="text" class="form-control" id="dDate" placeholder="Delivery Date" autocomplete="false" readonly/>

                    </div>
                    <input type="hidden" name="deliveryTerm" value="CIF" />
                    <!--<div class="form-group">
                        <label>Delivery Term <span class="text-danger">*</span></label>
                        <select class="form-control" id="deliveryTerm">
                            <option value="CIF">CIF</option>
                            
                            <option value="">Select</option>
                            <option value="ACP">EX-WORKS,FRIGHT BY ELGi</option>
                            <option value='CFR'>FREIGHT PAID - D/D AGST. C/C</option>
                            <option value='CIF'>FREIGHT PAID - D/D AGST. C/C</option>
                            <option value='CIP'>PAID - DOOR DELY CC ATTACHED</option>
                            <option value='CPT'>PAID-DOOR DELY REIM-FTL</option>
                            <option value='DAF'>PAID-DOOR DELY REIM CC ATTACHD</option>
                            <option value='DAP'>TOPAY DD WITHOUT CC FTL</option>
                            <option value='DAT'>FREIGHT PAID - GODOWN DELIVERY</option>
                            <option value='DDP'>TO PAY-D/D AGA CONSIGNEE COPY</option>
                            <option value='DDU'>PAID DOOR DELIVERY WITHOUT CC</option>
                            <option value='DEQ'>LOCAL DELIVERY-PARTY'S VEHICLE</option>
                            <option value="DES">PAID -DOOR DELIVERY FTL</option>
                            <option value='EXW'>TOPAY-DOOR DELIVERY BY COURIER</option>
                            <option value='FAS'>TO-PAY DOOR DELIVERY (FTL)</option>
                            <option value='FCA'>TOPAY - D/DELY ANGST C/C (LCV)</option>
                            <option value='FDY'>TOPAY-DOOR DELIVERY CC ATTACHE</option>
                            <option value='FOB'>TO PAY -DOOR DELIVERY (FDY)</option>
                            <option value='NPF'>DELIVERT AR NALLATIPALAYAM FAR</option>
                            <option value='RLY'>PAID - D/D AGNST C/COPY (LCV)</option>
                            
                        </select>
                    </div>-->
                    <div class="form-group">
                        <label>Payment Term <span class="text-danger">*</span></label>
                        <select class="form-control" id="paymentTerm" readonly style="cursor: not-allowed;pointer-events: none;background-color: #ededed;">
                            <option value="804">100% Advance</option>
                            <?php /*
                            <option value="">Select</option>
                            <?php
                            $getDeliveryList = $obconn->prepare("select distinct pay_code,pay_desc from spp_payterm_master where dpst='90092' and valid='Y' order by pay_desc");
                            $getDeliveryList->execute();
                            while ($getDList = $getDeliveryList->fetch(PDO::FETCH_ASSOC)) {
                            ?>
                                <option value="<?php echo $getDList['pay_code']; ?>"><?php echo $getDList['pay_desc']; ?></option>
                            <?php
                            } */
                            ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Transporter <span class="text-danger">*</span></label>
                        <select class="form-control" id="transporter">
                            <option value="">Select</option>
                            <?php
                            $rs = $obconn->prepare("select distinct a.trans_code,b.trans_name from dealercode_and_transportercode a,transporter_master b where a.trans_code=b.trans_code order by trans_name");
                            $rs->execute();
                            while ($qryExe = $rs->fetch(PDO::FETCH_ASSOC)) {
                                $tcode = $qryExe['trans_code'];
                                $tname = $qryExe['trans_name'];
                            ?>
                                <option value='<?php echo $tcode; ?>'><?php echo  ucwords(strtolower($tname));; ?></option>";
                            <?php
                            }
                            ?>
                            ?>
                        </select>
                    </div>

                    <div class="form-group d-none">
                        <label>Freight Amount</label>
                        <input type="text" placeholder="Freight Amount" id="fAmount" class="form-control" inputmode="decimal" />
                    </div>
                    <div class="form-group">
                        <label>Delivery Address <span class="text-danger">*</span></label>
                        <select class="form-control" id="deliveryAddressType" onchange="changeAddressType(this.value)">
                            <option value="1">Dealer</option>
                            <option value="2">End Customer</option>
                        </select>
                    </div>
                    <?php
                    if (in_array($_SESSION['role'], [3, 2], true)) {
                    ?>
                        <div class="form-group">
                            <input type="hidden" id="deliveryAddressType" />

                            <label>Dealer <span class="text-danger">*</span></label>
                            <div class="dealerList">
                                <select class="form-control" id="dealerlist">

                                </select>
                            </div>
                        </div>
                        <div id="dealerAddressDiv" class="is-visible">
                            <div class="form-group">
                                <label>Dealer Address <span class="text-danger">*</span></label>
                                <select class="form-control" id="customer_master">
                                    <option value="">Select</option>
                                </select>
                            </div>
                           
                        </div>
                    <?php
                    } else {
                    ?>

                        <div id="dealerAddressDiv" class="is-visible">
                            <div class="form-group">
                                <label>Dealer Address <span class="text-danger">*</span></label>
                                <select class="form-control" id="customer_master">
                                    <option value="">Select</option>
                                </select>
                            </div>
                         
                        </div>
                    <?php
                    }
                    ?>
                    <div id="endCustomerAddressDiv">
                        <div class="form-group order-end-customer-picker">
                            <label for="orderBookingEndCustomerSelect">Select Customer</label>
                            <div class="order-end-customer-picker__row">
                                <div class="order-end-customer-picker__field">
                                    <select class="form-control" id="orderBookingEndCustomerSelect"
                                        data-placeholder="Search customer" style="width:100%;">
                                        <option value=""></option>
                                    </select>
                                    <div id="orderBookingEndCustomerGstMsg" class="order-end-customer-gst-msg" hidden></div>
                                </div>
                                <div class="order-end-customer-picker__actions">
                                    <button type="button" class="btn btn-outline-dark btn-sm d-none"
                                        id="updateCustomerFromOrderBookingBtn" title="Update Customer Details">
                                        <i class="bi bi-pencil-square mr-1"></i> Update Customer Details
                                    </button>
                                    <?php if ($canAddCustomerMaster) { ?>
                                    <button type="button" class="btn btn-outline-dark btn-sm"
                                        id="addNewCustomerFromOrderBookingBtn" title="Add New Customer">
                                        <i class="bi bi-plus-lg"></i> Add New Customer
                                    </button>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>

                        <div class="form-group d-none">
                            <label>End Customer Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="endCustomerName" name="end_customer_name"
                                placeholder="Name" autocomplete="email">
                        </div>
                        <div class="form-group d-none">
                            <label>Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="endCustomerEmail" name="end_customer_email"
                                placeholder="Email" autocomplete="email">
                        </div>

                        <div class="form-group d-none">
                            <label>Street 1 <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="endCustomerStreet1" name="street_1"
                                placeholder="Street 1" maxlength="255">
                        </div>

                        <div class="form-group d-none">
                            <label>Street 2</label>
                            <input type="text" class="form-control" id="endCustomerStreet2" name="street_2"
                                placeholder="Street 2" maxlength="255">
                        </div>

                        <div class="form-group d-none">
                            <label>Pincode <span class="text-danger">*</span></label>
                            <select class="form-control" name="pincode" id="orderBookingPincodeSelect"
                                data-placeholder="Search pincode">
                                <option value=""></option>
                            </select>
                        </div>

                        <div class="form-group d-none">
                            <label>City <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="city" id="endCustomerCity"
                                placeholder="Auto-filled from pincode" maxlength="100" readonly>
                        </div>

                        <div class="form-group d-none">
                            <label>District <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="district" id="endCustomerDistrict"
                                placeholder="Auto-filled from pincode" maxlength="100" readonly>
                        </div>

                        <div class="form-group d-none">
                            <label>State <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="state" id="endCustomerState"
                                placeholder="Auto-filled from pincode" maxlength="100" readonly>
                            <input type="hidden" id="state_code" name="state_code" />
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Order Type <span class="text-danger">*</span></label>
                        <select class="form-control" name="orderType" id="orderType">
                            <option value=1>Units</option>
                            <option value=2>Spares</option>
                        </select>

                    </div>
                </div>
            </div>
            <div class="order-form-card" id="orderFormCard">
                <div class="order-form-grid order-form-grid--add-item">
                    <div class="form-group order-form-grid--add-item__product">
                        <label>Product <span class="text-danger">*</span></label>
                        <select class="custom-input" id="item" onchange="enableBtn()">
                            <option>Select a product</option>
                        </select>
                    </div>

                    <div class="form-group js-units-price-field">
                        <label>CLP - Customer List Price</label>
                        <input type="text" class="custom-input" id="clpPrice" readonly>
                    </div>

                    <div class="form-group js-units-price-field">
                        <label>Dealer Price <span class="text-danger">*</span></label>
                        <input type="text" class="custom-input" id="dealerPrice" placeholder="0.00" inputmode="decimal" autocomplete="off">
                        <div id="dealerPriceError" class="text-danger small mt-1" style="display:none;">Price should not be accepted.</div>
                    </div>

                    <input type="hidden" id="l1Price" value="">

                    <div class="form-group">
                        <label>Quantity <span class="text-danger">*</span></label>
                        <input type="number" class="custom-input" value="1" id="qty">
                    </div>

                    <div class="form-group">
                        <label id="unitPriceLabel">Unit Price (&#8377;)</label>
                        <input type="text" class="custom-input" id="unitPrice" readonly>
                    </div>
                </div>
                <div id="l2ApprovalNote" class="delivery-date-note" style="display:none;" role="status">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <span id="approvalLevelNoteText">This order will go for Level 1 approval.</span>
                </div>
                <div class="add-btn-wrapper">
                    <button type="button" class="add-item-btn" id="addItemBtn" disabled onclick="addItemToCart()">
                        <i class="bi bi-plus-lg"></i>
                        Add Item
                    </button>
                </div>
            </div>
            <!-- CART ITEM -->
            <div class="booking-card cart-section" id="divCartHeader">
                <div class="cart-section__header">
                    <div class="cart-section__title-wrap">
                        <div class="cart-section__title">
                            <i class="bi bi-cart3"></i>
                            <span>Cart Item(s)</span>
                        </div>
                        <span class="cart-section__badge" id="cartItemCountBadge">0</span>
                    </div>
                    <p class="cart-section__subtitle">Review quantities, gst, and totals before submitting your order.</p>
                </div>

                <div class="cart-section__body divCart"></div>

                <div class="cart-section__footer">
                    <div class="cart-section__loader" id="loader" style="display:none">
                        <img src="images/loader.gif" alt="Submitting order">
                        <span>Submitting order...</span>
                    </div>
                    <div class="cart-section__actions">
                        <button type="button" class="add-item-btn cart-submit-btn d-none" id="divbtnUpload1" style="display:none" onclick="submitCartApi()">
                            <i class="bi bi-cloud-arrow-up"></i> Submit Order Api
                        </button>
                        <button type="button" class="add-item-btn cart-submit-btn d-none" id="divbtnUpload" style="display:none" onclick="submitCart()">
                            <i class="bi bi-check2-circle"></i> Submit Order
                        </button>
                        <button type="button" class="add-item-btn cart-submit-btn" id="divbtnApproval" style="display:none" onclick="submitCartForApproval()">
                            <i class="bi bi-check2-circle"></i> Submit Order
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <div class="modal fade" id="priceBreakupModal" tabindex="-1" aria-labelledby="priceBreakupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable price-breakup-modal-dialog">
            <div class="modal-content price-breakup-modal">
                <div class="price-breakup-modal__header">
                    <div class="price-breakup-modal__title-wrap">
                        <span class="price-breakup-modal__icon" aria-hidden="true">
                            <i class="bi bi-receipt-cutoff"></i>
                        </span>
                        <div>
                            <h5 class="price-breakup-modal__title" id="priceBreakupModalLabel">Price Breakup</h5>
                            <p class="price-breakup-modal__subtitle" id="priceBreakupItemLabel">Loading price breakup...</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="price-breakup-modal__body">
                    <div class="price-breakup-card">
                        <div class="price-breakup-section">
                            <div class="price-breakup-section__head">
                                <i class="bi bi-tag"></i>
                                <span>Base Price</span>
                            </div>
                            <div class="price-breakup-row">
                                <span class="price-breakup-row__label">Total Price (Before GST)</span>
                                <span class="price-breakup-row__value" id="priceBreakupBeforeGst">N/A</span>
                            </div>
                        </div>

                        <div class="price-breakup-section">
                            <div class="price-breakup-section__head">
                                <i class="bi bi-percent"></i>
                                <span>GST Details</span>
                                <small>18% (9% CGST + 9% SGST)</small>
                            </div>
                            <div class="price-breakup-row">
                                <span class="price-breakup-row__label" id="priceBreakupCgstLabel">CGST (N/A)</span>
                                <span class="price-breakup-row__value" id="priceBreakupCgstAmount">N/A</span>
                            </div>
                            <div class="price-breakup-row">
                                <span class="price-breakup-row__label" id="priceBreakupSgstLabel">SGST (N/A)</span>
                                <span class="price-breakup-row__value" id="priceBreakupSgstAmount">N/A</span>
                            </div>
                        </div>

                        <div class="price-breakup-section price-breakup-section--freight">
                            <div class="price-breakup-section__head">
                                <i class="bi bi-truck"></i>
                                <span>Freight</span>
                                <small><?php echo $freightPercentage . '%' ?> of Total Price</small>
                            </div>
                            <div class="price-breakup-row">
                                <span class="price-breakup-row__label">Freight (<?php echo $freightPercentage . '%' ?>)</span>
                                <span class="price-breakup-row__value" id="priceBreakupFreightAmount">N/A</span>
                            </div>
                        </div>

                        <div class="price-breakup-total-box">
                            <div class="price-breakup-total-box__label">Grand Total</div>
                            <div class="price-breakup-total-box__value" id="priceBreakupTotal">N/A</div>
                        </div>
                    </div>
                </div>
                <div class="price-breakup-modal__footer d-none">
                    <button type="button" class="btn price-breakup-modal__close-btn" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <?php
    $customerModalRequireGst = true;
    include 'includes/installed_base_customer_modal.php';
    ?>
</body>

</html>
<?php include('script_js.php'); ?>
<script src="https://code.jquery.com/ui/1.14.2/jquery-ui.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/validate.js/0.13.1/validate.min.js"></script>
<script src="js/pincode_select2.js"></script>
<script src="js/customer_master_dealer_select2.js"></script>
<script src="js/installed_base_customer_modal.js"></script>
<script src="js/order_booking_end_customer.js"></script>
<script src="js/success_modal.js"></script>
<script>
    const endCustomerFieldIds = [
        'endCustomerEmail',
        'endCustomerStreet1',
        'endCustomerStreet2',
        'orderBookingPincodeSelect',
        'endCustomerCity',
        'endCustomerDistrict',
        'endCustomerState'
    ];

    function isValidEmailAddress(email) {
        const value = String(email || '').trim();
        if (!value) {
            return false;
        }
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
    }

    function setEndCustomerRequired(isRequired) {
        endCustomerFieldIds.forEach(function(fieldId) {
            const field = document.getElementById(fieldId);
            if (!field) {
                return;
            }

            if (isRequired) {
                field.setAttribute('required', 'required');
            } else {
                field.removeAttribute('required');
            }
        });
    }

    function changeAddressType(type) {
        type = String(type);
        if (type === '1') {
            $('#dealerAddressDiv').addClass('is-visible');
            $('#endCustomerAddressDiv').removeClass('is-visible');
            setEndCustomerRequired(false);
            return;
        }
        $('#dealerAddressDiv').removeClass('is-visible');
        $('#endCustomerAddressDiv').addClass('is-visible');
        setEndCustomerRequired(true);
    }

    $(document).ready(function() {
        $("#dDate").datepicker({
            dateFormat: "dd.mm.yy",
            minDate: 0,
            maxDate: 90,
            readonly: true,
            beforeShow: function (input, inst) {
                setTimeout(function () {
                    if (inst && inst.dpDiv) {
                        inst.dpDiv.css({
                            zIndex: 3000,
                            background: '#ffffff'
                        });
                    }
                }, 0);
            }
        });

    
        setTimeout(function() {
            $(".alert-info").hide();
        }, 4000);
        getItems();
        itemLoads();
        $("#deliveryTerm").select2({});
        $("#paymentTerm_temp").select2({}); // Temp comment
        $("#transporter").select2({});
        $("#areaCode").select2({});
        $("#orderCategory_temp").select2({}); // Temp comment
        $('#item').select2({
            placeholder: 'Search Item',
            allowClear: true,
            width: '100%',
            // minimumInputLength: 2,
            ajax: {
                url: 'orderRequest.php',
                type: 'POST',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        action: 'searchItems',
                        search: params.term,
                        ordertype: $('#orderType').val()
                    };
                },
                processResults: function(data) {
                    return {
                        results: data
                    };
                },
                cache: true
            }
        });

        $("#dealerPrice").on("input", function() {
            let value = $(this).val();

            // Allow only numbers and one decimal point
            value = value.replace(/[^0-9.]/g, '');

            // Prevent multiple decimal points
            let parts = value.split('.');
            if (parts.length > 2) {
                value = parts[0] + '.' + parts.slice(1).join('');
            }

            $(this).val(value);
            updateUnitPrice();
            validateDealerPriceAgainstL2();
        });
        $("#dealerPrice").on("blur", function() {
            let value = parseFloat($(this).val());

            if (!isNaN(value)) {
                $(this).val(value.toFixed(2));
            }
            updateUnitPrice();
            validateDealerPriceAgainstL2();
        });
        $("#qty").on("input change", function() {
            updateUnitPrice();
            if (isSparesOrderType()) {
                validateSparesAddItem();
            }
        });

        $("#orderType").on("change", function() {
            var selected = String($(this).val() || '');
            var cartRow = document.querySelector('#cartTable tbody tr.cart-item-row');
            var cartType = cartRow ? String(cartRow.getAttribute('data-order-type') || '') : '';
            if (cartType && cartType !== selected) {
                $(this).val(cartType);
                alert('Items with different order types cannot be added to the same cart. Please clear the cart or use the existing order type.');
                syncOrderTypeProductUi();
                return;
            }
            $("#item").val(null).trigger("change");
            clearProductPrices();
            syncOrderTypeProductUi();
        });

        syncOrderTypeProductUi();

        $('#customer_master').select2({
            width: '100%',
            placeholder: 'Search Customer',
            allowClear: true,
            ajax: {
                url: 'orderRequest.php',
                type: 'POST',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        action: 'customer_master',
                        dealer: $("#dealerlist").val(),
                        search: params.term
                    };
                },
                processResults: function(data) {
                    return {
                        results: data
                    };
                },
                cache: true
            }
        });

        function setDealerFullAddress(address) {
            $('#dealerFullAddress').val(address || '');
        }

        $('#customer_master').on('select2:select', function(e) {
            var selected = e.params && e.params.data ? e.params.data : null;
            setDealerFullAddress(selected && selected.address ? selected.address : '');
        });
        $('#customer_master').on('select2:clear change', function() {
            if (!$(this).val()) {
                setDealerFullAddress('');
            }
        });

        initPincodeSelect2('orderBookingForm', 'orderBookingPincodeSelect');
        if (typeof initOrderBookingEndCustomerCustomerUi === 'function') {
            initOrderBookingEndCustomerCustomerUi();
        }
        changeAddressType($('#deliveryAddressType').val() || '1');

        // Manual Freight Amount field   separate from per-line 4% freight calculation
        $('#fAmount').on('input', function() {
            sanitizeFreightInput(this);
        });
        getDealerList();

        $('#item').on('select2:select', function(e) {
            enableBtn();
        });

    });

    function sanitizeFreightInput(input) {
        if (!input) {
            return;
        }

        let value = String(input.value || '').replace(/[^0-9.]/g, '');
        const dotIndex = value.indexOf('.');

        if (dotIndex !== -1) {
            value = value.slice(0, dotIndex + 1) + value.slice(dotIndex + 1).replace(/\./g, '');
        }

        input.value = value;
    }

    function formatCatalogPrice(value) {
        var parsed = parseFloat(value);
        return isNaN(parsed) ? '' : parsed.toFixed(2);
    }

    function getCatalogClpPrice() {
        var prices = window.currentProductPrices || {};
        var clp = parseFloat(prices.clp);
        return isNaN(clp) ? 0 : clp;
    }

    function getCatalogL1Price() {
        var prices = window.currentProductPrices || {};
        var l1 = parseFloat(prices.level_1);
        if (isNaN(l1) || l1 <= 0) {
            l1 = parseFloat($("#l1Price").val());
        }
        return isNaN(l1) ? 0 : l1;
    }

    function getCatalogL2Price() {
        var prices = window.currentProductPrices || {};
        var l2 = parseFloat(prices.level_2);
        return isNaN(l2) ? 0 : l2;
    }

    function isSparesOrderType() {
        return String($("#orderType").val() || '') === '2';
    }

    function cartIsSparesOrder() {
        var row = document.querySelector('#cartTable tbody tr.cart-item-row');
        if (!row) {
            return isSparesOrderType();
        }
        return String(row.getAttribute('data-order-type') || '') === '2';
    }

    function syncOrderTypeProductUi() {
        var spares = isSparesOrderType();
        var grid = document.querySelector('.order-form-grid--add-item');
        if (grid) {
            grid.classList.toggle('is-spares', spares);
        }
        if (spares) {
            var err = document.getElementById('dealerPriceError');
            if (err) {
                err.style.display = 'none';
            }
            var note = document.getElementById('l2ApprovalNote');
            if (note) {
                note.style.display = 'none';
            }
            updateUnitPrice();
            validateSparesAddItem();
        } else {
            updateUnitPrice();
            validateDealerPriceAgainstL2();
        }
        updateCartSubmitButtonLabel();
    }

    function validateSparesAddItem() {
        var item = ($("#item").val() || '').trim();
        var hasItem = item && item !== 'Select a product';
        var clp = getCatalogClpPrice();
        if (clp <= 0) {
            clp = parseFloat($("#clpPrice").val());
        }
        var qty = parseFloat($("#qty").val());
        var hasClp = !isNaN(clp) && clp > 0;
        var hasQty = !isNaN(qty) && qty > 0;
        setAddItemEnabled(hasItem && hasClp && hasQty);
        return hasClp;
    }

    function isDealerPriceZeroOrNegative(dealerPrice) {
        return !isNaN(dealerPrice) && dealerPrice <= 0;
    }

    function isDealerPriceAboveClp(dealerPrice) {
        var clp = getCatalogClpPrice();
        if (clp <= 0 || isNaN(dealerPrice)) {
            return false;
        }
        return dealerPrice > clp;
    }

    function isDealerPriceBelowL2(dealerPrice) {
        var l2 = getCatalogL2Price();
        if (isNaN(dealerPrice) || l2 <= 0) {
            return false;
        }
        return dealerPrice < l2;
    }

    function isDealerPriceRejected(dealerPrice) {
        return isDealerPriceZeroOrNegative(dealerPrice)
            || isDealerPriceAboveClp(dealerPrice)
            || isDealerPriceBelowL2(dealerPrice);
    }

    function isL2ApprovalRequiredForDealerPrice(dealerPrice) {
        var l1 = getCatalogL1Price();
        if (isNaN(dealerPrice) || l1 <= 0) {
            return false;
        }
        return dealerPrice < l1;
    }

    function updateL2ApprovalNote() {
        var note = document.getElementById('l2ApprovalNote');
        if (note) {
            note.style.display = 'none';
        }
    }

    function setAddItemEnabled(enabled) {
        var btn = document.getElementById('addItemBtn');
        if (btn) {
            btn.disabled = !enabled;
        }
    }

    function validateDealerPriceAgainstL2() {
        if (isSparesOrderType()) {
            var err = document.getElementById('dealerPriceError');
            if (err) {
                err.style.display = 'none';
            }
            return validateSparesAddItem();
        }
        var raw = ($("#dealerPrice").val() || '').trim();
        var dealer = parseFloat(raw);
        var invalid = isDealerPriceRejected(dealer);
        var err = document.getElementById('dealerPriceError');
        if (err) {
            err.style.display = invalid ? 'block' : 'none';
        }
        var item = ($("#item").val() || '').trim();
        var hasItem = item && item !== 'Select a product';
        var hasValidPrice = raw !== '' && !isNaN(dealer) && !invalid;
        setAddItemEnabled(hasItem && hasValidPrice);
        updateL2ApprovalNote();
        return !invalid;
    }

    function updateUnitPrice() {
        if (isSparesOrderType()) {
            var clp = parseFloat($("#clpPrice").val());
            var qty = parseFloat($("#qty").val());
            if (isNaN(clp) || clp <= 0 || isNaN(qty) || qty < 0) {
                $("#unitPrice").val("");
                return;
            }
            $("#unitPrice").val((qty * clp).toFixed(2));
            return;
        }
        var dealer = parseFloat($("#dealerPrice").val());
        var qty = parseFloat($("#qty").val());
        if (isNaN(dealer) || isNaN(qty) || qty < 0) {
            $("#unitPrice").val("");
            return;
        }
        $("#unitPrice").val((dealer * qty).toFixed(2));
    }

    function clearProductPrices() {
        $("#clpPrice").val("");
        $("#dealerPrice").val("");
        $("#l1Price").val("");
        $("#unitPrice").val("");
        window.currentProductPrices = null;
        var err = document.getElementById('dealerPriceError');
        if (err) {
            err.style.display = 'none';
        }
        var note = document.getElementById('l2ApprovalNote');
        if (note) {
            note.style.display = 'none';
        }
    }

    function fillProductPrices(prices) {
        prices = prices || {};
        var clp = parseFloat(prices.clp);
        var l1 = parseFloat(prices.level_1);
        var dealer = l1;

        $("#clpPrice").val(formatCatalogPrice(clp));
        $("#l1Price").val(formatCatalogPrice(l1));

        if (isNaN(dealer) || dealer <= 0) {
            dealer = clp;
        }
        $("#dealerPrice").val(formatCatalogPrice(dealer));
        updateUnitPrice();
        if (isSparesOrderType()) {
            validateSparesAddItem();
            return;
        }
        validateDealerPriceAgainstL2();
    }

    function enableBtn() {
        $(".add-item-btn").prop("disabled", false);
        var item = ($("#item").val() || '').trim();
        var orderType = $("#orderType").val();
        var type = "getPrice";
        if (!item || item === 'Select a product') {
            clearProductPrices();
            if (isSparesOrderType()) {
                validateSparesAddItem();
            }
            return;
        }
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: {
                item: item,
                orderType: orderType,
                action: type
            },
            dataType: "JSON",
            success: function(res) {
                if (res.status == true) {
                    window.currentProductPrices = res.prices || null;
                    fillProductPrices(window.currentProductPrices);
                } else {
                    clearProductPrices();
                    alert(res.message);
                }
            },
            error: function(xhr, status, error) {
                alert('Request failed');
            }
        });
    }

    function addItemToCart() {
        var item = $("#item").val().trim();
        var qty = $("#qty").val().trim();
        var spares = isSparesOrderType();
        var price = spares ? $("#clpPrice").val().trim() : $("#dealerPrice").val().trim();
        var orderType = $("#orderType").val();


        const fields = [{
                value: item,
                message: "Please select an item"
            },
            {
                value: qty,
                message: "Please enter a quantity"
            },
            {
                value: price,
                message: spares ? "Please select a product with a valid CLP" : "Please enter a dealer price"
            },
            {
                value: orderType,
                message: "Please select a order type"
            }
        ];

        for (const field of fields) {
            if (!field.value) {
                alert(field.message);
                return;
            }
        }

        if (qty == 0) {
            alert("Please check the quantity");
            return;
        }

        if (spares) {
            if (!validateSparesAddItem()) {
                return;
            }
        } else if (!validateDealerPriceAgainstL2()) {
            return;
        }

        data = {
            item: item,
            qty: qty,
            price: price,
            orderType: orderType,
            action: "addItem"
        };
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: data,
            dataType: "JSON",
            success: function(res) {
                if (res == '1') {
                    alert('Item Added Successfully');
                    getItems();
                    clearProductPrices();
                    $("#item").val("").trigger("change");

                } else if (res == '0') {
                    alert('Unable to Add Item');

                } else {
                    if (res === 'Price should not be accepted.') {
                        validateDealerPriceAgainstL2();
                        return;
                    }
                    alert(res);
                    console.error(res);
                }
            },
            error: function(xhr, status, error) {

                console.error('Status:', status);
                console.error('Error:', error);
                console.error('Response:', xhr.responseText);

                alert('AJAX request failed');
            }
        });
    }

    function getDealerList() {
        $('#dealerlist').select2({
            placeholder: 'Search Dealer',
            allowClear: true,
            ajax: {
                url: 'orderRequest.php',
                type: 'POST',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        action: 'search_dealer',
                        search: params.term
                    };
                },
                processResults: function(data) {
                    return {
                        results: data
                    };
                },
                cache: true
            }
        });

    }

    function getItems() {
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: {
                action: "getCartItems",
                orderCategory: ($('#orderCategory').val() || '').trim()
            },
            dataType: "HTML",
            success: function(response) {
                $(".divCart").html(response);
                var tCount = $("#cartTable > tbody > tr.cart-item-row").length;
                var badge = document.getElementById('cartItemCountBadge');
                if (badge) {
                    badge.textContent = String(tCount);
                    badge.classList.toggle('is-empty', tCount === 0);
                }
                var cartRow = document.querySelector('#cartTable tbody tr.cart-item-row');
                var cartType = cartRow ? String(cartRow.getAttribute('data-order-type') || '') : '';
                if (cartType && $("#orderType").val() !== cartType) {
                    $("#orderType").val(cartType);
                }
                syncOrderTypeProductUi();
                (tCount > 0) ? setCartActionButtonsVisible(true) : setCartActionButtonsVisible(false);
                $("#divCartHeader").show();
                recalculateCartSummaryFromDom();
            }
        });
    }


    function itemLoads() {
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',

            data: {
                action: "itemSync"
            },
            async: true,
            success: function(response) {
                console.log('Background sync started');
            }
        });
    }

    function deleteCartItem(id) {
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: {
                action: "deleteItem",
                id: id
            },
            dataType: "json",
            success: function() {
                getItems();
            }
        });
    }

    let priceBreakupModalInstance = null;
    let orderPriceBreakupCache = null;
    let priceBreakupMode = null;

    function getPriceBreakupModal() {
        const modalEl = document.getElementById('priceBreakupModal');
        if (!modalEl) {
            return null;
        }

        if (!priceBreakupModalInstance) {
            priceBreakupModalInstance = new bootstrap.Modal(modalEl);
        }

        return priceBreakupModalInstance;
    }

    function setPriceBreakupValue(elementId, value) {
        const element = document.getElementById(elementId);
        if (element) {
            element.textContent = value || 'N/A';
        }
    }

    function parseBreakupAmount(value) {
        if (value === null || value === undefined || value === '') {
            return 0;
        }

        const parsed = parseFloat(String(value).replace(/[^0-9.-]/g, ''));
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function formatCartAmount(amount) {
        const value = Number.isFinite(amount) ? amount : 0;
        return value.toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function formatCartRupee(amount) {
        return formatCartAmount(amount);
    }
    const freightPercentage = 4;

    function computeCartLineAmounts(unitPrice, qty) {
        const totalPrice = Math.round(unitPrice * qty * 100) / 100;
        const freight = Math.round((totalPrice * freightPercentage) / 100 * 100) / 100;
        const cgst = Math.round(totalPrice * 0.09 * 100) / 100;
        const sgst = Math.round(totalPrice * 0.09 * 100) / 100;
        const gst = Math.round((cgst + sgst) * 100) / 100;
        const totalAmount = Math.round((totalPrice + gst + freight) * 100) / 100;

        return {
            totalPrice: totalPrice,
            freight: freight,
            cgst: cgst,
            sgst: sgst,
            gst: gst,
            totalAmount: totalAmount
        };
    }

    function renderCartGstBreakdown(cartId, cgst, sgst, totalGst) {
        const gstEl = document.getElementById('idGst' + cartId);
        if (!gstEl) {
            return;
        }

        const gstTotal = Number.isFinite(totalGst) ?
            totalGst :
            Math.round((cgst + sgst) * 100) / 100;

        gstEl.innerHTML = '' +
            '<div class="cart-gst-breakdown">' +
            '<span class="cart-gst-line cart-gst-line--total"> ' + formatCartAmount(gstTotal) + '</span>' +
            '</div>';
    }

    function setCartSummaryValue(elementId, amount, dataAttribute) {
        const element = document.getElementById(elementId);
        if (!element) {
            return;
        }

        element.textContent = formatCartAmount(amount);
        if (dataAttribute) {
            element.setAttribute(dataAttribute, String(amount));
        }
    }

    function getCartSummaryAmount(elementId, dataAttribute) {
        const element = document.getElementById(elementId);
        if (!element) {
            return 0;
        }

        const raw = element.getAttribute(dataAttribute);
        const parsed = parseFloat(raw);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function getCartTotalPriceSum() {
        return getCartSummaryAmount('cartTotalPrice', 'data-cart-total-price');
    }

    function getCartTotalGstSum() {
        return getCartSummaryAmount('cartTotalGst', 'data-cart-total-gst');
    }

    function getCartTotalAmountSum() {
        return getCartSummaryAmount('cartTotalAmount', 'data-cart-total-amount');
    }

    function recalculateCartSummaryFromDom() {
        let totalPrice = 0;
        let totalGst = 0;
        let totalFreight = 0;
        let totalAmount = 0;

        document.querySelectorAll('.cart-item-row').forEach(function(row) {
            const cartId = row.getAttribute('data-cart-id');
            const unitPrice = parseFloat(row.getAttribute('data-unit-price') || '0');
            const qtyInput = document.getElementById('idQty' + cartId);
            const qty = parseFloat((qtyInput && qtyInput.value) || '0');

            if (!Number.isFinite(unitPrice) || !Number.isFinite(qty) || qty <= 0) {
                return;
            }

            const amounts = computeCartLineAmounts(unitPrice, qty);
            totalPrice += amounts.totalPrice;
            totalGst += amounts.gst;
            totalFreight += amounts.freight;
            totalAmount += amounts.totalAmount;
        });

        setCartSummaryValue('cartTotalPrice', Math.round(totalPrice * 100) / 100, 'data-cart-total-price');
        setCartSummaryValue('cartTotalGst', Math.round(totalGst * 100) / 100, 'data-cart-total-gst');
        setCartSummaryValue('cartTotalFreight', Math.round(totalFreight * 100) / 100, 'data-cart-total-freight');
        setCartSummaryValue('cartTotalAmount', Math.round(totalAmount * 100) / 100, 'data-cart-total-amount');
    }

    function recalculateCartLine(cartId) {
        const row = document.querySelector('.cart-item-row[data-cart-id="' + cartId + '"]');
        if (!row) {
            return;
        }

        const unitPrice = parseFloat(row.getAttribute('data-unit-price') || '0');
        const qtyInput = document.getElementById('idQty' + cartId);
        const qty = parseFloat((qtyInput && qtyInput.value) || '0');

        if (!Number.isFinite(unitPrice) || !Number.isFinite(qty) || qty <= 0) {
            return;
        }

        const amounts = computeCartLineAmounts(unitPrice, qty);
        const lineTotalEl = document.getElementById('idLineTotalPrice' + cartId);
        const freightEl = document.getElementById('idFreight' + cartId);
        const totalEl = document.getElementById('idTotal' + cartId);

        if (lineTotalEl) {
            lineTotalEl.textContent = formatCartAmount(amounts.totalPrice);
        }

        renderCartGstBreakdown(cartId, amounts.cgst, amounts.sgst, amounts.gst);

        if (freightEl) {
            freightEl.textContent = formatCartAmount(amounts.freight);
        }

        if (totalEl) {
            totalEl.textContent = formatCartAmount(amounts.totalAmount);
        }

        recalculateCartSummaryFromDom();
    }

    function getCartItemsTotal() {
        return getCartTotalAmountSum();
    }

    function formatRupeeAmount(amount) {
        const value = Number.isFinite(amount) ? amount : 0;
        return value.toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function setPriceBreakupLoading(isLoading) {
        const modal = document.querySelector('.price-breakup-modal');
        if (modal) {
            modal.classList.toggle('is-loading', !!isLoading);
        }
    }

    function applyOrderPriceBreakupDisplay(res) {
        if (!res) {
            return;
        }

        const itemCount = parseInt(res.item_count, 10) || 0;
        const itemLabel = itemCount > 0 ?
            'Order total (' + itemCount + ' cart item' + (itemCount === 1 ? '' : 's') + ')' :
            'Order total (all cart items)';

        setPriceBreakupValue('priceBreakupItemLabel', itemLabel);
        setPriceBreakupValue('priceBreakupBeforeGst', res.price_before_gst);
        setPriceBreakupValue('priceBreakupCgstLabel', 'CGST (' + (res.cgst_percent || 'N/A') + ')');
        setPriceBreakupValue('priceBreakupCgstAmount', res.cgst_amount);
        setPriceBreakupValue('priceBreakupSgstLabel', 'SGST (' + (res.sgst_percent || 'N/A') + ')');
        setPriceBreakupValue('priceBreakupSgstAmount', res.sgst_amount);
        setPriceBreakupValue('priceBreakupFreightAmount', res.freight_amount);
        setPriceBreakupValue('priceBreakupTotal', res.total_price);
    }

    function refreshOrderPriceBreakupIfOpen() {
        const modalEl = document.getElementById('priceBreakupModal');
        if (!modalEl || !modalEl.classList.contains('show')) {
            return;
        }

        if (priceBreakupMode !== 'order' || !orderPriceBreakupCache) {
            return;
        }

        applyOrderPriceBreakupDisplay(orderPriceBreakupCache);
    }

    function openPriceBreakup(cartId) {
        priceBreakupMode = 'item';
        orderPriceBreakupCache = null;
        loadPriceBreakupModal({
            action: 'getCartPriceBreakup',
            id: cartId,
            itemLabel: 'Loading price breakup...'
        });
    }

    function openOrderPriceBreakup() {
        priceBreakupMode = 'order';
        loadPriceBreakupModal({
            action: 'getCartOrderPriceBreakup',
            itemLabel: 'Loading order price breakup...'
        });
    }

    function loadPriceBreakupModal(options) {
        const modal = getPriceBreakupModal();
        if (!modal) {
            return;
        }

        setPriceBreakupValue('priceBreakupItemLabel', options.itemLabel || 'Loading price breakup...');
        setPriceBreakupValue('priceBreakupBeforeGst', 'N/A');
        setPriceBreakupValue('priceBreakupCgstLabel', 'CGST (N/A)');
        setPriceBreakupValue('priceBreakupCgstAmount', 'N/A');
        setPriceBreakupValue('priceBreakupSgstLabel', 'SGST (N/A)');
        setPriceBreakupValue('priceBreakupSgstAmount', 'N/A');
        setPriceBreakupValue('priceBreakupFreightAmount', 'N/A');
        setPriceBreakupValue('priceBreakupTotal', 'N/A');
        setPriceBreakupLoading(true);
        modal.show();

        const requestData = {
            action: options.action,
            orderCategory: ($('#orderCategory').val() || '').trim()
        };

        if (options.id) {
            requestData.id = options.id;
        }

        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: requestData,
            dataType: 'json',
            success: function(res) {
                setPriceBreakupLoading(false);

                if (!res || !res.status) {
                    alert((res && res.message) ? res.message : 'Unable to fetch price breakup.');
                    modal.hide();
                    return;
                }

                if (options.action === 'getCartOrderPriceBreakup') {
                    orderPriceBreakupCache = res;
                    applyOrderPriceBreakupDisplay(res);
                    return;
                }

                orderPriceBreakupCache = null;
                const itemLabel = [res.item_code, res.item_name].filter(Boolean).join(' - ') || 'Cart item';
                setPriceBreakupValue('priceBreakupItemLabel', itemLabel);
                setPriceBreakupValue('priceBreakupBeforeGst', res.price_before_gst);
                setPriceBreakupValue('priceBreakupCgstLabel', 'CGST (' + (res.cgst_percent || 'N/A') + ')');
                setPriceBreakupValue('priceBreakupCgstAmount', res.cgst_amount);
                setPriceBreakupValue('priceBreakupSgstLabel', 'SGST (' + (res.sgst_percent || 'N/A') + ')');
                setPriceBreakupValue('priceBreakupSgstAmount', res.sgst_amount);
                setPriceBreakupValue('priceBreakupFreightAmount', res.freight_amount);
                setPriceBreakupValue('priceBreakupTotal', res.total_price);
            },
            error: function() {
                setPriceBreakupLoading(false);
                alert('Unable to fetch price breakup.');
                modal.hide();
            }
        });
    }

    function updatePrice(id) {
        var qty = $("#idQty" + id).val();
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: {
                action: "updatePrice",
                id: id,
                qty: qty
            },
            dataType: "json",
            success: function() {
                getItems();
            }
        });
    }

    // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
    function getCartApprovalSubmitBlockMessage() {
        const pending = [];
        const rejected = [];

        document.querySelectorAll('#cartTable tbody tr.cart-item-row').forEach(function(row) {
            const priceType = (row.getAttribute('data-price-type') || 'clp').toLowerCase();
            if (priceType !== 'level_1' && priceType !== 'level_2') {
                return;
            }

            const status = (row.getAttribute('data-approval-status') || 'pending').toLowerCase();
            if (status === 'approved') {
                return;
            }

            const itemCode = (row.getAttribute('data-item-code') || '').trim() || 'Unknown item';
            const levelLabel = priceType === 'level_2' ? 'Level 2 Approval' : 'Level 1 Approval';
            const entry = itemCode + ' (' + levelLabel + ')';

            if (status === 'rejected') {
                rejected.push(entry);
            } else {
                pending.push(entry);
            }
        });

        const messages = [];
        if (pending.length) {
            messages.push('Cannot submit the order. Pending approval: ' + pending.join(', ') + '. Please wait for approval or remove rejected items before submitting.');
        }
        if (rejected.length) {
            messages.push('Cannot submit the order. Rejected: ' + rejected.join(', ') + '. Please wait for approval or remove rejected items before submitting.');
        }

        return messages.join('\n');
    }

    function blockSubmitIfCartApprovalPending() {
        const message = getCartApprovalSubmitBlockMessage();
        if (message) {
            alert(message);
            return true;
        }
        return false;
    }

    function blockSubmitIfCustomerGstMissing() {
        if (typeof orderBookingEndCustomerGstBlockMessage !== 'function') {
            return false;
        }

        const message = orderBookingEndCustomerGstBlockMessage();
        if (!message) {
            return false;
        }

        alert(message);
        $("#loader").hide();
        setCartActionButtonsVisible(true);
        return true;
    }

    function cartHasApprovalPriceItems() {
        if (cartIsSparesOrder()) {
            return false;
        }
        return document.querySelectorAll('#cartTable tbody tr.cart-item-row').length > 0;
    }

    function updateCartSubmitButtonLabel() {
        const needsApproval = cartHasApprovalPriceItems();
        const $btn = $("#divbtnApproval");
        $btn.html(needsApproval
            ? '<i class="bi bi-check2-square"></i> Submit for Approval'
            : '<i class="bi bi-check2-circle"></i> Submit Order');
    }

    function setCartActionButtonsVisible(visible) {
        $("#divbtnUpload").hide();
        $("#divbtnUpload1").hide();
        if (visible) {
            updateCartSubmitButtonLabel();
            $("#divbtnApproval").show();
        } else {
            $("#divbtnApproval").hide();
        }
    }

    function submitCart() {
        if (blockSubmitIfCartApprovalPending()) {
            return;
        }
        $("#loader").show();
        setCartActionButtonsVisible(false);
        var dpst = $("#dpst").val().trim();
        var orderCategory = $("#orderCategory").val().trim();
        var addressCode = $("#customer_master").val().trim();
        //var deliveryTerm = $("#deliveryTerm").val().trim();
        var paymentTerm = $("#paymentTerm").val().trim();
        var transporter = $("#transporter").val().trim();
        var fAmount = $("#fAmount").val().trim();
        var area = ($("#areaCode").val() || "").trim();
        var ddate = $("#dDate").val().trim();
        var pono = $("#pono").val().trim();
        const fields = [{
                value: dpst,
                message: "Please enter a dpst"
            },
            {
                value: orderCategory,
                message: "Please select a order category"
            },
            /*{
                value: deliveryTerm,
                message: "Please select a delivery term"
            },*/
            {
                value: paymentTerm,
                message: "Please select a payment term"
            },
            {
                value: transporter,
                message: "Please select a transporter"
            },
            {
                value: area,
                message: "Please select area"
            },
            {
                value: ddate,
                message: "Please select delivery date"
            },
            {
                value: pono,
                message: "Please enter PO - Number"
            },
        ];

        // Added validation 01-07-26
        const deliveryAddressType = $("#deliveryAddressType").val();

        // Added validation 01-07-26
        if (deliveryAddressType == "1") {
            fields.push({
                value: addressCode,
                message: "Please select an address"
            });
        } else {
            fields.push({
                value: $("#endCustomerName").val().trim(),
                message: "Please enter name"
            }, {
                value: $("#endCustomerEmail").val().trim(),
                message: "Please enter email"
            }, {
                value: $("#endCustomerStreet1").val(),
                message: "Please enter street 1"
            }, {
                value: $("#orderBookingPincodeSelect").val(),
                message: "Please select pincode"
            }, {
                value: $("#endCustomerCity").val(),
                message: "Please enter city"
            }, {
                value: $("#endCustomerDistrict").val(),
                message: "Please enter district"
            }, {
                value: $("#endCustomerState").val(),
                message: "Please enter state"
            });
        }
        // END ADDRESS VALIDATION 01-07-26  

        for (const field of fields) {
            if (!field.value) {
                alert(field.message);
                $("#loader").hide();
                setCartActionButtonsVisible(true);
                return;
            }
        }

        if (deliveryAddressType == "2") {
            const endCustomerEmail = $("#endCustomerEmail").val().trim();
            if (!isValidEmailAddress(endCustomerEmail)) {
                alert("Please enter a valid email address");
                $("#endCustomerEmail").focus();
                return;
            }
        }

        if (blockSubmitIfCustomerGstMissing()) {
            return;
        }

        data = {
            dpst: dpst,
            orderCategory: orderCategory,
            addressCode: addressCode,
            //deliveryTerm: deliveryTerm,
            paymentTerm: paymentTerm,
            transporter: transporter,
            freightAmount: fAmount,
            area: area,
            pono: pono,
            ddate: ddate,
            deliveryAddressType: deliveryAddressType,
            action: "submitCart"
        };

        if (deliveryAddressType == "2") {
            data.end_customer_name = $("#endCustomerName").val().trim();
            data.end_customer_email = $("#endCustomerEmail").val().trim();
            data.street_1 = $("#endCustomerStreet1").val().trim();
            data.street_2 = $("#endCustomerStreet2").val().trim();
            data.pincode = ($("#orderBookingPincodeSelect").val() || "").trim();
            data.city = $("#endCustomerCity").val().trim();
            data.district = $("#endCustomerDistrict").val().trim();
            data.state = $("#endCustomerState").val().trim();
            data.customer_id = ($("#orderBookingEndCustomerSelect").val() || "").trim();
        }
        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: data,
            dataType: "json",
            success: function(res) {
                if (res.status == "success") {
                    $("#loader").hide();
                    setCartActionButtonsVisible(true);
                    getItems();
                    $("#orderCategory").val("").trigger("change");
                    $("#customer_master").val("").trigger("change");
                    if (typeof resetOrderBookingEndCustomerSelect2 === 'function') {
                        resetOrderBookingEndCustomerSelect2();
                    }
                    //$("#deliveryTerm").val("").trigger("change");
                    $("#paymentTerm").val("").trigger("change");
                    $("#transporter").val("").trigger("change");
                    $("#fAmount").val("");
                    // Modern success popup (reusable); redirect after the user closes it
                    SuccessModal.show({
                        title: 'Order Created Successfully',
                        message: 'Your order has been created successfully.',
                        status: res.order_no,
                        onClose: function() {
                            window.location.href = "recent_orders.php?order_no=" + res.order_no;
                        }
                    });
                } else {
                    $("#loader").hide();
                    setCartActionButtonsVisible(true);
                    alert((res && res.message) ? res.message : "Error in placing order ! Please contact IT");
                }
            }
        });
    }

    function submitCartApi() {
        if (blockSubmitIfCartApprovalPending()) {
            return;
        }
        $("#loader").show();
        setCartActionButtonsVisible(false);
        var orderCategory = $("#orderCategory").val().trim();
        var addressCode = $("#customer_master").val().trim();
        //var deliveryTerm = $("#deliveryTerm").val().trim();
        var paymentTerm = $("#paymentTerm").val().trim();
        var transporter = $("#transporter").val().trim();
        var fAmount = $("#fAmount").val().trim();
        var area = ($("#areaCode").val() || "").trim();

        var ddate = $("#dDate").val().trim();
        var pono = $("#pono").val().trim();
        var orderType = $("#orderType").val().trim();
        const fields = [{
                value: orderCategory,
                message: "Please select a order category"
            },
            /*{
                value: deliveryTerm,
                message: "Please select a delivery term"
            },*/
            {
                value: paymentTerm,
                message: "Please select a payment term"
            },
            {
                value: transporter,
                message: "Please select a transporter"
            },
            {
                value: area,
                message: "Please select area"
            },
            {
                value: ddate,
                message: "Please select delivery date"
            },
            {
                value: pono,
                message: "Please enter PO Number"
            },
            {
                value: orderType,
                message: "Please select ordertype"
            },
        ];

        const deliveryAddressType = $("#deliveryAddressType").val();

        // Added validation 01-07-26
        if (deliveryAddressType == "1") {
            fields.push({
                value: addressCode,
                message: "Please select an address"
            });
        } else {
            fields.push({
                value: $("#endCustomerName").val().trim(),
                message: "Please enter name"
            }, {
                value: $("#endCustomerEmail").val().trim(),
                message: "Please enter email"
            }, {
                value: $("#endCustomerStreet1").val(),
                message: "Please enter street 1"
            }, {
                value: $("#orderBookingPincodeSelect").val(),
                message: "Please select pincode"
            }, {
                value: $("#endCustomerCity").val(),
                message: "Please enter city"
            }, {
                value: $("#endCustomerDistrict").val(),
                message: "Please enter district"
            }, {
                value: $("#endCustomerState").val(),
                message: "Please enter state"
            });
        }

        for (const field of fields) {
            if (!field.value) {
                alert(field.message);
                $("#loader").hide();
                setCartActionButtonsVisible(true);
                return;
            }
        }
        if (deliveryAddressType == "2") {
            const endCustomerEmail = $("#endCustomerEmail").val().trim();
            if (!isValidEmailAddress(endCustomerEmail)) {
                alert("Please enter a valid email address");
                $("#endCustomerEmail").focus();
                return;
            }
        }

        if (blockSubmitIfCustomerGstMissing()) {
            return;
        }

        data = {
            orderCategory: orderCategory,
            addressCode: addressCode,
            //deliveryTerm: deliveryTerm,
            paymentTerm: paymentTerm,
            transporter: transporter,
            freightAmount: fAmount,
            deliveryAddressType: deliveryAddressType,
            area: area,
            pono: pono,
            ddate: ddate,
            orderType: orderType,
            action: "submitCartApi"
        };


        if (deliveryAddressType == "2") {
            data.end_customer_name = $("#endCustomerName").val().trim();
            data.end_customer_email = $("#endCustomerEmail").val().trim();
            data.street_1 = $("#endCustomerStreet1").val().trim();
            data.street_2 = $("#endCustomerStreet2").val().trim();
            data.pincode = ($("#orderBookingPincodeSelect").val() || "").trim();
            data.city = $("#endCustomerCity").val().trim();
            data.district = $("#endCustomerDistrict").val().trim();
            data.state = $("#endCustomerState").val().trim();
            data.state_code = $("#state_code").val().trim();
            data.customer_id = ($("#orderBookingEndCustomerSelect").val() || "").trim();
        }

        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: data,
            dataType: "json",
            success: function(res) {
                if (res.status && res.status !== 'error' && res.status !== false) {
                    setTimeout(function() {
                        setCartActionButtonsVisible(true);
                        getItems();
                        $("#orderCategory").val("").trigger("change");
                        $("#customer_master").val("").trigger("change");
                        if (typeof resetOrderBookingEndCustomerSelect2 === 'function') {
                            resetOrderBookingEndCustomerSelect2();
                        }
                        //$("#deliveryTerm").val("").trigger("change");
                        $("#paymentTerm").val("").trigger("change");
                        $("#transporter").val("").trigger("change");
                        $("#fAmount").val("");
                        $("#loader").hide();
                        // Modern success popup (reusable); redirect after the user closes it
                        SuccessModal.show({
                            title: 'Order Created Successfully',
                            message: 'Your order has been created successfully.',
                            status: res.status,
                            onClose: function() {
                                window.location.href = "recent_orders.php?order_no=" + res.status;
                            }
                        });
                    }, 4000);
                } else {
                    $("#loader").hide();
                    setCartActionButtonsVisible(true);
                    alert((res && res.message) ? res.message : "Error in placing order ! Please contact IT");
                }
            }
        });
    }

    // APPROVAL MODULE: Save order without AO number and send items for approval
    function submitCartForApproval() {
        $("#loader").show();
        setCartActionButtonsVisible(false);
        var orderCategory = $("#orderCategory").val().trim();
        var addressCode = $("#customer_master").val().trim();
        //var deliveryTerm = $("#deliveryTerm").val().trim();
        var paymentTerm = $("#paymentTerm").val().trim();
        var transporter = $("#transporter").val().trim();
        var fAmount = $("#fAmount").val().trim();
        var area = ($("#areaCode").val() || "").trim();
        var ddate = $("#dDate").val().trim();
        var pono = $("#pono").val().trim();
        var orderType = $("#orderType").val().trim();
        const fields = [{
                value: orderCategory,
                message: "Please select a order category"
            },
            /* {
                value: deliveryTerm,
                message: "Please select a delivery term"
            }, */
            {
                value: paymentTerm,
                message: "Please select a payment term"
            },
            {
                value: transporter,
                message: "Please select a transporter"
            },
            {
                value: area,
                message: "Please select area"
            },
            {
                value: ddate,
                message: "Please select delivery date"
            },
            {
                value: pono,
                message: "Please enter PO Number"
            },
            {
                value: orderType,
                message: "Please select ordertype"
            },
        ];

        const deliveryAddressType = $("#deliveryAddressType").val();

        if (deliveryAddressType == "1") {
            fields.push({
                value: addressCode,
                message: "Please select an address"
            });
        } else {
            fields.push({
                value: $("#endCustomerName").val().trim(),
                message: "Please enter name"
            }, {
                value: $("#endCustomerEmail").val().trim(),
                message: "Please enter email"
            }, {
                value: $("#endCustomerStreet1").val(),
                message: "Please enter street 1"
            }, {
                value: $("#orderBookingPincodeSelect").val(),
                message: "Please select pincode"
            }, {
                value: $("#endCustomerCity").val(),
                message: "Please enter city"
            }, {
                value: $("#endCustomerDistrict").val(),
                message: "Please enter district"
            }, {
                value: $("#endCustomerState").val(),
                message: "Please enter state"
            });
        }

        for (const field of fields) {
            if (!field.value) {
                alert(field.message);
                $("#loader").hide();
                setCartActionButtonsVisible(true);
                return;
            }
        }
        if (deliveryAddressType == "2") {
            const endCustomerEmail = $("#endCustomerEmail").val().trim();
            if (!isValidEmailAddress(endCustomerEmail)) {
                alert("Please enter a valid email address");
                $("#endCustomerEmail").focus();
                $("#loader").hide();
                setCartActionButtonsVisible(true);
                return;
            }
        }

        if (blockSubmitIfCustomerGstMissing()) {
            return;
        }

        var data = {
            orderCategory: orderCategory,
            addressCode: addressCode,
            //deliveryTerm: deliveryTerm,
            paymentTerm: paymentTerm,
            transporter: transporter,
            freightAmount: fAmount,
            deliveryAddressType: deliveryAddressType,
            area: area,
            pono: pono,
            ddate: ddate,
            orderType: orderType,
            action: "submitCartForApproval"
        };

        if (deliveryAddressType == "2") {
            data.end_customer_name = $("#endCustomerName").val().trim();
            data.end_customer_email = $("#endCustomerEmail").val().trim();
            data.street_1 = $("#endCustomerStreet1").val().trim();
            data.street_2 = $("#endCustomerStreet2").val().trim();
            data.pincode = ($("#orderBookingPincodeSelect").val() || "").trim();
            data.city = $("#endCustomerCity").val().trim();
            data.district = $("#endCustomerDistrict").val().trim();
            data.state = $("#endCustomerState").val().trim();
            data.state_code = $("#state_code").val().trim();
            data.customer_id = ($("#orderBookingEndCustomerSelect").val() || "").trim();
        }

        $.ajax({
            url: 'orderRequest.php',
            type: 'POST',
            data: data,
            dataType: "json",
            success: function(res) {
                if (res.status === "success") {
                    getItems();
                    $("#orderCategory").val("").trigger("change");
                    $("#customer_master").val("").trigger("change");
                    if (typeof resetOrderBookingEndCustomerSelect2 === 'function') {
                        resetOrderBookingEndCustomerSelect2();
                    }
                    //$("#deliveryTerm").val("").trigger("change");
                    $("#paymentTerm").val("").trigger("change");
                    $("#transporter").val("").trigger("change");
                    $("#fAmount").val("");
                    $("#loader").hide();
                    var needsApproval = res.needs_approval === true || res.needs_approval === 1 || res.needs_approval === "1";
                    SuccessModal.show({
                        title: needsApproval ? 'Order Sent for Approval' : 'Order Submitted Successfully',
                        message: res.message
                            ? res.message
                            : (needsApproval
                                ? 'Your order has been saved without an AO Number and sent for Level 1 approval.'
                                : 'Order submitted successfully. AO Number generation has been requested from LN.'),
                        status: res.order_no,
                        onClose: function() {
                            window.location.href = "recent_orders.php?order_no=" + res.order_no;
                        }
                    });
                } else {
                    $("#loader").hide();
                    setCartActionButtonsVisible(true);
                    alert((res && res.message) ? res.message : "Error in placing order ! Please contact IT");
                }
            },
            error: function() {
                $("#loader").hide();
                setCartActionButtonsVisible(true);
                alert("Error in placing order ! Please contact IT");
            }
        });
    }
</script>