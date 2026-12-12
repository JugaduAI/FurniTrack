<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Add New Staff";

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

$error = "";

function staffEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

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
        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if ($name === "" || $username === "" || $password === "" || $confirmPassword === "") {
            $error = "All fields are required.";
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            $error = "Username must be 3-50 characters and contain only letters, numbers, dots, underscores or hyphens.";
        } elseif (strlen($password) < 8) {
            $error = "Password must be at least 8 characters.";
        } elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
        } else {
            try {
                $check = $conn->prepare("
                    SELECT id
                    FROM users
                    WHERE username = ?
                    LIMIT 1
                ");
                $check->execute([$username]);

                if ($check->fetch()) {
                    $error = "This username is already taken.";
                } else {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    $insert = $conn->prepare("
                        INSERT INTO users
                        (name, username, password, role, is_active)
                        VALUES (?, ?, ?, 'staff', 1)
                    ");

                    $insert->execute([
                        $name,
                        $username,
                        $hashedPassword
                    ]);

                    header("Location: staff.php?created=1");
                    exit;
                }
            } catch (PDOException $e) {
                error_log("Add Staff Error: " . $e->getMessage());
                $error = "Unable to create staff account. Please try again.";
            }
        }
    }
}

require_once "includes/layout.php";
?>

<style>
.staff-form-card {
    max-width: 650px;
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 28px;
}
.staff-form-card label {
    display: block;
    color: #d4b47c;
    margin-bottom: 8px;
    font-size: 14px;
}
.staff-form-card input {
    width: 100%;
    padding: 12px 14px;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #25302e;
    border-radius: 8px;
    outline: none;
    margin-bottom: 20px;
}
.staff-form-card input:focus {
    border-color: #c9a46a;
}
.staff-form-card input::placeholder {
    color: #78817e;
}
.staff-submit {
    background: #c9a46a;
    color: #111;
    border: none;
    border-radius: 8px;
    padding: 12px 22px;
    font-weight: 600;
    cursor: pointer;
}
.staff-submit:hover {
    background: #d4b47c;
}
.staff-error {
    background: #2a1717;
    color: #ef8888;
    border: 1px solid #593030;
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 20px;
}
.staff-back {
    color: #d4b47c;
    text-decoration: none;
    display: inline-block;
    margin-bottom: 20px;
}
</style>

<a href="staff.php" class="staff-back">← Back to Staff</a>

<div class="staff-form-card">
    <h2 style="color:#f1f3f2; margin-top:0;">Create Staff Account</h2>
    <p style="color:#899391; margin-bottom:25px;">
        Create a new staff login for this showroom.
    </p>

    <?php if ($error !== ""): ?>
        <div class="staff-error">
            <?= staffEscape($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= staffEscape($_SESSION["super_admin_csrf"]) ?>"
        >

        <label>Full Name</label>
        <input
            type="text"
            name="name"
            placeholder="Enter staff name"
            value="<?= staffEscape($_POST["name"] ?? "") ?>"
            required
        >

        <label>Username</label>
        <input
            type="text"
            name="username"
            placeholder="Create username"
            value="<?= staffEscape($_POST["username"] ?? "") ?>"
            required
        >

        <label>Password</label>
        <input
            type="password"
            name="password"
            placeholder="Minimum 8 characters"
            required
        >

        <label>Confirm Password</label>
        <input
            type="password"
            name="confirm_password"
            placeholder="Re-enter password"
            required
        >

        <button type="submit" class="staff-submit">
            Create Staff Account
        </button>
    </form>
</div>

<?php require_once "includes/footer.php"; ?>
