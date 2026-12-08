
<?php
session_start();
require_once "config.php";

// ==========================================
// TENANT AUTHENTICATION
// ==========================================

if (
    !isset($_SESSION["tenant_id"]) ||
    !isset($_SESSION["tenant_account_id"])
) {
    header("Location: tenant_login.php");
    exit;
}

$tenant_id = (int) $_SESSION["tenant_id"];
$tenant_name = $_SESSION["tenant_name"] ?? "Tenant";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}

// ==========================================
// GET TENANT ROOM DETAILS
// ==========================================

$sql = "
    SELECT
        rc.contract_id,
        rc.start_date,
        rc.end_date,
        rc.monthly_rent,
        rc.status AS contract_status,
        r.room_id,
        r.room_number,
        r.monthly_rate,
        r.capacity,
        r.status AS room_status,
        rt.type_name
    FROM rental_contracts rc
    INNER JOIN rooms r
        ON rc.room_id = r.room_id
    LEFT JOIN room_types rt
        ON r.room_type_id = rt.room_type_id
    WHERE rc.tenant_id = ?
    ORDER BY
        CASE WHEN rc.status = 'Active' THEN 0 ELSE 1 END,
        rc.start_date DESC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database query error: " . e($conn->error));
}

$stmt->bind_param("i", $tenant_id);
$stmt->execute();

$result = $stmt->get_result();
$contracts = [];

while ($row = $result->fetch_assoc()) {
    $contracts[] = $row;
}

$stmt->close();

$activeRoom = null;

foreach ($contracts as $contract) {
    if ($contract["contract_status"] === "Active") {
        $activeRoom = $contract;
        break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Room | Tenant Portal</title>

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
    --white: #fff;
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

/* MAIN CONTENT */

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

/* ROOM HERO */

.room-hero {
    background: linear-gradient(120deg, #77815a, #626d49);
    color: white;
    border-radius: 16px;
    padding: 30px;
    margin-bottom: 22px;
}

.room-hero small {
    color: #e1e7d5;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 800;
}

.room-hero h2 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    margin: 12px 0 8px;
}

.room-hero p {
    color: #edf0e6;
    font-size: 13px;
}

.room-status {
    display: inline-block;
    margin-top: 20px;
    padding: 7px 13px;
    border-radius: 20px;
    background: rgba(255,255,255,.18);
    color: white;
    font-size: 10px;
    font-weight: 800;
}

/* CARDS */

.grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.info-card,
.panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 23px;
}

.info-label {
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 10px;
}

.info-value {
    color: var(--brown);
    font-size: 22px;
    font-weight: 800;
}

.panel {
    margin-bottom: 22px;
}

.panel h3 {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
    margin-bottom: 18px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-row span {
    color: var(--muted);
}

.detail-row strong {
    text-align: right;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #edf4e8;
    color: var(--olive-dark);
    font-size: 10px;
    font-weight: 800;
}

.empty-state {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 55px 25px;
    text-align: center;
}

.empty-icon {
    font-size: 38px;
    margin-bottom: 15px;
}

.empty-state h2 {
    font-family: 'Playfair Display', serif;
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
}

.contract-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

.contract-table th,
.contract-table td {
    padding: 14px 12px;
    border-bottom: 1px solid var(--border);
    text-align: left;
    font-size: 11px;
}

.contract-table th {
    background: #fcfbf8;
    color: var(--muted);
    text-transform: uppercase;
    font-size: 9px;
    letter-spacing: 1px;
}

.table-wrap {
    overflow-x: auto;
}

@media(max-width: 1000px) {
    .sidebar {
        width: 215px;
    }

    .main {
        padding: 25px;
    }

    .grid {
        grid-template-columns: repeat(2, 1fr);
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

    .grid {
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

            <a href="tenant_dashboard.php" class="nav-link">
                <span class="nav-icon">⌂</span>
                My Dashboard
            </a>

            <a href="tenant_room.php" class="nav-link active">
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
                <small>ROOM INFORMATION</small>
                <h1>My Room</h1>
                <p>View your assigned room and rental contract details.</p>
            </div>

            <div class="date-label">
                <?= date("F d, Y") ?>
            </div>
        </header>

        <?php if ($activeRoom): ?>

            <section class="room-hero">
                <small>YOUR CURRENT ROOM</small>

                <h2>
                    Room <?= e($activeRoom["room_number"]) ?>
                </h2>

                <p>
                    <?= e($activeRoom["type_name"] ?: "Boarding Room") ?>
                </p>

                <span class="room-status">
                    <?= e($activeRoom["contract_status"]) ?> CONTRACT
                </span>
            </section>

            <section class="grid">

                <div class="info-card">
                    <div class="info-label">Monthly Rent</div>
                    <div class="info-value">
                        <?= peso($activeRoom["monthly_rent"]) ?>
                    </div>
                </div>

                <div class="info-card">
                    <div class="info-label">Room Capacity</div>
                    <div class="info-value">
                        <?= (int)$activeRoom["capacity"] ?> Person(s)
                    </div>
                </div>

                <div class="info-card">
                    <div class="info-label">Room Status</div>
                    <div class="info-value" style="font-size:17px;">
                        <?= e($activeRoom["room_status"]) ?>
                    </div>
                </div>

            </section>

            <section class="panel">

                <h3>Rental Contract Details</h3>

                <div class="detail-row">
                    <span>Contract ID</span>
                    <strong>
                        #<?= (int)$activeRoom["contract_id"] ?>
                    </strong>
                </div>

                <div class="detail-row">
                    <span>Contract Start Date</span>
                    <strong>
                        <?= date(
                            "F d, Y",
                            strtotime($activeRoom["start_date"])
                        ) ?>
                    </strong>
                </div>

                <div class="detail-row">
                    <span>Contract End Date</span>
                    <strong>
                        <?php if ($activeRoom["end_date"]): ?>
                            <?= date(
                                "F d, Y",
                                strtotime($activeRoom["end_date"])
                            ) ?>
                        <?php else: ?>
                            Not specified
                        <?php endif; ?>
                    </strong>
                </div>

                <div class="detail-row">
                    <span>Monthly Contract Rent</span>
                    <strong>
                        <?= peso($activeRoom["monthly_rent"]) ?>
                    </strong>
                </div>

                <div class="detail-row">
                    <span>Contract Status</span>
                    <strong>
                        <span class="badge">
                            <?= e($activeRoom["contract_status"]) ?>
                        </span>
                    </strong>
                </div>

            </section>

        <?php else: ?>

            <section class="empty-state">

                <div class="empty-icon">🏠</div>

                <h2>No Active Room</h2>

                <p>
                    You currently do not have an active rental contract.
                    Please contact the boarding house administrator
                    for assistance.
                </p>

            </section>

        <?php endif; ?>

        <section class="panel">

            <h3>My Rental History</h3>

            <?php if (count($contracts) > 0): ?>

                <div class="table-wrap">

                    <table class="contract-table">

                        <thead>
                            <tr>
                                <th>Room</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Monthly Rent</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($contracts as $contract): ?>

                            <tr>

                                <td>
                                    Room <?= e($contract["room_number"]) ?>
                                </td>

                                <td>
                                    <?= date(
                                        "M d, Y",
                                        strtotime($contract["start_date"])
                                    ) ?>
                                </td>

                                <td>
                                    <?= $contract["end_date"]
                                        ? date(
                                            "M d, Y",
                                            strtotime($contract["end_date"])
                                        )
                                        : "—" ?>
                                </td>

                                <td>
                                    <?= peso($contract["monthly_rent"]) ?>
                                </td>

                                <td>
                                    <span class="badge">
                                        <?= e($contract["contract_status"]) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <p style="color:#93897d;font-size:12px;">
                    No rental history available.
                </p>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>
