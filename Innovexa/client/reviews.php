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
$success = $_SESSION["review_success"] ?? "";

unset($_SESSION["review_success"]);

$projects = [];
$reviews = [];

if (empty($_SESSION["review_csrf"])) {
    $_SESSION["review_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $assignmentId = filter_var(
        $_POST["assignment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $rating = filter_var(
        $_POST["rating"] ?? "",
        FILTER_VALIDATE_INT
    );

    $comment = trim(
        (string)($_POST["comment"] ?? "")
    );

    if (
        !hash_equals(
            $_SESSION["review_csrf"],
            (string)($_POST["csrf"] ?? "")
        ) ||
        !$assignmentId ||
        $assignmentId < 1 ||
        $rating === false ||
        $rating < 1 ||
        $rating > 5 ||
        $comment === "" ||
        strlen($comment) > 500
    ) {

        $error = "Please enter valid review details.";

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
                SELECT ReviewID
                FROM dbo.Reviews WITH (UPDLOCK, HOLDLOCK)
                WHERE AssignmentID = ?
            ", [$assignmentId]);

            $existing = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if ($existing === false) {

                throw new RuntimeException(
                    "Unable to check existing reviews."
                );
            }

            if ($existing) {

                throw new RuntimeException(
                    "Review already exists."
                );
            }

            $stmt = runQuery($conn, "
                INSERT INTO dbo.Reviews
                (
                    AssignmentID,
                    Rating,
                    ReviewComment,
                    ReviewDate
                )
                VALUES (?, ?, ?, SYSDATETIME())
            ", [
                $assignmentId,
                $rating,
                $comment
            ]);

            while (($next = sqlsrv_next_result($stmt)) === true) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {

                throw new RuntimeException(
                    "Review insertion failed."
                );
            }

            if (!sqlsrv_commit($conn)) {

                throw new RuntimeException(
                    "Unable to save review."
                );
            }

            $_SESSION["review_success"] =
                "Review submitted successfully!";

            header("Location: reviews.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log(
                "Review error: " . $ex->getMessage()
            );

            $error =
                "Unable to submit review. Check whether this assignment has already been reviewed.";
        }
    }
}

try {

    $stmt = runQuery($conn, "
        SELECT
            a.AssignmentID,
            p.ProjectTitle,
            u.FullName AS FreelancerName,
            a.AssignmentStatus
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
        AND a.AssignmentStatus IN (
            'Active',
            'In Progress',
            'Completed'
        )
        AND NOT EXISTS
        (
            SELECT 1
            FROM dbo.Reviews r
            WHERE r.AssignmentID = a.AssignmentID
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

    $stmt = runQuery($conn, "
        SELECT
            r.ReviewID,
            r.AssignmentID,
            r.Rating,
            r.ReviewComment,
            r.ReviewDate,
            p.ProjectTitle,
            u.FullName AS FreelancerName
        FROM dbo.Reviews r
        INNER JOIN dbo.Assignments a
            ON r.AssignmentID = a.AssignmentID
        INNER JOIN dbo.Projects p
            ON a.ProjectID = p.ProjectID
        INNER JOIN dbo.Clients c
            ON p.ClientID = c.ClientID
        INNER JOIN dbo.Freelancers f
            ON a.FreelancerID = f.FreelancerID
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE c.UserID = ?
        ORDER BY r.ReviewDate DESC,
                 r.ReviewID DESC
    ", [$userId]);

    while ($row = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    )) {

        $reviews[] = $row;
    }

    if ($row === false) {
        sqlsrv_free_stmt($stmt);
        throw new RuntimeException("Review retrieval failed.");
    }

    sqlsrv_free_stmt($stmt);

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve review information.";
}

$totalReviews = count($reviews);
$totalRating = 0;
$fiveStarReviews = 0;

foreach ($reviews as $review) {

    $totalRating += (int)$review["Rating"];

    if ((int)$review["Rating"] === 5) {
        $fiveStarReviews++;
    }
}

$averageRating = $totalReviews > 0
    ? round($totalRating / $totalReviews, 1)
    : 0;

sqlsrv_close($conn);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Reviews & Ratings | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.review-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.review-panel h2 {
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
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 14px;
    box-sizing: border-box;
    font-size: 15px;
}

.form-group textarea {
    min-height: 140px;
    resize: vertical;
}

.star-rating {
    display: flex;
    flex-direction: row-reverse;
    justify-content: flex-end;
    gap: 12px;
    margin: 18px 0;
}

.star-rating input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.star-rating label {
    color: #475569;
    font-size: 38px;
    cursor: pointer;
    transition: 0.2s;
}

.star-rating input:focus-visible + label {
    outline: 2px solid #818cf8;
    outline-offset: 4px;
}

.star-rating label:hover,
.star-rating label:hover ~ label,
.star-rating input:checked ~ label {
    color: #fbbf24;
}

.rating-text {
    color: #94a3b8;
    margin-bottom: 20px;
}

.submit-button {
    border: none;
    background: #6366f1;
    color: white;
    padding: 14px 25px;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
}

.submit-button:hover {
    background: #4f46e5;
}

.review-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 24px;
    margin-top: 20px;
}

.review-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.review-card h3 {
    color: white;
    margin: 12px 0;
}

.review-card p {
    color: #94a3b8;
    line-height: 1.8;
}

.review-stars {
    color: #fbbf24;
    font-size: 22px;
    margin: 15px 0;
}

.empty-star {
    color: #475569;
}

.rating-badge {
    background: #78350f;
    color: #fcd34d;
    padding: 8px 15px;
    border-radius: 20px;
    font-size: 14px;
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

        <a href="reviews.php" class="sidebar-link active">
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

        <h2>Reviews &amp; Ratings</h2>

        <p>Workspace / Review Management</p>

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
                FEEDBACK MANAGEMENT
            </span>

            <h1>Reviews &amp; Ratings</h1>

            <p>
                Share feedback about freelancer performance,
                communication and quality of work.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-star"></i>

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

                <i class="fa-solid fa-comments"></i>

            </div>

            <p>Total Reviews</p>

            <h2><?php echo $totalReviews; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">

                <i class="fa-solid fa-star"></i>

            </div>

            <p>Average Rating</p>

            <h2><?php echo $averageRating; ?>/5</h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon green">

                <i class="fa-solid fa-thumbs-up"></i>

            </div>

            <p>Five Star Reviews</p>

            <h2><?php echo $fiveStarReviews; ?></h2>

        </div>

        <div class="stat-card">

            <div class="stat-icon blue">

                <i class="fa-solid fa-pen"></i>

            </div>

            <p>Available to Review</p>

            <h2><?php echo count($projects); ?></h2>

        </div>

    </section>

    <section class="review-panel">

        <h2>Submit a Review</h2>

        <?php if (empty($projects)): ?>

            <div class="empty-state">

                <i class="fa-solid fa-star"></i>

                <h3>No Projects Available for Review</h3>

                <p>
                    Eligible assignments that have not
                    been reviewed will appear here.
                </p>

            </div>

        <?php else: ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf"
                       value="<?php echo e($_SESSION["review_csrf"]); ?>">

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

                    <label>Rate Freelancer Performance</label>

                    <div class="star-rating">

                        <?php for ($i = 5; $i >= 1; $i--): ?>

                            <input type="radio"
                                   name="rating"
                                   id="star<?php echo $i; ?>"
                                   value="<?php echo $i; ?>"
                                   required>

                            <label for="star<?php echo $i; ?>"
                                   title="<?php echo $i; ?> stars"
                                   aria-label="<?php echo $i; ?> stars">

                                <i class="fa-solid fa-star"></i>

                            </label>

                        <?php endfor; ?>

                    </div>

                    <p class="rating-text" id="ratingText">

                        Select a rating from 1 to 5 stars.

                    </p>

                </div>

                <div class="form-group">

                    <label for="comment">
                        Review Comment
                    </label>

                    <textarea name="comment"
                              id="comment"
                              maxlength="500"
                              placeholder="Describe your experience with the freelancer..."
                              required></textarea>

                </div>

                <button type="submit"
                        class="submit-button"
                        onclick="return confirm('Submit this review? Only one review is allowed per assignment.');">

                    <i class="fa-solid fa-paper-plane"></i>

                    Submit Review

                </button>

            </form>

        <?php endif; ?>

    </section>

    <section class="review-panel">

        <h2>Review History</h2>

        <?php if (empty($reviews)): ?>

            <div class="empty-state">

                <i class="fa-solid fa-comments"></i>

                <h3>No Reviews Submitted Yet</h3>

                <p>
                    Your submitted reviews will appear here.
                </p>

            </div>

        <?php endif; ?>

        <?php foreach ($reviews as $review): ?>

            <div class="review-card">

                <div class="review-header">

                    <p>

                        Review #<?php echo
                            (int)$review["ReviewID"];
                        ?>

                        |

                        Assignment #<?php echo
                            (int)$review["AssignmentID"];
                        ?>

                    </p>

                    <span class="rating-badge">

                        <i class="fa-solid fa-star"></i>

                        <?php echo (int)$review["Rating"]; ?>/5

                    </span>

                </div>

                <h3>

                    <?php echo e(
                        $review["ProjectTitle"]
                    ); ?>

                </h3>

                <p>

                    <i class="fa-solid fa-user"></i>

                    Freelancer:

                    <?php echo e(
                        $review["FreelancerName"]
                    ); ?>

                </p>

                <div class="review-stars">

                    <?php for ($i = 1; $i <= 5; $i++): ?>

                        <i class="fa-solid fa-star <?php echo
                            $i > (int)$review["Rating"]
                                ? "empty-star"
                                : "";
                        ?>"></i>

                    <?php endfor; ?>

                </div>

                <p>

                    <?php echo nl2br(e(
                        $review["ReviewComment"]
                    )); ?>

                </p>

                <p style="margin-top:15px;">

                    <i class="fa-solid fa-clock"></i>

                    <?php echo e(
                        formatDate($review["ReviewDate"])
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

const ratings = document.querySelectorAll(
    'input[name="rating"]'
);

const ratingText = document.getElementById("ratingText");

const descriptions = {
    1: "Poor",
    2: "Fair",
    3: "Good",
    4: "Very Good",
    5: "Excellent"
};

ratings.forEach(function(rating) {

    rating.addEventListener("change", function() {

        ratingText.textContent =
            rating.value + "/5 - " +
            descriptions[rating.value];
    });
});

</script>

</body>

</html>