
<?php
session_start();
require_once "config.php";

if (
    !isset($_SESSION["tenant_id"]) ||
    !isset($_SESSION["tenant_account_id"])
) {
    header("Location: tenant_login.php");
    exit;
}

$tenant_id = (int)$_SESSION["tenant_id"];
$tenant_name = $_SESSION["tenant_name"] ?? "Tenant";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}

function prepareQuery($conn, $sql, $description) {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        error_log($description . ": " . $conn->error);
        die(
            "<div style='font-family:Arial;padding:25px;color:#8b3028;'>" .
            "<h2>Database Query Error</h2>" .
            "<p>Problem: " . e($description) . "</p>" .
            "<p>" . e($conn->error) . "</p></div>"
        );
    }

    return $stmt;
}

// ==========================================
// PAYMENT HISTORY
// ==========================================

$sql = "
    SELECT
        p.payment_id,
        p.payment_date,
        p.rent_amount,
        p.payment_method,
        p.payment_for,
        rec.receipt_number,
        rc.contract_id,
        r.room_number
    FROM payments p
    INNER JOIN rental_contracts rc
        ON p.contract_id = rc.contract_id
    LEFT JOIN rooms r
        ON rc.room_id = r.room_id
    LEFT JOIN receipts rec
        ON p.payment_id = rec.payment_id
    WHERE rc.tenant_id = ?
    ORDER BY p.payment_date DESC, p.payment_id DESC
";

$stmt = prepareQuery(
    $conn,
    $sql,
    "Tenant Payment History"
);

$stmt->bind_param("i", $tenant_id);
$stmt->execute();

$result = $stmt->get_result();

$payments = [];
$totalPaid = 0;

while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
    $totalPaid += (float)$row["rent_amount"];
}

$stmt->close();

$totalPayments = count($payments);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Payments | Tenant Portal</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>

:root {
    --cream: #f5f1e8;
    --brown: #493b2f;
    --brown-light: #766352;
    --olive: #77815a;
    --olive-dark: #626d49;
    --white: #ffffff;
    --border: #e9e2d7;
    --muted: #93897d;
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

/* SIDEBAR */

.sidebar {
    width: 250px;
    background: var(--brown);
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

/* SUMMARY */

.stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 23px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 23px;
}

.stat-icon {
    width: 40px;
    height: 40px;
    background: #edf0e6;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
    margin-bottom: 15px;
}

.stat-label {
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.stat-value {
    font-size: 25px;
    font-weight: 800;
}

/* TABLE */

.panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 24px;
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.panel h3 {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
}

.search-box {
    width: 230px;
    max-width: 100%;
    height: 40px;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 0 12px;
    font-family: inherit;
    outline: none;
    background: #fcfbf8;
}

.search-box:focus {
    border-color: var(--olive);
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
}

th, td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
}

th {
    background: #fcfbf8;
    color: var(--muted);
    text-transform: uppercase;
    font-size: 9px;
    letter-spacing: 1px;
}

.amount {
    font-weight: 800;
    color: var(--olive-dark);
}

.receipt {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 6px;
    background: #edf0e6;
    color: var(--olive-dark);
    font-size: 10px;
    font-weight: 700;
}

.empty {
    text-align: center;
    padding: 35px;
    color: var(--muted);
    font-size: 12px;
}

.footer-note {
    color: var(--muted);
    font-size: 11px;
    margin-top: 17px;
    line-height: 1.7;
}

@media(max-width: 1000px) {
    .sidebar {
        width: 215px;
    }

    .main {
        padding: 25px;
    }
}

@media(max-width: 700px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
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

    .panel-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .search-box {
        width: 100%;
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

            <a href="tenant_dashboard.php" class="nav-link">
                <span class="nav-icon">⌂</span>
                My Dashboard
            </a>

            <a href="tenant_room.php" class="nav-link">
                <span class="nav-icon">▦</span>
                My Room
            </a>

            <a href="tenant_payments.php" class="nav-link active">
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
                <small>PAYMENT RECORDS</small>
                <h1>My Payments</h1>

                <p>
                    View your payment history and electronic receipt references.
                </p>
            </div>

            <div class="date-label">
                <?= date("F d, Y") ?>
            </div>

        </header>

        <section class="stats">

            <div class="stat-card">

                <div class="stat-icon">₱</div>

                <div class="stat-label">
                    Total Recorded Payments
                </div>

                <div class="stat-value">
                    <?= peso($totalPaid) ?>
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">▤</div>

                <div class="stat-label">
                    Number of Payments
                </div>

                <div class="stat-value">
                    <?= $totalPayments ?>
                </div>

            </div>

        </section>

        <section class="panel">

            <div class="panel-header">

                <h3>Payment History</h3>

                <input
                    type="text"
                    id="searchPayment"
                    class="search-box"
                    placeholder="Search payment records..."
                >

            </div>

            <div class="table-wrap">

                <table id="paymentTable">

                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Date</th>
                            <th>Room</th>
                            <th>Purpose</th>
                            <th>Method</th>
                            <th>Amount</th>
                            <th>Receipt Number</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($payments) > 0): ?>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td>
                                    #<?= (int)$payment["payment_id"] ?>
                                </td>

                                <td>
                                    <?= !empty($payment["payment_date"])
                                        ? date(
                                            "M d, Y",
                                            strtotime($payment["payment_date"])
                                        )
                                        : "—" ?>
                                </td>

                                <td>
                                    <?= e($payment["room_number"] ?: "—") ?>
                                </td>

                                <td>
                                    <?= e($payment["payment_for"] ?: "Rent") ?>
                                </td>

                                <td>
                                    <?= e($payment["payment_method"] ?: "—") ?>
                                </td>

                                <td class="amount">
                                    <?= peso($payment["rent_amount"]) ?>
                                </td>

                                <td>

                                    <?php if (!empty($payment["receipt_number"])): ?>

                                        <span class="receipt">
                                            <?= e($payment["receipt_number"]) ?>
                                        </span>

                                    <?php else: ?>

                                        —

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty">
                                No payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="footer-note">
                Your payment records are private and can only be viewed
                through your own tenant account. For payment concerns,
                please contact the administrator.
            </p>

        </section>

    </main>

</div>

<script>
document.getElementById("searchPayment").addEventListener("input", function() {

    const search = this.value.toLowerCase();
    const rows = document.querySelectorAll("#paymentTable tbody tr");

    rows.forEach(function(row) {

        const text = row.textContent.toLowerCase();

        row.style.display = text.includes(search) ? "" : "none";

    });

});
</script>

</body>
</html>
