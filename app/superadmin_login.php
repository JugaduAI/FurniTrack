<?php

// SESSION CONFIGURATION
if (session_status() === PHP_SESSION_NONE) {
    $isSecure = (
        isset($_SERVER["HTTPS"]) &&
        $_SERVER["HTTPS"] !== "off"
    );

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => $isSecure,
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

require_once "config/database.php";

// ALREADY LOGGED IN CHECK
if (!empty($_SESSION["super_admin_id"])) {
    header("Location: /superadmin/dashboard.php");
    exit;
}

// CSRF TOKEN
if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

$message = "";
$maxAttempts = 5;
$lockMinutes = 15;

// LOGIN PROCESS
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $csrf = $_POST["csrf_token"] ?? "";
    $ip = $_SERVER["REMOTE_ADDR"] ?? "unknown";

    if (
        empty($_SESSION["super_admin_csrf"]) ||
        !hash_equals($_SESSION["super_admin_csrf"], $csrf)
    ) {
        $message = "Invalid request. Please refresh the page.";

    } elseif ($username === "" || $password === "") {
        $message = "Username and password are required.";

    } else {

        // CHECK LOGIN LOCKOUT
        $stmt = $conn->prepare("
            SELECT attempts, locked_until
            FROM super_admin_login_attempts
            WHERE username = ? AND ip_address = ?
        ");

        $stmt->execute([$username, $ip]);
        $attempt = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $attempt &&
            !empty($attempt["locked_until"]) &&
            strtotime($attempt["locked_until"]) > time()
        ) {
            $remaining = ceil(
                (strtotime($attempt["locked_until"]) - time()) / 60
            );

            $message = "Too many failed attempts. Try again after {$remaining} minutes.";

        } else {

            // FIND SUPER ADMIN
            $stmt = $conn->prepare("
                SELECT id, name, username, password
                FROM super_admins
                WHERE username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            // VERIFY PASSWORD
            if (
                $admin &&
                password_verify($password, $admin["password"])
            ) {

                // CLEAR FAILED ATTEMPTS
                $stmt = $conn->prepare("
                    DELETE FROM super_admin_login_attempts
                    WHERE username = ? AND ip_address = ?
                ");

                $stmt->execute([$username, $ip]);

                // REGENERATE SESSION ID
                session_regenerate_id(true);

                // KEEP OWNER/STAFF SESSION SEPARATE
                unset(
                    $_SESSION["user_id"],
                    $_SESSION["name"],
                    $_SESSION["role"]
                );

                // SET SUPER ADMIN SESSION
                $_SESSION["super_admin_id"] = (int)$admin["id"];
                $_SESSION["super_admin_name"] = $admin["name"];
                $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));

                // REDIRECT TO DASHBOARD
                header("Location: /superadmin/dashboard.php");
                exit;

            } else {

                // UPDATE FAILED ATTEMPTS
                $newAttempts = (
                    $attempt &&
                    empty($attempt["locked_until"])
                )
                    ? (int)$attempt["attempts"] + 1
                    : 1;

                $lockedUntil = $newAttempts >= $maxAttempts
                    ? date("Y-m-d H:i:s", time() + ($lockMinutes * 60))
                    : null;

                $stmt = $conn->prepare("
                    INSERT INTO super_admin_login_attempts
                    (
                        username,
                        ip_address,
                        attempts,
                        locked_until,
                        last_attempt
                    )
                    VALUES (?, ?, ?, ?, NOW())

                    ON CONFLICT (username, ip_address) DO UPDATE SET
                        attempts = EXCLUDED.attempts,
                        locked_until = EXCLUDED.locked_until,
                        last_attempt = NOW()
                ");

                $stmt->execute([
                    $username,
                    $ip,
                    $newAttempts,
                    $lockedUntil
                ]);

                $message = $newAttempts >= $maxAttempts
                    ? "Too many failed attempts. Temporarily locked for 15 minutes."
                    : "Invalid username or password.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Super Admin Login | ELEV-IQ FurniTrack</title>

<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:#0b0f10;color:#f1f3f2;font-family:Arial,sans-serif;display:flex;align-items:center;justify-content:center;padding:20px}
.login-card{width:100%;max-width:420px;background:#131a1a;border:1px solid #25302e;border-radius:14px;padding:35px}
h1{font-size:25px;margin:0 0 8px;color:#d4b47c}
.subtitle{color:#899391;font-size:14px;margin-bottom:28px}
label{display:block;margin:18px 0 8px;color:#f1f3f2;font-size:14px}
input{width:100%;padding:13px;background:#0b0f10;border:1px solid #25302e;border-radius:8px;color:#f1f3f2;font-size:15px;outline:none}
input:focus{border-color:#c9a46a}
button{width:100%;margin-top:25px;padding:13px;background:#c9a46a;color:#111;border:0;border-radius:8px;font-weight:700;font-size:15px;cursor:pointer}
button:hover{background:#d4b47c}
.message{background:#2a1919;color:#ef8888;border:1px solid #633333;padding:12px;border-radius:8px;font-size:13px;margin-bottom:15px}
.footer{text-align:center;color:#78817e;font-size:12px;margin-top:25px}
</style>

</head>

<body>

<div class="login-card">

    <h1>FurniTrack</h1>

    <div class="subtitle">
        Super Admin Control Panel
    </div>

    <?php if ($message !== ""): ?>

        <div class="message">
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
        </div>

    <?php endif; ?>

    <form method="POST" autocomplete="off">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["super_admin_csrf"], ENT_QUOTES, "UTF-8") ?>"
        >

        <label>Username</label>

        <input
            type="text"
            name="username"
            maxlength="50"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            required
        >

        <button type="submit">
            Login as Super Admin
        </button>

    </form>

    <div class="footer">
        Powered by FurniTrack
    </div>

</div>

</body>
</html>
