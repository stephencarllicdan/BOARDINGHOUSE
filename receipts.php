
<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$search = trim($_GET["search"] ?? "");
$start_date = trim($_GET["start_date"] ?? "");
$end_date = trim($_GET["end_date"] ?? "");

$where = [];
$params = [];
$types = "";

if ($search !== "") {
    $where[] = "(
        r.receipt_number LIKE ?
        OR t.first_name LIKE ?
        OR t.last_name LIKE ?
        OR CONCAT(t.first_name, ' ', t.last_name) LIKE ?
        OR rm.room_number LIKE ?
    )";

    $keyword = "%{$search}%";

    for ($i = 0; $i < 5; $i++) {
        $params[] = $keyword;
        $types .= "s";
    }
}

if ($start_date !== "" && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
    $where[] = "DATE(r.issued_at) >= ?";
    $params[] = $start_date;
    $types .= "s";
}

if ($end_date !== "" && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
    $where[] = "DATE(r.issued_at) <= ?";
    $params[] = $end_date;
    $types .= "s";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$sql = "SELECT
            r.receipt_id,
            r.receipt_number,
            r.issued_at,
            r.email_status,
            r.emailed_at,
            p.payment_date,
            p.amount,
            p.payment_for,
            p.payment_method,
            t.first_name,
            t.last_name,
            rm.room_number
        FROM receipts r
        INNER JOIN payments p ON r.payment_id = p.payment_id
        INNER JOIN rental_contracts rc ON p.contract_id = rc.contract_id
        INNER JOIN tenants t ON rc.tenant_id = t.tenant_id
        INNER JOIN rooms rm ON rc.room_id = rm.room_id
        $whereSql
        ORDER BY r.receipt_id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to load receipts: " . htmlspecialchars($conn->error));
}

if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

/* RECEIPT SUMMARY */
$summarySql = "SELECT
    COUNT(*) AS total_receipts,
    COALESCE(SUM(p.amount), 0) AS total_amount,
    COALESCE(SUM(CASE WHEN r.email_status = 'Sent' THEN 1 ELSE 0 END), 0) AS sent_count,
    COALESCE(SUM(CASE WHEN r.email_status = 'Failed' THEN 1 ELSE 0 END), 0) AS failed_count
    FROM receipts r
    INNER JOIN payments p ON r.payment_id = p.payment_id";

$summaryResult = $conn->query($summarySql);

$summary = $summaryResult
    ? $summaryResult->fetch_assoc()
    : [
        "total_receipts" => 0,
        "total_amount" => 0,
        "sent_count" => 0,
        "failed_count" => 0
    ];

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Receipt Management</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 28px;
    font-family: Arial, sans-serif;
    background: #f5f1e8;
    color: #493b2f;
}

.container {
    max-width: 1500px;
    margin: auto;
}

.page-header {
    margin-bottom: 25px;
}

.page-header h1 {
    margin: 0 0 8px;
    font-size: 27px;
}

.page-header p {
    color: #8b8175;
    font-size: 14px;
    margin: 0;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 22px;
}

.summary-card, .card {
    background: #fff;
    border: 1px solid #e8e0d3;
    border-radius: 13px;
    box-shadow: 0 3px 10px rgba(73,59,47,.04);
}

.summary-card {
    padding: 20px;
}

.summary-label {
    color: #8b8175;
    font-size: 13px;
    margin-bottom: 10px;
}

.summary-value {
    color: #626d49;
    font-size: 24px;
    font-weight: bold;
}

.card {
    padding: 23px;
    margin-bottom: 22px;
}

.card h3 {
    margin: 0 0 8px;
    font-size: 18px;
}

.description {
    color: #8b8175;
    font-size: 13px;
    margin: 0 0 18px;
}

.filter-form {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr auto auto;
    gap: 10px;
    align-items: center;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #ded6c9;
    border-radius: 8px;
    font-size: 13px;
    background: #fffefa;
    color: #493b2f;
}

.btn {
    display: inline-block;
    border: none;
    padding: 11px 15px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
    text-align: center;
    white-space: nowrap;
}

.search-btn {
    background: #77815a;
    color: white;
}

.reset-btn {
    background: #8b8175;
    color: white;
}

.view-btn {
    background: #edf0e6;
    color: #626d49;
}

.view-btn:hover {
    background: #dce2d1;
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.record-count {
    background: #edf0e6;
    color: #626d49;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

th {
    background: #edf0e6;
    color: #626d49;
    text-align: left;
    padding: 14px;
    font-size: 12px;
    white-space: nowrap;
}

td {
    padding: 14px;
    border-bottom: 1px solid #eee9e0;
    font-size: 13px;
    color: #665748;
}

tbody tr:hover {
    background: #faf9f5;
}

.receipt-number {
    font-weight: bold;
    color: #626d49;
    white-space: nowrap;
}

.amount {
    font-weight: bold;
    white-space: nowrap;
    color: #626d49;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.status-sent {
    background: #e5f3e7;
    color: #28733a;
}

.status-failed {
    background: #fbe8e5;
    color: #ad4237;
}

.status-pending {
    background: #fff2d9;
    color: #987020;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #9a9084;
}

.footer {
    text-align: center;
    margin-top: 25px;
    color: #a39a8f;
    font-size: 12px;
}

@media(max-width: 950px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .filter-form {
        grid-template-columns: 1fr 1fr;
    }

    .filter-form input:first-child {
        grid-column: 1 / -1;
    }
}

@media(max-width: 600px) {
    body {
        padding: 15px;
    }

    .summary-grid {
        grid-template-columns: 1fr;
    }

    .filter-form {
        grid-template-columns: 1fr;
    }

    .filter-form input:first-child {
        grid-column: auto;
    }

    .filter-form .btn {
        width: 100%;
    }

    .card {
        padding: 17px;
    }
}
</style>
</head>

<body>
<div class="container">

    <div class="page-header">
        <h1>Receipt Management</h1>
        <p>Monitor generated payment receipts and email delivery records.</p>
    </div>

    <div class="summary-grid">
        <div class="summary-card">
            <div class="summary-label">Total Receipts</div>
            <div class="summary-value">
                <?= number_format((int)$summary["total_receipts"]) ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Total Recorded Amount</div>
            <div class="summary-value">
                <?= peso($summary["total_amount"]) ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Emails Sent</div>
            <div class="summary-value">
                <?= number_format((int)$summary["sent_count"]) ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Email Failed</div>
            <div class="summary-value">
                <?= number_format((int)$summary["failed_count"]) ?>
            </div>
        </div>
    </div>

    <div class="card">
        <h3>Search and Filter Receipts</h3>
        <p class="description">
            Search by receipt number, tenant name, or room number.
        </p>

        <form method="GET" class="filter-form">
            <input
                type="text"
                name="search"
                placeholder="Search receipt, tenant, or room..."
                value="<?= e($search) ?>"
            >

            <input
                type="date"
                name="start_date"
                value="<?= e($start_date) ?>"
                title="Start date"
            >

            <input
                type="date"
                name="end_date"
                value="<?= e($end_date) ?>"
                title="End date"
            >

            <button type="submit" class="btn search-btn">Search</button>
            <a href="receipts.php" class="btn reset-btn">Reset</a>
        </form>
    </div>

    <div class="card">
        <div class="table-header">
            <div>
                <h3>Receipt Records</h3>
                <p class="description" style="margin:7px 0 0;">
                    View receipt details and monitor email delivery.
                </p>
            </div>

            <span class="record-count">
                <?= $result->num_rows ?> Record(s)
            </span>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Receipt Number</th>
                        <th>Tenant Name</th>
                        <th>Room</th>
                        <th>Payment For</th>
                        <th>Amount</th>
                        <th>Issued Date</th>
                        <th>Email Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <?php
                            $status = $row["email_status"] ?? "Pending";
                            $statusClass = "status-pending";

                            if ($status === "Sent") {
                                $statusClass = "status-sent";
                            } elseif ($status === "Failed") {
                                $statusClass = "status-failed";
                            }

                            $issuedTimestamp = strtotime($row["issued_at"]);
                        ?>

                        <tr>
                            <td class="receipt-number">
                                <?= e($row["receipt_number"]) ?>
                            </td>

                            <td>
                                <?= e($row["first_name"] . " " . $row["last_name"]) ?>
                            </td>

                            <td>Room <?= e($row["room_number"]) ?></td>

                            <td><?= e($row["payment_for"]) ?></td>

                            <td class="amount"><?= peso($row["amount"]) ?></td>

                            <td>
                                <?= $issuedTimestamp ? date("M d, Y", $issuedTimestamp) : "N/A" ?>
                            </td>

                            <td>
                                <span class="status <?= $statusClass ?>">
                                    <?= e($status) ?>
                                </span>

                                <?php if ($status === "Sent" && !empty($row["emailed_at"])): ?>
                                    <br>
                                    <small style="color:#8b8175;">
                                        <?= e(date("M d, Y h:i A", strtotime($row["emailed_at"]))) ?>
                                    </small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <a
                                    href="view_receipt.php?id=<?= (int)$row["receipt_id"] ?>"
                                    class="btn view-btn"
                                >
                                    View Receipt
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty">No receipts found.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="footer">
        Boarding House Room and Tenant Management System
    </div>

</div>
</body>
</html>

<?php
$stmt->close();
?>
