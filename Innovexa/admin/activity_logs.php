<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Administrator";

$error = "";

$accountStmt = sqlsrv_query($conn, "
    SELECT UserID
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Admin'
    AND AccountStatus = 'Active'
", [$userId]);

if ($accountStmt === false) {
    http_response_code(500);
    exit("Unable to verify administrator account.");
}

$account = sqlsrv_fetch_array(
    $accountStmt,
    SQLSRV_FETCH_ASSOC
);

sqlsrv_free_stmt($accountStmt);

if (!$account) {
    http_response_code(403);
    exit("Administrator access denied.");
}

$logs = [];

$sql = "
    SELECT
        al.LogID,
        al.UserID,
        al.ActivityType,
        al.ActivityDescription,
        al.ActivityDate,
        u.FullName,
        u.UserRole
    FROM dbo.Activity_Logs al
    INNER JOIN dbo.Users u
        ON al.UserID = u.UserID
    ORDER BY
        al.ActivityDate DESC,
        al.LogID DESC
";

$stmt = sqlsrv_query($conn, $sql);

if ($stmt !== false) {

    while (true) {

        $row = sqlsrv_fetch_array(
            $stmt,
            SQLSRV_FETCH_ASSOC
        );

        if ($row === null) {
            break;
        }

        if ($row === false) {
            $error = "Unable to retrieve all activity logs.";
            break;
        }

        $logs[] = $row;
    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve activity logs.";
}

$totalLogs = count($logs);

$loginCount = 0;
$projectCount = 0;
$paymentCount = 0;

$activityTypes = [];
$userRoles = [];

foreach ($logs as &$log) {

    $type = $log["ActivityType"];

    $activityTypes[] = $type;
    $userRoles[] = $log["UserRole"];

    if ($type === "Login") {
        $loginCount++;
    }

    if (in_array($type, [
        "Project Creation",
        "Project Monitoring",
        "Proposal Submission",
        "Proposal Acceptance",
        "Progress Update"
    ], true)) {
        $projectCount++;
    }

    if ($type === "Payment") {
        $paymentCount++;
    }

    $log["DateText"] =
        $log["ActivityDate"] instanceof DateTimeInterface
        ? $log["ActivityDate"]->format("d M Y, h:i A")
        : (string)$log["ActivityDate"];

    $log["DateFilter"] =
        $log["ActivityDate"] instanceof DateTimeInterface
        ? $log["ActivityDate"]->format("Y-m-d")
        : substr((string)$log["ActivityDate"], 0, 10);
}

unset($log);

$activityTypes = array_unique($activityTypes);
$userRoles = array_unique($userRoles);

sort($activityTypes);
sort($userRoles);

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Activity Logs | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.logs-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.logs-panel h2 {
    color: #ffffff;
    margin-bottom: 10px;
}

.panel-description {
    color: #94a3b8;
    line-height: 1.7;
    margin-bottom: 25px;
}

.clickable-stat {
    cursor: pointer;
    transition: 0.2s;
}

.clickable-stat:hover {
    transform: translateY(-3px);
    border-color: #818cf8;
}

.clickable-stat.selected {
    border-color: #818cf8;
    background: #1e293b;
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
    outline-offset: 3px;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.filter-bar input,
.filter-bar select {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 12px;
    color: #ffffff;
    font-size: 14px;
    font-family: inherit;
    color-scheme: dark;
}

.filter-bar input[type="search"] {
    flex: 1;
    min-width: 200px;
}

.filter-bar input:focus,
.filter-bar select:focus {
    outline: none;
    border-color: #818cf8;
}

.date-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 20px;
}

.date-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.date-group label {
    color: #94a3b8;
    font-size: 13px;
}

.date-group input {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    color: white;
    color-scheme: dark;
    padding: 12px;
}

.action-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 25px;
}

.action-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #6366f1;
    border: none;
    border-radius: 8px;
    color: white;
    padding: 12px 18px;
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

.results-count {
    color: #94a3b8;
    font-size: 14px;
    margin-bottom: 18px;
}

.table-wrapper {
    overflow-x: auto;
    border: 1px solid #334155;
    border-radius: 10px;
}

.logs-table {
    width: 100%;
    border-collapse: collapse;
    color: #e2e8f0;
    font-size: 14px;
}

.logs-table th {
    background: #1e293b;
    color: #cbd5e1;
    text-align: left;
    padding: 16px;
    white-space: nowrap;
}

.logs-table td {
    padding: 16px;
    border-bottom: 1px solid #334155;
    vertical-align: middle;
}

.logs-table tbody tr:hover {
    background: #1e293b;
}

.log-id {
    color: #a5b4fc;
    font-weight: 600;
}

.user-name {
    color: white;
    font-weight: 600;
}

.user-id {
    display: block;
    color: #94a3b8;
    font-size: 12px;
    margin-top: 6px;
}

.role-badge {
    display: inline-block;
    background: #312e81;
    color: #c7d2fe;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.activity-badge {
    display: inline-block;
    background: #1e3a8a;
    color: #bfdbfe;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 12px;
    white-space: nowrap;
}

.activity-description {
    min-width: 220px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.activity-date {
    white-space: nowrap;
    color: #94a3b8;
    font-size: 13px;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.info-message {
    background: #172554;
    border: 1px solid #1e40af;
    color: #bfdbfe;
    border-radius: 10px;
    padding: 16px;
    margin-top: 25px;
    font-size: 13px;
    line-height: 1.7;
}

@media (max-width: 768px) {

    .logs-panel {
        padding: 16px;
    }

    .filter-bar input,
    .filter-bar select {
        width: 100%;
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

        <a href="activity_logs.php"
           class="sidebar-link active">
            <i class="fa-solid fa-clock-rotate-left"></i>
            Activity Logs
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

        <small>Administrator Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Activity Logs</h2>

        <p>Workspace / Activity Monitoring</p>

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

                ACTIVITY MONITORING

            </span>

            <h1>Platform Activity Logs</h1>

            <p>

                Monitor recorded user activities,
                review platform operations and maintain
                administrative accountability.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-clock-rotate-left"></i>

        </div>

    </section>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card clickable-stat selected"
             data-category="all"
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-list-check"></i>

            </div>

            <p>Total Activities</p>

            <h2><?= $error ? "N/A" : $totalLogs ?></h2>

            <small>All recorded activities</small>

        </div>

        <div class="stat-card clickable-stat"
             data-category="login"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon blue">

                <i class="fa-solid fa-right-to-bracket"></i>

            </div>

            <p>Login Activities</p>

            <h2><?= $error ? "N/A" : $loginCount ?></h2>

            <small>Recorded user logins</small>

        </div>

        <div class="stat-card clickable-stat"
             data-category="project"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon orange">

                <i class="fa-solid fa-folder-open"></i>

            </div>

            <p>Project Activities</p>

            <h2><?= $error ? "N/A" : $projectCount ?></h2>

            <small>Project-related operations</small>

        </div>

        <div class="stat-card clickable-stat"
             data-category="payment"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-wallet"></i>

            </div>

            <p>Payment Activities</p>

            <h2><?= $error ? "N/A" : $paymentCount ?></h2>

            <small>Recorded payment operations</small>

        </div>

    </section>

    <section class="logs-panel" id="logsPanel">

        <h2>

            <i class="fa-solid fa-clipboard-list"></i>

            System Activity Records

        </h2>

        <p class="panel-description">

            Search and filter recorded activities
            across all platform user accounts.

        </p>

        <div class="action-bar">

            <a href="activity_logs.php"
               class="action-button">

                <i class="fa-solid fa-arrows-rotate"></i>

                Refresh Logs

            </a>

            <button type="button"
                    class="action-button secondary-button"
                    id="exportButton">

                <i class="fa-solid fa-file-csv"></i>

                Export CSV

            </button>

            <button type="button"
                    class="action-button secondary-button"
                    id="resetButton">

                <i class="fa-solid fa-filter-circle-xmark"></i>

                Reset Filters

            </button>

        </div>

        <div class="filter-bar">

            <input type="search"
                   id="searchInput"
                   aria-label="Search activity logs"
                   placeholder="Search user, activity or description...">

            <select id="typeFilter"
                    aria-label="Filter activity type">

                <option value="">All Activity Types</option>

                <?php foreach ($activityTypes as $type): ?>

                    <option value="<?= e($type) ?>">

                        <?= e($type) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <select id="roleFilter"
                    aria-label="Filter user role">

                <option value="">All User Roles</option>

                <?php foreach ($userRoles as $role): ?>

                    <option value="<?= e($role) ?>">

                        <?= e($role) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="date-filters">

            <div class="date-group">

                <label for="fromDate">From Date</label>

                <input type="date" id="fromDate">

            </div>

            <div class="date-group">

                <label for="toDate">To Date</label>

                <input type="date" id="toDate">

            </div>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalLogs ?> activities

        </p>

        <div class="table-wrapper" id="tableWrapper">

            <table class="logs-table" id="logsTable">

                <thead>

                    <tr>

                        <th>Log ID</th>

                        <th>User</th>

                        <th>Role</th>

                        <th>Activity Type</th>

                        <th>Description</th>

                        <th>Date &amp; Time</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($logs as $log): ?>

                    <?php

                    $category = "other";

                    if ($log["ActivityType"] === "Login") {

                        $category = "login";

                    } elseif (in_array(
                        $log["ActivityType"],
                        [
                            "Project Creation",
                            "Project Monitoring",
                            "Proposal Submission",
                            "Proposal Acceptance",
                            "Progress Update"
                        ],
                        true
                    )) {

                        $category = "project";

                    } elseif (
                        $log["ActivityType"] === "Payment"
                    ) {

                        $category = "payment";

                    }

                    ?>

                    <tr class="log-row"
                        data-type="<?= e($log["ActivityType"]) ?>"
                        data-role="<?= e($log["UserRole"]) ?>"
                        data-date="<?= e($log["DateFilter"]) ?>"
                        data-category="<?= e($category) ?>">

                        <td class="log-id">

                            #<?= (int)$log["LogID"] ?>

                        </td>

                        <td>

                            <span class="user-name">

                                <?= e($log["FullName"]) ?>

                            </span>

                            <span class="user-id">

                                User ID:
                                <?= (int)$log["UserID"] ?>

                            </span>

                        </td>

                        <td>

                            <span class="role-badge">

                                <?= e($log["UserRole"]) ?>

                            </span>

                        </td>

                        <td>

                            <span class="activity-badge">

                                <?= e($log["ActivityType"]) ?>

                            </span>

                        </td>

                        <td class="activity-description">

                            <?= e($log["ActivityDescription"]) ?>

                        </td>

                        <td class="activity-date">

                            <?= e($log["DateText"]) ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-clock-rotate-left"></i>

            <h3>No Activity Logs Found</h3>

            <p>

                No recorded activities match
                your selected filters.

            </p>

        </div>

        <div class="info-message">

            <i class="fa-solid fa-shield-halved"></i>

            Activity records are retrieved from the
            Innovexa SQL Server database. This page
            provides read-only administrative monitoring
            of recorded activities.

        </div>

    </section>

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

const typeFilter =
    document.getElementById("typeFilter");

const roleFilter =
    document.getElementById("roleFilter");

const fromDate =
    document.getElementById("fromDate");

const toDate =
    document.getElementById("toDate");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const tableWrapper =
    document.getElementById("tableWrapper");

const logRows = Array.from(
    document.querySelectorAll(".log-row")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

let selectedCategory = "all";

function filterLogs() {

    const search =
        searchInput.value.toLowerCase().trim();

    const type = typeFilter.value;

    const role = roleFilter.value;

    const start = fromDate.value;

    const end = toDate.value;

    const invalidRange =
        start && end && start > end;

    toDate.setCustomValidity(
        invalidRange
            ? "End date must not be before start date."
            : ""
    );

    let visibleCount = 0;

    logRows.forEach(function(row) {

        const matchesSearch =
            row.textContent.toLowerCase().includes(search);

        const matchesType =
            type === "" ||
            row.dataset.type === type;

        const matchesRole =
            role === "" ||
            row.dataset.role === role;

        const matchesCategory =
            selectedCategory === "all" ||
            row.dataset.category === selectedCategory;

        const matchesStart =
            start === "" ||
            row.dataset.date >= start;

        const matchesEnd =
            end === "" ||
            row.dataset.date <= end;

        const visible =
            !invalidRange &&
            matchesSearch &&
            matchesType &&
            matchesRole &&
            matchesCategory &&
            matchesStart &&
            matchesEnd;

        row.style.display = visible ? "" : "none";

        if (visible) {
            visibleCount++;
        }

    });

    resultsCount.textContent = invalidRange
        ? "Please select a valid date range."
        : "Showing " + visibleCount +
          " of " + logRows.length +
          " activities";

    noResults.style.display =
        visibleCount === 0 ? "block" : "none";

    tableWrapper.style.display =
        visibleCount === 0 ? "none" : "block";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.category === selectedCategory;

        card.classList.toggle("selected", selected);

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );

    });

}

function clearFilters() {

    searchInput.value = "";

    typeFilter.value = "";

    roleFilter.value = "";

    fromDate.value = "";

    toDate.value = "";

}

function selectCategory(category) {

    clearFilters();

    selectedCategory = category;

    filterLogs();

    document.getElementById("logsPanel")
        .scrollIntoView({
            behavior: "smooth"
        });

}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectCategory(card.dataset.category);

    });

    card.addEventListener("keydown", function(event) {

        if (
            event.key === "Enter" ||
            event.key === " "
        ) {

            event.preventDefault();

            selectCategory(card.dataset.category);

        }

    });

});

searchInput.addEventListener(
    "input",
    filterLogs
);

typeFilter.addEventListener(
    "change",
    function() {

        selectedCategory = "all";

        filterLogs();

    }
);

roleFilter.addEventListener(
    "change",
    filterLogs
);

fromDate.addEventListener(
    "change",
    filterLogs
);

toDate.addEventListener(
    "change",
    filterLogs
);

document.getElementById("resetButton")
    .addEventListener("click", function() {

        clearFilters();

        selectedCategory = "all";

        filterLogs();

    });

function escapeCSV(value) {

    let text = String(value ?? "").trim();

    if (/^[=+\-@\t\r\n]/.test(text)) {
        text = "'" + text;
    }

    return '"' + text.replace(/"/g, '""') + '"';

}

document.getElementById("exportButton")
    .addEventListener("click", function() {

        const visibleRows = logRows.filter(
            function(row) {

                return row.style.display !== "none";

            }
        );

        if (visibleRows.length === 0) {

            alert("No activity records available to export.");

            return;

        }

        const csvRows = [

            [
                "Log ID",
                "User",
                "Role",
                "Activity Type",
                "Description",
                "Date and Time"
            ].map(escapeCSV).join(",")

        ];

        visibleRows.forEach(function(row) {

            const values = Array.from(row.cells)
                .map(function(cell) {

                    return escapeCSV(
                        cell.innerText.replace(/\s+/g, " ")
                    );

                });

            csvRows.push(values.join(","));

        });

        const blob = new Blob(
            ["\uFEFF", csvRows.join("\r\n")],
            { type: "text/csv;charset=utf-8;" }
        );

        const url = URL.createObjectURL(blob);

        const link = document.createElement("a");

        link.href = url;

        link.download =
            "Innovexa_Activity_Logs_" +
            new Date().toISOString().slice(0, 10) +
            ".csv";

        document.body.appendChild(link);

        link.click();

        link.remove();

        setTimeout(function() {

            URL.revokeObjectURL(url);

        }, 1000);

    });

filterLogs();

</script>

</body>

</html>