<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

$search = trim($_GET["search"] ?? "");
$stockFilter = $_GET["stock"] ?? "all";

// Inventory Query

$sql = "
    SELECT
        p.id,
        p.sku,
        p.name,
        p.material,
        p.colour,
        p.dimensions,
        p.purchase_price,
        p.selling_price,
        p.quantity,
        p.low_stock_limit,
        c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE 1=1
";

$params = [];

if ($search !== "") {
    $sql .= " AND (p.name ILIKE ? OR p.sku ILIKE ? OR c.name ILIKE ?)";

    $term = "%" . $search . "%";

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($stockFilter === "low") {
    $sql .= " AND p.quantity > 0 AND p.quantity <= p.low_stock_limit";
} elseif ($stockFilter === "out") {
    $sql .= " AND p.quantity <= 0";
} elseif ($stockFilter === "available") {
    $sql .= " AND p.quantity > p.low_stock_limit";
}

$sql .= " ORDER BY p.name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Inventory Statistics

$totalProducts = (int)$conn->query("
    SELECT COUNT(*) FROM products
")->fetchColumn();

$lowStock = (int)$conn->query("
    SELECT COUNT(*) FROM products
    WHERE quantity > 0 AND quantity <= low_stock_limit
")->fetchColumn();

$outOfStock = (int)$conn->query("
    SELECT COUNT(*) FROM products
    WHERE quantity <= 0
")->fetchColumn();

$totalStock = (float)$conn->query("
    SELECT COALESCE(SUM(quantity), 0)
    FROM products
")->fetchColumn();

$totalStockValue = (float)$conn->query("
    SELECT COALESCE(SUM(quantity * purchase_price), 0)
    FROM products
")->fetchColumn();

// Recent Stock Movements

$movementStmt = $conn->query("
    SELECT
        sm.*,
        p.name AS product_name,
        p.sku
    FROM stock_movements sm
    LEFT JOIN products p ON sm.product_id = p.id
    ORDER BY sm.id DESC
    LIMIT 10
");

$movements = $movementStmt->fetchAll(PDO::FETCH_ASSOC);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$pageTitle = "Inventory Management";
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory Management | ELEV-IQ FurniTrack</title>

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
            max-width: 1450px;
            margin: auto;
        }

        /* PAGE HEADER */

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
            gap: 15px;
            flex-wrap: wrap;
        }

        .page-heading h1 {
            font-size: 27px;
        }

        .page-heading p {
            color: #9298a5;
            font-size: 13px;
            margin-top: 7px;
        }

        /* STATISTICS */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #12161e;
            border: 1px solid #252b36;
            padding: 22px;
            border-radius: 11px;
        }

        .stat-card p {
            color: #9298a5;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 25px;
            color: #e4bd72;
            overflow-wrap: anywhere;
        }

        .stat-card small {
            color: #858c99;
            display: block;
            margin-top: 8px;
        }

        /* SECTIONS */

        .section {
            background: #12161e;
            border: 1px solid #252b36;
            border-radius: 11px;
            padding: 22px;
            margin-bottom: 24px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 15px;
        }

        .section-header h2 {
            font-size: 18px;
        }

        /* FILTERS */

        .filters {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        input,
        select {
            background: #090d14;
            border: 1px solid #303846;
            color: #fff;
            padding: 11px 13px;
            border-radius: 7px;
            outline: none;
        }

        input:focus,
        select:focus {
            border-color: #d6ad60;
        }

        .search-input {
            min-width: 230px;
            flex: 1;
        }

        .filter-btn {
            background: #d6ad60;
            color: #111;
            border: none;
            padding: 11px 18px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
        }

        /* TABLES */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th {
            color: #d6ad60;
            font-size: 12px;
            text-align: left;
            padding: 14px 12px;
            border-bottom: 1px solid #303846;
            white-space: nowrap;
        }

        td {
            padding: 15px 12px;
            border-bottom: 1px solid #252b36;
            font-size: 13px;
            color: #d2d5dc;
        }

        td strong {
            color: #fff;
        }

        td small {
            color: #858c99;
            display: inline-block;
            margin-top: 5px;
        }

        /* STOCK BADGES */

        .badge {
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            display: inline-block;
        }

        .badge-good {
            background: rgba(34,197,94,0.12);
            color: #4ade80;
        }

        .badge-low {
            background: rgba(245,158,11,0.12);
            color: #fbbf24;
        }

        .badge-out {
            background: rgba(239,68,68,0.12);
            color: #f87171;
        }

        /* MOVEMENT COLORS */

        .movement-purchase {
            color: #4ade80;
        }

        .movement-sale {
            color: #f87171;
        }

        .movement-adjustment {
            color: #fbbf24;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #9298a5;
        }

        /* RESPONSIVE */

        @media(max-width: 1100px) {

            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 550px) {

            .page-content {
                padding: 18px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card h2 {
                font-size: 19px;
            }

            .section {
                padding: 15px;
            }

            .filters {
                flex-direction: column;
            }

            .search-input {
                min-width: 0;
                width: 100%;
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
                <h1>Inventory Management</h1>
                <p>Monitor product stock and stock movements.</p>
            </div>

        </div>

        <!-- INVENTORY STATISTICS -->

        <div class="stats">

            <div class="stat-card">
                <p>Total Products</p>
                <h2><?= number_format($totalProducts) ?></h2>
                <small>Products in catalogue</small>
            </div>

            <div class="stat-card">
                <p>Available Stock</p>
                <h2><?= number_format($totalStock, 2) ?></h2>
                <small>Total units in inventory</small>
            </div>

            <div class="stat-card">
                <p>Low Stock</p>
                <h2><?= number_format($lowStock) ?></h2>
                <small>Products below stock limit</small>
            </div>

            <div class="stat-card">
                <p>Out of Stock</p>
                <h2><?= number_format($outOfStock) ?></h2>
                <small>Products unavailable</small>
            </div>

        </div>

        <!-- CURRENT INVENTORY -->

        <div class="section">

            <div class="section-header">
                <h2>Current Inventory</h2>
            </div>

            <form method="GET" class="filters">

                <input
                    type="text"
                    name="search"
                    class="search-input"
                    placeholder="Search product, SKU or category..."
                    value="<?= h($search) ?>"
                >

                <select name="stock">

                    <option value="all" <?= $stockFilter === "all" ? "selected" : "" ?>>
                        All Stock
                    </option>

                    <option value="available" <?= $stockFilter === "available" ? "selected" : "" ?>>
                        Available
                    </option>

                    <option value="low" <?= $stockFilter === "low" ? "selected" : "" ?>>
                        Low Stock
                    </option>

                    <option value="out" <?= $stockFilter === "out" ? "selected" : "" ?>>
                        Out of Stock
                    </option>

                </select>

                <button type="submit" class="filter-btn">
                    Apply Filter
                </button>

            </form>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Category</th>
                            <th>Material</th>
                            <th>Purchase Price</th>
                            <th>Selling Price</th>
                            <th>Quantity</th>
                            <th>Stock Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($products) > 0): ?>

                            <?php foreach ($products as $product): ?>

                                <?php
                                if ($product["quantity"] <= 0) {
                                    $status = "Out of Stock";
                                    $badge = "badge-out";
                                } elseif ($product["quantity"] <= $product["low_stock_limit"]) {
                                    $status = "Low Stock";
                                    $badge = "badge-low";
                                } else {
                                    $status = "Available";
                                    $badge = "badge-good";
                                }
                                ?>

                                <tr>

                                    <td>
                                        <strong><?= h($product["name"]) ?></strong>
                                        <br>
                                        <small><?= h($product["dimensions"] ?? "") ?></small>
                                    </td>

                                    <td>
                                        <?= h($product["sku"]) ?>
                                    </td>

                                    <td>
                                        <?= h($product["category_name"] ?? "-") ?>
                                    </td>

                                    <td>
                                        <?= h($product["material"] ?? "-") ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float)$product["purchase_price"], 2) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float)$product["selling_price"], 2) ?>
                                    </td>

                                    <td>
                                        <?= number_format((float)$product["quantity"], 2) ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= $badge ?>">
                                            <?= $status ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8" class="empty">
                                    No products found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- RECENT STOCK MOVEMENTS -->

        <div class="section">

            <div class="section-header">
                <h2>Recent Stock Movements</h2>
            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Movement Type</th>
                            <th>Quantity</th>
                            <th>Reason</th>
                            <th>Date</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($movements) > 0): ?>

                            <?php foreach ($movements as $movement): ?>

                                <?php
                                $type = $movement["movement_type"];
                                $movementClass = "movement-adjustment";

                                if ($type === "purchase") {
                                    $movementClass = "movement-purchase";
                                } elseif ($type === "sale") {
                                    $movementClass = "movement-sale";
                                }
                                ?>

                                <tr>

                                    <td>
                                        <?= h($movement["product_name"] ?? "Deleted Product") ?>
                                    </td>

                                    <td>
                                        <?= h($movement["sku"] ?? "-") ?>
                                    </td>

                                    <td class="<?= $movementClass ?>">
                                        <?= ucfirst(h($type)) ?>
                                    </td>

                                    <td>
                                        <?= number_format((float)$movement["quantity"], 2) ?>
                                    </td>

                                    <td>
                                        <?= h($movement["reason"] ?? "-") ?>
                                    </td>

                                    <td>
                                        <?= date("d M Y, h:i A", strtotime($movement["created_at"])) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="empty">
                                    No stock movements found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
