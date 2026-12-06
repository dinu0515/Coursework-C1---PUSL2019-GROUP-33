const express = require("express");
const bcrypt = require("bcryptjs");
const { sql, poolPromise } = require("../db");
const jwt = require("jsonwebtoken");
const authenticateToken = require("../middleware/authMiddleware");
const authorizeRoles = require("../middleware/roleMiddleware");
const router = express.Router();

router.get("/test", (req, res) => {
    res.json({
        message: "Authentication route is working"
    });
});
router.post("/register", async (req, res) => {
    const { fullName, email, password, userRole } = req.body || {};

    if (![fullName, email, password, userRole].every(
        value => typeof value === "string" && value.trim()
    )) {
        return res.status(400).json({
            message: "All fields are required"
        });
    }

    if (!["Freelancer", "Client"].includes(userRole)) {
        return res.status(400).json({
            message: "Invalid user role"
        });
    }

    if (password.length < 8) {
        return res.status(400).json({
            message: "Password must contain at least 8 characters"
        });
    }

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!emailPattern.test(email.trim())) {
        return res.status(400).json({
            message: "Invalid email address"
        });
    }

    if (
        fullName.trim().length > 100 ||
        email.trim().length > 150 ||
        Buffer.byteLength(password, "utf8") > 72
    ) {
        return res.status(400).json({
            message: "Input exceeds allowed length"
        });
    }

    let transaction;
    let transactionStarted = false;

    try {
        const pool = await poolPromise;

        const existingUser = await pool.request()
            .input("Email", sql.NVarChar(150), email.trim())
            .query(`
                SELECT UserID
                FROM Users
                WHERE Email = @Email
            `);

        if (existingUser.recordset.length > 0) {
            return res.status(409).json({
                message: "Email already registered"
            });
        }

        const passwordHash = await bcrypt.hash(password, 10);

        transaction = new sql.Transaction(pool);

        await transaction.begin();
        transactionStarted = true;

        const result = await new sql.Request(transaction)
            .input("FullName", sql.NVarChar(100), fullName.trim())
            .input("Email", sql.NVarChar(150), email.trim())
            .input("PasswordHash", sql.NVarChar(255), passwordHash)
            .input("UserRole", sql.VarChar(20), userRole)
            .query(`
                INSERT INTO Users
                (FullName, Email, PasswordHash, UserRole)
                OUTPUT INSERTED.UserID
                VALUES
                (@FullName, @Email, @PasswordHash, @UserRole)
            `);

        const userId = result.recordset[0].UserID;

        if (userRole === "Freelancer") {
            await new sql.Request(transaction)
                .input("UserID", sql.Int, userId)
                .query(`
                    INSERT INTO Freelancers
                    (
                        UserID,
                        ProfessionalTitle,
                        ExperienceYears,
                        HourlyRate,
                        AvailabilityStatus
                    )
                    VALUES
                    (
                        @UserID,
                        'Not specified',
                        0,
                        0,
                        'Unavailable'
                    )
                `);
        }

        if (userRole === "Client") {
            await new sql.Request(transaction)
                .input("UserID", sql.Int, userId)
                .query(`
                    INSERT INTO Clients
                    (UserID, ClientType)
                    VALUES
                    (@UserID, 'Individual')
                `);
        }

        await transaction.commit();
        transactionStarted = false;

        return res.status(201).json({
            message: "User registered successfully",
            userId: userId,
            userRole: userRole,
            profileCreated: true
        });

    } catch (error) {

        if (transactionStarted) {
            try {
                await transaction.rollback();
            } catch (rollbackError) {
                console.error("Transaction rollback failed");
            }
        }

        if (error.number === 2627 || error.number === 2601) {
            return res.status(409).json({
                message: "Email already registered"
            });
        }

        console.error("Registration error");

        return res.status(500).json({
            message: "Registration failed"
        });
    }
});
router.post("/login", async (req, res) => {

    const { email, password } = req.body || {};

    if (
        typeof email !== "string" ||
        typeof password !== "string" ||
        !email.trim() ||
        !password ||
        email.trim().length > 150 ||
        Buffer.byteLength(password, "utf8") > 72
    ) {
        return res.status(400).json({
            message: "Invalid email or password format"
        });
    }
    try {
        const pool = await poolPromise;

        const result = await pool.request()
            .input("Email", sql.NVarChar(150), email.trim())
            .query(`
                SELECT UserID, FullName, Email,
                       PasswordHash, UserRole, AccountStatus
                FROM Users
                WHERE Email = @Email
            `);

        if (result.recordset.length === 0) {
            return res.status(401).json({
                message: "Invalid email or password"
            });
        }

        const user = result.recordset[0];
        const isPasswordValid = await bcrypt.compare(
            password,
            user.PasswordHash
        );

        if (!isPasswordValid) {
            return res.status(401).json({
                message: "Invalid email or password"
            });
        }

        if (user.AccountStatus !== "Active") {
            return res.status(403).json({
                message: "Your account is not active"
            });
        }
        const token = jwt.sign(
            {
                userId: user.UserID,
                role: user.UserRole
            },
            process.env.JWT_SECRET,
            {
                expiresIn: "1h",
                algorithm: "HS256"
            }
        );

        return res.status(200).json({
            message: "Login successful",
            token: token,
            user: {
                userId: user.UserID,
                fullName: user.FullName,
                email: user.Email,
                role: user.UserRole
            }
        });
    } catch (error) {
        console.error(error);

        return res.status(500).json({
            message: "Login failed"
        });
    }
});
router.get("/protected", authenticateToken, (req, res) => {
    return res.status(200).json({
        message: "Protected route accessed successfully",
        user: {
            userId: req.user.userId,
            role: req.user.role
        }
    });
});
router.get("/freelancer", authenticateToken, authorizeRoles("Freelancer"), (req, res) => {
    res.status(200).json({
        message: "Freelancer access granted"
    });
});

router.get("/client", authenticateToken, authorizeRoles("Client"), (req, res) => {
    res.status(200).json({
        message: "Client access granted"
    });
});

router.get("/admin", authenticateToken, authorizeRoles("Admin"), (req, res) => {
    res.status(200).json({
        message: "Admin access granted"
    });
});

router.get("/manager", authenticateToken, authorizeRoles("Manager"), (req, res) => {
    res.status(200).json({
        message: "Manager access granted"
    });
});
module.exports = router;
