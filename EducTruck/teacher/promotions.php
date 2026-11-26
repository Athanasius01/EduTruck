<?php
require __DIR__ . '/../includes/bootstrap.php';

$teacher = require_login('teacher');
$error = '';
$message = $_SESSION['flash_notice'] ?? '';
unset($_SESSION['flash_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $studentId = (int)($_POST['student_id'] ?? 0);
    $academicYear = trim((string)($_POST['academic_year'] ?? ''));
    $term = filter_var($_POST['term'] ?? null, FILTER_VALIDATE_INT);
    $decision = $_POST['decision'] ?? '';
    $toClass = trim((string)($_POST['to_class'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if (!preg_match('/^(\d{4})-(\d{4})$/D', $academicYear, $yearMatch) ||
        (int)$yearMatch[2] !== (int)$yearMatch[1] + 1 ||
        $term === false || $term < 1 || $term > 3 ||
        !in_array($decision, ['promoted', 'repeat'], true) ||
        strlen($toClass) > 80 || strlen($notes) > 500 ||
        ($decision === 'promoted' && $toClass === '')) {
        $error = 'Enter a valid academic year, term, decision, and promotion class when applicable.';
    } else {
        $student = one(
            'SELECT u.id, u.class_level
             FROM users u JOIN teacher_students ts ON ts.student_id = u.id
             WHERE ts.teacher_id = ? AND u.id = ? AND u.role = ? AND u.status = ?',
            [(int)$teacher['id'], $studentId, 'student', 'approved']
        );
        if (!$student) {
            $error = 'Choose an approved student from your roster.';
        } elseif (!$student['class_level']) {
            $error = 'Set the student class level in the roster before confirming a promotion decision.';
        } else {
            $existing = one(
                'SELECT from_class FROM student_promotions
                 WHERE student_id = ? AND academic_year = ? AND term = ?',
                [$studentId, $academicYear, $term]
            );
            $fromClass = $existing ? $existing['from_class'] : $student['class_level'];
            $targetClass = $decision === 'promoted' ? $toClass : null;
            $pdo = db();
            $pdo->beginTransaction();
            try {
                q(
                    'INSERT INTO student_promotions
                        (student_id, confirmed_by, academic_year, term, from_class, decision, to_class, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        confirmed_by = VALUES(confirmed_by), from_class = VALUES(from_class),
                        decision = VALUES(decision), to_class = VALUES(to_class),
                        notes = VALUES(notes), confirmed_at = CURRENT_TIMESTAMP',
                    [
                        $studentId, (int)$teacher['id'], $academicYear, $term,
                        $fromClass, $decision, $targetClass, $notes,
                    ]
                );
                q(
                    'UPDATE users SET class_level = ? WHERE id = ? AND role = ?',
                    [$decision === 'promoted' ? $targetClass : $fromClass, $studentId, 'student']
                );
                $pdo->commit();
                $_SESSION['flash_notice'] = 'Promotion decision recorded and visible in the term report card.';
                go(app_url('/teacher/promotions.php'));
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
    }
}

$students = all(
    'SELECT u.id, u.name, u.registration_number, u.class_level
     FROM teacher_students ts JOIN users u ON u.id = ts.student_id
     WHERE ts.teacher_id = ? AND u.role = ? AND u.status = ?
     ORDER BY u.name',
    [(int)$teacher['id'], 'student', 'approved']
);
$promotions = all(
    'SELECT p.*, s.name AS student_name, s.registration_number
     FROM student_promotions p
     JOIN users s ON s.id = p.student_id
     JOIN teacher_students ts ON ts.student_id = s.id
     WHERE ts.teacher_id = ?
     ORDER BY p.academic_year DESC, p.term DESC, s.name LIMIT 300',
    [(int)$teacher['id']]
);

page_start('Promotion decisions');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Teacher workspace</p>
        <h1>Promotion decisions</h1>
        <p>Record a teacher-confirmed promotion or repeat decision for a student and term. No automatic grade threshold is applied.</p>
    </div>
</section>

<?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="notice notice-success" role="status"><?= e($message) ?></p><?php endif; ?>

<section class="panel">
    <h2>Confirm a decision</h2>
    <?php if (!$students): ?>
        <p class="muted">Upload and assign your student roster before recording promotion decisions.</p>
    <?php else: ?>
        <form method="post" class="result-form">
            <?= csrf_field() ?>
            <label for="student-id">Student</label>
            <select id="student-id" name="student_id" required>
                <?php foreach ($students as $student): ?>
                    <option value="<?= (int)$student['id'] ?>"><?= e($student['name']) ?> · <?= e($student['class_level'] ?: 'Class not set') ?><?= $student['registration_number'] ? ' · ' . e($student['registration_number']) : '' ?></option>
                <?php endforeach; ?>
            </select>
            <div class="form-row">
                <div><label for="academic-year">Academic year</label><input id="academic-year" name="academic_year" pattern="\d{4}-\d{4}" value="<?= e(date('Y') . '-' . (date('Y') + 1)) ?>" placeholder="2026-2027" required></div>
                <div><label for="term">Term</label><select id="term" name="term"><option value="1">Term 1</option><option value="2">Term 2</option><option value="3">Term 3</option></select></div>
            </div>
            <label for="decision">Decision</label>
            <select id="decision" name="decision" required><option value="promoted">Promoted</option><option value="repeat">Repeat current class</option></select>
            <label for="to-class">Promoted to class</label>
            <input id="to-class" name="to_class" maxlength="80" placeholder="Required for promotion">
            <label for="notes">Notes (optional)</label>
            <textarea id="notes" name="notes" maxlength="500" rows="3"></textarea>
            <button type="submit">Save decision</button>
        </form>
        <script>
        (() => {
            const decision = document.getElementById('decision');
            const toClass = document.getElementById('to-class');
            const sync = () => { toClass.required = decision.value === 'promoted'; };
            decision.addEventListener('change', sync);
            sync();
        })();
        </script>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Recorded decisions</h2>
    <?php if (!$promotions): ?>
        <p class="muted">No promotion decisions have been recorded for your students.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Student</th><th>Academic year</th><th>Term</th><th>From</th><th>Decision</th><th>To</th><th>Confirmed</th></tr></thead>
                <tbody>
                <?php foreach ($promotions as $promotion): ?>
                    <tr>
                        <td><?= e($promotion['student_name']) ?> · <?= e($promotion['registration_number']) ?></td>
                        <td><?= e($promotion['academic_year']) ?></td>
                        <td>Term <?= (int)$promotion['term'] ?></td>
                        <td><?= e($promotion['from_class']) ?></td>
                        <td><?= $promotion['decision'] === 'promoted' ? 'Promoted' : 'Repeat' ?></td>
                        <td><?= e($promotion['to_class'] ?: '—') ?></td>
                        <td><?= e($promotion['confirmed_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php page_end(); ?>
