
<?php
session_start();
require_once "config.php";

// TENANT AUTHENTICATION
if (!isset($_SESSION["tenant_id"]) || !isset($_SESSION["tenant_account_id"])) {
    header("Location: tenant_login.php");
    exit;
}

$tenant_id = (int) $_SESSION["tenant_id"];

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}

function prepareQuery($conn, $sql, $description) {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        error_log("Tenant Dashboard - " . $description . ": " . $conn->error);
        die(
            "<div style='font-family:Arial;padding:25px;color:#8b3028;'>" .
            "<h2>Database Query Error</h2>" .
            "<p>" . e($description) . "</p>" .
            "<p>" . e($conn->error) . "</p></div>"
        );
    }

    return $stmt;
}

// TENANT INFORMATION
$sql = "
    SELECT tenant_id, first_name, last_name, email, contact_number, address
    FROM tenants
    WHERE tenant_id = ?
    LIMIT 1
";

$stmt = prepareQuery($conn, $sql, "Tenant Information");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$tenant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$tenant) {
    session_unset();
    session_destroy();
    header("Location: tenant_login.php");
    exit;
}

$tenant_name = trim($tenant["first_name"] . " " . $tenant["last_name"]);

// ACTIVE ROOM AND CONTRACT
$sql = "
    SELECT
        rc.contract_id,
        rc.start_date,
        rc.end_date,
        rc.monthly_rent,
        rc.status AS contract_status,
        r.room_number,
        r.monthly_rate,
        r.capacity,
        r.status AS room_status,
        rt.type_name
    FROM rental_contracts rc
    INNER JOIN rooms r ON rc.room_id = r.room_id
    LEFT JOIN room_types rt ON r.room_type_id = rt.room_type_id
    WHERE rc.tenant_id = ?
      AND rc.status = 'Active'
    ORDER BY rc.start_date DESC
    LIMIT 1
";

$stmt = prepareQuery($conn, $sql, "Active Room and Contract");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

// PAYMENT SUMMARY
$sql = "
    SELECT
        COUNT(p.payment_id) AS total_payments,
        COALESCE(SUM(p.rent_amount), 0) AS total_rent_paid
    FROM payments p
    INNER JOIN rental_contracts rc ON p.contract_id = rc.contract_id
    WHERE rc.tenant_id = ?
";

$stmt = prepareQuery($conn, $sql, "Payment Summary");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$paymentSummary = $stmt->get_result()->fetch_assoc();
$stmt->close();

// RECENT PAYMENTS
$sql = "
    SELECT
        p.payment_id,
        p.payment_date,
        p.rent_amount,
        p.payment_method,
        p.payment_for,
        rec.receipt_number
    FROM payments p
    INNER JOIN rental_contracts rc ON p.contract_id = rc.contract_id
    LEFT JOIN receipts rec ON p.payment_id = rec.payment_id
    WHERE rc.tenant_id = ?
    ORDER BY p.payment_date DESC
    LIMIT 5
";

$stmt = prepareQuery($conn, $sql, "Recent Payments");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();

$result = $stmt->get_result();
$paymentRows = [];

while ($row = $result->fetch_assoc()) {
    $paymentRows[] = $row;
}
$stmt->close();

// UTILITY BILL SUMMARY
$sql = "
    SELECT
        COUNT(ub.bill_id) AS total_bills,
        COALESCE(
            SUM(
                CASE
                    WHEN ub.status IN ('Unpaid', 'Overdue')
                    THEN ub.amount
                    ELSE 0
                END
            ), 0
        ) AS unpaid_amount,
        COALESCE(
            SUM(
                CASE
                    WHEN ub.status IN ('Unpaid', 'Overdue')
                    THEN 1
                    ELSE 0
                END
            ), 0
        ) AS unpaid_count
    FROM utility_bills ub
    INNER JOIN rental_contracts rc ON ub.contract_id = rc.contract_id
    WHERE rc.tenant_id = ?
      AND rc.status = 'Active'
";

$stmt = prepareQuery($conn, $sql, "Utility Bill Summary");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$billSummary = $stmt->get_result()->fetch_assoc();
$stmt->close();

$paymentSummary = $paymentSummary ?: [
    "total_payments" => 0,
    "total_rent_paid" => 0
];

$billSummary = $billSummary ?: [
    "total_bills" => 0,
    "unpaid_amount" => 0,
    "unpaid_count" => 0
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Dashboard | Tenant Portal</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>
:root {
    --cream: #f5f1e8;
    --brown: #493b2f;
    --brown-light: #766352;
    --brown-muted: #c8bdad;
    --olive: #77815a;
    --olive-dark: #626d49;
    --white: #ffffff;
    --border: #e9e2d7;
    --muted: #93897d;
    --green-bg: #edf4e8;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--cream);
    color: var(--brown);
    font-family: 'DM Sans', sans-serif;
}

.layout {
    min-height: 100vh;
    display: flex;
}

/* SIDEBAR - SAME ADMIN BROWN */

.sidebar {
    width: 250px;
    min-height: 100vh;
    background: #493b2f;
    color: white;
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
}

.brand {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 8px;
}

.brand-subtitle {
    color: #c8bdad;
    font-size: 10px;
    letter-spacing: 2px;
    margin-bottom: 38px;
}

.nav-label {
    color: #b9ad9e;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    margin: 0 0 13px 10px;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    color: #e9e2d7;
    text-decoration: none;
    font-size: 13px;
    border-radius: 9px;
    margin-bottom: 6px;
    transition: .2s;
}

.nav-link:hover,
.nav-link.active {
    background: var(--olive);
    color: white;
}

.nav-icon {
    width: 21px;
    text-align: center;
    font-size: 16px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid rgba(255,255,255,.15);
    padding-top: 20px;
}

.profile-name {
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 4px;
}

.profile-role {
    font-size: 11px;
    color: #c8bdad;
    margin-bottom: 17px;
}

.logout-link {
    display: block;
    text-decoration: none;
    color: #f1d5c9;
    font-size: 12px;
    padding: 11px;
    border-radius: 8px;
    background: rgba(255,255,255,.08);
}

.logout-link:hover {
    background: rgba(255,255,255,.15);
}

/* MAIN */

.main {
    flex: 1;
    min-width: 0;
    padding: 35px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 30px;
}

.topbar small {
    color: var(--olive);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 32px;
    margin-top: 7px;
}

.topbar p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 7px;
}

.date-label {
    padding: 11px 15px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 9px;
    color: var(--brown-light);
    font-size: 12px;
}

/* WELCOME */

.welcome-card {
    padding: 28px;
    border-radius: 16px;
    color: white;
    background: linear-gradient(120deg, #77815a, #626d49);
    margin-bottom: 25px;
}

.welcome-card small {
    color: #e1e7d5;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 800;
}

.welcome-card h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    margin: 10px 0;
}

.welcome-card p {
    color: #edf0e6;
    font-size: 13px;
    line-height: 1.7;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 22px;
}

.stat-icon {
    width: 39px;
    height: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #edf0e6;
    border-radius: 10px;
    font-size: 18px;
    margin-bottom: 16px;
}

.stat-label {
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.stat-value {
    font-size: 23px;
    font-weight: 800;
    color: var(--brown);
}

/* CONTENT */

.content-grid {
    display: grid;
    grid-template-columns: 1fr 1.25fr;
    gap: 20px;
    align-items: start;
}

.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 23px;
    margin-bottom: 20px;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
}

.card h3 {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
}

.room-number {
    font-size: 35px;
    font-weight: 800;
    color: var(--olive-dark);
    margin: 12px 0 5px;
}

.room-type {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 20px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 0;
    border-top: 1px solid var(--border);
    font-size: 12px;
}

.detail-row span:first-child {
    color: var(--muted);
}

.detail-row strong {
    text-align: right;
}

.badge {
    display: inline-block;
    background: var(--green-bg);
    color: var(--olive-dark);
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 500px;
}

th, td {
    text-align: left;
    padding: 13px 10px;
    border-bottom: 1px solid var(--border);
    font-size: 11px;
}

th {
    background: #fcfbf8;
    color: var(--muted);
    text-transform: uppercase;
    font-size: 9px;
    letter-spacing: 1px;
}

.empty {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 12px;
}

.view-link {
    color: var(--olive-dark);
    text-decoration: none;
    font-size: 11px;
    font-weight: 800;
}

.view-link:hover {
    text-decoration: underline;
}

/* RESPONSIVE */

@media(max-width: 1000px) {
    .sidebar {
        width: 215px;
    }

    .main {
        padding: 25px;
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        min-height: auto;
        padding: 20px;
    }

    .brand-subtitle {
        margin-bottom: 20px;
    }

    .sidebar nav {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 5px;
    }

    .nav-label {
        grid-column: 1 / -1;
    }

    .sidebar-bottom {
        margin-top: 18px;
    }

    .main {
        padding: 20px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <div class="brand">Boarding House</div>
        <div class="brand-subtitle">TENANT PORTAL</div>

        <nav>
            <div class="nav-label">MY ACCOUNT</div>

            <a href="tenant_dashboard.php" class="nav-link active">
                <span class="nav-icon">⌂</span>
                My Dashboard
            </a>

            <a href="tenant_room.php" class="nav-link">
                <span class="nav-icon">▦</span>
                My Room
            </a>

            <a href="tenant_payments.php" class="nav-link">
                <span class="nav-icon">₱</span>
                My Payments
            </a>

            <a href="tenant_bills.php" class="nav-link">
                <span class="nav-icon">▤</span>
                Utility Bills
            </a>

            <a href="tenant_maintenance.php" class="nav-link">
                <span class="nav-icon">🔧</span>
                Maintenance
            </a>

            <a href="tenant_profile.php" class="nav-link">
                <span class="nav-icon">♙</span>
                My Profile
            </a>
        </nav>

        <div class="sidebar-bottom">
            <div class="profile-name"><?= e($tenant_name) ?></div>
            <div class="profile-role">Tenant Account</div>

            <a href="tenant_logout.php" class="logout-link">
                ↪ Sign Out
            </a>
        </div>

    </aside>

    <main class="main">

        <header class="topbar">
            <div>
                <small>TENANT OVERVIEW</small>
                <h1>My Dashboard</h1>
                <p>
                    Welcome back, <?= e($tenant["first_name"]) ?>.
                    Here's your boarding house overview.
                </p>
            </div>

            <div class="date-label">
                <?= date("F d, Y") ?>
            </div>
        </header>

        <section class="welcome-card">
            <small>YOUR PERSONAL SPACE</small>
            <h2>Welcome home, <?= e($tenant["first_name"]) ?>!</h2>
            <p>
                Manage your room information, monitor your payments,
                and stay updated with your utility bills.
            </p>
        </section>

        <section class="stats">

            <div class="stat-card">
                <div class="stat-icon">₱</div>
                <div class="stat-label">Total Rent Payments</div>
                <div class="stat-value">
                    <?= peso($paymentSummary["total_rent_paid"]) ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div class="stat-label">Total Payments Made</div>
                <div class="stat-value">
                    <?= (int)$paymentSummary["total_payments"] ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">!</div>
                <div class="stat-label">Unpaid Utility Bills</div>
                <div class="stat-value">
                    <?= peso($billSummary["unpaid_amount"]) ?>
                </div>
            </div>

        </section>

        <section class="content-grid">

            <div class="card">

                <div class="card-header">
                    <h3>My Room</h3>

                    <?php if ($room): ?>
                        <span class="badge">ACTIVE</span>
                    <?php endif; ?>
                </div>

                <?php if ($room): ?>

                    <div class="room-number">
                        <?= e($room["room_number"]) ?>
                    </div>

                    <div class="room-type">
                        <?= e($room["type_name"] ?: "Boarding Room") ?>
                    </div>

                    <div class="detail-row">
                        <span>Monthly Rent</span>
                        <strong><?= peso($room["monthly_rent"]) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span>Room Capacity</span>
                        <strong><?= (int)$room["capacity"] ?> Person(s)</strong>
                    </div>

                    <div class="detail-row">
                        <span>Contract Start</span>
                        <strong>
                            <?= !empty($room["start_date"])
                                ? date("M d, Y", strtotime($room["start_date"]))
                                : "—" ?>
                        </strong>
                    </div>

                    <div class="detail-row">
                        <span>Contract Status</span>
                        <strong><?= e($room["contract_status"]) ?></strong>
                    </div>

                <?php else: ?>

                    <div class="empty">
                        You currently have no active rental contract.
                    </div>

                <?php endif; ?>

            </div>

            <div class="card">

                <div class="card-header">
                    <h3>Recent Payments</h3>

                    <a href="tenant_payments.php" class="view-link">
                        VIEW ALL →
                    </a>
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Purpose</th>
                                <th>Amount</th>
                                <th>Receipt</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (count($paymentRows) > 0): ?>

                            <?php foreach ($paymentRows as $payment): ?>
                                <tr>
                                    <td>
                                        <?= !empty($payment["payment_date"])
                                            ? date("M d, Y", strtotime($payment["payment_date"]))
                                            : "—" ?>
                                    </td>

                                    <td><?= e($payment["payment_for"]) ?></td>

                                    <td>
                                        <strong><?= peso($payment["rent_amount"]) ?></strong>
                                    </td>

                                    <td>
                                        <?= e($payment["receipt_number"] ?: "—") ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="4" class="empty">
                                    No payment records yet.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>
                    </table>
                </div>

            </div>

        </section>

        <section class="card">

            <div class="card-header">
                <h3>Account Information</h3>
            </div>

            <div class="detail-row">
                <span>Full Name</span>
                <strong>
                    <?= e($tenant["first_name"] . " " . $tenant["last_name"]) ?>
                </strong>
            </div>

            <div class="detail-row">
                <span>Email Address</span>
                <strong><?= e($tenant["email"]) ?></strong>
            </div>

            <div class="detail-row">
                <span>Contact Number</span>
                <strong><?= e($tenant["contact_number"]) ?></strong>
            </div>

        </section>

    </main>

</div>

</body>
</html>
