<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("staff");

$staffId = (int)($_SESSION["user_id"] ?? 0);
$pageTitle = "My Bills";

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$search = trim($_GET["search"] ?? "");
$fromDate = $_GET["from_date"] ?? "";
$toDate = $_GET["to_date"] ?? "";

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
    LEFT JOIN customers c ON c.id = b.customer_id
    WHERE b.created_by = :staff_id
";

$params = [
    ":staff_id" => $staffId
];

if ($search !== "") {
    $sql .= "
        AND (
            b.bill_number ILIKE :search
            OR c.name ILIKE :search
            OR c.phone ILIKE :search
        )
    ";

    $params[":search"] = "%" . $search . "%";
}

if ($fromDate !== "") {
    $sql .= " AND DATE(b.bill_date) >= :from_date";
    $params[":from_date"] = $fromDate;
}

if ($toDate !== "") {
    $sql .= " AND DATE(b.bill_date) <= :to_date";
    $params[":to_date"] = $toDate;
}

$sql .= " ORDER BY b.bill_date DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$bills = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Summary */

$totalBills = count($bills);
$totalBusiness = 0;
$totalReceived = 0;
$totalPending = 0;

foreach ($bills as $bill) {
    $totalBusiness += (float)$bill["settlement_amount"];
    $totalReceived += (float)$bill["total_received"];
    $totalPending += (float)$bill["balance"];
}

require_once __DIR__ . "/includes/layout.php";
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

/* MAIN CONTAINER */

.bills-container {
    width: 100%;
    max-width: 1500px;
    padding: 30px;
    margin: 0 auto;
    flex: 1;
    color: #f1f3f2;
    background: transparent;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    box-sizing: border-box;
}

.bills-container * {
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
}

/* PAGE HEADING */

.bills-container .page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 28px;
}

.bills-container .page-heading h2 {
    font-size: 23px;
    font-weight: 700;
    color: #f1f3f2;
    margin: 0;
}

/* BUTTONS */

.bills-container .create-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    padding: 11px 18px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    transition: 0.2s ease;
}

.bills-container .create-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

/* SUMMARY CARDS */

.bills-container .summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}

.bills-container .summary-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 22px;
    transition: 0.2s ease;
}

.bills-container .summary-card:hover {
    border-color: #c9a46a70;
    transform: translateY(-3px);
}

.bills-container .summary-card .stat-label {
    display: block;
    color: #929c98;
    font-size: 12px;
    font-weight: 500;
}

.bills-container .summary-card h3 {
    color: #f1f3f2;
    font-size: 25px;
    font-weight: 700;
    margin: 12px 0 0;
    overflow-wrap: anywhere;
}

/* FILTER AND TABLE CARDS */

.bills-container .filter-card,
.bills-container .table-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 20px;
}

/* FILTER FORM */

.bills-container .filter-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr auto;
    gap: 12px;
    align-items: end;
}

.bills-container .form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.bills-container .form-group label {
    color: #929c98;
    font-size: 12px;
    font-weight: 500;
}

.bills-container .form-group input {
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #25302e;
    border-radius: 8px;
    padding: 11px;
    width: 100%;
    min-height: 42px;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    outline: none;
    color-scheme: dark;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.bills-container .form-group input:focus {
    border-color: #c9a46a;
    box-shadow: 0 0 0 2px rgba(201, 164, 106, 0.12);
}

.bills-container .form-group input::placeholder {
    color: #78817e;
}

/* FILTER ACTIONS */

.bills-container .filter-actions {
    display: flex;
    gap: 8px;
}

.bills-container .filter-btn,
.bills-container .reset-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 11px 16px;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    font-weight: 600;
    transition: 0.2s ease;
    white-space: nowrap;
}

.bills-container .filter-btn {
    background: #1b2422;
    color: #e6e9e6;
}

.bills-container .filter-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

.bills-container .reset-btn {
    background: #1b2422;
    color: #e6e9e6;
}

.bills-container .reset-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

/* TABLE SECTION */

.bills-container .table-heading {
    display: flex;
    justify-content: space-between;
    margin-bottom: 20px;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.bills-container .table-heading h3 {
    color: #f1f3f2;
    margin: 0;
    font-size: 17px;
    font-weight: 600;
}

.bills-container .table-heading span {
    color: #899391;
    font-size: 12px;
}

.bills-container .table-wrapper {
    overflow-x: auto;
    width: 100%;
}

.bills-container .bills-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.bills-container .bills-table th {
    text-align: left;
    color: #87918d;
    font-size: 11px;
    font-weight: 600;
    padding: 13px 10px;
    border-bottom: 1px solid #293331;
    white-space: nowrap;
}

.bills-container .bills-table td {
    padding: 15px 10px;
    font-size: 12px;
    color: #f1f3f2;
    border-bottom: 1px solid #222b29;
}

.bills-container .bills-table tbody tr {
    transition: background 0.2s ease;
}

.bills-container .bills-table tbody tr:hover {
    background: #1b2422;
}

.bills-container .bills-table td small {
    display: inline-block;
    margin-top: 4px;
    color: #899391;
    font-size: 11px;
}

.bills-container .bill-number {
    color: #d4b47c !important;
    font-weight: 600;
    white-space: nowrap;
}

/* PAYMENT STATUS */

.bills-container .status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.bills-container .status.settled {
    background: #1b4935;
    color: #65d5a0;
}

.bills-container .status.partial {
    background: #4b3d1d;
    color: #e6c16d;
}

.bills-container .status.unpaid {
    background: #4a2424;
    color: #f18c8c;
}

/* VIEW BUTTON */

.bills-container .view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    padding: 7px 11px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 600;
    transition: 0.2s ease;
    white-space: nowrap;
}

.bills-container .view-btn:hover {
    background: #c9a46a;
    border-color: #c9a46a;
    color: #111;
}

/* EMPTY STATE */

.bills-container .empty-state {
    text-align: center;
    color: #899391;
    padding: 30px;
    font-size: 13px;
}

/* RESPONSIVE */

@media(max-width: 1100px) {

    .bills-container .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .bills-container .filter-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {

    .bills-container {
        padding: 20px 15px;
    }

    .bills-container .summary-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .bills-container .filter-grid {
        grid-template-columns: 1fr;
    }

    .bills-container .filter-actions {
        width: 100%;
    }

    .bills-container .filter-btn,
    .bills-container .reset-btn {
        flex: 1;
    }

    .bills-container .page-heading h2 {
        font-size: 22px;
    }

    .bills-container .table-card,
    .bills-container .filter-card {
        padding: 16px;
    }
}

</style>

<div class="bills-container">

    <div class="page-heading">
        <h2>My Bills</h2>

        <a href="billing.php" class="create-btn">
            + Create New Bill
        </a>
    </div>

    <div class="summary-grid">

        <div class="summary-card">
            <div class="stat-label">Total Bills</div>
            <h3><?= number_format($totalBills) ?></h3>
        </div>

        <div class="summary-card">
            <div class="stat-label">Total Business</div>
            <h3>₹<?= number_format($totalBusiness, 2) ?></h3>
        </div>

        <div class="summary-card">
            <div class="stat-label">Amount Received</div>
            <h3>₹<?= number_format($totalReceived, 2) ?></h3>
        </div>

        <div class="summary-card">
            <div class="stat-label">Pending Amount</div>
            <h3>₹<?= number_format($totalPending, 2) ?></h3>
        </div>

    </div>

    <div class="filter-card">

        <form method="GET" class="filter-grid">

            <div class="form-group">
                <label>Search Bill / Customer / Phone</label>
                <input
                    type="text"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Search here..."
                >
            </div>

            <div class="form-group">
                <label>From Date</label>
                <input
                    type="date"
                    name="from_date"
                    value="<?= e($fromDate) ?>"
                >
            </div>

            <div class="form-group">
                <label>To Date</label>
                <input
                    type="date"
                    name="to_date"
                    value="<?= e($toDate) ?>"
                >
            </div>

            <div class="filter-actions">
                <button type="submit" class="filter-btn">
                    Search
                </button>

                <a href="bills.php" class="reset-btn">
                    Reset
                </a>
            </div>

        </form>

    </div>

    <div class="table-card">

        <div class="table-heading">
            <h3>Bill History</h3>
            <span><?= count($bills) ?> Records</span>
        </div>

        <div class="table-wrapper">

            <table class="bills-table">

                <thead>
                    <tr>
                        <th>Bill Number</th>
                        <th>Customer</th>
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
                            <td colspan="8">
                                <div class="empty-state">
                                    No bills found.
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
                                    <?= e($bill["customer_name"] ?? "Walk-in Customer") ?>
                                    <br>
                                    <small><?= e($bill["customer_phone"] ?? "") ?></small>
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
