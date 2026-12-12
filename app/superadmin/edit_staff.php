<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Edit Staff";

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

function editStaffEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$staffId = (int)($_GET["id"] ?? $_POST["staff_id"] ?? 0);

$stmt = $conn->prepare("
    SELECT id, name, username
    FROM users
    WHERE id = ? AND role = 'staff'
    LIMIT 1
");
$stmt->execute([$staffId]);
$staff = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$staff) {
    header("Location: staff.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION["super_admin_csrf"], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $name = trim($_POST["name"] ?? "");
        $username = trim($_POST["username"] ?? "");

        if ($name === "" || $username === "") {
            $error = "All fields are required.";
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            $error = "Invalid username format.";
        } else {
            $check = $conn->prepare("
                SELECT id FROM users
                WHERE username = ? AND id != ?
                LIMIT 1
            ");
            $check->execute([$username, $staffId]);

            if ($check->fetch()) {
                $error = "This username is already taken.";
            } else {
                $update = $conn->prepare("
                    UPDATE users
                    SET name = ?, username = ?
                    WHERE id = ? AND role = 'staff'
                ");
                $update->execute([$name, $username, $staffId]);

                header("Location: staff.php?updated=1");
                exit;
            }
        }
    }
}

require_once "includes/layout.php";
?>

<style>
.edit-staff-card {
    max-width: 650px;
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 28px;
}
.edit-staff-card label {
    display: block;
    color: #d4b47c;
    margin-bottom: 8px;
    font-size: 14px;
}
.edit-staff-card input {
    width: 100%;
    padding: 12px 14px;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #25302e;
    border-radius: 8px;
    outline: none;
    margin-bottom: 20px;
}
.edit-staff-card input:focus {
    border-color: #c9a46a;
}
.edit-staff-error {
    background: #2a1717;
    color: #ef8888;
    border: 1px solid #593030;
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 20px;
}
.edit-staff-submit {
    background: #c9a46a;
    color: #111;
    border: none;
    border-radius: 8px;
    padding: 12px 22px;
    font-weight: 600;
    cursor: pointer;
}
.edit-staff-back {
    color: #d4b47c;
    text-decoration: none;
    display: inline-block;
    margin-bottom: 20px;
}
</style>

<a href="staff.php" class="edit-staff-back">← Back to Staff</a>

<div class="edit-staff-card">
    <h2 style="color:#f1f3f2; margin-top:0;">Edit Staff Details</h2>

    <?php if ($error !== ""): ?>
        <div class="edit-staff-error">
            <?= editStaffEscape($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= editStaffEscape($_SESSION["super_admin_csrf"]) ?>">

        <input type="hidden" name="staff_id"
               value="<?= (int)$staff["id"] ?>">

        <label>Full Name</label>
        <input type="text" name="name"
               value="<?= editStaffEscape($_POST["name"] ?? $staff["name"]) ?>"
               required>

        <label>Username</label>
        <input type="text" name="username"
               value="<?= editStaffEscape($_POST["username"] ?? $staff["username"]) ?>"
               required>

        <button type="submit" class="edit-staff-submit">
            Save Changes
        </button>
    </form>
</div>

<?php require_once "includes/footer.php"; ?>
