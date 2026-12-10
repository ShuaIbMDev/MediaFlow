<?php

// Start the session
session_start();

// Connect to the database
require_once __DIR__ . '/../config/db.php';

// Require login before displaying the dashboard
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get the user's information
$username = htmlspecialchars($_SESSION['username'] ?? 'User');
$role = htmlspecialchars($_SESSION['role'] ?? '');

// Get dashboard statistics
$sql = "SELECT
            COUNT(*) AS total_assets,
            COALESCE(SUM(status = 'editing'), 0) AS editing,
            COALESCE(SUM(status = 'under_review'), 0) AS under_review,
            COALESCE(SUM(status = 'approved'), 0) AS approved
        FROM media_assets";

$stmt = $conn->query($sql);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get the number of pending tasks
$sql = "SELECT COUNT(*) FROM tasks WHERE status = 'pending'";
$pendingTasks = $conn->query($sql)->fetchColumn();

// Get the latest activity
$sql = "SELECT
            media_assets.title,
            status_history.old_status,
            status_history.new_status,
            status_history.changed_at,
            users.username
        FROM status_history
        JOIN media_assets ON status_history.asset_id = media_assets.id
        JOIN users ON status_history.changed_by = users.id
        ORDER BY status_history.changed_at DESC
        LIMIT 5";

$stmt = $conn->query($sql);
$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard - MediaFlow</title>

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

                <a href="dashboard.php" class="active">Dashboard</a>

                <a href="media.php">Media Assets</a>

                <a href="tasks.php">Tasks</a>

                <a href="calendar.php">Calendar</a>

                <a href="categories.php">Categories</a>

            </nav>

        </aside>

        <!-- Main dashboard content -->
        <main class="dashboard-main">

            <!-- Welcome section -->
            <div class="dashboard-header">

                <div>

                    <h2>Dashboard</h2>

                    <p>
                        Welcome back, <?php echo $username; ?>.
                    </p>

                </div>

                <div class="user-info">

                    <?php echo ucfirst($role); ?>

                </div>

            </div>

            <!-- Statistics section -->
            <section class="dashboard-section">

                <h3>Overview</h3>

                <div class="stats-grid">

                    <div class="stat-card">
                        <p>Total Media Assets</p>
                        <h2><?php echo $stats['total_assets']; ?></h2>
                    </div>

                    <div class="stat-card">
                        <p>Currently Editing</p>
                        <h2><?php echo $stats['editing']; ?></h2>
                    </div>

                    <div class="stat-card">
                        <p>Awaiting Review</p>
                        <h2><?php echo $stats['under_review']; ?></h2>
                    </div>

                    <div class="stat-card">
                        <p>Approved Assets</p>
                        <h2><?php echo $stats['approved']; ?></h2>
                    </div>

                    <div class="stat-card">
                        <p>Pending Tasks</p>
                        <h2><?php echo $pendingTasks; ?></h2>
                    </div>

                </div>

            </section>

            <!-- Quick actions section -->
            <section class="dashboard-section">

                <h3>Quick Actions</h3>

                <div class="quick-actions">

                    <a href="media.php">Manage Media Assets</a>

                    <a href="tasks.php">View Tasks</a>

                    <a href="calendar.php">View Calendar</a>

                    <a href="categories.php">Manage Categories</a>

                </div>

            </section>

            <!-- Recent activity section -->
            <section class="dashboard-section">

                <h3>Recent Activity</h3>

                <div class="activity-container">

                    <?php if (count($activities) > 0): ?>

                        <?php foreach ($activities as $activity): ?>

                            <div class="activity-item">

                                <div>

                                    <strong>
                                        <?php echo htmlspecialchars($activity['title']); ?>
                                    </strong>

                                    <p>

                                        Status changed from

                                        <?php
                                        echo $activity['old_status']
                                            ? htmlspecialchars(ucwords(str_replace('_', ' ', $activity['old_status'])))
                                            : "New";
                                        ?>

                                        to

                                        <?php
                                        echo htmlspecialchars(ucwords(str_replace('_', ' ', $activity['new_status'])));
                                        ?>

                                        by

                                        <?php echo htmlspecialchars($activity['username']); ?>

                                    </p>

                                </div>

                                <span>
                                    <?php echo date("d M Y", strtotime($activity['changed_at'])); ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p class="empty-activity">
                            No recent activity to display.
                        </p>

                    <?php endif; ?>

                </div>

            </section>

        </main>

    </div>

</body>

</html>