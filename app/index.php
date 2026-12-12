<?php
if (session_status() === PHP_SESSION_NONE) session_start();

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'owner') {
        header("Location: owner/dashboard.php");
    } else {
        header("Location: staff/dashboard.php");
    }
    exit;
}

header("Location: login.php");
exit;
