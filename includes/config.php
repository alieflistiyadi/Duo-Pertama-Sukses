<?php
date_default_timezone_set("Asia/Jakarta");


$host = "localhost";
$user = "root";
$pass = "";
$dbname = "duopertamasukses";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}
?>

