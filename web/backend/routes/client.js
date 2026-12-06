const express = require("express");
const { sql, poolPromise } = require("../db");
const authenticateToken = require("../middleware/authMiddleware");
const authorizeRoles = require("../middleware/roleMiddleware");

const router = express.Router();

router.get(
    "/me",
    authenticateToken,
    authorizeRoles("Client"),
    async (req, res) => {
        try {
            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .query(`
                    SELECT
                        c.ClientID,
                        u.FullName,
                        u.Email,
                        c.OrganizationName,
                        c.Industry,
                        c.Country,
                        c.Address,
                        c.ClientType
                    FROM Clients c
                    INNER JOIN Users u
                        ON c.UserID = u.UserID
                    WHERE c.UserID = @UserID
                `);

            if (result.recordset.length === 0) {
                return res.status(404).json({
                    message: "Client profile not found"
                });
            }

            return res.status(200).json({
                message: "Client profile retrieved successfully",
                profile: result.recordset[0]
            });

        } catch (error) {
            console.error("Client profile error:", error);

            return res.status(500).json({
                message: "Failed to retrieve client profile"
            });
        }
    }
);
router.put(
    "/me",
    authenticateToken,
    authorizeRoles("Client"),
    async (req, res) => {
        try {
            const {
                organizationName,
                industry,
                country,
                address,
                clientType
            } = req.body;

            if (!["Individual", "Organization"].includes(clientType)) {
                return res.status(400).json({
                    message: "Invalid client type"
                });
            }

            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .input("OrganizationName", sql.NVarChar(150), organizationName)
                .input("Industry", sql.NVarChar(100), industry)
                .input("Country", sql.NVarChar(100), country)
                .input("Address", sql.NVarChar(255), address)
                .input("ClientType", sql.VarChar(20), clientType)
                .query(`
                    UPDATE Clients
                    SET
                        OrganizationName = @OrganizationName,
                        Industry = @Industry,
                        Country = @Country,
                        Address = @Address,
                        ClientType = @ClientType
                    WHERE UserID = @UserID
                `);

            if (result.rowsAffected[0] === 0) {
                return res.status(404).json({
                    message: "Client profile not found"
                });
            }

            return res.status(200).json({
                message: "Client profile updated successfully"
            });

        } catch (error) {
            console.error("Client profile update error:", error);

            return res.status(500).json({
                message: "Failed to update client profile"
            });
        }
    }
);
module.exports = router;