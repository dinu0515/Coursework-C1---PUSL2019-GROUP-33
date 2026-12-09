<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$error = "";
$success = $_SESSION["settings_success"] ?? "";

unset($_SESSION["settings_success"]);

if (empty($_SESSION["settings_csrf"])) {
    $_SESSION["settings_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["settings_csrf"];

$sql = "
    SELECT
        UserID,
        FullName,
        Email,
        PasswordHash,
        UserRole,
        AccountStatus,
        CreatedAt
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Freelancer'
    AND AccountStatus = 'Active'
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

$account = null;

if ($stmt !== false) {

    $account = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    );

    sqlsrv_free_stmt($stmt);

}

if (!$account) {
    $error = "Unable to retrieve account information.";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    $account
) {

    $currentPassword = (string)(
        $_POST["current_password"] ?? ""
    );

    $newPassword = (string)(
        $_POST["new_password"] ?? ""
    );

    $confirmPassword = (string)(
        $_POST["confirm_password"] ?? ""
    );

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh the page.";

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

        $error = "Password must contain between 8 and 72 bytes and no null characters.";

    } elseif ($newPassword !== $confirmPassword) {

        $error = "New passwords do not match.";

    } elseif (
        password_verify(
            $newPassword,
            $account["PasswordHash"]
        )
    ) {

        $error = "New password must be different from your current password.";

    } else {

        try {

            $newHash = password_hash(
                $newPassword,
                PASSWORD_BCRYPT
            );

            $updateSql = "
                UPDATE dbo.Users
                SET PasswordHash = ?
                WHERE UserID = ?
                AND UserRole = 'Freelancer'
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

            $affectedRows = sqlsrv_rows_affected(
                $updateStmt
            );

            sqlsrv_free_stmt($updateStmt);

            if ($affectedRows !== 1) {

                throw new RuntimeException(
                    "Account information changed."
                );

            }

            session_regenerate_id(true);

            $_SESSION["settings_csrf"] =
                bin2hex(random_bytes(32));

            $_SESSION["settings_success"] =
                "Password changed successfully!";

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

<title>Settings | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.settings-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.settings-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.settings-panel h2 i {
    color: #818cf8;
    margin-right: 8px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.account-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 240px), 1fr)
    );
    gap: 20px;
}

.account-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
}

.account-card p {
    color: #94a3b8;
    font-size: 13px;
    margin-bottom: 10px;
}

.account-card strong {
    color: #e2e8f0;
    overflow-wrap: anywhere;
}

.active-status {
    color: #34d399 !important;
}

.form-group {
    margin-bottom: 24px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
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
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 15px 48px 15px 15px;
    font-size: 14px;
}

.password-wrapper input:focus {
    outline: none;
    border-color: #818cf8;
}

.toggle-password {
    position: absolute;
    right: 15px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    font-size: 16px;
}

.toggle-password:hover {
    color: white;
}

.password-form {
    max-width: 700px;
}

.field-help {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-top: 8px;
    line-height: 1.6;
}

.primary-button {
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 14px 24px;
    cursor: pointer;
    font-weight: 600;
}

.primary-button:hover {
    background: #4f46e5;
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

.security-tips {
    display: grid;
    gap: 15px;
}

.security-tip {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    background: #0f172a;
    border: 1px solid #334155;
    padding: 18px;
    border-radius: 10px;
}

.security-tip i {
    color: #34d399;
    font-size: 18px;
    margin-top: 3px;
}

.security-tip h4 {
    color: #e2e8f0;
    margin-bottom: 6px;
}

.security-tip p {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
}

.security-notice {
    background: #172554;
    border: 1px solid #1e40af;
    color: #bfdbfe;
    padding: 18px;
    border-radius: 10px;
    margin-top: 25px;
    font-size: 14px;
    line-height: 1.7;
}

.password-match {
    display: block;
    font-size: 12px;
    margin-top: 8px;
}

@media (max-width: 768px) {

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

        <a href="browse_projects.php" class="sidebar-link">
            <i class="fa-solid fa-magnifying-glass"></i>
            Browse Projects
        </a>

        <a href="my_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            My Proposals
        </a>

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="my_skills.php" class="sidebar-link">
            <i class="fa-solid fa-code"></i>
            My Skills
        </a>

        <a href="my_services.php" class="sidebar-link">
            <i class="fa-solid fa-briefcase"></i>
            My Services
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-wallet"></i>
            Payment History
        </a>

        <a href="reviews.php" class="sidebar-link">
            <i class="fa-solid fa-star"></i>
            Reviews &amp; Ratings
        </a>

        <a href="submit_complaint.php" class="sidebar-link">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Submit Complaint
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

        <small>Freelancer Workspace</small>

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

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Freelancer Account</p>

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

                Manage your account security
                and update your password.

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

    <?php if ($account): ?>

    <section class="settings-panel">

        <h2>

            <i class="fa-solid fa-user-shield"></i>

            Account Information

        </h2>

        <p class="panel-description">

            View your registered account details.

        </p>

        <div class="account-grid">

            <div class="account-card">

                <p>Full Name</p>

                <strong>

                    <?= e($account["FullName"]) ?>

                </strong>

            </div>

            <div class="account-card">

                <p>Email Address</p>

                <strong>

                    <?= e($account["Email"]) ?>

                </strong>

            </div>

            <div class="account-card">

                <p>Account Role</p>

                <strong>Freelancer</strong>

            </div>

            <div class="account-card">

                <p>Account Status</p>

                <strong class="active-status">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= e($account["AccountStatus"]) ?>

                </strong>

            </div>

        </div>

    </section>

    <section class="settings-panel">

        <h2>

            <i class="fa-solid fa-lock"></i>

            Change Password

        </h2>

        <p class="panel-description">

            Enter your current password and choose
            a new password to secure your account.

        </p>

        <form method="POST"
              class="password-form"
              id="passwordForm">

            <input type="hidden"
                   name="csrf"
                   value="<?= e($csrf) ?>">

            <div class="form-group">

                <label for="current_password">

                    Current Password

                </label>

                <div class="password-wrapper">

                    <input type="password"
                           name="current_password"
                           id="current_password"
                           autocomplete="current-password"
                           placeholder="Enter current password"
                           required>

                    <button type="button"
                            class="toggle-password"
                            data-target="current_password"
                            aria-label="Show password">

                        <i class="fa-solid fa-eye"></i>

                    </button>

                </div>

            </div>

            <div class="form-group">

                <label for="new_password">

                    New Password

                </label>

                <div class="password-wrapper">

                    <input type="password"
                           name="new_password"
                           id="new_password"
                           minlength="8"
                           maxlength="72"
                           autocomplete="new-password"
                           placeholder="Enter new password"
                           required>

                    <button type="button"
                            class="toggle-password"
                            data-target="new_password"
                            aria-label="Show password">

                        <i class="fa-solid fa-eye"></i>

                    </button>

                </div>

                <small class="field-help">

                    Use at least 8 characters.
                    A longer, unique password is recommended.

                </small>

            </div>

            <div class="form-group">

                <label for="confirm_password">

                    Confirm New Password

                </label>

                <div class="password-wrapper">

                    <input type="password"
                           name="confirm_password"
                           id="confirm_password"
                           autocomplete="new-password"
                           placeholder="Confirm new password"
                           required>

                    <button type="button"
                            class="toggle-password"
                            data-target="confirm_password"
                            aria-label="Show password">

                        <i class="fa-solid fa-eye"></i>

                    </button>

                </div>

                <span class="password-match"
                      id="passwordMatch">

                </span>

            </div>

            <button type="submit"
                    class="primary-button">

                <i class="fa-solid fa-key"></i>

                Update Password

            </button>

        </form>

    </section>

    <section class="settings-panel">

        <h2>

            <i class="fa-solid fa-shield-halved"></i>

            Security Recommendations

        </h2>

        <p class="panel-description">

            Follow these recommendations to help
            protect your Innovexa account.

        </p>

        <div class="security-tips">

            <div class="security-tip">

                <i class="fa-solid fa-circle-check"></i>

                <div>

                    <h4>Use a Strong Password</h4>

                    <p>

                        Choose a long and unique password
                        that is difficult to guess.

                    </p>

                </div>

            </div>

            <div class="security-tip">

                <i class="fa-solid fa-circle-check"></i>

                <div>

                    <h4>Protect Your Credentials</h4>

                    <p>

                        Never share your account password
                        with other users.

                    </p>

                </div>

            </div>

            <div class="security-tip">

                <i class="fa-solid fa-circle-check"></i>

                <div>

                    <h4>Sign Out on Shared Devices</h4>

                    <p>

                        Always sign out after using
                        Innovexa on a shared computer.

                    </p>

                </div>

            </div>

        </div>

    </section>

    <div class="security-notice">

        <i class="fa-solid fa-circle-info"></i>

        Passwords are securely hashed before being
        stored in the database. Your current password
        is required to authorize password changes.

    </div>

    <?php endif; ?>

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

document.querySelectorAll(
    ".toggle-password"
).forEach(function(button) {

    button.addEventListener("click", function() {

        const input = document.getElementById(
            button.dataset.target
        );

        const icon = button.querySelector("i");

        const visible = input.type === "password";

        input.type = visible ? "text" : "password";

        icon.classList.toggle("fa-eye", !visible);

        icon.classList.toggle("fa-eye-slash", visible);

        button.setAttribute(
            "aria-label",
            visible ? "Hide password" : "Show password"
        );

    });

});

const newPassword =
    document.getElementById("new_password");

const confirmPassword =
    document.getElementById("confirm_password");

const passwordMatch =
    document.getElementById("passwordMatch");

function validatePasswords() {

    if (!newPassword || !confirmPassword) {
        return;
    }

    const bytes = new TextEncoder().encode(
        newPassword.value
    ).length;

    newPassword.setCustomValidity(
        bytes > 72
            ? "Password must not exceed 72 bytes."
            : ""
    );

    if (confirmPassword.value === "") {

        passwordMatch.textContent = "";

        confirmPassword.setCustomValidity("");

        return;

    }

    const matches =
        newPassword.value === confirmPassword.value;

    passwordMatch.textContent = matches

        ? "Passwords match."

        : "Passwords do not match.";

    passwordMatch.style.color = matches

        ? "#34d399"

        : "#f87171";

    confirmPassword.setCustomValidity(
        matches ? "" : "Passwords do not match."
    );

}

if (newPassword && confirmPassword) {

    newPassword.addEventListener(
        "input",
        validatePasswords
    );

    confirmPassword.addEventListener(
        "input",
        validatePasswords
    );

}

</script>

</body>

</html>