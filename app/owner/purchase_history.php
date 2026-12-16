<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireRole("owner");

$pageTitle = "Purchase History";

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$search = trim($_GET["search"] ?? "");
$from_date = $_GET["from_date"] ?? "";
$to_date = $_GET["to_date"] ?? "";

$sql = "
    SELECT
        p.id,
        p.total_amount,
        p.purchase_date,
        p.created_at,
        s.name AS supplier_name,
        s.phone AS supplier_phone,
        COUNT(pi.id) AS item_count,
        COALESCE(SUM(pi.quantity), 0) AS total_quantity
    FROM purchases p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    LEFT JOIN purchase_items pi ON p.id = pi.purchase_id
    WHERE 1=1
";

$params = [];

if ($search !== "") {
    $sql .= " AND (s.name ILIKE ? OR s.phone ILIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

if ($from_date !== "") {
    $sql .= " AND p.purchase_date >= ?";
    $params[] = $from_date;
}

if ($to_date !== "") {
    $sql .= " AND p.purchase_date <= ?";
    $params[] = $to_date;
}

$sql .= "
    GROUP BY p.id, s.id
    ORDER BY p.purchase_date DESC, p.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_purchases = count($purchases);
$total_amount = 0;
$total_items = 0;

foreach ($purchases as $purchase) {
    $total_amount += $purchase["total_amount"];
    $total_items += $purchase["total_quantity"];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase History | ELEV-IQ FurniTrack</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #090b10;
            color: #f5f5f5;
            min-height: 100vh;
        }

        .container {
            width: 100%;
            max-width: 1450px;
            margin: auto;
            padding: 35px 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }

        .page-title h1 {
            font-size: 27px;
            color: #ffffff;
            margin-bottom: 8px;
        }

        .page-title p {
            color: #9299a6;
            font-size: 13px;
        }

        .back-btn {
            text-decoration: none;
            color: #e8bd70;
            border: 1px solid #5b482a;
            padding: 11px 17px;
            border-radius: 8px;
            font-size: 13px;
            transition: 0.3s;
        }

        .back-btn:hover {
            background: #e8bd70;
            color: #111111;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #11151d;
            border: 1px solid #252b35;
            border-radius: 12px;
            padding: 22px;
        }

        .stat-card p {
            color: #9299a6;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            color: #e8bd70;
            font-size: 25px;
        }

        .filter-box {
            background: #11151d;
            border: 1px solid #252b35;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 22px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto auto;
            gap: 12px;
            align-items: end;
        }

        .form-group label {
            display: block;
            color: #b7bdc8;
            font-size: 12px;
            margin-bottom: 9px;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            background: #090d14;
            border: 1px solid #303744;
            border-radius: 7px;
            color: #ffffff;
            outline: none;
        }

        input[type="date"] {
            color-scheme: dark;
        }

        .form-group input:focus {
            border-color: #e8bd70;
        }

        .filter-btn {
            padding: 12px 20px;
            background: #e8bd70;
            color: #111111;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .reset-btn {
            padding: 12px 18px;
            background: #252b35;
            color: #ffffff;
            text-decoration: none;
            border-radius: 7px;
            font-size: 13px;
            text-align: center;
        }

        .table-box {
            background: #11151d;
            border: 1px solid #252b35;
            border-radius: 12px;
            overflow: hidden;
        }

        .table-header {
            padding: 20px;
            border-bottom: 1px solid #252b35;
        }

        .table-header h3 {
            font-size: 16px;
            color: #ffffff;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th {
            background: #171d27;
            color: #aeb5c1;
            font-size: 12px;
            font-weight: 500;
            text-align: left;
            padding: 16px 20px;
        }

        td {
            padding: 17px 20px;
            border-bottom: 1px solid #252b35;
            font-size: 13px;
            color: #e2e5ea;
        }

        tr:hover td {
            background: #151b25;
        }

        .purchase-id {
            color: #e8bd70;
            font-weight: bold;
        }

        .amount {
            color: #e8bd70;
            font-weight: bold;
        }

        .view-btn {
            display: inline-block;
            text-decoration: none;
            color: #e8bd70;
            border: 1px solid #69532f;
            padding: 8px 13px;
            border-radius: 6px;
            font-size: 12px;
            transition: 0.3s;
        }

        .view-btn:hover {
            background: #e8bd70;
            color: #111111;
        }

        .empty-state {
            text-align: center;
            padding: 55px 20px;
            color: #9299a6;
        }

        .empty-state h3 {
            color: #ffffff;
            margin-bottom: 10px;
        }

        @media (max-width: 900px) {
            .filter-form {
                grid-template-columns: 1fr 1fr;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 600px) {
            .container {
                width: 100%;
                padding: 22px 15px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="container">

    <div class="topbar">
        <div class="page-title">
            <h1>Purchase History</h1>
            <p>Track and manage all showroom purchases.</p>
        </div>

        <a href="purchases.php" class="back-btn">
            + New Purchase
        </a>
    </div>

    <div class="stats">

        <div class="stat-card">
            <p>Total Purchases</p>
            <h2><?= number_format($total_purchases) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Purchase Amount</p>
            <h2>₹<?= number_format($total_amount, 2) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Items Purchased</p>
            <h2><?= number_format($total_items) ?></h2>
        </div>

    </div>

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <div class="form-group">
                <label>Search Supplier</label>
                <input
                    type="text"
                    name="search"
                    placeholder="Supplier name or phone"
                    value="<?= htmlspecialchars($search) ?>"
                >
            </div>

            <div class="form-group">
                <label>From Date</label>
                <input
                    type="date"
                    name="from_date"
                    value="<?= htmlspecialchars($from_date) ?>"
                >
            </div>

            <div class="form-group">
                <label>To Date</label>
                <input
                    type="date"
                    name="to_date"
                    value="<?= htmlspecialchars($to_date) ?>"
                >
            </div>

            <button type="submit" class="filter-btn">
                Apply Filter
            </button>

            <a href="purchase_history.php" class="reset-btn">
                Reset
            </a>

        </form>

    </div>

    <div class="table-box">

        <div class="table-header">
            <h3>All Purchase Records</h3>
        </div>

        <div class="table-wrapper">

            <?php if (count($purchases) > 0): ?>

                <table>

                    <thead>
                        <tr>
                            <th>Purchase ID</th>
                            <th>Supplier</th>
                            <th>Purchase Date</th>
                            <th>Products</th>
                            <th>Total Quantity</th>
                            <th>Total Amount</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($purchases as $purchase): ?>

                            <tr>

                                <td class="purchase-id">
                                    #PUR-<?= str_pad($purchase["id"], 5, "0", STR_PAD_LEFT) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($purchase["supplier_name"] ?? "Unknown Supplier") ?>
                                </td>

                                <td>
                                    <?= date("d M Y", strtotime($purchase["purchase_date"])) ?>
                                </td>

                                <td>
                                    <?= number_format($purchase["item_count"]) ?>
                                </td>

                                <td>
                                    <?= number_format($purchase["total_quantity"]) ?>
                                </td>

                                <td class="amount">
                                    ₹<?= number_format($purchase["total_amount"], 2) ?>
                                </td>

                                <td>
                                    <a
                                        href="purchase_details.php?id=<?= (int)$purchase["id"] ?>"
                                        class="view-btn"
                                    >
                                        View Details
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">
                    <h3>No Purchases Found</h3>
                    <p>Purchase records will appear here once you add them.</p>
                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
