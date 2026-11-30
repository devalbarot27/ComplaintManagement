<?php
ini_set('display_errors', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include('pdo_obconn.php');
require_once __DIR__ . '/includes/admin_access_helpers.php';
require_once __DIR__ . '/includes/order_cart_schema.php';
require_once __DIR__ . '/includes/order_approval_helpers.php';
class orderClass
{

    private $userId;
    private $obconn;
    private $dpconn;
    private $customer_code;
    private $userRole;
    public function __construct($obconn, $dpconn)
    {

        $this->obconn = $obconn;
        $this->dpconn = $dpconn;
        $this->userId = $_SESSION['usr_name'];
        $this->customer_code = @$_SESSION['customer_number_vayu'];
        $this->userRole = @$_SESSION['role'];
        

        // PRICE TYPE: Added for CLP / Level 1 / Level 2 Approval Price
        cart_ensure_schema($this->obconn);
        // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
        order_approval_ensure_schema($this->obconn);
    }

    // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
    private function orderApprovalSubmitBlockMessage(): ?string
    {
        return order_approval_submit_block_message($this->obconn, $this->userId);
    }

    private function endCustomerGstMissingMessage(): ?string
    {
        if ((string) ($_POST['deliveryAddressType'] ?? '1') !== '2') {
            return null;
        }

        $customerId = (int) ($_POST['customer_id'] ?? 0);
        if ($customerId <= 0) {
            return null;
        }

        require_once __DIR__ . '/includes/customer_master_helpers.php';
        $customer = customer_master_get_by_id($this->obconn, $customerId);
        $gstNumber = trim((string) ($customer['gst_number'] ?? ''));
        if ($customer === null || $gstNumber === '') {
            return 'GST Number is missing for the selected customer.';
        }

        return null;
    }

    private function ensureCartItemsApprovedForSubmit(): void
    {
        $message = $this->orderApprovalSubmitBlockMessage();
        if ($message !== null) {
            throw new Exception($message);
        }
    }

    /**
     * Store Customer Master id on order lines when Delivery Address = End Customer.
     */
    private function stampOrderEndCustomerId(string $refno, $addrType): void
    {
        $refno = trim($refno);
        if ($refno === '') {
            return;
        }

        cart_ensure_schema($this->obconn);

        $customerId = 0;
        if ((string) $addrType === '2' || (int) $addrType === 2) {
            $customerId = (int) ($_POST['customer_id'] ?? 0);
            if ($customerId > 0) {
                require_once __DIR__ . '/includes/customer_master_helpers.php';
                if (customer_master_get_by_id($this->obconn, $customerId) === null) {
                    $customerId = 0;
                }
            }
        }

        $stmt = $this->obconn->prepare('
            UPDATE plexecom_customer_units
            SET customer_id = :customer_id
            WHERE refno = :refno
        ');
        if ($customerId > 0) {
            $stmt->bindValue(':customer_id', $customerId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(':customer_id', null, PDO::PARAM_NULL);
        }
        $stmt->bindValue(':refno', $refno);
        $stmt->execute();
    }

    public function getCartCount()
    {
        $cnt = $this->obconn->prepare("SELECT * FROM tbl_vayu_item_master WHERE status=0 AND created_by=:createdBy");
        $cnt->bindParam(':createdBy', $this->userId, PDO::PARAM_STR);
        $cnt->execute();
        return $cnt->rowCount();
    }


    public function searchItems()
    {
        $search = htmlspecialchars($_POST['search'] ?? '', ENT_QUOTES, 'UTF-8');
        $ordertype = htmlspecialchars($_POST['ordertype'] ?? '', ENT_QUOTES, 'UTF-8');

        $getItem = $this->obconn->prepare("SELECT tplcode, tpldesc FROM product_master_vayu WHERE (tplcode ILIKE :search OR tpldesc ILIKE :search) AND order_type=:orderType ORDER BY tplcode LIMIT 20");
        $searchTerm = "%{$search}%";
        $getItem->bindParam(':search', $searchTerm, PDO::PARAM_STR);
        $getItem->bindParam(':orderType', $ordertype, PDO::PARAM_STR);
        $getItem->execute();
        $data = [];
        while ($row = $getItem->fetch(PDO::FETCH_ASSOC)) {
            $data[] = [
                'id' => $row['tplcode'],
                'text' => $row['tplcode'] . ' - ' . $row['tpldesc']
            ];
        }

        return json_encode($data);
    }
    public function getPrice_BK090826()
    {
        $item      = htmlspecialchars($_POST['item'] ?? '', ENT_QUOTES, 'UTF-8');
        $dpst      = htmlspecialchars($_POST['dpst'] ?? '', ENT_QUOTES, 'UTF-8');
        $orderType = htmlspecialchars($_POST['orderType'] ?? '', ENT_QUOTES, 'UTF-8');
        $status = 0;

        $checkData = $this->obconn->prepare("
            SELECT DISTINCT order_type
            FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy AND status=:status
            LIMIT 1
        ");
        $checkData->bindValue(':createdBy', $this->userId, PDO::PARAM_STR);
        $checkData->bindValue(':status', $status, PDO::PARAM_INT);
        $checkData->execute();
        if ($checkData->rowCount() != 0) {

            $checkStmt = $this->obconn->prepare("
            SELECT DISTINCT order_type
            FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy AND status=:status AND order_type=:orderType
            LIMIT 1
        ");
            $checkStmt->bindValue(':createdBy', $this->userId, PDO::PARAM_STR);
            $checkStmt->bindValue(':status', $status, PDO::PARAM_INT);
            $checkStmt->bindValue(':orderType', $orderType, PDO::PARAM_INT);
            $checkStmt->execute();

            $cart = $checkStmt->fetch(PDO::FETCH_ASSOC);


            if ($checkStmt->rowCount() == 0) {

                echo json_encode([
                    'status'  => false,
                    'message' => 'Items with different order types cannot be added to the same cart. Please clear the cart or use the existing order type.'
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                exit;
            }
        }


        $stmt = $this->obconn->prepare("
        SELECT cos
        FROM product_master_vayu
        WHERE tplcode = :item
        AND order_type =:orderType
        LIMIT 1
    ");

        $stmt->bindParam(':item', $item, PDO::PARAM_STR);
        $stmt->bindValue(':orderType', $orderType, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            echo json_encode([
                'status' => true,
                'price'  => htmlspecialchars((float)$row['cos'] ?? '', ENT_QUOTES, 'UTF-8'),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } else {
            echo json_encode([
                'status' => false,
                'message'  => 0
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
        exit;
    }

    public function getPrice()
    {
        $item      = htmlspecialchars($_POST['item'] ?? '', ENT_QUOTES, 'UTF-8');
        $dpst      = htmlspecialchars($_POST['dpst'] ?? '', ENT_QUOTES, 'UTF-8');
        $orderType = htmlspecialchars($_POST['orderType'] ?? '', ENT_QUOTES, 'UTF-8');
        $status = 0;

        $checkData = $this->obconn->prepare("
            SELECT DISTINCT order_type
            FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy AND status=:status
            LIMIT 1
        ");
        $checkData->bindValue(':createdBy', $this->userId, PDO::PARAM_STR);
        $checkData->bindValue(':status', $status, PDO::PARAM_INT);
        $checkData->execute();
        if ($checkData->rowCount() != 0) {

            $checkStmt = $this->obconn->prepare("
            SELECT DISTINCT order_type
            FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy AND status=:status AND order_type=:orderType
            LIMIT 1
        ");
            $checkStmt->bindValue(':createdBy', $this->userId, PDO::PARAM_STR);
            $checkStmt->bindValue(':status', $status, PDO::PARAM_INT);
            $checkStmt->bindValue(':orderType', $orderType, PDO::PARAM_INT);
            $checkStmt->execute();

            $cart = $checkStmt->fetch(PDO::FETCH_ASSOC);


            if ($checkStmt->rowCount() == 0) {

                echo json_encode([
                    'status'  => false,
                    'message' => 'Items with different order types cannot be added to the same cart. Please clear the cart or use the existing order type.'
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                exit;
            }
        }


        $stmt = $this->obconn->prepare("
        SELECT cos, dealer_price, level_1_approval_price, level_2_approval_price
        FROM product_master_vayu
        WHERE tplcode = :item
        AND order_type =:orderType
        LIMIT 1");

        $stmt->bindParam(':item', $item, PDO::PARAM_STR);
        $stmt->bindValue(':orderType', $orderType, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            // PRICE TYPE: Added for CLP / Level 1 / Level 2 Approval Price
            $priceType = cart_normalize_price_type($_POST['price_type'] ?? 'clp');
            $prices = cart_product_price_map($row);
            echo json_encode([
                'status' => true,
                'price'  => htmlspecialchars($prices[$priceType], ENT_QUOTES, 'UTF-8'),
                'price_type' => $priceType,
                'prices' => $prices,
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } else {
            echo json_encode([
                'status' => false,
                'message'  => 0
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
        exit;
    }

    public function itemSync()
    {
        $xml = '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" 
        xmlns:sal="http://www.infor.com/businessinterface/CustomerPrice">
            <soapenv:Header>
                <sal:Activation>
                    <company>1100</company>
                </sal:Activation>
            </soapenv:Header>
            <soapenv:Body>
                <sal:SimulatePrice>
                    <SimulatePriceRequest>
                        <ControlArea>
                            <processingScope>request</processingScope>
                            <SuppressNillable>false</SuppressNillable>
                        </ControlArea>
                        <DataArea>
                            <CustomerPrice>
                                <customerCode>BP0001127</customerCode>
                                <itemCode>S016701</itemCode>
                                <priceDatetime>2025-03-28</priceDatetime>
                                <UserArea/>
                            </CustomerPrice>
                        </DataArea>
                    </SimulatePriceRequest>
                </sal:SimulatePrice>
            </soapenv:Body>
        </soapenv:Envelope>';
        $beaerToken = $this->getBearerToken();
        $url = 'https://mingle-ionapi.eu1.inforcloudsuite.com/ELGI_TST/LN/c4ws/services/CustomerPrice';

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $xml,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml;charset=utf-8',
                'Authorization: Bearer ' . $beaerToken,
                'Content-Length: ' . strlen($xml)
            ]
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            throw new Exception('cURL Error: ' . curl_error($ch));
        }

        unset($ch);

        $xml = simplexml_load_string($response);

        $result = $xml->xpath('//CustomerPrice');

        try {

            foreach ($result as $priceInfo) {

                $itemCode = trim((string)$priceInfo->itemCode);
                $customer = trim((string)$priceInfo->customerCode);

                $chkData = $this->obconn->prepare("SELECT 1 FROM tbl_vayu_item_master WHERE item_code = :itemCode AND status = 1");
                $chkData->bindParam(':itemCode', $itemCode, PDO::PARAM_STR);
                $chkData->execute();
                if ($chkData->rowCount() == 0) {
                    $insData = $this->obconn->prepare("INSERT INTO tbl_vayu_item_master(item_code,item_description)VALUES(:itemCode,:itemDesc)");
                    $insData->bindParam(':itemCode', $itemCode, PDO::PARAM_STR);
                    $insData->bindParam(':itemDesc', $customer, PDO::PARAM_STR);
                    $insData->execute();
                } else {
                    $upTime = date('d.m.Y H:i:S');
                    $upData = $this->obconn->prepare("UPDATE tbl_vayu_item_master SET item_description = :itemDesc WHERE item_code = :itemCode");
                    $upData->bindParam(':itemCode', $itemCode, PDO::PARAM_STR);
                    $upData->bindParam(':itemDesc', $customer, PDO::PARAM_STR);
                    $upData->bindParam(':updated_at', $upTime, PDO::PARAM_STR);
                    $upData->execute();
                }
            }
            return 1;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return 0;
        }
    }


    private function getBearerToken()
    {

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://mingle-sso.eu1.inforcloudsuite.com:443/ELGI_TST/as/token.oauth2',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'token_name'    => getenv('API_TOKEN_NAME'),
                'grant_type'    => getenv('API_GRANT_TYPE'),
                'redirect_uri'  => 'https://mingle-sso.eu1.inforcloudsuite.com:443/ELGI_TST/as/token.oauth2',
                'client_id'     => getenv('API_CLIENT_ID'),
                'client_secret' => getenv('API_CLIENT_SECRET'),
                'username'      => getenv('API_USERNAME'),
                'password'      => getenv('API_PASSWORD'),
                'scope'         => ''
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ]
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            echo 'cURL Error: ' . curl_error($ch);
        }
        $data = json_decode($response, true);
        unset($ch);
        return $data['access_token'] ?? '';
    }

    public function addItemCart()
    {
        try {
            $item_code = filter_input(INPUT_POST, 'item', FILTER_SANITIZE_SPECIAL_CHARS);
            $qty = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_FLOAT);
            $orderType = filter_input(INPUT_POST, 'orderType', FILTER_VALIDATE_FLOAT);
            if (empty($item_code) || $qty <= 0) {
                return 0;
            }
            $getDesc = $this->obconn->prepare("SELECT tpldesc,dpst,cos,dealer_price,level_1_approval_price,level_2_approval_price FROM product_master_vayu WHERE tplcode=:tplcode and order_type =:orderType");
            $getDesc->bindParam(":tplcode", $item_code);
            $getDesc->bindParam(":orderType", $orderType);
            $getDesc->execute();
            $fetDesc = $getDesc->fetch(PDO::FETCH_ASSOC);
            if (!$fetDesc) {
                return 0;
            }
            $clpPrice = round(cart_numeric_price($fetDesc['cos'] ?? null), 2);
            $isSpares = ((int) $orderType === 2);
            if ($isSpares) {
                $price = $clpPrice;
                if ($price <= 0) {
                    return json_encode('Price should not be accepted.');
                }
                $priceType = 'clp';
            } else {
                $price = round(cart_numeric_price($_POST['price'] ?? null), 2);
                if ($price <= 0) {
                    return json_encode('Price should not be accepted.');
                }
                if ($clpPrice > 0 && $price > $clpPrice) {
                    return json_encode('Price should not be accepted.');
                }
                if (cart_dealer_price_below_l2($fetDesc, $price)) {
                    return json_encode('Price should not be accepted.');
                }
                $priceType = cart_price_type_from_unit_price($fetDesc, $price);
            }
            $stmt = $this->obconn->prepare("SELECT id, qty FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0 AND item_code = :item_code AND order_type = :orderType");
            $stmt->bindValue(':createdBy', $this->userId);
            $stmt->bindValue(':item_code', $item_code);
            $stmt->bindValue(':orderType', $orderType);
            $stmt->execute();
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            $desc = $fetDesc['tpldesc'] ?? '-';
            $dpst = $fetDesc['dpst'] ?? '-';
            // APPROVAL MODULE: Order-level approval starts after Submit for Approval
            $approvalStatus = 'not_required';
            $cartItemId = 0;
            if (!$item) {
                $totalAmount = $qty * $price;
                $insert = $this->obconn->prepare("INSERT INTO tbl_vayu_cartitems(item_code,item_name,price,qty,total_amount,created_by,dpst,order_type,price_type,approval_status)VALUES(:item_code,:item_name,:price,:qty,:total_amount,:created_by,:dpst,:order_type,:price_type,:approval_status) RETURNING id");
                $insert->bindValue(':item_code', $item_code);
                $insert->bindValue(':item_name', $desc);
                $insert->bindValue(':price', $price);
                $insert->bindValue(':qty', $qty);
                $insert->bindValue(':total_amount', $totalAmount);
                $insert->bindValue(':created_by', $this->userId);
                $insert->bindValue(':dpst', $dpst);
                $insert->bindValue(':order_type', $orderType);
                $insert->bindValue(':price_type', $priceType);
                $insert->bindValue(':approval_status', $approvalStatus);
                if (!$insert->execute()) {
                    return 0;
                }
                $cartItemId = (int) $insert->fetchColumn();
            } else {
                $updatedQty = $item['qty'] + $qty;
                $totalAmount = $updatedQty * $price;
                $update = $this->obconn->prepare("UPDATE tbl_vayu_cartitems SET qty = :qty,price = :price,total_amount = :totalAmount,price_type = :price_type WHERE created_by = :createdBy AND status = 0 AND item_code = :item_code AND dpst=:dpst AND order_type =:orderType");
                $update->bindValue(':qty', $updatedQty);
                $update->bindValue(':price', $price);
                $update->bindValue(':totalAmount', $totalAmount);
                $update->bindValue(':price_type', $priceType);
                $update->bindValue(':createdBy', $this->userId);
                $update->bindValue(':item_code', $item_code);
                $update->bindValue(':dpst', $dpst);
                $update->bindValue(':orderType', $orderType);
                if (!$update->execute()) {
                    return 0;
                }
                $cartItemId = (int) ($item['id'] ?? 0);
            }
            return 1;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return 0;
        }
    }

    public function addItemCart_BK090826()
    {
        try {
            $item_code = filter_input(INPUT_POST, 'item', FILTER_SANITIZE_SPECIAL_CHARS);
            $qty = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_FLOAT);
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $orderType = filter_input(INPUT_POST, 'orderType', FILTER_VALIDATE_FLOAT);
            if (empty($item_code) || $qty <= 0 || $price <= 0) {
                return 0;
            }
            $stmt = $this->obconn->prepare("SELECT qty FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0 AND item_code = :item_code");
            $stmt->bindValue(':createdBy', $this->userId);
            $stmt->bindValue(':item_code', $item_code);
            $stmt->execute();
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            $getDesc = $this->obconn->prepare("SELECT tpldesc,dpst FROM product_master_vayu WHERE tplcode=:tplcode and order_type =:orderType");
            $getDesc->bindParam(":tplcode", $item_code);
            $getDesc->bindParam(":orderType", $orderType);
            $getDesc->execute();
            $fetDesc = $getDesc->fetch(PDO::FETCH_ASSOC);
            $desc = $fetDesc['tpldesc'] ?? '-';
            $dpst = $fetDesc['dpst'] ?? '-';
            if (!$item) {
                $totalAmount = $qty * $price;
                $insert = $this->obconn->prepare("INSERT INTO tbl_vayu_cartitems(item_code,item_name,price,qty,total_amount,created_by,dpst,order_type)VALUES(:item_code,:item_name,:price,:qty,:total_amount,:created_by,:dpst,:order_type)");
                $insert->bindValue(':item_code', $item_code);
                $insert->bindValue(':item_name', $desc);
                $insert->bindValue(':price', $price);
                $insert->bindValue(':qty', $qty);
                $insert->bindValue(':total_amount', $totalAmount);
                $insert->bindValue(':created_by', $this->userId);
                $insert->bindValue(':dpst', $dpst);
                $insert->bindValue(':order_type', $orderType);
                return $insert->execute() ? 1 : 0;
            } else {
                $updatedQty = $item['qty'] + $qty;
                $totalAmount = $updatedQty * $price;
                $update = $this->obconn->prepare("UPDATE tbl_vayu_cartitems SET qty = :qty,price = :price,total_amount = :totalAmount WHERE created_by = :createdBy AND status = 0 AND item_code = :item_code AND dpst=:dpst AND order_type =:orderType");
                $update->bindValue(':qty', $updatedQty);
                $update->bindValue(':price', $price);
                $update->bindValue(':totalAmount', $totalAmount);
                $update->bindValue(':createdBy', $this->userId);
                $update->bindValue(':item_code', $item_code);
                $update->bindValue(':dpst', $dpst);
                $update->bindValue(':orderType', $orderType);
                return $update->execute() ? 1 : 0;
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return 0;
        }
    }

    private function freightPercentage(): float
    {
        return 4;
    }



    private function computeCartLineGstAmounts(float $unitPrice, float $qty): array
    {
        // Total Price = unit   qty (excludes freight). Freight = 4% of Total Price.
        $lineBase = round($unitPrice * $qty, 2);
        $freight = round(($lineBase * $this->freightPercentage()) / 100, 2);
        $cgstRate = 9.0;
        $sgstRate = 9.0;
        $cgstAmount = round($lineBase * $cgstRate / 100, 2);
        $sgstAmount = round($lineBase * $sgstRate / 100, 2);
        $lineGst = round($cgstAmount + $sgstAmount, 2);
        $lineTotal = round($lineBase + $lineGst + $freight, 2);

        return [
            'line_base' => $lineBase,
            'freight' => $freight,
            'line_gst' => $lineGst,
            'line_total' => $lineTotal,
            'cgst_rate' => $cgstRate,
            'sgst_rate' => $sgstRate,
            'cgst_amount' => $cgstAmount,
            'sgst_amount' => $sgstAmount,
        ];
    }

    private function renderCartGstBreakdownHtml(float $cgst, float $sgst, ?float $totalGst = null): string
    {
        if ($totalGst === null) {
            $totalGst = round($cgst + $sgst, 2);
        }

        return '<div class="cart-gst-breakdown">'

            . '<span class="cart-gst-line cart-gst-line--total">' . $this->formatCartMoney($totalGst) . '</span>'
            . '</div>';
    }

    private function formatCartMoney(float $amount): string
    {
        return number_format($amount, 2);
    }

    public function getCartItems()
    {
        $freightPercentage = $this->freightPercentage();
        $chkItem = $this->obconn->prepare("SELECT * FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0 ORDER BY id");
        $chkItem->bindParam(':createdBy', $this->userId, PDO::PARAM_STR);
        $chkItem->execute();

        if ($chkItem->rowCount() == 0) {
            return '
            <div class="cart-empty-state">
                <div class="cart-empty-state__icon"><i class="bi bi-cart3"></i></div>
                <h4 class="cart-empty-state__title">Your cart is empty</h4>
                <p class="cart-empty-state__text">Select a product above and click <strong>Add Item</strong> to start building your order.</p>
            </div>';
        }

        $html = '
    <div class="cart-table-scroll">
    <table class="cart-table" id="cartTable">
        <thead>
            <tr>
                <th class="cart-col-code">Item Code</th>
                <th class="cart-col-desc">Item Description</th>
                <th class="cart-col-money">Unit Price</th>
                <th class="cart-col-qty">Qty</th>
                <th class="cart-col-total-price">Total Price</th>
                <th class="cart-col-gst">GST (18%)<span class="cart-gst-hint">CGST (9%) + SGST (9%)</span></th>
                <th class="cart-col-freight">Freight (' . $freightPercentage . '%' . ')</th>
                <th class="cart-col-money">Total Amount</th>
                <th class="cart-col-action">Action</th>
            </tr>
        </thead>
        <tbody>';

        $totalPriceSum = 0.0;
        $totalGstSum = 0.0;
        $totalFreightSum = 0.0;
        $totalAmountSum = 0.0;
        $rows = $chkItem->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $unitPrice = filter_var($row['price'] ?? 0, FILTER_VALIDATE_FLOAT);
            $qty       = filter_var($row['qty'] ?? 0, FILTER_VALIDATE_FLOAT);
            $amounts = $this->computeCartLineGstAmounts($unitPrice, $qty);
            $totalPriceSum += $amounts['line_base'];
            $totalGstSum += $amounts['line_gst'];
            $totalFreightSum += $amounts['freight'];
            $totalAmountSum += $amounts['line_total'];
            $cartId = filter_var($row['id'] ?? 0, FILTER_VALIDATE_INT);

            $html .= '
        <tr class="cart-item-row" data-cart-id="' . $cartId . '" data-unit-price="' . htmlspecialchars((string) $unitPrice, ENT_QUOTES, 'UTF-8') . '">
            <td class="cart-col-code"><span class="cart-item-code">' . htmlspecialchars($row['item_code']) . '</span></td>
            <td class="cart-col-desc">' . htmlspecialchars($row['item_name']) . '</td>
            <td class="cart-col-money cart-money" id="idUnitPrice' . $cartId . '">' . $this->formatCartMoney($unitPrice) . '</td>
            <td class="cart-col-qty">
                <input type="text" value="' . htmlspecialchars((string) $row['qty']) . '" id="idQty' . $cartId . '" class="cart-qty-input" oninput="recalculateCartLine(' . $cartId . ')" onKeyup="updatePrice(\'' . $cartId . '\')">
            </td>
            <td class="cart-col-total-price cart-money" id="idLineTotalPrice' . $cartId . '">' . $this->formatCartMoney($amounts['line_base']) . '</td>
            <td class="cart-col-gst" id="idGst' . $cartId . '">'
                . $this->renderCartGstBreakdownHtml($amounts['cgst_amount'], $amounts['sgst_amount'], $amounts['line_gst']) .
                '</td>
            <td class="cart-col-freight cart-money" id="idFreight' . $cartId . '">' . $this->formatCartMoney($amounts['freight']) . '</td>
            <td class="cart-col-money cart-money cart-money--total" id="idTotal' . $cartId . '">' . $this->formatCartMoney($amounts['line_total']) . '</td>
            <td class="cart-col-action">
                <div class="cart-action-group">
                    <button type="button" class="cart-action-btn cart-action-btn--breakup" onclick="openPriceBreakup(' . $cartId . ')" title="Price Breakup">
                        <i class="bi bi-receipt"></i>
                    </button>
                    <button type="button" class="cart-action-btn cart-action-btn--delete removeItem" onclick="deleteCartItem(' . $cartId . ')" data-id="' . $cartId . '" title="Remove item">
                        <i class="bi bi-trash3"></i>
                    </button>
                </div>
            </td>
        </tr>';
        }

        $totalPriceSum = round($totalPriceSum, 2);
        $totalGstSum = round($totalGstSum, 2);
        $totalFreightSum = round($totalFreightSum, 2);
        $totalAmountSum = round($totalAmountSum, 2);

        $html .= '
        </tbody>
        <tfoot class="cart-table__footer">
        <tr class="cart-summary-row cart-summary-row--grand">
            <td colspan="4" class="cart-summary-label cart-summary-label--grand">Grand Total</td>
            <td class="cart-col-money cart-summary-value" id="cartTotalPrice" data-cart-total-price="' . htmlspecialchars((string) $totalPriceSum, ENT_QUOTES, 'UTF-8') . '">
                ' . $this->formatCartMoney($totalPriceSum) . '
            </td>
            <td class="cart-col-money cart-summary-value cart-summary-value--gst" id="cartTotalGst" data-cart-total-gst="' . htmlspecialchars((string) $totalGstSum, ENT_QUOTES, 'UTF-8') . '">
                ' . $this->formatCartMoney($totalGstSum) . '
            </td>
            <td class="cart-col-money cart-summary-value" id="cartTotalFreight" data-cart-total-freight="' . htmlspecialchars((string) $totalFreightSum, ENT_QUOTES, 'UTF-8') . '">
                ' . $this->formatCartMoney($totalFreightSum) . '
            </td>
            <td class="cart-col-money cart-summary-value cart-summary-value--grand" id="cartTotalAmount" data-cart-total-amount="' . htmlspecialchars((string) $totalAmountSum, ENT_QUOTES, 'UTF-8') . '">
                ' . $this->formatCartMoney($totalAmountSum) . '
            </td>
            <td class="cart-col-action">
                <button type="button" class="cart-action-btn cart-action-btn--breakup cart-action-btn--breakup-lg" onclick="openOrderPriceBreakup()" title="Order Price Breakup">
                    <i class="bi bi-receipt-cutoff"></i>
                    <span>Breakup</span>
                </button>
            </td>
        </tr>
        </tfoot>
    </table>
    </div>';

        return $html;
    }



    public function getCartItems_bk()
    {
        $chkItem = $this->obconn->prepare("SELECT * FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0");
        $chkItem->bindParam(':createdBy', $this->userId, PDO::PARAM_STR);
        $chkItem->execute();

        if ($chkItem->rowCount() == 0) {
            return '<div class="alert alert-info">No items in cart.</div>';
        }

        $html = '
    <table class="table table-bordered" id="cartTable">
        <thead>
            <tr>
                <th>S.No</th>
                <th>Item Code</th>
                <th>Item Description</th>
                <th>Qty</th>
                <th>Price</th>
                <th>Total Amount</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>';

        $i = 1;

        while ($row = $chkItem->fetch(PDO::FETCH_ASSOC)) {

            $total = $row['price'] * $row['qty'];

            $html .= '
        <tr>
            <td>' . $i . '</td>
            <td>' . htmlspecialchars($row['item_code']) . '</td>
            <td>' . htmlspecialchars($row['item_name']) . '</td>
            <td><input type="text" value="' . $row['qty'] . '" id="idQty' . $row['id'] . '" class="form-control" style="width:100px;" onKeyup="updatePrice(\'' . $row['id'] . '\')"></td>
            <td id="idPrice' . $row['id'] . '">' . number_format($row['price'], 2) . '</td>
            <td id="idTotal' . $row['id'] . '">' . number_format($total, 2) . '</td>
            <td>
 <button type="button"
                            class="btn btn-sm text-white"
                            onclick="openPriceBreakup(' . (int) $row['id'] . ')"
                            title="Price Breakup" style="background-color:#F44611">
                        <i class="fa fa-rupee"></i>
                    </button>
                <button type="button"
                        class="btn btn-danger btn-sm removeItem" onclick="deleteCartItem(' . $row['id'] . ')"
                        data-id="' . $row['id'] . '" style="background-color:#F44611">
                    <i class="fa fa-trash"></i>
                </button>
            </td>
        </tr>';

            $i++;
        }

        $html .= '
        </tbody>
    </table>';

        return $html;
    }

    public function deleteItem()
    {

        try {
            $id  = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
            if ($id) {
                order_approval_cancel_for_cart_item($this->obconn, (int) $id, $this->userId);
            }
            $delItem = $this->obconn->prepare("DELETE FROM tbl_vayu_cartitems WHERE id=:id");
            $delItem->bindParam(":id", $id, PDO::PARAM_INT);
            $delItem->execute();
            return 1;
        } catch (PDOException $e) {
            echo $e->getMessage();
            return 0;
        }
    }

    public function deleteItem_BK090826()
    {

        try {
            $id  = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $delItem = $this->obconn->prepare("DELETE FROM tbl_vayu_cartitems WHERE id=:id");
            $delItem->bindParam(":id", $id, PDO::PARAM_INT);
            $delItem->execute();
            return 1;
        } catch (PDOException $e) {
            echo $e->getMessage();
            return 0;
        }
    }

    public function updatePrice()
    {
        try {
            $id  = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $qty = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_FLOAT);

            if ($id === false || $id === null) {
                return 0;
            }

            if ($qty === false || $qty === null || $qty <= 0) {
                return 0;
            }
            $chkItem = $this->obconn->prepare("SELECT price FROM tbl_vayu_cartitems WHERE id = :id AND status = 0");
            $chkItem->bindParam(':id', $id, PDO::PARAM_STR);
            $chkItem->execute();
            $item = $chkItem->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                return 0;
            }
            $total_amount = $qty * $item['price'];;

            $updPrice = $this->obconn->prepare("UPDATE tbl_vayu_cartitems SET qty=:qty, total_amount=:total_amount WHERE id=:id");
            $updPrice->bindParam(":qty", $qty, PDO::PARAM_INT);
            $updPrice->bindParam(":total_amount", $total_amount, PDO::PARAM_INT);
            $updPrice->bindParam(":id", $id, PDO::PARAM_INT);
            $updPrice->execute();
            return json_encode(["total_amount" => $total_amount]);
        } catch (Exception $e) {
            echo $e->getMessage();
            return 0;
        }
    }

    private function parseGstTaxRate(?string $taxCode): ?float
    {
        $taxCode = trim((string) $taxCode);
        if ($taxCode === '' || !preg_match('/GSTAG(\d+)/', $taxCode, $matches)) {
            return null;
        }

        $rate = (float) $matches[1];

        return $rate > 0 && $rate <= 28 ? $rate : null;
    }

    private function formatPriceBreakupCurrency($amount): string
    {
        if ($amount === null || $amount === '' || !is_numeric($amount)) {
            return 'N/A';
        }

        return number_format((float) $amount, 2);
    }

    private function formatPriceBreakupPercent(?float $rate): string
    {
        if ($rate === null) {
            return 'N/A';
        }

        $formatted = rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');

        return $formatted . '%';
    }

    private function resolveCartPriceBreakupTaxRates(
        string $itemCode,
        string $orderCategory,
        string $country,
        string $state,
        string $company = '401'
    ): array {

        $orderCategoryId = (int) $orderCategory;

        // Override for order categories 4 & 6
        if (in_array($orderCategoryId, [4, 6], true)) {
            $gstRate = ($state === 'TN') ? 5 : 12;
        } else {
            $gstRate = 18;
        }

        return [
            'cgst_rate' => $gstRate / 2,
            'sgst_rate' => $gstRate / 2,
        ];
    }

    private function fetchPriceBreakupCustomerContext(): array
    {
        $customerStmt = $this->obconn->prepare("
            SELECT cm.country
            FROM customer_master cm
            WHERE cm.cuno = :cuno
            LIMIT 1
        ");
        $customerStmt->bindValue(':cuno', $this->customer_code, PDO::PARAM_STR);
        $customerStmt->execute();
        $customer = $customerStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'country' => trim((string) ($customer['country'] ?? 'IND')),
            'state' => 'TN',
        ];
    }

    /**
     * @return array{
     *     price_inclusive: float,
     *     price_before_gst: ?float,
     *     cgst_rate: ?float,
     *     sgst_rate: ?float,
     *     cgst_amount: ?float,
     *     sgst_amount: ?float
     * }
     */
    private function computeLinePriceBreakup(array $item, string $orderCategory, array $customerContext): array
    {
        $amounts = $this->computeCartLineGstAmounts(
            (float) ($item['price'] ?? 0),
            (float) ($item['qty'] ?? 0)
        );

        return [
            'price_inclusive' => $amounts['line_total'],
            'price_before_gst' => $amounts['line_base'],
            'freight' => $amounts['freight'],
            'line_gst' => $amounts['line_gst'],
            'cgst_rate' => $amounts['cgst_rate'],
            'sgst_rate' => $amounts['sgst_rate'],
            'cgst_amount' => $amounts['cgst_amount'],
            'sgst_amount' => $amounts['sgst_amount'],
        ];
    }

    private function formatPriceBreakupResponse(array $breakup, array $extra = []): string
    {
        return json_encode(array_merge([
            'status' => true,
            'price_before_gst' => $this->formatPriceBreakupCurrency($breakup['price_before_gst'] ?? null),
            'cgst_percent' => $this->formatPriceBreakupPercent($breakup['cgst_rate'] ?? null),
            'cgst_amount' => $this->formatPriceBreakupCurrency($breakup['cgst_amount'] ?? null),
            'sgst_percent' => $this->formatPriceBreakupPercent($breakup['sgst_rate'] ?? null),
            'sgst_amount' => $this->formatPriceBreakupCurrency($breakup['sgst_amount'] ?? null),
            'freight_amount' => $this->formatPriceBreakupCurrency($breakup['freight'] ?? null),
            'total_price' => $this->formatPriceBreakupCurrency($breakup['price_inclusive'] ?? null),
        ], $extra));
    }

    /**
     * Display-only price breakup for a cart line. Cart price is GST-inclusive;
     * base price and tax components are derived for display only (no DB writes).
     */
    public function getCartPriceBreakup()
    {
        try {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $orderCategory = trim((string) ($_POST['orderCategory'] ?? ''));

            if ($id === false || $id === null || $id <= 0) {
                return json_encode([
                    'status' => false,
                    'message' => 'Invalid cart item.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }


            $cartStmt = $this->obconn->prepare("
                SELECT id, item_code, item_name, price, qty, total_amount
                FROM tbl_vayu_cartitems
                WHERE id = :id
                  AND created_by = :createdBy
                  AND status = 0
                LIMIT 1
            ");
            $cartStmt->bindValue(':id', $id, PDO::PARAM_INT);
            $cartStmt->bindValue(':createdBy', $this->userId, PDO::PARAM_STR);
            $cartStmt->execute();
            $item = $cartStmt->fetch(PDO::FETCH_ASSOC);

            if (!$item) {
                return json_encode([
                    'status' => false,
                    'message' => 'Cart item not found.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $customerContext = $this->fetchPriceBreakupCustomerContext();
            $breakup = $this->computeLinePriceBreakup($item, $orderCategory, $customerContext);

            return $this->formatPriceBreakupResponse($breakup, [
                'item_code' => (string) $item['item_code'],
                'item_name' => (string) $item['item_name'],
            ]);
        } catch (Exception $e) {
            error_log($e->getMessage());

            return json_encode([
                'status' => false,
                'message' => 'Unable to fetch price breakup.',
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    /**
     * Display-only consolidated price breakup for all cart items combined.
     */
    public function getCartOrderPriceBreakup()
    {
        try {
            $orderCategory = trim((string) ($_POST['orderCategory'] ?? ''));
            $customerContext = $this->fetchPriceBreakupCustomerContext();

            $cartStmt = $this->obconn->prepare("
                SELECT id, item_code, item_name, price, qty, total_amount
                FROM tbl_vayu_cartitems
                WHERE created_by = :createdBy
                  AND status = 0
                ORDER BY id
            ");
            $cartStmt->bindValue(':createdBy', $this->userId, PDO::PARAM_STR);
            $cartStmt->execute();
            $items = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!$items) {
                return json_encode([
                    'status' => false,
                    'message' => 'No cart items found.',
                ]);
            }

            $totals = [
                'price_inclusive' => 0.0,
                'price_before_gst' => 0.0,
                'freight' => 0.0,
                'line_gst' => 0.0,
                'cgst_amount' => 0.0,
                'sgst_amount' => 0.0,
                'cgst_rate' => null,
                'sgst_rate' => null,
            ];

            foreach ($items as $item) {
                $lineBreakup = $this->computeLinePriceBreakup($item, $orderCategory, $customerContext);
                $totals['price_inclusive'] += (float) ($lineBreakup['price_inclusive'] ?? 0);
                $totals['price_before_gst'] += (float) ($lineBreakup['price_before_gst'] ?? 0);
                $totals['freight'] += (float) ($lineBreakup['freight'] ?? 0);
                $totals['line_gst'] += (float) ($lineBreakup['line_gst'] ?? 0);
                $totals['cgst_amount'] += (float) ($lineBreakup['cgst_amount'] ?? 0);
                $totals['sgst_amount'] += (float) ($lineBreakup['sgst_amount'] ?? 0);

                if ($totals['cgst_rate'] === null) {
                    $totals['cgst_rate'] = $lineBreakup['cgst_rate'] ?? null;
                    $totals['sgst_rate'] = $lineBreakup['sgst_rate'] ?? null;
                }
            }

            $totals['price_before_gst'] = round($totals['price_before_gst'], 2);
            $totals['freight'] = round($totals['freight'], 2);
            $totals['line_gst'] = round($totals['line_gst'], 2);
            $totals['cgst_amount'] = round($totals['cgst_amount'], 2);
            $totals['sgst_amount'] = round($totals['sgst_amount'], 2);
            $totals['price_inclusive'] = round($totals['price_inclusive'], 2);

            return $this->formatPriceBreakupResponse($totals, [
                'item_count' => count($items),
            ]);
        } catch (Exception $e) {
            error_log($e->getMessage());

            return json_encode([
                'status' => false,
                'message' => 'Unable to fetch order price breakup.',
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }
    public function submitCartApi_BK090826()
    {
        date_default_timezone_set('UTC');

        $datetime = date('Y-m-d\TH:i:s\Z');

        $addrCode  = $_POST['addressCode'];

        $area      = $_POST['area'];

        $indcat    = $_POST['orderCategory'];

        $deladdr   = strtoupper($_POST['addressCode']);

        $addrType = $_POST['deliveryAddressType'];

        $trans     = $_POST['transporter'];

        // $delterms  = $_POST['deliveryTerm'];

        $delterms = "CIF";

        $paycode   = $_POST['paymentTerm'];

        $pono      = $_POST['pono'];

        $frtamount = (isset($_POST['freightAmount']) && $_POST['freightAmount'] !== '') ? $_POST['freightAmount'] : null;

        $cuno     = $this->customer_code;

        $sid      = session_id();

        $addrCode  = $_POST['addressCode'];

        $indcat1    = $_POST['orderCategory'];

        $indcat = "Normal Order";

        $otcode = $_POST['orderCategory'];

        $orderType = $_POST['orderType'];

        $aoseries = ($orderType == 1) ? 'YUU' : 'YUS';

        $cmp = ($orderType == 1) ? 401 : 490;

        $dpst  = ($_POST['orderType'] == 1) ? 'Y0001' : 'Y0011';

        $warehouse = ($_POST['orderType'] == 1) ? 'Y57' : '102';

        $state    = "TN";

        $getEmail = $this->obconn->prepare("SELECT email FROM user_master WHERE username=:username limit 1");

        $getEmail->bindParam(":username", $this->userId);

        $getEmail->execute();

        $fetchEmail = $getEmail->fetch(PDO::FETCH_ASSOC);

        $userEmail = preg_replace('/^\s+|\s+$/u', '', $fetchEmail['email'] ?? '');
        $userEmail = ($userEmail !== '') ? $userEmail : null;



        $cuname = '';
        $street1 = '';
        $street2 = '';
        $city = '';
        $pincode = '';
        $district = '';
        $stateName = '';
        $emailValue = null;
        $pincodeValue = 0;
        $districtValue = null;

        if ($addrType == 1) {

            $getAddr = $this->dpconn->prepare("SELECT * FROM customer_address WHERE adr_code=:addrCode limit 1");

            $getAddr->bindParam(":addrCode", $deladdr);

            $getAddr->execute();

            if ($getAddr->rowCount() > 0) {

                $fetAddr = $getAddr->fetch(PDO::FETCH_ASSOC);

                $cuname = $fetAddr['cuname'];

                $street1 = $fetAddr['st1'];

                $street2 = $fetAddr['st2'];

                $city = $fetAddr['city'];

                $state = isset($fetAddr['state']) ? $fetAddr['state'] : 'TN';

                $country = $fetAddr['country'];

                $pincode = trim((string)($fetAddr['pin'] ?? ''));

                $emailValue =  null; // Added new field 01-07-26

                $pincodeValue =  ($pincode) ? str_replace(' ', '', $pincode) : 000; // Added new field 01-07-26

                $districtValue = $city ?? null; // Added new field 01-07-26
            }
        } else {
            $cuname = trim($_POST['end_customer_name'] ?? '');

            $email     = trim($_POST['end_customer_email'] ?? ''); // Added new field 01-07-26

            $street1   = trim($_POST['street_1'] ?? ''); // Added new field 01-07-26

            $street2   = trim($_POST['street_2'] ?? ''); // Added new field 01-07-26

            $city      = trim($_POST['city'] ?? ''); // Added new field 01-07-26

            $stateName = trim($_POST['state'] ?? ''); // Full state name for display/storage

            $state = trim($_POST['state_code'] ?? ''); // Added new field 01-07-26
            if ($state === '') {
                $state = 'TN';
            }

            $district  = trim($_POST['district'] ?? ''); // Added new field 01-07-26

            $pincode   = trim($_POST['pincode'] ?? ''); // Added new field 01-07-26

            $emailValue = ($email !== '') ? $email : null; // Added new field 01-07-26

            $pincodeValue = ($pincode !== '') ? $pincode : 000; // Added new field 01-07-26

            $districtValue = ($district !== '') ? $district : null; // Added new field 01-07-26

            // Persist end-customer delivery details; empty delivery_code marks end-customer orders.
            $deladdr = $street1 . '<br> - <br>' .
                $street2 . '<br> - <br>' .
                $city . '<br> - <br>' .
                $stateName . '<br> - <br>' .
                $district . '<br> - <br>' .
                $pincode;
            $addrCode = '';
        }


        $bearerToken = $this->getBearerTokenLN();

        if ($bearerToken) {
            try {

                $this->obconn->beginTransaction();

                $rs = $this->obconn->prepare("select to_char(current_date,'YYMMDD') as ymd");

                $rs->execute();

                $getData = $rs->fetch(PDO::FETCH_ASSOC);

                $ymd = $getData['ymd'];

                $rs = $this->obconn->prepare("select nextval('dp_spares') as slno");

                $rs->execute();

                $getData = $rs->fetch(PDO::FETCH_ASSOC);

                $slno = $getData['slno'];

                $slno = str_pad($slno, 4, "0", STR_PAD_LEFT);

                $refno = "E/UNITS/" . $ymd . $slno;

                $cartStmt = $this->obconn->prepare("SELECT item_code,item_name,qty,price,total_amount FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0");

                $cartStmt->execute([
                    ':createdBy' => $this->userId
                ]);

                $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($cartItems)) {

                    throw new Exception("Cart is empty.");
                }



                $stmt = $this->obconn->prepare("SELECT max(substr(indent_number,7,9)) AS maxindno FROM 
                plexecom_customer_units15062026 WHERE areacode = :area AND indent_date >= '01.04.2022'");

                $stmt->execute([
                    ':area' => $area
                ]);

                $maxIndno = $stmt->fetchColumn();

                $letter = substr($maxIndno, 0, 1);

                $number = substr($maxIndno, 1, 2);

                $letter = $letter ?: 'A';

                $number = $number ?: 0;

                if ($number == 99) {

                    $letter = chr(ord($letter) + 1);

                    $number = 1;
                } else {

                    $number++;
                }

                $number   = str_pad($number, 2, "0", STR_PAD_LEFT);

                $newIndno = $indcat1 . 'N' . $letter . $number;


                $customerStmt = $this->obconn->prepare("SELECT cm.adr_code, cm.country,ca.custaddr FROM customer_master cm LEFT JOIN customer_address ca ON ca.adr_code = cm.adr_code AND ca.cuno = cm.cuno WHERE cm.cuno=:cuno ");

                $customerStmt->execute([
                    ':cuno' => $cuno
                ]);

                $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

                $adrcode = $customer['adr_code'];

                $country = trim($customer['country']);

                $invaddr = pg_escape_string($customer['custaddr']);


                $dpstStmt = $this->obconn->prepare("SELECT product_group FROM dpst_master WHERE dpst_code = :dpst");

                $dpstStmt->execute([':dpst' => $dpst]);

                $div = $dpstStmt->fetchColumn();

                $indent_number = $div . substr($area, 2, 2) . 'A' . $newIndno;

                $seqStmt = $this->obconn->prepare("SELECT nextval('plexecom_unique_sequence')");

                $productStmt = $this->obconn->prepare("SELECT tpldesc, excisable, warehouse, otcode, mc, vc, fc, cos,dealer_price FROM product_master_vayu WHERE tplcode = :tplcode AND dpst = :dpst");

                $hsnStmt = $this->obconn->prepare("SELECT substr(replace(hsn,':',''),1,4) AS hsn FROM elgi_item_master WHERE item_code = :tplcode");

                $xml = "";

                $xml .= "<?xml version='1.0' encoding='UTF-8'?>
                <messageRequest>
                    <documentName>Process.SalesOrder</documentName>
                    <fromLogicalId>lid://infor.ims.ho_mscrm</fromLogicalId> 
                    <toLogicalId>lid://default</toLogicalId> 
                        <messageId>lid://infor.ims.mscrm_sync_salesorder_" . $datetime . "</messageId> 
                        <document>
                        <value>			
                    <![CDATA[
                <ProcessSalesOrder	xmlns='http://schema.infor.com/InforOAGIS/2'
                    xmlns:xsi='http://www.w3.org/2001/XMLSchema-instance'
                    xsi:schemaLocation='http://schema.infor.com/InforOAGIS/2 http://schema.infor.com/trunk/InforOAGIS/BODs/Developer/ProcessSalesOrder.xsd'
                    xmlns:xsd='http://www.w3.org/2001/XMLSchema'
                    releaseID='9.2'
                    versionID='2.5.0'>
                    <ApplicationArea>
                    <Sender>
                            <LogicalID>lid://infor.ims.mscrm</LogicalID>
                            <ComponentID>crm</ComponentID> 
                            <ConfirmationCode>OnError</ConfirmationCode>
                        </Sender><CreationDateTime>" . $datetime . "</CreationDateTime><BODID>infor-nid:infor.ln:401::" . $refno . ":?SalesOrder&amp;verb=Sync</BODID>
                    </ApplicationArea>
                    <DataArea>
                        <Process>
                            <TenantID>ELGI2_PRD</TenantID> 
                            <AccountingEntityID>" . $cmp . "</AccountingEntityID> 
                            <LocationID>S_" . $cmp . "</LocationID>
                            <ActionCriteria>
                                <ActionExpression actionCode='Add' />
                            </ActionCriteria>
                        </Process>
                <SalesOrder>
                <SalesOrderHeader>
                    <DocumentID agencyRole='Supplier'>
                        <ID>" . $refno . "</ID>
                    </DocumentID>
                    <AlternateDocumentID agencyRole='Customer'><ID>" . $refno . "</ID></AlternateDocumentID>
                    <DocumentDateTime>" . $datetime . "</DocumentDateTime><Status><Code>Open</Code></Status>
                    <SupplierParty>
                    <Location type='Office'>
                        <ID>" . $dpst . "</ID> 
                    </Location>
                    </SupplierParty>
                    <CustomerParty>
                        <PartyIDs><ID>" . $cuno . "</ID></PartyIDs>
                    </CustomerParty> 
                    <ShipToParty>
                            <PartyIDs>
                                <ID>" . $cuno . "</ID>
                            </PartyIDs>
                            <Location>
                            <Address type='Discrete'>
                            <AttentionOfName>" . $cuname . "</AttentionOfName>
                            <StreetName>" . $street1 . "</StreetName>
                            <BuildingName>" . $street2 . "</BuildingName>
                            <Floor></Floor>
                            <CityName>" . $city . "</CityName>
                            <CountrySubDivisionCode>" . $state . "</CountrySubDivisionCode>
                            <CountryCode>IN</CountryCode>
                            <PostalCode>" . $pincode . "</PostalCode>
                            </Address>
                            </Location>
                    </ShipToParty>
                    <TransportationTerm>
                        <IncotermsCode>" . $delterms . "</IncotermsCode>
                    </TransportationTerm>
                    <PaymentTerm>
                        <IDs><ID>" . $paycode . "</ID></IDs>
                    </PaymentTerm>
                    <RequestedShipDateTime>" . $datetime . "</RequestedShipDateTime> 
                    <UserArea>
                        <Property>
                        <NameValue name='ln.Area' type='StringType'>051</NameValue>
                        </Property>
                         <Property>
                        <NameValue name='ln.SalesPriceList' type='StringType'>VAY</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='Ln.CRMMAIL' type='StringType'>" . $userEmail . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='ln.CRMID' type='StringType'>" . $refno . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.PriceOverride' type='StringType'>N</NameValue></Property>
                        <Property>
                        <NameValue name='crm.AccountType' type='StringType'>C</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.OrderCategory' type='StringType'>" . $indcat . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.OrderType' type='StringType'>" . $indcat . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.TODApplicable' type='StringType'>N</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.CustomerState' type='StringType'>" . $state . "</NameValue>
                        </Property>
                    </UserArea>
                    <SalesPersonReference>
                        <IDs><ID>" . $this->userId . "</ID></IDs>
                    <SalesPersonRole>Internal</SalesPersonRole>
                </SalesPersonReference>
                </SalesOrderHeader>";

                $line = 10;

                foreach ($cartItems as $item) {

                    $tplcode = $item['item_code'];

                    $productStmt->execute([
                        ':tplcode' => $tplcode,
                        ':dpst'    => $dpst
                    ]);

                    $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$product) {
                        continue;
                    }

                    $seqStmt->execute();

                    $seqid = $seqStmt->fetchColumn();

                    $hsnStmt->execute([
                        ':tplcode' => $tplcode
                    ]);

                    $hsn = $hsnStmt->fetchColumn();

                    $taxColumn = ($country == 'IND' && $state == 'TN') ? 'sgst' : 'igst';

                    $taxStmt = $this->obconn->prepare("SELECT {$taxColumn} AS taxcode FROM gst_hsn WHERE replace(hsn,':','') = :hsn AND company = :company");

                    $taxStmt->execute([
                        ':hsn'     => $hsn,
                        ':company' => $cmp
                    ]);

                    $taxcode = $taxStmt->fetchColumn();

                    if (in_array($indcat, [4, 6])) {
                        $taxcode = ($state == 'TN') ? 'GSTAG05' : 'GSTAG62';
                    }

                    $xml .= "<SalesOrderLine>
                    
                    <LineNumber>" . $line . "</LineNumber>

                    <Item>
                        <ItemID><ID>" . $tplcode . "</ID></ItemID>
                    </Item>

                    <Quantity unitCode='NOS'>" . $item['qty'] . "</Quantity>

                    <UnitPrice>
                        <Amount>" . $item['total_amount'] . "</Amount>
                        <PerQuantity unitCode='NOS'>" . $item['qty'] . "</PerQuantity>
                    </UnitPrice>

                    <UserArea>
                        <Property>
                        <NameValue name='ln.HSNCode' type='StringType'>80:11</NameValue>
                        </Property>
            
                        <Property><NameValue name='ln.Motor' type='StringType'>ELGI</NameValue>
                        </Property>
                    </UserArea>

                    <CarrierParty>
                        <PartyIDs>
                            <ID>TC3</ID>
                        </PartyIDs>
                    </CarrierParty>

                    <ShipFromParty>
                        <Location type='Warehouse'>
                            <ID>W_" . $warehouse . "</ID>
                        </Location>
                    </ShipFromParty>
                    
                    </SalesOrderLine>";

                    $line += 10;

                    $insertStmt = $this->obconn->prepare("INSERT INTO plexecom_customer_units(usr_name,emp_code,cuno,cuname,areacode,pono,indent_category,indent_number,indent_date,order_time,transporter,delterms_code,delivery_date,invaddr,email, pincode,district,deladdr,dpst,tplcode,price,qty,salestax_code,sessionid,paycode,insby,edi_cuno,seqid,status,aoseries,otcode,warehouse,edi_delivery_date,edi_delivery_code,tpldesc,mc,vc,fc,cos,delivery_code,frtamount,company,adrcode,refno,hsn,state,country,edistatus,edi_date)VALUES(:uname,:emp_code,:cuno,:cname,:area,:pono,:indcat,:indno,current_date,CURRENT_TIME,:trans,:delterms,:deldate,:invaddr,:email,:pincode,:district,:deladdr,:dpst,:tplcode,:price,:qty,:taxcode,:sid,:paycode,:insby,:edi_cuno,:seqid,:status,:aoseries,:otcode,:warehouse,:edi_delivery_date,:edi_delivery_code,:tpldesc,:mcval,:vcval,:fcval,:cosval,:shipto,:frtamount,:cmp,:adrcode,:refno,:hsn,:state,:country,:edistatus,:edi_date)");


                    $success = $insertStmt->execute([
                        ':uname'             => $this->userId,

                        ':emp_code'          => '102464',

                        ':cuno'              => $cuno,

                        ':cname'             => ($addrType == 2) ? $cuname : '',

                        ':area'              => $area,

                        ':pono'              => $pono,

                        ':indcat'            => $indcat1,

                        ':indno'             => $indent_number,

                        ':trans'             => $trans,

                        ':delterms'          => $delterms,

                        ':deldate'           => date('d.m.Y'),

                        ':invaddr'           => $invaddr,

                        ':email'             => $emailValue,

                        ':pincode'           => $pincodeValue,

                        ':district'          => $districtValue,

                        ':deladdr'           => $deladdr,

                        ':dpst'              => $dpst,

                        ':tplcode'           => $tplcode,

                        ':price'             => $item['total_amount'],

                        ':qty'               => $item['qty'],

                        ':taxcode'           => $taxcode,

                        ':sid'               => $sid,

                        ':paycode'           => $paycode,

                        ':insby'             => '',

                        ':edi_cuno'          => $cuno,

                        ':seqid'             => $seqid,

                        ':status'            => 'A',

                        ':aoseries'          => $aoseries,

                        ':otcode'            => $otcode,

                        ':warehouse'         => $product['warehouse'],

                        ':edi_delivery_date' => date('d.m.Y'),

                        ':edi_delivery_code' => ($addrType == 2) ? '' : $deladdr,

                        ':tpldesc'           => $product['tpldesc'],

                        ':mcval'             => ($product['mc'] === '' || $product['mc'] === null) ? null : $product['mc'],

                        ':vcval'             => ($product['vc'] === '' || $product['vc'] === null) ? null : $product['vc'],

                        ':fcval'             => ($product['fc'] === '' || $product['fc'] === null) ? null : $product['fc'],

                        ':cosval'            => ($product['cos'] === '' || $product['cos'] === null) ? null : $product['cos'],

                        ':shipto'            => $addrCode,

                        ':frtamount'         => $frtamount,

                        ':cmp'               => $cmp,

                        ':adrcode'           => $adrcode,

                        ':refno'             => $refno,

                        ':hsn'               => "80:11",

                        ':state'            => (!empty(trim((string)$state))) ? trim($state) : 'TN',

                        ':country'           => $country,

                        ':edistatus'         => 'Y',

                        ':edi_date'          => date('d.m.Y')

                    ]);


                    if (!$success) {

                        $this->obconn->rollBack();

                        return json_encode([
                            'status'  => 'error',
                            'message' => "Error in request"
                        ]);
                    }
                }

                $xml .= " </SalesOrder>
                </DataArea>
                </ProcessSalesOrder>]]>
                </value>
                <encoding>NONE</encoding>		
                <characterSet>UTF-8</characterSet> 
                </document>
                </messageRequest>";


                $url = "https://mingle-ionapi.eu1.inforcloudsuite.com/ELGI_TST/IONSERVICES/api/ion/messaging/service/v2/message";

                $maxRetries = 3;

                $retryDelay = 1;

                $ch = null;

                for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {

                    $ch = curl_init();

                    curl_setopt_array($ch, [
                        CURLOPT_URL            => $url,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST           => true,
                        CURLOPT_POSTFIELDS     => $xml,
                        CURLOPT_HTTPHEADER     => [
                            "Content-Type: application/xml; charset=UTF-8",
                            "Authorization: Bearer $bearerToken"
                        ],
                        CURLOPT_SSL_VERIFYPEER => true,
                        CURLOPT_SSL_VERIFYHOST => 2,
                        CURLOPT_CONNECTTIMEOUT => 30,
                        CURLOPT_TIMEOUT        => 60,
                        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4
                    ]);

                    $response = curl_exec($ch);

                    $errno    = curl_errno($ch);

                    $error    = curl_error($ch);

                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                    curl_close($ch);

                    if ($errno == 0) {
                        break;
                    }

                    error_log("Attempt {$attempt}: cURL Error {$errno} - {$error}");

                    if ($errno == CURLE_COULDNT_CONNECT && $attempt < $maxRetries) {
                        sleep($retryDelay);
                        continue;
                    }

                    throw new Exception("cURL Error {$errno}: {$error}");
                }


                $response = curl_exec($ch);

                $errno    = curl_errno($ch);

                $error    = curl_error($ch);

                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                curl_close($ch);

                if ($errno != 0) {
                    return json_encode(["status" => ($data['message'] ?? 'Unknown error')]);
                }

                $data = json_decode($response, true);

                $deleteStmt = $this->obconn->prepare("DELETE FROM tbl_vayu_cartitems WHERE created_by = :createdBy
                AND status = 0");

                $deleteStmt->execute([
                    ':createdBy' => $this->userId
                ]);

                $this->stampOrderEndCustomerId($refno, $addrType);

                $this->obconn->commit();

                if ($httpCode == 201 && isset($data['status']) && $data['status'] === 'OK') {
                    return json_encode([
                        'status'   => $refno,
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                } else {
                    return json_encode(["status" => ($data['message'] ?? 'Unknown error')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                }
            } catch (Exception $e) {

                if ($this->obconn->inTransaction()) {

                    $this->obconn->rollBack();
                }

                error_log(
                    "[" . date('Y-m-d H:i:s') . "] " .
                        "User: {$this->userId} | " .
                        "Error: {$e->getMessage()} | " .
                        "Line: {$e->getLine()}"
                );

                return json_encode([
                    'status'  => 'error',
                    'message' => $e->getMessage() . $e->getLine()
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }
        }
    }

    public function submitCartApi()
    {
        date_default_timezone_set('UTC');

        $datetime = date('Y-m-d\TH:i:s\Z');

        $addrCode  = $_POST['addressCode'];

        $area      = $_POST['area'];

        $indcat    = $_POST['orderCategory'];

        $deladdr   = strtoupper($_POST['addressCode']);

        $addrType = $_POST['deliveryAddressType'];

        $trans     = $_POST['transporter'];

        $delterms  = trim((string) ($_POST['deliveryTerm'] ?? 'CIF'));

        $paycode   = $_POST['paymentTerm'];

        $pono      = $_POST['pono'];

        $frtamount = (isset($_POST['freightAmount']) && $_POST['freightAmount'] !== '') ? $_POST['freightAmount'] : null;

        $cuno     = $this->customer_code;

        $sid      = session_id();

        $addrCode  = $_POST['addressCode'];

        $indcat1    = $_POST['orderCategory'];

        $indcat = "Normal Order";

        $otcode = $_POST['orderCategory'];

        $orderType = $_POST['orderType'];

        $aoseries = ($orderType == 1) ? 'YUU' : 'YUS';

        $cmp = ($orderType == 1) ? 401 : 490;

        $dpst  = ($_POST['orderType'] == 1) ? 'Y0001' : 'Y0011';

        $warehouse = ($_POST['orderType'] == 1) ? 'Y57' : '102';

        $state    = "TN";

        $getEmail = $this->obconn->prepare("SELECT email FROM user_master WHERE username=:username limit 1");

        $getEmail->bindParam(":username", $this->userId);

        $getEmail->execute();

        $fetchEmail = $getEmail->fetch(PDO::FETCH_ASSOC);

        $userEmail = preg_replace('/^\s+|\s+$/u', '', $fetchEmail['email'] ?? '');
        $userEmail = ($userEmail !== '') ? $userEmail : null;



        $cuname = '';
        $street1 = '';
        $street2 = '';
        $city = '';
        $pincode = '';
        $district = '';
        $stateName = '';
        $emailValue = null;
        $pincodeValue = 0;
        $districtValue = null;

        if ($addrType == 1) {

            $getAddr = $this->dpconn->prepare("SELECT * FROM customer_address WHERE adr_code=:addrCode limit 1");

            $getAddr->bindParam(":addrCode", $deladdr);

            $getAddr->execute();

            if ($getAddr->rowCount() > 0) {

                $fetAddr = $getAddr->fetch(PDO::FETCH_ASSOC);

                $cuname = $fetAddr['cuname'];

                $street1 = $fetAddr['st1'];

                $street2 = $fetAddr['st2'];

                $city = $fetAddr['city'];

                $state = isset($fetAddr['state']) ? $fetAddr['state'] : 'TN';

                $country = $fetAddr['country'];

                $pincode = trim((string)($fetAddr['pin'] ?? ''));

                $emailValue =  null; // Added new field 01-07-26

                $pincodeValue =  ($pincode) ? str_replace(' ', '', $pincode) : 000; // Added new field 01-07-26

                $districtValue = $city ?? null; // Added new field 01-07-26
            }
        } else {
            $cuname = trim($_POST['end_customer_name'] ?? '');

            $email     = trim($_POST['end_customer_email'] ?? ''); // Added new field 01-07-26

            $street1   = trim($_POST['street_1'] ?? ''); // Added new field 01-07-26

            $street2   = trim($_POST['street_2'] ?? ''); // Added new field 01-07-26

            $city      = trim($_POST['city'] ?? ''); // Added new field 01-07-26

            $stateName = trim($_POST['state'] ?? ''); // Full state name for display/storage

            $state = trim($_POST['state_code'] ?? ''); // Added new field 01-07-26
            if ($state === '') {
                $state = 'TN';
            }

            $district  = trim($_POST['district'] ?? ''); // Added new field 01-07-26

            $pincode   = trim($_POST['pincode'] ?? ''); // Added new field 01-07-26

            $emailValue = ($email !== '') ? $email : null; // Added new field 01-07-26

            $pincodeValue = ($pincode !== '') ? $pincode : 000; // Added new field 01-07-26

            $districtValue = ($district !== '') ? $district : null; // Added new field 01-07-26

            // Persist end-customer delivery details; empty delivery_code marks end-customer orders.
            $deladdr = $street1 . '<br> - <br>' .
                $street2 . '<br> - <br>' .
                $city . '<br> - <br>' .
                $stateName . '<br> - <br>' .
                $district . '<br> - <br>' .
                $pincode;
            $addrCode = '';
        }


        // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
        $approvalBlockMessage = $this->orderApprovalSubmitBlockMessage();
        if ($approvalBlockMessage !== null) {
            return json_encode([
                'status' => false,
                'message' => $approvalBlockMessage,
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }

        $bearerToken = $this->getBearerTokenLN();

        if ($bearerToken) {
            try {
                $this->obconn->beginTransaction();

                $rs = $this->obconn->prepare("select to_char(current_date,'YYMMDD') as ymd");

                $rs->execute();

                $getData = $rs->fetch(PDO::FETCH_ASSOC);

                $ymd = $getData['ymd'];

                $rs = $this->obconn->prepare("select nextval('dp_spares') as slno");

                $rs->execute();

                $getData = $rs->fetch(PDO::FETCH_ASSOC);

                $slno = $getData['slno'];

                $slno = str_pad($slno, 4, "0", STR_PAD_LEFT);

                $refno = "E/UNITS/" . $ymd . $slno;

                // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
                $cartStmt = $this->obconn->prepare("SELECT item_code,item_name,qty,price,total_amount,price_type FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0 AND " . order_approval_submittable_sql());

                $cartStmt->execute([
                    ':createdBy' => $this->userId
                ]);

                $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($cartItems)) {

                    throw new Exception("Cart is empty.");
                }



                $stmt = $this->obconn->prepare("SELECT max(substr(indent_number,7,9)) AS maxindno FROM 
                plexecom_customer_units WHERE areacode = :area AND indent_date >= '01.04.2022'");

                $stmt->execute([
                    ':area' => $area
                ]);

                $maxIndno = $stmt->fetchColumn();

                $letter = substr($maxIndno, 0, 1);

                $number = substr($maxIndno, 1, 2);

                $letter = $letter ?: 'A';

                $number = $number ?: 0;

                if ($number == 99) {

                    $letter = chr(ord($letter) + 1);

                    $number = 1;
                } else {

                    $number++;
                }

                $number   = str_pad($number, 2, "0", STR_PAD_LEFT);

                $newIndno = $indcat1 . 'N' . $letter . $number;


                $customerStmt = $this->obconn->prepare("SELECT cm.adr_code, cm.country,ca.custaddr FROM customer_master cm LEFT JOIN customer_address ca ON ca.adr_code = cm.adr_code AND ca.cuno = cm.cuno WHERE cm.cuno=:cuno ");

                $customerStmt->execute([
                    ':cuno' => $cuno
                ]);

                $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

                $adrcode = $customer['adr_code'];

                $country = trim($customer['country']);

                $invaddr = pg_escape_string($customer['custaddr']);


                $dpstStmt = $this->obconn->prepare("SELECT product_group FROM dpst_master WHERE dpst_code = :dpst");

                $dpstStmt->execute([':dpst' => $dpst]);

                $div = $dpstStmt->fetchColumn();

                $indent_number = $div . substr($area, 2, 2) . 'A' . $newIndno;

                $seqStmt = $this->obconn->prepare("SELECT nextval('plexecom_unique_sequence')");

                $productStmt = $this->obconn->prepare("SELECT tpldesc, excisable, warehouse, otcode, mc, vc, fc, cos,dealer_price FROM product_master_vayu WHERE tplcode = :tplcode AND dpst = :dpst");

                $hsnStmt = $this->obconn->prepare("SELECT substr(replace(hsn,':',''),1,4) AS hsn FROM elgi_item_master WHERE item_code = :tplcode");

                $xml = "";

                $xml .= "<?xml version='1.0' encoding='UTF-8'?>
                <messageRequest>
                    <documentName>Process.SalesOrder</documentName>
                    <fromLogicalId>lid://infor.ims.ho_mscrm</fromLogicalId> 
                    <toLogicalId>lid://default</toLogicalId> 
                        <messageId>lid://infor.ims.mscrm_sync_salesorder_" . $datetime . "</messageId> 
                        <document>
                        <value>			
                    <![CDATA[
                <ProcessSalesOrder	xmlns='http://schema.infor.com/InforOAGIS/2'
                    xmlns:xsi='http://www.w3.org/2001/XMLSchema-instance'
                    xsi:schemaLocation='http://schema.infor.com/InforOAGIS/2 http://schema.infor.com/trunk/InforOAGIS/BODs/Developer/ProcessSalesOrder.xsd'
                    xmlns:xsd='http://www.w3.org/2001/XMLSchema'
                    releaseID='9.2'
                    versionID='2.5.0'>
                    <ApplicationArea>
                    <Sender>
                            <LogicalID>lid://infor.ims.mscrm</LogicalID>
                            <ComponentID>crm</ComponentID> 
                            <ConfirmationCode>OnError</ConfirmationCode>
                        </Sender><CreationDateTime>" . $datetime . "</CreationDateTime><BODID>infor-nid:infor.ln:401::" . $refno . ":?SalesOrder&amp;verb=Sync</BODID>
                    </ApplicationArea>
                    <DataArea>
                        <Process>
                            <TenantID>ELGI2_PRD</TenantID> 
                            <AccountingEntityID>" . $cmp . "</AccountingEntityID> 
                            <LocationID>S_" . $cmp . "</LocationID>
                            <ActionCriteria>
                                <ActionExpression actionCode='Add' />
                            </ActionCriteria>
                        </Process>
                <SalesOrder>
                <SalesOrderHeader>
                    <DocumentID agencyRole='Supplier'>
                        <ID>" . $refno . "</ID>
                    </DocumentID>
                    <AlternateDocumentID agencyRole='Customer'><ID>" . $refno . "</ID></AlternateDocumentID>
                    <DocumentDateTime>" . $datetime . "</DocumentDateTime><Status><Code>Open</Code></Status>
                    <SupplierParty>
                    <Location type='Office'>
                        <ID>" . $dpst . "</ID> 
                    </Location>
                    </SupplierParty>
                    <CustomerParty>
                        <PartyIDs><ID>" . $cuno . "</ID></PartyIDs>
                    </CustomerParty> 
                    <ShipToParty>
                            <PartyIDs>
                                <ID>" . $cuno . "</ID>
                            </PartyIDs>
                            <Location>
                            <Address type='Discrete'>
                            <AttentionOfName>" . $cuname . "</AttentionOfName>
                            <StreetName>" . $street1 . "</StreetName>
                            <BuildingName>" . $street2 . "</BuildingName>
                            <Floor></Floor>
                            <CityName>" . $city . "</CityName>
                            <CountrySubDivisionCode>" . $state . "</CountrySubDivisionCode>
                            <CountryCode>IN</CountryCode>
                            <PostalCode>" . $pincode . "</PostalCode>
                            </Address>
                            </Location>
                    </ShipToParty>
                    <TransportationTerm>
                        <IncotermsCode>" . $delterms . "</IncotermsCode>
                    </TransportationTerm>
                    <PaymentTerm>
                        <IDs><ID>" . $paycode . "</ID></IDs>
                    </PaymentTerm>
                    <RequestedShipDateTime>" . $datetime . "</RequestedShipDateTime> 
                    <UserArea>
                        <Property>
                        <NameValue name='ln.Area' type='StringType'>051</NameValue>
                        </Property>
                         <Property>
                        <NameValue name='ln.SalesPriceList' type='StringType'>VAY</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='Ln.CRMMAIL' type='StringType'>" . $userEmail . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='ln.CRMID' type='StringType'>" . $refno . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.PriceOverride' type='StringType'>N</NameValue></Property>
                        <Property>
                        <NameValue name='crm.AccountType' type='StringType'>C</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.OrderCategory' type='StringType'>" . $indcat . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.OrderType' type='StringType'>" . $indcat . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.TODApplicable' type='StringType'>N</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.CustomerState' type='StringType'>" . $state . "</NameValue>
                        </Property>
                    </UserArea>
                    <SalesPersonReference>
                        <IDs><ID>" . $this->userId . "</ID></IDs>
                    <SalesPersonRole>Internal</SalesPersonRole>
                </SalesPersonReference>
                </SalesOrderHeader>";

                $line = 10;

                foreach ($cartItems as $item) {

                    $tplcode = $item['item_code'];

                    $productStmt->execute([
                        ':tplcode' => $tplcode,
                        ':dpst'    => $dpst
                    ]);

                    $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$product) {
                        continue;
                    }

                    $seqStmt->execute();

                    $seqid = $seqStmt->fetchColumn();

                    $hsnStmt->execute([
                        ':tplcode' => $tplcode
                    ]);

                    $hsn = $hsnStmt->fetchColumn();

                    $taxColumn = ($country == 'IND' && $state == 'TN') ? 'sgst' : 'igst';

                    $taxStmt = $this->obconn->prepare("SELECT {$taxColumn} AS taxcode FROM gst_hsn WHERE replace(hsn,':','') = :hsn AND company = :company");

                    $taxStmt->execute([
                        ':hsn'     => $hsn,
                        ':company' => $cmp
                    ]);

                    $taxcode = $taxStmt->fetchColumn();

                    if (in_array($indcat, [4, 6])) {
                        $taxcode = ($state == 'TN') ? 'GSTAG05' : 'GSTAG62';
                    }

                    $xml .= "<SalesOrderLine>
                    
                    <LineNumber>" . $line . "</LineNumber>

                    <Item>
                        <ItemID><ID>" . $tplcode . "</ID></ItemID>
                    </Item>

                    <Quantity unitCode='NOS'>" . $item['qty'] . "</Quantity>

                    <UnitPrice>
                        <Amount>" . $item['total_amount'] . "</Amount>
                        <PerQuantity unitCode='NOS'>" . $item['qty'] . "</PerQuantity>
                    </UnitPrice>

                    <UserArea>
                        <Property>
                        <NameValue name='ln.HSNCode' type='StringType'>80:11</NameValue>
                        </Property>
            
                        <Property><NameValue name='ln.Motor' type='StringType'>ELGI</NameValue>
                        </Property>
                    </UserArea>

                    <CarrierParty>
                        <PartyIDs>
                            <ID>TC3</ID>
                        </PartyIDs>
                    </CarrierParty>

                    <ShipFromParty>
                        <Location type='Warehouse'>
                            <ID>W_" . $warehouse . "</ID>
                        </Location>
                    </ShipFromParty>
                    
                    </SalesOrderLine>";

                    $line += 10;

                    $insertStmt = $this->obconn->prepare("INSERT INTO plexecom_customer_units(usr_name,emp_code,cuno,cuname,areacode,pono,indent_category,indent_number,indent_date,order_time,transporter,delterms_code,delivery_date,invaddr,email, pincode,district,deladdr,dpst,tplcode,price,price_type,qty,salestax_code,sessionid,paycode,insby,edi_cuno,seqid,status,aoseries,otcode,warehouse,edi_delivery_date,edi_delivery_code,tpldesc,mc,vc,fc,cos,delivery_code,frtamount,company,adrcode,refno,hsn,state,country,edistatus,edi_date)VALUES(:uname,:emp_code,:cuno,:cname,:area,:pono,:indcat,:indno,current_date,CURRENT_TIME,:trans,:delterms,:deldate,:invaddr,:email,:pincode,:district,:deladdr,:dpst,:tplcode,:price,:price_type,:qty,:taxcode,:sid,:paycode,:insby,:edi_cuno,:seqid,:status,:aoseries,:otcode,:warehouse,:edi_delivery_date,:edi_delivery_code,:tpldesc,:mcval,:vcval,:fcval,:cosval,:shipto,:frtamount,:cmp,:adrcode,:refno,:hsn,:state,:country,:edistatus,:edi_date)");


                    $success = $insertStmt->execute([
                        ':uname'             => $this->userId,

                        ':emp_code'          => '102464',

                        ':cuno'              => $cuno,

                        ':cname'             => ($addrType == 2) ? $cuname : '',

                        ':area'              => $area,

                        ':pono'              => $pono,

                        ':indcat'            => $indcat1,

                        ':indno'             => $indent_number,

                        ':trans'             => $trans,

                        ':delterms'          => $delterms,

                        ':deldate'           => date('d.m.Y'),

                        ':invaddr'           => $invaddr,

                        ':email'             => $emailValue,

                        ':pincode'           => $pincodeValue,

                        ':district'          => $districtValue,

                        ':deladdr'           => $deladdr,

                        ':dpst'              => $dpst,

                        ':tplcode'           => $tplcode,

                        ':price'             => $item['total_amount'],

                        ':price_type'        => cart_normalize_price_type($item['price_type'] ?? 'clp'),

                        ':qty'               => $item['qty'],

                        ':taxcode'           => $taxcode,

                        ':sid'               => $sid,

                        ':paycode'           => $paycode,

                        ':insby'             => '',

                        ':edi_cuno'          => $cuno,

                        ':seqid'             => $seqid,

                        ':status'            => 'A',

                        ':aoseries'          => $aoseries,

                        ':otcode'            => $otcode,

                        ':warehouse'         => $product['warehouse'],

                        ':edi_delivery_date' => date('d.m.Y'),

                        ':edi_delivery_code' => ($addrType == 2) ? '' : $deladdr,

                        ':tpldesc'           => $product['tpldesc'],

                        ':mcval'             => ($product['mc'] === '' || $product['mc'] === null) ? null : $product['mc'],

                        ':vcval'             => ($product['vc'] === '' || $product['vc'] === null) ? null : $product['vc'],

                        ':fcval'             => ($product['fc'] === '' || $product['fc'] === null) ? null : $product['fc'],

                        ':cosval'            => ($product['cos'] === '' || $product['cos'] === null) ? null : $product['cos'],

                        ':shipto'            => $addrCode,

                        ':frtamount'         => $frtamount,

                        ':cmp'               => $cmp,

                        ':adrcode'           => $adrcode,

                        ':refno'             => $refno,

                        ':hsn'               => "80:11",

                        ':state'            => (!empty(trim((string)$state))) ? trim($state) : 'TN',

                        ':country'           => $country,

                        ':edistatus'         => 'Y',

                        ':edi_date'          => date('d.m.Y')

                    ]);


                    if (!$success) {

                        $this->obconn->rollBack();

                        return json_encode([
                            'status'  => 'error',
                            'message' => "Error in request"
                        ]);
                    }
                }

                $xml .= " </SalesOrder>
                </DataArea>
                </ProcessSalesOrder>]]>
                </value>
                <encoding>NONE</encoding>		
                <characterSet>UTF-8</characterSet> 
                </document>
                </messageRequest>";

                $url = "https://mingle-ionapi.eu1.inforcloudsuite.com/ELGI_TST/IONSERVICES/api/ion/messaging/service/v2/message";

                $maxRetries = 3;

                $retryDelay = 1;

                $ch = null;

                for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {

                    $ch = curl_init();

                    curl_setopt_array($ch, [
                        CURLOPT_URL            => $url,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST           => true,
                        CURLOPT_POSTFIELDS     => $xml,
                        CURLOPT_HTTPHEADER     => [
                            "Content-Type: application/xml; charset=UTF-8",
                            "Authorization: Bearer $bearerToken"
                        ],
                        CURLOPT_SSL_VERIFYPEER => true,
                        CURLOPT_SSL_VERIFYHOST => 2,
                        CURLOPT_CONNECTTIMEOUT => 30,
                        CURLOPT_TIMEOUT        => 60,
                        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4
                    ]);

                    $response = curl_exec($ch);

                    $errno    = curl_errno($ch);

                    $error    = curl_error($ch);

                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                    curl_close($ch);

                    if ($errno == 0) {
                        break;
                    }

                    error_log("Attempt {$attempt}: cURL Error {$errno} - {$error}");

                    if ($errno == CURLE_COULDNT_CONNECT && $attempt < $maxRetries) {
                        sleep($retryDelay);
                        continue;
                    }

                    throw new Exception("cURL Error {$errno}: {$error}");
                }


                $response = curl_exec($ch);

                $errno    = curl_errno($ch);

                $error    = curl_error($ch);

                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

                curl_close($ch);

                if ($errno != 0) {
                    return json_encode(["status" => ($data['message'] ?? 'Unknown error')]);
                }

                $data = json_decode($response, true);

                // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
                $deleteStmt = $this->obconn->prepare("DELETE FROM tbl_vayu_cartitems WHERE created_by = :createdBy
                AND status = 0 AND " . order_approval_submittable_sql());

                $deleteStmt->execute([
                    ':createdBy' => $this->userId
                ]);

                $this->stampOrderEndCustomerId($refno, $addrType);

                $this->obconn->commit();

                if ($httpCode == 201 && isset($data['status']) && $data['status'] === 'OK') {
                    return json_encode([
                        'status'   => $refno,
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                } else {
                    return json_encode(["status" => ($data['message'] ?? 'Unknown error')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                }
            } catch (Exception $e) {

                if ($this->obconn->inTransaction()) {

                    $this->obconn->rollBack();
                }

                error_log(
                    "[" . date('Y-m-d H:i:s') . "] " .
                        "User: {$this->userId} | " .
                        "Error: {$e->getMessage()} | " .
                        "Line: {$e->getLine()}"
                );

                return json_encode([
                    'status'  => 'error',
                    'message' => $e->getMessage() . $e->getLine()
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }
        }
    }

    /**
     * Create Order:
     * - CLP-only cart: validate, store lines, skip L1/L2, call LN for AO Number.
     * - Any Level 1 / Level 2 price: validate, store lines, start L1/L2; AO waits until approval.
     */
    public function submitCartForApproval()
    {
        date_default_timezone_set('UTC');

        $addrCode  = trim((string) ($_POST['addressCode'] ?? ''));
        $area      = trim((string) ($_POST['area'] ?? ''));
        $indcat1   = trim((string) ($_POST['orderCategory'] ?? ''));
        $deladdr   = strtoupper($addrCode);
        $addrType  = (string) ($_POST['deliveryAddressType'] ?? '1');
        $trans     = trim((string) ($_POST['transporter'] ?? ''));
        $delterms  = 'CIF';
        $paycode   = trim((string) ($_POST['paymentTerm'] ?? ''));
        $pono      = trim((string) ($_POST['pono'] ?? ''));
        $frtamount = (isset($_POST['freightAmount']) && $_POST['freightAmount'] !== '') ? $_POST['freightAmount'] : null;
        $ddate     = trim((string) ($_POST['ddate'] ?? ''));
        $orderType = trim((string) ($_POST['orderType'] ?? ''));
        $indcat    = 'Normal Order';
        $otcode    = $indcat1;
        $aoseries  = ($orderType == '1') ? 'YUU' : 'YUS';
        $cmp       = ($orderType == '1') ? 401 : 490;
        $dpst      = ($orderType == '1') ? 'Y0001' : 'Y0011';
        $cuno      = $this->customer_code;
        $sid       = session_id();
        $state     = 'TN';

        $required = [
            'orderCategory' => $indcat1,
            //'deliveryTerm' => trim((string) ($_POST['deliveryTerm'] ?? '')),
            'paymentTerm' => $paycode,
            'transporter' => $trans,
            'area' => $area,
            'ddate' => $ddate,
            'pono' => $pono,
            'orderType' => $orderType,
        ];
        $requiredMessages = [
            'orderCategory' => 'Please select a order category',
            //'deliveryTerm' => 'Please select a delivery term',
            'paymentTerm' => 'Please select a payment term',
            'transporter' => 'Please select a transporter',
            'area' => 'Please select area',
            'ddate' => 'Please select delivery date',
            'pono' => 'Please enter PO Number',
            'orderType' => 'Please select ordertype',
        ];
        foreach ($required as $key => $value) {
            if ($value === '') {
                return json_encode([
                    'status' => 'error',
                    'message' => $requiredMessages[$key],
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }
        }

        $cuname = '';
        $street1 = '';
        $street2 = '';
        $city = '';
        $pincode = '';
        $district = '';
        $stateName = '';
        $emailValue = null;
        $pincodeValue = 0;
        $districtValue = null;

        if ($addrType == '1') {
            if ($addrCode === '') {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Please select an address',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $getAddr = $this->dpconn->prepare('SELECT * FROM customer_address WHERE adr_code=:addrCode limit 1');
            $getAddr->bindParam(':addrCode', $deladdr);
            $getAddr->execute();
            if ($getAddr->rowCount() > 0) {
                $fetAddr = $getAddr->fetch(PDO::FETCH_ASSOC);
                $cuname = $fetAddr['cuname'];
                $street1 = $fetAddr['st1'];
                $street2 = $fetAddr['st2'];
                $city = $fetAddr['city'];
                $state = isset($fetAddr['state']) ? $fetAddr['state'] : 'TN';
                $pincode = trim((string) ($fetAddr['pin'] ?? ''));
                $emailValue = null;
                $pincodeValue = ($pincode) ? str_replace(' ', '', $pincode) : 000;
                $districtValue = $city ?? null;
            }
        } else {
            $cuname = trim((string) ($_POST['end_customer_name'] ?? ''));
            $email = trim((string) ($_POST['end_customer_email'] ?? ''));
            $street1 = trim((string) ($_POST['street_1'] ?? ''));
            $street2 = trim((string) ($_POST['street_2'] ?? ''));
            $city = trim((string) ($_POST['city'] ?? ''));
            $stateName = trim((string) ($_POST['state'] ?? ''));
            $state = trim((string) ($_POST['state_code'] ?? ''));
            if ($state === '') {
                $state = 'TN';
            }
            $district = trim((string) ($_POST['district'] ?? ''));
            $pincode = trim((string) ($_POST['pincode'] ?? ''));
            $endCustomerRequired = [
                'Please enter name' => $cuname,
                'Please enter email' => $email,
                'Please enter street 1' => $street1,
                'Please select pincode' => $pincode,
                'Please enter city' => $city,
                'Please enter district' => $district,
                'Please enter state' => $stateName,
            ];
            foreach ($endCustomerRequired as $message => $value) {
                if ($value === '') {
                    return json_encode([
                        'status' => 'error',
                        'message' => $message,
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                }
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Please enter a valid email address',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }
            $gstMissingMessage = $this->endCustomerGstMissingMessage();
            if ($gstMissingMessage !== null) {
                return json_encode([
                    'status' => 'error',
                    'message' => $gstMissingMessage,
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }
            $emailValue = ($email !== '') ? $email : null;
            $pincodeValue = ($pincode !== '') ? $pincode : 000;
            $districtValue = ($district !== '') ? $district : null;
            $deladdr = $street1 . '<br> - <br>' .
                $street2 . '<br> - <br>' .
                $city . '<br> - <br>' .
                $stateName . '<br> - <br>' .
                $district . '<br> - <br>' .
                $pincode;
            $addrCode = '';
        }

        try {
            $this->obconn->beginTransaction();

            $rs = $this->obconn->prepare("select to_char(current_date,'YYMMDD') as ymd");
            $rs->execute();
            $ymd = $rs->fetch(PDO::FETCH_ASSOC)['ymd'];

            $rs = $this->obconn->prepare("select nextval('dp_spares') as slno");
            $rs->execute();
            $slno = str_pad($rs->fetch(PDO::FETCH_ASSOC)['slno'], 4, '0', STR_PAD_LEFT);
            $refno = 'E/UNITS/' . $ymd . $slno;

            $cartStmt = $this->obconn->prepare('
                SELECT id, item_code, item_name, qty, price, total_amount, price_type, dpst, order_type
                FROM tbl_vayu_cartitems
                WHERE created_by = :createdBy
                  AND status = 0
                ORDER BY id ASC
            ');
            $cartStmt->execute([':createdBy' => $this->userId]);
            $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);
            if (empty($cartItems)) {
                throw new Exception('Cart is empty.');
            }

            $cartOrderType = (string) (int) ($cartItems[0]['order_type'] ?? 0);
            foreach ($cartItems as $cartLine) {
                if ((string) (int) ($cartLine['order_type'] ?? 0) !== $cartOrderType) {
                    throw new Exception('Items with different order types cannot be submitted together.');
                }
            }
            if ($cartOrderType !== (string) (int) $orderType) {
                throw new Exception('Order type does not match the items in the cart. Please select the same order type or clear the cart.');
            }

            $stmt = $this->obconn->prepare("
                SELECT max(substr(indent_number,7,9)) AS maxindno
                FROM plexecom_customer_units
                WHERE areacode = :area AND indent_date >= '01.04.2022'
            ");
            $stmt->execute([':area' => $area]);
            $maxIndno = $stmt->fetchColumn();
            $letter = substr($maxIndno, 0, 1);
            $number = substr($maxIndno, 1, 2);
            $letter = $letter ?: 'A';
            $number = $number ?: 0;
            if ($number == 99) {
                $letter = chr(ord($letter) + 1);
                $number = 1;
            } else {
                $number++;
            }
            $number = str_pad($number, 2, '0', STR_PAD_LEFT);
            $newIndno = $indcat1 . 'N' . $letter . $number;

            $customerStmt = $this->obconn->prepare('
                SELECT cm.adr_code, cm.country, ca.custaddr
                FROM customer_master cm
                LEFT JOIN customer_address ca
                    ON ca.adr_code = cm.adr_code
                   AND ca.cuno = cm.cuno
                WHERE cm.cuno = :cuno
            ');
            $customerStmt->execute([':cuno' => $cuno]);
            $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);
            $adrcode = $customer['adr_code'] ?? null;
            $country = trim((string) ($customer['country'] ?? ''));
            $invaddr = pg_escape_string($customer['custaddr'] ?? '');

            $dpstStmt = $this->obconn->prepare('SELECT product_group FROM dpst_master WHERE dpst_code = :dpst');
            $dpstStmt->execute([':dpst' => $dpst]);
            $div = $dpstStmt->fetchColumn();
            $indent_number = $div . substr($area, 2, 2) . 'A' . $newIndno;

            $seqStmt = $this->obconn->prepare("SELECT nextval('plexecom_unique_sequence')");
            $productStmt = $this->obconn->prepare('
                SELECT tpldesc, excisable, warehouse, otcode, mc, vc, fc, cos, dealer_price
                FROM product_master_vayu
                WHERE tplcode = :tplcode AND dpst = :dpst
            ');
            $sparesProductStmt = $this->obconn->prepare('
                SELECT tpldesc, excisable, warehouse, otcode, mc, vc, fc, cos, dealer_price
                FROM product_master_vayu
                WHERE tplcode = :tplcode AND order_type = :order_type
                LIMIT 1
            ');
            $hsnStmt = $this->obconn->prepare("
                SELECT substr(replace(hsn,':',''),1,4) AS hsn
                FROM elgi_item_master
                WHERE item_code = :tplcode
            ");
            $insertStmt = $this->obconn->prepare("
                INSERT INTO plexecom_customer_units (
                    usr_name, emp_code, cuno, cuname, areacode, pono, indent_category, indent_number,
                    indent_date, order_time, transporter, delterms_code, delivery_date, invaddr,
                    email, pincode, district, deladdr, dpst, tplcode, price, price_type, qty,
                    salestax_code, sessionid, paycode, insby, edi_cuno, seqid, status, aoseries,
                    otcode, warehouse, edi_delivery_date, edi_delivery_code, tpldesc, mc, vc, fc, cos,
                    delivery_code, frtamount, company, adrcode, refno, hsn, state, country, edistatus, edi_date
                ) VALUES (
                    :uname, :emp_code, :cuno, :cname, :area, :pono, :indcat, :indno,
                    current_date, CURRENT_TIME, :trans, :delterms, :deldate, :invaddr,
                    :email, :pincode, :district, :deladdr, :dpst, :tplcode, :price, :price_type, :qty,
                    :taxcode, :sid, :paycode, :insby, :edi_cuno, :seqid, :status, :aoseries,
                    :otcode, :warehouse, :edi_delivery_date, :edi_delivery_code, :tpldesc, :mcval, :vcval, :fcval, :cosval,
                    :shipto, :frtamount, :cmp, :adrcode, :refno, :hsn, :state, :country, :edistatus, :edi_date
                )
            ");

            $insertedCount = 0;
            foreach ($cartItems as $item) {
                $tplcode = $item['item_code'];
                if ((int) $cartOrderType === 2) {
                    $sparesProductStmt->execute([
                        ':tplcode' => $tplcode,
                        ':order_type' => (int) $cartOrderType,
                    ]);
                    $product = $sparesProductStmt->fetch(PDO::FETCH_ASSOC);
                } else {
                    $productStmt->execute([
                        ':tplcode' => $tplcode,
                        ':dpst' => $dpst,
                    ]);
                    $product = $productStmt->fetch(PDO::FETCH_ASSOC);
                }
                if (!$product) {
                    continue;
                }

                $seqStmt->execute();
                $seqid = $seqStmt->fetchColumn();
                $hsnStmt->execute([':tplcode' => $tplcode]);
                $hsn = $hsnStmt->fetchColumn();
                $taxColumn = ($country == 'IND' && $state == 'TN') ? 'sgst' : 'igst';
                $taxStmt = $this->obconn->prepare("SELECT {$taxColumn} AS taxcode FROM gst_hsn WHERE replace(hsn,':','') = :hsn AND company = :company");
                $taxStmt->execute([
                    ':hsn' => $hsn,
                    ':company' => $cmp,
                ]);
                $taxcode = $taxStmt->fetchColumn();
                if (in_array($indcat1, [4, 6], false)) {
                    $taxcode = ($state == 'TN') ? 'GSTAG05' : 'GSTAG62';
                }

                $success = $insertStmt->execute([
                    ':uname' => $this->userId,
                    ':emp_code' => $this->userId,
                    ':cuno' => $cuno,
                    ':cname' => ($addrType == '2') ? $cuname : '',
                    ':area' => $area,
                    ':pono' => $pono,
                    ':indcat' => $indcat1,
                    ':indno' => $indent_number,
                    ':trans' => $trans,
                    ':delterms' => $delterms,
                    ':deldate' => date('d.m.Y'),
                    ':invaddr' => $invaddr,
                    ':email' => $emailValue,
                    ':pincode' => $pincodeValue,
                    ':district' => $districtValue,
                    ':deladdr' => $deladdr,
                    ':dpst' => $dpst,
                    ':tplcode' => $tplcode,
                    ':price' => $item['total_amount'],
                    ':price_type' => cart_normalize_price_type($item['price_type'] ?? 'clp'),
                    ':qty' => $item['qty'],
                    ':taxcode' => $taxcode,
                    ':sid' => $sid,
                    ':paycode' => $paycode,
                    ':insby' => '',
                    ':edi_cuno' => $cuno,
                    ':seqid' => $seqid,
                    ':status' => 'A',
                    ':aoseries' => $aoseries,
                    ':otcode' => $otcode,
                    ':warehouse' => $product['warehouse'],
                    ':edi_delivery_date' => date('d.m.Y'),
                    ':edi_delivery_code' => ($addrType == '2') ? '' : $deladdr,
                    ':tpldesc' => $product['tpldesc'],
                    ':mcval' => ($product['mc'] === '' || $product['mc'] === null) ? null : $product['mc'],
                    ':vcval' => ($product['vc'] === '' || $product['vc'] === null) ? null : $product['vc'],
                    ':fcval' => ($product['fc'] === '' || $product['fc'] === null) ? null : $product['fc'],
                    ':cosval' => ($product['cos'] === '' || $product['cos'] === null) ? null : $product['cos'],
                    ':shipto' => $addrCode,
                    ':frtamount' => $frtamount,
                    ':cmp' => $cmp,
                    ':adrcode' => $adrcode,
                    ':refno' => $refno,
                    ':hsn' => '80:11',
                    ':state' => (!empty(trim((string) $state))) ? trim($state) : 'TN',
                    ':country' => $country,
                    ':edistatus' => 'Y',
                    ':edi_date' => date('d.m.Y'),
                ]);
                if (!$success) {
                    throw new Exception('Failed to insert order item');
                }
                $insertedCount++;
                $cartItemId = (int) ($item['id'] ?? 0);
                if ($cartItemId > 0) {
                    order_approval_cancel_for_cart_item($this->obconn, $cartItemId, $this->userId);
                }
            }

            if ($insertedCount < 1) {
                throw new Exception('No valid cart items could be saved.');
            }

            $this->stampOrderEndCustomerId($refno, $addrType);

            $needsApproval = ((int) $cartOrderType !== 2);
            $l2Required = order_approval_lines_require_l2($cartItems);
            $skipLevel1 = false;
            if ($needsApproval) {
                $requesterUserId = order_approval_user_id_by_username($this->obconn, $this->userId);
                if ($requesterUserId === null || $requesterUserId <= 0) {
                    throw new Exception('Unable to identify the requesting user for approval.');
                }
                $skipLevel1 = order_approval_requester_skips_level1($this->obconn, $requesterUserId);
                if ($skipLevel1) {
                    $l2Required = true;
                }
            }
            if ($needsApproval) {
                if ($skipLevel1) {
                    if (user_assigned_approver_id($this->obconn, $requesterUserId, 'level_2') === null) {
                        throw new Exception('Level 2 Approval user is not assigned for this user.');
                    }
                    order_approval_stamp_order_lines($this->obconn, $refno, 'pending_l2', true);
                    order_approval_start($this->obconn, $refno, $this->userId, true, 'level_2');
                } else {
                    if (user_assigned_approver_id($this->obconn, $requesterUserId, 'level_1') === null) {
                        throw new Exception('Level 1 Approval user is not assigned for this dealer.');
                    }
                    if ($l2Required && user_assigned_approver_id($this->obconn, $requesterUserId, 'level_2') === null) {
                        throw new Exception('Level 2 Approval user is not assigned for this dealer.');
                    }
                    order_approval_stamp_order_lines($this->obconn, $refno, 'pending_l1', $l2Required);
                    order_approval_start($this->obconn, $refno, $this->userId, $l2Required);
                }
            } else {
                order_approval_stamp_order_lines($this->obconn, $refno, 'not_required', false);
            }

            $deleteStmt = $this->obconn->prepare('
                DELETE FROM tbl_vayu_cartitems
                WHERE created_by = :createdBy
                  AND status = 0
            ');
            $deleteStmt->execute([':createdBy' => $this->userId]);

            $this->obconn->commit();

            if (!$needsApproval) {
                $aoError = $this->generateAoNumberAfterApproval($refno);
                if ($aoError !== null) {
                    return json_encode([
                        'status' => 'success',
                        'order_no' => $refno,
                        'needs_approval' => false,
                        'ln_requested' => false,
                        'message' => $aoError . ' The order is saved. You can use Re-Push from Recent Orders.',
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                }

                return json_encode([
                    'status' => 'success',
                    'order_no' => $refno,
                    'needs_approval' => false,
                    'ln_requested' => true,
                    'message' => 'Order submitted successfully. AO Number generation has been requested from LN.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            return json_encode([
                'status' => 'success',
                'order_no' => $refno,
                'needs_approval' => true,
                'ln_requested' => false,
                'message' => $skipLevel1
                    ? 'Your order has been saved without an AO Number and sent for Level 2 approval.'
                    : ($l2Required
                        ? 'Your order has been saved without an AO Number and sent for Level 1 then Level 2 approval.'
                        : 'Your order has been saved without an AO Number and sent for Level 1 approval.'),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {
            if ($this->obconn->inTransaction()) {
                $this->obconn->rollBack();
            }
            error_log(
                '[' . date('Y-m-d H:i:s') . '] ' .
                    "User: {$this->userId} | " .
                    'Error: ' . $e->getMessage() . ' | ' .
                    'Line: ' . $e->getLine()
            );

            return json_encode([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    public function submitCart()
    {
        try {

            $addrCode  = $_POST['addressCode'];
            $area      = $_POST['area'];
            $indcat    = (int) ($_POST['orderCategory'] ?? 0);
            $deladdr   = strtoupper($_POST['addressCode']);
            $addrType  = (string) ($_POST['deliveryAddressType'] ?? '1');
            $trans     = $_POST['transporter'];
            $delterms  = $_POST['deliveryTerm'];
            // $paycode   = $_POST['paymentTerm']
            $paycode = "301";
            $dpst      = "90092";
            $pono      = $_POST['pono'];
            $frtamount = (isset($_POST['freightAmount']) && $_POST['freightAmount'] !== '') ? $_POST['freightAmount'] : null;
            $cuname    = trim($_POST['end_customer_name'] ?? '');
            $email     = trim($_POST['end_customer_email'] ?? ''); // Added new field 01-07-26
            $street1   = trim($_POST['street_1'] ?? ''); // Added new field 01-07-26
            $street2   = trim($_POST['street_2'] ?? ''); // Added new field 01-07-26
            $city      = trim($_POST['city'] ?? ''); // Added new field 01-07-26
            $addressState = trim($_POST['state'] ?? ''); // Added new field 01-07-26
            $district  = trim($_POST['district'] ?? ''); // Added new field 01-07-26
            $pincode   = trim($_POST['pincode'] ?? ''); // Added new field 01-07-26
            $emailValue = ($email !== '') ? $email : null; // Added new field 01-07-26
            $pincodeValue = ($pincode !== '') ? $pincode : null; // Added new field 01-07-26
            $districtValue = ($district !== '') ? $district : null; // Added new field 01-07-26
            $isEndCustomer = ($addrType === '2');

            if ($indcat <= 0) {
                throw new Exception('Order category is required.');
            }

            // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
            $approvalBlockMessage = $this->orderApprovalSubmitBlockMessage();
            if ($approvalBlockMessage !== null) {
                return json_encode([
                    'status' => 'error',
                    'message' => $approvalBlockMessage,
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $this->obconn->beginTransaction();

            $rs = $this->obconn->prepare("select to_char(current_date,'YYMMDD') as ymd");
            $rs->execute();
            $getData = $rs->fetch(PDO::FETCH_ASSOC);
            $ymd = $getData['ymd'];

            $rs = $this->obconn->prepare("select nextval('dp_spares') as slno");
            $rs->execute();
            $getData = $rs->fetch(PDO::FETCH_ASSOC);
            $slno = $getData['slno'];

            $slno = str_pad($slno, 4, "0", STR_PAD_LEFT);

            $refno = "E/UNITS/" . $ymd . $slno;


            // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
            $cartStmt = $this->obconn->prepare("
            SELECT item_code,
                   item_name,
                   qty,
                   price,
                   total_amount,
                   price_type
            FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy
            AND status = 0
            AND " . order_approval_submittable_sql() . "
        ");

            $cartStmt->execute([
                ':createdBy' => $this->userId
            ]);

            $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($cartItems)) {
                throw new Exception("Cart is empty.");
            }


            $stmt = $this->obconn->prepare("
            SELECT max(substr(indent_number,7,9)) AS maxindno
            FROM plexecom_customer_units
            WHERE areacode = :area
            AND indent_date >= '01.04.2022'
        ");

            $stmt->execute([
                ':area' => $area
            ]);

            $maxIndno = $stmt->fetchColumn();

            $letter = substr($maxIndno, 0, 1);
            $number = substr($maxIndno, 1, 2);

            $letter = $letter ?: 'A';
            $number = $number ?: 0;

            if ($number == 99) {
                $letter = chr(ord($letter) + 1);
                $number = 1;
            } else {
                $number++;
            }

            $number   = str_pad($number, 2, "0", STR_PAD_LEFT);
            $newIndno = $indcat . 'N' . $letter . $number;

            $cmp      = "401";
            $cuno     = $this->customer_code;
            $aoseries = "501";
            $state    = trim((string) ($_POST['state_code'] ?? ''));
            if ($state === '') {
                $state = 'TN';
            }
            $sid      = session_id();



            $customerStmt = $this->obconn->prepare("
            SELECT
                cm.adr_code,
                cm.country,
                ca.custaddr
            FROM customer_master cm
            LEFT JOIN customer_address ca
                ON ca.adr_code = cm.adr_code
               AND ca.cuno = cm.cuno
            WHERE cm.cuno = :cuno
        ");

            $customerStmt->execute([
                ':cuno' => $cuno
            ]);

            $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

            $adrcode = $customer['adr_code'];
            $country = trim($customer['country']);
            $hasEndCustomerAddress = $isEndCustomer && ( // Added new field 01-07-26
                $street1 !== '' || // Added new field 01-07-26
                $street2 !== '' || // Added new field 01-07-26
                $city !== '' || // Added new field 01-07-26
                $addressState !== '' || // Added new field 01-07-26
                $district !== '' || // Added new field 01-07-26
                $pincode !== '' // Added new field 01-07-26
            ); // Added new field 01-07-26

            // Invoice address always stays as dealer/customer master address.
            $invaddr = pg_escape_string($customer['custaddr']);

            if ($hasEndCustomerAddress) { // Added new field 01-07-26
                $deladdr = $street1 . '<br> - <br>' . // Added new field 01-07-26
                    $street2 . '<br> - <br>' . // Added new field 01-07-26
                    $city . '<br> - <br>' . // Added new field 01-07-26
                    $addressState . '<br> - <br>' . // Added new field 01-07-26
                    $district . '<br> - <br>' . // Added new field 01-07-26
                    $pincode; // Added new field 01-07-26
                $addrCode = '';
            }



            $dpstStmt = $this->obconn->prepare("
            SELECT product_group
            FROM dpst_master
            WHERE dpst_code = :dpst
        ");

            $dpstStmt->execute([
                ':dpst' => $dpst
            ]);

            $div = $dpstStmt->fetchColumn();


            $seqStmt = $this->obconn->prepare("
            SELECT nextval('plexecom_unique_sequence')
        ");

            $productStmt = $this->obconn->prepare("
            SELECT
                tpldesc,
                excisable,
                warehouse,
                otcode,
                mc,
                vc,
                fc,
                cos,
                dealer_price
            FROM product_master_vayu
            WHERE tplcode = :tplcode
            AND dpst = :dpst
        ");

            $hsnStmt = $this->obconn->prepare("
            SELECT substr(replace(hsn,':',''),1,4) AS hsn
            FROM elgi_item_master
            WHERE item_code = :tplcode
        ");

            $insertStmt = $this->obconn->prepare("
            INSERT INTO plexecom_customer_units
            (
                usr_name,
                emp_code,
                cuno,
                cuname,
                areacode,
                pono,
                indent_category,
                indent_number,
                indent_date,
                order_time,
                transporter,
                delterms_code,
                delivery_date,
                invaddr,"
                . "email,\n" // Added new field 01-07-26
                . "pincode,\n" // Added new field 01-07-26
                . "district,\n" // Added new field 01-07-26
                . "deladdr,
                dpst,
                tplcode,
                price,
                price_type,
                qty,
                salestax_code,
                sessionid,
                paycode,
                insby,
                edi_cuno,
                seqid,
                status,
                aoseries,
                otcode,
                warehouse,
                edi_delivery_date,
                edi_delivery_code,
                tpldesc,
                mc,
                vc,
                fc,
                cos,
                delivery_code,
                frtamount,
                company,
                adrcode,
                refno,
                hsn,
                state,
                country,
                edistatus,
                edi_date
            )
            VALUES
            (
                :uname,
                :emp_code,
                :cuno,
                :cname,
                :area,
                :pono,
                :indcat,
                :indno,
                current_date,
                CURRENT_TIME,
                :trans,
                :delterms,
                :deldate,
                :invaddr,"
                . ":email,\n" // Added new field 01-07-26
                . ":pincode,\n" // Added new field 01-07-26
                . ":district,\n" // Added new field 01-07-26
                . ":deladdr,
                :dpst,
                :tplcode,
                :price,
                :price_type,
                :qty,
                :taxcode,
                :sid,
                :paycode,
                :insby,
                :edi_cuno,
                :seqid,
                :status,
                :aoseries,
                :otcode,
                :warehouse,
                :edi_delivery_date,
                :edi_delivery_code,
                :tpldesc,
                :mcval,
                :vcval,
                :fcval,
                :cosval,
                :shipto,
                :frtamount,
                :cmp,
                :adrcode,
                :refno,
                :hsn,
                :state,
                :country,
                :edistatus,
                :edi_date
            )
        ");

            // -----------------------------------------------------------------
            // PROCESS CART
            // -----------------------------------------------------------------

            foreach ($cartItems as $item) {

                $tplcode = $item['item_code'];

                $productStmt->execute([
                    ':tplcode' => $tplcode,
                    ':dpst'    => $dpst
                ]);

                $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    continue;
                }

                $seqStmt->execute();
                $seqid = $seqStmt->fetchColumn();

                $hsnStmt->execute([
                    ':tplcode' => $tplcode
                ]);

                $hsn = $hsnStmt->fetchColumn();

                $taxColumn = ($country == 'IND' && $state == 'TN')
                    ? 'sgst'
                    : 'igst';


                $taxStmt = $this->obconn->prepare("SELECT {$taxColumn} AS taxcode FROM gst_hsn WHERE replace(hsn,':','') = :hsn AND company = :company");

                $taxStmt->execute([
                    ':hsn'     => $hsn,
                    ':company' => $cmp
                ]);

                $taxcode = $taxStmt->fetchColumn();

                if (in_array($indcat, [4, 6])) {
                    $taxcode = ($state == 'TN')
                        ? 'GSTAG05'
                        : 'GSTAG62';
                }

                $indent_number =
                    $div .
                    substr($area, 2, 2) .
                    'A' .
                    $newIndno;

                $success = $insertStmt->execute([
                    ':uname'             => $this->userId,
                    ':emp_code'          => "102464",
                    ':cuno'              => $cuno,
                    ':cname'             => $isEndCustomer ? $cuname : '',
                    ':area'              => $area,
                    ':pono'              => $pono,
                    ':indcat'            => $indcat,
                    ':indno'             => $indent_number,
                    ':trans'             => $trans,
                    ':delterms'          => $delterms,
                    ':deldate'           => date('d.m.Y'),
                    ':invaddr'           => $invaddr,
                    ':email'             => $emailValue, // Added new field 01-07-26
                    ':pincode'           => $pincodeValue, // Added new field 01-07-26
                    ':district'          => $districtValue, // Added new field 01-07-26
                    ':deladdr'           => $deladdr,
                    ':dpst'              => $dpst,
                    ':tplcode'           => $tplcode,
                    ':price'             => $item['total_amount'],
                    ':price_type'        => cart_normalize_price_type($item['price_type'] ?? 'clp'),
                    ':qty'               => $item['qty'],
                    ':taxcode'           => $taxcode,
                    ':sid'               => $sid,
                    ':paycode'           => $paycode,
                    ':insby'             => '',
                    ':edi_cuno'          => $cuno,
                    ':seqid'             => $seqid,
                    ':status'            => 'A',
                    ':aoseries'          => $aoseries,
                    ':otcode'            => '511',
                    // ':warehouse'         => $product['warehouse'],
                    ':warehouse'         => '257',
                    ':edi_delivery_date' => date('d.m.Y'),
                    ':edi_delivery_code' => $isEndCustomer ? '' : $deladdr,
                    ':tpldesc'           => pg_escape_string($product['tpldesc']),
                    ':mcval'             => ($product['mc'] === '' || $product['mc'] === null) ? null : $product['mc'],
                    ':vcval'             => ($product['vc'] === '' || $product['vc'] === null) ? null : $product['vc'],
                    ':fcval'             => ($product['fc'] === '' || $product['fc'] === null) ? null : $product['fc'],
                    ':cosval'            => ($product['cos'] === '' || $product['cos'] === null) ? null : $product['cos'],
                    ':shipto'            => $addrCode,
                    ':frtamount'         => $frtamount,
                    ':cmp'               => $cmp,
                    ':adrcode'           => $adrcode,
                    ':refno'             => $refno,
                    ':hsn'               => "80:11",
                    ':state'             => $state,
                    ':country'           => $country,
                    ':edistatus'         => 'Y',
                    ':edi_date'          => date('d.m.Y')
                ]);

                if (!$success) {
                    throw new Exception("Failed to insert order item");
                }
            }

            // -----------------------------------------------------------------
            // CLEAR CART
            // -----------------------------------------------------------------

            // APPROVAL MODULE: Added Level 1 and Level 2 cart approval logic
            $deleteStmt = $this->obconn->prepare("
            DELETE FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy
            AND status = 0
            AND " . order_approval_submittable_sql() . "
        ");

            $deleteStmt->execute([
                ':createdBy' => $this->userId
            ]);

            $this->obconn->commit();

            return json_encode([
                'status'   => 'success',
                'order_no' => $refno
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            if ($this->obconn->inTransaction()) {
                $this->obconn->rollBack();
            }

            error_log(
                "[" . date('Y-m-d H:i:s') . "] " .
                    "User: {$this->userId} | " .
                    "Error: {$e->getMessage()} | " .
                    "Line: {$e->getLine()}"
            );

            return json_encode([
                'status'  => 'error',
                'message' => $e->getMessage() . $e->getLine()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    public function submitCart_BK090826()
    {
        try {

            $addrCode  = $_POST['addressCode'];
            $area      = $_POST['area'];
            $indcat    = (int) ($_POST['orderCategory'] ?? 0);
            $deladdr   = strtoupper($_POST['addressCode']);
            $addrType  = (string) ($_POST['deliveryAddressType'] ?? '1');
            $trans     = $_POST['transporter'];
            $delterms  = $_POST['deliveryTerm'];
            // $paycode   = $_POST['paymentTerm']
            $paycode = "301";
            $dpst      = "90092";
            $pono      = $_POST['pono'];
            $frtamount = (isset($_POST['freightAmount']) && $_POST['freightAmount'] !== '') ? $_POST['freightAmount'] : null;
            $cuname    = trim($_POST['end_customer_name'] ?? '');
            $email     = trim($_POST['end_customer_email'] ?? ''); // Added new field 01-07-26
            $street1   = trim($_POST['street_1'] ?? ''); // Added new field 01-07-26
            $street2   = trim($_POST['street_2'] ?? ''); // Added new field 01-07-26
            $city      = trim($_POST['city'] ?? ''); // Added new field 01-07-26
            $addressState = trim($_POST['state'] ?? ''); // Added new field 01-07-26
            $district  = trim($_POST['district'] ?? ''); // Added new field 01-07-26
            $pincode   = trim($_POST['pincode'] ?? ''); // Added new field 01-07-26
            $emailValue = ($email !== '') ? $email : null; // Added new field 01-07-26
            $pincodeValue = ($pincode !== '') ? $pincode : null; // Added new field 01-07-26
            $districtValue = ($district !== '') ? $district : null; // Added new field 01-07-26
            $isEndCustomer = ($addrType === '2');

            if ($indcat <= 0) {
                throw new Exception('Order category is required.');
            }

            $this->obconn->beginTransaction();

            $rs = $this->obconn->prepare("select to_char(current_date,'YYMMDD') as ymd");
            $rs->execute();
            $getData = $rs->fetch(PDO::FETCH_ASSOC);
            $ymd = $getData['ymd'];

            $rs = $this->obconn->prepare("select nextval('dp_spares') as slno");
            $rs->execute();
            $getData = $rs->fetch(PDO::FETCH_ASSOC);
            $slno = $getData['slno'];

            $slno = str_pad($slno, 4, "0", STR_PAD_LEFT);

            $refno = "E/UNITS/" . $ymd . $slno;


            $cartStmt = $this->obconn->prepare("
            SELECT item_code,
                   item_name,
                   qty,
                   price,
                   total_amount
            FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy
            AND status = 0
        ");

            $cartStmt->execute([
                ':createdBy' => $this->userId
            ]);

            $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($cartItems)) {
                throw new Exception("Cart is empty.");
            }


            $stmt = $this->obconn->prepare("
            SELECT max(substr(indent_number,7,9)) AS maxindno
            FROM plexecom_customer_units15062026
            WHERE areacode = :area
            AND indent_date >= '01.04.2022'
        ");

            $stmt->execute([
                ':area' => $area
            ]);

            $maxIndno = $stmt->fetchColumn();

            $letter = substr($maxIndno, 0, 1);
            $number = substr($maxIndno, 1, 2);

            $letter = $letter ?: 'A';
            $number = $number ?: 0;

            if ($number == 99) {
                $letter = chr(ord($letter) + 1);
                $number = 1;
            } else {
                $number++;
            }

            $number   = str_pad($number, 2, "0", STR_PAD_LEFT);
            $newIndno = $indcat . 'N' . $letter . $number;

            $cmp      = "401";
            $cuno     = $this->customer_code;
            $aoseries = "501";
            $state    = trim((string) ($_POST['state_code'] ?? ''));
            if ($state === '') {
                $state = 'TN';
            }
            $sid      = session_id();



            $customerStmt = $this->obconn->prepare("
            SELECT
                cm.adr_code,
                cm.country,
                ca.custaddr
            FROM customer_master cm
            LEFT JOIN customer_address ca
                ON ca.adr_code = cm.adr_code
               AND ca.cuno = cm.cuno
            WHERE cm.cuno = :cuno
        ");

            $customerStmt->execute([
                ':cuno' => $cuno
            ]);

            $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

            $adrcode = $customer['adr_code'];
            $country = trim($customer['country']);
            $hasEndCustomerAddress = $isEndCustomer && ( // Added new field 01-07-26
                $street1 !== '' || // Added new field 01-07-26
                $street2 !== '' || // Added new field 01-07-26
                $city !== '' || // Added new field 01-07-26
                $addressState !== '' || // Added new field 01-07-26
                $district !== '' || // Added new field 01-07-26
                $pincode !== '' // Added new field 01-07-26
            ); // Added new field 01-07-26

            // Invoice address always stays as dealer/customer master address.
            $invaddr = pg_escape_string($customer['custaddr']);

            if ($hasEndCustomerAddress) { // Added new field 01-07-26
                $deladdr = $street1 . '<br> - <br>' . // Added new field 01-07-26
                    $street2 . '<br> - <br>' . // Added new field 01-07-26
                    $city . '<br> - <br>' . // Added new field 01-07-26
                    $addressState . '<br> - <br>' . // Added new field 01-07-26
                    $district . '<br> - <br>' . // Added new field 01-07-26
                    $pincode; // Added new field 01-07-26
                $addrCode = '';
            }



            $dpstStmt = $this->obconn->prepare("
            SELECT product_group
            FROM dpst_master
            WHERE dpst_code = :dpst
        ");

            $dpstStmt->execute([
                ':dpst' => $dpst
            ]);

            $div = $dpstStmt->fetchColumn();


            $seqStmt = $this->obconn->prepare("
            SELECT nextval('plexecom_unique_sequence')
        ");

            $productStmt = $this->obconn->prepare("
            SELECT
                tpldesc,
                excisable,
                warehouse,
                otcode,
                mc,
                vc,
                fc,
                cos,
                dealer_price
            FROM product_master_vayu
            WHERE tplcode = :tplcode
            AND dpst = :dpst
        ");

            $hsnStmt = $this->obconn->prepare("
            SELECT substr(replace(hsn,':',''),1,4) AS hsn
            FROM elgi_item_master
            WHERE item_code = :tplcode
        ");

            $insertStmt = $this->obconn->prepare("
            INSERT INTO plexecom_customer_units
            (
                usr_name,
                emp_code,
                cuno,
                cuname,
                areacode,
                pono,
                indent_category,
                indent_number,
                indent_date,
                order_time,
                transporter,
                delterms_code,
                delivery_date,
                invaddr,"
                . "email,\n" // Added new field 01-07-26
                . "pincode,\n" // Added new field 01-07-26
                . "district,\n" // Added new field 01-07-26
                . "deladdr,
                dpst,
                tplcode,
                price,
                qty,
                salestax_code,
                sessionid,
                paycode,
                insby,
                edi_cuno,
                seqid,
                status,
                aoseries,
                otcode,
                warehouse,
                edi_delivery_date,
                edi_delivery_code,
                tpldesc,
                mc,
                vc,
                fc,
                cos,
                delivery_code,
                frtamount,
                company,
                adrcode,
                refno,
                hsn,
                state,
                country,
                edistatus,
                edi_date
            )
            VALUES
            (
                :uname,
                :emp_code,
                :cuno,
                :cname,
                :area,
                :pono,
                :indcat,
                :indno,
                current_date,
                CURRENT_TIME,
                :trans,
                :delterms,
                :deldate,
                :invaddr,"
                . ":email,\n" // Added new field 01-07-26
                . ":pincode,\n" // Added new field 01-07-26
                . ":district,\n" // Added new field 01-07-26
                . ":deladdr,
                :dpst,
                :tplcode,
                :price,
                :qty,
                :taxcode,
                :sid,
                :paycode,
                :insby,
                :edi_cuno,
                :seqid,
                :status,
                :aoseries,
                :otcode,
                :warehouse,
                :edi_delivery_date,
                :edi_delivery_code,
                :tpldesc,
                :mcval,
                :vcval,
                :fcval,
                :cosval,
                :shipto,
                :frtamount,
                :cmp,
                :adrcode,
                :refno,
                :hsn,
                :state,
                :country,
                :edistatus,
                :edi_date
            )
        ");

            // -----------------------------------------------------------------
            // PROCESS CART
            // -----------------------------------------------------------------

            foreach ($cartItems as $item) {

                $tplcode = $item['item_code'];

                $productStmt->execute([
                    ':tplcode' => $tplcode,
                    ':dpst'    => $dpst
                ]);

                $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    continue;
                }

                $seqStmt->execute();
                $seqid = $seqStmt->fetchColumn();

                $hsnStmt->execute([
                    ':tplcode' => $tplcode
                ]);

                $hsn = $hsnStmt->fetchColumn();

                $taxColumn = ($country == 'IND' && $state == 'TN')
                    ? 'sgst'
                    : 'igst';


                $taxStmt = $this->obconn->prepare("SELECT {$taxColumn} AS taxcode FROM gst_hsn WHERE replace(hsn,':','') = :hsn AND company = :company");

                $taxStmt->execute([
                    ':hsn'     => $hsn,
                    ':company' => $cmp
                ]);

                $taxcode = $taxStmt->fetchColumn();

                if (in_array($indcat, [4, 6])) {
                    $taxcode = ($state == 'TN')
                        ? 'GSTAG05'
                        : 'GSTAG62';
                }

                $indent_number =
                    $div .
                    substr($area, 2, 2) .
                    'A' .
                    $newIndno;

                $success = $insertStmt->execute([
                    ':uname'             => $this->userId,
                    ':emp_code'          => "102464",
                    ':cuno'              => $cuno,
                    ':cname'             => $isEndCustomer ? $cuname : '',
                    ':area'              => $area,
                    ':pono'              => $pono,
                    ':indcat'            => $indcat,
                    ':indno'             => $indent_number,
                    ':trans'             => $trans,
                    ':delterms'          => $delterms,
                    ':deldate'           => date('d.m.Y'),
                    ':invaddr'           => $invaddr,
                    ':email'             => $emailValue, // Added new field 01-07-26
                    ':pincode'           => $pincodeValue, // Added new field 01-07-26
                    ':district'          => $districtValue, // Added new field 01-07-26
                    ':deladdr'           => $deladdr,
                    ':dpst'              => $dpst,
                    ':tplcode'           => $tplcode,
                    ':price'             => $item['total_amount'],
                    ':qty'               => $item['qty'],
                    ':taxcode'           => $taxcode,
                    ':sid'               => $sid,
                    ':paycode'           => $paycode,
                    ':insby'             => '',
                    ':edi_cuno'          => $cuno,
                    ':seqid'             => $seqid,
                    ':status'            => 'A',
                    ':aoseries'          => $aoseries,
                    ':otcode'            => '511',
                    // ':warehouse'         => $product['warehouse'],
                    ':warehouse'         => '257',
                    ':edi_delivery_date' => date('d.m.Y'),
                    ':edi_delivery_code' => $isEndCustomer ? '' : $deladdr,
                    ':tpldesc'           => pg_escape_string($product['tpldesc']),
                    ':mcval'             => ($product['mc'] === '' || $product['mc'] === null) ? null : $product['mc'],
                    ':vcval'             => ($product['vc'] === '' || $product['vc'] === null) ? null : $product['vc'],
                    ':fcval'             => ($product['fc'] === '' || $product['fc'] === null) ? null : $product['fc'],
                    ':cosval'            => ($product['cos'] === '' || $product['cos'] === null) ? null : $product['cos'],
                    ':shipto'            => $addrCode,
                    ':frtamount'         => $frtamount,
                    ':cmp'               => $cmp,
                    ':adrcode'           => $adrcode,
                    ':refno'             => $refno,
                    ':hsn'               => "80:11",
                    ':state'             => $state,
                    ':country'           => $country,
                    ':edistatus'         => 'Y',
                    ':edi_date'          => date('d.m.Y')
                ]);

                if (!$success) {
                    throw new Exception("Failed to insert order item");
                }
            }

            // -----------------------------------------------------------------
            // CLEAR CART
            // -----------------------------------------------------------------

            $deleteStmt = $this->obconn->prepare("
            DELETE FROM tbl_vayu_cartitems
            WHERE created_by = :createdBy
            AND status = 0
        ");

            $deleteStmt->execute([
                ':createdBy' => $this->userId
            ]);

            $this->obconn->commit();

            return json_encode([
                'status'   => 'success',
                'order_no' => $refno
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            if ($this->obconn->inTransaction()) {
                $this->obconn->rollBack();
            }

            error_log(
                "[" . date('Y-m-d H:i:s') . "] " .
                    "User: {$this->userId} | " .
                    "Error: {$e->getMessage()} | " .
                    "Line: {$e->getLine()}"
            );

            return json_encode([
                'status'  => 'error',
                'message' => $e->getMessage() . $e->getLine()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    public function submitCart_bk()

    {

        try {

            $addrCode  = $_POST['addressCode'];

            $area      = $_POST['area'];

            $indcat    = $_POST['orderCategory'];

            $deladdr   = strtoupper($_POST['addressCode']);

            $trans     = $_POST['transporter'];

            $delterms  = $_POST['deliveryTerm'];

            $paycode   = $_POST['paymentTerm'];

            $dpst      = "90092";

            $pono      = $_POST['pono'];

            $frtamount = (isset($_POST['freightAmount']) && $_POST['freightAmount'] !== '') ? $_POST['freightAmount'] : null;

            $this->obconn->beginTransaction();

            $rs = $this->obconn->prepare("select to_char(current_date,'YYMMDD') as ymd");

            $rs->execute();

            $getData = $rs->fetch(PDO::FETCH_ASSOC);

            $ymd = $getData['ymd'];

            $rs = $this->obconn->prepare("select nextval('dp_spares') as slno");

            $rs->execute();

            $getData = $rs->fetch(PDO::FETCH_ASSOC);

            $slno = $getData['slno'];

            $slno = str_pad($slno, 4, "0", STR_PAD_LEFT);

            $refno = "E/UNITS/" . $ymd . $slno;


            $cartStmt = $this->obconn->prepare("

            SELECT item_code,

                   item_name,

                   qty,

                   price,

                   total_amount

            FROM tbl_vayu_cartitems

            WHERE created_by = :createdBy

            AND status = 0

        ");

            $cartStmt->execute([

                ':createdBy' => $this->userId

            ]);

            $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($cartItems)) {

                throw new Exception("Cart is empty.");
            }


            $stmt = $this->obconn->prepare("

            SELECT max(substr(indent_number,7,9)) AS maxindno

            FROM plexecom_customer_units15062026

            WHERE areacode = :area

            AND indent_date >= '01.04.2022'

        ");

            $stmt->execute([

                ':area' => $area

            ]);

            $maxIndno = $stmt->fetchColumn();

            $letter = substr($maxIndno, 0, 1);

            $number = substr($maxIndno, 1, 2);

            $letter = $letter ?: 'A';

            $number = $number ?: 0;

            if ($number == 99) {

                $letter = chr(ord($letter) + 1);

                $number = 1;
            } else {

                $number++;
            }

            $number   = str_pad($number, 2, "0", STR_PAD_LEFT);

            $newIndno = $indcat . 'N' . $letter . $number;

            $cmp      = "401";

            $cuno     = "CU1A03751";

            $aoseries = "201";

            $state    = "TN";

            $sid      = session_id();



            $customerStmt = $this->obconn->prepare("

            SELECT

                cm.adr_code,

                cm.country,

                ca.custaddr

            FROM customer_master cm

            LEFT JOIN customer_address ca

                ON ca.adr_code = cm.adr_code

               AND ca.cuno = cm.cuno

            WHERE cm.cuno = :cuno

        ");

            $customerStmt->execute([

                ':cuno' => $cuno

            ]);

            $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

            $adrcode = $customer['adr_code'];

            $country = trim($customer['country']);

            $invaddr = pg_escape_string($customer['custaddr']);



            $dpstStmt = $this->obconn->prepare("

            SELECT product_group

            FROM dpst_master

            WHERE dpst_code = :dpst

        ");

            $dpstStmt->execute([

                ':dpst' => $dpst

            ]);

            $div = $dpstStmt->fetchColumn();


            $seqStmt = $this->obconn->prepare("

            SELECT nextval('plexecom_unique_sequence')

        ");

            $productStmt = $this->obconn->prepare("

            SELECT

                tpldesc,

                excisable,

                warehouse,

                otcode,

                mc,

                vc,

                fc,

                cos,

                dealer_price

            FROM product_master_vayu

            WHERE tplcode = :tplcode

            AND dpst = :dpst

        ");

            $hsnStmt = $this->obconn->prepare("

            SELECT substr(replace(hsn,':',''),1,4) AS hsn

            FROM elgi_item_master

            WHERE item_code = :tplcode

        ");

            $insertStmt = $this->obconn->prepare("

            INSERT INTO plexecom_customer_units

            (

                usr_name,

                emp_code,

                cuno,

                cuname,

                areacode,

                pono,

                indent_category,

                indent_number,

                indent_date,

                transporter,

                delterms_code,

                delivery_date,

                invaddr,

                deladdr,

                dpst,

                tplcode,

                price,

                qty,

                salestax_code,

                sessionid,

                paycode,

                insby,

                edi_cuno,

                seqid,

                status,

                aoseries,

                otcode,

                warehouse,

                edi_delivery_date,

                edi_delivery_code,

                tpldesc,

                mc,

                vc,

                fc,

                cos,

                delivery_code,

                frtamount,

                company,

                adrcode,

                refno,

                hsn,

                state,

                country,

                edistatus,

                edi_date

            )

            VALUES

            (

                :uname,

                :emp_code,

                :cuno,

                :cname,

                :area,

                :pono,

                :indcat,

                :indno,

                current_date,

                :trans,

                :delterms,

                :deldate,

                :invaddr,

                :deladdr,

                :dpst,

                :tplcode,

                :price,

                :qty,

                :taxcode,

                :sid,

                :paycode,

                :insby,

                :edi_cuno,

                :seqid,

                :status,

                :aoseries,

                :otcode,

                :warehouse,

                :edi_delivery_date,

                :edi_delivery_code,

                :tpldesc,

                :mcval,

                :vcval,

                :fcval,

                :cosval,

                :shipto,

                :frtamount,

                :cmp,

                :adrcode,

                :refno,

                :hsn,

                :state,

                :country,

                :edistatus,

                :edi_date

            )

        ");

            // -----------------------------------------------------------------

            // PROCESS CART

            // -----------------------------------------------------------------

            foreach ($cartItems as $item) {

                $tplcode = $item['item_code'];

                $productStmt->execute([

                    ':tplcode' => $tplcode,

                    ':dpst'    => $dpst

                ]);

                $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {

                    continue;
                }

                $seqStmt->execute();

                $seqid = $seqStmt->fetchColumn();

                $hsnStmt->execute([

                    ':tplcode' => $tplcode

                ]);

                $hsn = $hsnStmt->fetchColumn();

                $taxColumn = ($country == 'IND' && $state == 'TN')

                    ? 'sgst'

                    : 'igst';


                $taxStmt = $this->obconn->prepare("SELECT {$taxColumn} AS taxcode FROM gst_hsn WHERE replace(hsn,':','') = :hsn AND company = :company");

                $taxStmt->execute([

                    ':hsn'     => $hsn,

                    ':company' => $cmp

                ]);

                $taxcode = $taxStmt->fetchColumn();

                if (in_array($indcat, [4, 6])) {

                    $taxcode = ($state == 'TN')

                        ? 'GSTAG05'

                        : 'GSTAG62';
                }

                $indent_number =

                    $div .

                    substr($area, 2, 2) .

                    'A' .

                    $newIndno;

                $success = $insertStmt->execute([

                    ':uname'             => $this->userId,

                    ':emp_code'          => "102464",

                    ':cuno'              => $cuno,

                    ':cname'             => '',

                    ':area'              => $area,

                    ':pono'              => $pono,

                    ':indcat'            => $indcat,

                    ':indno'             => $indent_number,

                    ':trans'             => $trans,

                    ':delterms'          => $delterms,

                    ':deldate'           => date('d.m.Y'),

                    ':invaddr'           => $invaddr,

                    ':deladdr'           => $deladdr,

                    ':dpst'              => $dpst,

                    ':tplcode'           => $tplcode,

                    ':price'             => $item['total_amount'],

                    ':qty'               => $item['qty'],

                    ':taxcode'           => $taxcode,

                    ':sid'               => $sid,

                    ':paycode'           => $paycode,

                    ':insby'             => '',

                    ':edi_cuno'          => $cuno,

                    ':seqid'             => $seqid,

                    ':status'            => 'A',

                    ':aoseries'          => $aoseries,

                    ':otcode'            => '611',

                    ':warehouse'         => $product['warehouse'],

                    ':edi_delivery_date' => date('d.m.Y'),

                    ':edi_delivery_code' => $deladdr,

                    ':tpldesc'           => pg_escape_string($product['tpldesc']),

                    ':mcval'             => $product['mc'],

                    ':vcval'             => $product['vc'],

                    ':fcval'             => $product['fc'],

                    ':cosval'            => $product['cos'],

                    ':shipto'            => $addrCode,

                    ':frtamount'         => $frtamount,

                    ':cmp'               => $cmp,

                    ':adrcode'           => $adrcode,

                    ':refno'             => $refno,

                    ':hsn'               => "80:11",

                    ':state'             => $state,

                    ':country'           => $country,

                    ':edistatus'         => 'Y',

                    ':edi_date'          => date('d.m.Y')

                ]);

                if (!$success) {

                    throw new Exception("Failed to insert order item");
                }
            }

            // -----------------------------------------------------------------

            // CLEAR CART

            // -----------------------------------------------------------------

            $deleteStmt = $this->obconn->prepare("

            DELETE FROM tbl_vayu_cartitems

            WHERE created_by = :createdBy

            AND status = 0

        ");

            $deleteStmt->execute([

                ':createdBy' => $this->userId

            ]);

            $this->obconn->commit();

            return json_encode([

                'status'   => 'success',

                'order_no' => $refno

            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            if ($this->obconn->inTransaction()) {

                $this->obconn->rollBack();
            }

            error_log(

                "[" . date('Y-m-d H:i:s') . "] " .

                    "User: {$this->userId} | " .

                    "Error: {$e->getMessage()} | " .

                    "Line: {$e->getLine()}"

            );

            return json_encode([

                'status'  => 'error',

                'message' => $e->getMessage() . $e->getLine()

            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }



    private function generateOrderNo()
    {

        $date = date('Y'); // 20260604

        $stmt = $this->obconn->prepare("SELECT order_no FROM tbl_vayu_orders_header WHERE order_no LIKE :prefix ORDER BY id DESC LIMIT 1");
        $prefix = "ORD/$date/%";
        $stmt->execute([':prefix' => $prefix]);

        $lastOrder = $stmt->fetchColumn();

        if ($lastOrder) {
            $lastSeq = (int) substr($lastOrder, -6);
            $newSeq = $lastSeq + 1;
        } else {
            $newSeq = 1;
        }

        $orderNo = sprintf("ORD/%s/%06d", $date, $newSeq);

        return $orderNo;
    }

    // public function getPendingOrderList()
    // {
    //     try {

    //         $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;
    //         $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;
    //         $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

    //         $search = $_POST['search']['value'] ?? '';

    //         $where = '';
    //         $params = [];

    //         if (!empty($search)) {
    //             $where = "AND (ordno ILIKE :search)";
    //             $params[':search'] = "%{$search}%";
    //         }


    //         $totalQry = $this->dpconn->prepare("SELECT COUNT(*) FROM pendingordersnew p LEFT OUTER JOIN dpst_master dm ON TRIM(p.dpst) = dm.dpst_code::text LEFT JOIN tbl_commitment tc ON p.ordno = tc.orderno AND p.posno = tc.posno WHERE p.company != 600 and p.cuno=:uname");
    //         $totalQry->bindParam(':uname', $this->customer_code, PDO::PARAM_STR);
    //         $totalQry->execute();
    //         $totalRecords = $totalQry->fetchColumn();
    //         $countSql = "SELECT COUNT(*) FROM pendingordersnew p LEFT OUTER JOIN dpst_master dm ON TRIM(p.dpst) = dm.dpst_code::text LEFT JOIN tbl_commitment tc ON p.ordno = tc.orderno AND p.posno = tc.posno WHERE p.company != 600 AND p.cuno=:uname {$where}";
    //         $countStmt = $this->dpconn->prepare($countSql);
    //         $countStmt->bindParam(':uname', $this->customer_code, PDO::PARAM_STR);
    //         foreach ($params as $key => $value) {
    //             $countStmt->bindValue($key, $value);
    //         }
    //         $countStmt->execute();
    //         $filteredRecords = $countStmt->fetchColumn();

    //         $sql = "SELECT cuno,cuname,ordno,orddt,itemcode,itemdesc,qty,unitvalue,currency,pono,dpst,dpst_desc,delydt,otcode,tbl_commitment.comm_dt FROM pendingordersnew LEFT OUTER JOIN dpst_master ON trim(dpst)=dpst_code::text LEFT JOIN tbl_commitment ON pendingordersnew.ordno=tbl_commitment.orderno AND pendingordersnew.posno=tbl_commitment.posno WHERE company!=600 AND cuno=:uname {$where} ORDER BY orddt DESC LIMIT :length OFFSET :start";

    //         $stmt = $this->dpconn->prepare($sql);

    //         $stmt->bindParam(':uname', $this->customer_code, PDO::PARAM_STR);

    //         foreach ($params as $key => $value) {
    //             $stmt->bindValue($key, $value);
    //         }

    //         $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    //         $stmt->bindValue(':start', $start, PDO::PARAM_INT);

    //         $stmt->execute();

    //         $data = [];

    //         while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

    //             $data[] = [
    //                 'cuno'            => $row['cuno'],
    //                 'pono'            => $row['pono'],
    //                 'aono'             => $row['ordno'],
    //                 'aodate'             => $row['orddt'],
    //                 'delydt'         => date('d-m-Y', strtotime($row['delydt'])),
    //                 'lines' => '<a href="order_data.php?order=' . urlencode($row['ordno']) .
    //                     '&cuno=' . urlencode($row['cuno']) . '&reference=pending_order" target="_blank" style="text-decoration:none;">View</a>'
    //             ];
    //         }
    //         return json_encode([
    //             'draw'            => $draw,
    //             'recordsTotal'    => (int)$totalRecords,
    //             'recordsFiltered' => (int)$filteredRecords,
    //             'data'            => $data
    //         ]);
    //     } catch (Exception $e) {

    //         error_log($e->getMessage());

    //         return json_encode([
    //             'draw' => 0,
    //             'recordsTotal' => 0,
    //             'recordsFiltered' => 0,
    //             'data' => [],
    //             'error' => $e->getMessage() . $e->getLine()
    //         ]);
    //     }
    // }



    // Start of New Pending Order List
    public function getPendingOrderListNew()
    {
        try {

            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;
            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;
            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

            $search = $_POST['search']['value'] ?? '';

            /* // user wise data
            admin_refresh_session_role($this->obconn);
            $seeAll = is_system_admin() || is_management_user();
            $cunoFilter = $seeAll ? '1=1' : 'p.cuno = :uname';
*/
            $seeAll = '';
            $cunoFilter = 'p.cuno = :uname';



            $where = '';
            $params = [];

            if (!empty($search)) {
                $where = "AND (
                    p.ordno ILIKE :search
                    OR COALESCE(p.pono, '') ILIKE :search
                    OR COALESCE(p.indentno, '') ILIKE :search
                    OR COALESCE(p.cuname, '') ILIKE :search
                )";
                $params[':search'] = "%{$search}%";
            }

            $baseWhere = "p.company != 600 AND {$cunoFilter} {$where}";

            $totalQry = $this->dpconn->prepare("
                SELECT COUNT(*) FROM (
                    SELECT p.ordno
                    FROM pendingordersnew p
                    WHERE p.company != 600 AND {$cunoFilter}
                    GROUP BY p.ordno
                ) x
            ");
            if (!$seeAll) {
                $totalQry->bindParam(':uname', $this->customer_code, PDO::PARAM_STR);
            }
            $totalQry->execute();
            $totalRecords = $totalQry->fetchColumn();

            $countSql = "
                SELECT COUNT(*) FROM (
                    SELECT p.ordno
                    FROM pendingordersnew p
                    WHERE {$baseWhere}
                    GROUP BY p.ordno
                ) x
            ";
            $countStmt = $this->dpconn->prepare($countSql);
            if (!$seeAll) {
                $countStmt->bindParam(':uname', $this->customer_code, PDO::PARAM_STR);
            }
            foreach ($params as $key => $value) {
                $countStmt->bindValue($key, $value);
            }
            $countStmt->execute();
            $filteredRecords = $countStmt->fetchColumn();

            $sql = "
                SELECT
                    p.cuno,
                    MAX(p.cuname) AS cuname,
                    p.ordno,
                    MAX(p.orddt) AS orddt,
                    MAX(COALESCE(p.pono, '')) AS pono,
                    MAX(COALESCE(p.indentno, '')) AS indentno
                FROM pendingordersnew p
                WHERE {$baseWhere}
                GROUP BY p.cuno, p.ordno
                ORDER BY MAX(p.orddt) DESC
                LIMIT :length OFFSET :start
            ";

            $stmt = $this->dpconn->prepare($sql);
            if (!$seeAll) {
                $stmt->bindParam(':uname', $this->customer_code, PDO::PARAM_STR);
            }
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->bindValue(':length', $length, PDO::PARAM_INT);
            $stmt->bindValue(':start', $start, PDO::PARAM_INT);
            $stmt->execute();

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $plexecomMap = $this->fetchPendingOrderPlexecomDetails(array_column($rows, 'ordno'), $seeAll);

            $data = [];

            foreach ($rows as $row) {
                $ordno = trim((string) ($row['ordno'] ?? ''));
                $cuno = trim((string) ($row['cuno'] ?? ''));
                $plexecom = $plexecomMap[$ordno] ?? [];

                $orderNumber = trim((string) ($row['indentno'] ?? ''));
                if ($orderNumber === '') {
                    $orderNumber = trim((string) ($plexecom['refno'] ?? ''));
                }
                if ($orderNumber === '') {
                    $orderNumber = '-';
                }

                $customerName = trim((string) ($row['cuname'] ?? ''));
                $customerLabel = $customerName !== ''
                    ? $customerName
                    : '-';

                $actionCell = '';
                if ($ordno !== '') {
                    $ordnoJs = htmlspecialchars($ordno, ENT_QUOTES, 'UTF-8');
                    /* $actionCell = '<div class="cart-action-group">'
                        . '<button type="button" class="cart-action-btn cart-action-btn--breakup" '
                        . 'onclick="openPendingOrderPriceBreakup(\'' . $ordnoJs . '\')" title="Price Breakup">'
                        . '<i class="bi bi-receipt"></i></button>'
                        . '<a href="order_data_new.php?order=' . urlencode($ordno)
                        . '&cuno=' . urlencode($cuno)
                        . '&reference=pending_order" target="_blank" class="btn btn-sm btn-outline-dark" title="View">'
                        . '<i class="fa fa-eye"></i></a>'
                        . '</div>';
                        */
                    $actionCell = '<div class="cart-action-group">'
                        . '<a href="order_data_new.php?order=' . urlencode($ordno)
                        . '&cuno=' . urlencode($cuno)
                        . '&reference=pending_order" target="_blank" class="btn btn-sm btn-outline-dark" title="View">'
                        . '<i class="fa fa-eye"></i></a>'
                        . '</div>';
                }

                $data[] = [
                    'order_number'     => htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8'),
                    'ao_number'        => $ordno !== '' ? htmlspecialchars($ordno, ENT_QUOTES, 'UTF-8') : '-',
                    'order_date'       => !empty($row['orddt']) ? date('d-m-Y', strtotime($row['orddt'])) : '-',
                    'customer'         => htmlspecialchars($customerLabel, ENT_QUOTES, 'UTF-8'),
                    'po_number'        => trim((string) ($row['pono'] ?? '')) !== ''
                        ? htmlspecialchars(trim((string) $row['pono']), ENT_QUOTES, 'UTF-8')
                        : '-',
                    'invoice_address'  => $this->formatPendingOrderTextAddress($plexecom['invaddr'] ?? null),
                    'payment_terms'    => $this->displayOrDash($plexecom['payment_terms'] ?? null),
                    'delivery_terms'   => $this->displayOrDash($plexecom['delivery_terms'] ?? null),
                    'delivery_address' => $this->formatPendingOrderTextAddress($plexecom['deladdr'] ?? null),
                    'action'           => $actionCell,
                ];
            }
            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;

            return json_encode([
                'draw'            => $draw,
                'recordsTotal'    => (int)$totalRecords,
                'recordsFiltered' => (int)$filteredRecords,
                'data'            => $data
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            error_log($e->getMessage());

            return json_encode([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage() . $e->getLine()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    /**
     * Display-only consolidated price breakup for a pending LN order (all lines).
     */
    public function getPendingOrderPriceBreakup()
    {
        try {
            $ordno = trim((string) ($_POST['ordno'] ?? ''));

            if ($ordno === '') {
                return json_encode([
                    'status' => false,
                    'message' => 'Invalid order number.',
                ]);
            }

            $stmt = $this->dpconn->prepare("
                SELECT itemcode, itemdesc, qty, unitvalue
                FROM pendingordersnew
                WHERE company != 600
                  AND cuno = :cuno
                  AND TRIM(ordno) = :ordno
                ORDER BY posno
            ");
            $stmt->bindValue(':cuno', $this->customer_code, PDO::PARAM_STR);
            $stmt->bindValue(':ordno', $ordno, PDO::PARAM_STR);
            $stmt->execute();
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!$items) {
                return json_encode([
                    'status' => false,
                    'message' => 'No pending order lines found.',
                ]);
            }

            $totals = [
                'price_inclusive' => 0.0,
                'price_before_gst' => 0.0,
                'freight' => 0.0,
                'line_gst' => 0.0,
                'cgst_amount' => 0.0,
                'sgst_amount' => 0.0,
                'cgst_rate' => null,
                'sgst_rate' => null,
            ];

            foreach ($items as $item) {
                $amounts = $this->computeCartLineGstAmounts(
                    (float) ($item['unitvalue'] ?? 0),
                    (float) ($item['qty'] ?? 0)
                );

                $totals['price_inclusive'] += (float) $amounts['line_total'];
                $totals['price_before_gst'] += (float) $amounts['line_base'];
                $totals['freight'] += (float) $amounts['freight'];
                $totals['line_gst'] += (float) $amounts['line_gst'];
                $totals['cgst_amount'] += (float) $amounts['cgst_amount'];
                $totals['sgst_amount'] += (float) $amounts['sgst_amount'];

                if ($totals['cgst_rate'] === null) {
                    $totals['cgst_rate'] = $amounts['cgst_rate'] ?? null;
                    $totals['sgst_rate'] = $amounts['sgst_rate'] ?? null;
                }
            }

            $totals['price_before_gst'] = round($totals['price_before_gst'], 2);
            $totals['freight'] = round($totals['freight'], 2);
            $totals['line_gst'] = round($totals['line_gst'], 2);
            $totals['cgst_amount'] = round($totals['cgst_amount'], 2);
            $totals['sgst_amount'] = round($totals['sgst_amount'], 2);
            $totals['price_inclusive'] = round($totals['price_inclusive'], 2);

            return $this->formatPriceBreakupResponse($totals, [
                'item_count' => count($items),
                'ordno' => $ordno,
            ]);
        } catch (Exception $e) {
            error_log($e->getMessage());

            return json_encode([
                'status' => false,
                'message' => 'Unable to fetch pending order price breakup.',
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    private function displayOrDash($value): string
    {
        $value = trim((string) $value);

        return $value !== '' ? htmlspecialchars($value, ENT_QUOTES, 'UTF-8') : '-';
    }


    /**
     * Fetch invoice/delivery address and payment/delivery terms from plexecom_customer_units
     */
    private function fetchPendingOrderPlexecomDetails(array $orderNumbers): array
    {
        $orderNumbers = array_values(array_filter(array_unique(array_map('trim', $orderNumbers))));

        if ($orderNumbers === []) {
            return [];
        }

        $placeholders = [];
        $params = [':cuno' => $this->customer_code];

        foreach ($orderNumbers as $index => $orderNumber) {
            $paramKey = ':ordno' . $index;
            $placeholders[] = $paramKey;
            $params[$paramKey] = $orderNumber;
        }

        $sql = "
            SELECT DISTINCT ON (TRIM(a.order_number))
                TRIM(a.order_number) AS order_number,
                TRIM(COALESCE(a.refno, '')) AS refno,
                a.invaddr,
                a.deladdr,
                COALESCE(NULLIF(TRIM(e.pay_desc), ''), NULLIF(TRIM(a.paycode), '')) AS payment_terms,
                COALESCE(NULLIF(TRIM(c.delivery_term), ''), NULLIF(TRIM(a.delterms_code), '')) AS delivery_terms
            FROM plexecom_customer_units a
            LEFT JOIN tbl_vayu_delivery_term c
                ON a.delterms_code = c.delivery_code::varchar
            LEFT JOIN spp_payterm_master e
                ON a.paycode = e.pay_code::varchar
            WHERE a.cuno = :cuno
              AND TRIM(a.order_number) IN (" . implode(', ', $placeholders) . ")
            ORDER BY TRIM(a.order_number), a.indent_date DESC, a.oid DESC
        ";

        $stmt = $this->obconn->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->execute();

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[trim((string) $row['order_number'])] = $row;
        }

        return $map;
    }

    private function formatPendingOrderTextAddress($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '-';
        }

        $lines = [];
        foreach (preg_split('/\R+/', $value) as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($line, $lines, true)) {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            return '-';
        }

        $fullText = implode(', ', $lines);
        $textLen = function_exists('mb_strlen') ? mb_strlen($fullText) : strlen($fullText);
        if ($textLen > 80) {
            $display = (function_exists('mb_substr') ? mb_substr($fullText, 0, 77) : substr($fullText, 0, 77)) . '...';
        } else {
            $display = $fullText;
        }

        return '<span title="' . htmlspecialchars($fullText, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($display, ENT_QUOTES, 'UTF-8')
            . '</span>';
    }
    // End of New Pending Order List







    public function getPendingOrderList()
    {
        try {

            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;
            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;
            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

            $search = $_POST['search']['value'] ?? '';

            $where = '';
            $params = [];

            if (!empty($search)) {
                $where = "AND (
                    p.ordno ILIKE :search
                    OR COALESCE(p.pono, '') ILIKE :search
                    OR COALESCE(p.indentno, '') ILIKE :search
                )";
                $params[':search'] = "%{$search}%";
            }


            $totalQry = $this->dpconn->prepare("SELECT COUNT(*) FROM pendingordersnew p LEFT OUTER JOIN dpst_master dm ON TRIM(p.dpst) = dm.dpst_code::text LEFT JOIN tbl_commitment tc ON p.ordno = tc.orderno AND p.posno = tc.posno WHERE p.company != 600 and p.cuno=:uname");
            $totalQry->bindParam(':uname', $this->userId, PDO::PARAM_STR);
            $totalQry->execute();
            $totalRecords = $totalQry->fetchColumn();
            $countSql = "SELECT COUNT(*) FROM pendingordersnew p LEFT OUTER JOIN dpst_master dm ON TRIM(p.dpst) = dm.dpst_code::text LEFT JOIN tbl_commitment tc ON p.ordno = tc.orderno AND p.posno = tc.posno WHERE p.company != 600 AND p.cuno=:uname {$where}";
            $countStmt = $this->dpconn->prepare($countSql);
            $countStmt->bindParam(':uname', $this->userId, PDO::PARAM_STR);
            foreach ($params as $key => $value) {
                $countStmt->bindValue($key, $value);
            }
            $countStmt->execute();
            $filteredRecords = $countStmt->fetchColumn();

            $sql = "SELECT p.cuno,p.cuname,p.ordno,p.orddt,p.itemcode,p.itemdesc,p.qty,p.unitvalue,p.currency,p.pono,p.dpst,dm.dpst_desc,p.delydt,p.otcode,p.indentno,tc.comm_dt FROM pendingordersnew p LEFT OUTER JOIN dpst_master dm ON trim(p.dpst)=dm.dpst_code::text LEFT JOIN tbl_commitment tc ON p.ordno=tc.orderno AND p.posno=tc.posno WHERE p.company!=600 AND p.cuno=:uname {$where} ORDER BY p.orddt DESC LIMIT :length OFFSET :start";

            $stmt = $this->dpconn->prepare($sql);

            $stmt->bindParam(':uname', $this->userId, PDO::PARAM_STR);

            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }

            $stmt->bindValue(':length', $length, PDO::PARAM_INT);
            $stmt->bindValue(':start', $start, PDO::PARAM_INT);

            $stmt->execute();

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $refMap = $this->fetchPendingOrderRefMap(array_column($rows, 'ordno'));
            $statusCache = [];

            $data = [];

            foreach ($rows as $row) {
                $ordno = trim((string) ($row['ordno'] ?? ''));
                $cuno = trim((string) ($row['cuno'] ?? ''));
                $refNo = $refMap[$ordno] ?? trim((string) ($row['indentno'] ?? ''));

                if ($refNo === '') {
                    $refNo = '-';
                }

                if (!isset($statusCache[$ordno])) {
                    $statusCache[$ordno] = $this->resolveRecentOrderStatus($ordno, $cuno);
                }

                $getRef = $this->obconn->prepare("SELECT refno FROM plexecom_customer_units WHERE pono =:pono ORDER BY oid desc limit 1");
                $getRef->bindParam(":pono", $row['pono']);
                $getRef->execute();
                if ($getRef->rowCount() > 0) {
                    $getRefNo = $getRef->fetch(PDO::FETCH_ASSOC);
                    $refNo = $getRefNo['refno'];
                } else {
                    $refNo = '-';
                }

                $refNoHtml = htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8');
                $actionCell = $ordno !== ''
                    ? '<a href="order_data.php?order=' . urlencode($ordno)
                    . '&cuno=' . urlencode($cuno)
                    . '&reference=pending_order" target="_blank" class="btn btn-sm btn-outline-dark" title="View">'
                    . '<i class="fa fa-eye"></i></a>'
                    : '';

                $data[] = [
                    'ref_no'        => $refNoHtml,
                    'po_number'     => trim((string) ($row['pono'] ?? '')) !== '' ? trim((string) $row['pono']) : '-',
                    'ao_number'     => $ordno !== '' ? $ordno : '-',
                    'delivery_date' => !empty($row['delydt']) ? date('d-m-Y', strtotime($row['delydt'])) : '-',
                    'order_status'  => $statusCache[$ordno],
                    'action'        => $actionCell,
                ];
            }
            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;
            return json_encode([
                'draw'            => $draw,
                'recordsTotal'    => (int)$totalRecords,
                'recordsFiltered' => (int)$filteredRecords,
                'data'            => $data
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            error_log($e->getMessage());

            return json_encode([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage() . $e->getLine()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    public function getOrderAcknowledgeList()
    {
        try {

            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;
            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;
            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

            $search = $_POST['search']['value'] ?? '';

            $where = '';
            $params = [];

            if (!empty($search)) {
                $where = "AND (ordno ILIKE :search)";
                $params[':search'] = "%{$search}%";
            }


            $totalQry = $this->dpconn->prepare("SELECT COUNT(*) FROM ( SELECT DISTINCT m.cuno,m.ordno,m.ord_date,m.purno,m.dpst,d.dpst_desc FROM maintdealer m  LEFT OUTER JOIN dpst_master d ON trim(m.dpst)=d.dpst_code::text WHERE  company!=600 AND cuno = :uname) x ");
            $totalQry->bindParam(':uname', $this->userId, PDO::PARAM_STR);
            $totalQry->execute();
            $totalRecords = $totalQry->fetchColumn();

            $countStmt = $this->dpconn->prepare("SELECT COUNT(*) FROM (SELECT DISTINCT m.cuno,m.ordno,m.ord_date,m.purno,m.dpst,d.dpst_desc FROM maintdealer m  LEFT OUTER JOIN dpst_master d ON trim(m.dpst)=d.dpst_code::text WHERE  company!=600 AND cuno = :uname {$where}) x");
            $countStmt->bindParam(':uname', $this->userId, PDO::PARAM_STR);
            $totalQry->execute();
            foreach ($params as $key => $value) {
                $countStmt->bindValue($key, $value);
            }
            $countStmt->execute();
            $filteredRecords = $countStmt->fetchColumn();

            $sql = "SELECT DISTINCT m.cuno,m.ordno,m.ord_date,m.purno,m.dpst,d.dpst_desc FROM maintdealer m  LEFT OUTER JOIN dpst_master d ON trim(m.dpst)=d.dpst_code::text WHERE  company!=600 AND cuno = :uname order by m.ord_date DESC LIMIT :length OFFSET :start";

            $stmt = $this->dpconn->prepare($sql);

            $stmt->bindParam(':uname', $this->userId, PDO::PARAM_STR);

            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }

            $stmt->bindValue(':length', $length, PDO::PARAM_INT);
            $stmt->bindValue(':start', $start, PDO::PARAM_INT);

            $stmt->execute();

            $data = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $refMap = $this->fetchPendingOrderRefMap(array_column($row, 'ordno'));
                $data[] = [
                    'ref_no'    => $refMap,
                    'po_number' => $row['purno'],
                    'cuno'      => $row['cuno'],
                    'ao_number'      => $row['ordno'],
                    'purno'     => $row['purno'],
                    'ao_date'     => $row['ord_date'],
                    'ord_date'  => date('d-m-Y', strtotime($row['ord_date'])),
                    'lines' => '<a class="btn btn-sm btn-outline-dark" href="order_data.php?order=' . urlencode($row['ordno']) .
                        '&cuno=' . urlencode($row['cuno']) . '&reference=order_acknowledgement" target="_blank" style="text-decoration:none;"><i class="fa fa-eye"></i></a>'
                ];
            }
            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;
            return json_encode([
                'draw'            => $draw,
                'recordsTotal'    => (int)$totalRecords,
                'recordsFiltered' => (int)$filteredRecords,
                'data'            => $data
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {
            error_log($e->getMessage());
            return json_encode([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage() . $e->getLine()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    private function fetchPendingOrderRefMap(array $orderNumbers): array
    {
        $orderNumbers = array_values(array_filter(array_unique(array_map('trim', $orderNumbers))));

        if ($orderNumbers === []) {
            return [];
        }

        $placeholders = [];
        $params = [':cuno' => $this->customer_code];

        foreach ($orderNumbers as $index => $orderNumber) {
            $paramKey = ':ordno' . $index;
            $placeholders[] = $paramKey;
            $params[$paramKey] = $orderNumber;
        }

        $sql = "
            SELECT DISTINCT ON (TRIM(a.order_number))
                TRIM(a.order_number) AS order_number,
                TRIM(a.refno) AS refno
            FROM plexecom_customer_units a
            WHERE a.cuno = :cuno
              AND TRIM(a.order_number) IN (" . implode(', ', $placeholders) . ")
            ORDER BY TRIM(a.order_number), a.indent_date DESC
        ";

        $stmt = $this->obconn->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->execute();

        $refMap = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $refMap[trim((string) $row['order_number'])] = trim((string) $row['refno']);
        }

        return $refMap;
    }

    /**
     * Label shown in the Recent Orders Approval Status column.
     */
    private function recentOrderApprovalStatusSearchSql(string $column): string
    {
        return "CASE
            WHEN LOWER(TRIM(COALESCE({$column}, ''))) IN ('', 'not_required') THEN '-'
            WHEN LOWER(TRIM({$column})) = 'pending' THEN 'Pending'
            WHEN LOWER(TRIM({$column})) = 'pending_l1' THEN 'Pending Level 1'
            WHEN LOWER(TRIM({$column})) = 'pending_l2' THEN 'Pending Level 2'
            WHEN LOWER(TRIM({$column})) = 'approved' THEN 'Approved'
            WHEN LOWER(TRIM({$column})) = 'rejected' THEN 'Rejected'
            WHEN LOWER(TRIM({$column})) = 'cancelled' THEN 'Cancelled'
            WHEN LOWER(TRIM({$column})) = 'submitted' THEN 'Submitted'
            ELSE 'Pending'
        END";
    }

    /**
     * Order Status labels whose displayed text contains the search text.
     *
     * @return list<string>
     */
    private function recentOrderStatusLabelsMatchingSearch(string $search): array
    {
        $needle = strtolower(trim($search));
        if ($needle === '') {
            return [];
        }

        $matched = [];
        foreach (['Pending', 'Despatched', 'AO', 'Rejected'] as $label) {
            if (str_contains(strtolower($label), $needle)) {
                $matched[] = $label;
            }
        }

        return $matched;
    }

    /**
     * Despatch lives in the dealer portal database, same check as the grid badge.
     *
     * @return array{cunos: string, ordnos: string}
     */
    private function recentOrderDespatchPairLiterals(): array
    {
        $stmt = $this->dpconn->query("
            SELECT DISTINCT TRIM(cuno) AS cuno, TRIM(ordno) AS ordno
            FROM despatch
            WHERE cmp != 600
              AND TRIM(COALESCE(ordno, '')) <> ''
              AND TRIM(COALESCE(cuno, '')) <> ''
        ");
        $cunos = [];
        $ordnos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cunos[] = (string) $row['cuno'];
            $ordnos[] = (string) $row['ordno'];
        }

        return [
            'cunos' => $this->recentOrderPgTextArray($cunos),
            'ordnos' => $this->recentOrderPgTextArray($ordnos),
        ];
    }

    private function recentOrderPgTextArray(array $values): string
    {
        if ($values === []) {
            return '{}';
        }

        $parts = [];
        foreach ($values as $value) {
            $parts[] = '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value) . '"';
        }

        return '{' . implode(',', $parts) . '}';
    }

    private function recentOrderIsRejectedSql(): string
    {
        return "LOWER(TRIM(COALESCE(a.approval_status, ''))) = 'rejected'";
    }

    private function recentOrderIsDespatchedSql(): string
    {
        return "EXISTS (
            SELECT 1
            FROM unnest(CAST(:despatch_cunos AS text[]), CAST(:despatch_ordnos AS text[])) AS despatched(cuno, ordno)
            WHERE TRIM(despatched.cuno) = TRIM(a.cuno)
              AND TRIM(despatched.ordno) = TRIM(a.order_number)
        )";
    }

    private function recentOrderIsAcknowledgedSql(): string
    {
        return "EXISTS (
            SELECT 1
            FROM plexecom_customer_units AS ack
            WHERE TRIM(ack.cuno) = TRIM(a.cuno)
              AND TRIM(COALESCE(ack.order_number, '')) = TRIM(a.order_number)
              AND ack.company != 600
        )";
    }

    public function exportRecentOrders(string $search, string $orderColumn, string $orderDir): array
    {
        $result = $this->getRecentOrders([
            'search' => $search,
            'order_column' => $orderColumn,
            'order_dir' => $orderDir,
        ]);

        return is_array($result) ? $result : ['show_added_by' => false, 'rows' => []];
    }

    public function getRecentOrders(?array $exportRequest = null)
    {
        $isExport = $exportRequest !== null;

        try {
            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;
            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;
            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;
            $search = $isExport
                ? trim((string) ($exportRequest['search'] ?? ''))
                : ($_POST['search']['value'] ?? '');
            $where = '';
            $params = [];

            // Managers (Management role) see all recent orders; others stay user-scoped.
            // Refresh role from DB so AJAX requests are not stuck with a missing/stale session role.
            admin_refresh_session_role($this->obconn);
            $seeAll = is_system_admin() || is_management_user();
            $showAddedBy = is_system_admin() || is_management_user() || is_ccs_admin_user()
                || user_is_associated_dealer_approver($this->obconn);
            $assocListSql = '';
            $assocTotalSql = '';
            $assocParams = [];
            if (!$seeAll && user_is_associated_dealer_approver($this->obconn)) {
                $assocListSql = ' OR ' . user_associated_dealer_order_exists_sql('a.usr_name', 'a.cuno', 'ro');
                $assocTotalSql = ' OR ' . user_associated_dealer_order_exists_sql('usr_name', 'cuno', 'ro');
                $assocParams = user_associated_dealer_scope_params($this->obconn, 'ro');
            }

            $orderTypeSql = plexecom_order_type_sql($this->obconn, 'a');

            // Same customer text as Recent Order details: end-customer name, otherwise dealer name.
            $customerNameSql = "
                CASE
                    WHEN TRIM(COALESCE(a.email, '')) <> '' OR TRIM(COALESCE(a.delivery_code, '')) = '' THEN
                        CASE
                            WHEN COALESCE(NULLIF(TRIM(a.cuname), ''), NULLIF(TRIM(end_customer.customer_name), '')) <> ''
                                 AND TRIM(COALESCE(a.cuno, '')) <> ''
                                THEN COALESCE(NULLIF(TRIM(a.cuname), ''), NULLIF(TRIM(end_customer.customer_name), ''))
                                     || ' [' || TRIM(a.cuno) || ']'
                            WHEN COALESCE(NULLIF(TRIM(a.cuname), ''), NULLIF(TRIM(end_customer.customer_name), '')) <> ''
                                THEN COALESCE(NULLIF(TRIM(a.cuname), ''), NULLIF(TRIM(end_customer.customer_name), ''))
                            WHEN TRIM(COALESCE(a.cuno, '')) <> ''
                                THEN TRIM(a.cuno)
                            ELSE '-'
                        END
                    ELSE
                        CASE
                            WHEN COALESCE(NULLIF(TRIM(dealer.cuname), ''), NULLIF(TRIM(a.cuname), '')) <> ''
                                 AND COALESCE(NULLIF(TRIM(a.cuno), ''), NULLIF(TRIM(a.delivery_code), '')) <> ''
                                THEN COALESCE(NULLIF(TRIM(dealer.cuname), ''), NULLIF(TRIM(a.cuname), ''))
                                     || ' [' || COALESCE(NULLIF(TRIM(a.cuno), ''), NULLIF(TRIM(a.delivery_code), '')) || ']'
                            WHEN COALESCE(NULLIF(TRIM(dealer.cuname), ''), NULLIF(TRIM(a.cuname), '')) <> ''
                                THEN COALESCE(NULLIF(TRIM(dealer.cuname), ''), NULLIF(TRIM(a.cuname), ''))
                            WHEN COALESCE(NULLIF(TRIM(a.cuno), ''), NULLIF(TRIM(a.delivery_code), '')) <> ''
                                THEN COALESCE(NULLIF(TRIM(a.cuno), ''), NULLIF(TRIM(a.delivery_code), ''))
                            ELSE '-'
                        END
                END";

            if (!empty($search)) {
                $approvalStatusSql = $this->recentOrderApprovalStatusSearchSql('a.approval_status');
                $where = "AND (
                    a.refno ILIKE :search
                    OR COALESCE(a.pono, '') ILIKE :search
                    OR a.tplcode ILIKE :search
                    OR a.tpldesc ILIKE :search
                    OR COALESCE(d.order_category, '') ILIKE :search
                    OR ({$orderTypeSql}) ILIKE :search
                    OR ({$customerNameSql}) ILIKE :search
                    OR COALESCE(a.order_number, '-') ILIKE :search
                    OR COALESCE(NULLIF(TRIM(e.pay_desc), ''), '100% Advance') ILIKE :search
                    OR COALESCE(f.trans_name, '-') ILIKE :search
                    OR ({$approvalStatusSql}) ILIKE :search
                ";
                if ($showAddedBy) {
                    $where .= "
                    OR COALESCE(um_by_emp.name, '') ILIKE :search
                    OR COALESCE(um_by_usr.name, '') ILIKE :search
                    OR COALESCE(a.usr_name, '') ILIKE :search
                    OR COALESCE(a.emp_code::text, '') ILIKE :search
                    ";
                }

                $statusLabels = $this->recentOrderStatusLabelsMatchingSearch($search);
                if ($statusLabels !== []) {
                    $needsDespatchPairs = array_intersect($statusLabels, ['Pending', 'Despatched', 'AO']) !== [];
                    if ($needsDespatchPairs) {
                        $despatchPairs = $this->recentOrderDespatchPairLiterals();
                        $params[':despatch_cunos'] = $despatchPairs['cunos'];
                        $params[':despatch_ordnos'] = $despatchPairs['ordnos'];
                    }
                    $isDespatched = $this->recentOrderIsDespatchedSql();
                    $isAcknowledged = $this->recentOrderIsAcknowledgedSql();
                    $isRejected = $this->recentOrderIsRejectedSql();
                    $hasOrderIdentity = "TRIM(COALESCE(a.order_number, '')) <> '' AND TRIM(COALESCE(a.cuno, '')) <> ''";
                    if (in_array('Rejected', $statusLabels, true)) {
                        $where .= "
                    OR ({$isRejected})
                        ";
                    }
                    if (in_array('Despatched', $statusLabels, true)) {
                        $where .= "
                    OR (NOT ({$isRejected}) AND {$hasOrderIdentity} AND {$isDespatched})
                        ";
                    }
                    if (in_array('AO', $statusLabels, true)) {
                        $where .= "
                    OR (NOT ({$isRejected}) AND {$hasOrderIdentity} AND {$isAcknowledged} AND NOT {$isDespatched})
                        ";
                    }
                    if (in_array('Pending', $statusLabels, true)) {
                        $where .= "
                    OR (
                        NOT ({$isRejected})
                        AND (
                            TRIM(COALESCE(a.order_number, '')) = ''
                            OR TRIM(COALESCE(a.cuno, '')) = ''
                            OR ({$hasOrderIdentity} AND NOT {$isAcknowledged} AND NOT {$isDespatched})
                        )
                    )
                        ";
                    }
                }

                $where .= ")";
                $params[':search'] = "%{$search}%";
            }

            $userWhere = $seeAll ? '1=1' : '(a.cuno = :createdBy' . $assocListSql . ')';
            $totalUserWhere = $seeAll ? '1=1' : '(cuno = :createdBy' . $assocTotalSql . ')';

            $addedByJoin = '';
            $addedBySelect = '';
            if ($showAddedBy) {
                // usr_name is the logged-in user who placed the order.
                // emp_code is a shared LN code (102464) and must not override Added By.
                $addedByJoin = "
                LEFT JOIN user_master AS um_by_usr
                    ON um_by_usr.deleted_at IS NULL
                   AND TRIM(COALESCE(a.usr_name, '')) <> ''
                   AND LOWER(TRIM(um_by_usr.username)) = LOWER(TRIM(a.usr_name))
                LEFT JOIN user_master AS um_by_emp
                    ON um_by_emp.deleted_at IS NULL
                   AND TRIM(COALESCE(a.emp_code::text, '')) <> ''
                   AND LOWER(TRIM(um_by_emp.username)) = LOWER(TRIM(a.emp_code::text))
               ";
                $addedBySelect = ",
                    COALESCE(
                        NULLIF(TRIM(um_by_usr.name), ''),
                        NULLIF(TRIM(um_by_usr.username), ''),
                        NULLIF(TRIM(a.usr_name), ''),
                        NULLIF(TRIM(um_by_emp.name), ''),
                        '-'
                    ) AS added_by_name";
            }

            $joinSql = "
                FROM plexecom_customer_units AS a
                LEFT JOIN tbl_vayu_order_category AS d
                    ON a.indent_category::varchar = d.id::varchar
                LEFT JOIN spp_payterm_master AS e
                    ON a.paycode = e.pay_code::varchar
                LEFT JOIN transporter_master AS f
                    ON a.transporter = f.trans_code
                LEFT JOIN LATERAL (
                    SELECT TRIM(COALESCE(cm.cuname, '')) AS cuname
                    FROM customer_master cm
                    WHERE TRIM(cm.cuno) = TRIM(a.cuno)
                    LIMIT 1
                ) dealer ON TRUE
                LEFT JOIN LATERAL (
                    SELECT TRIM(COALESCE(cm.customer_name, '')) AS customer_name
                    FROM customer_masters cm
                    WHERE a.customer_id IS NOT NULL
                      AND cm.id = a.customer_id
                      AND cm.deleted_at IS NULL
                    LIMIT 1
                ) end_customer ON TRUE
                {$addedByJoin}
                WHERE {$userWhere}
                {$where}
            ";
            $totalQry = $this->obconn->prepare("
                SELECT COUNT(DISTINCT refno)
                FROM plexecom_customer_units
                WHERE {$totalUserWhere}
            ");
            if (!$seeAll) {
                $totalQry->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);
            }
            foreach ($assocParams as $key => $value) {
                $totalQry->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalQry->execute();
            $totalRecords = (int) $totalQry->fetchColumn();
            $countSql = "SELECT COUNT(*) FROM (SELECT DISTINCT a.refno {$joinSql}) recent_orders";
            $countStmt = $this->obconn->prepare($countSql);
            if (!$seeAll) {
                $countStmt->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);
            }
            foreach ($assocParams as $key => $value) {
                $countStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            foreach ($params as $key => $value) {
                $countStmt->bindValue($key, $value);
            }
            $countStmt->execute();
            $filteredRecords = (int) $countStmt->fetchColumn();

            if ($isExport) {
                $orderDir = strtolower((string) ($exportRequest['order_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
                $orderDataKey = trim((string) ($exportRequest['order_column'] ?? 'order_date'));
            } else {
                $orderColumnIndex = (int) ($_POST['order'][0]['column'] ?? -1);
                $orderDir = (
                    isset($_POST['order'][0]['dir'])
                    && strtolower((string) $_POST['order'][0]['dir']) === 'asc'
                ) ? 'ASC' : 'DESC';
                $postedColumns = $_POST['columns'] ?? [];
                $orderDataKey = is_array($postedColumns[$orderColumnIndex] ?? null)
                    ? trim((string) ($postedColumns[$orderColumnIndex]['data'] ?? 'order_date'))
                    : 'order_date';
            }

            $orderSqlMap = [
                'ref_no' => 'recent_orders.refno',
                'customer_name' => 'recent_orders.customer_name',
                'order_no' => 'recent_orders.order_number',
                'category' => 'recent_orders.order_category',
                'order_type' => 'recent_orders.order_type',
                'delivery_term' => 'recent_orders.order_type',
                'po_number' => 'recent_orders.pono',
                'payment_term' => "COALESCE(NULLIF(TRIM(recent_orders.pay_desc), ''), '100% Advance')",
                'transporter' => 'recent_orders.transporter',
                'order_status' => "CASE
                    WHEN LOWER(TRIM(COALESCE(recent_orders.approval_status, ''))) = 'rejected' THEN 2
                    WHEN TRIM(COALESCE(recent_orders.order_number, '')) = '' THEN 0
                    ELSE 1
                END",
                'approval_status' => 'recent_orders.approval_status',
                'order_date' => 'recent_orders.sort_order_date',
            ];
            if ($showAddedBy) {
                $orderSqlMap['added_by'] = 'recent_orders.added_by_name';
            }
            $orderExpr = $orderSqlMap[$orderDataKey] ?? 'recent_orders.sort_order_date';

            $sql = "
                SELECT *
                FROM (
                    SELECT DISTINCT ON (a.refno)
                        a.refno,
                        a.cuno,
                        a.order_number,
                        a.pono,
                        a.indent_date,
                        a.order_date,
                        a.order_time,
                        a.ediprocessdt,
                        a.approval_status,
                        COALESCE(a.order_date, a.indent_date) AS sort_order_date,
                        a.emp_code,
                        a.usr_name,
                        d.order_category,
                        {$orderTypeSql} AS order_type,
                        e.pay_desc,
                        f.trans_name AS transporter,
                        {$customerNameSql} AS customer_name
                        {$addedBySelect}
                    {$joinSql}
                    ORDER BY a.refno DESC, a.indent_date DESC
                ) AS recent_orders
                ORDER BY {$orderExpr} {$orderDir} NULLS LAST, recent_orders.refno DESC
            ";
            if (!$isExport) {
                $sql .= ' LIMIT :length OFFSET :start';
            }
            $stmt = $this->obconn->prepare($sql);
            if (!$seeAll) {
                $stmt->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);
            }
            foreach ($assocParams as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            if (!$isExport) {
                $stmt->bindValue(':length', $length, PDO::PARAM_INT);
                $stmt->bindValue(':start', $start, PDO::PARAM_INT);
            }
            $stmt->execute();
            $data = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $refno = (string) ($row['refno'] ?? '');
                $orderNumber = trim((string) ($row['order_number'] ?? ''));
                $orderCuno = trim((string) ($row['cuno'] ?? $this->userId));
                $approvalStatus = (string) ($row['approval_status'] ?? '');
                $orderStatusLabel = $this->resolveRecentOrderStatusLabel($orderNumber, $orderCuno, $approvalStatus);
                $orderDateRaw = $row['order_date'] ?? $row['indent_date'] ?? null;
                $orderTimeRaw = $row['order_time'] ?? null;
                $orderDateFormatted = !empty($orderDateRaw)
                    ? date('d M Y', strtotime((string) $orderDateRaw))
                    : '-';

                $orderStatus = '';
                $linesHtml = '';
                if (!$isExport) {
                    $orderStatus = $this->resolveRecentOrderStatus($orderNumber, $orderCuno, $approvalStatus);
                    $safeRef = htmlspecialchars($refno, ENT_QUOTES, 'UTF-8');
                    $linesHtml = ' <a href="recent_order_details.php?refno='
                        . urlencode($refno)
                        . '" class="btn btn-sm btn-outline-dark mt-2" title="View">'
                        . '<i class="fa fa-eye"></i></a>';

                    if ( !in_array($approvalStatus, ['approved', 'rejected'], true) && $this->canShowRecentOrderRepush(
                        $orderNumber,
                        $orderStatusLabel,
                        $orderDateRaw,
                        $orderTimeRaw,
                        $approvalStatus
                    )) {
                        $cooldownUntil = $this->resolveRecentOrderRepushCooldownUntil($row['ediprocessdt'] ?? null);
                        $disabledAttr = $cooldownUntil !== null ? ' disabled' : '';
                        $untilAttr = $cooldownUntil !== null
                            ? ' data-repush-until="' . (int) $cooldownUntil . '"'
                            : '';
                        $linesHtml .= ' <button type="button" class="btn btn-sm btn-outline-dark mt-2 btn-repush"'
                            . $disabledAttr . $untilAttr
                            . ' title="Re-Push" onclick="rePushOrder(\'' . $safeRef . '\', this)">'
                            . '<i class="fa fa-refresh"></i></button>';
                    }
                }

                $customerName = trim((string) ($row['customer_name'] ?? ''));
                if ($isExport) {
                    $approvalKey = strtolower(trim($approvalStatus));
                    $exportRow = [
                        'ref_no' => $refno !== '' ? $refno : '-',
                        'customer_name' => $customerName !== '' ? $customerName : '-',
                        'order_no' => $row['order_number'] ?? '-',
                        'category' => $row['order_category'] ?? '-',
                        'order_type' => trim((string) ($row['order_type'] ?? '')) !== ''
                            ? (string) $row['order_type']
                            : 'Units',
                        'po_number' => $row['pono'] ?? '-',
                        'payment_term' => $row['pay_desc'] ?? '100% Advance',
                        'transporter' => $row['transporter'] ?? '-',
                        'order_status' => $orderStatusLabel,
                        'approval_status' => ($approvalKey === '' || $approvalKey === 'not_required')
                            ? '-'
                            : order_approval_status_label($approvalKey),
                        'order_date' => $orderDateFormatted,
                    ];
                    if ($showAddedBy) {
                        $addedBy = trim((string) ($row['added_by_name'] ?? ''));
                        $exportRow['added_by'] = $addedBy !== '' ? $addedBy : '-';
                    }
                    $data[] = $exportRow;
                    continue;
                }

                $rowData = [
                    'ref_no'           => htmlspecialchars($refno !== '' ? $refno : '-', ENT_QUOTES, 'UTF-8'),
                    'customer_name'    => htmlspecialchars($customerName !== '' ? $customerName : '-', ENT_QUOTES, 'UTF-8'),
                    'order_no'         => htmlspecialchars($row['order_number'] ?? '-', ENT_QUOTES, 'UTF-8'),
                    'category'         => htmlspecialchars($row['order_category'] ?? '-', ENT_QUOTES, 'UTF-8'),
                    'order_category'   => htmlspecialchars($row['order_category'] ?? '-', ENT_QUOTES, 'UTF-8'),
                    'order_type'       => htmlspecialchars(
                        trim((string) ($row['order_type'] ?? '')) !== ''
                            ? (string) $row['order_type']
                            : 'Units',
                        ENT_QUOTES,
                        'UTF-8'
                    ),
                    'po_number'        => htmlspecialchars($row['pono'] ?? '-', ENT_QUOTES, 'UTF-8'),
                    'payment_term'     => htmlspecialchars($row['pay_desc'] ?? '100% Advance', ENT_QUOTES, 'UTF-8'),
                    'transporter'      => htmlspecialchars($row['transporter'] ?? '-', ENT_QUOTES, 'UTF-8'),
                    'order_status'     => $orderStatus,
                    'approval_status'  => order_approval_status_table_html($row['approval_status'] ?? null),
                    'order_date'       => $orderDateFormatted,
                    'date'             => $orderDateFormatted,
                    'lines'            => $linesHtml,
                ];

                if ($showAddedBy) {
                    $addedBy = trim((string) ($row['added_by_name'] ?? ''));
                    $rowData['added_by'] = htmlspecialchars(
                        $addedBy !== '' ? $addedBy : '-',
                        ENT_QUOTES,
                        'UTF-8'
                    );
                }

                $data[] = $rowData;
            }
            if ($isExport) {
                return [
                    'show_added_by' => $showAddedBy,
                    'rows' => $data,
                ];
            }

            return json_encode([
                'draw'            => $draw,
                'recordsTotal'    => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data'            => $data,
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {
            error_log($e->getMessage());
            if ($isExport) {
                throw $e;
            }
            return json_encode([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage() . $e->getLine(),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }


    public function getRecentOrders_bk_14_07()

    {

        try {

            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;

            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;

            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

            $search = $_POST['search']['value'] ?? '';

            $where = '';

            $params = [];

            if (!empty($search)) {

                $where = "AND (

                    a.refno ILIKE :search

                    OR COALESCE(a.pono, '') ILIKE :search

                    OR a.tplcode ILIKE :search

                    OR a.tpldesc ILIKE :search

                    OR COALESCE(d.order_category, '') ILIKE :search

                )";

                $params[':search'] = "%{$search}%";
            }

            $joinSql = "

                FROM plexecom_customer_units AS a

                LEFT JOIN tbl_vayu_delivery_term AS c

                    ON a.delterms_code = c.delivery_code::varchar

                LEFT JOIN tbl_vayu_order_category AS d

                    ON a.indent_category::varchar = d.id::varchar

                LEFT JOIN spp_payterm_master AS e

                    ON a.paycode = e.pay_code::varchar

                LEFT JOIN transporter_master AS f

                    ON a.transporter = f.trans_code

                WHERE a.cuno = :createdBy

                {$where}

            ";

            $totalQry = $this->obconn->prepare("

                SELECT COUNT(DISTINCT refno)

                FROM plexecom_customer_units

                WHERE cuno = :createdBy

            ");

            $totalQry->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);

            $totalQry->execute();

            $totalRecords = (int) $totalQry->fetchColumn();

            $countSql = "SELECT COUNT(*) FROM (SELECT DISTINCT a.refno {$joinSql}) recent_orders";

            $countStmt = $this->obconn->prepare($countSql);

            $countStmt->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);

            foreach ($params as $key => $value) {

                $countStmt->bindValue($key, $value);
            }

            $countStmt->execute();

            $filteredRecords = (int) $countStmt->fetchColumn();

            $sql = "

                SELECT DISTINCT ON (a.refno)

                    a.refno,

                    a.order_number,

                    a.pono,

                    a.indent_date,

                    d.order_category,

                    c.delivery_term,

                    e.pay_desc,

                    f.trans_name AS transporter

                {$joinSql}

                ORDER BY a.refno DESC, a.indent_date DESC

                LIMIT :length OFFSET :start

            ";

            $stmt = $this->obconn->prepare($sql);

            $stmt->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);

            foreach ($params as $key => $value) {

                $stmt->bindValue($key, $value);
            }

            $stmt->bindValue(':length', $length, PDO::PARAM_INT);

            $stmt->bindValue(':start', $start, PDO::PARAM_INT);

            $stmt->execute();

            $data = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $refno = (string) ($row['refno'] ?? '');

                $orderNumber = trim((string) ($row['order_number'] ?? ''));

                $orderStatus = $this->resolveRecentOrderStatus($orderNumber, $this->customer_code);

                $data[] = [

                    'ref_no'           => $refno,

                    'order_no'         => $row['order_number'],

                    'category'         => $row['order_category'] ?? '-',

                    'order_category'   => $row['order_category'] ?? '-',

                    'delivery_term'    => $row['delivery_term'] ?? '-',

                    'po_number'        => $row['pono'] ?? '-',

                    'payment_term'     => $row['pay_desc'] ?? '-',

                    'transporter'      => $row['transporter'] ?? '-',

                    'order_status'     => $orderStatus,

                    'date'             => !empty($row['indent_date'])

                        ? date('d-m-Y', strtotime($row['indent_date']))

                        : '-',

                    'lines'            => '<button type="button" class="btn btn-sm btn-outline-dark" onclick="openLineItems(\''

                        . htmlspecialchars($refno, ENT_QUOTES, 'UTF-8')

                        . '\')"><i class="fa fa-eye"></i></button>',

                ];
            }

            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;

            return json_encode([

                'draw'            => $draw,

                'recordsTotal'    => $totalRecords,

                'recordsFiltered' => $filteredRecords,

                'data'            => $data,

            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            error_log($e->getMessage());

            return json_encode([

                'draw' => 0,

                'recordsTotal' => 0,

                'recordsFiltered' => 0,

                'data' => [],

                'error' => $e->getMessage() . $e->getLine(),

            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    private function resolveRecentOrderStatus(string $orderNumber, string $cuno, string $approvalStatus = ''): string

    {

        $orderNumber = trim($orderNumber);

        $cuno = trim($cuno);

        if (strcasecmp(trim($approvalStatus), 'rejected') === 0) {
            return '<span class="status-badge border border-dark">Rejected</span>';
        }

        if ($orderNumber === '' || $cuno === '') {

            return '<span class="status-badge border border-dark">Pending</span>';
        }

        $despatchStmt = $this->dpconn->prepare("

            SELECT 1

            FROM despatch

            WHERE cuno = :cuno

              AND TRIM(ordno) = :ordno

              AND cmp != 600

            LIMIT 1

        ");

        $despatchStmt->bindValue(':cuno', $cuno);

        $despatchStmt->bindValue(':ordno', $orderNumber);

        $despatchStmt->execute();

        if ($despatchStmt->fetchColumn()) {

            return '<span class="status-badge border border-dark">Despatched</span>';
        }

        $ackStmt = $this->obconn->prepare("

            SELECT 1

            FROM plexecom_customer_units

            WHERE cuno = :cuno

              AND TRIM(order_number) = :ordno

              AND company != 600

            LIMIT 1

        ");

        $ackStmt->bindValue(':cuno', $cuno);

        $ackStmt->bindValue(':ordno', $orderNumber);

        $ackStmt->execute();

        if ($ackStmt->fetchColumn()) {
            return '<span class="status-badge border border-dark">AO</span>';
        }

        return '<span class="status-badge border border-dark">Pending</span>';
    }

    /**
     * Re-Push is shown only when Approval Status is Approved, the order is Pending,
     * it has no AO number, and it was placed more than 30 minutes ago.
     */
    private function canShowRecentOrderRepush(
        string $orderNumber,
        string $statusLabel,
        $orderDateRaw,
        $orderTimeRaw,
        string $approvalStatus = ''
    ): bool {
        if (strcasecmp(trim($approvalStatus), 'approved') !== 0) {
            return false;
        }

         if (strcasecmp(trim($approvalStatus), 'rejected') !== 0) {
            return false;
        }


        if (trim($orderNumber) !== '') {
            return false;
        }

        if (strcasecmp(trim($statusLabel), 'Pending') !== 0) {
            return false;
        }

        $placedAt = $this->resolveRecentOrderPlacedTimestamp($orderDateRaw, $orderTimeRaw);
        if ($placedAt === null) {
            return false;
        }


        return $placedAt <= (time() - 1800);
    }

    /**
     * Returns unix timestamp when Re-Push cooldown ends, or null if not in cooldown.
     */
    private function resolveRecentOrderRepushCooldownUntil($ediprocessdt): ?int
    {
        $raw = trim((string) ($ediprocessdt ?? ''));
        if ($raw === '') {
            return null;
        }

        $lastPush = strtotime($raw);
        if ($lastPush === false) {
            return null;
        }

        $cooldownUntil = $lastPush + 300; // 5 minutes
        if ($cooldownUntil <= time()) {
            return null;
        }

        return $cooldownUntil;
    }


    /**
     * Build a unix timestamp for when the order was placed.
     * Uses order_date/indent_date + order_time.
     * DB order_time format example: 14:01:26.970592
     */
    private function resolveRecentOrderPlacedTimestamp($orderDateRaw, $orderTimeRaw): ?int
    {
        $dateRaw = trim((string) ($orderDateRaw ?? ''));
        if ($dateRaw === '') {
            return null;
        }

        $dateTs = strtotime($dateRaw);
        if ($dateTs === false) {
            return null;
        }
        $dayStr = date('Y-m-d', $dateTs);

        $timeRaw = trim((string) ($orderTimeRaw ?? ''));
        if ($timeRaw !== '') {
            // Normalize DB time "14:01:26.970592" (or HH:MM:SS / HH:MM) to a parseable value.
            if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?$/', $timeRaw, $m)) {
                $hour = str_pad($m[1], 2, '0', STR_PAD_LEFT);
                $minute = $m[2];
                $second = isset($m[3]) && $m[3] !== '' ? $m[3] : '00';
                $timeRaw = $hour . ':' . $minute . ':' . $second;
            } else {
                // Fallback: drop fractional seconds if present.
                $timeRaw = explode('.', $timeRaw, 2)[0];
            }

            $placed = DateTime::createFromFormat('Y-m-d H:i:s', $dayStr . ' ' . $timeRaw);
            if ($placed instanceof DateTime) {
                return $placed->getTimestamp();
            }

            $placedTs = strtotime($dayStr . ' ' . $timeRaw);
            return $placedTs === false ? null : $placedTs;
        }

        // Legacy rows without order_time: only treat past calendar days as eligible.
        $todayStart = strtotime(date('Y-m-d'));
        if ($todayStart !== false && $dateTs < $todayStart) {
            return strtotime($dayStr);
        }

        return null;
    }

    public function getRecentOrders_bk()
    {


        try {

            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;

            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;

            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

            $search = $_POST['search']['value'] ?? '';

            $where = '';

            $params = [];

            if (!empty($search)) {

                $where = "AND (refno ILIKE :search OR tplcode ILIKE :search OR tpldesc ILIKE :search)";

                $params[':search'] = "%{$search}%";
            }

            $totalQry = $this->obconn->prepare("SELECT DISTINCT(select COUNT(*) FROM plexecom_customer_units WHERE cuno = :createdBy)");

            $totalQry->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);

            $totalQry->execute();

            $totalRecords = $totalQry->fetchColumn();

            $countSql = "SELECT DISTINCT(SELECT COUNT(*) FROM plexecom_customer_units WHERE cuno = :createdBy {$where})";

            $countStmt = $this->obconn->prepare($countSql);

            $countStmt->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);

            foreach ($params as $key => $value) {

                $countStmt->bindValue($key, $value);
            }

            $countStmt->execute();

            $filteredRecords = $countStmt->fetchColumn();

            $sql = "SELECT distinct a.refno, a.order_number, a.indent_date, a.tplcode, a.tpldesc, a.qty, a.price, d.order_category,a.deladdr,c.delivery_term,e.pay_desc,f.trans_name as transporter FROM plexecom_customer_units as a LEFT JOIN tbl_vayu_delivery_term as c on a.delterms_code=c.delivery_code::varchar LEFT JOIN tbl_vayu_order_category as d on a.indent_category::varchar = d.id::varchar LEFT JOIN spp_payterm_master as e on a.paycode=e.pay_code::varchar LEFT JOIN transporter_master as f on a.transporter = f.trans_code  WHERE cuno = :createdBy {$where} ORDER BY refno DESC LIMIT :length OFFSET :start";

            $stmt = $this->obconn->prepare($sql);

            $stmt->bindParam(':createdBy', $this->customer_code, PDO::PARAM_STR);

            foreach ($params as $key => $value) {

                $stmt->bindValue($key, $value);
            }

            $stmt->bindValue(':length', $length, PDO::PARAM_INT);

            $stmt->bindValue(':start', $start, PDO::PARAM_INT);

            $stmt->execute();

            $data = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $data[] = [

                    'order_no'         => $row['refno'],

                    'order_category'   => $row['order_category'],

                    'dealer_address'   => $row['deladdr'],

                    'delivery_term'    => $row['delivery_term'],

                    'payment_term'     => $row['pay_desc'],

                    'transporter'      => $row['transporter'],

                    'date'             => date('d-m-Y', strtotime($row['indent_date'])),

                    'lines' => '<button style="background:transparent;border:none;" onclick="openLineItems(\'' . $row['refno'] . '\')"><i class="fa fa-eye"></i></button>'

                ];
            }
            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;

            return json_encode([

                'draw'            => $draw,

                'recordsTotal'    => (int)$totalRecords,

                'recordsFiltered' => (int)$filteredRecords,

                'data'            => $data

            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            error_log($e->getMessage());

            return json_encode([

                'draw' => 0,

                'recordsTotal' => 0,

                'recordsFiltered' => 0,

                'data' => [],

                'error' => $e->getMessage() . $e->getLine()

            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }


    public function customer_master()
    {
        $search = trim($_POST['search'] ?? '');

        $dealer = trim($_POST['dealer'] ?? '');

        $sql = "SELECT adr_code, cuname, st1, st2, city, pin, state, country, custaddr
            FROM customer_address
            WHERE length(adr_code) = 9";
      
            if ($dealer) {
                $sql .= " AND cuno = :dealer";
            } else {
                $sql .= " AND cuno = :cuno";
            }
        


        if (!empty($search)) {
            $sql .= " AND (
                    LOWER(cuname) LIKE LOWER(:search)
                    OR adr_code LIKE :search
                 )";
        }

        $sql .= " ORDER BY cuname LIMIT 50";

        $stmt = $this->obconn->prepare($sql);


        if ($dealer) {
            $stmt->bindParam(':dealer', $dealer, PDO::PARAM_STR);
        } else {
            $stmt->bindParam(':cuno', $this->customer_code, PDO::PARAM_STR);
        }

        if (!empty($search)) {
            $searchLike = "%{$search}%";
            $stmt->bindParam(':search', $searchLike, PDO::PARAM_STR);
        }

        $stmt->execute();

        $result = [];

        while ($row = $stmt->fetch(PDO::FETCH_OBJ)) {
            $address = order_approval_format_address_text($row->custaddr ?? '');
            if ($address === '') {
                $parts = array_filter([
                    trim((string) ($row->cuname ?? '')),
                    trim((string) ($row->st1 ?? '')),
                    trim((string) ($row->st2 ?? '')),
                    trim((string) ($row->city ?? '')),
                    trim((string) ($row->state ?? '')),
                    trim((string) ($row->pin ?? '')),
                    trim((string) ($row->country ?? '')),
                ], static function ($value) {
                    return $value !== '' && $value !== '-';
                });
                $address = implode("\n", $parts);
            }

            $result[] = [
                'id'   => $row->adr_code,
                'text' => $row->cuname . ' - [' . $row->adr_code .' ] - [ ' . $row->st1 .' '.$row->st2 .' ' .$row->city .' ' .$row->pin . ']',
                'address' => $address,
            ];
        }

        echo json_encode($result, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    public function getAcknowledgeLine()
    {
        $orderNo = $_POST['orderNo'];
        $tableLine = "";
        try {
            $chkLine = $this->obconn->prepare("SELECT * FROM tbl_vayu_orders_line WHERE order_no=:orderNo");
            $chkLine->bindParam(":orderNo", $orderNo, PDO::PARAM_STR);
            $chkLine->execute();
            if ($chkLine->rowCount() > 0) {
                $tableLine .= '
        <div class="table-responsive">
            <table id="orderTableLine" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th>S.No</th>
                        <th>Item Code</th>
                        <th>Item Description</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Total Amount</th>
                    </tr>
                </thead>
                <tbody>';

                $i = 1;

                while ($row = $chkLine->fetch(PDO::FETCH_ASSOC)) {

                    $tableLine .= '
                <tr>
                    <td>' . $i++ . '</td>
                    <td>' . $row['item_code'] . '</td>
                    <td>' . $row['item_description'] . '</td>
                    <td>' . $row['quantity'] . '</td>
                    <td>' . number_format($row['price'], 2) . '</td>
                    <td>' . number_format($row['total_amount'], 2) . '</td>
                </tr>';
                }

                $tableLine .= '
                </tbody>
            </table>
        </div>';
            } else {
                $tableLine = '<div class="alert alert-warning">No line items found.</div>';
            }

            return $tableLine;
        } catch (Exception $e) {
        }
    }


    /**
     * Fetch Recent Order header, line items, and totals by refno.
     *
     * @return array{
     *   success: bool,
     *   error?: string,
     *   header?: array<string, mixed>,
     *   lines?: array<int, array<string, mixed>>,
     *   totals?: array<string, float>
     * }
     */
    public function getRecentOrderDetails_BK090826(?string $refno = null): array
    {
        $refno = trim((string) ($refno ?? ''));
        if ($refno === '') {
            return [
                'success' => false,
                'error' => 'Order reference is required.',
            ];
        }

        try {
            admin_refresh_session_role($this->obconn);
            $seeAll = is_system_admin() || is_management_user();
            $userWhere = $seeAll ? '1=1' : 'a.cuno = :cuno';

            $headerSql = "
                SELECT
                    a.refno,
                    a.cuno,
                    a.cuname,
                    a.order_number,
                    a.pono,
                    a.indent_date,
                    a.order_date,
                    a.order_time,
                    a.delivery_date,
                    a.currency,
                    a.invaddr,
                    a.deladdr,
                    a.delivery_code,
                    a.areacode,
                    a.email,
                    a.pincode,
                    a.district,
                    a.state,
                    a.country,
                    a.frtamount,
                    a.remarks,
                    d.order_category,
                    c.delivery_term,
                    e.pay_desc,
                    f.trans_name AS transporter,
                    g.area_desc
                FROM plexecom_customer_units AS a
                LEFT JOIN tbl_vayu_delivery_term AS c
                    ON a.delterms_code = c.delivery_code::varchar
                LEFT JOIN tbl_vayu_order_category AS d
                    ON a.indent_category::varchar = d.id::varchar
                LEFT JOIN spp_payterm_master AS e
                    ON a.paycode = e.pay_code::varchar
                LEFT JOIN transporter_master AS f
                    ON a.transporter = f.trans_code
                LEFT JOIN area AS g
                    ON a.areacode = g.area_code
                WHERE a.refno = :refno                 
                ORDER BY a.oid ASC
                LIMIT 1
            "; //  AND {$userWhere}

            $headerStmt = $this->obconn->prepare($headerSql);
            $headerStmt->bindValue(':refno', $refno);
            /*
            if (!$seeAll) {
                $headerStmt->bindValue(':cuno', $this->userId);
            }
           */
            $headerStmt->execute();
            $headerRow = $headerStmt->fetch(PDO::FETCH_ASSOC);

            if (!$headerRow) {
                return [
                    'success' => false,
                    'error' => 'Recent order not found or you do not have access to view it.',
                ];
            }

            $linesSql = "
                SELECT
                    a.oid,
                    a.posno,
                    a.tplcode,
                    a.tpldesc,
                    a.uom,
                    a.qty,
                    a.price,
                    a.salestax_code,
                    a.salestpc_value,
                    a.servicetpc_value,
                    a.hsn,
                    a.frtamount
                FROM plexecom_customer_units AS a
                WHERE a.refno = :refno                 
                ORDER BY a.posno ASC NULLS LAST, a.oid ASC
            "; // AND {$userWhere}

            $linesStmt = $this->obconn->prepare($linesSql);
            $linesStmt->bindValue(':refno', $refno);
            /*
            if (!$seeAll) {
                $linesStmt->bindValue(':cuno', $this->customer_code);
            }
*/
            $linesStmt->execute();

            $lines = [];
            $subtotal = 0.0;
            $taxTotal = 0.0;
            $freightTotal = 0.0;

            while ($row = $linesStmt->fetch(PDO::FETCH_ASSOC)) {
                $qty = (float) ($row['qty'] ?? 0);
                $price = (float) ($row['price'] ?? 0);
                $lineBase = round($qty * $price, 2);
                $salesTax = (float) ($row['salestpc_value'] ?? 0);
                $serviceTax = (float) ($row['servicetpc_value'] ?? 0);
                $lineTax = round($salesTax + $serviceTax, 2);
                $lineFreight = (float) ($row['frtamount'] ?? 0);

                $subtotal += $lineBase;
                $taxTotal += $lineTax;
                $freightTotal += $lineFreight;

                $lines[] = [
                    'posno' => trim((string) ($row['posno'] ?? '')) !== ''
                        ? trim((string) $row['posno'])
                        : (string) (count($lines) + 1),
                    'item_code' => trim((string) ($row['tplcode'] ?? '')),
                    'item_desc' => trim((string) ($row['tpldesc'] ?? '')),
                    'uom' => trim((string) ($row['uom'] ?? '')) !== ''
                        ? trim((string) $row['uom'])
                        : '-',
                    'qty' => $qty,
                    'price' => $price,
                    'line_total' => $lineBase,
                    'tax_code' => trim((string) ($row['salestax_code'] ?? '')),
                    'tax_amount' => $lineTax,
                    'hsn' => trim((string) ($row['hsn'] ?? '')),
                ];
            }

            if ($freightTotal <= 0) {
                $freightTotal = (float) ($headerRow['frtamount'] ?? 0);
            }

            $orderNumber = trim((string) ($headerRow['order_number'] ?? ''));
            $cuno = trim((string) ($headerRow['cuno'] ?? $this->customer_code));
            $orderDateRaw = $headerRow['order_date'] ?? $headerRow['indent_date'] ?? null;
            $orderDate = !empty($orderDateRaw) ? date('d-m-Y', strtotime((string) $orderDateRaw)) : '-';
            $orderTime = $headerRow['order_time'] ?? null;



            $deliveryCode = trim((string) ($headerRow['delivery_code'] ?? ''));
            $storedEmail = trim((string) ($headerRow['email'] ?? ''));
            // End-customer orders store email and leave delivery_code empty (or keep email even on older rows).
            $deliveryAddressType = ($storedEmail !== '' || $deliveryCode === '') ? 'end_customer' : 'dealer';

            $header = [
                'refno' => trim((string) ($headerRow['refno'] ?? $refno)),
                'order_number' => $orderNumber !== '' ? $orderNumber : '-',
                'cuno' => $cuno,
                'cuname' => trim((string) ($headerRow['cuname'] ?? '')),
                'po_number' => trim((string) ($headerRow['pono'] ?? '')) !== ''
                    ? trim((string) $headerRow['pono'])
                    : '-',
                'order_date' => $orderDate,
                'order_time' => $orderTime,
                'currency' => trim((string) ($headerRow['currency'] ?? '')) !== ''
                    ? trim((string) $headerRow['currency'])
                    : 'INR',
                'category' => trim((string) ($headerRow['order_category'] ?? '')) !== ''
                    ? trim((string) $headerRow['order_category'])
                    : '-',
                'delivery_term' => trim((string) ($headerRow['delivery_term'] ?? '')) !== ''
                    ? trim((string) $headerRow['delivery_term'])
                    : '-',
                'payment_term' => trim((string) ($headerRow['pay_desc'] ?? '')) !== ''
                    ? trim((string) $headerRow['pay_desc'])
                    : '100% Advance',
                'transporter' => trim((string) ($headerRow['transporter'] ?? '')) !== ''
                    ? trim((string) $headerRow['transporter'])
                    : '-',
                'area' => trim((string) ($headerRow['area_desc'] ?? '')) !== ''
                    ? trim((string) $headerRow['area_desc'])
                    : (trim((string) ($headerRow['areacode'] ?? '')) !== '' ? trim((string) $headerRow['areacode']) : '-'),
                'delivery_date' => !empty($headerRow['delivery_date'])
                    ? date('d-m-Y', strtotime((string) $headerRow['delivery_date']))
                    : '-',
                'email' => $storedEmail,
                'invoice_address' => $this->formatRecentOrderAddressText($headerRow['invaddr'] ?? ''),
                'delivery_address' => $this->formatRecentOrderAddressText($headerRow['deladdr'] ?? ''),
                'delivery_address_type' => $deliveryAddressType,
                'delivery_code' => $deliveryCode,
                'end_customer_name' => trim((string) ($headerRow['cuname'] ?? '')),
                'end_customer_email' => $storedEmail,
                'end_customer_pincode' => trim((string) ($headerRow['pincode'] ?? '')),
                'end_customer_district' => trim((string) ($headerRow['district'] ?? '')),
                'end_customer_state' => trim((string) ($headerRow['state'] ?? '')),
                'end_customer_street1' => '',
                'end_customer_street2' => '',
                'end_customer_city' => '',
                'order_status' => $this->resolveRecentOrderStatusLabel($orderNumber, $cuno),
                'remarks' => trim((string) ($headerRow['remarks'] ?? '')),
            ];

            // Parse end customer street/city/state from deladdr (preferred) or invaddr (legacy submitCart).
            if ($header['delivery_address_type'] === 'end_customer') {
                $rawAddr = trim((string) ($headerRow['deladdr'] ?? ''));
                if ($rawAddr === '' || stripos($rawAddr, '<br') === false) {
                    $rawInv = trim((string) ($headerRow['invaddr'] ?? ''));
                    // Legacy submitCart stored end-customer lines in invaddr with "<br> - <br>" separators.
                    $rawAddr = ($rawInv !== '' && preg_match('/<br\s*\/?>\s*-\s*<br\s*\/?>/i', $rawInv))
                        ? $rawInv
                        : '';
                }
                if ($rawAddr !== '') {
                    $normalized = preg_replace('/<br\s*\/?>\s*-\s*<br\s*\/?>/i', '||', $rawAddr);
                    $normalized = preg_replace('/<br\s*\/?>/i', "\n", (string) $normalized);
                    $normalized = html_entity_decode(strip_tags((string) $normalized), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $addrParts = array_map(
                        static fn($part) => trim((string) $part, " \t\n\r\0\x0B-"),
                        explode('||', (string) $normalized)
                    );
                    $header['end_customer_street1'] = $addrParts[0] ?? '';
                    $header['end_customer_street2'] = $addrParts[1] ?? '';
                    $header['end_customer_city'] = $addrParts[2] ?? '';
                    // Prefer full state name stored in the address blob over state code column.
                    if (trim((string) ($addrParts[3] ?? '')) !== '') {
                        $header['end_customer_state'] = trim((string) $addrParts[3]);
                    }
                    if (trim((string) ($addrParts[4] ?? '')) !== '' && $header['end_customer_district'] === '') {
                        $header['end_customer_district'] = trim((string) $addrParts[4]);
                    }
                    if (trim((string) ($addrParts[5] ?? '')) !== '' && $header['end_customer_pincode'] === '') {
                        $header['end_customer_pincode'] = trim((string) $addrParts[5]);
                    }
                }
            }

            // Resolve dealer delivery address from customer_address table
            if ($header['delivery_address_type'] === 'dealer' && $header['delivery_code'] !== '') {
                try {
                    $addrStmt = $this->dpconn->prepare(
                        "SELECT cuname, st1, st2, city, pin, state, country FROM customer_address WHERE adr_code = :code LIMIT 1"
                    );
                    $addrStmt->execute([':code' => $header['delivery_code']]);
                    $addrRow = $addrStmt->fetch(PDO::FETCH_ASSOC);
                    if ($addrRow) {
                        $parts = array_filter([
                            trim((string) ($addrRow['cuname'] ?? '')),
                            trim((string) ($addrRow['st1'] ?? '')),
                            trim((string) ($addrRow['st2'] ?? '')),
                            trim((string) ($addrRow['city'] ?? '')),
                            trim((string) ($addrRow['state'] ?? '')),
                            trim((string) ($addrRow['pin'] ?? '')),
                            trim((string) ($addrRow['country'] ?? '')),
                        ], fn($v) => $v !== '' && $v !== '-');
                        $header['dealer_delivery_address'] = implode(', ', $parts);
                    }
                } catch (Throwable $e) {
                    // Silently ignore; dealer_delivery_address stays empty
                }
            }

            return [
                'success' => true,
                'header' => $header,
                'lines' => $lines,
                'totals' => [
                    'subtotal' => round($subtotal, 2),
                    'tax' => round($taxTotal, 2),
                    'freight' => round($freightTotal, 2),
                    'grand_total' => round($subtotal + $taxTotal + $freightTotal, 2),
                ],
            ];
        } catch (Exception $e) {
            error_log('getRecentOrderDetails: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Unable to load recent order details.',
            ];
        }
    }



    public function getRecentOrderDetails(?string $refno = null): array
    {
        $refno = trim((string) ($refno ?? ''));
        if ($refno === '') {
            return [
                'success' => false,
                'error' => 'Order reference is required.',
            ];
        }

        try {
            admin_refresh_session_role($this->obconn);
            $seeAll = is_system_admin() || is_management_user();
            $userWhere = $seeAll ? '1=1' : 'a.cuno = :cuno';
            $orderTypeSql = plexecom_order_type_sql($this->obconn, 'a');

            $headerSql = "
                SELECT
                    a.refno,
                    a.cuno,
                    a.cuname,
                    a.order_number,
                    a.pono,
                    a.indent_date,
                    a.order_date,
                    a.order_time,
                    a.delivery_date,
                    a.currency,
                    a.invaddr,
                    a.deladdr,
                    a.delivery_code,
                    a.areacode,
                    a.email,
                    a.customer_id,
                    a.pincode,
                    a.district,
                    a.state,
                    a.country,
                    a.frtamount,
                    a.remarks,
                    a.usr_name,
                    a.approval_status,
                    a.l2_required,
                    a.approval_remarks,
                    a.l1_approved_user_id,
                    a.l1_approved_at,
                    a.l2_approved_user_id,
                    a.l2_approved_at,
                    d.order_category,
                    {$orderTypeSql} AS order_type,
                    COALESCE(NULLIF(TRIM(c.delivery_term), ''), NULLIF(TRIM(a.delterms_code), '')) AS delivery_term,
                    e.pay_desc,
                    f.trans_name AS transporter,
                    g.area_desc
                FROM plexecom_customer_units AS a
                LEFT JOIN tbl_vayu_delivery_term AS c
                    ON a.delterms_code = c.delivery_code::varchar
                LEFT JOIN tbl_vayu_order_category AS d
                    ON a.indent_category::varchar = d.id::varchar
                LEFT JOIN spp_payterm_master AS e
                    ON a.paycode = e.pay_code::varchar
                LEFT JOIN transporter_master AS f
                    ON a.transporter = f.trans_code
                LEFT JOIN area AS g
                    ON a.areacode = g.area_code
                WHERE a.refno = :refno                 
                ORDER BY a.oid ASC
                LIMIT 1
            "; //  AND {$userWhere}

            $headerStmt = $this->obconn->prepare($headerSql);
            $headerStmt->bindValue(':refno', $refno);
            /*
            if (!$seeAll) {
                $headerStmt->bindValue(':cuno', $this->userId);
            }
           */
            $headerStmt->execute();
            $headerRow = $headerStmt->fetch(PDO::FETCH_ASSOC);

            if (!$headerRow) {
                return [
                    'success' => false,
                    'error' => 'Recent order not found or you do not have access to view it.',
                ];
            }

            $linesSql = "
                SELECT
                    a.oid,
                    a.posno,
                    a.tplcode,
                    a.tpldesc,
                    a.uom,
                    a.qty,
                    a.price,
                    a.salestax_code,
                    a.salestpc_value,
                    a.servicetpc_value,
                    a.hsn,
                    a.frtamount,
                    a.price_type as price_type_new
                FROM plexecom_customer_units AS a
                WHERE a.refno = :refno                 
                ORDER BY a.posno ASC NULLS LAST, a.oid ASC
            "; // AND {$userWhere}

            $linesStmt = $this->obconn->prepare($linesSql);
            $linesStmt->bindValue(':refno', $refno);
            /*
            if (!$seeAll) {
                $linesStmt->bindValue(':cuno', $this->customer_code);
            }
*/
            $linesStmt->execute();

            $lines = [];
            $subtotal = 0.0;
            $taxTotal = 0.0;
            $freightTotal = 0.0;
            $hasLevel1Price = false;
            $hasLevel2Price = false;

            while ($row = $linesStmt->fetch(PDO::FETCH_ASSOC)) {
                $normalizedPriceType = cart_normalize_price_type($row['price_type_new'] ?? '');
                if ($normalizedPriceType === 'level_1') {
                    $hasLevel1Price = true;
                } elseif ($normalizedPriceType === 'level_2') {
                    $hasLevel2Price = true;
                }

                if ($row['price_type_new'] == 'clp') {
                    $price_type_new = 'CLP - Customer List Price';
                } else if ($row['price_type_new'] == 'dealer') {
                    $price_type_new = 'Dealer Price';
                } else if ($row['price_type_new'] == 'level_1') {
                    $price_type_new = 'Level 1 Approval Price';
                } else if ($row['price_type_new'] == 'level_2') {
                    $price_type_new = 'Level 2 Approval Price';
                } else {
                    $price_type_new = '-' . $row['price_type_new'];
                }
                $qty = (float) ($row['qty'] ?? 0);
                $price = (float) ($row['price'] ?? 0);
                $lineBase = round($qty * $price, 2);
                $salesTax = (float) ($row['salestpc_value'] ?? 0);
                $serviceTax = (float) ($row['servicetpc_value'] ?? 0);
                $lineTax = round($salesTax + $serviceTax, 2);
                $lineFreight = (float) ($row['frtamount'] ?? 0);

                $subtotal += $lineBase;
                $taxTotal += $lineTax;
                $freightTotal += $lineFreight;

                $lines[] = [
                    'posno' => trim((string) ($row['posno'] ?? '')) !== ''
                        ? trim((string) $row['posno'])
                        : (string) (count($lines) + 1),
                    'item_code' => trim((string) ($row['tplcode'] ?? '')),
                    'item_desc' => trim((string) ($row['tpldesc'] ?? '')),
                    'uom' => trim((string) ($row['uom'] ?? '')) !== ''
                        ? trim((string) $row['uom'])
                        : '-',
                    'qty' => $qty,
                    'price' => $price,
                    'price_type' => cart_price_type_label($row['price_type'] ?? 'clp'),
                    'price_type_new' => $price_type_new,
                    'line_total' => $lineBase,
                    'tax_code' => trim((string) ($row['salestax_code'] ?? '')),
                    'tax_amount' => $lineTax,
                    'hsn' => trim((string) ($row['hsn'] ?? '')),
                ];
            }

            if ($freightTotal <= 0) {
                $freightTotal = (float) ($headerRow['frtamount'] ?? 0);
            }

            $orderNumber = trim((string) ($headerRow['order_number'] ?? ''));
            $cuno = trim((string) ($headerRow['cuno'] ?? $this->customer_code));
            $orderDateRaw = $headerRow['order_date'] ?? $headerRow['indent_date'] ?? null;
            $orderDate = !empty($orderDateRaw) ? date('d-m-Y', strtotime((string) $orderDateRaw)) : '-';
            $orderTime = $headerRow['order_time'] ?? null;



            $deliveryCode = trim((string) ($headerRow['delivery_code'] ?? ''));
            $storedEmail = trim((string) ($headerRow['email'] ?? ''));
            // End-customer orders store email and leave delivery_code empty (or keep email even on older rows).
            $deliveryAddressType = ($storedEmail !== '' || $deliveryCode === '') ? 'end_customer' : 'dealer';

            $header = [
                'refno' => trim((string) ($headerRow['refno'] ?? $refno)),
                'order_number' => $orderNumber !== '' ? $orderNumber : '-',
                'cuno' => $cuno,
                'cuname' => trim((string) ($headerRow['cuname'] ?? '')),
                'customer_id' => (int) ($headerRow['customer_id'] ?? 0),
                'po_number' => trim((string) ($headerRow['pono'] ?? '')) !== ''
                    ? trim((string) $headerRow['pono'])
                    : '-',
                'order_date' => $orderDate,
                'order_time' => $orderTime,
                'currency' => trim((string) ($headerRow['currency'] ?? '')) !== ''
                    ? trim((string) $headerRow['currency'])
                    : 'INR',
                'category' => trim((string) ($headerRow['order_category'] ?? '')) !== ''
                    ? trim((string) $headerRow['order_category'])
                    : '-',
                'order_type' => trim((string) ($headerRow['order_type'] ?? '')) !== ''
                    ? trim((string) $headerRow['order_type'])
                    : 'Units',
                'delivery_term' => trim((string) ($headerRow['delivery_term'] ?? '')) !== ''
                    ? trim((string) $headerRow['delivery_term'])
                    : '-',
                'payment_term' => trim((string) ($headerRow['pay_desc'] ?? '')) !== ''
                    ? trim((string) $headerRow['pay_desc'])
                    : '100% Advance',
                'transporter' => trim((string) ($headerRow['transporter'] ?? '')) !== ''
                    ? trim((string) $headerRow['transporter'])
                    : '-',
                'area' => trim((string) ($headerRow['area_desc'] ?? '')) !== ''
                    ? trim((string) $headerRow['area_desc'])
                    : (trim((string) ($headerRow['areacode'] ?? '')) !== '' ? trim((string) $headerRow['areacode']) : '-'),
                'delivery_date' => !empty($headerRow['delivery_date'])
                    ? date('d-m-Y', strtotime((string) $headerRow['delivery_date']))
                    : '-',
                'email' => $storedEmail,
                'invoice_address' => $this->formatRecentOrderAddressText($headerRow['invaddr'] ?? ''),
                'delivery_address' => $this->formatRecentOrderAddressText($headerRow['deladdr'] ?? ''),
                'delivery_address_type' => $deliveryAddressType,
                'delivery_code' => $deliveryCode,
                'end_customer_name' => trim((string) ($headerRow['cuname'] ?? '')),
                'end_customer_email' => $storedEmail,
                'end_customer_pincode' => trim((string) ($headerRow['pincode'] ?? '')),
                'end_customer_district' => trim((string) ($headerRow['district'] ?? '')),
                'end_customer_state' => trim((string) ($headerRow['state'] ?? '')),
                'end_customer_street1' => '',
                'end_customer_street2' => '',
                'end_customer_city' => '',
                'order_status' => $this->resolveRecentOrderStatusLabel(
                    $orderNumber,
                    $cuno,
                    (string) ($headerRow['approval_status'] ?? '')
                ),
                'remarks' => trim((string) ($headerRow['remarks'] ?? '')),
            ];
            $header = array_merge(
                $header,
                order_approval_order_level_details($this->obconn, $headerRow, $refno)
            );
            $approvalStatus = strtolower(trim((string) ($headerRow['approval_status'] ?? '')));
            $l2RequiredFlag = user_bool_from_value($headerRow['l2_required'] ?? false);
            $showL1Approval = $hasLevel1Price || $hasLevel2Price
                || ($approvalStatus !== '' && $approvalStatus !== 'not_required');
            $skipLevel1 = order_approval_requester_skips_level1(
                $this->obconn,
                order_approval_order_requester_user_id(
                    $this->obconn,
                    $headerRow,
                    order_approval_request_for_refno($this->obconn, $refno) ?? []
                )
            );
            $header['show_approval'] = $showL1Approval;
            $header['show_l1_approval'] = $showL1Approval && !$skipLevel1;
            $header['show_l2_approval'] = $hasLevel2Price || $l2RequiredFlag;

            // Parse end customer street/city/state from deladdr (preferred) or invaddr (legacy submitCart).
            if ($header['delivery_address_type'] === 'end_customer') {
                $rawAddr = trim((string) ($headerRow['deladdr'] ?? ''));
                if ($rawAddr === '' || stripos($rawAddr, '<br') === false) {
                    $rawInv = trim((string) ($headerRow['invaddr'] ?? ''));
                    // Legacy submitCart stored end-customer lines in invaddr with "<br> - <br>" separators.
                    $rawAddr = ($rawInv !== '' && preg_match('/<br\s*\/?>\s*-\s*<br\s*\/?>/i', $rawInv))
                        ? $rawInv
                        : '';
                }
                if ($rawAddr !== '') {
                    $normalized = preg_replace('/<br\s*\/?>\s*-\s*<br\s*\/?>/i', '||', $rawAddr);
                    $normalized = preg_replace('/<br\s*\/?>/i', "\n", (string) $normalized);
                    $normalized = html_entity_decode(strip_tags((string) $normalized), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $addrParts = array_map(
                        static fn($part) => trim((string) $part, " \t\n\r\0\x0B-"),
                        explode('||', (string) $normalized)
                    );
                    $header['end_customer_street1'] = $addrParts[0] ?? '';
                    $header['end_customer_street2'] = $addrParts[1] ?? '';
                    $header['end_customer_city'] = $addrParts[2] ?? '';
                    // Prefer full state name stored in the address blob over state code column.
                    if (trim((string) ($addrParts[3] ?? '')) !== '') {
                        $header['end_customer_state'] = trim((string) $addrParts[3]);
                    }
                    if (trim((string) ($addrParts[4] ?? '')) !== '' && $header['end_customer_district'] === '') {
                        $header['end_customer_district'] = trim((string) $addrParts[4]);
                    }
                    if (trim((string) ($addrParts[5] ?? '')) !== '' && $header['end_customer_pincode'] === '') {
                        $header['end_customer_pincode'] = trim((string) $addrParts[5]);
                    }
                }
            }

            // Resolve dealer delivery address from customer_address table
            if ($header['delivery_address_type'] === 'dealer' && $header['delivery_code'] !== '') {
                try {
                    $addrStmt = $this->dpconn->prepare(
                        "SELECT cuname, st1, st2, city, pin, state, country FROM customer_address WHERE adr_code = :code LIMIT 1"
                    );
                    $addrStmt->execute([':code' => $header['delivery_code']]);
                    $addrRow = $addrStmt->fetch(PDO::FETCH_ASSOC);
                    if ($addrRow) {
                        $parts = array_filter([
                            trim((string) ($addrRow['cuname'] ?? '')),
                            trim((string) ($addrRow['st1'] ?? '')),
                            trim((string) ($addrRow['st2'] ?? '')),
                            trim((string) ($addrRow['city'] ?? '')),
                            trim((string) ($addrRow['state'] ?? '')),
                            trim((string) ($addrRow['pin'] ?? '')),
                            trim((string) ($addrRow['country'] ?? '')),
                        ], fn($v) => $v !== '' && $v !== '-');
                        $header['dealer_delivery_address'] = implode(', ', $parts);
                    }
                } catch (Throwable $e) {
                    // Silently ignore; dealer_delivery_address stays empty
                }
            }

            return [
                'success' => true,
                'header' => $header,
                'lines' => $lines,
                'totals' => [
                    'subtotal' => round($subtotal, 2),
                    'tax' => round($taxTotal, 2),
                    'freight' => round($freightTotal, 2),
                    'grand_total' => round($subtotal + $taxTotal + $freightTotal, 2),
                ],
            ];
        } catch (Exception $e) {
            error_log('getRecentOrderDetails: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Unable to load recent order details.',
            ];
        }
    }

    private function formatRecentOrderAddressText($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '-';
        }

        // Convert stored HTML line breaks to plain text lines.
        $value = preg_replace('/<br\s*\/?>/i', "\n", $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = [];
        foreach (preg_split('/\R+/', $value) as $line) {
            $line = trim($line);
            $line = trim($line, "- \t");
            if ($line === '' || $line === '-') {
                continue;
            }
            if (!in_array($line, $lines, true)) {
                $lines[] = $line;
            }
        }

        return $lines === [] ? '-' : implode("\n", $lines);
    }

    private function formatRecentOrderAddressText_BK090826($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '-';
        }

        // Convert stored HTML line breaks to plain text lines.
        $value = preg_replace('/<br\s*\/?>/i', "\n", $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = [];
        foreach (preg_split('/\R+/', $value) as $line) {
            $line = trim($line);
            $line = trim($line, "- \t");
            if ($line === '' || $line === '-') {
                continue;
            }
            if (!in_array($line, $lines, true)) {
                $lines[] = $line;
            }
        }

        return $lines === [] ? '-' : implode("\n", $lines);
    }

    private function resolveRecentOrderStatusLabel(string $orderNumber, string $cuno, string $approvalStatus = ''): string
    {
        $orderNumber = trim($orderNumber);
        $cuno = trim($cuno);

        if (strcasecmp(trim($approvalStatus), 'rejected') === 0) {
            return 'Rejected';
        }

        if ($orderNumber === '' || $cuno === '') {
            return 'Pending';
        }

        $despatchStmt = $this->dpconn->prepare("
            SELECT 1
            FROM despatch
            WHERE cuno = :cuno
              AND TRIM(ordno) = :ordno
              AND cmp != 600
            LIMIT 1
        ");
        $despatchStmt->bindValue(':cuno', $cuno);
        $despatchStmt->bindValue(':ordno', $orderNumber);
        $despatchStmt->execute();

        if ($despatchStmt->fetchColumn()) {
            return 'Despatched';
        }

        $ackStmt = $this->obconn->prepare("
            SELECT 1
            FROM plexecom_customer_units
            WHERE cuno = :cuno
              AND TRIM(order_number) = :ordno
              AND company != 600
            LIMIT 1
        ");
        $ackStmt->bindValue(':cuno', $cuno);
        $ackStmt->bindValue(':ordno', $orderNumber);
        $ackStmt->execute();

        if ($ackStmt->fetchColumn()) {
            return 'AO';
        }

        return 'Pending';
    }









    public function getRecentOrderLine()
    {
        $orderNo = $_POST['orderNo'];
        $tableLine = "";
        try {
            $chkLine = $this->obconn->prepare("SELECT * FROM plexecom_customer_units WHERE refno=:orderNo");
            $chkLine->bindParam(":orderNo", $orderNo, PDO::PARAM_STR);
            $chkLine->execute();
            if ($chkLine->rowCount() > 0) {
                $tableLine .= '
        <div class="table-responsive">
            <table id="orderTableLine" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th>S.No</th>
                        <th>Item Code</th>
                        <th>Item Description</th>
                        <th>Quantity</th>
                        <th>Price</th>
                    </tr>
                </thead>
                <tbody>';

                $i = 1;

                while ($row = $chkLine->fetch(PDO::FETCH_ASSOC)) {

                    $tableLine .= '
                <tr>
                    <td>' . $i++ . '</td>
                    <td>' . $row['tplcode'] . '</td>
                    <td>' . $row['tpldesc'] . '</td>
                    <td>' . $row['qty'] . '</td>
                    <td>' . number_format($row['price'], 2) . '</td>
                </tr>';
                }

                $tableLine .= '
                </tbody>
            </table>
        </div>';
            } else {
                $tableLine = '<div class="alert alert-warning">No line items found.</div>';
            }

            return $tableLine;
        } catch (Exception $e) {
        }
    }

    public function getDespatchDetails()
    {
        try {

            $draw   = $_POST['draw'] ?? 0;
            $start  = $_POST['start'] ?? 0;
            $length = $_POST['length'] ?? 10;
            $search = $_POST['search']['value'] ?? '';

            $cuno = $this->customer_code;

            $where = " WHERE a.cmp != 600 AND a.dpst NOT IN ('SLS500','SLS01','SO0600','SAL01') AND a.cuno = :cuno ";

            $params = [
                ':cuno' => $cuno
            ];

            if (!empty($search)) {
                $where .= " AND (CAST(a.invno AS TEXT) ILIKE :search
    OR CAST(a.ordno AS TEXT) ILIKE :search
    OR a.cuname ILIKE :search
    OR a.dpst ILIKE :search
    OR d.dpst_desc ILIKE :search)";
                $params[':search'] = "%{$search}%";
            }

            $totalSql = "SELECT COUNT(*) FROM (SELECT DISTINCT ON(a.invdate,a.cmp,a.ordno,a.invref,a.invno) a.invno FROM despatch a LEFT JOIN lr_details b ON a.invref = b.invref AND a.invno = b.invno AND a.cmp = b.company LEFT JOIN dpst_master d ON d.dpst_code::text = a.dpst WHERE a.cmp != 600 AND a.dpst NOT IN ('SLS500','SLS01','SO0600','SAL01') AND a.cuno = :cuno) x";

            $totalStmt = $this->dpconn->prepare($totalSql);
            $totalStmt->bindValue(':cuno', $cuno);
            $totalStmt->execute();
            $totalRecords = (int)$totalStmt->fetchColumn();


            $countSql = "SELECT COUNT(*) FROM ( SELECT DISTINCT ON(a.invdate,a.cmp,a.ordno,a.invref,a.invno) a.invno FROM despatch a LEFT JOIN lr_details b ON a.invref = b.invref AND a.invno = b.invno AND a.cmp = b.company LEFT JOIN dpst_master d ON d.dpst_code::text = a.dpst {$where}) x";
            $countStmt = $this->dpconn->prepare($countSql);
            foreach ($params as $key => $value) {
                $countStmt->bindValue($key, $value);
            }
            $countStmt->execute();
            $filteredRecords = (int)$countStmt->fetchColumn();
            $sql = "SELECT DISTINCT ON(a.invdate,a.cmp,a.ordno,a.invref,a.invno)a.invno,a.invdate,a.comm_dt,a.invref,a.dpst,d.dpst_desc,a.ordno,a.ord_date,a.posno,a.cmp,b.tname,b.lrno,b.lrdate,b.cases,b.bundles,b.boxes,b.carton_box,b.spl_cases,b.weight,b.w_unit,b.dly_code,a.cuno,a.cuname FROM despatch a LEFT JOIN lr_details b ON a.invref = b.invref AND a.invno = b.invno AND a.cmp = b.company LEFT JOIN dpst_master d
            ON d.dpst_code::text = a.dpst {$where} ORDER BY a.invdate DESC, a.ordno,
            a.invref, a.invno LIMIT :length OFFSET :start";
            $stmt = $this->dpconn->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->execute();
            $data = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $data[] = [
                    'cuno'       => $row['cuno'],
                    'dpst'       => $row['dpst'],
                    'ordno'      => $row['ordno'],
                    'invno'      => $row['invno'],
                    'invdt'    => date('d-m-Y', strtotime($row['invdate'])),
                    'transporter' => $row['tname'],
                    'lrno'       => $row['lrno'],
                    'lrdate'     => !empty($row['lrdate'])
                        ? date('d-m-Y', strtotime($row['lrdate']))
                        : '',
                    'packing' => 'Cases:' . $row['cases'] . ' ' . 'Boxes:' . $row['boxes'] . '' . 'Bundles:' . $row['bundles'] . 'Cartoons:' . $row['carton_box'] . ' ' . 'Special Cases:' . $row['spl_cases'],
                    'weight'     => $row['weight'],
                    'action'     => '<a href="invoice.php?invno=' .
                        urlencode($row['invno']) .
                        '&invref=' .
                        urlencode($row['invref']) .
                        '">View</a>'
                ];
            }

            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;

            echo json_encode([
                'draw'            => (int)$draw,
                'recordsTotal'    => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data'            => $data
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            echo json_encode([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    public function getLrDetails()
    {
        try {

            $draw   = isset($_POST['draw']) ? (int)$_POST['draw'] : 0;
            $start  = isset($_POST['start']) ? (int)$_POST['start'] : 0;
            $length = isset($_POST['length']) ? (int)$_POST['length'] : 10;

            $search = $_POST['search']['value'] ?? '';

            $cuno = $this->customer_code;

            $where = '';

            if (!empty($search)) {
                $where = "
            AND (
                l.dpst ILIKE :search
                OR COALESCE(d.dpst_desc,'') ILIKE :search
                OR l.ordno::text ILIKE :search
                OR l.invno::text ILIKE :search
                OR COALESCE(l.lrno,'') ILIKE :search
                OR COALESCE(l.tname,'') ILIKE :search
            )
        ";
            }

            /* Total Records */

            $totalStmt = $this->dpconn->prepare("
        SELECT COUNT(*)
        FROM (
            SELECT DISTINCT
                ordno,
                invno,
                invdate,
                invref
            FROM lrdetails
            WHERE cuno = :cuno
              AND divcode <> '6'
        ) x
    ");

            $totalStmt->bindValue(':cuno', $cuno);
            $totalStmt->execute();

            $totalRecords = (int)$totalStmt->fetchColumn();

            /* Filtered Records */

            $countStmt = $this->dpconn->prepare("
        SELECT COUNT(*)
        FROM (
            SELECT DISTINCT
                l.ordno,
                l.invno,
                l.invdate,
                l.invref
            FROM lrdetails l
            LEFT JOIN dpst_master d
                ON TRIM(l.dpst) = TRIM(d.dpst_code::text)
            WHERE l.cuno = :cuno
              AND l.divcode <> '6'
              $where
        ) x
    ");

            $countStmt->bindValue(':cuno', $cuno);

            if (!empty($search)) {
                $countStmt->bindValue(':search', "%{$search}%");
            }

            $countStmt->execute();

            $filteredRecords = (int)$countStmt->fetchColumn();

            /* Main Data Query */

            $sql = "
        SELECT DISTINCT
            l.ordno AS aono,
            l.invno,
            l.invdate,
            l.lrno,
            l.lrdate,
            l.tname,
            l.dpst,
            d.dpst_desc,
            l.invref
        FROM lrdetails l
        LEFT JOIN dpst_master d
            ON TRIM(l.dpst) = TRIM(d.dpst_code::text)
        WHERE l.cuno = :cuno
          AND l.divcode <> '6'
          $where
        ORDER BY l.invdate DESC
        LIMIT :length OFFSET :start
    ";

            $stmt = $this->dpconn->prepare($sql);

            $stmt->bindValue(':cuno', $cuno);

            if (!empty($search)) {
                $stmt->bindValue(':search', "%{$search}%");
            }

            $stmt->bindValue(':length', $length, PDO::PARAM_INT);
            $stmt->bindValue(':start', $start, PDO::PARAM_INT);

            $stmt->execute();

            $data = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $data[] = [
                    'dpst'      => $row['dpst'],
                    'dpst_desc' => $row['dpst_desc'],

                    'ordno' => '<a href="lrview.php?ordno=' .
                        urlencode($row['aono']) .
                        '" target="_blank">' .
                        $row['aono'] .
                        '</a>',

                    'invoice' => '<a href="despatchview1.php?invref=' .
                        urlencode($row['invref']) .
                        '&invno=' .
                        urlencode($row['invno']) .
                        '" target="_blank">' .
                        $row['invref'] . '-' . $row['invno'] .
                        '</a>',

                    'invdate' => !empty($row['invdate'])
                        ? date('d-m-Y', strtotime($row['invdate']))
                        : '',

                    'tname' => $row['tname'],
                    'lrno'  => $row['lrno'],

                    'lrdate' => !empty($row['lrdate'])
                        ? date('d-m-Y', strtotime($row['lrdate']))
                        : ''
                ];
            }

            $draw = filter_input(INPUT_POST, 'draw', FILTER_VALIDATE_INT);
            $draw = ($draw !== false && $draw !== null) ? $draw : 0;

            echo json_encode([
                'draw'            => $draw,
                'recordsTotal'    => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data'            => $data
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Exception $e) {

            echo json_encode([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage()
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    /**
     * APPROVAL MODULE: Send approved order to LN so AO Number can be generated.
     * order_number stays empty until LN callback updates it.
     */
    public function generateAoNumberAfterApproval(string $refno): ?string
    {
        $refno = trim($refno);
        if ($refno === '') {
            return 'Order reference is required.';
        }

        $linesStmt = $this->obconn->prepare('
                SELECT *
                FROM plexecom_customer_units
                WHERE refno = :refno
                ORDER BY oid ASC
            ');
        $linesStmt->bindValue(':refno', $refno);
        $linesStmt->execute();
        $rows = $linesStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return 'Order not found.';
        }

        $header = $rows[0];
        if (trim((string) ($header['order_number'] ?? '')) !== '') {
            return 'AO Number has already been generated for this order.';
        }

        $aoBlock = order_approval_ao_block_reason($header);
        if ($aoBlock !== null) {
            return $aoBlock;
        }

        try {
            $bearerToken = $this->getBearerTokenLN();
            if ($bearerToken === '') {
                return 'Unable to authenticate with LN API.';
            }

            $xml = $this->buildProcessSalesOrderXmlForRepush($rows);
            if ($xml === '') {
                return 'Unable to build sales order payload for LN.';
            }

            $ionResult = $this->sendIonSalesOrderMessage($xml, $bearerToken);
            if (empty($ionResult['success'])) {
                return (string) ($ionResult['message'] ?? 'LN request failed.');
            }

            $upd = $this->obconn->prepare('
                    UPDATE plexecom_customer_units
                    SET ediprocessdt = CURRENT_TIMESTAMP
                    WHERE refno = :refno
                ');
            $upd->bindValue(':refno', $refno);
            $upd->execute();

            return null;
        } catch (Throwable $e) {
            error_log('generateAoNumberAfterApproval: ' . $e->getMessage() . ' @ ' . $e->getLine());
            return 'Unable to generate AO Number. Please use Re-Push later.';
        }
    }

    /**
     * Re-push an existing pending order to Infor LN to regenerate AO number.
     */
    public function rePushOrder()
    {
        $refno = trim((string) ($_POST['refno'] ?? $_POST['refNo'] ?? ''));
        if ($refno === '') {
            return json_encode([
                'status' => 'error',
                'message' => 'Order reference is required.',
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }

        try {
            admin_refresh_session_role($this->obconn);
            $seeAll = is_system_admin() || is_management_user();

            $linesStmt = $this->obconn->prepare("
                SELECT *
                FROM plexecom_customer_units
                WHERE refno = :refno
                ORDER BY oid ASC
            ");
            $linesStmt->bindValue(':refno', $refno);
            $linesStmt->execute();
            $rows = $linesStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($rows)) {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Order not found.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $header = $rows[0];
            $orderCuno = trim((string) ($header['cuno'] ?? ''));

            if (
                !$seeAll && $orderCuno !== '' && $orderCuno !== (string) $this->customer_code
                && !user_submitter_is_associated_dealer(
                    $this->obconn,
                    (string) ($header['usr_name'] ?? ''),
                    $orderCuno
                )
            ) {
                return json_encode([
                    'status' => 'error',
                    'message' => 'You do not have access to re-push this order.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $orderNumber = trim((string) ($header['order_number'] ?? ''));
            if ($orderNumber !== '') {
                return json_encode([
                    'status' => 'ao_generated',
                    'message' => 'AO Number has already been generated for this order.',
                    'order_number' => $orderNumber,
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $statusLabel = $this->resolveRecentOrderStatusLabel($orderNumber, $orderCuno);
            if (strcasecmp($statusLabel, 'Pending') !== 0) {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Re-Push is only allowed for Pending orders.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            if (strcasecmp(trim((string) ($header['approval_status'] ?? '')), 'approved') !== 0) {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Re-Push is available only after the Approval Status is Approved.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $cooldownUntil = $this->resolveRecentOrderRepushCooldownUntil($header['ediprocessdt'] ?? null);
            if ($cooldownUntil !== null) {
                $remaining = max(1, $cooldownUntil - time());
                return json_encode([
                    'status' => 'error',
                    'message' => 'Please wait ' . ceil($remaining / 60) . ' minute(s) before trying Re-Push again.',
                    'cooldown_until' => $cooldownUntil,
                    'cooldown_remaining' => $remaining,
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $bearerToken = $this->getBearerTokenLN();
            if ($bearerToken === '') {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Unable to authenticate with LN API.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $xml = $this->buildProcessSalesOrderXmlForRepush($rows);
            if ($xml === '') {
                return json_encode([
                    'status' => 'error',
                    'message' => 'Unable to build sales order payload for re-push.',
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $ionResult = $this->sendIonSalesOrderMessage($xml, $bearerToken);
            if (empty($ionResult['success'])) {
                return json_encode([
                    'status' => 'error',
                    'message' => (string) ($ionResult['message'] ?? 'Re-Push request failed.'),
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            }

            $upd = $this->obconn->prepare("
                UPDATE plexecom_customer_units
                SET ediprocessdt = CURRENT_TIMESTAMP
                WHERE refno = :refno
            ");
            $upd->bindValue(':refno', $refno);
            $upd->execute();

            $newCooldownUntil = time() + 300;

            return json_encode([
                'status' => 'success',
                'message' => 'Re-Push request submitted successfully. Please wait 5 minutes before trying again.',
                'cooldown_until' => $newCooldownUntil,
                'refno' => $refno,
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        } catch (Throwable $e) {
            error_log('rePushOrder: ' . $e->getMessage() . ' @ ' . $e->getLine());
            return json_encode([
                'status' => 'error',
                'message' => 'Unable to re-push order. Please try again later.',
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
    }

    /**
     * Rebuild Process.SalesOrder XML from stored plexecom_customer_units rows.
     */
    private function buildProcessSalesOrderXmlForRepush(array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $header = $rows[0];
        $refno = trim((string) ($header['refno'] ?? ''));
        $cuno = trim((string) ($header['cuno'] ?? ''));
        if ($refno === '' || $cuno === '') {
            return '';
        }

        $datetime = gmdate('Y-m-d\TH:i:s\Z');

        $cmp = (int) ($header['company'] ?? 401);
        if ($cmp <= 0) {
            $cmp = 401;
        }
        $dpst = trim((string) ($header['dpst'] ?? ''));
        if ($dpst === '') {
            $dpst = ($cmp === 490) ? 'Y0011' : 'Y0001';
        }
        $warehouseDefault = trim((string) ($header['warehouse'] ?? ''));
        if ($warehouseDefault === '') {
            $warehouseDefault = ($cmp === 490) ? '102' : 'Y57';
        }
        $paycode = trim((string) ($header['paycode'] ?? '301'));
        if ($paycode === '') {
            $paycode = '301';
        }
        $delterms = trim((string) ($header['delterms_code'] ?? 'CIF'));
        if ($delterms === '') {
            $delterms = 'CIF';
        }
        $state = trim((string) ($header['state'] ?? 'TN'));
        if ($state === '') {
            $state = 'TN';
        }
        $country = trim((string) ($header['country'] ?? 'IND'));
        $indcatLabel = 'Normal Order';

        $shipTo = $this->resolveRepushShipToAddress($header);
        $cuname = $this->xmlEscape((string) ($shipTo['cuname'] ?? ''));
        $street1 = $this->xmlEscape((string) ($shipTo['street1'] ?? ''));
        $street2 = $this->xmlEscape((string) ($shipTo['street2'] ?? ''));
        $city = $this->xmlEscape((string) ($shipTo['city'] ?? ''));
        $shipState = $this->xmlEscape((string) ($shipTo['state'] ?? $state));
        $pincode = $this->xmlEscape((string) ($shipTo['pincode'] ?? ''));

        $usrName = trim((string) ($header['usr_name'] ?? $this->userId));
        $userEmail = '';
        try {
            $emailStmt = $this->obconn->prepare("SELECT email FROM user_master WHERE username = :username LIMIT 1");
            $emailStmt->bindValue(':username', $usrName);
            $emailStmt->execute();
            $userEmail = preg_replace('/^\s+|\s+$/u', '', (string) ($emailStmt->fetchColumn() ?: ''));
        } catch (Throwable $e) {
            $userEmail = '';
        }
        $userEmail = $this->xmlEscape($userEmail);
        $safeRef = $this->xmlEscape($refno);
        $safeCuno = $this->xmlEscape($cuno);
        $safeDpst = $this->xmlEscape($dpst);
        $safePay = $this->xmlEscape($paycode);
        $safeDelterms = $this->xmlEscape($delterms);
        $safeState = $this->xmlEscape($state);
        $salesPerson = $this->xmlEscape($usrName !== '' ? $usrName : (string) $this->userId);

        $xml = "<?xml version='1.0' encoding='UTF-8'?>
                <messageRequest>
                    <documentName>Process.SalesOrder</documentName>
                    <fromLogicalId>lid://infor.ims.ho_mscrm</fromLogicalId>
                    <toLogicalId>lid://default</toLogicalId>
                    <messageId>lid://infor.ims.mscrm_sync_salesorder_" . $datetime . "</messageId>
                    <document>
                    <value>
                    <![CDATA[
                <ProcessSalesOrder xmlns='http://schema.infor.com/InforOAGIS/2'
                    xmlns:xsi='http://www.w3.org/2001/XMLSchema-instance'
                    xsi:schemaLocation='http://schema.infor.com/InforOAGIS/2 http://schema.infor.com/trunk/InforOAGIS/BODs/Developer/ProcessSalesOrder.xsd'
                    xmlns:xsd='http://www.w3.org/2001/XMLSchema'
                    releaseID='9.2'
                    versionID='2.5.0'>
                    <ApplicationArea>
                    <Sender>
                            <LogicalID>lid://infor.ims.mscrm</LogicalID>
                            <ComponentID>crm</ComponentID>
                            <ConfirmationCode>OnError</ConfirmationCode>
                        </Sender><CreationDateTime>" . $datetime . "</CreationDateTime><BODID>infor-nid:infor.ln:" . $cmp . "::" . $safeRef . ":?SalesOrder&amp;verb=Sync</BODID>
                    </ApplicationArea>
                    <DataArea>
                        <Process>
                            <TenantID>ELGI2_PRD</TenantID>
                            <AccountingEntityID>" . $cmp . "</AccountingEntityID>
                            <LocationID>S_" . $cmp . "</LocationID>
                            <ActionCriteria>
                                <ActionExpression actionCode='Add' />
                            </ActionCriteria>
                        </Process>
                <SalesOrder>
                <SalesOrderHeader>
                    <DocumentID agencyRole='Supplier'>
                        <ID>" . $safeRef . "</ID>
                    </DocumentID>
                    <AlternateDocumentID agencyRole='Customer'><ID>" . $safeRef . "</ID></AlternateDocumentID>
                    <DocumentDateTime>" . $datetime . "</DocumentDateTime><Status><Code>Open</Code></Status>
                    <SupplierParty>
                    <Location type='Office'>
                        <ID>" . $safeDpst . "</ID>
                    </Location>
                    </SupplierParty>
                    <CustomerParty>
                        <PartyIDs><ID>" . $safeCuno . "</ID></PartyIDs>
                    </CustomerParty>
                    <ShipToParty>
                            <PartyIDs>
                                <ID>" . $safeCuno . "</ID>
                            </PartyIDs>
                            <Location>
                            <Address type='Discrete'>
                            <AttentionOfName>" . $cuname . "</AttentionOfName>
                            <StreetName>" . $street1 . "</StreetName>
                            <BuildingName>" . $street2 . "</BuildingName>
                            <Floor></Floor>
                            <CityName>" . $city . "</CityName>
                            <CountrySubDivisionCode>" . $shipState . "</CountrySubDivisionCode>
                            <CountryCode>IN</CountryCode>
                            <PostalCode>" . $pincode . "</PostalCode>
                            </Address>
                            </Location>
                    </ShipToParty>
                    <TransportationTerm>
                        <IncotermsCode>" . $safeDelterms . "</IncotermsCode>
                    </TransportationTerm>
                    <PaymentTerm>
                        <IDs><ID>" . $safePay . "</ID></IDs>
                    </PaymentTerm>
                    <RequestedShipDateTime>" . $datetime . "</RequestedShipDateTime>
                    <UserArea>
                        <Property>
                        <NameValue name='ln.Area' type='StringType'>051</NameValue>
                        </Property>
                         <Property>
                        <NameValue name='ln.SalesPriceList' type='StringType'>VAY</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='Ln.CRMMAIL' type='StringType'>" . $userEmail . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='ln.CRMID' type='StringType'>" . $safeRef . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.PriceOverride' type='StringType'>Y</NameValue></Property>
                        <Property>
                        <NameValue name='crm.AccountType' type='StringType'>C</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.OrderCategory' type='StringType'>" . $this->xmlEscape($indcatLabel) . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.OrderType' type='StringType'>" . $this->xmlEscape($indcatLabel) . "</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.TODApplicable' type='StringType'>N</NameValue>
                        </Property>
                        <Property>
                        <NameValue name='crm.CustomerState' type='StringType'>" . $safeState . "</NameValue>
                        </Property>
                    </UserArea>
                    <SalesPersonReference>
                        <IDs><ID>" . $salesPerson . "</ID></IDs>
                    <SalesPersonRole>Internal</SalesPersonRole>
                </SalesPersonReference>
                </SalesOrderHeader>";

        $lineNo = 10;
        $lineCount = 0;
        foreach ($rows as $item) {
            $tplcode = trim((string) ($item['tplcode'] ?? ''));
            if ($tplcode === '') {
                continue;
            }
            $qty = (float) ($item['qty'] ?? 0);
            $price = (float) ($item['price'] ?? 0);
            $warehouse = trim((string) ($item['warehouse'] ?? ''));
            if ($warehouse === '') {
                $warehouse = $warehouseDefault;
            }

            $xml .= "<SalesOrderLine>
                    <LineNumber>" . $lineNo . "</LineNumber>
                    <Item>
                        <ItemID><ID>" . $this->xmlEscape($tplcode) . "</ID></ItemID>
                    </Item>
                    <Quantity unitCode='NOS'>" . $qty . "</Quantity>
                    <UnitPrice>
                        <Amount>" . $price . "</Amount>
                        <PerQuantity unitCode='NOS'>" . $qty . "</PerQuantity>
                    </UnitPrice>
                    <UserArea>
                        <Property>
                        <NameValue name='ln.HSNCode' type='StringType'>80:11</NameValue>
                        </Property>
                        <Property><NameValue name='ln.Motor' type='StringType'>ELGI</NameValue>
                        </Property>
                    </UserArea>
                    <CarrierParty>
                        <PartyIDs>
                            <ID>TC3</ID>
                        </PartyIDs>
                    </CarrierParty>
                    <ShipFromParty>
                        <Location type='Warehouse'>
                            <ID>W_" . $this->xmlEscape($warehouse) . "</ID>
                        </Location>
                    </ShipFromParty>
                    </SalesOrderLine>";

            $lineNo += 10;
            $lineCount++;
        }

        if ($lineCount === 0) {
            return '';
        }

        $xml .= " </SalesOrder>
                </DataArea>
                </ProcessSalesOrder>]]>
                </value>
                <encoding>NONE</encoding>
                <characterSet>UTF-8</characterSet>
                </document>
                </messageRequest>";

        return $xml;
    }

    /**
     * Resolve ship-to fields for re-push from stored order header.
     */
    private function resolveRepushShipToAddress(array $header): array
    {
        $result = [
            'cuname' => trim((string) ($header['cuname'] ?? '')),
            'street1' => '',
            'street2' => '',
            'city' => '',
            'state' => trim((string) ($header['state'] ?? 'TN')),
            'pincode' => trim((string) ($header['pincode'] ?? '')),
        ];

        $deliveryCode = trim((string) ($header['delivery_code'] ?? ''));
        if ($deliveryCode !== '') {
            try {
                $addrStmt = $this->dpconn->prepare(
                    "SELECT cuname, st1, st2, city, pin, state FROM customer_address WHERE adr_code = :code LIMIT 1"
                );
                $addrStmt->execute([':code' => $deliveryCode]);
                $addrRow = $addrStmt->fetch(PDO::FETCH_ASSOC);
                if ($addrRow) {
                    $result['cuname'] = trim((string) ($addrRow['cuname'] ?? $result['cuname']));
                    $result['street1'] = trim((string) ($addrRow['st1'] ?? ''));
                    $result['street2'] = trim((string) ($addrRow['st2'] ?? ''));
                    $result['city'] = trim((string) ($addrRow['city'] ?? ''));
                    $result['state'] = trim((string) ($addrRow['state'] ?? $result['state']));
                    $result['pincode'] = trim((string) ($addrRow['pin'] ?? $result['pincode']));
                }
            } catch (Throwable $e) {
                // Keep fallback values.
            }
            return $result;
        }

        // End-customer: parse street/city from deladdr blob when present.
        $rawAddr = trim((string) ($header['deladdr'] ?? ''));
        if ($rawAddr !== '' && stripos($rawAddr, '<br') !== false) {
            $normalized = preg_replace('/<br\s*\/?>\s*-\s*<br\s*\/?>/i', '||', $rawAddr);
            $normalized = preg_replace('/<br\s*\/?>/i', "\n", (string) $normalized);
            $normalized = html_entity_decode(strip_tags((string) $normalized), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $parts = array_map(
                static fn($part) => trim((string) $part, " \t\n\r\0\x0B-"),
                explode('||', (string) $normalized)
            );
            $result['street1'] = $parts[0] ?? '';
            $result['street2'] = $parts[1] ?? '';
            $result['city'] = $parts[2] ?? '';
            if (trim((string) ($parts[3] ?? '')) !== '' && strlen(trim((string) $parts[3])) <= 5) {
                // Often state code; prefer stored state code already in $result['state'].
            }
            if (trim((string) ($parts[5] ?? '')) !== '' && $result['pincode'] === '') {
                $result['pincode'] = trim((string) $parts[5]);
            }
        }

        return $result;
    }

    /**
     * POST Process.SalesOrder XML to Infor ION messaging API.
     */
    private function sendIonSalesOrderMessage(string $xml, string $bearerToken): array
    {
        $url = 'https://mingle-ionapi.eu1.inforcloudsuite.com/ELGI_TST/IONSERVICES/api/ion/messaging/service/v2/message';
        $maxRetries = 3;
        $retryDelay = 1;
        $response = false;
        $errno = 0;
        $error = '';
        $httpCode = 0;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $xml,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/xml; charset=UTF-8',
                    'Authorization: Bearer ' . $bearerToken,
                ],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 30,
                CURLOPT_TIMEOUT        => 60,
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            ]);

            $response = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno === 0) {
                break;
            }

            error_log("rePushOrder ION attempt {$attempt}: cURL Error {$errno} - {$error}");
            if ($errno === CURLE_COULDNT_CONNECT && $attempt < $maxRetries) {
                sleep($retryDelay);
                continue;
            }

            return [
                'success' => false,
                'message' => "cURL Error {$errno}: {$error}",
            ];
        }

        if ($errno !== 0) {
            return [
                'success' => false,
                'message' => "cURL Error {$errno}: {$error}",
            ];
        }

        $data = json_decode((string) $response, true);
        if ($httpCode === 201 && is_array($data) && (($data['status'] ?? '') === 'OK')) {
            return [
                'success' => true,
                'message' => 'OK',
                'http_code' => $httpCode,
            ];
        }

        $message = is_array($data)
            ? (string) ($data['message'] ?? 'Unknown error from LN API')
            : 'Unexpected response from LN API';

        return [
            'success' => false,
            'message' => $message,
            'http_code' => $httpCode,
        ];
    }

    private function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function getBearerTokenLN()
    {

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://mingle-sso.eu1.inforcloudsuite.com:443/ELGI_TST/as/token.oauth2',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'token_name'    => getenv('API_TOKEN_NAME'),
                'grant_type'    => getenv('API_GRANT_TYPE'),
                'redirect_uri'  => 'https://mingle-sso.eu1.inforcloudsuite.com:443/ELGI_TST/as/token.oauth2',
                'client_id'     => getenv('API_CLIENT_ID'),
                'client_secret' => getenv('API_CLIENT_SECRET'),
                'username'      => getenv('API_USERNAME'),
                'password'      => getenv('API_PASSWORD'),
                'scope'         => ''
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ]
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            echo 'cURL Error: ' . curl_error($ch);
        }
        $data = json_decode($response, true);
        unset($ch);
        return isset($data['access_token']) && is_string($data['access_token'])
            ? $data['access_token']
            : '';
    }

    function search_dealer()
    {
        $search = htmlspecialchars(trim($_POST['search'] ?? ''), ENT_QUOTES, 'UTF-8');

        $sql = "SELECT cuno, cuname
        FROM customer_master
        WHERE 1=1";

        if (!empty($search)) {
            $sql .= " AND (
                LOWER(cuname) LIKE LOWER(:search)
                OR cuno LIKE :search
             )";
        }

        $sql .= " ORDER BY cuname LIMIT 50";

        $stmt = $this->dpconn->prepare($sql);

        if (!empty($search)) {
            $searchLike = "%{$search}%";
            $stmt->bindValue(':search', $searchLike, PDO::PARAM_STR);
        }

        $stmt->execute();

        $result = [];

        while ($row = $stmt->fetch(PDO::FETCH_OBJ)) {
            $result[] = [
                'id'   => $row->cuno,
                'text' => $row->cuname . ' - [' . $row->cuno . ']'
            ];
        }

        return json_encode($result, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    public function getComplaintItems()
    {
        try {
            $complaintNo = trim(filter_input(INPUT_POST, 'complaintNo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
            if (empty($complaintNo)) {
                return json_encode(['status' => false, 'message' => 'Complaint number is required']);
            }

            // "Complaint Number" as typed by the dealer may be the numeric complaints.id
            // or the fab_number business reference - match whichever fits.
            $where = ctype_digit($complaintNo) ? 'c.id = :complaintNo' : 'c.fab_number = :complaintNo';

            $sql = "SELECT c.id AS complaint_id, spr.id AS part_id, spr.machine_model_code, spr.machine_model, spr.quantity FROM complaints c
                INNER JOIN complaint_service_logs csl ON csl.complaint_id = c.id
                INNER JOIN service_log_part_replacements spr ON spr.service_log_id = csl.service_log_id
                WHERE $where
                  AND c.deleted_at IS NULL
                  AND spr.deleted_at IS NULL
                ORDER BY spr.created_at DESC";

            $stmt = $this->obconn->prepare($sql);
            $stmt->bindValue(':complaintNo', $complaintNo);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) {
                return json_encode(['status' => false, 'message' => 'No items found for this complaint number']);
            }

            $items = [];
            foreach ($rows as $row) {
                $itemCode = $row['machine_model_code'];
                $itemName = $row['machine_model'];
                $price = 0;

                // Look up the master description + cost for this part code, if it exists there.
                $getMaster = $this->obconn->prepare("SELECT tpldesc, cos FROM product_master_vayu WHERE tplcode = :tplcode LIMIT 1");
                $getMaster->bindValue(':tplcode', $itemCode);
                $getMaster->execute();
                $master = $getMaster->fetch(PDO::FETCH_ASSOC);

                if ($master) {
                    if (!empty($master['tpldesc'])) {
                        $itemName = $master['tpldesc'];
                    }
                    $price = $master['cos'] ?? 0;
                }

                $items[] = [
                    'id' => $row['part_id'],
                    'item_code' => $itemCode,
                    'item_name' => $itemName,
                    'qty' => $row['quantity'],
                    'price' => $price
                ];
            }

            return json_encode([
                'status' => true,
                'complaint_id' => $rows[0]['complaint_id'],
                'items' => $items
            ]);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return json_encode(['status' => false, 'message' => 'Unable to fetch complaint items']);
        }
    }

    public function submitFocComplaintItems()
    {
        try {
            $items = json_decode(filter_input(INPUT_POST, 'items', FILTER_UNSAFE_RAW) ?? '[]', true);

            if (empty($items) || !is_array($items)) {
                return json_encode(['status' => false, 'message' => 'No items selected']);
            }

            $orderType = 3; // FOC
            $price = 0;     // Free of charge

            $this->obconn->beginTransaction();

            foreach ($items as $item) {
                $itemCode = filter_var($item['item_code'] ?? '', FILTER_SANITIZE_SPECIAL_CHARS);
                $itemName = filter_var($item['item_name'] ?? '', FILTER_SANITIZE_SPECIAL_CHARS);
                $qty = filter_var($item['qty'] ?? 0, FILTER_VALIDATE_FLOAT);

                if (empty($itemCode) || $qty <= 0) {
                    continue;
                }

                $getDpst = $this->obconn->prepare("SELECT dpst FROM product_master_vayu WHERE tplcode = :tplcode LIMIT 1");
                $getDpst->bindValue(':tplcode', $itemCode);
                $getDpst->execute();
                $dpstRow = $getDpst->fetch(PDO::FETCH_ASSOC);
                $dpst = $dpstRow['dpst'] ?? '-';

                $stmt = $this->obconn->prepare("SELECT qty FROM tbl_vayu_cartitems WHERE created_by = :createdBy AND status = 0 AND item_code = :item_code AND order_type = :orderType");
                $stmt->bindValue(':createdBy', $this->userId);
                $stmt->bindValue(':item_code', $itemCode);
                $stmt->bindValue(':orderType', $orderType);
                $stmt->execute();
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existing) {
                    $insert = $this->obconn->prepare("INSERT INTO tbl_vayu_cartitems(item_code,item_name,price,qty,total_amount,created_by,dpst,order_type) VALUES (:item_code,:item_name,:price,:qty,:total_amount,:created_by,:dpst,:order_type)");
                    $insert->bindValue(':item_code', $itemCode);
                    $insert->bindValue(':item_name', $itemName);
                    $insert->bindValue(':price', $price);
                    $insert->bindValue(':qty', $qty);
                    $insert->bindValue(':total_amount', 0);
                    $insert->bindValue(':created_by', $this->userId);
                    $insert->bindValue(':dpst', $dpst);
                    $insert->bindValue(':order_type', $orderType);
                    $insert->execute();
                } else {
                    $updatedQty = $existing['qty'] + $qty;
                    $update = $this->obconn->prepare("UPDATE tbl_vayu_cartitems SET qty = :qty, total_amount = :totalAmount WHERE created_by = :createdBy AND status = 0 AND item_code = :item_code AND order_type = :orderType");
                    $update->bindValue(':qty', $updatedQty);
                    $update->bindValue(':totalAmount', 0);
                    $update->bindValue(':createdBy', $this->userId);
                    $update->bindValue(':item_code', $itemCode);
                    $update->bindValue(':orderType', $orderType);
                    $update->execute();
                }
            }

            $this->obconn->commit();
            return json_encode(['status' => true]);
        } catch (PDOException $e) {
            $this->obconn->rollBack();
            error_log($e->getMessage());
            return json_encode(['status' => false, 'message' => 'Unable to submit complaint items']);
        }
    }
}