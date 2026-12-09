<?php

$serverName = ".\\SQLEXPRESS";

$databaseName = "AIFreelanceDB";

$connectionOptions = [
    "Database" => $databaseName,
    "CharacterSet" => "UTF-8",
    "Encrypt" => true,
    "TrustServerCertificate" => true
];

$conn = sqlsrv_connect(
    $serverName,
    $connectionOptions
);

if ($conn === false) {
    error_log(print_r(sqlsrv_errors(), true));
    exit("Database connection failed.");
}