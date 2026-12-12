<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Reset Staff Password";

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

function resetStaffEscape($value) {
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
        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if (strlen($password) < 8) {
            $error = "Password must be at least 8 characters.";
        } elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $update = $conn->prepare("
                UPDATE users
                SET password = ?
                WHERE id = ? AND role = 'staff'
            ");

            $update->execute([$hashedPassword, $staffId]);

            header("Location: staff.php?password_reset=1");
            exit;
        }
    }
}

require_once "includes/layout.php";
?>

<style>
.reset-staff-card {
    max-width: 650px;
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 28px;
}
.reset-staff-card label {
    display: block;
    color: #d4b47c;
    margin-bottom: 8px;
    font-size: 14px;
}
.reset-staff-card input {
    width: 100%;
    padding: 12px 14px;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #25302e;
    border-radius: 8px;
    outline: none;
    margin-bottom: 20px;
}
.reset-staff-card input:focus {
    border-color: #c9a46a;
}
.reset-staff-error {
    background: #2a1717;
    color: #ef8888;
    border: 1px solid #593030;
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 20px;
}
.reset-staff-submit {
    background: #c9a46a;
    color: #111;
    border: none;
    border-radius: 8px;
    padding: 12px 22px;
    font-weight: 600;
    cursor: pointer;
}
.reset-staff-back {
    color: #d4b47c;
    text-decoration: none;
    display: inline-block;
    margin-bottom: 20px;
}
.reset-staff-info {
    color: #899391;
    margin-bottom: 22px;
}
</style>

<a href="staff.php" class="reset-staff-back">← Back to Staff</a>

<div class="reset-staff-card">
    <h2 style="color:#f1f3f2; margin-top:0;">Reset Staff Password</h2>

    <p class="reset-staff-info">
        Staff: <?= resetStaffEscape($staff["name"]) ?>
        (<?= resetStaffEscape($staff["username"]) ?>)
    </p>

    <?php if ($error !== ""): ?>
        <div class="reset-staff-error">
            <?= resetStaffEscape($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= resetStaffEscape($_SESSION["super_admin_csrf"]) ?>">

        <input type="hidden" name="staff_id"
               value="<?= (int)$staff["id"] ?>">

        <label>New Password</label>
        <input type="password" name="password"
               placeholder="Minimum 8 characters"
               minlength="8" required>

        <label>Confirm New Password</label>
        <input type="password" name="confirm_password"
               placeholder="Re-enter new password"
               minlength="8" required>

        <button type="submit" class="reset-staff-submit">
            Reset Password
        </button>
    </form>
</div>

<?php require_once "includes/footer.php"; ?>
