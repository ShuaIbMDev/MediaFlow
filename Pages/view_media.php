<?php

session_start();
// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Available workflow transitions
$transitions = [
    'ingested' => ['editing'],
    'editing' => ['under_review'],
    'under_review' => ['approved', 'editing'],
    'approved' => ['archived'],
    'archived' => []
];

require_once __DIR__ . '/../config/db.php';

// Validate asset ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("Invalid media asset ID.");
}

$asset_id = (int) $_GET['id'];

// Retrieve asset details
$sql = "SELECT media_assets.*,
               categories.name AS category_name,
               users.username AS uploader_name
        FROM media_assets
        INNER JOIN categories ON media_assets.category_id = categories.id
        INNER JOIN users ON media_assets.uploaded_by = users.id
        WHERE media_assets.id = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([$asset_id]);

$asset = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$asset) {
    die("Media asset not found.");
}

// Retrieve status history
$history_sql = "SELECT status_history.*, users.username
                FROM status_history
                INNER JOIN users ON status_history.changed_by = users.id
                WHERE status_history.asset_id = ?
                ORDER BY status_history.changed_at DESC";

$history_stmt = $conn->prepare($history_sql);
$history_stmt->execute([$asset_id]);

$history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Media Asset Details - MediaFlow</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        /* Asset details layout */

        .asset-details-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px 35px;
            margin-top: 20px;
        }

        .asset-detail {
            padding-bottom: 14px;
            border-bottom: 1px solid #D2AD9A;
        }

        .asset-detail.full-width {
            grid-column: 1 / -1;
        }

        .asset-detail label {
            margin: 0 0 7px;
            font-size: 13px;
        }

        .asset-detail p {
            margin: 0;
            font-size: 14px;
        }

        .asset-actions {
            display: flex;
            gap: 12px;
            margin-top: 25px;
            flex-wrap: wrap;
        }

        .asset-actions a {
            display: inline-block;
            padding: 12px 18px;
            background-color: #B85C3B;
            color: #FFFFFF;
            text-decoration: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 700;
        }

        .asset-actions a:hover {
            background-color: #91452D;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        .history-table th {
            padding: 14px 12px;
            font-size: 13px;
            font-weight: 800;
            border-bottom: 2px solid #D2AD9A;
        }

        .history-table td {
            padding: 14px 12px;
            font-size: 13px;
            border-bottom: 1px solid #D2AD9A;
        }

        .history-table tr:last-child td {
            border-bottom: none;
        }

        .history-empty {
            text-align: center;
            padding: 20px;
            font-weight: 600;
        }

        @media (max-width: 700px) {
            .asset-details-grid {
                grid-template-columns: 1fr;
            }

            .asset-detail.full-width {
                grid-column: auto;
            }
        }

    </style>
</head>

<body>

<div class="dashboard-layout">

    <aside class="sidebar">

        <h1>MediaFlow</h1>

        <p class="sidebar-description">Media Management System</p>

        <nav class="sidebar-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="media.php" class="active">Media Assets</a>
            <a href="tasks.php">Tasks</a>
            <a href="categories.php">Categories</a>
        </nav>

    </aside>

    <main class="dashboard-main">

        <header class="dashboard-header">
            <div>
                <h2>Media Asset Details</h2>
                <p>View and manage media asset information.</p>
            </div>
        </header>

        <!-- Asset Information -->

        <section class="dashboard-section">

            <h3><?php echo htmlspecialchars($asset['title']); ?></h3>

            <div class="activity-container">

                <div class="asset-details-grid">

                    <div class="asset-detail">
                        <label>Asset ID</label>
                        <p>#<?php echo $asset['id']; ?></p>
                    </div>

                    <div class="asset-detail">
                        <label>Category</label>
                        <p><?php echo htmlspecialchars($asset['category_name']); ?></p>
                    </div>

                    <div class="asset-detail">
                        <label>Workflow Status</label>
                        <p><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $asset['status']))); ?></p>
                    </div>

                    <div class="asset-detail">
                        <label>Uploaded By</label>
                        <p><?php echo htmlspecialchars($asset['uploader_name']); ?></p>
                    </div>

                    <div class="asset-detail full-width">
                        <label>Description</label>
                        <p>
                            <?php
                            echo !empty($asset['description'])
                                ? nl2br(htmlspecialchars($asset['description']))
                                : "No description provided.";
                            ?>
                        </p>
                    </div>

                </div>

                <div class="asset-actions">

                    <a href="edit_media.php?id=<?php echo $asset_id; ?>">
                        Edit Asset
                    </a>

                    <a href="media.php">
                        Back to Media Assets
                    </a>

                </div>

            </div>

        </section>

        <!-- Workflow Management -->

<section class="dashboard-section">

    <h3>Update Workflow Status</h3>

    <div class="activity-container">

        <?php if (isset($_GET['status_success'])): ?>

            <p class="form-message">
                Workflow status updated successfully.
            </p>

        <?php elseif (isset($_GET['status_error'])): ?>

            <p class="form-message">
                <?php
                $error_messages = [
                    'security' => 'Security verification failed. Please try again.',
                    'not_found' => 'Media asset not found.',
                    'invalid' => 'This workflow transition is not allowed.',
                    'database' => 'Unable to update the workflow status.'
                ];

                $error_code = $_GET['status_error'];

                echo htmlspecialchars(
                    $error_messages[$error_code] ?? 'An unexpected error occurred.'
                );
                ?>
            </p>

        <?php endif; ?>

        <?php if (!empty($_SESSION['user_id'])): ?>

            <?php
            $available_transitions = $transitions[$asset['status']] ?? [];
            ?>

            <?php if (!empty($available_transitions)): ?>

                <form action="update_status.php" method="POST">

                    <input
                        type="hidden"
                        name="asset_id"
                        value="<?php echo $asset_id; ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                    >

                    <label for="new_status">Select New Status</label>

                    <select name="new_status" id="new_status" required>

                        <option value="">Choose a status</option>

                        <?php foreach ($available_transitions as $status): ?>

                            <option value="<?php echo htmlspecialchars($status); ?>">
                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $status))); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button type="submit">Update Status</button>

                </form>

            <?php else: ?>

                <p>This asset has reached its final workflow stage.</p>

            <?php endif; ?>

        <?php else: ?>

            <p>Please log in to update the workflow status.</p>

        <?php endif; ?>

    </div>

</section>

        <!-- Status History -->

        <section class="dashboard-section">

            <h3>Status History</h3>

            <div class="activity-container">

                <?php if (count($history) > 0): ?>

                    <div class="table-container">

                        <table class="history-table">

                            <thead>
                                <tr>
                                    <th>Previous Status</th>
                                    <th>New Status</th>
                                    <th>Changed By</th>
                                    <th>Date</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($history as $record): ?>

                                    <tr>

                                        <td>
                                            <?php
                                            echo $record['old_status']
                                                ? htmlspecialchars(ucwords(str_replace('_', ' ', $record['old_status'])))
                                                : "Initial Status";
                                            ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $record['new_status']))); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($record['username']); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($record['changed_at']); ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <p class="history-empty">No status history available.</p>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>