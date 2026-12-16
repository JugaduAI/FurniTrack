<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireRole("owner");

$pageTitle = "Customer Management";

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        die("Invalid request token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "save_customer") {
        $customer_id = (int)($_POST["customer_id"] ?? 0);
        $name = trim($_POST["name"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $address = trim($_POST["address"] ?? "");

        if ($name === "") {
            $message = "Customer name is required.";
            $message_type = "error";

        } elseif (strlen($name) > 100 || strlen($phone) > 20) {
            $message = "Customer details exceed the allowed length.";
            $message_type = "error";

        } else {
            try {
                if ($customer_id > 0) {
                    $stmt = $conn->prepare("
                        UPDATE customers
                        SET name = ?, phone = ?, address = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $name,
                        $phone,
                        $address,
                        $customer_id
                    ]);

                    logAudit(
                        "UPDATE",
                        "Customers",
                        "Updated customer: " . $name . " (ID: " . $customer_id . ")"
                    );

                    $message = "Customer updated successfully.";

                } else {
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
                        "Added customer: " . $name . " (ID: " . $newCustomerId . ")"
                    );

                    $message = "Customer added successfully.";
                }

                $message_type = "success";

            } catch (PDOException $e) {
                $message = "Unable to save customer. Please try again.";
                $message_type = "error";
            }
        }
    }

    if ($action === "delete_customer") {
        $customer_id = (int)($_POST["customer_id"] ?? 0);

        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM bills
            WHERE customer_id = ?
        ");

        $stmt->execute([$customer_id]);

        $bill_count = (int)$stmt->fetchColumn();

        if ($bill_count > 0) {
            $message = "This customer has existing bills and cannot be deleted.";
            $message_type = "error";

        } else {
            $nameStmt = $conn->prepare("
                SELECT name
                FROM customers
                WHERE id = ?
            ");

            $nameStmt->execute([$customer_id]);

            $deletedCustomerName = $nameStmt->fetchColumn();

            $stmt = $conn->prepare("
                DELETE FROM customers
                WHERE id = ?
            ");

            $stmt->execute([$customer_id]);

            if ($stmt->rowCount() > 0) {
                logAudit(
                    "DELETE",
                    "Customers",
                    "Deleted customer: " . $deletedCustomerName . " (ID: " . $customer_id . ")"
                );
            }

            $message = "Customer deleted successfully.";
            $message_type = "success";
        }
    }

    if ($message !== "") {
        $_SESSION["customer_flash_message"] = $message;
        $_SESSION["customer_flash_type"] = $message_type;
    }

    header("Location: customers.php");
    exit;
}

if (isset($_SESSION["customer_flash_message"])) {
    $message = $_SESSION["customer_flash_message"];
    $message_type = $_SESSION["customer_flash_type"] ?? "success";

    unset($_SESSION["customer_flash_message"]);
    unset($_SESSION["customer_flash_type"]);
}

$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        c.id,
        c.name,
        c.phone,
        c.address,
        c.created_at,
        COUNT(b.id) AS total_bills,
        COALESCE(SUM(b.settlement_amount), 0) AS total_business
    FROM customers c
    LEFT JOIN bills b ON c.id = b.customer_id
    WHERE 1=1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            c.name ILIKE ?
            OR c.phone ILIKE ?
        )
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

$total_customers = count($customers);
$total_bills = 0;
$total_business = 0;

foreach ($customers as $customer) {
    $total_bills += $customer["total_bills"];
    $total_business += $customer["total_business"];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Management | ELEV-IQ FurniTrack</title>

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
            width: 94%;
            max-width: 1450px;
            margin: auto;
            padding: 35px 0;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .page-title h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .page-title p {
            color: #9299a6;
            font-size: 13px;
        }

        .add-btn {
            padding: 12px 19px;
            background: #e8bd70;
            color: #111111;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }

        .add-btn:hover {
            background: #f2d092;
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

        .message {
            padding: 14px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .success {
            background: #10291e;
            border: 1px solid #226b45;
            color: #73dca2;
        }

        .error {
            background: #301719;
            border: 1px solid #773238;
            color: #ff9299;
        }

        .search-box {
            background: #11151d;
            border: 1px solid #252b35;
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 22px;
        }

        .search-form {
            display: flex;
            gap: 12px;
        }

        .search-form input {
            flex: 1;
            padding: 13px;
            background: #090d14;
            border: 1px solid #303744;
            border-radius: 7px;
            color: #ffffff;
            outline: none;
        }

        .search-form input:focus {
            border-color: #e8bd70;
        }

        .search-btn {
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
            display: flex;
            align-items: center;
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
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        th {
            background: #171d27;
            color: #aeb5c1;
            font-size: 12px;
            font-weight: 500;
            text-align: left;
            padding: 16px 18px;
        }

        td {
            padding: 17px 18px;
            border-bottom: 1px solid #252b35;
            font-size: 13px;
            color: #e2e5ea;
        }

        tr:hover td {
            background: #151b25;
        }

        .customer-name {
            color: #ffffff;
            font-weight: bold;
        }

        .customer-id {
            display: block;
            color: #9299a6;
            font-size: 11px;
            margin-top: 5px;
        }

        .amount {
            color: #e8bd70;
            font-weight: bold;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .view-btn {
            display: inline-block;
            padding: 8px 12px;
            border: 1px solid #69532f;
            border-radius: 6px;
            background: #30271a;
            color: #e8bd70;
            text-decoration: none;
            font-size: 11px;
            transition: 0.3s;
        }

        .view-btn:hover {
            background: #e8bd70;
            color: #111111;
        }

        .edit-btn,
        .delete-btn {
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 11px;
            cursor: pointer;
            border: 1px solid;
        }

        .edit-btn {
            background: #252b35;
            color: #e8bd70;
            border-color: #69532f;
        }

        .delete-btn {
            background: #301719;
            color: #ff9299;
            border-color: #773238;
        }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #9299a6;
        }

        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.75);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            width: 100%;
            max-width: 500px;
            background: #11151d;
            border: 1px solid #303744;
            border-radius: 13px;
            padding: 25px;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }

        .modal-header h2 {
            font-size: 20px;
            color: #e8bd70;
        }

        .close-btn {
            background: transparent;
            border: none;
            color: #ffffff;
            font-size: 25px;
            cursor: pointer;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            color: #b7bdc8;
            font-size: 12px;
            margin-bottom: 9px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            background: #090d14;
            border: 1px solid #303744;
            border-radius: 7px;
            color: #ffffff;
            outline: none;
            resize: vertical;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #e8bd70;
        }

        .save-btn {
            width: 100%;
            padding: 13px;
            background: #e8bd70;
            color: #111111;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 5px;
        }

        @media (max-width: 800px) {
            .stats {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 600px) {
            .container {
                width: 92%;
                padding: 22px 0;
            }

            .topbar {
                flex-direction: column;
                align-items: flex-start;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .search-form {
                flex-direction: column;
            }

            .search-btn,
            .reset-btn {
                justify-content: center;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="container">

    <div class="topbar">
        <div class="page-title">
            <h1>Customer Management</h1>
            <p>Manage showroom customers and their records.</p>
        </div>

        <button class="add-btn" onclick="openAddModal()">
            + Add Customer
        </button>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= $message_type ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="stats">

        <div class="stat-card">
            <p>Total Customers</p>
            <h2><?= number_format($total_customers) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Bills</p>
            <h2><?= number_format($total_bills) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Business</p>
            <h2>₹<?= number_format($total_business, 2) ?></h2>
        </div>

    </div>

    <div class="search-box">
        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search customer by name or phone..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <button type="submit" class="search-btn">
                Search
            </button>

            <a href="customers.php" class="reset-btn">
                Reset
            </a>

        </form>
    </div>

    <div class="table-box">

        <div class="table-header">
            <h3>All Customers</h3>
        </div>

        <div class="table-wrapper">

            <?php if (count($customers) > 0): ?>

                <table>

                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Address</th>
                            <th>Total Bills</th>
                            <th>Total Business</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($customers as $customer): ?>

                            <tr>

                                <td>
                                    <span class="customer-name">
                                        <?= htmlspecialchars($customer["name"]) ?>
                                    </span>

                                    <span class="customer-id">
                                        ID: #<?= $customer["id"] ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($customer["phone"] ?: "Not Added") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($customer["address"] ?: "Not Added") ?>
                                </td>

                                <td>
                                    <?= number_format($customer["total_bills"]) ?>
                                </td>

                                <td class="amount">
                                    ₹<?= number_format($customer["total_business"], 2) ?>
                                </td>

                                <td>
                                    <?= date("d M Y", strtotime($customer["created_at"])) ?>
                                </td>

                                <td>
                                    <div class="action-buttons">

                                        <a
                                            href="customer_details.php?id=<?= (int)$customer["id"] ?>"
                                            class="view-btn"
                                        >
                                            Profile
                                        </a>

                                        <button
                                            type="button"
                                            class="edit-btn"
                                            onclick='openEditModal(
                                                <?= (int)$customer["id"] ?>,
                                                <?= json_encode($customer["name"]) ?>,
                                                <?= json_encode($customer["phone"] ?? "") ?>,
                                                <?= json_encode($customer["address"] ?? "") ?>
                                            )'
                                        >
                                            Edit
                                        </button>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Are you sure you want to delete this customer?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete_customer"
                                            >

                                            <input
                                                type="hidden"
                                                name="customer_id"
                                                value="<?= (int)$customer["id"] ?>"
                                            >

                                            <button type="submit" class="delete-btn">
                                                Delete
                                            </button>

                                        </form>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">
                    <h3>No Customers Found</h3>
                    <p>Add your first customer to get started.</p>
                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<div class="modal" id="customerModal">

    <div class="modal-content">

        <div class="modal-header">
            <h2 id="modalTitle">Add New Customer</h2>

            <button class="close-btn" onclick="closeModal()">
                &times;
            </button>
        </div>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <input type="hidden" name="action" value="save_customer">

            <input
                type="hidden"
                name="customer_id"
                id="customer_id"
                value="0"
            >

            <div class="form-group">
                <label>Customer Name *</label>

                <input
                    type="text"
                    name="name"
                    id="customer_name"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label>Phone Number</label>

                <input
                    type="tel"
                    name="phone"
                    id="customer_phone"
                    maxlength="20"
                >
            </div>

            <div class="form-group">
                <label>Address</label>

                <textarea
                    name="address"
                    id="customer_address"
                    rows="3"
                ></textarea>
            </div>

            <button type="submit" class="save-btn">
                Save Customer
            </button>

        </form>

    </div>

</div>

<script>
    const modal = document.getElementById("customerModal");

    function openAddModal() {
        document.getElementById("modalTitle").textContent = "Add New Customer";
        document.getElementById("customer_id").value = "0";
        document.getElementById("customer_name").value = "";
        document.getElementById("customer_phone").value = "";
        document.getElementById("customer_address").value = "";

        modal.classList.add("active");
    }

    function openEditModal(id, name, phone, address) {
        document.getElementById("modalTitle").textContent = "Edit Customer";
        document.getElementById("customer_id").value = id;
        document.getElementById("customer_name").value = name;
        document.getElementById("customer_phone").value = phone;
        document.getElementById("customer_address").value = address;

        modal.classList.add("active");
    }

    function closeModal() {
        modal.classList.remove("active");
    }

    modal.addEventListener("click", function(event) {
        if (event.target === modal) {
            closeModal();
        }
    });
</script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
