<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireRole("owner");

// Each independent aggregate contributes one row to the dashboard summary.
$summary = $conn->query("
    SELECT sales.today_sales, sales.pending, stock.products, stock.value, stock.low, profit.gross
    FROM (
        SELECT COALESCE(SUM(settlement_amount) FILTER (WHERE bill_date >= CURRENT_DATE
            AND bill_date < CURRENT_DATE + INTERVAL '1 day'), 0) AS today_sales,
            COALESCE(SUM(balance) FILTER (WHERE balance > 0), 0) AS pending
        FROM bills
    ) sales
    CROSS JOIN (
        SELECT COUNT(*) AS products, COALESCE(SUM(quantity * purchase_price), 0) AS value,
            COUNT(*) FILTER (WHERE quantity <= low_stock_limit) AS low FROM products
    ) stock
    CROSS JOIN (
        SELECT COALESCE(SUM(bi.selling_price * bi.quantity *
            CASE WHEN b.original_total > 0 THEN b.settlement_amount / b.original_total ELSE 0 END
            - bi.purchase_price * bi.quantity), 0) AS gross
        FROM bill_items bi JOIN bills b ON b.id = bi.bill_id
        WHERE b.bill_date >= CURRENT_DATE AND b.bill_date < CURRENT_DATE + INTERVAL '1 day'
    ) profit
")->fetch(PDO::FETCH_ASSOC);
$todaySales = $summary['today_sales'];
$totalProducts = $summary['products'];
$stockValue = $summary['value'];
$lowStock = $summary['low'];
$pendingBalance = $summary['pending'];
$grossProfit = $summary['gross'];

$recentBills = $conn->query("
    SELECT
        b.bill_number,
        b.bill_date,
        b.settlement_amount,
        b.status,
        COALESCE(c.name, 'Walk-in Customer') AS customer_name
    FROM bills b
    LEFT JOIN customers c ON c.id = b.customer_id
    ORDER BY b.id DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

function money($amount) {
    return '₹' . number_format((float)$amount, 2);
}

$pageTitle = "Owner Dashboard";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ELEV-IQ FurniTrack | Owner Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'"><noscript><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"></noscript>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'"><noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"></noscript>
    <link rel="stylesheet" href="includes/layout.css">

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

        .container {
            max-width: 1450px;
            width: 100%;
            margin: auto;
            padding: 30px;
        }

        .welcome {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .welcome h1 {
            font-size: 27px;
            margin-bottom: 7px;
        }

        .welcome p {
            color: #899391;
            font-size: 13px;
        }

        .date {
            color: #c9a46a;
            font-size: 13px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .card {
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 12px;
            padding: 23px;
            transition: 0.3s;
        }

        .card:hover {
            border-color: #c9a46a70;
            transform: translateY(-3px);
        }

        .card-label {
            color: #929c98;
            font-size: 12px;
            margin-bottom: 18px;
        }

        .card-value {
            font-size: 25px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .card-note {
            color: #78817e;
            font-size: 11px;
        }

        .gold {
            color: #d4b47c;
        }

        .green {
            color: #55c99a;
        }

        .red {
            color: #ef8888;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 20px;
            margin-top: 25px;
        }

        .section {
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 12px;
            padding: 23px;
        }

        .section-title {
            font-size: 16px;
            margin-bottom: 22px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 450px;
        }

        th {
            text-align: left;
            color: #87918d;
            font-size: 11px;
            font-weight: 500;
            padding: 12px 8px;
            border-bottom: 1px solid #293331;
        }

        td {
            padding: 15px 8px;
            font-size: 12px;
            border-bottom: 1px solid #222b29;
        }

        .status {
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
        }

        .settled {
            background: #1b4935;
            color: #65d5a0;
        }

        .partial {
            background: #4b3d1d;
            color: #e6c16d;
        }

        .unpaid {
            background: #4a2424;
            color: #f18c8c;
        }

        .actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .action-btn {
            background: #1b2422;
            border: 1px solid #303d38;
            padding: 17px 12px;
            border-radius: 9px;
            color: #e6e9e6;
            text-decoration: none;
            font-size: 12px;
            text-align: center;
            transition: 0.3s;
        }

        .action-btn:hover {
            background: #c9a46a;
            color: #111;
            border-color: #c9a46a;
        }

        @media(max-width: 1100px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 900px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 550px) {
            .container {
                padding: 22px 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .welcome {
                align-items: flex-start;
                flex-direction: column;
                gap: 15px;
            }

            .card-value {
                font-size: 22px;
            }

            .actions {
                grid-template-columns: 1fr 1fr;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<main class="container">

    <div class="welcome">
        <div>
            <h1>Dashboard Overview</h1>
            <p>Monitor your showroom business at a glance.</p>
        </div>

        <div class="date">
            <?= date("l, d F Y") ?>
        </div>
    </div>

    <div class="stats-grid">

        <div class="card">
            <div class="card-label">Today's Bill Value</div>
            <div class="card-value gold"><?= money($todaySales) ?></div>
            <div class="card-note">Final settlement value of bills created today</div>
        </div>

        <div class="card">
            <div class="card-label">Estimated Gross Profit</div>
            <div class="card-value green"><?= money($grossProfit) ?></div>
            <div class="card-note">Estimated profit after bill discount</div>
        </div>

        <div class="card">
            <div class="card-label">Total Products</div>
            <div class="card-value"><?= number_format($totalProducts) ?></div>
            <div class="card-note">Products in your inventory</div>
        </div>

        <div class="card">
            <div class="card-label">Stock Value</div>
            <div class="card-value gold"><?= money($stockValue) ?></div>
            <div class="card-note">Based on purchase prices</div>
        </div>

        <div class="card">
            <div class="card-label">Low Stock Products</div>
            <div class="card-value red"><?= number_format($lowStock) ?></div>
            <div class="card-note">Products needing attention</div>
        </div>

        <div class="card">
            <div class="card-label">Pending Customer Balance</div>
            <div class="card-value red"><?= money($pendingBalance) ?></div>
            <div class="card-note">Amount remaining to collect</div>
        </div>

    </div>

    <div class="content-grid">

        <div class="section">
            <h3 class="section-title">Recent Bills</h3>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Bill No.</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (count($recentBills) > 0): ?>

                            <?php foreach ($recentBills as $bill): ?>
                                <tr>
                                    <td><?= htmlspecialchars($bill['bill_number']) ?></td>
                                    <td><?= htmlspecialchars($bill['customer_name']) ?></td>
                                    <td><?= money($bill['settlement_amount']) ?></td>
                                    <td>
                                        <span class="status <?= htmlspecialchars($bill['status']) ?>">
                                            <?= ucfirst(htmlspecialchars($bill['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="4" style="text-align:center;color:#899391">
                                    No bills available yet.
                                </td>
                            </tr>

                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section">
            <h3 class="section-title">Quick Actions</h3>

            <div class="actions">
                <a href="products.php" class="action-btn">+ Add Product</a>
                <a href="categories.php" class="action-btn">Manage Categories</a>
                <a href="billing.php" class="action-btn">+ Create Bill</a>
                <a href="bills.php" class="action-btn">All Bills</a>
                <a href="inventory.php" class="action-btn">View Inventory</a>
                <a href="stock_adjustment.php" class="action-btn">Stock Adjustment</a>
                <a href="stock_history.php" class="action-btn">Stock History</a>
                <a href="customers.php" class="action-btn">Customers</a>
                <a href="suppliers.php" class="action-btn">Suppliers</a>
                <a href="purchases.php" class="action-btn">New Purchase</a>
                <a href="purchase_history.php" class="action-btn">Purchase History</a>
                <a href="reports.php" class="action-btn">Business Reports</a>
                <a href="staff.php" class="action-btn">Staff Management</a>
            </div>
        </div>

    </div>

</main>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
