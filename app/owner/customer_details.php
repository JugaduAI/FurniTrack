<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: customers.php");
    exit;
}

$customer_id = (int) $_GET["id"];

$stmt = $conn->prepare("
    SELECT *
    FROM customers
    WHERE id = ?
");

$stmt->execute([$customer_id]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    header("Location: customers.php");
    exit;
}

// Customer Statistics

$stats_stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_bills,
        COALESCE(SUM(settlement_amount), 0) AS total_business,
        COALESCE(SUM(total_received), 0) AS total_received,
        COALESCE(SUM(balance), 0) AS total_pending
    FROM bills
    WHERE customer_id = ?
");

$stats_stmt->execute([$customer_id]);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Customer Bill History

$bills_stmt = $conn->prepare("
    SELECT *
    FROM bills
    WHERE customer_id = ?
    ORDER BY bill_date DESC, id DESC
");

$bills_stmt->execute([$customer_id]);
$bills = $bills_stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Customer Profile";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Profile | <ELEV-IQ FurniTrack/title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #0b0d11;
            color: #f5f5f5;
        }

        .page-content {
            padding: 30px;
            width: 100%;
        }

        .container {
            max-width: 1250px;
            margin: auto;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .topbar h1 {
            font-size: 26px;
            color: #ffffff;
        }

        .topbar p {
            color: #9298a3;
            font-size: 13px;
            margin-top: 7px;
        }

        .back-btn {
            text-decoration: none;
            background: #1b2029;
            border: 1px solid #343b47;
            color: #ffffff;
            padding: 11px 18px;
            border-radius: 8px;
            font-size: 13px;
        }

        .back-btn:hover {
            background: #292f39;
        }

        .profile-card {
            background: #141820;
            border: 1px solid #292f39;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-bottom: 25px;
        }

        .avatar {
            width: 65px;
            height: 65px;
            border-radius: 15px;
            background: #c69b55;
            color: #111111;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            font-weight: bold;
        }

        .profile-header h2 {
            font-size: 21px;
            margin-bottom: 7px;
        }

        .profile-header span {
            color: #a5aab4;
            font-size: 13px;
        }

        .customer-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            border-top: 1px solid #292f39;
            padding-top: 22px;
        }

        .info-item label {
            display: block;
            color: #9298a3;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .info-item p {
            color: #ffffff;
            font-size: 14px;
            word-break: break-word;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #141820;
            border: 1px solid #292f39;
            border-radius: 12px;
            padding: 22px;
        }

        .stat-card p {
            color: #9298a3;
            font-size: 13px;
            margin-bottom: 13px;
        }

        .stat-card h3 {
            font-size: 23px;
            color: #ffffff;
        }

        .stat-card.business h3 {
            color: #d6ad69;
        }

        .stat-card.received h3 {
            color: #48c78e;
        }

        .stat-card.pending h3 {
            color: #f0a35a;
        }

        .section-card {
            background: #141820;
            border: 1px solid #292f39;
            border-radius: 14px;
            overflow: hidden;
        }

        .section-header {
            padding: 22px;
            border-bottom: 1px solid #292f39;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .section-header h2 {
            font-size: 18px;
        }

        .section-header span {
            color: #9298a3;
            font-size: 12px;
        }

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
            background: #191f29;
            color: #aeb5c0;
            text-align: left;
            padding: 15px 18px;
            font-size: 12px;
            font-weight: 600;
        }

        td {
            padding: 16px 18px;
            border-bottom: 1px solid #252b35;
            font-size: 13px;
            color: #e2e5e9;
        }

        tr:last-child td {
            border-bottom: none;
        }

        .bill-number {
            color: #d6ad69;
            font-weight: 600;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status.settled {
            background: rgba(72, 199, 142, 0.13);
            color: #48c78e;
        }

        .status.partial {
            background: rgba(240, 163, 90, 0.13);
            color: #f0a35a;
        }

        .status.unpaid {
            background: rgba(239, 83, 80, 0.13);
            color: #ef7774;
        }

        .view-btn {
            display: inline-block;
            text-decoration: none;
            background: rgba(214, 173, 105, 0.12);
            color: #d6ad69;
            border: 1px solid rgba(214, 173, 105, 0.3);
            padding: 8px 13px;
            border-radius: 6px;
            font-size: 12px;
        }

        .view-btn:hover {
            background: #d6ad69;
            color: #111111;
        }

        .empty-state {
            text-align: center;
            padding: 45px 20px;
            color: #9298a3;
            font-size: 14px;
        }

        @media (max-width: 1000px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .customer-info {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .page-content {
                padding: 20px 15px;
            }
        }

        @media (max-width: 550px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .customer-info {
                grid-template-columns: 1fr;
            }

            .profile-header h2 {
                font-size: 18px;
            }

            .topbar h1 {
                font-size: 22px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="page-content">

    <div class="container">

        <div class="topbar">

            <div>
                <h1>Customer Profile</h1>
                <p>Customer information and transaction history</p>
            </div>

            <a href="customers.php" class="back-btn">
                ← Back to Customers
            </a>

        </div>

        <!-- Customer Profile -->

        <div class="profile-card">

            <div class="profile-header">

                <div class="avatar">
                    <?= htmlspecialchars(strtoupper(substr($customer["name"], 0, 1))) ?>
                </div>

                <div>
                    <h2>
                        <?= htmlspecialchars($customer["name"]) ?>
                    </h2>

                    <span>
                        Customer ID: #<?= (int) $customer["id"] ?>
                    </span>
                </div>

            </div>

            <div class="customer-info">

                <div class="info-item">
                    <label>Phone Number</label>

                    <p>
                        <?= htmlspecialchars($customer["phone"] ?: "Not provided") ?>
                    </p>
                </div>

                <div class="info-item">
                    <label>Address</label>

                    <p>
                        <?= htmlspecialchars($customer["address"] ?: "Not provided") ?>
                    </p>
                </div>

                <div class="info-item">
                    <label>Customer Since</label>

                    <p>
                        <?= date("d M Y", strtotime($customer["created_at"])) ?>
                    </p>
                </div>

            </div>

        </div>

        <!-- Customer Statistics -->

        <div class="stats-grid">

            <div class="stat-card">
                <p>Total Bills</p>

                <h3>
                    <?= (int) $stats["total_bills"] ?>
                </h3>
            </div>

            <div class="stat-card business">
                <p>Total Business</p>

                <h3>
                    ₹<?= number_format((float) $stats["total_business"], 2) ?>
                </h3>
            </div>

            <div class="stat-card received">
                <p>Total Received</p>

                <h3>
                    ₹<?= number_format((float) $stats["total_received"], 2) ?>
                </h3>
            </div>

            <div class="stat-card pending">
                <p>Pending Balance</p>

                <h3>
                    ₹<?= number_format((float) $stats["total_pending"], 2) ?>
                </h3>
            </div>

        </div>

        <!-- Bill History -->

        <div class="section-card">

            <div class="section-header">

                <h2>Bill History</h2>

                <span>
                    <?= count($bills) ?> Transactions
                </span>

            </div>

            <?php if (count($bills) > 0): ?>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Bill Number</th>
                                <th>Bill Date</th>
                                <th>Original Amount</th>
                                <th>Final Amount</th>
                                <th>Received</th>
                                <th>Balance</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($bills as $bill): ?>

                                <?php
                                $status = strtolower($bill["status"]);
                                ?>

                                <tr>

                                    <td class="bill-number">
                                        <?= htmlspecialchars($bill["bill_number"]) ?>
                                    </td>

                                    <td>
                                        <?= date("d M Y", strtotime($bill["bill_date"])) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float) $bill["original_total"], 2) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float) $bill["settlement_amount"], 2) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float) $bill["total_received"], 2) ?>
                                    </td>

                                    <td>
                                        ₹<?= number_format((float) $bill["balance"], 2) ?>
                                    </td>

                                    <td>
                                        <span class="status <?= htmlspecialchars($status) ?>">
                                            <?= ucfirst(htmlspecialchars($status)) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            href="bill_details.php?id=<?= (int) $bill["id"] ?>"
                                            class="view-btn"
                                        >
                                            View Bill
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    No bills found for this customer.
                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
