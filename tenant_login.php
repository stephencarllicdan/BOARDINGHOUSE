
<?php
session_start();
require_once "config.php";

$error = "";

if (!empty($_SESSION["tenant_id"])) {
    header("Location: tenant_dashboard.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Please enter your username and password.";

    } else {

        $stmt = $conn->prepare(
            "SELECT ta.account_id, ta.tenant_id, ta.username, ta.password,
                    t.first_name, t.last_name
             FROM tenant_accounts ta
             INNER JOIN tenants t ON ta.tenant_id = t.tenant_id
             WHERE ta.username = ?
             LIMIT 1"
        );

        if ($stmt) {

            $stmt->bind_param("s", $username);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {

                $tenant = $result->fetch_assoc();

                if (password_verify($password, $tenant["password"])) {

                    session_regenerate_id(true);

                    // Clear existing admin session
                    unset($_SESSION["admin_id"], $_SESSION["admin_name"]);

                    $_SESSION["tenant_account_id"] = $tenant["account_id"];
                    $_SESSION["tenant_id"] = $tenant["tenant_id"];
                    $_SESSION["tenant_name"] =
                        $tenant["first_name"] . " " . $tenant["last_name"];

                    $stmt->close();

                    header("Location: tenant_dashboard.php");
                    exit;
                }
            }

            $stmt->close();
        }

        $error = "Incorrect username or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Tenant Login | Boarding House Management</title>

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
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 25px;
    background: var(--cream);
    font-family: 'DM Sans', sans-serif;
    color: var(--brown);
    overflow-x: hidden;
    position: relative;
}

/* Animated background */

.background-circle {
    position: fixed;
    border-radius: 50%;
    pointer-events: none;
    z-index: 0;
}

.circle-one {
    width: 380px;
    height: 380px;
    background: rgba(119,129,90,.10);
    top: -140px;
    left: -100px;
    animation: floatOne 9s ease-in-out infinite;
}

.circle-two {
    width: 320px;
    height: 320px;
    background: rgba(139,115,93,.10);
    bottom: -120px;
    right: -80px;
    animation: floatTwo 11s ease-in-out infinite;
}

.circle-three {
    width: 150px;
    height: 150px;
    background: rgba(119,129,90,.07);
    top: 50%;
    right: 12%;
    animation: floatThree 8s ease-in-out infinite;
}

/* Login card */

.login-card {
    width: 100%;
    max-width: 440px;
    padding: 42px;
    background: rgba(255,255,255,.95);
    border: 1px solid var(--border);
    border-radius: 22px;
    box-shadow: 0 25px 70px rgba(73,59,47,.13);
    position: relative;
    z-index: 2;
    animation: cardEntrance .85s cubic-bezier(.2,.8,.2,1) both;
    backdrop-filter: blur(10px);
}

/* Logo */

.logo {
    width: 66px;
    height: 66px;
    margin: 0 auto 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 19px;
    background: #edf0e6;
    color: var(--olive-dark);
    font-size: 34px;
    box-shadow: 0 8px 20px rgba(119,129,90,.12);
    animation: logoFloat 3s ease-in-out infinite;
}

/* Heading */

.heading {
    text-align: center;
    margin-bottom: 27px;
    animation: fadeUp .8s .2s both;
}

.heading small {
    color: var(--olive);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: 32px;
    margin: 10px 0;
}

.heading p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
}

/* Error */

.error {
    padding: 13px;
    margin-bottom: 20px;
    border-radius: 9px;
    background: #fdf0ed;
    border: 1px solid #f3d2cc;
    color: #a33e35;
    text-align: center;
    font-size: 13px;
    animation: shake .4s ease;
}

/* Form */

.form-group {
    margin-bottom: 20px;
    animation: fadeUp .7s .3s both;
}

label {
    display: block;
    margin-bottom: 9px;
    font-size: 13px;
    font-weight: 700;
}

input {
    width: 100%;
    height: 51px;
    padding: 0 15px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: #fcfbf8;
    outline: none;
    font-family: inherit;
    font-size: 14px;
    color: var(--brown);
    transition: .25s;
}

input::placeholder {
    color: #b7afa4;
}

input:focus {
    border-color: var(--olive);
    background: white;
    box-shadow: 0 0 0 4px rgba(119,129,90,.10);
    transform: translateY(-1px);
}

.password-wrapper {
    position: relative;
}

.password-wrapper input {
    padding-right: 65px;
}

.toggle {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: none;
    color: var(--olive-dark);
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.toggle:hover {
    color: var(--brown);
}

/* Login button */

.login-button {
    width: 100%;
    height: 52px;
    margin-top: 8px;
    border: none;
    border-radius: 10px;
    background: var(--olive);
    color: white;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: .3s;
    position: relative;
    overflow: hidden;
    animation: fadeUp .7s .4s both;
}

.login-button:hover {
    background: var(--olive-dark);
    transform: translateY(-3px);
    box-shadow: 0 10px 22px rgba(98,109,73,.22);
}

.login-button:active {
    transform: translateY(0);
}

/* Account information */

.account-help {
    margin-top: 20px;
    padding: 13px 14px;
    background: #f7f5ef;
    border: 1px solid #eee9de;
    border-radius: 9px;
    text-align: center;
    font-size: 11px;
    line-height: 1.8;
    color: var(--muted);
    animation: fadeUp .8s .45s both;
}

.account-help strong {
    color: var(--brown);
}

/* Footer */

.footer {
    margin-top: 22px;
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.9;
    animation: fadeUp .8s .5s both;
}

.portal-back {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    margin-top: 15px;
    padding: 11px 17px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: white;
    color: var(--brown);
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
    transition: .25s;
}

.portal-back:hover {
    background: #f7f5ef;
    border-color: var(--olive);
    color: var(--olive-dark);
    transform: translateY(-2px);
}

/* Animations */

@keyframes cardEntrance {
    from {
        opacity: 0;
        transform: translateY(35px) scale(.96);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes logoFloat {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-7px);
    }
}

@keyframes floatOne {
    0%, 100% {
        transform: translate(0,0);
    }
    50% {
        transform: translate(35px,30px);
    }
}

@keyframes floatTwo {
    0%, 100% {
        transform: translate(0,0);
    }
    50% {
        transform: translate(-35px,-25px);
    }
}

@keyframes floatThree {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-35px);
    }
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
}

/* Responsive */

@media(max-width:480px) {
    body {
        padding: 18px;
    }

    .login-card {
        padding: 32px 23px;
    }

    .heading h1 {
        font-size: 29px;
    }

    .circle-one {
        width: 250px;
        height: 250px;
    }

    .circle-two {
        width: 220px;
        height: 220px;
    }
}

@media(prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}

</style>
</head>

<body>

<div class="background-circle circle-one"></div>
<div class="background-circle circle-two"></div>
<div class="background-circle circle-three"></div>

<div class="login-card">

    <div class="logo">⌂</div>

    <div class="heading">
        <small>Tenant Portal</small>

        <h1>Welcome Home</h1>

        <p>
            Sign in to view your room, payments,
            utility bills, and maintenance requests.
        </p>
    </div>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" autocomplete="on">

        <div class="form-group">
            <label for="username">Username</label>

            <input
                type="text"
                name="username"
                id="username"
                placeholder="Enter your username"
                autocomplete="username"
                value="<?= htmlspecialchars($_POST["username"] ?? "", ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="password">Password</label>

            <div class="password-wrapper">
                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button type="button" class="toggle" id="toggle">
                    SHOW
                </button>
            </div>
        </div>

        <button type="submit" class="login-button">
            Sign In to Tenant Portal
        </button>

    </form>

    <div class="account-help">
        <strong>Don't have a tenant account yet?</strong>
        <br>
        Please contact the boarding house administrator.
        Your username and password will be provided after your account is created.
    </div>

    <!-- FOOTER: ADMIN LOGIN REMOVED -->

    <div class="footer">

        <a href="login.php" class="portal-back">
            ← Back to Portal Selection
        </a>

        <br><br>

        © <?= date("Y") ?> Boarding House Management System.
        <br>
        All rights reserved.

    </div>

</div>

<script>

const password = document.getElementById("password");
const toggle = document.getElementById("toggle");

toggle.addEventListener("click", function () {

    const show = password.type === "password";

    password.type = show ? "text" : "password";
    toggle.textContent = show ? "HIDE" : "SHOW";

});

</script>

</body>
</html>
