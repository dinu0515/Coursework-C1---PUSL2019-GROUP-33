<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function formatDate($date) {
    if ($date instanceof DateTimeInterface) {
        return $date->format("d M Y, h:i A");
    }

    return $date ? (string)$date : "Not specified";
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$projects = [];
$history = [];
$error = "";

$sql = "
    SELECT
        a.AssignmentID,
        a.AssignmentStatus,
        a.StartDate,
        a.DueDate,
        p.ProjectID,
        p.ProjectTitle,
        p.ProjectStatus,
        u.FullName AS FreelancerName,
        ISNULL(lp.ProgressPercentage, 0) AS CurrentProgress,
        ISNULL(lp.ProgressStatus, 'Pending') AS ProgressStatus,
        lp.ProgressDescription,
        lp.UpdatedDate
    FROM dbo.Assignments a
    INNER JOIN dbo.Projects p
        ON a.ProjectID = p.ProjectID
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    INNER JOIN dbo.Freelancers f
        ON a.FreelancerID = f.FreelancerID
    INNER JOIN dbo.Users u
        ON f.UserID = u.UserID
    OUTER APPLY
    (
        SELECT TOP 1
            pp.ProgressPercentage,
            pp.ProgressStatus,
            pp.ProgressDescription,
            pp.UpdatedDate
        FROM dbo.Project_Progress pp
        WHERE pp.AssignmentID = a.AssignmentID
        ORDER BY pp.UpdatedDate DESC,
                 pp.ProgressID DESC
    ) lp
    WHERE c.UserID = ?
    ORDER BY a.AssignmentID DESC
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));
    $error = "Unable to retrieve project progress.";

} else {

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $projects[] = $row;
    }

    if ($row === false) {
        $error = "Unable to retrieve all projects.";
    }

    sqlsrv_free_stmt($stmt);
}

$sql = "
    SELECT
        pp.ProgressID,
        pp.AssignmentID,
        pp.ProgressPercentage,
        pp.ProgressDescription,
        pp.ProgressStatus,
        pp.UpdatedDate,
        p.ProjectTitle,
        u.FullName AS FreelancerName
    FROM dbo.Project_Progress pp
    INNER JOIN dbo.Assignments a
        ON pp.AssignmentID = a.AssignmentID
    INNER JOIN dbo.Projects p
        ON a.ProjectID = p.ProjectID
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    INNER JOIN dbo.Freelancers f
        ON a.FreelancerID = f.FreelancerID
    INNER JOIN dbo.Users u
        ON f.UserID = u.UserID
    WHERE c.UserID = ?
    ORDER BY pp.UpdatedDate DESC,
             pp.ProgressID DESC
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));
    $error = "Unable to retrieve progress history.";

} else {

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $history[] = $row;
    }

    if ($row === false) {
        $error = "Unable to retrieve all progress updates.";
    }

    sqlsrv_free_stmt($stmt);
}

$totalProjects = count($projects);
$inProgress = 0;
$completed = 0;
$totalProgress = 0;

foreach ($projects as $project) {

    $percentage = (int)$project["CurrentProgress"];

    $totalProgress += $percentage;

    if ($percentage === 100) {
        $completed++;
    } elseif ($percentage > 0) {
        $inProgress++;
    }
}

$averageProgress = $totalProjects > 0
    ? round($totalProgress / $totalProjects, 1)
    : 0;

sqlsrv_close($conn);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Project Progress | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.progress-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.progress-panel h2 {
    color: white;
    margin-bottom: 18px;
}

.progress-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-top: 20px;
}

.progress-card h3 {
    color: white;
    margin: 12px 0;
}

.progress-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.progress-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.progress-value {
    color: #818cf8;
    font-size: 32px;
    font-weight: bold;
    margin: 15px 0;
}

.progress-track {
    height: 14px;
    width: 100%;
    background: #334155;
    border-radius: 20px;
    overflow: hidden;
    margin: 15px 0;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(
        90deg,
        #6366f1,
        #22c55e
    );
    border-radius: 20px;
}

.status-badge {
    background: #312e81;
    color: #c7d2fe;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 13px;
}

.status-completed {
    background: #064e3b;
    color: #6ee7b7;
}

.status-pending {
    background: #78350f;
    color: #fcd34d;
}

.progress-details {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(160px, 1fr)
    );
    gap: 15px;
    margin-top: 20px;
}

.progress-detail {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 15px;
}

.progress-detail span {
    color: #94a3b8;
    font-size: 13px;
}

.progress-detail h4 {
    color: white;
    margin-top: 10px;
}

.latest-update {
    margin-top: 20px;
    padding: 16px;
    background: #111827;
    border-left: 4px solid #6366f1;
    border-radius: 6px;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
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

        <a href="project_progress.php"
           class="sidebar-link active">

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

        <small>Client Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>Project Progress</h2>

        <p>Workspace / Progress Monitoring</p>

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
                PROJECT MONITORING
            </span>

            <h1>Monitor Your Project Progress</h1>

            <p>
                Track freelancer updates, project milestones
                and development progress.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-chart-line"></i>

        </div>

    </section>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?php echo e($error); ?>

        </div>

    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon purple">

                <i class="fa-solid fa-folder"></i>

            </div>

            <p>Assigned Projects</p>

            <h2><?php echo $totalProjects; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-spinner"></i>

            </div>

            <p>In Progress</p>

            <h2><?php echo $inProgress; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Progress at 100%</p>

            <h2><?php echo $completed; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-chart-pie"></i>

            </div>

            <p>Average Progress</p>

            <h2><?php echo $averageProgress; ?>%</h2>

        </div>

    </section>

    <section class="progress-panel">

        <h2>Current Project Progress</h2>

        <?php if (empty($projects) && !$error): ?>

            <div class="empty-state">

                <i class="fa-solid fa-folder-open"></i>

                <h3>No Assigned Projects Yet</h3>

                <p>
                    Project progress will appear after
                    a freelancer has been assigned.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($projects as $project): ?>

            <?php

            $percentage = max(
                0,
                min(100, (int)$project["CurrentProgress"])
            );

            $statusClass = "";

            if ($project["ProgressStatus"] === "Completed") {

                $statusClass = "status-completed";

            } elseif ($project["ProgressStatus"] === "Pending") {

                $statusClass = "status-pending";
            }

            ?>

            <div class="progress-card">

                <div class="progress-header">

                    <span>

                        Assignment #<?php echo
                            (int)$project["AssignmentID"];
                        ?>

                    </span>

                    <span class="status-badge <?php echo e($statusClass); ?>">

                        <?php echo e(
                            $project["ProgressStatus"]
                        ); ?>

                    </span>

                </div>

                <h3>

                    <?php echo e(
                        $project["ProjectTitle"]
                    ); ?>

                </h3>

                <p>

                    <i class="fa-solid fa-user"></i>

                    Freelancer:

                    <?php echo e(
                        $project["FreelancerName"]
                    ); ?>

                </p>

                <div class="progress-value">

                    <?php echo $percentage; ?>%

                </div>

                <div class="progress-track">

                    <div class="progress-fill"
                         style="width:<?php echo $percentage; ?>%">

                    </div>

                </div>

                <div class="progress-details">

                    <div class="progress-detail">

                        <span>Project ID</span>

                        <h4>

                            #<?php echo
                                (int)$project["ProjectID"];
                            ?>

                        </h4>

                    </div>

                    <div class="progress-detail">

                        <span>Project Status</span>

                        <h4>

                            <?php echo e(
                                $project["ProjectStatus"]
                            ); ?>

                        </h4>

                    </div>

                    <div class="progress-detail">

                        <span>Assignment Status</span>

                        <h4>

                            <?php echo e(
                                $project["AssignmentStatus"]
                            ); ?>

                        </h4>

                    </div>

                    <div class="progress-detail">

                        <span>Due Date</span>

                        <h4>

                            <?php echo e(
                                $project["DueDate"] instanceof DateTimeInterface
                                    ? $project["DueDate"]->format("d M Y")
                                    : ($project["DueDate"] ?? "Not specified")
                            ); ?>

                        </h4>

                    </div>

                </div>

                <div class="latest-update">

                    <h3>Latest Progress Update</h3>

                    <p>

                        <?php echo nl2br(e(
                            $project["ProgressDescription"]
                            ?? "No progress updates submitted yet."
                        )); ?>

                    </p>

                    <p>

                        <i class="fa-solid fa-clock"></i>

                        <?php echo e(
                            formatDate($project["UpdatedDate"])
                        ); ?>

                    </p>

                </div>

            </div>

        <?php endforeach; ?>

    </section>

    <section class="progress-panel">

        <h2>Progress History</h2>

        <?php if (empty($history) && !$error): ?>

            <div class="empty-state">

                <i class="fa-solid fa-clock-rotate-left"></i>

                <h3>No Progress History</h3>

                <p>
                    Freelancer progress updates
                    will appear here.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($history as $item): ?>

            <?php

            $percentage = max(
                0,
                min(100, (int)$item["ProgressPercentage"])
            );

            ?>

            <div class="progress-card">

                <div class="progress-header">

                    <h3>

                        <?php echo e(
                            $item["ProjectTitle"]
                        ); ?>

                    </h3>

                    <span class="status-badge">

                        <?php echo e(
                            $item["ProgressStatus"]
                        ); ?>

                    </span>

                </div>

                <p>

                    Freelancer:

                    <?php echo e(
                        $item["FreelancerName"]
                    ); ?>

                </p>

                <p>

                    Progress #<?php echo
                        (int)$item["ProgressID"];
                    ?>

                    |

                    Assignment #<?php echo
                        (int)$item["AssignmentID"];
                    ?>

                </p>

                <div class="progress-value">

                    <?php echo $percentage; ?>%

                </div>

                <div class="progress-track">

                    <div class="progress-fill"
                         style="width:<?php echo $percentage; ?>%">

                    </div>

                </div>

                <p>

                    <?php echo nl2br(e(
                        $item["ProgressDescription"]
                    )); ?>

                </p>

                <p style="margin-top:12px;">

                    <i class="fa-solid fa-clock"></i>

                    <?php echo e(
                        formatDate($item["UpdatedDate"])
                    ); ?>

                </p>

            </div>

        <?php endforeach; ?>

    </section>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?php echo date("Y"); ?>
        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

</body>

</html>