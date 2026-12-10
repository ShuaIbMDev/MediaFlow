<?php
session_start();

require_once __DIR__ . '/../config/db.php';

// Require login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Escape output
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Get selected month and year
$month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);

$month = ($month !== false && $month !== null && $month >= 1 && $month <= 12)
    ? $month
    : (int)date('n');

$year = ($year !== false && $year !== null && $year >= 2000 && $year <= 2100)
    ? $year
    : (int)date('Y');

$selectedDate = new DateTimeImmutable(
    sprintf('%04d-%02d-01', $year, $month)
);

$monthStart = $selectedDate->format('Y-m-01');
$monthEnd = $selectedDate->format('Y-m-t');
$daysInMonth = (int)$selectedDate->format('t');

// Selected year boundaries
$yearStart = sprintf('%04d-01-01', $year);
$yearEnd = sprintf('%04d-12-31', $year);

// Monday = 0, Sunday = 6
$firstDayOffset = (int)$selectedDate->format('N') - 1;

// Previous and next month
$previousMonth = $selectedDate->modify('-1 month');
$nextMonth = $selectedDate->modify('+1 month');

// Fetch scheduled tasks that overlap the selected month
$scheduledQuery = "
    SELECT
        tasks.id,
        tasks.task_type,
        tasks.description,
        tasks.start_date,
        tasks.due_date,
        tasks.status,
        media_assets.title AS asset_title,
        users.username AS assigned_username
    FROM tasks
    INNER JOIN media_assets
        ON tasks.asset_id = media_assets.id
    INNER JOIN users
        ON tasks.assigned_to = users.id
    WHERE
        (tasks.start_date IS NOT NULL OR tasks.due_date IS NOT NULL)
        AND COALESCE(tasks.start_date, tasks.due_date) <= :month_end
        AND COALESCE(tasks.due_date, tasks.start_date) >= :month_start
    ORDER BY
        COALESCE(tasks.start_date, tasks.due_date) ASC,
        tasks.id ASC
";

$stmt = $conn->prepare($scheduledQuery);
$stmt->execute([
    ':month_start' => $monthStart,
    ':month_end' => $monthEnd
]);

$scheduledTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch tasks without either date
$unscheduledQuery = "
    SELECT
        tasks.id,
        tasks.task_type,
        tasks.description,
        tasks.status,
        media_assets.title AS asset_title,
        users.username AS assigned_username
    FROM tasks
    INNER JOIN media_assets
        ON tasks.asset_id = media_assets.id
    INNER JOIN users
        ON tasks.assigned_to = users.id
    WHERE tasks.start_date IS NULL
      AND tasks.due_date IS NULL
    ORDER BY tasks.id DESC
";

$unscheduledTasks = $conn->query($unscheduledQuery)->fetchAll(PDO::FETCH_ASSOC);

// Fetch workload statistics for every employee
$workloadQuery = "
    SELECT
        users.id,
        users.username,
        COUNT(tasks.id) AS total_tasks,
        SUM(CASE WHEN tasks.status = 'pending' THEN 1 ELSE 0 END) AS pending_tasks,
        SUM(CASE WHEN tasks.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
        SUM(CASE WHEN tasks.status = 'completed' THEN 1 ELSE 0 END) AS completed_tasks
    FROM users
    LEFT JOIN tasks
        ON users.id = tasks.assigned_to
    GROUP BY users.id, users.username
    ORDER BY users.username ASC
";

$workloadStmt = $conn->query($workloadQuery);
$employeeWorkloads = $workloadStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch yearly task statistics
$yearlyQuery = "
    SELECT
        COUNT(*) AS total_tasks,

        SUM(
            CASE WHEN tasks.status = 'pending'
            THEN 1 ELSE 0 END
        ) AS pending_tasks,

        SUM(
            CASE WHEN tasks.status = 'in_progress'
            THEN 1 ELSE 0 END
        ) AS in_progress_tasks,

        SUM(
            CASE WHEN tasks.status = 'completed'
            THEN 1 ELSE 0 END
        ) AS completed_tasks,

        SUM(
            CASE
                WHEN tasks.due_date IS NOT NULL
                 AND tasks.due_date < CURDATE()
                 AND tasks.status != 'completed'
                 AND tasks.due_date BETWEEN :year_start_overdue AND :year_end_overdue
                THEN 1
                ELSE 0
            END
        ) AS overdue_tasks

    FROM tasks

    WHERE
        (tasks.start_date IS NOT NULL OR tasks.due_date IS NOT NULL)
        AND COALESCE(tasks.start_date, tasks.due_date) <= :year_end
        AND COALESCE(tasks.due_date, tasks.start_date) >= :year_start
";

$yearlyStmt = $conn->prepare($yearlyQuery);

$yearlyStmt->execute([
    ':year_start' => $yearStart,
    ':year_end' => $yearEnd,
    ':year_start_overdue' => $yearStart,
    ':year_end_overdue' => $yearEnd
]);

$yearlyOverview = $yearlyStmt->fetch(PDO::FETCH_ASSOC);

$yearlyTotal = (int)$yearlyOverview['total_tasks'];
$yearlyPending = (int)$yearlyOverview['pending_tasks'];
$yearlyInProgress = (int)$yearlyOverview['in_progress_tasks'];
$yearlyCompleted = (int)$yearlyOverview['completed_tasks'];
$yearlyOverdue = (int)$yearlyOverview['overdue_tasks'];

$completionPercentage = $yearlyTotal > 0
    ? round(($yearlyCompleted / $yearlyTotal) * 100, 1)
    : 0;

// Organise scheduled tasks by calendar day
$calendarTasks = [];

foreach ($scheduledTasks as $task) {

    $startValue = $task['start_date'] ?: $task['due_date'];
    $endValue = $task['due_date'] ?: $task['start_date'];

    $startDate = new DateTimeImmutable($startValue);
    $endDate = new DateTimeImmutable($endValue);

    // Ensure the range is valid
    if ($endDate < $startDate) {
        $endDate = $startDate;
    }

    $currentDate = max(
        $startDate,
        new DateTimeImmutable($monthStart)
    );

    $lastDate = min(
        $endDate,
        new DateTimeImmutable($monthEnd)
    );

    while ($currentDate <= $lastDate) {

        $day = (int)$currentDate->format('j');

        if (!isset($calendarTasks[$day])) {
            $calendarTasks[$day] = [];
        }

        $calendarTasks[$day][] = $task;

        $currentDate = $currentDate->modify('+1 day');
    }
}

// Monthly task statistics
$monthlyCounts = [
    'pending' => 0,
    'in_progress' => 0,
    'completed' => 0
];

foreach ($scheduledTasks as $task) {
    if (isset($monthlyCounts[$task['status']])) {
        $monthlyCounts[$task['status']]++;
    }
}

$totalScheduled = count($scheduledTasks);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Production Calendar | MediaFlow</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .calendar-page {
            width: 100%;
        }

        .calendar-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
        }

        .calendar-heading h1 {
            margin-bottom: 5px;
        }

        .calendar-navigation {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .calendar-navigation a {
            text-decoration: none;
            padding: 9px 14px;
            border: 1px solid #527C78;
            border-radius: 5px;
            color: #34313B;
            background: #F3D7C5;
            font-weight: bold;
        }

        .calendar-navigation a:hover {
            background: #E2F0ED;
        }

        .calendar-navigation .today-button {
            background: #B85C3B;
            color: white;
            border-color: #B85C3B;
        }

        .calendar-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .calendar-summary-card {
            background: #F3D7C5;
            border: 1px solid #527C78;
            border-radius: 7px;
            padding: 15px;
        }

        .calendar-summary-card p {
            margin: 0 0 7px;
            color: #45404B;
        }

        .calendar-summary-card h2 {
            margin: 0;
            font-size: 25px;
            color: #34313B;
        }

        /* Yearly overview */

        .yearly-section {
            margin-bottom: 25px;
        }

        .yearly-section > p {
            color: #45404B;
        }

        .yearly-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-top: 15px;
        }

        .yearly-card {
            background: #F3D7C5;
            border: 1px solid #527C78;
            border-radius: 7px;
            padding: 15px;
        }

        .yearly-card p {
            margin: 0 0 7px;
            color: #45404B;
        }

        .yearly-card h3 {
            margin: 0;
            font-size: 25px;
            color: #34313B;
        }

        .yearly-progress-container {
            margin-top: 18px;
            background: #E2F0ED;
            border: 1px solid #527C78;
            border-radius: 7px;
            padding: 15px;
        }

        .yearly-progress-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 10px;
        }

        .yearly-progress-heading strong {
            color: #34313B;
        }

        .yearly-progress-track {
            width: 100%;
            height: 17px;
            background: #FFFFFF;
            border: 1px solid #527C78;
            border-radius: 10px;
            overflow: hidden;
        }

        .yearly-progress-fill {
            height: 100%;
            background: #47875B;
            border-radius: 10px;
            transition: width 0.3s ease;
        }

        .yearly-note {
            margin-top: 10px;
            font-size: 13px;
            color: #716574;
        }

        /* Employee workload */

        .workload-section {
            margin-bottom: 25px;
        }

        .workload-section > p {
            color: #45404B;
        }

        .workload-container {
            background: #F3D7C5;
            border: 1px solid #527C78;
            border-radius: 7px;
            padding: 15px;
            overflow-x: auto;
        }

        .workload-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
        }

        .workload-table th,
        .workload-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #527C78;
        }

        .workload-table th {
            background: #E2F0ED;
            color: #34313B;
        }

        .workload-table tr:last-child td {
            border-bottom: none;
        }

        .workload-number {
            font-weight: bold;
        }

        .workload-total {
            font-weight: bold;
            color: #34313B;
        }

        .workload-empty {
            text-align: center;
            padding: 20px;
            color: #716574;
        }

        .calendar-container {
            background: #F3D7C5;
            border: 1px solid #527C78;
            border-radius: 7px;
            padding: 15px;
            overflow-x: auto;
        }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            min-width: 650px;
            border-top: 1px solid #527C78;
            border-left: 1px solid #527C78;
        }

        .calendar-weekday {
            text-align: center;
            font-weight: bold;
            padding: 12px 5px;
            background: #E2F0ED;
            border-right: 1px solid #527C78;
            border-bottom: 1px solid #527C78;
        }

        .calendar-day {
            min-height: 135px;
            padding: 7px;
            border-right: 1px solid #527C78;
            border-bottom: 1px solid #527C78;
            background: #F3D7C5;
        }

        .calendar-day.empty {
            background: #E8DAD3;
        }

        .calendar-day.today {
            background: #E2F0ED;
        }

        .calendar-day-number {
            font-weight: bold;
            margin-bottom: 7px;
            color: #34313B;
        }

        .calendar-task {
            display: block;
            width: 100%;
            text-align: left;
            border: none;
            border-left: 4px solid;
            border-radius: 4px;
            padding: 6px;
            margin-bottom: 5px;
            cursor: pointer;
            font-size: 12px;
            color: #34313B;
            overflow-wrap: anywhere;
        }

        .calendar-task strong {
            display: block;
            margin-bottom: 3px;
        }

        .calendar-task span {
            display: block;
            font-size: 11px;
        }

        .calendar-task.pending {
            background: #F5E7B8;
            border-left-color: #C69B27;
        }

        .calendar-task.in_progress {
            background: #D5E5F5;
            border-left-color: #477EAD;
        }

        .calendar-task.completed {
            background: #D5EBDD;
            border-left-color: #47875B;
        }

        .calendar-task:hover {
            filter: brightness(0.95);
        }

        .calendar-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin: 15px 0 5px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
        }

        .legend-colour {
            width: 13px;
            height: 13px;
            border-radius: 3px;
        }

        .unscheduled-section {
            margin-top: 25px;
        }

        .unscheduled-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin-top: 12px;
        }

        .unscheduled-card {
            background: #F3D7C5;
            border: 1px solid #527C78;
            border-radius: 6px;
            padding: 13px;
        }

        .unscheduled-card h3 {
            margin: 0 0 7px;
            font-size: 16px;
        }

        .unscheduled-card p {
            margin: 5px 0;
            font-size: 13px;
        }

        .calendar-status {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            margin-top: 7px;
        }

        .calendar-status.pending {
            background: #F5E7B8;
        }

        .calendar-status.in_progress {
            background: #D5E5F5;
        }

        .calendar-status.completed {
            background: #D5EBDD;
        }

        .task-dialog {
            width: min(450px, calc(100% - 30px));
            border: 1px solid #527C78;
            border-radius: 8px;
            padding: 22px;
            background: #F3D7C5;
            color: #34313B;
        }

        .task-dialog::backdrop {
            background: rgba(0, 0, 0, 0.45);
        }

        .task-dialog h2 {
            margin-top: 0;
        }

        .task-dialog p {
            margin: 10px 0;
            overflow-wrap: anywhere;
        }

        .dialog-close {
            margin-top: 15px;
            padding: 9px 16px;
            border: none;
            border-radius: 5px;
            background: #B85C3B;
            color: white;
            cursor: pointer;
        }

        .calendar-empty {
            text-align: center;
            padding: 25px 10px;
            color: #716574;
        }

        @media (max-width: 700px) {
            .calendar-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .yearly-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .calendar-heading {
                align-items: flex-start;
            }

            .calendar-navigation {
                flex-wrap: wrap;
            }
        }

        @media (max-width: 420px) {
            .yearly-summary {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="dashboard-layout">

    <aside class="sidebar">

        <h2>MediaFlow</h2>

        <nav class="sidebar-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="media.php">Media Assets</a>
            <a href="tasks.php">Tasks</a>
            <a href="calendar.php" class="active">Calendar</a>
            <a href="categories.php">Categories</a>
        </nav>

    </aside>

    <main class="dashboard-main">

        <div class="calendar-page">

            <div class="calendar-heading">

                <div>
                    <h1>Production Calendar</h1>
                    <p>View scheduled work, deadlines and team activities.</p>
                </div>

                <div class="calendar-navigation">

                    <a href="?month=<?php echo $previousMonth->format('n'); ?>&year=<?php echo $previousMonth->format('Y'); ?>">
                        &lt; Previous
                    </a>

                    <a class="today-button" href="calendar.php">
                        Today
                    </a>

                    <a href="?month=<?php echo $nextMonth->format('n'); ?>&year=<?php echo $nextMonth->format('Y'); ?>">
                        Next &gt;
                    </a>

                </div>

            </div>

            <!-- Monthly task summary -->

            <section class="calendar-summary">

                <div class="calendar-summary-card">
                    <p>Scheduled Tasks</p>
                    <h2><?php echo $totalScheduled; ?></h2>
                </div>

                <div class="calendar-summary-card">
                    <p>Pending</p>
                    <h2><?php echo $monthlyCounts['pending']; ?></h2>
                </div>

                <div class="calendar-summary-card">
                    <p>In Progress</p>
                    <h2><?php echo $monthlyCounts['in_progress']; ?></h2>
                </div>

                <div class="calendar-summary-card">
                    <p>Completed</p>
                    <h2><?php echo $monthlyCounts['completed']; ?></h2>
                </div>

            </section>

            <!-- Yearly overview -->

            <section class="yearly-section">

                <h2>Yearly Overview - <?php echo $year; ?></h2>

                <p>
                    Annual summary of scheduled tasks for the selected calendar year.
                </p>

                <div class="yearly-summary">

                    <div class="yearly-card">
                        <p>Total Tasks Planned</p>
                        <h3><?php echo $yearlyTotal; ?></h3>
                    </div>

                    <div class="yearly-card">
                        <p>Completed Tasks</p>
                        <h3><?php echo $yearlyCompleted; ?></h3>
                    </div>

                    <div class="yearly-card">
                        <p>Pending Tasks</p>
                        <h3><?php echo $yearlyPending; ?></h3>
                    </div>

                    <div class="yearly-card">
                        <p>In Progress</p>
                        <h3><?php echo $yearlyInProgress; ?></h3>
                    </div>

                    <div class="yearly-card">
                        <p>Overdue Tasks</p>
                        <h3><?php echo $yearlyOverdue; ?></h3>
                    </div>

                    <div class="yearly-card">
                        <p>Completion Rate</p>
                        <h3><?php echo $completionPercentage; ?>%</h3>
                    </div>

                </div>

                <div class="yearly-progress-container">

                    <div class="yearly-progress-heading">
                        <strong>Annual Task Completion</strong>

                        <strong>
                            <?php echo $completionPercentage; ?>%
                        </strong>
                    </div>

                    <div
                        class="yearly-progress-track"
                        role="progressbar"
                        aria-label="Annual task completion"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="<?php echo $completionPercentage; ?>"
                    >

                        <div
                            class="yearly-progress-fill"
                            style="width: <?php echo $completionPercentage; ?>%;"
                        ></div>

                    </div>

                    <p class="yearly-note">
                        Completion rate is calculated using completed tasks divided
                        by total scheduled tasks for <?php echo $year; ?>.
                        Unscheduled tasks are excluded.
                    </p>

                </div>

            </section>

            <!-- Employee workload overview -->

            <section class="workload-section">

                <h2>Employee Workload</h2>

                <p>
                    Overview of all tasks assigned to each employee.
                </p>

                <div class="workload-container">

                    <?php if (count($employeeWorkloads) > 0): ?>

                        <table class="workload-table">

                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Total Tasks</th>
                                    <th>Pending</th>
                                    <th>In Progress</th>
                                    <th>Completed</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($employeeWorkloads as $employee): ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?php echo e($employee['username']); ?>
                                            </strong>
                                        </td>

                                        <td class="workload-total">
                                            <?php echo (int)$employee['total_tasks']; ?>
                                        </td>

                                        <td class="workload-number">
                                            <?php echo (int)$employee['pending_tasks']; ?>
                                        </td>

                                        <td class="workload-number">
                                            <?php echo (int)$employee['in_progress_tasks']; ?>
                                        </td>

                                        <td class="workload-number">
                                            <?php echo (int)$employee['completed_tasks']; ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    <?php else: ?>

                        <div class="workload-empty">
                            No employees are registered yet.
                        </div>

                    <?php endif; ?>

                </div>

            </section>

            <!-- Monthly calendar -->

            <section class="calendar-container">

                <h2>
                    <?php echo e($selectedDate->format('F Y')); ?>
                </h2>

                <div class="calendar-grid">

                    <?php
                    $weekdays = [
                        'Monday',
                        'Tuesday',
                        'Wednesday',
                        'Thursday',
                        'Friday',
                        'Saturday',
                        'Sunday'
                    ];

                    foreach ($weekdays as $weekday):
                    ?>

                        <div class="calendar-weekday">
                            <?php echo $weekday; ?>
                        </div>

                    <?php endforeach; ?>


                    <?php
                    // Empty cells before the first day
                    for ($i = 0; $i < $firstDayOffset; $i++):
                    ?>

                        <div class="calendar-day empty"></div>

                    <?php endfor; ?>


                    <?php
                    // Display every day of the selected month
                    for ($day = 1; $day <= $daysInMonth; $day++):

                        $dateString = sprintf(
                            '%04d-%02d-%02d',
                            $year,
                            $month,
                            $day
                        );

                        $isToday = $dateString === date('Y-m-d');

                        $dayTasks = $calendarTasks[$day] ?? [];
                    ?>

                        <div class="calendar-day <?php echo $isToday ? 'today' : ''; ?>">

                            <div class="calendar-day-number">
                                <?php echo $day; ?>

                                <?php if ($isToday): ?>
                                    <small>Today</small>
                                <?php endif; ?>
                            </div>

                            <?php foreach ($dayTasks as $task): ?>

                                <button
                                    type="button"
                                    class="calendar-task <?php echo e($task['status']); ?>"

                                    data-type="<?php echo e($task['task_type']); ?>"
                                    data-asset="<?php echo e($task['asset_title']); ?>"
                                    data-assigned="<?php echo e($task['assigned_username']); ?>"
                                    data-start="<?php echo e($task['start_date'] ?: 'Not specified'); ?>"
                                    data-due="<?php echo e($task['due_date'] ?: 'Not specified'); ?>"
                                    data-status="<?php echo e(ucwords(str_replace('_', ' ', $task['status']))); ?>"
                                    data-description="<?php echo e($task['description'] ?: 'No description provided.'); ?>"
                                >

                                    <strong>
                                        <?php echo e($task['task_type']); ?>
                                    </strong>

                                    <span>
                                        <?php echo e($task['assigned_username']); ?>
                                    </span>

                                </button>

                            <?php endforeach; ?>

                        </div>

                    <?php endfor; ?>


                    <?php
                    // Complete the final week with empty cells
                    $totalCells = $firstDayOffset + $daysInMonth;
                    $remainingCells = (7 - ($totalCells % 7)) % 7;

                    for ($i = 0; $i < $remainingCells; $i++):
                    ?>

                        <div class="calendar-day empty"></div>

                    <?php endfor; ?>

                </div>


                <div class="calendar-legend">

                    <div class="legend-item">
                        <span class="legend-colour" style="background: #C69B27;"></span>
                        Pending
                    </div>

                    <div class="legend-item">
                        <span class="legend-colour" style="background: #477EAD;"></span>
                        In Progress
                    </div>

                    <div class="legend-item">
                        <span class="legend-colour" style="background: #47875B;"></span>
                        Completed
                    </div>

                </div>

            </section>


            <!-- Unscheduled tasks -->

            <section class="unscheduled-section">

                <h2>Unscheduled Tasks</h2>

                <p>Tasks that do not yet have a planned start date or deadline.</p>

                <?php if (count($unscheduledTasks) > 0): ?>

                    <div class="unscheduled-list">

                        <?php foreach ($unscheduledTasks as $task): ?>

                            <div class="unscheduled-card">

                                <h3><?php echo e($task['task_type']); ?></h3>

                                <p>
                                    <strong>Media Asset:</strong>
                                    <?php echo e($task['asset_title']); ?>
                                </p>

                                <p>
                                    <strong>Assigned To:</strong>
                                    <?php echo e($task['assigned_username']); ?>
                                </p>

                                <span class="calendar-status <?php echo e($task['status']); ?>">
                                    <?php echo e(ucwords(str_replace('_', ' ', $task['status']))); ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="calendar-empty">
                        All tasks currently have at least one scheduled date.
                    </div>

                <?php endif; ?>

            </section>

        </div>

    </main>

</div>


<!-- Task details dialog -->

<dialog id="taskDialog" class="task-dialog">

    <h2 id="dialogTaskType">Task Details</h2>

    <p>
        <strong>Media Asset:</strong>
        <span id="dialogAsset"></span>
    </p>

    <p>
        <strong>Assigned To:</strong>
        <span id="dialogAssigned"></span>
    </p>

    <p>
        <strong>Planned Start:</strong>
        <span id="dialogStart"></span>
    </p>

    <p>
        <strong>Deadline:</strong>
        <span id="dialogDue"></span>
    </p>

    <p>
        <strong>Status:</strong>
        <span id="dialogStatus"></span>
    </p>

    <p>
        <strong>Description:</strong>
        <span id="dialogDescription"></span>
    </p>

    <button type="button" class="dialog-close" id="closeDialog">
        Close
    </button>

</dialog>


<script>
const taskDialog = document.getElementById('taskDialog');

document.querySelectorAll('.calendar-task').forEach(button => {

    button.addEventListener('click', () => {

        document.getElementById('dialogTaskType').textContent =
            button.dataset.type;

        document.getElementById('dialogAsset').textContent =
            button.dataset.asset;

        document.getElementById('dialogAssigned').textContent =
            button.dataset.assigned;

        document.getElementById('dialogStart').textContent =
            button.dataset.start;

        document.getElementById('dialogDue').textContent =
            button.dataset.due;

        document.getElementById('dialogStatus').textContent =
            button.dataset.status;

        document.getElementById('dialogDescription').textContent =
            button.dataset.description;

        taskDialog.showModal();
    });

});

document.getElementById('closeDialog').addEventListener('click', () => {
    taskDialog.close();
});

taskDialog.addEventListener('click', event => {
    if (event.target === taskDialog) {
        taskDialog.close();
    }
});
</script>

</body>
</html>