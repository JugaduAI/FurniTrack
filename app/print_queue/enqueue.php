<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/auth.php";

requireLogin();
requireRole("owner");

header("Content-Type: application/json; charset=UTF-8");

function respond($success, $message, $extra = []) {
    echo json_encode(array_merge([
        "success" => $success,
        "message" => $message
    ], $extra));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    respond(false, "Invalid request method.");
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    respond(false, "Invalid request data.");
}

$bill_id = (int)($data["bill_id"] ?? 0);
$paper_width = $data["paper_width"] ?? "80mm";
$csrf_token = $data["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrf_token)
) {
    http_response_code(403);
    respond(false, "Invalid security token. Refresh the page.");
}

if ($bill_id <= 0) {
    http_response_code(400);
    respond(false, "Invalid bill ID.");
}

if (!in_array($paper_width, ["58mm", "80mm"], true)) {
    http_response_code(400);
    respond(false, "Invalid paper width.");
}

try {
    $billStmt = $conn->prepare("
        SELECT id, bill_number
        FROM bills
        WHERE id = ?
        LIMIT 1
    ");
    $billStmt->execute([$bill_id]);
    $bill = $billStmt->fetch(PDO::FETCH_ASSOC);

    if (!$bill) {
        http_response_code(404);
        respond(false, "Bill not found.");
    }

    // Prevent duplicate active print requests.
    $existingStmt = $conn->prepare("
        SELECT id
        FROM print_queue
        WHERE bill_id = ?
          AND status IN ('pending', 'processing')
        ORDER BY id DESC
        LIMIT 1
    ");
    $existingStmt->execute([$bill_id]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        respond(true, "This bill is already in the print queue.", [
            "queue_id" => (int)$existing["id"],
            "bill_number" => $bill["bill_number"],
            "already_queued" => true
        ]);
    }

    $insertStmt = $conn->prepare("
        INSERT INTO print_queue
        (
            bill_id,
            paper_width,
            status,
            requested_by
        )
        VALUES (?, ?, 'pending', ?)
    ");

    $insertStmt->execute([
        $bill_id,
        $paper_width,
        (int)$_SESSION["user_id"]
    ]);

    respond(true, "Print request added to showroom queue.", [
        "queue_id" => (int)$conn->lastInsertId(),
        "bill_number" => $bill["bill_number"],
        "already_queued" => false
    ]);

} catch (Throwable $e) {
    error_log("Print Queue Enqueue Error: " . $e->getMessage());

    http_response_code(500);
    respond(false, "Unable to add print request. Please try again.");
}
