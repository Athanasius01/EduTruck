<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_login();
$allowedRoles = ['admin', 'teacher', 'dod', 'student', 'parent'];
if (!in_array($u['role'], $allowedRoles, true)) {
    http_response_code(403);
    exit('Access denied.');
}
$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
$dateValue = DateTime::createFromFormat('!Y-m-d', $selectedDate);
$error = '';
$message = '';

if (!$dateValue || $dateValue->format('Y-m-d') !== $selectedDate) {
    $selectedDate = date('Y-m-d');
    $error = 'Invalid date. Showing today instead.';
}

$isTeacher = $u['role'] === 'teacher';
$canMarkAttendance = can_record_attendance($u);
$isSchoolStaff = $u['role'] === 'admin' || $canMarkAttendance;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (!$canMarkAttendance) {
        http_response_code(403);
        exit('Only Teachers and Directors of Discipline can record attendance.');
    }

    $attendanceDate = trim($_POST['attendance_date'] ?? '');
    $validDate = DateTime::createFromFormat('!Y-m-d', $attendanceDate);

    if (!$validDate || $validDate->format('Y-m-d') !== $attendanceDate) {
        $error = 'Please enter a valid attendance date.';
    } elseif (($_POST['action'] ?? 'single') === 'bulk') {
        $attendanceInput = $_POST['attendance'] ?? null;
        if (!is_array($attendanceInput) || !$attendanceInput || count($attendanceInput) > 1000) {
            $error = 'The class attendance list is invalid.';
        } else {
            $studentIds = [];
            $selectedStatuses = [];
            foreach ($attendanceInput as $id => $status) {
                if (!ctype_digit((string)$id) || !is_string($status) || !in_array($status, ['', 'present', 'absent', 'late'], true)) {
                    $error = 'The class attendance list contains an invalid entry.';
                    break;
                }
                $studentIds[] = (int)$id;
                if ($status !== '') {
                    $selectedStatuses[(int)$id] = $status;
                }
            }

            if ($error === '' && !$selectedStatuses) {
                $error = 'Choose a status for at least one student.';
            }

            if ($error === '') {
                $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
                if ($isTeacher) {
                    $assigned = all(
                        'SELECT u.id
                         FROM users u
                         JOIN teacher_students ts ON ts.student_id = u.id AND ts.teacher_id = ?
                         WHERE u.role = ? AND u.status = ? AND u.id IN (' . $placeholders . ')',
                        array_merge([(int)$u['id'], 'student', 'approved'], $studentIds)
                    );
                } else {
                    $assigned = all(
                        'SELECT id FROM users
                         WHERE role = ? AND status = ? AND id IN (' . $placeholders . ')',
                        array_merge(['student', 'approved'], $studentIds)
                    );
                }

                if (count($assigned) !== count(array_unique($studentIds))) {
                    $error = $isTeacher
                        ? 'One or more selected students are not in your approved roster.'
                        : 'One or more selected users are not approved students.';
                } else {
                    $pdo = db();
                    $saveAttendance = $pdo->prepare(
                        'INSERT INTO attendance (student_id, marked_by, attendance_date, status)
                         VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE marked_by = VALUES(marked_by), status = VALUES(status)'
                    );
                    $pdo->beginTransaction();
                    try {
                        foreach ($selectedStatuses as $id => $status) {
                            $saveAttendance->execute([(int)$id, (int)$u['id'], $attendanceDate, $status]);
                        }
                        $pdo->commit();
                    } finally {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    }
                    $selectedDate = $attendanceDate;
                    $message = count($selectedStatuses) . ' attendance record(s) saved for ' . $attendanceDate . '.';
                }
            }
        }
    } else {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['present', 'absent', 'late'], true)) {
            $error = 'Invalid attendance status.';
        } else {
            if ($isTeacher) {
                $student = one(
                    'SELECT u.id
                     FROM users u
                     JOIN teacher_students ts ON ts.student_id = u.id AND ts.teacher_id = ?
                     WHERE u.id = ? AND u.role = ? AND u.status = ?',
                    [(int)$u['id'], $studentId, 'student', 'approved']
                );
            } else {
                $student = one(
                    'SELECT id FROM users WHERE id = ? AND role = ? AND status = ?',
                    [$studentId, 'student', 'approved']
                );
            }

            if (!$student) {
                $error = 'Choose an approved student from your roster.';
            } else {
                q(
                    'INSERT INTO attendance (student_id, marked_by, attendance_date, status)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE marked_by = VALUES(marked_by), status = VALUES(status)',
                    [$studentId, (int)$u['id'], $attendanceDate, $status]
                );
                $selectedDate = $attendanceDate;
                $message = 'Attendance saved for ' . $attendanceDate . '.';
            }
        }
    }
}

$students = [];
if ($canMarkAttendance) {
    if ($isTeacher) {
        $students = all(
            'SELECT u.id, u.name
             FROM teacher_students ts
             JOIN users u ON u.id = ts.student_id
             WHERE ts.teacher_id = ? AND u.role = ? AND u.status = ?
             ORDER BY u.name',
            [(int)$u['id'], 'student', 'approved']
        );
    } else {
        $students = all(
            'SELECT id, name FROM users WHERE role = ? AND status = ? ORDER BY name LIMIT 1000',
            ['student', 'approved']
        );
    }
}

$rows = [];
$statusCounts = ['present' => 0, 'absent' => 0, 'late' => 0];
$weekRows = [];

if ($u['role'] === 'admin') {
    $statusRows = all(
        'SELECT status, COUNT(*) AS total FROM attendance WHERE attendance_date = ? GROUP BY status',
        [$selectedDate]
    );
    $rows = all(
        'SELECT a.student_id, a.attendance_date, a.status, u.name
         FROM attendance a JOIN users u ON u.id = a.student_id
         WHERE a.attendance_date = ?
         ORDER BY u.name',
        [$selectedDate]
    );
    $weekRows = all(
        'SELECT attendance_date,
                SUM(status = ?) AS present_count,
                SUM(status = ?) AS absent_count,
                SUM(status = ?) AS late_count
         FROM attendance
         WHERE attendance_date >= DATE_SUB(?, INTERVAL 6 DAY) AND attendance_date <= ?
         GROUP BY attendance_date ORDER BY attendance_date',
        ['present', 'absent', 'late', $selectedDate, $selectedDate]
    );
} elseif ($isTeacher) {
    $statusRows = all(
        'SELECT a.status, COUNT(*) AS total
         FROM attendance a JOIN teacher_students ts ON ts.student_id = a.student_id
         WHERE ts.teacher_id = ? AND a.attendance_date = ?
         GROUP BY a.status',
        [(int)$u['id'], $selectedDate]
    );
    $rows = all(
        'SELECT a.student_id, a.attendance_date, a.status, u.name
         FROM attendance a
         JOIN users u ON u.id = a.student_id
         JOIN teacher_students ts ON ts.student_id = a.student_id
         WHERE ts.teacher_id = ? AND a.attendance_date = ?
         ORDER BY u.name',
        [(int)$u['id'], $selectedDate]
    );
    $weekRows = all(
        'SELECT a.attendance_date,
                SUM(a.status = ?) AS present_count,
                SUM(a.status = ?) AS absent_count,
                SUM(a.status = ?) AS late_count
         FROM attendance a
         JOIN teacher_students ts ON ts.student_id = a.student_id
         WHERE ts.teacher_id = ?
           AND a.attendance_date >= DATE_SUB(?, INTERVAL 6 DAY)
           AND a.attendance_date <= ?
         GROUP BY a.attendance_date ORDER BY a.attendance_date',
        ['present', 'absent', 'late', (int)$u['id'], $selectedDate, $selectedDate]
    );
} elseif ($u['role'] === 'dod') {
    $statusRows = all(
        'SELECT status, COUNT(*) AS total FROM attendance WHERE attendance_date = ? GROUP BY status',
        [$selectedDate]
    );
    $rows = all(
        'SELECT a.student_id, a.attendance_date, a.status, u.name
         FROM attendance a JOIN users u ON u.id = a.student_id
         WHERE a.attendance_date = ? ORDER BY u.name',
        [$selectedDate]
    );
    $weekRows = all(
        'SELECT attendance_date,
                SUM(status = ?) AS present_count,
                SUM(status = ?) AS absent_count,
                SUM(status = ?) AS late_count
         FROM attendance
         WHERE attendance_date >= DATE_SUB(?, INTERVAL 6 DAY) AND attendance_date <= ?
         GROUP BY attendance_date ORDER BY attendance_date',
        ['present', 'absent', 'late', $selectedDate, $selectedDate]
    );
} elseif ($u['role'] === 'student') {
    $rows = all(
        'SELECT a.student_id, a.attendance_date, a.status, u.name
         FROM attendance a JOIN users u ON u.id = a.student_id
         WHERE a.student_id = ? AND a.attendance_date = ?
         ORDER BY a.attendance_date DESC',
        [(int)$u['id'], $selectedDate]
    );
} elseif ($u['role'] === 'parent') {
    $rows = all(
        'SELECT a.student_id, a.attendance_date, a.status, u.name
         FROM attendance a
         JOIN users u ON u.id = a.student_id
         JOIN parent_students ps ON ps.student_id = u.id
         WHERE ps.parent_id = ? AND a.attendance_date = ?
         ORDER BY u.name',
        [(int)$u['id'], $selectedDate]
    );
}

if ($isSchoolStaff) {
    foreach ($statusRows as $statusRow) {
        $statusCounts[$statusRow['status']] = (int)$statusRow['total'];
    }
}

$totalForDate = array_sum($statusCounts);
$statusByStudent = [];
foreach ($rows as $row) {
    $statusByStudent[(int)$row['student_id']] = $row['status'];
}
$piePresent = $totalForDate ? $statusCounts['present'] / $totalForDate * 100 : 0;
$pieAbsent = $totalForDate ? $piePresent + $statusCounts['absent'] / $totalForDate * 100 : 0;
$chartStyle = $totalForDate
    ? sprintf(
        'conic-gradient(#159570 0%% %.2f%%, #e0a12d %.2f%% %.2f%%, #d95368 %.2f%% 100%%)',
        $piePresent,
        $piePresent,
        $pieAbsent,
        $pieAbsent
    )
    : 'conic-gradient(#e5eaf2 0 100%)';

$weekData = [];
foreach ($weekRows as $weekRow) {
    $weekData[$weekRow['attendance_date']] = [
        'present' => (int)$weekRow['present_count'],
        'absent' => (int)$weekRow['absent_count'],
        'late' => (int)$weekRow['late_count'],
    ];
}
$weekDates = [];
$maxWeekCount = 0;
for ($dayOffset = 6; $dayOffset >= 0; $dayOffset--) {
    $day = (new DateTimeImmutable($selectedDate))->modify('-' . $dayOffset . ' days')->format('Y-m-d');
    $weekDates[$day] = $weekData[$day] ?? ['present' => 0, 'absent' => 0, 'late' => 0];
    $maxWeekCount = max($maxWeekCount, array_sum($weekDates[$day]));
}

page_start('Attendance');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Daily records</p>
        <h1>Student attendance</h1>
        <p>Track attendance and review daily and weekly statistics.</p>
    </div>
</section>

<?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="notice notice-success" role="status"><?= e($message) ?></p><?php endif; ?>

<?php if ($isSchoolStaff): ?>
    <section class="panel">
        <div class="section-toolbar">
            <div>
                <h2>Attendance statistics</h2>
                <p class="muted">Daily status mix and a seven-day trend for <?= in_array($u['role'], ['admin', 'dod'], true) ? 'the school' : 'your roster' ?>.</p>
            </div>
            <form method="get" class="date-filter">
                <label for="attendance-report-date">Report date</label>
                <input id="attendance-report-date" type="date" name="date" value="<?= e($selectedDate) ?>">
                <button type="submit">View</button>
            </form>
        </div>
        <div class="attendance-charts">
            <div class="chart-card">
                <h3>Status mix · <?= e($selectedDate) ?></h3>
                <div class="donut-chart" role="img" aria-label="Attendance status totals for <?= e($selectedDate) ?>: <?= $statusCounts['present'] ?> present, <?= $statusCounts['absent'] ?> absent, <?= $statusCounts['late'] ?> late." style="background: <?= e($chartStyle) ?>">
                    <span><strong><?= $totalForDate ?></strong><small>records</small></span>
                </div>
                <ul class="chart-legend">
                    <li><i class="legend-dot present"></i>Present <strong><?= $statusCounts['present'] ?></strong></li>
                    <li><i class="legend-dot absent"></i>Absent <strong><?= $statusCounts['absent'] ?></strong></li>
                    <li><i class="legend-dot late"></i>Late <strong><?= $statusCounts['late'] ?></strong></li>
                </ul>
            </div>
            <div class="chart-card trend-card">
                <h3>Seven-day attendance trend</h3>
                <div class="histogram" role="img" aria-label="Seven-day attendance totals: <?php foreach ($weekDates as $day => $counts): ?><?= e(date('D M j', strtotime($day))) ?>: <?= $counts['present'] ?> present, <?= $counts['absent'] ?> absent, <?= $counts['late'] ?> late. <?php endforeach; ?>">
                    <?php foreach ($weekDates as $day => $counts): ?>
                        <?php $dayTotal = array_sum($counts); ?>
                        <div class="histogram-day">
                            <span class="histogram-total"><?= $dayTotal ?: '' ?></span>
                            <div class="histogram-bars">
                                <span class="histogram-bar present" style="height: <?= $dayTotal ? max(4, round($counts['present'] / max(1, $maxWeekCount) * 100)) : 0 ?>%"></span>
                                <span class="histogram-bar absent" style="height: <?= $dayTotal ? max(4, round($counts['absent'] / max(1, $maxWeekCount) * 100)) : 0 ?>%"></span>
                                <span class="histogram-bar late" style="height: <?= $dayTotal ? max(4, round($counts['late'] / max(1, $maxWeekCount) * 100)) : 0 ?>%"></span>
                            </div>
                            <span class="histogram-label"><?= e(date('D', strtotime($day))) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <ul class="chart-legend trend-legend">
                    <li><i class="legend-dot present"></i>Present</li>
                    <li><i class="legend-dot absent"></i>Absent</li>
                    <li><i class="legend-dot late"></i>Late</li>
                </ul>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($canMarkAttendance): ?>
    <section class="panel">
        <h2><?= $isTeacher ? 'Quick mark one student' : 'Record student attendance' ?></h2>
        <?php if (!$students): ?>
            <p class="muted"><?= $isTeacher ? 'Upload your student list before recording attendance. ' : 'No approved students are available yet. ' ?><?= $isTeacher ? '<a href="' . e(app_url('/teacher/roster.php')) . '">Manage my students</a>' : '' ?></p>
        <?php else: ?>
            <form method="post" class="attendance-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="single">
                <label for="student-id">Student</label>
                <select id="student-id" name="student_id" required>
                    <?php foreach ($students as $student): ?>
                        <option value="<?= (int)$student['id'] ?>"><?= e($student['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="attendance-date">Date</label>
                <input id="attendance-date" type="date" name="attendance_date" value="<?= e($selectedDate) ?>" required>
                <label for="attendance-status">Status</label>
                <select id="attendance-status" name="status" required>
                    <option value="present">Present</option>
                    <option value="absent">Absent</option>
                    <option value="late">Late</option>
                </select>
                <button type="submit">Save attendance</button>
            </form>
        <?php endif; ?>
    </section>
    <?php if ($students): ?>
        <section class="panel">
            <h2>Take class attendance</h2>
            <p class="muted">Existing statuses are preselected. Leave them unchanged to keep the current record; new students start as “Not marked”.</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="bulk">
                <label for="bulk-attendance-date">Attendance date</label>
                <input id="bulk-attendance-date" type="date" name="attendance_date" value="<?= e($selectedDate) ?>" required>
                <div class="table-wrap">
                    <table class="attendance-bulk-table">
                        <thead><tr><th>Student</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($students as $student): ?>
                            <?php $currentStatus = $statusByStudent[(int)$student['id']] ?? ''; ?>
                            <tr>
                                <td><?= e($student['name']) ?></td>
                                <td>
                                    <select name="attendance[<?= (int)$student['id'] ?>]">
                                        <option value="" <?= $currentStatus === '' ? 'selected' : '' ?>>Not marked</option>
                                        <option value="present" <?= $currentStatus === 'present' ? 'selected' : '' ?>>Present<?= $currentStatus === 'present' ? ' (current)' : '' ?></option>
                                        <option value="absent" <?= $currentStatus === 'absent' ? 'selected' : '' ?>>Absent<?= $currentStatus === 'absent' ? ' (current)' : '' ?></option>
                                        <option value="late" <?= $currentStatus === 'late' ? 'selected' : '' ?>>Late<?= $currentStatus === 'late' ? ' (current)' : '' ?></option>
                                    </select>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit">Save class attendance</button>
            </form>
        </section>
    <?php endif; ?>
<?php elseif ($u['role'] === 'admin'): ?>
    <p class="muted">Attendance is read-only for administrators. Teachers record attendance for their assigned students.</p>
<?php elseif ($u['role'] === 'parent'): ?>
    <p class="muted">Attendance records for your linked students are shown here. <a href="<?= e(app_url('/parent/children.php')) ?>">Manage linked students</a>.</p>
<?php endif; ?>

<section class="panel">
    <div class="section-toolbar">
        <div><h2>Attendance records</h2><p class="muted">Showing records for <?= e($selectedDate) ?>.</p></div>
    </div>
    <?php if (!$rows): ?>
        <p class="muted">No attendance records found for this date.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Student</th><th>Date</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr><td><?= e($row['name']) ?></td><td><?= e($row['attendance_date']) ?></td><td><span class="status-pill status-<?= e($row['status']) ?>"><?= e(ucfirst($row['status'])) ?></span></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php page_end(); ?>
