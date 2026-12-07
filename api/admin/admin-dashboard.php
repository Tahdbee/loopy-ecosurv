<?php
require_once dirname(__DIR__) . "/includes/config.php";
if (!is_logged_in()) {
    header("Location: " . app_page_url("login.php"));
    exit;
}
ensure_admin_role_schema($conn);
$user = current_user($conn);
if (!$user || !in_array($user["role"], ["admin", "reviewer"], true)) {
    http_response_code(403);
    exit("Admin access required.");
}

ensure_reports_table($conn);
ensure_staff_notifications_table($conn);
$reasonLabels = [
    "scam" => "Scam or fraud",
    "prohibited_item" => "Prohibited item",
    "misleading_listing" => "Misleading information",
    "harassment" => "Harassment or abusive behavior",
    "other" => "Other",
];
$reportStatuses = ["pending", "reviewed", "actioned", "dismissed"];

/* ------------------------------------------------------------------
 * Helper tampilan (dipakai bersama oleh halaman reviewer dan admin)
 * ------------------------------------------------------------------ */
function sr_date($value): string
{
    $time = strtotime((string)$value);
    return $time ? date("d M Y, H:i", $time) : (string)$value;
}

function sr_head(string $title): void
{
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/tailwind.css">
    <link rel="stylesheet" href="<?= e(asset_url("assets/css/app.css")) ?>">
    <link rel="stylesheet" href="<?= e(asset_url("assets/css/staff-review.css")) ?>">
</head>
<?php
}

function sr_reports_section(array $reports, array $reasonLabels, string $heading, int $delay = 4): void
{
    ?>
    <section id="reports" class="sr-card sr-in" style="--i:<?= $delay ?>;scroll-margin-top:96px">
        <div class="sr-head">
            <div><h2><?= e($heading) ?></h2><div class="sr-sub">The latest 50 reports, with pending reports shown first.</div></div>
            <?php if ($reports): ?>
                <div class="sr-tabs" role="tablist" aria-label="Filter reports">
                    <button type="button" class="sr-tab" role="tab" aria-selected="true" data-filter="all">All</button>
                    <button type="button" class="sr-tab" role="tab" aria-selected="false" data-filter="pending">Pending</button>
                    <button type="button" class="sr-tab" role="tab" aria-selected="false" data-filter="reviewed">Reviewed</button>
                    <button type="button" class="sr-tab" role="tab" aria-selected="false" data-filter="actioned">Actioned</button>
                    <button type="button" class="sr-tab" role="tab" aria-selected="false" data-filter="dismissed">Dismissed</button>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$reports): ?>
            <div class="sr-empty"><strong>You’re all caught up</strong>There are no reports to review yet.</div>
        <?php else: ?>
            <div class="sr-scroll">
                <table class="sr-table">
                    <thead><tr><th>Reported target</th><th>Reason and details</th><th>Reported by</th><th>Date</th><th>Review status</th><th>Moderation</th></tr></thead>
                    <tbody id="sr-rows">
                    <?php foreach ($reports as $report): ?>
                        <?php $accountReport = $report["product_id"] === null; ?>
                        <tr data-status="<?= e($report["status"]) ?>">
                            <td class="sr-target">
                                <b><?= $accountReport ? "Account" : "Listing" ?>: <?= e($accountReport ? (string)$report["reported_name"] : (string)$report["product_name"]) ?></b>
                                <span class="sr-muted"><?= $accountReport ? "User #" . (int)$report["reported_user_id"] : "Product #" . (int)$report["product_id"] ?></span>
                            </td>
                            <td>
                                <span class="sr-chip"><?= e($reasonLabels[$report["reason"]] ?? $report["reason"]) ?></span>
                                <p class="sr-detail"><?= e($report["details"] ?: "No additional details.") ?></p>
                            </td>
                            <td><?= e($report["reporter_name"]) ?></td>
                            <td class="sr-date"><?= e(sr_date($report["created_at"])) ?></td>
                            <td>
                                <span class="sr-badge sr-<?= e($report["status"]) ?>"><?= e(ucfirst($report["status"])) ?></span>
                                <?php if ($report["status"] !== "actioned"): ?>
                                    <form method="post" class="sr-status-form">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="update_report">
                                        <input type="hidden" name="report_id" value="<?= (int)$report["id"] ?>">
                                        <select name="status" aria-label="Report status" class="sr-select">
                                            <?php foreach (["pending", "reviewed", "dismissed"] as $statusOption): ?>
                                                <option value="<?= e($statusOption) ?>" <?= $report["status"] === $statusOption ? "selected" : "" ?>><?= e(ucfirst($statusOption)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="sr-btn sr-save">Save</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="sr-mod">
                                    <?php if (!$accountReport): ?>
                                        <?php if ((int)$report["product_deleted"]): ?>
                                            <span class="sr-state danger">Post removed</span>
                                        <?php else: ?>
                                            <?php if ((int)$report["product_blocked"]): ?>
                                                <span class="sr-state warn">Post blocked</span>
                                            <?php else: ?>
                                                <form method="post" data-confirm="<?= e('Block reported post “' . (string)$report["product_name"] . '”? It will be hidden from buyers.') ?>" data-confirm-title="Block this post?" data-confirm-label="Block post" data-tone="warn">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="block_reported_product">
                                                    <input type="hidden" name="report_id" value="<?= (int)$report["id"] ?>">
                                                    <button class="sr-btn sr-block">Block post</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" data-confirm="<?= e('Remove reported post “' . (string)$report["product_name"] . '”? Transaction and report history will be kept.') ?>" data-confirm-title="Remove this post?" data-confirm-label="Remove post" data-tone="danger">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_reported_product">
                                                <input type="hidden" name="report_id" value="<?= (int)$report["id"] ?>">
                                                <button class="sr-btn sr-remove">Remove post</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php elseif ($report["reported_user_id"] !== null && $report["reported_role"] !== null): ?>
                                        <?php if ((int)$report["account_blocked"]): ?>
                                            <span class="sr-state danger">Account suspended</span>
                                        <?php elseif (in_array($report["reported_role"], ["buyer", "seller"], true)): ?>
                                            <form method="post" data-confirm="<?= e('Suspend reported account ' . (string)$report["reported_name"] . '? They will be signed out and unable to log in.') ?>" data-confirm-title="Suspend this account?" data-confirm-label="Suspend account" data-tone="danger">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="suspend_reported_account">
                                                <input type="hidden" name="report_id" value="<?= (int)$report["id"] ?>">
                                                <button class="sr-btn sr-remove">Suspend account</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="sr-state grey">Staff account protected</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="sr-empty" id="sr-empty" hidden>No reports in this view.</div>
        <?php endif; ?>
    </section>
    <?php
}

function sr_notifications_card(array $staffNotifications, int $unread, int $delay = 5): void
{
    ?>
    <aside id="notifications" class="sr-card sr-side sr-in" style="--i:<?= $delay ?>">
        <div class="sr-head" style="margin-bottom:8px">
            <div><h2>Staff notifications</h2><div class="sr-sub"><?= number_format($unread) ?> unread</div></div>
            <?php if ($unread > 0): ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="mark_staff_notifications_read">
                    <button class="sr-link">Mark all as read</button>
                </form>
            <?php endif; ?>
        </div>
        <?php if (!$staffNotifications): ?>
            <div class="sr-empty">No staff notifications yet.</div>
        <?php else: ?>
            <ul class="sr-notifs">
                <?php foreach ($staffNotifications as $notification): ?>
                    <li class="sr-notif <?= (int)$notification["is_read"] ? "read" : "unread" ?>">
                        <a href="<?= e(app_page_url($notification["link"])) ?>"><?= e($notification["message"]) ?><small><?= e(sr_date($notification["created_at"])) ?></small></a>
                        <?php if (!(int)$notification["is_read"]): ?><span class="sr-new">New</span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </aside>
    <?php
}

function sr_modal_and_scripts(): void
{
    ?>
    <div class="sr-modal" id="sr-modal" role="dialog" aria-modal="true" aria-labelledby="sr-modal-title">
        <div class="sr-box">
            <h3 id="sr-modal-title">Are you sure?</h3>
            <p id="sr-modal-text"></p>
            <div class="sr-box-actions">
                <button type="button" class="sr-btn sr-ghost" id="sr-modal-no">Cancel</button>
                <button type="button" class="sr-btn sr-save" id="sr-modal-yes">Confirm</button>
            </div>
        </div>
    </div>
    <script>
    (function () {
        // Filter tab laporan
        var tabs = document.querySelectorAll(".sr-tab");
        var rows = document.querySelectorAll("#sr-rows tr");
        var empty = document.getElementById("sr-empty");
        tabs.forEach(function (tab) {
            tab.addEventListener("click", function () {
                tabs.forEach(function (t) { t.setAttribute("aria-selected", "false"); });
                tab.setAttribute("aria-selected", "true");
                var filter = tab.dataset.filter, visible = 0;
                rows.forEach(function (row) {
                    var show = filter === "all" || row.dataset.status === filter;
                    row.hidden = !show;
                    if (show) visible++;
                });
                if (empty) empty.hidden = visible > 0;
            });
        });

        // Popup konfirmasi untuk form yang punya atribut data-confirm
        var modal = document.getElementById("sr-modal");
        var title = document.getElementById("sr-modal-title");
        var text = document.getElementById("sr-modal-text");
        var yes = document.getElementById("sr-modal-yes");
        var no = document.getElementById("sr-modal-no");
        var pendingForm = null, lastFocus = null;

        function closeModal() {
            modal.classList.remove("open");
            pendingForm = null;
            if (lastFocus) lastFocus.focus();
        }
        document.addEventListener("submit", function (event) {
            var form = event.target;
            if (!form.hasAttribute("data-confirm")) return;
            event.preventDefault();
            pendingForm = form;
            lastFocus = document.activeElement;
            title.textContent = form.dataset.confirmTitle || "Are you sure?";
            text.textContent = form.dataset.confirm;
            yes.textContent = form.dataset.confirmLabel || "Confirm";
            yes.style.background = form.dataset.tone === "danger" ? "var(--sr-danger)" : (form.dataset.tone === "warn" ? "var(--sr-warn)" : "");
            modal.classList.add("open");
            no.focus();
        });
        yes.addEventListener("click", function () {
            if (!pendingForm) return;
            var form = pendingForm;
            modal.classList.remove("open");
            pendingForm = null;
            form.submit(); // submit() tidak memicu event submit lagi
        });
        no.addEventListener("click", closeModal);
        modal.addEventListener("click", function (event) { if (event.target === modal) closeModal(); });
        document.addEventListener("keydown", function (event) { if (event.key === "Escape" && modal.classList.contains("open")) closeModal(); });
    })();
    </script>
    <?php
}

/* ------------------------------------------------------------------
 * HALAMAN REVIEWER
 * ------------------------------------------------------------------ */
if ($user["role"] === "reviewer") {
    if (isset($_GET["export"]) || isset($_GET["download_pdf"])) {
        http_response_code(403);
        exit("Report reviewers cannot access admin exports or documents.");
    }

    $error = "";
    $notice = "";
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        verify_csrf_token();
        $action = $_POST["action"] ?? "";
        $reportId = filter_var($_POST["report_id"] ?? null, FILTER_VALIDATE_INT);
        $status = $_POST["status"] ?? "";
        if ($action === "mark_staff_notifications_read") {
            $read = $conn->prepare("UPDATE staff_notifications SET is_read = 1 WHERE user_id = ?");
            $read->bind_param("i", $user["id"]);
            $read->execute();
            $notice = "Staff notifications marked as read.";
        } elseif (in_array($action, ["block_reported_product", "delete_reported_product", "suspend_reported_account"], true)) {
            if ($reportId === false || $reportId < 1) {
                $error = "Choose a valid report.";
            } else {
                try {
                    $notice = moderate_report($conn, $reportId, $action);
                } catch (RuntimeException $exception) {
                    $error = $exception->getMessage();
                }
            }
        } elseif ($action !== "update_report" || $reportId === false || $reportId < 1 || !is_string($status) || !in_array($status, $reportStatuses, true) || $status === "actioned") {
            http_response_code(400);
            $error = "Choose a valid report and status. Use a moderation action to mark a report actioned.";
        } else {
            // Report yang sudah actioned tidak boleh diubah statusnya
            $update = $conn->prepare("UPDATE reports SET status = ? WHERE id = ? AND status <> 'actioned'");
            $update->bind_param("si", $status, $reportId);
            $update->execute();
            $notice = $update->affected_rows === 1 ? "Report status updated." : "Report status is unchanged, already actioned, or the report no longer exists.";
            if ($update->affected_rows === 1) {
                notify_staff($conn, "Report #" . $reportId . " status changed to " . $status . ".", "admin/admin-dashboard.php#reports");
            }
        }
    }

    $reports = admin_query_rows(
        $conn,
        "SELECT r.id, r.product_id, r.reported_user_id, r.reason, r.details, r.status, r.created_at,
                reporter.full_name reporter_name, p.name product_name, p.is_blocked product_blocked, p.is_deleted product_deleted,
                reported.full_name reported_name, reported.is_blocked account_blocked, reported.role reported_role
         FROM reports r
         JOIN users reporter ON reporter.id = r.reporter_id
         LEFT JOIN products p ON p.id = r.product_id
         LEFT JOIN users reported ON reported.id = r.reported_user_id
         ORDER BY FIELD(r.status, 'pending', 'reviewed', 'actioned', 'dismissed'), r.created_at DESC
         LIMIT 50"
    );
    $statusCounts = ["pending" => 0, "reviewed" => 0, "actioned" => 0, "dismissed" => 0];
    foreach (admin_query_rows($conn, "SELECT status, COUNT(*) total FROM reports GROUP BY status") as $countRow) {
        if (isset($statusCounts[$countRow["status"]])) {
            $statusCounts[$countRow["status"]] = (int)$countRow["total"];
        }
    }
    $pendingReports = $statusCounts["pending"];
    $totalReports = array_sum($statusCounts);
    $staffNotifications = admin_query_rows($conn, "SELECT id, message, link, is_read, created_at FROM staff_notifications WHERE user_id = " . (int)$user["id"] . " ORDER BY created_at DESC, id DESC LIMIT 20");
    $unreadStaffNotifications = (int)$conn->query("SELECT COUNT(*) total FROM staff_notifications WHERE user_id = " . (int)$user["id"] . " AND is_read = 0")->fetch_assoc()["total"];

    sr_head("Report review | LOOPLY Staff");
    ?>
<body class="sr-body">
<?php include dirname(__DIR__) . "/includes/navbar.php"; ?>
<main class="sr-main">
    <section class="sr-card sr-hero sr-in" style="--i:0">
        <small>LOOPLY · Trust &amp; Safety</small>
        <h1>Report review</h1>
        <p>Review reports, receive staff notifications, and take moderation actions. Your staff access is limited to this page.</p>
    </section>

    <div class="sr-stats">
        <article class="sr-card sr-stat sr-in" style="--i:1"><div class="sr-stat-icon" style="background:#fff2cf">⏳</div><div><b><?= number_format($pendingReports) ?></b><span class="sr-stat-label">Awaiting review</span></div></article>
        <article class="sr-card sr-stat sr-in" style="--i:2"><div class="sr-stat-icon" style="background:rgba(255,90,31,.1)">📋</div><div><b><?= number_format($totalReports) ?></b><span class="sr-stat-label">Total reports</span></div></article>
        <article class="sr-card sr-stat sr-in" style="--i:3"><div class="sr-stat-icon" style="background:#e7e1ff">✅</div><div><b><?= number_format($statusCounts["reviewed"]) ?></b><span class="sr-stat-label">Reviewed</span></div></article>
    </div>

    <?php if ($error): ?><p role="alert" class="sr-alert error"><?= e($error) ?></p><?php endif; ?>
    <?php if ($notice): ?><p role="status" class="sr-alert ok"><?= e($notice) ?></p><?php endif; ?>

    <div class="sr-grid">
        <?php sr_reports_section($reports, $reasonLabels, "Community reports"); ?>
        <?php sr_notifications_card($staffNotifications, $unreadStaffNotifications); ?>
    </div>
</main>
<?php include dirname(__DIR__) . "/includes/footer.php"; ?>
<?php sr_modal_and_scripts(); ?>
</body>
</html>
<?php
    exit;
}

/* ------------------------------------------------------------------
 * HALAMAN ADMIN
 * ------------------------------------------------------------------ */
if ($user["role"] !== "admin") {
    http_response_code(403);
    exit("Admin access required.");
}

$facultyMajors = faculty_majors();
ensure_admin_documents_table($conn);
require_once dirname(__DIR__, 2) . "/vendor/autoload.php";

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Smalot\PdfParser\Parser;

function admin_export_sheet(Spreadsheet $book, string $title, array $headers, array $rows): void
{
    $sheet = $book->getActiveSheet();
    $sheet->setTitle(substr($title, 0, 31));
    foreach ($headers as $column => $heading) {
        $sheet->setCellValueExplicit([$column + 1, 1], $heading, DataType::TYPE_STRING);
    }
    foreach ($rows as $rowIndex => $row) {
        foreach (array_values($row) as $column => $value) {
            $sheet->setCellValueExplicit(
                [$column + 1, $rowIndex + 2],
                $value === null ? "" : (string)$value,
                DataType::TYPE_STRING
            );
        }
    }
    if (!$rows) {
        $sheet->setCellValueExplicit("A2", "No records available.", DataType::TYPE_STRING);
    }
    $sheet->freezePane("A2");
    $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
    foreach (range(1, count($headers)) as $column) {
        $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
    }
}

function admin_query_rows(mysqli $conn, string $sql): array
{
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

function admin_user_input(string $key): string
{
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}

function admin_valid_faculty_major(mysqli $conn, array $facultyMajors, string $faculty, string $major, int $userId = 0): bool
{
    if ($faculty === "" && $major === "") {
        return true;
    }
    if (isset($facultyMajors[$faculty]) && in_array($major, $facultyMajors[$faculty], true)) {
        return true;
    }
    if ($userId < 1) {
        return false;
    }

    $current = $conn->prepare("SELECT faculty, major FROM users WHERE id = ?");
    $current->bind_param("i", $userId);
    $current->execute();
    $currentRow = $current->get_result()->fetch_assoc();
    return $currentRow
        && (string)($currentRow["faculty"] ?? "") === $faculty
        && (string)($currentRow["major"] ?? "") === $major;
}

function admin_send_workbook(Spreadsheet $book, string $filename): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header("Cache-Control: no-store, private");
    (new Xlsx($book))->save("php://output");
    exit;
}

$error = "";
$notice = "";

if (isset($_GET["export"]) && $_GET["export"] === "website") {
    $workbook = new Spreadsheet();
    $exportCounts = [];
    foreach ([
        "Users" => "users",
        "Products" => "products",
        "Transactions" => "transactions",
        "Reviews" => "reviews",
        "Reports" => "reports",
        "Favorites" => "favorites",
    ] as $sheetTitle => $tableName) {
        $exportCounts[] = [
            "Sheet" => $sheetTitle,
            "Records" => (int)$conn->query("SELECT COUNT(*) total FROM `$tableName`")->fetch_assoc()["total"],
        ];
    }
    $monthlyTransactionRows = admin_query_rows(
        $conn,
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
    );
    $exportCounts[] = ["Sheet" => "Monthly Transactions", "Records" => count($monthlyTransactionRows)];
    admin_export_sheet($workbook, "Summary", ["Data sheet", "Records"], $exportCounts);
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(1);
    admin_export_sheet($workbook, "Users", [
        "User ID", "Name", "Email", "Role", "Faculty", "Major", "Verified", "Joined",
    ], admin_query_rows($conn, "SELECT id, full_name, email, role, faculty, major, is_verified, created_at FROM users ORDER BY id DESC"));
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(2);
    admin_export_sheet($workbook, "Products", [
        "Product ID", "Seller ID", "Seller", "Name", "Category", "Description", "Price", "Condition", "Sold", "Blocked", "Removed", "Created",
    ], admin_query_rows($conn, "SELECT p.id, p.seller_id, u.full_name seller_name, p.name, p.category, p.description, p.price, p.product_condition, p.is_sold, p.is_blocked, p.is_deleted, p.created_at FROM products p JOIN users u ON u.id = p.seller_id ORDER BY p.id DESC"));
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(3);
    admin_export_sheet($workbook, "Transactions", [
        "Transaction ID", "Product ID", "Product", "Buyer ID", "Buyer", "Seller ID", "Seller", "Amount", "Status", "Created Month",
        "Payment Type", "Payment Method", "Meetup Location", "Meetup Time", "Created",
    ], admin_query_rows($conn, "SELECT t.id, t.product_id, p.name product_name, t.buyer_id, b.full_name buyer_name, t.seller_id, s.full_name seller_name, t.amount, t.payment_status, DATE_FORMAT(t.created_at, '%Y-%m') transaction_month, t.payment_type, t.payment_method, t.meetup_location, t.meetup_time, t.created_at FROM transactions t JOIN products p ON p.id = t.product_id JOIN users b ON b.id = t.buyer_id JOIN users s ON s.id = t.seller_id ORDER BY t.id DESC"));
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(4);
    admin_export_sheet($workbook, "Monthly Transactions", [
        "Month", "Transaction Count", "Total Order Amount", "Completed Count", "Completed Amount", "Pending Count", "Paid Count", "Cancelled Count",
    ], $monthlyTransactionRows);
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(5);
    admin_export_sheet($workbook, "Reviews", [
        "Review ID", "Transaction ID", "Reviewer ID", "Reviewer", "Reviewee ID", "Reviewee", "Rating", "Comment", "Created",
    ], admin_query_rows($conn, "SELECT r.id, r.transaction_id, r.reviewer_id, reviewer.full_name reviewer_name, r.reviewee_id, reviewee.full_name reviewee_name, r.rating, r.comment, r.created_at FROM reviews r JOIN users reviewer ON reviewer.id = r.reviewer_id JOIN users reviewee ON reviewee.id = r.reviewee_id ORDER BY r.id DESC"));
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(6);
    admin_export_sheet($workbook, "Reports", [
        "Report ID", "Type", "Reporter ID", "Reporter", "Product ID", "Product", "Reported Account ID", "Reported Account",
        "Reason", "Details", "Status", "Created",
    ], admin_query_rows($conn, "SELECT r.id, IF(r.product_id IS NULL, 'account', 'product') report_type, r.reporter_id, reporter.full_name reporter_name, r.product_id, p.name product_name, r.reported_user_id, reported.full_name reported_name, r.reason, r.details, r.status, r.created_at FROM reports r JOIN users reporter ON reporter.id = r.reporter_id LEFT JOIN products p ON p.id = r.product_id LEFT JOIN users reported ON reported.id = r.reported_user_id ORDER BY r.id DESC"));
    $workbook->createSheet();
    $workbook->setActiveSheetIndex(7);
    admin_export_sheet($workbook, "Favorites", [
        "Favorite ID", "User ID", "User", "Product ID", "Product", "Created",
    ], admin_query_rows($conn, "SELECT f.id, f.user_id, u.full_name user_name, f.product_id, p.name product_name, f.created_at FROM favorites f JOIN users u ON u.id = f.user_id JOIN products p ON p.id = f.product_id ORDER BY f.id DESC"));
    admin_send_workbook($workbook, "looply-website-data.xlsx");
}

if (isset($_GET["download_pdf"])) {
    $documentId = filter_var($_GET["download_pdf"], FILTER_VALIDATE_INT);
    if ($documentId === false || $documentId < 1) {
        http_response_code(400);
        exit("Invalid document.");
    }
    $documentQuery = $conn->prepare("SELECT original_name, storage_path FROM admin_documents WHERE id = ?");
    $documentQuery->bind_param("i", $documentId);
    $documentQuery->execute();
    $document = $documentQuery->get_result()->fetch_assoc();
    if (!$document || !preg_match("#^private/admin-documents/[a-f0-9]{32}\\.pdf$#", $document["storage_path"])) {
        http_response_code(404);
        exit("Document not found.");
    }
    $filePath = PRIVATE_UPLOAD_DIRECTORY . DIRECTORY_SEPARATOR . "admin-documents" . DIRECTORY_SEPARATOR . basename($document["storage_path"]);
    if (!is_file($filePath)) {
        http_response_code(404);
        exit("Document file not found.");
    }
    header("Content-Type: application/pdf");
    header('Content-Disposition: attachment; filename="document.pdf"; filename*=UTF-8\'\'' . rawurlencode(basename($document["original_name"])));
    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: no-store, private");
    readfile($filePath);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf_token();
    $action = $_POST["action"] ?? "";
    if ($action === "add_reviewer") {
        $emailInput = $_POST["reviewer_email"] ?? "";
        $reviewerEmail = is_string($emailInput) ? strtolower(trim($emailInput)) : "";
        if (!filter_var($reviewerEmail, FILTER_VALIDATE_EMAIL)) {
            $error = "Enter a valid email address for the staff account.";
        } else {
            $reviewerQuery = $conn->prepare("SELECT id, role FROM users WHERE email = ?");
            $reviewerQuery->bind_param("s", $reviewerEmail);
            $reviewerQuery->execute();
            $reviewer = $reviewerQuery->get_result()->fetch_assoc();
            if (!$reviewer) {
                $error = "No account uses that email. Ask the staff member to register or use an existing account.";
            } elseif (in_array($reviewer["role"], ["admin", "reviewer"], true)) {
                $error = $reviewer["role"] === "admin"
                    ? "This account already has full admin access."
                    : "This account is already a report reviewer.";
            } else {
                $promote = $conn->prepare("UPDATE users SET reviewer_previous_role = role, role = 'reviewer' WHERE id = ?");
                $promote->bind_param("i", $reviewer["id"]);
                $promote->execute();
                $notice = "Report reviewer access granted to " . $reviewerEmail . ".";
            }
        }
    } elseif ($action === "create_user") {
        $fullName = admin_user_input("full_name");
        $email = strtolower(admin_user_input("email"));
        $password = $_POST["password"] ?? "";
        $role = admin_user_input("role");
        $faculty = admin_user_input("faculty");
        $major = admin_user_input("major");
        $verified = isset($_POST["is_verified"]) && $_POST["is_verified"] === "1" ? 1 : 0;

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            $error = "Enter a name between 2 and 120 characters and a valid email address up to 120 characters.";
        } elseif (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            $error = "Set a password between 8 and 72 characters.";
        } elseif (
            !in_array($role, ["buyer", "seller", "reviewer"], true)
            || mb_strlen($faculty) > 120 || mb_strlen($major) > 120
            || !admin_valid_faculty_major($conn, $facultyMajors, $faculty, $major)
        ) {
            $error = "Choose a valid role and matching faculty and major.";
        } else {
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);
            $insert = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role, faculty, major, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $insert->bind_param("ssssssi", $fullName, $email, $passwordHash, $role, $faculty, $major, $verified);
            try {
                $insert->execute();
                $notice = "Account created for " . $email . ".";
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() !== 1062) {
                    throw $exception;
                }
                $error = "An account already uses that email address.";
            }
        }
    } elseif ($action === "update_user") {
        $userId = filter_var($_POST["user_id"] ?? null, FILTER_VALIDATE_INT);
        $fullName = admin_user_input("full_name");
        $email = strtolower(admin_user_input("email"));
        $role = admin_user_input("role");
        $faculty = admin_user_input("faculty");
        $major = admin_user_input("major");
        $verified = isset($_POST["is_verified"]) && $_POST["is_verified"] === "1" ? 1 : 0;
        $blocked = isset($_POST["is_blocked"]) && $_POST["is_blocked"] === "1" ? 1 : 0;

        if ($userId === false || $userId < 1) {
            $error = "Choose a valid account.";
        } elseif ($userId === (int)$user["id"]) {
            $error = "Edit your own administrator account from your profile instead.";
        } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            $error = "Enter a name between 2 and 120 characters and a valid email address up to 120 characters.";
        } elseif (
            !in_array($role, ["buyer", "seller", "reviewer"], true)
            || mb_strlen($faculty) > 120 || mb_strlen($major) > 120
            || !admin_valid_faculty_major($conn, $facultyMajors, $faculty, $major, $userId === false ? 0 : $userId)
        ) {
            $error = "Choose a valid role and matching faculty and major.";
        } else {
            $update = $conn->prepare("UPDATE users SET reviewer_previous_role = CASE WHEN ? = 'reviewer' AND role IN ('buyer', 'seller') THEN role WHEN ? <> 'reviewer' THEN NULL ELSE reviewer_previous_role END, full_name = ?, email = ?, role = ?, faculty = ?, major = ?, is_verified = ?, is_blocked = ? WHERE id = ? AND role <> 'admin'");
            $update->bind_param("sssssssiii", $role, $role, $fullName, $email, $role, $faculty, $major, $verified, $blocked, $userId);
            try {
                $update->execute();
                $notice = $update->affected_rows === 1 ? "Account updated." : "No changes were made, or the account is protected.";
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() !== 1062) {
                    throw $exception;
                }
                $error = "An account already uses that email address.";
            }
        }
    } elseif ($action === "delete_user") {
        $userId = filter_var($_POST["user_id"] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1) {
            $error = "Choose a valid account.";
        } elseif ($userId === (int)$user["id"]) {
            $error = "You cannot delete your own administrator account.";
        } else {
            $conn->begin_transaction();
            $targetQuery = $conn->prepare("SELECT role FROM users WHERE id = ? FOR UPDATE");
            $targetQuery->bind_param("i", $userId);
            $targetQuery->execute();
            $target = $targetQuery->get_result()->fetch_assoc();

            if (!$target) {
                $conn->rollback();
                $error = "That account no longer exists.";
            } elseif ($target["role"] === "admin") {
                $conn->rollback();
                $error = "Administrator accounts cannot be deleted here.";
            } else {
                $relatedRecords = [
                    ["products", "seller_id"],
                    ["transactions", "buyer_id"],
                    ["transactions", "seller_id"],
                    ["chats", "sender_id"],
                    ["chats", "receiver_id"],
                    ["reviews", "reviewer_id"],
                    ["reviews", "reviewee_id"],
                    ["favorites", "user_id"],
                    ["notifications", "user_id"],
                    ["reports", "reporter_id"],
                    ["reports", "reported_user_id"],
                    ["admin_documents", "uploaded_by"],
                ];
                $recordCount = 0;
                foreach ($relatedRecords as [$table, $column]) {
                    $countQuery = $conn->prepare("SELECT COUNT(*) total FROM `$table` WHERE `$column` = ?");
                    $countQuery->bind_param("i", $userId);
                    $countQuery->execute();
                    $recordCount += (int)$countQuery->get_result()->fetch_assoc()["total"];
                }

                if ($recordCount > 0) {
                    $conn->rollback();
                    $error = "This account has related marketplace or staff records and cannot be deleted. Change its role to revoke access instead.";
                } else {
                    // Hapus notifikasi staff milik akun ini dulu supaya tidak menghalangi penghapusan
                    $cleanup = $conn->prepare("DELETE FROM staff_notifications WHERE user_id = ?");
                    $cleanup->bind_param("i", $userId);
                    $cleanup->execute();
                    $delete = $conn->prepare("DELETE FROM users WHERE id = ? AND role <> 'admin'");
                    $delete->bind_param("i", $userId);
                    $delete->execute();
                    $conn->commit();
                    $notice = $delete->affected_rows === 1 ? "Account deleted." : "The account was not deleted.";
                }
            }
        }
    } elseif ($action === "revoke_reviewer") {
        $userId = filter_var($_POST["user_id"] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1 || $userId === (int)$user["id"]) {
            $error = "Choose a valid reviewer account other than your own.";
        } else {
            $revoke = $conn->prepare("UPDATE users SET role = COALESCE(reviewer_previous_role, 'buyer'), reviewer_previous_role = NULL WHERE id = ? AND role = 'reviewer'");
            $revoke->bind_param("i", $userId);
            $revoke->execute();
            $notice = $revoke->affected_rows === 1 ? "Reviewer access revoked." : "That account is no longer a reviewer.";
        }
    } elseif ($action === "mark_staff_notifications_read") {
        $read = $conn->prepare("UPDATE staff_notifications SET is_read = 1 WHERE user_id = ?");
        $read->bind_param("i", $user["id"]);
        $read->execute();
        $notice = "Staff notifications marked as read.";
    } elseif (in_array($action, ["block_reported_product", "delete_reported_product", "suspend_reported_account"], true)) {
        $reportId = filter_var($_POST["report_id"] ?? null, FILTER_VALIDATE_INT);
        if ($reportId === false || $reportId < 1) {
            $error = "Choose a valid report.";
        } else {
            try {
                $notice = moderate_report($conn, $reportId, $action);
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }
    } elseif ($action === "update_report") {
        $reportId = filter_var($_POST["report_id"] ?? null, FILTER_VALIDATE_INT);
        $status = $_POST["status"] ?? "";
        if ($reportId === false || $reportId < 1 || !is_string($status) || !in_array($status, $reportStatuses, true) || $status === "actioned") {
            $error = "Choose a valid report and status. Use a moderation action to mark a report actioned.";
        } else {
            // Report yang sudah actioned tidak boleh diubah statusnya
            $update = $conn->prepare("UPDATE reports SET status = ? WHERE id = ? AND status <> 'actioned'");
            $update->bind_param("si", $status, $reportId);
            $update->execute();
            $notice = $update->affected_rows === 1 ? "Report status updated." : "Report status is unchanged, already actioned, or the report no longer exists.";
            if ($update->affected_rows === 1) {
                notify_staff($conn, "Report #" . $reportId . " status changed to " . $status . ".", "admin/admin-dashboard.php#reports");
            }
        }
    } elseif ($action === "upload_pdf") {
        $file = $_FILES["pdf_file"] ?? [];
        if (($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE || ($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_FORM_SIZE) {
            $error = "PDF files must be 4 MB or smaller.";
        } elseif (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = "Choose a PDF file to upload.";
        } elseif (($file["size"] ?? 0) > 4 * 1024 * 1024) {
            $error = "PDF files must be 4 MB or smaller.";
        } elseif (!is_uploaded_file($file["tmp_name"] ?? "")) {
            $error = "The selected upload is invalid.";
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file["tmp_name"]);
            $signature = file_get_contents($file["tmp_name"], false, null, 0, 5);
            if ($mime !== "application/pdf" || $signature !== "%PDF-") {
                $error = "Upload a valid PDF document.";
            } else {
                $directory = PRIVATE_UPLOAD_DIRECTORY . DIRECTORY_SEPARATOR . "admin-documents";
                if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
                    throw new RuntimeException("Could not create the private document directory.");
                }
                $filename = bin2hex(random_bytes(16)) . ".pdf";
                $destination = $directory . DIRECTORY_SEPARATOR . $filename;
                if (!move_uploaded_file($file["tmp_name"], $destination)) {
                    throw new RuntimeException("Could not store the uploaded PDF.");
                }
                $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', basename((string)($file["name"] ?? "document.pdf")));
                $originalName = mb_substr($originalName ?: "document.pdf", 0, 255);
                $storagePath = "private/admin-documents/" . $filename;
                $insert = $conn->prepare("INSERT INTO admin_documents (original_name, storage_path, uploaded_by) VALUES (?, ?, ?)");
                $insert->bind_param("ssi", $originalName, $storagePath, $user["id"]);
                try {
                    $insert->execute();
                } catch (Throwable $exception) {
                    if (is_file($destination) && !unlink($destination)) {
                        error_log("Could not remove an unregistered admin PDF upload.");
                    }
                    throw $exception;
                }

                try {
                    $parsedPdf = (new Parser())->parseFile($destination);
                    $lines = preg_split('/\R/u', $parsedPdf->getText()) ?: [];
                    $workbook = new Spreadsheet();
                    $sheet = $workbook->getActiveSheet();
                    $sheet->setTitle("Extracted text");
                    $sheet->setCellValueExplicit("A1", "Extracted PDF text", DataType::TYPE_STRING);
                    $rowNumber = 2;
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if ($line === "") {
                            continue;
                        }
                        $columns = preg_split('/\t+| {2,}/u', $line) ?: [$line];
                        foreach ($columns as $column => $value) {
                            $sheet->setCellValueExplicit([$column + 1, $rowNumber], trim($value), DataType::TYPE_STRING);
                        }
                        $rowNumber++;
                    }
                    if ($rowNumber === 2) {
                        throw new RuntimeException("No extractable text was found. Scanned PDFs need OCR before conversion.");
                    }
                    $sheet->freezePane("A2");
                    $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
                    foreach (range(1, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn())) as $column) {
                        $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
                    }
                    $downloadName = preg_replace('/[^A-Za-z0-9._-]/', '-', pathinfo($originalName, PATHINFO_FILENAME));
                    admin_send_workbook($workbook, "extracted-" . trim($downloadName, ".-") . ".xlsx");
                } catch (RuntimeException $exception) {
                    $error = $exception->getMessage();
                } catch (Throwable $exception) {
                    error_log("Admin PDF extraction failed: " . $exception->getMessage());
                    $error = "The PDF was saved, but its text could not be extracted. Scanned PDFs may require OCR.";
                }
            }
        }
    } else {
        $error = "Unknown admin action.";
    }
}

$counts = [];
foreach ([
    "users" => "SELECT COUNT(*) total FROM users",
    "products" => "SELECT COUNT(*) total FROM products",
    "transactions" => "SELECT COUNT(*) total FROM transactions",
    "reports" => "SELECT COUNT(*) total FROM reports WHERE status = 'pending'",
    "reviews" => "SELECT COUNT(*) total FROM reviews",
    "messages" => "SELECT COUNT(*) total FROM chats",
] as $key => $query) {
    $counts[$key] = (int)$conn->query($query)->fetch_assoc()["total"];
}
$reports = admin_query_rows(
    $conn,
    "SELECT r.id, r.product_id, r.reported_user_id, r.reason, r.details, r.status, r.created_at,
            reporter.full_name reporter_name, p.name product_name, p.is_blocked product_blocked, p.is_deleted product_deleted,
            reported.full_name reported_name, reported.is_blocked account_blocked, reported.role reported_role
     FROM reports r
     JOIN users reporter ON reporter.id = r.reporter_id
     LEFT JOIN products p ON p.id = r.product_id
     LEFT JOIN users reported ON reported.id = r.reported_user_id
     ORDER BY FIELD(r.status, 'pending', 'reviewed', 'actioned', 'dismissed'), r.created_at DESC
     LIMIT 50"
);
$staffNotifications = admin_query_rows($conn, "SELECT id, message, link, is_read, created_at FROM staff_notifications WHERE user_id = " . (int)$user["id"] . " ORDER BY created_at DESC, id DESC LIMIT 20");
$unreadStaffNotifications = (int)$conn->query("SELECT COUNT(*) total FROM staff_notifications WHERE user_id = " . (int)$user["id"] . " AND is_read = 0")->fetch_assoc()["total"];
$users = admin_query_rows($conn, "SELECT id, full_name, email, role, faculty, major, is_verified, is_blocked, created_at FROM users ORDER BY created_at DESC, id DESC");
$reviewers = admin_query_rows($conn, "SELECT id, full_name, email FROM users WHERE role = 'reviewer' ORDER BY full_name, id");
$products = admin_query_rows($conn, "SELECT p.id, p.name, p.category, p.price, p.is_sold, p.is_blocked, p.is_deleted, p.created_at, u.full_name seller_name FROM products p JOIN users u ON u.id = p.seller_id ORDER BY p.created_at DESC LIMIT 50");
$transactions = admin_query_rows($conn, "SELECT t.id, p.name product_name, b.full_name buyer_name, s.full_name seller_name, t.amount, t.payment_status, t.payment_type, t.created_at FROM transactions t JOIN products p ON p.id = t.product_id JOIN users b ON b.id = t.buyer_id JOIN users s ON s.id = t.seller_id ORDER BY t.created_at DESC LIMIT 50");
$monthlyTransactions = admin_query_rows(
    $conn,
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
);
$reviews = admin_query_rows($conn, "SELECT r.id, reviewer.full_name reviewer_name, reviewee.full_name reviewee_name, r.rating, r.comment, r.created_at FROM reviews r JOIN users reviewer ON reviewer.id = r.reviewer_id JOIN users reviewee ON reviewee.id = r.reviewee_id ORDER BY r.created_at DESC LIMIT 50");
$documents = admin_query_rows($conn, "SELECT d.id, d.original_name, d.created_at, u.full_name uploader_name FROM admin_documents d JOIN users u ON u.id = d.uploaded_by ORDER BY d.created_at DESC LIMIT 30");

sr_head("Admin dashboard | LOOPLY");
?>
<body class="sr-body">
<?php include dirname(__DIR__) . "/includes/navbar.php"; ?>
<main class="sr-main">
    <section class="sr-pagehead sr-in" style="--i:0">
        <div>
            <small>Staff workspace</small>
            <h1>Admin dashboard</h1>
            <p>Review marketplace activity, reports, and uploaded documents.</p>
        </div>
        <div class="sr-actions">
            <a href="print-report.php" target="_blank" rel="noopener" class="sr-btn sr-outline">Preview printable report</a>
            <a href="?export=website" class="sr-btn sr-save">Export website data (.xlsx)</a>
        </div>
    </section>

    <?php if ($error): ?><p role="alert" class="sr-alert error"><?= e($error) ?></p><?php endif; ?>
    <?php if ($notice): ?><p role="status" class="sr-alert ok"><?= e($notice) ?></p><?php endif; ?>

    <section class="sr-stats" aria-label="Website overview" style="margin-top:6px">
        <?php foreach ([
            ["Users", $counts["users"], "Registered accounts", "👥", "#e7e1ff"],
            ["Listings", $counts["products"], "Products listed", "🛍️", "rgba(255,90,31,.1)"],
            ["Transactions", $counts["transactions"], "Marketplace orders", "🧾", "#dcf6e6"],
            ["Pending reports", $counts["reports"], "Require staff review", "⏳", "#fff2cf"],
            ["Reviews", $counts["reviews"], "Buyer feedback", "⭐", "#fde8ed"],
            ["Messages", $counts["messages"], "Count only; content stays private", "💬", "#eceff4"],
        ] as $i => [$label, $count, $description, $icon, $iconBg]): ?>
            <article class="sr-card sr-stat sr-in" style="--i:<?= $i + 2 ?>">
                <div class="sr-stat-icon" style="background:<?= e($iconBg) ?>"><?= $icon ?></div>
                <div><b><?= number_format((int)$count) ?></b><span class="sr-stat-label"><?= e($label) ?></span><span class="sr-stat-note"><?= e($description) ?></span></div>
            </article>
        <?php endforeach; ?>
    </section>

    <nav class="sr-jump" aria-label="Dashboard sections">
        <a href="#reports" data-tab="reports" aria-current="page">Reports<?php if ($counts["reports"] > 0): ?><span class="sr-count"><?= (int)$counts["reports"] ?></span><?php endif; ?></a>
        <a href="#staff-access" data-tab="staff-access">Staff access</a>
        <a href="#documents" data-tab="documents">Documents</a>
        <a href="#users" data-tab="users">Users</a>
        <a href="#products" data-tab="products">Listings</a>
        <a href="#transactions" data-tab="transactions">Transactions</a>
        <a href="#reviews" data-tab="reviews">Reviews</a>
    </nav>

    <div class="sr-panel" data-panel="reports">
    <div class="sr-grid">
        <?php sr_reports_section($reports, $reasonLabels, "Report review queue", 8); ?>
        <?php sr_notifications_card($staffNotifications, $unreadStaffNotifications, 9); ?>
    </div>

    </div>
    <div class="sr-panel" data-panel="staff-access">
    <section id="staff-access" class="sr-card sr-section">
        <div class="sr-split">
            <div><h2>Manage report reviewers</h2><p class="sr-sub">Reviewers can only see and update the report queue. Grant access to an existing account or revoke it below.</p></div>
            <form method="post" class="sr-rowform">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_reviewer">
                <label for="reviewer_email" class="sr-sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Existing account email</label>
                <input id="reviewer_email" name="reviewer_email" type="email" required maxlength="120" placeholder="staff@university.edu" class="sr-input">
                <button class="sr-btn sr-purple">Grant reviewer access</button>
            </form>
        </div>
        <?php if (!$reviewers): ?>
            <div class="sr-empty">There are no accounts with reviewer access.</div>
        <?php else: ?>
            <div class="sr-scroll" style="margin-top:14px">
                <table class="sr-table" style="min-width:600px">
                    <thead><tr><th>Reviewer</th><th>Email</th><th>Access</th></tr></thead>
                    <tbody>
                    <?php foreach ($reviewers as $reviewer): ?>
                        <tr>
                            <td>#<?= (int)$reviewer["id"] ?> · <?= e($reviewer["full_name"]) ?></td>
                            <td><?= e($reviewer["email"]) ?></td>
                            <td>
                                <?php if ((int)$reviewer["id"] === (int)$user["id"]): ?>
                                    <span class="sr-muted">Your account</span>
                                <?php else: ?>
                                    <form method="post" data-confirm="Revoke report reviewer access for this account?" data-confirm-title="Revoke access?" data-confirm-label="Revoke access" data-tone="danger">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="revoke_reviewer">
                                        <input type="hidden" name="user_id" value="<?= (int)$reviewer["id"] ?>">
                                        <button class="sr-btn sr-remove">Revoke access</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    </div>
    <div class="sr-panel" data-panel="documents">
    <section id="documents" class="sr-two" style="scroll-margin-top:96px">
        <div class="sr-card">
            <h2>Upload and extract a PDF</h2>
            <p class="sr-sub">PDFs are stored privately for staff. Text-based PDFs can be converted to an Excel workbook; scanned PDFs require OCR.</p>
            <form method="post" enctype="multipart/form-data" style="margin-top:16px;display:grid;gap:12px">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="upload_pdf">
                <label for="pdf_file" class="sr-label" style="margin:0">PDF file (4 MB max)</label>
                <input id="pdf_file" name="pdf_file" type="file" accept="application/pdf,.pdf" required class="sr-input">
                <button class="sr-btn sr-save">Upload PDF and download extracted Excel</button>
            </form>
            <p class="sr-hint" style="margin-top:12px">Extraction exports PDF text lines into spreadsheet rows. It does not perform OCR or infer table structure from images.</p>
        </div>
        <div class="sr-card">
            <h2>Stored staff documents</h2>
            <?php if (!$documents): ?>
                <div class="sr-empty">No PDFs have been uploaded.</div>
            <?php else: ?>
                <ul class="sr-doclist" style="margin-top:8px">
                    <?php foreach ($documents as $document): ?>
                        <li>
                            <div style="min-width:0"><p style="font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:260px"><?= e($document["original_name"]) ?></p><p class="sr-muted">Uploaded by <?= e($document["uploader_name"]) ?> · <?= e(sr_date($document["created_at"])) ?></p></div>
                            <a class="sr-linka" href="?download_pdf=<?= (int)$document["id"] ?>">Download PDF</a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>

    </div>
    <div class="sr-panel" data-panel="users">
    <section id="users" class="sr-card sr-section">
        <div class="sr-head" style="margin-bottom:16px">
            <div><h2>User account management</h2><p class="sr-sub">Create accounts, edit account details and access roles, or delete accounts with no related website history. Administrator accounts are protected.</p></div>
        </div>
        <form method="post" class="sr-formpanel sr-formgrid">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_user">
            <div><label for="new_user_name" class="sr-label">Full name</label><input id="new_user_name" name="full_name" required minlength="2" maxlength="120" class="sr-input"></div>
            <div><label for="new_user_email" class="sr-label">Email</label><input id="new_user_email" name="email" type="email" required maxlength="120" placeholder="user@gmail.com" class="sr-input"></div>
            <div><label for="new_user_password" class="sr-label">Initial password</label><input id="new_user_password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="sr-input"><p class="sr-hint">8–72 characters; stored as a password hash.</p></div>
            <div><label for="new_user_role" class="sr-label">Role</label><select id="new_user_role" name="role" class="sr-input"><option value="buyer">Buyer</option><option value="seller">Seller</option><option value="reviewer">Report reviewer</option></select></div>
            <div><label for="new_user_faculty" class="sr-label">Faculty</label><select id="new_user_faculty" name="faculty" class="sr-input"><option value="">Select a faculty (optional)</option><?php foreach ($facultyMajors as $facultyOption => $majorOptions): ?><option value="<?= e($facultyOption) ?>"><?= e($facultyOption) ?></option><?php endforeach; ?></select></div>
            <div><label for="new_user_major" class="sr-label">Major</label><select id="new_user_major" name="major" class="sr-input" disabled><option value="">Select a major (optional)</option></select></div>
            <label class="sr-check"><input type="checkbox" name="is_verified" value="1">Mark as verified</label>
            <div><button class="sr-btn sr-save" style="width:100%">Create account</button></div>
        </form>
        <div class="sr-scroll">
            <table class="sr-table" style="min-width:1250px">
                <thead><tr><th>ID</th><th>Name / email</th><th>Role</th><th>Faculty</th><th>Major</th><th>Verified</th><th>Suspended</th><th>Joined / actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $row): ?>
                    <?php $protectedAccount = $row["role"] === "admin" || (int)$row["id"] === (int)$user["id"]; ?>
                    <tr>
                        <td>#<?= (int)$row["id"] ?><?= $protectedAccount ? '<span class="sr-muted" style="display:block">Protected administrator</span>' : "" ?></td>
                        <td>
                            <?php if ($protectedAccount): ?>
                                <strong><?= e($row["full_name"]) ?></strong><div class="sr-muted"><?= e($row["email"]) ?></div>
                            <?php else: ?>
                                <form id="user-edit-<?= (int)$row["id"] ?>" method="post" style="display:grid;gap:8px">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="update_user">
                                    <input type="hidden" name="user_id" value="<?= (int)$row["id"] ?>">
                                    <input name="full_name" aria-label="Full name" required minlength="2" maxlength="120" value="<?= e($row["full_name"]) ?>" class="sr-input sm">
                                    <input name="email" aria-label="Email" type="email" required maxlength="120" value="<?= e($row["email"]) ?>" class="sr-input sm">
                                </form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($protectedAccount): ?>
                                <span class="sr-badge sr-reviewed"><?= e(ucfirst($row["role"])) ?></span>
                            <?php else: ?>
                                <select form="user-edit-<?= (int)$row["id"] ?>" name="role" aria-label="Account role" class="sr-select sm">
                                    <?php foreach (["buyer" => "Buyer", "seller" => "Seller", "reviewer" => "Reviewer"] as $roleValue => $roleLabel): ?>
                                        <option value="<?= e($roleValue) ?>" <?= $row["role"] === $roleValue ? "selected" : "" ?>><?= e($roleLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </td>
                        <td><?php if ($protectedAccount): ?><?= e($row["faculty"] ?? "") ?><?php else: ?>
                            <?php $facultySelectId = "user-faculty-" . (int)$row["id"]; $majorSelectId = "user-major-" . (int)$row["id"]; $rowFaculty = (string)($row["faculty"] ?? ""); $rowMajor = (string)($row["major"] ?? ""); ?>
                            <select id="<?= e($facultySelectId) ?>" form="user-edit-<?= (int)$row["id"] ?>" name="faculty" aria-label="Faculty" data-major-select="<?= e($majorSelectId) ?>" data-original-faculty="<?= e($rowFaculty) ?>" class="sr-select sm" style="width:224px">
                                <option value="">Select a faculty (optional)</option>
                                <?php foreach ($facultyMajors as $facultyOption => $majorOptions): ?><option value="<?= e($facultyOption) ?>" <?= $rowFaculty === $facultyOption ? "selected" : "" ?>><?= e($facultyOption) ?></option><?php endforeach; ?>
                                <?php if ($rowFaculty !== "" && !isset($facultyMajors[$rowFaculty])): ?><option value="<?= e($rowFaculty) ?>" selected><?= e($rowFaculty) ?> (existing value)</option><?php endif; ?>
                            </select>
                        <?php endif; ?></td>
                        <td><?php if ($protectedAccount): ?><?= e($row["major"] ?? "") ?><?php else: ?>
                            <select id="<?= e($majorSelectId) ?>" form="user-edit-<?= (int)$row["id"] ?>" name="major" aria-label="Major" data-original-major="<?= e($rowMajor) ?>" class="sr-select sm" style="width:192px">
                                <option value="">Select a major (optional)</option>
                                <?php foreach ($facultyMajors[$rowFaculty] ?? [] as $majorOption): ?><option value="<?= e($majorOption) ?>" <?= $rowMajor === $majorOption ? "selected" : "" ?>><?= e($majorOption) ?></option><?php endforeach; ?>
                                <?php if ($rowMajor !== "" && !in_array($rowMajor, $facultyMajors[$rowFaculty] ?? [], true)): ?><option value="<?= e($rowMajor) ?>" selected><?= e($rowMajor) ?> (existing value)</option><?php endif; ?>
                            </select>
                        <?php endif; ?></td>
                        <td>
                            <?php if ($protectedAccount): ?>
                                <?= (int)$row["is_verified"] ? "Yes" : "No" ?>
                            <?php else: ?>
                                <label style="display:flex;align-items:center;gap:8px"><input form="user-edit-<?= (int)$row["id"] ?>" type="checkbox" name="is_verified" value="1" <?= (int)$row["is_verified"] ? "checked" : "" ?>><span class="sr-sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Verified</span><?= (int)$row["is_verified"] ? "Yes" : "No" ?></label>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($protectedAccount): ?>
                                <?= (int)$row["is_blocked"] ? "Yes" : "No" ?>
                            <?php else: ?>
                                <label style="display:flex;align-items:center;gap:8px"><input form="user-edit-<?= (int)$row["id"] ?>" type="checkbox" name="is_blocked" value="1" <?= (int)$row["is_blocked"] ? "checked" : "" ?>><span class="sr-sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Suspended</span><?= (int)$row["is_blocked"] ? "Yes" : "No" ?></label>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="sr-date" style="margin-bottom:8px"><?= e(sr_date($row["created_at"])) ?></div>
                            <?php if (!$protectedAccount): ?>
                                <div class="sr-btnrow">
                                    <button form="user-edit-<?= (int)$row["id"] ?>" class="sr-btn sr-save">Save</button>
                                    <form method="post" data-confirm="<?= e('Delete account for ' . $row["full_name"] . '? This cannot be undone.') ?>" data-confirm-title="Delete this account?" data-confirm-label="Delete account" data-tone="danger">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?= (int)$row["id"] ?>">
                                        <button class="sr-btn sr-remove">Delete</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    </div>
    <div class="sr-panel" data-panel="products">
    <section id="products" class="sr-card sr-section">
        <div class="sr-head"><div><h2>Product listings</h2><div class="sr-sub">Latest 50</div></div></div>
        <div class="sr-scroll"><table class="sr-table" style="min-width:850px">
            <thead><tr><th>ID / product</th><th>Seller</th><th>Category</th><th>Price</th><th>Status</th><th>Moderation</th><th>Created</th></tr></thead>
            <tbody><?php foreach ($products as $row): ?>
                <?php
                $moderationLabel = (int)$row["is_deleted"] ? "Removed" : ((int)$row["is_blocked"] ? "Blocked" : "");
                ?>
                <tr>
                    <td>#<?= (int)$row["id"] ?> · <?= e($row["name"]) ?></td>
                    <td><?= e($row["seller_name"]) ?></td>
                    <td><?= e($row["category"]) ?></td>
                    <td style="white-space:nowrap">Rp <?= number_format((float)$row["price"], 0, ",", ".") ?></td>
                    <td><span class="sr-badge <?= (int)$row["is_sold"] ? "sr-sold" : "sr-available" ?>"><?= (int)$row["is_sold"] ? "Sold" : "Available" ?></span></td>
                    <td><?php if ($moderationLabel !== ""): ?><span class="sr-badge sr-<?= e(strtolower($moderationLabel)) ?>"><?= e($moderationLabel) ?></span><?php else: ?><span class="sr-muted">—</span><?php endif; ?></td>
                    <td class="sr-date"><?= e(sr_date($row["created_at"])) ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>

    </div>
    <div class="sr-panel" data-panel="transactions">
    <section id="transactions" class="sr-card sr-section">
        <div class="sr-head" style="margin-bottom:6px">
            <div><h2>Transactions by month</h2><p class="sr-sub">Monthly totals use the transaction creation date. Completed amounts are shown separately from total order amounts.</p></div>
        </div>
        <?php if (!$monthlyTransactions): ?>
            <div class="sr-empty">No transaction data is available.</div>
        <?php else: ?>
            <div class="sr-scroll">
                <table class="sr-table" style="min-width:850px">
                    <thead><tr><th>Month</th><th>Transactions</th><th>Total order amount</th><th>Completed</th><th>Completed amount</th><th>Pending</th><th>Paid</th><th>Cancelled</th></tr></thead>
                    <tbody>
                    <?php foreach ($monthlyTransactions as $row): ?>
                        <tr>
                            <td style="font-weight:700"><?= e($row["transaction_month"]) ?></td>
                            <td><?= number_format((int)$row["transaction_count"]) ?></td>
                            <td style="white-space:nowrap">Rp <?= number_format((float)$row["total_amount"], 0, ",", ".") ?></td>
                            <td><?= number_format((int)$row["completed_count"]) ?></td>
                            <td style="white-space:nowrap">Rp <?= number_format((float)$row["completed_amount"], 0, ",", ".") ?></td>
                            <td><?= number_format((int)$row["pending_count"]) ?></td>
                            <td><?= number_format((int)$row["paid_count"]) ?></td>
                            <td><?= number_format((int)$row["cancelled_count"]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <h3>Recent transactions <span class="sr-muted" style="font-weight:400">(latest 50)</span></h3>
        <div class="sr-scroll"><table class="sr-table" style="min-width:800px">
            <thead><tr><th>ID / product</th><th>Buyer</th><th>Seller</th><th>Amount</th><th>Payment</th><th>Status</th><th>Created</th></tr></thead>
            <tbody><?php foreach ($transactions as $row): ?>
                <tr>
                    <td>#<?= (int)$row["id"] ?> · <?= e($row["product_name"]) ?></td>
                    <td><?= e($row["buyer_name"]) ?></td>
                    <td><?= e($row["seller_name"]) ?></td>
                    <td style="white-space:nowrap">Rp <?= number_format((float)$row["amount"], 0, ",", ".") ?></td>
                    <td><?= e($row["payment_type"]) ?></td>
                    <td><span class="sr-badge sr-<?= e(strtolower((string)$row["payment_status"])) ?>"><?= e($row["payment_status"]) ?></span></td>
                    <td class="sr-date"><?= e(sr_date($row["created_at"])) ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>

    </div>
    <div class="sr-panel" data-panel="reviews">
    <section id="reviews" class="sr-card sr-section">
        <div class="sr-head"><div><h2>Reviews</h2><div class="sr-sub">Latest 50</div></div></div>
        <div class="sr-scroll"><table class="sr-table" style="min-width:700px">
            <thead><tr><th>ID</th><th>Reviewer</th><th>Seller</th><th>Rating</th><th>Comment</th><th>Created</th></tr></thead>
            <tbody><?php foreach ($reviews as $row): ?>
                <tr>
                    <td>#<?= (int)$row["id"] ?></td>
                    <td><?= e($row["reviewer_name"]) ?></td>
                    <td><?= e($row["reviewee_name"]) ?></td>
                    <td style="white-space:nowrap">⭐ <?= (int)$row["rating"] ?>/5</td>
                    <td class="sr-truncate"><?= e($row["comment"] ?: "—") ?></td>
                    <td class="sr-date"><?= e(sr_date($row["created_at"])) ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
</div>
</main>
<?php sr_modal_and_scripts(); ?>
<script>
(function () {
    // Tab section dashboard admin: satu file PHP, tampil satu section per tab
    var links = document.querySelectorAll("[data-tab]");
    var panels = document.querySelectorAll("[data-panel]");
    if (!links.length) return;
    function show(name, remember) {
        var found = false;
        panels.forEach(function (panel) {
            var on = panel.dataset.panel === name;
            panel.hidden = !on;
            if (on) found = true;
        });
        if (!found) return false;
        links.forEach(function (link) {
            if (link.dataset.tab === name) link.setAttribute("aria-current", "page");
            else link.removeAttribute("aria-current");
        });
        if (remember) { try { history.replaceState(null, "", "#" + name); } catch (e) {} }
        return true;
    }
    links.forEach(function (link) {
        link.addEventListener("click", function (event) {
            event.preventDefault();
            show(link.dataset.tab, true);
        });
    });
    window.addEventListener("hashchange", function () { show(location.hash.slice(1), false); });
    if (!show(location.hash.slice(1), false)) show("reports", false);
})();

const facultyMajors = <?= json_encode($facultyMajors, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

function connectFacultyMajor(facultySelect, majorSelect) {
    facultySelect.addEventListener("change", () => {
        majorSelect.replaceChildren(new Option("Select a major", ""));
        const majors = facultyMajors[facultySelect.value] || [];
        for (const major of majors) {
            majorSelect.add(new Option(major, major));
        }
        const originalMajor = majorSelect.dataset.originalMajor || "";
        if (
            facultySelect.value === facultySelect.dataset.originalFaculty
            && originalMajor !== ""
            && !majors.includes(originalMajor)
        ) {
            majorSelect.add(new Option(originalMajor + " (existing value)", originalMajor, true, true));
        }
        majorSelect.disabled = facultySelect.value === "";
        majorSelect.required = facultySelect.value !== "";
    });

    majorSelect.disabled = facultySelect.value === "" && majorSelect.value === "";
    majorSelect.required = facultySelect.value !== "";
}

connectFacultyMajor(
    document.getElementById("new_user_faculty"),
    document.getElementById("new_user_major")
);

for (const facultySelect of document.querySelectorAll("[data-major-select]")) {
    connectFacultyMajor(
        facultySelect,
        document.getElementById(facultySelect.dataset.majorSelect)
    );
}
</script>
<?php include dirname(__DIR__) . "/includes/footer.php"; ?>
</body>
</html>