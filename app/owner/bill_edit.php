<?php
require_once "../config/database.php";
require_once __DIR__ . "/../includes/bill_tax.php";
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

function money($value) {
    return number_format((float)$value, 2, ".", "");
}

$bill_id = (int)($_GET["id"] ?? $_POST["bill_id"] ?? 0);

if ($bill_id <= 0) {
    exit("Invalid bill ID.");
}

$error = "";
$success = "";

try {
    $bill_stmt = $conn->prepare("
        SELECT b.*, c.name AS customer_name
        FROM bills b
        LEFT JOIN customers c ON c.id = b.customer_id
        WHERE b.id = ?
        LIMIT 1
    ");
    $bill_stmt->execute([$bill_id]);
    $bill = $bill_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bill) {
        exit("Bill not found.");
    }

    $items_stmt = $conn->prepare("
        SELECT *
        FROM bill_items
        WHERE bill_id = ?
        ORDER BY id ASC
    ");
    $items_stmt->execute([$bill_id]);
    $bill_items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$bill_items) {
        exit("This bill has no items.");
    }

    $customers = $conn->query("
        SELECT id, name, phone
        FROM customers
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $products = $conn->query("
        SELECT id, sku, name, purchase_price, selling_price,
               quantity, is_active
        FROM products
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        if (!hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"] ?? ""
        )) {
            throw new Exception("Invalid request. Refresh the page.");
        }

        $customer_id = (int)($_POST["customer_id"] ?? 0);
        $bill_date_input = trim($_POST["bill_date"] ?? "");
        $discount = (float)($_POST["discount"] ?? -1);

        $product_ids = $_POST["product_id"] ?? [];
        $quantities = $_POST["quantity"] ?? [];
        $selling_prices = $_POST["selling_price"] ?? [];

        if ($customer_id <= 0) {
            throw new Exception("Please select a customer.");
        }

        if (
            !is_array($product_ids) ||
            !is_array($quantities) ||
            !is_array($selling_prices) ||
            count($product_ids) < 1 ||
            count($product_ids) !== count($quantities) ||
            count($product_ids) !== count($selling_prices)
        ) {
            throw new Exception("Please add at least one valid product.");
        }

        if ($discount < 0 || !is_finite($discount)) {
            throw new Exception("Invalid discount amount.");
        }

        $date_object = DateTime::createFromFormat(
            "Y-m-d\TH:i",
            $bill_date_input
        );

        if (
            !$date_object ||
            $date_object->format("Y-m-d\TH:i") !== $bill_date_input
        ) {
            throw new Exception("Please enter a valid bill date.");
        }

        $bill_date = $date_object->format("Y-m-d H:i:s");

        $customer_check = $conn->prepare("
            SELECT id, name
            FROM customers
            WHERE id = ?
        ");
        $customer_check->execute([$customer_id]);
        $customer = $customer_check->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            throw new Exception("Selected customer does not exist.");
        }

        $old_product_ids = [];
        $old_purchase_prices = [];

        foreach ($bill_items as $old_item) {
            $old_product_ids[] = (int)$old_item["product_id"];

            $pid = (int)$old_item["product_id"];

            if (!isset($old_purchase_prices[$pid])) {
                $old_purchase_prices[$pid] =
                    (float)$old_item["purchase_price"];
            }
        }

        $product_lookup = [];

        foreach ($products as $product) {
            $product_lookup[(int)$product["id"]] = $product;
        }

        $new_items = [];
        $required_stock = [];
        $original_total = 0;

        foreach ($product_ids as $index => $raw_product_id) {

            $product_id = filter_var(
                $raw_product_id,
                FILTER_VALIDATE_INT
            );

            $quantity = filter_var(
                $quantities[$index] ?? null,
                FILTER_VALIDATE_INT
            );

            $selling_price = filter_var(
                $selling_prices[$index] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            if (
                !$product_id ||
                !$quantity ||
                $quantity <= 0 ||
                $selling_price === false ||
                !is_finite((float)$selling_price) ||
                $selling_price <= 0
            ) {
                throw new Exception(
                    "Check product, whole-number quantity and selling price."
                );
            }

            if (!isset($product_lookup[$product_id])) {
                throw new Exception("A selected product does not exist.");
            }

            $product = $product_lookup[$product_id];

            if (
                (int)$product["is_active"] !== 1 &&
                !in_array($product_id, $old_product_ids, true)
            ) {
                throw new Exception(
                    "Inactive products cannot be added to this bill."
                );
            }

            $purchase_price = $old_purchase_prices[$product_id]
                ?? (float)$product["purchase_price"];

            $selling_price = round((float)$selling_price, 2);
            $subtotal = round($quantity * $selling_price, 2);

            $required_stock[$product_id] =
                ($required_stock[$product_id] ?? 0) + $quantity;

            $original_total += $subtotal;

            $new_items[] = [
                "product_id" => $product_id,
                "product_name" => $product["name"],
                "purchase_price" => $purchase_price,
                "selling_price" => $selling_price,
                "quantity" => $quantity,
                "subtotal" => $subtotal
            ];
        }

        $original_total = round($original_total, 2);
        $discount = round($discount, 2);

        if ($discount > $original_total) {
            throw new Exception("Discount cannot exceed bill amount.");
        }

        $conn->beginTransaction();

        try {

            // Lock bill before editing.
            $lock_bill = $conn->prepare("
                SELECT *
                FROM bills
                WHERE id = ?
                FOR UPDATE
            ");
            $lock_bill->execute([$bill_id]);
            $locked_bill = $lock_bill->fetch(PDO::FETCH_ASSOC);

            if (!$locked_bill) {
                throw new Exception("Bill not found.");
            }

            [$taxable, $gst, $settlement_amount] = billTaxTotals(
                $original_total, $discount, (int)$locked_bill['gst_enabled'] === 1, (float)$locked_bill['gst_rate']
            );

            // Preserve all existing payment records.
            $payment_check = $conn->prepare("
                SELECT COALESCE(SUM(amount), 0)
                FROM payments
                WHERE bill_id = ?
            ");
            $payment_check->execute([$bill_id]);

            $payment_sum = round(
                (float)$payment_check->fetchColumn(),
                2
            );

            $received = round(
                (float)$locked_bill["total_received"],
                2
            );

            if (abs($payment_sum - $received) > 0.01) {
                throw new Exception(
                    "Payment records and bill received amount do not match. "
                    . "Please reconcile payments before editing this bill."
                );
            }

            if ($settlement_amount < $received) {
                throw new Exception(
                    "Final bill amount cannot be less than the amount already received."
                );
            }

            // Lock all affected products in ascending order.
            $affected_ids = array_unique(array_merge(
                $old_product_ids,
                array_keys($required_stock)
            ));

            sort($affected_ids, SORT_NUMERIC);

            $locked_products = [];

            $lock_product = $conn->prepare("
                SELECT id, quantity
                FROM products
                WHERE id = ?
                FOR UPDATE
            ");

            foreach ($affected_ids as $pid) {
                $lock_product->execute([$pid]);
                $product_row = $lock_product->fetch(PDO::FETCH_ASSOC);

                if (!$product_row) {
                    throw new Exception(
                        "A product linked to this bill no longer exists."
                    );
                }

                $locked_products[$pid] = (int)$product_row["quantity"];
            }

            // Calculate old quantities for each product.
            $old_quantities = [];

            foreach ($bill_items as $old_item) {
                $pid = (int)$old_item["product_id"];

                $old_quantities[$pid] =
                    ($old_quantities[$pid] ?? 0)
                    + (int)$old_item["quantity"];
            }

            // Restore old bill stock first.
            $stock_update = $conn->prepare("
                UPDATE products
                SET quantity = quantity + ?
                WHERE id = ?
            ");

            $movement_insert = $conn->prepare("
                INSERT INTO stock_movements
                (
                    product_id,
                    movement_type,
                    quantity,
                    reference_id,
                    reason
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($old_quantities as $pid => $old_quantity) {

                $stock_update->execute([
                    $old_quantity,
                    $pid
                ]);

                $movement_insert->execute([
                    $pid,
                    "return",
                    $old_quantity,
                    $bill_id,
                    "Stock restored during bill edit " .
                    $locked_bill["bill_number"]
                ]);
            }

            // Check stock after restoring the old bill.
            foreach ($required_stock as $pid => $needed) {

                $available_after_restore =
                    $locked_products[$pid] +
                    ($old_quantities[$pid] ?? 0);

                if ($needed > $available_after_restore) {
                    throw new Exception(
                        "Insufficient stock for product: " .
                        $product_lookup[$pid]["name"]
                    );
                }
            }

            // Deduct new bill quantities.
            $stock_deduct = $conn->prepare("
                UPDATE products
                SET quantity = quantity - ?
                WHERE id = ?
            ");

            $item_delete = $conn->prepare("
                DELETE FROM bill_items
                WHERE bill_id = ?
            ");

            $item_delete->execute([$bill_id]);

            $item_insert = $conn->prepare("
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

            foreach ($new_items as $item) {

                $item_insert->execute([
                    $bill_id,
                    $item["product_id"],
                    $item["product_name"],
                    $item["purchase_price"],
                    $item["selling_price"],
                    $item["quantity"],
                    $item["subtotal"]
                ]);

                $stock_deduct->execute([
                    $item["quantity"],
                    $item["product_id"]
                ]);

                $movement_insert->execute([
                    $item["product_id"],
                    "sale",
                    $item["quantity"],
                    $bill_id,
                    "Updated sale through bill " .
                    $locked_bill["bill_number"]
                ]);
            }

            $balance = round(
                $settlement_amount - $received,
                2
            );

            if ($balance <= 0.001) {
                $status = "settled";
            } elseif ($received > 0) {
                $status = "partial";
            } else {
                $status = "unpaid";
            }

            $update_bill = $conn->prepare("
                UPDATE bills
                SET
                    customer_id = ?,
                    original_total = ?,
                    discount = ?,
                    taxable_amount = ?, gst_amount = ?,
                    settlement_amount = ?,
                    total_received = ?,
                    balance = ?,
                    status = ?,
                    bill_date = ?
                WHERE id = ?
            ");

            $update_bill->execute([
                $customer_id,
                $original_total,
                $discount,
                $taxable, $gst, $settlement_amount,
                $received,
                $balance,
                $status,
                $bill_date,
                $bill_id
            ]);

            $conn->commit();

            logAudit(
                "UPDATE",
                "Billing",
                "Edited bill " . $locked_bill["bill_number"] .
                " (Bill ID: " . $bill_id . ")" .
                " | Original: Rs. " . money($original_total) .
                " | Discount: Rs. " . money($discount) .
                " | Final: Rs. " . money($settlement_amount) .
                " | Received: Rs. " . money($received) .
                " | Bill date: " . $bill_date
            );

            header("Location: bill_details.php?id=" . $bill_id);
            exit;

        } catch (Throwable $exception) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            throw $exception;
        }
    }

} catch (Throwable $exception) {

    $error = $exception->getMessage();

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Reload current bill data after an unsuccessful POST.
    $bill_stmt = $conn->prepare("
        SELECT b.*, c.name AS customer_name
        FROM bills b
        LEFT JOIN customers c ON c.id = b.customer_id
        WHERE b.id = ?
    ");
    $bill_stmt->execute([$bill_id]);
    $bill = $bill_stmt->fetch(PDO::FETCH_ASSOC);

    $items_stmt = $conn->prepare("
        SELECT *
        FROM bill_items
        WHERE bill_id = ?
        ORDER BY id ASC
    ");
    $items_stmt->execute([$bill_id]);
    $bill_items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

    $customers = $conn->query("
        SELECT id, name, phone
        FROM customers
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $products = $conn->query("
        SELECT id, sku, name, purchase_price, selling_price,
               quantity, is_active
        FROM products
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = "Edit Bill";
$bill_datetime = date(
    "Y-m-d\TH:i",
    strtotime($bill["bill_date"])
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Bill | ELEV-IQ FurniTrack</title>

<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:Arial,sans-serif;background:#0b0f10;color:#f1f3f2}
.page-content{width:100%;padding:30px}
.container{max-width:1150px;margin:auto}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:25px}
.topbar h1{font-size:25px}
.topbar p{color:#899391;font-size:13px;margin-top:7px}
.back-btn{background:#202725;border:1px solid #39423e;color:#fff;padding:11px 17px;border-radius:7px;text-decoration:none;font-size:13px}
.card{background:#131a1a;border:1px solid #283230;border-radius:12px;padding:23px;margin-bottom:20px}
.card-title{color:#d4b47c;font-size:17px;margin-bottom:20px}
.form-group{margin-bottom:17px}
label{display:block;color:#aeb8b4;font-size:13px;margin-bottom:8px}
input,select{width:100%;padding:12px;background:#0b1110;border:1px solid #35413c;border-radius:7px;color:#fff;font-size:14px;outline:none}
input:focus,select:focus{border-color:#c9a46a}
.product-row{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:12px;align-items:end;padding-bottom:15px;margin-bottom:15px;border-bottom:1px solid #283230}
.remove-btn{background:#392024;color:#ef8888;border:1px solid #63343b;padding:12px;border-radius:7px;cursor:pointer}
.add-btn{background:#202c2a;color:#55c99a;border:1px solid #426d5b;padding:11px 16px;border-radius:7px;cursor:pointer}
.summary{max-width:420px;margin-left:auto}
.summary-row{display:flex;justify-content:space-between;padding:12px 0;border-bottom:1px solid #283230;color:#aeb8b4;font-size:14px}
.summary-row strong{color:#fff}
.summary-row.final{font-size:18px;color:#d4b47c;font-weight:bold}
.summary-row.final strong{color:#d4b47c}
.submit-btn{width:100%;padding:15px;background:#c9a46a;color:#111;border:0;border-radius:8px;font-size:15px;font-weight:bold;cursor:pointer;margin-top:20px}
.error{background:#391e23;color:#ff9999;border:1px solid #69353d;padding:14px;border-radius:8px;margin-bottom:20px;font-size:13px}
.info{background:#17231e;color:#9ed9b8;border:1px solid #315642;padding:13px;border-radius:8px;margin-bottom:18px;font-size:13px}
@media(max-width:850px){.product-row{grid-template-columns:1fr 1fr}.product-select{grid-column:span 2}.remove-btn{width:100%}}
@media(max-width:550px){.page-content{padding:18px 12px}.card{padding:16px}.product-row{grid-template-columns:1fr}.product-select{grid-column:auto}.topbar{align-items:flex-start;flex-direction:column}}
</style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="page-content">
<div class="container">

<div class="topbar">
    <div>
        <h1>Edit Bill</h1>
        <p>Bill Number: <?= e($bill["bill_number"]) ?></p>
    </div>
    <a href="bill_details.php?id=<?= $bill_id ?>" class="back-btn">← Back to Bill</a>
</div>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<div class="info">
    Existing payment history will be preserved. Bill amount cannot be reduced below the amount already received.
</div>

<form method="POST" id="editBillForm">

<input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
<input type="hidden" name="bill_id" value="<?= $bill_id ?>">

<div class="card">
    <h2 class="card-title">Bill Details</h2>

    <div class="form-group">
        <label>Customer</label>
        <select name="customer_id" required>
            <?php foreach ($customers as $customer): ?>
                <option value="<?= (int)$customer["id"] ?>"
                    <?= (int)$customer["id"] === (int)$bill["customer_id"] ? "selected" : "" ?>>
                    <?= e($customer["name"]) ?>
                    <?= $customer["phone"] ? " - " . e($customer["phone"]) : "" ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Bill Date and Time</label>
        <input type="datetime-local" name="bill_date"
               value="<?= e($bill_datetime) ?>" required>
    </div>
</div>

<div class="card">
    <h2 class="card-title">Products and Quantities</h2>

    <div id="productContainer"></div>

    <button type="button" class="add-btn" onclick="addProductRow()">
        + Add Product
    </button>
</div>

<div class="card">
    <h2 class="card-title">Bill Summary</h2>

    <div class="summary">
        <div class="summary-row">
            <span>Original Total</span>
            <strong id="originalTotal">₹0.00</strong>
        </div>

        <div class="form-group" style="margin-top:18px">
            <label>Discount (₹)</label>
            <input type="number" name="discount" id="discount"
                   min="0" step="0.01"
                   value="<?= e(money($bill["discount"])) ?>"
                   oninput="calculateTotal()" required>
        </div>

        <?php if ((int)$bill['gst_enabled'] === 1): ?>
        <div class="summary-row"><span>GST (<?= e($bill['gst_rate']) ?>%)</span><strong id="editTax">₹0.00</strong></div>
        <?php endif; ?>
        <div class="summary-row final">
            <span>Final Settlement</span>
            <strong id="finalTotal">₹0.00</strong>
        </div>

        <div class="summary-row">
            <span>Already Received</span>
            <strong>₹<?= e(money($bill["total_received"])) ?></strong>
        </div>

        <div class="summary-row">
            <span>New Pending Balance</span>
            <strong id="pendingBalance">₹0.00</strong>
        </div>

        <button type="submit" class="submit-btn">
            Save Bill Changes
        </button>
    </div>
</div>

</form>
</div>
</div>

<script>
const products = <?= json_encode(
    $products,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const existingItems = <?= json_encode(
    $bill_items,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const alreadyReceived = <?= json_encode(
    (float)$bill["total_received"]
) ?>;

function formatMoney(value) {
    return "₹" + Number(value).toFixed(2);
}

function addProductRow(item = null) {

    const container = document.getElementById("productContainer");
    const row = document.createElement("div");

    row.className = "product-row";

    let options = '<option value="">Select Product</option>';

    products.forEach(product => {

        const selected = item &&
            Number(item.product_id) === Number(product.id)
            ? "selected" : "";

        const inactive = Number(product.is_active) !== 1
            ? " (Inactive)" : "";

        options += `
            <option value="${product.id}"
                data-stock="${product.quantity}"
                data-price="${product.selling_price}"
                ${selected}>
                ${escapeHtml(product.name)}${inactive}
                - Stock: ${product.quantity}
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
            <label>Current Stock</label>
            <input type="text" class="stock-display" readonly>
        </div>

        <div class="form-group">
            <label>Quantity (Whole Number)</label>
            <input type="number" name="quantity[]" class="quantity-input"
                   min="1" step="1" required>
        </div>

        <div class="form-group">
            <label>Selling Price (₹)</label>
            <input type="number" name="selling_price[]"
                   class="price-input" min="0.01"
                   step="0.01" required>
        </div>

        <button type="button" class="remove-btn"
                onclick="removeProductRow(this)">Remove</button>
    `;

    container.appendChild(row);

    const select = row.querySelector(".product-choice");
    const quantity = row.querySelector(".quantity-input");
    const price = row.querySelector(".price-input");

    if (item) {
        quantity.value = item.quantity;
        price.value = Number(item.selling_price).toFixed(2);
    } else {
        quantity.value = 1;
        price.value = "";
    }

    function updateStock() {
        const option = select.options[select.selectedIndex];
        row.querySelector(".stock-display").value =
            option && option.value ? option.dataset.stock : "0";
    }

    select.addEventListener("change", function() {
        const option = this.options[this.selectedIndex];

        if (option.value) {
            price.value = Number(option.dataset.price || 0).toFixed(2);
        }

        updateStock();
        calculateTotal();
    });

    quantity.addEventListener("input", calculateTotal);
    price.addEventListener("input", calculateTotal);

    updateStock();
    calculateTotal();
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function(char) {
        return {
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        }[char];
    });
}

function removeProductRow(button) {
    button.closest(".product-row").remove();
    calculateTotal();
}

const savedRate = <?= json_encode((int)$bill['gst_enabled'] === 1 ? (float)$bill['gst_rate'] : 0) ?>;
function editedTotals(total, discount) {
    const taxable = Math.max(0, Math.round((total - discount + Number.EPSILON) * 100));
    const gst = Math.round((taxable * savedRate / 100) + Number.EPSILON);
    return {gst: gst / 100, final: (taxable + gst) / 100};
}
function calculateTotal() {

    let total = 0;

    document.querySelectorAll(".product-row").forEach(row => {

        const quantity = Number(
            row.querySelector(".quantity-input").value || 0
        );

        const price = Number(
            row.querySelector(".price-input").value || 0
        );

        total += quantity * price;
    });

    const discount = Math.max(
        0,
        Number(document.getElementById("discount").value || 0)
    );

    const totals = editedTotals(total, discount);
    const finalTotal = totals.final;
    const taxRow = document.getElementById("editTax");
    if (taxRow) taxRow.textContent = formatMoney(totals.gst);
    const balance = Math.max(0, finalTotal - alreadyReceived);

    document.getElementById("originalTotal").textContent =
        formatMoney(total);

    document.getElementById("finalTotal").textContent =
        formatMoney(finalTotal);

    document.getElementById("pendingBalance").textContent =
        formatMoney(balance);
}

document.getElementById("editBillForm").addEventListener(
    "submit",
    function(event) {

        let valid = true;
        const rows = document.querySelectorAll(".product-row");

        if (rows.length === 0) {
            valid = false;
        }

        rows.forEach(row => {

            const product = row.querySelector(".product-choice").value;
            const quantity = Number(
                row.querySelector(".quantity-input").value
            );
            const price = Number(
                row.querySelector(".price-input").value
            );

            if (
                !product ||
                !Number.isInteger(quantity) ||
                quantity <= 0 ||
                !Number.isFinite(price) ||
                price <= 0
            ) {
                valid = false;
            }
        });

        const discount = Number(
            document.getElementById("discount").value
        );

        let total = 0;

        rows.forEach(row => {
            total +=
                Number(row.querySelector(".quantity-input").value || 0) *
                Number(row.querySelector(".price-input").value || 0);
        });

        if (
            !Number.isFinite(discount) ||
            discount < 0 ||
            discount > total ||
            editedTotals(total, discount).final < alreadyReceived
        ) {
            valid = false;
        }

        if (!valid) {
            event.preventDefault();
            alert(
                "Please check products, whole-number quantities, prices, discount and received amount."
            );
        }
    }
);

existingItems.forEach(item => addProductRow(item));
</script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</body>
</html>
