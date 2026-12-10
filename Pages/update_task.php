<?php

session_start();

require_once __DIR__ . '/../config/db.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: tasks.php");
    exit();
}

// Validate CSRF token
if (
    !isset($_POST['csrf_token']) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    header("Location: tasks.php?error=invalid_request");
    exit();
}

// Validate task ID and requested status
$task_id = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
$new_status = $_POST['status'] ?? '';

if (!$task_id || $task_id <= 0) {
    header("Location: tasks.php?error=invalid_task");
    exit();
}

// Define allowed status transitions
$transitions = [
    'pending' => ['in_progress'],
    'in_progress' => ['completed'],
    'completed' => []
];

try {

    $conn->beginTransaction();

    // Lock the task while checking its current status
    $stmt = $conn->prepare("
        SELECT status
        FROM tasks
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$task_id]);

    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        $conn->rollBack();
        header("Location: tasks.php?error=not_found");
        exit();
    }

    $current_status = $task['status'];

    // Prevent invalid status transitions
    if (
        !isset($transitions[$current_status]) ||
        !in_array($new_status, $transitions[$current_status], true)
    ) {
        $conn->rollBack();
        header("Location: tasks.php?error=invalid_transition");
        exit();
    }

    // Update status and record the actual completion date and time
    $stmt = $conn->prepare("
        UPDATE tasks
        SET
            status = ?,
            completed_at = CASE
                WHEN ? = 'completed' THEN NOW()
                ELSE NULL
            END
        WHERE id = ?
    ");

    $stmt->execute([$new_status, $new_status, $task_id]);

    $conn->commit();

    header("Location: tasks.php?success=status_updated");
    exit();

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log("MediaFlow task update failed: " . $e->getMessage());

    header("Location: tasks.php?error=update_failed");
    exit();

}

?>