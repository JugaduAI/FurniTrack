<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireRole("owner");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

/* =========================
   CREATE CATEGORY (AJAX)
========================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "create_category"
) {
    header("Content-Type: application/json");

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid request. Refresh the page."
        ]);
        exit;
    }

    $categoryName = trim($_POST["category_name"] ?? "");

    if ($categoryName === "") {
        echo json_encode([
            "success" => false,
            "message" => "Please enter category name."
        ]);
        exit;
    }

    try {
        $check = $conn->prepare("SELECT id FROM categories WHERE name = ?");
        $check->execute([$categoryName]);

        if ($check->fetch()) {
            echo json_encode([
                "success" => false,
                "message" => "This category already exists."
            ]);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO categories (name) VALUES (?)");
        $stmt->execute([$categoryName]);

        $categoryId = (int)$conn->lastInsertId();

        logAudit(
            "CREATE",
            "Categories",
            "New category created. Category ID: {$categoryId}, Name: {$categoryName}."
        );

        echo json_encode([
            "success" => true,
            "message" => "Category created successfully.",
            "id" => $categoryId,
            "name" => $categoryName
        ]);
        exit;

    } catch (Throwable $e) {
        error_log("Category Creation Error: " . $e->getMessage());

        echo json_encode([
            "success" => false,
            "message" => "Unable to create category. Please try again."
        ]);
        exit;
    }
}

/* =========================
   ACTIVATE / DEACTIVATE
========================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "toggle_product_status"
) {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $productId = (int)($_POST["product_id"] ?? 0);

        try {
            $stmt = $conn->prepare("
                SELECT id, name, sku, is_active
                FROM products
                WHERE id = ?
            ");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                $error = "Product not found.";
            } else {
                $newStatus = (int)$product["is_active"] === 1 ? 0 : 1;

                $update = $conn->prepare("
                    UPDATE products
                    SET is_active = ?
                    WHERE id = ?
                ");
                $update->execute([$newStatus, $productId]);

                $auditAction = $newStatus === 1 ? "ACTIVATE" : "DEACTIVATE";
                $statusText = $newStatus === 1 ? "activated" : "deactivated";

                logAudit(
                    $auditAction,
                    "Products",
                    "Product {$statusText}. Product ID: {$productId}, SKU: {$product['sku']}, Name: {$product['name']}."
                );

                header("Location: products.php?status=" . $statusText);
                exit;
            }

        } catch (Throwable $e) {
            error_log("Product Status Error: " . $e->getMessage());
            $error = "Unable to change product status. Please try again.";
        }
    }
}

/* =========================
   EDIT PRODUCT
========================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "update_product"
) {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $productId = (int)($_POST["product_id"] ?? 0);

        $name = trim($_POST["name"] ?? "");
        $category = !empty($_POST["category_id"]) ? (int)$_POST["category_id"] : null;
        $material = trim($_POST["material"] ?? "");
        $colour = trim($_POST["colour"] ?? "");
        $dimensions = trim($_POST["dimensions"] ?? "");
        $purchasePrice = $_POST["purchase_price"] ?? "";
        $sellingPrice = $_POST["selling_price"] ?? "";
        $lowStock = $_POST["low_stock_limit"] ?? "";

        if (
            $productId <= 0 ||
            $name === "" ||
            !is_numeric($purchasePrice) ||
            !is_numeric($sellingPrice) ||
            !ctype_digit((string)$lowStock) ||
            (float)$purchasePrice < 0 ||
            (float)$sellingPrice < 0
        ) {
            $error = "Please enter valid product details.";
        } else {
            try {
                $check = $conn->prepare("
                    SELECT id, name, sku
                    FROM products
                    WHERE id = ?
                ");
                $check->execute([$productId]);
                $oldProduct = $check->fetch(PDO::FETCH_ASSOC);

                if (!$oldProduct) {
                    $error = "Product not found.";
                } else {
                    $stmt = $conn->prepare("
                        UPDATE products
                        SET
                            name = ?,
                            category_id = ?,
                            material = ?,
                            colour = ?,
                            dimensions = ?,
                            purchase_price = ?,
                            selling_price = ?,
                            low_stock_limit = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $name,
                        $category,
                        $material,
                        $colour,
                        $dimensions,
                        $purchasePrice,
                        $sellingPrice,
                        $lowStock,
                        $productId
                    ]);

                    logAudit(
                        "UPDATE",
                        "Products",
                        "Product updated. Product ID: {$productId}, SKU: {$oldProduct['sku']}, Name: {$oldProduct['name']} changed to {$name}. Purchase Price: Rs. {$purchasePrice}, Selling Price: Rs. {$sellingPrice}, Low Stock Limit: {$lowStock}."
                    );

                    header("Location: products.php?updated=1");
                    exit;
                }

            } catch (Throwable $e) {
                error_log("Product Update Error: " . $e->getMessage());
                $error = "Unable to update product. Please try again.";
            }
        }
    }
}

/* =========================
   CREATE PRODUCT
========================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (
        !isset($_POST["action"]) ||
        $_POST["action"] === "create_product"
    )
) {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $name = trim($_POST["name"] ?? "");
        $category = !empty($_POST["category_id"]) ? (int)$_POST["category_id"] : null;
        $material = trim($_POST["material"] ?? "");
        $colour = trim($_POST["colour"] ?? "");
        $dimensions = trim($_POST["dimensions"] ?? "");
        $purchasePrice = $_POST["purchase_price"] ?? "";
        $sellingPrice = $_POST["selling_price"] ?? "";
        $quantity = $_POST["quantity"] ?? "";
        $lowStock = $_POST["low_stock_limit"] ?? 2;

        if (
            $name === "" ||
            !is_numeric($purchasePrice) ||
            !is_numeric($sellingPrice) ||
            !ctype_digit((string)$quantity) ||
            !ctype_digit((string)$lowStock) ||
            (float)$purchasePrice < 0 ||
            (float)$sellingPrice < 0
        ) {
            $error = "Please enter valid product details.";
        } else {
            try {
                $conn->beginTransaction();

                $stmt = $conn->prepare("
                    INSERT INTO products
                    (
                        name,
                        category_id,
                        material,
                        colour,
                        dimensions,
                        purchase_price,
                        selling_price,
                        quantity,
                        low_stock_limit
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $name,
                    $category,
                    $material,
                    $colour,
                    $dimensions,
                    $purchasePrice,
                    $sellingPrice,
                    $quantity,
                    $lowStock
                ]);

                $productId = (int)$conn->lastInsertId();
                $sku = "FUR-" . str_pad($productId, 5, "0", STR_PAD_LEFT);

                $updateSku = $conn->prepare("
                    UPDATE products
                    SET sku = ?
                    WHERE id = ?
                ");
                $updateSku->execute([$sku, $productId]);

                if ((int)$quantity > 0) {
                    $movement = $conn->prepare("
                        INSERT INTO stock_movements
                        (product_id, movement_type, quantity, reason)
                        VALUES (?, 'adjustment', ?, 'Initial stock')
                    ");
                    $movement->execute([$productId, $quantity]);
                }

                $conn->commit();

                logAudit(
                    "CREATE",
                    "Products",
                    "New product created. Product ID: {$productId}, SKU: {$sku}, Name: {$name}, Category ID: " . ($category ?? "None") . ", Material: {$material}, Colour: {$colour}, Dimensions: {$dimensions}, Purchase Price: Rs. {$purchasePrice}, Selling Price: Rs. {$sellingPrice}, Initial Stock: {$quantity}, Low Stock Limit: {$lowStock}."
                );

                if ((int)$quantity > 0) {
                    logAudit(
                        "CREATE",
                        "Inventory",
                        "Initial stock added. Product: {$name}, SKU: {$sku}, Quantity: {$quantity}, Reason: New product initial stock."
                    );
                }

                header("Location: products.php?created=1");
                exit;

            } catch (Throwable $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log("Product Creation Error: " . $e->getMessage());
                $error = "Unable to save product. Please try again.";
            }
        }
    }
}

/* =========================
   STATUS MESSAGES
========================= */

if (isset($_GET["created"])) {
    $message = "Product added successfully.";
} elseif (isset($_GET["updated"])) {
    $message = "Product updated successfully.";
} elseif (($_GET["status"] ?? "") === "deactivated") {
    $message = "Product deactivated successfully. Historical records are preserved.";
} elseif (($_GET["status"] ?? "") === "activated") {
    $message = "Product activated successfully. It can now be used for new bills.";
}

/* =========================
   FETCH CATEGORIES
========================= */

$categories = $conn->query("
    SELECT id, name
    FROM categories
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   FETCH EDIT PRODUCT
========================= */

$editProduct = null;

if (isset($_GET["edit"])) {
    $editId = (int)$_GET["edit"];

    if ($editId > 0) {
        $editStmt = $conn->prepare("
            SELECT *
            FROM products
            WHERE id = ?
        ");
        $editStmt->execute([$editId]);
        $editProduct = $editStmt->fetch(PDO::FETCH_ASSOC);

        if (!$editProduct) {
            $error = "Product not found.";
        }
    }
}

/* =========================
   FETCH ALL PRODUCTS
========================= */

$products = $conn->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    ORDER BY p.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

function money($amount) {
    return "₹" . number_format((float)$amount, 2);
}

$pageTitle = "Product Management";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>ELEV-IQ FurniTrack | Products</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="includes/layout.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #0b0f10;
            color: #f1f3f2;
            font-family: 'DM Sans', sans-serif;
        }

        .container {
            max-width: 1400px;
            width: 100%;
            margin: auto;
            padding: 30px;
        }

        h1 {
            font-size: 26px;
            margin: 0 0 8px;
        }

        .subtitle {
            color: #899391;
            font-size: 13px;
            margin-bottom: 28px;
        }

        .panel {
            background: #131a1a;
            border: 1px solid #293331;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 25px;
        }

        h2 {
            font-size: 17px;
            margin: 0 0 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
        }

        label {
            display: block;
            font-size: 12px;
            color: #b9c0bc;
            margin-bottom: 9px;
        }

        input,
        select {
            width: 100%;
            height: 44px;
            padding: 0 12px;
            background: #0b1010;
            border: 1px solid #34403c;
            border-radius: 7px;
            color: white;
            outline: none;
        }

        input:focus,
        select:focus {
            border-color: #c9a46a;
        }

        button {
            background: #c9a46a;
            color: #17130d;
            border: 0;
            border-radius: 7px;
            padding: 13px 22px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #e0c18e;
        }

        .submit-btn {
            margin-top: 20px;
        }

        .category-add-btn {
            margin-top: 10px;
            padding: 9px 13px;
            font-size: 12px;
        }

        .category-box {
            display: none;
            margin-top: 12px;
            padding: 13px;
            background: #0b1010;
            border: 1px solid #34403c;
            border-radius: 8px;
        }

        .category-box.active {
            display: block;
        }

        .category-box button {
            margin-top: 10px;
            padding: 10px 15px;
            font-size: 12px;
        }

        .category-message {
            font-size: 12px;
            margin-top: 9px;
        }

        .message {
            padding: 12px;
            background: #163c2c;
            color: #79d5a7;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .error {
            padding: 12px;
            background: #462525;
            color: #ff9999;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
        }

        th {
            text-align: left;
            color: #929c98;
            font-size: 11px;
            font-weight: 500;
        }

        th,
        td {
            padding: 15px 12px;
            border-bottom: 1px solid #293331;
            font-size: 12px;
        }

        .low {
            color: #ff8585;
        }

        .stock {
            color: #69d5a1;
        }

        .empty {
            text-align: center;
            color: #899391;
            padding: 25px;
        }

        .action-cell {
            white-space: nowrap;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 11px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            margin-right: 5px;
            border: 1px solid transparent;
        }

        .edit-btn {
            background: #c9a46a18;
            color: #d7b67e;
            border-color: #c9a46a55;
        }

        .edit-btn:hover {
            background: #c9a46a30;
        }

        .status-form {
            display: inline;
        }

        .status-btn {
            padding: 8px 11px;
            font-size: 11px;
            font-weight: 600;
            border-radius: 6px;
            border: 1px solid;
        }

        .deactivate-btn {
            background: #7f1d1d25;
            color: #f87171;
            border-color: #f8717145;
        }

        .deactivate-btn:hover {
            background: #7f1d1d55;
        }

        .activate-btn {
            background: #14532d30;
            color: #69d5a1;
            border-color: #69d5a155;
        }

        .activate-btn:hover {
            background: #14532d65;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
        }

        .active-badge {
            color: #69d5a1;
            background: #14532d30;
        }

        .inactive-badge {
            color: #f87171;
            background: #7f1d1d30;
        }

        .inactive-row {
            opacity: 0.65;
        }

        .cancel-btn {
            display: inline-block;
            margin: 20px 0 0 10px;
            color: #b9c0bc;
            text-decoration: none;
            font-size: 13px;
        }

        .cancel-btn:hover {
            color: #d7b67e;
        }

        .stock-note {
            color: #899391;
            font-size: 12px;
            margin-top: 10px;
        }

        @media(max-width: 750px) {
            .container {
                padding: 20px 14px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<main class="container">

    <h1>Product Management</h1>

    <p class="subtitle">
        Manage your furniture products and showroom inventory.
    </p>

    <div class="panel">

        <h2>
            <?= $editProduct ? "Edit Product" : "Add New Product" ?>
        </h2>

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

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="<?= $editProduct ? "update_product" : "create_product" ?>"
            >

            <?php if ($editProduct): ?>
                <input
                    type="hidden"
                    name="product_id"
                    value="<?= (int)$editProduct["id"] ?>"
                >
            <?php endif; ?>

            <div class="form-grid">

                <div>
                    <label>Product Name *</label>
                    <input
                        type="text"
                        name="name"
                        placeholder="Example: Royal Sofa"
                        value="<?= htmlspecialchars($editProduct["name"] ?? "") ?>"
                        required
                    >
                </div>

                <div>
                    <label>Category</label>

                    <select name="category_id" id="categorySelect">
                        <option value="">Select Category</option>

                        <?php foreach ($categories as $cat): ?>
                            <option
                                value="<?= (int)$cat["id"] ?>"
                                <?= $editProduct && (int)$editProduct["category_id"] === (int)$cat["id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($cat["name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button
                        type="button"
                        class="category-add-btn"
                        onclick="toggleCategoryBox()"
                    >
                        <i class="fa-solid fa-plus"></i>
                        Create New Category
                    </button>

                    <div class="category-box" id="categoryBox">
                        <label>New Category Name</label>

                        <input
                            type="text"
                            id="newCategoryName"
                            placeholder="Example: Corner Sofa"
                        >

                        <button
                            type="button"
                            id="saveCategoryBtn"
                            onclick="createCategory()"
                        >
                            Save Category
                        </button>

                        <div class="category-message" id="categoryMessage"></div>
                    </div>
                </div>

                <div>
                    <label>Material</label>
                    <input
                        type="text"
                        name="material"
                        placeholder="Example: Teak Wood"
                        value="<?= htmlspecialchars($editProduct["material"] ?? "") ?>"
                    >
                </div>

                <div>
                    <label>Colour</label>
                    <input
                        type="text"
                        name="colour"
                        placeholder="Example: Walnut Brown"
                        value="<?= htmlspecialchars($editProduct["colour"] ?? "") ?>"
                    >
                </div>

                <div>
                    <label>Dimensions / Size</label>
                    <input
                        type="text"
                        name="dimensions"
                        placeholder="Example: 7 x 3 feet"
                        value="<?= htmlspecialchars($editProduct["dimensions"] ?? "") ?>"
                    >
                </div>

                <div>
                    <label>Purchase Price (₹) *</label>
                    <input
                        type="number"
                        name="purchase_price"
                        min="0"
                        step="0.01"
                        value="<?= htmlspecialchars((string)($editProduct["purchase_price"] ?? "")) ?>"
                        required
                    >
                </div>

                <div>
                    <label>Selling Price (₹) *</label>
                    <input
                        type="number"
                        name="selling_price"
                        min="0"
                        step="0.01"
                        value="<?= htmlspecialchars((string)($editProduct["selling_price"] ?? "")) ?>"
                        required
                    >
                </div>

                <?php if (!$editProduct): ?>
                    <div>
                        <label>Initial Stock Quantity *</label>
                        <input
                            type="number"
                            name="quantity"
                            min="0"
                            step="1"
                            value="0"
                            required
                        >
                    </div>
                <?php else: ?>
                    <div>
                        <label>Current Stock</label>
                        <input
                            type="text"
                            value="<?= (int)$editProduct["quantity"] ?>"
                            disabled
                        >
                        <div class="stock-note">
                            Stock quantity is managed through purchases and stock adjustments.
                        </div>
                    </div>
                <?php endif; ?>

                <div>
                    <label>Low Stock Alert Limit</label>
                    <input
                        type="number"
                        name="low_stock_limit"
                        min="0"
                        value="<?= htmlspecialchars((string)($editProduct["low_stock_limit"] ?? 2)) ?>"
                        required
                    >
                </div>

            </div>

            <button type="submit" class="submit-btn">
                <?= $editProduct ? "Update Product" : "+ Add Product" ?>
            </button>

            <?php if ($editProduct): ?>
                <a href="products.php" class="cancel-btn">
                    Cancel Edit
                </a>
            <?php endif; ?>

        </form>
    </div>

    <div class="panel">

        <h2>Product Inventory (<?= count($products) ?>)</h2>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Purchase Price</th>
                        <th>Selling Price</th>
                        <th>Stock</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($products): ?>

                        <?php foreach ($products as $product): ?>

                            <tr class="<?= (int)$product["is_active"] === 0 ? "inactive-row" : "" ?>">

                                <td>
                                    <?= htmlspecialchars($product["sku"] ?? "-") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($product["name"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($product["category_name"] ?? "Uncategorized") ?>
                                </td>

                                <td>
                                    <?= money($product["purchase_price"]) ?>
                                </td>

                                <td>
                                    <?= money($product["selling_price"]) ?>
                                </td>

                                <td class="<?= $product["quantity"] <= $product["low_stock_limit"] ? "low" : "stock" ?>">
                                    <?= (int)$product["quantity"] ?>
                                </td>

                                <td>
                                    <?php if ((int)$product["is_active"] === 1): ?>
                                        <span class="status-badge active-badge">ACTIVE</span>
                                    <?php else: ?>
                                        <span class="status-badge inactive-badge">INACTIVE</span>
                                    <?php endif; ?>
                                </td>

                                <td class="action-cell">

                                    <a
                                        href="products.php?edit=<?= (int)$product["id"] ?>"
                                        class="action-btn edit-btn"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        class="status-form"
                                        onsubmit="return confirm('<?= (int)$product["is_active"] === 1 ? "Deactivate" : "Activate" ?> this product?');"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="toggle_product_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?= (int)$product["id"] ?>"
                                        >

                                        <?php if ((int)$product["is_active"] === 1): ?>
                                            <button type="submit" class="status-btn deactivate-btn">
                                                <i class="fa-solid fa-ban"></i>
                                                Deactivate
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" class="status-btn activate-btn">
                                                <i class="fa-solid fa-check"></i>
                                                Activate
                                            </button>
                                        <?php endif; ?>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty">
                                No products added yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>
    </div>

</main>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

<script>

function toggleCategoryBox() {
    const box = document.getElementById("categoryBox");

    box.classList.toggle("active");

    if (box.classList.contains("active")) {
        document.getElementById("newCategoryName").focus();
    }
}

async function createCategory() {

    const nameInput = document.getElementById("newCategoryName");
    const message = document.getElementById("categoryMessage");
    const saveButton = document.getElementById("saveCategoryBtn");
    const categorySelect = document.getElementById("categorySelect");

    const categoryName = nameInput.value.trim();

    if (categoryName === "") {
        message.style.color = "#ff9999";
        message.textContent = "Please enter category name.";
        return;
    }

    saveButton.disabled = true;
    saveButton.textContent = "Saving...";

    const formData = new URLSearchParams();

    formData.append("action", "create_category");
    formData.append("category_name", categoryName);
    formData.append(
        "csrf_token",
        <?= json_encode($_SESSION["csrf_token"]) ?>
    );

    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: formData.toString()
        });

        const result = await response.json();

        if (!result.success) {
            message.style.color = "#ff9999";
            message.textContent = result.message;
            return;
        }

        const option = document.createElement("option");
        option.value = result.id;
        option.textContent = result.name;

        categorySelect.appendChild(option);
        categorySelect.value = result.id;

        nameInput.value = "";

        message.style.color = "#79d5a7";
        message.textContent = result.message;

    } catch (error) {
        message.style.color = "#ff9999";
        message.textContent = "Something went wrong. Please try again.";
    } finally {
        saveButton.disabled = false;
        saveButton.textContent = "Save Category";
    }
}

</script>

</body>
</html>
