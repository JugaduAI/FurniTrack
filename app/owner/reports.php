<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('owner');
$pageTitle = 'Business Reports';
function reportDate($value): ?DateTimeImmutable {
    if (!is_string($value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}
$from = reportDate($_GET['from'] ?? date('Y-m-01'));
$to = reportDate($_GET['to'] ?? date('Y-m-d'));
$valid = $from && $to && $from <= $to;
if ($valid) {
    $period = [$from->format('Y-m-d'), $to->modify('+1 day')->format('Y-m-d')];
    $sales = $conn->prepare("SELECT COUNT(*) AS invoices, COALESCE(SUM(settlement_amount),0) AS billed,
        COALESCE(SUM(gst_amount),0) AS gst, COALESCE(SUM(balance),0) AS outstanding,
        (SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date >= ? AND payment_date < ?) AS collected,
        (SELECT COALESCE(SUM(total_amount),0) FROM purchases WHERE purchase_date >= ? AND purchase_date < ?) AS purchased
        FROM bills WHERE bill_date >= ? AND bill_date < ?");
    $sales->execute(array_merge($period, $period, $period));
    $summary = $sales->fetch(PDO::FETCH_ASSOC);
    $cards = [
        'Invoices issued' => number_format((int)$summary['invoices']),
        'Billed including GST' => '₹' . number_format($summary['billed'], 2),
        'GST on these invoices' => '₹' . number_format($summary['gst'], 2),
        'Payments collected in period' => '₹' . number_format($summary['collected'], 2),
        'Still due on these invoices' => '₹' . number_format($summary['outstanding'], 2),
        'Purchases in period' => '₹' . number_format($summary['purchased'], 2)
    ];
    $daily = $conn->prepare("SELECT CAST(bill_date AS DATE) AS day, COUNT(*) AS invoices,
        SUM(settlement_amount) AS billed, SUM(gst_amount) AS gst FROM bills
        WHERE bill_date >= ? AND bill_date < ? GROUP BY CAST(bill_date AS DATE) ORDER BY day DESC");
    $daily->execute($period);
    $days = $daily->fetchAll(PDO::FETCH_ASSOC);
} else {
    http_response_code(422);
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Business Reports | ELEV-IQ FurniTrack</title>
<style>
body{margin:0;background:#101116;color:#f4f1eb;font-family:system-ui,sans-serif}.reports{padding:clamp(16px,3vw,36px);max-width:1150px;margin:auto}.reports h1,.reports h2{margin:0 0 16px}.reports form,.report-card,.report-table{background:#1c1d22;border:1px solid #35363c;border-radius:12px;padding:16px}.reports form{display:flex;align-items:end;flex-wrap:wrap;gap:16px}.reports label,.report-card span{display:block;font-size:14px;color:#d4cfc7}.reports input,.reports button{padding:9px;border:1px solid #555;border-radius:6px;font:inherit}.reports input{display:block;margin-top:5px;color:inherit;background:#16171b;color-scheme:dark}.reports button{cursor:pointer;background:#dfbd80;color:#171717}.report-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:20px 0}.report-card strong{display:block;font-size:1.4rem;margin-top:8px}.report-table{overflow:auto}.reports table{width:100%;border-collapse:collapse}.reports th,.reports td{text-align:right;padding:10px;border-bottom:1px solid #38383e}.reports th:first-child,.reports td:first-child{text-align:left}
</style></head><body>
<?php require __DIR__ . '/includes/layout.php'; ?>
<main class="reports"><h1>Business Reports</h1>
<form method="get"><label>From<input required type="date" name="from" value="<?= $from ? $from->format('Y-m-d') : '' ?>"></label>
<label>Through<input required type="date" name="to" value="<?= $to ? $to->format('Y-m-d') : '' ?>"></label><button>Apply dates</button></form>
<?php if (!$valid): ?><p role="alert">Enter a valid date range with the start date on or before the end date.</p>
<?php else: ?><div class="report-grid"><?php foreach ($cards as $label => $value): ?>
<div class="report-card"><span><?= $label ?></span><strong><?= $value ?></strong></div><?php endforeach; ?></div>
<section class="report-table"><h2>Daily sales</h2><?php if (!$days): ?><p>No invoices were issued in this period.</p>
<?php else: ?><table><thead><tr><th>Date</th><th>Invoices</th><th>GST</th><th>Billed</th></tr></thead><tbody>
<?php foreach ($days as $day): ?><tr><td><?= htmlspecialchars($day['day']) ?></td><td><?= (int)$day['invoices'] ?></td><td>₹<?= number_format($day['gst'], 2) ?></td><td>₹<?= number_format($day['billed'], 2) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?></section><?php endif; ?></main>
<?php require __DIR__ . '/includes/footer.php'; ?></div></body></html>
