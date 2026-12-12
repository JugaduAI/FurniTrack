<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("staff");

$staffId = (int)$_SESSION["user_id"];

$pageTitle = "Inventory";

$search = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");
$stockFilter = $_GET["stock"] ?? "all";

$allowedFilters = ["all", "available", "low", "out"];
if (!in_array($stockFilter, $allowedFilters, true)) {
    $stockFilter = "all";
}

// Summary
$totalProducts = $conn->query("
    SELECT COUNT(*) FROM products
")->fetchColumn();

$totalStock = $conn->query("
    SELECT COALESCE(SUM(quantity), 0) FROM products
")->fetchColumn();

$lowStock = $conn->query("
    SELECT COUNT(*)
    FROM products
    WHERE quantity > 0
    AND quantity <= low_stock_limit
")->fetchColumn();

$outOfStock = $conn->query("
    SELECT COUNT(*)
    FROM products
    WHERE quantity <= 0
")->fetchColumn();

// Categories
$categories = $conn->query("
    SELECT id, name
    FROM categories
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Products query
$sql = "
    SELECT
        p.id,
        p.sku,
        p.name,
        p.material,
        p.colour,
        p.dimensions,
        p.quantity,
        p.low_stock_limit,
        c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            p.name ILIKE :name
            OR p.sku ILIKE :sku
            OR p.material ILIKE :material
            OR p.colour ILIKE :colour
        )
    ";

    $params["name"] = "%$search%";
    $params["sku"] = "%$search%";
    $params["material"] = "%$search%";
    $params["colour"] = "%$search%";
}

if ($category !== "" && ctype_digit($category)) {
    $sql .= " AND p.category_id = :category";
    $params["category"] = (int)$category;
}

if ($stockFilter === "available") {
    $sql .= " AND p.quantity > p.low_stock_limit";
} elseif ($stockFilter === "low") {
    $sql .= " AND p.quantity > 0 AND p.quantity <= p.low_stock_limit";
} elseif ($stockFilter === "out") {
    $sql .= " AND p.quantity <= 0";
}

$sql .= " ORDER BY p.name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . "/includes/layout.php";
?>

<style>
.inventory-container {
    padding: 24px;
    color: #f1f3f2;
}

.inventory-container .inventory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    gap: 15px;
    flex-wrap: wrap;
}

.inventory-container .inventory-heading h2 {
    color: #f1f3f2;
    font-size: 24px;
    margin: 0;
}

.inventory-container .inventory-heading p {
    color: #899391;
    font-size: 13px;
    margin-top: 6px;
}

.inventory-container .inventory-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.inventory-container .inventory-stat {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 20px;
    transition: 0.2s ease;
}

.inventory-container .inventory-stat:hover {
    border-color: #c9a46a70;
    transform: translateY(-2px);
}

.inventory-container .inventory-stat span {
    color: #929c98;
    font-size: 13px;
}

.inventory-container .inventory-stat h3 {
    color: #f1f3f2;
    font-size: 25px;
    margin: 10px 0 0;
}

.inventory-container .inventory-stat.total {
    border-left: 3px solid #c9a46a;
}

.inventory-container .inventory-stat.available {
    border-left: 3px solid #55c99a;
}

.inventory-container .inventory-stat.low {
    border-left: 3px solid #e6c16d;
}

.inventory-container .inventory-stat.out {
    border-left: 3px solid #ef8888;
}

.inventory-container .inventory-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    overflow: hidden;
}

.inventory-container .inventory-toolbar {
    padding: 18px;
    border-bottom: 1px solid #293331;
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.inventory-container .inventory-toolbar input,
.inventory-container .inventory-toolbar select {
    background: #0b0f10;
    border: 1px solid #303d38;
    color: #f1f3f2;
    padding: 11px 13px;
    border-radius: 7px;
    outline: none;
    font-size: 13px;
}

.inventory-container .inventory-toolbar input:focus,
.inventory-container .inventory-toolbar select:focus {
    border-color: #c9a46a;
}

.inventory-container .inventory-toolbar input {
    flex: 1;
    min-width: 200px;
}

.inventory-container .inventory-toolbar select {
    min-width: 150px;
}

.inventory-container .inventory-toolbar button {
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    padding: 11px 20px;
    border-radius: 7px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.2s ease;
}

.inventory-container .inventory-toolbar button:hover {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}

.inventory-container .inventory-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.inventory-container .inventory-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.inventory-container .inventory-table th {
    text-align: left;
    padding: 15px;
    color: #87918d;
    background: #131a1a;
    border-bottom: 1px solid #293331;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.inventory-container .inventory-table td {
    padding: 15px;
    color: #f1f3f2;
    border-bottom: 1px solid #222b29;
    font-size: 13px;
}

.inventory-container .inventory-table tbody tr:hover {
    background: #1b2422;
}

.inventory-container .product-name {
    color: #f1f3f2;
    font-weight: 600;
}

.inventory-container .product-sku {
    color: #78817e;
    font-size: 11px;
    margin-top: 5px;
}

.inventory-container .stock-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.inventory-container .stock-available {
    color: #65d5a0;
    background: #1b4935;
}

.inventory-container .stock-low {
    color: #e6c16d;
    background: #4b3d1d;
}

.inventory-container .stock-out {
    color: #f18c8c;
    background: #4a2424;
}

.inventory-container .stock-number {
    font-weight: 700;
    color: #f1f3f2;
}

.inventory-container .empty-state {
    padding: 45px 20px;
    text-align: center;
    color: #899391;
}

.inventory-container .empty-state i {
    font-size: 32px;
    margin-bottom: 12px;
    color: #c9a46a;
}

.inventory-container .empty-state h3 {
    color: #f1f3f2;
    margin-bottom: 8px;
}

@media (max-width: 1000px) {
    .inventory-container .inventory-stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 600px) {
    .inventory-container {
        padding: 15px;
    }

    .inventory-container .inventory-stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .inventory-container .inventory-stat {
        padding: 14px;
    }

    .inventory-container .inventory-stat h3 {
        font-size: 21px;
    }

    .inventory-container .inventory-toolbar input,
    .inventory-container .inventory-toolbar select,
    .inventory-container .inventory-toolbar button {
        width: 100%;
    }
}
</style>

<div class="inventory-container">

    <div class="inventory-heading">
        <div>
            <h2>Inventory</h2>
            <p>View product availability and current stock levels.</p>
        </div>
    </div>

    <div class="inventory-stats">

        <div class="inventory-stat total">
            <span>Total Products</span>
            <h3><?= number_format((int)$totalProducts) ?></h3>
        </div>

        <div class="inventory-stat available">
            <span>Total Stock Quantity</span>
            <h3><?= number_format((float)$totalStock, 2) ?></h3>
        </div>

        <div class="inventory-stat low">
            <span>Low Stock Products</span>
            <h3><?= number_format((int)$lowStock) ?></h3>
        </div>

        <div class="inventory-stat out">
            <span>Out of Stock</span>
            <h3><?= number_format((int)$outOfStock) ?></h3>
        </div>

    </div>

    <div class="inventory-card">

        <form method="GET" class="inventory-toolbar">

            <input
                type="text"
                name="search"
                placeholder="Search product, SKU, material..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="category">
                <option value="">All Categories</option>

                <?php foreach ($categories as $cat): ?>
                    <option
                        value="<?= (int)$cat["id"] ?>"
                        <?= $category == $cat["id"] ? "selected" : "" ?>
                    >
                        <?= htmlspecialchars($cat["name"]) ?>
                    </option>
                <?php endforeach; ?>

            </select>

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

            <button type="submit">
                <i class="fas fa-search"></i> Search
            </button>

        </form>

        <div class="inventory-table-wrapper">

            <table class="inventory-table">

                <thead>
                    <tr>
                        <th>PRODUCT</th>
                        <th>CATEGORY</th>
                        <th>MATERIAL</th>
                        <th>COLOUR</th>
                        <th>DIMENSIONS</th>
                        <th>AVAILABLE STOCK</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($products)): ?>

                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="fas fa-box-open"></i>
                                    <h3>No Products Found</h3>
                                    <p>Try changing your search or filters.</p>
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($products as $product): ?>

                            <?php
                            $quantity = (float)$product["quantity"];
                            $limit = (float)$product["low_stock_limit"];

                            if ($quantity <= 0) {
                                $status = "Out of Stock";
                                $statusClass = "stock-out";
                            } elseif ($quantity <= $limit) {
                                $status = "Low Stock";
                                $statusClass = "stock-low";
                            } else {
                                $status = "Available";
                                $statusClass = "stock-available";
                            }
                            ?>

                            <tr>

                                <td>
                                    <div class="product-name">
                                        <?= htmlspecialchars($product["name"]) ?>
                                    </div>

                                    <div class="product-sku">
                                        <?= htmlspecialchars($product["sku"]) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= htmlspecialchars($product["category_name"] ?? "Uncategorized") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($product["material"] ?? "-") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($product["colour"] ?? "-") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($product["dimensions"] ?? "-") ?>
                                </td>

                                <td>
                                    <span class="stock-number">
                                        <?= number_format($quantity, 2) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="stock-badge <?= $statusClass ?>">
                                        <?= $status ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>
