<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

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

function runQuery($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    return $stmt;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$error = "";
$success = $_SESSION["progress_success"] ?? "";

unset($_SESSION["progress_success"]);

$projects = [];
$history = [];

if (empty($_SESSION["progress_csrf"])) {
    $_SESSION["progress_csrf"] = bin2hex(random_bytes(32));
}

$selectedAssignment = (int)($_GET["assignment_id"] ?? 0);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $assignmentId = filter_var(
        $_POST["assignment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $percentage = filter_var(
        $_POST["percentage"] ?? "",
        FILTER_VALIDATE_INT
    );

    $description = trim(
        (string)($_POST["description"] ?? "")
    );

    $selectedAssignment = (int)$assignmentId;

    if (!hash_equals(
        $_SESSION["progress_csrf"],
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request.";

    } elseif (
        !$assignmentId ||
        $assignmentId < 1 ||
        $percentage === false ||
        $percentage < 0 ||
        $percentage > 100 ||
        $description === "" ||
        strlen($description) > 1000
    ) {

        $error = "Please enter valid progress details.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $stmt = runQuery($conn, "
                SELECT a.AssignmentID
                FROM dbo.Assignments a WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Freelancers f
                    ON a.FreelancerID = f.FreelancerID
                INNER JOIN dbo.Users u
                    ON f.UserID = u.UserID
                WHERE a.AssignmentID = ?
                AND f.UserID = ?
                AND u.AccountStatus = 'Active'
                AND a.AssignmentStatus IN (
                    'Active', 'In Progress'
                )
            ", [
                $assignmentId,
                $userId
            ]);

            $assignment = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (!$assignment) {

                throw new RuntimeException(
                    "Assignment is not available."
                );
            }

            $stmt = runQuery($conn, "
                SELECT TOP 1 ProgressPercentage
                FROM dbo.Project_Progress
                WHERE AssignmentID = ?
                ORDER BY UpdatedDate DESC, ProgressID DESC
            ", [$assignmentId]);

            $latest = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if ($latest === false) {
                throw new RuntimeException(
                    "Unable to check previous progress."
                );
            }

            $previousPercentage = $latest
                ? (int)$latest["ProgressPercentage"]
                : 0;

            if ($percentage < $previousPercentage) {

                throw new RuntimeException(
                    "Progress cannot be lower than the previous update."
                );
            }

            if ($percentage === 100) {

                $progressStatus = "Completed";

            } elseif ($percentage === 0) {

                $progressStatus = "Pending";

            } else {

                $progressStatus = "In Progress";
            }

            $stmt = runQuery($conn, "
                INSERT INTO dbo.Project_Progress
                (
                    AssignmentID,
                    ProgressPercentage,
                    ProgressDescription,
                    ProgressStatus
                )
                VALUES (?, ?, ?, ?)
            ", [
                $assignmentId,
                $percentage,
                $description,
                $progressStatus
            ]);

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {
                throw new RuntimeException(
                    "Progress insertion failed."
                );
            }

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save progress."
                );
            }

            $_SESSION["progress_success"] =
                "Project progress updated successfully!";

            header(
                "Location: project_progress.php?assignment_id=" .
                $assignmentId
            );

            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log(
                "Progress update error: " .
                $ex->getMessage()
            );

            $error = "Unable to update progress. Check the assignment and previous progress.";
        }
    }
}

try {

    $stmt = runQuery($conn, "
        SELECT
            a.AssignmentID,
            a.AssignmentStatus,
            p.ProjectTitle,
            ISNULL(lp.ProgressPercentage, 0)
                AS CurrentProgress
        FROM dbo.Assignments a
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID
        OUTER APPLY
        (
            SELECT TOP 1
                pp.ProgressPercentage
            FROM dbo.Project_Progress pp
            WHERE pp.AssignmentID = a.AssignmentID
            ORDER BY pp.UpdatedDate DESC,
                     pp.ProgressID DESC
        ) lp
        WHERE f.UserID = ?
        AND a.AssignmentStatus IN (
            'Active', 'In Progress'
        )
        ORDER BY a.AssignmentID DESC
    ", [$userId]);

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $projects[] = $row;
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException("Project retrieval failed.");
    }

    sqlsrv_free_stmt($stmt);

    $validIds = array_map(
        "intval",
        array_column($projects, "AssignmentID")
    );

    if (!in_array(
        $selectedAssignment,
        $validIds,
        true
    )) {

        $selectedAssignment = !empty($projects)
            ? (int)$projects[0]["AssignmentID"]
            : 0;
    }

    $stmt = runQuery($conn, "
        SELECT
            pp.ProgressID,
            pp.AssignmentID,
            pp.ProgressPercentage,
            pp.ProgressDescription,
            pp.UpdatedDate,
            pp.ProgressStatus,
            p.ProjectTitle
        FROM dbo.Project_Progress pp
        INNER JOIN dbo.Assignments a
            ON pp.AssignmentID = a.AssignmentID
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID
        WHERE f.UserID = ?
        ORDER BY pp.UpdatedDate DESC,
                 pp.ProgressID DESC
    ", [$userId]);

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {
        $history[] = $row;
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException("History retrieval failed.");
    }

    sqlsrv_free_stmt($stmt);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve project progress.";
}

$currentProgress = 0;

foreach ($projects as $project) {

    if (
        (int)$project["AssignmentID"] ===
        $selectedAssignment
    ) {

        $currentProgress =
            (int)$project["CurrentProgress"];

        break;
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
    padding: 28px;
    margin-top: 25px;
}

.progress-panel h2 {
    color: white;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 22px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-weight: 600;
    margin-bottom: 10px;
}

.form-group select,
.form-group textarea {
    width: 100%;
    padding: 14px;
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    box-sizing: border-box;
    font-size: 15px;
}

.form-group textarea {
    min-height: 140px;
    resize: vertical;
}

.form-group input[type="range"] {
    width: 100%;
    accent-color: #818cf8;
}

.progress-value {
    color: #818cf8;
    font-size: 32px;
    font-weight: bold;
    margin: 15px 0;
}

.progress-track {
    width: 100%;
    height: 14px;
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
    transition: width 0.2s;
}

.submit-button {
    border: none;
    background: #6366f1;
    color: white;
    padding: 14px 25px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 15px;
    font-weight: 600;
}

.submit-button:hover {
    background: #4f46e5;
}

.history-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 22px;
    margin-top: 18px;
}

.history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.history-card h3 {
    color: white;
    margin-bottom: 12px;
}

.history-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.status-badge {
    background: #312e81;
    color: #c7d2fe;
    padding: 7px 13px;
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

.success-message {
    background: #064e3b;
    color: #a7f3d0;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.error-message {
    background: #7f1d1d;
    color: #fecaca;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.current-progress {
    color: #94a3b8;
    margin: 12px 0;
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
           class="sidebar-link">

            <i class="fa-solid fa-folder-open"></i>
            My Projects

        </a>

        <a href="project_progress.php"
           class="sidebar-link active">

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

        <h2>Project Progress</h2>

        <p>Workspace / Progress Management</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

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

            <span class="welcome-label">
                PROGRESS MANAGEMENT
            </span>

            <h1>Track Your Project Progress</h1>

            <p>
                Share milestones and keep your clients
                informed about project development.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-chart-line"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message">

            <i class="fa-solid fa-circle-check"></i>

            <?php echo e($success); ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?php echo e($error); ?>

        </div>

    <?php endif; ?>

    <section class="progress-panel">

        <h2>Submit Progress Update</h2>

        <?php if (empty($projects)): ?>

            <div class="empty-state">

                <i class="fa-solid fa-folder-open"></i>

                <h3>No Active Projects</h3>

                <p>
                    You need an active assignment
                    to submit progress updates.
                </p>

            </div>

        <?php else: ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf"
                       value="<?php echo e($_SESSION["progress_csrf"]); ?>">

                <div class="form-group">

                    <label for="assignment">
                        Select Assigned Project
                    </label>

                    <select name="assignment_id"
                            id="assignment"
                            required>

                        <?php foreach ($projects as $project): ?>

                            <option
                                value="<?php echo (int)$project["AssignmentID"]; ?>"

                                data-progress="<?php echo (int)$project["CurrentProgress"]; ?>"

                                <?php echo
                                    (int)$project["AssignmentID"] ===
                                    $selectedAssignment
                                    ? "selected"
                                    : "";
                                ?>
                            >

                                <?php echo e(
                                    $project["ProjectTitle"]
                                ); ?>

                                (Assignment #<?php echo
                                    (int)$project["AssignmentID"];
                                ?>)

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="percentage">
                        Progress Percentage
                    </label>

                    <p class="current-progress">

                        Current Progress:

                        <span id="currentProgress">

                            <?php echo $currentProgress; ?>%

                        </span>

                    </p>

                    <div class="progress-value"
                         id="progressValue">

                        <?php echo $currentProgress; ?>%

                    </div>

                    <input type="range"
                           name="percentage"
                           id="percentage"
                           min="<?php echo $currentProgress; ?>"
                           max="100"
                           value="<?php echo $currentProgress; ?>"
                           required>

                    <div class="progress-track">

                        <div class="progress-fill"
                             id="progressFill"
                             style="width:<?php echo $currentProgress; ?>%">

                        </div>

                    </div>

                </div>

                <div class="form-group">

                    <label for="description">
                        Progress Description
                    </label>

                    <textarea
                        name="description"
                        id="description"
                        maxlength="1000"
                        placeholder="Describe completed tasks, milestones and current development..."
                        required></textarea>

                </div>

                <button type="submit"
                        class="submit-button">

                    <i class="fa-solid fa-paper-plane"></i>

                    Submit Progress Update

                </button>

            </form>

        <?php endif; ?>

    </section>

    <section class="progress-panel">

        <h2>Progress History</h2>

        <?php if (empty($history)): ?>

            <div class="empty-state">

                <i class="fa-solid fa-clock-rotate-left"></i>

                <h3>No Progress Updates Yet</h3>

                <p>
                    Your submitted progress updates
                    will appear here.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($history as $item): ?>

            <?php

            $statusClass = "";

            if ($item["ProgressStatus"] === "Completed") {

                $statusClass = "status-completed";

            } elseif ($item["ProgressStatus"] === "Pending") {

                $statusClass = "status-pending";
            }

            ?>

            <div class="history-card">

                <div class="history-header">

                    <h3>

                        <?php echo e(
                            $item["ProjectTitle"]
                        ); ?>

                    </h3>

                    <span class="status-badge <?php echo e($statusClass); ?>">

                        <?php echo e(
                            $item["ProgressStatus"]
                        ); ?>

                    </span>

                </div>

                <p>

                    Assignment #<?php echo
                        (int)$item["AssignmentID"];
                    ?>

                    |

                    Progress #<?php echo
                        (int)$item["ProgressID"];
                    ?>

                </p>

                <div class="progress-value">

                    <?php echo
                        (int)$item["ProgressPercentage"];
                    ?>%

                </div>

                <div class="progress-track">

                    <div class="progress-fill"
                         style="width:<?php echo
                             (int)$item["ProgressPercentage"];
                         ?>%">

                    </div>

                </div>

                <p>

                    <?php echo nl2br(
                        e($item["ProgressDescription"])
                    ); ?>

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

<script>

const assignment = document.getElementById("assignment");

const percentage = document.getElementById("percentage");

const progressValue = document.getElementById("progressValue");

const progressFill = document.getElementById("progressFill");

const currentProgress = document.getElementById("currentProgress");

function updateProgressDisplay() {

    const value = percentage.value;

    progressValue.textContent = value + "%";

    progressFill.style.width = value + "%";
}

if (assignment && percentage) {

    percentage.addEventListener(
        "input",
        updateProgressDisplay
    );

    assignment.addEventListener("change", function() {

        const selected =
            assignment.options[assignment.selectedIndex];

        const current =
            Number(selected.dataset.progress || 0);

        percentage.min = current;

        percentage.value = current;

        currentProgress.textContent = current + "%";

        updateProgressDisplay();
    });

    updateProgressDisplay();
}

</script>

</body>

</html>