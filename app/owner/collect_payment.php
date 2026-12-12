<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireLogin();
requireRole("owner");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Invalid request.");
}

$bill_id = (int)($_POST["bill_id"] ?? 0);
$amount = (float)($_POST["amount"] ?? 0);
$payment_mode = $_POST["payment_mode"] ?? "";
$csrf_token = $_POST["csrf_token"] ?? "";

if (
    !isset($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrf_token)
) {
    die("Invalid security token.");
}

$allowed_modes = ["cash", "upi", "bank", "other"];

if (
    $bill_id <= 0 ||
    $amount <= 0 ||
    !in_array($payment_mode, $allowed_modes, true)
) {
    die("Invalid payment details.");
}

try {
    $conn->beginTransaction();

    $stmt = $conn->prepare("
        SELECT total_received, balance
        FROM bills
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$bill_id]);
    $bill = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bill) {
        throw new Exception("Bill not found.");
    }

    $current_balance = (float)$bill["balance"];
    $current_received = (float)$bill["total_received"];

    if ($current_balance <= 0) {
        throw new Exception("This bill is already fully settled.");
    }

    if ($amount > $current_balance) {
        throw new Exception("Payment cannot exceed pending balance.");
    }

    $new_received = $current_received + $amount;
    $new_balance = $current_balance - $amount;

    $new_status = $new_balance <= 0.001
        ? "settled"
        : "partial";

    // INSERT PAYMENT
    $stmt = $conn->prepare("
        INSERT INTO payments (
            bill_id,
            amount,
            payment_mode,
            payment_date
        )
        VALUES (?, ?, ?, NOW())
    ");

    $stmt->execute([
        $bill_id,
        $amount,
        $payment_mode
    ]);

    $payment_id = (int)$conn->lastInsertId();

    // UPDATE BILL
    $stmt = $conn->prepare("
        UPDATE bills
        SET
            total_received = ?,
            balance = ?,
            status = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $new_received,
        $new_balance,
        $new_status,
        $bill_id
    ]);

    // COMMIT PAYMENT TRANSACTION
    $conn->commit();

    // AUDIT LOG
    logAudit(
        "PAYMENT_RECEIVED",
        "Payments",
        "Payment received: ₹" . number_format($amount, 2) .
        " | Bill ID: " . $bill_id .
        " | Payment ID: " . $payment_id .
        " | Mode: " . strtoupper($payment_mode) .
        " | Remaining Balance: ₹" . number_format($new_balance, 2) .
        " | Status: " . strtoupper($new_status)
    );

    header("Location: bill_details.php?id=" . $bill_id . "&payment=success");
    exit;

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    die("Payment failed: " . htmlspecialchars($e->getMessage()));
}
?>
