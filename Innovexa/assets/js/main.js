console.log("Innovexa JavaScript loaded successfully!");

const registerForm = document.getElementById("registerForm");

if (registerForm) {

    registerForm.addEventListener("submit", function (event) {

        const password =
            document.getElementById("password").value;

        const confirmPassword =
            document.getElementById("confirmPassword").value;

        const message =
            document.getElementById("registerMessage");

        if (password !== confirmPassword) {

            event.preventDefault();

            message.textContent = "Passwords do not match.";
            message.style.color = "#f87171";

            return;
        }

        if (password.length < 8) {

            event.preventDefault();

            message.textContent =
                "Password must contain at least 8 characters.";

            message.style.color = "#f87171";

            return;
        }

        message.textContent = "Creating your account...";
        message.style.color = "#86efac";

    });

}

const loginForm = document.getElementById("loginForm");

if (loginForm) {

    const loginPassword =
        document.getElementById("loginPassword");

    const togglePassword =
        document.getElementById("togglePassword");

    const loginMessage =
        document.getElementById("loginMessage");

    if (togglePassword && loginPassword) {

        togglePassword.addEventListener("click", function () {

            if (loginPassword.type === "password") {

                loginPassword.type = "text";
                togglePassword.textContent = "Hide";
                togglePassword.setAttribute("aria-pressed", "true");

            } else {

                loginPassword.type = "password";
                togglePassword.textContent = "Show";
                togglePassword.setAttribute("aria-pressed", "false");

            }

        });

    }

}