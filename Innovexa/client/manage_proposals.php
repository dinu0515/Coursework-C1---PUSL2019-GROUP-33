<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$userId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Client";

$error = "";
$success = "";

if (empty($_SESSION["manage_proposal_csrf"])) {
    $_SESSION["manage_proposal_csrf"] = bin2hex(random_bytes(32));
}

function runQuery($conn, $sql, $params = []) {
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        throw new RuntimeException("Database operation failed.");
    }

    return $stmt;
}

function updateOne($conn, $sql, $params) {

    $batch = "
        SET NOCOUNT ON;
        " . $sql . ";
        SELECT @@ROWCOUNT AS AffectedRows;
    ";

    $stmt = runQuery($conn, $batch, $params);
    $affected = null;

    do {

        if (sqlsrv_num_fields($stmt) > 0) {

            $row = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            if (
                is_array($row) &&
                isset($row["AffectedRows"])
            ) {
                $affected = (int)$row["AffectedRows"];
                break;
            }
        }

        $next = sqlsrv_next_result($stmt);

        if ($next === false) {

            error_log(print_r(sqlsrv_errors(), true));
            sqlsrv_free_stmt($stmt);

            throw new RuntimeException(
                "Database update failed."
            );
        }

    } while ($next === true);

    sqlsrv_free_stmt($stmt);

    if ($affected !== 1) {

        error_log(
            "Affected rows: " .
            var_export($affected, true) .
            " SQL: " . $sql
        );

        throw new RuntimeException(
            "Record could not be updated."
        );
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $proposalId = filter_var(
        $_POST["proposal_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $action = $_POST["action"] ?? "";

    if (
        !hash_equals(
            $_SESSION["manage_proposal_csrf"],
            (string)($_POST["csrf"] ?? "")
        ) ||
        !$proposalId ||
        $proposalId < 1 ||
        !in_array($action, ["accept", "reject"], true)
    ) {

        $error = "Invalid request.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $sql = "
                SELECT
                    pr.ProposalID,
                    pr.ProjectID,
                    pr.FreelancerID,
                    pr.EstimatedDuration,
                    pr.ProposalStatus,
                    p.ProjectStatus,
                    p.Deadline
                FROM dbo.Projects p WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Proposals pr WITH (UPDLOCK, HOLDLOCK)
                    ON p.ProjectID = pr.ProjectID
                INNER JOIN dbo.Clients c
                    ON p.ClientID = c.ClientID
                INNER JOIN dbo.Users u
                    ON c.UserID = u.UserID
                WHERE pr.ProposalID = ?
                AND c.UserID = ?
                AND u.AccountStatus = 'Active'
            ";

            $stmt = runQuery($conn, $sql, [
                $proposalId,
                $userId
            ]);

            $proposal = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (
                !$proposal ||
                $proposal["ProposalStatus"] !== "Pending"
            ) {

                throw new RuntimeException(
                    "Proposal unavailable."
                );
            }

            $projectId = (int)$proposal["ProjectID"];
            $freelancerId = (int)$proposal["FreelancerID"];

            if ($action === "accept") {

                if ($proposal["ProjectStatus"] !== "Open") {

                    throw new RuntimeException(
                        "Project is not open."
                    );
                }

                $stmt = runQuery($conn, "
                    SELECT AssignmentID
                    FROM dbo.Assignments WITH (UPDLOCK, HOLDLOCK)
                    WHERE ProjectID = ?
                ", [$projectId]);

                $existing = sqlsrv_fetch_array(
                    $stmt,
                    SQLSRV_FETCH_ASSOC
                );

                sqlsrv_free_stmt($stmt);

                if ($existing === false) {

                    throw new RuntimeException(
                        "Unable to check existing assignments."
                    );
                }

                if ($existing) {

                    throw new RuntimeException(
                        "Project already assigned."
                    );
                }

                $duration = (int)(
                    $proposal["EstimatedDuration"] ?? 7
                );

                if ($duration < 1 || $duration > 3650) {

                    throw new RuntimeException(
                        "Invalid duration."
                    );
                }

                updateOne($conn, "
                    UPDATE dbo.Proposals
                    SET ProposalStatus = 'Accepted'
                    WHERE ProposalID = ?
                    AND ProposalStatus = 'Pending'
                ", [$proposalId]);

                $stmt = runQuery($conn, "
                    SELECT
                        a.AssignmentID,
                        a.AssignmentStatus,
                        p.ProjectStatus
                    FROM dbo.Assignments a
                    INNER JOIN dbo.Projects p
                        ON a.ProjectID = p.ProjectID
                    WHERE a.ProposalID = ?
                    AND a.ProjectID = ?
                    AND a.FreelancerID = ?
                    AND a.AssignmentStatus = 'Active'
                    AND p.ProjectStatus = 'In Progress'
                ", [
                    $proposalId,
                    $projectId,
                    $freelancerId
                ]);

                $assignment = sqlsrv_fetch_array(
                    $stmt,
                    SQLSRV_FETCH_ASSOC
                );

                sqlsrv_free_stmt($stmt);

                if (!$assignment) {

                    throw new RuntimeException(
                        "Automatic assignment creation failed."
                    );
                }

                $stmt = runQuery($conn, "
                    UPDATE dbo.Proposals
                    SET ProposalStatus = 'Rejected'
                    WHERE ProjectID = ?
                    AND ProposalID <> ?
                    AND ProposalStatus = 'Pending'
                ", [
                    $projectId,
                    $proposalId
                ]);

                sqlsrv_free_stmt($stmt);

                $success = "Proposal accepted and project assigned successfully!";

            } else {

                updateOne($conn, "
                    UPDATE dbo.Proposals
                    SET ProposalStatus = 'Rejected'
                    WHERE ProposalID = ?
                    AND ProposalStatus = 'Pending'
                ", [$proposalId]);

                $success = "Proposal rejected successfully.";
            }

            if (!sqlsrv_commit($conn)) {

                error_log(print_r(sqlsrv_errors(), true));

                throw new RuntimeException(
                    "Commit failed."
                );
            }

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log(
                "Proposal processing error: " .
                $ex->getMessage()
            );

            $success = "";

            $error = "Unable to process proposal. Please check its current status.";
        }
    }
}

$sql = "
    SELECT
        pr.ProposalID,
        p.ProjectTitle,
        p.ProjectStatus,
        u.FullName AS FreelancerName,
        pr.ProposalDescription,
        pr.ProposedBudget,
        pr.EstimatedDuration,
        pr.ProposalStatus
    FROM dbo.Proposals pr
    INNER JOIN dbo.Projects p
        ON pr.ProjectID = p.ProjectID
    INNER JOIN dbo.Clients c
        ON p.ClientID = c.ClientID
    INNER JOIN dbo.Freelancers f
        ON pr.FreelancerID = f.FreelancerID
    INNER JOIN dbo.Users u
        ON f.UserID = u.UserID
    WHERE c.UserID = ?
    ORDER BY pr.ProposalID DESC
";

$stmt = sqlsrv_query($conn, $sql, [$userId]);

$proposals = [];

if ($stmt !== false) {

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $proposals[] = $row;
    }

    if ($row === false) {

        error_log(print_r(sqlsrv_errors(), true));
        $error = "Unable to retrieve all proposals.";
    }

    sqlsrv_free_stmt($stmt);

} else {

    error_log(print_r(sqlsrv_errors(), true));

    $error = "Unable to retrieve proposals.";
}

sqlsrv_close($conn);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Manage Proposals | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.proposal-card {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-top: 20px;
}

.proposal-card h3 {
    color: white;
    margin: 15px 0;
}

.proposal-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.proposal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.proposal-status {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 13px;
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
    color: white;
}

.proposal-actions {
    display: flex;
    gap: 12px;
    margin-top: 20px;
    flex-wrap: wrap;
}

.accept-button,
.reject-button {
    border: none;
    padding: 12px 20px;
    border-radius: 8px;
    color: white;
    cursor: pointer;
    font-weight: 600;
    transition: 0.2s;
}

.accept-button {
    background: #059669;
}

.accept-button:hover {
    background: #047857;
}

.reject-button {
    background: #dc2626;
}

.reject-button:hover {
    background: #b91c1c;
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

        <a href="manage_proposals.php"
           class="sidebar-link active">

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

        <h2>Manage Proposals</h2>

        <p>Workspace / Proposal Management</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong>
                <?php echo e($fullName); ?>
            </strong>

            <p>Client Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">
                PROPOSAL MANAGEMENT
            </span>

            <h1>Review Freelancer Proposals</h1>

            <p>
                Evaluate submissions and select the right professionals.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-file-contract"></i>

        </div>

    </section>

    <section class="project-panel">

        <h2>Received Proposals</h2>

        <p style="color:#94a3b8;margin-top:10px;">

            Showing
            <?php echo count($proposals); ?>
            proposals

        </p>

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

        <?php if (empty($proposals) && !$error): ?>

            <div class="empty-state">

                <i class="fa-solid fa-file-lines"></i>

                <h3>No Proposals Yet</h3>

                <p>
                    Freelancer submissions will appear here.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($proposals as $proposal): ?>

            <?php

            $status = strtolower(
                (string)$proposal["ProposalStatus"]
            );

            $statusClass = in_array(
                $status,
                ["pending", "accepted", "rejected"],
                true
            ) ? $status : "other";

            ?>

            <div class="proposal-card">

                <div class="proposal-header">

                    <span>

                        Proposal #<?php echo e(
                            $proposal["ProposalID"]
                        ); ?>

                    </span>

                    <span class="proposal-status <?php echo e($statusClass); ?>">

                        <?php echo e(
                            $proposal["ProposalStatus"]
                        ); ?>

                    </span>

                </div>

                <h3>

                    <?php echo e(
                        $proposal["ProjectTitle"]
                    ); ?>

                </h3>

                <p>

                    <i class="fa-solid fa-user"></i>

                    Freelancer:

                    <?php echo e(
                        $proposal["FreelancerName"]
                    ); ?>

                </p>

                <p>

                    <?php echo nl2br(
                        e($proposal["ProposalDescription"])
                    ); ?>

                </p>

                <div class="detail-grid"
                     style="margin-top:20px;">

                    <div class="detail-item">

                        <p>Proposed Budget</p>

                        <h3>

                            LKR <?php echo number_format(
                                (float)$proposal["ProposedBudget"],
                                2
                            ); ?>

                        </h3>

                    </div>

                    <div class="detail-item">

                        <p>Estimated Duration</p>

                        <h3>

                            <?php echo e(
                                $proposal["EstimatedDuration"] ?? 7
                            ); ?> days

                        </h3>

                    </div>

                </div>

                <?php if ($proposal["ProposalStatus"] === "Pending"): ?>

                    <form method="POST"
                          class="proposal-actions">

                        <input type="hidden"
                               name="csrf"
                               value="<?php echo e($_SESSION["manage_proposal_csrf"]); ?>">

                        <input type="hidden"
                               name="proposal_id"
                               value="<?php echo e($proposal["ProposalID"]); ?>">

                        <?php if ($proposal["ProjectStatus"] === "Open"): ?>

                            <button type="submit"
                                    name="action"
                                    value="accept"
                                    class="accept-button"
                                    onclick="return confirm('Accept this proposal and assign the project?');">

                                <i class="fa-solid fa-check"></i>

                                Accept Proposal

                            </button>

                        <?php endif; ?>

                        <button type="submit"
                                name="action"
                                value="reject"
                                class="reject-button"
                                onclick="return confirm('Reject this proposal?');">

                            <i class="fa-solid fa-xmark"></i>

                            Reject Proposal

                        </button>

                    </form>

                <?php elseif ($proposal["ProposalStatus"] === "Accepted"): ?>

                    <div class="success-message">

                        <i class="fa-solid fa-circle-check"></i>

                        This proposal has been accepted and the project has been assigned.

                    </div>

                <?php elseif ($proposal["ProposalStatus"] === "Rejected"): ?>

                    <div class="error-message">

                        <i class="fa-solid fa-circle-xmark"></i>

                        This proposal has been rejected.

                    </div>

                <?php endif; ?>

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