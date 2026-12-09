<?php

require_once __DIR__ . "/../includes/auth_check.php";

requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$fullName = e($_SESSION["full_name"] ?? "Client");
$userId = (int)$_SESSION["user_id"];

$totalProjects = "N/A";
$activeProjects = "N/A";
$totalProposals = "N/A";
$completedProjects = "N/A";

$recentProjects = [];

$sql = "
    SELECT
        COUNT(*) AS TotalProjects,
        COUNT(CASE
            WHEN p.ProjectStatus IN ('Open', 'In Progress')
            THEN 1
        END) AS ActiveProjects,
        COUNT(CASE
            WHEN p.ProjectStatus = 'Completed'
            THEN 1
        END) AS CompletedProjects
    FROM dbo.Projects p
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    WHERE c.UserID = ?
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt !== false) {

    $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

    if ($row) {

        $totalProjects = (int)$row["TotalProjects"];
        $activeProjects = (int)$row["ActiveProjects"];
        $completedProjects = (int)$row["CompletedProjects"];

    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

}

$sql = "
    SELECT COUNT(*) AS TotalProposals
    FROM dbo.Proposals pr
    INNER JOIN dbo.Projects p
        ON pr.ProjectID = p.ProjectID
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    WHERE c.UserID = ?
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt !== false) {

    $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

    if ($row) {
        $totalProposals = (int)$row["TotalProposals"];
    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

}

$sql = "
    SELECT TOP 5
        p.ProjectID,
        p.ProjectTitle,
        p.Budget,
        p.ProjectStatus,
        p.Deadline
    FROM dbo.Projects p
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    WHERE c.UserID = ?
    ORDER BY p.ProjectID DESC
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

$recentProjectsError = false;

if ($stmt !== false) {

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $recentProjects[] = $row;

    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));
    $recentProjectsError = true;

}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Client Dashboard | Innovexa</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/workspace.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>

        a.stat-card,
        a.quick-action-card {
            display: block;
            text-decoration: none;
            color: inherit;
            cursor: pointer;
            transition: transform 0.2s ease,
                        border-color 0.2s ease;
        }

        a.stat-card:hover,
        a.quick-action-card:hover {
            transform: translateY(-3px);
            border-color: #818cf8;
        }

        a.stat-card:focus-visible,
        a.quick-action-card:focus-visible {
            outline: 2px solid #818cf8;
            outline-offset: 3px;
        }

        .project-table-wrapper {
            overflow-x: auto;
            margin-top: 20px;
        }

        .project-table {
            width: 100%;
            border-collapse: collapse;
            color: #e2e8f0;
            text-align: left;
        }

        .project-table th {
            background: #202a3d;
            color: #94a3b8;
            padding: 16px;
            font-size: 13px;
        }

        .project-table td {
            padding: 16px;
            border-bottom: 1px solid #293244;
            font-size: 14px;
        }

        .project-table tr:hover {
            background: #1c2638;
        }

        .project-status {
            display: inline-block;
            background: #312e81;
            color: #c7d2fe;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
        }

        .view-button {
            display: inline-block;
            background: #6366f1;
            color: white;
            text-decoration: none;
            padding: 9px 16px;
            border-radius: 8px;
            font-size: 13px;
        }

        .view-button:hover {
            background: #4f46e5;
        }

        .view-all {
            display: inline-block;
            color: #a5b4fc;
            text-decoration: none;
            margin-top: 20px;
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

        <a href="../index.php"
   class="home-icon"
   title="Back to Home"
   aria-label="Back to Home">
    <i class="fa-solid fa-house"></i>
</a>

            <p class="sidebar-label">WORKSPACE</p>

            <a href="dashboard.php"
               class="sidebar-link active">

                <i class="fa-solid fa-table-columns"></i>
                Dashboard

            </a>

            <a href="my_projects.php"
               class="sidebar-link">

                <i class="fa-solid fa-folder-open"></i>
                My Projects

            </a>

            <a href="create_project.php"
               class="sidebar-link">

                <i class="fa-solid fa-circle-plus"></i>
                Create Project

            </a>

            <a href="browse_freelancers.php"
               class="sidebar-link">

                <i class="fa-solid fa-users"></i>
                Browse Freelancers

            </a>

            <a href="manage_proposals.php"
               class="sidebar-link">

                <i class="fa-solid fa-file-lines"></i>
                Proposals

            </a>

            <a href="project_progress.php"
               class="sidebar-link">

                <i class="fa-solid fa-chart-line"></i>
                Project Progress

            </a>

            <a href="payments.php"
               class="sidebar-link">

                <i class="fa-solid fa-credit-card"></i>
                Payments

            </a>

            <a href="payment_history.php"
               class="sidebar-link">

                <i class="fa-solid fa-clock-rotate-left"></i>
                Payment History

            </a>

            <a href="reviews.php"
               class="sidebar-link">

                <i class="fa-solid fa-star"></i>
                Reviews &amp; Ratings

            </a>

            <a href="submit_complaint.php"
               class="sidebar-link">

                <i class="fa-solid fa-triangle-exclamation"></i>
                Submit Complaint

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

                <h2>Dashboard</h2>

                <p>Workspace / Overview</p>

            </div>

            <div class="dashboard-user">

                <div class="user-avatar">

                    <i class="fa-solid fa-user"></i>

                </div>

                <div>

                    <strong><?php echo $fullName; ?></strong>

                    <p>Client Account</p>

                </div>

            </div>

        </header>

        <main class="dashboard-content">

            <section class="welcome-banner">

                <div>

                    <span class="welcome-label">
                        CLIENT WORKSPACE
                    </span>

                    <h1>
                        Welcome back, <?php echo $fullName; ?>!
                    </h1>

                    <p>
                        Manage your AI projects, discover talented
                        freelancers and grow your business.
                    </p>

                </div>

                <div class="welcome-icon">

                    <i class="fa-solid fa-layer-group"></i>

                </div>

            </section>

            <section class="stats-grid">

                <a href="my_projects.php"
                   class="stat-card">

                    <div class="stat-icon purple">

                        <i class="fa-solid fa-folder"></i>

                    </div>

                    <p>Total Projects</p>

                    <h2><?php echo $totalProjects; ?></h2>

                    <small>All your projects</small>

                </a>

                <a href="my_projects.php?status=Active"
                   class="stat-card">

                    <div class="stat-icon blue">

                        <i class="fa-solid fa-spinner"></i>

                    </div>

                    <p>Active Projects</p>

                    <h2><?php echo $activeProjects; ?></h2>

                    <small>Open and ongoing projects</small>

                </a>

                <a href="manage_proposals.php"
                   class="stat-card">

                    <div class="stat-icon orange">

                        <i class="fa-solid fa-file-lines"></i>

                    </div>

                    <p>Proposals</p>

                    <h2><?php echo $totalProposals; ?></h2>

                    <small>Freelancer submissions</small>

                </a>

                <a href="my_projects.php?status=Completed"
                   class="stat-card">

                    <div class="stat-icon green">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <p>Completed Projects</p>

                    <h2><?php echo $completedProjects; ?></h2>

                    <small>Successfully delivered</small>

                </a>

            </section>

            <section class="quick-actions">

                <div class="section-heading">

                    <h2>Quick Actions</h2>

                    <p>Access your most important features.</p>

                </div>

                <div class="quick-actions-grid">

                    <a href="create_project.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-circle-plus"></i>

                        <h3>Create Project</h3>

                        <p>Publish a new AI project.</p>

                    </a>

                    <a href="browse_freelancers.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-users"></i>

                        <h3>Browse Freelancers</h3>

                        <p>Find the right AI professionals.</p>

                    </a>

                    <a href="manage_proposals.php"
                       class="quick-action-card">

                        <i class="fa-solid fa-file-contract"></i>

                        <h3>Manage Proposals</h3>

                        <p>Review freelancer submissions.</p>

                    </a>

                </div>

            </section>

            <section class="recent-section">

                <div class="section-heading">

                    <h2>Recent Projects</h2>

                    <p>Keep track of your latest projects.</p>

                </div>

                <?php if ($recentProjectsError): ?>

                    <p>Unable to retrieve recent projects.</p>

                <?php elseif (empty($recentProjects)): ?>

                    <div class="empty-state">

                        <i class="fa-solid fa-folder-open"></i>

                        <h3>No Projects Yet</h3>

                        <p>
                            Publish your first AI project
                            to get started.
                        </p>

                        <a href="create_project.php"
                           class="view-button">

                            Create Project

                        </a>

                    </div>

                <?php else: ?>

                    <div class="project-table-wrapper">

                        <table class="project-table">

                            <thead>

                                <tr>
                                    <th>Project Title</th>
                                    <th>Budget</th>
                                    <th>Status</th>
                                    <th>Deadline</th>
                                    <th>Action</th>
                                </tr>

                            </thead>

                            <tbody>

                            <?php foreach ($recentProjects as $project): ?>

                                <tr>

                                    <td>
                                        <?php echo e($project["ProjectTitle"]); ?>
                                    </td>

                                    <td>
                                        LKR <?php echo number_format(
                                            (float)$project["Budget"], 2
                                        ); ?>
                                    </td>

                                    <td>

                                        <span class="project-status">

                                            <?php echo e(
                                                $project["ProjectStatus"]
                                            ); ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?php

                                        echo $project["Deadline"] instanceof DateTimeInterface
                                            ? e($project["Deadline"]->format("Y-m-d"))
                                            : e($project["Deadline"] ?? "N/A");

                                        ?>

                                    </td>

                                    <td>

                                        <a href="project_details.php?id=<?php
                                            echo (int)$project["ProjectID"];
                                        ?>" class="view-button">

                                            View

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <a href="my_projects.php"
                       class="view-all">

                        View All Projects
                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                <?php endif; ?>

            </section>

        </main>

        <footer class="dashboard-footer">

            <p>
                &copy; <?php echo date("Y"); ?> Innovexa.
                All rights reserved.
            </p>

        </footer>

    </div>

</div>

</body>

</html>