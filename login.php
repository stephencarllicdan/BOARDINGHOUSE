<?php
session_start();
require_once "config.php";

$error = "";

// If admin is already logged in, go to dashboard
if (!empty($_SESSION["admin_id"])) {
    header("Location: dashboard.php");
    exit;
}

// Admin Login
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["admin_login"])) {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Please enter your username and password.";
    } else {
        $stmt = $conn->prepare(
            "SELECT admin_id, username, password, full_name
             FROM admin_users
             WHERE username = ?"
        );

        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                $admin = $result->fetch_assoc();

                if (password_verify($password, $admin["password"])) {
                    session_regenerate_id(true);

                    $_SESSION["admin_id"] = $admin["admin_id"];
                    $_SESSION["admin_name"] = $admin["full_name"];

                    $stmt->close();

                    header("Location: dashboard.php");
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

<title>Welcome | Boarding House Management</title>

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
    --brown: #493b2f;
    --brown-light: #766352;
    --olive: #77815a;
    --olive-dark: #626d49;
    --white: #ffffff;
    --border: #e9e2d7;
    --muted: #93897d;
}

body {
    min-height: 100vh;
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--brown);
    overflow-x: hidden;
}

button, input {
    font-family: inherit;
}

/* WELCOME SCREEN */

.welcome-screen {
    min-height: 100vh;
    min-height: 100svh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 35px 20px 25px;
    text-align: center;
    transition: opacity .5s ease, transform .6s ease;
    position: relative;
}

.welcome-footer {
    position: static;
    width: 100%;
    margin-top: auto;
    padding-top: 30px;
    color: #aaa093;
    font-size: 11px;
    text-align: center;
    flex-shrink: 0;
}

.welcome-screen.hide {
    opacity: 0;
    transform: scale(1.08);
    pointer-events: none;
    position: absolute;
    inset: 0;
}

.brand-label {
    font-size: 11px;
    letter-spacing: 4px;
    font-weight: 800;
    color: var(--olive);
    text-transform: uppercase;
    margin-bottom: 20px;
}

.welcome-title {
    font-family: 'Playfair Display', serif;
    font-size: clamp(34px, 5vw, 55px);
    margin-bottom: 12px;
    color: var(--brown);
}

.welcome-description {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.8;
    max-width: 420px;
    margin-bottom: 35px;
}

/* HOUSE ICON */

.house-button {
    border: none;
    background: transparent;
    cursor: pointer;
    position: relative;
    padding: 15px;
    outline: none;
}

.house-glow {
    position: absolute;
    width: 210px;
    height: 210px;
    border-radius: 50%;
    background: rgba(119, 129, 90, .12);
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    animation: pulse 2.5s infinite;
}

.house-card {
    width: 170px;
    height: 170px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    box-shadow: 0 20px 45px rgba(73, 59, 47, .12);
    transition: .4s ease;
    animation: float 3s ease-in-out infinite;
}

.house-button:hover .house-card {
    transform: translateY(-8px) scale(1.04);
    box-shadow: 0 25px 55px rgba(73, 59, 47, .19);
}

.house-card svg {
    width: 105px;
    height: 105px;
}

.house-roof {
    fill: #77815a;
}

.house-wall {
    fill: #eee6d7;
    stroke: #493b2f;
    stroke-width: 3;
    stroke-linejoin: round;
}

.house-door {
    fill: #8b735d;
    stroke: #493b2f;
    stroke-width: 2;
}

.house-window {
    fill: #d4c4a5;
    stroke: #493b2f;
    stroke-width: 2;
}

.house-dot {
    fill: white;
}

.click-label {
    margin-top: 24px;
    color: var(--olive-dark);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1px;
}

/* PORTAL SELECTION */

.portal-section {
    width: 100%;
    max-width: 650px;
    margin-top: 32px;
}

.portal-heading {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin-bottom: 8px;
}

.portal-subtitle {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 22px;
}

.portal-container {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.portal-card {
    text-decoration: none;
    color: var(--brown);
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 24px 18px;
    text-align: left;
    transition: .3s ease;
    box-shadow: 0 8px 25px rgba(73, 59, 47, .05);
}

.portal-card:hover {
    transform: translateY(-6px);
    border-color: var(--olive);
    box-shadow: 0 16px 30px rgba(73, 59, 47, .12);
}

.portal-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 17px;
    font-size: 23px;
}

.admin-icon {
    background: #edf0e6;
}

.tenant-icon {
    background: #f3e9dc;
}

.portal-card h3 {
    font-size: 16px;
    margin-bottom: 8px;
}

.portal-card p {
    font-size: 12px;
    line-height: 1.7;
    color: var(--muted);
}

.portal-link {
    display: inline-block;
    margin-top: 17px;
    font-size: 11px;
    font-weight: 800;
    color: var(--olive-dark);
    letter-spacing: .5px;
}

/* LOGIN SCREEN */

.login-screen {
    min-height: 100vh;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 25px;
}

.login-screen.show {
    display: flex;
    animation: loginAppear .6s forwards;
}

.login-card {
    width: 100%;
    max-width: 460px;
    background: white;
    padding: 42px;
    border-radius: 20px;
    border: 1px solid var(--border);
    box-shadow: 0 20px 60px rgba(73, 59, 47, .12);
}

.login-logo {
    width: 58px;
    height: 58px;
    margin: 0 auto 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #edf0e6;
    border-radius: 17px;
}

.login-logo svg {
    width: 32px;
    height: 32px;
    stroke: var(--olive-dark);
    fill: none;
    stroke-width: 1.8;
}

.login-heading {
    text-align: center;
    margin-bottom: 28px;
}

.login-heading small {
    color: var(--olive);
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 800;
    text-transform: uppercase;
}

.login-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: 32px;
    margin: 10px 0;
    color: var(--brown);
}

.login-heading p {
    font-size: 13px;
    color: var(--muted);
    line-height: 1.7;
}

.error {
    padding: 13px;
    background: #fdf0ed;
    border: 1px solid #f3d2cc;
    color: #a33e35;
    border-radius: 8px;
    font-size: 13px;
    margin-bottom: 20px;
    text-align: center;
}

.form-group {
    margin-bottom: 20px;
}

label {
    display: block;
    margin-bottom: 9px;
    color: var(--brown);
    font-size: 13px;
    font-weight: 700;
}

input {
    width: 100%;
    height: 50px;
    padding: 0 14px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #fcfbf8;
    outline: none;
    color: var(--brown);
    font-size: 14px;
    transition: .2s;
}

input:focus {
    border-color: var(--olive);
    box-shadow: 0 0 0 3px rgba(119, 129, 90, .10);
}

.password-wrapper {
    position: relative;
}

.password-wrapper input {
    padding-right: 60px;
}

.toggle-password {
    position: absolute;
    right: 13px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: none;
    color: var(--olive-dark);
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.login-button {
    width: 100%;
    height: 51px;
    margin-top: 7px;
    border: none;
    border-radius: 9px;
    background: var(--olive);
    color: white;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: .25s;
}

.login-button:hover {
    background: var(--olive-dark);
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(98, 109, 73, .18);
}

.back-button {
    display: block;
    margin: 22px auto 0;
    border: none;
    background: none;
    color: var(--muted);
    font-size: 12px;
    cursor: pointer;
}

.back-button:hover {
    color: var(--olive-dark);
}

.security-note {
    text-align: center;
    margin-top: 25px;
    color: var(--muted);
    font-size: 11px;
}

.login-footer {
    text-align: center;
    margin-top: 28px;
    color: #aaa093;
    font-size: 11px;
    line-height: 1.7;
}

/* ANIMATIONS */

@keyframes float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-10px); }
}

@keyframes pulse {
    0% { transform: translate(-50%, -50%) scale(.85); opacity: .5; }
    50% { transform: translate(-50%, -50%) scale(1.1); opacity: 1; }
    100% { transform: translate(-50%, -50%) scale(.85); opacity: .5; }
}

@keyframes loginAppear {
    from {
        opacity: 0;
        transform: translateY(25px) scale(.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@media (max-width: 550px) {
    .portal-container {
        grid-template-columns: 1fr;
        max-width: 380px;
        margin: auto;
    }

    .portal-card {
        padding: 20px;
    }

    .welcome-screen {
        padding-top: 30px;
        padding-bottom: 70px;
    }

    .login-card {
        padding: 32px 23px;
    }

    .house-card {
        width: 145px;
        height: 145px;
    }

    .house-card svg {
        width: 90px;
        height: 90px;
    }

    .house-glow {
        width: 180px;
        height: 180px;
    }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}
</style>
</head>

<body>

<!-- WELCOME AND PORTAL SELECTION -->

<section class="welcome-screen" id="welcomeScreen">

    <div class="brand-label">BOARDING HOUSE MANAGEMENT</div>

    <h1 class="welcome-title">Welcome Home</h1>

    <p class="welcome-description">
        A smarter and simpler way to manage your boarding house.
        Choose your portal to continue.
    </p>

    <div class="house-button">
        <div class="house-glow"></div>

        <div class="house-card">
            <svg viewBox="0 0 120 120">
                <path class="house-roof"
                    d="M10 51 L60 10 L110 51 L102 58 L60 24 L18 58 Z"/>

                <path class="house-wall"
                    d="M23 53 L60 23 L97 53 V105 H23 Z"/>

                <rect class="house-window"
                    x="32" y="61" width="18" height="18" rx="2"/>

                <rect class="house-window"
                    x="70" y="61" width="18" height="18" rx="2"/>

                <path class="house-door"
                    d="M49 105 V79 Q49 75 53 75 H67 Q71 75 71 79 V105 Z"/>

                <circle class="house-dot" cx="65" cy="91" r="2"/>
            </svg>
        </div>
    </div>

    <div class="click-label">SELECT YOUR PORTAL</div>

    <div class="portal-section">

        <h2 class="portal-heading">Where would you like to go?</h2>

        <p class="portal-subtitle">
            Select the appropriate portal to access the system.
        </p>

        <div class="portal-container">

            <!-- ADMIN PORTAL -->
            <button type="button" class="portal-card" id="adminPortal">

                <div class="portal-icon admin-icon">
                    🛡️
                </div>

                <h3>Administrator Portal</h3>

                <p>
                    Manage rooms, tenants, payments, rental contracts,
                    maintenance requests, and records.
                </p>

                <span class="portal-link">
                    ADMIN LOGIN →
                </span>

            </button>

            <!-- TENANT PORTAL -->
            <a href="tenant_login.php" class="portal-card">

                <div class="portal-icon tenant-icon">
                    🏠
                </div>

                <h3>Tenant Portal</h3>

                <p>
                    View your room information, payments, utility bills,
                    and submit maintenance requests.
                </p>

                <span class="portal-link">
                    TENANT LOGIN →
                </span>

            </a>

        </div>
    </div>

    <div class="welcome-footer">
        © <?php echo date("Y"); ?> Boarding House Management System
    </div>

</section>


<!-- ADMIN LOGIN SCREEN -->

<section class="login-screen" id="loginScreen">

    <div class="login-card">

        <div class="login-logo">
            <svg viewBox="0 0 24 24"
                 stroke-linecap="round"
                 stroke-linejoin="round">
                <path d="M3 10.5 12 3l9 7.5"/>
                <path d="M5 9v11h14V9"/>
                <path d="M9 20v-7h6v7"/>
            </svg>
        </div>

        <div class="login-heading">

            <small>Administrator Portal</small>

            <h2>Welcome Back</h2>

            <p>
                Sign in to manage your rooms, tenants,
                payments, and other boarding house records.
            </p>

        </div>

        <?php if ($error !== ""): ?>
            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-group">

                <label for="username">Username</label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
                    autocomplete="username"
                    required
                >

            </div>

            <div class="form-group">

                <label for="password">Password</label>

                <div class="password-wrapper">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        id="togglePassword">
                        SHOW
                    </button>

                </div>

            </div>

            <button
                type="submit"
                name="admin_login"
                value="1"
                class="login-button">
                Sign In to Dashboard
            </button>

        </form>

        <button type="button" class="back-button" id="backButton">
            ← Back to Portal Selection
        </button>

        <div class="security-note">
            🔒 Secure Administrator Access
        </div>

        <div class="login-footer">
            © <?php echo date("Y"); ?> Boarding House Management System.
            <br>
            All rights reserved.
        </div>

    </div>

</section>


<script>
const welcomeScreen = document.getElementById("welcomeScreen");
const loginScreen = document.getElementById("loginScreen");

const adminPortal = document.getElementById("adminPortal");
const backButton = document.getElementById("backButton");

function openAdminLogin() {

    welcomeScreen.classList.add("hide");

    setTimeout(() => {

        welcomeScreen.style.display = "none";
        loginScreen.classList.add("show");

        document.getElementById("username").focus();

    }, 450);
}

function backToWelcome() {

    loginScreen.classList.remove("show");

    setTimeout(() => {

        loginScreen.style.display = "none";
        welcomeScreen.style.display = "flex";

        requestAnimationFrame(() => {
            welcomeScreen.classList.remove("hide");
        });

    }, 250);
}

adminPortal.addEventListener("click", openAdminLogin);
backButton.addEventListener("click", backToWelcome);

// Show / hide password
const passwordInput = document.getElementById("password");
const togglePassword = document.getElementById("togglePassword");

togglePassword.addEventListener("click", function() {

    if (passwordInput.type === "password") {
        passwordInput.type = "text";
        togglePassword.textContent = "HIDE";
    } else {
        passwordInput.type = "password";
        togglePassword.textContent = "SHOW";
    }

});

// Automatically show login again if admin login has an error
<?php if ($error !== ""): ?>
    welcomeScreen.style.display = "none";
    loginScreen.classList.add("show");
<?php endif; ?>

</script>

</body>
</html>