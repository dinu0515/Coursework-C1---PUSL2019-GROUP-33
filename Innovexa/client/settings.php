<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$error = "";
$success = $_SESSION["settings_success"] ?? "";

unset($_SESSION["settings_success"]);

if (empty($_SESSION["settings_csrf"])) {
    $_SESSION["settings_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $currentPassword = (string)($_POST["current_password"] ?? "");
    $newPassword = (string)($_POST["new_password"] ?? "");
    $confirmPassword = (string)($_POST["confirm_password"] ?? "");

    if (!hash_equals(
        $_SESSION["settings_csrf"],
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (
        $currentPassword === "" ||
        $newPassword === "" ||
        $confirmPassword === ""
    ) {

        $error = "All password fields are required.";

    } elseif (
        strlen($newPassword) < 8 ||
        strlen($newPassword) > 72 ||
        strpos($newPassword, "\0") !== false
    ) {

        $error = "Password must contain between 8 and 72 bytes.";

    } elseif ($newPassword !== $confirmPassword) {

        $error = "New passwords do not match.";

    } elseif ($currentPassword === $newPassword) {

        $error = "New password must be different from your current password.";

    } else {

        $stmt = sqlsrv_query($conn, "
            SELECT PasswordHash
            FROM dbo.Users
            WHERE UserID = ?
            AND UserRole = 'Client'
            AND AccountStatus = 'Active'
        ", [$userId]);

        if ($stmt === false) {

            error_log(print_r(sqlsrv_errors(), true));

            $error = "Unable to verify account information.";

        } else {

            $user = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (!$user) {

                $error = "Account unavailable.";

            } elseif (!password_verify(
                $currentPassword,
                $user["PasswordHash"]
            )) {

                $error = "Current password is incorrect.";

            } elseif (password_verify(
                $newPassword,
                $user["PasswordHash"]
            )) {

                $error = "Please choose a different password.";

            } else {

                $newHash = password_hash(
                    $newPassword,
                    PASSWORD_BCRYPT
                );

                if ($newHash === false) {

                    $error = "Unable to process new password.";

                } else {

                    $stmt = sqlsrv_query($conn, "
                        UPDATE dbo.Users
                        SET PasswordHash = ?
                        WHERE UserID = ?
                        AND UserRole = 'Client'
                        AND AccountStatus = 'Active'
                        AND PasswordHash COLLATE Latin1_General_BIN2 = ?
                    ", [
                        $newHash,
                        $userId,
                        $user["PasswordHash"]
                    ]);

                    if ($stmt === false) {

                        error_log(print_r(sqlsrv_errors(), true));

                        $error = "Unable to update password.";

                    } else {

                        $affected = sqlsrv_rows_affected($stmt);

                        sqlsrv_free_stmt($stmt);

                        if ($affected === 1) {

                            session_regenerate_id(true);

                            $_SESSION["settings_csrf"] =
                                bin2hex(random_bytes(32));

                            $_SESSION["settings_success"] =
                                "Password changed successfully!";

                            header("Location: settings.php");

                            exit;

                        } else {

                            $error = "Password could not be updated. Please try again.";

                        }

                    }

                }

            }

        }

    }

}

$account = [];

$stmt = sqlsrv_query($conn, "
    SELECT
        FullName,
        Email,
        UserRole,
        AccountStatus,
        CreatedAt
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Client'
    AND AccountStatus = 'Active'
", [$userId]);

if ($stmt !== false) {

    $account = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    ) ?: [];

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve account details.";

}

sqlsrv_close($conn);

$memberSince = "Not available";

if (
    isset($account["CreatedAt"]) &&
    $account["CreatedAt"] instanceof DateTimeInterface
) {

    $memberSince = $account["CreatedAt"]->format("d M Y");

}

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

.settings-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 28px;
    margin-top: 25px;
}

.settings-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.settings-description {
    color: #94a3b8;
    margin-bottom: 25px;
    line-height: 1.7;
}

.account-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 220px), 1fr)
    );
    gap: 18px;
}

.account-item {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
    overflow-wrap: anywhere;
}

.account-item span {
    color: #94a3b8;
    font-size: 13px;
}

.account-item h4 {
    color: white;
    margin-top: 10px;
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
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 15px 50px 15px 15px;
    box-sizing: border-box;
    font-size: 15px;
}

.password-wrapper input:focus {
    outline: none;
    border-color: #6366f1;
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
    font-size: 17px;
}

.password-hint {
    color: #94a3b8;
    font-size: 13px;
    margin-top: 10px;
}

.save-button {
    background: #6366f1;
    color: white;
    border: none;
    padding: 14px 25px;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
}

.save-button:hover {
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

.security-note {
    background: #0f172a;
    border-left: 4px solid #6366f1;
    padding: 20px;
    border-radius: 8px;
    margin-top: 25px;
}

.security-note h4 {
    color: #c7d2fe;
    margin-bottom: 12px;
}

.security-note ul {
    color: #94a3b8;
    padding-left: 20px;
    line-height: 2;
}

.active-status {
    color: #6ee7b7 !important;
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

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="create_project.php" class="sidebar-link">
            <i class="fa-solid fa-circle-plus"></i>
            Create Project
        </a>

        <a href="browse_freelancers.php" class="sidebar-link">
            <i class="fa-solid fa-users"></i>
            Browse Freelancers
        </a>

        <a href="manage_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            Manage Proposals
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="payments.php" class="sidebar-link">
            <i class="fa-solid fa-credit-card"></i>
            Payments
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-clock-rotate-left"></i>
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

        <small>Client Workspace</small>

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

            <strong><?php echo e($fullName); ?></strong>

            <p>Client Account</p>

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

                Manage your account security and
                update your login password.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-shield-halved"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message">

            <i class="fa-solid fa-circle-check"></i>

            <?php echo e($success); ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?php echo e($error); ?>

        </div>

    <?php endif; ?>

    <?php if (!empty($account)): ?>

    <section class="settings-panel">

        <h2>

            <i class="fa-solid fa-user-gear"></i>

            Account Information

        </h2>

        <p class="settings-description">

            Your current account details and status.

        </p>

        <div class="account-grid">

            <div class="account-item">

                <span>Full Name</span>

                <h4>

                    <?php echo e($account["FullName"]); ?>

                </h4>

            </div>

            <div class="account-item">

                <span>Email Address</span>

                <h4>

                    <?php echo e($account["Email"]); ?>

                </h4>

            </div>

            <div class="account-item">

                <span>Account Role</span>

                <h4>

                    <?php echo e($account["UserRole"]); ?>

                </h4>

            </div>

            <div class="account-item">

                <span>Account Status</span>

                <h4 class="active-status">

                    <?php echo e($account["AccountStatus"]); ?>

                </h4>

            </div>

            <div class="account-item">

                <span>Member Since</span>

                <h4>

                    <?php echo e($memberSince); ?>

                </h4>

            </div>

        </div>

    </section>

    <section class="settings-panel">

        <h2>

            <i class="fa-solid fa-lock"></i>

            Change Password

        </h2>

        <p class="settings-description">

            Keep your account secure by choosing
            a strong and unique password.

        </p>

        <form method="POST" id="passwordForm">

            <input type="hidden"
                   name="csrf"
                   value="<?php echo e($_SESSION["settings_csrf"]); ?>">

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
                            aria-label="Show password"
                            onclick="togglePassword('current_password', this)">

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
                           autocomplete="new-password"
                           placeholder="Enter new password"
                           minlength="8"
                           maxlength="72"
                           required>

                    <button type="button"
                            class="toggle-password"
                            aria-label="Show password"
                            onclick="togglePassword('new_password', this)">

                        <i class="fa-solid fa-eye"></i>

                    </button>

                </div>

                <p class="password-hint">

                    Use at least 8 characters.
                    A longer unique password is recommended.

                </p>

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
                           minlength="8"
                           maxlength="72"
                           required>

                    <button type="button"
                            class="toggle-password"
                            aria-label="Show password"
                            onclick="togglePassword('confirm_password', this)">

                        <i class="fa-solid fa-eye"></i>

                    </button>

                </div>

            </div>

            <button type="submit" class="save-button">

                <i class="fa-solid fa-shield-halved"></i>

                Update Password

            </button>

        </form>

        <div class="security-note">

            <h4>

                <i class="fa-solid fa-circle-info"></i>

                Account Security Tips

            </h4>

            <ul>

                <li>Use a strong and unique password.</li>

                <li>Never share your login credentials.</li>

                <li>Avoid reusing passwords from other websites.</li>

                <li>Sign out when using shared computers.</li>

            </ul>

        </div>

    </section>

    <?php endif; ?>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?php echo date("Y"); ?>

        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

<script>

function togglePassword(id, button) {

    const input = document.getElementById(id);

    const icon = button.querySelector("i");

    if (input.type === "password") {

        input.type = "text";

        icon.classList.remove("fa-eye");

        icon.classList.add("fa-eye-slash");

        button.setAttribute("aria-label", "Hide password");

    } else {

        input.type = "password";

        icon.classList.remove("fa-eye-slash");

        icon.classList.add("fa-eye");

        button.setAttribute("aria-label", "Show password");

    }

}

const passwordForm =
    document.getElementById("passwordForm");

if (passwordForm) {

    passwordForm.addEventListener("submit", function(event) {

        const newPassword =
            document.getElementById("new_password").value;

        const confirmPassword =
            document.getElementById("confirm_password").value;

        if (newPassword !== confirmPassword) {

            event.preventDefault();

            alert("New passwords do not match.");

            return;

        }

        if (!confirm("Are you sure you want to change your password?")) {

            event.preventDefault();

        }

    });

}

</script>

</body>

</html>