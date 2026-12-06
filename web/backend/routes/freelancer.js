const express = require("express");
const { sql, poolPromise } = require("../db");
const authenticateToken = require("../middleware/authMiddleware");
const authorizeRoles = require("../middleware/roleMiddleware");

const router = express.Router();

router.get(
    "/me",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .query(`
                    SELECT
                        f.FreelancerID,
                        u.FullName,
                        u.Email,
                        f.ProfessionalTitle,
                        f.Biography,
                        f.ExperienceYears,
                        f.HourlyRate,
                        f.AvailabilityStatus,
                        f.Country
                    FROM Freelancers f
                    INNER JOIN Users u
                        ON f.UserID = u.UserID
                    WHERE f.UserID = @UserID
                    AND u.AccountStatus = 'Active'
                `);

            if (result.recordset.length === 0) {
                return res.status(404).json({
                    message: "Freelancer profile not found"
                });
            }

            return res.status(200).json({
                message: "Freelancer profile retrieved successfully",
                profile: result.recordset[0]
            });

        } catch (error) {
            console.error("Freelancer profile error:", error);

            return res.status(500).json({
                message: "Failed to retrieve freelancer profile"
            });
        }
    }
);
router.put(
    "/me",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const {
                professionalTitle,
                biography,
                experienceYears,
                hourlyRate,
                availabilityStatus,
                country
            } = req.body;

            if (
                typeof professionalTitle !== "string" ||
                !professionalTitle.trim() ||
                professionalTitle.length > 100 ||
                !Number.isInteger(experienceYears) ||
                experienceYears < 0 ||
                experienceYears > 2147483647 ||
                typeof hourlyRate !== "number" ||
                !Number.isFinite(hourlyRate) ||
                hourlyRate < 0 ||
                hourlyRate > 99999999.99 ||
                !["Available", "Busy", "Unavailable"]
                    .includes(availabilityStatus) ||
                (biography != null &&
                    (typeof biography !== "string" ||
                     biography.length > 1000)) ||
                (country != null &&
                    (typeof country !== "string" ||
                     country.length > 100))
            ) {
                return res.status(400).json({
                    message: "Invalid freelancer profile details"
                });
            }

            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .input("ProfessionalTitle", sql.NVarChar(100), professionalTitle)
                .input("Biography", sql.NVarChar(1000), biography ?? null)
                .input("ExperienceYears", sql.Int, experienceYears)
                .input("HourlyRate", sql.Decimal(10, 2), hourlyRate)
                .input("AvailabilityStatus", sql.VarChar(20), availabilityStatus)
                .input("Country", sql.NVarChar(100), country ?? null)
                .query(`
                    UPDATE f
                    SET
                        ProfessionalTitle = @ProfessionalTitle,
                        Biography = @Biography,
                        ExperienceYears = @ExperienceYears,
                        HourlyRate = @HourlyRate,
                        AvailabilityStatus = @AvailabilityStatus,
                        Country = @Country
                    FROM Freelancers f
                    INNER JOIN Users u ON f.UserID = u.UserID
                    WHERE f.UserID = @UserID
                    AND u.AccountStatus = 'Active'
                    AND u.UserRole = 'Freelancer'
                `);

            if (result.rowsAffected[0] === 0) {
                return res.status(404).json({
                    message: "Freelancer profile not found"
                });
            }

            return res.status(200).json({
                message: "Freelancer profile updated successfully"
            });

        } catch (error) {
            console.error("Freelancer update error:", error);

            return res.status(500).json({
                message: "Failed to update freelancer profile"
            });
        }
    }
);
router.get(
    "/skills",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .query(`
                    SELECT
                        fs.FreelancerID,
                        s.SkillID,
                        s.SkillName,
                        s.SkillCategory,
                        fs.ProficiencyLevel,
                        fs.YearsOfExperience
                    FROM Freelancer_Skills fs
                    INNER JOIN AI_Skills s
                        ON fs.SkillID = s.SkillID
                    INNER JOIN Freelancers f
                        ON fs.FreelancerID = f.FreelancerID
                    WHERE f.UserID = @UserID
                    ORDER BY s.SkillID
                `);

            res.status(200).json({
                message: "Freelancer skills retrieved successfully",
                totalSkills: result.recordset.length,
                skills: result.recordset
            });

        } catch (error) {
            console.error("Freelancer skills error:", error);

            res.status(500).json({
                message: "Failed to retrieve freelancer skills"
            });
        }
    }
);
router.post(
    "/skills",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const {
                skillId,
                proficiencyLevel,
                yearsOfExperience
            } = req.body;

            const validLevels = [
                "Beginner",
                "Intermediate",
                "Advanced",
                "Expert"
            ];

            if (
                !Number.isInteger(skillId) ||
                skillId <= 0 ||
                !validLevels.includes(proficiencyLevel) ||
                !Number.isInteger(yearsOfExperience) ||
                yearsOfExperience < 0
            ) {
                return res.status(400).json({
                    message: "Invalid skill details"
                });
            }

            const pool = await poolPromise;

            const freelancer = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .query(`
                    SELECT FreelancerID
                    FROM Freelancers
                    WHERE UserID = @UserID
                `);

            if (freelancer.recordset.length === 0) {
                return res.status(404).json({
                    message: "Freelancer profile not found"
                });
            }

            const freelancerId =
                freelancer.recordset[0].FreelancerID;

            const skill = await pool.request()
                .input("SkillID", sql.Int, skillId)
                .query(`
                    SELECT SkillID
                    FROM AI_Skills
                    WHERE SkillID = @SkillID
                `);

            if (skill.recordset.length === 0) {
                return res.status(404).json({
                    message: "AI skill not found"
                });
            }

            await pool.request()
                .input("FreelancerID", sql.Int, freelancerId)
                .input("SkillID", sql.Int, skillId)
                .input(
                    "ProficiencyLevel",
                    sql.VarChar(20),
                    proficiencyLevel
                )
                .input(
                    "YearsOfExperience",
                    sql.Int,
                    yearsOfExperience
                )
                .query(`
                    INSERT INTO Freelancer_Skills (
                        FreelancerID,
                        SkillID,
                        ProficiencyLevel,
                        YearsOfExperience
                    )
                    VALUES (
                        @FreelancerID,
                        @SkillID,
                        @ProficiencyLevel,
                        @YearsOfExperience
                    )
                `);

            res.status(201).json({
                message: "Skill added successfully"
            });

        } catch (error) {
            if (error.number === 2627 || error.number === 2601) {
                return res.status(409).json({
                    message: "Skill already exists in your profile"
                });
            }

            console.error("Add freelancer skill error:", error);

            res.status(500).json({
                message: "Failed to add skill"
            });
        }
    }
);
router.put(
    "/skills/:skillId",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const skillId = Number(req.params.skillId);

            const {
                proficiencyLevel,
                yearsOfExperience
            } = req.body;

            const validLevels = [
                "Beginner",
                "Intermediate",
                "Advanced",
                "Expert"
            ];

            if (
                !Number.isInteger(skillId) ||
                skillId <= 0 ||
                !validLevels.includes(proficiencyLevel) ||
                !Number.isInteger(yearsOfExperience) ||
                yearsOfExperience < 0
            ) {
                return res.status(400).json({
                    message: "Invalid skill details"
                });
            }

            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .input("SkillID", sql.Int, skillId)
                .input(
                    "ProficiencyLevel",
                    sql.VarChar(20),
                    proficiencyLevel
                )
                .input(
                    "YearsOfExperience",
                    sql.Int,
                    yearsOfExperience
                )
                .query(`
                    UPDATE fs
                    SET
                        fs.ProficiencyLevel = @ProficiencyLevel,
                        fs.YearsOfExperience = @YearsOfExperience
                    FROM Freelancer_Skills fs
                    INNER JOIN Freelancers f
                        ON fs.FreelancerID = f.FreelancerID
                    WHERE f.UserID = @UserID
                    AND fs.SkillID = @SkillID
                `);

            if (result.rowsAffected[0] === 0) {
                return res.status(404).json({
                    message: "Skill not found in your profile"
                });
            }

            res.status(200).json({
                message: "Skill updated successfully"
            });

        } catch (error) {
            console.error("Update freelancer skill error:", error);

            res.status(500).json({
                message: "Failed to update skill"
            });
        }
    }
);
router.delete(
    "/skills/:skillId",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const skillId = Number(req.params.skillId);

            if (!Number.isInteger(skillId) || skillId <= 0 || skillId > 2147483647) {
                return res.status(400).json({
                    message: "Invalid skill ID"
                });
            }

            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .input("SkillID", sql.Int, skillId)
                .query(`
                    DELETE fs
                    FROM Freelancer_Skills fs
                    INNER JOIN Freelancers f
                        ON fs.FreelancerID = f.FreelancerID
                    WHERE f.UserID = @UserID
                    AND fs.SkillID = @SkillID
                `);

            if (result.rowsAffected[0] === 0) {
                return res.status(404).json({
                    message: "Skill not found in your profile"
                });
            }

            res.status(200).json({
                message: "Skill removed successfully"
            });

        } catch (error) {
            console.error("Remove freelancer skill error:", error);

            res.status(500).json({
                message: "Failed to remove skill"
            });
        }
    }
);
router.get(
    "/services",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .query(`
                    SELECT
                        fs.FreelancerID,
                        s.ServiceID,
                        s.ServiceName,
                        s.ServiceCategory,
                        fs.ServicePrice,
                        fs.DeliveryDays,
                        fs.ServiceStatus
                    FROM Freelancer_Services fs
                    INNER JOIN AI_Services s
                        ON fs.ServiceID = s.ServiceID
                    INNER JOIN Freelancers f
                        ON fs.FreelancerID = f.FreelancerID
                    WHERE f.UserID = @UserID
                    ORDER BY s.ServiceID
                `);

            res.status(200).json({
                message: "Freelancer services retrieved successfully",
                totalServices: result.recordset.length,
                services: result.recordset
            });

        } catch (error) {
            console.error("Freelancer services error:", error);

            res.status(500).json({
                message: "Failed to retrieve freelancer services"
            });
        }
    }
);
router.post(
    "/services",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const {
                serviceId,
                servicePrice,
                deliveryDays,
                serviceStatus
            } = req.body;

            if (
                !Number.isInteger(serviceId) ||
                serviceId <= 0 ||
                serviceId > 2147483647 ||
                typeof servicePrice !== "number" ||
                !Number.isFinite(servicePrice) ||
                servicePrice < 0 ||
                servicePrice > 9999999999.99 ||
                !Number.isInteger(deliveryDays) ||
                deliveryDays <= 0 ||
                deliveryDays > 2147483647 ||
                !["Active", "Inactive"].includes(serviceStatus)
            ) {
                return res.status(400).json({
                    message: "Invalid service details"
                });
            }

            const pool = await poolPromise;

            const freelancer = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .query(`
                    SELECT FreelancerID
                    FROM Freelancers
                    WHERE UserID = @UserID
                `);

            if (freelancer.recordset.length === 0) {
                return res.status(404).json({
                    message: "Freelancer profile not found"
                });
            }

            const freelancerId =
                freelancer.recordset[0].FreelancerID;

            const service = await pool.request()
                .input("ServiceID", sql.Int, serviceId)
                .query(`
                    SELECT ServiceID
                    FROM AI_Services
                    WHERE ServiceID = @ServiceID
                `);

            if (service.recordset.length === 0) {
                return res.status(404).json({
                    message: "AI service not found"
                });
            }

            await pool.request()
                .input("FreelancerID", sql.Int, freelancerId)
                .input("ServiceID", sql.Int, serviceId)
                .input("ServicePrice", sql.Decimal(12, 2), servicePrice)
                .input("DeliveryDays", sql.Int, deliveryDays)
                .input("ServiceStatus", sql.VarChar(20), serviceStatus)
                .query(`
                    INSERT INTO Freelancer_Services (
                        FreelancerID,
                        ServiceID,
                        ServicePrice,
                        DeliveryDays,
                        ServiceStatus
                    )
                    VALUES (
                        @FreelancerID,
                        @ServiceID,
                        @ServicePrice,
                        @DeliveryDays,
                        @ServiceStatus
                    )
                `);

            res.status(201).json({
                message: "Service added successfully"
            });

        } catch (error) {
            if (error.number === 2627 || error.number === 2601) {
                return res.status(409).json({
                    message: "Service already exists in your profile"
                });
            }

            console.error("Add freelancer service error:", error);

            res.status(500).json({
                message: "Failed to add service"
            });
        }
    }
);
router.put(
    "/services/:serviceId",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const serviceId = Number(req.params.serviceId);

            const {
                servicePrice,
                deliveryDays,
                serviceStatus
            } = req.body;

            if (
                !Number.isInteger(serviceId) ||
                serviceId <= 0 ||
                serviceId > 2147483647 ||
                typeof servicePrice !== "number" ||
                !Number.isFinite(servicePrice) ||
                servicePrice < 0 ||
                servicePrice > 9999999999.99 ||
                !Number.isInteger(deliveryDays) ||
                deliveryDays <= 0 ||
                deliveryDays > 2147483647 ||
                !["Active", "Inactive"].includes(serviceStatus)
            ) {
                return res.status(400).json({
                    message: "Invalid service details"
                });
            }

            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .input("ServiceID", sql.Int, serviceId)
                .input("ServicePrice", sql.Decimal(12, 2), servicePrice)
                .input("DeliveryDays", sql.Int, deliveryDays)
                .input("ServiceStatus", sql.VarChar(20), serviceStatus)
                .query(`
                    UPDATE fs
                    SET
                        fs.ServicePrice = @ServicePrice,
                        fs.DeliveryDays = @DeliveryDays,
                        fs.ServiceStatus = @ServiceStatus
                    FROM Freelancer_Services fs
                    INNER JOIN Freelancers f
                        ON fs.FreelancerID = f.FreelancerID
                    WHERE f.UserID = @UserID
                    AND fs.ServiceID = @ServiceID
                `);

            if (result.rowsAffected[0] === 0) {
                return res.status(404).json({
                    message: "Service not found in your profile"
                });
            }

            res.status(200).json({
                message: "Service updated successfully"
            });

        } catch (error) {
            console.error("Update freelancer service error:", error);

            res.status(500).json({
                message: "Failed to update service"
            });
        }
    }
);
router.delete(
    "/services/:serviceId",
    authenticateToken,
    authorizeRoles("Freelancer"),
    async (req, res) => {
        try {
            const serviceId = Number(req.params.serviceId);

            if (
                !Number.isInteger(serviceId) ||
                serviceId <= 0 ||
                serviceId > 2147483647
            ) {
                return res.status(400).json({
                    message: "Invalid service ID"
                });
            }

            const pool = await poolPromise;

            const result = await pool.request()
                .input("UserID", sql.Int, req.user.userId)
                .input("ServiceID", sql.Int, serviceId)
                .query(`
                    DELETE fs
                    FROM Freelancer_Services fs
                    INNER JOIN Freelancers f
                        ON fs.FreelancerID = f.FreelancerID
                    WHERE f.UserID = @UserID
                    AND fs.ServiceID = @ServiceID
                `);

            if (result.rowsAffected[0] === 0) {
                return res.status(404).json({
                    message: "Service not found in your profile"
                });
            }

            res.status(200).json({
                message: "Service removed successfully"
            });

        } catch (error) {
            console.error("Remove freelancer service error:", error);

            res.status(500).json({
                message: "Failed to remove service"
            });
        }
    }
);
module.exports = router;