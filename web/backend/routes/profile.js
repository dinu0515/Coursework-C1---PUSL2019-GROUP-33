const express = require("express");
const { sql, poolPromise } = require("../db");
const authenticateToken = require("../middleware/authMiddleware");

const router = express.Router();

router.get("/me", authenticateToken, async (req, res) => {
    try {
        const pool = await poolPromise;

        const result = await pool.request()
            .input("UserID", sql.Int, req.user.userId)
            .query(`
                SELECT UserID, FullName, Email,
                       PhoneNumber, UserRole,
                       AccountStatus, CreatedAt
                FROM Users
                WHERE UserID = @UserID
                AND AccountStatus = 'Active'
            `);

        if (result.recordset.length === 0) {
            return res.status(404).json({
                message: "Active user profile not found"
            });
        }

        return res.status(200).json({
            message: "Profile retrieved successfully",
            profile: result.recordset[0]
        });

    } catch (error) {
        console.error("Profile retrieval error:", error);

        return res.status(500).json({
            message: "Failed to retrieve profile"
        });
    }
});

router.put("/me", authenticateToken, async (req, res) => {
    try {
        const { fullName, phoneNumber } = req.body || {};

        if (
            typeof fullName !== "string" ||
            !fullName.trim() ||
            fullName.trim().length > 100
        ) {
            return res.status(400).json({
                message: "Valid full name is required"
            });
        }

        if (
            phoneNumber !== null &&
            phoneNumber !== undefined &&
            (typeof phoneNumber !== "string" ||
            phoneNumber.length > 20)
        ) {
            return res.status(400).json({
                message: "Invalid phone number"
            });
        }

        const pool = await poolPromise;

        const result = await pool.request()
            .input("UserID", sql.Int, req.user.userId)
            .input("FullName", sql.NVarChar(100), fullName.trim())
            .input("PhoneNumber", sql.VarChar(20), phoneNumber ?? null)
            .query(`
                UPDATE Users
                SET FullName = @FullName,
                    PhoneNumber = @PhoneNumber
                WHERE UserID = @UserID
                AND AccountStatus = 'Active'
            `);

        if (result.rowsAffected[0] === 0) {
            return res.status(404).json({
                message: "Active user profile not found"
            });
        }

        return res.status(200).json({
            message: "Profile updated successfully"
        });

    } catch (error) {
        console.error("Profile update error:", error);

        return res.status(500).json({
            message: "Failed to update profile"
        });
    }
});

module.exports = router;