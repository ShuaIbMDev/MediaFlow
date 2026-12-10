<?php

// Start the session
session_start();

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {

    header("Location: login.php");
    exit();

}

// Connect to the database
require_once __DIR__ . '/../config/db.php';

// Create a variable to store messages
$message = "";

// Get all available categories
$sql = "SELECT * FROM categories ORDER BY name ASC";

$stmt = $conn->query($sql);

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Check if the form was submitted
if (isset($_POST['add_asset'])) {

    // Get the form values
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $category_id = $_POST['category_id'];

    // Get the logged-in user's ID
    $uploaded_by = $_SESSION['user_id'];

    // Check if all required fields are filled
    if (empty($title) || empty($category_id)) {

        $message = "Please fill in all required fields.";

    } else {

        // Check if the selected category exists
        $sql = "SELECT id FROM categories WHERE id = :category_id";

        $stmt = $conn->prepare($sql);

        $stmt->execute([
            ':category_id' => $category_id
        ]);

        $category = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$category) {

            $message = "Please select a valid category.";

        } else {

            try {

                // Start a database transaction
                $conn->beginTransaction();

                // Insert the new media asset
                $sql = "INSERT INTO media_assets
                        (title, description, category_id, uploaded_by, status)
                        VALUES
                        (:title, :description, :category_id, :uploaded_by, 'ingested')";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ':title' => $title,
                    ':description' => $description,
                    ':category_id' => $category_id,
                    ':uploaded_by' => $uploaded_by
                ]);

                // Get the ID of the new asset
                $asset_id = $conn->lastInsertId();

                // Record the initial asset status
                $sql = "INSERT INTO status_history
                        (asset_id, changed_by, old_status, new_status)
                        VALUES
                        (:asset_id, :changed_by, NULL, 'ingested')";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ':asset_id' => $asset_id,
                    ':changed_by' => $uploaded_by
                ]);

                // Save both database operations
                $conn->commit();

                // Redirect to the media assets page
                header("Location: media.php");
                exit();

            } catch (PDOException $e) {

                // Undo database changes if something fails
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $message = "Unable to add the media asset. Please try again.";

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

    <title>Add Media Asset - MediaFlow</title>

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

                <a href="media.php" class="active">Media Assets</a>

                <a href="tasks.php">Tasks</a>

                <a href="categories.php">Categories</a>

            </nav>

        </aside>


        <!-- Main content -->
        <main class="dashboard-main">

            <div class="dashboard-header">

                <div>

                    <h2>Add Media Asset</h2>

                    <p>Register a new media asset in the system.</p>

                </div>

                <div class="user-info">

                    <?php echo htmlspecialchars($_SESSION['username']); ?>

                </div>

            </div>


            <!-- Add media form -->
            <section class="dashboard-section">

                <div class="register-container">

                    <h1>New Media Asset</h1>

                    <p>Enter the details of the media asset below.</p>

                    <?php if (!empty($message)): ?>

                        <p class="form-message">
                            <?php echo htmlspecialchars($message); ?>
                        </p>

                    <?php endif; ?>


                    <?php if (count($categories) > 0): ?>

                        <form method="POST" action="">

                            <label for="title">Asset Title</label>

                            <input
                                type="text"
                                id="title"
                                name="title"
                                maxlength="150"
                                required
                            >


                            <label for="description">Description</label>

                            <textarea
                                id="description"
                                name="description"
                                rows="5"
                            ></textarea>


                            <label for="category_id">Category</label>

                            <select
                                id="category_id"
                                name="category_id"
                                required
                            >

                                <option value="">Select a category</option>

                                <?php foreach ($categories as $category): ?>

                                    <option value="<?php echo $category['id']; ?>">

                                        <?php echo htmlspecialchars($category['name']); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>


                            <button type="submit" name="add_asset">
                                Add Media Asset
                            </button>

                        </form>

                    <?php else: ?>

                        <p class="form-message">
                            No categories are available. Create a category before adding a media asset.
                        </p>

                    <?php endif; ?>


                    <div class="form-link">

                        <a href="media.php">Back to Media Assets</a>

                    </div>

                </div>

            </section>

        </main>

    </div>

</body>

</html>