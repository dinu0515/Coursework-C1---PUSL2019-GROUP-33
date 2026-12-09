<?php
require_once __DIR__ . "/../includes/auth_check.php";
requireRole("Freelancer");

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
$fullName = $_SESSION["full_name"] ?? "Freelancer";

$error = "";
$success = $_SESSION["skills_success"] ?? "";

unset($_SESSION["skills_success"]);

$freelancerId = 0;
$mySkills = [];
$availableSkills = [];

$levels = [
    "Beginner",
    "Intermediate",
    "Advanced",
    "Expert"
];

if (empty($_SESSION["skills_csrf"])) {
    $_SESSION["skills_csrf"] = bin2hex(random_bytes(32));
}

try {

    $stmt = runQuery($conn, "
        SELECT f.FreelancerID
        FROM dbo.Freelancers f
        INNER JOIN dbo.Users u
            ON f.UserID = u.UserID
        WHERE f.UserID = ?
        AND u.UserRole = 'Freelancer'
        AND u.AccountStatus = 'Active'
    ", [$userId]);

    $freelancer = sqlsrv_fetch_array(
        $stmt,
        SQLSRV_FETCH_ASSOC
    );

    sqlsrv_free_stmt($stmt);

    if (!$freelancer) {
        throw new RuntimeException(
            "Freelancer account unavailable."
        );
    }

    $freelancerId = (int)$freelancer["FreelancerID"];

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "Unable to retrieve freelancer account.";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    $freelancerId > 0
) {

    $action = (string)($_POST["action"] ?? "");

    $skillId = filter_var(
        $_POST["skill_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $level = (string)($_POST["proficiency"] ?? "");

    $years = filter_var(
        $_POST["years"] ?? "",
        FILTER_VALIDATE_INT
    );

    if (!hash_equals(
        $_SESSION["skills_csrf"],
        (string)($_POST["csrf"] ?? "")
    )) {

        $error = "Invalid request. Please refresh.";

    } elseif (
        !$skillId ||
        $skillId < 1 ||
        !in_array(
            $action,
            ["add", "update", "delete"],
            true
        )
    ) {

        $error = "Invalid skill selection.";

    } elseif (
        $action !== "delete" &&
        (
            !in_array($level, $levels, true) ||
            $years === false ||
            $years < 0 ||
            $years > 2147483647
        )
    ) {

        $error = "Please enter valid skill details.";

    } elseif (!sqlsrv_begin_transaction($conn)) {

        $error = "Unable to start transaction.";

    } else {

        try {

            $stmt = runQuery($conn, "
                SELECT f.FreelancerID
                FROM dbo.Freelancers f WITH (UPDLOCK, HOLDLOCK)
                INNER JOIN dbo.Users u WITH (UPDLOCK, HOLDLOCK)
                    ON f.UserID = u.UserID
                WHERE f.FreelancerID = ?
                AND f.UserID = ?
                AND u.UserRole = 'Freelancer'
                AND u.AccountStatus = 'Active'
            ", [$freelancerId, $userId]);

            $account = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if (!$account) {
                throw new RuntimeException(
                    "Account unavailable."
                );
            }

            $stmt = runQuery($conn, "
                SELECT SkillID
                FROM dbo.Freelancer_Skills
                    WITH (UPDLOCK, HOLDLOCK)
                WHERE FreelancerID = ?
                AND SkillID = ?
            ", [$freelancerId, $skillId]);

            $existing = sqlsrv_fetch_array(
                $stmt,
                SQLSRV_FETCH_ASSOC
            );

            sqlsrv_free_stmt($stmt);

            if ($existing === false) {
                throw new RuntimeException(
                    "Skill verification failed."
                );
            }

            if ($action === "add") {

                if ($existing) {
                    throw new DomainException(
                        "This skill already exists."
                    );
                }

                $stmt = runQuery($conn, "
                    SELECT SkillID
                    FROM dbo.AI_Skills
                    WHERE SkillID = ?
                ", [$skillId]);

                $validSkill = sqlsrv_fetch_array(
                    $stmt,
                    SQLSRV_FETCH_ASSOC
                );

                sqlsrv_free_stmt($stmt);

                if (!$validSkill) {
                    throw new DomainException(
                        "Selected skill is unavailable."
                    );
                }

                $stmt = runQuery($conn, "
                    INSERT INTO dbo.Freelancer_Skills
                    (
                        FreelancerID,
                        SkillID,
                        ProficiencyLevel,
                        YearsOfExperience
                    )
                    VALUES (?, ?, ?, ?)
                ", [
                    $freelancerId,
                    $skillId,
                    $level,
                    $years
                ]);

                $message = "Skill added successfully!";

            } elseif ($action === "update") {

                if (!$existing) {
                    throw new DomainException(
                        "Skill could not be found."
                    );
                }

                $stmt = runQuery($conn, "
                    UPDATE dbo.Freelancer_Skills
                    SET ProficiencyLevel = ?,
                        YearsOfExperience = ?
                    WHERE FreelancerID = ?
                    AND SkillID = ?
                ", [
                    $level,
                    $years,
                    $freelancerId,
                    $skillId
                ]);

                $message = "Skill updated successfully!";

            } else {

                if (!$existing) {
                    throw new DomainException(
                        "Skill could not be found."
                    );
                }

                $stmt = runQuery($conn, "
                    DELETE FROM dbo.Freelancer_Skills
                    WHERE FreelancerID = ?
                    AND SkillID = ?
                ", [
                    $freelancerId,
                    $skillId
                ]);

                $message = "Skill removed successfully!";
            }

            while (
                ($next = sqlsrv_next_result($stmt)) === true
            ) {
            }

            sqlsrv_free_stmt($stmt);

            if ($next === false) {
                throw new RuntimeException(
                    "Skill operation failed."
                );
            }

            if (!sqlsrv_commit($conn)) {
                throw new RuntimeException(
                    "Unable to save changes."
                );
            }

            $_SESSION["skills_success"] = $message;

            header("Location: my_skills.php");
            exit;

        } catch (Throwable $ex) {

            sqlsrv_rollback($conn);

            error_log($ex->getMessage());

            $error = $ex instanceof DomainException
                ? $ex->getMessage()
                : "Unable to complete skill operation.";
        }
    }
}

if ($freelancerId > 0) {

    try {

        $stmt = runQuery($conn, "
            SELECT
                s.SkillID,
                s.SkillName,
                s.SkillCategory,
                s.Description,
                fs.ProficiencyLevel,
                fs.YearsOfExperience
            FROM dbo.Freelancer_Skills fs
            INNER JOIN dbo.AI_Skills s
                ON fs.SkillID = s.SkillID
            WHERE fs.FreelancerID = ?
            ORDER BY s.SkillName
        ", [$freelancerId]);

        while ($row = sqlsrv_fetch_array(
            $stmt,
            SQLSRV_FETCH_ASSOC
        )) {
            $mySkills[] = $row;
        }

        sqlsrv_free_stmt($stmt);

        if ($row === false) {
            throw new RuntimeException(
                "Unable to retrieve skills."
            );
        }

        $stmt = runQuery($conn, "
            SELECT
                s.SkillID,
                s.SkillName,
                s.SkillCategory
            FROM dbo.AI_Skills s
            WHERE NOT EXISTS
            (
                SELECT 1
                FROM dbo.Freelancer_Skills fs
                WHERE fs.SkillID = s.SkillID
                AND fs.FreelancerID = ?
            )
            ORDER BY s.SkillCategory, s.SkillName
        ", [$freelancerId]);

        while ($row = sqlsrv_fetch_array(
            $stmt,
            SQLSRV_FETCH_ASSOC
        )) {
            $availableSkills[] = $row;
        }

        sqlsrv_free_stmt($stmt);

        if ($row === false) {
            throw new RuntimeException(
                "Unable to retrieve available skills."
            );
        }

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = "Unable to retrieve skill information.";
    }
}

$totalSkills = count($mySkills);
$expertSkills = 0;
$advancedSkills = 0;
$otherSkills = 0;

foreach ($mySkills as $skill) {

    if ($skill["ProficiencyLevel"] === "Expert") {
        $expertSkills++;
    } elseif ($skill["ProficiencyLevel"] === "Advanced") {
        $advancedSkills++;
    } else {
        $otherSkills++;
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

<title>My Skills | Innovexa</title>

<link rel="stylesheet" href="../assets/css/style.css">

<link rel="stylesheet" href="../assets/css/workspace.css">

<link rel="stylesheet" href="../assets/css/projects.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

.skills-panel {
    background: #111827;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    margin-top: 25px;
}

.skills-panel h2 {
    color: white;
    margin-bottom: 12px;
}

.panel-description {
    color: #94a3b8;
    line-height: 1.7;
    margin-bottom: 25px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 220px), 1fr)
    );
    gap: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    color: #e2e8f0;
    font-weight: 600;
    margin-bottom: 10px;
}

.form-group input,
.form-group select,
.search-input {
    width: 100%;
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px;
    box-sizing: border-box;
    font-size: 14px;
}

.form-group input:focus,
.form-group select:focus,
.search-input:focus {
    outline: none;
    border-color: #818cf8;
}

.primary-button {
    background: #6366f1;
    color: white;
    border: none;
    padding: 13px 22px;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
}

.primary-button:hover {
    background: #4f46e5;
}

.skills-grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(min(100%, 310px), 1fr)
    );
    gap: 20px;
    margin-top: 20px;
}

.skill-card {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 22px;
    transition: 0.2s;
}

.skill-card:hover {
    border-color: #6366f1;
}

.skill-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 18px;
}

.skill-icon {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    background: #312e81;
    color: #c7d2fe;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.skill-header h3 {
    color: white;
    margin-bottom: 6px;
}

.skill-header p {
    color: #94a3b8;
    font-size: 13px;
}

.skill-description {
    color: #94a3b8;
    line-height: 1.7;
    font-size: 14px;
    margin-bottom: 15px;
}

.level-badge {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 15px;
}

.expert {
    background: #312e81;
    color: #c7d2fe;
}

.advanced {
    background: #064e3b;
    color: #6ee7b7;
}

.intermediate {
    background: #78350f;
    color: #fcd34d;
}

.beginner {
    background: #1e3a8a;
    color: #bfdbfe;
}

.experience-box {
    background: #111827;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.experience-box span {
    color: #94a3b8;
    font-size: 13px;
}

.experience-box h3 {
    color: white;
    margin-top: 8px;
}

.card-actions {
    display: flex;
    gap: 10px;
}

.card-actions form {
    flex: 1;
}

.edit-button,
.delete-button {
    width: 100%;
    padding: 12px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.edit-button {
    flex: 1;
    background: #312e81;
    color: #c7d2fe;
}

.delete-button {
    background: #7f1d1d;
    color: #fecaca;
}

.edit-button:hover {
    background: #4338ca;
}

.delete-button:hover {
    background: #991b1b;
}

.edit-form {
    margin-top: 20px;
    border-top: 1px solid #334155;
    padding-top: 20px;
}

.edit-form[hidden] {
    display: none;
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

.clickable-stat {
    cursor: pointer;
    transition: 0.2s;
}

.clickable-stat:hover {
    transform: translateY(-3px);
    border-color: #818cf8;
}

.clickable-stat.selected {
    border-color: #818cf8;
    box-shadow: inset 0 0 0 1px #818cf8;
    background: #1e293b;
}

.clickable-stat:focus-visible {
    outline: 2px solid #818cf8;
    outline-offset: 3px;
}

.filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
}

.filter-bar input {
    flex: 1;
    min-width: 180px;
}

.filter-bar select {
    background: #0f172a;
    color: white;
    border: 1px solid #334155;
    border-radius: 8px;
    padding: 13px;
}

.results-count {
    color: #94a3b8;
    font-size: 14px;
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

        <a href="browse_projects.php" class="sidebar-link">
            <i class="fa-solid fa-magnifying-glass"></i>
            Browse Projects
        </a>

        <a href="my_proposals.php" class="sidebar-link">
            <i class="fa-solid fa-file-lines"></i>
            My Proposals
        </a>

        <a href="my_projects.php" class="sidebar-link">
            <i class="fa-solid fa-folder-open"></i>
            My Projects
        </a>

        <a href="project_progress.php" class="sidebar-link">
            <i class="fa-solid fa-chart-line"></i>
            Project Progress
        </a>

        <a href="my_skills.php" class="sidebar-link active">
            <i class="fa-solid fa-code"></i>
            My Skills
        </a>

        <a href="my_services.php" class="sidebar-link">
            <i class="fa-solid fa-briefcase"></i>
            My Services
        </a>

        <a href="payment_history.php" class="sidebar-link">
            <i class="fa-solid fa-wallet"></i>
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

        <small>Freelancer Workspace</small>

    </div>

</aside>

<div class="client-main">

<header class="dashboard-topbar">

    <div>

        <h2>My Skills</h2>

        <p>Workspace / Skill Management</p>

    </div>

    <div class="dashboard-user">

        <div class="user-avatar">

            <i class="fa-solid fa-user"></i>

        </div>

        <div>

            <strong><?= e($fullName) ?></strong>

            <p>Freelancer Account</p>

        </div>

    </div>

</header>

<main class="dashboard-content">

    <section class="welcome-banner">

        <div>

            <span class="welcome-label">
                PROFESSIONAL EXPERTISE
            </span>

            <h1>Manage Your AI Skills</h1>

            <p>
                Showcase your expertise and
                improve your professional profile.
            </p>

        </div>

        <div class="welcome-icon">

            <i class="fa-solid fa-code"></i>

        </div>

    </section>

    <?php if ($success !== ""): ?>

        <div class="success-message">

            <i class="fa-solid fa-circle-check"></i>

            <?= e($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message">

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <?php if ($freelancerId > 0): ?>

    <section class="stats-grid">

        <div class="stat-card clickable-stat selected"
             data-filter=""
             role="button"
             tabindex="0"
             aria-pressed="true">

            <div class="stat-icon purple">

                <i class="fa-solid fa-code"></i>

            </div>

            <p>Total Skills</p>

            <h2><?= $totalSkills ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Expert"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon green">

                <i class="fa-solid fa-award"></i>

            </div>

            <p>Expert Skills</p>

            <h2><?= $expertSkills ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Advanced"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon blue">

                <i class="fa-solid fa-chart-line"></i>

            </div>

            <p>Advanced Skills</p>

            <h2><?= $advancedSkills ?></h2>

        </div>

        <div class="stat-card clickable-stat"
             data-filter="Other"
             role="button"
             tabindex="0"
             aria-pressed="false">

            <div class="stat-icon orange">

                <i class="fa-solid fa-book-open"></i>

            </div>

            <p>Other Skills</p>

            <h2><?= $otherSkills ?></h2>

        </div>

    </section>

    <section class="skills-panel">

        <h2>

            <i class="fa-solid fa-circle-plus"></i>

            Add New Skill

        </h2>

        <p class="panel-description">

            Select an AI skill and specify your
            proficiency level and experience.

        </p>

        <?php if (!empty($availableSkills)): ?>

        <form method="POST">

            <input type="hidden"
                   name="csrf"
                   value="<?= e($_SESSION["skills_csrf"]) ?>">

            <input type="hidden"
                   name="action"
                   value="add">

            <div class="form-grid">

                <div class="form-group">

                    <label for="skill_id">AI Skill</label>

                    <select name="skill_id"
                            id="skill_id"
                            required>

                        <option value="">
                            Select a skill
                        </option>

                        <?php foreach ($availableSkills as $skill): ?>

                            <option value="<?= (int)$skill["SkillID"] ?>">

                                <?= e($skill["SkillName"]) ?>

                                (<?= e($skill["SkillCategory"]) ?>)

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="proficiency">
                        Proficiency Level
                    </label>

                    <select name="proficiency"
                            id="proficiency"
                            required>

                        <option value="">
                            Select level
                        </option>

                        <?php foreach ($levels as $level): ?>

                            <option value="<?= e($level) ?>">

                                <?= e($level) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="years">
                        Years of Experience
                    </label>

                    <input type="number"
                           name="years"
                           id="years"
                           min="0"
                           max="2147483647"
                           step="1"
                           placeholder="Enter years"
                           required>

                </div>

            </div>

            <button type="submit" class="primary-button">

                <i class="fa-solid fa-plus"></i>

                Add Skill

            </button>

        </form>

        <?php else: ?>

            <p class="panel-description">

                No additional skills are currently available.

            </p>

        <?php endif; ?>

    </section>

    <section class="skills-panel" id="mySkillsPanel">

        <h2>My Professional Skills</h2>

        <p class="panel-description">

            View, update or remove your existing skills.

        </p>

        <div class="filter-bar">

            <input type="text"
                   class="search-input"
                   id="searchInput"
                   aria-label="Search skills"
                   placeholder="Search your skills...">

            <select id="levelFilter"
                    aria-label="Filter proficiency">

                <option value="">All Levels</option>

                <?php foreach ($levels as $level): ?>

                    <option value="<?= e($level) ?>">

                        <?= e($level) ?>

                    </option>

                <?php endforeach; ?>

                <option value="Other">
                    Beginner &amp; Intermediate
                </option>

            </select>

        </div>

        <p class="results-count" id="resultsCount">

            Showing <?= $totalSkills ?> skills

        </p>

        <div class="skills-grid">

            <?php foreach ($mySkills as $skill): ?>

                <?php
                $skillId = (int)$skill["SkillID"];
                ?>

                <article class="skill-card"
                         data-level="<?= e($skill["ProficiencyLevel"]) ?>"
                         data-search="<?= e(
                             $skill["SkillName"] . " " .
                             $skill["SkillCategory"]
                         ) ?>">

                    <div class="skill-header">

                        <div class="skill-icon">

                            <i class="fa-solid fa-code"></i>

                        </div>

                        <div>

                            <h3><?= e($skill["SkillName"]) ?></h3>

                            <p><?= e($skill["SkillCategory"]) ?></p>

                        </div>

                    </div>

                    <span class="level-badge <?= e(
                        strtolower($skill["ProficiencyLevel"])
                    ) ?>">

                        <?= e($skill["ProficiencyLevel"]) ?>

                    </span>

                    <p class="skill-description">

                        <?= e(
                            $skill["Description"]
                            ?: "Professional AI skill."
                        ) ?>

                    </p>

                    <div class="experience-box">

                        <span>Years of Experience</span>

                        <h3>

                            <?= (int)$skill["YearsOfExperience"] ?>

                            Years

                        </h3>

                    </div>

                    <div class="card-actions">

                        <button type="button"
                                class="edit-button"
                                aria-expanded="false"
                                aria-controls="edit-<?= $skillId ?>"
                                onclick="toggleEdit(<?= $skillId ?>, this)">

                            <i class="fa-solid fa-pen"></i>

                            Edit

                        </button>

                        <form method="POST"
                              onsubmit="return confirm('Remove this skill from your profile?');">

                            <input type="hidden"
                                   name="csrf"
                                   value="<?= e($_SESSION["skills_csrf"]) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="delete">

                            <input type="hidden"
                                   name="skill_id"
                                   value="<?= $skillId ?>">

                            <button type="submit"
                                    class="delete-button">

                                <i class="fa-solid fa-trash"></i>

                                Remove

                            </button>

                        </form>

                    </div>

                    <form method="POST"
                          class="edit-form"
                          id="edit-<?= $skillId ?>"
                          hidden>

                        <input type="hidden"
                               name="csrf"
                               value="<?= e($_SESSION["skills_csrf"]) ?>">

                        <input type="hidden"
                               name="action"
                               value="update">

                        <input type="hidden"
                               name="skill_id"
                               value="<?= $skillId ?>">

                        <div class="form-group">

                            <label for="level-<?= $skillId ?>">
                                Proficiency Level
                            </label>

                            <select name="proficiency"
                                    id="level-<?= $skillId ?>"
                                    required>

                                <?php foreach ($levels as $level): ?>

                                    <option value="<?= e($level) ?>"
                                        <?= $skill["ProficiencyLevel"] === $level
                                            ? "selected"
                                            : "" ?>>

                                        <?= e($level) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label for="years-<?= $skillId ?>">
                                Years of Experience
                            </label>

                            <input type="number"
                                   name="years"
                                   id="years-<?= $skillId ?>"
                                   min="0"
                                   max="2147483647"
                                   step="1"
                                   value="<?= (int)$skill["YearsOfExperience"] ?>"
                                   required>

                        </div>

                        <button type="submit"
                                class="primary-button">

                            <i class="fa-solid fa-floppy-disk"></i>

                            Save Changes

                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        </div>

        <div class="empty-state"
             id="noResults"
             style="display:none;">

            <i class="fa-solid fa-code"></i>

            <h3>No Skills Found</h3>

            <p>Add a new skill or change your filters.</p>

        </div>

    </section>

    <?php endif; ?>

</main>

<footer class="dashboard-footer">

    <p>

        &copy; <?= date("Y") ?>

        Innovexa. All rights reserved.

    </p>

</footer>

</div>

</div>

<script>

const searchInput =
    document.getElementById("searchInput");

const levelFilter =
    document.getElementById("levelFilter");

const resultsCount =
    document.getElementById("resultsCount");

const noResults =
    document.getElementById("noResults");

const skillCards = Array.from(
    document.querySelectorAll(".skill-card")
);

const statCards = Array.from(
    document.querySelectorAll(".clickable-stat")
);

function filterSkills() {

    if (!searchInput || !levelFilter) {
        return;
    }

    const search =
        searchInput.value.toLowerCase().trim();

    const level = levelFilter.value;

    let count = 0;

    skillCards.forEach(function(card) {

        const matchesSearch =
            card.dataset.search
                .toLowerCase()
                .includes(search);

        const matchesLevel =
            level === "" ||
            card.dataset.level === level ||
            (
                level === "Other" &&
                ["Beginner", "Intermediate"]
                    .includes(card.dataset.level)
            );

        const visible =
            matchesSearch && matchesLevel;

        card.style.display = visible ? "" : "none";

        if (visible) {
            count++;
        }
    });

    resultsCount.textContent =
        "Showing " + count +
        " of " + skillCards.length + " skills";

    noResults.style.display =
        count === 0 ? "block" : "none";

    statCards.forEach(function(card) {

        const selected =
            card.dataset.filter === level;

        card.classList.toggle(
            "selected",
            selected
        );

        card.setAttribute(
            "aria-pressed",
            selected ? "true" : "false"
        );
    });
}

function selectStat(filter) {

    searchInput.value = "";

    levelFilter.value = filter;

    filterSkills();

    document.getElementById("mySkillsPanel")
        .scrollIntoView({
            behavior: "smooth",
            block: "start"
        });
}

statCards.forEach(function(card) {

    card.addEventListener("click", function() {

        selectStat(card.dataset.filter);
    });

    card.addEventListener("keydown", function(event) {

        if (event.key === "Enter" || event.key === " ") {

            event.preventDefault();

            selectStat(card.dataset.filter);
        }
    });
});

function toggleEdit(id, button) {

    const form =
        document.getElementById("edit-" + id);

    form.hidden = !form.hidden;

    button.setAttribute(
        "aria-expanded",
        form.hidden ? "false" : "true"
    );

    button.innerHTML = form.hidden

        ? '<i class="fa-solid fa-pen"></i> Edit'

        : '<i class="fa-solid fa-xmark"></i> Cancel';
}

if (searchInput && levelFilter) {

    searchInput.addEventListener(
        "input",
        filterSkills
    );

    levelFilter.addEventListener(
        "change",
        filterSkills
    );

    filterSkills();
}

</script>

</body>

</html>