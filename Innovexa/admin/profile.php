<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];

$error = "";

$success = $_SESSION["admin_profile_success"] ?? "";

unset($_SESSION["admin_profile_success"]);

if (empty($_SESSION["admin_profile_csrf"])) {

    $_SESSION["admin_profile_csrf"] =
        bin2hex(random_bytes(32));

}

$csrf = $_SESSION["admin_profile_csrf"];

function getProfile($conn, $userId) {

    $sql = "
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
        AND UserRole = 'Admin'
        AND AccountStatus = 'Active'
    ";

    $stmt = sqlsrv_query($conn, $sql, [$userId]);

    if ($stmt === false) {

        error_log(print_r(sqlsrv_errors(), true));

        http_response_code(500);

        exit("Unable to retrieve administrator profile.");

    }

    $profile = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    );

    sqlsrv_free_stmt($stmt);

    if ($profile === false) {

        http_response_code(500);

        exit("Unable to retrieve profile.");

    }

    return $profile;
}

$profile = getProfile($conn, $userId);

if (!$profile) {

    http_response_code(403);

    exit("Administrator access denied.");

}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullName = trim(
        (string)($_POST["full_name"] ?? "")
    );

    $phoneNumber = trim(
        (string)($_POST["phone_number"] ?? "")
    );

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (
        $fullName === "" ||
        strlen($fullName) > 100
    ) {

        $error = "Please enter a valid full name.";

    } elseif (
        strlen($phoneNumber) > 20 ||
        (
            $phoneNumber !== "" &&
            !preg_match('/^[0-9+() -]+$/', $phoneNumber)
        )
    ) {

        $error = "Please enter a valid phone number.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $sql = "
                SET NOCOUNT ON;

                UPDATE dbo.Users
                SET
                    FullName = ?,
                    PhoneNumber = ?
                WHERE UserID = ?
                AND UserRole = 'Admin'
                AND AccountStatus = 'Active';

                SELECT @@ROWCOUNT AS AffectedRows;
            ";

            $stmt = sqlsrv_query($conn, $sql, [

                $fullName,

                $phoneNumber === ""
                    ? null
                    : $phoneNumber,

                $userId

            ]);

            if ($stmt === false) {

                error_log(print_r(sqlsrv_errors(), true));

                throw new RuntimeException(
                    "Profile update failed."
                );

            }

            $result = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (
                !$result ||
                (int)$result["AffectedRows"] !== 1
            ) {

                throw new RuntimeException(
                    "Profile update unavailable."
                );

            }

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save profile."
                );

            }

            $_SESSION["full_name"] = $fullName;

            $_SESSION["admin_profile_success"] =
                "Profile updated successfully!";

            header("Location: profile.php");

            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = "Unable to update profile.";

        }

    }

}

$fullName = $profile["FullName"];

$createdAt = $profile["CreatedAt"] instanceof DateTimeInterface

    ? $profile["CreatedAt"]->format("d M Y")

    : (string)$profile["CreatedAt"];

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

.profile-grid {

    display: grid;

    grid-template-columns: 320px minmax(0, 1fr);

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

    width: 105px;

    height: 105px;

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

    font-size: 42px;

}

.profile-summary h2 {

    color: white;

    font-size: 23px;

    overflow-wrap: anywhere;

    margin-bottom: 10px;

}

.profile-role {

    color: #a5b4fc;

    font-size: 14px;

    margin-bottom: 18px;

}

.account-badge {

    display: inline-block;

    background: #064e3b;

    color: #6ee7b7;

    padding: 8px 16px;

    border-radius: 20px;

    font-size: 13px;

    font-weight: 600;

}

.profile-information {

    margin-top: 25px;

    text-align: left;

}

.information-row {

    padding: 17px 0;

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

.panel-heading {

    color: white;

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

.form-grid {

    display: grid;

    grid-template-columns: repeat(2, minmax(0, 1fr));

    gap: 20px;

}

.form-group {

    margin-bottom: 20px;

}

.form-group label {

    display: block;

    color: #e2e8f0;

    font-size: 14px;

    font-weight: 600;

    margin-bottom: 10px;

}

.form-group input {

    width: 100%;

    box-sizing: border-box;

    background: #0f172a;

    border: 1px solid #334155;

    border-radius: 8px;

    padding: 13px;

    color: white;

    font-size: 14px;

    font-family: inherit;

}

.form-group input:focus {

    outline: none;

    border-color: #818cf8;

}

.form-group input[readonly] {

    background: #1e293b;

    color: #94a3b8;

    cursor: not-allowed;

}

.field-note {

    display: block;

    color: #94a3b8;

    font-size: 12px;

    margin-top: 8px;

}

.form-actions {

    display: flex;

    flex-wrap: wrap;

    gap: 12px;

    margin-top: 15px;

}

.primary-button {

    display: inline-flex;

    align-items: center;

    gap: 9px;

    background: #6366f1;

    color: white;

    border: none;

    border-radius: 8px;

    padding: 13px 22px;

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

.security-panel {

    margin-top: 25px;

}

.security-notice {

    background: #172554;

    border: 1px solid #1e40af;

    color: #bfdbfe;

    padding: 17px;

    border-radius: 8px;

    line-height: 1.7;

    font-size: 13px;

    margin-bottom: 20px;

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

@media (max-width: 1000px) {

    .profile-grid {

        grid-template-columns: 1fr;

    }

}

@media (max-width: 600px) {

    .form-grid {

        grid-template-columns: 1fr;

    }

    .profile-panel {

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

        <a href="profile.php"
           class="sidebar-link active">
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

        <small>Administrator Workspace</small>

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

                ADMINISTRATOR PROFILE

            </span>

            <h1>Manage Your Profile</h1>

            <p>

                View and update your personal information
                and administrator account details.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-user-shield"></i>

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

    <div class="profile-grid">

        <section class="profile-panel profile-summary">

            <div class="profile-avatar">

                <i class="fa-solid fa-user-shield"></i>

            </div>

            <h2><?= e($profile["FullName"]) ?></h2>

            <p class="profile-role">

                Platform Administrator

            </p>

            <span class="account-badge">

                <i class="fa-solid fa-circle-check"></i>

                <?= e($profile["AccountStatus"]) ?> Account

            </span>

            <div class="profile-information">

                <div class="information-row">

                    <span>User ID</span>

                    <strong>

                        #<?= (int)$profile["UserID"] ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Email Address</span>

                    <strong>

                        <?= e($profile["Email"]) ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Phone Number</span>

                    <strong>

                        <?= e(
                            $profile["PhoneNumber"]
                            ?: "Not provided"
                        ) ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Account Role</span>

                    <strong>

                        <?= e($profile["UserRole"]) ?>

                    </strong>

                </div>

                <div class="information-row">

                    <span>Member Since</span>

                    <strong><?= e($createdAt) ?></strong>

                </div>

            </div>

        </section>

        <div>

            <section class="profile-panel">

                <h2 class="panel-heading">

                    <i class="fa-solid fa-user-pen"></i>

                    Personal Information

                </h2>

                <p class="panel-description">

                    Update your personal details below.
                    Changes will be saved to your account.

                </p>

                <form method="POST">

                    <input type="hidden"
                           name="csrf"
                           value="<?= e($csrf) ?>">

                    <div class="form-grid">

                        <div class="form-group">

                            <label for="fullName">

                                Full Name *

                            </label>

                            <input type="text"
                                   id="fullName"
                                   name="full_name"
                                   maxlength="100"
                                   value="<?= e($profile["FullName"]) ?>"
                                   required>

                        </div>

                        <div class="form-group">

                            <label for="phoneNumber">

                                Phone Number

                            </label>

                            <input type="tel"
                                   id="phoneNumber"
                                   name="phone_number"
                                   maxlength="20"
                                   value="<?= e($profile["PhoneNumber"]) ?>"
                                   placeholder="Enter phone number">

                        </div>

                        <div class="form-group">

                            <label for="emailAddress">

                                Email Address

                            </label>

                            <input type="email"
                                   id="emailAddress"
                                   value="<?= e($profile["Email"]) ?>"
                                   readonly>

                            <small class="field-note">

                                Email address cannot be changed here.

                            </small>

                        </div>

                        <div class="form-group">

                            <label for="accountRole">

                                Account Role

                            </label>

                            <input type="text"
                                   id="accountRole"
                                   value="<?= e($profile["UserRole"]) ?>"
                                   readonly>

                        </div>

                        <div class="form-group">

                            <label for="accountStatus">

                                Account Status

                            </label>

                            <input type="text"
                                   id="accountStatus"
                                   value="<?= e($profile["AccountStatus"]) ?>"
                                   readonly>

                        </div>

                        <div class="form-group">

                            <label for="memberSince">

                                Member Since

                            </label>

                            <input type="text"
                                   id="memberSince"
                                   value="<?= e($createdAt) ?>"
                                   readonly>

                        </div>

                    </div>

                    <div class="form-actions">

                        <button type="submit"
                                class="primary-button">

                            <i class="fa-solid fa-floppy-disk"></i>

                            Save Changes

                        </button>

                        <a href="profile.php"
                           class="primary-button secondary-button">

                            <i class="fa-solid fa-arrows-rotate"></i>

                            Reset

                        </a>

                    </div>

                </form>

            </section>

            <section class="profile-panel security-panel">

                <h2 class="panel-heading">

                    <i class="fa-solid fa-lock"></i>

                    Account Security

                </h2>

                <p class="panel-description">

                    Manage your administrator password
                    and maintain account security.

                </p>

                <div class="security-notice">

                    <i class="fa-solid fa-shield-halved"></i>

                    Use a strong and unique password
                    to protect your administrator account.

                </div>

                <a href="settings.php"
                   class="primary-button">

                    <i class="fa-solid fa-key"></i>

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