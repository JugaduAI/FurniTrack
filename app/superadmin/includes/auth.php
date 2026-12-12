<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isSuperAdminLoggedIn()
{
    return (
        isset($_SESSION["super_admin_id"]) &&
        is_numeric($_SESSION["super_admin_id"]) &&
        (int)$_SESSION["super_admin_id"] > 0
    );
}

function requireSuperAdmin()
{
    if (!isSuperAdminLoggedIn()) {
        header("Location: /superadmin_login.php");
        exit;
    }
}

function superAdminLogout()
{
    unset(
        $_SESSION["super_admin_id"],
        $_SESSION["super_admin_name"],
        $_SESSION["super_admin_csrf"]
    );

    session_regenerate_id(true);

    header("Location: /superadmin_login.php");
    exit;
}
