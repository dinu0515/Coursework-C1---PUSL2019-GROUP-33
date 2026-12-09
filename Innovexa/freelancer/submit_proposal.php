<?php

require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$projectId = filter_var(
    $_GET["project_id"] ?? "",
    FILTER_VALIDATE_INT
);

if (!$projectId || $projectId < 1) {
    exit("Invalid project ID.");
}

if (empty($_SESSION["proposal_csrf"])) {
    $_SESSION["proposal_csrf"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";
$project = null;

$sql = "
    SELECT p.*
    FROM dbo.Projects p
    INNER JOIN dbo.Clients c ON p.ClientID = c.ClientID
    INNER JOIN dbo.Users u ON c.UserID = u.UserID
    WHERE p.ProjectID = ?
    AND p.ProjectStatus = 'Open'
    AND u.AccountStatus = 'Active'
    AND (p.Deadline IS NULL OR p.Deadline >= CAST(GETDATE() AS date))
";

$stmt = sqlsrv_query($conn, $sql, [$projectId]);

if ($stmt !== false) {
    $project = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($stmt);
}

if (!$project) {
    exit("Project unavailable.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $description = trim($_POST["description"] ?? "");
    $budget = filter_var(
        $_POST["budget"] ?? "",
        FILTER_VALIDATE_FLOAT
    );

    $duration = filter_var(
        $_POST["duration"] ?? "",
        FILTER_VALIDATE_INT
    );

    if (!hash_equals(
        $_SESSION["proposal_csrf"],
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request.";

    } elseif (
        $description === "" ||
        $budget === false ||
        $budget <= 0 ||
        $budget > 99999999.99 ||
        $duration === false ||
        $duration < 1 ||
        $duration > 3650
    ) {

        $error = "Please enter valid proposal details.";

    } else {

        $sql = "
            INSERT INTO dbo.Proposals
            (
                ProjectID,
                FreelancerID,
                ProposalDescription,
                ProposedBudget,
                EstimatedDuration,
                ProposalStatus
            )
            SELECT
                p.ProjectID,
                f.FreelancerID,
                ?, ?, ?, 'Pending'
            FROM dbo.Projects p WITH (UPDLOCK, HOLDLOCK)
            INNER JOIN dbo.Clients c
                ON p.ClientID = c.ClientID
            INNER JOIN dbo.Users cu
                ON c.UserID = cu.UserID
            CROSS JOIN dbo.Freelancers f
            INNER JOIN dbo.Users fu
                ON f.UserID = fu.UserID
            WHERE p.ProjectID = ?
            AND f.UserID = ?
            AND p.ProjectStatus = 'Open'
            AND cu.AccountStatus = 'Active'
            AND fu.AccountStatus = 'Active'
            AND (
                p.Deadline IS NULL
                OR p.Deadline >= CAST(GETDATE() AS date)
            )
            AND NOT EXISTS (
                SELECT 1
                FROM dbo.Proposals pr WITH (UPDLOCK, HOLDLOCK)
                WHERE pr.ProjectID = p.ProjectID
                AND pr.FreelancerID = f.FreelancerID
            )
        ";

        $stmt = sqlsrv_query($conn, $sql, [
            $description,
            $budget,
            $duration,
            $projectId,
            $userId
        ]);

        if ($stmt === false) {

            error_log(print_r(sqlsrv_errors(), true));
            $error = "Unable to submit proposal.";

        } else {

            if (sqlsrv_rows_affected($stmt) === 1) {

                $success = "Proposal submitted successfully!";

            } else {

                $error = "Proposal already submitted or project unavailable.";

            }

            sqlsrv_free_stmt($stmt);
        }
    }
}

sqlsrv_close($conn);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Submit Proposal | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/workspace.css">
<link rel="stylesheet" href="../assets/css/projects.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.proposal-form label {
    display: block;
    margin: 20px 0 10px;
    color: #e2e8f0;
    font-weight: 600;
}

.proposal-form input,
.proposal-form textarea {
    width: 100%;
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 14px;
    box-sizing: border-box;
}

.proposal-form textarea {
    min-height: 160px;
    resize: vertical;
}

.success-message {
    background: #064e3b;
    color: #a7f3d0;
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
            <img src="../assets/images/innovexa-logo.png" alt="Innovexa">
        </div>

        <div class="sidebar-menu">

            <p class="sidebar-label">WORKSPACE</p>

            <a href="dashboard.php" class="sidebar-link">
                <i class="fa-solid fa-table-columns"></i> Dashboard
            </a>

            <a href="browse_projects.php" class="sidebar-link active">
                <i class="fa-solid fa-magnifying-glass"></i> Browse Projects
            </a>

            <a href="my_proposals.php" class="sidebar-link">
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
                <h2>Submit Proposal</h2>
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
                    <h1>Submit Your Proposal</h1>
                    <p>Showcase your expertise and apply for this project.</p>
                </div>

                <div class="welcome-icon">
                    <i class="fa-solid fa-paper-plane"></i>
                </div>

            </section>

            <section class="project-panel">

                <a href="browse_projects.php" class="secondary-button">
                    Back to Projects
                </a>

                <h2 style="margin-top:25px;">
                    <?php echo e($project["ProjectTitle"]); ?>
                </h2>

                <p class="project-description">
                    <?php echo e($project["ProjectDescription"]); ?>
                </p>

                <div class="detail-grid">

                    <div class="detail-item">
                        <p>Project Budget</p>
                        <h3>LKR <?php echo number_format((float)$project["Budget"], 2); ?></h3>
                    </div>

                    <div class="detail-item">
                        <p>Project Status</p>
                        <h3><?php echo e($project["ProjectStatus"]); ?></h3>
                    </div>

                </div>

                <?php if ($error !== ""): ?>

                    <p class="project-error">
                        <?php echo e($error); ?>
                    </p>

                <?php endif; ?>

                <?php if ($success !== ""): ?>

                    <div class="success-message">
                        <?php echo e($success); ?>
                    </div>

                    <a href="my_proposals.php" class="primary-button">
                        View My Proposals
                    </a>

                <?php else: ?>

                    <form method="POST" class="proposal-form">

                        <input type="hidden" name="csrf"
                               value="<?php echo e($_SESSION["proposal_csrf"]); ?>">

                        <label for="description">Proposal Description</label>

                        <textarea id="description"
                                  name="description"
                                  placeholder="Explain your approach to this project..."
                                  required></textarea>

                        <label for="budget">Proposed Budget (LKR)</label>

                        <input type="number"
                               id="budget"
                               name="budget"
                               min="0.01"
                               max="99999999.99"
                               step="0.01"
                               required>

                        <label for="duration">Estimated Duration (Days)</label>

                        <input type="number"
                               id="duration"
                               name="duration"
                               min="1"
                               max="3650"
                               required>

                        <button type="submit"
                                class="primary-button"
                                style="margin-top:25px;">

                            <i class="fa-solid fa-paper-plane"></i>
                            Submit Proposal

                        </button>

                    </form>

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