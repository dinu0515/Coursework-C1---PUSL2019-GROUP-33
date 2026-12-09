<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];

if (empty($_SESSION["manager_profile_csrf"])) {
    $_SESSION["manager_profile_csrf"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["manager_profile_csrf"];

$error = "";

$success = $_SESSION["profile_success"] ?? "";

unset($_SESSION["profile_success"]);

$stmt = sqlsrv_query($conn, "
    SELECT
        UserID,
        FullName,
        Email,
        PhoneNumber,
        UserRole,
        AccountStatus,
        CreatedAt
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Manager'
    AND AccountStatus = 'Active'
", [$userId]);

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));

    http_response_code(500);

    exit("Unable to retrieve manager profile.");

}

$profile = sqlsrv_fetch_array(
    $stmt,
    SQLSRV_FETCH_ASSOC
);

sqlsrv_free_stmt($stmt);

if (!$profile) {

    http_response_code(403);

    exit("Manager access denied.");

}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = $_POST["csrf_token"] ?? "";

    $fullName = trim($_POST["full_name"] ?? "");

    $phone = trim($_POST["phone"] ?? "");

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (
        $fullName === "" ||
        strlen($fullName) > 100
    ) {

        $error = "Please enter a valid full name.";

    } elseif (
        strlen($phone) > 20 ||
        (
            $phone !== "" &&
            !preg_match('/^[0-9+() -]+$/', $phone)
        )
    ) {

        $error = "Please enter a valid phone number.";

    } else {

        $update = sqlsrv_query($conn, "
            UPDATE dbo.Users
            SET
                FullName = ?,
                PhoneNumber = ?
            WHERE UserID = ?
            AND UserRole = 'Manager'
            AND AccountStatus = 'Active'
        ", [
            $fullName,
            $phone === "" ? null : $phone,
            $userId
        ]);

        if ($update === false) {

            error_log(print_r(sqlsrv_errors(), true));

            $error = "Unable to update profile.";

        } else {

            $affected = sqlsrv_rows_affected($update);

            sqlsrv_free_stmt($update);

            if ($affected === 1) {

                $_SESSION["full_name"] = $fullName;

                $_SESSION["profile_success"] =
                    "Profile updated successfully!";

                session_write_close();

                header("Location: profile.php");

                exit;

            } else {

                $error = "Profile update could not be confirmed.";

            }

        }

    }

}

$fullName = $profile["FullName"];

$createdAt = $profile["CreatedAt"] instanceof DateTimeInterface

    ? $profile["CreatedAt"]->format("d M Y")

    : ($profile["CreatedAt"] ?? "Not available");

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>My Profile | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.profile-layout {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 25px;
    margin-top: 25px;
    align-items: start;
}

.profile-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
}

.profile-summary {
    text-align: center;
}

.profile-avatar {
    width: 100px;
    height: 100px;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: linear-gradient(
        135deg,
        #6366f1,
        #9333ea
    );
    display: flex;
    justify-content: center;
    align-items: center;
    color: white;
    font-size: 40px;
}

.profile-summary h2 {
    color: white;
    font-size: 22px;
    margin-bottom: 10px;
    overflow-wrap: anywhere;
}

.profile-role {
    color: #a5b4fc;
    font-size: 14px;
    margin-bottom: 20px;
}

.active-badge {
    display: inline-block;
    background: #064e3b;
    color: #6ee7b7;
    border-radius: 20px;
    padding: 8px 15px;
    font-size: 12px;
    font-weight: 600;
}

.account-info {
    text-align: left;
    border-top: 1px solid #334155;
    margin-top: 25px;
    padding-top: 15px;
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

.profile-panel h3 {
    color: white;
    font-size: 19px;
    margin-bottom: 12px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.profile-field label {
    display: block;
    color: #cbd5e1;
    font-size: 14px;
    margin-bottom: 10px;
}

.profile-field input {
    width: 100%;
    box-sizing: border-box;
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    color: white;
    padding: 13px;
    font-size: 14px;
    font-family: inherit;
}

.profile-field input:focus {
    outline: none;
    border-color: #818cf8;
}

.profile-field input[readonly] {
    background: #1e293b;
    color: #94a3b8;
    cursor: not-allowed;
}

.profile-field small {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.6;
    margin-top: 8px;
}

.form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 30px;
}

.action-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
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
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    border: 1px solid #dc2626;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.security-panel {
    margin-top: 25px;
}

.security-panel p {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 20px;
}

.security-icon {
    color: #a5b4fc;
    margin-right: 8px;
}

@media (max-width: 1100px) {

    .profile-layout {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 600px) {

    .form-grid {
        grid-template-columns: 1fr;
    }

    .profile-panel {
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

        <a href="profile.php" class="sidebar-link active">
            <i class="fa-solid fa-user"></i>
            My Profile
        </a>

        <a href="settings.php" class="sidebar-link">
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

        <h2>My Profile</h2>

        <p>Account / Personal Information</p>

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

                ACCOUNT MANAGEMENT

            </span>

            <h1>My Profile</h1>

            <p>

                View and manage your personal information
                and manager account details.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-user-tie"></i>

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

    <div class="profile-layout">

        <section class="profile-panel profile-summary">

            <div class="profile-avatar">

                <i class="fa-solid fa-user-tie"></i>

            </div>

            <h2><?= e($profile["FullName"]) ?></h2>

            <p class="profile-role">

                Platform Manager

            </p>

            <span class="active-badge">

                <i class="fa-solid fa-circle-check"></i>

                <?= e($profile["AccountStatus"]) ?> Account

            </span>

            <div class="account-info">

                <div class="info-item">

                    <span>

                        <i class="fa-solid fa-id-card"></i>

                        Manager User ID

                    </span>

                    <strong>

                        #<?= (int)$profile["UserID"] ?>

                    </strong>

                </div>

                <div class="info-item">

                    <span>

                        <i class="fa-solid fa-envelope"></i>

                        Email Address

                    </span>

                    <strong>

                        <?= e($profile["Email"]) ?>

                    </strong>

                </div>

                <div class="info-item">

                    <span>

                        <i class="fa-solid fa-phone"></i>

                        Phone Number

                    </span>

                    <strong>

                        <?= e(
                            $profile["PhoneNumber"]
                            ?: "Not provided"
                        ) ?>

                    </strong>

                </div>

                <div class="info-item">

                    <span>

                        <i class="fa-solid fa-calendar"></i>

                        Member Since

                    </span>

                    <strong>

                        <?= e($createdAt) ?>

                    </strong>

                </div>

            </div>

        </section>

        <div>

            <section class="profile-panel">

                <h3>

                    <i class="fa-solid fa-user-pen security-icon"></i>

                    Personal Information

                </h3>

                <p class="panel-description">

                    Update your personal information.
                    Account permissions are managed separately.

                </p>

                <form method="POST" action="profile.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <div class="form-grid">

                        <div class="profile-field">

                            <label for="full_name">

                                Full Name *

                            </label>

                            <input type="text"
                                   id="full_name"
                                   name="full_name"
                                   maxlength="100"
                                   value="<?= e($profile["FullName"]) ?>"
                                   required>

                        </div>

                        <div class="profile-field">

                            <label for="email">

                                Email Address

                            </label>

                            <input type="email"
                                   id="email"
                                   value="<?= e($profile["Email"]) ?>"
                                   readonly>

                            <small>

                                Email address cannot be changed here.

                            </small>

                        </div>

                        <div class="profile-field">

                            <label for="phone">

                                Phone Number

                            </label>

                            <input type="tel"
                                   id="phone"
                                   name="phone"
                                   maxlength="20"
                                   value="<?= e($profile["PhoneNumber"]) ?>"
                                   placeholder="Enter phone number">

                        </div>

                        <div class="profile-field">

                            <label for="role">

                                Account Role

                            </label>

                            <input type="text"
                                   id="role"
                                   value="<?= e($profile["UserRole"]) ?>"
                                   readonly>

                        </div>

                        <div class="profile-field">

                            <label for="account_status">

                                Account Status

                            </label>

                            <input type="text"
                                   id="account_status"
                                   value="<?= e($profile["AccountStatus"]) ?>"
                                   readonly>

                        </div>

                        <div class="profile-field">

                            <label for="created_at">

                                Registration Date

                            </label>

                            <input type="text"
                                   id="created_at"
                                   value="<?= e($createdAt) ?>"
                                   readonly>

                        </div>

                    </div>

                    <div class="form-actions">

                        <button type="submit"
                                class="action-button">

                            <i class="fa-solid fa-floppy-disk"></i>

                            Save Changes

                        </button>

                        <button type="reset"
                                class="action-button secondary-button">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </button>

                    </div>

                </form>

            </section>

            <section class="profile-panel security-panel">

                <h3>

                    <i class="fa-solid fa-shield-halved security-icon"></i>

                    Account Security

                </h3>

                <p>

                    Manage your account password and
                    keep your manager account secure.

                </p>

                <a href="settings.php"
                   class="action-button secondary-button">

                    <i class="fa-solid fa-lock"></i>

                    Change Password

                </a>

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

</body>

</html>