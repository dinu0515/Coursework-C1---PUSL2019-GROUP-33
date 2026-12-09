# 🚀 Innovexa | AI Freelancing Platform

### PUSL2019 Coursework | Group 33

**Innovate. Connect. Succeed.**

---

## 📖 Project Overview

Innovexa is a database-driven web application designed
to connect clients with AI freelancers.

The platform supports project management, proposals,
assignments, progress monitoring, payment records,
reviews, complaints and system administration.

---

## 🛠️ System Requirements

Install the following software before running the
application:

- XAMPP with PHP and Apache
- Microsoft SQL Server or SQL Server Express
- SQL Server Management Studio (SSMS)
- Microsoft ODBC Driver 17 or 18 for SQL Server
- Microsoft PHP SQL Server Drivers
- A web browser such as Chrome, Firefox or Edge

---

## 💻 Installation and Setup Guide

### Step 01: Download the Project

1. Open the GitHub repository.
2. Select the branch containing the complete application.
3. Click the green **Code** button.
4. Select **Download ZIP**.
5. Extract the downloaded ZIP file.

### Step 02: Set Up the Project Folder

Locate the **Innovexa** folder inside the extracted
repository and copy it into:

```text
C:\xampp\htdocs\
```

The final project location should be:

```text
C:\xampp\htdocs\Innovexa\
```

Ensure that the `index.php` file is located directly
inside the Innovexa folder.

### Step 03: Install the ODBC Driver

Install Microsoft ODBC Driver 17 or 18 for SQL Server,
compatible with the selected PHP SQL Server driver.

Official Microsoft download page:

https://learn.microsoft.com/en-us/sql/connect/odbc/download-odbc-driver-for-sql-server

### Step 04: Check the PHP Version

Open Command Prompt and execute:

```cmd
C:\xampp\php\php.exe -v
```

Identify the PHP version, architecture and Thread
Safety configuration.

### Step 05: Download PHP SQL Server Drivers

Download the compatible drivers from the official
Microsoft GitHub repository:

https://github.com/microsoft/msphpsql/releases

For PHP 8.2 Thread Safe 64-bit, a compatible release
is version 5.12.0.

Download and extract `SQLSRV512.zip`.

Locate the following DLL files:

- `php_sqlsrv_82_ts_x64.dll`
- `php_pdo_sqlsrv_82_ts_x64.dll`

Copy both files into:

```text
C:\xampp\php\ext\
```

**Important:** Select driver files that match your
installed PHP version, architecture and Thread Safety
configuration.

### Step 06: Configure PHP

Open the XAMPP Control Panel.

Select:

**Apache > Config > PHP (php.ini)**

Add the following lines when using PHP 8.2 drivers:

```ini
extension=php_sqlsrv_82_ts_x64.dll
extension=php_pdo_sqlsrv_82_ts_x64.dll
```

Save the file and restart Apache.

Verify the installation using Command Prompt:

```cmd
C:\xampp\php\php.exe -m | findstr /I sqlsrv
```

Expected output:

```text
pdo_sqlsrv
sqlsrv
```

---

## 🗄️ Database Implementation

**Database Name:** `AIFreelanceDB`

The database implementation consists of three SQL files
located inside the `database` folder.

### SQL File 01: Database and User Management

- Database creation
- Users, Clients and Freelancers
- AI Skills and AI Services
- Freelancer Skills and Services
- Database constraints and sample data

### SQL File 02: Project and Proposal Management

- Projects
- Project Requirements
- Proposals
- Assignments
- Views, functions and stored procedures
- Automatic assignment creation
- Project status update triggers

### SQL File 03: Progress, Payment and Feedback Management

- Project Progress
- Payments
- Reviews
- Complaints
- Activity Logs
- Views, functions and stored procedures
- Payment status update trigger

---

### Step 07: Set Up the Database

1. Open SQL Server Management Studio (SSMS).
2. Connect to your SQL Server instance.
3. Open the SQL files inside the database folder.
4. Execute the files in the following order:

   - SQL File 01
   - SQL File 02
   - SQL File 03

5. Check the execution results for errors.
6. Refresh the Databases folder.
7. Verify that `AIFreelanceDB` and its tables exist.

**Important:** Use a fresh database for the initial
installation. Do not repeatedly execute database
creation and sample data scripts against an existing
database.

### Step 08: Configure Database Connectivity

Open the following file:

```text
C:\xampp\htdocs\Innovexa\config\database.php
```

The default server and database configuration is:

```php
$serverName = ".\\SQLEXPRESS";
$databaseName = "AIFreelanceDB";
```

Update the server name to match your local SQL Server
instance.

The default configuration uses Windows Authentication.
Ensure that the account running Apache has permission
to access the database.

### Step 09: Start the Local Server

- Open the **XAMPP Control Panel**.
- Start **Apache**.
- Ensure **Microsoft SQL Server** is running.

**Note:** XAMPP MySQL is not required because Innovexa
uses Microsoft SQL Server.

### Step 10: Open Innovexa

Open your preferred web browser.

**Home Page:**

[http://localhost/Innovexa/](http://localhost/Innovexa/)

**Login Page:**

[http://localhost/Innovexa/login.php](http://localhost/Innovexa/login.php)

The Innovexa Home Page should now appear.

---

## 🔐 Demo Login Credentials

The following demonstration accounts are provided for
lecturers and assessors to explore the Innovexa platform.

### 👨‍💼 Admin Account

**Email:** `admin@example.com`

**Password:** `InnovexaAdmin2026!`

### 📋 Manager Account

**Email:** `manager@example.com`

**Password:** `InnovexaManager2026!`

Enter the corresponding email address and password
on the Sign In page to access the relevant dashboard.

---

## 👥 Client & Freelancer Registration

Clients and freelancers can create their own accounts
directly through the Innovexa website.

### Registration Instructions

1. Open the [Innovexa Home Page](http://localhost/Innovexa/).
2. Click **Join Now**.
3. Select **Client** or **Freelancer** as the user role.
4. Enter the required registration details.
5. Complete the registration process.
6. Click **Sign In**.
7. Enter the registered email address and password.
8. Access the corresponding dashboard.

---

## 🎯 Available User Roles

### 👨‍💼 Administrator

- Admin Dashboard
- User Management
- Account Status Management
- Complaint Management
- Reports and Analytics
- Activity Logs
- Profile and Settings

### 📋 Manager

- Manager Dashboard
- Project Management
- Project Assignments
- Proposal Monitoring
- Project Progress Monitoring
- Freelancer Management
- Reports and Analytics

### 👤 Client

- Client Dashboard
- Create and Manage Projects
- Browse Freelancers
- Manage Proposals
- Project Progress Monitoring
- Payment Management and History
- Reviews and Ratings
- Complaint Submission
- Profile and Settings

### 💻 Freelancer

- Freelancer Dashboard
- Browse Projects
- Submit and Manage Proposals
- Assigned Projects
- Project Progress Updates
- Skills and Services Management
- Payment History
- Reviews and Ratings
- Complaint Submission
- Profile and Settings

---

## 📁 Project Folder Structure

```text
Coursework-C1---PUSL2019-GROUP-33/
|
|-- database/
|   |-- SQL File 01
|   |-- SQL File 02
|   |-- SQL File 03
|
|-- Innovexa/
|   |-- admin/
|   |-- assets/
|   |-- auth/
|   |-- client/
|   |-- config/
|   |-- freelancer/
|   |-- includes/
|   |-- manager/
|   |-- index.php
|   |-- about.php
|   |-- services.php
|   |-- login.php
|   |-- register.php
|
|-- README.md
```

---

## 🔧 Troubleshooting

### Undefined function sqlsrv_connect()

Install and enable the correct PHP SQL Server drivers.

### Database Connection Failed

Check the SQL Server instance name, database name,
ODBC driver and database permissions.

### 404 Not Found

Ensure that the Innovexa folder is located inside
the XAMPP htdocs directory.

### Login Unsuccessful

Verify the email address, password, password hash
and account status.

### Database Tables Not Found

Ensure that all three SQL files have been executed
in the correct order.

---

## 👨‍💻 Technologies Used

- **Frontend:** HTML, CSS and JavaScript
- **Backend:** PHP
- **Database:** Microsoft SQL Server
- **Database Management:** SSMS
- **Local Server:** XAMPP Apache
- **Database Connectivity:** PHP SQL Server Drivers
- **Development Environment:** Visual Studio Code
- **Version Control:** Git and GitHub

---

## ⚠️ Important Notes

- Admin and Manager accounts are intended for academic
  demonstration and local testing only.
- Both accounts must exist in the database with valid
  password hashes and Active account status.
- Clients and freelancers can register directly
  through the website.
- Payment functionality is for demonstration only.
- Do not use real personal passwords for demo accounts.
- This application is developed for academic purposes
  and is not intended for production deployment.

---

## 🎓 Academic Information

**Module:** PUSL2019

**Group:** 33

**Project:** Innovexa AI Freelancing Platform

**Project Type:** Database-Driven Web Application

---

## ✨ Innovexa

### Innovate. Connect. Succeed.

**Developed by Group 33 | 2026**
