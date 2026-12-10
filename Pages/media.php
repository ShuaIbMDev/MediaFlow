<?php

// Start the session
session_start();

// Connect to the database
require_once __DIR__ . '/../config/db.php';

// Get all media assets
$sql = "SELECT
            media_assets.id,
            media_assets.title,
            media_assets.description,
            media_assets.status,
            categories.name AS category,
            users.username AS uploaded_by
        FROM media_assets
        JOIN categories ON media_assets.category_id = categories.id
        JOIN users ON media_assets.uploaded_by = users.id
        ORDER BY media_assets.id DESC";

$stmt = $conn->query($sql);

$assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Media Assets - MediaFlow</title>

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

                    <h2>Media Assets</h2>

                    <p>View and manage your media assets.</p>

                </div>

                <div class="user-info">

                    <?php
                    echo isset($_SESSION['username'])
                        ? htmlspecialchars($_SESSION['username'])
                        : "Guest";
                    ?>

                </div>

            </div>


            <!-- Add asset button -->
            <section class="dashboard-section">

                <div class="quick-actions">

                    <a href="add_media.php">Add New Media Asset</a>

                </div>

            </section>


            <!-- Media assets table -->
            <section class="dashboard-section">

                <h3>All Media Assets</h3>

                <div class="activity-container">

                    <?php if (count($assets) > 0): ?>

                        <div class="table-container">

                            <table class="media-table">

                                <thead>

                                    <tr>

                                        <th>Title</th>

                                        <th>Category</th>

                                        <th>Status</th>

                                        <th>Uploaded By</th>

                                        <th>Action</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($assets as $asset): ?>

                                        <tr>

                                            <td>
                                                <?php echo htmlspecialchars($asset['title']); ?>
                                            </td>

                                            <td>
                                                <?php echo htmlspecialchars($asset['category']); ?>
                                            </td>

                                            <td>
                                                <?php echo htmlspecialchars(
                                                    ucwords(str_replace('_', ' ', $asset['status']))
                                                ); ?>
                                            </td>

                                            <td>
                                                <?php echo htmlspecialchars($asset['uploaded_by']); ?>
                                            </td>

                                            <td>
                                                <a href="view_media.php?id=<?php echo $asset['id']; ?>">
                                                    View
                                                </a>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php else: ?>

                        <p class="empty-activity">
                            No media assets have been added yet.
                        </p>

                    <?php endif; ?>

                </div>

            </section>

        </main>

    </div>

</body>

</html>