<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$projectId = filter_var(
    $_GET["id"] ?? "",
    FILTER_VALIDATE_INT
);

$project = null;
$error = "";

if (!$projectId || $projectId <= 0) {

    $error = "Invalid project ID.";

} else {

    $sql = "
        SELECT p.*
        FROM dbo.Projects p
        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID
        WHERE p.ProjectID = ?
        AND c.UserID = ?
    ";

    $stmt = sqlsrv_query($conn, $sql, [$projectId, $userId]);

    if ($stmt !== false) {

        $project = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

        sqlsrv_free_stmt($stmt);

        if (!$project) {
            $error = "Project not found or access denied.";
        }

    } else {

        error_log(print_r(sqlsrv_errors(), true));
        $error = "Unable to retrieve project details.";

    }
}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Project Details | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/workspace.css">
<link rel="stylesheet" href="../assets/css/projects.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

</head>

<body class="workspace-page">

<div class="client-layout">

    <aside class="client-sidebar">

        <div class="sidebar-logo">
            <img src="../assets/images/innovexa-logo.png" alt="Innovexa">
        </div>

        <div class="sidebar-menu">

            <p class="sidebar-label">WORKSPACE</p>

            <a href="dashboard.php" class="sidebar-link">
                <i class="fa-solid fa-table-columns"></i> Dashboard
            </a>

            <a href="my_projects.php" class="sidebar-link active">
                <i class="fa-solid fa-folder-open"></i> My Projects
            </a>

            <a href="create_project.php" class="sidebar-link">
                <i class="fa-solid fa-circle-plus"></i> Create Project
            </a>

            <a href="browse_freelancers.php" class="sidebar-link">
                <i class="fa-solid fa-users"></i> Browse Freelancers
            </a>

            <a href="manage_proposals.php" class="sidebar-link">
                <i class="fa-solid fa-file-lines"></i> Proposals
            </a>

            <a href="project_progress.php" class="sidebar-link">
                <i class="fa-solid fa-chart-line"></i> Project Progress
            </a>

            <a href="payments.php" class="sidebar-link">
                <i class="fa-solid fa-credit-card"></i> Payments
            </a>

            <p class="sidebar-label">ACCOUNT</p>

            <a href="profile.php" class="sidebar-link">
                <i class="fa-solid fa-user"></i> My Profile
            </a>

            <form action="../auth/logout.php" method="POST">
                <button type="submit" class="sidebar-link logout-link">
                    <i class="fa-solid fa-right-from-bracket"></i> Sign Out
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
                <h2>Project Details</h2>
                <p>Workspace / My Projects / Details</p>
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
                    <span class="welcome-label">PROJECT OVERVIEW</span>
                    <h1>Project Details</h1>
                    <p>Review your published project information.</p>
                </div>

                <div class="welcome-icon">
                    <i class="fa-solid fa-file-contract"></i>
                </div>

            </section>

            <section class="project-panel">

                <a href="my_projects.php" class="secondary-button">
                    <i class="fa-solid fa-arrow-left"></i> Back to Projects
                </a>

                <?php if ($error !== ""): ?>

                    <p class="project-error"><?php echo e($error); ?></p>

                <?php else: ?>

                    <div class="panel-heading" style="margin-top:25px;">

                        <h2><?php echo e($project["ProjectTitle"]); ?></h2>

                        <span class="project-badge">
                            <?php echo e($project["ProjectStatus"]); ?>
                        </span>

                    </div>

                    <h3>Project Description</h3>

                    <p class="project-description">
                        <?php echo e($project["ProjectDescription"]); ?>
                    </p>

                    <div class="detail-grid">

                        <div class="detail-item">
                            <p>Project ID</p>
                            <h3>#<?php echo (int)$project["ProjectID"]; ?></h3>
                        </div>

                        <div class="detail-item">
                            <p>Project Budget</p>
                            <h3>
                                LKR <?php echo number_format((float)$project["Budget"], 2); ?>
                            </h3>
                        </div>

                        <div class="detail-item">
                            <p>Deadline</p>
                            <h3>
                                <?php echo $project["Deadline"] instanceof DateTimeInterface
                                    ? e($project["Deadline"]->format("Y-m-d"))
                                    : e($project["Deadline"] ?? "N/A"); ?>
                            </h3>
                        </div>

                        <div class="detail-item">
                            <p>Created Date</p>
                            <h3>
                                <?php echo $project["CreatedDate"] instanceof DateTimeInterface
                                    ? e($project["CreatedDate"]->format("Y-m-d"))
                                    : e($project["CreatedDate"] ?? "N/A"); ?>
                            </h3>
                        </div>

                    </div>

                    <a href="manage_proposals.php?project_id=<?php echo (int)$project["ProjectID"]; ?>"
                       class="primary-button">
                        View Proposals
                    </a>

                    <a href="project_progress.php?project_id=<?php echo (int)$project["ProjectID"]; ?>"
                       class="secondary-button">
                        Project Progress
                    </a>

                <?php endif; ?>

            </section>

        </main>

        <footer class="dashboard-footer">
            <p>&copy; <?php echo date("Y"); ?> Innovexa. All rights reserved.</p>
        </footer>

    </div>

</div>

</body>
</html>