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

$success = "";
$error = "";

$productsStmt = $conn->query("
    SELECT id, sku, name, quantity
    FROM products
    ORDER BY name ASC
");

$products = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle Stock Adjustment

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
            throw new Exception("Invalid request. Please refresh the page.");
        }

        $productId = (int)($_POST["product_id"] ?? 0);
        $adjustmentType = $_POST["adjustment_type"] ?? "";
        $quantity = (float)($_POST["quantity"] ?? 0);
        $reason = trim($_POST["reason"] ?? "");

        if ($productId <= 0) {
            throw new Exception("Please select a product.");
        }

        if (!in_array($adjustmentType, ["increase", "decrease"], true)) {
            throw new Exception("Invalid adjustment type.");
        }

        if ($quantity <= 0 || !is_finite($quantity)) {
            throw new Exception("Enter a valid quantity.");
        }

        if ($reason === "") {
            throw new Exception("Please enter an adjustment reason.");
        }

        if (strlen($reason) > 255) {
            throw new Exception("Reason must be within 255 characters.");
        }

        $conn->beginTransaction();

        $stmt = $conn->prepare("
            SELECT id, sku, name, quantity
            FROM products
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$productId]);

        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception("Product not found.");
        }

        $productName = $product["name"];
        $productSku = $product["sku"];

        $currentQuantity = (float)$product["quantity"];

        if ($adjustmentType === "increase") {

            $newQuantity = $currentQuantity + $quantity;

        } else {

            if ($quantity > $currentQuantity) {
                throw new Exception("Adjustment quantity cannot exceed current stock.");
            }

            $newQuantity = $currentQuantity - $quantity;
        }

        // Update Product Stock

        $updateStmt = $conn->prepare("
            UPDATE products
            SET quantity = ?
            WHERE id = ?
        ");

        $updateStmt->execute([
            $newQuantity,
            $productId
        ]);

        // Record Stock Movement

        $movementQuantity = $adjustmentType === "increase"
            ? $quantity
            : -$quantity;

        $movementStmt = $conn->prepare("
            INSERT INTO stock_movements
            (product_id, movement_type, quantity, reference_id, reason)
            VALUES (?, 'adjustment', ?, NULL, ?)
        ");

        $movementStmt->execute([
            $productId,
            $movementQuantity,
            $reason
        ]);

        // Commit Stock Adjustment

        $conn->commit();

        // AUDIT LOG

        logAudit(
            "STOCK_ADJUSTMENT",
            "Inventory",
            "Product: " . $productName .
            " | SKU: " . $productSku .
            " | Adjustment: " . strtoupper($adjustmentType) .
            " | Quantity: " . number_format($quantity, 2) .
            " | Previous Stock: " . number_format($currentQuantity, 2) .
            " | New Stock: " . number_format($newQuantity, 2) .
            " | Reason: " . $reason
        );

        $success = "Stock adjusted successfully.";

        // Refresh Product List

        $productsStmt = $conn->query("
            SELECT id, sku, name, quantity
            FROM products
            ORDER BY name ASC
        ");

        $products = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $error = "Database error. Please check your database structure and try again.";

    } catch (Exception $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $error = $e->getMessage();
    }
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$pageTitle = "Stock Adjustment";
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Adjustment | ELEV-IQ FurniTrack</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #090b10;
            color: #f1f1f1;
            font-family: Arial, sans-serif;
        }

        .page-content {
            width: 100%;
            padding: 30px;
        }

        .container {
            max-width: 850px;
            margin: 0 auto;
        }

        /* PAGE HEADER */

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
            gap: 15px;
        }

        .page-heading h1 {
            font-size: 26px;
        }

        .page-heading p {
            color: #9298a5;
            font-size: 13px;
            margin-top: 7px;
        }

        .back-btn {
            background: #d6ad60;
            color: #111;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: bold;
            white-space: nowrap;
        }

        /* FORM CARD */

        .card {
            background: #12161e;
            border: 1px solid #252b36;
            border-radius: 12px;
            padding: 28px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            color: #d8dbe2;
            font-size: 13px;
            margin-bottom: 9px;
        }

        input,
        select,
        textarea {
            width: 100%;
            background: #090d14;
            border: 1px solid #303846;
            color: #fff;
            padding: 13px;
            border-radius: 7px;
            outline: none;
            font-size: 14px;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #d6ad60;
        }

        textarea {
            resize: vertical;
            min-height: 100px;
        }

        /* STOCK INFORMATION */

        .stock-info {
            background: #1a202b;
            border: 1px solid #303846;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 22px;
            color: #d6ad60;
            font-size: 14px;
        }

        /* BUTTON */

        .submit-btn {
            width: 100%;
            background: #d6ad60;
            color: #111;
            border: none;
            padding: 14px;
            border-radius: 7px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: #e6c27c;
        }

        /* ALERTS */

        .alert {
            padding: 13px 15px;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .success {
            background: rgba(34,197,94,0.12);
            color: #4ade80;
            border: 1px solid rgba(34,197,94,0.25);
        }

        .error {
            background: rgba(239,68,68,0.12);
            color: #f87171;
            border: 1px solid rgba(239,68,68,0.25);
        }

        /* RESPONSIVE */

        @media(max-width: 600px) {

            .page-content {
                padding: 18px;
            }

            .page-heading {
                flex-direction: column;
                align-items: flex-start;
            }

            .card {
                padding: 20px;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="page-content">

    <div class="container">

        <!-- PAGE HEADER -->

        <div class="page-heading">

            <div>
                <h1>Stock Adjustment</h1>
                <p>Manually update product inventory.</p>
            </div>

            <a href="inventory.php" class="back-btn">
                ← Inventory
            </a>

        </div>

        <!-- ADJUSTMENT FORM -->

        <div class="card">

            <?php if ($success): ?>

                <div class="alert success">
                    <?= h($success) ?>
                </div>

            <?php endif; ?>

            <?php if ($error): ?>

                <div class="alert error">
                    <?= h($error) ?>
                </div>

            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($_SESSION["csrf_token"]) ?>"
                >

                <!-- PRODUCT -->

                <div class="form-group">

                    <label>Select Product</label>

                    <select name="product_id" id="productSelect" required>

                        <option value="">Choose a product</option>

                        <?php foreach ($products as $product): ?>

                            <option
                                value="<?= (int)$product["id"] ?>"
                                data-quantity="<?= h($product["quantity"]) ?>"
                                <?= (int)($_POST["product_id"] ?? 0) === (int)$product["id"] ? "selected" : "" ?>
                            >
                                <?= h($product["name"]) ?>
                                (<?= h($product["sku"]) ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- CURRENT STOCK -->

                <div class="stock-info" id="stockInfo">
                    Current Stock: Select a product
                </div>

                <!-- ADJUSTMENT TYPE -->

                <div class="form-group">

                    <label>Adjustment Type</label>

                    <select name="adjustment_type" required>

                        <option value="">
                            Choose adjustment type
                        </option>

                        <option
                            value="increase"
                            <?= ($_POST["adjustment_type"] ?? "") === "increase" ? "selected" : "" ?>
                        >
                            Increase Stock
                        </option>

                        <option
                            value="decrease"
                            <?= ($_POST["adjustment_type"] ?? "") === "decrease" ? "selected" : "" ?>
                        >
                            Decrease Stock
                        </option>

                    </select>

                </div>

                <!-- QUANTITY -->

                <div class="form-group">

                    <label>Adjustment Quantity</label>

                    <input
                        type="number"
                        name="quantity"
                        step="0.01"
                        min="0.01"
                        value="<?= h($_POST["quantity"] ?? "") ?>"
                        placeholder="Enter quantity"
                        required
                    >

                </div>

                <!-- REASON -->

                <div class="form-group">

                    <label>Reason for Adjustment</label>

                    <textarea
                        name="reason"
                        maxlength="255"
                        placeholder="Example: Damaged furniture, missing stock, physical stock correction..."
                        required
                    ><?= h($_POST["reason"] ?? "") ?></textarea>

                </div>

                <button type="submit" class="submit-btn">
                    Update Inventory
                </button>

            </form>

        </div>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

<script>

const productSelect = document.getElementById("productSelect");
const stockInfo = document.getElementById("stockInfo");

function updateStockInfo() {

    const selectedOption = productSelect.options[productSelect.selectedIndex];

    if (!selectedOption.value) {
        stockInfo.textContent = "Current Stock: Select a product";
        return;
    }

    const quantity = selectedOption.dataset.quantity;

    stockInfo.textContent = "Current Stock: " + quantity;

}

productSelect.addEventListener("change", updateStockInfo);

updateStockInfo();

</script>

</body>
</html>
