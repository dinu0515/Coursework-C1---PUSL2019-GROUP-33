const express = require("express");
const { poolPromise } = require("../db");
const authenticateToken = require("../middleware/authMiddleware");

const router = express.Router();

router.get("/", authenticateToken, async (req, res) => {
    try {
        const pool = await poolPromise;

        const result = await pool.request().query(`
            SELECT
                ServiceID,
                ServiceName,
                ServiceCategory,
                Description
            FROM AI_Services
            ORDER BY ServiceID
        `);

        res.status(200).json({
            message: "AI services retrieved successfully",
            totalServices: result.recordset.length,
            services: result.recordset
        });

    } catch (error) {
        console.error("AI services retrieval error:", error);

        res.status(500).json({
            message: "Failed to retrieve AI services"
        });
    }
});

module.exports = router;