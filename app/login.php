<?php

// ==========================================
// SESSION SECURITY
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    $isSecure = (
        !empty($_SERVER["HTTPS"]) &&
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
require_once "includes/audit.php";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_SESSION['super_admin_id'])) {
        header('Location: /superadmin/dashboard.php');
        exit;
    }
    if (!empty($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['owner', 'staff'], true)) {
        header('Location: /' . $_SESSION['role'] . '/dashboard.php');
        exit;
    }
}

$error = "";

$maxAttempts = 5;
$lockMinutes = 15;

$ipAddress = $_SERVER["REMOTE_ADDR"] ?? "UNKNOWN";

if ($ipAddress === "::1") {
    $ipAddress = "127.0.0.1";
}

// ==========================================
// CSRF TOKEN
// ==========================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// ==========================================
// LOGIN PROCESS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION["csrf_token"], $csrfToken)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (
        !is_string($username) ||
        !is_string($password) ||
        $username === "" ||
        $password === "" ||
        strlen($username) > 100
    ) {

        $error = "Invalid username or password.";

        logAudit(
            "LOGIN_FAILED",
            "Authentication",
            "Login failed due to invalid or empty credentials."
        );

    } else {

        try {

            // ==========================================
            // CHECK LOGIN ATTEMPTS
            // ==========================================

            $stmt = $conn->prepare("
                SELECT failed_attempts, locked_until
                FROM login_attempts
                WHERE username = ? AND ip_address = ?
                LIMIT 1
            ");

            $stmt->execute([$username, $ipAddress]);

            $attemptData = $stmt->fetch(PDO::FETCH_ASSOC);

            $isLocked = false;

            if ($attemptData && !empty($attemptData["locked_until"])) {

                $lockedUntil = strtotime($attemptData["locked_until"]);

                if ($lockedUntil !== false && $lockedUntil > time()) {

                    $remainingSeconds = $lockedUntil - time();

                    $remainingMinutes = (int)ceil(
                        $remainingSeconds / 60
                    );

                    $error = "Too many failed login attempts. Please try again after " .
                             $remainingMinutes . " minute(s).";

                    $isLocked = true;

                    logAudit(
                        "LOGIN_BLOCKED",
                        "Authentication",
                        "Login blocked due to active lockout. Username: " .
                        $username
                    );

                } else {

                    // EXPIRED LOCKOUT RESET

                    $reset = $conn->prepare("
                        UPDATE login_attempts
                        SET failed_attempts = 0,
                            locked_until = NULL,
                            last_attempt_at = NOW()
                        WHERE username = ? AND ip_address = ?
                    ");

                    $reset->execute([$username, $ipAddress]);
                }
            }

            // ==========================================
            // PROCESS LOGIN IF NOT LOCKED
            // ==========================================

            if (!$isLocked) {

                $stmt = $conn->prepare("
                    SELECT id, name, username, password, role, is_active
                    FROM users
                    WHERE username = ?
                    LIMIT 1
                ");

                $stmt->execute([$username]);

                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                // ==========================================
                // CHECK VALID CREDENTIALS
                // ==========================================

                if (
                    $user &&
                    password_verify($password, $user["password"]) &&
                    in_array($user["role"], ["owner", "staff"], true)
                ) {

                    // ==========================================
                    // CHECK ACCOUNT ACTIVE STATUS
                    // ==========================================

                    if ((int)$user["is_active"] !== 1) {

                        $error = "Your account is inactive. Please contact Super Admin.";

                        logAudit(
                            "LOGIN_BLOCKED",
                            "Authentication",
                            "Inactive account login blocked. User ID: " .
                            (int)$user["id"]
                        );

                    } else {

                        // ==========================================
                        // RESET FAILED ATTEMPTS
                        // ==========================================

                        $delete = $conn->prepare("
                            DELETE FROM login_attempts
                            WHERE username = ? AND ip_address = ?
                        ");

                        $delete->execute([$username, $ipAddress]);

                        session_regenerate_id(true);

                        $_SESSION["user_id"] = (int)$user["id"];
                        $_SESSION["name"] = $user["name"];
                        $_SESSION["role"] = $user["role"];

                        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

                        // LOGIN AUDIT

                        logAudit(
                            "LOGIN",
                            "Authentication",
                            "User logged in successfully."
                        );

                        header("Location: index.php");
                        exit;
                    }

                } else {

                    // ==========================================
                    // FAILED LOGIN ATTEMPT
                    // ==========================================

                    $conn->beginTransaction();

                    try {

                        $stmt = $conn->prepare("
                            SELECT failed_attempts
                            FROM login_attempts
                            WHERE username = ? AND ip_address = ?
                            FOR UPDATE
                        ");

                        $stmt->execute([$username, $ipAddress]);

                        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                        if ($existing) {

                            $newAttempts = (int)$existing["failed_attempts"] + 1;

                            if ($newAttempts >= $maxAttempts) {

                                $update = $conn->prepare("
                                    UPDATE login_attempts
                                    SET failed_attempts = ?,
                                        locked_until = (NOW() + INTERVAL '15 minutes'),
                                        last_attempt_at = NOW()
                                    WHERE username = ? AND ip_address = ?
                                ");

                                $update->execute([
                                    $newAttempts,
                                    $username,
                                    $ipAddress
                                ]);

                            } else {

                                $update = $conn->prepare("
                                    UPDATE login_attempts
                                    SET failed_attempts = ?,
                                        locked_until = NULL,
                                        last_attempt_at = NOW()
                                    WHERE username = ? AND ip_address = ?
                                ");

                                $update->execute([
                                    $newAttempts,
                                    $username,
                                    $ipAddress
                                ]);
                            }

                        } else {

                            $newAttempts = 1;

                            $insert = $conn->prepare("
                                INSERT INTO login_attempts (
                                    username,
                                    ip_address,
                                    failed_attempts,
                                    locked_until,
                                    last_attempt_at
                                )
                                VALUES (?, ?, 1, NULL, NOW())
                            ");

                            $insert->execute([
                                $username,
                                $ipAddress
                            ]);
                        }

                        $conn->commit();

                        // FAILED LOGIN AUDIT

                        logAudit(
                            "LOGIN_FAILED",
                            "Authentication",
                            "Invalid login credentials. Username: " .
                            $username . ". Failed attempts: " . $newAttempts
                        );

                        if ($newAttempts >= $maxAttempts) {

                            $error = "Too many failed attempts. Your login is locked for 15 minutes.";

                            logAudit(
                                "LOGIN_LOCKED",
                                "Authentication",
                                "Login locked for 15 minutes after failed attempts. Username: " .
                                $username
                            );

                        } else {

                            $remaining = $maxAttempts - $newAttempts;

                            $error = "Invalid username or password. " .
                                     $remaining . " attempt(s) remaining.";
                        }

                    } catch (Throwable $e) {

                        if ($conn->inTransaction()) {
                            $conn->rollBack();
                        }

                        throw $e;
                    }
                }
            }

        } catch (Throwable $e) {

            error_log(
                "FurniTrack Login Error: " . $e->getMessage()
            );

            $error = "Unable to process login. Please try again.";
        }
    }
}

?>


<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ELEV-IQ FurniTrack | Sign In</title>

<link rel="preconnect" href="https://images.unsplash.com">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'"><noscript><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet"></noscript>

<style>

/* GLOBAL RESET */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --background: #0b0d0e;
    --panel: #121617;
    --gold: #c9a46a;
    --gold-light: #e0c18e;
    --white: #f5f3ee;
    --muted: #929795;
    --border: rgba(255,255,255,0.09);
}

body {
    min-height: 100vh;
    background: var(--background);
    color: var(--white);
    font-family: 'DM Sans', sans-serif;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 35px;
}

/* MAIN CONTAINER */

.login-container {
    width: 1100px;
    min-height: 650px;
    display: grid;
    grid-template-columns: 1.1fr 0.9fr;
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 30px 90px rgba(0,0,0,0.45);
}

/* BRAND SECTION */

.brand-section {
    position: relative;
    padding: 55px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background:
        linear-gradient(
            180deg,
            rgba(8,10,10,0.35),
            rgba(8,10,10,0.95)
        ),
        url('https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?auto=format&q=70&w=1000')
        center/cover no-repeat;
}

.brand-logo {
    font-size: 27px;
    font-weight: 700;
    letter-spacing: 1px;
}

.brand-logo span {
    color: var(--gold);
}

.brand-content {
    max-width: 430px;
}

.brand-tag {
    color: var(--gold-light);
    font-size: 11px;
    letter-spacing: 3px;
    text-transform: uppercase;
    margin-bottom: 22px;
}

.brand-content h1 {
    font-family: 'Playfair Display', serif;
    font-size: 49px;
    line-height: 1.2;
    font-weight: 600;
    margin-bottom: 20px;
}

.brand-content p {
    color: #c3c5c1;
    font-size: 14px;
    line-height: 1.9;
    max-width: 370px;
}

.brand-footer {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #c5c5c0;
    font-size: 11px;
    letter-spacing: 1.5px;
}

.brand-footer::before {
    content: "";
    width: 30px;
    height: 1px;
    background: var(--gold);
}

/* LOGIN SECTION */

.form-section {
    padding: 65px 55px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.form-heading {
    margin-bottom: 38px;
}

.form-heading .welcome {
    color: var(--gold);
    font-size: 11px;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    margin-bottom: 15px;
}

.form-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: 35px;
    font-weight: 600;
    margin-bottom: 12px;
}

.form-heading p {
    color: var(--muted);
    font-size: 13px;
}

/* INPUT FIELDS */

.form-group {
    margin-bottom: 22px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 10px;
    color: #deded9;
}

.input-wrapper {
    position: relative;
}

.input-wrapper input {
    width: 100%;
    height: 52px;
    background: #0c1011;
    border: 1px solid #2a3030;
    border-radius: 8px;
    padding: 0 15px;
    color: var(--white);
    font-size: 13px;
    outline: none;
    transition: 0.3s;
}

.input-wrapper input:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(201,164,106,0.09);
}

.input-wrapper input::placeholder {
    color: #626a67;
}

/* PASSWORD TOGGLE */

.password-toggle {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: var(--gold);
    font-size: 11px;
    cursor: pointer;
}

/* ERROR MESSAGE */

.error-message {
    background: rgba(220,60,60,0.10);
    border: 1px solid rgba(220,60,60,0.25);
    color: #ff8585;
    padding: 12px 14px;
    border-radius: 7px;
    font-size: 12px;
    margin-bottom: 20px;
}

/* LOGIN BUTTON */

.login-button {
    width: 100%;
    height: 53px;
    background: var(--gold);
    border: none;
    border-radius: 8px;
    color: #17130d;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.3s;
    margin-top: 8px;
}

.login-button:hover {
    background: var(--gold-light);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(201,164,106,0.15);
}

/* BOTTOM INFORMATION */

.security-note {
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    margin-top: 27px;
}

.powered-by {
    text-align: center;
    color: #727a76;
    font-size: 10px;
    letter-spacing: 2px;
    margin-top: 60px;
}

.powered-by span {
    color: var(--gold);
}

/* RESPONSIVE DESIGN */

@media(max-width: 850px) {

    body {
        padding: 20px;
    }

    .login-container {
        grid-template-columns: 1fr;
        max-width: 480px;
    }

    .brand-section {
        min-height: 270px;
        padding: 30px;
    }

    .brand-content h1 {
        font-size: 34px;
    }

    .brand-content p {
        display: none;
    }

    .brand-footer {
        margin-top: 30px;
    }

    .form-section {
        padding: 40px 30px;
    }

    .powered-by {
        margin-top: 35px;
    }

}

@media(max-width: 400px) {

    body {
        padding: 10px;
    }

    .form-section {
        padding: 30px 20px;
    }

    .form-heading h2 {
        font-size: 29px;
    }

}

</style>

</head>

<body>

<div class="login-container">

    <!-- LEFT BRANDING -->

    <div class="brand-section">

        <div class="brand-logo">
            Furni<span>Track</span>
        </div>

        <div class="brand-content">

            <div class="brand-tag">
                Smart Showroom Management
            </div>

            <h1>
                Manage Your<br>
                Showroom<br>
                Smarter.
            </h1>

            <p>
                One place to manage your furniture inventory,
                sales, purchases, customers and business performance.
            </p>

        </div>

        <div class="brand-footer">
            SMARTER BUSINESS. BETTER CONTROL.
        </div>

    </div>

    <!-- RIGHT LOGIN FORM -->

    <div class="form-section">

        <div class="form-heading">

            <div class="welcome">
                Welcome Back
            </div>

            <h2>Sign In</h2>

            <p>
                Enter your credentials to access your dashboard.
            </p>

        </div>

        <?php if ($error): ?>

            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </div>

        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
            >

            <div class="form-group">

                <label>Username</label>

                <div class="input-wrapper">

                    <input
                        type="text"
                        name="username"
                        placeholder="Enter your username"
                        autocomplete="username"
                        maxlength="100"
                        required
                    >

                </div>

            </div>

            <div class="form-group">

                <label>Password</label>

                <div class="input-wrapper">

                    <input
                        type="password"
                        name="password"
                        id="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword()"
                    >
                        SHOW
                    </button>

                </div>

            </div>

            <button type="submit" class="login-button">
                Sign In to Dashboard
            </button>

        </form>
        <a href="/superadmin_login.php" style="display:block;text-align:center;color:inherit;margin-top:1rem">Super admin sign in</a>

        <div class="security-note">
            Secure access for authorized showroom users.
        </div>

        <div class="powered-by">
            POWERED BY <span>ELEV-IQ INTELLIGENCE</span>
        </div>

    </div>

</div>

<script>

function togglePassword() {

    const password = document.getElementById("password");
    const button = document.querySelector(".password-toggle");

    if (password.type === "password") {

        password.type = "text";
        button.innerText = "HIDE";

    } else {

        password.type = "password";
        button.innerText = "SHOW";

    }

}

</script>

</body>
</html>
