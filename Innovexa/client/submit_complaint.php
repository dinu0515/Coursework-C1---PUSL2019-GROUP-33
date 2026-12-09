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

function runQuery($conn, $sql, $params = []) {

    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    return $stmt;
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$error = "";
$success = $_SESSION["complaint_success"] ?? "";

unset($_SESSION["complaint_success"]);

$projects = [];
$complaints = [];

if (empty($_SESSION["complaint_csrf"])) {
    $_SESSION["complaint_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $assignmentId = filter_var(
        $_POST["assignment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $title = trim((string)($_POST["title"] ?? ""));

    $description = trim(
        (string)($_POST["description"] ?? "")
    );

    if (
        !hash_equals(
            $_SESSION["complaint_csrf"],
            (string)($_POST["csrf"] ?? "")
        ) ||
        !$assignmentId ||
        $assignmentId < 1 ||
        $title === "" ||
        strlen($title) > 100 ||
        $description === "" ||
        strlen($description) > 1000
    ) {

        $error = "Please enter valid complaint details.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $stmt = runQuery($conn, "
                SELECT a.AssignmentID
                FROM dbo.Assignments a WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Projects p
                    ON a.ProjectID = p.ProjectID
                INNER JOIN dbo.Clients c
                    ON p.ClientID = c.ClientID
                INNER JOIN dbo.Users u
                    ON c.UserID = u.UserID
                WHERE a.AssignmentID = ?
                AND c.UserID = ?
                AND u.AccountStatus = 'Active'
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
                    "Assignment unavailable."
                );
            }

            $stmt = runQuery($conn, "
                INSERT INTO dbo.Complaints
                (
                    UserID,
                    AssignmentID,
                    ComplaintTitle,
                    ComplaintDescription,
                    ComplaintDate,
                    ComplaintStatus,
                    Resolution
                )
                VALUES (
                    ?, ?, ?, ?,
                    SYSDATETIME(),
                    'Pending',
                    NULL
                )
            ", [
                $userId,
                $assignmentId,
                $title,
                $description
            ]);

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {

                throw new RuntimeException(
                    "Complaint insertion failed."
                );
            }

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save complaint."
                );
            }

            $_SESSION["complaint_success"] =
                "Complaint submitted successfully!";

            header("Location: submit_complaint.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log(
                "Complaint error: " . $ex->getMessage()
            );

            $error =
                "Unable to submit complaint. Please check your details.";
        }
    }
}

try {

    $stmt = runQuery($conn, "
        SELECT
            a.AssignmentID,
            a.AssignmentStatus,
            p.ProjectTitle,
            u.FullName AS FreelancerName
        FROM dbo.Assignments a
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID
        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE c.UserID = ?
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

        throw new RuntimeException(
            "Project retrieval failed."
        );
    }

    sqlsrv_free_stmt($stmt);

    $stmt = runQuery($conn, "
        SELECT
            cp.ComplaintID,
            cp.AssignmentID,
            cp.ComplaintTitle,
            cp.ComplaintDescription,
            cp.ComplaintDate,
            cp.ComplaintStatus,
            cp.Resolution,
            p.ProjectTitle
        FROM dbo.Complaints cp
        INNER JOIN dbo.Assignments a
            ON cp.AssignmentID = a.AssignmentID
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID
        WHERE cp.UserID = ?
        AND c.UserID = ?
        ORDER BY cp.ComplaintDate DESC,
                 cp.ComplaintID DESC
    ", [
        $userId,
        $userId
    ]);

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $complaints[] = $row;
    }

    if ($row === false) {

        sqlsrv_free_stmt($stmt);

        throw new RuntimeException(
            "Complaint retrieval failed."
        );
    }

    sqlsrv_free_stmt($stmt);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve complaint information.";
}

$totalComplaints = count($complaints);

$pending = 0;
$inProgress = 0;
$resolved = 0;
$rejected = 0;

foreach ($complaints as $complaint) {

    switch ($complaint["ComplaintStatus"]) {

        case "Pending":
            $pending++;
            break;

        case "In Progress":
            $inProgress++;
            break;

        case "Resolved":
            $resolved++;
            break;

        case "Rejected":
            $rejected++;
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

<title>Submit Complaint | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.complaint-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.complaint-panel h2 {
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

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 14px;
    font-size: 15px;
    box-sizing: border-box;
}

.form-group textarea {
    min-height: 150px;
    resize: vertical;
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

.complaint-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-top: 20px;
}

.complaint-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.complaint-card h3 {
    color: white;
    margin: 15px 0;
}

.complaint-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.status-badge {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
}

.pending {
    background: #78350f;
    color: #fcd34d;
}

.in-progress {
    background: #312e81;
    color: #c7d2fe;
}

.resolved {
    background: #064e3b;
    color: #6ee7b7;
}

.rejected {
    background: #7f1d1d;
    color: #fca5a5;
}

.other {
    background: #334155;
    color: white;
}

.resolution-box {
    background: #111827;
    border-left: 4px solid #6366f1;
    padding: 18px;
    border-radius: 6px;
    margin-top: 20px;
}

.resolution-box h4 {
    color: white;
    margin-bottom: 10px;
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

.info-message {
    background: #312e81;
    color: #c7d2fe;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.character-count {
    color: #94a3b8;
    font-size: 13px;
    margin-top: 8px;
    text-align: right;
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

        <a href="project_progress.php" class="sidebar-link">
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

        <a href="submit_complaint.php"
           class="sidebar-link active">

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

        <h2>Submit Complaint</h2>

        <p>Workspace / Complaint Management</p>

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
                COMPLAINT MANAGEMENT
            </span>

            <h1>Submit and Track Complaints</h1>

            <p>
                Report project-related issues and track
                their resolution through the platform.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-headset"></i>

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

            <?php echo e($error); ?>

        </div>

    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon purple">

                <i class="fa-solid fa-file-lines"></i>

            </div>

            <p>Total Complaints</p>

            <h2><?php echo $totalComplaints; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-clock"></i>

            </div>

            <p>Pending</p>

            <h2><?php echo $pending; ?></h2>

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

            <p>Resolved</p>

            <h2><?php echo $resolved; ?></h2>

        </div>

    </section>

    <section class="complaint-panel">

        <h2>Submit a New Complaint</h2>

        <div class="info-message">

            <i class="fa-solid fa-circle-info"></i>

            Provide clear information about your issue.
            You can track its status below.

        </div>

        <?php if (empty($projects)): ?>

            <div class="empty-state">

                <i class="fa-solid fa-folder-open"></i>

                <h3>No Assigned Projects</h3>

                <p>
                    You need an assigned project
                    to submit a complaint.
                </p>

            </div>

        <?php else: ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf"
                       value="<?php echo e($_SESSION["complaint_csrf"]); ?>">

                <div class="form-group">

                    <label for="assignment">
                        Select Assigned Project
                    </label>

                    <select name="assignment_id"
                            id="assignment"
                            required>

                        <option value="">
                            Select Project
                        </option>

                        <?php foreach ($projects as $project): ?>

                            <option value="<?php echo (int)$project["AssignmentID"]; ?>">

                                <?php echo e(
                                    $project["ProjectTitle"]
                                ); ?>

                                |

                                <?php echo e(
                                    $project["FreelancerName"]
                                ); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="title">
                        Complaint Title
                    </label>

                    <input type="text"
                           name="title"
                           id="title"
                           maxlength="100"
                           placeholder="Enter a short complaint title"
                           required>

                </div>

                <div class="form-group">

                    <label for="description">
                        Complaint Description
                    </label>

                    <textarea name="description"
                              id="description"
                              maxlength="1000"
                              placeholder="Describe your issue in detail..."
                              required></textarea>

                    <p class="character-count"
                       id="characterCount">

                        0 / 1000 characters

                    </p>

                </div>

                <button type="submit"
                        class="submit-button"
                        onclick="return confirm('Submit this complaint?');">

                    <i class="fa-solid fa-paper-plane"></i>

                    Submit Complaint

                </button>

            </form>

        <?php endif; ?>

    </section>

    <section class="complaint-panel">

        <h2>Complaint History</h2>

        <p style="color:#94a3b8;">

            Total complaints: <?php echo $totalComplaints; ?>

            |

            Rejected: <?php echo $rejected; ?>

        </p>

        <?php if (empty($complaints) && !$error): ?>

            <div class="empty-state">

                <i class="fa-solid fa-comments"></i>

                <h3>No Complaints Submitted Yet</h3>

                <p>
                    Your submitted complaints and
                    their resolutions will appear here.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($complaints as $complaint): ?>

            <?php

            $statusClass = strtolower(
                str_replace(
                    " ",
                    "-",
                    $complaint["ComplaintStatus"]
                )
            );

            if (!in_array(
                $statusClass,
                [
                    "pending",
                    "in-progress",
                    "resolved",
                    "rejected"
                ],
                true
            )) {

                $statusClass = "other";
            }

            ?>

            <div class="complaint-card">

                <div class="complaint-header">

                    <p>

                        Complaint #<?php echo
                            (int)$complaint["ComplaintID"];
                        ?>

                    </p>

                    <span class="status-badge <?php echo e($statusClass); ?>">

                        <?php echo e(
                            $complaint["ComplaintStatus"]
                        ); ?>

                    </span>

                </div>

                <h3>

                    <?php echo e(
                        $complaint["ComplaintTitle"]
                    ); ?>

                </h3>

                <p>

                    <i class="fa-solid fa-folder"></i>

                    Project:

                    <?php echo e(
                        $complaint["ProjectTitle"]
                    ); ?>

                </p>

                <p>

                    Assignment #<?php echo
                        (int)$complaint["AssignmentID"];
                    ?>

                </p>

                <p style="margin-top:15px;">

                    <?php echo nl2br(e(
                        $complaint["ComplaintDescription"]
                    )); ?>

                </p>

                <p style="margin-top:15px;">

                    <i class="fa-solid fa-clock"></i>

                    <?php echo e(
                        formatDate(
                            $complaint["ComplaintDate"]
                        )
                    ); ?>

                </p>

                <div class="resolution-box">

                    <h4>

                        <i class="fa-solid fa-comment-dots"></i>

                        Resolution

                    </h4>

                    <p>

                        <?php echo nl2br(e(
                            $complaint["Resolution"]
                            ?: "No resolution has been provided yet."
                        )); ?>

                    </p>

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

<script>

const description = document.getElementById("description");

const characterCount = document.getElementById("characterCount");

if (description && characterCount) {

    description.addEventListener("input", function() {

        characterCount.textContent =
            description.value.length +
            " / 1000 characters";
    });
}

</script>

</body>

</html>