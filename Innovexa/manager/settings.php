<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];

if (empty($_SESSION["manager_settings_csrf"])) {
    $_SESSION["manager_settings_csrf"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["manager_settings_csrf"];

$error = "";
$success = $_SESSION["manager_settings_success"] ?? "";

unset($_SESSION["manager_settings_success"]);

$stmt = sqlsrv_query($conn, "
    SELECT
        UserID,
        FullName,
        Email,
        PasswordHash,
        UserRole,
        AccountStatus
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Manager'
    AND AccountStatus = 'Active'
", [$userId]);

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    exit("Unable to retrieve account information.");
}

$account = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

sqlsrv_free_stmt($stmt);

if (!$account) {
    http_response_code(403);
    exit("Manager access denied.");
}

$fullName = $account["FullName"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = $_POST["csrf_token"] ?? "";
    $currentPassword = $_POST["current_password"] ?? "";
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (
        !is_string($currentPassword) ||
        !is_string($newPassword) ||
        !is_string($confirmPassword)
    ) {

        $error = "Invalid password information.";

    } elseif (
        $currentPassword === "" ||
        $newPassword === "" ||
        $confirmPassword === ""
    ) {

        $error = "Please complete all password fields.";

    } elseif (
        !password_verify(
            $currentPassword,
            $account["PasswordHash"]
        )
    ) {

        $error = "Current password is incorrect.";

    } elseif (
        strlen($newPassword) < 8 ||
        strlen($newPassword) > 72 ||
        strpos($newPassword, "\0") !== false
    ) {

        $error = "New password must contain between 8 and 72 bytes.";

    } elseif ($newPassword !== $confirmPassword) {

        $error = "New passwords do not match.";

    } elseif (
        password_verify(
            $newPassword,
            $account["PasswordHash"]
        )
    ) {

        $error = "New password must be different from the current password.";

    } else {

        $newHash = password_hash(
            $newPassword,
            PASSWORD_BCRYPT
        );

        if ($newHash === false) {

            $error = "Unable to secure the new password.";

        } else {

            $update = sqlsrv_query($conn, "
                UPDATE dbo.Users
                SET PasswordHash = ?
                WHERE UserID = ?
                AND UserRole = 'Manager'
                AND AccountStatus = 'Active'
                AND PasswordHash COLLATE Latin1_General_BIN2 = ?
            ", [
                $newHash,
                $userId,
                $account["PasswordHash"]
            ]);

            if ($update === false) {

                error_log(print_r(sqlsrv_errors(), true));

                $error = "Unable to update password.";

            } else {

                $affected = sqlsrv_rows_affected($update);

                sqlsrv_free_stmt($update);

                if ($affected === 1) {

                    session_regenerate_id(true);

                    $_SESSION["manager_settings_csrf"] =
                        bin2hex(random_bytes(32));

                    $_SESSION["manager_settings_success"] =
                        "Password changed successfully!";

                    session_write_close();

                    header("Location: settings.php");

                    exit;

                } else {

                    $error = "Password update could not be confirmed. Please try again.";

                }

            }

        }

    }

}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Settings | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.home-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    margin: 0 0 18px 12px;
    background: #1e293b;
    color: #a5b4fc;
    border: 1px solid #334155;
    border-radius: 8px;
    font-size: 18px;
    text-decoration: none;
    transition: all 0.3s ease;
}

.home-icon:hover {
    background: #6366f1;
    color: #ffffff;
    border-color: #818cf8;
    transform: translateY(-2px);
}

.home-icon:focus-visible {
    outline: 2px solid #818cf8;
    outline-offset: 3px;
}

.settings-layout {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 25px;
    margin-top: 25px;
    align-items: start;
}

.settings-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
}

.settings-panel h2 {
    color: white;
    font-size: 20px;
    margin-bottom: 12px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.password-field {
    margin-bottom: 22px;
}

.password-field label {
    display: block;
    color: #cbd5e1;
    font-size: 14px;
    margin-bottom: 10px;
}

.password-wrapper {
    position: relative;
}

.password-wrapper input {
    width: 100%;
    box-sizing: border-box;
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    color: white;
    padding: 14px 48px 14px 14px;
    font-size: 14px;
    font-family: inherit;
}

.password-wrapper input:focus {
    outline: none;
    border-color: #818cf8;
}

.password-toggle {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    padding: 5px;
}

.password-toggle:hover {
    color: #a5b4fc;
}

.password-field small {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.7;
    margin-top: 8px;
}

.password-match {
    font-size: 12px;
    margin-top: 10px;
    min-height: 16px;
}

.form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 25px;
}

.action-button {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 13px 20px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.action-button:hover {
    background: #4f46e5;
}

.secondary-button {
    background: #1e293b;
    border: 1px solid #475569;
}

.secondary-button:hover {
    background: #334155;
}

.success-message {
    background: #064e3b;
    border: 1px solid #059669;
    color: #a7f3d0;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    border: 1px solid #dc2626;
    color: #fecaca;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.security-notice {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    padding: 16px;
    color: #bfdbfe;
    font-size: 13px;
    line-height: 1.8;
    margin-top: 25px;
}

.account-summary {
    text-align: center;
}

.account-avatar {
    width: 80px;
    height: 80px;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: linear-gradient(
        135deg,
        #6366f1,
        #9333ea
    );
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 32px;
}

.account-summary h3 {
    color: white;
    font-size: 20px;
    margin-bottom: 10px;
    overflow-wrap: anywhere;
}

.account-role {
    color: #a5b4fc;
    font-size: 14px;
    margin-bottom: 15px;
}

.active-badge {
    display: inline-block;
    background: #064e3b;
    color: #6ee7b7;
    border-radius: 20px;
    padding: 8px 15px;
    font-size: 12px;
}

.account-details {
    text-align: left;
    border-top: 1px solid #334155;
    margin-top: 25px;
    padding-top: 20px;
}

.info-item {
    margin-bottom: 20px;
}

.info-item span {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 8px;
}

.info-item strong {
    color: #e2e8f0;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.security-tips {
    margin-top: 25px;
}

.security-tips h3 {
    color: #e2e8f0;
    font-size: 17px;
    margin-bottom: 18px;
}

.tip-item {
    display: flex;
    gap: 10px;
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 15px;
}

.tip-item i {
    color: #34d399;
    margin-top: 4px;
}

@media (max-width: 1100px) {

    .settings-layout {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 600px) {

    .settings-panel {
        padding: 16px;
    }

}

</style>

</head>

<body class="workspace-page">

<div class="client-layout">

<aside class="client-sidebar">

    <div class="sidebar-logo">

        <img src="../assets/images/innovexa-logo.png"
             alt="Innovexa Logo">

    </div>

    <div class="sidebar-menu">

        <a href="../index.php"
           class="home-icon"
           title="Back to Home"
           aria-label="Back to Home">

            <i class="fa-solid fa-house"></i>

        </a>

        <p class="sidebar-label">WORKSPACE</p>

        <a href="dashboard.php" class="sidebar-link">
            <i class="fa-solid fa-table-columns"></i>
            Dashboard
        </a>

        <a href="manage_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            Manage Projects
        </a>

        <a href="assignments.php" class="sidebar-link">
            <i class="fa-solid fa-user-check"></i>
            Project Assignments
        </a>

        <a href="manage_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-contract"></i>
            Manage Proposals
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-bars-progress"></i>
            Project Progress
        </a>

        <a href="freelancers.php" class="sidebar-link">
            <i class="fa-solid fa-users"></i>
            Freelancers
        </a>

        <a href="reports.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Reports
        </a>

        <p class="sidebar-label">ACCOUNT</p>

        <a href="profile.php" class="sidebar-link">
            <i class="fa-solid fa-user"></i>
            My Profile
        </a>

        <a href="settings.php" class="sidebar-link active">
            <i class="fa-solid fa-gear"></i>
            Settings
        </a>

        <form action="../auth/logout.php" method="POST">

            <button type="submit"
                    class="sidebar-link logout-link">

                <i class="fa-solid fa-right-from-bracket"></i>

                Sign Out

            </button>

        </form>

    </div>

    <div class="sidebar-footer">

        <p>INNOVEXA PLATFORM</p>

        <small>Manager Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Settings</h2>

        <p>Account / Security Settings</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user-tie"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Manager Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">

                ACCOUNT SECURITY

            </span>

            <h1>Account Settings</h1>

            <p>

                Manage your password and protect
                your Innovexa manager account.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-shield-halved"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message" role="status">

            <i class="fa-solid fa-circle-check"></i>

            <?= e($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message" role="alert">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <div class="settings-layout">

        <section class="settings-panel">

            <h2>

                <i class="fa-solid fa-lock"
                   style="color:#a5b4fc;"></i>

                Change Password

            </h2>

            <p class="panel-description">

                Enter your current password and choose
                a new secure password for your account.

            </p>

            <form method="POST"
                  action="settings.php"
                  id="passwordForm">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($csrfToken) ?>">

                <div class="password-field">

                    <label for="current_password">

                        Current Password *

                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="current_password"
                               name="current_password"
                               autocomplete="current-password"
                               placeholder="Enter current password"
                               required>

                        <button type="button"
                                class="password-toggle"
                                data-target="current_password"
                                aria-label="Show password">

                            <i class="fa-solid fa-eye"></i>

                        </button>

                    </div>

                </div>

                <div class="password-field">

                    <label for="new_password">

                        New Password *

                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="new_password"
                               name="new_password"
                               autocomplete="new-password"
                               minlength="8"
                               maxlength="72"
                               placeholder="Enter new password"
                               required>

                        <button type="button"
                                class="password-toggle"
                                data-target="new_password"
                                aria-label="Show password">

                            <i class="fa-solid fa-eye"></i>

                        </button>

                    </div>

                    <small>

                        Use at least 8 characters.
                        A longer, unique password is recommended.

                    </small>

                </div>

                <div class="password-field">

                    <label for="confirm_password">

                        Confirm New Password *

                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="confirm_password"
                               name="confirm_password"
                               autocomplete="new-password"
                               minlength="8"
                               maxlength="72"
                               placeholder="Confirm new password"
                               required>

                        <button type="button"
                                class="password-toggle"
                                data-target="confirm_password"
                                aria-label="Show password">

                            <i class="fa-solid fa-eye"></i>

                        </button>

                    </div>

                    <p class="password-match"
                       id="passwordMatch"
                       aria-live="polite">

                    </p>

                </div>

                <div class="form-actions">

                    <button type="submit"
                            class="action-button">

                        <i class="fa-solid fa-shield-halved"></i>

                        Update Password

                    </button>

                    <button type="reset"
                            class="action-button secondary-button">

                        <i class="fa-solid fa-rotate-left"></i>

                        Reset

                    </button>

                </div>

            </form>

            <div class="security-notice">

                <i class="fa-solid fa-circle-info"></i>

                Your password is securely hashed before
                being stored in the database.
                Your current password must be verified
                before any changes are accepted.

            </div>

        </section>

        <div>

            <section class="settings-panel account-summary">

                <div class="account-avatar">

                    <i class="fa-solid fa-user-tie"></i>

                </div>

                <h3><?= e($account["FullName"]) ?></h3>

                <p class="account-role">

                    Platform Manager

                </p>

                <span class="active-badge">

                    <i class="fa-solid fa-circle-check"></i>

                    Active Account

                </span>

                <div class="account-details">

                    <div class="info-item">

                        <span>Account ID</span>

                        <strong>

                            #<?= (int)$account["UserID"] ?>

                        </strong>

                    </div>

                    <div class="info-item">

                        <span>Email Address</span>

                        <strong>

                            <?= e($account["Email"]) ?>

                        </strong>

                    </div>

                    <div class="info-item">

                        <span>Account Role</span>

                        <strong>

                            <?= e($account["UserRole"]) ?>

                        </strong>

                    </div>

                </div>

                <a href="profile.php"
                   class="action-button secondary-button">

                    <i class="fa-solid fa-user-pen"></i>

                    Edit Profile

                </a>

            </section>

            <section class="settings-panel security-tips">

                <h3>

                    <i class="fa-solid fa-shield-halved"
                       style="color:#a5b4fc;"></i>

                    Security Tips

                </h3>

                <div class="tip-item">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>

                        Use a strong and unique password.

                    </span>

                </div>

                <div class="tip-item">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>

                        Never share your account password.

                    </span>

                </div>

                <div class="tip-item">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>

                        Avoid reusing passwords from other websites.

                    </span>

                </div>

                <div class="tip-item">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>

                        Sign out when using shared computers.

                    </span>

                </div>

            </section>

        </div>

    </div>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?= date("Y") ?>

        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

<script>

const newPassword =
    document.getElementById("new_password");

const confirmPassword =
    document.getElementById("confirm_password");

const passwordMatch =
    document.getElementById("passwordMatch");

function checkPasswords() {

    if (confirmPassword.value === "") {

        passwordMatch.textContent = "";

        confirmPassword.setCustomValidity("");

        return;

    }

    if (newPassword.value === confirmPassword.value) {

        passwordMatch.textContent = "Passwords match.";

        passwordMatch.style.color = "#34d399";

        confirmPassword.setCustomValidity("");

    } else {

        passwordMatch.textContent = "Passwords do not match.";

        passwordMatch.style.color = "#f87171";

        confirmPassword.setCustomValidity(
            "Passwords do not match."
        );

    }

}

newPassword.addEventListener(
    "input",
    checkPasswords
);

confirmPassword.addEventListener(
    "input",
    checkPasswords
);

document.querySelectorAll(".password-toggle")
    .forEach(function(button) {

        button.addEventListener("click", function() {

            const field = document.getElementById(
                button.dataset.target
            );

            const showing = field.type === "password";

            field.type = showing ? "text" : "password";

            button.innerHTML = showing

                ? '<i class="fa-solid fa-eye-slash"></i>'

                : '<i class="fa-solid fa-eye"></i>';

            button.setAttribute(
                "aria-label",
                showing ? "Hide password" : "Show password"
            );

        });

    });

document.getElementById("passwordForm")
    .addEventListener("reset", function() {

        passwordMatch.textContent = "";

        confirmPassword.setCustomValidity("");

        document.querySelectorAll(".password-toggle")
            .forEach(function(button) {

                const field = document.getElementById(
                    button.dataset.target
                );

                field.type = "password";

                button.innerHTML =
                    '<i class="fa-solid fa-eye"></i>';

                button.setAttribute(
                    "aria-label",
                    "Show password"
                );

            });

    });

</script>

</body>

</html>