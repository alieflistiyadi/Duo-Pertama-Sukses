<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "duopertamasukses";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>DPS System Reset</h2>";

// Clear existing users
$conn->query("DELETE FROM users");

// Create admin user with simple password
$password_hash = password_hash('1221alief', PASSWORD_DEFAULT);
$sql = "INSERT INTO users (username, password, email, full_name, level, is_active) 
        VALUES ('alief', '$password_hash', 'admin@dps.com', 'Administrator', 'super_admin', 1)";

if ($conn->query($sql) === TRUE) {  
    echo "<div class='alert alert-success'>";
    echo "<h4>User created successfully!</h4>";
    echo "<strong>Username:</strong> alief<br>";
    echo "<strong>Password:</strong> 1221alief<br>";
    echo "<strong>Level:</strong> super_admin<br>";
    echo "</div>";
} else {
    echo "<div class='alert alert-danger'>Error: " . $conn->error . "</div>";
}

// Clear login attempts
$conn->query("DELETE FROM login_attempts");

echo "<div class='alert alert-info'>";
echo "<h4>Next Steps:</h4>";
echo "1. <a href='login.php' class='btn btn-primary'>Click here to login</a><br>";
echo "2. Use username: <strong>alief</strong> and password: <strong>1221alief</strong>";
echo "</div>";

$conn->close();
?>