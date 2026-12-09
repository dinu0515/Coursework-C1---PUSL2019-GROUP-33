<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function getRows($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database query failed.");
    }

    $rows = [];

    while (true) {

        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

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

function countTotal($rows) {
    return array_sum(array_column($rows, "Total"));
}

function statusTotal($rows, $status) {

    foreach ($rows as $row) {

        if ($row["Status"] === $status) {
            return (int)$row["Total"];
        }

    }

    return 0;
}

function money($amount) {
    return "LKR " . number_format((float)$amount, 2);
}

function percentage($value, $total) {
    return $total > 0
        ? round(($value / $total) * 100, 2)
        : 0;
}

function chartColor($status) {

    $colors = [
        "Open" => "#818cf8",
        "In Progress" => "#f59e0b",
        "Completed" => "#22c55e",
        "Accepted" => "#22c55e",
        "Pending" => "#f59e0b",
        "Rejected" => "#ef4444",
        "Active" => "#60a5fa",
        "Available" => "#22c55e",
        "Busy" => "#f59e0b",
        "Unavailable" => "#ef4444",
        "Cancelled" => "#ef4444",
        "Failed" => "#ef4444",
        "Refunded" => "#a855f7"
    ];

    return $colors[$status] ?? "#94a3b8";
}

$userId = (int)$_SESSION["user_id"];

$fullName = $_SESSION["full_name"] ?? "Manager";

try {

    $account = getRows($conn, "
        SELECT UserID
        FROM dbo.Users
        WHERE UserID = ?
        AND UserRole = 'Manager'
        AND AccountStatus = 'Active'
    ", [$userId]);

} catch (Throwable $ex) {

    http_response_code(500);

    exit("Unable to verify manager account.");

}

if (empty($account)) {

    http_response_code(403);

    exit("Manager access denied.");

}

$projectRows = [];
$proposalRows = [];
$assignmentRows = [];
$freelancerRows = [];
$paymentRows = [];
$progressRows = [];
$reviewRows = [];

$loadError = "";

try {

    $projectRows = getRows($conn, "
        SELECT
            ISNULL(ProjectStatus, 'Unknown') AS Status,
            COUNT(*) AS Total,
            SUM(Budget) AS Amount
        FROM dbo.Projects
        GROUP BY ProjectStatus
    ");

    $proposalRows = getRows($conn, "
        SELECT
            ISNULL(ProposalStatus, 'Unknown') AS Status,
            COUNT(*) AS Total
        FROM dbo.Proposals
        GROUP BY ProposalStatus
    ");

    $assignmentRows = getRows($conn, "
        SELECT
            ISNULL(AssignmentStatus, 'Unknown') AS Status,
            COUNT(*) AS Total
        FROM dbo.Assignments
        GROUP BY AssignmentStatus
    ");

    $freelancerRows = getRows($conn, "
        SELECT
            AvailabilityStatus AS Status,
            COUNT(*) AS Total
        FROM dbo.Freelancers
        GROUP BY AvailabilityStatus
    ");

    $paymentRows = getRows($conn, "
        SELECT
            PaymentStatus AS Status,
            COUNT(*) AS Total,
            SUM(Amount) AS Amount
        FROM dbo.Payments
        GROUP BY PaymentStatus
    ");

    $reviewRows = getRows($conn, "
        SELECT
            COUNT(*) AS TotalReviews,
            AVG(CAST(Rating AS DECIMAL(10,2)))
                AS AverageRating
        FROM dbo.Reviews
    ");

    $progressRows = getRows($conn, "
        SELECT
            a.AssignmentID,
            p.ProjectTitle,
            u.FullName AS FreelancerName,
            a.AssignmentStatus,

            ISNULL(
                latest.ProgressPercentage,
                0
            ) AS ProgressPercentage

        FROM dbo.Assignments a

        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID

        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID

        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID

        OUTER APPLY (

            SELECT TOP 1
                pp.ProgressPercentage

            FROM dbo.Project_Progress pp

            WHERE pp.AssignmentID = a.AssignmentID

            ORDER BY
                pp.UpdatedDate DESC,
                pp.ProgressID DESC

        ) latest

        ORDER BY ProgressPercentage DESC
    ");

} catch (Throwable $ex) {

    $loadError = "Unable to retrieve complete report information.";

}

$totalProjects = countTotal($projectRows);

$totalProposals = countTotal($proposalRows);

$totalAssignments = countTotal($assignmentRows);

$totalFreelancers = countTotal($freelancerRows);

$totalPayments = countTotal($paymentRows);

$totalBudget = array_sum(
    array_column($projectRows, "Amount")
);

$acceptedProposals = statusTotal(
    $proposalRows,
    "Accepted"
);

$acceptanceRate = percentage(
    $acceptedProposals,
    $totalProposals
);

$averageProgress = count($progressRows) > 0

    ? round(
        array_sum(
            array_column(
                $progressRows,
                "ProgressPercentage"
            )
        ) / count($progressRows),
        1
    )

    : 0;

$totalReviews = (int)(
    $reviewRows[0]["TotalReviews"] ?? 0
);

$averageRating = $reviewRows[0]["AverageRating"] ?? null;

$completedPayments = 0;

$pendingPayments = 0;

$failedPayments = 0;

$refundedPayments = 0;

foreach ($paymentRows as $payment) {

    switch ($payment["Status"]) {

        case "Completed":
            $completedPayments = (float)$payment["Amount"];
            break;

        case "Pending":
            $pendingPayments = (float)$payment["Amount"];
            break;

        case "Failed":
            $failedPayments = (float)$payment["Amount"];
            break;

        case "Refunded":
            $refundedPayments = (float)$payment["Amount"];
            break;

    }

}

$reportGroups = [

    [
        "title" => "Project Status Distribution",
        "id" => "projectReport",
        "icon" => "fa-folder-open",
        "rows" => $projectRows,
        "total" => $totalProjects,
        "link" => "manage_projects.php"
    ],

    [
        "title" => "Proposal Analysis",
        "id" => "proposalReport",
        "icon" => "fa-file-contract",
        "rows" => $proposalRows,
        "total" => $totalProposals,
        "link" => "manage_proposals.php"
    ],

    [
        "title" => "Assignment Status",
        "id" => "assignmentReport",
        "icon" => "fa-user-check",
        "rows" => $assignmentRows,
        "total" => $totalAssignments,
        "link" => "assignments.php"
    ],

    [
        "title" => "Freelancer Availability",
        "id" => "freelancerReport",
        "icon" => "fa-users",
        "rows" => $freelancerRows,
        "total" => $totalFreelancers,
        "link" => "freelancers.php"
    ]

];

$exportRows = [
    ["Category", "Metric", "Value"],
    ["Projects", "Total Projects", $totalProjects],
    ["Projects", "Total Budget (LKR)", $totalBudget],
    ["Proposals", "Total Proposals", $totalProposals],
    ["Proposals", "Acceptance Rate (%)", $acceptanceRate],
    ["Assignments", "Total Assignments", $totalAssignments],
    ["Progress", "Average Progress (%)", $averageProgress],
    ["Freelancers", "Total Freelancers", $totalFreelancers],
    ["Reviews", "Total Reviews", $totalReviews],
    ["Reviews", "Average Rating", $averageRating ?? "N/A"],
    ["Payments", "Total Transactions", $totalPayments]
];

foreach ($reportGroups as $group) {

    foreach ($group["rows"] as $row) {

        $exportRows[] = [
            $group["title"],
            $row["Status"],
            $row["Total"]
        ];

        if (isset($row["Amount"])) {

            $exportRows[] = [
                $group["title"],
                $row["Status"] . " Budget (LKR)",
                $row["Amount"]
            ];

        }

    }

}

foreach ($paymentRows as $row) {

    $exportRows[] = [
        "Payments",
        $row["Status"] . " Count",
        $row["Total"]
    ];

    $exportRows[] = [
        "Payments",
        $row["Status"] . " Amount (LKR)",
        $row["Amount"]
    ];

}

foreach ($progressRows as $row) {

    $exportRows[] = [
        "Assignment #" . $row["AssignmentID"],
        $row["ProjectTitle"],
        $row["ProgressPercentage"] . "%"
    ];

}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Reports & Analytics | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.report-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 25px 0;
}

.action-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #6366f1;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 12px 18px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.action-button:hover {
    background: #4f46e5;
}

.action-button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.secondary-button {
    background: #1e293b;
    border: 1px solid #475569;
}

.secondary-button:hover {
    background: #334155;
}

.report-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin-top: 25px;
}

.report-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 24px;
    margin-top: 25px;
    scroll-margin-top: 20px;
}

.report-grid .report-panel {
    margin-top: 0;
}

.report-panel h2 {
    color: white;
    font-size: 19px;
    margin-bottom: 12px;
}

.report-description {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.report-total {
    background: #1e293b;
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 25px;
}

.report-total span {
    color: #94a3b8;
    font-size: 13px;
}

.report-total strong {
    display: block;
    color: #a5b4fc;
    font-size: 30px;
    margin-top: 8px;
}

.chart-row {
    margin-bottom: 22px;
}

.chart-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 10px;
    font-size: 13px;
    color: #cbd5e1;
}

.chart-heading strong {
    color: white;
}

.chart-track {
    background: #334155;
    height: 12px;
    border-radius: 20px;
    overflow: hidden;
}

.chart-fill {
    height: 100%;
    border-radius: 20px;
}

.report-link {
    display: inline-block;
    color: #a5b4fc;
    font-size: 13px;
    text-decoration: none;
    margin-top: 12px;
}

.report-link:hover {
    text-decoration: underline;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.summary-card {
    background: #1e293b;
    border-radius: 10px;
    padding: 20px;
}

.summary-card span {
    display: block;
    color: #94a3b8;
    font-size: 13px;
    margin-bottom: 12px;
}

.summary-card strong {
    color: #e2e8f0;
    font-size: 22px;
    overflow-wrap: anywhere;
}

.table-wrapper {
    overflow-x: auto;
    margin-top: 20px;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.report-table th {
    background: #1e293b;
    color: #cbd5e1;
    font-size: 13px;
    text-align: left;
    padding: 16px;
}

.report-table td {
    padding: 16px;
    border-bottom: 1px solid #334155;
    color: #e2e8f0;
    font-size: 13px;
}

.report-table tbody tr:hover {
    background: #1e293b;
}

.payment-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
    margin: 20px 0;
}

.payment-card {
    background: #1e293b;
    border-radius: 10px;
    padding: 20px;
}

.payment-card span {
    color: #94a3b8;
    font-size: 13px;
}

.payment-card strong {
    display: block;
    font-size: 22px;
    margin-top: 12px;
    overflow-wrap: anywhere;
}

.progress-column {
    min-width: 150px;
}

.progress-value {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
}

.rating-display {
    text-align: center;
    padding: 25px;
}

.rating-display strong {
    display: block;
    font-size: 45px;
    color: #fbbf24;
    margin-bottom: 12px;
}

.rating-display p {
    color: #94a3b8;
    font-size: 14px;
    margin-top: 12px;
}

.rating-stars {
    color: #fbbf24;
    font-size: 23px;
}

.monitoring-notice {
    background: #172554;
    border: 1px solid #1e40af;
    border-radius: 8px;
    padding: 16px;
    color: #bfdbfe;
    font-size: 13px;
    line-height: 1.7;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    border-radius: 8px;
    padding: 16px;
    margin: 20px 0;
}

.report-date {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 20px;
}

.clickable-stat {
    cursor: pointer;
    transition: 0.2s;
}

.clickable-stat:hover {
    transform: translateY(-3px);
    border-color: #818cf8;
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
}

@media (max-width: 1100px) {

    .report-grid {
        grid-template-columns: 1fr;
    }

    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media (max-width: 600px) {

    .summary-grid,
    .payment-grid {
        grid-template-columns: 1fr;
    }

    .report-panel {
        padding: 16px;
    }

}

@media print {

    .client-sidebar,
    .dashboard-topbar,
    .report-toolbar,
    .dashboard-footer,
    .report-link {
        display: none !important;
    }

    .client-layout,
    .client-main,
    .dashboard-content {
        display: block !important;
        margin: 0 !important;
        padding: 10px !important;
        width: 100% !important;
    }

    body,
    .workspace-page {
        background: white !important;
        color: black !important;
    }

    .report-panel,
    .stat-card,
    .summary-card,
    .payment-card,
    .report-total,
    .welcome-banner,
    .monitoring-notice {
        background: white !important;
        color: black !important;
        border: 1px solid #cccccc !important;
        box-shadow: none !important;
        break-inside: avoid;
    }

    .report-grid {
        display: block;
    }

    .report-grid .report-panel {
        margin-top: 20px;
    }

    h1, h2, h3, p, span, strong, td, th, small {
        color: black !important;
    }

    .chart-track,
    .chart-fill {
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }

    .report-table {
        min-width: 0;
    }

    .report-table tr {
        break-inside: avoid;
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

        <a href="reports.php" class="sidebar-link active">
            <i class="fa-solid fa-chart-line"></i>
            Reports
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

        <small>Manager Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Reports & Analytics</h2>

        <p>Workspace / Performance Reports</p>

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

                REPORTS & ANALYTICS

            </span>

            <h1>Project Performance Analytics</h1>

            <p>

                Monitor project performance, freelancer
                availability, proposal outcomes and
                financial summaries.

            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-chart-pie"></i>

        </div>

    </section>

    <?php if ($loadError !== ""): ?>

        <div class="error-message">

            <?= e($loadError) ?>

            Reports may be incomplete.
            Refresh the page before exporting.

        </div>

    <?php endif; ?>

    <div class="report-toolbar">

        <button type="button"
                class="action-button"
                id="exportButton"
                <?= $loadError ? "disabled" : "" ?>>

            <i class="fa-solid fa-file-csv"></i>

            Export CSV

        </button>

        <button type="button"
                class="action-button secondary-button"
                onclick="window.print()"
                <?= $loadError ? "disabled" : "" ?>>

            <i class="fa-solid fa-print"></i>

            Print Report / Save PDF

        </button>

        <a href="reports.php"
           class="action-button secondary-button">

            <i class="fa-solid fa-rotate"></i>

            Refresh Data

        </a>

    </div>

    <section class="stats-grid">

        <div class="stat-card clickable-stat"
             data-target="projectReport"
             role="button"
             tabindex="0">

            <div class="stat-icon purple">

                <i class="fa-solid fa-folder-open"></i>

            </div>

            <p>Total Projects</p>

            <h2><?= $loadError ? "N/A" : $totalProjects ?></h2>

            <small>All platform projects</small>

        </div>

        <div class="stat-card clickable-stat"
             data-target="proposalReport"
             role="button"
             tabindex="0">

            <div class="stat-icon blue">

                <i class="fa-solid fa-file-contract"></i>

            </div>

            <p>Total Proposals</p>

            <h2><?= $loadError ? "N/A" : $totalProposals ?></h2>

            <small>Submitted freelancer proposals</small>

        </div>

        <div class="stat-card clickable-stat"
             data-target="assignmentReport"
             role="button"
             tabindex="0">

            <div class="stat-icon orange">

                <i class="fa-solid fa-user-check"></i>

            </div>

            <p>Total Assignments</p>

            <h2><?= $loadError ? "N/A" : $totalAssignments ?></h2>

            <small>Created project assignments</small>

        </div>

        <div class="stat-card clickable-stat"
             data-target="progressReport"
             role="button"
             tabindex="0">

            <div class="stat-icon green">

                <i class="fa-solid fa-chart-line"></i>

            </div>

            <p>Average Progress</p>

            <h2>

                <?= $loadError
                    ? "N/A"
                    : number_format($averageProgress, 1) . "%" ?>

            </h2>

            <small>Latest assignment progress</small>

        </div>

    </section>

    <section class="report-panel">

        <h2>

            <i class="fa-solid fa-gauge-high"></i>

            Performance Overview

        </h2>

        <div class="summary-grid">

            <div class="summary-card">

                <span>Total Project Budget</span>

                <strong>

                    <?= $loadError
                        ? "N/A"
                        : money($totalBudget) ?>

                </strong>

            </div>

            <div class="summary-card">

                <span>Proposal Acceptance Rate</span>

                <strong style="color:#34d399;">

                    <?= $loadError
                        ? "N/A"
                        : number_format($acceptanceRate, 2) . "%" ?>

                </strong>

            </div>

            <div class="summary-card">

                <span>Registered Freelancers</span>

                <strong style="color:#a5b4fc;">

                    <?= $loadError
                        ? "N/A"
                        : $totalFreelancers ?>

                </strong>

            </div>

        </div>

    </section>

    <div class="report-grid">

        <?php foreach ($reportGroups as $group): ?>

            <section class="report-panel"
                     id="<?= e($group["id"]) ?>">

                <h2>

                    <i class="fa-solid <?= e($group["icon"]) ?>"></i>

                    <?= e($group["title"]) ?>

                </h2>

                <div class="report-total">

                    <span>Total Records</span>

                    <strong>

                        <?= $loadError
                            ? "N/A"
                            : $group["total"] ?>

                    </strong>

                </div>

                <?php if (empty($group["rows"])): ?>

                    <p class="report-description">

                        No records available.

                    </p>

                <?php endif; ?>

                <?php foreach ($group["rows"] as $row): ?>

                    <?php

                    $percent = percentage(
                        $row["Total"],
                        $group["total"]
                    );

                    ?>

                    <div class="chart-row">

                        <div class="chart-heading">

                            <span>

                                <?= e($row["Status"]) ?>

                            </span>

                            <strong>

                                <?= (int)$row["Total"] ?>

                                (<?= number_format($percent, 1) ?>%)

                            </strong>

                        </div>

                        <div class="chart-track"
                             role="progressbar"
                             aria-label="<?= e($row["Status"]) ?>"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             aria-valuenow="<?= $percent ?>">

                            <div class="chart-fill"
                                 style="width:<?= $percent ?>%;
                                 background:<?= chartColor($row["Status"]) ?>;">

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

                <a href="<?= e($group["link"]) ?>"
                   class="report-link">

                    View Detailed Records

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </section>

        <?php endforeach; ?>

    </div>

    <section class="report-panel">

        <h2>

            <i class="fa-solid fa-coins"></i>

            Project Budget Analysis

        </h2>

        <p class="report-description">

            Distribution of registered project budgets
            according to current project status.

        </p>

        <div class="table-wrapper">

            <table class="report-table">

                <thead>

                    <tr>

                        <th>Project Status</th>

                        <th>Total Projects</th>

                        <th>Total Budget</th>

                        <th>Budget Share</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($projectRows as $row): ?>

                        <tr>

                            <td><?= e($row["Status"]) ?></td>

                            <td><?= (int)$row["Total"] ?></td>

                            <td><?= money($row["Amount"]) ?></td>

                            <td>

                                <?= number_format(
                                    percentage(
                                        $row["Amount"],
                                        $totalBudget
                                    ),
                                    2
                                ) ?>%

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

    <section class="report-panel"
             id="progressReport">

        <h2>

            <i class="fa-solid fa-bars-progress"></i>

            Assignment Progress Report

        </h2>

        <p class="report-description">

            Latest recorded progress percentage for
            each project assignment.

        </p>

        <div class="table-wrapper">

            <table class="report-table">

                <thead>

                    <tr>

                        <th>Assignment ID</th>

                        <th>Project</th>

                        <th>Freelancer</th>

                        <th>Status</th>

                        <th>Progress</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($progressRows as $row): ?>

                        <?php

                        $progress = max(
                            0,
                            min(
                                100,
                                (int)$row["ProgressPercentage"]
                            )
                        );

                        ?>

                        <tr>

                            <td>

                                #<?= (int)$row["AssignmentID"] ?>

                            </td>

                            <td>

                                <a class="report-link"
                                   href="project_progress.php?assignment_id=<?= (int)$row["AssignmentID"] ?>">

                                    <?= e($row["ProjectTitle"]) ?>

                                </a>

                            </td>

                            <td>

                                <?= e($row["FreelancerName"]) ?>

                            </td>

                            <td>

                                <?= e($row["AssignmentStatus"]) ?>

                            </td>

                            <td class="progress-column">

                                <div class="progress-value">

                                    <span>Progress</span>

                                    <strong><?= $progress ?>%</strong>

                                </div>

                                <div class="chart-track">

                                    <div class="chart-fill"
                                         style="width:<?= $progress ?>%;
                                         background:<?= $progress === 100
                                            ? "#22c55e"
                                            : "#818cf8" ?>;">

                                    </div>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($progressRows)): ?>

                        <tr>

                            <td colspan="5">

                                No assignment records available.

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <section class="report-panel">

        <h2>

            <i class="fa-solid fa-wallet"></i>

            Payment Summary

        </h2>

        <p class="report-description">

            Overview of recorded payment transactions
            across project assignments.

        </p>

        <div class="payment-grid">

            <div class="payment-card">

                <span>Completed Payments</span>

                <strong style="color:#34d399;">

                    <?= $loadError
                        ? "N/A"
                        : money($completedPayments) ?>

                </strong>

            </div>

            <div class="payment-card">

                <span>Pending Payments</span>

                <strong style="color:#fbbf24;">

                    <?= $loadError
                        ? "N/A"
                        : money($pendingPayments) ?>

                </strong>

            </div>

            <div class="payment-card">

                <span>Failed Payments</span>

                <strong style="color:#f87171;">

                    <?= $loadError
                        ? "N/A"
                        : money($failedPayments) ?>

                </strong>

            </div>

            <div class="payment-card">

                <span>Refunded Payments</span>

                <strong style="color:#c084fc;">

                    <?= $loadError
                        ? "N/A"
                        : money($refundedPayments) ?>

                </strong>

            </div>

        </div>

        <div class="table-wrapper">

            <table class="report-table">

                <thead>

                    <tr>

                        <th>Payment Status</th>

                        <th>Total Transactions</th>

                        <th>Total Amount</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($paymentRows as $row): ?>

                        <tr>

                            <td>

                                <?= e($row["Status"]) ?>

                            </td>

                            <td>

                                <?= (int)$row["Total"] ?>

                            </td>

                            <td>

                                <?= money($row["Amount"]) ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <div class="monitoring-notice">

            <i class="fa-solid fa-circle-info"></i>

            Payment figures represent database records
            in the coursework demonstration system.
            This report does not process real payments.

        </div>

    </section>

    <section class="report-panel">

        <h2>

            <i class="fa-solid fa-star"></i>

            Client Satisfaction Report

        </h2>

        <div class="rating-display">

            <strong>

                <?= $loadError || $averageRating === null
                    ? "N/A"
                    : number_format((float)$averageRating, 2) . " / 5" ?>

            </strong>

            <?php if (!$loadError && $averageRating !== null): ?>

                <div class="rating-stars">

                    <?php

                    $roundedRating = round(
                        (float)$averageRating * 2
                    ) / 2;

                    ?>

                    <?php for ($i = 1; $i <= 5; $i++): ?>

                        <?php if ($roundedRating >= $i): ?>

                            <i class="fa-solid fa-star"></i>

                        <?php elseif ($roundedRating >= $i - 0.5): ?>

                            <i class="fa-solid fa-star-half-stroke"></i>

                        <?php else: ?>

                            <i class="fa-regular fa-star"></i>

                        <?php endif; ?>

                    <?php endfor; ?>

                </div>

            <?php endif; ?>

            <p>

                Based on

                <?= $loadError ? "N/A" : $totalReviews ?>

                submitted client reviews.

            </p>

        </div>

    </section>

    <p class="report-date">

        <i class="fa-solid fa-clock"></i>

        Report generated:

        <?= e(date("d M Y, h:i A")) ?>

    </p>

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

const reportRows = <?= json_encode(
    $exportRows,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>;

function escapeCSV(value) {

    let text = String(value ?? "");

    if (/^[\s]*[=+\-@]/.test(text) ||
        /^[\t\r\n]/.test(text)) {

        text = "'" + text;

    }

    return '"' + text.replace(/"/g, '""') + '"';

}

document.getElementById("exportButton")
    .addEventListener("click", function() {

        const csv = reportRows.map(function(row) {

            return row.map(escapeCSV).join(",");

        }).join("\r\n");

        const blob = new Blob(
            ["\uFEFF" + csv],
            {type: "text/csv;charset=utf-8;"}
        );

        const url = URL.createObjectURL(blob);

        const link = document.createElement("a");

        link.href = url;

        link.download = "Innovexa_Manager_Report.csv";

        document.body.appendChild(link);

        link.click();

        link.remove();

        setTimeout(function() {

            URL.revokeObjectURL(url);

        }, 1000);

    });

document.querySelectorAll(".clickable-stat")
    .forEach(function(card) {

        function openReport() {

            const target = document.getElementById(
                card.dataset.target
            );

            if (target) {

                target.scrollIntoView({
                    behavior: "smooth",
                    block: "start"
                });

            }

        }

        card.addEventListener("click", openReport);

        card.addEventListener("keydown", function(event) {

            if (
                event.key === "Enter" ||
                event.key === " "
            ) {

                event.preventDefault();

                openReport();

            }

        });

    });

</script>

</body>

</html>