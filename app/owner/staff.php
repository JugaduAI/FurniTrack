<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireRole("owner");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$pageTitle = "Staff Management";

$message = "";
$error = "";

// CREATE STAFF

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "create") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $name = trim($_POST["name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $password = $_POST["password"] ?? "";

        if ($name === "" || $username === "" || $password === "") {
            $error = "All fields are required.";
        } elseif (strlen($name) > 150 || strlen($username) > 100) {
            $error = "Name or username is too long.";
        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";
        } else {

            $stmt = $conn->prepare("
                SELECT id FROM users
                WHERE username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);

            if ($stmt->fetch()) {
                $error = "This username is already taken.";
            } else {

                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $conn->prepare("
                    INSERT INTO users (name, username, password, role)
                    VALUES (?, ?, ?, 'staff')
                ");

                $stmt->execute([
                    $name,
                    $username,
                    $hashedPassword
                ]);

                $newStaffId = (int)$conn->lastInsertId();

                // AUDIT LOG
                logAudit(
                    "CREATE",
                    "Staff Management",
                    "Created staff account: " . $name .
                    " | Username: " . $username .
                    " | Staff ID: " . $newStaffId
                );

                $message = "Staff account created successfully.";
            }
        }
    }
}

// UPDATE STAFF DETAILS

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $staffId = (int)($_POST["staff_id"] ?? 0);
        $name = trim($_POST["name"] ?? "");
        $username = trim($_POST["username"] ?? "");

        if ($staffId <= 0 || $name === "" || $username === "") {
            $error = "Please enter valid staff details.";
        } elseif (strlen($name) > 150 || strlen($username) > 100) {
            $error = "Name or username is too long.";
        } else {

            $stmt = $conn->prepare("
                SELECT id FROM users
                WHERE username = ? AND id != ?
                LIMIT 1
            ");

            $stmt->execute([$username, $staffId]);

            if ($stmt->fetch()) {
                $error = "This username is already used by another account.";
            } else {

                // VERIFY STAFF ACCOUNT
                $staffCheck = $conn->prepare("
                    SELECT id, name, username
                    FROM users
                    WHERE id = ? AND role = 'staff'
                    LIMIT 1
                ");

                $staffCheck->execute([$staffId]);
                $existingStaff = $staffCheck->fetch(PDO::FETCH_ASSOC);

                if (!$existingStaff) {

                    $error = "Staff account not found.";

                } else {

                    $stmt = $conn->prepare("
                        UPDATE users
                        SET name = ?, username = ?
                        WHERE id = ? AND role = 'staff'
                    ");

                    $stmt->execute([
                        $name,
                        $username,
                        $staffId
                    ]);

                    // AUDIT LOG
                    logAudit(
                        "UPDATE",
                        "Staff Management",
                        "Updated staff account ID: " . $staffId .
                        " | Previous Name: " . $existingStaff["name"] .
                        " | New Name: " . $name .
                        " | Previous Username: " . $existingStaff["username"] .
                        " | New Username: " . $username
                    );

                    $message = "Staff details updated successfully.";
                }
            }
        }
    }
}

// RESET STAFF PASSWORD

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "reset_password") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $staffId = (int)($_POST["staff_id"] ?? 0);
        $newPassword = $_POST["new_password"] ?? "";

        if ($staffId <= 0) {
            $error = "Invalid staff account.";
        } elseif (strlen($newPassword) < 8) {
            $error = "New password must contain at least 8 characters.";
        } else {

            // VERIFY STAFF ACCOUNT
            $staffCheck = $conn->prepare("
                SELECT id, name, username
                FROM users
                WHERE id = ? AND role = 'staff'
                LIMIT 1
            ");

            $staffCheck->execute([$staffId]);
            $staff = $staffCheck->fetch(PDO::FETCH_ASSOC);

            if (!$staff) {

                $error = "Staff account not found.";

            } else {

                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

                $stmt = $conn->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE id = ? AND role = 'staff'
                ");

                $stmt->execute([
                    $hashedPassword,
                    $staffId
                ]);

                if ($stmt->rowCount() > 0) {

                    // AUDIT LOG
                    logAudit(
                        "PASSWORD_RESET",
                        "Staff Management",
                        "Password reset for staff: " . $staff["name"] .
                        " | Username: " . $staff["username"] .
                        " | Staff ID: " . $staffId
                    );

                    $message = "Staff password reset successfully.";

                } else {

                    $error = "Password reset could not be completed.";
                }
            }
        }
    }
}

// FETCH STAFF

$stmt = $conn->query("
    SELECT id, name, username, created_at
    FROM users
    WHERE role = 'staff'
    ORDER BY id DESC
");

$staffMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// EDIT STAFF

$editStaff = null;

if (isset($_GET["edit"])) {

    $editId = (int)$_GET["edit"];

    $stmt = $conn->prepare("
        SELECT id, name, username
        FROM users
        WHERE id = ? AND role = 'staff'
        LIMIT 1
    ");

    $stmt->execute([$editId]);
    $editStaff = $stmt->fetch(PDO::FETCH_ASSOC);
}

$totalStaff = count($staffMembers);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title> ELEV-IQ FurniTrack| Staff Management</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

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
            width: 100%;
            max-width: 1250px;
            margin: auto;
            padding: 35px;
            flex: 1;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            font-size: 27px;
            margin-bottom: 7px;
        }

        .page-heading p {
            color: #899391;
            font-size: 13px;
        }

        .message {
            background: #173c2c;
            color: #75dfaa;
            border: 1px solid #286346;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .error {
            background: #472323;
            color: #ff9999;
            border: 1px solid #713838;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .summary-card {
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .summary-label {
            color: #929c98;
            font-size: 12px;
            margin-bottom: 12px;
        }

        .summary-value {
            color: #d4b47c;
            font-size: 26px;
            font-weight: 700;
        }

        .panel {
            background: #131a1a;
            border: 1px solid #25302e;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .panel h2 {
            font-size: 17px;
            margin-bottom: 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 17px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-size: 12px;
            color: #aab2ae;
        }

        .form-group input {
            width: 100%;
            background: #0b0f10;
            border: 1px solid #303d38;
            color: #ffffff;
            padding: 13px;
            border-radius: 7px;
            outline: none;
            font-family: inherit;
        }

        .form-group input:focus {
            border-color: #c9a46a;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .primary-btn {
            background: #c9a46a;
            color: #111;
            border: none;
            padding: 12px 22px;
            border-radius: 7px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-size: 12px;
        }

        .cancel-btn {
            background: #202a27;
            color: #e5e9e6;
            border: 1px solid #303d38;
            padding: 12px 22px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 12px;
            cursor: pointer;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        th {
            text-align: left;
            color: #87918d;
            font-size: 11px;
            font-weight: 500;
            padding: 14px 10px;
            border-bottom: 1px solid #293331;
        }

        td {
            padding: 15px 10px;
            font-size: 12px;
            border-bottom: 1px solid #222b29;
        }

        .staff-badge {
            background: #c9a46a18;
            color: #d7b67e;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
        }

        .edit-btn {
            background: #273b35;
            color: #7bd7a9;
            padding: 7px 11px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 11px;
            border: none;
            cursor: pointer;
        }

        .reset-btn {
            background: #49391d;
            color: #e6c16d;
            padding: 7px 11px;
            border-radius: 6px;
            font-size: 11px;
            border: none;
            margin-left: 8px;
            cursor: pointer;
        }

        .reset-modal {
            display: none;
            position: fixed;
            inset: 0;
            background: #000000bb;
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-content {
            background: #131a1a;
            border: 1px solid #303d38;
            border-radius: 12px;
            padding: 25px;
            width: 100%;
            max-width: 420px;
        }

        .modal-content h2 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .modal-content p {
            color: #899391;
            font-size: 12px;
            margin-bottom: 20px;
        }

        @media(max-width: 650px) {

            .container {
                padding: 22px 15px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-wrap: wrap;
            }

            .panel {
                padding: 18px;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<main class="container">

    <div class="page-heading">
        <h1>Staff Management</h1>
        <p>Create and manage showroom staff accounts.</p>
    </div>

    <?php if ($message): ?>
        <div class="message">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <div class="summary-card">

        <div class="summary-label">
            Total Staff Members
        </div>

        <div class="summary-value">
            <?= number_format($totalStaff) ?>
        </div>

    </div>

    <!-- CREATE / EDIT STAFF -->

    <section class="panel">

        <h2>
            <?= $editStaff ? "Edit Staff Account" : "Create New Staff Account" ?>
        </h2>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="<?= $editStaff ? "update" : "create" ?>"
            >

            <?php if ($editStaff): ?>

                <input
                    type="hidden"
                    name="staff_id"
                    value="<?= (int)$editStaff["id"] ?>"
                >

            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group">

                    <label>Staff Full Name</label>

                    <input
                        type="text"
                        name="name"
                        placeholder="Enter staff name"
                        maxlength="150"
                        value="<?= e($editStaff["name"] ?? "") ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Username</label>

                    <input
                        type="text"
                        name="username"
                        placeholder="Create username"
                        maxlength="100"
                        value="<?= e($editStaff["username"] ?? "") ?>"
                        required
                    >

                </div>

                <?php if (!$editStaff): ?>

                    <div class="form-group">

                        <label>Password</label>

                        <input
                            type="password"
                            name="password"
                            placeholder="Minimum 8 characters"
                            minlength="8"
                            required
                        >

                    </div>

                <?php endif; ?>

            </div>

            <div class="form-actions">

                <button type="submit" class="primary-btn">
                    <?= $editStaff ? "Update Staff" : "Create Staff Account" ?>
                </button>

                <?php if ($editStaff): ?>

                    <a href="staff.php" class="cancel-btn">
                        Cancel Edit
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- STAFF LIST -->

    <section class="panel">

        <h2>All Staff Members</h2>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Staff Name</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Created Date</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($staffMembers) > 0): ?>

                        <?php foreach ($staffMembers as $staff): ?>

                            <tr>

                                <td>
                                    #<?= (int)$staff["id"] ?>
                                </td>

                                <td>
                                    <?= e($staff["name"]) ?>
                                </td>

                                <td>
                                    <?= e($staff["username"]) ?>
                                </td>

                                <td>
                                    <span class="staff-badge">
                                        STAFF
                                    </span>
                                </td>

                                <td>
                                    <?= $staff["created_at"] ? date("d M Y", strtotime($staff["created_at"])) : "-" ?>
                                </td>

                                <td>

                                    <a
                                        href="staff.php?edit=<?= (int)$staff["id"] ?>"
                                        class="edit-btn"
                                    >
                                        Edit
                                    </a>

                                    <button
                                        type="button"
                                        class="reset-btn"
                                        data-id="<?= (int)$staff["id"] ?>"
                                        data-name="<?= e($staff["name"]) ?>"
                                    >
                                        Reset Password
                                    </button>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" style="text-align:center;color:#899391;padding:25px;">
                                No staff accounts created yet.
                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<!-- RESET PASSWORD MODAL -->

<div id="resetModal" class="reset-modal">

    <div class="modal-content">

        <h2>Reset Staff Password</h2>

        <p id="resetStaffName"></p>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="reset_password"
            >

            <input
                type="hidden"
                name="staff_id"
                id="resetStaffId"
            >

            <div class="form-group">

                <label>New Password</label>

                <input
                    type="password"
                    name="new_password"
                    minlength="8"
                    placeholder="Enter new password"
                    required
                >

            </div>

            <div class="form-actions">

                <button type="submit" class="primary-btn">
                    Reset Password
                </button>

                <button
                    type="button"
                    class="cancel-btn"
                    onclick="closeResetModal()"
                >
                    Cancel
                </button>

            </div>

        </form>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

<script>

function openResetModal(id, name) {

    document.getElementById("resetStaffId").value = id;

    document.getElementById("resetStaffName").textContent =
        "Resetting password for: " + name;

    document.getElementById("resetModal").style.display = "flex";
}

function closeResetModal() {

    document.getElementById("resetModal").style.display = "none";
}

document.querySelectorAll(".reset-btn").forEach(function(button) {

    button.addEventListener("click", function() {

        const id = this.dataset.id;
        const name = this.dataset.name;

        openResetModal(id, name);

    });

});

document.getElementById("resetModal").addEventListener("click", function(event) {

    if (event.target === this) {
        closeResetModal();
    }

});

</script>

</body>
</html>
