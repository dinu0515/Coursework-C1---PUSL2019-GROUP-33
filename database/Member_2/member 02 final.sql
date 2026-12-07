USE AIFreelanceDB;
GO
--Projects
IF OBJECT_ID(N'dbo.Projects', N'U') IS NULL
BEGIN
CREATE TABLE dbo.Projects (
    ProjectID INT IDENTITY(1,1) PRIMARY KEY,
    ClientID INT NOT NULL,
    ProjectTitle NVARCHAR(150) NOT NULL,
    ProjectDescription NVARCHAR(MAX),
    Budget DECIMAL(10,2) NOT NULL,
    ProjectStatus NVARCHAR(30) DEFAULT 'Open',
    CreatedDate DATETIME2 DEFAULT SYSDATETIME(),
    Deadline DATE,

    FOREIGN KEY (ClientID)
        REFERENCES dbo.Clients(ClientID)
);
END;

--Project Requirements
IF OBJECT_ID(N'dbo.Project_Requirements', N'U') IS NULL
BEGIN
CREATE TABLE dbo.Project_Requirements (
    RequirementID INT IDENTITY(1,1) PRIMARY KEY,
    ProjectID INT NOT NULL,
    SkillID INT NOT NULL,
    RequiredLevel NVARCHAR(30),

    FOREIGN KEY (ProjectID)
        REFERENCES dbo.Projects(ProjectID),

    FOREIGN KEY (SkillID)
        REFERENCES dbo.AI_Skills(SkillID)
);
END;
GO

--Proposals
IF OBJECT_ID(N'dbo.Proposals', N'U') IS NULL
BEGIN
CREATE TABLE dbo.Proposals (
    ProposalID INT IDENTITY(1,1) PRIMARY KEY,
    ProjectID INT NOT NULL,
    FreelancerID INT NOT NULL,
    ProposalDescription NVARCHAR(MAX),
    ProposedBudget DECIMAL(10,2) NOT NULL,
    EstimatedDuration INT,
    ProposalStatus NVARCHAR(30) DEFAULT 'Pending',
    SubmittedDate DATETIME2 DEFAULT SYSDATETIME(),

    FOREIGN KEY (ProjectID)
        REFERENCES dbo.Projects(ProjectID),

    FOREIGN KEY (FreelancerID)
        REFERENCES dbo.Freelancers(FreelancerID)
);
END;
GO

---Assignments
IF OBJECT_ID(N'dbo.Assignments', N'U') IS NULL
BEGIN
CREATE TABLE dbo.Assignments (
    AssignmentID INT IDENTITY(1,1) PRIMARY KEY,
    ProjectID INT NOT NULL,
    FreelancerID INT NOT NULL,
    ProposalID INT NOT NULL,
    StartDate DATE,
    DueDate DATE,
    AssignmentStatus NVARCHAR(30) DEFAULT 'Active',

    FOREIGN KEY (ProjectID)
        REFERENCES dbo.Projects(ProjectID),

    FOREIGN KEY (FreelancerID)
        REFERENCES dbo.Freelancers(FreelancerID),

    FOREIGN KEY (ProposalID)
        REFERENCES dbo.Proposals(ProposalID)
);
END;
GO

SELECT
    TABLE_SCHEMA,
    TABLE_NAME
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA = 'dbo'
  AND TABLE_TYPE = 'BASE TABLE'
  AND TABLE_NAME IN (
      'Projects',
      'Project_Requirements',
      'Proposals',
      'Assignments'
  )
ORDER BY TABLE_NAME;

USE AIFreelanceDB;
GO

-- Existing Clients
SELECT ClientID, UserID, OrganizationName
FROM dbo.Clients
ORDER BY ClientID;

-- Existing Freelancers
SELECT
    F.FreelancerID,
    F.UserID,
    U.FullName,
    F.ProfessionalTitle
FROM dbo.Freelancers F
INNER JOIN dbo.Users U
    ON F.UserID = U.UserID
ORDER BY F.FreelancerID;

-- Existing AI Skills
SELECT SkillID, SkillName
FROM dbo.AI_Skills
ORDER BY SkillID;
GO


USE AIFreelanceDB;
GO

SELECT 'Projects' AS TableName, COUNT(*) AS TotalRows
FROM dbo.Projects
UNION ALL
SELECT 'Project_Requirements', COUNT(*)
FROM dbo.Project_Requirements
UNION ALL
SELECT 'Proposals', COUNT(*)
FROM dbo.Proposals
UNION ALL
SELECT 'Assignments', COUNT(*)
FROM dbo.Assignments;
GO


USE AIFreelanceDB;
GO
--INSERT PROJECTS (8 records)
    INSERT INTO dbo.Projects
    (
        ClientID,
        ProjectTitle,
        ProjectDescription,
        Budget,
        ProjectStatus,
        Deadline
    )
    SELECT
        V.ClientID,
        V.ProjectTitle,
        V.ProjectDescription,
        V.Budget,
        V.ProjectStatus,
        V.Deadline
    FROM
    (VALUES
        (1, N'AI Customer Support Chatbot',
         N'Develop an AI chatbot for customer support.',
         250000.00, N'In Progress', '2027-01-20'),
        (2, N'Retail Sales Forecasting',
         N'Build a machine learning model to forecast sales.',
         180000.00, N'Open', '2027-02-10'),
        (3, N'Student Performance Prediction',
         N'Predict student performance using educational data.',
         220000.00, N'Open', '2027-02-15'),
        (4, N'Medical Image Classification',
         N'Create an AI model to classify medical images.',
         350000.00, N'In Progress', '2027-03-01'),
        (5, N'Environmental Data Dashboard',
         N'Analyze environmental data and create a dashboard.',
         160000.00, N'Open', '2027-02-25'),
        (6, N'Fraud Detection Model',
         N'Develop a machine learning fraud detection system.',
         400000.00, N'Open', '2027-03-15'),
        (7, N'Vehicle Detection System',
         N'Build a computer vision vehicle detection system.',
         300000.00, N'In Progress', '2027-03-20'),
        (8, N'Cloud AI Recommendation Engine',
         N'Develop an AI recommendation engine for cloud services.',
         280000.00, N'Open', '2027-04-01')
    ) AS V
    (
        ClientID,
        ProjectTitle,
        ProjectDescription,
        Budget,
        ProjectStatus,
        Deadline
    )
    INNER JOIN dbo.Clients C
        ON C.ClientID = V.ClientID
    WHERE NOT EXISTS
    (
        SELECT 1 FROM dbo.Projects Existing
        WHERE Existing.ProjectTitle = V.ProjectTitle
    );

USE AIFreelanceDB;
GO

SELECT *
FROM dbo.Projects
ORDER BY ProjectID;
GO

    -- INSERT PROJECT REQUIREMENTS (16 records)
    
USE AIFreelanceDB;
GO

INSERT INTO dbo.Project_Requirements
(
    ProjectID,
    SkillID,
    RequiredLevel
)
SELECT
    P.ProjectID,
    S.SkillID,
    V.RequiredLevel
FROM
(VALUES
    (N'AI Customer Support Chatbot',
     N'Natural Language Processing', N'Advanced'),

    (N'AI Customer Support Chatbot',
     N'Python Programming', N'Advanced'),

    (N'Retail Sales Forecasting',
     N'Machine Learning', N'Advanced'),

    (N'Retail Sales Forecasting',
     N'Data Analytics', N'Intermediate'),

    (N'Student Performance Prediction',
     N'Machine Learning', N'Advanced'),

    (N'Student Performance Prediction',
     N'Python Programming', N'Intermediate'),

    (N'Medical Image Classification',
     N'Computer Vision', N'Expert'),

    (N'Medical Image Classification',
     N'Deep Learning', N'Advanced'),

    (N'Environmental Data Dashboard',
     N'Data Analytics', N'Advanced'),

    (N'Environmental Data Dashboard',
     N'Python Programming', N'Intermediate'),

    (N'Fraud Detection Model',
     N'Machine Learning', N'Expert'),

    (N'Fraud Detection Model',
     N'Python Programming', N'Advanced'),

    (N'Vehicle Detection System',
     N'Computer Vision', N'Expert'),

    (N'Vehicle Detection System',
     N'Deep Learning', N'Advanced'),

    (N'Cloud AI Recommendation Engine',
     N'Generative AI', N'Advanced'),

    (N'Cloud AI Recommendation Engine',
     N'Prompt Engineering', N'Intermediate')
) AS V(ProjectTitle, SkillName, RequiredLevel)
INNER JOIN dbo.Projects P
    ON P.ProjectTitle = V.ProjectTitle
INNER JOIN dbo.AI_Skills S
    ON S.SkillName = V.SkillName
WHERE NOT EXISTS
(
    SELECT 1
    FROM dbo.Project_Requirements Existing
    WHERE Existing.ProjectID = P.ProjectID
      AND Existing.SkillID = S.SkillID
      AND Existing.RequiredLevel = V.RequiredLevel
);
GO

SELECT COUNT(*) AS TotalRequirements
FROM dbo.Project_Requirements;
GO


USE AIFreelanceDB;
GO

SELECT
    PR.RequirementID,
    P.ProjectTitle,
    S.SkillName,
    PR.RequiredLevel
FROM dbo.Project_Requirements PR
INNER JOIN dbo.Projects P
    ON PR.ProjectID = P.ProjectID
INNER JOIN dbo.AI_Skills S
    ON PR.SkillID = S.SkillID
ORDER BY PR.RequirementID;
GO


-- INSERT PROPOSALS (8 records)
INSERT INTO dbo.Proposals
    (
        ProjectID,
        FreelancerID,
        ProposalDescription,
        ProposedBudget,
        EstimatedDuration,
        ProposalStatus
    )
    SELECT
        P.ProjectID,
        V.FreelancerID,
        V.ProposalDescription,
        V.ProposedBudget,
        V.EstimatedDuration,
        V.ProposalStatus
FROM
(VALUES
        (N'AI Customer Support Chatbot', 1,
         N'I can develop an NLP chatbot using Python.',
         230000.00, 20, N'Accepted'),

        (N'Retail Sales Forecasting', 2,
         N'I can build a sales forecasting model.',
         170000.00, 15, N'Pending'),

        (N'Student Performance Prediction', 3,
         N'I can create a student performance prediction model.',
         200000.00, 18, N'Pending'),

        (N'Medical Image Classification', 5,
         N'I can develop a medical image classification model.',
         330000.00, 30, N'Accepted'),

        (N'Environmental Data Dashboard', 6,
         N'I can analyze environmental data and build dashboards.',
         150000.00, 14, N'Pending'),

        (N'Fraud Detection Model', 7,
         N'I can develop a fraud detection solution.',
         380000.00, 35, N'Pending'),

        (N'Vehicle Detection System', 5,
         N'I can build a vehicle detection system using computer vision.',
         280000.00, 25, N'Accepted'),

        (N'Cloud AI Recommendation Engine', 8,
         N'I can develop an AI recommendation engine.',
         260000.00, 28, N'Pending')
    ) AS V
    (
        ProjectTitle,
        FreelancerID,
        ProposalDescription,
        ProposedBudget,
        EstimatedDuration,
        ProposalStatus
    )
    INNER JOIN dbo.Projects P
        ON P.ProjectTitle = V.ProjectTitle
    INNER JOIN dbo.Freelancers F
        ON F.FreelancerID = V.FreelancerID
    WHERE NOT EXISTS
    (
        SELECT 1
        FROM dbo.Proposals Existing
        WHERE Existing.ProjectID = P.ProjectID
          AND Existing.FreelancerID = V.FreelancerID
          AND Existing.ProposalDescription = V.ProposalDescription
    );

SELECT * FROM dbo.Proposals
ORDER BY ProposalID;

    -- 4. INSERT ASSIGNMENTS FOR ACCEPTED PROPOSALS
    INSERT INTO dbo.Assignments
    (
        ProjectID,
        FreelancerID,
        ProposalID,
        StartDate,
        DueDate,
        AssignmentStatus
    )
    SELECT
        P.ProjectID,
        PR.FreelancerID,
        PR.ProposalID,
        CAST(GETDATE() AS DATE),
        P.Deadline,
        N'Active'
    FROM dbo.Proposals PR
    INNER JOIN dbo.Projects P
        ON P.ProjectID = PR.ProjectID
    WHERE PR.ProposalStatus = N'Accepted'
      AND P.ProjectTitle IN
      (
          N'AI Customer Support Chatbot',
          N'Medical Image Classification',
          N'Vehicle Detection System'
      )
      AND NOT EXISTS
      (
          SELECT 1
          FROM dbo.Assignments Existing
          WHERE Existing.ProposalID = PR.ProposalID
      );

      
USE AIFreelanceDB;
GO

SELECT *
FROM dbo.Assignments
ORDER BY AssignmentID;
GO


PRINT 'Sample data inserted successfully.';
GO

------------------------ verify table insert data
USE AIFreelanceDB;
GO

SELECT
    'Projects' AS TableName,
    COUNT(*) AS TotalRows
FROM dbo.Projects

UNION ALL

SELECT
    'Project_Requirements',
    COUNT(*)
FROM dbo.Project_Requirements

UNION ALL

SELECT
    'Proposals',
    COUNT(*)
FROM dbo.Proposals

UNION ALL

SELECT
    'Assignments',
    COUNT(*)
FROM dbo.Assignments;
GO

----------------------Projects, Proposals, Assignments, Clients, Freelancers JOIN query
USE AIFreelanceDB;
GO

SELECT
    P.ProjectID,
    P.ProjectTitle,
    C.OrganizationName,
    P.Budget,
    P.ProjectStatus,
    PR.ProposalID,
    U.FullName AS FreelancerName,
    PR.ProposalStatus,
    A.AssignmentID,
    A.AssignmentStatus
FROM dbo.Projects P
INNER JOIN dbo.Clients C
    ON P.ClientID = C.ClientID
LEFT JOIN dbo.Proposals PR
    ON P.ProjectID = PR.ProjectID
LEFT JOIN dbo.Freelancers F
    ON PR.FreelancerID = F.FreelancerID
LEFT JOIN dbo.Users U
    ON F.UserID = U.UserID
LEFT JOIN dbo.Assignments A
    ON PR.ProposalID = A.ProposalID
ORDER BY P.ProjectID;
GO

----------------GROUP BY queries

USE AIFreelanceDB;
GO

SELECT
    ProjectStatus,
    COUNT(*) AS TotalProjects,
    SUM(Budget) AS TotalBudget,
    AVG(Budget) AS AverageBudget
FROM dbo.Projects
GROUP BY ProjectStatus;
GO

-----------Proposals GROUP BY

USE AIFreelanceDB;
GO

SELECT
    ProposalStatus,
    COUNT(*) AS TotalProposals,
    AVG(ProposedBudget) AS AverageProposedBudget
FROM dbo.Proposals
GROUP BY ProposalStatus;
GO
----------------Subquery: Average budget ekata wada wadi projects

USE AIFreelanceDB;
GO

SELECT
    ProjectID,
    ProjectTitle,
    Budget
FROM dbo.Projects
WHERE Budget >
(
    SELECT AVG(Budget)
    FROM dbo.Projects
);
GO

---------EXISTS query
USE AIFreelanceDB;
GO

SELECT
    P.ProjectID,
    P.ProjectTitle,
    P.Budget,
    P.ProjectStatus
FROM dbo.Projects P
WHERE EXISTS
(
    SELECT 1
    FROM dbo.Proposals PR
    WHERE PR.ProjectID = P.ProjectID
);
GO

-------------CTE query
USE AIFreelanceDB;
GO

WITH ProjectProposalCount AS
(
    SELECT
        ProjectID,
        COUNT(*) AS TotalProposals
    FROM dbo.Proposals
    GROUP BY ProjectID
)
SELECT
    P.ProjectID,
    P.ProjectTitle,
    PPC.TotalProposals
FROM dbo.Projects P
INNER JOIN ProjectProposalCount PPC
    ON P.ProjectID = PPC.ProjectID
ORDER BY P.ProjectID;
GO

-------Create View

USE AIFreelanceDB;
GO

CREATE OR ALTER VIEW dbo.vw_ProjectSummary
AS
SELECT
    P.ProjectID,
    P.ProjectTitle,
    C.OrganizationName,
    P.Budget,
    P.ProjectStatus,
    COUNT(PR.ProposalID) AS TotalProposals
FROM dbo.Projects P
INNER JOIN dbo.Clients C
    ON P.ClientID = C.ClientID
LEFT JOIN dbo.Proposals PR
    ON P.ProjectID = PR.ProjectID
GROUP BY
    P.ProjectID,
    P.ProjectTitle,
    C.OrganizationName,
    P.Budget,
    P.ProjectStatus;
GO

-------------------View_ProjectSummary_Result
USE AIFreelanceDB;
GO

SELECT *
FROM dbo.vw_ProjectSummary
ORDER BY ProjectID;
GO

----------------Create_Function_ProjectProposalCount

USE AIFreelanceDB;
GO

CREATE OR ALTER FUNCTION dbo.fn_GetProjectProposalCount
(
    @ProjectID INT
)
RETURNS INT
AS
BEGIN
    DECLARE @ProposalCount INT;

    SELECT @ProposalCount = COUNT(*)
    FROM dbo.Proposals
    WHERE ProjectID = @ProjectID;

    RETURN ISNULL(@ProposalCount, 0);
END;
GO

---------------------Function_ProjectProposalCount_Result
SELECT
    ProjectID,
    ProjectTitle,
    dbo.fn_GetProjectProposalCount(ProjectID) AS TotalProposals
FROM dbo.Projects
ORDER BY ProjectID;
GO

------------storedprocedure_GetProjectDetails_
USE AIFreelanceDB;
GO
CREATE OR ALTER PROCEDURE dbo.sp_GetProjectDetails
    @ProjectID INT
AS
BEGIN
    SELECT
        ProjectID,
        ProjectTitle,
        ProjectDescription,
        Budget,
        ProjectStatus,
        Deadline
    FROM dbo.Projects
    WHERE ProjectID = @ProjectID;
END;
GO
USE AIFreelanceDB;
GO

EXEC dbo.sp_GetProjectDetails @ProjectID = 1;
GO
------------storedprocedure_GetProjectProposals_Test

USE AIFreelanceDB;
GO

CREATE OR ALTER PROCEDURE dbo.sp_GetProjectProposals
    @ProjectID INT
AS
BEGIN
    SELECT
        PR.ProposalID,
        PR.ProjectID,
        PR.FreelancerID,
        PR.ProposalDescription,
        PR.ProposedBudget,
        PR.EstimatedDuration,
        PR.ProposalStatus,
        PR.SubmittedDate
    FROM dbo.Proposals PR
    WHERE PR.ProjectID = @ProjectID;
END;
GO
----------check
USE AIFreelanceDB;
GO

EXEC dbo.sp_GetProjectProposals @ProjectID = 1;
GO

---------------Create Trigger

USE AIFreelanceDB;
GO

CREATE OR ALTER TRIGGER dbo.trg_ProposalAccepted_CreateAssignment
ON dbo.Proposals
AFTER INSERT, UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    -- Create an assignment when a proposal becomes Accepted
    INSERT INTO dbo.Assignments
    (
        ProjectID,
        FreelancerID,
        ProposalID,
        StartDate,
        DueDate,
        AssignmentStatus
    )
    SELECT
        I.ProjectID,
        I.FreelancerID,
        I.ProposalID,
        CONVERT(DATE, GETDATE()),
        DATEADD(
            DAY,
            ISNULL(I.EstimatedDuration, 7),
            CONVERT(DATE, GETDATE())
        ),
        'Active'
    FROM inserted I
    LEFT JOIN deleted D
        ON I.ProposalID = D.ProposalID
    WHERE I.ProposalStatus = 'Accepted'
      AND ISNULL(D.ProposalStatus, '') <> 'Accepted'
      AND NOT EXISTS
      (
          SELECT 1
          FROM dbo.Assignments A
          WHERE A.ProposalID = I.ProposalID
      );

    -- Update project status
    UPDATE P
    SET P.ProjectStatus = 'In Progress'
    FROM dbo.Projects P
    INNER JOIN inserted I
        ON P.ProjectID = I.ProjectID
    WHERE I.ProposalStatus = 'Accepted';
END;
GO

USE AIFreelanceDB;
GO
---------Test Trigger
SELECT
    ProposalID,
    ProjectID,
    ProposalStatus
FROM dbo.Proposals
WHERE ProposalStatus = 'Pending';
GO

IF EXISTS (SELECT 1 FROM dbo.Proposals WHERE ProposalID = 2 AND ProposalStatus = 'Pending')
BEGIN
    BEGIN TRANSACTION;
    UPDATE dbo.Proposals
    SET ProposalStatus = 'Accepted'
    WHERE ProposalID = 2;

    SELECT * FROM dbo.Assignments WHERE ProposalID = 2;
    ROLLBACK TRANSACTION;
END;
GO

SELECT *
FROM dbo.Assignments
ORDER BY AssignmentID;
GO

-----------CREATE INDEX
IF NOT EXISTS
(
    SELECT 1 FROM sys.indexes
    WHERE name = N'IX_Proposals_ProjectID'
      AND object_id = OBJECT_ID(N'dbo.Proposals')
)
CREATE NONCLUSTERED INDEX IX_Proposals_ProjectID
ON dbo.Proposals(ProjectID);
-----CHECK INDEX
EXEC sp_helpindex 'dbo.Proposals';
GO

--------CRUD Insert
USE AIFreelanceDB;
GO

IF NOT EXISTS
(
    SELECT 1 FROM dbo.Projects
    WHERE ProjectTitle = 'CRUD Test Project'
)
INSERT INTO dbo.Projects
    (ClientID, ProjectTitle, ProjectDescription, Budget,
     ProjectStatus, CreatedDate, Deadline)
VALUES
    (1, 'CRUD Test Project', 'Temporary project for CRUD testing',
     1000, 'Open', GETDATE(), DATEADD(DAY, 14, GETDATE()));
GO

SELECT *
FROM dbo.Projects
WHERE ProjectTitle = 'CRUD Test Project';
GO

SELECT ClientID FROM dbo.Clients;

--------- CRUD UPDATE
USE AIFreelanceDB;
GO

UPDATE dbo.Projects
SET ProjectDescription = 'Updated description for CRUD testing',
    Budget = 1500
WHERE ProjectTitle = 'CRUD Test Project';
GO

SELECT *
FROM dbo.Projects
WHERE ProjectTitle = 'CRUD Test Project';
GO
---------CRUD DELETE
USE AIFreelanceDB;
GO

DELETE FROM dbo.Projects
WHERE ProjectTitle = 'CRUD Test Project';
GO

SELECT *
FROM dbo.Projects
WHERE ProjectTitle = 'CRUD Test Project';
GO

-----Trigger verification
USE AIFreelanceDB;
GO

SELECT ProposalID, ProjectID, ProposalStatus
FROM dbo.Proposals
WHERE ProposalStatus = 'Pending';
GO

USE AIFreelanceDB;
GO

IF EXISTS (SELECT 1 FROM dbo.Proposals WHERE ProposalID = 3 AND ProposalStatus = 'Pending')
BEGIN
    BEGIN TRANSACTION;
    UPDATE dbo.Proposals
    SET ProposalStatus = 'Accepted'
    WHERE ProposalID = 3;

    SELECT * FROM dbo.Assignments WHERE ProposalID = 3;
    ROLLBACK TRANSACTION;
END;
GO

SELECT *
FROM dbo.Assignments
WHERE ProposalID = 3;
GO

USE AIFreelanceDB;
GO

EXEC sp_helpindex 'dbo.Proposals';
GO
--------Final Table Count
USE AIFreelanceDB;
GO

SELECT 'Projects' AS TableName, COUNT(*) AS TotalRows FROM dbo.Projects
UNION ALL
SELECT 'Project_Requirements', COUNT(*) FROM dbo.Project_Requirements
UNION ALL
SELECT 'Proposals', COUNT(*) FROM dbo.Proposals
UNION ALL
SELECT 'Assignments', COUNT(*) FROM dbo.Assignments;
GO

------------------------------------------------------------
USE AIFreelanceDB;
GO

---------------------------Stored Procedure: Project Creation
CREATE OR ALTER PROCEDURE dbo.sp_CreateProject
    @ClientID INT,
    @ProjectTitle NVARCHAR(150),
    @ProjectDescription NVARCHAR(MAX) = NULL,
    @Budget DECIMAL(10,2),
    @Deadline DATE = NULL
AS
BEGIN
    SET NOCOUNT ON;

    IF @Budget < 0
        THROW 50001, 'Budget cannot be negative.', 1;

    INSERT INTO dbo.Projects
    (
        ClientID,
        ProjectTitle,
        ProjectDescription,
        Budget,
        ProjectStatus,
        Deadline
    )
    VALUES
    (
        @ClientID,
        @ProjectTitle,
        @ProjectDescription,
        @Budget,
        'Open',
        @Deadline
    );

    SELECT CAST(SCOPE_IDENTITY() AS INT) AS NewProjectID;
END;
GO

---------------Stored Procedure: Proposal Acceptance 
CREATE OR ALTER PROCEDURE dbo.sp_AcceptProposal
    @ProposalID INT
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE dbo.Proposals
    SET ProposalStatus = 'Accepted'
    WHERE ProposalID = @ProposalID
      AND ProposalStatus = 'Pending';

    IF @@ROWCOUNT = 0
        THROW 50002,
              'Proposal was not found or is not Pending.',
              1;

    SELECT
        ProposalID,
        ProjectID,
        FreelancerID,
        ProposalStatus
    FROM dbo.Proposals
    WHERE ProposalID = @ProposalID;
END;
GO
----------------View: Project Assignment Details
CREATE OR ALTER VIEW dbo.vw_ProjectAssignmentDetails
AS
SELECT
    P.ProjectID,
    P.ProjectTitle,
    C.OrganizationName,
    P.ProjectStatus,
    A.AssignmentID,
    A.FreelancerID,
    U.FullName AS FreelancerName,
    A.ProposalID,
    PR.ProposalStatus,
    A.StartDate,
    A.DueDate,
    A.AssignmentStatus
FROM dbo.Projects AS P
INNER JOIN dbo.Clients AS C
    ON P.ClientID = C.ClientID
INNER JOIN dbo.Assignments AS A
    ON P.ProjectID = A.ProjectID
INNER JOIN dbo.Freelancers AS F
    ON A.FreelancerID = F.FreelancerID
INNER JOIN dbo.Users AS U
    ON F.UserID = U.UserID
INNER JOIN dbo.Proposals AS PR
    ON A.ProposalID = PR.ProposalID;
GO

---------------Trigger: Update Project Status after Assignment 
CREATE OR ALTER TRIGGER dbo.trg_Assignment_UpdateProjectStatus
ON dbo.Assignments
AFTER INSERT, UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE P
    SET P.ProjectStatus = 'In Progress'
    FROM dbo.Projects AS P
    INNER JOIN
    (
        SELECT DISTINCT ProjectID
        FROM inserted
        WHERE AssignmentStatus IN ('Active', 'In Progress')
    ) AS I
        ON P.ProjectID = I.ProjectID;
END;
GO


-----------Verify the objects 
SELECT
    OBJECT_ID('dbo.sp_CreateProject', 'P')
        AS ProjectCreationProcedure;

SELECT
    OBJECT_ID('dbo.sp_AcceptProposal', 'P')
        AS ProposalAcceptanceProcedure;

SELECT
    OBJECT_ID('dbo.vw_ProjectAssignmentDetails', 'V')
        AS ProjectAssignmentDetailsView;

SELECT
    OBJECT_ID('dbo.trg_Assignment_UpdateProjectStatus', 'TR')
        AS AssignmentStatusTrigger;
GO

------------View result
SELECT TOP (10) *
FROM dbo.vw_ProjectAssignmentDetails
ORDER BY ProjectID, AssignmentID;
GO

-------------project creation procedure
USE AIFreelanceDB;
GO

CREATE OR ALTER PROCEDURE dbo.sp_CreateProject
    @ClientID INT,
    @ProjectTitle NVARCHAR(150),
    @ProjectDescription NVARCHAR(MAX),
    @Budget DECIMAL(10,2),
    @Deadline DATE
AS
BEGIN
    SET NOCOUNT ON;

    INSERT INTO dbo.Projects
    (
        ClientID,
        ProjectTitle,
        ProjectDescription,
        Budget,
        ProjectStatus,
        Deadline
    )
    VALUES
    (
        @ClientID,
        @ProjectTitle,
        @ProjectDescription,
        @Budget,
        'Open',
        @Deadline
    );

    SELECT CAST(SCOPE_IDENTITY() AS INT) AS NewProjectID;
END;
GO

------------Proposal Acceptance Stored Procedure

USE AIFreelanceDB;
GO

CREATE OR ALTER PROCEDURE dbo.sp_AcceptProposal
    @ProposalID INT
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE dbo.Proposals
    SET ProposalStatus = 'Accepted'
    WHERE ProposalID = @ProposalID
      AND ProposalStatus = 'Pending';

    IF @@ROWCOUNT = 0
        THROW 50002, 'Proposal not found or is not Pending.', 1;

    SELECT 'Proposal accepted successfully.' AS Result;
END;
GO

----------project assignment details view

USE AIFreelanceDB;
GO

CREATE OR ALTER VIEW dbo.vw_ProjectAssignmentDetails
AS
SELECT
    p.ProjectID,
    p.ProjectTitle,
    c.OrganizationName,
    a.AssignmentID,
    a.AssignmentStatus,
    a.StartDate,
    a.DueDate,
    f.FreelancerID,
    u.FullName AS FreelancerName,
    pr.ProposalID,
    pr.ProposedBudget
FROM dbo.Projects AS p
INNER JOIN dbo.Clients AS c
    ON p.ClientID = c.ClientID
INNER JOIN dbo.Assignments AS a
    ON p.ProjectID = a.ProjectID
INNER JOIN dbo.Freelancers AS f
    ON a.FreelancerID = f.FreelancerID
INNER JOIN dbo.Users AS u
    ON f.UserID = u.UserID
LEFT JOIN dbo.Proposals AS pr
    ON a.ProposalID = pr.ProposalID;
GO


USE AIFreelanceDB;
GO

SELECT *
FROM dbo.vw_ProjectAssignmentDetails;
GO

-----------Project Creation Procedure

USE AIFreelanceDB;
GO

BEGIN TRANSACTION;
EXEC dbo.sp_CreateProject
    @ClientID = 1,
    @ProjectTitle = 'Procedure Test Project',
    @ProjectDescription = 'Testing project creation stored procedure',
    @Budget = 500.00,
    @Deadline = '2027-01-30';
ROLLBACK TRANSACTION;
GO

---------------Proposal Acceptance Procedure test

USE AIFreelanceDB;
GO

SELECT ProposalID, ProjectID, FreelancerID, ProposalStatus
FROM dbo.Proposals
WHERE ProposalStatus = 'Pending';
GO

--------------Assignment Status Trigger create

USE AIFreelanceDB;
GO

CREATE OR ALTER TRIGGER dbo.trg_Assignment_UpdateProjectStatus
ON dbo.Assignments
AFTER INSERT, UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE p
    SET ProjectStatus = 'In Progress'
    FROM dbo.Projects AS p
    INNER JOIN inserted AS i
        ON p.ProjectID = i.ProjectID
    WHERE i.AssignmentStatus IN ('Active', 'In Progress');
END;
GO
------------test trigger

USE AIFreelanceDB;
GO

SELECT TOP 5
    AssignmentID,
    ProjectID,
    AssignmentStatus
FROM dbo.Assignments;
GO

-----assignment trigger test

USE AIFreelanceDB;
GO

SELECT TOP 5
    AssignmentID,
    ProjectID,
    AssignmentStatus
FROM dbo.Assignments;
GO

------------------------------AssignmentStatusTrigger_Test
USE AIFreelanceDB;
GO

BEGIN TRANSACTION;
UPDATE dbo.Assignments
SET AssignmentStatus = 'In Progress'
WHERE AssignmentID = 1;

SELECT
    a.AssignmentID,
    a.ProjectID,
    a.AssignmentStatus,
    p.ProjectStatus
FROM dbo.Assignments AS a
INNER JOIN dbo.Projects AS p
    ON a.ProjectID = p.ProjectID
WHERE a.AssignmentID = 1;

ROLLBACK TRANSACTION;
GO
-----find pending prpopsal id


USE AIFreelanceDB;
GO

SELECT
    ProposalID,
    ProjectID,
    FreelancerID,
    ProposalStatus
FROM dbo.Proposals
WHERE ProposalStatus = 'Pending';
GO

---------------Accept Proposal Test

USE AIFreelanceDB;
GO

IF EXISTS (SELECT 1 FROM dbo.Proposals WHERE ProposalID = 5 AND ProposalStatus = 'Pending')
BEGIN
    BEGIN TRANSACTION;
    EXEC dbo.sp_AcceptProposal @ProposalID = 5;
    ROLLBACK TRANSACTION;
END;
GO

SELECT
    ProposalID,
    ProjectID,
    ProposalStatus
FROM dbo.Proposals
WHERE ProposalID = 5;

SELECT
    AssignmentID,
    ProjectID,
    FreelancerID,
    ProposalID,
    AssignmentStatus
FROM dbo.Assignments
WHERE ProposalID = 5;
GO


USE AIFreelanceDB;
GO


------------------SECOND UDF-Count assignments for a project
CREATE OR ALTER FUNCTION dbo.fn_GetProjectAssignmentCount
(
    @ProjectID INT
)
RETURNS INT
AS
BEGIN
    DECLARE @AssignmentCount INT;

    SELECT @AssignmentCount = COUNT(*)
    FROM dbo.Assignments
    WHERE ProjectID = @ProjectID;

    RETURN ISNULL(@AssignmentCount, 0);
END;
GO

-- Test second UDF
SELECT
    ProjectID,
    ProjectTitle,
    dbo.fn_GetProjectAssignmentCount(ProjectID)
        AS AssignmentCount
FROM dbo.Projects;
GO
---------------CHECK REQUIRED SQL OBJECTS
SELECT
    name,
    type_desc
FROM sys.objects
WHERE name IN
(
    'sp_CreateProject',
    'sp_AcceptProposal',
    'vw_ProjectAssignmentDetails',
    'trg_Assignment_UpdateProjectStatus',
    'trg_ProposalAccepted_CreateAssignment',
    'fn_GetProjectProposalCount',
    'fn_GetProjectAssignmentCount'
)
ORDER BY type_desc, name;
GO

--------TEST PROJECT ASSIGNMENT DETAILS VIEW

SELECT *
FROM dbo.vw_ProjectAssignmentDetails;
GO


----------TEST PROJECT CREATION PROCEDURE-Test insert is rolled back
   
BEGIN TRY
    BEGIN TRANSACTION;

    DECLARE @TestClientID INT;
    DECLARE @TestProjectID INT;

    SELECT TOP 1 @TestClientID = ClientID
    FROM dbo.Clients
    ORDER BY ClientID;

    IF @TestClientID IS NULL
        THROW 50010, 'No Client record found.', 1;

    EXEC dbo.sp_CreateProject
        @ClientID = @TestClientID,
        @ProjectTitle = 'Temporary Procedure Test',
        @ProjectDescription = 'Testing only',
        @Budget = 500.00,
        @Deadline = '2027-01-30';

    SELECT TOP 1 @TestProjectID = ProjectID
    FROM dbo.Projects
    WHERE ProjectTitle = 'Temporary Procedure Test'
    ORDER BY ProjectID DESC;

    SELECT *
    FROM dbo.Projects
    WHERE ProjectID = @TestProjectID;

    ROLLBACK TRANSACTION;
    PRINT 'Project creation procedure test completed. Test data rolled back.';
END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0
        ROLLBACK TRANSACTION;

    SELECT ERROR_MESSAGE() AS ErrorMessage;
END CATCH;
GO

-----------TEST PROPOSAL ACCEPTANCE PROCEDURE-Uses one Pending proposal, then rolls back

BEGIN TRY
    BEGIN TRANSACTION;

    DECLARE @TestProposalID INT;

    SELECT TOP 1 @TestProposalID = ProposalID
    FROM dbo.Proposals
    WHERE ProposalStatus = 'Pending'
    ORDER BY ProposalID;

    IF @TestProposalID IS NULL
        THROW 50011, 'No Pending proposal found.', 1;

    EXEC dbo.sp_AcceptProposal
        @ProposalID = @TestProposalID;

    SELECT
        ProposalID,
        ProjectID,
        ProposalStatus
    FROM dbo.Proposals
    WHERE ProposalID = @TestProposalID;

    SELECT *
    FROM dbo.Assignments
    WHERE ProposalID = @TestProposalID;

    ROLLBACK TRANSACTION;
    PRINT 'Proposal acceptance test completed. Test changes rolled back.';
END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0
        ROLLBACK TRANSACTION;

    SELECT ERROR_MESSAGE() AS ErrorMessage;
END CATCH;
GO

-------------TEST ASSIGNMENT STATUS TRIGGER-Updates one assignment temporarily

BEGIN TRY
    BEGIN TRANSACTION;

    DECLARE @TestAssignmentID INT;

    SELECT TOP 1 @TestAssignmentID = AssignmentID
    FROM dbo.Assignments
    ORDER BY AssignmentID;

    IF @TestAssignmentID IS NULL
        THROW 50012, 'No Assignment record found.', 1;

    UPDATE dbo.Assignments
    SET AssignmentStatus = 'In Progress'
    WHERE AssignmentID = @TestAssignmentID;

    SELECT
        a.AssignmentID,
        a.ProjectID,
        a.AssignmentStatus,
        p.ProjectStatus
    FROM dbo.Assignments AS a
    INNER JOIN dbo.Projects AS p
        ON a.ProjectID = p.ProjectID
    WHERE a.AssignmentID = @TestAssignmentID;

    ROLLBACK TRANSACTION;
    PRINT 'Assignment trigger test completed. Test changes rolled back.';
END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0
        ROLLBACK TRANSACTION;

    SELECT ERROR_MESSAGE() AS ErrorMessage;
END CATCH;
GO

-----FINAL TABLE RECORD COUNTS

SELECT 'Projects' AS TableName, COUNT(*) AS TotalRecords
FROM dbo.Projects

UNION ALL

SELECT 'Project_Requirements', COUNT(*)
FROM dbo.Project_Requirements

UNION ALL

SELECT 'Proposals', COUNT(*)
FROM dbo.Proposals

UNION ALL

SELECT 'Assignments', COUNT(*)
FROM dbo.Assignments;
GO


---------CHECK PROJECT STATUS COUNTS
  

SELECT
    ProjectStatus,
    COUNT(*) AS TotalProjects
FROM dbo.Projects
GROUP BY ProjectStatus;
GO

-------------CHECK PROPOSAL STATUS COUNTS

SELECT
    ProposalStatus,
    COUNT(*) AS TotalProposals
FROM dbo.Proposals
GROUP BY ProposalStatus;
GO

--------------------create function
USE AIFreelanceDB;
GO

CREATE OR ALTER FUNCTION dbo.fn_GetProjectProposalCount
(
    @ProjectID INT
)
RETURNS INT
AS
BEGIN
    DECLARE @ProposalCount INT;

    SELECT @ProposalCount = COUNT(*)
    FROM dbo.Proposals
    WHERE ProjectID = @ProjectID;

    RETURN ISNULL(@ProposalCount, 0);
END;
GO

----test function
SELECT
    ProjectID,
    ProjectTitle,
    dbo.fn_GetProjectProposalCount(ProjectID) AS ProposalCount
FROM dbo.Projects;


----------CHECK PROJECT PROPOSAL COUNTS


SELECT
    p.ProjectID,
    p.ProjectTitle,
    dbo.fn_GetProjectProposalCount(p.ProjectID)
        AS ProposalCount
FROM dbo.Projects AS p;
GO

--------CHECK PROJECT ASSIGNMENT COUNTS

SELECT
    p.ProjectID,
    p.ProjectTitle,
    dbo.fn_GetProjectAssignmentCount(p.ProjectID)
        AS AssignmentCount
FROM dbo.Projects AS p;
GO




