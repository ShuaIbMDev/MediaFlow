<?php

session_start();

require_once __DIR__ . '/../config/db.php';

// Require login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle task creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_task'])) {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        header("Location: tasks.php?error=security");
        exit;
    }

    $asset_id = filter_input(INPUT_POST, 'asset_id', FILTER_VALIDATE_INT);
    $assigned_to = filter_input(INPUT_POST, 'assigned_to', FILTER_VALIDATE_INT);
    $task_type = trim($_POST['task_type'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $due_date = $_POST['due_date'] ?? '';

    if (!$asset_id || !$assigned_to || $task_type === '' || strlen($task_type) > 50) {
        header("Location: tasks.php?error=invalid");
        exit;
    }

    // Validate start date
    if ($start_date !== '') {

        $date = DateTime::createFromFormat('!Y-m-d', $start_date);

        if (!$date || $date->format('Y-m-d') !== $start_date) {
            header("Location: tasks.php?error=date");
            exit;
        }

    } else {
        $start_date = null;
    }

    // Validate due date
    if ($due_date !== '') {

        $date = DateTime::createFromFormat('!Y-m-d', $due_date);

        if (!$date || $date->format('Y-m-d') !== $due_date) {
            header("Location: tasks.php?error=date");
            exit;
        }

    } else {
        $due_date = null;
    }

    // Due date must not be earlier than start date
    if (
        $start_date !== null &&
        $due_date !== null &&
        $due_date < $start_date
    ) {
        header("Location: tasks.php?error=date_order");
        exit;
    }

    try {

        $asset_stmt = $conn->prepare(
            "SELECT id FROM media_assets WHERE id = ?"
        );

        $asset_stmt->execute([$asset_id]);

        if (!$asset_stmt->fetch()) {
            header("Location: tasks.php?error=asset");
            exit;
        }

        $user_stmt = $conn->prepare(
            "SELECT id FROM users WHERE id = ?"
        );

        $user_stmt->execute([$assigned_to]);

        if (!$user_stmt->fetch()) {
            header("Location: tasks.php?error=user");
            exit;
        }

        $sql = "INSERT INTO tasks
                (asset_id, assigned_to, task_type, description, start_date, due_date, status)
                VALUES (?, ?, ?, ?, ?, ?, 'pending')";

        $stmt = $conn->prepare($sql);

        $stmt->execute([
            $asset_id,
            $assigned_to,
            $task_type,
            $description !== '' ? $description : null,
            $start_date,
            $due_date
        ]);

        header("Location: tasks.php?success=task_created");
        exit;

    } catch (PDOException $e) {

        error_log("MediaFlow task creation failed: " . $e->getMessage());

        header("Location: tasks.php?error=database");
        exit;

    }
}

// Get media assets
$assets_stmt = $conn->query(
    "SELECT id, title FROM media_assets ORDER BY title ASC"
);

$assets = $assets_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get users
$users_stmt = $conn->query(
    "SELECT id, username FROM users ORDER BY username ASC"
);

$users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all tasks
$tasks_sql = "SELECT tasks.*,
                     media_assets.title AS asset_title,
                     users.username AS assigned_username
              FROM tasks
              INNER JOIN media_assets ON tasks.asset_id = media_assets.id
              INNER JOIN users ON tasks.assigned_to = users.id
              ORDER BY tasks.id DESC";

$tasks_stmt = $conn->query($tasks_sql);

$tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tasks - MediaFlow</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .task-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 25px;
        }

        .task-form-grid .full-width {
            grid-column: 1 / -1;
        }

        .task-form-grid button {
            grid-column: 1 / -1;
        }

        .task-status {
            display: inline-block;
            font-weight: 700;
            padding: 6px 10px;
            border-radius: 5px;
        }

        .task-status.pending {
            background: #F3D7C5;
            color: #91452D;
        }

        .task-status.in_progress {
            background: #E2F0ED;
            color: #527C78;
        }

        .task-status.completed {
            background: #DCE8D8;
            color: #34313B;
        }

        .task-action-form {
            margin-top: 10px;
        }

        .task-action-form button {
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            background: #B85C3B;
            color: white;
            cursor: pointer;
            font-weight: bold;
        }

        .task-action-form button:hover {
            background: #91452D;
        }

        .task-message {
            padding: 12px 15px;
            margin-bottom: 20px;
            border-radius: 5px;
        }

        .task-success {
            background: #E2F0ED;
            color: #315F59;
        }

        .task-error {
            background: #F3D7C5;
            color: #91452D;
        }

        @media (max-width: 700px) {
            .task-form-grid {
                grid-template-columns: 1fr;
            }

            .task-form-grid .full-width,
            .task-form-grid button {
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
            <a href="media.php">Media Assets</a>
            <a href="tasks.php" class="active">Tasks</a>
            <a href="calendar.php">Calendar</a>
            <a href="categories.php">Categories</a>
        </nav>

    </aside>

    <main class="dashboard-main">

        <header class="dashboard-header">

            <div>
                <h2>Task Management</h2>
                <p>Create and manage tasks assigned to media assets.</p>
            </div>

        </header>

        <!-- Messages -->

        <?php if (isset($_GET['success'])): ?>

            <p class="task-message task-success">

                <?php
                $success_messages = [
                    'task_created' => 'Task created successfully.',
                    'status_updated' => 'Task status updated successfully.'
                ];

                echo htmlspecialchars(
                    $success_messages[$_GET['success']] ?? 'Operation completed successfully.'
                );
                ?>

            </p>

        <?php elseif (isset($_GET['error'])): ?>

            <p class="task-message task-error">

                <?php

                $messages = [
                    'security' => 'Security verification failed. Please try again.',
                    'invalid_request' => 'Invalid request. Please try again.',
                    'invalid' => 'Please complete all required fields correctly.',
                    'invalid_input' => 'Please provide valid task information.',
                    'date' => 'Please enter valid start and due dates.',
                    'date_order' => 'The due date cannot be earlier than the start date.',
                    'invalid_date' => 'Please enter valid dates.',
                    'asset' => 'The selected media asset does not exist.',
                    'invalid_asset' => 'The selected media asset does not exist.',
                    'user' => 'The selected user does not exist.',
                    'invalid_user' => 'The selected user does not exist.',
                    'database' => 'Unable to create the task.',
                    'create_failed' => 'Unable to create the task.',
                    'invalid_task' => 'Invalid task selected.',
                    'not_found' => 'The requested task was not found.',
                    'invalid_transition' => 'That task status change is not allowed.',
                    'update_failed' => 'Unable to update the task status.'
                ];

                $error = $_GET['error'];

                echo htmlspecialchars(
                    $messages[$error] ?? 'An unexpected error occurred.'
                );

                ?>

            </p>

        <?php endif; ?>

        <!-- Create Task -->

        <section class="dashboard-section">

            <h3>Create New Task</h3>

            <div class="activity-container">

                <?php if (count($assets) > 0 && count($users) > 0): ?>

                    <form method="POST" action="tasks.php">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                        >

                        <input type="hidden" name="create_task" value="1">

                        <div class="task-form-grid">

                            <div>
                                <label for="asset_id">Media Asset</label>

                                <select name="asset_id" id="asset_id" required>

                                    <option value="">Select an asset</option>

                                    <?php foreach ($assets as $asset): ?>

                                        <option value="<?php echo (int) $asset['id']; ?>">
                                            <?php echo htmlspecialchars($asset['title']); ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div>
                                <label for="assigned_to">Assign To</label>

                                <select name="assigned_to" id="assigned_to" required>

                                    <option value="">Select a user</option>

                                    <?php foreach ($users as $user): ?>

                                        <option value="<?php echo (int) $user['id']; ?>">
                                            <?php echo htmlspecialchars($user['username']); ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div>
                                <label for="task_type">Task Type</label>

                                <input
                                    type="text"
                                    name="task_type"
                                    id="task_type"
                                    maxlength="50"
                                    placeholder="e.g. Video Editing"
                                    required
                                >
                            </div>

                            <div>
                                <label for="start_date">Planned Start Date</label>

                                <input
                                    type="date"
                                    name="start_date"
                                    id="start_date"
                                >
                            </div>

                            <div>
                                <label for="due_date">Due Date</label>

                                <input
                                    type="date"
                                    name="due_date"
                                    id="due_date"
                                >
                            </div>

                            <div class="full-width">
                                <label for="description">Description</label>

                                <textarea
                                    name="description"
                                    id="description"
                                    rows="4"
                                    placeholder="Describe the task..."
                                ></textarea>
                            </div>

                            <button type="submit">Create Task</button>

                        </div>

                    </form>

                <?php else: ?>

                    <p>Create at least one media asset and one user before creating tasks.</p>

                <?php endif; ?>

            </div>

        </section>

        <!-- Task List -->

        <section class="dashboard-section">

            <h3>All Tasks</h3>

            <div class="activity-container">

                <div class="table-container">

                    <table class="media-table">

                        <thead>
                            <tr>
                                <th>Task</th>
                                <th>Media Asset</th>
                                <th>Assigned To</th>
                                <th>Start Date</th>
                                <th>Due Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (count($tasks) > 0): ?>

                                <?php foreach ($tasks as $task): ?>

                                    <tr>

                                        <td>
                                            <?php echo htmlspecialchars($task['task_type']); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($task['asset_title']); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($task['assigned_username']); ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo $task['start_date']
                                                ? htmlspecialchars($task['start_date'])
                                                : 'Not set';
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo $task['due_date']
                                                ? htmlspecialchars($task['due_date'])
                                                : 'Not set';
                                            ?>
                                        </td>

                                        <td>

                                            <span class="task-status <?php echo htmlspecialchars($task['status']); ?>">
                                                <?php
                                                echo htmlspecialchars(
                                                    ucwords(str_replace('_', ' ', $task['status']))
                                                );
                                                ?>
                                            </span>

                                            <?php if ($task['status'] === 'pending' || $task['status'] === 'in_progress'): ?>

                                                <form
                                                    method="POST"
                                                    action="update_task.php"
                                                    class="task-action-form"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="task_id"
                                                        value="<?php echo (int) $task['id']; ?>"
                                                    >

                                                    <?php if ($task['status'] === 'pending'): ?>

                                                        <input
                                                            type="hidden"
                                                            name="status"
                                                            value="in_progress"
                                                        >

                                                        <button type="submit">
                                                            Start Task
                                                        </button>

                                                    <?php else: ?>

                                                        <input
                                                            type="hidden"
                                                            name="status"
                                                            value="completed"
                                                        >

                                                        <button type="submit">
                                                            Complete Task
                                                        </button>

                                                    <?php endif; ?>

                                                </form>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="6">No tasks have been created yet.</td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

    </main>

</div>

</body>
</html>