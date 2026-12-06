const express = require("express");
const { sql, poolPromise } = require("../db");
const authenticateToken = require("../middleware/authMiddleware");
const authorizeRoles = require("../middleware/roleMiddleware");

const router = express.Router();

router.use(authenticateToken, authorizeRoles("Admin"));

router.get("/users", async (req, res) => {
    try {
        const pool = await poolPromise;

        const result = await pool.request().query(`
            SELECT
                UserID,
                FullName,
                Email,
                PhoneNumber,
                UserRole,
                AccountStatus,
                CreatedAt
            FROM Users
            ORDER BY UserID
        `);

        res.status(200).json({
            message: "Users retrieved successfully",
            totalUsers: result.recordset.length,
            users: result.recordset
        });

    } catch (error) {
        console.error(error);

        res.status(500).json({
            message: "Failed to retrieve users"
        });
    }
});

router.get("/users/:userId", async (req, res) => {
    try {
        const userId = Number(req.params.userId);

        if (
            !Number.isInteger(userId) ||
            userId <= 0 ||
            userId > 2147483647
        ) {
            return res.status(400).json({
                message: "Invalid user ID"
            });
        }

        const pool = await poolPromise;

        const result = await pool.request()
            .input("UserID", sql.Int, userId)
            .query(`
                SELECT
                    UserID,
                    FullName,
                    Email,
                    PhoneNumber,
                    UserRole,
                    AccountStatus,
                    CreatedAt
                FROM Users
                WHERE UserID = @UserID
            `);

        if (result.recordset.length === 0) {
            return res.status(404).json({
                message: "User not found"
            });
        }

        res.status(200).json({
            message: "User retrieved successfully",
            user: result.recordset[0]
        });

    } catch (error) {
        console.error(error);

        res.status(500).json({
            message: "Failed to retrieve user"
        });
    }
});

router.put("/users/:userId/status", async (req, res) => {
    try {
        const userId = Number(req.params.userId);
        const { accountStatus } = req.body;

        if (
            !Number.isInteger(userId) ||
            userId <= 0 ||
            userId > 2147483647 ||
            !["Active", "Inactive", "Suspended"].includes(accountStatus)
        ) {
            return res.status(400).json({
                message: "Invalid account status details"
            });
        }

        if (userId === Number(req.user.userId)) {
            return res.status(400).json({
                message: "You cannot change your own account status"
            });
        }

        const pool = await poolPromise;

        const result = await pool.request()
            .input("UserID", sql.Int, userId)
            .input("AccountStatus", sql.VarChar(20), accountStatus)
            .query(`
                UPDATE Users
                SET AccountStatus = @AccountStatus
                WHERE UserID = @UserID
            `);

        if (result.rowsAffected[0] === 0) {
            return res.status(404).json({
                message: "User not found"
            });
        }

        res.status(200).json({
            message: "Account status updated successfully"
        });

    } catch (error) {
        console.error(error);

        res.status(500).json({
            message: "Failed to update account status"
        });
    }
});

router.get("/statistics", async (req, res) => {
    try {
        const pool = await poolPromise;

        const result = await pool.request().query(`
            SELECT
                COUNT(*) AS TotalUsers,
                COUNT(CASE WHEN UserRole = 'Freelancer' THEN 1 END)
                    AS TotalFreelancers,
                COUNT(CASE WHEN UserRole = 'Client' THEN 1 END)
                    AS TotalClients,
                COUNT(CASE WHEN UserRole = 'Admin' THEN 1 END)
                    AS TotalAdmins,
                COUNT(CASE WHEN UserRole = 'Manager' THEN 1 END)
                    AS TotalManagers,
                COUNT(CASE WHEN AccountStatus = 'Active' THEN 1 END)
                    AS ActiveUsers,
                COUNT(CASE WHEN AccountStatus = 'Inactive' THEN 1 END)
                    AS InactiveUsers,
                COUNT(CASE WHEN AccountStatus = 'Suspended' THEN 1 END)
                    AS SuspendedUsers
            FROM Users
        `);

        res.status(200).json({
            message: "User statistics retrieved successfully",
            statistics: result.recordset[0]
        });

    } catch (error) {
        console.error(error);

        res.status(500).json({
            message: "Failed to retrieve user statistics"
        });
    }
});

module.exports = router;