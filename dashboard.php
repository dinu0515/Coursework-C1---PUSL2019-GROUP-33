<?php

require_once __DIR__ . "/../includes/auth_check.php";

requireRole("Manager");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];

$fullName = $_SESSION["full_name"] ?? "Manager";

$error = "";

$accountStmt = sqlsrv_query($conn, "
    SELECT UserID
    FROM dbo.Users
    WHERE UserID = ?
    AND UserRole = 'Manager'
    AND AccountStatus = 'Active'
", [$userId]);

if ($accountStmt === false) {

    http_response_code(500);

    exit("Unable to verify manager account.");

}

$account = sqlsrv_fetch_array(
    $accountStmt,
    SQLSRV_FETCH_ASSOC
);

sqlsrv_free_stmt($accountStmt);

if (!$account) {

    http_response_code(403);

    exit("Manager access denied.");

}

$totalProjects = "N/A";
$assignedProjects = "N/A";
$inProgressProjects = "N/A";
$completedProjects = "N/A";

$statsSql = "
    SELECT
        COUNT(*) AS TotalProjects,

        (
            SELECT COUNT(DISTINCT ProjectID)
            FROM dbo.Assignments
        ) AS AssignedProjects,

        COALESCE(SUM(
            CASE
                WHEN ProjectStatus = 'In Progress'
                THEN 1 ELSE 0
            END
        ), 0) AS InProgressProjects,

        COALESCE(SUM(
            CASE
                WHEN ProjectStatus = 'Completed'
                THEN 1 ELSE 0
            END
        ), 0) AS CompletedProjects

    FROM dbo.Projects
";

$statsStmt = sqlsrv_query($conn, $statsSql);

if ($statsStmt !== false) {

    $stats = sqlsrv_fetch_array(
        $statsStmt,
        SQLSRV_FETCH_ASSOC
    );

    if ($stats) {

        $totalProjects =
            (int)$stats["TotalProjects"];

        $assignedProjects =
            (int)$stats["AssignedProjects"];

        $inProgressProjects =
            (int)$stats["InProgressProjects"];

        $completedProjects =
            (int)$stats["CompletedProjects"];

    } else {

        $error = "Unable to retrieve dashboard statistics.";

    }

    sqlsrv_free_stmt($statsStmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve dashboard statistics.";

}

$recentProjects = [];

$projectsError = "";

$recentSql = "
    SELECT TOP 5
        p.ProjectID,
        p.ProjectTitle,
        p.Budget,
        p.ProjectStatus,
        p.CreatedDate,
        p.Deadline,
        u.FullName AS ClientName

    FROM dbo.Projects p

    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID

    INNER JOIN dbo.Users u
        ON c.UserID = u.UserID

    ORDER BY
        p.CreatedDate DESC,
        p.ProjectID DESC
";

$recentStmt = sqlsrv_query($conn, $recentSql);

if ($recentStmt !== false) {

    while (true) {

        $row = sqlsrv_fetch_array(
            $recentStmt,
            SQLSRV_FETCH_ASSOC
        );

        if ($row === null) {
            break;
        }

        if ($row === false) {

            $projectsError =
                "Unable to retrieve all recent projects.";

            break;

        }

        $recentProjects[] = $row;

    }

    sqlsrv_free_stmt($recentStmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

    $projectsError =
        "Unable to retrieve recent projects.";

}

function formatDate($date) {

    if ($date instanceof DateTimeInterface) {

        return $date->format("d M Y");

    }

    return $date ?: "Not specified";

}

function statusClass($status) {

    switch ($status) {

        case "Open":
            return "status-open";

        case "In Progress":
            return "status-progress";

        case "Completed":
            return "status-completed";

        case "Cancelled":
            return "status-cancelled";

        default:
            return "status-default";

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

    <title>Manager Dashboard | Innovexa</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/workspace.css">

    <link rel="stylesheet"
          href="../assets/css/projects.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.clickable-card {

    display: block;

    color: inherit;

    text-decoration: none;

    cursor: pointer;

    transition: 0.2s;

}

.clickable-card:hover {

    transform: translateY(-4px);

    border-color: #818cf8;

    box-shadow: 0 8px 24px rgba(99,102,241,0.12);

}

.clickable-card:focus-visible {

    outline: 2px solid #818cf8;

    outline-offset: 3px;

}

.table-wrapper {

    width: 100%;

    overflow-x: auto;

    margin-top: 20px;

}

.projects-table {

    width: 100%;

    border-collapse: collapse;

    font-size: 14px;

    color: #e2e8f0;

}

.projects-table th {

    padding: 15px;

    background: #1e293b;

    color: #94a3b8;

    text-align: left;

    white-space: nowrap;

}

.projects-table td {

    padding: 17px 15px;

    border-bottom: 1px solid #334155;

    vertical-align: middle;

}

.projects-table tbody tr:hover {

    background: #1e293b;

}

.project-title {

    color: #ffffff;

    font-weight: 600;

    display: block;

    margin-bottom: 6px;

}

.project-id {

    color: #94a3b8;

    font-size: 12px;

}

.project-budget {

    color: #a5b4fc;

    font-weight: 600;

    white-space: nowrap;

}

.project-status {

    display: inline-block;

    padding: 7px 12px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: 600;

    white-space: nowrap;

}

.status-open {

    background: #1e3a8a;

    color: #93c5fd;

}

.status-progress {

    background: #78350f;

    color: #fcd34d;

}

.status-completed {

    background: #064e3b;

    color: #6ee7b7;

}

.status-cancelled {

    background: #7f1d1d;

    color: #fca5a5;

}

.status-default {

    background: #334155;

    color: #cbd5e1;

}

.view-button {

    display: inline-flex;

    align-items: center;

    gap: 7px;

    background: #312e81;

    color: #c7d2fe;

    padding: 9px 13px;

    border-radius: 7px;

    text-decoration: none;

    font-size: 13px;

    white-space: nowrap;

}

.view-button:hover {

    background: #4338ca;

    color: white;

}

.section-header-flex {

    display: flex;

    justify-content: space-between;

    align-items: center;

    flex-wrap: wrap;

    gap: 15px;

}

.view-all-button {

    display: inline-flex;

    align-items: center;

    gap: 8px;

    background: #6366f1;

    color: white;

    border-radius: 8px;

    padding: 11px 16px;

    font-size: 13px;

    font-weight: 600;

    text-decoration: none;

}

.view-all-button:hover {

    background: #4f46e5;

}

.error-message {

    background: #7f1d1d;

    color: #fecaca;

    padding: 16px;

    border-radius: 8px;

    margin: 20px 0;

}

.logout-link {

    color: #f87171;

    cursor: pointer;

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
            <a href="../index.php" class="sidebar-link">
    <i class="fa-solid fa-house"></i>
    Back to Home
</a>

            <a href="dashboard.php"
               class="sidebar-link active">

                <i class="fa-solid fa-table-columns"></i>

                Dashboard

            </a>

            <a href="manage_projects.php"
               class="sidebar-link">

                <i class="fa-solid fa-folder-open"></i>

                Manage Projects

            </a>

            <a href="assignments.php"
               class="sidebar-link">

                <i class="fa-solid fa-user-check"></i>

                Project Assignments

            </a>

            <a href="manage_proposals.php"
               class="sidebar-link">

                <i class="fa-solid fa-file-contract"></i>

                Manage Proposals

            </a>

            <a href="project_progress.php"
               class="sidebar-link">

                <i class="fa-solid fa-bars-progress"></i>

                Project Progress

            </a>

            <a href="freelancers.php"
               class="sidebar-link">

                <i class="fa-solid fa-users"></i>

                Freelancers

            </a>

            <a href="reports.php"
               class="sidebar-link">

                <i class="fa-solid fa-chart-line"></i>

                Reports

            </a>

            <p class="sidebar-label">ACCOUNT</p>

            <a href="profile.php"
               class="sidebar-link">

                <i class="fa-solid fa-user"></i>

                My Profile

            </a>

            <a href="settings.php"
               class="sidebar-link">

                <i class="fa-solid fa-gear"></i>

                Settings

            </a>

            <form action="../auth/logout.php"
                  method="POST">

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
            <a href="../index.php"
   title="Back to Home"
   aria-label="Back to Home"
   style="display: inline-flex;
          align-items: center;
          justify-content: center;
          width: 42px;
          height: 42px;
          background: #1e293b;
          color: #a5b4fc;
          border: 1px solid #334155;
          border-radius: 10px;
          margin-right: 15px;
          font-size: 19px;
          text-decoration: none;">

    <i class="fa-solid fa-house"></i>

</a>

            <div>

                <h2>Dashboard</h2>

                <p>Workspace / Overview</p>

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

                        MANAGER WORKSPACE

                    </span>

                    <h1>

                        Welcome back, <?= e($fullName) ?>!

                    </h1>

                    <p>

                        Manage AI projects, coordinate freelancers
                        and monitor project performance.

                    </p>

                </div>

                <div class="welcome-icon">

                    <i class="fa-solid fa-diagram-project"></i>

                </div>

            </section>

            <?php if ($error !== ""): ?>

                <div class="error-message">

                    <?= e($error) ?>

                </div>

            <?php endif; ?>

            <section class="stats-grid">

                <a href="manage_projects.php"
                   class="stat-card clickable-card">

                    <div class="stat-icon purple">

                        <i class="fa-solid fa-folder-open"></i>

                    </div>

                    <p>Total Projects</p>

                    <h2><?= e($totalProjects) ?></h2>

                    <small>All platform projects</small>

                </a>

                <a href="assignments.php"
                   class="stat-card clickable-card">

                    <div class="stat-icon blue">

                        <i class="fa-solid fa-user-check"></i>

                    </div>

                    <p>Assigned Projects</p>

                    <h2><?= e($assignedProjects) ?></h2>

                    <small>Projects assigned to freelancers</small>

                </a>

                <a href="manage_projects.php?status=In%20Progress"
                   class="stat-card clickable-card">

                    <div class="stat-icon orange">

                        <i class="fa-solid fa-spinner"></i>

                    </div>

                    <p>In Progress</p>

                    <h2><?= e($inProgressProjects) ?></h2>

                    <small>Currently ongoing projects</small>

                </a>

                <a href="manage_projects.php?status=Completed"
                   class="stat-card clickable-card">

                    <div class="stat-icon green">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <p>Completed Projects</p>

                    <h2><?= e($completedProjects) ?></h2>

                    <small>Successfully completed projects</small>

                </a>

            </section>

            <section class="quick-actions">

                <div class="section-heading">

                    <h2>Quick Actions</h2>

                    <p>

                        Access important project management features.

                    </p>

                </div>

                <div class="quick-actions-grid">

                    <a href="manage_projects.php"
                       class="quick-action-card clickable-card">

                        <i class="fa-solid fa-folder-open"></i>

                        <h3>Manage Projects</h3>

                        <p>

                            View and manage platform projects.

                        </p>

                    </a>

                    <a href="assignments.php"
                       class="quick-action-card clickable-card">

                        <i class="fa-solid fa-user-plus"></i>

                        <h3>Assign Freelancers</h3>

                        <p>

                            Coordinate freelancer project assignments.

                        </p>

                    </a>

                    <a href="project_progress.php"
                       class="quick-action-card clickable-card">

                        <i class="fa-solid fa-chart-line"></i>

                        <h3>Monitor Progress</h3>

                        <p>

                            Track project milestones and performance.

                        </p>

                    </a>

                </div>

            </section>

            <section class="recent-section">

                <div class="section-header-flex">

                    <div class="section-heading">

                        <h2>Recent Projects</h2>

                        <p>

                            Monitor the latest projects on the platform.

                        </p>

                    </div>

                    <a href="manage_projects.php"
                       class="view-all-button">

                        View All Projects

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

                <?php if ($projectsError !== ""): ?>

                    <div class="error-message">

                        <?= e($projectsError) ?>

                    </div>

                <?php elseif (empty($recentProjects)): ?>

                    <div class="empty-state">

                        <i class="fa-solid fa-diagram-project"></i>

                        <h3>No Projects Found</h3>

                        <p>

                            Projects will appear here when
                            clients publish new projects.

                        </p>

                    </div>

                <?php else: ?>

                    <div class="table-wrapper">

                        <table class="projects-table">

                            <thead>

                                <tr>

                                    <th>Project</th>

                                    <th>Client</th>

                                    <th>Budget</th>

                                    <th>Deadline</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                            <?php foreach ($recentProjects as $project): ?>

                                <tr>

                                    <td>

                                        <span class="project-title">

                                            <?= e($project["ProjectTitle"]) ?>

                                        </span>

                                        <span class="project-id">

                                            Project #<?= (int)$project["ProjectID"] ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= e($project["ClientName"]) ?>

                                    </td>

                                    <td class="project-budget">

                                        LKR <?= number_format(
                                            (float)$project["Budget"],
                                            2
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= e(formatDate(
                                            $project["Deadline"]
                                        )) ?>

                                    </td>

                                    <td>

                                        <span class="project-status <?= e(
                                            statusClass(
                                                $project["ProjectStatus"]
                                            )
                                        ) ?>">

                                            <?= e(
                                                $project["ProjectStatus"]
                                                ?? "Unknown"
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <a href="manage_projects.php?project_id=<?= (int)$project["ProjectID"] ?>"
                                           class="view-button">

                                            <i class="fa-solid fa-eye"></i>

                                            View

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>

        </main>

        <footer class="dashboard-footer">

            <p>

                &copy; <?= date("Y") ?> Innovexa.

                All rights reserved.

            </p>

        </footer>

    </div>

</div>

</body>

</html>