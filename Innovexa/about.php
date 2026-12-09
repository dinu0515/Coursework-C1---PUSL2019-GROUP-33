<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>About Us | Innovexa</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <header class="navbar">

        <a href="index.php">
            <img src="assets/images/innovexa-logo.png"
                 alt="Innovexa Logo"
                 class="logo">
        </a>

        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="index.php#services">Services</a>
            <a href="about.php" class="active">About Us</a>
        </nav>

        <div class="nav-buttons">
            <a href="login.php" class="login-btn">Sign In</a>
            <a href="register.php" class="register-btn">Join Now</a>
        </div>

    </header>

    <main>

        <section class="about-hero">

            <p class="hero-label">WHO WE ARE</p>

            <h1>About Innovexa</h1>

            <p>
                Innovexa connects businesses with skilled AI
                professionals to create innovative solutions
                and successful collaborations.
            </p>

            <h3>Innovate. Connect. Succeed.</h3>

        </section>

        <section class="mission-vision">

            <div class="service-card">
                <div class="service-icon">🎯</div>
                <h3>Our Mission</h3>
                <p>
                    Connect businesses with skilled AI professionals
                    and support successful project delivery.
                </p>
            </div>

            <div class="service-card">
                <div class="service-icon">🌐</div>
                <h3>Our Vision</h3>
                <p>
                    Build a collaborative future where AI expertise
                    drives innovation and business growth.
                </p>
            </div>

        </section>

        <section class="how-it-works">

            <div class="section-heading">
                <h2>How Innovexa Works</h2>
            </div>

            <div class="steps-grid">

                <div class="step-card">
                    <div class="step-number">01</div>
                    <h3>Create an Account</h3>
                    <p>Join as a client or freelancer.</p>
                </div>

                <div class="step-card">
                    <div class="step-number">02</div>
                    <h3>Connect & Collaborate</h3>
                    <p>Discover AI talent and projects.</p>
                </div>

                <div class="step-card">
                    <div class="step-number">03</div>
                    <h3>Deliver & Succeed</h3>
                    <p>Complete projects successfully.</p>
                </div>

            </div>

        </section>

    </main>

    <footer class="footer">

    <div class="footer-content">

        <h3>INNOVEXA</h3>

        <div class="footer-links">
            <a href="index.php">Home</a>
            <a href="index.php#services">Services</a>
            <a href="about.php">About Us</a>
        </div>

    </div>

    <p class="copyright">
        &copy; <?php echo date("Y"); ?> Innovexa.
        All rights reserved.
    </p>

</footer>

    <script src="assets/js/main.js"></script>

</body>
</html>