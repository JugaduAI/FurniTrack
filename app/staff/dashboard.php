<?php

require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("staff");

$pageTitle = "Staff Dashboard";

$staffId = (int)($_SESSION["user_id"] ?? 0);

$stmt = $conn->prepare("
    SELECT COALESCE(SUM(settlement_amount) FILTER (WHERE bill_date >= CURRENT_DATE
        AND bill_date < CURRENT_DATE + INTERVAL '1 day'), 0) AS today_sales,
        COUNT(*) FILTER (WHERE bill_date >= CURRENT_DATE AND bill_date < CURRENT_DATE + INTERVAL '1 day') AS today_bills,
        COALESCE(SUM(balance) FILTER (WHERE balance > 0), 0) AS pending,
        (SELECT COUNT(*) FROM customers) AS customers
    FROM bills WHERE created_by = ?
");
$stmt->execute([$staffId]);
$summary = $stmt->fetch(PDO::FETCH_ASSOC);
$todaySales = (float)$summary['today_sales'];
$todayBills = (int)$summary['today_bills'];
$pendingPayments = (float)$summary['pending'];
$totalCustomers = (int)$summary['customers'];

// RECENT BILLS

$stmt = $conn->prepare("
    SELECT
        b.id,
        b.bill_number,
        b.settlement_amount,
        b.total_received,
        b.balance,
        b.status,
        b.bill_date,
        c.name AS customer_name
    FROM bills b
    LEFT JOIN customers c ON b.customer_id = c.id
    WHERE b.created_by = ?
    ORDER BY b.id DESC
    LIMIT 8
");

$stmt->execute([$staffId]);

$recentBills = $stmt->fetchAll(PDO::FETCH_ASSOC);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function formatMoney($amount) {
    return "₹" . number_format((float)$amount, 2);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title> ELEV-IQ FurniTrack| Staff Dashboard</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'"><noscript><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"></noscript>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: #0b0f10;
            color: #f1f3f2;
        }

        .dashboard-content {
            width: 100%;
            max-width: 1500px;
            padding: 30px;
            margin: 0 auto;
            flex: 1;
            color: #f1f3f2;
        }

        .welcome-section {
            margin-bottom: 28px;
        }

        .welcome-section h1 {
            color: #f1f3f2;
            font-size: 26px;
            margin-bottom: 8px;
        }

        .welcome-section p {
            color: #899391;
            font-size: 13px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 12px;
            padding: 22px;
            transition: 0.2s ease;
        }

        .stat-card:hover {
            border-color: #c9a46a70;
            transform: translateY(-3px);
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .stat-label {
            color: #929c98;
            font-size: 12px;
        }

        .stat-icon {
            width: 38px;
            height: 38px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1b2422;
            color: #d4b47c;
            font-size: 16px;
        }

        .stat-value {
            color: #f1f3f2;
            font-size: 25px;
            font-weight: 700;
        }

        .stat-description {
            color: #78817e;
            font-size: 11px;
            margin-top: 8px;
        }

        .section-title {
            color: #f1f3f2;
            font-size: 17px;
            margin-bottom: 18px;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 30px;
        }

        .action-card {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 18px;
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 10px;
            text-decoration: none;
            transition: 0.2s ease;
        }

        .action-card:hover {
            border-color: #c9a46a70;
            background: #1b2422;
            transform: translateY(-2px);
        }

        .action-icon {
            width: 42px;
            height: 42px;
            min-width: 42px;
            border-radius: 9px;
            background: #1b2422;
            color: #d4b47c;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
        }

        .action-text strong {
            display: block;
            color: #f1f3f2;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .action-text span {
            color: #899391;
            font-size: 11px;
        }

        .recent-panel {
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 12px;
            padding: 24px;
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .view-all {
            color: #d4b47c;
            font-size: 12px;
            text-decoration: none;
        }

        .view-all:hover {
            color: #f1f3f2;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .recent-panel table {
            width: 100%;
            min-width: 700px;
            border-collapse: collapse;
        }

        .recent-panel th {
            text-align: left;
            color: #87918d;
            font-size: 11px;
            font-weight: 500;
            padding: 13px 10px;
            border-bottom: 1px solid #293331;
        }

        .recent-panel td {
            color: #f1f3f2;
            padding: 15px 10px;
            font-size: 12px;
            border-bottom: 1px solid #222b29;
        }

        .recent-panel tbody tr:hover {
            background: #1b2422;
        }

        .bill-number {
            color: #d4b47c !important;
            font-weight: 600;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
        }

        .status.settled {
            background: #1b4935;
            color: #65d5a0;
        }

        .status.partial {
            background: #4b3d1d;
            color: #e6c16d;
        }

        .status.unpaid {
            background: #4a2424;
            color: #f18c8c;
        }

        .view-btn {
            display: inline-block;
            background: #1b2422;
            color: #e6e9e6;
            border: 1px solid #303d38;
            padding: 7px 11px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 11px;
            transition: 0.2s ease;
        }

        .view-btn:hover {
            background: #c9a46a;
            color: #111;
            border-color: #c9a46a;
        }

        .empty-state {
            text-align: center;
            color: #899391;
            padding: 30px;
            font-size: 13px;
        }

        @media(max-width: 1100px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 600px) {

            .dashboard-content {
                padding: 20px 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }

            .welcome-section h1 {
                font-size: 22px;
            }

            .recent-panel {
                padding: 16px;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<main class="dashboard-content">

    <!-- WELCOME -->

    <section class="welcome-section">

        <h1>
            Welcome, <?= e($_SESSION["name"] ?? "Staff") ?>!
        </h1>

        <p>
            Here's your showroom activity overview for today.
        </p>

    </section>

    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-top">

                <div class="stat-label">
                    Today's Sales
                </div>

                <div class="stat-icon">
                    <i class="fa-solid fa-indian-rupee-sign"></i>
                </div>

            </div>

            <div class="stat-value">
                <?= formatMoney($todaySales) ?>
            </div>

            <div class="stat-description">
                Total bill settlement value today
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">

                <div class="stat-label">
                    Today's Bills
                </div>

                <div class="stat-icon">
                    <i class="fa-solid fa-file-invoice"></i>
                </div>

            </div>

            <div class="stat-value">
                <?= number_format($todayBills) ?>
            </div>

            <div class="stat-description">
                Bills created by you today
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">

                <div class="stat-label">
                    Pending Payments
                </div>

                <div class="stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>

            </div>

            <div class="stat-value">
                <?= formatMoney($pendingPayments) ?>
            </div>

            <div class="stat-description">
                Outstanding amount on your bills
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">

                <div class="stat-label">
                    Total Customers
                </div>

                <div class="stat-icon">
                    <i class="fa-solid fa-users"></i>
                </div>

            </div>

            <div class="stat-value">
                <?= number_format($totalCustomers) ?>
            </div>

            <div class="stat-description">
                Total showroom customers
            </div>

        </div>

    </section>

    <!-- QUICK ACTIONS -->

    <section>

        <h2 class="section-title">
            Quick Actions
        </h2>

        <div class="quick-actions">

            <a href="billing.php" class="action-card">

                <div class="action-icon">
                    <i class="fa-solid fa-plus"></i>
                </div>

                <div class="action-text">

                    <strong>Create New Bill</strong>

                    <span>Generate customer bill</span>

                </div>

            </a>

            <a href="bills.php" class="action-card">

                <div class="action-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>

                <div class="action-text">

                    <strong>All Bills</strong>

                    <span>View your bill records</span>

                </div>

            </a>

            <a href="customers.php" class="action-card">

                <div class="action-icon">
                    <i class="fa-solid fa-user-plus"></i>
                </div>

                <div class="action-text">

                    <strong>Customers</strong>

                    <span>Manage showroom customers</span>

                </div>

            </a>

            <a href="inventory.php" class="action-card">

                <div class="action-icon">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>

                <div class="action-text">

                    <strong>View Inventory</strong>

                    <span>Check available stock</span>

                </div>

            </a>

        </div>

    </section>

    <!-- RECENT BILLS -->

    <section class="recent-panel">

        <div class="panel-header">

            <h2 class="section-title" style="margin-bottom:0;">
                Recent Bills
            </h2>

            <a href="bills.php" class="view-all">
                View All
                <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>Bill Number</th>
                        <th>Customer</th>
                        <th>Bill Amount</th>
                        <th>Received</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($recentBills) > 0): ?>

                        <?php foreach ($recentBills as $bill): ?>

                            <tr>

                                <td class="bill-number">
                                    <?= e($bill["bill_number"]) ?>
                                </td>

                                <td>
                                    <?= e($bill["customer_name"] ?? "Walk-in Customer") ?>
                                </td>

                                <td>
                                    <?= formatMoney($bill["settlement_amount"]) ?>
                                </td>

                                <td>
                                    <?= formatMoney($bill["total_received"]) ?>
                                </td>

                                <td>
                                    <?= formatMoney($bill["balance"]) ?>
                                </td>

                                <td>

                                    <span class="status <?= e($bill["status"]) ?>">
                                        <?= e(ucfirst($bill["status"])) ?>
                                    </span>

                                </td>

                                <td>

                                    <a
                                        href="bill_details.php?id=<?= (int)$bill["id"] ?>"
                                        class="view-btn"
                                    >
                                        View
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7" class="empty-state">
                                No bills created yet.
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

</body>
</html>
