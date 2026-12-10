<?php

session_start();

require_once __DIR__ . '/../config/db.php';

// Check whether the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Check whether a media asset ID was provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("Invalid media asset ID.");
}

$asset_id = (int) $_GET['id'];

$message = "";

// Get the existing media asset
$stmt = $conn->prepare("SELECT * FROM media_assets WHERE id = ?");
$stmt->execute([$asset_id]);

$asset = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$asset) {
    die("Media asset not found.");
}

// Get available categories
$category_stmt = $conn->query("SELECT * FROM categories ORDER BY name ASC");
$categories = $category_stmt->fetchAll(PDO::FETCH_ASSOC);

// Update media asset
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category_id = $_POST['category_id'] ?? '';

    if ($title === '' || strlen($title) > 150) {

        $message = "Please enter a valid title (maximum 150 characters).";

    } elseif (!ctype_digit((string) $category_id)) {

        $message = "Please select a valid category.";

    } else {

        // Check whether the selected category exists
        $check_category = $conn->prepare("SELECT id FROM categories WHERE id = ?");
        $check_category->execute([(int) $category_id]);

        if (!$check_category->fetch()) {

            $message = "Selected category does not exist.";

        } else {

            // Update asset details without changing its status
            $update_stmt = $conn->prepare(
                "UPDATE media_assets
                 SET title = ?, description = ?, category_id = ?
                 WHERE id = ?"
            );

            $update_stmt->execute([
                $title,
                $description,
                (int) $category_id,
                $asset_id
            ]);

            header("Location: view_media.php?id=" . $asset_id);
            exit;
        }
    }

    // Keep submitted values in the form if validation fails
    $asset['title'] = $title;
    $asset['description'] = $description;
    $asset['category_id'] = (int) $category_id;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Media Asset - MediaFlow</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<div class="dashboard-container">

    <aside class="sidebar">

        <h2>MediaFlow</h2>

        <nav>
            <a href="dashboard.php">Dashboard</a>
            <a href="media.php" class="active">Media Assets</a>
            <a href="tasks.php">Tasks</a>
            <a href="categories.php">Categories</a>
        </nav>

    </aside>

    <main class="main-content">

        <header class="dashboard-header">

            <div>
                <h1>Edit Media Asset</h1>
                <p>Update the information for this media asset.</p>
            </div>

        </header>

        <section class="activity-section">

            <?php if ($message !== ''): ?>

                <p class="form-message">
                    <?php echo htmlspecialchars($message); ?>
                </p>

            <?php endif; ?>

            <form method="POST">

                <label for="title">Media Title</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="150"
                    value="<?php echo htmlspecialchars($asset['title']); ?>"
                    required
                >

                <label for="description">Description</label>

                <textarea
                    id="description"
                    name="description"
                    rows="5"
                ><?php echo htmlspecialchars($asset['description'] ?? ''); ?></textarea>

                <label for="category_id">Category</label>

                <select id="category_id" name="category_id" required>

                    <option value="">Select a category</option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?php echo $category['id']; ?>"
                            <?php echo ($asset['category_id'] == $category['id']) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars($category['name']); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <br><br>

                <button type="submit">Save Changes</button>

                <a href="view_media.php?id=<?php echo $asset_id; ?>" class="action-button">
                    Cancel
                </a>

            </form>

        </section>

    </main>

</div>

</body>
</html>