<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

$pageTitle = "Reset Owner Password";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$ownerId = (int)($_GET["id"] ?? $_POST["owner_id"] ?? 0);

if ($ownerId <= 0) {
    header("Location: owners.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT id, name, username
    FROM users
    WHERE id = ? AND role = 'owner'
    LIMIT 1
");
$stmt->execute([$ownerId]);
$owner = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$owner) {
    header("Location: owners.php");
    exit;
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        empty($_POST["csrf_token"]) ||
        !hash_equals(
            $_SESSION["super_admin_csrf"],
            $_POST["csrf_token"]
        )
    ) {
        $errors[] = "Invalid request. Please refresh the page.";
    } else {

        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters.";
        }

        if ($password !== $confirmPassword) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            try {
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $update = $conn->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE id = ? AND role = 'owner'
                ");

                $update->execute([
                    $hashedPassword,
                    $ownerId
                ]);

                $_SESSION["super_admin_csrf"] =
                    bin2hex(random_bytes(32));

                header("Location: owners.php?password_reset=1");
                exit;

            } catch (PDOException $e) {
                $errors[] = "Unable to reset password. Please try again.";
            }
        }
    }
}

require_once "includes/layout.php";
?>

<style>
.owner-form-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 25px;
    max-width: 700px;
}
.owner-form-group {
    margin-bottom: 20px;
}
.owner-form-group label {
    display: block;
    color: #d4b47c;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 9px;
}
.owner-form-group input {
    width: 100%;
    box-sizing: border-box;
    padding: 13px 14px;
    background: #0b0f10;
    border: 1px solid #25302e;
    border-radius: 8px;
    color: #f1f3f2;
    outline: none;
}
.owner-form-group input:focus {
    border-color: #c9a46a;
}
.owner-form-group input::placeholder {
    color: #78817e;
}
.owner-form-error {
    background: #2a1717;
    border: 1px solid #693535;
    color: #ef8888;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 18px;
}
.owner-form-info {
    background: #17221e;
    border: 1px solid #30483c;
    color: #55c99a;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 22px;
    font-size: 13px;
}
.owner-form-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 25px;
}
.owner-form-btn {
    padding: 12px 20px;
    background: #c9a46a;
    color: #111;
    border: 1px solid #c9a46a;
    border-radius: 8px;
    font-weight: 700;
    cursor: pointer;
}
.owner-form-btn:hover {
    background: #d4b47c;
}
.owner-form-cancel {
    padding: 12px 20px;
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    border-radius: 8px;
    text-decoration: none;
}
.owner-form-cancel:hover {
    border-color: #c9a46a;
}
</style>

<div class="owner-form-card">

    <h2 style="color:#f1f3f2;margin-top:0;">
        Reset Owner Password
    </h2>

    <p style="color:#899391;margin-bottom:22px;">
        Owner: <strong style="color:#d4b47c;"><?= e($owner["name"]) ?></strong>
        (<?= e($owner["username"]) ?>)
    </p>

    <div class="owner-form-info">
        The new password will replace the existing password for this Owner account.
    </div>

    <?php if (!empty($errors)): ?>
        <div class="owner-form-error">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden" name="owner_id" value="<?= $ownerId ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION["super_admin_csrf"]) ?>"
        >

        <div class="owner-form-group">
            <label>New Password</label>
            <input
                type="password"
                name="password"
                placeholder="Minimum 8 characters"
                minlength="8"
                required
            >
        </div>

        <div class="owner-form-group">
            <label>Confirm New Password</label>
            <input
                type="password"
                name="confirm_password"
                placeholder="Re-enter new password"
                minlength="8"
                required
            >
        </div>

        <div class="owner-form-actions">
            <button type="submit" class="owner-form-btn">
                Reset Password
            </button>

            <a href="owners.php" class="owner-form-cancel">
                Cancel
            </a>
        </div>

    </form>
</div>

<?php require_once "includes/footer.php"; ?>
