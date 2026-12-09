<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Admin");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Administrator";

$errors = [];

function getRows($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database query failed.");
    }

    $rows = [];

    while (true) {

        $row = sqlsrv_fetch_array(
            $stmt,
            SQLSRV_FETCH_ASSOC
        );

        if ($row === null) {
            break;
        }

        if ($row === false) {
            sqlsrv_free_stmt($stmt);
            throw new RuntimeException("Unable to retrieve records.");
        }

        $rows[] = $row;
    }

    sqlsrv_free_stmt($stmt);

    return $rows;
}

try {

    $account = getRows($conn, "
        SELECT UserID
        FROM dbo.Users
        WHERE UserID = ?
        AND UserRole = 'Admin'
        AND AccountStatus = 'Active'
    ", [$userId]);

} catch (Throwable $ex) {

    http_response_code(500);
    exit("Unable to verify administrator account.");

}

if (!$account) {

    http_response_code(403);
    exit("Administrator access denied.");

}

function loadReport($conn, $sql, $name, &$errors) {

    try {

        return getRows($conn, $sql);

    } catch (Throwable $ex) {

        $errors[] = "Unable to load " . $name . ".";
        return null;

    }
}

function totalCount($rows, $column = "Total") {

    if ($rows === null) {
        return "N/A";
    }

    return array_sum(array_column($rows, $column));
}

function findValue(
    $rows,
    $key,
    $value,
    $column
) {

    if ($rows === null) {
        return null;
    }

    foreach ($rows as $row) {

        if ($row[$key] === $value) {
            return $row[$column];
        }

    }

    return 0;
}

function money($amount) {

    return $amount === null
        ? "N/A"
        : "LKR " . number_format((float)$amount, 2);

}

$userRoles = loadReport($conn, "
    SELECT UserRole, COUNT(*) AS Total
    FROM dbo.Users
    GROUP BY UserRole
    ORDER BY UserRole
", "user roles", $errors);

$accountStatuses = loadReport($conn, "
    SELECT AccountStatus, COUNT(*) AS Total
    FROM dbo.Users
    GROUP BY AccountStatus
    ORDER BY AccountStatus
", "account statuses", $errors);

$projectStatuses = loadReport($conn, "
    SELECT ProjectStatus, COUNT(*) AS Total
    FROM dbo.Projects
    GROUP BY ProjectStatus
    ORDER BY ProjectStatus
", "project statistics", $errors);

$proposalStatuses = loadReport($conn, "
    SELECT ProposalStatus, COUNT(*) AS Total
    FROM dbo.Proposals
    GROUP BY ProposalStatus
    ORDER BY ProposalStatus
", "proposal statistics", $errors);

$assignmentStatuses = loadReport($conn, "
    SELECT AssignmentStatus, COUNT(*) AS Total
    FROM dbo.Assignments
    GROUP BY AssignmentStatus
    ORDER BY AssignmentStatus
", "assignment statistics", $errors);

$paymentStatuses = loadReport($conn, "
    SELECT
        PaymentStatus,
        COUNT(*) AS TotalPayments,
        SUM(Amount) AS TotalAmount
    FROM dbo.Payments
    GROUP BY PaymentStatus
    ORDER BY PaymentStatus
", "payment statistics", $errors);

$complaintStatuses = loadReport($conn, "
    SELECT ComplaintStatus, COUNT(*) AS Total
    FROM dbo.Complaints
    GROUP BY ComplaintStatus
    ORDER BY ComplaintStatus
", "complaint statistics", $errors);

$reviewSummary = loadReport($conn, "
    SELECT
        COUNT(*) AS TotalReviews,
        AVG(CAST(Rating AS DECIMAL(10,2))) AS AverageRating
    FROM dbo.Reviews
", "review statistics", $errors);

$ratingDistribution = loadReport($conn, "
    SELECT Rating, COUNT(*) AS Total
    FROM dbo.Reviews
    GROUP BY Rating
    ORDER BY Rating DESC
", "rating distribution", $errors);

$totalUsers = totalCount($userRoles);
$totalProjects = totalCount($projectStatuses);
$totalProposals = totalCount($proposalStatuses);
$totalAssignments = totalCount($assignmentStatuses);
$totalComplaints = totalCount($complaintStatuses);

$totalPayments = totalCount(
    $paymentStatuses,
    "TotalPayments"
);

$completedAmount = findValue(
    $paymentStatuses,
    "PaymentStatus",
    "Completed",
    "TotalAmount"
);

$pendingAmount = findValue(
    $paymentStatuses,
    "PaymentStatus",
    "Pending",
    "TotalAmount"
);

$failedAmount = findValue(
    $paymentStatuses,
    "PaymentStatus",
    "Failed",
    "TotalAmount"
);

$refundedAmount = findValue(
    $paymentStatuses,
    "PaymentStatus",
    "Refunded",
    "TotalAmount"
);

$totalReviews =
    $reviewSummary[0]["TotalReviews"] ?? "N/A";

$averageRating =
    $reviewSummary[0]["AverageRating"] ?? null;

$averageRatingText = $averageRating === null
    ? "N/A"
    : number_format((float)$averageRating, 2) . " / 5";

function renderBars($rows, $labelColumn, $valueColumn = "Total") {

    if ($rows === null) {

        echo '<p class="muted-text">Report unavailable.</p>';
        return;

    }

    if (!$rows) {

        echo '<p class="muted-text">No records available.</p>';
        return;

    }

    $total = array_sum(array_column($rows, $valueColumn));

    $colors = [
        "#818cf8",
        "#38bdf8",
        "#34d399",
        "#fbbf24",
        "#f87171",
        "#c084fc"
    ];

    foreach ($rows as $index => $row) {

        $value = (int)$row[$valueColumn];

        $percentage = $total > 0
            ? ($value / $total) * 100
            : 0;

        $color = $colors[$index % count($colors)];

        ?>

        <div class="bar-item">

            <div class="bar-label">

                <span>
                    <?= e($row[$labelColumn] ?? "Unspecified") ?>
                </span>

                <strong>
                    <?= $value ?>
                    (<?= number_format($percentage, 1) ?>%)
                </strong>

            </div>

            <div class="bar-track">

                <div class="bar-fill"
                     style="width:<?= number_format($percentage, 2, ".", "") ?>%;
                            background:<?= e($color) ?>;">

                </div>

            </div>

        </div>

        <?php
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

<title>Reports &amp; Analytics | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.report-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 24px;
    margin-top: 24px;
}

.report-panel h2 {
    color: #ffffff;
    font-size: 20px;
    margin-bottom: 10px;
}

.report-panel h2 i {
    color: #818cf8;
    margin-right: 8px;
}

.panel-description {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 24px;
}

.report-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.report-grid .report-panel {
    margin-top: 0;
}

.report-section {
    margin-top: 28px;
}

.report-section-title {
    color: #e2e8f0;
    font-size: 21px;
    margin-bottom: 18px;
}

.bar-item {
    margin-bottom: 24px;
}

.bar-label {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    color: #cbd5e1;
    font-size: 14px;
    margin-bottom: 10px;
}

.bar-label strong {
    color: #e2e8f0;
    font-size: 13px;
}

.bar-track {
    height: 12px;
    background: #334155;
    border-radius: 20px;
    overflow: hidden;
}

.bar-fill {
    height: 100%;
    border-radius: 20px;
    transition: width 0.5s ease;
}

.financial-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 200px), 1fr)
    );
    gap: 18px;
    margin-bottom: 25px;
}

.financial-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 20px;
}

.financial-card p {
    color: #94a3b8;
    font-size: 13px;
    margin-bottom: 12px;
}

.financial-card h3 {
    font-size: 21px;
    overflow-wrap: anywhere;
}

.completed-value {
    color: #34d399;
}

.pending-value {
    color: #fbbf24;
}

.failed-value {
    color: #f87171;
}

.refunded-value {
    color: #60a5fa;
}

.table-wrapper {
    overflow-x: auto;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
    color: #e2e8f0;
    font-size: 14px;
}

.report-table th {
    background: #1e293b;
    color: #cbd5e1;
    text-align: left;
    padding: 16px;
}

.report-table td {
    padding: 16px;
    border-bottom: 1px solid #334155;
}

.report-table tbody tr:hover {
    background: #1e293b;
}

.report-table th:last-child,
.report-table td:last-child {
    text-align: right;
}

.rating-overview {
    text-align: center;
    padding: 25px;
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    margin-bottom: 25px;
}

.rating-overview h2 {
    color: #fbbf24;
    font-size: 36px;
}

.rating-overview p {
    color: #94a3b8;
    margin-top: 10px;
}

.rating-stars {
    color: #fbbf24;
    font-size: 22px;
    margin-top: 12px;
}

.report-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 22px;
}

.report-button {
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 13px 20px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 9px;
}

.report-button:hover {
    background: #4f46e5;
}

.secondary-button {
    background: #1e293b;
    border: 1px solid #475569;
}

.secondary-button:hover {
    background: #334155;
}

.report-notice {
    background: #172554;
    border: 1px solid #1e40af;
    color: #bfdbfe;
    border-radius: 10px;
    padding: 16px;
    margin-top: 25px;
    font-size: 13px;
    line-height: 1.7;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.muted-text {
    color: #94a3b8;
    font-size: 14px;
}

a.stat-card {
    text-decoration: none;
    color: inherit;
    transition: 0.2s;
}

a.stat-card:hover {
    transform: translateY(-3px);
    border-color: #818cf8;
}

@media (max-width: 900px) {

    .report-grid {
        grid-template-columns: 1fr;
    }

}

@media print {

    .client-sidebar,
    .dashboard-topbar,
    .dashboard-footer,
    .report-actions {
        display: none !important;
    }

    .client-layout,
    .client-main,
    .dashboard-content {
        display: block !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    body {
        background: white !important;
        color: black !important;
    }

    .report-panel,
    .financial-card,
    .stat-card,
    .rating-overview {
        background: white !important;
        border: 1px solid #cccccc !important;
        break-inside: avoid;
    }

    .report-panel *,
    .financial-card *,
    .stat-card *,
    .rating-overview *,
    .report-section-title {
        color: black !important;
    }

    .report-grid {
        display: block;
    }

    .report-grid .report-panel {
        margin-bottom: 20px;
    }

    * {
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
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

        <a href="reports.php" class="sidebar-link active">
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

        <h2>Reports &amp; Analytics</h2>

        <p>Workspace / Platform Reports</p>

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
                PLATFORM ANALYTICS
            </span>

            <h1>Reports &amp; Analytics</h1>

            <p>

                Monitor platform performance,
                user activities and financial statistics.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-chart-pie"></i>

        </div>

    </section>

    <div class="report-actions">

        <a href="reports.php" class="report-button">

            <i class="fa-solid fa-arrows-rotate"></i>

            Refresh Reports

        </a>

        <button type="button"
                class="report-button secondary-button"
                onclick="window.print()">

            <i class="fa-solid fa-print"></i>

            Print / Save PDF

        </button>

        <button type="button"
                class="report-button secondary-button"
                id="exportButton">

            <i class="fa-solid fa-file-csv"></i>

            Export Summary CSV

        </button>

    </div>

    <?php foreach ($errors as $error): ?>

        <div class="error-message">

            <?= e($error) ?>

        </div>

    <?php endforeach; ?>

    <section class="stats-grid report-section">

        <a href="#userReports" class="stat-card">

            <div class="stat-icon purple">

                <i class="fa-solid fa-users"></i>

            </div>

            <p>Total Users</p>

            <h2><?= e($totalUsers) ?></h2>

            <small>Registered platform users</small>

        </a>

        <a href="#projectReports" class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-folder-open"></i>

            </div>

            <p>Total Projects</p>

            <h2><?= e($totalProjects) ?></h2>

            <small>All registered projects</small>

        </a>

        <a href="#projectReports" class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-file-lines"></i>

            </div>

            <p>Total Proposals</p>

            <h2><?= e($totalProposals) ?></h2>

            <small>Submitted project proposals</small>

        </a>

        <a href="#assignmentReports" class="stat-card">

            <div class="stat-icon green">

                <i class="fa-solid fa-clipboard-check"></i>

            </div>

            <p>Total Assignments</p>

            <h2><?= e($totalAssignments) ?></h2>

            <small>Project assignments</small>

        </a>

    </section>

    <section class="report-section" id="userReports">

        <h2 class="report-section-title">

            User Analytics

        </h2>

        <div class="report-grid">

            <div class="report-panel">

                <h2>

                    <i class="fa-solid fa-users"></i>

                    User Role Distribution

                </h2>

                <p class="panel-description">

                    Distribution of registered accounts by role.

                </p>

                <?php renderBars(
                    $userRoles,
                    "UserRole"
                ); ?>

            </div>

            <div class="report-panel">

                <h2>

                    <i class="fa-solid fa-user-check"></i>

                    Account Status Analysis

                </h2>

                <p class="panel-description">

                    Current account availability and status.

                </p>

                <?php renderBars(
                    $accountStatuses,
                    "AccountStatus"
                ); ?>

            </div>

        </div>

    </section>

    <section class="report-section" id="projectReports">

        <h2 class="report-section-title">

            Project &amp; Proposal Analytics

        </h2>

        <div class="report-grid">

            <div class="report-panel">

                <h2>

                    <i class="fa-solid fa-diagram-project"></i>

                    Project Status Distribution

                </h2>

                <p class="panel-description">

                    Monitor current project lifecycle stages.

                </p>

                <?php renderBars(
                    $projectStatuses,
                    "ProjectStatus"
                ); ?>

            </div>

            <div class="report-panel">

                <h2>

                    <i class="fa-solid fa-file-circle-check"></i>

                    Proposal Status Analysis

                </h2>

                <p class="panel-description">

                    Overview of submitted proposal outcomes.

                </p>

                <?php renderBars(
                    $proposalStatuses,
                    "ProposalStatus"
                ); ?>

            </div>

        </div>

    </section>

    <section class="report-section"
             id="assignmentReports">

        <div class="report-grid">

            <div class="report-panel">

                <h2>

                    <i class="fa-solid fa-clipboard-list"></i>

                    Assignment Statistics

                </h2>

                <p class="panel-description">

                    Distribution of project assignment statuses.

                </p>

                <?php renderBars(
                    $assignmentStatuses,
                    "AssignmentStatus"
                ); ?>

            </div>

            <div class="report-panel">

                <h2>

                    <i class="fa-solid fa-headset"></i>

                    Complaint Statistics

                </h2>

                <p class="panel-description">

                    Total complaints: <?= e($totalComplaints) ?>

                </p>

                <?php renderBars(
                    $complaintStatuses,
                    "ComplaintStatus"
                ); ?>

                <div class="report-actions">

                    <a href="complaints.php"
                       class="report-button secondary-button">

                        Manage Complaints

                    </a>

                </div>

            </div>

        </div>

    </section>

    <section class="report-panel" id="financialReports">

        <h2>

            <i class="fa-solid fa-wallet"></i>

            Financial Analytics

        </h2>

        <p class="panel-description">

            Payment transaction statistics.
            Total transactions: <?= e($totalPayments) ?>

        </p>

        <div class="financial-grid">

            <div class="financial-card">

                <p>Completed Payments</p>

                <h3 class="completed-value">

                    <?= e(money($completedAmount)) ?>

                </h3>

            </div>

            <div class="financial-card">

                <p>Pending Payments</p>

                <h3 class="pending-value">

                    <?= e(money($pendingAmount)) ?>

                </h3>

            </div>

            <div class="financial-card">

                <p>Failed Payments</p>

                <h3 class="failed-value">

                    <?= e(money($failedAmount)) ?>

                </h3>

            </div>

            <div class="financial-card">

                <p>Refunded Payments</p>

                <h3 class="refunded-value">

                    <?= e(money($refundedAmount)) ?>

                </h3>

            </div>

        </div>

        <div class="table-wrapper">

            <table class="report-table">

                <thead>

                    <tr>

                        <th>Payment Status</th>

                        <th>Transactions</th>

                        <th>Total Amount</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($paymentStatuses ?? [] as $payment): ?>

                    <tr>

                        <td>
                            <?= e($payment["PaymentStatus"]) ?>
                        </td>

                        <td>
                            <?= (int)$payment["TotalPayments"] ?>
                        </td>

                        <td>
                            <?= e(money($payment["TotalAmount"])) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$paymentStatuses): ?>

                    <tr>

                        <td colspan="3">

                            <?= $paymentStatuses === null
                                ? "Payment report unavailable."
                                : "No payment records available." ?>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="report-notice">

            <i class="fa-solid fa-circle-info"></i>

            Financial figures represent recorded platform
            transactions. Pending, failed and refunded
            payments are displayed separately from
            completed payments. These are demonstration
            records and do not represent verified bank
            settlements or platform revenue.

        </div>

    </section>

    <section class="report-panel" id="reviewReports">

        <h2>

            <i class="fa-solid fa-star"></i>

            Reviews &amp; Customer Satisfaction

        </h2>

        <p class="panel-description">

            Monitor platform ratings and customer feedback.

        </p>

        <div class="rating-overview">

            <h2><?= e($averageRatingText) ?></h2>

            <?php if ($averageRating !== null): ?>

                <div class="rating-stars">

                    <?php for ($i = 1; $i <= 5; $i++): ?>

                        <i class="<?= $averageRating >= $i
                            ? 'fa-solid fa-star'
                            : ($averageRating >= $i - 0.5
                                ? 'fa-solid fa-star-half-stroke'
                                : 'fa-regular fa-star') ?>">

                        </i>

                    <?php endfor; ?>

                </div>

            <?php endif; ?>

            <p>

                Based on <?= e($totalReviews) ?> reviews

            </p>

        </div>

        <?php renderBars(
            $ratingDistribution,
            "Rating"
        ); ?>

    </section>

    <div class="report-notice">

        <i class="fa-solid fa-database"></i>

        Reports are generated from the Innovexa
        SQL Server database when this page is loaded.
        Refresh the page to retrieve updated statistics.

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

const reportData = <?= json_encode([

    ["Metric", "Value"],

    ["Total Users", $totalUsers],

    ["Total Projects", $totalProjects],

    ["Total Proposals", $totalProposals],

    ["Total Assignments", $totalAssignments],

    ["Total Payments", $totalPayments],

    ["Completed Payments LKR", $completedAmount ?? "N/A"],

    ["Pending Payments LKR", $pendingAmount ?? "N/A"],

    ["Failed Payments LKR", $failedAmount ?? "N/A"],

    ["Refunded Payments LKR", $refundedAmount ?? "N/A"],

    ["Total Complaints", $totalComplaints],

    ["Total Reviews", $totalReviews],

    ["Average Rating", $averageRating ?? "N/A"]

], JSON_HEX_TAG |
   JSON_HEX_AMP |
   JSON_HEX_APOS |
   JSON_HEX_QUOT |
   JSON_INVALID_UTF8_SUBSTITUTE) ?>;

document.getElementById("exportButton")
    .addEventListener("click", function() {

        const csv = reportData.map(function(row) {

            return row.map(function(value) {

                return '"' +
                    String(value ?? "")
                        .replace(/"/g, '""') +
                    '"';

            }).join(",");

        }).join("\r\n");

        const blob = new Blob(
            ["\uFEFF", csv],
            { type: "text/csv;charset=utf-8;" }
        );

        const url = URL.createObjectURL(blob);

        const link = document.createElement("a");

        link.href = url;

        link.download =
            "Innovexa_Platform_Report_" +
            new Date().toISOString().slice(0, 10) +
            ".csv";

        document.body.appendChild(link);

        link.click();

        link.remove();

        setTimeout(function() {

            URL.revokeObjectURL(url);

        }, 1000);

    });

document.querySelectorAll('a[href^="#"]')
    .forEach(function(link) {

        link.addEventListener("click", function(event) {

            const target = document.querySelector(
                link.getAttribute("href")
            );

            if (target) {

                event.preventDefault();

                target.scrollIntoView({
                    behavior: "smooth"
                });

            }

        });

    });

</script>

</body>

</html>