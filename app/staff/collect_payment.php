<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireLogin();
requireRole("staff");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$staffId = (int)($_SESSION["user_id"] ?? 0);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: bills.php");
    exit;
}

try {

    if (!hash_equals(
        $_SESSION["csrf_token"] ?? "",
        $_POST["csrf_token"] ?? ""
    )) {
        throw new Exception("Invalid security token.");
    }

    $billId = (int)($_POST["bill_id"] ?? 0);
    $amount = round((float)($_POST["amount"] ?? 0), 2);
    $paymentMode = $_POST["payment_mode"] ?? "";

    $allowedModes = ["cash", "upi", "bank", "other"];

    if ($billId <= 0) {
        throw new Exception("Invalid bill.");
    }

    if ($amount <= 0) {
        throw new Exception("Enter a valid payment amount.");
    }

    if (!in_array($paymentMode, $allowedModes, true)) {
        throw new Exception("Invalid payment mode.");
    }

    $conn->beginTransaction();

    /* Lock and Verify Bill Ownership */

    $stmt = $conn->prepare("
        SELECT
            id,
            bill_number,
            balance,
            total_received
        FROM bills
        WHERE id = ?
        AND created_by = ?
        FOR UPDATE
    ");

    $stmt->execute([$billId, $staffId]);

    $bill = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bill) {
        throw new Exception("Bill not found or access denied.");
    }

    $currentBalance = round((float)$bill["balance"], 2);

    if ($currentBalance <= 0) {
        throw new Exception("This bill is already fully settled.");
    }

    if ($amount > $currentBalance) {
        throw new Exception("Payment cannot exceed pending balance.");
    }

    /* Insert Payment */

    $paymentStmt = $conn->prepare("
        INSERT INTO payments (
            bill_id,
            amount,
            payment_mode,
            payment_date
        )
        VALUES (?, ?, ?, NOW())
    ");

    $paymentStmt->execute([
        $billId,
        $amount,
        $paymentMode
    ]);

    $paymentId = (int)$conn->lastInsertId();

    /* Update Bill Balance */

    $newReceived = round(
        (float)$bill["total_received"] + $amount,
        2
    );

    $newBalance = round($currentBalance - $amount, 2);

    $newStatus = ($newBalance <= 0) ? "settled" : "partial";

    $updateStmt = $conn->prepare("
        UPDATE bills
        SET
            total_received = ?,
            balance = ?,
            status = ?
        WHERE id = ?
        AND created_by = ?
    ");

    $updateStmt->execute([
        $newReceived,
        $newBalance,
        $newStatus,
        $billId,
        $staffId
    ]);

    /* Commit Transaction */

    $conn->commit();

    /* AUDIT LOG */

    logAudit(
        "PAYMENT_RECEIVED",
        "Payments",
        "Staff collected payment of Rs. " .
        number_format($amount, 2) .
        " for Bill " . $bill["bill_number"] .
        " (Bill ID: " . $billId .
        ", Payment ID: " . $paymentId .
        ", Mode: " . strtoupper($paymentMode) .
        ", Remaining Balance: Rs. " .
        number_format($newBalance, 2) .
        ", Status: " . strtoupper($newStatus) . ")."
    );

    header("Location: bill_details.php?id=" . $billId . "&payment=success");
    exit;

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    http_response_code(400);

    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Payment Error</title>
        <link href='https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap' rel='stylesheet'>
        <style>
            * {
                box-sizing: border-box;
                font-family: 'DM Sans', sans-serif;
            }

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
                background: #0b0f10;
                color: #f1f3f2;
            }

            .error-card {
                width: 100%;
                max-width: 460px;
                padding: 30px;
                background: #131a1a;
                border: 1px solid #25302e;
                border-radius: 14px;
                text-align: center;
            }

            .error-icon {
                width: 54px;
                height: 54px;
                margin: 0 auto 18px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 50%;
                background: #4a2424;
                color: #f18c8c;
                font-size: 25px;
                font-weight: 700;
            }

            .error-card h2 {
                margin: 0 0 12px;
                color: #f1f3f2;
                font-size: 21px;
            }

            .error-card p {
                margin: 0 0 24px;
                color: #899391;
                font-size: 14px;
                line-height: 1.6;
                overflow-wrap: anywhere;
            }

            .back-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                padding: 11px 20px;
                background: #1b2422;
                border: 1px solid #303d38;
                border-radius: 8px;
                color: #e6e9e6;
                text-decoration: none;
                font-size: 13px;
                font-weight: 600;
                transition: 0.2s ease;
            }

            .back-btn:hover {
                background: #c9a46a;
                border-color: #c9a46a;
                color: #111;
            }
        </style>
    </head>
    <body>
        <div class='error-card'>
            <div class='error-icon'>!</div>
            <h2>Payment Error</h2>
            <p>" . htmlspecialchars(
                $e->getMessage(),
                ENT_QUOTES,
                "UTF-8"
            ) . "</p>
            <a href='bills.php' class='back-btn'>Back to Bills</a>
        </div>
    </body>
    </html>";

    exit;
}
