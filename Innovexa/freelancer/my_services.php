<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function runQuery($conn, $sql, $params = []) {
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    return $stmt;
}

function fetchRows($conn, $sql, $params = []) {
    $stmt = runQuery($conn, $sql, $params);
    $rows = [];

    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $rows[] = $row;
    }

    sqlsrv_free_stmt($stmt);

    if ($row === false) {
        throw new RuntimeException("Data retrieval failed.");
    }

    return $rows;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$freelancerId = 0;
$myServices = [];
$availableServices = [];

$error = "";
$success = $_SESSION["services_success"] ?? "";

unset($_SESSION["services_success"]);

if (empty($_SESSION["services_csrf"])) {
    $_SESSION["services_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["services_csrf"];

try {

    $rows = fetchRows($conn, "
        SELECT f.FreelancerID
        FROM dbo.Freelancers f
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE f.UserID = ?
        AND u.AccountStatus = 'Active'
        AND u.UserRole = 'Freelancer'
    ", [$userId]);

    if (empty($rows)) {
        throw new RuntimeException("Freelancer account unavailable.");
    }

    $freelancerId = (int)$rows[0]["FreelancerID"];

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve freelancer account.";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    $freelancerId > 0
) {

    $action = (string)($_POST["action"] ?? "");

    $serviceId = filter_var(
        $_POST["service_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $price = trim((string)($_POST["price"] ?? ""));

    $days = filter_var(
        $_POST["delivery_days"] ?? "",
        FILTER_VALIDATE_INT
    );

    $status = (string)($_POST["status"] ?? "Active");

    if (!hash_equals(
        $csrf,
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (
        !$serviceId ||
        $serviceId < 1 ||
        !in_array($action, ["add", "update", "delete"], true)
    ) {

        $error = "Invalid service selection.";

    } elseif (
        $action !== "delete" &&
        (
            !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $price) ||
            $days === false ||
            $days < 1 ||
            $days > 2147483647 ||
            !in_array($status, ["Active", "Inactive"], true)
        )
    ) {

        $error = "Please enter valid service details.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $account = fetchRows($conn, "
                SELECT f.FreelancerID
                FROM dbo.Freelancers f
                    WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Users u
                    WITH (UPDLOCK, HOLDLOCK)
                    ON f.UserID = u.UserID
                WHERE f.FreelancerID = ?
                AND f.UserID = ?
                AND u.AccountStatus = 'Active'
                AND u.UserRole = 'Freelancer'
            ", [$freelancerId, $userId]);

            if (empty($account)) {
                throw new RuntimeException("Account unavailable.");
            }

            $existing = fetchRows($conn, "
                SELECT ServiceID
                FROM dbo.Freelancer_Services
                    WITH (UPDLOCK, HOLDLOCK)
                WHERE FreelancerID = ?
                AND ServiceID = ?
            ", [$freelancerId, $serviceId]);

            if ($action === "add") {

                if (!empty($existing)) {
                    throw new DomainException(
                        "This service already exists."
                    );
                }

                $validService = fetchRows($conn, "
                    SELECT ServiceID
                    FROM dbo.AI_Services
                    WHERE ServiceID = ?
                ", [$serviceId]);

                if (empty($validService)) {
                    throw new DomainException(
                        "Selected service is unavailable."
                    );
                }

                $stmt = runQuery($conn, "
                    INSERT INTO dbo.Freelancer_Services
                    (
                        FreelancerID,
                        ServiceID,
                        ServicePrice,
                        DeliveryDays,
                        ServiceStatus
                    )
                    VALUES (?, ?, ?, ?, ?)
                ", [
                    $freelancerId,
                    $serviceId,
                    $price,
                    $days,
                    $status
                ]);

                $message = "Service added successfully!";

            } elseif ($action === "update") {

                if (empty($existing)) {
                    throw new DomainException(
                        "Service could not be found."
                    );
                }

                $stmt = runQuery($conn, "
                    UPDATE dbo.Freelancer_Services
                    SET ServicePrice = ?,
                        DeliveryDays = ?,
                        ServiceStatus = ?
                    WHERE FreelancerID = ?
                    AND ServiceID = ?
                ", [
                    $price,
                    $days,
                    $status,
                    $freelancerId,
                    $serviceId
                ]);

                $message = "Service updated successfully!";

            } else {

                if (empty($existing)) {
                    throw new DomainException(
                        "Service could not be found."
                    );
                }

                $stmt = runQuery($conn, "
                    DELETE FROM dbo.Freelancer_Services
                    WHERE FreelancerID = ?
                    AND ServiceID = ?
                ", [
                    $freelancerId,
                    $serviceId
                ]);

                $message = "Service removed successfully!";
            }

            while (
                ($next = sqlsrv_next_result($stmt)) === true
            ) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {
                throw new RuntimeException(
                    "Service operation failed."
                );
            }

            if (!sqlsrv_commit($conn)) {
                throw new RuntimeException(
                    "Unable to save changes."
                );
            }

            $_SESSION["services_success"] = $message;

            header("Location: my_services.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = $ex instanceof DomainException
                ? $ex->getMessage()
                : "Unable to complete service operation.";
        }
    }
}

if ($freelancerId > 0) {

    try {

        $myServices = fetchRows($conn, "
            SELECT
                s.ServiceID,
                s.ServiceName,
                s.ServiceCategory,
                s.Description,
                fs.ServicePrice,
                fs.DeliveryDays,
                fs.ServiceStatus
            FROM dbo.Freelancer_Services fs
            INNER JOIN dbo.AI_Services s
                ON fs.ServiceID = s.ServiceID
            WHERE fs.FreelancerID = ?
            ORDER BY s.ServiceName
        ", [$freelancerId]);

        $availableServices = fetchRows($conn, "
            SELECT
                s.ServiceID,
                s.ServiceName,
                s.ServiceCategory
            FROM dbo.AI_Services s
            WHERE NOT EXISTS
            (
                SELECT 1
                FROM dbo.Freelancer_Services fs
                WHERE fs.ServiceID = s.ServiceID
                AND fs.FreelancerID = ?
            )
            ORDER BY s.ServiceCategory, s.ServiceName
        ", [$freelancerId]);

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = "Unable to retrieve service information.";
    }
}

$totalServices = count($myServices);
$activeServices = 0;
$inactiveServices = 0;
$totalPrice = 0;

foreach ($myServices as $service) {

    if ($service["ServiceStatus"] === "Active") {

        $activeServices++;

        $totalPrice += (float)$service["ServicePrice"];

    } else {

        $inactiveServices++;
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

<title>My Services | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.services-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.services-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.panel-description {
    color: #94a3b8;
    line-height: 1.7;
    margin-bottom: 25px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 220px), 1fr)
    );
    gap: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-weight: 600;
    margin-bottom: 10px;
}

.form-group input,
.form-group select,
.filter-bar input,
.filter-bar select {
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px;
    font-size: 14px;
    box-sizing: border-box;
}

.form-group input,
.form-group select {
    width: 100%;
}

.form-group input:focus,
.form-group select:focus,
.filter-bar input:focus {
    outline: none;
    border-color: #818cf8;
}

.primary-button {
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 13px 22px;
    cursor: pointer;
    font-weight: 600;
}

.primary-button:hover {
    background: #4f46e5;
}

.services-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 320px), 1fr)
    );
    gap: 22px;
    margin-top: 20px;
}

.service-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 24px;
    transition: 0.2s;
}

.service-card:hover {
    border-color: #6366f1;
    transform: translateY(-3px);
}

.service-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 18px;
}

.service-icon {
    width: 55px;
    height: 55px;
    flex-shrink: 0;
    background: #312e81;
    color: #c7d2fe;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.service-header h3 {
    color: white;
    margin-bottom: 6px;
}

.service-header p {
    color: #a5b4fc;
    font-size: 13px;
}

.service-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 20px;
}

.service-status {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 15px;
}

.service-status.active {
    background: #064e3b;
    color: #6ee7b7;
}

.service-status.inactive {
    background: #7f1d1d;
    color: #fca5a5;
}

.service-details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 20px;
}

.detail-box {
    background: #111827;
    padding: 15px;
    border-radius: 8px;
}

.detail-box span {
    color: #94a3b8;
    font-size: 12px;
}

.detail-box h3 {
    color: white;
    margin-top: 8px;
    overflow-wrap: anywhere;
}

.card-actions {
    display: flex;
    gap: 10px;
}

.card-actions form {
    flex: 1;
}

.edit-button,
.delete-button {
    width: 100%;
    border: none;
    padding: 12px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.edit-button {
    flex: 1;
    background: #312e81;
    color: #c7d2fe;
}

.delete-button {
    background: #7f1d1d;
    color: #fecaca;
}

.edit-button:hover {
    background: #4338ca;
}

.delete-button:hover {
    background: #991b1b;
}

.edit-form {
    border-top: 1px solid #334155;
    margin-top: 20px;
    padding-top: 20px;
}

.edit-form[hidden] {
    display: none;
}

.success-message {
    background: #064e3b;
    color: #a7f3d0;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 20px;
}

.filter-bar input {
    flex: 1;
    min-width: 180px;
}

.results-count {
    color: #94a3b8;
    font-size: 14px;
}

.clickable-stat {
    cursor: pointer;
    transition: 0.2s;
}

.clickable-stat:hover {
    transform: translateY(-4px);
    border-color: #818cf8;
    background: #1e293b;
}

.clickable-stat.selected {
    border-color: #818cf8;
    background: #1e293b;
    box-shadow: inset 0 0 0 1px #818cf8;
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
    outline-offset: 3px;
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

        <a href="my_services.php" class="sidebar-link active">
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

        <small>Freelancer Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>My Services</h2>

        <p>Workspace / Service Management</p>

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
                PROFESSIONAL SERVICES
            </span>

            <h1>Manage Your AI Services</h1>

            <p>
                Showcase your services, manage pricing
                and define delivery expectations.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-briefcase"></i>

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

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <?php if ($freelancerId > 0): ?>

    <section class="stats-grid">

        <div class="stat-card clickable-stat selected"
             data-filter=""
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-briefcase"></i>

            </div>

            <p>Total Services</p>

            <h2><?= $totalServices ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Active"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Active Services</p>

            <h2><?= $activeServices ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Inactive"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon orange">

                <i class="fa-solid fa-circle-pause"></i>

            </div>

            <p>Inactive Services</p>

            <h2><?= $inactiveServices ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-coins"></i>

            </div>

            <p>Active Service Value</p>

            <h2>LKR <?= number_format($totalPrice, 2) ?></h2>

        </div>

    </section>

    <section class="services-panel">

        <h2>

            <i class="fa-solid fa-circle-plus"></i>

            Add New Service

        </h2>

        <p class="panel-description">

            Select an AI service and define your
            price, delivery time and availability.

        </p>

        <?php if (!empty($availableServices)): ?>

        <form method="POST">

            <input type="hidden"
                   name="csrf"
                   value="<?= e($csrf) ?>">

            <input type="hidden"
                   name="action"
                   value="add">

            <div class="form-grid">

                <div class="form-group">

                    <label for="service_id">AI Service</label>

                    <select name="service_id"
                            id="service_id"
                            required>

                        <option value="">
                            Select a service
                        </option>

                        <?php foreach ($availableServices as $service): ?>

                            <option value="<?= (int)$service["ServiceID"] ?>">

                                <?= e($service["ServiceName"]) ?>

                                (<?= e($service["ServiceCategory"]) ?>)

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="price">
                        Service Price (LKR)
                    </label>

                    <input type="number"
                           name="price"
                           id="price"
                           min="0"
                           max="99999999.99"
                           step="0.01"
                           placeholder="Enter service price"
                           required>

                </div>

                <div class="form-group">

                    <label for="delivery_days">
                        Delivery Days
                    </label>

                    <input type="number"
                           name="delivery_days"
                           id="delivery_days"
                           min="1"
                           max="2147483647"
                           step="1"
                           placeholder="Enter delivery days"
                           required>

                </div>

                <div class="form-group">

                    <label for="status">Service Status</label>

                    <select name="status"
                            id="status"
                            required>

                        <option value="Active">
                            Active
                        </option>

                        <option value="Inactive">
                            Inactive
                        </option>

                    </select>

                </div>

            </div>

            <button type="submit" class="primary-button">

                <i class="fa-solid fa-plus"></i>

                Add Service

            </button>

        </form>

        <?php else: ?>

            <p class="panel-description">

                No additional services are currently available.

            </p>

        <?php endif; ?>

    </section>

    <section class="services-panel" id="myServicesPanel">

        <h2>My Professional Services</h2>

        <p class="panel-description">

            View, edit or remove your existing AI services.

        </p>

        <div class="filter-bar">

            <input type="text"
                   id="searchInput"
                   aria-label="Search services"
                   placeholder="Search services or categories...">

            <select id="statusFilter"
                    aria-label="Filter service status">

                <option value="">All Statuses</option>

                <option value="Active">Active</option>

                <option value="Inactive">Inactive</option>

            </select>

            <select id="sortFilter"
                    aria-label="Sort services">

                <option value="default">
                    Service Name
                </option>

                <option value="price-low">
                    Price: Low to High
                </option>

                <option value="price-high">
                    Price: High to Low
                </option>

                <option value="delivery">
                    Fastest Delivery
                </option>

            </select>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalServices ?> services

        </p>

        <div class="services-grid" id="servicesGrid">

            <?php foreach ($myServices as $service): ?>

                <?php
                $serviceId = (int)$service["ServiceID"];
                ?>

                <article class="service-card"

                    data-status="<?= e($service["ServiceStatus"]) ?>"

                    data-price="<?= e($service["ServicePrice"]) ?>"

                    data-days="<?= (int)$service["DeliveryDays"] ?>"

                    data-search="<?= e(
                        $service["ServiceName"] . " " .
                        $service["ServiceCategory"]
                    ) ?>">

                    <div class="service-header">

                        <div class="service-icon">

                            <i class="fa-solid fa-robot"></i>

                        </div>

                        <div>

                            <h3>

                                <?= e($service["ServiceName"]) ?>

                            </h3>

                            <p>

                                <?= e($service["ServiceCategory"]) ?>

                            </p>

                        </div>

                    </div>

                    <span class="service-status <?= e(
                        strtolower($service["ServiceStatus"])
                    ) ?>">

                        <?= e($service["ServiceStatus"]) ?>

                    </span>

                    <p class="service-description">

                        <?= e(
                            $service["Description"]
                            ?: "Professional AI service."
                        ) ?>

                    </p>

                    <div class="service-details">

                        <div class="detail-box">

                            <span>

                                <i class="fa-solid fa-coins"></i>

                                Service Price

                            </span>

                            <h3>

                                LKR <?= number_format(
                                    (float)$service["ServicePrice"],
                                    2
                                ) ?>

                            </h3>

                        </div>

                        <div class="detail-box">

                            <span>

                                <i class="fa-solid fa-clock"></i>

                                Delivery Time

                            </span>

                            <h3>

                                <?= (int)$service["DeliveryDays"] ?>

                                Days

                            </h3>

                        </div>

                    </div>

                    <div class="card-actions">

                        <button type="button"
                                class="edit-button"
                                aria-expanded="false"
                                aria-controls="edit-<?= $serviceId ?>"
                                onclick="toggleEdit(<?= $serviceId ?>, this)">

                            <i class="fa-solid fa-pen"></i>

                            Edit

                        </button>

                        <form method="POST"
                              onsubmit="return confirm('Remove this service from your profile?');">

                            <input type="hidden"
                                   name="csrf"
                                   value="<?= e($csrf) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="delete">

                            <input type="hidden"
                                   name="service_id"
                                   value="<?= $serviceId ?>">

                            <button type="submit"
                                    class="delete-button">

                                <i class="fa-solid fa-trash"></i>

                                Remove

                            </button>

                        </form>

                    </div>

                    <form method="POST"
                          class="edit-form"
                          id="edit-<?= $serviceId ?>"
                          hidden>

                        <input type="hidden"
                               name="csrf"
                               value="<?= e($csrf) ?>">

                        <input type="hidden"
                               name="action"
                               value="update">

                        <input type="hidden"
                               name="service_id"
                               value="<?= $serviceId ?>">

                        <div class="form-group">

                            <label for="price-<?= $serviceId ?>">

                                Service Price (LKR)

                            </label>

                            <input type="number"
                                   name="price"
                                   id="price-<?= $serviceId ?>"
                                   min="0"
                                   max="99999999.99"
                                   step="0.01"
                                   value="<?= e($service["ServicePrice"]) ?>"
                                   required>

                        </div>

                        <div class="form-group">

                            <label for="days-<?= $serviceId ?>">

                                Delivery Days

                            </label>

                            <input type="number"
                                   name="delivery_days"
                                   id="days-<?= $serviceId ?>"
                                   min="1"
                                   max="2147483647"
                                   step="1"
                                   value="<?= (int)$service["DeliveryDays"] ?>"
                                   required>

                        </div>

                        <div class="form-group">

                            <label for="status-<?= $serviceId ?>">

                                Service Status

                            </label>

                            <select name="status"
                                    id="status-<?= $serviceId ?>"
                                    required>

                                <option value="Active"
                                    <?= $service["ServiceStatus"] === "Active"
                                        ? "selected"
                                        : "" ?>>

                                    Active

                                </option>

                                <option value="Inactive"
                                    <?= $service["ServiceStatus"] === "Inactive"
                                        ? "selected"
                                        : "" ?>>

                                    Inactive

                                </option>

                            </select>

                        </div>

                        <button type="submit"
                                class="primary-button">

                            <i class="fa-solid fa-floppy-disk"></i>

                            Save Changes

                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-briefcase"></i>

            <h3>No Services Found</h3>

            <p>Add a new service or change your filters.</p>

        </div>

    </section>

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

const searchInput =
    document.getElementById("searchInput");

const statusFilter =
    document.getElementById("statusFilter");

const sortFilter =
    document.getElementById("sortFilter");

const servicesGrid =
    document.getElementById("servicesGrid");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const serviceCards = Array.from(
    document.querySelectorAll(".service-card")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

function filterServices() {

    if (!searchInput || !statusFilter || !sortFilter) {
        return;
    }

    const search =
        searchInput.value.toLowerCase().trim();

    const status = statusFilter.value;

    const sort = sortFilter.value;

    let count = 0;

    const sortedCards = [...serviceCards];

    sortedCards.sort(function(a, b) {

        if (sort === "price-low") {

            return Number(a.dataset.price)
                - Number(b.dataset.price);

        }

        if (sort === "price-high") {

            return Number(b.dataset.price)
                - Number(a.dataset.price);

        }

        if (sort === "delivery") {

            return Number(a.dataset.days)
                - Number(b.dataset.days);

        }

        return serviceCards.indexOf(a)
            - serviceCards.indexOf(b);

    });

    sortedCards.forEach(function(card) {

        const matchesSearch =
            card.dataset.search
                .toLowerCase()
                .includes(search);

        const matchesStatus =
            status === "" ||
            card.dataset.status === status;

        const visible =
            matchesSearch && matchesStatus;

        card.style.display =
            visible ? "" : "none";

        servicesGrid.appendChild(card);

        if (visible) {
            count++;
        }

    });

    resultsCount.textContent =
        "Showing " + count +
        " of " + serviceCards.length + " services";

    noResults.style.display =
        count === 0 ? "block" : "none";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.filter === status;

        card.classList.toggle(
            "selected",
            selected
        );

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function selectStat(filter) {

    searchInput.value = "";

    statusFilter.value = filter;

    filterServices();

    document.getElementById("myServicesPanel")
        .scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectStat(card.dataset.filter);

    });

    card.addEventListener("keydown", function(event) {

        if (event.key === "Enter" || event.key === " ") {

            event.preventDefault();

            selectStat(card.dataset.filter);

        }

    });

});

function toggleEdit(id, button) {

    const form =
        document.getElementById("edit-" + id);

    form.hidden = !form.hidden;

    button.setAttribute(
        "aria-expanded",
        form.hidden ? "false" : "true"
    );

    button.innerHTML = form.hidden

        ? '<i class="fa-solid fa-pen"></i> Edit'

        : '<i class="fa-solid fa-xmark"></i> Cancel';

}

if (searchInput && statusFilter && sortFilter) {

    searchInput.addEventListener(
        "input",
        filterServices
    );

    statusFilter.addEventListener(
        "change",
        filterServices
    );

    sortFilter.addEventListener(
        "change",
        filterServices
    );

    filterServices();

}

</script>

</body>

</html>