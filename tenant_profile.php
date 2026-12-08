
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

$tenant_id = (int) $_SESSION["tenant_id"];
$tenant_name = $_SESSION["tenant_name"] ?? "Tenant";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Get tenant information
$stmt = $conn->prepare("
    SELECT
        tenant_id,
        first_name,
        last_name,
        email,
        contact_number,
        address
    FROM tenants
    WHERE tenant_id = ?
    LIMIT 1
");

if (!$stmt) {
    die("Database error: " . e($conn->error));
}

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
$initial = strtoupper(substr($tenant["first_name"] ?: "T", 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Profile | Tenant Portal</title>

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

/* SIDEBAR */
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
    background: #77815a;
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

/* PROFILE */
.profile-card {
    max-width: 900px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 28px;
    margin-bottom: 22px;
}

.profile-header {
    display: flex;
    align-items: center;
    gap: 18px;
    padding-bottom: 25px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 25px;
}

.avatar {
    width: 72px;
    height: 72px;
    border-radius: 13px;
    background: #edf0e6;
    color: var(--olive-dark);
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Playfair Display', serif;
    font-size: 30px;
    font-weight: 700;
}

.profile-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin-bottom: 6px;
}

.profile-header p {
    color: var(--muted);
    font-size: 12px;
}

.badge {
    display: inline-block;
    background: var(--green-bg);
    color: var(--olive-dark);
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    margin-top: 9px;
}

.section-title {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    margin-bottom: 18px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.info-item {
    padding: 17px;
    background: #fcfbf8;
    border: 1px solid var(--border);
    border-radius: 10px;
    min-width: 0;
}

.info-item small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .7px;
    margin-bottom: 9px;
    text-transform: uppercase;
}

.info-item strong {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--brown);
    overflow-wrap: anywhere;
}

.note {
    max-width: 900px;
    padding: 17px 20px;
    background: #edf0e6;
    border: 1px solid #e0e5d5;
    border-radius: 10px;
    color: var(--olive-dark);
    font-size: 12px;
    line-height: 1.7;
}

@media(max-width: 1000px) {
    .sidebar {
        width: 215px;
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

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .info-grid {
        grid-template-columns: 1fr;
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

            <a href="tenant_profile.php" class="nav-link active">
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
                <small>MY ACCOUNT</small>
                <h1>My Profile</h1>
                <p>View your registered personal information.</p>
            </div>

            <div class="date-label">
                <?= date("F d, Y") ?>
            </div>
        </header>

        <section class="profile-card">

            <div class="profile-header">

                <div class="avatar">
                    <?= e($initial) ?>
                </div>

                <div>
                    <h2><?= e($tenant_name) ?></h2>
                    <p>Registered Boarding House Tenant</p>
                    <span class="badge">TENANT ACCOUNT</span>
                </div>

            </div>

            <h3 class="section-title">Personal Information</h3>

            <div class="info-grid">

                <div class="info-item">
                    <small>Tenant ID</small>
                    <strong>#<?= e($tenant["tenant_id"]) ?></strong>
                </div>

                <div class="info-item">
                    <small>First Name</small>
                    <strong><?= e($tenant["first_name"] ?: "Not provided") ?></strong>
                </div>

                <div class="info-item">
                    <small>Last Name</small>
                    <strong><?= e($tenant["last_name"] ?: "Not provided") ?></strong>
                </div>

                <div class="info-item">
                    <small>Email Address</small>
                    <strong><?= e($tenant["email"] ?: "Not provided") ?></strong>
                </div>

                <div class="info-item">
                    <small>Contact Number</small>
                    <strong><?= e($tenant["contact_number"] ?: "Not provided") ?></strong>
                </div>

                <div class="info-item">
                    <small>Home Address</small>
                    <strong><?= e($tenant["address"] ?: "Not provided") ?></strong>
                </div>

            </div>

        </section>

        <div class="note">
            <strong>Account Information</strong><br>
            Your profile information is displayed from your registered tenant record.
            If you need to change your personal details, please contact the administrator.
        </div>

    </main>

</div>

</body>
</html>
