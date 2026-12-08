<?php
session_start();
require_once "config.php";

// Admin access only
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

$message = "";
$messageType = "";

// Create CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Create tenant account
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $tenant_id = (int)($_POST["tenant_id"] ?? 0);
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $csrf_token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $csrf_token)) {
        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";

    } elseif ($tenant_id <= 0 || $username === "" || $password === "" || $confirm_password === "") {
        $message = "Please complete all required fields.";
        $messageType = "error";

    } elseif (strlen($username) < 4) {
        $message = "Username must be at least 4 characters.";
        $messageType = "error";

    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";
        $messageType = "error";

    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
        $messageType = "error";

    } else {

        // Check if tenant exists
        $checkTenant = $conn->prepare(
            "SELECT tenant_id FROM tenants WHERE tenant_id = ?"
        );

        if (!$checkTenant) {
            $message = "Unable to check tenant records.";
            $messageType = "error";
        } else {
            $checkTenant->bind_param("i", $tenant_id);
            $checkTenant->execute();

            $tenantExists = $checkTenant->get_result()->num_rows > 0;
            $checkTenant->close();

            if (!$tenantExists) {
                $message = "Selected tenant does not exist.";
                $messageType = "error";

            } else {

                // Check duplicate tenant account or username
                $checkAccount = $conn->prepare(
                    "SELECT account_id
                     FROM tenant_accounts
                     WHERE tenant_id = ? OR username = ?
                     LIMIT 1"
                );

                if (!$checkAccount) {
                    $message = "Unable to check existing accounts.";
                    $messageType = "error";
                } else {
                    $checkAccount->bind_param("is", $tenant_id, $username);
                    $checkAccount->execute();

                    $accountExists = $checkAccount->get_result()->num_rows > 0;
                    $checkAccount->close();

                    if ($accountExists) {
                        $message = "This tenant already has an account, or the username is already taken.";
                        $messageType = "error";

                    } else {

                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                        $insert = $conn->prepare(
                            "INSERT INTO tenant_accounts
                            (tenant_id, username, password)
                            VALUES (?, ?, ?)"
                        );

                        if (!$insert) {
                            $message = "Unable to prepare account creation.";
                            $messageType = "error";
                        } else {
                            $insert->bind_param(
                                "iss",
                                $tenant_id,
                                $username,
                                $hashedPassword
                            );

                            if ($insert->execute()) {
                                $message = "Tenant account created successfully!";
                                $messageType = "success";
                            } else {
                                $message = "Unable to create account. Please try again.";
                                $messageType = "error";
                            }

                            $insert->close();
                        }
                    }
                }
            }
        }
    }
}

// Tenants without accounts
$tenants = $conn->query(
    "SELECT t.tenant_id, t.first_name, t.last_name, t.email
     FROM tenants t
     LEFT JOIN tenant_accounts ta ON t.tenant_id = ta.tenant_id
     WHERE ta.account_id IS NULL
     ORDER BY t.first_name ASC"
);

// Existing tenant accounts
$accounts = $conn->query(
    "SELECT ta.account_id, ta.username, ta.created_at,
            t.first_name, t.last_name, t.email
     FROM tenant_accounts ta
     INNER JOIN tenants t ON ta.tenant_id = t.tenant_id
     ORDER BY ta.account_id DESC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Tenant Accounts | Boarding House Management</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>
:root {
    --cream: #f5f1e8;
    --brown: #493b2f;
    --olive: #77815a;
    --olive-dark: #626d49;
    --muted: #93897d;
    --border: #e9e2d7;
    --white: #fff;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--brown);
    padding: 35px 20px;
}

.container {
    max-width: 1100px;
    margin: auto;
    animation: pageEnter .7s ease both;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 30px;
    animation: fadeUp .6s ease both;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 30px;
}

.topbar p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 6px;
}

.back-link {
    text-decoration: none;
    background: var(--olive);
    color: white;
    padding: 12px 18px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    transition: .25s;
}

.back-link:hover {
    background: var(--olive-dark);
    transform: translateY(-2px);
}

.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 27px;
    margin-bottom: 25px;
    box-shadow: 0 8px 25px rgba(73,59,47,.05);
    animation: fadeUp .7s ease both;
}

.card:nth-of-type(2) {
    animation-delay: .12s;
}

.card h2 {
    font-family: 'Playfair Display', serif;
    font-size: 22px;
    margin-bottom: 7px;
}

.card-description {
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 24px;
    line-height: 1.7;
}

.message {
    padding: 14px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 13px;
    animation: fadeUp .3s ease;
}

.message.success {
    background: #edf4e8;
    color: #526b3d;
    border: 1px solid #d5e5c9;
}

.message.error {
    background: #fdf0ed;
    color: #a33e35;
    border: 1px solid #f3d2cc;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 19px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    height: 47px;
    border: 1px solid var(--border);
    background: #fcfbf8;
    border-radius: 8px;
    padding: 0 13px;
    color: var(--brown);
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition: .2s;
}

input:focus, select:focus {
    border-color: var(--olive);
    background: white;
    box-shadow: 0 0 0 3px rgba(119,129,90,.1);
}

.submit-btn {
    border: none;
    background: var(--olive);
    color: white;
    padding: 14px 22px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    transition: .25s;
}

.submit-btn:hover {
    background: var(--olive-dark);
    transform: translateY(-2px);
    box-shadow: 0 7px 16px rgba(98,109,73,.18);
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    text-align: left;
    padding: 15px 12px;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: #fcfbf8;
}

th {
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
    background: #fcfbf8;
}

.status {
    background: #edf4e8;
    color: #526b3d;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.empty {
    color: var(--muted);
    text-align: center;
    padding: 25px;
    font-size: 13px;
}

.account-note {
    margin-top: 18px;
    padding: 14px 16px;
    background: #f7f5ef;
    border-radius: 9px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

@keyframes pageEnter {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(18px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media(max-width:650px) {
    body {
        padding: 22px 14px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .topbar h1 {
        font-size: 26px;
    }

    .card {
        padding: 20px;
    }
}

@media(prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="topbar">
        <div>
            <h1>Tenant Accounts</h1>
            <p>Create and manage tenant login credentials.</p>
        </div>

        <a href="dashboard.php" class="back-link">
            ← Back to Dashboard
        </a>
    </div>

    <div class="card">

        <h2>Create Tenant Account</h2>

        <p class="card-description">
            Select an existing tenant and assign their login credentials.
            The tenant will use these credentials to access the Tenant Portal.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= htmlspecialchars($messageType) ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($tenants && $tenants->num_rows > 0): ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <div class="form-grid">

                <div class="form-group full">
                    <label for="tenant_id">Select Tenant</label>

                    <select name="tenant_id" id="tenant_id" required>
                        <option value="">Choose a tenant</option>

                        <?php while ($tenant = $tenants->fetch_assoc()): ?>
                            <option value="<?= (int)$tenant["tenant_id"] ?>">
                                <?= htmlspecialchars(
                                    $tenant["first_name"] . " " .
                                    $tenant["last_name"] . " — " .
                                    $tenant["email"]
                                ) ?>
                            </option>
                        <?php endwhile; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="username">Username</label>

                    <input
                        type="text"
                        name="username"
                        id="username"
                        minlength="4"
                        maxlength="100"
                        placeholder="Enter username"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>

                    <input
                        type="password"
                        name="password"
                        id="password"
                        minlength="8"
                        placeholder="At least 8 characters"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>

                    <input
                        type="password"
                        name="confirm_password"
                        id="confirm_password"
                        minlength="8"
                        placeholder="Confirm password"
                        required
                    >
                </div>

            </div>

            <button type="submit" class="submit-btn">
                + Create Tenant Account
            </button>

        </form>

        <?php else: ?>

            <div class="empty">
                All existing tenants already have accounts, or no tenant records are available.
                <br><br>
                Add a tenant first before creating a tenant account.
            </div>

        <?php endif; ?>

        <div class="account-note">
            <strong>Note:</strong> Tenant accounts are created by the administrator.
            Give the tenant their assigned username and password after successful creation.
        </div>

    </div>

    <div class="card">

        <h2>Existing Tenant Accounts</h2>

        <p class="card-description">
            List of tenants who already have login credentials.
        </p>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Tenant</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th>Date Created</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($accounts && $accounts->num_rows > 0): ?>

                    <?php while ($account = $accounts->fetch_assoc()): ?>

                    <tr>
                        <td>
                            <strong>
                                <?= htmlspecialchars(
                                    $account["first_name"] . " " .
                                    $account["last_name"]
                                ) ?>
                            </strong>
                        </td>

                        <td>
                            <?= htmlspecialchars($account["email"] ?? "") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($account["username"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($account["created_at"] ?? "") ?>
                        </td>

                        <td>
                            <span class="status">Active</span>
                        </td>
                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No tenant accounts created yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>