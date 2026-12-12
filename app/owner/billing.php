<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireLogin();
requireRole("owner");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$error = "";

/* LOAD SETTINGS */
$settingsStmt = $conn->query("SELECT setting_key, setting_value FROM settings");
$settings = [];

foreach ($settingsStmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {
    $settings[$setting["setting_key"]] = $setting["setting_value"];
}

$gstEnabled = ($settings["gst_enabled"] ?? "0") === "1";
$gstRate = (float)($settings["gst_rate"] ?? 0);
$gstin = trim($settings["gstin"] ?? "");

if ($gstEnabled && ($gstRate <= 0 || $gstRate > 100)) {
    $gstEnabled = false;
}

/* QUICK ADD CUSTOMER */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "add_customer") {

    header("Content-Type: application/json");

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        echo json_encode(["success" => false, "message" => "Invalid request. Refresh the page."]);
        exit;
    }

    $name = trim($_POST["name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($name === "" || strlen($name) > 150 || strlen($phone) > 30) {
        echo json_encode(["success" => false, "message" => "Please enter valid customer details."]);
        exit;
    }

    try {
        $stmt = $conn->prepare("
            INSERT INTO customers (name, phone, address)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$name, $phone, $address]);

        $customerId = (int)$conn->lastInsertId();

        logAudit(
            "CREATE",
            "Customers",
            "Added new customer: " . $name . " (Customer ID: " . $customerId . ")"
        );

        echo json_encode([
            "success" => true,
            "id" => $customerId,
            "name" => $name,
            "phone" => $phone,
            "message" => "Customer added successfully."
        ]);
        exit;

    } catch (Throwable $exception) {
        error_log("Quick Customer Error: " . $exception->getMessage());
        echo json_encode(["success" => false, "message" => "Unable to add customer. Please try again."]);
        exit;
    }
}

/* CUSTOMER LIST */
$customersStmt = $conn->query("
    SELECT id, name, phone
    FROM customers
    ORDER BY name ASC
");
$customers = $customersStmt->fetchAll(PDO::FETCH_ASSOC);

/* ACTIVE PRODUCTS */
$productsStmt = $conn->query("
    SELECT id, sku, name, selling_price, quantity
    FROM products
    WHERE quantity > 0
      AND is_active = 1
    ORDER BY name ASC
");
$products = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

/* CREATE BILL */
if ($_SERVER["REQUEST_METHOD"] === "POST" && empty($_POST["action"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $customerId = (int)($_POST["customer_id"] ?? 0);
        $productIds = $_POST["product_id"] ?? [];
        $quantities = $_POST["quantity"] ?? [];
        $discount = (float)($_POST["discount"] ?? 0);
        $received = (float)($_POST["received"] ?? 0);
        $paymentMode = $_POST["payment_mode"] ?? "cash";

        $allowedModes = ["cash", "upi", "bank", "other"];

        try {

            if ($customerId <= 0) {
                throw new Exception("Please select a customer.");
            }

            if (!in_array($paymentMode, $allowedModes, true)) {
                throw new Exception("Invalid payment mode.");
            }

            if (
                !is_array($productIds) ||
                !is_array($quantities) ||
                count($productIds) === 0 ||
                count($productIds) !== count($quantities)
            ) {
                throw new Exception("Please add at least one product.");
            }

            if (!is_finite($discount) || !is_finite($received) || $discount < 0 || $received < 0) {
                throw new Exception("Discount and payment amounts must be valid and non-negative.");
            }

            if ($gstEnabled && ($gstRate <= 0 || $gstRate > 100)) {
                throw new Exception("Please check the GST rate in Settings.");
            }

            if ($gstin !== "" && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', strtoupper($gstin))) {
                throw new Exception("Invalid GSTIN in Settings. Please correct it before creating a bill.");
            }

            $conn->beginTransaction();

            $customerCheck = $conn->prepare("
                SELECT id, name
                FROM customers
                WHERE id = ?
            ");
            $customerCheck->execute([$customerId]);
            $customerData = $customerCheck->fetch(PDO::FETCH_ASSOC);

            if (!$customerData) {
                throw new Exception("Selected customer does not exist.");
            }

            $customerName = $customerData["name"];

            $items = [];
            $requiredStock = [];
            $originalTotal = 0;

            foreach ($productIds as $index => $productId) {

                $productId = (int)$productId;
                $quantity = (float)($quantities[$index] ?? 0);

                if ($productId <= 0 || !is_finite($quantity) || $quantity <= 0) {
                    throw new Exception("Please select valid products and quantities.");
                }

                $productStmt = $conn->prepare("
                    SELECT id, sku, name, purchase_price, selling_price, quantity
                    FROM products
                    WHERE id = ?
                      AND is_active = 1
                    FOR UPDATE
                ");
                $productStmt->execute([$productId]);
                $product = $productStmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    throw new Exception("A selected product was not found or is inactive.");
                }

                $requiredStock[$productId] = ($requiredStock[$productId] ?? 0) + $quantity;

                $subtotal = round($quantity * (float)$product["selling_price"], 2);
                $originalTotal += $subtotal;

                $items[] = [
                    "product_id" => $productId,
                    "product_name" => $product["name"],
                    "purchase_price" => (float)$product["purchase_price"],
                    "selling_price" => (float)$product["selling_price"],
                    "quantity" => $quantity,
                    "subtotal" => $subtotal
                ];
            }

            $originalTotal = round($originalTotal, 2);
            $discount = round($discount, 2);
            $received = round($received, 2);

            if ($discount > $originalTotal) {
                throw new Exception("Discount cannot exceed the bill amount.");
            }

            /* GST IS CALCULATED AFTER DISCOUNT */
            $taxableAmount = round($originalTotal - $discount, 2);

            $gstAmount = 0;

            if ($gstEnabled) {
                $gstAmount = round(($taxableAmount * $gstRate) / 100, 2);
            }

            $settlementAmount = round($taxableAmount + $gstAmount, 2);

            if ($received > $settlementAmount) {
                throw new Exception("Received amount cannot exceed the final bill amount including GST.");
            }

            /* CHECK STOCK */
            foreach ($requiredStock as $productId => $requiredQuantity) {

                $stockStmt = $conn->prepare("
                    SELECT quantity
                    FROM products
                    WHERE id = ?
                    FOR UPDATE
                ");
                $stockStmt->execute([$productId]);

                $availableStock = (float)$stockStmt->fetchColumn();

                if ($requiredQuantity > $availableStock) {
                    throw new Exception("Insufficient stock for one or more products.");
                }
            }

            $balance = round($settlementAmount - $received, 2);

            if ($balance <= 0) {
                $status = "settled";
            } elseif ($received > 0) {
                $status = "partial";
            } else {
                $status = "unpaid";
            }

            $billNumber = "FT-" . date("Ymd-His") . "-" . random_int(100, 999);

            /* SAVE BILL WITH GST SNAPSHOT */
            $billStmt = $conn->prepare("
                INSERT INTO bills
                (
                    bill_number,
                    customer_id,
                    original_total,
                    discount,
                    settlement_amount,
                    total_received,
                    balance,
                    status,
                    created_by,
                    bill_date,
                    gst_enabled,
                    gst_rate,
                    taxable_amount,
                    gst_amount,
                    gstin_snapshot
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)
            ");

            $billStmt->execute([
                $billNumber,
                $customerId,
                $originalTotal,
                $discount,
                $settlementAmount,
                $received,
                $balance,
                $status,
                $_SESSION["user_id"],
                $gstEnabled ? 1 : 0,
                $gstEnabled ? $gstRate : 0,
                $taxableAmount,
                $gstAmount,
                $gstEnabled && $gstin !== "" ? strtoupper($gstin) : null
            ]);

            $billId = (int)$conn->lastInsertId();

            /* SAVE BILL ITEMS */
            $itemStmt = $conn->prepare("
                INSERT INTO bill_items
                (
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

            $updateStockStmt = $conn->prepare("
                UPDATE products
                SET quantity = quantity - ?
                WHERE id = ?
            ");

            $movementStmt = $conn->prepare("
                INSERT INTO stock_movements
                (
                    product_id,
                    movement_type,
                    quantity,
                    reference_id,
                    reason
                )
                VALUES (?, 'sale', ?, ?, ?)
            ");

            foreach ($items as $item) {

                $itemStmt->execute([
                    $billId,
                    $item["product_id"],
                    $item["product_name"],
                    $item["purchase_price"],
                    $item["selling_price"],
                    $item["quantity"],
                    $item["subtotal"]
                ]);

                $updateStockStmt->execute([
                    $item["quantity"],
                    $item["product_id"]
                ]);

                $movementStmt->execute([
                    $item["product_id"],
                    $item["quantity"],
                    $billId,
                    "Sale through bill " . $billNumber
                ]);
            }

            /* SAVE INITIAL PAYMENT */
            if ($received > 0) {

                $paymentStmt = $conn->prepare("
                    INSERT INTO payments
                    (
                        bill_id,
                        amount,
                        payment_mode,
                        payment_date
                    )
                    VALUES (?, ?, ?, NOW())
                ");

                $paymentStmt->execute([
                    $billId,
                    $received,
                    $paymentMode
                ]);
            }

            $conn->commit();

            logAudit(
                "CREATE",
                "Billing",
                "Created bill " . $billNumber .
                " for customer: " . $customerName .
                " (Bill ID: " . $billId . ")" .
                " | Original: Rs. " . number_format($originalTotal, 2) .
                " | Discount: Rs. " . number_format($discount, 2) .
                " | Taxable: Rs. " . number_format($taxableAmount, 2) .
                " | GST: Rs. " . number_format($gstAmount, 2) .
                " | GST Rate: " . ($gstEnabled ? $gstRate . "%" : "OFF") .
                " | Final: Rs. " . number_format($settlementAmount, 2) .
                " | Received: Rs. " . number_format($received, 2) .
                " | Balance: Rs. " . number_format($balance, 2)
            );

            header("Location: bill_details.php?id=" . $billId);
            exit;

        } catch (PDOException $exception) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Billing Database Error: " . $exception->getMessage());
            $error = "Database error. Please check your database structure.";

        } catch (Throwable $exception) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $exception->getMessage();
        }
    }
}

$pageTitle = "Create New Bill";
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Bill | FurniTrack</title>

<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:Arial,sans-serif;background:#0b0d11;color:#f5f5f5}
.page-content{width:100%;padding:30px}
.container{max-width:1200px;margin:auto}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:28px;gap:15px;flex-wrap:wrap}
.topbar h1{font-size:26px}
.topbar p{color:#9298a3;font-size:13px;margin-top:7px}
.back-btn{text-decoration:none;background:#1b2029;border:1px solid #343b47;color:#fff;padding:11px 18px;border-radius:8px;font-size:13px}
.card{background:#141820;border:1px solid #292f39;border-radius:13px;padding:24px;margin-bottom:22px}
.card-title{font-size:17px;margin-bottom:22px;color:#d6ad69}
.form-group{margin-bottom:18px}
label{display:block;color:#aeb5c0;font-size:13px;margin-bottom:9px}
input,select,textarea{width:100%;padding:13px;background:#0d1118;border:1px solid #343b47;border-radius:7px;color:#fff;font-size:14px;outline:none}
input:focus,select:focus,textarea:focus{border-color:#d6ad69}
select option{background:#141820;color:#fff}
.customer-select-row{display:flex;gap:12px;align-items:end}
.customer-select-row .form-group{flex:1;margin-bottom:0}
.quick-add-btn{background:#263a35;border:1px solid #426d5b;color:#75d6a7;padding:13px 17px;border-radius:7px;cursor:pointer;white-space:nowrap;font-weight:bold}
.product-row{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:12px;align-items:end;margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid #292f39}
.remove-btn{background:#392024;color:#ff8585;border:1px solid #63343b;padding:12px 14px;border-radius:7px;cursor:pointer}
.add-btn{background:#202c35;border:1px solid #38515d;color:#75d4e8;padding:11px 17px;border-radius:7px;cursor:pointer;font-size:13px}
.summary{max-width:440px;margin-left:auto}
.summary-row{display:flex;justify-content:space-between;gap:15px;padding:12px 0;border-bottom:1px solid #292f39;color:#aeb5c0;font-size:14px}
.summary-row strong{color:#fff;text-align:right}
.summary-row.final{font-size:18px;color:#d6ad69;font-weight:bold}
.summary-row.final strong{color:#d6ad69}
.gst-note{color:#75d6a7;font-size:12px;margin:10px 0}
.submit-btn{width:100%;padding:15px;background:#c69b55;color:#111;border:none;border-radius:8px;font-size:15px;font-weight:bold;cursor:pointer;margin-top:20px}
.submit-btn:hover{background:#dfb66e}
.error{background:#391e23;color:#ff9999;border:1px solid #69353d;padding:14px;border-radius:8px;margin-bottom:20px;font-size:13px}
.modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.78);z-index:1000;justify-content:center;align-items:center;padding:15px}
.modal-content{width:100%;max-width:470px;background:#171c24;border:1px solid #3a414c;border-radius:13px;padding:25px}
.modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:22px}
.modal-header h2{color:#d6ad69;font-size:20px}
.close-modal{background:none;border:none;color:#aaa;font-size:25px;cursor:pointer;width:auto;padding:0 5px}
.modal-actions{display:flex;gap:10px;margin-top:20px}
.modal-actions button{flex:1;padding:13px;border-radius:7px;cursor:pointer;font-weight:bold}
.cancel-btn{background:#292f39;color:#fff;border:1px solid #424956}
.save-customer-btn{background:#c69b55;color:#111;border:none}
.modal-message{font-size:13px;margin-top:12px}
button:disabled{opacity:.6;cursor:not-allowed}
@media(max-width:850px){.product-row{grid-template-columns:1fr 1fr}.product-row .product-select{grid-column:span 2}.remove-btn{width:100%}}
@media(max-width:768px){.page-content{padding:20px 15px}}
@media(max-width:550px){.topbar{align-items:flex-start;flex-direction:column}.product-row{grid-template-columns:1fr}.product-row .product-select{grid-column:auto}.card{padding:17px}.customer-select-row{flex-direction:column;align-items:stretch}.quick-add-btn{width:100%}}
</style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="page-content">
<div class="container">

<div class="topbar">
    <div>
        <h1>Create New Bill</h1>
        <p>Create customer invoice and manage payments</p>
    </div>
    <a href="dashboard.php" class="back-btn">← Dashboard</a>
</div>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST" id="billingForm">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

<div class="card">
    <h2 class="card-title">Customer Details</h2>
    <div class="customer-select-row">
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
        <button type="button" class="quick-add-btn" onclick="openCustomerModal()">+ Add New Customer</button>
    </div>
</div>

<div class="card">
    <h2 class="card-title">Products</h2>
    <div id="productContainer"></div>
    <button type="button" class="add-btn" onclick="addProductRow()">+ Add Product</button>
</div>

<div class="card">
    <h2 class="card-title">Bill Summary & Payment</h2>

    <div class="summary">

        <div class="summary-row">
            <span>Original Total</span>
            <strong id="originalTotal">₹0.00</strong>
        </div>

        <div class="form-group" style="margin-top:18px">
            <label>Discount (₹)</label>
            <input type="number" name="discount" id="discount" value="0" min="0" step="0.01" oninput="calculateTotal()">
        </div>

        <div class="summary-row">
            <span>Taxable Amount</span>
            <strong id="taxableAmount">₹0.00</strong>
        </div>

        <?php if ($gstEnabled): ?>
        <div class="summary-row">
            <span>GST (<?= e(number_format($gstRate, 2)) ?>%)</span>
            <strong id="gstAmount">₹0.00</strong>
        </div>
        <div class="gst-note">
            GST is enabled. GST will be added after discount.
            <?php if ($gstin !== ""): ?>
                <br>GSTIN: <?= e($gstin) ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="summary-row final">
            <span>Final Total</span>
            <strong id="finalTotal">₹0.00</strong>
        </div>

        <div class="form-group" style="margin-top:20px">
            <label>Amount Received (₹)</label>
            <input type="number" name="received" id="received" value="0" min="0" step="0.01" oninput="calculateTotal()">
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

        <div class="summary-row">
            <span>Pending Balance</span>
            <strong id="pendingBalance">₹0.00</strong>
        </div>

        <button type="submit" class="submit-btn">Create Bill</button>
    </div>
</div>
</form>

</div>
</div>

<!-- CUSTOMER MODAL -->
<div class="modal" id="customerModal">
<div class="modal-content">

    <div class="modal-header">
        <h2>Add New Customer</h2>
        <button type="button" class="close-modal" onclick="closeCustomerModal()">×</button>
    </div>

    <form id="customerForm">
        <input type="hidden" name="action" value="add_customer">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

        <div class="form-group">
            <label>Customer Name *</label>
            <input type="text" name="name" id="newCustomerName" maxlength="150" required>
        </div>

        <div class="form-group">
            <label>Mobile Number</label>
            <input type="text" name="phone" maxlength="30">
        </div>

        <div class="form-group">
            <label>Address</label>
            <textarea name="address" rows="3"></textarea>
        </div>

        <div class="modal-message" id="customerMessage"></div>

        <div class="modal-actions">
            <button type="button" class="cancel-btn" onclick="closeCustomerModal()">Cancel</button>
            <button type="submit" class="save-customer-btn" id="saveCustomerBtn">Save Customer</button>
        </div>
    </form>

</div>
</div>

<script>
const products = <?= json_encode(
    $products,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const GST_ENABLED = <?= $gstEnabled ? "true" : "false" ?>;
const GST_RATE = <?= json_encode($gstEnabled ? $gstRate : 0) ?>;

function formatMoney(amount) {
    return "₹" + Number(amount).toFixed(2);
}

/* CUSTOMER MODAL */
function openCustomerModal() {
    document.getElementById("customerModal").style.display = "flex";
    document.getElementById("customerMessage").textContent = "";
    document.getElementById("newCustomerName").focus();
}

function closeCustomerModal() {
    document.getElementById("customerModal").style.display = "none";
}

/* QUICK ADD CUSTOMER */
document.getElementById("customerForm").addEventListener("submit", async function(event) {
    event.preventDefault();

    const form = this;
    const button = document.getElementById("saveCustomerBtn");
    const message = document.getElementById("customerMessage");

    button.disabled = true;
    button.textContent = "Saving...";
    message.textContent = "";

    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            body: new FormData(form)
        });

        const result = await response.json();

        if (!result.success) {
            message.style.color = "#ff8585";
            message.textContent = result.message;
            return;
        }

        const customerSelect = document.getElementById("customerSelect");
        const option = document.createElement("option");

        option.value = result.id;
        option.textContent = result.name + (result.phone ? " - " + result.phone : "");
        option.selected = true;

        customerSelect.appendChild(option);
        form.reset();
        closeCustomerModal();

        alert("Customer added and selected successfully.");

    } catch (error) {
        message.style.color = "#ff8585";
        message.textContent = "Something went wrong. Please try again.";
    } finally {
        button.disabled = false;
        button.textContent = "Save Customer";
    }
});

/* PRODUCT ROWS */
function addProductRow() {

    const container = document.getElementById("productContainer");
    const row = document.createElement("div");

    row.className = "product-row";

    let options = '<option value="">Select Product</option>';

    products.forEach(function(product) {
        options += `
            <option value="${product.id}"
                data-price="${product.selling_price}"
                data-stock="${product.quantity}">
                ${product.name} (${product.sku}) - Stock: ${product.quantity}
            </option>
        `;
    });

    row.innerHTML = `
        <div class="form-group product-select">
            <label>Product</label>
            <select name="product_id[]" class="product-choice" required>
                ${options}
            </select>
        </div>

        <div class="form-group">
            <label>Available Stock</label>
            <input type="text" class="stock-display" value="0" readonly>
        </div>

        <div class="form-group">
            <label>Quantity</label>
            <input type="number" name="quantity[]" class="quantity-input" min="1" step="1" value="1" required>
        </div>

        <div class="form-group">
            <label>Selling Price</label>
            <input type="text" class="price-display" value="0.00" readonly>
        </div>

        <button type="button" class="remove-btn" onclick="removeProductRow(this)">Remove</button>
    `;

    container.appendChild(row);

    const select = row.querySelector(".product-choice");
    const quantity = row.querySelector(".quantity-input");

    select.addEventListener("change", function() {
        const option = this.options[this.selectedIndex];
        const price = Number(option.dataset.price || 0);
        const stock = Number(option.dataset.stock || 0);

        row.querySelector(".price-display").value = price.toFixed(2);
        row.querySelector(".stock-display").value = stock;
        quantity.max = stock;

        calculateTotal();
    });

    quantity.addEventListener("input", calculateTotal);
    calculateTotal();
}

function removeProductRow(button) {
    button.closest(".product-row").remove();
    calculateTotal();
}

/* BILL CALCULATION */
function calculateTotal() {

    let total = 0;

    document.querySelectorAll(".product-row").forEach(function(row) {
        const select = row.querySelector(".product-choice");
        const quantity = Number(row.querySelector(".quantity-input").value || 0);
        const option = select.options[select.selectedIndex];
        const price = Number(option.dataset.price || 0);

        total += price * quantity;
    });

    total = Math.round((total + Number.EPSILON) * 100) / 100;

    const discount = Math.max(0, Number(document.getElementById("discount").value || 0));
    const received = Math.max(0, Number(document.getElementById("received").value || 0));

    const taxable = Math.max(0, total - discount);
    const gst = GST_ENABLED ? Math.round((taxable * GST_RATE / 100 + Number.EPSILON) * 100) / 100 : 0;
    const finalTotal = taxable + gst;
    const balance = Math.max(0, finalTotal - received);

    document.getElementById("originalTotal").textContent = formatMoney(total);
    document.getElementById("taxableAmount").textContent = formatMoney(taxable);
    document.getElementById("finalTotal").textContent = formatMoney(finalTotal);
    document.getElementById("pendingBalance").textContent = formatMoney(balance);

    const gstElement = document.getElementById("gstAmount");
    if (gstElement) {
        gstElement.textContent = formatMoney(gst);
    }
}

/* FINAL BILL VALIDATION */
document.getElementById("billingForm").addEventListener("submit", function(event) {

    let valid = true;
    const customer = document.getElementById("customerSelect").value;
    const rows = document.querySelectorAll(".product-row");

    if (!customer || rows.length === 0) {
        valid = false;
    }

    let total = 0;

    rows.forEach(function(row) {
        const select = row.querySelector(".product-choice");
        const quantity = Number(row.querySelector(".quantity-input").value || 0);
        const option = select.options[select.selectedIndex];
        const stock = Number(option.dataset.stock || 0);
        const price = Number(option.dataset.price || 0);

        if (!select.value || quantity <= 0 || quantity > stock || !Number.isInteger(quantity)) {
            valid = false;
        }

        total += price * quantity;
    });

    const discount = Number(document.getElementById("discount").value || 0);
    const received = Number(document.getElementById("received").value || 0);

    const taxable = Math.max(0, total - discount);
    const gst = GST_ENABLED ? taxable * GST_RATE / 100 : 0;
    const finalTotal = Math.round((taxable + gst + Number.EPSILON) * 100) / 100;

    if (
        !Number.isFinite(discount) ||
        !Number.isFinite(received) ||
        discount < 0 ||
        received < 0 ||
        discount > total ||
        received > finalTotal
    ) {
        valid = false;
    }

    if (!valid) {
        event.preventDefault();
        alert("Please check customer, products, stock, discount and payment amounts.");
    }
});

addProductRow();
calculateTotal();
</script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>
</body>
</html>
