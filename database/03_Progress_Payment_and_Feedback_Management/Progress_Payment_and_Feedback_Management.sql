USE AIFreelanceDB;

SELECT DB_NAME() AS CurrentDatabase;

SELECT COUNT(*) AS TotalProjects
FROM dbo.Projects;

SELECT COUNT(*) AS TotalAssignments
FROM dbo.Assignments;
USE AIFreelanceDB;
IF OBJECT_ID('dbo.Project_Progress', 'U') IS NULL
CREATE TABLE dbo.Project_Progress
(
    ProgressID INT IDENTITY(1,1) PRIMARY KEY,

    AssignmentID INT NOT NULL,

    ProgressPercentage INT NOT NULL
        CHECK (ProgressPercentage BETWEEN 0 AND 100),

    ProgressDescription NVARCHAR(1000) NOT NULL,

    UpdatedDate DATETIME2 NOT NULL
        DEFAULT SYSDATETIME(),

    ProgressStatus VARCHAR(20) NOT NULL
        DEFAULT 'Pending'
        CHECK (ProgressStatus IN
        ('Pending', 'In Progress', 'Completed')),

    CONSTRAINT FK_ProjectProgress_Assignment
        FOREIGN KEY (AssignmentID)
        REFERENCES dbo.Assignments(AssignmentID)
);
EXEC sp_help 'dbo.Project_Progress';

SELECT * FROM dbo.Project_Progress;

-- =========================================
-- CREATE PAYMENTS TABLE
-- =========================================
IF OBJECT_ID('dbo.Payments', 'U') IS NULL
CREATE TABLE dbo.Payments
(
    PaymentID INT IDENTITY(1,1) PRIMARY KEY,

    AssignmentID INT NOT NULL,

    Amount DECIMAL(12,2) NOT NULL
        CHECK (Amount > 0),

    PaymentDate DATETIME2 NOT NULL
        DEFAULT SYSDATETIME(),

    PaymentMethod VARCHAR(30) NOT NULL
        CHECK (PaymentMethod IN
        ('Bank Transfer', 'Card', 'Online Payment')),

    PaymentStatus VARCHAR(20) NOT NULL
        DEFAULT 'Pending'
        CHECK (PaymentStatus IN
        ('Pending', 'Completed', 'Failed', 'Refunded')),

    CONSTRAINT FK_Payments_Assignment
        FOREIGN KEY (AssignmentID)
        REFERENCES dbo.Assignments(AssignmentID)
);


-- Verify Payments Table Structure

EXEC sp_help 'dbo.Payments';

-- Display Payments Table

SELECT * FROM dbo.Payments;
-- Verify Existing Tables

SELECT name AS TableName
FROM sys.tables
WHERE name IN ('Project_Progress', 'Payments');

-- Create Reviews Table

IF OBJECT_ID('dbo.Reviews', 'U') IS NULL
CREATE TABLE dbo.Reviews
(
    ReviewID INT IDENTITY(1,1) PRIMARY KEY,

    AssignmentID INT NOT NULL UNIQUE,

    Rating INT NOT NULL
        CHECK (Rating BETWEEN 1 AND 5),

    ReviewComment NVARCHAR(1000),

    ReviewDate DATETIME2 NOT NULL
        DEFAULT SYSDATETIME(),

    CONSTRAINT FK_Reviews_Assignment
        FOREIGN KEY (AssignmentID)
        REFERENCES dbo.Assignments(AssignmentID)
);

-- Verify Reviews Table Structure

EXEC sp_help 'dbo.Reviews';

-- Display Reviews Table

SELECT * FROM dbo.Reviews;

-- Create Complaints Table

IF OBJECT_ID('dbo.Complaints', 'U') IS NULL
CREATE TABLE dbo.Complaints
(
    ComplaintID INT IDENTITY(1,1) PRIMARY KEY,

    UserID INT NOT NULL,

    AssignmentID INT NULL,

    ComplaintTitle NVARCHAR(150) NOT NULL,

    ComplaintDescription NVARCHAR(1000) NOT NULL,

    ComplaintDate DATETIME2 NOT NULL
        DEFAULT SYSDATETIME(),

    ComplaintStatus VARCHAR(20) NOT NULL
        DEFAULT 'Pending'
        CHECK (ComplaintStatus IN
        ('Pending', 'In Progress', 'Resolved', 'Rejected')),

    Resolution NVARCHAR(1000) NULL,

    CONSTRAINT FK_Complaints_User
        FOREIGN KEY (UserID)
        REFERENCES dbo.Users(UserID),

    CONSTRAINT FK_Complaints_Assignment
        FOREIGN KEY (AssignmentID)
        REFERENCES dbo.Assignments(AssignmentID)
);

-- Verify Complaints Table Structure

EXEC sp_help 'dbo.Complaints';

-- Display Complaints Table

SELECT * FROM dbo.Complaints;

-- Create Activity Logs Table

IF OBJECT_ID('dbo.Activity_Logs', 'U') IS NULL
CREATE TABLE dbo.Activity_Logs
(
    LogID INT IDENTITY(1,1) PRIMARY KEY,

    UserID INT NOT NULL,

    ActivityType VARCHAR(50) NOT NULL,

    ActivityDescription NVARCHAR(1000) NOT NULL,

    ActivityDate DATETIME2 NOT NULL
        DEFAULT SYSDATETIME(),

    CONSTRAINT FK_ActivityLogs_User
        FOREIGN KEY (UserID)
        REFERENCES dbo.Users(UserID)
);

-- Verify Activity Logs Table Structure

EXEC sp_help 'dbo.Activity_Logs';

-- Display Activity Logs Table

SELECT * FROM dbo.Activity_Logs;

-- Check Existing Assignments

SELECT *
FROM dbo.Assignments;

-- Check Existing Projects

SELECT ProjectID, ProjectTitle, ProjectStatus
FROM dbo.Projects;

-- Check Existing Users

SELECT UserID, FullName, UserRole
FROM dbo.Users;

-- Insert Project Progress Sample Data

INSERT INTO dbo.Project_Progress
(
    AssignmentID,
    ProgressPercentage,
    ProgressDescription,
    ProgressStatus
)
VALUES
(1, 10, 'Project requirements reviewed', 'In Progress'),
(1, 25, 'Chatbot architecture designed', 'In Progress'),
(1, 40, 'Training dataset prepared', 'In Progress'),
(1, 60, 'Chatbot model developed', 'In Progress'),

(2, 10, 'Medical image requirements reviewed', 'In Progress'),
(2, 30, 'Image preprocessing completed', 'In Progress'),
(2, 50, 'Classification model developed', 'In Progress'),


(3, 10, 'Vehicle detection requirements reviewed', 'In Progress'),
(3, 25, 'Vehicle image dataset prepared', 'In Progress'),
(3, 45, 'Object detection model developed', 'In Progress');

-- Display Project Progress Records

SELECT * FROM dbo.Project_Progress;

-- Verify Total Progress Records

SELECT COUNT(*) AS TotalProgressRecords
FROM dbo.Project_Progress;

-- Insert Payments Sample Data

INSERT INTO dbo.Payments
(
    AssignmentID,
    Amount,
    PaymentMethod,
    PaymentStatus
)
VALUES
(1, 20000.00, 'Online Payment', 'Completed'),
(1, 30000.00, 'Online Payment', 'Completed'),
(1, 25000.00, 'Online Payment', 'Pending'),
(1, 15000.00, 'Online Payment', 'Failed'),

(2, 40000.00, 'Online Payment', 'Completed'),
(2, 35000.00, 'Online Payment', 'Completed'),
(2, 50000.00, 'Online Payment', 'Pending'),

(3, 25000.00, 'Online Payment', 'Completed'),
(3, 45000.00, 'Online Payment', 'Pending'),
(3, 10000.00, 'Online Payment', 'Refunded');

-- Display Payments Records

SELECT * FROM dbo.Payments;

-- Verify Total Payment Records

SELECT COUNT(*) AS TotalPaymentRecords
FROM dbo.Payments;

-- Insert Reviews Sample Data

INSERT INTO dbo.Reviews
(
    AssignmentID,
    Rating,
    ReviewComment
)
VALUES
(1, 5, 'Excellent communication and project progress'),
(2, 4, 'Good technical skills and quality of work'),
(3, 5, 'Professional service and timely progress updates');

-- Display Reviews Records

SELECT * FROM dbo.Reviews;

-- Verify Total Review Records

SELECT COUNT(*) AS TotalReviewRecords
FROM dbo.Reviews;

-- Insert Complaints Sample Data

INSERT INTO dbo.Complaints
(
    UserID,
    AssignmentID,
    ComplaintTitle,
    ComplaintDescription,
    ComplaintStatus
)
VALUES
(3, 1, 'Delayed Response',
 'Freelancer response was delayed', 'Pending'),

(1, 1, 'Requirement Clarification',
 'Additional project requirements are unclear', 'Pending'),

(3, 1, 'Progress Update Delay',
 'Requested an updated progress report', 'Pending'),

(1, 1, 'Payment Delay',
 'Milestone payment is still pending', 'Pending'),

(8, 2, 'Documentation Issue',
 'Technical documentation needs improvement', 'Pending'),

(17, 2, 'Dataset Issue',
 'Additional medical images are required', 'Pending'),

(8, 2, 'Communication Issue',
 'Requested more frequent communication', 'Pending'),

(11, 3, 'Testing Issue',
 'Additional model testing is required', 'Pending'),

(17, 3, 'Requirement Changes',
 'Project requirements need clarification', 'Pending'),

(2, NULL, 'Profile Issue',
 'Unable to update profile information', 'Pending');

-- Display Complaints Records

SELECT * FROM dbo.Complaints;

-- Verify Total Complaint Records

SELECT COUNT(*) AS TotalComplaintRecords
FROM dbo.Complaints;

-- Insert Activity Logs Sample Data

INSERT INTO dbo.Activity_Logs
(
    UserID,
    ActivityType,
    ActivityDescription
)
VALUES
(1, 'Login', 'Freelancer logged into the system'),
(3, 'Project Creation', 'Client created an AI chatbot project'),
(1, 'Proposal Submission', 'Freelancer submitted a project proposal'),
(3, 'Proposal Acceptance', 'Client accepted a freelancer proposal'),
(1, 'Progress Update', 'Freelancer updated project progress'),
(8, 'Payment', 'Client submitted a milestone payment'),
(17, 'Progress Update', 'Freelancer updated medical image project progress'),
(2, 'Complaint Submission', 'Freelancer submitted a profile complaint'),
(4, 'User Management', 'Admin reviewed user account details'),
(5, 'Project Monitoring', 'Manager monitored active projects');

-- Display Activity Logs Records

SELECT * FROM dbo.Activity_Logs;

-- Verify Total Activity Log Records

SELECT COUNT(*) AS TotalActivityLogRecords
FROM dbo.Activity_Logs;
GO
-- Create Payment Summary View

CREATE OR ALTER VIEW dbo.vw_PaymentSummary
AS
SELECT
    a.AssignmentID,
    p.ProjectTitle,
    COUNT(pay.PaymentID) AS TotalPayments,

    SUM(CASE
        WHEN pay.PaymentStatus = 'Completed'
        THEN pay.Amount ELSE 0
    END) AS CompletedAmount,

    SUM(CASE
        WHEN pay.PaymentStatus = 'Pending'
        THEN pay.Amount ELSE 0
    END) AS PendingAmount,

    SUM(CASE
        WHEN pay.PaymentStatus = 'Failed'
        THEN pay.Amount ELSE 0
    END) AS FailedAmount,

    SUM(CASE
        WHEN pay.PaymentStatus = 'Refunded'
        THEN pay.Amount ELSE 0
    END) AS RefundedAmount

FROM dbo.Assignments a
INNER JOIN dbo.Projects p
    ON a.ProjectID = p.ProjectID
LEFT JOIN dbo.Payments pay
    ON a.AssignmentID = pay.AssignmentID

GROUP BY
    a.AssignmentID,
    p.ProjectTitle;
    GO

-- Display Payment Summary View

SELECT *
FROM dbo.vw_PaymentSummary
ORDER BY AssignmentID;

GO

-- Create Average Freelancer Rating Function

CREATE OR ALTER FUNCTION dbo.fn_AverageFreelancerRating
(
    @FreelancerID INT
)
RETURNS DECIMAL(5,2)
AS
BEGIN
    DECLARE @AverageRating DECIMAL(5,2);

    SELECT @AverageRating =
        AVG(CAST(r.Rating AS DECIMAL(5,2)))
    FROM dbo.Reviews r
    INNER JOIN dbo.Assignments a
        ON r.AssignmentID = a.AssignmentID
    WHERE a.FreelancerID = @FreelancerID;

    RETURN @AverageRating;
END;

GO

-- Display Freelancer Average Ratings

SELECT
    f.FreelancerID,
    u.FullName,
    dbo.fn_AverageFreelancerRating(f.FreelancerID)
        AS AverageRating
FROM dbo.Freelancers f
INNER JOIN dbo.Users u
    ON f.UserID = u.UserID
ORDER BY f.FreelancerID;

GO

-- Create Freelancer Revenue Stored Procedure

CREATE OR ALTER PROCEDURE dbo.sp_FreelancerRevenue
AS
BEGIN
    SET NOCOUNT ON;

    SELECT
        f.FreelancerID,
        u.FullName,
        COUNT(DISTINCT a.AssignmentID)
            AS TotalAssignments,

        COALESCE(SUM(CASE
            WHEN p.PaymentStatus = 'Completed'
            THEN p.Amount ELSE 0
        END), 0) AS TotalRevenue

    FROM dbo.Freelancers f

    INNER JOIN dbo.Users u
        ON f.UserID = u.UserID

    LEFT JOIN dbo.Assignments a
        ON f.FreelancerID = a.FreelancerID

    LEFT JOIN dbo.Payments p
        ON a.AssignmentID = p.AssignmentID

    GROUP BY
        f.FreelancerID,
        u.FullName

    ORDER BY TotalRevenue DESC;
END;

GO

-- Execute Freelancer Revenue Stored Procedure

EXEC dbo.sp_FreelancerRevenue;

GO

-- Create Payment Status Change Trigger

CREATE OR ALTER TRIGGER dbo.trg_PaymentStatusUpdate
ON dbo.Payments
AFTER UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    INSERT INTO dbo.Activity_Logs
    (
        UserID,
        ActivityType,
        ActivityDescription
    )
    SELECT
        f.UserID,
        'Payment Status Update',
        CONCAT(
            'Payment ID ', i.PaymentID,
            ' status changed from ',
            d.PaymentStatus,
            ' to ',
            i.PaymentStatus
        )
    FROM inserted i
    INNER JOIN deleted d
        ON i.PaymentID = d.PaymentID
    INNER JOIN dbo.Assignments a
        ON i.AssignmentID = a.AssignmentID
    INNER JOIN dbo.Freelancers f
        ON a.FreelancerID = f.FreelancerID
    WHERE i.PaymentStatus <> d.PaymentStatus;
END;

GO

-- Verify Payment Status Trigger

SELECT
    name AS TriggerName,
    is_disabled AS IsDisabled
FROM sys.triggers
WHERE object_id =
    OBJECT_ID('dbo.trg_PaymentStatusUpdate');

    -- Test Payment Status Trigger

BEGIN TRANSACTION;

UPDATE dbo.Payments
SET PaymentStatus = 'Completed'
WHERE PaymentID = 3;

-- Verify Updated Payment

SELECT *
FROM dbo.Payments
WHERE PaymentID = 3;

-- Verify Automatically Generated Activity Log

SELECT TOP 1 *
FROM dbo.Activity_Logs
WHERE ActivityType = 'Payment Status Update'
ORDER BY LogID DESC;

-- Restore Original Data

ROLLBACK TRANSACTION;

-- Verify Original Payment Status

SELECT PaymentID, Amount, PaymentStatus
FROM dbo.Payments
WHERE PaymentID = 3;

-- Verify Activity Log Records

SELECT COUNT(*) AS TotalActivityLogRecords
FROM dbo.Activity_Logs;

-- Verify Test Activity Log Rollback

SELECT *
FROM dbo.Activity_Logs
WHERE LogID = 11;

-- Verify Member 03 Table Record Counts

SELECT 'Project_Progress' AS TableName,
       COUNT(*) AS TotalRecords
FROM dbo.Project_Progress

UNION ALL

SELECT 'Payments', COUNT(*)
FROM dbo.Payments

UNION ALL

SELECT 'Reviews', COUNT(*)
FROM dbo.Reviews

UNION ALL

SELECT 'Complaints', COUNT(*)
FROM dbo.Complaints

UNION ALL

SELECT 'Activity_Logs', COUNT(*)
FROM dbo.Activity_Logs;

-- Verify Member 03 SQL Objects

SELECT
    name AS ObjectName,
    type_desc AS ObjectType
FROM sys.objects
WHERE name IN
(
    'vw_PaymentSummary',
    'fn_AverageFreelancerRating',
    'sp_FreelancerRevenue',
    'trg_PaymentStatusUpdate'
)
ORDER BY type_desc;

-- Verify Member 03 Database Integrity

DBCC CHECKCONSTRAINTS ('dbo.Project_Progress');

DBCC CHECKCONSTRAINTS ('dbo.Payments');

DBCC CHECKCONSTRAINTS ('dbo.Reviews');

DBCC CHECKCONSTRAINTS ('dbo.Complaints');

DBCC CHECKCONSTRAINTS ('dbo.Activity_Logs');
