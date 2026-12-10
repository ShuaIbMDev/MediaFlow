<?php

// 1. Start session and connect to database
session_start();

require_once __DIR__ . '/../config/db.php';


// 2. Require user login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}


// 3. Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// 4. Initialise message
$message = "";


// 5. Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $message = "Invalid request. Please refresh the page and try again.";

    }

    // Delete category
    elseif (isset($_POST['delete_category'])) {

        // Validate category ID
        $category_id = filter_var(
            $_POST['category_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$category_id) {
            $message = "Invalid category selected.";

        } else {

            try {

                // Check whether media assets use this category
                $sql = "SELECT COUNT(*)
                        FROM media_assets
                        WHERE category_id = :category_id";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ':category_id' => $category_id
                ]);

                $assetCount = $stmt->fetchColumn();

                if ($assetCount > 0) {

                    $message = "This category cannot be deleted because it is being used by media assets.";

                } else {

                    // Delete the category
                    $sql = "DELETE FROM categories
                            WHERE id = :category_id";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        ':category_id' => $category_id
                    ]);

                    $message = $stmt->rowCount() > 0
                        ? "Category deleted successfully!"
                        : "Category not found.";
                }

            } catch (PDOException $e) {

                $message = "Unable to delete this category.";

            }
        }

    }

    // Add category
    elseif (isset($_POST['add_category'])) {

        // Get form values
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        // Validate category name
        if ($name === '') {

            $message = "Please enter a category name.";

        } elseif (mb_strlen($name) > 100) {

            $message = "The category name must not exceed 100 characters.";

        } else {

            try {

                // Insert new category
                $sql = "INSERT INTO categories (name, description)
                        VALUES (:name, :description)";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ':name' => $name,
                    ':description' => $description
                ]);

                $message = "Category added successfully!";

            } catch (PDOException $e) {

                if ($e->getCode() == 23000) {

                    $message = "This category already exists.";

                } else {

                    $message = "Something went wrong. Please try again.";

                }
            }
        }
    }
}


// 6. Retrieve all categories
$sql = "SELECT *
        FROM categories
        ORDER BY name ASC";

$stmt = $conn->query($sql);

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Categories - MediaFlow</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>


<body>

    <div class="dashboard-layout">


        <!-- Sidebar -->
        <aside class="sidebar">

            <h1>MediaFlow</h1>

            <p class="sidebar-description">
                Media Management System
            </p>

            <nav class="sidebar-links">

                <a href="dashboard.php">Dashboard</a>

                <a href="media.php">Media Assets</a>

                <a href="tasks.php">Tasks</a>

                <a href="calendar.php">Calendar</a>

                <a href="categories.php" class="active">Categories</a>

            </nav>

        </aside>


        <!-- Main content -->
        <main class="dashboard-main">


            <!-- Page header -->
            <div class="dashboard-header">

                <div>

                    <h2>Categories</h2>

                    <p>Organise your media assets by category.</p>

                </div>

                <div class="user-info">

                    <?php
                    echo htmlspecialchars($_SESSION['username'] ?? 'User');
                    ?>

                </div>

            </div>


            <!-- Display messages -->
            <?php if (!empty($message)): ?>

                <p class="form-message">
                    <?php echo htmlspecialchars($message); ?>
                </p>

            <?php endif; ?>


            <!-- Add category section -->
            <section class="dashboard-section">

                <div class="register-container">

                    <h1>Add a Category</h1>

                    <p>Create a category for your media assets.</p>

                    <form method="POST" action="">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                        >

                        <label for="name">Category Name</label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            maxlength="100"
                            required
                        >

                        <label for="description">Description</label>

                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                        ></textarea>

                        <button type="submit" name="add_category">
                            Add Category
                        </button>

                    </form>

                </div>

            </section>


            <!-- Existing categories section -->
            <section class="dashboard-section">

                <h3>Existing Categories</h3>

                <div class="activity-container">

                    <?php if (count($categories) > 0): ?>

                        <div class="table-container">

                            <table class="media-table">

                                <thead>

                                    <tr>
                                        <th>Category Name</th>
                                        <th>Description</th>
                                        <th>Action</th>
                                    </tr>

                                </thead>


                                <tbody>

                                    <?php foreach ($categories as $category): ?>

                                        <tr>

                                            <td>
                                                <?php echo htmlspecialchars($category['name']); ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo htmlspecialchars(
                                                    $category['description'] ?? ''
                                                );
                                                ?>
                                            </td>

                                            <td>

                                                <form
                                                    method="POST"
                                                    action=""
                                                    onsubmit="return confirm('Are you sure you want to delete this category?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="category_id"
                                                        value="<?php echo (int) $category['id']; ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        name="delete_category"
                                                        class="delete-button"
                                                    >
                                                        Delete
                                                    </button>

                                                </form>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php else: ?>

                        <p class="empty-activity">
                            No categories have been created yet.
                        </p>

                    <?php endif; ?>

                </div>

            </section>


        </main>

    </div>

</body>

</html>