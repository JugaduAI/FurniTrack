<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("staff");

$pageTitle = "Stock History";

$search = trim($_GET["search"] ?? "");
$type = $_GET["type"] ?? "";
$fromDate = $_GET["from_date"] ?? "";
$toDate = $_GET["to_date"] ?? "";

$allowedTypes = ["purchase", "sale", "adjustment", "return"];

if (!in_array($type, $allowedTypes, true)) {
    $type = "";
}

// Summary
$totalMovements = $conn->query("
    SELECT COUNT(*) FROM stock_movements
")->fetchColumn();

$totalPurchases = $conn->query("
    SELECT COUNT(*)
    FROM stock_movements
    WHERE movement_type = 'purchase'
")->fetchColumn();

$totalSales = $conn->query("
    SELECT COUNT(*)
    FROM stock_movements
    WHERE movement_type = 'sale'
")->fetchColumn();

$totalAdjustments = $conn->query("
    SELECT COUNT(*)
    FROM stock_movements
    WHERE movement_type = 'adjustment'
")->fetchColumn();

// Main query
$sql = "
    SELECT
        sm.id,
        sm.movement_type,
        sm.quantity,
        sm.reference_id,
        sm.reason,
        sm.created_at,
        p.name AS product_name,
        p.sku
    FROM stock_movements sm
    LEFT JOIN products p ON p.id = sm.product_id
    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            p.name ILIKE :product_name
            OR p.sku ILIKE :product_sku
            OR sm.reason ILIKE :reason
        )
    ";

    $params["product_name"] = "%$search%";
    $params["product_sku"] = "%$search%";
    $params["reason"] = "%$search%";
}

if ($type !== "") {
    $sql .= " AND sm.movement_type = :movement_type";
    $params["movement_type"] = $type;
}

if ($fromDate !== "" && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $sql .= " AND DATE(sm.created_at) >= :from_date";
    $params["from_date"] = $fromDate;
}

if ($toDate !== "" && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $sql .= " AND DATE(sm.created_at) <= :to_date";
    $params["to_date"] = $toDate;
}

$sql .= " ORDER BY sm.id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$movements = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . "/includes/layout.php";
?>

<style>
.history-container {
    padding: 24px;
    background: #0b0f10;
    color: #f1f3f2;
}

.history-heading {
    margin-bottom: 24px;
}

.history-heading h2 {
    color: #f1f3f2;
    font-size: 24px;
    margin: 0;
}

.history-heading p {
    color: #899391;
    font-size: 13px;
    margin-top: 6px;
}

.history-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.history-stat {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 20px;
    transition: border-color 0.2s ease;
}

.history-stat:hover {
    border-color: #c9a46a70;
}

.history-stat span {
    color: #929c98;
    font-size: 13px;
}

.history-stat h3 {
    color: #f1f3f2;
    font-size: 25px;
    margin: 10px 0 0;
}

.history-stat.total {
    border-left: 3px solid #c9a46a;
}

.history-stat.purchase {
    border-left: 3px solid #55c99a;
}

.history-stat.sale {
    border-left: 3px solid #d4b47c;
}

.history-stat.adjustment {
    border-left: 3px solid #e6c16d;
}

.history-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    overflow: hidden;
}

.history-toolbar {
    padding: 18px;
    border-bottom: 1px solid #25302e;
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.history-toolbar input,
.history-toolbar select {
    background: #0b0f10;
    border: 1px solid #303d38;
    color: #f1f3f2;
    padding: 11px 13px;
    border-radius: 7px;
    outline: none;
    font-size: 13px;
}

.history-toolbar input:focus,
.history-toolbar select:focus {
    border-color: #c9a46a;
}

.history-toolbar input {
    flex: 1;
    min-width: 160px;
}

.history-toolbar select {
    min-width: 145px;
}

.history-toolbar input::placeholder {
    color: #78817e;
}

.history-toolbar button {
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    padding: 11px 20px;
    border-radius: 7px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.2s ease;
}

.history-toolbar button:hover {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}

.history-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.history-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.history-table th {
    text-align: left;
    padding: 15px;
    color: #87918d;
    background: #0b0f10;
    border-bottom: 1px solid #293331;
    font-size: 12px;
    white-space: nowrap;
}

.history-table td {
    padding: 15px;
    color: #f1f3f2;
    border-top: 1px solid #222b29;
    font-size: 13px;
}

.history-table tbody tr:hover {
    background: #1b2422;
}

.history-product {
    color: #f1f3f2;
    font-weight: 600;
}

.history-sku {
    color: #899391;
    font-size: 11px;
    margin-top: 5px;
}

.movement-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    text-transform: capitalize;
}

.badge-purchase {
    color: #65d5a0;
    background: #1b4935;
}

.badge-sale {
    color: #d4b47c;
    background: #3b3020;
}

.badge-adjustment {
    color: #e6c16d;
    background: #4b3d1d;
}

.badge-return {
    color: #d4b47c;
    background: #3b3020;
}

.quantity-positive {
    color: #55c99a;
    font-weight: 700;
}

.quantity-negative {
    color: #ef8888;
    font-weight: 700;
}

.quantity-neutral {
    color: #e6c16d;
    font-weight: 700;
}

.empty-state {
    padding: 45px 20px;
    text-align: center;
    color: #899391;
}

.empty-state i {
    font-size: 32px;
    color: #c9a46a;
    margin-bottom: 12px;
}

.empty-state h3 {
    color: #f1f3f2;
    margin-bottom: 8px;
}

.empty-state p {
    color: #899391;
}

@media (max-width: 1000px) {
    .history-stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 600px) {
    .history-container {
        padding: 15px;
    }

    .history-stats {
        gap: 10px;
    }

    .history-stat {
        padding: 14px;
    }

    .history-stat h3 {
        font-size: 21px;
    }

    .history-toolbar input,
    .history-toolbar select,
    .history-toolbar button {
        width: 100%;
    }
}
</style>

<div class="history-container">

    <div class="history-heading">
        <h2>Stock History</h2>
        <p>Track all inventory movements and stock changes.</p>
    </div>

    <div class="history-stats">

        <div class="history-stat total">
            <span>Total Movements</span>
            <h3><?= number_format((int)$totalMovements) ?></h3>
        </div>

        <div class="history-stat purchase">
            <span>Purchases</span>
            <h3><?= number_format((int)$totalPurchases) ?></h3>
        </div>

        <div class="history-stat sale">
            <span>Sales</span>
            <h3><?= number_format((int)$totalSales) ?></h3>
        </div>

        <div class="history-stat adjustment">
            <span>Adjustments</span>
            <h3><?= number_format((int)$totalAdjustments) ?></h3>
        </div>

    </div>

    <div class="history-card">

        <form method="GET" class="history-toolbar">

            <input
                type="text"
                name="search"
                placeholder="Search product, SKU, reason..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="type">
                <option value="">All Movements</option>

                <option value="purchase" <?= $type === "purchase" ? "selected" : "" ?>>
                    Purchase
                </option>

                <option value="sale" <?= $type === "sale" ? "selected" : "" ?>>
                    Sale
                </option>

                <option value="adjustment" <?= $type === "adjustment" ? "selected" : "" ?>>
                    Adjustment
                </option>

                <option value="return" <?= $type === "return" ? "selected" : "" ?>>
                    Return
                </option>
            </select>

            <input
                type="date"
                name="from_date"
                value="<?= htmlspecialchars($fromDate) ?>"
            >

            <input
                type="date"
                name="to_date"
                value="<?= htmlspecialchars($toDate) ?>"
            >

            <button type="submit">
                <i class="fas fa-filter"></i> Filter
            </button>

        </form>

        <div class="history-table-wrapper">

            <table class="history-table">

                <thead>
                    <tr>
                        <th>PRODUCT</th>
                        <th>MOVEMENT</th>
                        <th>QUANTITY CHANGE</th>
                        <th>REFERENCE ID</th>
                        <th>REASON</th>
                        <th>DATE & TIME</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($movements)): ?>

                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="fas fa-history"></i>
                                    <h3>No Stock History Found</h3>
                                    <p>No inventory movements match your filters.</p>
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($movements as $movement): ?>

                            <?php
                            $quantity = (float)$movement["quantity"];

                            if ($quantity > 0) {
                                $quantityClass = "quantity-positive";
                                $quantityText = "+" . number_format($quantity, 2);
                            } elseif ($quantity < 0) {
                                $quantityClass = "quantity-negative";
                                $quantityText = number_format($quantity, 2);
                            } else {
                                $quantityClass = "quantity-neutral";
                                $quantityText = "0.00";
                            }

                            $movementType = $movement["movement_type"];

                            $badgeClass = "badge-" . $movementType;
                            ?>

                            <tr>

                                <td>
                                    <div class="history-product">
                                        <?= htmlspecialchars($movement["product_name"] ?? "Deleted Product") ?>
                                    </div>

                                    <div class="history-sku">
                                        <?= htmlspecialchars($movement["sku"] ?? "-") ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="movement-badge <?= htmlspecialchars($badgeClass) ?>">
                                        <?= htmlspecialchars(ucfirst($movementType)) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="<?= $quantityClass ?>">
                                        <?= $quantityText ?>
                                    </span>
                                </td>

                                <td>
                                    <?= $movement["reference_id"] !== null
                                        ? "#" . (int)$movement["reference_id"]
                                        : "-" ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($movement["reason"] ?? "-") ?>
                                </td>

                                <td>
                                    <?= date("d M Y, h:i A", strtotime($movement["created_at"])) ?>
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
