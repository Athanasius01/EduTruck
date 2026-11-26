<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_login();
$error = '';
$message = $_SESSION['flash_notice'] ?? '';
unset($_SESSION['flash_notice']);
$assessmentTypes = ['exercise', 'homework', 'test', 'exam', 'quiz', 'project', 'other'];

$validAcademicYear = static function (string $year): bool {
    if (!preg_match('/^(\d{4})-(\d{4})$/D', $year, $matches)) {
        return false;
    }
    return (int)$matches[2] === (int)$matches[1] + 1;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($u['role'] === 'admin' && in_array($action, ['publish', 'unpublish'], true)) {
        $resultId = (int)($_POST['result_id'] ?? 0);
        $existing = $resultId > 0 ? one('SELECT id FROM exam_results WHERE id = ?', [$resultId]) : null;
        if (!$existing) {
            http_response_code(400);
            exit('Invalid examination result.');
        }

        if ($action === 'publish') {
            q(
                'UPDATE exam_results
                 SET published = 1, published_at = CURRENT_TIMESTAMP, published_by = ?
                 WHERE id = ?',
                [(int)$u['id'], $resultId]
            );
            $_SESSION['flash_notice'] = 'Result published and visible in the report card.';
        } else {
            q(
                'UPDATE exam_results
                 SET published = 0, published_at = NULL, published_by = NULL
                 WHERE id = ?',
                [$resultId]
            );
            $_SESSION['flash_notice'] = 'Result unpublished and hidden from student and parent portals.';
        }
        go(app_url('/exams.php'));
    }

    if (!can_enter_grades($u) || !in_array($action, ['create', 'upload'], true)) {
        http_response_code(403);
        exit('Only Teachers and Directors of Studies may enter grades. Administrators control publication.');
    }

    if ($action === 'create') {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $subject = trim((string)($_POST['subject'] ?? ''));
        $assessmentType = $_POST['assessment_type'] ?? '';
        $assessmentName = trim((string)($_POST['assessment_name'] ?? ''));
        $scoreInput = trim((string)($_POST['score'] ?? ''));
        $maxInput = trim((string)($_POST['max_score'] ?? ''));
        $term = filter_var($_POST['term'] ?? null, FILTER_VALIDATE_INT);
        $academicYear = trim((string)($_POST['academic_year'] ?? ''));
        $examDate = trim((string)($_POST['exam_date'] ?? ''));
        $validDate = DateTime::createFromFormat('!Y-m-d', $examDate);

        if ($subject === '' || strlen($subject) > 120 || !in_array($assessmentType, $assessmentTypes, true) ||
            $assessmentName === '' || strlen($assessmentName) > 120) {
            $error = 'Enter a subject and assessment name and choose a valid assessment type.';
        } elseif (
            !is_numeric($scoreInput) || !is_numeric($maxInput) ||
            !is_finite((float)$scoreInput) || !is_finite((float)$maxInput) ||
            (float)$maxInput <= 0 || (float)$maxInput > 10000 ||
            (float)$scoreInput < 0 || (float)$scoreInput > (float)$maxInput
        ) {
            $error = 'Enter a valid score between zero and the maximum score (up to 10,000).';
        } elseif ($term === false || $term < 1 || $term > 3 || !$validAcademicYear($academicYear)) {
            $error = 'Choose Term 1, 2, or 3 and enter an academic year such as 2026-2027.';
        } elseif (!$validDate || $validDate->format('Y-m-d') !== $examDate) {
            $error = 'Enter a valid assessment date.';
        } else {
            $studentSql = 'SELECT u.id FROM users u WHERE u.id = ? AND u.role = ? AND u.status = ?';
            $studentParams = [$studentId, 'student', 'approved'];
            if ($u['role'] === 'teacher') {
                $studentSql .= ' AND EXISTS (
                    SELECT 1 FROM teacher_students ts WHERE ts.teacher_id = ? AND ts.student_id = u.id
                )';
                $studentParams[] = (int)$u['id'];
            }
            $student = one($studentSql, $studentParams);
            if (!$student) {
                $error = 'Choose an approved student you are authorized to grade.';
            } else {
                q(
                    'INSERT INTO exam_results
                        (student_id, recorded_by, subject, exam_name, assessment_type, term, academic_year, score, max_score, exam_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $studentId, (int)$u['id'], $subject, $assessmentName, $assessmentType,
                        $term, $academicYear, (float)$scoreInput, (float)$maxInput, $examDate,
                    ]
                );
                $_SESSION['flash_notice'] = 'Grade saved as an unpublished draft. An administrator must publish it before students and parents can see it.';
                go(app_url('/exams.php'));
            }
        }
    } elseif ($action === 'upload') {
        $file = $_FILES['grades'] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $error = 'Choose a grades CSV file and try again.';
        } elseif (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > 1048576) {
            $error = 'The grades CSV must be smaller than 1 MB.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $error = 'Upload a valid .csv file.';
        } else {
            $handle = fopen($file['tmp_name'], 'rb');
            if ($handle === false) {
                $error = 'The uploaded file could not be read.';
            } else {
                $header = fgetcsv($handle);
                if ($header && isset($header[0])) {
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
                }
                $expectedHeader = ['registration_number', 'subject', 'assessment_type', 'score', 'max_score', 'term', 'academic_year'];
                if (!$header || array_map(static function ($value): string {
                    return strtolower(trim((string)$value));
                }, $header) !== $expectedHeader) {
                    $error = 'CSV columns must be: registration_number,subject,assessment_type,score,max_score,term,academic_year.';
                } else {
                    $records = [];
                    $lineNumber = 1;
                    while (($row = fgetcsv($handle)) !== false) {
                        $lineNumber++;
                        $registrationNumber = strtoupper(trim((string)($row[0] ?? '')));
                        $subject = trim((string)($row[1] ?? ''));
                        $assessmentType = strtolower(trim((string)($row[2] ?? '')));
                        $scoreInput = trim((string)($row[3] ?? ''));
                        $maxInput = trim((string)($row[4] ?? ''));
                        $term = filter_var(trim((string)($row[5] ?? '')), FILTER_VALIDATE_INT);
                        $academicYear = trim((string)($row[6] ?? ''));

                        if ($registrationNumber === '' && $subject === '' && $assessmentType === '') {
                            continue;
                        }
                        if (
                            !preg_match('/^[A-Z0-9][A-Z0-9\/_-]{0,49}$/D', $registrationNumber) ||
                            $subject === '' || strlen($subject) > 120 ||
                            !in_array($assessmentType, $assessmentTypes, true) ||
                            !is_numeric($scoreInput) || !is_numeric($maxInput) ||
                            !is_finite((float)$scoreInput) || !is_finite((float)$maxInput) ||
                            (float)$maxInput <= 0 || (float)$maxInput > 10000 ||
                            (float)$scoreInput < 0 || (float)$scoreInput > (float)$maxInput ||
                            $term === false || $term < 1 || $term > 3 || !$validAcademicYear($academicYear)
                        ) {
                            $error = 'Invalid grade data on CSV row ' . $lineNumber . '. No grades were imported.';
                            break;
                        }

                        $studentSql = 'SELECT u.id FROM users u WHERE u.registration_number = ? AND u.role = ? AND u.status = ?';
                        $studentParams = [$registrationNumber, 'student', 'approved'];
                        if ($u['role'] === 'teacher') {
                            $studentSql .= ' AND EXISTS (
                                SELECT 1 FROM teacher_students ts WHERE ts.teacher_id = ? AND ts.student_id = u.id
                            )';
                            $studentParams[] = (int)$u['id'];
                        }
                        $student = one($studentSql, $studentParams);
                        if (!$student) {
                            $error = 'CSV row ' . $lineNumber . ' references a student you are not authorized to grade. No grades were imported.';
                            break;
                        }

                        $records[] = [
                            'student_id' => (int)$student['id'],
                            'registration_number' => $registrationNumber,
                            'subject' => $subject,
                            'assessment_type' => $assessmentType,
                            'score' => (float)$scoreInput,
                            'max_score' => (float)$maxInput,
                            'term' => $term,
                            'academic_year' => $academicYear,
                        ];
                        if (count($records) > 1000) {
                            $error = 'A grades upload can contain at most 1,000 records.';
                            break;
                        }
                    }
                    if ($error === '' && !$records) {
                        $error = 'The CSV does not contain any grade records.';
                    }

                    if ($error === '') {
                        $pdo = db();
                        $insertGrade = $pdo->prepare(
                            'INSERT INTO exam_results
                                (student_id, recorded_by, subject, exam_name, assessment_type, term, academic_year, score, max_score, exam_date)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $pdo->beginTransaction();
                        try {
                            foreach ($records as $record) {
                                $insertGrade->execute([
                                    $record['student_id'], (int)$u['id'], $record['subject'],
                                    ucfirst($record['assessment_type']), $record['assessment_type'],
                                    $record['term'], $record['academic_year'], $record['score'],
                                    $record['max_score'], date('Y-m-d'),
                                ]);
                            }
                            $pdo->commit();
                        } finally {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                        }
                        $_SESSION['flash_notice'] = count($records) . ' grade record(s) saved as unpublished drafts.';
                        go(app_url('/exams.php'));
                    }
                }
                fclose($handle);
            }
        }
    }
}

$students = [];
if (can_enter_grades($u)) {
    $studentSql = 'SELECT u.id, u.name, u.registration_number FROM users u WHERE u.role = ? AND u.status = ?';
    $studentParams = ['student', 'approved'];
    if ($u['role'] === 'teacher') {
        $studentSql .= ' AND EXISTS (
            SELECT 1 FROM teacher_students ts WHERE ts.teacher_id = ? AND ts.student_id = u.id
        )';
        $studentParams[] = (int)$u['id'];
    }
    $students = all($studentSql . ' ORDER BY u.name LIMIT 1000', $studentParams);
}

if ($u['role'] === 'admin') {
    $rows = all(
        'SELECT e.*, u.name AS student_name
         FROM exam_results e JOIN users u ON u.id = e.student_id
         ORDER BY e.academic_year DESC, e.term DESC, e.exam_date DESC, e.id DESC LIMIT 500'
    );
} elseif ($u['role'] === 'teacher') {
    $rows = all(
        'SELECT e.*, u.name AS student_name
         FROM exam_results e JOIN users u ON u.id = e.student_id
         WHERE e.recorded_by = ?
         ORDER BY e.academic_year DESC, e.term DESC, e.exam_date DESC, e.id DESC LIMIT 500',
        [(int)$u['id']]
    );
} elseif ($u['role'] === 'dos') {
    $rows = all(
        'SELECT e.*, u.name AS student_name
         FROM exam_results e JOIN users u ON u.id = e.student_id
         ORDER BY e.academic_year DESC, e.term DESC, e.exam_date DESC, e.id DESC LIMIT 500'
    );
} elseif ($u['role'] === 'student') {
    $rows = all(
        'SELECT e.*, u.name AS student_name
         FROM exam_results e JOIN users u ON u.id = e.student_id
         WHERE e.student_id = ? AND e.published = 1
         ORDER BY e.academic_year DESC, e.term DESC, e.exam_date DESC',
        [(int)$u['id']]
    );
} elseif ($u['role'] === 'parent') {
    $rows = all(
        'SELECT e.*, u.name AS student_name
         FROM exam_results e
         JOIN users u ON u.id = e.student_id
         JOIN parent_students ps ON ps.student_id = u.id
         WHERE ps.parent_id = ? AND e.published = 1
         ORDER BY u.name, e.academic_year DESC, e.term DESC, e.exam_date DESC',
        [(int)$u['id']]
    );
} else {
    $rows = [];
}

page_start('Grades');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Academic records</p>
        <h1>Grades and assessments</h1>
        <p>Organize marks by subject, assessment type, term, and academic year. Administrators publish grades to report cards.</p>
    </div>
</section>

<?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="notice notice-success" role="status"><?= e($message) ?></p><?php endif; ?>

<?php if (can_enter_grades($u)): ?>
    <section class="panel">
        <h2>Enter one grade</h2>
        <?php if (!$students): ?>
            <p class="muted"><?= $u['role'] === 'teacher' ? 'Upload your student list before entering grades.' : 'There are no approved student accounts to grade.' ?></p>
            <?php if ($u['role'] === 'teacher'): ?><p><a href="<?= e(app_url('/teacher/roster.php')) ?>">Manage my students</a></p><?php endif; ?>
        <?php else: ?>
            <form method="post" class="result-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <label for="student-id">Student</label>
                <select id="student-id" name="student_id" required>
                    <?php foreach ($students as $student): ?>
                        <option value="<?= (int)$student['id'] ?>"><?= e($student['name']) ?><?= $student['registration_number'] ? ' · ' . e($student['registration_number']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-row">
                    <div><label for="subject">Subject</label><input id="subject" name="subject" maxlength="120" required></div>
                    <div>
                        <label for="assessment-type">Assessment type</label>
                        <select id="assessment-type" name="assessment_type" required>
                            <?php foreach ($assessmentTypes as $type): ?><option value="<?= e($type) ?>"><?= e(ucfirst($type)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <label for="assessment-name">Assessment title</label>
                <input id="assessment-name" name="assessment_name" maxlength="120" placeholder="e.g. Fractions exercise" required>
                <div class="form-row">
                    <div><label for="score">Score</label><input id="score" type="number" step="0.01" min="0" max="10000" name="score" required></div>
                    <div><label for="max-score">Maximum score</label><input id="max-score" type="number" step="0.01" min="0.01" max="10000" name="max_score" value="100" required></div>
                </div>
                <div class="form-row">
                    <div><label for="term">Term</label><select id="term" name="term"><option value="1">Term 1</option><option value="2">Term 2</option><option value="3">Term 3</option></select></div>
                    <div><label for="academic-year">Academic year</label><input id="academic-year" name="academic_year" pattern="\d{4}-\d{4}" value="<?= e(date('Y') . '-' . (date('Y') + 1)) ?>" placeholder="2026-2027" required></div>
                </div>
                <label for="exam-date">Assessment date</label>
                <input id="exam-date" type="date" name="exam_date" value="<?= e(date('Y-m-d')) ?>" required>
                <button type="submit">Save as unpublished draft</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Upload class grades</h2>
        <p class="muted">CSV columns: registration_number,subject,assessment_type,score,max_score,term,academic_year. Types: exercise, homework, test, exam, quiz, project, other. Upload is limited to 1 MB and 1,000 records. All records must be valid; imported grades remain unpublished.</p>
        <p><a href="<?= e(app_url('/assets/grades-template.csv')) ?>">Download grades CSV template</a></p>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <label for="grades">Grades CSV file</label>
            <input id="grades" type="file" name="grades" accept=".csv,text/csv" required>
            <button type="submit">Import grades as drafts</button>
        </form>
    </section>
<?php elseif ($u['role'] === 'admin'): ?>
    <p class="muted">Review teacher and DOS entries below. Only administrators can publish or unpublish grades.</p>
<?php elseif ($u['role'] === 'parent'): ?>
    <p class="muted">Only published grades for your linked students are shown. <a href="<?= e(app_url('/parent/children.php')) ?>">Manage linked students</a>.</p>
<?php elseif ($u['role'] === 'student'): ?>
    <p class="muted">Only grades published by the school are shown. See your <a href="<?= e(app_url('/report_card.php')) ?>">term report card</a>.</p>
<?php endif; ?>

<section class="panel">
    <h2><?= in_array($u['role'], ['student', 'parent'], true) ? 'Published grades' : 'Grade records' ?></h2>
    <?php if (!$rows): ?>
        <p class="muted">No grade records are available.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr>
                    <?php if (!in_array($u['role'], ['student'], true)): ?><th>Student</th><?php endif; ?>
                    <th>Academic year</th><th>Term</th><th>Subject</th><th>Assessment</th><th>Type</th><th>Score</th><th>Date</th>
                    <?php if (!in_array($u['role'], ['student', 'parent'], true)): ?><th>Status</th><?php endif; ?>
                    <?php if ($u['role'] === 'admin'): ?><th>Action</th><?php endif; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php if (!in_array($u['role'], ['student'], true)): ?><td><?= e($row['student_name']) ?></td><?php endif; ?>
                        <td><?= e($row['academic_year']) ?></td>
                        <td>Term <?= (int)$row['term'] ?></td>
                        <td><?= e($row['subject']) ?></td>
                        <td><?= e($row['exam_name']) ?></td>
                        <td><?= e(ucfirst($row['assessment_type'])) ?></td>
                        <td><?= e($row['score']) ?>/<?= e($row['max_score']) ?></td>
                        <td><?= e($row['exam_date']) ?></td>
                        <?php if (!in_array($u['role'], ['student', 'parent'], true)): ?>
                            <td><span class="status-pill <?= $row['published'] ? 'status-published' : 'status-draft' ?>"><?= $row['published'] ? 'Published' : 'Draft' ?></span></td>
                        <?php endif; ?>
                        <?php if ($u['role'] === 'admin'): ?>
                            <td>
                                <form method="post" class="inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="result_id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="action" value="<?= $row['published'] ? 'unpublish' : 'publish' ?>">
                                    <button type="submit" class="smallbtn"><?= $row['published'] ? 'Unpublish' : 'Publish' ?></button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php page_end(); ?>
