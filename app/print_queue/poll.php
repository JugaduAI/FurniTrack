<?php
require_once __DIR__ . "/../config/database.php";

header("Content-Type: application/json; charset=UTF-8");

$PRINT_AGENT_KEY = getenv('PRINT_AGENT_KEY') ?: '';
if ($PRINT_AGENT_KEY === '') {
    http_response_code(503);
    exit(json_encode(['success' => false, 'message' => 'Print agent is not configured.']));
}

function respond($success, $message, $job = null) {
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "job" => $job
    ]);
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

$agentKey = (string)($data["agent_key"] ?? "");

if (!hash_equals($PRINT_AGENT_KEY, $agentKey)) {
    http_response_code(403);
    respond(false, "Unauthorized printer agent.");
}

try {
    $conn->beginTransaction();

    $stmt = $conn->query("
        SELECT id, bill_id, paper_width
        FROM print_queue
        WHERE status = 'pending'
        ORDER BY id ASC
        LIMIT 1
        FOR UPDATE
    ");

    $queue = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$queue) {
        $conn->commit();
        respond(true, "No pending print jobs.");
    }

    $claimToken = bin2hex(random_bytes(32));

    $update = $conn->prepare("
        UPDATE print_queue
        SET
            status = 'processing',
            claim_token = ?,
            claimed_at = NOW(),
            attempts = attempts + 1
        WHERE id = ?
          AND status = 'pending'
    ");

    $update->execute([
        $claimToken,
        $queue["id"]
    ]);

    if ($update->rowCount() !== 1) {
        $conn->rollBack();
        respond(true, "Job was already claimed.");
    }

    $conn->commit();

    $billStmt = $conn->prepare("
        SELECT
            b.id,
            b.bill_number,
            b.bill_date,
            b.original_total,
            b.discount,
            b.gst_enabled, b.gst_rate, b.taxable_amount, b.gst_amount, b.gstin_snapshot,
            b.settlement_amount,
            b.total_received,
            b.balance,
            b.status,
            c.name AS customer_name,
            c.phone AS customer_phone,
            c.address AS customer_address
        FROM bills b
        LEFT JOIN customers c ON c.id = b.customer_id
        WHERE b.id = ?
        LIMIT 1
    ");

    $billStmt->execute([(int)$queue["bill_id"]]);
    $bill = $billStmt->fetch(PDO::FETCH_ASSOC);

    if (!$bill) {
        $fail = $conn->prepare("
            UPDATE print_queue
            SET status = 'failed',
                last_error = 'Bill not found'
            WHERE id = ?
              AND claim_token = ?
        ");
        $fail->execute([$queue["id"], $claimToken]);

        respond(false, "Bill not found.");
    }

    $itemsStmt = $conn->prepare("
        SELECT
            product_name,
            selling_price,
            quantity,
            subtotal
        FROM bill_items
        WHERE bill_id = ?
        ORDER BY id ASC
    ");

    $itemsStmt->execute([(int)$queue["bill_id"]]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    $settings = [];

    $settingsStmt = $conn->query("
        SELECT setting_key, setting_value
        FROM settings WHERE setting_key IN ('showroom_name', 'phone', 'address', 'bill_footer')
    ");

    foreach ($settingsStmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {
        $settings[$setting["setting_key"]] = $setting["setting_value"];
    }

    respond(true, "Print job claimed successfully.", [
        "queue_id" => (int)$queue["id"],
        "bill_id" => (int)$queue["bill_id"],
        "paper_width" => $queue["paper_width"],
        "claim_token" => $claimToken,
        "bill" => $bill,
        "items" => $items,
        "showroom" => [
            "name" => $settings["showroom_name"] ?? "Furniture Showroom",
            "phone" => $settings["phone"] ?? "",
            "address" => $settings["address"] ?? "",
            "footer" => $settings["bill_footer"] ?? ""
        ]
    ]);

} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log("Print Poll Error: " . $e->getMessage());

    http_response_code(500);
    respond(false, "Unable to fetch print job.");
}
