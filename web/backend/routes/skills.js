const express = require("express");
const { poolPromise } = require("../db");
const authenticateToken = require("../middleware/authMiddleware");

const router = express.Router();

router.get("/", authenticateToken, async (req, res) => {
    try {
        const pool = await poolPromise;

        const result = await pool.request().query(`
            SELECT
                SkillID,
                SkillName,
                SkillCategory,
                Description
            FROM AI_Skills
            ORDER BY SkillID
        `);

        res.status(200).json({
            message: "AI skills retrieved successfully",
            totalSkills: result.recordset.length,
            skills: result.recordset
        });

    } catch (error) {
        console.error("AI skills retrieval error:", error);

        res.status(500).json({
            message: "Failed to retrieve AI skills"
        });
    }
});

module.exports = router;