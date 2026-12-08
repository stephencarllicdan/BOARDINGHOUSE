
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

function statusClass($status) {
    $status = strtolower(trim($status));

    if ($status === "pending") return "pending";
    if ($status === "in progress") return "progress";
    if ($status === "completed") return "completed";

    return "default";
}

// Get tenant information
$stmt = $conn->prepare("
    SELECT first_name, last_name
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
    die("Tenant account not found.");
}

$tenant_name = trim($tenant["first_name"] . " " . $tenant["last_name"]);

// Get active room
$room_id = null;
$room_number = "No Active Room";

$stmt = $conn->prepare("
    SELECT r.room_id, r.room_number
    FROM rental_contracts rc
    INNER JOIN rooms r ON rc.room_id = r.room_id
    WHERE rc.tenant_id = ?
      AND rc.status = 'Active'
    ORDER BY rc.start_date DESC
    LIMIT 1
");

if (!$stmt) {
    die("Room query error: " . e($conn->error));
}

$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($room) {
    $room_id = (int)$room["room_id"];
    $room_number = $room["room_number"];
}

// Submit maintenance request
$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["submit_request"])) {

    $issue_title = trim($_POST["issue_title"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($room_id === null) {
        $message = "You need an active room before submitting a request.";
        $message_type = "error";

    } elseif ($issue_title === "" || $description === "") {
        $message = "Please complete all required fields.";
        $message_type = "error";

    } else {
        $stmt = $conn->prepare("
            INSERT INTO maintenance_requests
            (tenant_id, room_id, issue_title, description, request_date, status)
            VALUES (?, ?, ?, ?, CURDATE(), 'Pending')
        ");

        if (!$stmt) {
            $message = "Database error: " . $conn->error;
            $message_type = "error";

        } else {
            $stmt->bind_param(
                "iiss",
                $tenant_id,
                $room_id,
                $issue_title,
                $description
            );

            if ($stmt->execute()) {
                $message = "Maintenance request submitted successfully!";
                $message_type = "success";
            } else {
                $message = "Unable to submit your request.";
                $message_type = "error";
            }

            $stmt->close();
        }
    }
}

// Get maintenance history
$requests = [];

$stmt = $conn->prepare("
    SELECT
        request_id,
        issue_title,
        description,
        request_date,
        status,
        remarks
    FROM maintenance_requests
    WHERE tenant_id = ?
    ORDER BY request_date DESC, request_id DESC
");

if (!$stmt) {
    die("Maintenance history error: " . e($conn->error));
}

$stmt->bind_param("i", $tenant_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $requests[] = $row;
}

$stmt->close();

// Summary counts
$total_requests = count($requests);
$pending_count = 0;
$progress_count = 0;
$completed_count = 0;

foreach ($requests as $request) {
    $status = strtolower(trim($request["status"]));

    if ($status === "pending") {
        $pending_count++;
    } elseif ($status === "in progress") {
        $progress_count++;
    } elseif ($status === "completed") {
        $completed_count++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Maintenance | Tenant Portal</title>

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
    --red-bg: #fdf0ed;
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

/* ALERT */
.alert {
    padding: 14px 17px;
    border-radius: 10px;
    font-size: 12px;
    margin-bottom: 22px;
}

.alert.success {
    background: #edf4e8;
    color: #49643d;
}

.alert.error {
    background: #fdf0ed;
    color: #a33e32;
}

/* STATISTICS */
.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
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
    font-size: 25px;
    font-weight: 800;
    color: var(--brown);
}

/* CONTENT */
.content-grid {
    display: grid;
    grid-template-columns: 360px minmax(0, 1fr);
    gap: 20px;
    align-items: start;
}

.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 23px;
}

.card h3 {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
    margin-bottom: 7px;
}

.card-desc {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 22px;
}

label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin: 17px 0 8px;
}

input,
textarea {
    width: 100%;
    padding: 13px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 9px;
    font-family: inherit;
    font-size: 12px;
    color: var(--brown);
    outline: none;
}

input:focus,
textarea:focus {
    border-color: var(--olive);
}

textarea {
    min-height: 130px;
    resize: vertical;
}

.room-box {
    background: #f5f1e8;
    border: 1px solid var(--border);
    padding: 13px;
    border-radius: 9px;
    font-size: 13px;
    color: var(--brown);
}

.submit-btn {
    width: 100%;
    padding: 14px;
    margin-top: 20px;
    border: none;
    border-radius: 9px;
    background: var(--olive);
    color: white;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

.submit-btn:hover {
    background: var(--olive-dark);
}

.submit-btn:disabled {
    opacity: .5;
    cursor: not-allowed;
}

/* TABLE */
.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 560px;
}

th,
td {
    text-align: left;
    padding: 14px 10px;
    border-bottom: 1px solid var(--border);
    font-size: 11px;
    vertical-align: top;
}

th {
    background: #fcfbf8;
    color: var(--muted);
    text-transform: uppercase;
    font-size: 9px;
    letter-spacing: 1px;
}

.issue-title {
    font-weight: 800;
    color: var(--brown);
}

.description {
    color: var(--muted);
    margin-top: 6px;
    max-width: 250px;
    line-height: 1.6;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.status.pending {
    background: #fff3d9;
    color: #987020;
}

.status.progress {
    background: #e5efff;
    color: #3865a7;
}

.status.completed {
    background: #edf4e8;
    color: #49643d;
}

.status.default {
    background: #eeeeeb;
    color: #666;
}

.remarks {
    color: var(--muted);
    max-width: 140px;
    line-height: 1.5;
}

.empty {
    text-align: center;
    padding: 35px 15px;
    color: var(--muted);
    font-size: 12px;
}

@media(max-width: 1100px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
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
        grid-template-columns: repeat(2, 1fr);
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

            <a href="tenant_maintenance.php" class="nav-link active">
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
                <small>TENANT SERVICES</small>
                <h1>Maintenance Requests</h1>
                <p>Report room issues and monitor your request progress.</p>
            </div>

            <div class="date-label">
                <?= date("F d, Y") ?>
            </div>
        </header>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($message_type) ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <section class="stats">

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div class="stat-label">Total Requests</div>
                <div class="stat-value"><?= $total_requests ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">◷</div>
                <div class="stat-label">Pending</div>
                <div class="stat-value"><?= $pending_count ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">⚒</div>
                <div class="stat-label">In Progress</div>
                <div class="stat-value"><?= $progress_count ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <div class="stat-label">Completed</div>
                <div class="stat-value"><?= $completed_count ?></div>
            </div>

        </section>

        <section class="content-grid">

            <div class="card">
                <h3>Submit a Request</h3>
                <p class="card-desc">Describe the maintenance problem in your room.</p>

                <form method="POST">

                    <label>Room Number</label>
                    <div class="room-box"><?= e($room_number) ?></div>

                    <label for="issue_title">Issue Title *</label>
                    <input
                        type="text"
                        id="issue_title"
                        name="issue_title"
                        placeholder="Example: Leaking Faucet"
                        maxlength="150"
                        required
                    >

                    <label for="description">Description *</label>
                    <textarea
                        id="description"
                        name="description"
                        placeholder="Describe the problem..."
                        required
                    ></textarea>

                    <button
                        type="submit"
                        name="submit_request"
                        class="submit-btn"
                        <?= $room_id === null ? "disabled" : "" ?>
                    >
                        Submit Request
                    </button>

                </form>
            </div>

            <div class="card">
                <h3>Maintenance History</h3>
                <p class="card-desc">Your previously submitted maintenance requests.</p>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Issue</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (!empty($requests)): ?>

                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td>
                                        <div class="issue-title">
                                            <?= e($request["issue_title"]) ?>
                                        </div>
                                        <div class="description">
                                            <?= e($request["description"]) ?>
                                        </div>
                                    </td>

                                    <td><?= e($request["request_date"]) ?></td>

                                    <td>
                                        <span class="status <?= statusClass($request["status"]) ?>">
                                            <?= e($request["status"]) ?>
                                        </span>
                                    </td>

                                    <td class="remarks">
                                        <?= e($request["remarks"] ?: "No remarks yet") ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="empty">
                                    No maintenance requests yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </section>

    </main>

</div>

</body>
</html>
