<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
requireRole("owner");
require_once "../includes/audit.php";

$pageTitle = "Purchase Management";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $action = $_POST["action"] ?? "";

        if ($action === "add_supplier") {
            $name = trim($_POST["supplier_name"] ?? "");
            $phone = trim($_POST["supplier_phone"] ?? "");
            $address = trim($_POST["supplier_address"] ?? "");

            if ($name === "") {
                $error = "Supplier name is required.";
            } else {
                try {
                    $stmt = $conn->prepare("
                        INSERT INTO suppliers (name, phone, address)
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$name, $phone, $address]);

                    $supplierId = (int)$conn->lastInsertId();

                    logAudit(
                        "CREATE",
                        "Suppliers",
                        "Added supplier: " . $name . " (ID: " . $supplierId . ")"
                    );

                    $message = "Supplier added successfully.";
                } catch (PDOException $e) {
                    $error = "Unable to add supplier.";
                }
            }
        }

        if ($action === "save_purchase") {
            $supplier_id = (int)($_POST["supplier_id"] ?? 0);
            $purchase_date = $_POST["purchase_date"] ?? date("Y-m-d");
            $product_ids = $_POST["product_id"] ?? [];
            $quantities = $_POST["quantity"] ?? [];
            $prices = $_POST["purchase_price"] ?? [];

            if ($supplier_id <= 0) {
                $error = "Please select a supplier.";
            } elseif (empty($product_ids)) {
                $error = "Please add at least one product.";
            } else {
                try {
                    $conn->beginTransaction();

                    $supplierCheck = $conn->prepare("
                        SELECT id, name FROM suppliers WHERE id = ?
                    ");
                    $supplierCheck->execute([$supplier_id]);
                    $supplier = $supplierCheck->fetch(PDO::FETCH_ASSOC);

                    if (!$supplier) {
                        throw new Exception("Selected supplier does not exist.");
                    }

                    $supplierName = $supplier["name"];

                    $items = [];
                    $total_amount = 0;

                    foreach ($product_ids as $key => $product_id) {
                        $product_id = (int)$product_id;
                        $quantity = (int)($quantities[$key] ?? 0);
                        $price = (float)($prices[$key] ?? 0);

                        if ($product_id <= 0 || $quantity <= 0 || $price < 0) {
                            throw new Exception("Please enter valid product details.");
                        }

                        $productCheck = $conn->prepare("
                            SELECT id, name
                            FROM products
                            WHERE id = ?
                            FOR UPDATE
                        ");
                        $productCheck->execute([$product_id]);
                        $product = $productCheck->fetch(PDO::FETCH_ASSOC);

                        if (!$product) {
                            throw new Exception("A selected product was not found.");
                        }

                        $subtotal = $quantity * $price;
                        $total_amount += $subtotal;

                        $items[] = [
                            "product_id" => $product_id,
                            "quantity" => $quantity,
                            "price" => $price
                        ];
                    }

                    $purchaseStmt = $conn->prepare("
                        INSERT INTO purchases (supplier_id, total_amount, purchase_date)
                        VALUES (?, ?, ?)
                    ");
                    $purchaseStmt->execute([
                        $supplier_id,
                        $total_amount,
                        $purchase_date
                    ]);

                    $purchase_id = $conn->lastInsertId();

                    foreach ($items as $item) {
                        $itemStmt = $conn->prepare("
                            INSERT INTO purchase_items
                            (purchase_id, product_id, quantity, purchase_price)
                            VALUES (?, ?, ?, ?)
                        ");
                        $itemStmt->execute([
                            $purchase_id,
                            $item["product_id"],
                            $item["quantity"],
                            $item["price"]
                        ]);

                        $updateStock = $conn->prepare("
                            UPDATE products
                            SET quantity = quantity + ?, purchase_price = ?
                            WHERE id = ?
                        ");
                        $updateStock->execute([
                            $item["quantity"],
                            $item["price"],
                            $item["product_id"]
                        ]);

                        $movementStmt = $conn->prepare("
                            INSERT INTO stock_movements
                            (product_id, movement_type, quantity, reference_id, reason)
                            VALUES (?, 'purchase', ?, ?, ?)
                        ");
                        $movementStmt->execute([
                            $item["product_id"],
                            $item["quantity"],
                            $purchase_id,
                            "Purchase received"
                        ]);
                    }

                    $conn->commit();

                    logAudit(
                        "CREATE",
                        "Purchases",
                        "Recorded purchase #PUR-" . (int)$purchase_id .
                        " from supplier: " . $supplierName .
                        " | Items: " . count($items) .
                        " | Total: ₹" . number_format($total_amount, 2)
                    );

                    $message = "Purchase saved successfully. Stock has been updated.";

                } catch (PDOException $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    $error = "Database error. Purchase could not be saved.";

                } catch (Exception $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    $error = $e->getMessage();
                }
            }
        }
    }
}

$suppliers = $conn->query("
    SELECT id, name
    FROM suppliers
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$products = $conn->query("
    SELECT id, sku, name, purchase_price, quantity
    FROM products
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$recentPurchases = $conn->query("
    SELECT
        p.id,
        p.total_amount,
        p.purchase_date,
        s.name AS supplier_name,
        COUNT(pi.id) AS item_count
    FROM purchases p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    LEFT JOIN purchase_items pi ON p.id = pi.purchase_id
    GROUP BY p.id, p.total_amount, p.purchase_date, s.name
    ORDER BY p.id DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ELEV-IQ FurniTrack | Purchase Management</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --bg: #0b0f10;
            --panel: #131a1a;
            --gold: #c9a46a;
            --gold-light: #e0c18e;
            --text: #f1f3f2;
            --muted: #899391;
            --border: #293331;
        }

        body {
            background: var(--bg);
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            min-height: 100vh;
        }

        .container {
            width: 100%;
            max-width: 1450px;
            margin: auto;
            padding: 38px 30px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
        }

        .page-heading h1 {
            font-size: 27px;
            margin-bottom: 7px;
        }

        .page-heading p {
            color: var(--muted);
            font-size: 13px;
        }

        .page-tag {
            background: #c9a46a15;
            color: var(--gold-light);
            border: 1px solid #c9a46a35;
            padding: 9px 15px;
            border-radius: 20px;
            font-size: 11px;
        }

        .panel {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 27px;
            margin-bottom: 22px;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 23px;
            gap: 15px;
        }

        .panel-heading h2 {
            font-size: 16px;
            font-weight: 600;
        }

        .panel-heading span {
            color: var(--muted);
            font-size: 11px;
        }

        .message,
        .error {
            padding: 13px 16px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 18px;
        }

        .message {
            background: #163c2c;
            border: 1px solid #286448;
            color: #79d5a7;
        }

        .error {
            background: #462525;
            border: 1px solid #713c3c;
            color: #ff9999;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            color: #c0c7c3;
            margin-bottom: 9px;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            height: 45px;
            background: #0b1010;
            border: 1px solid #34403c;
            border-radius: 7px;
            padding: 0 13px;
            color: var(--text);
            font-family: inherit;
            font-size: 13px;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: var(--gold);
        }

        .form-group select option {
            background: #131a1a;
        }

        input[type="date"] {
            color-scheme: dark;
            cursor: pointer;
        }

        input[type="date"]::-webkit-calendar-picker-indicator {
            cursor: pointer;
            filter: invert(75%) sepia(30%) saturate(500%) hue-rotate(5deg);
            width: 18px;
            height: 18px;
        }

        .btn {
            height: 43px;
            padding: 0 20px;
            border-radius: 7px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-gold {
            background: var(--gold);
            color: #17130d;
            border: 1px solid var(--gold);
        }

        .btn-gold:hover {
            background: var(--gold-light);
        }

        .btn-outline {
            background: transparent;
            color: var(--gold-light);
            border: 1px solid #c9a46a60;
        }

        .btn-outline:hover {
            background: #c9a46a15;
        }

        .supplier-form {
            display: grid;
            grid-template-columns: 1fr 1fr 1.5fr auto;
            gap: 12px;
            align-items: end;
        }

        .supplier-form .form-group {
            margin: 0;
        }

        .supplier-form .form-group input {
            height: 43px;
        }

        .product-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 12px;
            align-items: end;
            margin-bottom: 13px;
            padding: 15px;
            background: #0e1414;
            border: 1px solid var(--border);
            border-radius: 9px;
        }

        .product-row .form-group {
            margin: 0;
        }

        .product-row input,
        .product-row select {
            height: 42px;
        }

        .remove-btn {
            height: 42px;
            width: 42px;
            background: #402323;
            color: #ff9999;
            border: 1px solid #713c3c;
            border-radius: 7px;
            cursor: pointer;
            font-size: 18px;
        }

        .remove-btn:hover {
            background: #632d2d;
        }

        .purchase-total {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 20px;
            padding: 20px 0;
            border-top: 1px solid var(--border);
            margin-top: 18px;
        }

        .purchase-total span {
            color: var(--muted);
            font-size: 13px;
        }

        .purchase-total strong {
            color: var(--gold-light);
            font-size: 25px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th {
            background: #0e1414;
            text-align: left;
            padding: 15px;
            color: var(--muted);
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        td {
            padding: 16px 15px;
            font-size: 12px;
            border-bottom: 1px solid #252e2c;
        }

        .amount {
            color: var(--gold-light);
            font-weight: 700;
        }

        .status-badge {
            background: #163c2c;
            color: #79d5a7;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
        }

        .empty-state {
            text-align: center;
            padding: 35px;
            color: var(--muted);
            font-size: 13px;
        }

        @media (max-width: 1000px) {
            .supplier-form {
                grid-template-columns: 1fr 1fr;
            }

            .product-row {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 25px 15px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 12px;
            }

            .page-heading h1 {
                font-size: 23px;
            }

            .page-tag {
                display: none;
            }

            .panel {
                padding: 19px 14px;
            }

            .form-grid,
            .supplier-form,
            .product-row {
                grid-template-columns: 1fr;
            }

            .purchase-total {
                justify-content: space-between;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<main class="container">

    <div class="page-heading">
        <div>
            <h1>Purchase Management</h1>
            <p>Manage suppliers, record purchases and update inventory.</p>
        </div>

        <div class="page-tag">
            INVENTORY MANAGEMENT
        </div>
    </div>

    <?php if ($message): ?>
        <div class="message">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-heading">
            <h2>Add New Supplier</h2>
            <span>SUPPLIER MANAGEMENT</span>
        </div>

        <form method="POST" class="supplier-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
            <input type="hidden" name="action" value="add_supplier">

            <div class="form-group">
                <label>Supplier Name</label>
                <input type="text" name="supplier_name" placeholder="Supplier name" required>
            </div>

            <div class="form-group">
                <label>Phone Number</label>
                <input type="text" name="supplier_phone" placeholder="Phone number">
            </div>

            <div class="form-group">
                <label>Address</label>
                <input type="text" name="supplier_address" placeholder="Supplier address">
            </div>

            <button type="submit" class="btn btn-gold">
                + Add Supplier
            </button>
        </form>
    </section>

    <form method="POST" id="purchaseForm">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
        <input type="hidden" name="action" value="save_purchase">

        <section class="panel">
            <div class="panel-heading">
                <h2>Purchase Information</h2>
                <span>NEW PURCHASE</span>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Select Supplier</label>
                    <select name="supplier_id" required>
                        <option value="">Choose Supplier</option>

                        <?php foreach ($suppliers as $supplier): ?>
                            <option value="<?= (int)$supplier["id"] ?>">
                                <?= htmlspecialchars($supplier["name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Purchase Date</label>
                    <input type="date" name="purchase_date" id="purchase_date" value="<?= date("Y-m-d") ?>" required>
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <h2>Purchase Products</h2>

                <button type="button" class="btn btn-outline" onclick="addProductRow()">
                    + Add Product
                </button>
            </div>

            <div id="productRows"></div>

            <div class="purchase-total">
                <span>Total Purchase Amount</span>
                <strong id="grandTotal">₹0.00</strong>
            </div>

            <button type="submit" class="btn btn-gold" style="width:100%;">
                Save Purchase & Update Stock
            </button>
        </section>
    </form>

    <section class="panel">
        <div class="panel-heading">
            <h2>Recent Purchases</h2>
            <span>LATEST 10 RECORDS</span>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Purchase ID</th>
                        <th>Supplier</th>
                        <th>Date</th>
                        <th>Items</th>
                        <th>Total Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($recentPurchases): ?>
                        <?php foreach ($recentPurchases as $purchase): ?>
                            <tr>
                                <td>#PUR-<?= (int)$purchase["id"] ?></td>

                                <td>
                                    <?= htmlspecialchars($purchase["supplier_name"] ?? "Unknown") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($purchase["purchase_date"]) ?>
                                </td>

                                <td>
                                    <?= (int)$purchase["item_count"] ?> Items
                                </td>

                                <td class="amount">
                                    ₹<?= number_format((float)$purchase["total_amount"], 2) ?>
                                </td>

                                <td>
                                    <span class="status-badge">Recorded</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    No purchases recorded yet.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

<script>
    const products = <?= json_encode($products) ?>;

    function addProductRow() {
        const container = document.getElementById("productRows");
        const row = document.createElement("div");

        row.className = "product-row";

        let productOptions = '<option value="">Select Product</option>';

        products.forEach(product => {
            productOptions += `
                <option value="${product.id}" data-price="${product.purchase_price}">
                    ${escapeHTML(product.name)} (${escapeHTML(product.sku)})
                </option>
            `;
        });

        row.innerHTML = `
            <div class="form-group">
                <label>Product</label>
                <select name="product_id[]" class="product-select" required onchange="updateRow(this)">
                    ${productOptions}
                </select>
            </div>

            <div class="form-group">
                <label>Quantity</label>
                <input type="number" name="quantity[]" class="quantity-input" min="1" value="1" required oninput="calculateTotal()">
            </div>

            <div class="form-group">
                <label>Purchase Price (₹)</label>
                <input type="number" name="purchase_price[]" class="price-input" min="0" step="0.01" value="0" required oninput="calculateTotal()">
            </div>

            <div class="form-group">
                <label>Subtotal</label>
                <input type="text" class="subtotal-input" value="₹0.00" readonly>
            </div>

            <button type="button" class="remove-btn" onclick="removeProductRow(this)">
                ×
            </button>
        `;

        container.appendChild(row);
        calculateTotal();
    }

    function escapeHTML(value) {
        const element = document.createElement("div");
        element.textContent = value ?? "";
        return element.innerHTML;
    }

    function updateRow(select) {
        const row = select.closest(".product-row");
        const selectedOption = select.options[select.selectedIndex];
        const price = selectedOption.dataset.price || 0;

        row.querySelector(".price-input").value = price;
        calculateTotal();
    }

    function removeProductRow(button) {
        const rows = document.querySelectorAll(".product-row");

        if (rows.length <= 1) {
            alert("At least one product is required.");
            return;
        }

        button.closest(".product-row").remove();
        calculateTotal();
    }

    function calculateTotal() {
        let grandTotal = 0;

        document.querySelectorAll(".product-row").forEach(row => {
            const quantity = parseFloat(row.querySelector(".quantity-input").value) || 0;
            const price = parseFloat(row.querySelector(".price-input").value) || 0;
            const subtotal = quantity * price;

            row.querySelector(".subtotal-input").value = "₹" + subtotal.toFixed(2);
            grandTotal += subtotal;
        });

        document.getElementById("grandTotal").textContent = "₹" + grandTotal.toFixed(2);
    }

    addProductRow();

    document.getElementById("purchaseForm").addEventListener("submit", function(event) {
        const rows = document.querySelectorAll(".product-row");

        if (rows.length === 0) {
            event.preventDefault();
            alert("Please add at least one product.");
        }
    });
</script>

</body>
</html>
