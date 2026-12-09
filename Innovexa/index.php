<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function getCount($conn, $query) {

    $stmt = sqlsrv_query($conn, $query);

    if ($stmt === false) {
        error_log(print_r(sqlsrv_errors(), true));
        return "N/A";
    }

    $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

    sqlsrv_free_stmt($stmt);

    return $row["Total"] ?? "N/A";
}

$totalFreelancers = getCount($conn, "
    SELECT COUNT(*) AS Total
    FROM dbo.Freelancers F
    INNER JOIN dbo.Users U ON F.UserID = U.UserID
    WHERE U.AccountStatus = 'Active'
");

$totalClients = getCount($conn, "
    SELECT COUNT(*) AS Total
    FROM dbo.Clients C
    INNER JOIN dbo.Users U ON C.UserID = U.UserID
    WHERE U.AccountStatus = 'Active'
");

$totalProjects = getCount($conn, "
    SELECT COUNT(*) AS Total
    FROM dbo.Projects
");

$totalServices = getCount($conn, "
    SELECT COUNT(*) AS Total
    FROM dbo.AI_Services
");

sqlsrv_close($conn);

$dashboardLinks = [
    "Client" => "client/dashboard.php",
    "Freelancer" => "freelancer/dashboard.php",
    "Admin" => "admin/dashboard.php",
    "Manager" => "manager/dashboard.php"
];

$dashboard = $dashboardLinks[
    $_SESSION["user_role"] ?? ""
] ?? null;

$loggedIn = !empty($_SESSION["logged_in"])
    && !empty($_SESSION["user_id"])
    && $dashboard !== null;

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Innovexa | AI Freelancing Platform</title>

<link rel="stylesheet" href="assets/css/style.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #0f172a;
    color: #f8fafc;
    font-family: Arial, sans-serif;
}

.navbar .nav-links a.active {
    color: #a5b4fc;
}

.home-hero {
    background: linear-gradient(
        120deg,
        #0f172a,
        #252052
    );
    padding: 85px 8%;
}

.hero-container {
    max-width: 1400px;
    margin: auto;
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    align-items: center;
    gap: 60px;
}

.home-label {
    color: #a5b4fc;
    font-size: 13px;
    letter-spacing: 3px;
    font-weight: 600;
    margin-bottom: 22px;
}

.hero-content h1 {
    font-size: clamp(36px, 4.5vw, 65px);
    line-height: 1.15;
    margin: 0 0 25px;
    color: #ffffff;
}

.hero-content h1 span {
    color: #818cf8;
}

.home-description {
    color: #cbd5e1;
    font-size: 17px;
    line-height: 1.9;
    max-width: 650px;
    margin-bottom: 30px;
}

.home-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}

.home-primary,
.home-secondary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 14px 24px;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 600;
    text-decoration: none;
    transition: 0.25s;
}

.home-primary {
    background: #6366f1;
    border: 1px solid #6366f1;
    color: white;
}

.home-primary:hover {
    background: #4f46e5;
    transform: translateY(-2px);
}

.home-secondary {
    border: 1px solid #818cf8;
    background: transparent;
    color: white;
}

.home-secondary:hover {
    background: #312e81;
}

.hero-visual {
    background: #151d35;
    border: 1px solid #41446b;
    border-radius: 24px;
    padding: 35px;
    box-shadow: 0 20px 50px #00000030;
}

.visual-center {
    text-align: center;
    padding: 20px;
}

.ai-symbol {
    width: 100px;
    height: 100px;
    margin: 0 auto 20px;
    border-radius: 25px;
    background: linear-gradient(
        135deg,
        #6366f1,
        #9333ea
    );
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 45px;
    color: white;
}

.visual-center h2 {
    color: white;
    margin-bottom: 10px;
}

.visual-center p {
    color: #94a3b8;
    font-size: 14px;
}

.visual-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    margin-top: 20px;
}

.visual-item {
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 20px 12px;
    text-align: center;
}

.visual-item i {
    color: #a5b4fc;
    font-size: 24px;
    margin-bottom: 12px;
}

.visual-item p {
    color: #e2e8f0;
    font-size: 13px;
    margin: 0;
}

.home-stats {
    background: #111827;
    border-top: 1px solid #334155;
    border-bottom: 1px solid #334155;
    padding: 35px 8%;
}

.home-stats-grid {
    max-width: 1400px;
    margin: auto;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 25px;
}

.home-stat {
    text-align: center;
    padding: 20px;
}

.home-stat i {
    color: #818cf8;
    font-size: 25px;
}

.home-stat h2 {
    color: #ffffff;
    font-size: 36px;
    margin: 15px 0 8px;
}

.home-stat p {
    color: #94a3b8;
    font-size: 14px;
    margin: 0;
}

.home-section {
    max-width: 1400px;
    margin: auto;
    padding: 70px 6%;
}

.home-section-heading {
    text-align: center;
    margin-bottom: 40px;
}

.home-section-heading span {
    color: #a5b4fc;
    letter-spacing: 2px;
    font-size: 12px;
    font-weight: 600;
}

.home-section-heading h2 {
    color: white;
    font-size: clamp(26px, 3vw, 36px);
    margin: 15px 0;
}

.home-section-heading p {
    color: #94a3b8;
    line-height: 1.8;
}

.about-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 45px;
}

.about-content h2 {
    font-size: 34px;
    line-height: 1.3;
    color: white;
    margin-bottom: 20px;
}

.about-content h2 span {
    color: #818cf8;
}

.about-content p {
    color: #94a3b8;
    font-size: 15px;
    line-height: 1.9;
    margin-bottom: 20px;
}

.about-card {
    background: #151e32;
    border: 1px solid #334155;
    border-radius: 18px;
    padding: 30px;
}

.about-feature {
    display: flex;
    align-items: center;
    gap: 18px;
    margin-bottom: 25px;
}

.about-feature:last-child {
    margin-bottom: 0;
}

.about-feature-icon {
    flex-shrink: 0;
    width: 55px;
    height: 55px;
    border-radius: 12px;
    background: #312e81;
    color: #c7d2fe;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.about-feature h3 {
    color: white;
    font-size: 17px;
    margin: 0 0 8px;
}

.about-feature p {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.6;
    margin: 0;
}

.how-section {
    background: #111827;
    border-top: 1px solid #263247;
    border-bottom: 1px solid #263247;
}

.steps-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
}

.step-card {
    background: #151e32;
    border: 1px solid #334155;
    border-radius: 16px;
    padding: 30px;
    text-align: center;
    transition: 0.25s;
}

.step-card:hover {
    border-color: #818cf8;
    transform: translateY(-5px);
}

.step-number {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    background: #312e81;
    color: #c7d2fe;
    border-radius: 50%;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 22px;
}

.step-card > i {
    display: block;
    color: #818cf8;
    font-size: 38px;
    margin-bottom: 20px;
}

.step-card h3 {
    color: white;
    font-size: 20px;
    margin-bottom: 12px;
}

.step-card p {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.8;
}

.benefits-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.benefit-card {
    background: #151e32;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 25px;
    transition: 0.25s;
}

.benefit-card:hover {
    border-color: #818cf8;
    transform: translateY(-3px);
}

.benefit-icon {
    width: 50px;
    height: 50px;
    background: #312e81;
    color: #c7d2fe;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    margin-bottom: 20px;
}

.benefit-card h3 {
    color: white;
    font-size: 18px;
    margin-bottom: 12px;
}

.benefit-card p {
    color: #94a3b8;
    font-size: 14px;
    line-height: 1.8;
    margin: 0;
}

.home-cta {
    margin: 0 auto 60px;
    max-width: 1250px;
    width: 88%;
    background: linear-gradient(
        120deg,
        #312e81,
        #4338ca,
        #1e293b
    );
    border-radius: 20px;
    padding: 55px 25px;
    text-align: center;
}

.home-cta h2 {
    color: white;
    font-size: clamp(26px, 4vw, 38px);
    margin-bottom: 15px;
}

.home-cta p {
    color: #e0e7ff;
    line-height: 1.8;
    margin-bottom: 25px;
}

.home-cta .home-buttons {
    justify-content: center;
}

.home-cta .home-primary {
    background: white;
    color: #4338ca;
    border-color: white;
}

.home-cta .home-primary:hover {
    background: #e0e7ff;
}

.home-footer {
    background: #0b1026;
    border-top: 1px solid #334155;
    padding: 35px 8% 20px;
}

.home-footer-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 25px;
    padding-bottom: 25px;
    border-bottom: 1px solid #334155;
}

.home-footer-logo {
    width: 190px;
}

.home-footer-links {
    display: flex;
    flex-wrap: wrap;
    gap: 25px;
}

.home-footer-links a {
    color: #cbd5e1;
    font-size: 14px;
    text-decoration: none;
}

.home-footer-links a:hover {
    color: #818cf8;
}

.home-copyright {
    color: #94a3b8;
    text-align: center;
    font-size: 13px;
    margin-top: 22px;
}

@media (max-width: 1000px) {

    .hero-container,
    .about-grid {
        grid-template-columns: 1fr;
    }

    .benefits-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .home-hero {
        padding: 55px 6%;
    }

}

@media (max-width: 650px) {

    .home-stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .steps-grid,
    .benefits-grid {
        grid-template-columns: 1fr;
    }

    .home-section {
        padding: 45px 6%;
    }

    .hero-visual {
        padding: 18px;
    }

    .home-footer-content {
        justify-content: center;
    }

    .navbar {
        flex-wrap: wrap;
        justify-content: center;
        gap: 15px;
    }

    .navbar .nav-links {
        flex-wrap: wrap;
        justify-content: center;
    }

}

</style>

</head>

<body>

<header class="navbar">

    <a href="index.php">

        <img src="assets/images/innovexa-logo.png"
             alt="Innovexa Logo"
             class="logo">

    </a>

    <nav class="nav-links">

        <a href="index.php" class="active">
            Home
        </a>

        <a href="services.php">
            Services
        </a>

        <a href="about.php">
            About Us
        </a>

    </nav>

  <div class="nav-buttons">

    <a href="login.php" class="login-btn">
        Sign In
    </a>

    <a href="register.php" class="register-btn">
        Join Now
    </a>

</div>

</header>

<main>

<section class="home-hero">

    <div class="hero-container">

        <div class="hero-content">

            <p class="home-label">

                THE FUTURE OF AI FREELANCING

            </p>

            <h1>

                Connect with Exceptional

                <span>AI Talent.</span>

            </h1>

            <p class="home-description">

                Discover skilled AI professionals,
                collaborate on innovative projects and
                transform your ideas into intelligent
                real-world solutions with Innovexa.

            </p>

            <div class="home-buttons">

                <?php if ($loggedIn): ?>

                    <a href="<?= e($dashboard) ?>"
                       class="home-primary">

                        Go to Dashboard

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                <?php else: ?>

                    <a href="register.php"
                       class="home-primary">

                        Get Started

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                <?php endif; ?>

                <a href="services.php"
                   class="home-secondary">

                    Explore Services

                </a>

            </div>

        </div>

        <div class="hero-visual">

            <div class="visual-center">

                <div class="ai-symbol">

                    <i class="fa-solid fa-brain"></i>

                </div>

                <h2>AI-Powered Collaboration</h2>

                <p>Connecting innovation with expertise</p>

            </div>

            <div class="visual-grid">

                <div class="visual-item">

                    <i class="fa-solid fa-users"></i>

                    <p>AI Professionals</p>

                </div>

                <div class="visual-item">

                    <i class="fa-solid fa-lightbulb"></i>

                    <p>Innovative Projects</p>

                </div>

                <div class="visual-item">

                    <i class="fa-solid fa-code"></i>

                    <p>Smart Solutions</p>

                </div>

                <div class="visual-item">

                    <i class="fa-solid fa-handshake"></i>

                    <p>Collaboration</p>

                </div>

            </div>

        </div>

    </div>

</section>

<section class="home-stats">

    <div class="home-stats-grid">

        <div class="home-stat">

            <i class="fa-solid fa-users"></i>

            <h2><?= e($totalFreelancers) ?></h2>

            <p>Active Freelancers</p>

        </div>

        <div class="home-stat">

            <i class="fa-solid fa-building"></i>

            <h2><?= e($totalClients) ?></h2>

            <p>Active Clients</p>

        </div>

        <div class="home-stat">

            <i class="fa-solid fa-folder-open"></i>

            <h2><?= e($totalProjects) ?></h2>

            <p>Platform Projects</p>

        </div>

        <div class="home-stat">

            <i class="fa-solid fa-layer-group"></i>

            <h2><?= e($totalServices) ?></h2>

            <p>AI Services</p>

        </div>

    </div>

</section>

<section class="home-section">

    <div class="about-grid">

        <div class="about-content">

            <p class="home-label">

                ABOUT OUR PLATFORM

            </p>

            <h2>

                Empowering Innovation Through

                <span>AI Expertise</span>

            </h2>

            <p>

                Innovexa is an AI-focused freelancing
                platform designed to connect clients
                with talented professionals specializing
                in artificial intelligence and emerging
                technologies.

            </p>

            <p>

                Our platform provides a centralized
                environment for project management,
                freelancer collaboration, proposal
                management, progress monitoring and
                payment record management.

            </p>

            <a href="about.php"
               class="home-primary">

                Learn More

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

        <div class="about-card">

            <div class="about-feature">

                <div class="about-feature-icon">

                    <i class="fa-solid fa-laptop-code"></i>

                </div>

                <div>

                    <h3>For Freelancers</h3>

                    <p>

                        Showcase your AI skills,
                        discover projects and submit
                        professional proposals.

                    </p>

                </div>

            </div>

            <div class="about-feature">

                <div class="about-feature-icon">

                    <i class="fa-solid fa-building"></i>

                </div>

                <div>

                    <h3>For Clients</h3>

                    <p>

                        Publish projects, discover talent
                        and monitor project progress.

                    </p>

                </div>

            </div>

            <div class="about-feature">

                <div class="about-feature-icon">

                    <i class="fa-solid fa-chart-line"></i>

                </div>

                <div>

                    <h3>Platform Management</h3>

                    <p>

                        Monitor assignments, manage users
                        and analyze platform performance.

                    </p>

                </div>

            </div>

        </div>

    </div>

</section>

<section class="how-section">

    <div class="home-section">

        <div class="home-section-heading">

            <span>SIMPLE AND EFFICIENT</span>

            <h2>How Innovexa Works</h2>

            <p>

                Start your AI freelancing journey
                in three simple steps.

            </p>

        </div>

        <div class="steps-grid">

            <article class="step-card">

                <span class="step-number">01</span>

                <i class="fa-solid fa-user-plus"></i>

                <h3>Create Your Account</h3>

                <p>

                    Register as a client or freelancer
                    and create your professional profile.

                </p>

            </article>

            <article class="step-card">

                <span class="step-number">02</span>

                <i class="fa-solid fa-magnifying-glass"></i>

                <h3>Discover Opportunities</h3>

                <p>

                    Browse AI professionals, explore
                    services or find projects that
                    match your expertise.

                </p>

            </article>

            <article class="step-card">

                <span class="step-number">03</span>

                <i class="fa-solid fa-handshake"></i>

                <h3>Collaborate and Deliver</h3>

                <p>

                    Manage assignments, track progress
                    and work together to achieve
                    successful project outcomes.

                </p>

            </article>

        </div>

    </div>

</section>

<section class="home-section">

    <div class="home-section-heading">

        <span>BUILT FOR INNOVATION</span>

        <h2>Why Choose Innovexa?</h2>

        <p>

            Everything you need to manage your
            AI freelancing experience.

        </p>

    </div>

    <div class="benefits-grid">

        <article class="benefit-card">

            <div class="benefit-icon">

                <i class="fa-solid fa-brain"></i>

            </div>

            <h3>Specialized AI Talent</h3>

            <p>

                Discover professionals with skills in
                artificial intelligence, machine learning
                and emerging technologies.

            </p>

        </article>

        <article class="benefit-card">

            <div class="benefit-icon">

                <i class="fa-solid fa-shield-halved"></i>

            </div>

            <h3>Role-Based Access</h3>

            <p>

                Separate workspaces and account access
                for clients, freelancers, managers
                and administrators.

            </p>

        </article>

        <article class="benefit-card">

            <div class="benefit-icon">

                <i class="fa-solid fa-bars-progress"></i>

            </div>

            <h3>Progress Monitoring</h3>

            <p>

                Monitor project milestones, assignment
                progress and development updates.

            </p>

        </article>

        <article class="benefit-card">

            <div class="benefit-icon">

                <i class="fa-solid fa-file-contract"></i>

            </div>

            <h3>Proposal Management</h3>

            <p>

                Submit, review and manage project
                proposals through a centralized
                platform.

            </p>

        </article>

        <article class="benefit-card">

            <div class="benefit-icon">

                <i class="fa-solid fa-credit-card"></i>

            </div>

            <h3>Payment Management</h3>

            <p>

                Record project payments and monitor
                transaction statuses and payment
                history.

            </p>

        </article>

        <article class="benefit-card">

            <div class="benefit-icon">

                <i class="fa-solid fa-star"></i>

            </div>

            <h3>Reviews and Feedback</h3>

            <p>

                Share project feedback and review
                freelancer performance to support
                informed decisions.

            </p>

        </article>

    </div>

</section>

<section class="home-cta">

    <h2>Ready to Build Something Innovative?</h2>

    <p>

        Connect with AI professionals and discover
        new opportunities with Innovexa.

    </p>

    <div class="home-buttons">

        <?php if ($loggedIn): ?>

            <a href="<?= e($dashboard) ?>"
               class="home-primary">

                Go to Dashboard

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        <?php else: ?>

            <a href="register.php"
               class="home-primary">

                Join Innovexa Today

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        <?php endif; ?>

        <a href="services.php"
           class="home-secondary">

            Explore AI Services

        </a>

    </div>

</section>

</main>

<footer class="home-footer">

    <div class="home-footer-content">

        <a href="index.php">

            <img src="assets/images/innovexa-logo.png"
                 alt="Innovexa"
                 class="home-footer-logo">

        </a>

        <div class="home-footer-links">

            <a href="index.php">Home</a>

            <a href="services.php">Services</a>

            <a href="about.php">About Us</a>

            <?php if ($loggedIn): ?>

                <a href="<?= e($dashboard) ?>">
                    Dashboard
                </a>

            <?php else: ?>

                <a href="login.php">Sign In</a>

                <a href="register.php">Register</a>

            <?php endif; ?>

        </div>

    </div>

    <p class="home-copyright">

        &copy; <?= date("Y") ?>

        Innovexa. All rights reserved.

    </p>

</footer>

<script src="assets/js/main.js"></script>

</body>

</html>