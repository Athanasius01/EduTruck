<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_login();
$error = '';
$students = [];
$student = null;

if ($u['role'] === 'student') {
    $student = $u;
} elseif ($u['role'] === 'parent') {
    $students = all(
        'SELECT u.id, u.name, u.registration_number, u.class_level
         FROM parent_students ps JOIN users u ON u.id = ps.student_id
         WHERE ps.parent_id = ? AND u.role = ? AND u.status = ? ORDER BY u.name',
        [(int)$u['id'], 'student', 'approved']
    );
    $requestedId = (int)($_GET['student_id'] ?? 0);
    foreach ($students as $linkedStudent) {
        if ((int)$linkedStudent['id'] === $requestedId) {
            $student = $linkedStudent;
            break;
        }
    }
    if (!$student && $students) {
        $student = $students[0];
    }
} elseif (in_array($u['role'], ['admin', 'dos', 'teacher'], true)) {
    $studentSql = 'SELECT u.id, u.name, u.registration_number, u.class_level FROM users u
                   WHERE u.role = ? AND u.status = ?';
    $params = ['student', 'approved'];
    if ($u['role'] === 'teacher') {
        $studentSql .= ' AND EXISTS (
            SELECT 1 FROM teacher_students ts WHERE ts.teacher_id = ? AND ts.student_id = u.id
        )';
        $params[] = (int)$u['id'];
    }
    $students = all($studentSql . ' ORDER BY u.name LIMIT 1000', $params);
    $requestedId = (int)($_GET['student_id'] ?? 0);
    foreach ($students as $listedStudent) {
        if ((int)$listedStudent['id'] === $requestedId) {
            $student = $listedStudent;
            break;
        }
    }
    if (!$student && $students) {
        $student = $students[0];
    }
} else {
    http_response_code(403);
    exit('Access denied.');
}

$academicYear = trim((string)($_GET['academic_year'] ?? ''));
$termInput = filter_var($_GET['term'] ?? null, FILTER_VALIDATE_INT);
$results = [];
$subjectTotals = [];
$promotion = null;
$availableYears = [];

if ($student) {
    $availableYears = all(
        'SELECT DISTINCT academic_year FROM exam_results
         WHERE student_id = ? AND published = 1 ORDER BY academic_year DESC',
        [(int)$student['id']]
    );
    if ($academicYear === '' && $availableYears) {
        $academicYear = $availableYears[0]['academic_year'];
    } elseif ($academicYear === '') {
        $academicYear = date('Y') . '-' . (date('Y') + 1);
    }
    if (!preg_match('/^(\d{4})-(\d{4})$/D', $academicYear, $yearMatch) ||
        (int)$yearMatch[2] !== (int)$yearMatch[1] + 1) {
        $error = 'Choose a valid academic year.';
        $academicYear = date('Y') . '-' . (date('Y') + 1);
    }

    $term = $termInput === false ? 0 : (int)$termInput;
    if ($term < 1 || $term > 3) {
        $latestTerm = one(
            'SELECT term FROM exam_results WHERE student_id = ? AND published = 1 AND academic_year = ?
             ORDER BY term DESC LIMIT 1',
            [(int)$student['id'], $academicYear]
        );
        $term = $latestTerm ? (int)$latestTerm['term'] : 1;
    }

    $results = all(
        'SELECT subject, exam_name, assessment_type, score, max_score, exam_date
         FROM exam_results
         WHERE student_id = ? AND published = 1 AND academic_year = ? AND term = ?
         ORDER BY subject, exam_date, id',
        [(int)$student['id'], $academicYear, $term]
    );
    foreach ($results as $result) {
        $subject = $result['subject'];
        if (!isset($subjectTotals[$subject])) {
            $subjectTotals[$subject] = ['score' => 0.0, 'max_score' => 0.0];
        }
        $subjectTotals[$subject]['score'] += (float)$result['score'];
        $subjectTotals[$subject]['max_score'] += (float)$result['max_score'];
    }
    $promotion = one(
        'SELECT p.*, u.name AS confirmed_by_name
         FROM student_promotions p JOIN users u ON u.id = p.confirmed_by
         WHERE p.student_id = ? AND p.academic_year = ? AND p.term = ?',
        [(int)$student['id'], $academicYear, $term]
    );
}

page_start('Term report card');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Academic progress</p>
        <h1>Term report card</h1>
        <p>Assessment results are shown only after they have been published by the school.</p>
    </div>
</section>

<?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>

<?php if ($students && in_array($u['role'], ['parent', 'admin', 'dos', 'teacher'], true)): ?>
    <section class="panel">
        <form method="get" class="result-form">
            <?php if ($u['role'] !== 'student'): ?>
                <label for="student-id">Student</label>
                <select id="student-id" name="student_id" required>
                    <?php foreach ($students as $listedStudent): ?>
                        <option value="<?= (int)$listedStudent['id'] ?>" <?= $student && (int)$student['id'] === (int)$listedStudent['id'] ? 'selected' : '' ?>><?= e($listedStudent['name']) ?><?= $listedStudent['registration_number'] ? ' · ' . e($listedStudent['registration_number']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <div class="form-row">
                <div><label for="academic-year">Academic year</label><input id="academic-year" name="academic_year" value="<?= e($academicYear) ?>" pattern="\d{4}-\d{4}" required></div>
                <div><label for="term">Term</label><select id="term" name="term"><?php for ($number = 1; $number <= 3; $number++): ?><option value="<?= $number ?>" <?= isset($term) && $term === $number ? 'selected' : '' ?>>Term <?= $number ?></option><?php endfor; ?></select></div>
            </div>
            <button type="submit">View report card</button>
        </form>
    </section>
<?php endif; ?>

<?php if (!$student): ?>
    <section class="panel"><p class="muted"><?= $u['role'] === 'parent' ? 'No linked student is available yet. Use My children to verify and link your student.' : 'No approved students are available for this account.' ?></p></section>
<?php else: ?>
    <section class="dashboard-welcome">
        <div>
            <p class="eyebrow"><?= e($academicYear) ?> · Term <?= isset($term) ? (int)$term : 1 ?></p>
            <h2><?= e($student['name']) ?></h2>
            <p>Registration number: <?= e($student['registration_number'] ?? '') ?> · Class: <?= e($student['class_level'] ?: 'Not recorded') ?></p>
        </div>
    </section>

    <section class="panel">
        <h2>Subject summaries</h2>
        <?php if (!$subjectTotals): ?>
            <p class="muted">No published grades are available for this term.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Subject</th><th>Total score</th><th>Percentage</th></tr></thead>
                    <tbody>
                    <?php foreach ($subjectTotals as $subjectName => $totals): ?>
                        <tr>
                            <td><?= e($subjectName) ?></td>
                            <td><?= e(number_format($totals['score'], 2)) ?>/<?= e(number_format($totals['max_score'], 2)) ?></td>
                            <td><?= $totals['max_score'] > 0 ? e(number_format($totals['score'] / $totals['max_score'] * 100, 1)) . '%' : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <h3>Assessment breakdown</h3>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Subject</th><th>Assessment</th><th>Type</th><th>Score</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ($results as $result): ?>
                        <tr><td><?= e($result['subject']) ?></td><td><?= e($result['exam_name']) ?></td><td><?= e(ucfirst($result['assessment_type'])) ?></td><td><?= e($result['score']) ?>/<?= e($result['max_score']) ?></td><td><?= e($result['exam_date']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Promotion decision</h2>
        <?php if (!$promotion): ?>
            <p class="muted">A teacher has not confirmed the promotion decision for this term.</p>
        <?php else: ?>
            <p><strong><?= $promotion['decision'] === 'promoted' ? 'Promoted' : 'Repeat current class' ?></strong>
                <?php if ($promotion['decision'] === 'promoted' && $promotion['to_class']): ?>to <?= e($promotion['to_class']) ?><?php endif; ?></p>
            <?php if ($promotion['notes'] !== ''): ?><p><?= e($promotion['notes']) ?></p><?php endif; ?>
            <p class="muted">Confirmed by <?= e($promotion['confirmed_by_name']) ?> on <?= e($promotion['confirmed_at']) ?>.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php page_end(); ?>
