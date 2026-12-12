<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

$pageTitle = "Create New Owner";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

$errors = [];
$name = "";
$username = "";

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

        $name = trim($_POST["name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if ($name === "") {
            $errors[] = "Owner name is required.";
        }

        if (strlen($name) > 100) {
            $errors[] = "Name cannot exceed 100 characters.";
        }

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            $errors[] = "Username must be 3-50 characters and can contain letters, numbers, dot, underscore and hyphen.";
        }

        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters.";
        }

        if ($password !== $confirmPassword) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            $check = $conn->prepare("
                SELECT id FROM users
                WHERE username = ?
                LIMIT 1
            ");
            $check->execute([$username]);

            if ($check->fetch()) {
                $errors[] = "This username already exists.";
            }
        }

        if (empty($errors)) {
            try {
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $conn->prepare("
                    INSERT INTO users
                    (name, username, password, role)
                    VALUES (?, ?, ?, 'owner')
                ");

                $stmt->execute([
                    $name,
                    $username,
                    $hashedPassword
                ]);

                $_SESSION["super_admin_csrf"] =
                    bin2hex(random_bytes(32));

                header("Location: owners.php?created=1");
                exit;

            } catch (PDOException $e) {
                $errors[] = "Unable to create owner. Please try again.";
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
    text-decoration: none;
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
        Create New Owner
    </h2>

    <p style="color:#899391;margin-bottom:22px;">
        Create an Owner account for your existing showroom.
    </p>

    <div class="owner-form-info">
        All Owners will access the same shop data and have the same Owner permissions.
    </div>

    <?php if (!empty($errors)): ?>
        <div class="owner-form-error">
            <?php foreach ($errors as $error): ?>
                <div>
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["super_admin_csrf"], ENT_QUOTES, "UTF-8") ?>"
        >

        <div class="owner-form-group">
            <label>Owner Name</label>
            <input
                type="text"
                name="name"
                placeholder="Enter owner name"
                value="<?= htmlspecialchars($name, ENT_QUOTES, "UTF-8") ?>"
                maxlength="100"
                required
            >
        </div>

        <div class="owner-form-group">
            <label>Username</label>
            <input
                type="text"
                name="username"
                placeholder="Create username"
                value="<?= htmlspecialchars($username, ENT_QUOTES, "UTF-8") ?>"
                minlength="3"
                maxlength="50"
                required
            >
        </div>

        <div class="owner-form-group">
            <label>Password</label>
            <input
                type="password"
                name="password"
                placeholder="Minimum 8 characters"
                minlength="8"
                required
            >
        </div>

        <div class="owner-form-group">
            <label>Confirm Password</label>
            <input
                type="password"
                name="confirm_password"
                placeholder="Re-enter password"
                minlength="8"
                required
            >
        </div>

        <div class="owner-form-actions">
            <button type="submit" class="owner-form-btn">
                Create Owner
            </button>

            <a href="owners.php" class="owner-form-cancel">
                Cancel
            </a>
        </div>

    </form>
</div>

<?php require_once "includes/footer.php"; ?>
