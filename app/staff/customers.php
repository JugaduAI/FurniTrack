<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireLogin();
requireRole("staff");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Customers";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$success = "";
$error = "";
$editCustomer = null;

/* Add / Edit Customer */

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        if (!hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"] ?? ""
        )) {
            throw new Exception("Invalid security token.");
        }

        $action = $_POST["action"] ?? "";

        $name = trim($_POST["name"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $address = trim($_POST["address"] ?? "");

        if ($name === "") {
            throw new Exception("Customer name is required.");
        }

        if (strlen($name) > 150) {
            throw new Exception("Customer name is too long.");
        }

        if (strlen($phone) > 30) {
            throw new Exception("Phone number is too long.");
        }

        if (strlen($address) > 500) {
            throw new Exception("Address is too long.");
        }

        /* CREATE CUSTOMER */

        if ($action === "add") {

            $stmt = $conn->prepare("
                INSERT INTO customers (name, phone, address)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $name,
                $phone,
                $address
            ]);

            $newCustomerId = (int)$conn->lastInsertId();

            logAudit(
                "CREATE",
                "Customers",
                "Staff added customer: " . $name .
                " (Customer ID: " . $newCustomerId .
                ", Phone: " . ($phone ?: "Not provided") . ")."
            );

            header("Location: customers.php?success=added");
            exit;
        }

        /* UPDATE CUSTOMER */

        if ($action === "edit") {

            $customerId = (int)($_POST["customer_id"] ?? 0);

            if ($customerId <= 0) {
                throw new Exception("Invalid customer.");
            }

            $check = $conn->prepare("
                SELECT id, name, phone, address
                FROM customers
                WHERE id = ?
            ");

            $check->execute([$customerId]);

            $oldCustomer = $check->fetch(PDO::FETCH_ASSOC);

            if (!$oldCustomer) {
                throw new Exception("Customer not found.");
            }

            $stmt = $conn->prepare("
                UPDATE customers
                SET name = ?, phone = ?, address = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $name,
                $phone,
                $address,
                $customerId
            ]);

            logAudit(
                "UPDATE",
                "Customers",
                "Staff updated customer ID: " . $customerId .
                ". Previous Name: " . $oldCustomer["name"] .
                ". New Name: " . $name .
                ". Previous Phone: " . ($oldCustomer["phone"] ?: "Not provided") .
                ". New Phone: " . ($phone ?: "Not provided") . "."
            );

            header("Location: customers.php?success=updated");
            exit;
        }

        throw new Exception("Invalid action.");

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

/* Success Messages */

if (($_GET["success"] ?? "") === "added") {
    $success = "Customer added successfully.";
}

if (($_GET["success"] ?? "") === "updated") {
    $success = "Customer updated successfully.";
}

/* Edit Customer Data */

$editId = (int)($_GET["edit"] ?? 0);

if ($editId > 0) {
    $stmt = $conn->prepare("
        SELECT id, name, phone, address
        FROM customers
        WHERE id = ?
    ");

    $stmt->execute([$editId]);

    $editCustomer = $stmt->fetch(PDO::FETCH_ASSOC);
}

/* Search */

$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        c.id,
        c.name,
        c.phone,
        c.address,
        c.created_at,
        COUNT(DISTINCT b.id) AS total_bills,
        COALESCE(SUM(b.settlement_amount), 0) AS total_business,
        COALESCE(SUM(b.balance), 0) AS pending_balance
    FROM customers c
    LEFT JOIN bills b ON b.customer_id = c.id
";

$params = [];

if ($search !== "") {
    $sql .= "
        WHERE
            c.name ILIKE ?
            OR c.phone ILIKE ?
    ";

    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

$sql .= "
    GROUP BY c.id
    ORDER BY c.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Summary */

$totalCustomers = (int)$conn->query("
    SELECT COUNT(*) FROM customers
")->fetchColumn();

$totalBills = (int)$conn->query("
    SELECT COUNT(*) FROM bills
")->fetchColumn();

$totalOutstanding = (float)$conn->query("
    SELECT COALESCE(SUM(balance), 0) FROM bills
")->fetchColumn();

require_once __DIR__ . "/includes/layout.php";
?>

<style>
.customers-container {
    padding: 25px;
    color: #f1f3f2;
}

.customers-container .page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.customers-container .page-heading h2 {
    color: #f1f3f2;
    margin: 0;
    font-size: 23px;
}

.customers-container .summary-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 22px;
}

.customers-container .summary-card,
.customers-container .content-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 20px;
    transition: border-color 0.2s ease;
}

.customers-container .summary-card:hover,
.customers-container .content-card:hover {
    border-color: #c9a46a70;
}

.customers-container .summary-card span {
    color: #929c98;
    font-size: 13px;
}

.customers-container .summary-card h3 {
    color: #d4b47c;
    font-size: 23px;
    margin: 12px 0 0;
}

.customers-container .content-card {
    margin-bottom: 20px;
}

.customers-container .content-card h3 {
    color: #d4b47c;
    font-size: 16px;
    margin: 0 0 20px;
}

.customers-container .form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.customers-container .form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.customers-container .form-group label {
    color: #929c98;
    font-size: 13px;
}

.customers-container .form-group input,
.customers-container .form-group textarea,
.customers-container .search-form input {
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 12px;
    width: 100%;
    outline: none;
}

.customers-container .form-group input:focus,
.customers-container .form-group textarea:focus,
.customers-container .search-form input:focus {
    border-color: #c9a46a;
}

.customers-container .form-group textarea {
    min-height: 75px;
    resize: vertical;
}

.customers-container .form-group input::placeholder,
.customers-container .form-group textarea::placeholder,
.customers-container .search-form input::placeholder {
    color: #78817e;
}

.customers-container .full-width {
    grid-column: 1 / -1;
}

.customers-container .gold-btn {
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 11px 18px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.2s ease;
}

.customers-container .gold-btn:hover {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}

.customers-container .secondary-btn {
    display: inline-block;
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 10px 15px;
    text-decoration: none;
    cursor: pointer;
    transition: 0.2s ease;
}

.customers-container .secondary-btn:hover {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}

.customers-container .search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.customers-container .search-form input {
    flex: 1;
    min-width: 0;
}

.customers-container .table-wrapper {
    overflow-x: auto;
}

.customers-container .customers-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.customers-container .customers-table th,
.customers-container .customers-table td {
    padding: 13px 11px;
    border-bottom: 1px solid #222b29;
    text-align: left;
}

.customers-container .customers-table th {
    color: #87918d;
    font-size: 11px;
    text-transform: uppercase;
    border-bottom: 1px solid #293331;
}

.customers-container .customers-table td {
    color: #f1f3f2;
    font-size: 13px;
}

.customers-container .customers-table tbody tr:hover {
    background: #131a1a;
}

.customers-container .customer-name {
    color: #d4b47c !important;
    font-weight: 600;
}

.customers-container .table-actions {
    display: flex;
    gap: 8px;
}

.customers-container .action-link {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 6px;
    background: #1b2422;
    border: 1px solid #303d38;
    color: #e6e9e6;
    text-decoration: none;
    font-size: 12px;
    transition: 0.2s ease;
}

.customers-container .action-link:hover {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}

.customers-container .edit-link {
    background: #4b3d1d;
    color: #e6c16d;
    border-color: #4b3d1d;
}

.customers-container .edit-link:hover {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}

.customers-container .alert {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.customers-container .alert-success {
    background: #1b4935;
    color: #65d5a0;
}

.customers-container .alert-error {
    background: #4a2424;
    color: #f18c8c;
}

.customers-container .empty-state {
    text-align: center;
    padding: 35px;
    color: #899391;
}

@media(max-width: 750px) {
    .customers-container .summary-grid {
        grid-template-columns: 1fr 1fr;
    }

    .customers-container .form-grid {
        grid-template-columns: 1fr;
    }

    .customers-container .full-width {
        grid-column: auto;
    }
}

@media(max-width: 500px) {
    .customers-container {
        padding: 15px;
    }

    .customers-container .summary-grid {
        grid-template-columns: 1fr;
    }

    .customers-container .search-form {
        flex-direction: column;
    }
}
</style>

<div class="customers-container">

    <div class="page-heading">
        <h2>Customers</h2>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <div class="summary-grid">

        <div class="summary-card">
            <span>Total Customers</span>
            <h3><?= number_format($totalCustomers) ?></h3>
        </div>

        <div class="summary-card">
            <span>Total Business Bills</span>
            <h3><?= number_format($totalBills) ?></h3>
        </div>

        <div class="summary-card">
            <span>Pending Customer Balance</span>
            <h3>₹<?= number_format($totalOutstanding, 2) ?></h3>
        </div>

    </div>

    <div class="content-card">

        <h3>
            <?= $editCustomer ? "Edit Customer" : "Add New Customer" ?>
        </h3>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="<?= $editCustomer ? "edit" : "add" ?>"
            >

            <?php if ($editCustomer): ?>
                <input
                    type="hidden"
                    name="customer_id"
                    value="<?= (int)$editCustomer["id"] ?>"
                >
            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group">
                    <label>Customer Name *</label>

                    <input
                        type="text"
                        name="name"
                        maxlength="150"
                        value="<?= e($editCustomer["name"] ?? "") ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Phone Number</label>

                    <input
                        type="text"
                        name="phone"
                        maxlength="30"
                        value="<?= e($editCustomer["phone"] ?? "") ?>"
                    >
                </div>

                <div class="form-group full-width">
                    <label>Address</label>

                    <textarea name="address" maxlength="500"><?= e($editCustomer["address"] ?? "") ?></textarea>
                </div>

                <div class="full-width">

                    <button type="submit" class="gold-btn">
                        <?= $editCustomer ? "Update Customer" : "Save Customer" ?>
                    </button>

                    <?php if ($editCustomer): ?>
                        <a href="customers.php" class="secondary-btn">
                            Cancel
                        </a>
                    <?php endif; ?>

                </div>

            </div>

        </form>

    </div>

    <div class="content-card">

        <h3>Customer Directory</h3>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search customer name or phone..."
                value="<?= e($search) ?>"
            >

            <button type="submit" class="gold-btn">
                Search
            </button>

            <a href="customers.php" class="secondary-btn">
                Reset
            </a>

        </form>

        <div class="table-wrapper">

            <table class="customers-table">

                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Total Bills</th>
                        <th>Total Business</th>
                        <th>Pending Balance</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($customers)): ?>

                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    No customers found.
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($customers as $customer): ?>

                            <tr>

                                <td class="customer-name">
                                    <?= e($customer["name"]) ?>
                                </td>

                                <td>
                                    <?= e($customer["phone"] ?: "-") ?>
                                </td>

                                <td>
                                    <?= number_format((int)$customer["total_bills"]) ?>
                                </td>

                                <td>
                                    ₹<?= number_format((float)$customer["total_business"], 2) ?>
                                </td>

                                <td>
                                    ₹<?= number_format((float)$customer["pending_balance"], 2) ?>
                                </td>

                                <td>
                                    <?= date("d M Y", strtotime($customer["created_at"])) ?>
                                </td>

                                <td>
                                    <div class="table-actions">

                                        <a
                                            href="customer_details.php?id=<?= (int)$customer["id"] ?>"
                                            class="action-link"
                                        >
                                            View
                                        </a>

                                        <a
                                            href="customers.php?edit=<?= (int)$customer["id"] ?>"
                                            class="action-link edit-link"
                                        >
                                            Edit
                                        </a>

                                    </div>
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
