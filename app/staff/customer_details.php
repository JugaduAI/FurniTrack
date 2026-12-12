<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("staff");

$pageTitle = "Customer Details";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$customerId = (int)($_GET["id"] ?? 0);

if ($customerId <= 0) {
    die("Invalid Customer ID.");
}

/* Customer Details */

$stmt = $conn->prepare("
    SELECT
        c.id,
        c.name,
        c.phone,
        c.address,
        c.created_at,
        COUNT(b.id) AS total_bills,
        COALESCE(SUM(b.settlement_amount), 0) AS total_business,
        COALESCE(SUM(b.total_received), 0) AS total_received,
        COALESCE(SUM(b.balance), 0) AS pending_balance
    FROM customers c
    LEFT JOIN bills b ON b.customer_id = c.id
    WHERE c.id = ?
    GROUP BY c.id
");

$stmt->execute([$customerId]);

$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    http_response_code(404);
    die("Customer not found.");
}

/* Customer Bill History */

$billStmt = $conn->prepare("
    SELECT
        id,
        bill_number,
        settlement_amount,
        total_received,
        balance,
        status,
        bill_date
    FROM bills
    WHERE customer_id = ?
    ORDER BY bill_date DESC
");

$billStmt->execute([$customerId]);

$bills = $billStmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . "/includes/layout.php";
?>

<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>
<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>
<link
    href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap"
    rel="stylesheet"
>

<style>
.customer-details-container {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    padding: 30px;
    box-sizing: border-box;
    color: #f1f3f2;
    font-family: 'DM Sans', sans-serif;
}

/* PAGE HEADING */

.customer-details-container .page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.customer-details-container .page-heading h2 {
    color: #f1f3f2;
    font-size: 23px;
    font-weight: 700;
    margin: 0;
}

/* BUTTONS */

.customer-details-container .back-btn,
.customer-details-container .view-btn {
    display: inline-block;
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    border-radius: 8px;
    text-decoration: none;
    transition: .2s ease;
}

.customer-details-container .back-btn {
    padding: 10px 16px;
    font-size: 13px;
    font-weight: 600;
}

.customer-details-container .view-btn {
    padding: 7px 12px;
    border-radius: 7px;
    font-size: 12px;
}

.customer-details-container .back-btn:hover,
.customer-details-container .view-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

/* PROFILE CARD */

.customer-details-container .profile-card,
.customer-details-container .summary-card,
.customer-details-container .content-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 22px;
    transition: border-color .2s ease;
}

.customer-details-container .profile-card:hover,
.customer-details-container .summary-card:hover,
.customer-details-container .content-card:hover {
    border-color: #c9a46a70;
}

.customer-details-container .profile-card {
    margin-bottom: 20px;
}

.customer-details-container .profile-top {
    display: flex;
    align-items: center;
    gap: 18px;
    margin-bottom: 22px;
}

.customer-details-container .profile-avatar {
    width: 65px;
    height: 65px;
    min-width: 65px;
    border-radius: 50%;
    background: #4b3d1d;
    color: #e6c16d;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    font-weight: 700;
}

.customer-details-container .profile-top h3 {
    color: #d4b47c;
    margin: 0 0 6px;
    font-size: 20px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.customer-details-container .profile-top p {
    color: #899391;
    margin: 0;
    font-size: 13px;
}

/* CUSTOMER INFORMATION */

.customer-details-container .info-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.customer-details-container .info-item {
    min-width: 0;
}

.customer-details-container .info-item span {
    display: block;
    color: #929c98;
    font-size: 12px;
    margin-bottom: 7px;
}

.customer-details-container .info-item strong {
    display: block;
    color: #f1f3f2;
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

/* SUMMARY CARDS */

.customer-details-container .summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}

.customer-details-container .summary-card span {
    color: #929c98;
    font-size: 13px;
    font-weight: 500;
}

.customer-details-container .summary-card h3 {
    color: #d4b47c;
    font-size: 21px;
    font-weight: 700;
    margin: 12px 0 0;
    overflow-wrap: anywhere;
}

/* BILL HISTORY */

.customer-details-container .content-card {
    margin-bottom: 20px;
}

.customer-details-container .content-card h3 {
    color: #d4b47c;
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 18px;
}

.customer-details-container .table-wrapper {
    overflow-x: auto;
    width: 100%;
}

.customer-details-container .bill-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.customer-details-container .bill-table th,
.customer-details-container .bill-table td {
    padding: 13px 11px;
    text-align: left;
    white-space: nowrap;
}

.customer-details-container .bill-table th {
    color: #87918d;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .4px;
    border-bottom: 1px solid #293331;
}

.customer-details-container .bill-table td {
    color: #f1f3f2;
    font-size: 13px;
    border-bottom: 1px solid #222b29;
}

.customer-details-container .bill-table tbody tr {
    transition: background .2s ease;
}

.customer-details-container .bill-table tbody tr:hover {
    background: #1b2422;
}

.customer-details-container .bill-number {
    color: #d4b47c !important;
    font-weight: 600;
}

/* STATUS */

.customer-details-container .status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.customer-details-container .status.settled {
    background: #1b4935;
    color: #65d5a0;
}

.customer-details-container .status.partial {
    background: #4b3d1d;
    color: #e6c16d;
}

.customer-details-container .status.unpaid {
    background: #4a2424;
    color: #f18c8c;
}

/* EMPTY STATE */

.customer-details-container .empty-state {
    text-align: center;
    padding: 35px;
    color: #899391;
    font-size: 13px;
}

/* RESPONSIVE */

@media(max-width: 900px) {
    .customer-details-container .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .customer-details-container .info-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 550px) {
    .customer-details-container {
        padding: 18px 15px;
    }

    .customer-details-container .summary-grid,
    .customer-details-container .info-grid {
        grid-template-columns: 1fr;
    }

    .customer-details-container .profile-card,
    .customer-details-container .summary-card,
    .customer-details-container .content-card {
        padding: 17px;
    }

    .customer-details-container .profile-avatar {
        width: 55px;
        height: 55px;
        min-width: 55px;
        font-size: 21px;
    }

    .customer-details-container .page-heading h2 {
        font-size: 20px;
    }
}
</style>

<div class="customer-details-container">

    <div class="page-heading">
        <h2>Customer Profile</h2>

        <a href="customers.php" class="back-btn">
            Back to Customers
        </a>
    </div>

    <div class="profile-card">

        <div class="profile-top">

            <div class="profile-avatar">
                <?= e(strtoupper(substr($customer["name"], 0, 1))) ?>
            </div>

            <div>
                <h3><?= e($customer["name"]) ?></h3>
                <p>Customer ID: #<?= (int)$customer["id"] ?></p>
            </div>

        </div>

        <div class="info-grid">

            <div class="info-item">
                <span>Phone Number</span>
                <strong><?= e($customer["phone"] ?: "-") ?></strong>
            </div>

            <div class="info-item">
                <span>Address</span>
                <strong><?= e($customer["address"] ?: "-") ?></strong>
            </div>

            <div class="info-item">
                <span>Customer Since</span>
                <strong>
                    <?= date("d M Y", strtotime($customer["created_at"])) ?>
                </strong>
            </div>

        </div>

    </div>

    <div class="summary-grid">

        <div class="summary-card">
            <span>Total Bills</span>
            <h3><?= number_format((int)$customer["total_bills"]) ?></h3>
        </div>

        <div class="summary-card">
            <span>Total Business</span>
            <h3>₹<?= number_format((float)$customer["total_business"], 2) ?></h3>
        </div>

        <div class="summary-card">
            <span>Total Received</span>
            <h3>₹<?= number_format((float)$customer["total_received"], 2) ?></h3>
        </div>

        <div class="summary-card">
            <span>Pending Balance</span>
            <h3>₹<?= number_format((float)$customer["pending_balance"], 2) ?></h3>
        </div>

    </div>

    <div class="content-card">

        <h3>Customer Bill History</h3>

        <div class="table-wrapper">

            <table class="bill-table">

                <thead>
                    <tr>
                        <th>Bill Number</th>
                        <th>Date</th>
                        <th>Bill Amount</th>
                        <th>Received</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($bills)): ?>

                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    No bills found for this customer.
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($bills as $bill): ?>

                            <tr>

                                <td class="bill-number">
                                    <?= e($bill["bill_number"]) ?>
                                </td>

                                <td>
                                    <?= date("d M Y, h:i A", strtotime($bill["bill_date"])) ?>
                                </td>

                                <td>
                                    ₹<?= number_format((float)$bill["settlement_amount"], 2) ?>
                                </td>

                                <td>
                                    ₹<?= number_format((float)$bill["total_received"], 2) ?>
                                </td>

                                <td>
                                    ₹<?= number_format((float)$bill["balance"], 2) ?>
                                </td>

                                <td>
                                    <span class="status <?= e($bill["status"]) ?>">
                                        <?= ucfirst(e($bill["status"])) ?>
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

<?php require_once __DIR__ . "/includes/footer.php"; ?>
</div>
