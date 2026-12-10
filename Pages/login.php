<?php
// Start the session
session_start();
// Connect to the database
require_once __DIR__ . '/../config/db.php';

// Create a variable to store messages
$message = "";

// Check if the login form was submitted
if (isset($_POST['login'])) {

    // Get the form values
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // Check if the fields are empty
    if (empty($username) || empty($password)) {

        $message = "Please enter your username and password.";

    } else {

        // Find the user in the database
        $sql = "SELECT * FROM users WHERE username = :username";

        $stmt = $conn->prepare($sql);

        $stmt->execute([
            ':username' => $username
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Check if the user exists and the password is correct
        if ($user && password_verify($password, $user['password'])) {

            // Create a new session ID after login
            session_regenerate_id(true);

            // Store the user's information in the session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            // Redirect the user to the dashboard
            header("Location: dashboard.php");
            exit();

        } else {

            $message = "Incorrect username or password.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - MediaFlow</title>

    <!-- Connect the CSS file -->
    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

    <!-- Login form -->
    <div class="register-container">

        <h1>Welcome Back</h1>

        <p>Log in to continue managing your media projects.</p>

        <!-- Display login messages -->
        <?php
        if (!empty($message)) {
            echo "<p>$message</p>";
        }
        ?>

        <form method="POST" action="">

            <label for="username">Username</label>
            <input type="text" id="username" name="username" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>

            <button type="submit" name="login">Login</button>

        </form>

    </div>

</body>

</html>