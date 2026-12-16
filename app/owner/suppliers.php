<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireLogin();
requireRole("owner");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$pageTitle = "Supplier Management";

$success = "";
$error = "";
$editSupplier = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
            throw new Exception("Invalid request. Please refresh the page.");
        }

        $action = $_POST["action"] ?? "";

        if ($action === "save") {
            $id = (int)($_POST["id"] ?? 0);
            $name = trim($_POST["name"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $address = trim($_POST["address"] ?? "");

            if ($name === "") {
                throw new Exception("Supplier name is required.");
            }

            if (strlen($name) > 150 || strlen($phone) > 30) {
                throw new Exception("Supplier details are too long.");
            }

            if ($id > 0) {
                $stmt = $conn->prepare("
                    UPDATE suppliers
                    SET name = ?, phone = ?, address = ?
                    WHERE id = ?
                ");

                $stmt->execute([$name, $phone, $address, $id]);

                logAudit(
                    "UPDATE",
                    "Suppliers",
                    "Updated supplier: " . $name . " (ID: " . $id . ")"
                );

                $success = "Supplier updated successfully.";

            } else {
                $stmt = $conn->prepare("
                    INSERT INTO suppliers (name, phone, address)
                    VALUES (?, ?, ?)
                ");

                $stmt->execute([$name, $phone, $address]);

                $newSupplierId = (int)$conn->lastInsertId();

                logAudit(
                    "CREATE",
                    "Suppliers",
                    "Added supplier: " . $name . " (ID: " . $newSupplierId . ")"
                );

                $success = "Supplier added successfully.";
            }

        } elseif ($action === "delete") {
            $id = (int)($_POST["id"] ?? 0);

            if ($id <= 0) {
                throw new Exception("Invalid supplier.");
            }

            $checkStmt = $conn->prepare("
                SELECT COUNT(*)
                FROM purchases
                WHERE supplier_id = ?
            ");

            $checkStmt->execute([$id]);

            $purchaseCount = (int)$checkStmt->fetchColumn();

            if ($purchaseCount > 0) {
                throw new Exception("This supplier has purchase records and cannot be deleted.");
            }

            $nameStmt = $conn->prepare("
                SELECT name
                FROM suppliers
                WHERE id = ?
            ");

            $nameStmt->execute([$id]);

            $deletedSupplierName = $nameStmt->fetchColumn();

            $deleteStmt = $conn->prepare("
                DELETE FROM suppliers
                WHERE id = ?
            ");

            $deleteStmt->execute([$id]);

            logAudit(
                "DELETE",
                "Suppliers",
                "Deleted supplier: " . $deletedSupplierName . " (ID: " . $id . ")"
            );

            $success = "Supplier deleted successfully.";
        }

    } catch (PDOException $e) {
        $error = "Database error. Please try again.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET["edit"])) {
    $editId = (int)$_GET["edit"];

    $stmt = $conn->prepare("
        SELECT *
        FROM suppliers
        WHERE id = ?
    ");

    $stmt->execute([$editId]);

    $editSupplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$editSupplier) {
        $error = "Supplier not found.";
    }
}

$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        s.id,
        s.name,
        s.phone,
        s.address,
        COUNT(p.id) AS total_purchases,
        COALESCE(SUM(p.total_amount), 0) AS purchase_amount,
        MAX(p.purchase_date) AS last_purchase
    FROM suppliers s
    LEFT JOIN purchases p ON p.supplier_id = s.id
    WHERE 1=1
";

$params = [];

if ($search !== "") {
    $sql .= " AND (s.name ILIKE ? OR s.phone ILIKE ?)";

    $term = "%" . $search . "%";

    $params[] = $term;
    $params[] = $term;
}

$sql .= "
    GROUP BY s.id, s.name, s.phone, s.address
    ORDER BY s.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalSuppliers = (int)$conn->query("
    SELECT COUNT(*) FROM suppliers
")->fetchColumn();

$totalPurchases = (int)$conn->query("
    SELECT COUNT(*) FROM purchases
")->fetchColumn();

$totalPurchaseAmount = (float)$conn->query("
    SELECT COALESCE(SUM(total_amount), 0) FROM purchases
")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supplier Management | ELEV-IQ FurniTrack</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #090b10;
            color: #f1f1f1;
            font-family: Arial, sans-serif;
        }

        .container {
            width: 100%;
            max-width: 1450px;
            margin: auto;
            padding: 30px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 28px;
        }

        .page-heading h1 {
            font-size: 27px;
        }

        .page-heading p {
            color: #9298a5;
            font-size: 13px;
            margin-top: 7px;
        }

        .back-btn {
            background: #d6ad60;
            color: #111;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: bold;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #12161e;
            border: 1px solid #252b36;
            padding: 22px;
            border-radius: 11px;
        }

        .stat-card p {
            color: #9298a5;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 25px;
            color: #e4bd72;
        }

        .main-grid {
            display: grid;
            grid-template-columns: 350px 1fr;
            gap: 22px;
            align-items: start;
        }

        .section {
            background: #12161e;
            border: 1px solid #252b36;
            border-radius: 11px;
            padding: 22px;
        }

        .section h2 {
            font-size: 18px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            color: #d8dbe2;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            background: #090d14;
            border: 1px solid #303846;
            color: #fff;
            padding: 12px;
            border-radius: 7px;
            outline: none;
            font-size: 13px;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #d6ad60;
        }

        .form-group textarea {
            min-height: 90px;
            resize: vertical;
        }

        .submit-btn {
            width: 100%;
            background: #d6ad60;
            color: #111;
            border: none;
            padding: 13px;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .cancel-btn {
            display: block;
            text-align: center;
            color: #9298a5;
            text-decoration: none;
            font-size: 13px;
            margin-top: 15px;
        }

        .alert {
            padding: 13px 15px;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .success {
            background: rgba(34, 197, 94, 0.12);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.25);
        }

        .error {
            background: rgba(239, 68, 68, 0.12);
            color: #f87171;
            border: 1px solid rgba(239, 68, 68, 0.25);
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
            background: #090d14;
            border: 1px solid #303846;
            color: #fff;
            padding: 12px;
            border-radius: 7px;
            outline: none;
        }

        .search-btn {
            background: #d6ad60;
            color: #111;
            border: none;
            padding: 0 18px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th {
            color: #d6ad60;
            font-size: 12px;
            text-align: left;
            padding: 14px 12px;
            border-bottom: 1px solid #303846;
            white-space: nowrap;
        }

        td {
            padding: 15px 12px;
            border-bottom: 1px solid #252b36;
            font-size: 13px;
            color: #d2d5dc;
        }

        td strong {
            color: #fff;
        }

        .action-btn {
            display: inline-block;
            text-decoration: none;
            padding: 7px 10px;
            border-radius: 5px;
            font-size: 11px;
            margin: 2px;
        }

        .edit-btn {
            background: rgba(59, 130, 246, 0.15);
            color: #60a5fa;
        }

        .delete-btn {
            background: rgba(239, 68, 68, 0.15);
            color: #f87171;
            border: none;
            cursor: pointer;
        }

        .history-btn {
            background: rgba(214, 173, 96, 0.15);
            color: #e4bd72;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #9298a5;
        }

        @media(max-width: 1000px) {
            .main-grid {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 650px) {
            .container {
                padding: 17px;
            }

            .page-heading {
                flex-direction: column;
                align-items: flex-start;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .search-form {
                flex-direction: column;
            }

            .search-btn {
                padding: 12px;
            }
        }
    </style>
</head>

<body>

    <?php require_once __DIR__ . "/includes/layout.php"; ?>

    <div class="container">

        <div class="page-heading">
            <div>
                <h1>Supplier Management</h1>
                <p>Manage showroom suppliers and purchase records.</p>
            </div>

            <a href="dashboard.php" class="back-btn">
                ← Dashboard
            </a>
        </div>

        <?php if ($success): ?>
            <div class="alert success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="stats">

            <div class="stat-card">
                <p>Total Suppliers</p>
                <h2><?= number_format($totalSuppliers) ?></h2>
            </div>

            <div class="stat-card">
                <p>Total Purchase Records</p>
                <h2><?= number_format($totalPurchases) ?></h2>
            </div>

            <div class="stat-card">
                <p>Total Purchase Amount</p>
                <h2>₹<?= number_format($totalPurchaseAmount, 2) ?></h2>
            </div>

        </div>

        <div class="main-grid">

            <div class="section">

                <h2>
                    <?= $editSupplier ? "Edit Supplier" : "Add New Supplier" ?>
                </h2>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                    >

                    <input type="hidden" name="action" value="save">

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int)($editSupplier["id"] ?? 0) ?>"
                    >

                    <div class="form-group">
                        <label>Supplier Name *</label>

                        <input
                            type="text"
                            name="name"
                            maxlength="150"
                            value="<?= htmlspecialchars($editSupplier["name"] ?? "") ?>"
                            placeholder="Enter supplier name"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Phone Number</label>

                        <input
                            type="text"
                            name="phone"
                            maxlength="30"
                            value="<?= htmlspecialchars($editSupplier["phone"] ?? "") ?>"
                            placeholder="Enter phone number"
                        >
                    </div>

                    <div class="form-group">
                        <label>Address</label>

                        <textarea
                            name="address"
                            placeholder="Enter supplier address"
                        ><?= htmlspecialchars($editSupplier["address"] ?? "") ?></textarea>
                    </div>

                    <button type="submit" class="submit-btn">
                        <?= $editSupplier ? "Update Supplier" : "Save Supplier" ?>
                    </button>

                    <?php if ($editSupplier): ?>
                        <a href="suppliers.php" class="cancel-btn">
                            Cancel Editing
                        </a>
                    <?php endif; ?>

                </form>

            </div>

            <div class="section">

                <h2>All Suppliers</h2>

                <form method="GET" class="search-form">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search supplier name or phone..."
                        value="<?= htmlspecialchars($search) ?>"
                    >

                    <button type="submit" class="search-btn">
                        Search
                    </button>

                </form>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Supplier</th>
                                <th>Phone</th>
                                <th>Total Purchases</th>
                                <th>Purchase Amount</th>
                                <th>Last Purchase</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (count($suppliers) > 0): ?>

                                <?php foreach ($suppliers as $supplier): ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?= htmlspecialchars($supplier["name"]) ?>
                                            </strong>

                                            <br>

                                            <small>
                                                <?= htmlspecialchars($supplier["address"] ?? "") ?>
                                            </small>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars($supplier["phone"] ?? "-") ?>
                                        </td>

                                        <td>
                                            <?= number_format((int)$supplier["total_purchases"]) ?>
                                        </td>

                                        <td>
                                            ₹<?= number_format((float)$supplier["purchase_amount"], 2) ?>
                                        </td>

                                        <td>
                                            <?= $supplier["last_purchase"]
                                                ? date("d M Y", strtotime($supplier["last_purchase"]))
                                                : "-" ?>
                                        </td>

                                        <td>

                                            <a
                                                href="suppliers.php?edit=<?= (int)$supplier["id"] ?>"
                                                class="action-btn edit-btn"
                                            >
                                                Edit
                                            </a>

                                            <?php if ((int)$supplier["total_purchases"] > 0): ?>

                                                <a
                                                    href="purchase_history.php?search=<?= urlencode($supplier["name"]) ?>"
                                                    class="action-btn history-btn"
                                                >
                                                    History
                                                </a>

                                            <?php else: ?>

                                                <form
                                                    method="POST"
                                                    style="display:inline;"
                                                    onsubmit="return confirm('Delete this supplier?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="delete"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="id"
                                                        value="<?= (int)$supplier["id"] ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="action-btn delete-btn"
                                                    >
                                                        Delete
                                                    </button>

                                                </form>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="6" class="empty">
                                        No suppliers found.
                                    </td>
                                </tr>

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
