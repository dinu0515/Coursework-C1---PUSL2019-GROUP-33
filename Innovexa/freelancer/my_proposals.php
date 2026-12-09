<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$sql = "
    SELECT
        pr.ProposalID,
        p.ProjectTitle,
        pr.ProposalDescription,
        pr.ProposedBudget,
        pr.EstimatedDuration,
        pr.ProposalStatus,
        pr.SubmittedDate
    FROM dbo.Proposals pr
    INNER JOIN dbo.Projects p
        ON pr.ProjectID = p.ProjectID
    INNER JOIN dbo.Freelancers f
        ON pr.FreelancerID = f.FreelancerID
    WHERE f.UserID = ?
    ORDER BY pr.SubmittedDate DESC
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

$proposals = [];
$error = "";

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    $error = "Unable to retrieve proposals.";
} else {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $proposals[] = $row;
    }
    sqlsrv_free_stmt($stmt);
}

sqlsrv_close($conn);

$total = count($proposals);
$pending = 0;
$accepted = 0;
$rejected = 0;

foreach ($proposals as $proposal) {
    switch ($proposal["ProposalStatus"]) {
        case "Pending":
            $pending++;
            break;
        case "Accepted":
            $accepted++;
            break;
        case "Rejected":
            $rejected++;
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Proposals | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/workspace.css">
<link rel="stylesheet" href="../assets/css/projects.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.proposal-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 25px;
}

.proposal-table th,
.proposal-table td {
    padding: 18px 14px;
    text-align: left;
    border-bottom: 1px solid #263244;
}

.proposal-table th {
    background: #1e293b;
    color: #94a3b8;
    font-size: 13px;
}

.proposal-table td {
    color: #e2e8f0;
    font-size: 14px;
}

.table-wrapper {
    overflow-x: auto;
}

.proposal-status {
    display: inline-block;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.pending {
    background: #78350f;
    color: #fcd34d;
}

.accepted {
    background: #064e3b;
    color: #6ee7b7;
}

.rejected {
    background: #7f1d1d;
    color: #fca5a5;
}

.other {
    background: #334155;
    color: #e2e8f0;
}

</style>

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

        <a href="browse_projects.php" class="sidebar-link">
            <i class="fa-solid fa-magnifying-glass"></i> Browse Projects
        </a>

        <a href="my_proposals.php" class="sidebar-link active">
            <i class="fa-solid fa-file-lines"></i> My Proposals
        </a>

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-briefcase"></i> My Projects
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i> Project Progress
        </a>

        <a href="skills.php" class="sidebar-link">
            <i class="fa-solid fa-code"></i> My Skills
        </a>

        <a href="services.php" class="sidebar-link">
            <i class="fa-solid fa-layer-group"></i> My Services
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-wallet"></i> Payment History
        </a>

        <a href="reviews.php" class="sidebar-link">
            <i class="fa-solid fa-star"></i> My Reviews
        </a>

        <a href="submit_complaint.php" class="sidebar-link">
            <i class="fa-solid fa-triangle-exclamation"></i> Submit Complaint
        </a>

        <p class="sidebar-label">ACCOUNT</p>

        <a href="profile.php" class="sidebar-link">
            <i class="fa-solid fa-user"></i> My Profile
        </a>

        <a href="settings.php" class="sidebar-link">
            <i class="fa-solid fa-gear"></i> Settings
        </a>

        <form action="../auth/logout.php" method="POST">
            <button type="submit" class="sidebar-link logout-link">
                <i class="fa-solid fa-right-from-bracket"></i> Sign Out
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
        <h2>My Proposals</h2>
        <p>Workspace / Proposal Management</p>
    </div>

    <div class="dashboard-user">

        <div class="user-avatar">
            <i class="fa-solid fa-laptop-code"></i>
        </div>

        <div>
            <strong><?php echo e($fullName); ?></strong>
            <p>Freelancer Account</p>
        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>
            <span class="welcome-label">PROPOSAL MANAGEMENT</span>
            <h1>Track Your Proposals</h1>
            <p>Monitor submitted proposals and client decisions.</p>
        </div>

        <div class="welcome-icon">
            <i class="fa-solid fa-file-contract"></i>
        </div>

    </section>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon purple">
                <i class="fa-solid fa-file-lines"></i>
            </div>
            <p>Total Proposals</p>
            <h2><?php echo $error ? "N/A" : $total; ?></h2>
            <small>All submissions</small>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange">
                <i class="fa-solid fa-clock"></i>
            </div>
            <p>Pending</p>
            <h2><?php echo $error ? "N/A" : $pending; ?></h2>
            <small>Awaiting client response</small>
        </div>

        <div class="stat-card">
            <div class="stat-icon green">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <p>Accepted</p>
            <h2><?php echo $error ? "N/A" : $accepted; ?></h2>
            <small>Approved proposals</small>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>
            <p>Rejected</p>
            <h2><?php echo $error ? "N/A" : $rejected; ?></h2>
            <small>Unsuccessful proposals</small>
        </div>

    </section>

    <section class="project-panel">

        <div class="section-heading">
            <h2>Submitted Proposals</h2>
            <p>View your proposal history.</p>
        </div>

        <a href="browse_projects.php" class="primary-button">
            <i class="fa-solid fa-magnifying-glass"></i>
            Browse Projects
        </a>

        <?php if ($error !== ""): ?>

            <p class="project-error">
                <?php echo e($error); ?>
            </p>

        <?php elseif (empty($proposals)): ?>

            <div class="empty-state">
                <i class="fa-solid fa-file-lines"></i>
                <h3>No Proposals Yet</h3>
                <p>Browse available projects and submit your first proposal.</p>
            </div>

        <?php else: ?>

        <div class="table-wrapper">

        <table class="proposal-table">

            <thead>
                <tr>
                    <th>Proposal ID</th>
                    <th>Project Title</th>
                    <th>Proposed Budget</th>
                    <th>Duration</th>
                    <th>Submitted Date</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($proposals as $proposal): ?>

                <?php
                $status = strtolower((string)$proposal["ProposalStatus"]);

                $statusClass = in_array(
                    $status,
                    ["pending", "accepted", "rejected"],
                    true
                ) ? $status : "other";
                ?>

                <tr>

                    <td>
                        #<?php echo e($proposal["ProposalID"]); ?>
                    </td>

                    <td>
                        <?php echo e($proposal["ProjectTitle"]); ?>
                    </td>

                    <td>
                        LKR <?php echo number_format(
                            (float)$proposal["ProposedBudget"], 2
                        ); ?>
                    </td>

                    <td>
                        <?php echo e($proposal["EstimatedDuration"] ?? "N/A"); ?> days
                    </td>

                    <td>
                        <?php echo $proposal["SubmittedDate"] instanceof DateTimeInterface
                            ? e($proposal["SubmittedDate"]->format("Y-m-d"))
                            : e($proposal["SubmittedDate"] ?? "N/A"); ?>
                    </td>

                    <td>
                        <span class="proposal-status <?php echo e($statusClass); ?>">
                            <?php echo e($proposal["ProposalStatus"]); ?>
                        </span>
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
    <p>&copy; <?php echo date("Y"); ?> Innovexa. All rights reserved.</p>
</footer>

</div>

</div>

</body>
</html>