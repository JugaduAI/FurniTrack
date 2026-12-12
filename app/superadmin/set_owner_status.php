<?php
require_once "../config/database.php";
require_once "includes/auth.php";

requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: owners.php");
    exit;
}

$ownerId = (int)($_POST["owner_id"] ?? 0);
$csrfToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($csrfToken) ||
    empty($_SESSION["super_admin_csrf"]) ||
    !hash_equals($_SESSION["super_admin_csrf"], $csrfToken)
) {
    exit("Invalid request. Please refresh the page.");
}

if ($ownerId <= 0) {
    header("Location: owners.php");
    exit;
}

try {

    $stmt = $conn->prepare("
        SELECT id, is_active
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

    $newStatus = ((int)$owner["is_active"] === 1) ? 0 : 1;

    $update = $conn->prepare("
        UPDATE users
        SET is_active = ?
        WHERE id = ? AND role = 'owner'
    ");

    $update->execute([
        $newStatus,
        $ownerId
    ]);

    header("Location: owners.php?status_updated=1");
    exit;

} catch (PDOException $e) {

    error_log("Owner Status Error: " . $e->getMessage());

    exit("Unable to update owner status. Please try again.");
}
