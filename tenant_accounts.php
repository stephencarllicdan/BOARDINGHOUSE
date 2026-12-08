
<?php
session_start();

require_once "config.php";

// Admin access only
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// CREATE TENANT ACCOUNT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_account"])) {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $message = "Invalid request. Please try again.";
        $messageType = "error";
    } else {

        $tenant_id = (int)($_POST["tenant_id"] ?? 0);
        $username = trim($_POST["username"] ?? "");
        $password = $_POST["password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if ($tenant_id <= 0 || $username === "" || $password === "") {
            $message = "Please complete all required fields.";
            $messageType = "error";

        } elseif (strlen($username) < 4) {
            $message = "Username must contain at least 4 characters.";
            $messageType = "error";

        } elseif (strlen($password) < 8) {
            $message = "Password must contain at least 8 characters.";
            $messageType = "error";

        } elseif ($password !== $confirm_password) {
            $message = "Passwords do not match.";
            $messageType = "error";

        } else {

            // Check if tenant exists
            $checkTenant = $conn->prepare(
                "SELECT tenant_id FROM tenants WHERE tenant_id = ? LIMIT 1"
            );

            if (!$checkTenant) {
                die("Database error: " . htmlspecialchars($conn->error));
            }

            $checkTenant->bind_param("i", $tenant_id);
            $checkTenant->execute();
            $tenantResult = $checkTenant->get_result();

            if ($tenantResult->num_rows === 0) {
                $message = "Selected tenant does not exist.";
                $messageType = "error";

            } else {

                // Check if tenant already has an account
                $checkAccount = $conn->prepare(
                    "SELECT account_id FROM tenant_accounts
                     WHERE tenant_id = ? OR username = ?
                     LIMIT 1"
                );

                if (!$checkAccount) {
                    die("Database error: " . htmlspecialchars($conn->error));
                }

                $checkAccount->bind_param("is", $tenant_id, $username);
                $checkAccount->execute();
                $accountResult = $checkAccount->get_result();

                if ($accountResult->num_rows > 0) {
                    $message = "This tenant already has an account, or the username is already taken.";
                    $messageType = "error";

                } else {

                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    $insert = $conn->prepare(
                        "INSERT INTO tenant_accounts (tenant_id, username, password)
                         VALUES (?, ?, ?)"
                    );

                    if (!$insert) {
                        die("Database error: " . htmlspecialchars($conn->error));
                    }

                    $insert->bind_param(
                        "iss",
                        $tenant_id,
                        $username,
                        $hashedPassword
                    );

                    if ($insert->execute()) {
                        $message = "Tenant account created successfully!";
                        $messageType = "success";
                        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                    } else {
                        $message = "Unable to create account: " . $insert->error;
                        $messageType = "error";
                    }

                    $insert->close();
                }

                $checkAccount->close();
            }

            $checkTenant->close();
        }
    }
}

// TENANTS WITHOUT ACCOUNTS
$availableTenants = $conn->query("
    SELECT t.tenant_id, t.first_name, t.last_name, t.email
    FROM tenants t
    LEFT JOIN tenant_accounts ta ON t.tenant_id = ta.tenant_id
    WHERE ta.account_id IS NULL
    ORDER BY t.first_name ASC
");

if (!$availableTenants) {
    die("Tenant query error: " . htmlspecialchars($conn->error));
}

// EXISTING TENANT ACCOUNTS
$accounts = $conn->query("
    SELECT ta.account_id, ta.username, ta.created_at,
           t.first_name, t.last_name, t.email
    FROM tenant_accounts ta
    INNER JOIN tenants t ON ta.tenant_id = t.tenant_id
    ORDER BY ta.account_id DESC
");

if (!$accounts) {
    die("Account query error: " . htmlspecialchars($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tenant Accounts | Boarding House Management</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: #f4f1e8;
    color: #413b32;
}

.topbar {
    background: #fffdf8;
    padding: 22px 35px;
    border-bottom: 1px solid #e8e2d6;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
}

.topbar p {
    font-size: 13px;
    color: #999080;
    margin-top: 5px;
}

.back-link {
    text-decoration: none;
    background: #e9e8dc;
    color: #596044;
    padding: 11px 17px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
}

.container {
    max-width: 1250px;
    margin: 30px auto;
    padding: 0 25px;
}

.card {
    background: #fffdf8;
    border: 1px solid #eae5da;
    border-radius: 15px;
    padding: 27px;
    margin-bottom: 25px;
    box-shadow: 0 5px 20px rgba(60, 50, 30, 0.035);
}

.card h2 {
    font-size: 19px;
    margin-bottom: 7px;
}

.subtitle {
    color: #a39b8d;
    font-size: 13px;
    margin-bottom: 24px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    font-size: 12px;
    font-weight: 700;
    color: #716b5c;
}

input, select {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #e5dfd1;
    border-radius: 8px;
    background: #fffefa;
    color: #413b32;
    font-family: inherit;
    outline: none;
}

input:focus, select:focus {
    border-color: #828b62;
    box-shadow: 0 0 0 3px rgba(130,139,98,.12);
}

.btn {
    border: none;
    background: #7e8960;
    color: white;
    padding: 13px 20px;
    border-radius: 8px;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
    margin-top: 20px;
}

.btn:hover {
    background: #69754d;
}

.alert {
    padding: 14px 17px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
}

.success {
    background: #e8f1e3;
    color: #42613a;
}

.error {
    background: #f8e8e4;
    color: #9b443b;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    background: #edf0e5;
    color: #65704f;
    text-align: left;
    padding: 15px 13px;
    font-size: 11px;
    text-transform: uppercase;
}

td {
    padding: 16px 13px;
    border-bottom: 1px solid #eee9df;
    font-size: 13px;
}

.empty {
    text-align: center;
    color: #999080;
    padding: 30px;
}

.badge {
    background: #e9eddf;
    color: #64714e;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

@media(max-width: 650px) {
    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .container {
        padding: 0 14px;
    }

    .card {
        padding: 19px;
    }
}
</style>
</head>

<body>

<header class="topbar">
    <div>
        <h1>Tenant Accounts</h1>
        <p>Create and manage tenant login credentials.</p>
    </div>

    <a href="dashboard.php" class="back-link">← Back to Dashboard</a>
</header>

<main class="container">

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageType ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2>Create Tenant Account</h2>
        <p class="subtitle">
            Select an existing tenant and assign their login credentials.
        </p>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

            <div class="form-grid">

                <div class="form-group full">
                    <label>Select Tenant</label>
                    <select name="tenant_id" required>
                        <option value="">-- Choose Tenant --</option>

                        <?php while ($tenant = $availableTenants->fetch_assoc()): ?>
                            <option value="<?= (int)$tenant["tenant_id"] ?>">
                                <?= htmlspecialchars(
                                    $tenant["first_name"] . " " . $tenant["last_name"]
                                ) ?>
                                (<?= htmlspecialchars($tenant["email"] ?? "") ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username"
                           minlength="4" required
                           placeholder="Enter username">
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password"
                           minlength="8" required
                           placeholder="At least 8 characters">
                </div>

                <div class="form-group full">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password"
                           minlength="8" required
                           placeholder="Re-enter password">
                </div>

            </div>

            <button type="submit" name="create_account" class="btn">
                + Create Tenant Account
            </button>
        </form>
    </section>

    <section class="card">
        <h2>Existing Tenant Accounts</h2>
        <p class="subtitle">
            List of tenant accounts that can access the tenant portal.
        </p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tenant Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Date Created</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($accounts->num_rows > 0): ?>

                    <?php while ($account = $accounts->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$account["account_id"] ?></td>

                            <td>
                                <strong>
                                    <?= htmlspecialchars(
                                        $account["first_name"] . " " . $account["last_name"]
                                    ) ?>
                                </strong>
                            </td>

                            <td><?= htmlspecialchars($account["username"]) ?></td>

                            <td><?= htmlspecialchars($account["email"] ?? "") ?></td>

                            <td>
                                <?= htmlspecialchars($account["created_at"] ?? "") ?>
                            </td>

                            <td><span class="badge">Active</span></td>
                        </tr>
                    <?php endwhile; ?>

                <?php else: ?>
                    <tr>
                        <td colspan="6" class="empty">
                            No tenant accounts created yet.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
