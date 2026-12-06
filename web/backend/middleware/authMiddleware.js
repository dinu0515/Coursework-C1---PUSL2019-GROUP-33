const jwt = require("jsonwebtoken");
const { sql, poolPromise } = require("../db");

const authenticateToken = async (req, res, next) => {
    const authHeader = req.headers.authorization;

    if (!authHeader || !authHeader.startsWith("Bearer ")) {
        return res.status(401).json({
            message: "Access token is required"
        });
    }

    const token = authHeader.split(" ")[1];

    let decoded;

    try {
        decoded = jwt.verify(
            token,
            process.env.JWT_SECRET,
            { algorithms: ["HS256"] }
        );

        if (!Number.isInteger(decoded.userId) ||
            decoded.userId <= 0 ||
            decoded.userId > 2147483647) {
            return res.status(401).json({
                message: "Invalid token"
            });
        }

    } catch (error) {
        return res.status(401).json({
            message: "Invalid or expired token"
        });
    }

    try {
        const pool = await poolPromise;

        const result = await pool.request()
            .input("UserID", sql.Int, decoded.userId)
            .query(`
                SELECT UserID, UserRole, AccountStatus
                FROM Users
                WHERE UserID = @UserID
            `);

        if (result.recordset.length === 0) {
            return res.status(401).json({
                message: "User account not found"
            });
        }

        const user = result.recordset[0];

        if (user.AccountStatus !== "Active") {
            return res.status(403).json({
                message: "Your account is not active"
            });
        }

        req.user = {
            ...decoded,
            userId: user.UserID,
            role: user.UserRole
        };

        next();

    } catch (error) {
        console.error("Authentication database error");

        return res.status(500).json({
            message: "Internal server error"
        });
    }
};

module.exports = authenticateToken;