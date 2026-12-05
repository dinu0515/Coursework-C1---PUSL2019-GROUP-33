CREATE DATABASE AIFreelanceDB;
USE AIFreelanceDB;
SELECT DB_NAME() AS DatabaseName;

USE AIFreelanceDB;
CREATE TABLE Users (
    UserID INT IDENTITY(1,1) PRIMARY KEY,
    FullName NVARCHAR(100) NOT NULL,
    Email NVARCHAR(150) UNIQUE NOT NULL,
    PasswordHash NVARCHAR(255) NOT NULL,
    PhoneNumber VARCHAR(20),
    UserRole VARCHAR(20) NOT NULL
        CHECK (UserRole IN ('Freelancer', 'Client', 'Admin', 'Manager')),
    AccountStatus VARCHAR(20) NOT NULL DEFAULT 'Active'
        CHECK (AccountStatus IN ('Active', 'Inactive', 'Suspended')),
    CreatedAt DATETIME2 NOT NULL DEFAULT SYSDATETIME()
);

CREATE TABLE Freelancers (
    FreelancerID INT IDENTITY(1,1) PRIMARY KEY,
    UserID INT UNIQUE NOT NULL,
    ProfessionalTitle NVARCHAR(100) NOT NULL,
    Biography NVARCHAR(1000),
    ExperienceYears INT NOT NULL CHECK (ExperienceYears >= 0),
    HourlyRate DECIMAL(10,2) NOT NULL CHECK (HourlyRate >= 0),
    AvailabilityStatus VARCHAR(20) NOT NULL DEFAULT 'Available'
        CHECK (AvailabilityStatus IN ('Available', 'Busy', 'Unavailable')),
    Country NVARCHAR(100),
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
);

CREATE TABLE Clients (
    ClientID INT IDENTITY(1,1) PRIMARY KEY,
    UserID INT UNIQUE NOT NULL,
    OrganizationName NVARCHAR(150),
    Industry NVARCHAR(100),
    Country NVARCHAR(100),
    Address NVARCHAR(255),
    ClientType VARCHAR(20) NOT NULL
        CHECK (ClientType IN ('Individual', 'Organization')),
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
);

CREATE TABLE AI_Skills (
    SkillID INT IDENTITY(1,1) PRIMARY KEY,
    SkillName NVARCHAR(100) UNIQUE NOT NULL,
    SkillCategory NVARCHAR(100) NOT NULL,
    Description NVARCHAR(500)
);

CREATE TABLE AI_Services (
    ServiceID INT IDENTITY(1,1) PRIMARY KEY,
    ServiceName NVARCHAR(150) UNIQUE NOT NULL,
    ServiceCategory NVARCHAR(100) NOT NULL,
    Description NVARCHAR(500)
);

CREATE TABLE Freelancer_Skills (
    FreelancerID INT NOT NULL,
    SkillID INT NOT NULL,
    ProficiencyLevel VARCHAR(20) NOT NULL
        CHECK (ProficiencyLevel IN ('Beginner', 'Intermediate', 'Advanced', 'Expert')),
    YearsOfExperience INT NOT NULL
        CHECK (YearsOfExperience >= 0),
    PRIMARY KEY (FreelancerID, SkillID),
    FOREIGN KEY (FreelancerID)
        REFERENCES Freelancers(FreelancerID),
    FOREIGN KEY (SkillID)
        REFERENCES AI_Skills(SkillID)
);

CREATE TABLE Freelancer_Services (
    FreelancerID INT NOT NULL,
    ServiceID INT NOT NULL,
    ServicePrice DECIMAL(12,2) NOT NULL
        CHECK (ServicePrice >= 0),
    DeliveryDays INT NOT NULL
        CHECK (DeliveryDays > 0),
    ServiceStatus VARCHAR(20) NOT NULL DEFAULT 'Active'
        CHECK (ServiceStatus IN ('Active', 'Inactive')),
    PRIMARY KEY (FreelancerID, ServiceID),
    FOREIGN KEY (FreelancerID)
        REFERENCES Freelancers(FreelancerID),
    FOREIGN KEY (ServiceID)
        REFERENCES AI_Services(ServiceID)
);

SELECT TABLE_NAME
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

USE AIFreelanceDB;

INSERT INTO Users
(FullName, Email, PasswordHash, PhoneNumber, UserRole)
VALUES
('Sample Freelancer 01', 'freelancer01@example.com', 'DEMO_ONLY', '0700000001', 'Freelancer'),
('Sample Freelancer 02', 'freelancer02@example.com', 'DEMO_ONLY', '0700000002', 'Freelancer'),
('Sample Client 01', 'client01@example.com', 'DEMO_ONLY', '0700000011', 'Client'),
('Sample Admin', 'admin@example.com', 'DEMO_ONLY', '0700000021', 'Admin'),
('Sample Manager', 'manager@example.com', 'DEMO_ONLY', '0700000022', 'Manager');

SELECT UserID, FullName, Email, UserRole, AccountStatus
FROM Users;

SELECT UserRole, COUNT(*) AS TotalUsers
FROM Users
GROUP BY UserRole;

USE AIFreelanceDB;

SELECT UserID, FullName, UserRole
FROM Users
WHERE UserRole = 'Freelancer';

INSERT INTO Freelancers
(UserID, ProfessionalTitle, Biography, ExperienceYears,
HourlyRate, AvailabilityStatus, Country)
VALUES
(1, 'Machine Learning Engineer',
'Experienced in predictive modelling',
4, 3500.00, 'Available', 'Sri Lanka'),

(2, 'Data Scientist',
'Specialized in data analytics',
3, 3000.00, 'Available', 'Sri Lanka');

SELECT * FROM Freelancers;

USE AIFreelanceDB;
SELECT UserID, FullName, UserRole
FROM Users
WHERE UserRole = 'Client';

INSERT INTO Clients
(UserID, OrganizationName, Industry, Country, Address, ClientType)
VALUES
(11, 'TechNova Solutions', 'Information Technology',
'Sri Lanka', 'Colombo', 'Organization'),

(12, 'Smart Retail', 'Retail',
'Sri Lanka', 'Kandy', 'Organization');

SELECT UserID, FullName, UserRole
FROM Users
WHERE UserRole = 'Client';

INSERT INTO Users
(FullName, Email, PasswordHash, PhoneNumber, UserRole)
VALUES
('Sample Client 02', 'client02@example.com', 'DEMO_ONLY', '0700000012', 'Client'),
('Sample Client 03', 'client03@example.com', 'DEMO_ONLY', '0700000013', 'Client'),
('Sample Client 04', 'client04@example.com', 'DEMO_ONLY', '0700000014', 'Client'),
('Sample Client 05', 'client05@example.com', 'DEMO_ONLY', '0700000015', 'Client'),
('Sample Client 06', 'client06@example.com', 'DEMO_ONLY', '0700000016', 'Client'),
('Sample Client 07', 'client07@example.com', 'DEMO_ONLY', '0700000017', 'Client'),
('Sample Client 08', 'client08@example.com', 'DEMO_ONLY', '0700000018', 'Client'),
('Sample Client 09', 'client09@example.com', 'DEMO_ONLY', '0700000019', 'Client'),
('Sample Client 10', 'client10@example.com', 'DEMO_ONLY', '0700000020', 'Client');

SELECT UserID, FullName, UserRole
FROM Users
WHERE UserRole = 'Client'
ORDER BY UserID;

INSERT INTO Clients
(UserID, OrganizationName, Industry, Country, Address, ClientType)
VALUES
(3, 'TechNova Solutions', 'Information Technology', 'Sri Lanka', 'Colombo', 'Organization'),
(6, 'Smart Retail', 'Retail', 'Sri Lanka', 'Kandy', 'Organization'),
(7, 'Future Education', 'Education', 'Sri Lanka', 'Galle', 'Organization'),
(8, 'MediTech Solutions', 'Healthcare', 'Sri Lanka', 'Colombo', 'Organization'),
(9, 'Green Analytics', 'Environment', 'Sri Lanka', 'Negombo', 'Organization'),
(10, 'Digital Finance', 'Finance', 'Sri Lanka', 'Colombo', 'Organization'),
(11, 'Auto Intelligence', 'Automotive', 'Sri Lanka', 'Kurunegala', 'Organization'),
(12, 'Cloud Systems', 'Technology', 'Sri Lanka', 'Kandy', 'Organization'),
(13, 'Smart Logistics', 'Transportation', 'Sri Lanka', 'Gampaha', 'Organization'),
(14, 'Vision Enterprises', 'Manufacturing', 'Sri Lanka', 'Matara', 'Organization');

SELECT * FROM Clients;

INSERT INTO AI_Skills
(SkillName, SkillCategory, Description)
VALUES
('Python Programming', 'Programming', 'Python application development'),
('Machine Learning', 'Artificial Intelligence', 'Predictive model development'),
('Deep Learning', 'Artificial Intelligence', 'Neural network development'),
('Natural Language Processing', 'Language Processing', 'Text and language analysis'),
('Computer Vision', 'Image Processing', 'Image and video analysis'),
('Data Analytics', 'Data Science', 'Data analysis and interpretation'),
('Generative AI', 'Artificial Intelligence', 'AI content generation'),
('TensorFlow', 'Framework', 'Machine learning model development'),
('PyTorch', 'Framework', 'Deep learning model development'),
('Prompt Engineering', 'Generative AI', 'Designing effective AI prompts');

SELECT * FROM AI_Skills;


INSERT INTO AI_Services
(ServiceName, ServiceCategory, Description)
VALUES
('AI Chatbot Development', 'NLP', 'Development of AI chatbots'),
('Predictive Analytics', 'Machine Learning', 'Prediction using historical data'),
('Image Classification', 'Computer Vision', 'Automatic image classification'),
('Sentiment Analysis', 'NLP', 'Analysis of customer opinions'),
('Recommendation Systems', 'Machine Learning', 'Personalized recommendation development'),
('AI Model Training', 'Deep Learning', 'Training artificial intelligence models'),
('Data Visualization', 'Data Analytics', 'Creating interactive data visualizations'),
('AI Consulting', 'Consulting', 'Providing AI business solutions'),
('Text Classification', 'NLP', 'Automatic text categorization'),
('AI Automation', 'Automation', 'Automating business processes');

SELECT * FROM AI_Services;

SELECT UserID, FullName, UserRole
FROM Users
WHERE UserRole = 'Freelancer'
ORDER BY UserID;

SELECT FreelancerID, UserID, ProfessionalTitle
FROM Freelancers
ORDER BY FreelancerID;

SELECT SkillID, SkillName
FROM AI_Skills
ORDER BY SkillID;

INSERT INTO Freelancer_Skills
(FreelancerID, SkillID, ProficiencyLevel, YearsOfExperience)
VALUES
(1, 1, 'Advanced', 4),
(1, 2, 'Expert', 4),
(2, 1, 'Advanced', 3),
(2, 6, 'Advanced', 3),
(3, 2, 'Expert', 5),
(3, 3, 'Advanced', 4),
(4, 4, 'Advanced', 3),
(4, 10, 'Intermediate', 2),
(5, 5, 'Expert', 4),
(5, 9, 'Advanced', 3),
(6, 6, 'Advanced', 2),
(6, 1, 'Intermediate', 2),
(7, 3, 'Expert', 6),
(7, 8, 'Expert', 5),
(8, 1, 'Advanced', 3),
(8, 2, 'Intermediate', 2),
(9, 7, 'Expert', 4),
(9, 10, 'Advanced', 3),
(10, 2, 'Expert', 7),
(10, 7, 'Advanced', 4);

SELECT FreelancerID, UserID, ProfessionalTitle
FROM Freelancers
ORDER BY FreelancerID;

SELECT * FROM Freelancer_Skills;

SELECT UserID, FullName, Email, UserRole
FROM Users
WHERE UserRole = 'Freelancer'
ORDER BY UserID;

SELECT U.UserID, U.FullName, U.Email
FROM Users U
LEFT JOIN Freelancers F
ON U.UserID = F.UserID
WHERE U.UserRole = 'Freelancer'
AND F.FreelancerID IS NULL;

INSERT INTO Users
(FullName, Email, PasswordHash, PhoneNumber, UserRole)
VALUES
('Sample Freelancer 03', 'freelancer03@example.com', 'DEMO_ONLY', '0700000003', 'Freelancer'),
('Sample Freelancer 04', 'freelancer04@example.com', 'DEMO_ONLY', '0700000004', 'Freelancer'),
('Sample Freelancer 05', 'freelancer05@example.com', 'DEMO_ONLY', '0700000005', 'Freelancer'),
('Sample Freelancer 06', 'freelancer06@example.com', 'DEMO_ONLY', '0700000006', 'Freelancer'),
('Sample Freelancer 07', 'freelancer07@example.com', 'DEMO_ONLY', '0700000007', 'Freelancer'),
('Sample Freelancer 08', 'freelancer08@example.com', 'DEMO_ONLY', '0700000008', 'Freelancer'),
('Sample Freelancer 09', 'freelancer09@example.com', 'DEMO_ONLY', '0700000009', 'Freelancer'),
('Sample Freelancer 10', 'freelancer10@example.com', 'DEMO_ONLY', '0700000010', 'Freelancer');

SELECT UserID, FullName, UserRole
FROM Users
WHERE UserRole = 'Freelancer'
ORDER BY UserID;

INSERT INTO Freelancers
(UserID, ProfessionalTitle, Biography, ExperienceYears,
HourlyRate, AvailabilityStatus, Country)
VALUES
(15, 'AI Developer', 'AI application development', 5, 4500.00, 'Available', 'Sri Lanka'),
(16, 'NLP Engineer', 'Natural language processing', 3, 3200.00, 'Busy', 'Sri Lanka'),
(17, 'Computer Vision Engineer', 'Image processing solutions', 4, 4000.00, 'Available', 'Sri Lanka'),
(18, 'Data Analyst', 'Data analysis and visualization', 2, 2500.00, 'Available', 'Sri Lanka'),
(19, 'Deep Learning Engineer', 'Neural network development', 6, 5500.00, 'Busy', 'Sri Lanka'),
(20, 'Python Developer', 'Python application development', 3, 2800.00, 'Available', 'Sri Lanka'),
(21, 'Generative AI Specialist', 'Generative AI solutions', 4, 4800.00, 'Available', 'Sri Lanka'),
(22, 'AI Consultant', 'AI business consulting', 7, 6000.00, 'Unavailable', 'Sri Lanka');

SELECT * FROM Freelancers
ORDER BY FreelancerID;

SELECT FreelancerID, UserID, ProfessionalTitle
FROM Freelancers
ORDER BY FreelancerID;

SELECT * FROM Freelancer_Skills
ORDER BY FreelancerID, SkillID;

SELECT FreelancerID, COUNT(*) AS TotalSkills
FROM Freelancer_Skills
GROUP BY FreelancerID
ORDER BY FreelancerID;

SELECT ServiceID, ServiceName
FROM AI_Services
ORDER BY ServiceID;

INSERT INTO Freelancer_Services
(FreelancerID, ServiceID, ServicePrice, DeliveryDays, ServiceStatus)
VALUES
(1, 2, 35000.00, 10, 'Active'),
(1, 5, 45000.00, 14, 'Active'),
(2, 2, 30000.00, 7, 'Active'),
(2, 7, 20000.00, 5, 'Active'),
(3, 6, 55000.00, 15, 'Active'),
(3, 10, 40000.00, 10, 'Active'),
(4, 1, 45000.00, 14, 'Active'),
(4, 4, 25000.00, 7, 'Active'),
(5, 3, 50000.00, 12, 'Active'),
(5, 6, 60000.00, 18, 'Active'),
(6, 7, 18000.00, 5, 'Active'),
(6, 2, 28000.00, 8, 'Active'),
(7, 6, 75000.00, 21, 'Active'),
(7, 3, 55000.00, 14, 'Active'),
(8, 10, 25000.00, 7, 'Active'),
(8, 5, 35000.00, 10, 'Active'),
(9, 1, 65000.00, 15, 'Active'),
(9, 9, 40000.00, 10, 'Active'),
(10, 8, 60000.00, 7, 'Inactive'),
(10, 10, 50000.00, 14, 'Inactive');

SELECT * FROM Freelancer_Services
ORDER BY FreelancerID, ServiceID;

SELECT FreelancerID, COUNT(*) AS TotalServices
FROM Freelancer_Services
GROUP BY FreelancerID
ORDER BY FreelancerID;


SELECT 'Users' AS TableName, COUNT(*) AS TotalRecords
FROM Users

UNION ALL

SELECT 'Freelancers', COUNT(*)
FROM Freelancers

UNION ALL

SELECT 'Clients', COUNT(*)
FROM Clients

UNION ALL

SELECT 'AI_Skills', COUNT(*)
FROM AI_Skills

UNION ALL

SELECT 'AI_Services', COUNT(*)
FROM AI_Services

UNION ALL

SELECT 'Freelancer_Skills', COUNT(*)
FROM Freelancer_Skills

UNION ALL

SELECT 'Freelancer_Services', COUNT(*)
FROM Freelancer_Services;

SELECT UserID, FullName, Email, UserRole, AccountStatus
FROM Users
ORDER BY UserID;

SELECT UserRole, COUNT(*) AS TotalUsers
FROM Users
GROUP BY UserRole
ORDER BY UserRole;

SELECT UserID, FullName, Email, UserRole, AccountStatus
FROM Users
ORDER BY UserID;

SELECT FreelancerID, ProfessionalTitle, HourlyRate, Country
FROM Freelancers
WHERE AvailabilityStatus = 'Available';

SELECT FreelancerID, ProfessionalTitle, HourlyRate
FROM Freelancers
WHERE HourlyRate >= 3000;

SELECT FreelancerID, ProfessionalTitle, ExperienceYears
FROM Freelancers
ORDER BY ExperienceYears DESC;

SELECT *
FROM AI_Skills
WHERE SkillName LIKE '%Learning%';

SELECT FreelancerID, ServiceID, ServicePrice, DeliveryDays
FROM Freelancer_Services
WHERE ServiceStatus = 'Active'
ORDER BY ServicePrice ASC;

SELECT UserRole, COUNT(*) AS TotalUsers
FROM Users
GROUP BY UserRole
ORDER BY UserRole;

SELECT
    COUNT(*) AS TotalFreelancers,
    MIN(HourlyRate) AS MinimumRate,
    MAX(HourlyRate) AS MaximumRate,
    AVG(HourlyRate) AS AverageRate
FROM Freelancers;

SELECT SkillCategory, COUNT(*) AS TotalSkills
FROM AI_Skills
GROUP BY SkillCategory
ORDER BY TotalSkills DESC;

/*update*/

UPDATE Freelancers
SET HourlyRate = 5000.00
WHERE FreelancerID = 1;

SELECT FreelancerID, ProfessionalTitle, HourlyRate
FROM Freelancers
WHERE FreelancerID = 1;

UPDATE Freelancers
SET AvailabilityStatus = 'Available'
WHERE FreelancerID = 4;

SELECT FreelancerID, ProfessionalTitle, AvailabilityStatus
FROM Freelancers
WHERE FreelancerID = 4;

UPDATE Clients
SET OrganizationName = 'TechNova AI Solutions'
WHERE UserID = 3;

SELECT ClientID, UserID, OrganizationName
FROM Clients
WHERE UserID = 3;

UPDATE Freelancer_Services
SET ServicePrice = 38000.00
WHERE FreelancerID = 1
AND ServiceID = 2;

SELECT FreelancerID, ServiceID, ServicePrice
FROM Freelancer_Services
WHERE FreelancerID = 1
AND ServiceID = 2;

UPDATE Freelancer_Skills
SET ProficiencyLevel = 'Expert'
WHERE FreelancerID = 1
AND SkillID = 1;

SELECT FreelancerID, SkillID, ProficiencyLevel
FROM Freelancer_Skills
WHERE FreelancerID = 1
AND SkillID = 1;

/*----------------------------------DELETE Queries-------------------------------------------*/

INSERT INTO AI_Skills
(SkillName, SkillCategory, Description)
VALUES
('Temporary Test Skill', 'Testing', 'Created for DELETE operation testing');

SELECT *
FROM AI_Skills
WHERE SkillName = 'Temporary Test Skill';

DELETE FROM AI_Skills
WHERE SkillName = 'Temporary Test Skill';

SELECT *
FROM AI_Skills
WHERE SkillName = 'Temporary Test Skill';

SELECT * FROM AI_Skills
ORDER BY SkillID;

/*-------------------------------------------JOIN Queries-----------------------------------------*/

SELECT
    F.FreelancerID,
    U.FullName,
    U.Email,
    F.ProfessionalTitle,
    F.ExperienceYears,
    F.HourlyRate,
    F.AvailabilityStatus
FROM Freelancers F
INNER JOIN Users U
ON F.UserID = U.UserID;

SELECT
    C.ClientID,
    U.FullName,
    U.Email,
    C.OrganizationName,
    C.Industry,
    C.Country,
    C.ClientType
FROM Clients C
INNER JOIN Users U
ON C.UserID = U.UserID;

SELECT
    F.FreelancerID,
    U.FullName,
    F.ProfessionalTitle,
    S.SkillName,
    FS.ProficiencyLevel,
    FS.YearsOfExperience
FROM Freelancer_Skills FS
INNER JOIN Freelancers F
ON FS.FreelancerID = F.FreelancerID
INNER JOIN Users U
ON F.UserID = U.UserID
INNER JOIN AI_Skills S
ON FS.SkillID = S.SkillID
ORDER BY F.FreelancerID;

SELECT
    F.FreelancerID,
    U.FullName,
    S.ServiceName,
    FS.ServicePrice,
    FS.DeliveryDays,
    FS.ServiceStatus
FROM Freelancer_Services FS
INNER JOIN Freelancers F
ON FS.FreelancerID = F.FreelancerID
INNER JOIN Users U
ON F.UserID = U.UserID
INNER JOIN AI_Services S
ON FS.ServiceID = S.ServiceID
ORDER BY F.FreelancerID;

SELECT
    U.UserID,
    U.FullName,
    U.UserRole,
    F.ProfessionalTitle,
    F.HourlyRate
FROM Users U
LEFT JOIN Freelancers F
ON U.UserID = F.UserID
ORDER BY U.UserID;

SELECT
    F.FreelancerID,
    U.FullName,
    COUNT(FS.SkillID) AS TotalSkills
FROM Freelancers F
INNER JOIN Users U
ON F.UserID = U.UserID
LEFT JOIN Freelancer_Skills FS
ON F.FreelancerID = FS.FreelancerID
GROUP BY F.FreelancerID, U.FullName
ORDER BY F.FreelancerID;

/*---------------------------Stored Procedure 01: User Registration-----------------------------------*/

CREATE PROCEDURE RegisterUser
    @FullName NVARCHAR(100),
    @Email NVARCHAR(150),
    @PasswordHash NVARCHAR(255),
    @PhoneNumber VARCHAR(20),
    @UserRole VARCHAR(20)
AS
BEGIN
    SET NOCOUNT ON;

    IF @UserRole IS NULL
       OR @UserRole NOT IN ('Freelancer', 'Client')
    BEGIN
        THROW 50001, 'Invalid registration role.', 1;
    END;

    INSERT INTO Users
    (
        FullName,
        Email,
        PasswordHash,
        PhoneNumber,
        UserRole
    )
    VALUES
    (
        @FullName,
        @Email,
        @PasswordHash,
        @PhoneNumber,
        @UserRole
    );

    SELECT SCOPE_IDENTITY() AS NewUserID;
END;

/*Test User Registration Procedure*/

BEGIN TRANSACTION;

EXEC RegisterUser
    @FullName = 'Test Registration User',
    @Email = 'registration.test@example.com',
    @PasswordHash = 'DEMO_ONLY',
    @PhoneNumber = '0700000099',
    @UserRole = 'Client';

SELECT
    UserID,
    FullName,
    Email,
    UserRole,
    AccountStatus
FROM Users
WHERE Email = 'registration.test@example.com';

ROLLBACK TRANSACTION;

/*---------------------------------------Stored Procedure 02: Search Freelancers by Skill---------*/

CREATE PROCEDURE SearchFreelancersBySkill
    @SkillName NVARCHAR(100)
AS
BEGIN
    SET NOCOUNT ON;

    SELECT
        F.FreelancerID,
        U.FullName,
        F.ProfessionalTitle,
        S.SkillName,
        FS.ProficiencyLevel,
        F.HourlyRate,
        F.AvailabilityStatus
    FROM Freelancers F
    INNER JOIN Users U
        ON F.UserID = U.UserID
    INNER JOIN Freelancer_Skills FS
        ON F.FreelancerID = FS.FreelancerID
    INNER JOIN AI_Skills S
        ON FS.SkillID = S.SkillID
    WHERE S.SkillName LIKE '%' + @SkillName + '%'
        AND U.AccountStatus = 'Active'
    ORDER BY F.HourlyRate ASC;
END;

EXEC SearchFreelancersBySkill
    @SkillName = 'Machine Learning';

    SELECT
    name AS ProcedureName,
    create_date AS CreatedDate
FROM sys.procedures
WHERE name IN
(
    'RegisterUser',
    'SearchFreelancersBySkill'
);

/*---------------------User Defined Function-----------------------------------------*/

CREATE FUNCTION dbo.CalculateServiceFee
(
    @ServicePrice DECIMAL(12,2)
)
RETURNS DECIMAL(12,2)
AS
BEGIN
    DECLARE @ServiceFee DECIMAL(12,2);

    SET @ServiceFee = @ServicePrice * 0.10;

    RETURN @ServiceFee;
END;

SELECT
    50000.00 AS ServicePrice,
    dbo.CalculateServiceFee(50000.00) AS ServiceFee;

    SELECT
    FS.FreelancerID,
    S.ServiceName,
    FS.ServicePrice,
    dbo.CalculateServiceFee(FS.ServicePrice) AS PlatformFee,
    FS.ServicePrice -
    dbo.CalculateServiceFee(FS.ServicePrice) AS FreelancerEarnings
FROM Freelancer_Services FS
INNER JOIN AI_Services S
ON FS.ServiceID = S.ServiceID
ORDER BY FS.FreelancerID;

SELECT
    name AS FunctionName,
    type_desc AS FunctionType,
    create_date AS CreatedDate
FROM sys.objects
WHERE name = 'CalculateServiceFee'
AND type = 'FN';

/*-------------------------------------Freelancer Profile View-----------------------------------------------*/

CREATE VIEW dbo.vw_FreelancerProfiles
AS
SELECT
    F.FreelancerID,
    U.FullName,
    U.Email,
    F.ProfessionalTitle,
    F.Biography,
    F.ExperienceYears,
    F.HourlyRate,
    F.AvailabilityStatus,
    F.Country,
    U.AccountStatus
FROM Freelancers F
INNER JOIN Users U
ON F.UserID = U.UserID;

SELECT *
FROM dbo.vw_FreelancerProfiles
ORDER BY FreelancerID;

SELECT
    FreelancerID,
    FullName,
    ProfessionalTitle,
    HourlyRate,
    AvailabilityStatus
FROM dbo.vw_FreelancerProfiles
WHERE AvailabilityStatus = 'Available'
AND AccountStatus = 'Active'
ORDER BY HourlyRate ASC;

SELECT
    name AS ViewName,
    create_date AS CreatedDate,
    modify_date AS ModifiedDate
FROM sys.views
WHERE name = 'vw_FreelancerProfiles';

/*-------------------------Verify All Tables and Record Counts----------------------------------*/

SELECT 'Users' AS TableName, COUNT(*) AS TotalRecords FROM Users
UNION ALL
SELECT 'Freelancers', COUNT(*) FROM Freelancers
UNION ALL
SELECT 'Clients', COUNT(*) FROM Clients
UNION ALL
SELECT 'AI_Skills', COUNT(*) FROM AI_Skills
UNION ALL
SELECT 'AI_Services', COUNT(*) FROM AI_Services
UNION ALL
SELECT 'Freelancer_Skills', COUNT(*) FROM Freelancer_Skills
UNION ALL
SELECT 'Freelancer_Services', COUNT(*) FROM Freelancer_Services;


SELECT
    TABLE_NAME,
    CONSTRAINT_NAME,
    CONSTRAINT_TYPE
FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
WHERE CONSTRAINT_TYPE = 'PRIMARY KEY'
AND TABLE_NAME IN
(
    'Users',
    'Freelancers',
    'Clients',
    'AI_Skills',
    'AI_Services',
    'Freelancer_Skills',
    'Freelancer_Services'
)
ORDER BY TABLE_NAME;


SELECT
    FK.name AS ForeignKeyName,
    OBJECT_NAME(FK.parent_object_id) AS ChildTable,
    OBJECT_NAME(FK.referenced_object_id) AS ParentTable
FROM sys.foreign_keys FK
WHERE OBJECT_NAME(FK.parent_object_id) IN
(
    'Freelancers',
    'Clients',
    'Freelancer_Skills',
    'Freelancer_Services'
)
ORDER BY ChildTable;


BEGIN TRANSACTION;

BEGIN TRY
    INSERT INTO Users
    (
        FullName,
        Email,
        PasswordHash,
        UserRole
    )
    VALUES
    (
        'Duplicate Test User',
        'freelancer01@example.com',
        'DEMO_ONLY',
        'Freelancer'
    );

    SELECT 'FAIL: Duplicate email accepted' AS TestResult;
END TRY
BEGIN CATCH
    SELECT ERROR_MESSAGE() AS ErrorMessage;
END CATCH;

ROLLBACK TRANSACTION;

BEGIN TRANSACTION;

BEGIN TRY
    UPDATE Freelancers
    SET HourlyRate = -1000
    WHERE FreelancerID = 1;

    SELECT 'FAIL: Negative rate accepted' AS TestResult;
END TRY
BEGIN CATCH
    SELECT ERROR_MESSAGE() AS ErrorMessage;
END CATCH;

ROLLBACK TRANSACTION;

BEGIN TRANSACTION;

BEGIN TRY
    INSERT INTO Freelancer_Skills
    (
        FreelancerID,
        SkillID,
        ProficiencyLevel,
        YearsOfExperience
    )
    VALUES
    (
        9999,
        1,
        'Expert',
        3
    );

    SELECT 'FAIL: Invalid freelancer accepted' AS TestResult;
END TRY
BEGIN CATCH
    SELECT ERROR_MESSAGE() AS ErrorMessage;
END CATCH;

ROLLBACK TRANSACTION;

SELECT
    name AS ObjectName,
    type_desc AS ObjectType
FROM sys.objects
WHERE name IN
(
    'RegisterUser',
    'SearchFreelancersBySkill',
    'CalculateServiceFee',
    'vw_FreelancerProfiles'
)
ORDER BY type_desc, name;

DBCC CHECKDB ('AIFreelanceDB')
WITH NO_INFOMSGS;