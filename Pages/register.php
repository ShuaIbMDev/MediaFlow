<?php

// Connect to the database
require_once __DIR__ . '/../config/db.php';

// Create a variable to store messages
$message = "";

// Check if the form was submitted
if (isset($_POST['register'])) {

    // Get the form values
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];

    // Check if all fields are filled
    if (empty($username) || empty($email) || empty($password)) {

        $message = "Please fill in all the fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";

    } elseif (!in_array($role, ['editor', 'reviewer'])) {

        $message = "Invalid account role.";

    } else {

        // Encrypt the password before saving it
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        try {

            // Save the new user in the database
            $sql = "INSERT INTO users (username, email, password, role)
                    VALUES (:username, :email, :password, :role)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ':username' => $username,
                ':email' => $email,
                ':password' => $hashedPassword,
                ':role' => $role
            ]);

            $message = "Registration successful! You can now log in.";

        } catch (PDOException $e) {

            // Check if the username or email already exists
            if ($e->getCode() == 23000) {

                $message = "Username or email already exists.";

            } else {

                $message = "Something went wrong. Please try again.";

            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register - MediaFlow</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

    <div class="register-container">

        <h1>Create an Account</h1>

        <p>Join MediaFlow to manage your media projects.</p>

        <!-- Display registration messages -->
        <?php if (!empty($message)): ?>

            <p class="form-message">
                <?php echo htmlspecialchars($message); ?>
            </p>

        <?php endif; ?>

        <form method="POST" action="">

            <label for="username">Username</label>
            <input type="text" id="username" name="username" required>

            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>

            <label for="role">Account Role</label>

            <select id="role" name="role" required>
                <option value="editor">Editor</option>
                <option value="reviewer">Reviewer</option>
            </select>

            <button type="submit" name="register">Register</button>

        </form>

        <div class="form-link">
            Already have an account?
            <a href="login.php">Log in</a>
        </div>

    </div>

</body>

</html>