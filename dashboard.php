
<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$adminName = $_SESSION["admin_name"] ?? "Administrator";

require_once "config.php";

$totalRooms = 0;
$occupiedRooms = 0;
$availableRooms = 0;
$maintenanceRooms = 0;
$totalTenants = 0;
$occupancyPercent = 0;
$monthIncome = 0;
$totalIncome = 0;
$pendingMaintenance = 0;
$completedMaintenance = 0;

$recentPayments = [];
$monthlyIncome = [];
$chartMonths = [];

for ($i = 5; $i >= 0; $i--) {
    $chartMonths[] = date("M", strtotime("-$i months"));
}

// TOTAL ROOMS
$res = $conn->query("SELECT COUNT(*) AS total FROM rooms");
if ($res) {
    $totalRooms = (int)$res->fetch_assoc()["total"];
}

// TOTAL TENANTS
$res = $conn->query("SELECT COUNT(*) AS total FROM tenants");
if ($res) {
    $totalTenants = (int)$res->fetch_assoc()["total"];
}

// ROOM STATUS
$res = $conn->query("
    SELECT status, COUNT(*) AS total
    FROM rooms
    GROUP BY status
");

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $status = strtolower(trim($row["status"]));
        $count = (int)$row["total"];

        if ($status === "occupied") {
            $occupiedRooms = $count;
        } elseif ($status === "available") {
            $availableRooms = $count;
        } elseif ($status === "maintenance") {
            $maintenanceRooms = $count;
        }
    }
}

$occupancyPercent = $totalRooms > 0
    ? round(($occupiedRooms / $totalRooms) * 100)
    : 0;

// TOTAL PAYMENT INCOME
$res = $conn->query("
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM payments
");

if ($res) {
    $totalIncome = (float)$res->fetch_assoc()["total"];
}

// THIS MONTH INCOME
$res = $conn->query("
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM payments
    WHERE MONTH(payment_date) = MONTH(CURRENT_DATE())
    AND YEAR(payment_date) = YEAR(CURRENT_DATE())
");

if ($res) {
    $monthIncome = (float)$res->fetch_assoc()["total"];
}

// RECENT PAYMENTS
$res = $conn->query("
    SELECT
        p.payment_date,
        p.amount,
        t.first_name,
        t.last_name,
        r.room_number
    FROM payments p
    JOIN rental_contracts rc
        ON p.contract_id = rc.contract_id
    JOIN tenants t
        ON rc.tenant_id = t.tenant_id
    JOIN rooms r
        ON rc.room_id = r.room_id
    ORDER BY p.payment_id DESC
    LIMIT 5
");

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recentPayments[] = $row;
    }
}

// MONTHLY INCOME
$incomeMap = [];

$res = $conn->query("
    SELECT
        YEAR(payment_date) AS yr,
        MONTH(payment_date) AS mo,
        SUM(amount) AS total
    FROM payments
    WHERE payment_date >= DATE_SUB(
        CURRENT_DATE(), INTERVAL 5 MONTH
    )
    GROUP BY YEAR(payment_date), MONTH(payment_date)
");

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $incomeMap[$row["yr"] . "-" . $row["mo"]] =
            (float)$row["total"];
    }
}

for ($i = 5; $i >= 0; $i--) {
    $monthlyIncome[] =
        $incomeMap[date("Y-n", strtotime("-$i months"))] ?? 0;
}

// PENDING MAINTENANCE
$res = $conn->query("
    SELECT COUNT(*) AS total
    FROM maintenance_requests
    WHERE status NOT IN ('Completed', 'Resolved')
");

if ($res) {
    $pendingMaintenance = (int)$res->fetch_assoc()["total"];
}

// COMPLETED MAINTENANCE
$res = $conn->query("
    SELECT COUNT(*) AS total
    FROM maintenance_requests
    WHERE status IN ('Completed', 'Resolved')
");

if ($res) {
    $completedMaintenance = (int)$res->fetch_assoc()["total"];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Boarding House Dashboard</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --cream: #f5f1e8;
    --sidebar: #493b2f;
    --brown: #493b2f;
    --brown-light: #766352;
    --olive: #77815a;
    --olive-dark: #626d49;
    --white: #ffffff;
    --border: #e9e2d7;
    --muted: #93897d;
    --soft-green: #edf0e6;
}

html,
body {
    width: 100%;
    height: 100%;
    margin: 0;
    overflow: hidden;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--brown);
}

.layout {
    width: 100%;
    height: 100vh;
    overflow: hidden;
}

/* SIDEBAR */

.sidebar {
    width: 265px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: var(--sidebar);
    color: white;
    padding: 25px 17px;
    display: flex;
    flex-direction: column;
    z-index: 20;
    overflow-y: auto;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 5px 9px 25px;
    border-bottom: 1px solid rgba(255,255,255,.13);
}

.brand-icon {
    width: 44px;
    height: 44px;
    background: rgba(255,255,255,.13);
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.brand h2 {
    font-size: 15px;
    font-weight: 800;
    margin-bottom: 5px;
}

.brand p {
    font-size: 10px;
    color: #d6cbbd;
}

.menu-label {
    font-size: 10px;
    color: #c6b8a6;
    font-weight: 800;
    letter-spacing: 2px;
    margin: 28px 11px 13px;
}

.nav-menu {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.nav-menu a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 12px;
    border-radius: 9px;
    color: #e8e0d6;
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
    transition: .25s;
}

.nav-menu a:hover {
    background: rgba(255,255,255,.10);
    color: white;
    transform: translateX(3px);
}

.nav-menu a.active {
    background: var(--olive);
    color: white;
    box-shadow: 0 5px 13px rgba(0,0,0,.12);
}

.nav-icon {
    width: 24px;
    text-align: center;
    font-size: 17px;
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 18px;
    border-top: 1px solid rgba(255,255,255,.13);
}

.sidebar-user {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 8px 17px;
}

.user-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--olive);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 13px;
}

.user-details strong {
    display: block;
    font-size: 12px;
    margin-bottom: 3px;
}

.user-details span {
    font-size: 10px;
    color: #d6cbbd;
}

.logout {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    text-decoration: none;
    background: rgba(255,255,255,.10);
    color: white;
    padding: 12px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 700;
    transition: .2s;
}

.logout:hover {
    background: #a34e43;
}

/* MAIN */

.main {
    margin-left: 265px;
    width: calc(100% - 265px);
    height: 100vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    min-width: 0;
}

.topbar {
    flex: 0 0 83px;
    min-height: 83px;
    background: rgba(255,255,255,.92);
    border-bottom: 1px solid var(--border);
    padding: 17px 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    color: var(--brown);
    margin-bottom: 4px;
}

.topbar p {
    font-size: 12px;
    color: var(--muted);
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 12px;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 9px;
    background: var(--cream);
    border: 1px solid var(--border);
    padding: 9px 14px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
}

.profile-icon {
    width: 27px;
    height: 27px;
    border-radius: 50%;
    background: var(--soft-green);
    display: flex;
    align-items: center;
    justify-content: center;
}

/* HOME CONTENT */

.content {
    flex: 1;
    min-height: 0;
    min-width: 0;
    padding: 28px;
    overflow-y: auto;
    overflow-x: hidden;
}

#welcomeContent {
    display: block;
}

/* MODULE MODE */

.main.module-mode .content {
    display: none;
}

#contentFrame {
    display: none;
    width: 100%;
    flex: 1;
    min-height: 0;
    height: auto;
    border: none;
    background: var(--cream);
}

.main.module-mode #contentFrame {
    display: block;
}

/* WELCOME BANNER */

.welcome {
    background: linear-gradient(120deg, #493b2f, #766352);
    color: white;
    padding: 32px;
    border-radius: 16px;
    margin-bottom: 28px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 25px rgba(73,59,47,.12);
}

.welcome::after {
    content: "🏠";
    position: absolute;
    right: 40px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 85px;
    opacity: .17;
}

.welcome-label {
    font-size: 10px;
    color: #d9d0c3;
    letter-spacing: 2px;
    font-weight: 800;
    margin-bottom: 11px;
}

.welcome h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    margin-bottom: 10px;
    position: relative;
    z-index: 1;
}

.welcome p {
    max-width: 650px;
    color: #eee5da;
    font-size: 13px;
    line-height: 1.8;
    position: relative;
    z-index: 1;
}

/* SECTION HEADINGS */

.section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 17px;
    color: var(--brown);
}

.section-heading p {
    font-size: 11px;
    color: var(--muted);
    margin-top: 5px;
}

/* SUMMARY CARDS */

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 32px;
}

.summary-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 21px;
    transition: .25s;
    box-shadow: 0 3px 12px rgba(73,59,47,.035);
}

.summary-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 9px 22px rgba(73,59,47,.08);
}

.summary-icon {
    width: 43px;
    height: 43px;
    background: var(--soft-green);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 16px;
}

.summary-card h3 {
    color: var(--muted);
    font-size: 12px;
    font-weight: 500;
    margin-bottom: 7px;
}

.summary-card p {
    color: var(--brown);
    font-size: 15px;
    font-weight: 800;
}

.metric-value {
    font-size: 28px !important;
    margin: 5px 0 8px;
}

.metric-note {
    color: var(--muted);
    font-size: 11px;
}

/* DASHBOARD PANELS */

.dashboard-grid {
    display: grid;
    grid-template-columns: 1fr 1.35fr;
    gap: 17px;
    margin-bottom: 22px;
}

.panel {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(73,59,47,.035);
    min-width: 0;
}

/* OCCUPANCY */

.occupancy-layout {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 30px;
    flex-wrap: wrap;
    padding: 12px 0;
}

.donut {
    width: 180px;
    height: 180px;
    border-radius: 50%;
    background: conic-gradient(
        var(--olive) var(--percent),
        #e8e4dc 0
    );
    display: grid;
    place-items: center;
}

.donut-center {
    width: 132px;
    height: 132px;
    border-radius: 50%;
    background: white;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
}

.donut-center strong {
    font-size: 30px;
}

.donut-center span {
    font-size: 11px;
    color: var(--muted);
}

.legend {
    min-width: 145px;
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.legend div {
    display: grid;
    grid-template-columns: 12px 1fr auto;
    gap: 9px;
    align-items: center;
    font-size: 12px;
}

.legend strong {
    font-size: 13px;
}

.legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.legend-dot.occupied {
    background: var(--olive);
}

.legend-dot.available {
    background: #e8e4dc;
}

.legend-dot.total {
    background: var(--brown-light);
}

/* INCOME */

.income-highlight {
    background: var(--soft-green);
    padding: 16px;
    border-radius: 12px;
    margin-bottom: 10px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.income-highlight span {
    font-size: 12px;
    color: var(--muted);
}

.income-highlight strong {
    font-size: 24px;
    color: var(--olive-dark);
}

.income-highlight.secondary {
    background: #f7f3ed;
}

.income-highlight.secondary strong {
    color: var(--brown);
    font-size: 19px;
}

/* CHART */

.chart-wrap {
    height: 150px;
    padding-top: 12px;
}

.bar-chart {
    height: 100%;
    display: flex;
    align-items: flex-end;
    gap: 12px;
    border-bottom: 1px solid var(--border);
}

.bar-column {
    flex: 1;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    align-items: center;
    gap: 5px;
}

.bar {
    width: min(32px, 80%);
    min-height: 4px;
    background: var(--olive);
    border-radius: 6px 6px 0 0;
}

.bar-label,
.bar-tooltip {
    font-size: 10px;
    color: var(--muted);
}

/* LOWER PANELS */

.lower-grid {
    grid-template-columns: 1.5fr 1fr;
}

.panel-link {
    text-decoration: none;
    color: var(--olive-dark);
    font-weight: 700;
    font-size: 11px;
    white-space: nowrap;
}

.table-wrap {
    overflow-x: auto;
}

.dashboard-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 420px;
}

.dashboard-table th,
.dashboard-table td {
    padding: 12px 8px;
    text-align: left;
    border-bottom: 1px solid #f0ece5;
    font-size: 11px;
}

.dashboard-table th {
    color: var(--muted);
    font-weight: 700;
}

.dashboard-table td {
    color: var(--brown);
}

.dashboard-table .amount {
    font-weight: 800;
    white-space: nowrap;
}

.empty-state {
    color: var(--muted);
    text-align: center;
    padding: 30px 10px;
    font-size: 12px;
}

/* MAINTENANCE */

.maintenance-stat {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 18px;
    border-radius: 12px;
    margin: 12px 0;
}

.pending-stat {
    background: #f7f3ed;
}

.completed-stat {
    background: var(--soft-green);
}

.stat-icon {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    background: #fff;
    border-radius: 12px;
    font-size: 20px;
}

.maintenance-stat div {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.maintenance-stat div span {
    font-size: 12px;
    color: var(--muted);
}

.maintenance-stat strong {
    font-size: 24px;
}

/* FOOTER */

.footer {
    text-align: center;
    padding: 22px;
    color: var(--muted);
    font-size: 11px;
}

/* MODULE TRANSITION */

#contentFrame.module-enter,
#welcomeContent.module-enter {
    animation: moduleFadeSlide .55s ease both;
}

@keyframes moduleFadeSlide {
    from {
        opacity: 0;
        transform: translateY(18px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* MOBILE */

.menu-toggle {
    display: none;
    border: none;
    background: var(--soft-green);
    color: var(--brown);
    width: 39px;
    height: 39px;
    border-radius: 9px;
    font-size: 19px;
    cursor: pointer;
}

/* ORIGINAL INTRO ANIMATION */

#dashboardIntro {
    position: fixed;
    inset: 0;
    z-index: 99999;
    background: var(--cream);
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    opacity: 1;
    visibility: visible;
    transition: opacity .7s ease, visibility .7s ease;
}

#dashboardIntro.intro-hide {
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
}

.intro-content {
    padding: 30px;
    animation: introAppear .8s ease both;
}

.intro-house {
    width: 105px;
    height: 105px;
    margin: 0 auto 28px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 49px;
    box-shadow: 0 18px 45px rgba(73,59,47,.13);
    animation: introFloat 2s ease-in-out infinite;
}

.intro-label {
    color: var(--olive);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 3px;
    margin-bottom: 13px;
}

.intro-content h1 {
    font-family: 'Playfair Display', serif;
    color: var(--brown);
    font-size: clamp(29px, 5vw, 42px);
    margin-bottom: 12px;
}

.intro-content p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
}

.intro-progress {
    width: 190px;
    height: 5px;
    background: var(--border);
    border-radius: 20px;
    overflow: hidden;
    margin: 30px auto 12px;
}

.intro-progress span {
    display: block;
    height: 100%;
    width: 0;
    background: var(--olive);
    border-radius: 20px;
    animation: introLoading 2.5s linear forwards;
}

.intro-loading-text {
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 1.5px;
}

@keyframes introAppear {
    from {
        opacity: 0;
        transform: translateY(25px) scale(.94);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes introFloat {
    0%, 100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-11px);
    }
}

@keyframes introLoading {
    from {
        width: 0;
    }

    to {
        width: 100%;
    }
}

/* RESPONSIVE */

@media(max-width: 1200px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .dashboard-grid,
    .lower-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 800px) {
    .sidebar {
        width: 245px;
        transform: translateX(-100%);
        transition: transform .3s ease;
    }

    .sidebar.open {
        transform: translateX(0);
    }

    .main {
        margin-left: 0;
        width: 100%;
    }

    .menu-toggle {
        display: block;
    }

    .topbar {
        padding: 15px 18px;
    }

    .topbar h1 {
        font-size: 19px;
    }

    .content {
        padding: 19px;
    }
}

@media(max-width: 550px) {
    .summary-grid {
        grid-template-columns: 1fr;
    }

    .welcome {
        padding: 25px 21px;
    }

    .welcome h2 {
        font-size: 22px;
    }

    .welcome::after {
        right: 15px;
        font-size: 55px;
    }

    .topbar {
        align-items: flex-start;
    }

    .admin-profile {
        font-size: 0;
        padding: 7px;
    }

    .profile-icon {
        font-size: 13px;
    }

    .section-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .panel {
        padding: 16px;
    }

    .donut {
        width: 150px;
        height: 150px;
    }

    .donut-center {
        width: 110px;
        height: 110px;
    }
}

@media(prefers-reduced-motion: reduce) {
    #dashboardIntro,
    #dashboardIntro *,
    #contentFrame.module-enter,
    #welcomeContent.module-enter {
        animation: none !important;
        transition: none !important;
    }
}

</style>
</head>

<body>

<!-- ORIGINAL DASHBOARD INTRO -->

<div id="dashboardIntro">

    <div class="intro-content">

        <div class="intro-house">🏠</div>

        <div class="intro-label">
            BOARDING HOUSE MANAGEMENT
        </div>

        <h1>Welcome Back!</h1>

        <p>
            Hello, <?php echo htmlspecialchars($adminName); ?>!<br>
            Welcome to your management dashboard.
        </p>

        <div class="intro-progress">
            <span></span>
        </div>

        <div class="intro-loading-text">
            PREPARING YOUR DASHBOARD...
        </div>

    </div>

</div>


<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar" id="sidebar">

        <div class="brand">

            <div class="brand-icon">🏠</div>

            <div>
                <h2>Boarding House</h2>
                <p>Room and Tenant Management</p>
            </div>

        </div>

        <div class="menu-label">MAIN MENU</div>

        <nav class="nav-menu">

            <a href="#" class="active" data-page="home">
                <span class="nav-icon">📊</span>
                Dashboard
            </a>

            <a href="rooms.php" data-page="rooms.php">
                <span class="nav-icon">🚪</span>
                Room Management
            </a>

            <a href="tenants.php" data-page="tenants.php">
                <span class="nav-icon">👥</span>
                Tenant Management
            </a>

            <!-- NEW: TENANT ACCOUNTS -->

            <a href="tenant_accounts.php" data-page="tenant_accounts.php">
                <span class="nav-icon">🔐</span>
                Tenant Accounts
            </a>

            <a href="contracts.php" data-page="contracts.php">
                <span class="nav-icon">📄</span>
                Rental Contracts
            </a>

            <a href="payments.php" data-page="payments.php">
                <span class="nav-icon">💳</span>
                Payment Tracking
            </a>

            <a href="receipts.php" data-page="receipts.php">
                <span class="nav-icon">🧾</span>
                Receipt Management
            </a>

            <a href="utility_bills.php" data-page="utility_bills.php">
                <span class="nav-icon">💡</span>
                Utility Bills
            </a>

            <a href="maintenance.php" data-page="maintenance.php">
                <span class="nav-icon">🔧</span>
                Maintenance Requests
            </a>

            <a href="reports.php" data-page="reports.php">
                <span class="nav-icon">📈</span>
                Reports
            </a>

        </nav>

        <div class="sidebar-bottom">

            <div class="sidebar-user">

                <div class="user-avatar">
                    <?php echo strtoupper(substr($adminName, 0, 1)); ?>
                </div>

                <div class="user-details">
                    <strong><?php echo htmlspecialchars($adminName); ?></strong>
                    <span>System Administrator</span>
                </div>

            </div>

            <a href="logout.php" class="logout">
                ↪ Logout
            </a>

        </div>

    </aside>


    <!-- MAIN AREA -->

    <main class="main" id="mainArea">

        <header class="topbar">

            <div style="display:flex; align-items:center; gap:13px;">

                <button class="menu-toggle" id="menuToggle">☰</button>

                <div>
                    <h1>Boarding House Management</h1>
                    <p>Manage your boarding house in one place.</p>
                </div>

            </div>

            <div class="topbar-right">

                <div class="admin-profile">
                    <span class="profile-icon">👤</span>
                    <?php echo htmlspecialchars($adminName); ?>
                </div>

            </div>

        </header>


        <!-- HOME DASHBOARD -->

        <div class="content" id="homeContent">

            <div id="welcomeContent">

                <section class="welcome">

                    <div class="welcome-label">
                        ADMINISTRATOR DASHBOARD
                    </div>

                    <h2>
                        Welcome back,
                        <?php echo htmlspecialchars($adminName); ?>! 👋
                    </h2>

                    <p>
                        Welcome to your Boarding House Room and Tenant Management System.
                        Manage your rooms, tenants, rental contracts, payments, receipts,
                        utility bills, and maintenance requests using the modules below.
                    </p>

                </section>


                <div class="section-heading">
                    <div>
                        <h2>Property Overview</h2>
                        <p>Current boarding house statistics.</p>
                    </div>
                </div>


                <div class="summary-grid">

                    <div class="summary-card">
                        <div class="summary-icon">🏠</div>
                        <h3>Total Rooms</h3>
                        <p class="metric-value"><?php echo $totalRooms; ?></p>
                        <span class="metric-note">Registered rooms</span>
                    </div>

                    <div class="summary-card">
                        <div class="summary-icon">🔑</div>
                        <h3>Occupied Rooms</h3>
                        <p class="metric-value"><?php echo $occupiedRooms; ?></p>
                        <span class="metric-note">Rooms with active contracts</span>
                    </div>

                    <div class="summary-card">
                        <div class="summary-icon">🚪</div>
                        <h3>Available Rooms</h3>
                        <p class="metric-value"><?php echo $availableRooms; ?></p>
                        <span class="metric-note">Rooms not currently occupied</span>
                    </div>

                    <div class="summary-card">
                        <div class="summary-icon">👥</div>
                        <h3>Total Tenants</h3>
                        <p class="metric-value"><?php echo $totalTenants; ?></p>
                        <span class="metric-note">Tenant records</span>
                    </div>

                </div>


                <div class="dashboard-grid">

                    <!-- OCCUPANCY -->

                    <section class="panel">

                        <div class="section-heading">
                            <div>
                                <h2>Room Occupancy</h2>
                                <p>Occupied rooms versus total rooms.</p>
                            </div>
                        </div>

                        <div class="occupancy-layout">

                            <div class="donut"
                                 style="--percent:<?php echo $occupancyPercent; ?>%">

                                <div class="donut-center">
                                    <strong><?php echo $occupancyPercent; ?>%</strong>
                                    <span>Occupied</span>
                                </div>

                            </div>

                            <div class="legend">

                                <div>
                                    <span class="legend-dot occupied"></span>
                                    <span>Occupied</span>
                                    <strong><?php echo $occupiedRooms; ?></strong>
                                </div>

                                <div>
                                    <span class="legend-dot available"></span>
                                    <span>Available</span>
                                    <strong><?php echo $availableRooms; ?></strong>
                                </div>

                                <div>
                                    <span class="legend-dot total"></span>
                                    <span>Total Rooms</span>
                                    <strong><?php echo $totalRooms; ?></strong>
                                </div>

                            </div>

                        </div>

                    </section>


                    <!-- INCOME -->

                    <section class="panel">

                        <div class="section-heading">
                            <div>
                                <h2>Income Summary</h2>
                                <p>Payment records overview.</p>
                            </div>
                        </div>

                        <div class="income-highlight">
                            <span>Income this month</span>
                            <strong>
                                ₱<?php echo number_format($monthIncome, 2); ?>
                            </strong>
                        </div>

                        <div class="income-highlight secondary">
                            <span>Total recorded payments</span>
                            <strong>
                                ₱<?php echo number_format($totalIncome, 2); ?>
                            </strong>
                        </div>

                        <div class="chart-wrap">

                            <div class="bar-chart">

                                <?php
                                $chartMax = max($monthlyIncome ?: [0]);

                                for ($i = 0; $i < 6; $i++) {
                                    $barHeight = $chartMax > 0
                                        ? max(5, ($monthlyIncome[$i] / $chartMax) * 100)
                                        : 5;
                                ?>

                                    <div class="bar-column">

                                        <span class="bar-tooltip">
                                            ₱<?php echo number_format($monthlyIncome[$i], 0); ?>
                                        </span>

                                        <div class="bar"
                                             style="height:<?php echo $barHeight; ?>%">
                                        </div>

                                        <span class="bar-label">
                                            <?php echo $chartMonths[$i]; ?>
                                        </span>

                                    </div>

                                <?php } ?>

                            </div>

                        </div>

                    </section>

                </div>


                <!-- RECENT PAYMENTS AND MAINTENANCE -->

                <div class="dashboard-grid lower-grid">

                    <section class="panel">

                        <div class="section-heading">

                            <div>
                                <h2>Recent Payments</h2>
                                <p>Latest payment transactions.</p>
                            </div>

                            <a class="panel-link"
                               href="payments.php"
                               data-page="payments.php">
                                View payments →
                            </a>

                        </div>

                        <?php if ($recentPayments): ?>

                            <div class="table-wrap">

                                <table class="dashboard-table">

                                    <thead>
                                        <tr>
                                            <th>Tenant</th>
                                            <th>Room</th>
                                            <th>Date</th>
                                            <th>Amount</th>
                                        </tr>
                                    </thead>

                                    <tbody>

                                        <?php foreach ($recentPayments as $payment): ?>

                                            <tr>

                                                <td>
                                                    <?php echo htmlspecialchars(
                                                        $payment["first_name"] . " " . $payment["last_name"]
                                                    ); ?>
                                                </td>

                                                <td>
                                                    <?php echo htmlspecialchars($payment["room_number"]); ?>
                                                </td>

                                                <td>
                                                    <?php echo htmlspecialchars(
                                                        date("M d, Y", strtotime($payment["payment_date"]))
                                                    ); ?>
                                                </td>

                                                <td class="amount">
                                                    ₱<?php echo number_format(
                                                        (float)$payment["amount"], 2
                                                    ); ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php else: ?>

                            <div class="empty-state">
                                No payment records yet.
                            </div>

                        <?php endif; ?>

                    </section>


                    <!-- MAINTENANCE -->

                    <section class="panel">

                        <div class="section-heading">

                            <div>
                                <h2>Maintenance Overview</h2>
                                <p>Repair request status.</p>
                            </div>

                            <a class="panel-link"
                               href="maintenance.php"
                               data-page="maintenance.php">
                                View requests →
                            </a>

                        </div>

                        <div class="maintenance-stat pending-stat">

                            <span class="stat-icon">🔧</span>

                            <div>
                                <span>Open / Pending Requests</span>
                                <strong><?php echo $pendingMaintenance; ?></strong>
                            </div>

                        </div>

                        <div class="maintenance-stat completed-stat">

                            <span class="stat-icon">✓</span>

                            <div>
                                <span>Completed Requests</span>
                                <strong><?php echo $completedMaintenance; ?></strong>
                            </div>

                        </div>

                    </section>

                </div>


                <div class="footer">
                    Boarding House Room and Tenant Management System
                    © <?php echo date("Y"); ?>
                </div>

            </div>

        </div>


        <!-- MODULE IFRAME -->

        <iframe
            id="contentFrame"
            name="contentFrame"
            title="Management Module">
        </iframe>

    </main>

</div>


<script>

const frame = document.getElementById("contentFrame");
const welcome = document.getElementById("welcomeContent");
const mainArea = document.getElementById("mainArea");

const links = document.querySelectorAll("[data-page]");
const sidebar = document.getElementById("sidebar");
const menuToggle = document.getElementById("menuToggle");

let currentPage = "home";

// RESTART ANIMATION
function playAnimation(element) {
    element.classList.remove("module-enter");
    void element.offsetWidth;
    element.classList.add("module-enter");
}

// OPEN MODULE
function openModule(page) {

    if (page === "home") {
        mainArea.classList.remove("module-mode");
        welcome.style.display = "block";
        playAnimation(welcome);
        currentPage = "home";
        return;
    }

    currentPage = page;
    welcome.style.display = "none";
    mainArea.classList.add("module-mode");

    // Load selected module
    frame.src = page;

    playAnimation(frame);
}

// NAVIGATION
links.forEach(link => {

    link.addEventListener("click", function(event) {

        event.preventDefault();

        const page = this.getAttribute("data-page");

        // Remove active state
        document.querySelectorAll(".nav-menu a").forEach(item => {
            item.classList.remove("active");
        });

        // Set active menu
        const matchingNav = document.querySelector(
            '.nav-menu a[data-page="' + page + '"]'
        );

        if (matchingNav) {
            matchingNav.classList.add("active");
        }

        // Open selected page
        openModule(page);

        // Close sidebar on mobile
        sidebar.classList.remove("open");

    });

});

// MOBILE MENU
menuToggle.addEventListener("click", function() {
    sidebar.classList.toggle("open");
});

// ORIGINAL INTRO ANIMATION
const dashboardIntro = document.getElementById("dashboardIntro");

if (dashboardIntro) {

    setTimeout(function() {
        dashboardIntro.classList.add("intro-hide");
    }, 2500);

    setTimeout(function() {
        dashboardIntro.remove();
    }, 3300);

}

</script>

</body>
</html>
