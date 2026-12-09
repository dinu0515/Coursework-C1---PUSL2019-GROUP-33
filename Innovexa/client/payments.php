<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Client");

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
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
$success = $_SESSION["payment_success"] ?? "";

unset($_SESSION["payment_success"]);

$projects = [];

if (empty($_SESSION["payment_csrf"])) {
    $_SESSION["payment_csrf"] = bin2hex(random_bytes(32));
}

$methods = [
    "Online Payment",
    "Card",
    "Bank Transfer"
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $assignmentId = filter_var(
        $_POST["assignment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $amount = trim((string)($_POST["amount"] ?? ""));
    $method = $_POST["payment_method"] ?? "";

    if (
        !hash_equals(
            $_SESSION["payment_csrf"],
            (string)($_POST["csrf"] ?? "")
        ) ||
        !$assignmentId ||
        $assignmentId < 1 ||
        !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) ||
        (float)$amount <= 0 ||
        !in_array($method, $methods, true)
    ) {

        $error = "Please enter valid payment details.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $stmt = runQuery($conn, "
                SELECT
                    a.AssignmentID,
                    pr.ProposedBudget
                FROM dbo.Assignments a WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Projects p
                    ON a.ProjectID = p.ProjectID
                INNER JOIN dbo.Clients c
                    ON p.ClientID = c.ClientID
                INNER JOIN dbo.Proposals pr
                    ON a.ProposalID = pr.ProposalID
                INNER JOIN dbo.Users u
                    ON c.UserID = u.UserID
                WHERE a.AssignmentID = ?
                AND c.UserID = ?
                AND u.AccountStatus = 'Active'
                AND a.AssignmentStatus IN (
                    'Active',
                    'In Progress',
                    'Completed'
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
                    "Assignment unavailable."
                );
            }

            $stmt = runQuery($conn, "
                SELECT ISNULL(SUM(Amount), 0) AS ReservedAmount
                FROM dbo.Payments WITH (UPDLOCK, HOLDLOCK)
                WHERE AssignmentID = ?
                AND PaymentStatus IN (
                    'Completed',
                    'Pending'
                )
            ", [$assignmentId]);

            $payment = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (!$payment) {
                throw new RuntimeException(
                    "Unable to calculate payment balance."
                );
            }

            $budgetCents = (int)round(
                (float)$assignment["ProposedBudget"] * 100
            );

            $reservedCents = (int)round(
                (float)$payment["ReservedAmount"] * 100
            );

            $amountCents = (int)round(
                (float)$amount * 100
            );

            $remainingCents =
                $budgetCents - $reservedCents;

            if ($amountCents > $remainingCents) {

                throw new RuntimeException(
                    "Payment exceeds remaining balance."
                );
            }

            $stmt = runQuery($conn, "
                INSERT INTO dbo.Payments
                (
                    AssignmentID,
                    Amount,
                    PaymentMethod,
                    PaymentStatus
                )
                VALUES (?, ?, ?, 'Pending')
            ", [
                $assignmentId,
                $amount,
                $method
            ]);

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {
                throw new RuntimeException(
                    "Payment insertion failed."
                );
            }

            if (!sqlsrv_commit($conn)) {
                throw new RuntimeException(
                    "Unable to save payment."
                );
            }

            $_SESSION["payment_success"] =
                "Demo payment request recorded successfully!";

            header("Location: payments.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log(
                "Payment error: " . $ex->getMessage()
            );

            $error =
                "Unable to record payment. Check the remaining balance.";
        }
    }
}

try {

    $stmt = runQuery($conn, "
        SELECT
            a.AssignmentID,
            p.ProjectTitle,
            u.FullName AS FreelancerName,
            pr.ProposedBudget,
            ISNULL(pay.PaidAmount, 0) AS PaidAmount,
            ISNULL(pay.PendingAmount, 0) AS PendingAmount
        FROM dbo.Assignments a
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID
        INNER JOIN dbo.Proposals pr
            ON a.ProposalID = pr.ProposalID
        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        OUTER APPLY
        (
            SELECT
                SUM(
                    CASE
                        WHEN PaymentStatus = 'Completed'
                        THEN Amount ELSE 0
                    END
                ) AS PaidAmount,
                SUM(
                    CASE
                        WHEN PaymentStatus = 'Pending'
                        THEN Amount ELSE 0
                    END
                ) AS PendingAmount
            FROM dbo.Payments
            WHERE AssignmentID = a.AssignmentID
        ) pay
        WHERE c.UserID = ?
        AND a.AssignmentStatus IN (
            'Active',
            'In Progress',
            'Completed'
        )
        ORDER BY a.AssignmentID DESC
    ", [$userId]);

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $row["RemainingBalance"] = max(
            0,
            (float)$row["ProposedBudget"]
            - (float)$row["PaidAmount"]
            - (float)$row["PendingAmount"]
        );

        $projects[] = $row;
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException(
            "Payment retrieval failed."
        );
    }

    sqlsrv_free_stmt($stmt);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve payment information.";
}

$totalBudget = 0;
$totalPaid = 0;
$totalPending = 0;
$totalRemaining = 0;

foreach ($projects as $project) {

    $totalBudget += (float)$project["ProposedBudget"];
    $totalPaid += (float)$project["PaidAmount"];
    $totalPending += (float)$project["PendingAmount"];
    $totalRemaining += $project["RemainingBalance"];
}

sqlsrv_close($conn);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Payments | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.payment-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.payment-panel h2 {
    color: white;
    margin-bottom: 20px;
}

.payment-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-top: 20px;
}

.payment-card h3 {
    color: white;
    margin: 12px 0;
}

.payment-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.payment-details {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(160px, 1fr)
    );
    gap: 15px;
    margin-top: 20px;
}

.payment-detail {
    background: #111827;
    border: 1px solid #334155;
    padding: 18px;
    border-radius: 8px;
}

.payment-detail span {
    color: #94a3b8;
    font-size: 13px;
}

.payment-detail h4 {
    color: white;
    margin-top: 10px;
}

.form-group {
    margin: 20px 0;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-weight: 600;
    margin-bottom: 10px;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 14px;
    background: #111827;
    border: 1px solid #334155;
    color: white;
    border-radius: 8px;
    box-sizing: border-box;
}

.payment-button {
    border: none;
    background: #6366f1;
    color: white;
    padding: 14px 24px;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
}

.payment-button:hover {
    background: #4f46e5;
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

.demo-notice {
    background: #312e81;
    color: #c7d2fe;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
}

.history-link {
    display: inline-block;
    background: #334155;
    color: white;
    padding: 12px 20px;
    border-radius: 8px;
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

        <a href="payments.php" class="sidebar-link active">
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

        <h2>Payments</h2>

        <p>Workspace / Payment Management</p>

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
                PAYMENT MANAGEMENT
            </span>

            <h1>Manage Project Payments</h1>

            <p>
                Track project budgets, payment requests
                and outstanding balances.
            </p>

        </div>

        <div class="welcome-icon">
            <i class="fa-solid fa-wallet"></i>
        </div>

    </section>

    <div class="demo-notice">

        <i class="fa-solid fa-circle-info"></i>

        Demonstration payment system.
        No real money will be transferred.

    </div>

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
                <i class="fa-solid fa-wallet"></i>
            </div>

            <p>Total Contract Value</p>

            <h2>LKR <?php echo number_format($totalBudget, 2); ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon green">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <p>Completed Payments</p>

            <h2>LKR <?php echo number_format($totalPaid, 2); ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">
                <i class="fa-solid fa-clock"></i>
            </div>

            <p>Pending Payments</p>

            <h2>LKR <?php echo number_format($totalPending, 2); ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">
                <i class="fa-solid fa-credit-card"></i>
            </div>

            <p>Available Balance</p>

            <h2>LKR <?php echo number_format($totalRemaining, 2); ?></h2>

        </div>

    </section>

    <section class="payment-panel">

        <h2>Project Payments</h2>

        <?php if (empty($projects) && !$error): ?>

            <div class="empty-state">

                <i class="fa-solid fa-wallet"></i>

                <h3>No Assigned Projects</h3>

                <p>
                    Payment requests become available
                    after a project has been assigned.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($projects as $project): ?>

            <div class="payment-card">

                <p>
                    Assignment #<?php echo
                        (int)$project["AssignmentID"];
                    ?>
                </p>

                <h3>
                    <?php echo e($project["ProjectTitle"]); ?>
                </h3>

                <p>

                    <i class="fa-solid fa-user"></i>

                    Freelancer:

                    <?php echo e($project["FreelancerName"]); ?>

                </p>

                <div class="payment-details">

                    <div class="payment-detail">

                        <span>Agreed Budget</span>

                        <h4>
                            LKR <?php echo number_format(
                                (float)$project["ProposedBudget"],
                                2
                            ); ?>
                        </h4>

                    </div>

                    <div class="payment-detail">

                        <span>Completed Payments</span>

                        <h4>
                            LKR <?php echo number_format(
                                (float)$project["PaidAmount"],
                                2
                            ); ?>
                        </h4>

                    </div>

                    <div class="payment-detail">

                        <span>Pending Payments</span>

                        <h4>
                            LKR <?php echo number_format(
                                (float)$project["PendingAmount"],
                                2
                            ); ?>
                        </h4>

                    </div>

                    <div class="payment-detail">

                        <span>Available Balance</span>

                        <h4>
                            LKR <?php echo number_format(
                                $project["RemainingBalance"],
                                2
                            ); ?>
                        </h4>

                    </div>

                </div>

                <?php if ($project["RemainingBalance"] > 0): ?>

                    <form method="POST">

                        <input type="hidden"
                               name="csrf"
                               value="<?php echo e($_SESSION["payment_csrf"]); ?>">

                        <input type="hidden"
                               name="assignment_id"
                               value="<?php echo (int)$project["AssignmentID"]; ?>">

                        <div class="form-group">

                            <label>Payment Amount (LKR)</label>

                            <input type="number"
                                   name="amount"
                                   min="0.01"
                                   max="<?php echo number_format(
                                       $project["RemainingBalance"],
                                       2,
                                       ".",
                                       ""
                                   ); ?>"
                                   step="0.01"
                                   placeholder="Enter demo amount"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Demo Payment Method</label>

                            <select name="payment_method" required>

                                <option value="">
                                    Select Payment Method
                                </option>

                                <?php foreach ($methods as $method): ?>

                                    <option value="<?php echo e($method); ?>">

                                        <?php echo e($method); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <button type="submit"
                                class="payment-button"
                                onclick="return confirm('Record this demo payment request?');">

                            <i class="fa-solid fa-credit-card"></i>

                            Submit Demo Payment

                        </button>

                    </form>

                <?php else: ?>

                    <div class="success-message">

                        No additional payment amount is available.

                    </div>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

        <a href="payment_history.php" class="history-link">

            <i class="fa-solid fa-clock-rotate-left"></i>

            View Payment History

        </a>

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