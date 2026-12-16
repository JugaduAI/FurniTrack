<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

$q = trim($_GET["q"] ?? "");
$from_date = $_GET["from_date"] ?? "";
$to_date = $_GET["to_date"] ?? "";

$where = [];
$params = [];

if ($q !== "") {
    $where[] = "(b.bill_number ILIKE ? OR c.name ILIKE ? OR c.phone ILIKE ?)";
    $search = "%$q%";

    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

if ($from_date !== "") {
    $where[] = "DATE(b.bill_date) >= ?";
    $params[] = $from_date;
}

if ($to_date !== "") {
    $where[] = "DATE(b.bill_date) <= ?";
    $params[] = $to_date;
}

$sql = "
    SELECT
        b.id,
        b.bill_number,
        b.original_total,
        b.discount,
        b.settlement_amount,
        b.total_received,
        b.balance,
        b.status,
        b.bill_date,
        c.name AS customer_name,
        c.phone AS customer_phone
    FROM bills b
    LEFT JOIN customers c ON b.customer_id = c.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY b.bill_date DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$bills = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary Statistics

$total_bills = count($bills);
$total_business = 0;
$total_received = 0;
$total_pending = 0;

foreach ($bills as $bill) {
    $total_business += (float)$bill["settlement_amount"];
    $total_received += (float)$bill["total_received"];
    $total_pending += (float)$bill["balance"];
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$pageTitle = "Sales & Bill History";
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales & Bills | ELEV-IQ FurniTrack</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #0b0d10;
            color: #f1f1f1;
        }

        .page-content {
            padding: 30px;
            width: 100%;
        }

        .container {
            max-width: 1400px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        .page-heading h1 {
            font-size: 27px;
            color: #d9b46a;
            margin-bottom: 7px;
        }

        .page-heading p {
            color: #888;
            font-size: 13px;
        }

        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 11px 17px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            border: none;
            cursor: pointer;
        }

        .gold-btn {
            background: #d9b46a;
            color: #111;
        }

        .dark-btn {
            background: #20242b;
            color: #ddd;
            border: 1px solid #343a43;
        }

        /* STATISTICS */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #14181e;
            border: 1px solid #272c34;
            padding: 20px;
            border-radius: 11px;
        }

        .stat-card p {
            color: #9299a3;
            font-size: 12px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 23px;
            color: #e5c17b;
            overflow-wrap: anywhere;
        }

        /* FILTERS */

        .filter-box {
            background: #14181e;
            border: 1px solid #272c34;
            border-radius: 11px;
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
            color: #aeb4bd;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            background: #0d1015;
            border: 1px solid #303640;
            border-radius: 7px;
            color: white;
            outline: none;
        }

        .form-group input:focus {
            border-color: #d9b46a;
        }

        .filter-btn {
            padding: 12px 20px;
            background: #d9b46a;
            color: #111;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .reset-btn {
            padding: 12px 17px;
            background: #252a32;
            color: #ddd;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            text-align: center;
        }

        /* TABLE */

        .table-box {
            background: #14181e;
            border: 1px solid #272c34;
            border-radius: 11px;
            overflow: hidden;
        }

        .table-header {
            padding: 20px;
            border-bottom: 1px solid #272c34;
        }

        .table-header h3 {
            color: #e4c17c;
            font-size: 16px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
        }

        th {
            text-align: left;
            padding: 15px;
            color: #999;
            font-size: 11px;
            text-transform: uppercase;
            background: #191e25;
            white-space: nowrap;
        }

        td {
            padding: 16px 15px;
            border-bottom: 1px solid #272c34;
            font-size: 13px;
            color: #ddd;
        }

        tr:hover {
            background: #1b2028;
        }

        .bill-number {
            color: #e3bd75;
            font-weight: bold;
        }

        .customer-name {
            color: #fff;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .customer-phone {
            color: #858d98;
            font-size: 11px;
        }

        .received-amount {
            color: #5ce0a0;
        }

        .pending-amount {
            color: #ff8585;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .status-settled {
            background: #123d2b;
            color: #5ce0a0;
        }

        .status-partial {
            background: #493719;
            color: #f2c46e;
        }

        .status-unpaid {
            background: #492222;
            color: #ff8585;
        }

        .view-btn {
            display: inline-block;
            padding: 8px 13px;
            background: #d9b46a;
            color: #111;
            text-decoration: none;
            border-radius: 6px;
            font-size: 11px;
            font-weight: bold;
        }

        .empty {
            text-align: center;
            padding: 45px 20px;
            color: #888;
        }

        /* RESPONSIVE */

        @media(max-width: 1100px) {

            .filter-form {
                grid-template-columns: 1fr 1fr;
            }

        }

        @media(max-width: 900px) {

            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 550px) {

            .page-content {
                padding: 15px;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card h2 {
                font-size: 18px;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            .page-heading h1 {
                font-size: 22px;
            }

        }
    </style>

</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="page-content">

    <div class="container">

        <!-- PAGE HEADING -->

        <div class="page-heading">

            <div>
                <h1>Sales & Bill History</h1>
                <p>Manage showroom sales, bills and customer payments.</p>
            </div>

            <div class="header-actions">

                <a href="billing.php" class="btn gold-btn">
                    + Create New Bill
                </a>

            </div>

        </div>

        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat-card">
                <p>Total Bills</p>
                <h2><?= number_format($total_bills) ?></h2>
            </div>

            <div class="stat-card">
                <p>Total Business</p>
                <h2>₹<?= number_format($total_business, 2) ?></h2>
            </div>

            <div class="stat-card">
                <p>Amount Received</p>
                <h2>₹<?= number_format($total_received, 2) ?></h2>
            </div>

            <div class="stat-card">
                <p>Pending Amount</p>
                <h2>₹<?= number_format($total_pending, 2) ?></h2>
            </div>

        </div>

        <!-- SEARCH FILTER -->

        <div class="filter-box">

            <form method="GET" class="filter-form">

                <div class="form-group">

                    <label>Search Bill / Customer</label>

                    <input
                        type="text"
                        name="q"
                        placeholder="Enter bill number, customer name or phone"
                        value="<?= h($q) ?>"
                    >

                </div>

                <div class="form-group">

                    <label>From Date</label>

                    <input
                        type="date"
                        name="from_date"
                        value="<?= h($from_date) ?>"
                    >

                </div>

                <div class="form-group">

                    <label>To Date</label>

                    <input
                        type="date"
                        name="to_date"
                        value="<?= h($to_date) ?>"
                    >

                </div>

                <button type="submit" class="filter-btn">
                    Search
                </button>

                <a href="bills.php" class="reset-btn">
                    Reset
                </a>

            </form>

        </div>

        <!-- SALES TABLE -->

        <div class="table-box">

            <div class="table-header">
                <h3>All Sales Records (<?= number_format($total_bills) ?>)</h3>
            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Bill Number</th>
                            <th>Customer</th>
                            <th>Date</th>
                            <th>Original Amount</th>
                            <th>Discount</th>
                            <th>Final Amount</th>
                            <th>Received</th>
                            <th>Pending</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($bills)): ?>

                            <tr>
                                <td colspan="10" class="empty">
                                    No bills found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($bills as $bill): ?>

                                <?php
                                $status_class = "status-unpaid";

                                if ($bill["status"] === "settled") {
                                    $status_class = "status-settled";
                                } elseif ($bill["status"] === "partial") {
                                    $status_class = "status-partial";
                                }
                                ?>

                                <tr>

                                    <td class="bill-number">
                                        <?= h($bill["bill_number"]) ?>
                                    </td>

                                    <td>

                                        <div class="customer-name">
                                            <?= h($bill["customer_name"] ?? "Walk-in Customer") ?>
                                        </div>

                                        <div class="customer-phone">
                                            <?= h($bill["customer_phone"] ?? "") ?>
                                        </div>

                                    </td>

                                    <td>
                                        <?= date("d M Y", strtotime($bill["bill_date"])) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float)$bill["original_total"], 2) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float)$bill["discount"], 2) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float)$bill["settlement_amount"], 2) ?>
                                    </td>

                                    <td class="received-amount">
                                        ₹<?= number_format((float)$bill["total_received"], 2) ?>
                                    </td>

                                    <td class="pending-amount">
                                        ₹<?= number_format((float)$bill["balance"], 2) ?>
                                    </td>

                                    <td>

                                        <span class="status <?= $status_class ?>">
                                            <?= strtoupper(h($bill["status"])) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <a
                                            href="bill_details.php?id=<?= (int)$bill["id"] ?>"
                                            class="view-btn"
                                        >
                                            View Bill
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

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
