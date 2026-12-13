<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../config/database.php";

function isLoggedIn()
{
    return (
        isset($_SESSION["user_id"]) &&
        is_numeric($_SESSION["user_id"]) &&
        (int)$_SESSION["user_id"] > 0 &&
        isset($_SESSION["role"]) &&
        in_array($_SESSION["role"], ["owner", "staff"], true)
    );
}

function clearUserSession()
{
    unset(
        $_SESSION["user_id"],
        $_SESSION["name"],
        $_SESSION["user_name"],
        $_SESSION["username"],
        $_SESSION["role"]
    );

    session_regenerate_id(true);
}

function isUserAccountActive()
{
    global $conn;

    $userId = (int)($_SESSION["user_id"] ?? 0);

    if ($userId <= 0) {
        return false;
    }

    static $checked = [];
    $key = $userId . ':' . $_SESSION['role'];
    if (array_key_exists($key, $checked)) return $checked[$key];
    try {
        $stmt = $conn->prepare("
            SELECT role, is_active
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $checked[$key] = (
            $user &&
            $user["role"] === $_SESSION["role"] &&
            (int)$user["is_active"] === 1
        );

    } catch (PDOException $e) {
        error_log("Account Status Check Error: " . $e->getMessage());
        http_response_code(503);
        exit("Unable to verify account status. Please try again later.");
    }
}

function requireLogin()
{
    if (!isLoggedIn()) {
        header("Location: /login.php");
        exit;
    }

    if (!isUserAccountActive()) {
        clearUserSession();
        header("Location: /login.php");
        exit;
    }
}

function requireRole($role)
{
    requireLogin();

    if (!in_array($role, ["owner", "staff"], true)) {
        http_response_code(403);
        exit("Access Denied");
    }

    if ($_SESSION["role"] !== $role) {
        http_response_code(403);
        exit("Access Denied");
    }
}
