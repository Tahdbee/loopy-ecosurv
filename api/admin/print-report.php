<?php
require_once dirname(__DIR__) . "/includes/config.php";

if (!is_logged_in()) {
    header("Location: " . app_page_url("login.php"));
    exit;
}

ensure_admin_role_schema($conn);
$user = current_user($conn);
if (!$user || $user["role"] !== "admin") {
    http_response_code(403);
    exit("Admin access required.");
}

$counts = [];
foreach ([
    "Accounts" => "SELECT COUNT(*) total FROM users",
    "Product listings" => "SELECT COUNT(*) total FROM products",
    "Transactions" => "SELECT COUNT(*) total FROM transactions",
    "Reviews" => "SELECT COUNT(*) total FROM reviews",
    "Open reports" => "SELECT COUNT(*) total FROM reports WHERE status = 'pending'",
] as $label => $sql) {
    $counts[$label] = (int)$conn->query($sql)->fetch_assoc()["total"];
}

$monthlyTransactions = $conn->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') transaction_month,
            COUNT(*) transaction_count,
            SUM(amount) total_amount,
            SUM(payment_status = 'Completed') completed_count,
            SUM(CASE WHEN payment_status = 'Completed' THEN amount ELSE 0 END) completed_amount,
            SUM(payment_status = 'Pending') pending_count,
            SUM(payment_status = 'Paid') paid_count,
            SUM(payment_status = 'Cancelled') cancelled_count
     FROM transactions
     GROUP BY DATE_FORMAT(created_at, '%Y-%m')
     ORDER BY transaction_month DESC"
)->fetch_all(MYSQLI_ASSOC);

$transactions = $conn->query(
    "SELECT t.id, p.name product_name, b.full_name buyer_name, s.full_name seller_name,
            t.amount, t.payment_status, t.payment_type, t.created_at
     FROM transactions t
     JOIN products p ON p.id = t.product_id
     JOIN users b ON b.id = t.buyer_id
     JOIN users s ON s.id = t.seller_id
     ORDER BY t.created_at DESC, t.id DESC"
)->fetch_all(MYSQLI_ASSOC);

$generatedAt = date("Y-m-d H:i:s") . " (Asia/Jakarta)";
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Printable website report | LOOPLY</title>
    <link rel="stylesheet" href="<?= e(asset_url("assets/css/print-report.css")) ?>">
</head>
<body>
<nav class="toolbar" aria-label="Print preview controls">
    <p><strong>Print preview</strong> · Review the report below, then print it or choose “Save as PDF” in the print dialog.</p>
    <button type="button" id="print-report-button">Print / Save as PDF</button>
</nav>
<main class="page">
    <header>
        <div>
            <h1>LOOPLY Website Report</h1>
            <p class="subtitle">Marketplace activity summary and transaction detail</p>
        </div>
        <div class="generated">
            <div class="muted">Generated</div>
            <strong><?= e($generatedAt) ?></strong>
        </div>
    </header>

    <section class="summary" aria-label="Website totals">
        <?php foreach ($counts as $label => $count): ?>
            <article class="metric">
                <p class="metric-label"><?= e($label) ?></p>
                <p class="metric-value"><?= number_format($count) ?></p>
            </article>
        <?php endforeach; ?>
    </section>

    <section>
        <h2>Transactions by month</h2>
        <?php if (!$monthlyTransactions): ?>
            <p class="empty">No transaction data is available.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Month</th><th class="numeric">Transactions</th><th class="numeric">Total order amount</th><th class="numeric">Completed</th><th class="numeric">Completed amount</th><th class="numeric">Pending</th><th class="numeric">Paid</th><th class="numeric">Cancelled</th></tr></thead>
                    <tbody>
                    <?php foreach ($monthlyTransactions as $row): ?>
                        <tr>
                            <td><?= e((string)$row["transaction_month"]) ?></td>
                            <td class="numeric"><?= number_format((int)$row["transaction_count"]) ?></td>
                            <td class="numeric">Rp <?= number_format((float)$row["total_amount"], 0, ",", ".") ?></td>
                            <td class="numeric"><?= number_format((int)$row["completed_count"]) ?></td>
                            <td class="numeric">Rp <?= number_format((float)$row["completed_amount"], 0, ",", ".") ?></td>
                            <td class="numeric"><?= number_format((int)$row["pending_count"]) ?></td>
                            <td class="numeric"><?= number_format((int)$row["paid_count"]) ?></td>
                            <td class="numeric"><?= number_format((int)$row["cancelled_count"]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section>
        <h2>Transaction details <span class="muted">(<?= number_format(count($transactions)) ?> total)</span></h2>
        <?php if (!$transactions): ?>
            <p class="empty">No transaction data is available.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>ID</th><th>Product</th><th>Buyer</th><th>Seller</th><th class="numeric">Amount</th><th>Payment type</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td>#<?= (int)$transaction["id"] ?></td>
                            <td><?= e((string)$transaction["product_name"]) ?></td>
                            <td><?= e((string)$transaction["buyer_name"]) ?></td>
                            <td><?= e((string)$transaction["seller_name"]) ?></td>
                            <td class="numeric">Rp <?= number_format((float)$transaction["amount"], 0, ",", ".") ?></td>
                            <td><?= e((string)$transaction["payment_type"]) ?></td>
                            <td><?= e((string)$transaction["payment_status"]) ?></td>
                            <td><?= e((string)$transaction["created_at"]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <footer>Generated by LOOPLY Admin · This report reflects website data at the time it was generated.</footer>
</main>
<script nonce="<?= e($cspNonce) ?>">
document.getElementById("print-report-button").addEventListener("click", () => window.print());
</script>
</body>
</html>
