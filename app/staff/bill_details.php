<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("staff");

$staffId = (int)($_SESSION["user_id"] ?? 0);
$pageTitle = "Bill Details";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$billId = (int)($_GET["id"] ?? 0);

if ($billId <= 0) {
    die("Invalid Bill ID.");
}

/* Fetch Bill - Staff Ownership Check */

$stmt = $conn->prepare("
    SELECT
        b.*,
        c.name AS customer_name,
        c.phone AS customer_phone,
        c.address AS customer_address,
        u.name AS staff_name
    FROM bills b
    LEFT JOIN customers c ON c.id = b.customer_id
    LEFT JOIN users u ON u.id = b.created_by
    WHERE b.id = ?
    AND b.created_by = ?
    LIMIT 1
");

$stmt->execute([$billId, $staffId]);
$bill = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$bill) {
    http_response_code(404);
    die("Bill not found or access denied.");
}

/* Fetch Bill Items */

$itemStmt = $conn->prepare("
    SELECT product_name, selling_price, quantity, subtotal
    FROM bill_items
    WHERE bill_id = ?
");

$itemStmt->execute([$billId]);
$items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

/* Fetch Payments */

$paymentStmt = $conn->prepare("
    SELECT amount, payment_mode, payment_date
    FROM payments
    WHERE bill_id = ?
    ORDER BY payment_date DESC
");

$paymentStmt->execute([$billId]);
$payments = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);

/* Payment Success Message */

$paymentSuccess = (($_GET["payment"] ?? "") === "success");

require_once __DIR__ . "/includes/layout.php";
?>

<style>
/* BILL DETAILS */

.bill-details-container {
    max-width: 1500px;
    width: 100%;
    margin: 0 auto;
    padding: 25px;
    box-sizing: border-box;
    color: #f1f3f2;
    font-size: 13px;
}

/* PAGE HEADING */

.bill-details-container .page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 22px;
}

.bill-details-container .page-heading h2 {
    margin: 0;
    color: #f1f3f2;
    font-size: 23px;
}

.bill-details-container .heading-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

/* SUCCESS MESSAGE */

.bill-details-container .success-message {
    background: #1b4935;
    border: 1px solid #55c99a;
    color: #65d5a0;
    padding: 14px 18px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 13px;
}

/* BUTTONS */

.bill-details-container .action-btn,
.bill-details-container .collect-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 18px;
    border-radius: 8px;
    border: 1px solid #303d38;
    background: #1b2422;
    color: #e6e9e6;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
    transition: 0.2s ease;
}

.bill-details-container .action-btn:hover,
.bill-details-container .collect-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

/* DETAILS CARDS */

.bill-details-container .details-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    transition: border-color 0.2s ease;
}

.bill-details-container .details-card:hover {
    border-color: #c9a46a70;
}

.bill-details-container .card-title {
    color: #d4b47c;
    font-size: 16px;
    margin: 0 0 20px;
}

/* INFORMATION GRID */

.bill-details-container .info-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 22px;
}

.bill-details-container .info-item {
    min-width: 0;
}

.bill-details-container .info-item span {
    display: block;
    color: #929c98;
    font-size: 13px;
    margin-bottom: 7px;
}

.bill-details-container .info-item strong {
    color: #f1f3f2;
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

/* TABLE */

.bill-details-container .table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.bill-details-container .details-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
}

.bill-details-container .details-table th,
.bill-details-container .details-table td {
    padding: 14px 12px;
    border-bottom: 1px solid #222b29;
    text-align: left;
}

.bill-details-container .details-table th {
    color: #87918d;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: #131a1a;
    border-bottom: 1px solid #293331;
}

.bill-details-container .details-table td {
    color: #f1f3f2;
    font-size: 13px;
}

.bill-details-container .details-table tbody tr {
    transition: background 0.2s ease;
}

.bill-details-container .details-table tbody tr:hover {
    background: #131a1a;
}

.bill-details-container .details-table tbody tr:last-child td {
    border-bottom: none;
}

/* BILL SUMMARY */

.bill-details-container .bill-summary {
    max-width: 420px;
    margin-left: auto;
    margin-top: 22px;
    padding-top: 8px;
}

.bill-details-container .summary-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 12px 0;
    border-bottom: 1px solid #222b29;
    color: #929c98;
    font-size: 13px;
}

.bill-details-container .summary-row strong {
    color: #f1f3f2;
    font-weight: 600;
    text-align: right;
}

.bill-details-container .summary-row.final {
    color: #d4b47c;
    font-size: 16px;
    font-weight: 700;
}

.bill-details-container .summary-row.final strong {
    color: #d4b47c;
    font-size: 16px;
}

.bill-details-container .summary-row.balance strong {
    color: #ef8888;
}

/* PAYMENT STATUS */

.bill-details-container .status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.bill-details-container .status.settled {
    background: #1b4935;
    color: #65d5a0;
}

.bill-details-container .status.partial {
    background: #4b3d1d;
    color: #e6c16d;
}

.bill-details-container .status.unpaid {
    background: #4a2424;
    color: #f18c8c;
}

/* PAYMENT FORM */

.bill-details-container .payment-form {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 14px;
    align-items: end;
    margin-top: 20px;
}

.bill-details-container .form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.bill-details-container .form-group label {
    color: #929c98;
    font-size: 13px;
}

.bill-details-container .form-group input,
.bill-details-container .form-group select {
    box-sizing: border-box;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 12px;
    width: 100%;
    min-height: 43px;
    font-size: 13px;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.bill-details-container .form-group input:focus,
.bill-details-container .form-group select:focus {
    border-color: #c9a46a;
    box-shadow: 0 0 0 2px rgba(201, 164, 106, 0.12);
}

.bill-details-container .form-group input::placeholder {
    color: #78817e;
}

.bill-details-container .form-group select option {
    background: #131a1a;
    color: #f1f3f2;
}

.bill-details-container .collect-btn {
    white-space: nowrap;
    min-height: 43px;
}

.bill-details-container .no-payment {
    color: #899391;
    font-size: 13px;
}

/* RESPONSIVE */

@media(max-width: 900px) {
    .bill-details-container .info-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .bill-details-container .payment-form {
        grid-template-columns: 1fr 1fr;
    }

    .bill-details-container .collect-btn {
        grid-column: 1 / -1;
    }
}

@media(max-width: 600px) {
    .bill-details-container {
        padding: 18px 15px;
    }

    .bill-details-container .page-heading {
        align-items: flex-start;
    }

    .bill-details-container .page-heading h2 {
        font-size: 20px;
    }

    .bill-details-container .heading-actions {
        width: 100%;
    }

    .bill-details-container .action-btn {
        flex: 1;
    }

    .bill-details-container .details-card {
        padding: 17px;
    }

    .bill-details-container .info-grid {
        grid-template-columns: 1fr;
        gap: 18px;
    }

    .bill-details-container .payment-form {
        grid-template-columns: 1fr;
    }

    .bill-details-container .collect-btn {
        grid-column: auto;
        width: 100%;
    }

    .bill-details-container .bill-summary {
        max-width: 100%;
    }
}

/* PRINT */

@media print {
    @page {
        size: A4;
        margin: 12mm;
    }

    body {
        background: #ffffff !important;
        color: #111111 !important;
    }

    .sidebar,
    .header,
    .footer,
    .heading-actions,
    .no-print,
    .mobile-menu,
    .sidebar-overlay {
        display: none !important;
    }

    .main-wrapper {
        margin: 0 !important;
        width: 100% !important;
    }

    .bill-details-container {
        max-width: 100% !important;
        padding: 0 !important;
        color: #111111 !important;
        font-family: Arial, sans-serif !important;
    }

    .bill-details-container .details-card {
        background: #ffffff !important;
        border: 1px solid #dddddd !important;
        color: #111111 !important;
        break-inside: avoid;
    }

    .bill-details-container .card-title,
    .bill-details-container .info-item strong,
    .bill-details-container .details-table td,
    .bill-details-container .summary-row,
    .bill-details-container .summary-row strong {
        color: #111111 !important;
    }

    .bill-details-container .info-item span {
        color: #555555 !important;
    }

    .bill-details-container .details-table th {
        color: #333333 !important;
        background: #eeeeee !important;
    }

    .bill-details-container .details-table th,
    .bill-details-container .details-table td {
        border-bottom: 1px solid #dddddd !important;
    }

    .bill-details-container .status {
        border: 1px solid #aaaaaa;
        background: #ffffff !important;
        color: #111111 !important;
    }

    .bill-details-container .summary-row.final,
    .bill-details-container .summary-row.final strong,
    .bill-details-container .summary-row.balance strong {
        color: #111111 !important;
    }
}
</style>

<div class="bill-details-container">

    <div class="page-heading">
        <h2>Bill Details</h2>

        <div class="heading-actions">
            <a href="bills.php" class="action-btn back-btn">
                Back to Bills
            </a>

            <button type="button" class="action-btn print-btn" onclick="window.print()">
                Print Bill
            </button>
        </div>
    </div>

    <?php if ($paymentSuccess): ?>
        <div class="success-message">
            Payment collected successfully. Bill details have been updated.
        </div>
    <?php endif; ?>

    <div class="details-card">
        <h3 class="card-title">Bill Information</h3>

        <div class="info-grid">
            <div class="info-item">
                <span>Bill Number</span>
                <strong><?= e($bill["bill_number"]) ?></strong>
            </div>

            <div class="info-item">
                <span>Bill Date</span>
                <strong><?= date("d M Y, h:i A", strtotime($bill["bill_date"])) ?></strong>
            </div>

            <div class="info-item">
                <span>Created By</span>
                <strong><?= e($bill["staff_name"] ?? "Staff") ?></strong>
            </div>

            <div class="info-item">
                <span>Payment Status</span>
                <strong>
                    <span class="status <?= e($bill["status"]) ?>">
                        <?= ucfirst(e($bill["status"])) ?>
                    </span>
                </strong>
            </div>
        </div>
    </div>

    <div class="details-card">
        <h3 class="card-title">Customer Information</h3>

        <div class="info-grid">
            <div class="info-item">
                <span>Customer Name</span>
                <strong><?= e($bill["customer_name"] ?? "Walk-in Customer") ?></strong>
            </div>

            <div class="info-item">
                <span>Phone Number</span>
                <strong><?= e($bill["customer_phone"] ?? "-") ?></strong>
            </div>

            <div class="info-item">
                <span>Address</span>
                <strong><?= e($bill["customer_address"] ?? "-") ?></strong>
            </div>
        </div>
    </div>

    <div class="details-card">
        <h3 class="card-title">Product Details</h3>

        <div class="table-wrapper">
            <table class="details-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>Price</th>
                        <th>Quantity</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($items as $index => $item): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= e($item["product_name"]) ?></td>
                            <td>₹<?= number_format((float)$item["selling_price"], 2) ?></td>
                            <td><?= e($item["quantity"]) ?></td>
                            <td>₹<?= number_format((float)$item["subtotal"], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="5">No products found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="bill-summary">
            <div class="summary-row">
                <span>Original Total</span>
                <strong>₹<?= number_format((float)$bill["original_total"], 2) ?></strong>
            </div>

            <div class="summary-row">
                <span>Discount</span>
                <strong>₹<?= number_format((float)$bill["discount"], 2) ?></strong>
            </div>

            <?php if ((int)$bill["gst_enabled"] === 1): ?>
            <div class="summary-row"><span>Taxable amount</span><strong>₹<?= number_format($bill["taxable_amount"], 2) ?></strong></div>
            <div class="summary-row"><span>GST (<?= e($bill["gst_rate"]) ?>%)</span><strong>₹<?= number_format($bill["gst_amount"], 2) ?></strong></div>
            <?php if ($bill["gstin_snapshot"]): ?><div class="summary-row"><span>GSTIN</span><strong><?= e($bill["gstin_snapshot"]) ?></strong></div><?php endif; ?>
            <?php endif; ?>
            <div class="summary-row final">
                <span>Final Settlement</span>
                <strong>₹<?= number_format((float)$bill["settlement_amount"], 2) ?></strong>
            </div>

            <div class="summary-row">
                <span>Total Received</span>
                <strong>₹<?= number_format((float)$bill["total_received"], 2) ?></strong>
            </div>

            <div class="summary-row balance">
                <span>Remaining Balance</span>
                <strong>₹<?= number_format((float)$bill["balance"], 2) ?></strong>
            </div>
        </div>
    </div>

    <div class="details-card">
        <h3 class="card-title">Payment History</h3>

        <div class="table-wrapper">
            <table class="details-table">
                <thead>
                    <tr>
                        <th>Payment Date</th>
                        <th>Payment Mode</th>
                        <th>Amount</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="3">No payments recorded.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td>
                                    <?= date("d M Y, h:i A", strtotime($payment["payment_date"])) ?>
                                </td>

                                <td><?= ucfirst(e($payment["payment_mode"])) ?></td>

                                <td>
                                    ₹<?= number_format((float)$payment["amount"], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ((float)$bill["balance"] > 0): ?>
        <div class="details-card no-print">
            <h3 class="card-title">Collect Pending Payment</h3>

            <form method="POST" action="collect_payment.php" class="payment-form">
                <input type="hidden" name="bill_id" value="<?= (int)$bill["id"] ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["csrf_token"] ?? "") ?>"
                >

                <div class="form-group">
                    <label>Payment Amount</label>

                    <input
                        type="number"
                        name="amount"
                        min="0.01"
                        max="<?= e($bill["balance"]) ?>"
                        step="0.01"
                        required
                        placeholder="Enter amount"
                    >
                </div>

                <div class="form-group">
                    <label>Payment Mode</label>

                    <select name="payment_mode" required>
                        <option value="cash">Cash</option>
                        <option value="upi">UPI</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="other">Other</option>
                    </select>
                </div>

                <button type="submit" class="collect-btn">
                    Collect Payment
                </button>
            </form>
        </div>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
</div>
