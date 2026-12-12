<?php

require_once "config/database.php";
require_once "includes/auth.php";
require_once "includes/audit.php";

// Record logout activity
if (!empty($_SESSION["user_id"])) {
    logAudit(
        "LOGOUT",
        "Authentication",
        "User logged out successfully."
    );
}

// Destroy session
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();

header("Location: login.php");
exit;
