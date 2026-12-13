<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireLogin();
requireRole("staff");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Create New Bill";
$staffId = (int)($_SESSION["user_id"] ?? 0);

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$success = "";
$error = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

require_once __DIR__ . '/../includes/bill_tax.php';
[$gstEnabled, $gstRate, $gstin] = billTaxSettings($conn);

/* Quick Add Customer AJAX */

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "add_customer") {
    header("Content-Type: application/json");

    try {
        if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
            throw new Exception("Invalid security token.");
        }

        $name = trim($_POST["name"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $address = trim($_POST["address"] ?? "");

        if ($name === "") {
            throw new Exception("Customer name is required.");
        }

        $stmt = $conn->prepare("
            INSERT INTO customers (name, phone, address)
            VALUES (?, ?, ?)
        ");

        $stmt->execute([$name, $phone, $address]);

        $newCustomerId = (int)$conn->lastInsertId();

        logAudit(
            "CREATE",
            "Customers",
            "Staff added customer: " . $name .
            " (Customer ID: " . $newCustomerId . ")"
        );

        echo json_encode([
            "success" => true,
            "id" => $newCustomerId,
            "name" => $name,
            "phone" => $phone
        ]);

    } catch (Throwable $e) {
        http_response_code(400);

        echo json_encode([
            "success" => false,
            "message" => $e->getMessage()
        ]);
    }

    exit;
}

/* Create Bill */

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "create_bill") {
    try {
        if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
            throw new Exception("Invalid security token.");
        }

        $customerId = (int)($_POST["customer_id"] ?? 0);
        $discount = (float)($_POST["discount"] ?? 0);
        $initialPayment = (float)($_POST["initial_payment"] ?? 0);
        $paymentMode = $_POST["payment_mode"] ?? "cash";

        $productIds = $_POST["product_id"] ?? [];
        $quantities = $_POST["quantity"] ?? [];

        $allowedModes = ["cash", "upi", "bank", "other"];

        if (!in_array($paymentMode, $allowedModes, true)) {
            throw new Exception("Invalid payment mode.");
        }

        if ($customerId <= 0) {
            throw new Exception("Please select a customer.");
        }

        if (!is_array($productIds) || !is_array($quantities) || count($productIds) === 0) {
            throw new Exception("Please add at least one product.");
        }

        if ($discount < 0 || $initialPayment < 0) {
            throw new Exception("Invalid discount or payment amount.");
        }

        $conn->beginTransaction();

        /* Verify Customer */

        $customerStmt = $conn->prepare("
            SELECT id, name FROM customers WHERE id = ?
        ");

        $customerStmt->execute([$customerId]);
        $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            throw new Exception("Customer not found.");
        }

        /* Prepare Products */

        $items = [];
        $originalTotal = 0;
        $requestedStock = [];

        foreach ($productIds as $index => $productId) {
            $productId = (int)$productId;
            $quantity = (float)($quantities[$index] ?? 0);

            if ($productId <= 0 || $quantity <= 0) {
                throw new Exception("Invalid product or quantity.");
            }

            if ($quantity > 100000) {
                throw new Exception("Quantity is too large.");
            }

            $requestedStock[$productId] = ($requestedStock[$productId] ?? 0) + $quantity;
        }

        /* Lock Product Records */

        $productStmt = $conn->prepare("
            SELECT id, sku, name, selling_price, purchase_price, quantity
            FROM products
            WHERE id = ?
            FOR UPDATE
        ");

        foreach ($requestedStock as $productId => $requiredQuantity) {
            $productStmt->execute([$productId]);
            $product = $productStmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new Exception("A selected product was not found.");
            }

            if ((float)$product["quantity"] < $requiredQuantity) {
                throw new Exception(
                    "Insufficient stock for " . $product["name"] .
                    ". Available: " . $product["quantity"]
                );
            }

            $items[$productId] = [
                "id" => (int)$product["id"],
                "name" => $product["name"],
                "selling_price" => (float)$product["selling_price"],
                "purchase_price" => (float)$product["purchase_price"],
                "quantity" => $requiredQuantity
            ];
        }

        /* Calculate Bill */

        foreach ($productIds as $index => $productId) {
            $productId = (int)$productId;
            $quantity = (float)$quantities[$index];

            $product = $items[$productId];
            $subtotal = round($product["selling_price"] * $quantity, 2);

            $originalTotal += $subtotal;
        }

        $originalTotal = round($originalTotal, 2);
        $discount = round($discount, 2);

        if ($discount > $originalTotal) {
            throw new Exception("Discount cannot exceed bill amount.");
        }

        if ($gstEnabled && $gstin !== "" && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
            throw new Exception("Invalid GSTIN in Settings.");
        }
        [$taxableAmount, $gstAmount, $settlementAmount] = billTaxTotals($originalTotal, $discount, $gstEnabled, $gstRate);

        if ($initialPayment > $settlementAmount) {
            throw new Exception("Payment cannot exceed final bill amount.");
        }

        $totalReceived = round($initialPayment, 2);
        $balance = round($settlementAmount - $totalReceived, 2);

        if ($balance <= 0) {
            $status = "settled";
        } elseif ($totalReceived > 0) {
            $status = "partial";
        } else {
            $status = "unpaid";
        }

        /* Generate Bill Number */

        $billNumber = "FT-" . date("Ymd") . "-" . strtoupper(bin2hex(random_bytes(3)));

        /* Insert Bill */

        $billStmt = $conn->prepare("
            INSERT INTO bills (
                bill_number,
                customer_id,
                original_total,
                discount,
                settlement_amount,
                total_received,
                balance,
                status,
                created_by,
                gst_enabled, gst_rate, taxable_amount, gst_amount, gstin_snapshot, bill_date
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $billStmt->execute([
            $billNumber,
            $customerId,
            $originalTotal,
            $discount,
            $settlementAmount,
            $totalReceived,
            $balance,
            $status,
            $staffId,
            $gstEnabled ? 1 : 0, $gstEnabled ? $gstRate : 0, $taxableAmount, $gstAmount,
            $gstEnabled && $gstin !== "" ? $gstin : null
        ]);

        $billId = (int)$conn->lastInsertId();

        /* Insert Bill Items and Deduct Stock */

        $itemStmt = $conn->prepare("
            INSERT INTO bill_items (
                bill_id,
                product_id,
                product_name,
                purchase_price,
                selling_price,
                quantity,
                subtotal
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $stockStmt = $conn->prepare("
            UPDATE products
            SET quantity = quantity - ?
            WHERE id = ?
        ");

        $movementStmt = $conn->prepare("
            INSERT INTO stock_movements (
                product_id,
                movement_type,
                quantity,
                reference_id,
                reason,
                created_at
            )
            VALUES (?, 'sale', ?, ?, ?, NOW())
        ");

        foreach ($productIds as $index => $productId) {
            $productId = (int)$productId;
            $quantity = (float)$quantities[$index];

            $product = $items[$productId];

            $sellingPrice = $product["selling_price"];
            $purchasePrice = $product["purchase_price"];
            $subtotal = round($sellingPrice * $quantity, 2);

            $itemStmt->execute([
                $billId,
                $productId,
                $product["name"],
                $purchasePrice,
                $sellingPrice,
                $quantity,
                $subtotal
            ]);

            $stockStmt->execute([
                $quantity,
                $productId
            ]);

            $movementStmt->execute([
                $productId,
                -$quantity,
                $billId,
                "Sale through bill " . $billNumber
            ]);
        }

        /* Insert Initial Payment */

        if ($initialPayment > 0) {
            $paymentStmt = $conn->prepare("
                INSERT INTO payments (
                    bill_id,
                    amount,
                    payment_mode,
                    payment_date
                )
                VALUES (?, ?, ?, NOW())
            ");

            $paymentStmt->execute([
                $billId,
                $initialPayment,
                $paymentMode
            ]);
        }

        $conn->commit();

        /* AUDIT LOG: BILL CREATED */

        logAudit(
            "CREATE",
            "Billing",
            "Staff created bill " . $billNumber .
            " for customer " . $customer["name"] .
            " (Bill ID: " . $billId . ")" .
            " | Original: ₹" . number_format($originalTotal, 2) .
            " | Discount: ₹" . number_format($discount, 2) .
            " | Final Amount: ₹" . number_format($settlementAmount, 2) .
            " | Initial Payment: ₹" . number_format($initialPayment, 2) .
            " | Balance: ₹" . number_format($balance, 2) .
            " | Payment Mode: " . $paymentMode
        );

        header("Location: bill_details.php?id=" . $billId . "&created=success");
        exit;

    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $error = $e->getMessage();
    }
}

/* Fetch Customers */

$customers = $conn->query("
    SELECT id, name, phone
    FROM customers
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Fetch Available Products */

$products = $conn->query("
    SELECT id, sku, name, selling_price, quantity
    FROM products
    WHERE quantity > 0
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . "/includes/layout.php";
?>

<style>
/* BILLING PAGE */

.billing-container {
    max-width: 1500px;
    width: 100%;
    margin: 0 auto;
    padding: 25px;
    box-sizing: border-box;
    color: #f1f3f2;
    font-size: 13px;
}

/* PAGE HEADING */

.billing-container .billing-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
    flex-wrap: wrap;
}

.billing-container .billing-heading h2 {
    color: #f1f3f2;
    font-size: 23px;
    margin: 0;
}

.billing-container .billing-heading span {
    color: #899391;
    font-size: 13px;
}

/* CARDS */

.billing-container .billing-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    transition: border-color .2s ease;
}

.billing-container .billing-card:hover {
    border-color: #c9a46a70;
}

.billing-container .billing-card h3 {
    font-size: 16px;
    color: #d4b47c;
    margin: 0 0 20px;
}

/* FORM */

.billing-container .form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.billing-container .form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.billing-container .form-group label {
    font-size: 13px;
    color: #929c98;
}

.billing-container .form-group input,
.billing-container .form-group select {
    width: 100%;
    box-sizing: border-box;
    padding: 12px;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #303d38;
    border-radius: 8px;
    outline: none;
    font-size: 13px;
    transition: border-color .2s ease, box-shadow .2s ease;
}

.billing-container .form-group input:focus,
.billing-container .form-group select:focus {
    border-color: #c9a46a;
    box-shadow: 0 0 0 2px rgba(201, 164, 106, 0.12);
}

.billing-container .form-group input::placeholder {
    color: #78817e;
}

.billing-container .form-group select option {
    background: #131a1a;
    color: #f1f3f2;
}

/* CUSTOMER ROW */

.billing-container .customer-row {
    display: flex;
    gap: 12px;
    align-items: end;
}

.billing-container .customer-row .form-group {
    flex: 1;
}

/* BUTTONS */

.billing-container .gold-btn,
.billing-container .secondary-btn {
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 11px 18px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.billing-container .secondary-btn {
    padding: 10px 15px;
}

.billing-container .gold-btn:hover,
.billing-container .secondary-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

/* PRODUCTS TABLE */

.billing-container .products-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.billing-container .products-table th,
.billing-container .products-table td {
    padding: 13px 10px;
    border-bottom: 1px solid #222b29;
    text-align: left;
}

.billing-container .products-table th {
    color: #87918d;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
    background: #131a1a;
    border-bottom: 1px solid #293331;
}

.billing-container .products-table td {
    color: #f1f3f2;
    font-size: 13px;
}

.billing-container .products-table input,
.billing-container .products-table select {
    background: #0b0f10;
    border: 1px solid #303d38;
    color: #f1f3f2;
    padding: 12px;
    border-radius: 8px;
    width: 100%;
    box-sizing: border-box;
    font-size: 13px;
}

.billing-container .products-table input:focus,
.billing-container .products-table select:focus {
    outline: none;
    border-color: #c9a46a;
}

.billing-container .products-table select option {
    background: #131a1a;
    color: #f1f3f2;
}

.billing-container .table-wrapper {
    overflow-x: auto;
    width: 100%;
}

/* REMOVE PRODUCT */

.billing-container .remove-btn {
    background: #4a2424;
    color: #f18c8c;
    border: 1px solid #ef8888;
    padding: 8px 11px;
    border-radius: 8px;
    font-size: 12px;
    cursor: pointer;
    transition: .2s ease;
}

.billing-container .remove-btn:hover {
    background: #ef8888;
    border-color: #ef8888;
    color: #111;
}

/* ADD PRODUCT */

.billing-container .add-row {
    margin-top: 15px;
}

/* BILL SUMMARY */

.billing-container .bill-summary {
    max-width: 420px;
    margin-left: auto;
    margin-top: 22px;
    padding: 15px 18px;
    background: #0b0f10;
    border: 1px solid #25302e;
    border-radius: 10px;
}

.billing-container .summary-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 12px 0;
    border-bottom: 1px solid #222b29;
    color: #929c98;
    font-size: 13px;
}

.billing-container .summary-row strong {
    color: #f1f3f2;
    font-weight: 600;
}

.billing-container .summary-row.final {
    font-size: 16px;
    color: #d4b47c;
    font-weight: 700;
}

.billing-container .summary-row.final strong {
    color: #d4b47c;
}

/* ALERT */

.billing-container .alert {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 13px;
}

.billing-container .alert-error {
    background: #4a2424;
    color: #f18c8c;
    border: 1px solid #ef8888;
}

/* SUBMIT */

.billing-container .submit-bill {
    width: 100%;
    margin-top: 20px;
    padding: 14px;
    font-size: 14px;
}

/* CUSTOMER MODAL */

#customerModal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, .78);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 15px;
}

#customerModal.active {
    display: flex;
}

#customerModal .modal-content {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 20px;
    width: 100%;
    max-width: 450px;
    box-sizing: border-box;
    box-shadow: 0 15px 45px rgba(0, 0, 0, .4);
}

#customerModal .modal-content h3 {
    color: #d4b47c;
    font-size: 16px;
    margin: 0 0 20px;
}

#customerModal .form-group label {
    color: #929c98;
    font-size: 13px;
}

#customerModal .form-group input {
    width: 100%;
    box-sizing: border-box;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 12px;
    font-size: 13px;
    outline: none;
}

#customerModal .form-group input:focus {
    border-color: #c9a46a;
    box-shadow: 0 0 0 2px rgba(201, 164, 106, .12);
}

#customerModal .form-group input::placeholder {
    color: #78817e;
}

#customerModal .modal-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

#customerModal .modal-actions button {
    flex: 1;
}

#customerMessage {
    font-size: 13px;
    color: #929c98;
}

/* RESPONSIVE */

@media (max-width: 900px) {
    .billing-container .form-grid {
        grid-template-columns: 1fr 1fr;
    }
}

@media (max-width: 650px) {
    .billing-container {
        padding: 18px 15px;
    }

    .billing-container .billing-heading h2 {
        font-size: 20px;
    }

    .billing-container .billing-card {
        padding: 17px;
    }

    .billing-container .form-grid {
        grid-template-columns: 1fr;
    }

    .billing-container .customer-row {
        align-items: stretch;
        flex-direction: column;
    }

    .billing-container .customer-row button {
        width: 100%;
    }

    .billing-container .bill-summary {
        max-width: 100%;
        box-sizing: border-box;
    }

    #customerModal .modal-content {
        padding: 18px;
    }
}
</style>

<div class="billing-container">

    <div class="billing-heading">
        <h2>Create New Bill</h2>
        <span>Staff Billing Panel</span>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="billingForm">

        <input type="hidden" name="action" value="create_bill">

        <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

        <div class="billing-card">

            <h3>Customer Details</h3>

            <div class="customer-row">

                <div class="form-group">
                    <label>Select Customer</label>

                    <select name="customer_id" id="customerSelect" required>
                        <option value="">Choose Customer</option>

                        <?php foreach ($customers as $customer): ?>
                            <option value="<?= (int)$customer["id"] ?>">
                                <?= e($customer["name"]) ?>
                                <?= $customer["phone"] ? " - " . e($customer["phone"]) : "" ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <button type="button" class="secondary-btn" onclick="openCustomerModal()">
                    + Add Customer
                </button>

            </div>

        </div>

        <div class="billing-card">

            <h3>Products</h3>

            <div class="table-wrapper">

                <table class="products-table">

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Available</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th>Subtotal</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody id="productRows"></tbody>

                </table>

            </div>

            <button type="button" class="secondary-btn add-row" onclick="addProductRow()">
                + Add Product
            </button>

        </div>

        <div class="billing-card">

            <h3>Payment Details</h3>

            <div class="form-grid">

                <div class="form-group">
                    <label>Discount (₹)</label>
                    <input type="number" name="discount" id="discount" value="0" min="0" step="0.01">
                </div>

                <div class="form-group">
                    <label>Initial Payment (₹)</label>
                    <input type="number" name="initial_payment" id="initialPayment" value="0" min="0" step="0.01">
                </div>

                <div class="form-group">
                    <label>Payment Mode</label>

                    <select name="payment_mode">
                        <option value="cash">Cash</option>
                        <option value="upi">UPI</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="other">Other</option>
                    </select>
                </div>

            </div>

            <div class="bill-summary">

                <div class="summary-row">
                    <span>Original Total</span>
                    <strong id="originalTotal">₹0.00</strong>
                </div>

                <div class="summary-row">
                    <span>Discount</span>
                    <strong id="discountDisplay">₹0.00</strong>
                </div>

                <?php if ($gstEnabled): ?>
                <div class="summary-row"><span>GST (<?= e($gstRate) ?>%)</span><strong id="billTax">₹0.00</strong></div>
                <?php endif; ?>
                <div class="summary-row final">
                    <span>Final Amount</span>
                    <strong id="finalAmount">₹0.00</strong>
                </div>

                <div class="summary-row">
                    <span>Received</span>
                    <strong id="receivedDisplay">₹0.00</strong>
                </div>

                <div class="summary-row">
                    <span>Remaining Balance</span>
                    <strong id="balanceDisplay">₹0.00</strong>
                </div>

            </div>

            <button type="submit" class="gold-btn submit-bill">
                Create Bill
            </button>

        </div>

    </form>

</div>

<!-- Add Customer Modal -->

<div class="modal" id="customerModal">

    <div class="modal-content">

        <h3>Add New Customer</h3>

        <div class="form-group">
            <label>Customer Name</label>
            <input type="text" id="newCustomerName" required>
        </div>

        <div class="form-group" style="margin-top:15px;">
            <label>Phone Number</label>
            <input type="text" id="newCustomerPhone">
        </div>

        <div class="form-group" style="margin-top:15px;">
            <label>Address</label>
            <input type="text" id="newCustomerAddress">
        </div>

        <div class="modal-actions">

            <button type="button" class="secondary-btn" onclick="closeCustomerModal()">
                Cancel
            </button>

            <button type="button" class="gold-btn" onclick="saveCustomer()">
                Save Customer
            </button>

        </div>

        <p id="customerMessage" style="margin-top:12px;"></p>

    </div>

</div>

<script>
const products = <?= json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

const csrfToken = <?= json_encode($_SESSION["csrf_token"]) ?>;

function formatMoney(amount) {
    return "₹" + Number(amount).toFixed(2);
}

function addProductRow() {

    const tbody = document.getElementById("productRows");

    const row = document.createElement("tr");

    let options = '<option value="">Select Product</option>';

    products.forEach(product => {
        options += `
            <option value="${product.id}">
                ${escapeHTML(product.name)} (${escapeHTML(product.sku)})
            </option>
        `;
    });

    row.innerHTML = `
        <td>
            <select name="product_id[]" class="product-select" required>
                ${options}
            </select>
        </td>

        <td class="available-stock">-</td>

        <td class="product-price">₹0.00</td>

        <td>
            <input type="number" name="quantity[]" class="product-quantity" min="0.01" step="0.01" value="1" required>
        </td>

        <td class="product-subtotal">₹0.00</td>

        <td>
            <button type="button" class="remove-btn">Remove</button>
        </td>
    `;

    tbody.appendChild(row);

    row.querySelector(".product-select").addEventListener("change", calculateBill);
    row.querySelector(".product-quantity").addEventListener("input", calculateBill);

    row.querySelector(".remove-btn").addEventListener("click", () => {
        row.remove();
        calculateBill();
    });

    calculateBill();
}

function escapeHTML(value) {
    return String(value).replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    })[char]);
}

function calculateBill() {

    let total = 0;

    document.querySelectorAll("#productRows tr").forEach(row => {

        const productId = Number(row.querySelector(".product-select").value);

        const quantity = Number(row.querySelector(".product-quantity").value) || 0;

        const product = products.find(item => Number(item.id) === productId);

        if (!product) {
            row.querySelector(".available-stock").textContent = "-";
            row.querySelector(".product-price").textContent = "₹0.00";
            row.querySelector(".product-subtotal").textContent = "₹0.00";
            return;
        }

        const price = Number(product.selling_price);
        const subtotal = Math.round((price * quantity + Number.EPSILON) * 100) / 100;

        total += subtotal;

        row.querySelector(".available-stock").textContent = product.quantity;
        row.querySelector(".product-price").textContent = formatMoney(price);
        row.querySelector(".product-subtotal").textContent = formatMoney(subtotal);
    });

    const discount = Number(document.getElementById("discount").value) || 0;
    const received = Number(document.getElementById("initialPayment").value) || 0;

    const taxable = Math.max(0, Math.round((total - discount + Number.EPSILON) * 100) / 100);
    const rate = <?= json_encode($gstEnabled ? $gstRate : 0) ?>;
    const gst = Math.round((taxable * rate / 100 + Number.EPSILON) * 100) / 100;
    const finalAmount = Math.round((taxable + gst) * 100) / 100;
    const taxRow = document.getElementById("billTax");
    if (taxRow) taxRow.textContent = formatMoney(gst);
    const balance = Math.max(0, finalAmount - received);

    document.getElementById("originalTotal").textContent = formatMoney(total);
    document.getElementById("discountDisplay").textContent = formatMoney(discount);
    document.getElementById("finalAmount").textContent = formatMoney(finalAmount);
    document.getElementById("receivedDisplay").textContent = formatMoney(received);
    document.getElementById("balanceDisplay").textContent = formatMoney(balance);
}

document.getElementById("discount").addEventListener("input", calculateBill);
document.getElementById("initialPayment").addEventListener("input", calculateBill);

document.getElementById("billingForm").addEventListener("submit", function(event) {

    const rows = document.querySelectorAll("#productRows tr");

    if (rows.length === 0) {
        event.preventDefault();
        alert("Please add at least one product.");
        return;
    }

    if (Number(document.getElementById("discount").value) < 0) {
        event.preventDefault();
        alert("Discount cannot be negative.");
        return;
    }

    if (Number(document.getElementById("initialPayment").value) < 0) {
        event.preventDefault();
        alert("Payment cannot be negative.");
        return;
    }

    const finalAmount = Number(
        document.getElementById("finalAmount").textContent.replace(/[₹,]/g, "")
    );

    const received = Number(document.getElementById("initialPayment").value);

    if (received > finalAmount) {
        event.preventDefault();
        alert("Payment cannot exceed final amount.");
        return;
    }
});

function openCustomerModal() {
    document.getElementById("customerModal").classList.add("active");
}

function closeCustomerModal() {
    document.getElementById("customerModal").classList.remove("active");
}

async function saveCustomer() {

    const name = document.getElementById("newCustomerName").value.trim();
    const phone = document.getElementById("newCustomerPhone").value.trim();
    const address = document.getElementById("newCustomerAddress").value.trim();

    const message = document.getElementById("customerMessage");

    if (!name) {
        message.textContent = "Customer name is required.";
        return;
    }

    const formData = new FormData();

    formData.append("action", "add_customer");
    formData.append("csrf_token", csrfToken);
    formData.append("name", name);
    formData.append("phone", phone);
    formData.append("address", address);

    try {

        const response = await fetch("billing.php", {
            method: "POST",
            body: formData
        });

        const result = await response.json();

        if (!result.success) {
            throw new Error(result.message || "Unable to add customer.");
        }

        const select = document.getElementById("customerSelect");
        const option = document.createElement("option");

        option.value = result.id;
        option.textContent = result.name + (result.phone ? " - " + result.phone : "");

        select.appendChild(option);
        select.value = result.id;

        document.getElementById("newCustomerName").value = "";
        document.getElementById("newCustomerPhone").value = "";
        document.getElementById("newCustomerAddress").value = "";

        message.textContent = "Customer added successfully.";

        setTimeout(closeCustomerModal, 700);

    } catch (error) {
        message.textContent = error.message;
    }
}

addProductRow();
</script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
</div>
