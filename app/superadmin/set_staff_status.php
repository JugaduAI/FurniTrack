<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: staff.php");
    exit;
}

$staffId = (int)($_POST["staff_id"] ?? 0);
$csrfToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($csrfToken) ||
    empty($_SESSION["super_admin_csrf"]) ||
    !hash_equals($_SESSION["super_admin_csrf"], $csrfToken)
) {
    exit("Invalid request. Please refresh the page.");
}

if ($staffId <= 0) {
    header("Location: staff.php");
    exit;
}

try {
    $stmt = $conn->prepare("
        SELECT id, is_active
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

    $newStatus = ((int)$staff["is_active"] === 1) ? 0 : 1;

    $update = $conn->prepare("
        UPDATE users
        SET is_active = ?
        WHERE id = ? AND role = 'staff'
    ");

    $update->execute([$newStatus, $staffId]);

    header("Location: staff.php?status_updated=1");
    exit;

} catch (PDOException $e) {
    error_log("Staff Status Error: " . $e->getMessage());
    exit("Unable to update staff status. Please try again.");
}
