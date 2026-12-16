<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

$search = trim($_GET["search"] ?? "");
$type = $_GET["type"] ?? "all";
$fromDate = $_GET["from"] ?? "";
$toDate = $_GET["to"] ?? "";

// Stock Movement Query

$sql = "
    SELECT
        sm.id,
        sm.product_id,
        sm.movement_type,
        sm.quantity,
        sm.reference_id,
        sm.reason,
        sm.created_at,
        p.name AS product_name,
        p.sku
    FROM stock_movements sm
    LEFT JOIN products p ON sm.product_id = p.id
    WHERE 1=1
";

$params = [];

if ($search !== "") {

    $sql .= " AND (p.name ILIKE ? OR p.sku ILIKE ? OR sm.reason ILIKE ?)";

    $term = "%" . $search . "%";

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if (in_array($type, ["purchase", "sale", "adjustment", "return"], true)) {

    $sql .= " AND sm.movement_type = ?";

    $params[] = $type;
}

if ($fromDate !== "") {

    $sql .= " AND DATE(sm.created_at) >= ?";

    $params[] = $fromDate;
}

if ($toDate !== "") {

    $sql .= " AND DATE(sm.created_at) <= ?";

    $params[] = $toDate;
}

$sql .= " ORDER BY sm.created_at DESC, sm.id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$movements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Movement Statistics

$summaryStmt = $conn->query("
    SELECT
        COUNT(*) AS total_movements,
        SUM(CASE WHEN movement_type = 'purchase' THEN 1 ELSE 0 END) AS purchases,
        SUM(CASE WHEN movement_type = 'sale' THEN 1 ELSE 0 END) AS sales,
        SUM(CASE WHEN movement_type = 'adjustment' THEN 1 ELSE 0 END) AS adjustments
    FROM stock_movements
");

$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

// Movement Labels

function movementLabel($type) {

    $labels = [
        "purchase" => "Purchase",
        "sale" => "Sale",
        "adjustment" => "Adjustment",
        "return" => "Return"
    ];

    return $labels[$type] ?? ucfirst($type);
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$pageTitle = "Stock Movement History";
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Movement History | ELEV-IQ FurniTrack</title>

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
            gap: 15px;
            margin-bottom: 28px;
        }

        .page-heading h1 {
            font-size: 27px;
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
        }

        /* SECTION */

        .section {
            background: #12161e;
            border: 1px solid #252b36;
            border-radius: 11px;
            padding: 22px;
        }

        .section h2 {
            font-size: 18px;
            margin-bottom: 20px;
        }

        /* FILTERS */

        .filters {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 10px;
            margin-bottom: 22px;
        }

        input,
        select {
            width: 100%;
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

        .filter-btn {
            background: #d6ad60;
            color: #111;
            border: none;
            padding: 11px 18px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
        }

        /* TABLE */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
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

        /* MOVEMENT BADGES */

        .badge {
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            display: inline-block;
        }

        .purchase {
            background: rgba(34,197,94,0.12);
            color: #4ade80;
        }

        .sale {
            background: rgba(239,68,68,0.12);
            color: #f87171;
        }

        .adjustment {
            background: rgba(245,158,11,0.12);
            color: #fbbf24;
        }

        .return {
            background: rgba(59,130,246,0.12);
            color: #60a5fa;
        }

        /* QUANTITY */

        .quantity-positive {
            color: #4ade80;
        }

        .quantity-negative {
            color: #f87171;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #9298a5;
        }

        /* RESPONSIVE */

        @media(max-width: 1100px) {

            .filters {
                grid-template-columns: repeat(2, 1fr);
            }

            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 550px) {

            .page-content {
                padding: 17px;
            }

            .page-heading {
                flex-direction: column;
                align-items: flex-start;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .filters {
                grid-template-columns: 1fr;
            }

            .section {
                padding: 15px;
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
                <h1>Stock Movement History</h1>
                <p>Track every inventory movement in your showroom.</p>
            </div>

            <a href="inventory.php" class="back-btn">
                ← Inventory
            </a>

        </div>

        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat-card">
                <p>Total Movements</p>
                <h2><?= number_format((int)$summary["total_movements"]) ?></h2>
            </div>

            <div class="stat-card">
                <p>Purchase Entries</p>
                <h2><?= number_format((int)$summary["purchases"]) ?></h2>
            </div>

            <div class="stat-card">
                <p>Sales Entries</p>
                <h2><?= number_format((int)$summary["sales"]) ?></h2>
            </div>

            <div class="stat-card">
                <p>Manual Adjustments</p>
                <h2><?= number_format((int)$summary["adjustments"]) ?></h2>
            </div>

        </div>

        <!-- MOVEMENT RECORDS -->

        <div class="section">

            <h2>Movement Records</h2>

            <form method="GET" class="filters">

                <input
                    type="text"
                    name="search"
                    placeholder="Search product, SKU or reason..."
                    value="<?= h($search) ?>"
                >

                <select name="type">

                    <option value="all">
                        All Types
                    </option>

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
                    name="from"
                    value="<?= h($fromDate) ?>"
                    title="From date"
                >

                <input
                    type="date"
                    name="to"
                    value="<?= h($toDate) ?>"
                    title="To date"
                >

                <button type="submit" class="filter-btn">
                    Filter
                </button>

            </form>

            <!-- MOVEMENT TABLE -->

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Movement</th>
                            <th>Quantity Change</th>
                            <th>Reference ID</th>
                            <th>Reason</th>
                            <th>Date & Time</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($movements) > 0): ?>

                            <?php foreach ($movements as $movement): ?>

                                <?php
                                $movementType = $movement["movement_type"];

                                $badgeClass = in_array(
                                    $movementType,
                                    ["purchase", "sale", "adjustment", "return"],
                                    true
                                ) ? $movementType : "adjustment";

                                $movementQuantity = (float)$movement["quantity"];
                                ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= h($movement["product_name"] ?? "Deleted Product") ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= h($movement["sku"] ?? "-") ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= $badgeClass ?>">
                                            <?= h(movementLabel($movementType)) ?>
                                        </span>
                                    </td>

                                    <td class="<?= $movementQuantity < 0 ? "quantity-negative" : "quantity-positive" ?>">

                                        <?= $movementQuantity > 0 ? "+" : "" ?>

                                        <?= number_format($movementQuantity, 2) ?>

                                    </td>

                                    <td>
                                        <?= $movement["reference_id"] !== null
                                            ? h($movement["reference_id"])
                                            : "-" ?>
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
                                <td colspan="7" class="empty">
                                    No stock movement records found.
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
