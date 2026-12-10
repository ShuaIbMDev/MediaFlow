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
    header("Location: media.php");
    exit();
}

// Validate CSRF token
if (
    !isset($_POST['csrf_token']) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    header("Location: media.php?error=invalid_request");
    exit();
}

// Get submitted values
$asset_id = filter_input(INPUT_POST, 'asset_id', FILTER_VALIDATE_INT);
$new_status = $_POST['new_status'] ?? '';

// Validate asset ID
if (!$asset_id || $asset_id <= 0) {
    header("Location: media.php?error=invalid_asset");
    exit();
}

// Allowed media status transitions
$transitions = [
    'ingested' => ['editing'],
    'editing' => ['under_review'],
    'under_review' => ['editing', 'approved'],
    'approved' => ['archived'],
    'archived' => []
];

try {

    $conn->beginTransaction();

    // Retrieve and lock current asset status
    $stmt = $conn->prepare("
        SELECT status
        FROM media_assets
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$asset_id]);

    $asset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asset) {
        $conn->rollBack();
        header("Location: media.php?error=not_found");
        exit();
    }

    $current_status = $asset['status'];

    // Validate transition
    if (
        !isset($transitions[$current_status]) ||
        !in_array($new_status, $transitions[$current_status], true)
    ) {
        $conn->rollBack();

        header("Location: view_media.php?id=" . $asset_id . "&error=invalid_transition");
        exit();
    }

    // Update media asset status
    $stmt = $conn->prepare("
        UPDATE media_assets
        SET status = ?
        WHERE id = ?
    ");

    $stmt->execute([$new_status, $asset_id]);

    // Record status change
    $stmt = $conn->prepare("
        INSERT INTO status_history
        (asset_id, changed_by, old_status, new_status)
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $asset_id,
        $_SESSION['user_id'],
        $current_status,
        $new_status
    ]);

    $conn->commit();

    header("Location: view_media.php?id=" . $asset_id . "&success=status_updated");
    exit();

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log("MediaFlow media status update failed: " . $e->getMessage());

    header("Location: view_media.php?id=" . $asset_id . "&error=update_failed");
    exit();

}

?>