<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function formatDate($date) {

    if ($date instanceof DateTimeInterface) {
        return $date->format("d M Y");
    }

    return $date ? (string)$date : "Not specified";
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$projects = [];
$error = "";

$sql = "
    SELECT
        a.AssignmentID,
        a.ProjectID,
        a.StartDate,
        a.DueDate,
        a.AssignmentStatus,
        p.ProjectTitle,
        p.ProjectDescription,
        p.ProjectStatus,
        pr.ProposedBudget,
        u.FullName AS ClientName
    FROM dbo.Assignments a
    INNER JOIN dbo.Projects p
        ON a.ProjectID = p.ProjectID
    INNER JOIN dbo.Proposals pr
        ON a.ProposalID = pr.ProposalID
    INNER JOIN dbo.Freelancers f
        ON a.FreelancerID = f.FreelancerID
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    INNER JOIN dbo.Users u
        ON c.UserID = u.UserID
    WHERE f.UserID = ?
    ORDER BY a.AssignmentID DESC
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

if ($stmt === false) {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve assigned projects.";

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

$totalProjects = count($projects);
$activeProjects = 0;
$completedProjects = 0;
$totalValue = 0;

foreach ($projects as $project) {

    if (in_array(
        $project["AssignmentStatus"],
        ["Active", "In Progress"],
        true
    )) {
        $activeProjects++;
    }

    if ($project["AssignmentStatus"] === "Completed") {
        $completedProjects++;
    }

    $totalValue += (float)$project["ProposedBudget"];
}

sqlsrv_close($conn);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>My Projects | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.project-card {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 22px;
}

.project-card h3 {
    color: #ffffff;
    margin: 15px 0;
}

.project-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.project-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.project-id {
    color: #94a3b8;
    font-size: 14px;
}

.project-status {
    padding: 7px 15px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
}

.status-active {
    background: #064e3b;
    color: #6ee7b7;
}

.status-completed {
    background: #1e3a8a;
    color: #93c5fd;
}

.status-other {
    background: #334155;
    color: #e2e8f0;
}

.project-description {
    margin: 15px 0;
}

.project-details {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(160px, 1fr)
    );
    gap: 15px;
    margin-top: 20px;
}

.project-detail {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 18px;
}

.project-detail span {
    color: #94a3b8;
    font-size: 13px;
}

.project-detail h4 {
    color: white;
    margin-top: 10px;
    font-size: 17px;
}

.project-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 22px;
}

.project-button {
    background: #6366f1;
    color: white;
    padding: 12px 20px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.project-button:hover {
    background: #4f46e5;
}

.secondary-button {
    background: #334155;
}

.secondary-button:hover {
    background: #475569;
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

        <a href="browse_projects.php"
           class="sidebar-link">

            <i class="fa-solid fa-magnifying-glass"></i>
            Browse Projects

        </a>

        <a href="my_proposals.php"
           class="sidebar-link">

            <i class="fa-solid fa-file-lines"></i>
            My Proposals

        </a>

        <a href="my_projects.php"
           class="sidebar-link active">

            <i class="fa-solid fa-folder-open"></i>
            My Projects

        </a>

        <a href="project_progress.php"
           class="sidebar-link">

            <i class="fa-solid fa-chart-line"></i>
            Project Progress

        </a>

        <a href="payment_history.php"
           class="sidebar-link">

            <i class="fa-solid fa-wallet"></i>
            Payment History

        </a>

        <a href="reviews.php"
           class="sidebar-link">

            <i class="fa-solid fa-star"></i>
            My Reviews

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

        <a href="skills.php"
           class="sidebar-link">

            <i class="fa-solid fa-code"></i>
            My Skills

        </a>

        <a href="services.php"
           class="sidebar-link">

            <i class="fa-solid fa-briefcase"></i>
            My Services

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

        <small>Freelancer Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>My Projects</h2>

        <p>Workspace / Assigned Projects</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong>
                <?php echo e($fullName); ?>
            </strong>

            <p>Freelancer Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">
                PROJECT WORKSPACE
            </span>

            <h1>Manage Your Assigned Projects</h1>

            <p>
                Track your assignments, deadlines and
                project responsibilities.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-folder-open"></i>

        </div>

    </section>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon purple">

                <i class="fa-solid fa-folder"></i>

            </div>

            <p>Total Projects</p>

            <h2><?php echo $totalProjects; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-spinner"></i>

            </div>

            <p>Active Projects</p>

            <h2><?php echo $activeProjects; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon green">

                <i class="fa-solid fa-circle-check"></i>

            </div>

            <p>Completed Projects</p>

            <h2><?php echo $completedProjects; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-wallet"></i>

            </div>

            <p>Total Contract Value</p>

            <h2>

                LKR <?php echo number_format(
                    $totalValue,
                    2
                ); ?>

            </h2>

        </div>

    </section>

    <section class="project-panel">

        <h2>Assigned Projects</h2>

        <p style="color:#94a3b8;margin-top:10px;">

            Showing <?php echo count($projects); ?>
            assigned projects

        </p>

        <?php if ($error !== ""): ?>

            <div class="error-message">

                <i class="fa-solid fa-circle-exclamation"></i>

                <?php echo e($error); ?>

            </div>

        <?php endif; ?>

        <?php if (empty($projects) && !$error): ?>

            <div class="empty-state">

                <i class="fa-solid fa-folder-open"></i>

                <h3>No Assigned Projects Yet</h3>

                <p>
                    Accepted proposals will appear
                    here as assigned projects.
                </p>

                <a href="browse_projects.php"
                   class="project-button">

                    Browse Projects

                </a>

            </div>

        <?php endif; ?>

        <?php foreach ($projects as $project): ?>

            <?php

            $status = $project["AssignmentStatus"];

            if (in_array(
                $status,
                ["Active", "In Progress"],
                true
            )) {

                $statusClass = "status-active";

            } elseif ($status === "Completed") {

                $statusClass = "status-completed";

            } else {

                $statusClass = "status-other";
            }

            ?>

            <div class="project-card">

                <div class="project-header">

                    <span class="project-id">

                        Assignment #<?php echo e(
                            $project["AssignmentID"]
                        ); ?>

                    </span>

                    <span class="project-status <?php echo e($statusClass); ?>">

                        <?php echo e($status); ?>

                    </span>

                </div>

                <h3>

                    <?php echo e(
                        $project["ProjectTitle"]
                    ); ?>

                </h3>

                <p>

                    <i class="fa-solid fa-user"></i>

                    Client:

                    <?php echo e(
                        $project["ClientName"]
                    ); ?>

                </p>

                <p class="project-description">

                    <?php echo nl2br(
                        e($project["ProjectDescription"])
                    ); ?>

                </p>

                <div class="project-details">

                    <div class="project-detail">

                        <span>Project ID</span>

                        <h4>

                            #<?php echo e(
                                $project["ProjectID"]
                            ); ?>

                        </h4>

                    </div>

                    <div class="project-detail">

                        <span>Agreed Budget</span>

                        <h4>

                            LKR <?php echo number_format(
                                (float)$project["ProposedBudget"],
                                2
                            ); ?>

                        </h4>

                    </div>

                    <div class="project-detail">

                        <span>Start Date</span>

                        <h4>

                            <?php echo e(
                                formatDate($project["StartDate"])
                            ); ?>

                        </h4>

                    </div>

                    <div class="project-detail">

                        <span>Due Date</span>

                        <h4>

                            <?php echo e(
                                formatDate($project["DueDate"])
                            ); ?>

                        </h4>

                    </div>

                    <div class="project-detail">

                        <span>Project Status</span>

                        <h4>

                            <?php echo e(
                                $project["ProjectStatus"]
                            ); ?>

                        </h4>

                    </div>

                </div>

                <div class="project-actions">

                    <?php if (in_array(
                        $status,
                        ["Active", "In Progress"],
                        true
                    )): ?>

                        <a href="project_progress.php?assignment_id=<?php echo (int)$project["AssignmentID"]; ?>"
                           class="project-button">

                            <i class="fa-solid fa-chart-line"></i>

                            Update Progress

                        </a>

                    <?php endif; ?>

                    <a href="payment_history.php"
                       class="project-button secondary-button">

                        <i class="fa-solid fa-wallet"></i>

                        View Payments

                    </a>

                </div>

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