<?php
require_once "../config/database.php";

header("Content-Type: application/json; charset=UTF-8");

$PRINT_AGENT_KEY = getenv('PRINT_AGENT_KEY') ?: '';
if ($PRINT_AGENT_KEY === '') {
    http_response_code(503);
    exit(json_encode(['success' => false, 'message' => 'Print agent is not configured.']));
}

function respond($success, $message, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(false, "Invalid request method.", 405);
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    respond(false, "Invalid JSON data.", 400);
}

$agentKey = (string)($data["agent_key"] ?? "");
$queueId = (int)($data["queue_id"] ?? 0);
$claimToken = (string)($data["claim_token"] ?? "");
$status = (string)($data["status"] ?? "");
$error = trim((string)($data["error"] ?? ""));

if (!hash_equals($PRINT_AGENT_KEY, $agentKey)) {
    respond(false, "Unauthorized agent.", 401);
}

if ($queueId <= 0 || $claimToken === "") {
    respond(false, "Queue ID or claim token missing.", 400);
}

if (!in_array($status, ["printed", "failed"], true)) {
    respond(false, "Invalid print status.", 400);
}

try {
    if ($status === "printed") {
        $stmt = $conn->prepare("
            UPDATE print_queue
            SET status = 'printed',
                printed_at = NOW(),
                last_error = NULL
            WHERE id = ?
              AND claim_token = ?
              AND status = 'processing'
        ");

        $stmt->execute([$queueId, $claimToken]);
    } else {
        $stmt = $conn->prepare("
            UPDATE print_queue
            SET status = 'failed',
                last_error = ?
            WHERE id = ?
              AND claim_token = ?
              AND status = 'processing'
        ");

        $stmt->execute([
            $error !== "" ? substr($error, 0, 5000) : "Printing failed.",
            $queueId,
            $claimToken
        ]);
    }

    if ($stmt->rowCount() !== 1) {
        respond(false, "Queue job not found or already completed.", 409);
    }

    respond(true, "Print status updated successfully.");

} catch (PDOException $e) {
    respond(false, "Database error.", 500);
}
