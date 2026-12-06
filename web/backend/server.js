require("dotenv").config();
const express = require("express");
const { poolPromise } = require("./db");
const path = require("path");
const app = express();

app.use(express.json());
app.use(express.static(path.join(__dirname, "../frontend")));
const authRoutes = require("./routes/auth");
const profileRoutes = require("./routes/profile");
const freelancerRoutes = require("./routes/freelancer");
const clientRoutes = require("./routes/client");
const skillsRoutes = require("./routes/skills");
const servicesRoutes = require("./routes/services");
const adminRoutes = require("./routes/admin");

app.use("/api/auth", authRoutes);
app.use("/api/profile", profileRoutes);
app.use("/api/freelancer", freelancerRoutes);
app.use("/api/client", clientRoutes);
app.use("/api/admin", adminRoutes);
app.use("/api/skills", skillsRoutes);
app.use("/api/services", servicesRoutes);
app.get("/", (req, res) => {
    res.send("AI Freelancing Platform Backend is Running!");
});

app.get("/api/test-db", async (req, res) => {
    try {
        const pool = await poolPromise;

        const result = await pool.request().query(
            "SELECT COUNT(*) AS TotalUsers FROM Users"
        );

        res.json({
            message: "Database connection successful",
            data: result.recordset
        });

    } catch (err) {
        console.error(err);

        res.status(500).json({
            message: "Database connection failed"
        });
    }
});

const PORT = 3000;

poolPromise.then(() => {
    app.listen(PORT, "127.0.0.1", () => {
        console.log(`Server running at http://localhost:${PORT}`);
    });
}).catch(() => {
    process.exitCode = 1;
});