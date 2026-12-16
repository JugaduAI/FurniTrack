<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireRole("owner");

$pageTitle = "Purchase Details";

$purchase_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$purchase_id || $purchase_id <= 0) {
    die("Invalid Purchase ID.");
}

$stmt = $conn->prepare("
    SELECT
        p.id,
        p.total_amount,
        p.purchase_date,
        p.created_at,
        s.name AS supplier_name,
        s.phone AS supplier_phone,
        s.address AS supplier_address
    FROM purchases p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.id = ?
");

$stmt->execute([$purchase_id]);
$purchase = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$purchase) {
    die("Purchase record not found.");
}

$stmt = $conn->prepare("
    SELECT
        pi.id,
        pi.quantity,
        pi.purchase_price,
        pr.name AS product_name,
        pr.sku
    FROM purchase_items pi
    LEFT JOIN products pr ON pi.product_id = pr.id
    WHERE pi.purchase_id = ?
    ORDER BY pi.id ASC
");

$stmt->execute([$purchase_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_quantity = 0;

foreach ($items as $item) {
    $total_quantity += $item["quantity"];
}

function clean($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Details | ELEV-IQ FurniTrack</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #090b10;
            color: #f5f5f5;
            min-height: 100vh;
        }

        .container {
            width: 100%;
            max-width: 1450px;
            margin: auto;
            padding: 35px 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 28px;
        }

        .page-title h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .page-title p {
            color: #9299a6;
            font-size: 13px;
        }

        .actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 11px 17px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            border: none;
            cursor: pointer;
            transition: 0.3s;
        }

        .back-btn {
            background: #252b35;
            color: #ffffff;
        }

        .back-btn:hover {
            background: #343c49;
        }

        .print-btn {
            background: #e8bd70;
            color: #111111;
            font-weight: bold;
        }

        .print-btn:hover {
            background: #f2d092;
        }

        .purchase-card {
            background: #11151d;
            border: 1px solid #252b35;
            border-radius: 12px;
            padding: 28px;
        }

        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding-bottom: 25px;
            border-bottom: 1px solid #303744;
        }

        .brand h2 {
            color: #e8bd70;
            font-size: 24px;
            margin-bottom: 7px;
        }

        .brand p {
            color: #9299a6;
            font-size: 12px;
        }

        .invoice-number {
            text-align: right;
        }

        .invoice-number h3 {
            color: #e8bd70;
            font-size: 20px;
            margin-bottom: 8px;
        }

        .invoice-number p {
            color: #9299a6;
            font-size: 12px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            padding: 28px 0;
            border-bottom: 1px solid #303744;
        }

        .detail-box h3 {
            color: #e8bd70;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .detail-box p {
            color: #c5cad3;
            font-size: 13px;
            margin-bottom: 9px;
            line-height: 1.6;
        }

        .detail-box strong {
            color: #ffffff;
        }

        .section-title {
            font-size: 16px;
            margin: 28px 0 16px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th {
            background: #1a202b;
            color: #aeb5c1;
            font-size: 12px;
            font-weight: 500;
            text-align: left;
            padding: 16px;
        }

        td {
            padding: 17px 16px;
            border-bottom: 1px solid #252b35;
            font-size: 13px;
            color: #e2e5ea;
        }

        .product-name {
            color: #ffffff;
            font-weight: bold;
        }

        .sku {
            display: block;
            color: #9299a6;
            font-size: 11px;
            margin-top: 5px;
        }

        .price {
            color: #e8bd70;
            font-weight: bold;
        }

        .summary {
            width: 100%;
            max-width: 350px;
            margin: 25px 0 0 auto;
            background: #171d27;
            border: 1px solid #303744;
            border-radius: 10px;
            padding: 20px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            color: #b8bfca;
            font-size: 13px;
        }

        .summary-row:last-child {
            margin-bottom: 0;
        }

        .summary-row.total {
            border-top: 1px solid #3a414d;
            padding-top: 16px;
            margin-top: 5px;
            color: #e8bd70;
            font-size: 19px;
            font-weight: bold;
        }

        .invoice-footer {
            text-align: center;
            color: #737d8c;
            font-size: 11px;
            margin-top: 30px;
        }

        @media (max-width: 650px) {
            .container {
                padding: 22px 15px;
            }

            .topbar {
                flex-direction: column;
                align-items: flex-start;
            }

            .actions {
                flex-wrap: wrap;
            }

            .invoice-header {
                flex-direction: column;
            }

            .invoice-number {
                text-align: left;
            }

            .details-grid {
                grid-template-columns: 1fr;
            }

            .purchase-card {
                padding: 18px;
            }
        }

        @media print {
            body {
                background: #ffffff;
                color: #000000;
            }

            .container {
                width: 100%;
                max-width: none;
                padding: 0;
            }

            .topbar {
                display: none;
            }

            .purchase-card {
                background: #ffffff;
                color: #000000;
                border: none;
                padding: 0;
            }

            .brand h2,
            .invoice-number h3,
            .detail-box h3,
            .price,
            .summary-row.total {
                color: #000000;
            }

            .brand p,
            .invoice-number p,
            .detail-box p,
            td,
            th {
                color: #333333;
            }

            .detail-box strong,
            .product-name {
                color: #000000;
            }

            .details-grid,
            .invoice-header {
                border-color: #cccccc;
            }

            th {
                background: #eeeeee;
            }

            td {
                border-color: #dddddd;
            }

            .summary {
                background: #ffffff;
                border-color: #cccccc;
            }

            .summary-row {
                color: #333333;
            }

            .invoice-footer {
                color: #555555;
            }

            @page {
                size: A4;
                margin: 15mm;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<div class="container">

    <div class="topbar">
        <div class="page-title">
            <h1>Purchase Details</h1>
            <p>Complete information about this purchase.</p>
        </div>

        <div class="actions">
            <a href="purchase_history.php" class="btn back-btn">
                Back to History
            </a>

            <button onclick="window.print()" class="btn print-btn">
                Print Purchase
            </button>
        </div>
    </div>

    <div class="purchase-card">

        <div class="invoice-header">
            <div class="brand">
                <h2>FurniTrack</h2>
                <p>Furniture Showroom Management</p>
            </div>

            <div class="invoice-number">
                <h3>
                    #PUR-<?= str_pad($purchase["id"], 5, "0", STR_PAD_LEFT) ?>
                </h3>

                <p>Purchase Record</p>
            </div>
        </div>

        <div class="details-grid">

            <div class="detail-box">
                <h3>Supplier Information</h3>

                <p>
                    <strong>Name:</strong>
                    <?= clean($purchase["supplier_name"] ?? "Unknown Supplier") ?>
                </p>

                <p>
                    <strong>Phone:</strong>
                    <?= clean($purchase["supplier_phone"] ?? "Not Available") ?>
                </p>

                <p>
                    <strong>Address:</strong>
                    <?= clean($purchase["supplier_address"] ?? "Not Available") ?>
                </p>
            </div>

            <div class="detail-box">
                <h3>Purchase Information</h3>

                <p>
                    <strong>Purchase ID:</strong>
                    #PUR-<?= str_pad($purchase["id"], 5, "0", STR_PAD_LEFT) ?>
                </p>

                <p>
                    <strong>Purchase Date:</strong>
                    <?= date("d M Y", strtotime($purchase["purchase_date"])) ?>
                </p>

                <p>
                    <strong>Created At:</strong>
                    <?= date("d M Y, h:i A", strtotime($purchase["created_at"])) ?>
                </p>
            </div>

        </div>

        <h3 class="section-title">Purchased Products</h3>

        <div class="table-wrapper">

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Purchase Price</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($items) > 0): ?>

                        <?php foreach ($items as $index => $item): ?>

                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <span class="product-name">
                                        <?= clean($item["product_name"] ?? "Deleted Product") ?>
                                    </span>

                                    <span class="sku">
                                        SKU: <?= clean($item["sku"] ?? "N/A") ?>
                                    </span>
                                </td>

                                <td>
                                    <?= number_format($item["quantity"]) ?>
                                </td>

                                <td>
                                    ₹<?= number_format($item["purchase_price"], 2) ?>
                                </td>

                                <td class="price">
                                    ₹<?= number_format($item["quantity"] * $item["purchase_price"], 2) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5">
                                No products found in this purchase.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>

        <div class="summary">

            <div class="summary-row">
                <span>Total Product Types</span>
                <strong><?= count($items) ?></strong>
            </div>

            <div class="summary-row">
                <span>Total Quantity</span>
                <strong><?= number_format($total_quantity) ?></strong>
            </div>

            <div class="summary-row total">
                <span>Grand Total</span>
                <span>₹<?= number_format($purchase["total_amount"], 2) ?></span>
            </div>

        </div>

        <div class="invoice-footer">
            <p>Generated by FurniTrack | Powered by ELEV-IQ Intelligence</p>
        </div>

    </div>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
