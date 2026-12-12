<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

$bill_id = (int)($_GET["id"] ?? 0);

if ($bill_id <= 0) {
    die("Invalid bill ID.");
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function money($amount) {
    return "₹" . number_format((float)$amount, 2);
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

/* BILL DETAILS */
$stmt = $conn->prepare("
    SELECT
        b.*,
        c.name AS customer_name,
        c.phone AS customer_phone,
        c.address AS customer_address,
        u.name AS created_by_name
    FROM bills b
    LEFT JOIN customers c ON b.customer_id = c.id
    LEFT JOIN users u ON b.created_by = u.id
    WHERE b.id = ?
    LIMIT 1
");

$stmt->execute([$bill_id]);
$bill = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$bill) {
    die("Bill not found.");
}

/* BILL ITEMS */
$stmt = $conn->prepare("
    SELECT
        product_name,
        purchase_price,
        selling_price,
        quantity,
        subtotal
    FROM bill_items
    WHERE bill_id = ?
");

$stmt->execute([$bill_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* PAYMENT HISTORY */
$stmt = $conn->prepare("
    SELECT amount, payment_mode, payment_date
    FROM payments
    WHERE bill_id = ?
    ORDER BY payment_date ASC
");

$stmt->execute([$bill_id]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* SETTINGS */
$settings = [];

try {
    $settingStmt = $conn->query("
        SELECT setting_key, setting_value
        FROM settings
    ");

    foreach ($settingStmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {
        $settings[$setting["setting_key"]] = $setting["setting_value"];
    }
} catch (Throwable $e) {
    $settings = [];
}

$showroomName = trim($settings["showroom_name"] ?? "");
$showroomName = $showroomName !== "" ? $showroomName : "Furniture Showroom";

$showroomPhone = trim($settings["phone"] ?? "");
$showroomAddress = trim($settings["address"] ?? "");
$billFooter = trim($settings["bill_footer"] ?? "");

$billDate = date(
    "d M Y, h:i A",
    strtotime($bill["bill_date"])
);

/* GST SNAPSHOT */
$billGstEnabled = (int)($bill["gst_enabled"] ?? 0) === 1;
$billGstRate = (float)($bill["gst_rate"] ?? 0);
$billTaxableAmount = (float)($bill["taxable_amount"] ?? 0);
$billGstAmount = (float)($bill["gst_amount"] ?? 0);
$billGstin = trim($bill["gstin_snapshot"] ?? "");

$paymentSuccess = (
    isset($_GET["payment"]) &&
    $_GET["payment"] === "success"
);

$editSuccess = (
    isset($_GET["updated"]) &&
    $_GET["updated"] === "1"
);

$statusClass = "status-unpaid";

if ($bill["status"] === "settled") {
    $statusClass = "status-settled";
} elseif ($bill["status"] === "partial") {
    $statusClass = "status-partial";
}

/* WHATSAPP SHARE TEXT */
$shareText = "Bill: " . $bill["bill_number"] . "\n";
$shareText .= "Showroom: " . $showroomName . "\n";
$shareText .= "Customer: " . ($bill["customer_name"] ?? "Walk-in Customer") . "\n";
$shareText .= "Date: " . $billDate . "\n";
$shareText .= "Total: " . money($bill["settlement_amount"]) . "\n";
$shareText .= "Received: " . money($bill["total_received"]) . "\n";
$shareText .= "Balance: " . money($bill["balance"]);

$pageTitle = "Bill Details";
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($showroomName) ?> - Bill</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #0b0f10;
    color: #f1f3f2;
}

.page-content {
    width: 100%;
    padding: 25px;
}

.container {
    max-width: 1000px;
    margin: auto;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.topbar h1 {
    font-size: 24px;
}

.topbar p {
    color: #899391;
    font-size: 13px;
    margin-top: 6px;
}

.actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 14px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
}

.back-btn {
    background: #252d2c;
    color: #fff;
}

.gold-btn {
    background: #c9a46a;
    color: #111;
}

.green-btn {
    background: #245d45;
    color: #fff;
}

.blue-btn {
    background: #174a5a;
    color: #fff;
}

.success-message {
    background: #123323;
    color: #73dca2;
    border: 1px solid #246644;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
    font-size: 13px;
}

.bill {
    background: #131a1a;
    border: 1px solid #303b39;
    border-radius: 12px;
    padding: 32px;
}

.bill-header {
    display: flex;
    justify-content: space-between;
    gap: 20px;
    padding-bottom: 22px;
    border-bottom: 1px solid #303b39;
}

.brand h2 {
    color: #d4b47c;
    font-size: 25px;
}

.brand p {
    color: #899391;
    font-size: 12px;
    margin-top: 6px;
}

.bill-heading {
    text-align: right;
}

.bill-heading h3 {
    font-size: 21px;
    margin-bottom: 8px;
}

.bill-heading span {
    color: #d4b47c;
    font-size: 13px;
    font-weight: bold;
}

.info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
    padding: 23px 0;
    border-bottom: 1px solid #303b39;
}

.info-box h4 {
    color: #d4b47c;
    font-size: 12px;
    margin-bottom: 12px;
    text-transform: uppercase;
}

.info-box p {
    color: #e0e5e3;
    font-size: 13px;
    margin-bottom: 7px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.section-title {
    font-size: 15px;
    margin-bottom: 14px;
}

.items-section {
    margin-top: 25px;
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
    background: #202a28;
    color: #d4b47c;
    padding: 12px;
    text-align: left;
    font-size: 11px;
}

td {
    padding: 13px 12px;
    border-bottom: 1px solid #303b39;
    font-size: 12px;
    color: #e0e5e3;
}

.right {
    text-align: right;
}

.summary {
    width: 100%;
    max-width: 380px;
    margin: 25px 0 0 auto;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 10px 0;
    border-bottom: 1px solid #303b39;
    font-size: 13px;
}

.summary-row span {
    color: #aab4b1;
}

.summary-row strong {
    color: #fff;
    text-align: right;
}

.grand-total {
    border-top: 1px solid #c9a46a;
    margin-top: 7px;
    padding-top: 14px;
}

.grand-total strong {
    color: #d4b47c;
    font-size: 17px;
}

.balance strong {
    color: #ef8888;
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
    text-transform: uppercase;
}

.status-settled {
    background: #123323;
    color: #73dca2;
}

.status-partial {
    background: #332a13;
    color: #f3cc72;
}

.status-unpaid {
    background: #351b1e;
    color: #ff9299;
}

.payment-form {
    margin-top: 30px;
    padding: 20px;
    background: #1b2422;
    border: 1px solid #303b39;
    border-radius: 9px;
}

.payment-form h3 {
    color: #d4b47c;
    margin-bottom: 15px;
}

.payment-form label {
    display: block;
    margin: 13px 0 7px;
    color: #c5cfcc;
    font-size: 12px;
}

.payment-form input,
.payment-form select {
    width: 100%;
    padding: 12px;
    background: #0b0f10;
    color: #fff;
    border: 1px solid #303b39;
    border-radius: 6px;
}

.payment-form button {
    margin-top: 16px;
}

.payment-note {
    color: #899391;
    font-size: 11px;
    margin-top: 10px;
}

.paid-message {
    margin-top: 25px;
    padding: 16px;
    background: #123323;
    color: #73dca2;
    border: 1px solid #246644;
    border-radius: 8px;
    text-align: center;
    font-size: 13px;
}

.payments {
    margin-top: 30px;
}

/* BILL FOOTER */
.bill-footer {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 15px;
    margin-top: 35px;
    padding-top: 18px;
    border-top: 1px solid #303b39;
    font-size: 11px;
    line-height: 1.8;
}

.powered-by {
    color: #d4b47c;
    font-size: 11px;
    font-weight: bold;
    text-align: left;
}

.custom-footer {
    color: #899391;
    text-align: right;
    white-space: pre-line;
}

@media(max-width:650px) {
    .page-content {
        padding: 15px 9px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .actions {
        width: 100%;
    }

    .btn {
        flex: 1;
    }

    .bill {
        padding: 19px 13px;
    }

    .bill-header {
        flex-direction: column;
    }

    .bill-heading {
        text-align: left;
    }

    .info-grid {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .summary {
        max-width: 100%;
    }
}

@media print {
    body {
        background: #fff !important;
        color: #000 !important;
    }

    .sidebar,
    .sidebar-overlay,
    .header,
    .footer,
    .topbar,
    .no-print {
        display: none !important;
    }

    .main-wrapper {
        margin: 0 !important;
        min-height: auto !important;
        display: block !important;
    }

    .page-content {
        padding: 0 !important;
    }

    .container {
        max-width: 100% !important;
        margin: 0 !important;
    }

    .bill {
        background: #fff !important;
        color: #000 !important;
        border: none !important;
        border-radius: 0 !important;
        padding: 8px !important;
    }

    .brand h2,
    .brand p,
    .bill-heading h3,
    .bill-heading span,
    .info-box h4,
    .info-box p,
    .summary-row span,
    .summary-row strong,
    td,
    .powered-by,
    .custom-footer {
        color: #000 !important;
    }

    .bill-header,
    .info-grid,
    td,
    .summary-row,
    .bill-footer {
        border-color: #ccc !important;
    }

    th {
        background: #eee !important;
        color: #000 !important;
    }

    .table-wrapper {
        overflow: visible !important;
    }

    table {
        min-width: 0 !important;
    }

    tr {
        page-break-inside: avoid;
    }

    .bill-footer {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-end !important;
    }

    .powered-by {
        text-align: left !important;
    }

    .custom-footer {
        text-align: right !important;
    }
}
</style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="page-content">
<div class="container">

    <div class="topbar no-print">
        <div>
            <h1>Bill Details</h1>
            <p>View, edit, print and share customer bills.</p>
        </div>

        <div class="actions">
            <a href="javascript:history.back()" class="btn back-btn">Back</a>

            <a href="bill_edit.php?id=<?= (int)$bill["id"] ?>" class="btn gold-btn">
                Edit Bill
            </a>

            <button type="button" class="btn gold-btn" onclick="printBill('a4')">
                A4 Print
            </button>

            <button type="button" class="btn gold-btn" onclick="printBill('58mm')">
                58mm Print
            </button>

            <button type="button" class="btn gold-btn" onclick="printBill('80mm')">
                80mm Print
            </button>

            <button type="button" class="btn green-btn" onclick="shareWhatsApp()">
                WhatsApp
            </button>

            <button type="button" class="btn blue-btn" onclick="remotePrint('80mm')">
                Showroom Print
            </button>
        </div>
    </div>

    <?php if ($paymentSuccess): ?>
        <div class="success-message no-print">
            Payment successfully collected. Bill balance has been updated.
        </div>
    <?php endif; ?>

    <?php if ($editSuccess): ?>
        <div class="success-message no-print">
            Bill successfully updated.
        </div>
    <?php endif; ?>

    <div class="bill" id="billContent">

        <!-- SHOWROOM HEADER -->
        <div class="bill-header">
            <div class="brand">
                <h2><?= h($showroomName) ?></h2>

                <?php if ($showroomAddress !== ""): ?>
                    <p><?= h($showroomAddress) ?></p>
                <?php endif; ?>

                <?php if ($showroomPhone !== ""): ?>
                    <p>Phone: <?= h($showroomPhone) ?></p>
                <?php endif; ?>
            </div>

            <div class="bill-heading">
                <h3>CASH MEMO</h3>
                <span><?= h($bill["bill_number"]) ?></span>
            </div>
        </div>

        <!-- CUSTOMER AND BILL INFORMATION -->
        <div class="info-grid">
            <div class="info-box">
                <h4>Customer Details</h4>

                <p>
                    <strong>Name:</strong>
                    <?= h($bill["customer_name"] ?? "Walk-in Customer") ?>
                </p>

                <p>
                    <strong>Phone:</strong>
                    <?= h($bill["customer_phone"] ?? "Not Available") ?>
                </p>

                <p>
                    <strong>Address:</strong>
                    <?= h($bill["customer_address"] ?? "Not Available") ?>
                </p>
            </div>

            <div class="info-box">
                <h4>Bill Information</h4>

                <p><strong>Bill No:</strong> <?= h($bill["bill_number"]) ?></p>
                <p><strong>Date:</strong> <?= h($billDate) ?></p>
                <p><strong>Created By:</strong> <?= h($bill["created_by_name"] ?? "Staff") ?></p>

                <p>
                    <strong>Status:</strong>
                    <span class="status <?= h($statusClass) ?>">
                        <?= h($bill["status"]) ?>
                    </span>
                </p>

                <?php if ($billGstEnabled && $billGstin !== ""): ?>
                    <p><strong>GSTIN:</strong> <?= h($billGstin) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <!-- PURCHASED ITEMS -->
        <div class="items-section">
            <h3 class="section-title">Purchased Items</h3>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="right">Price</th>
                            <th class="right">Qty</th>
                            <th class="right">Total</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= h($item["product_name"]) ?></td>
                                <td class="right"><?= money($item["selling_price"]) ?></td>
                                <td class="right"><?= number_format((float)$item["quantity"], 2) ?></td>
                                <td class="right"><?= money($item["subtotal"]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4">No bill items found.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- BILL SUMMARY -->
        <div class="summary">

            <div class="summary-row">
                <span>Original Total</span>
                <strong><?= money($bill["original_total"]) ?></strong>
            </div>

            <div class="summary-row">
                <span>Discount</span>
                <strong><?= money($bill["discount"]) ?></strong>
            </div>

            <?php if ($billGstEnabled): ?>
                <div class="summary-row">
                    <span>Taxable Amount</span>
                    <strong><?= money($billTaxableAmount) ?></strong>
                </div>

                <div class="summary-row">
                    <span>GST (<?= h(number_format($billGstRate, 2)) ?>%)</span>
                    <strong><?= money($billGstAmount) ?></strong>
                </div>
            <?php endif; ?>

            <div class="summary-row grand-total">
                <span>Final Settlement</span>
                <strong><?= money($bill["settlement_amount"]) ?></strong>
            </div>

            <div class="summary-row">
                <span>Total Received</span>
                <strong><?= money($bill["total_received"]) ?></strong>
            </div>

            <div class="summary-row balance">
                <span>Pending Balance</span>
                <strong><?= money($bill["balance"]) ?></strong>
            </div>

        </div>

        <!-- COLLECT PAYMENT -->
        <?php if ((float)$bill["balance"] > 0): ?>
            <div class="payment-form no-print">
                <h3>Collect Pending Payment</h3>

                <form action="collect_payment.php" method="POST">
                    <input type="hidden" name="bill_id" value="<?= (int)$bill["id"] ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf_token) ?>">

                    <label>Payment Amount</label>
                    <input
                        type="number"
                        name="amount"
                        min="0.01"
                        max="<?= h($bill["balance"]) ?>"
                        step="0.01"
                        placeholder="Enter payment amount"
                        required
                    >

                    <label>Payment Mode</label>
                    <select name="payment_mode" required>
                        <option value="cash">Cash</option>
                        <option value="upi">UPI</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="other">Other</option>
                    </select>

                    <button type="submit" class="btn gold-btn">
                        Collect Payment
                    </button>

                    <p class="payment-note">
                        Maximum collection allowed: <?= money($bill["balance"]) ?>
                    </p>
                </form>
            </div>
        <?php else: ?>
            <div class="paid-message no-print">
                This bill is fully settled. No pending payment remains.
            </div>
        <?php endif; ?>

        <!-- PAYMENT HISTORY -->
        <div class="payments">
            <h3 class="section-title">Payment History</h3>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Payment Mode</th>
                            <th class="right">Amount</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (count($payments) > 0): ?>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?= h(date("d M Y, h:i A", strtotime($payment["payment_date"]))) ?></td>
                                <td><?= h(strtoupper($payment["payment_mode"])) ?></td>
                                <td class="right"><?= money($payment["amount"]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3">No payments recorded.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- FOOTER -->
        <div class="bill-footer">
            <div class="powered-by">
                Powered by ELEV-IQ INTELLIGENCE
            </div>

            <div class="custom-footer">
                <?= $billFooter !== "" ? h($billFooter) : "Thank you for visiting our showroom." ?>
            </div>
        </div>

    </div>
</div>
</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

<script>
const billShareText = <?= json_encode($shareText, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const billId = <?= (int)$bill["id"] ?>;
const csrfToken = <?= json_encode($csrf_token) ?>;

function printBill(type) {

    const oldStyle = document.getElementById("dynamicPrintStyle");

    if (oldStyle) {
        oldStyle.remove();
    }

    const style = document.createElement("style");
    style.id = "dynamicPrintStyle";

    let pageSize = "A4";
    let contentWidth = "100%";
    let pageMargin = "8mm";

    if (type === "58mm") {
        pageSize = "58mm auto";
        contentWidth = "52mm";
        pageMargin = "2mm";
    } else if (type === "80mm") {
        pageSize = "80mm auto";
        contentWidth = "74mm";
        pageMargin = "3mm";
    }

    style.innerHTML = `
        @page {
            size: ${pageSize};
            margin: ${pageMargin};
        }

        @media print {

            .container {
                width: ${contentWidth} !important;
                max-width: ${contentWidth} !important;
                margin: 0 auto !important;
            }

            .bill {
                padding: 2mm !important;
            }

            .bill-header {
                flex-direction: column !important;
            }

            .bill-heading {
                text-align: left !important;
            }

            .info-grid {
                grid-template-columns: 1fr !important;
                gap: 8px !important;
            }

            .brand h2 {
                font-size: 17px !important;
            }

            .brand p,
            .info-box p {
                font-size: 9px !important;
            }

            th, td {
                padding: 5px 2px !important;
                font-size: 8px !important;
            }

            .summary {
                max-width: 100% !important;
            }

            .summary-row {
                font-size: 9px !important;
            }

            .bill-footer {
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-end !important;
                gap: 5px !important;
            }

            .powered-by,
            .custom-footer {
                font-size: 8px !important;
            }

            .powered-by {
                text-align: left !important;
            }

            .custom-footer {
                text-align: right !important;
            }
        }
    `;

    document.head.appendChild(style);

    window.print();

    setTimeout(() => {
        style.remove();
    }, 1500);
}

function shareWhatsApp() {
    const url = "https://wa.me/?text=" + encodeURIComponent(billShareText);
    window.open(url, "_blank");
}

async function remotePrint(width) {

    if (!confirm("Showroom printer par bill bhejna hai?")) {
        return;
    }

    try {
        const response = await fetch("../print_queue/enqueue.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                bill_id: billId,
                paper_width: width,
                csrf_token: csrfToken
            })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            alert(result.message || "Print request failed.");
            return;
        }

        alert("Print request showroom queue mein bhej di gayi hai.");

    } catch (error) {
        alert("Print queue abhi available nahi hai. Pehle remote printing setup complete karna hoga.");
    }
}
</script>

</body>
</html>
