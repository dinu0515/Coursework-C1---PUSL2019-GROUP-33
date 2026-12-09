<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];

$error = "";

$success = $_SESSION["admin_settings_success"] ?? "";

unset($_SESSION["admin_settings_success"]);

if (empty($_SESSION["admin_settings_csrf"])) {

    $_SESSION["admin_settings_csrf"] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION["admin_settings_csrf"];

$sql = "
    SELECT
        UserID,
        FullName,
        Email,
        PasswordHash,
        UserRole,
        AccountStatus
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Admin'
    AND AccountStatus = 'Active'
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));

    http_response_code(500);

    exit("Unable to retrieve account information.");

}

$account = sqlsrv_fetch_array(
    $stmt,
    SQLSRV_FETCH_ASSOC
);

sqlsrv_free_stmt($stmt);

if (!$account) {

    http_response_code(403);

    exit("Administrator access denied.");

}

$fullName = $account["FullName"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $currentPassword =
        (string)($_POST["current_password"] ?? "");

    $newPassword =
        (string)($_POST["new_password"] ?? "");

    $confirmPassword =
        (string)($_POST["confirm_password"] ?? "");

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (
        $currentPassword === "" ||
        $newPassword === "" ||
        $confirmPassword === ""
    ) {

        $error = "Please complete all password fields.";

    } elseif (!password_verify(
        $currentPassword,
        $account["PasswordHash"]
    )) {

        $error = "Current password is incorrect.";

    } elseif (
        strlen($newPassword) < 8 ||
        strlen($newPassword) > 72 ||
        strpos($newPassword, "\0") !== false
    ) {

        $error = "New password must contain 8 to 72 bytes and no null characters.";

    } elseif ($newPassword !== $confirmPassword) {

        $error = "New passwords do not match.";

    } elseif (password_verify(
        $newPassword,
        $account["PasswordHash"]
    )) {

        $error = "New password must be different from the current password.";

    } else {

        try {

            $newHash = password_hash(
                $newPassword,
                PASSWORD_BCRYPT
            );

            if ($newHash === false) {

                throw new RuntimeException(
                    "Password hashing failed."
                );

            }

            $updateSql = "
                UPDATE dbo.Users
                SET PasswordHash = ?
                WHERE UserID = ?
                AND UserRole = 'Admin'
                AND AccountStatus = 'Active'
                AND PasswordHash COLLATE Latin1_General_BIN2 = ?
            ";

            $updateStmt = sqlsrv_query(
                $conn,
                $updateSql,
                [
                    $newHash,
                    $userId,
                    $account["PasswordHash"]
                ]
            );

            if ($updateStmt === false) {

                error_log(print_r(sqlsrv_errors(), true));

                throw new RuntimeException(
                    "Password update failed."
                );

            }

            $affectedRows =
                sqlsrv_rows_affected($updateStmt);

            sqlsrv_free_stmt($updateStmt);

            if ($affectedRows !== 1) {

                throw new RuntimeException(
                    "Account update unavailable."
                );

            }

            session_regenerate_id(true);

            unset($_SESSION["admin_settings_csrf"]);

            $_SESSION["admin_settings_success"] =
                "Password changed successfully!";

            sqlsrv_close($conn);

            header("Location: settings.php");

            exit;

        } catch (Throwable $ex) {

            error_log($ex->getMessage());

            $error = "Unable to change password. Please try again.";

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

<title>Account Settings | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.settings-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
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

.panel-heading {
    color: #ffffff;
    font-size: 21px;
    margin-bottom: 10px;
}

.panel-heading i {
    color: #818cf8;
    margin-right: 8px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.form-group {
    margin-bottom: 24px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-size: 14px;
    font-weight: 600;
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
    padding: 14px 48px 14px 14px;
    color: white;
    font-size: 14px;
    font-family: inherit;
}

.password-wrapper input:focus {
    outline: none;
    border-color: #818cf8;
}

.toggle-password {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    font-size: 16px;
}

.toggle-password:hover {
    color: #c7d2fe;
}

.field-note {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.6;
    margin-top: 9px;
}

.password-guidelines {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 25px;
}

.password-guidelines h4 {
    color: #e2e8f0;
    margin-bottom: 15px;
}

.guideline-item {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #94a3b8;
    font-size: 13px;
    margin-bottom: 12px;
    line-height: 1.5;
}

.guideline-item:last-child {
    margin-bottom: 0;
}

.guideline-item i {
    color: #818cf8;
}

.form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.primary-button {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 14px 22px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.primary-button:hover {
    background: #4f46e5;
}

.secondary-button {
    background: #1e293b;
    border: 1px solid #475569;
}

.secondary-button:hover {
    background: #334155;
}

.account-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(
        135deg,
        #6366f1,
        #9333ea
    );
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    margin: 0 auto 20px;
}

.account-summary {
    text-align: center;
}

.account-summary h2 {
    color: white;
    font-size: 20px;
    overflow-wrap: anywhere;
}

.account-summary p {
    color: #a5b4fc;
    font-size: 14px;
    margin-top: 10px;
}

.account-badge {
    display: inline-block;
    background: #064e3b;
    color: #6ee7b7;
    border-radius: 20px;
    padding: 8px 15px;
    font-size: 12px;
    font-weight: 600;
    margin-top: 15px;
}

.account-information {
    text-align: left;
    margin-top: 25px;
}

.information-row {
    padding: 16px 0;
    border-bottom: 1px solid #334155;
}

.information-row:last-child {
    border-bottom: none;
}

.information-row span {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 8px;
}

.information-row strong {
    color: #e2e8f0;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.security-notice {
    background: #172554;
    border: 1px solid #1e40af;
    color: #bfdbfe;
    border-radius: 10px;
    padding: 17px;
    margin-top: 25px;
    font-size: 13px;
    line-height: 1.8;
}

.success-message {
    background: #064e3b;
    color: #a7f3d0;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.match-message {
    font-size: 12px;
    margin-top: 10px;
    display: block;
}

@media (max-width: 1000px) {

    .settings-grid {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 600px) {

    .settings-panel {
        padding: 18px;
    }

}

</style>

</head>

<body class="workspace-page">

<div class="client-layout">

<aside class="client-sidebar">

    <div class="sidebar-logo">

        <img src="../assets/images/innovexa-logo.png"
             alt="Innovexa">

    </div>

    <div class="sidebar-menu">

        <p class="sidebar-label">WORKSPACE</p>

        <a href="dashboard.php" class="sidebar-link">
            <i class="fa-solid fa-table-columns"></i>
            Dashboard
        </a>

        <a href="manage_users.php" class="sidebar-link">
            <i class="fa-solid fa-users"></i>
            Manage Users
        </a>

        <a href="manage_users.php?role=Freelancer"
           class="sidebar-link">
            <i class="fa-solid fa-laptop-code"></i>
            Freelancers
        </a>

        <a href="manage_users.php?role=Client"
           class="sidebar-link">
            <i class="fa-solid fa-building"></i>
            Clients
        </a>

        <a href="manage_users.php?role=Manager"
           class="sidebar-link">
            <i class="fa-solid fa-user-tie"></i>
            Managers
        </a>

        <a href="complaints.php" class="sidebar-link">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Complaints
        </a>

        <a href="reports.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Reports
        </a>

        <a href="activity_logs.php" class="sidebar-link">
            <i class="fa-solid fa-clock-rotate-left"></i>
            Activity Logs
        </a>

        <p class="sidebar-label">ACCOUNT</p>

        <a href="profile.php" class="sidebar-link">
            <i class="fa-solid fa-user"></i>
            My Profile
        </a>

        <a href="settings.php"
           class="sidebar-link active">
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

        <small>Administrator Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Account Settings</h2>

        <p>Account / Security Settings</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user-shield"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Administrator Account</p>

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

                Manage your administrator password
                and protect your platform account.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-shield-halved"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message">

            <i class="fa-solid fa-circle-check"></i>

            <?= e($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <div class="settings-grid">

        <section class="settings-panel">

            <h2 class="panel-heading">

                <i class="fa-solid fa-key"></i>

                Change Password

            </h2>

            <p class="panel-description">

                Enter your current password and choose
                a new password to secure your account.

            </p>

            <form method="POST" id="passwordForm">

                <input type="hidden"
                       name="csrf"
                       value="<?= e($csrf) ?>">

                <div class="form-group">

                    <label for="currentPassword">

                        Current Password *

                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="currentPassword"
                               name="current_password"
                               autocomplete="current-password"
                               placeholder="Enter current password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="currentPassword"
                                aria-label="Show password">

                            <i class="fa-solid fa-eye"></i>

                        </button>

                    </div>

                </div>

                <div class="form-group">

                    <label for="newPassword">

                        New Password *

                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="newPassword"
                               name="new_password"
                               autocomplete="new-password"
                               minlength="8"
                               maxlength="72"
                               placeholder="Enter new password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="newPassword"
                                aria-label="Show password">

                            <i class="fa-solid fa-eye"></i>

                        </button>

                    </div>

                    <small class="field-note">

                        Use a unique password with at least
                        8 characters. A longer password is recommended.

                    </small>

                </div>

                <div class="form-group">

                    <label for="confirmPassword">

                        Confirm New Password *

                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               id="confirmPassword"
                               name="confirm_password"
                               autocomplete="new-password"
                               minlength="8"
                               maxlength="72"
                               placeholder="Confirm new password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="confirmPassword"
                                aria-label="Show password">

                            <i class="fa-solid fa-eye"></i>

                        </button>

                    </div>

                    <span class="match-message"
                          id="matchMessage"
                          aria-live="polite">

                    </span>

                </div>

                <div class="password-guidelines">

                    <h4>

                        <i class="fa-solid fa-shield-halved"></i>

                        Password Guidelines

                    </h4>

                    <div class="guideline-item">

                        <i class="fa-solid fa-circle-check"></i>

                        Use a long and unique password.

                    </div>

                    <div class="guideline-item">

                        <i class="fa-solid fa-circle-check"></i>

                        Consider using a memorable passphrase.

                    </div>

                    <div class="guideline-item">

                        <i class="fa-solid fa-circle-check"></i>

                        Avoid reusing passwords from other accounts.

                    </div>

                    <div class="guideline-item">

                        <i class="fa-solid fa-circle-check"></i>

                        Never share your administrator password.

                    </div>

                </div>

                <div class="form-actions">

                    <button type="submit"
                            class="primary-button">

                        <i class="fa-solid fa-lock"></i>

                        Update Password

                    </button>

                    <a href="settings.php"
                       class="primary-button secondary-button">

                        <i class="fa-solid fa-arrows-rotate"></i>

                        Reset

                    </a>

                </div>

            </form>

        </section>

        <section class="settings-panel account-summary">

            <div class="account-avatar">

                <i class="fa-solid fa-user-shield"></i>

            </div>

            <h2><?= e($account["FullName"]) ?></h2>

            <p>Platform Administrator</p>

            <span class="account-badge">

                <i class="fa-solid fa-circle-check"></i>

                <?= e($account["AccountStatus"]) ?> Account

            </span>

            <div class="account-information">

                <div class="information-row">

                    <span>User ID</span>

                    <strong>

                        #<?= (int)$account["UserID"] ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Email Address</span>

                    <strong>

                        <?= e($account["Email"]) ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Account Role</span>

                    <strong>

                        <?= e($account["UserRole"]) ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Password Protection</span>

                    <strong>

                        <i class="fa-solid fa-lock"></i>

                        Password Hashing

                    </strong>

                </div>

            </div>

            <a href="profile.php"
               class="primary-button secondary-button">

                <i class="fa-solid fa-user-pen"></i>

                Edit Profile

            </a>

        </section>

    </div>

    <div class="security-notice">

        <i class="fa-solid fa-shield-halved"></i>

        Your new password is securely hashed before
        being stored in the database. Your current
        password must be verified before any password
        changes are accepted.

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

document.querySelectorAll(".toggle-password")
    .forEach(function(button) {

        button.addEventListener("click", function() {

            const input = document.getElementById(
                button.dataset.target
            );

            const icon = button.querySelector("i");

            const showPassword =
                input.type === "password";

            input.type =
                showPassword ? "text" : "password";

            icon.classList.toggle(
                "fa-eye",
                !showPassword
            );

            icon.classList.toggle(
                "fa-eye-slash",
                showPassword
            );

            button.setAttribute(
                "aria-label",
                showPassword
                    ? "Hide password"
                    : "Show password"
            );

        });

    });

const newPassword =
    document.getElementById("newPassword");

const confirmPassword =
    document.getElementById("confirmPassword");

const matchMessage =
    document.getElementById("matchMessage");

function validatePasswords() {

    const byteLength =
        new TextEncoder().encode(newPassword.value).length;

    newPassword.setCustomValidity(
        newPassword.value !== "" &&
        (byteLength < 8 || byteLength > 72)
            ? "Password must contain 8 to 72 bytes."
            : ""
    );

    if (confirmPassword.value === "") {

        matchMessage.textContent = "";

        confirmPassword.setCustomValidity("");

        return;

    }

    if (newPassword.value === confirmPassword.value) {

        matchMessage.textContent =
            "Passwords match.";

        matchMessage.style.color = "#34d399";

        confirmPassword.setCustomValidity("");

    } else {

        matchMessage.textContent =
            "Passwords do not match.";

        matchMessage.style.color = "#f87171";

        confirmPassword.setCustomValidity(
            "Passwords do not match."
        );

    }

}

newPassword.addEventListener(
    "input",
    validatePasswords
);

confirmPassword.addEventListener(
    "input",
    validatePasswords
);

</script>

</body>

</html>