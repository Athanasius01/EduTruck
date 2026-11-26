<?php
require __DIR__ . '/../includes/bootstrap.php';

$teacher = require_login('teacher');
$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $file = $_FILES['roster'] ?? null;
    $classLevelOverride = trim((string)($_POST['class_level'] ?? ''));

    if (strlen($classLevelOverride) > 80) {
        $error = 'Class level must be 80 characters or fewer.';
    } elseif (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $error = 'Choose a CSV file and try again.';
    } elseif (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        $error = 'The uploaded file exceeds the 1 MB size limit.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'The upload failed. Try again with a valid CSV file.';
    } elseif ($file['size'] > 1048576) {
        $error = 'The CSV file must be smaller than 1 MB.';
    } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $error = 'Upload a .csv file.';
    } else {
        $handle = fopen($file['tmp_name'], 'rb');
        if ($handle === false) {
            $error = 'The uploaded file could not be read.';
        } else {
            $firstLine = fgets($handle);
            $delimiter = ',';
            if ($firstLine !== false) {
                $delimiterCounts = [
                    ',' => substr_count($firstLine, ','),
                    ';' => substr_count($firstLine, ';'),
                    "\t" => substr_count($firstLine, "\t"),
                ];
                arsort($delimiterCounts);
                $delimiter = (string)array_key_first($delimiterCounts);
            }
            rewind($handle);
            $header = fgetcsv($handle, 0, $delimiter);
            if ($header && isset($header[0])) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
            }
            $header = $header ? array_map(static function ($value): string {
                $name = strtolower(trim((string)$value));
                $name = (string)preg_replace('/[\s-]+/', '_', $name);
                $aliases = [
                    'reg_no' => 'registration_number',
                    'registration_no' => 'registration_number',
                    'student_name' => 'name',
                    'guardian' => 'guardian_email',
                    'parent_email' => 'guardian_email',
                    'class' => 'class_level',
                ];
                return $aliases[$name] ?? $name;
            }, $header) : [];
            $threeColumnHeader = ['registration_number', 'name', 'guardian_email'];
            $fourColumnHeader = array_merge($threeColumnHeader, ['class_level']);
            $hasClassColumn = $header === $fourColumnHeader;

            if (!in_array($header, [$threeColumnHeader, $fourColumnHeader], true)) {
                $error = 'CSV header not recognized. Use registration_number,name,guardian_email and set the class above, or add class_level as the fourth column.';
                fclose($handle);
            } elseif (!$hasClassColumn && $classLevelOverride === '') {
                $error = 'This CSV has no class_level column. Enter the class in the field above the file selector, or add class_level as the fourth column.';
                fclose($handle);
            } else {
                $records = [];
                $seen = [];
                $lineNumber = 1;
                while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $lineNumber++;
                    $registrationNumber = strtoupper(trim((string)($row[0] ?? '')));
                    $name = trim((string)($row[1] ?? ''));
                    $guardianEmail = strtolower(trim((string)($row[2] ?? '')));
                    $classLevel = $classLevelOverride !== ''
                        ? $classLevelOverride
                        : trim((string)($row[3] ?? ''));

                    if ($registrationNumber === '' && $name === '' && $guardianEmail === '' && $classLevel === '') {
                        continue;
                    }
                    if (
                        !preg_match('/^[A-Z0-9][A-Z0-9\/_-]{0,49}$/D', $registrationNumber) ||
                        $name === '' || strlen($name) > 120 ||
                        ($guardianEmail !== '' && !filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) ||
                        strlen($guardianEmail) > 190 || strlen($classLevel) > 80
                    ) {
                        $error = 'Invalid student data on CSV row ' . $lineNumber . '. No records were imported.';
                        break;
                    }
                    if (isset($seen[$registrationNumber])) {
                        $error = 'Duplicate registration number on CSV row ' . $lineNumber . '. No records were imported.';
                        break;
                    }
                    $seen[$registrationNumber] = true;
                    $emailAlias = student_login_email($registrationNumber);
                    if (!filter_var($emailAlias, FILTER_VALIDATE_EMAIL)) {
                        $error = 'Could not generate a valid student login alias for row ' . $lineNumber . '.';
                        break;
                    }
                    $records[] = [
                        'registration_number' => $registrationNumber,
                        'name' => $name,
                        'guardian_email' => $guardianEmail !== '' ? $guardianEmail : null,
                        'class_level' => $classLevel !== '' ? $classLevel : null,
                        'email' => $emailAlias,
                    ];
                    if (count($records) > 1000) {
                        $error = 'A roster upload can contain at most 1,000 students.';
                        break;
                    }
                }
                fclose($handle);

                if ($error === '' && !$records) {
                    $error = 'The CSV does not contain any student records.';
                }

                if ($error === '') {
                    foreach ($records as $record) {
                        $existing = one(
                            'SELECT id FROM users WHERE registration_number = ? AND role = ?',
                            [$record['registration_number'], 'student']
                        );
                        if (!$existing) {
                            $aliasOwner = one('SELECT id FROM users WHERE email = ?', [$record['email']]);
                            if ($aliasOwner) {
                                $error = 'A generated student login alias is already in use. Contact the administrator.';
                                break;
                            }
                        }
                    }
                }

                if ($error === '') {
                    $pdo = db();
                    $findByRegistration = $pdo->prepare(
                        'SELECT id, account_claimed_at FROM users
                         WHERE registration_number = ? AND role = ?'
                    );
                    $createStudent = $pdo->prepare(
                        'INSERT INTO users
                            (name, email, password_hash, registration_number, guardian_email, class_level, role, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $updateUnclaimed = $pdo->prepare(
                        'UPDATE users SET name = ?, guardian_email = ?, class_level = ?
                         WHERE id = ? AND account_claimed_at IS NULL'
                    );
                    $assignTeacher = $pdo->prepare(
                        'INSERT IGNORE INTO teacher_students (teacher_id, student_id) VALUES (?, ?)'
                    );
                    $created = 0;
                    $refreshed = 0;
                    $assigned = 0;

                    $pdo->beginTransaction();
                    try {
                        foreach ($records as $record) {
                            $findByRegistration->execute([$record['registration_number'], 'student']);
                            $student = $findByRegistration->fetch();
                            if (!$student) {
                                $createStudent->execute([
                                    $record['name'],
                                    $record['email'],
                                    password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                                    $record['registration_number'],
                                    $record['guardian_email'],
                                    $record['class_level'],
                                    'student',
                                    'approved',
                                ]);
                                $studentId = (int)$pdo->lastInsertId();
                                $created++;
                            } else {
                                $studentId = (int)$student['id'];
                                if ($student['account_claimed_at'] === null) {
                                    $updateUnclaimed->execute([
                                        $record['name'],
                                        $record['guardian_email'],
                                        $record['class_level'],
                                        $studentId,
                                    ]);
                                    $refreshed++;
                                }
                            }

                            $assignTeacher->execute([(int)$teacher['id'], $studentId]);
                            $assigned += $assignTeacher->rowCount();
                        }
                        $pdo->commit();
                    } finally {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    }

                    $message = sprintf(
                        'Roster processed: %d new student record(s), %d unclaimed record(s) refreshed, %d new teacher assignment(s).',
                        $created,
                        $refreshed,
                        $assigned
                    );
                }
            }
        }
    }
}

$students = all(
    'SELECT u.id, u.name, u.registration_number, u.class_level, u.account_claimed_at
     FROM teacher_students ts
     JOIN users u ON u.id = ts.student_id
     WHERE ts.teacher_id = ? AND u.role = ? AND u.status = ?
     ORDER BY u.class_level, u.name',
    [(int)$teacher['id'], 'student', 'approved']
);
$studentsByClass = [];
foreach ($students as $student) {
    $className = $student['class_level'] ?: 'Class not set';
    $studentsByClass[$className][] = $student;
}

page_start('My students');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Teacher workspace</p>
        <h1>My student roster</h1>
        <p>Upload school-provisioned student details. Students claim their own accounts using their registration numbers.</p>
    </div>
</section>

<?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="notice notice-success" role="status"><?= e($message) ?></p><?php endif; ?>

<section class="panel">
    <h2>Upload student list</h2>
    <p class="muted">Upload one CSV per class. Use registration_number, name, guardian_email and choose a class below, or include class_level as a fourth column to provide different classes in one file. Comma-, semicolon-, and tab-delimited CSV files are supported. Guardian email may be blank. Maximum 1,000 students per upload.</p>
    <p><a href="<?= e(app_url('/assets/student-roster-template.csv')) ?>">Download CSV template</a></p>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="1048576">
        <label for="class-level">Class level for this list <span class="muted">(required when using the 3-column template)</span></label>
        <input id="class-level" name="class_level" maxlength="80" list="class-level-options" placeholder="e.g. Primary 4">
        <datalist id="class-level-options">
            <?php foreach (array_keys($studentsByClass) as $className): ?>
                <?php if ($className !== 'Class not set'): ?><option value="<?= e($className) ?>"><?php endif; ?>
            <?php endforeach; ?>
        </datalist>
        <label for="roster">Student roster (.csv)</label>
        <input id="roster" type="file" name="roster" accept=".csv,text/csv" required>
        <button type="submit">Import class list</button>
    </form>
</section>

<section class="panel">
    <h2>Assigned students <span class="muted">(<?= count($students) ?>)</span></h2>
    <?php if (!$students): ?>
        <p class="muted">No students are assigned yet. Upload a CSV to get started.</p>
    <?php else: ?>
        <?php foreach ($studentsByClass as $className => $classStudents): ?>
            <h3><?= e($className) ?> <span class="muted">(<?= count($classStudents) ?>)</span></h3>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Registration number</th><th>Student</th><th>Portal account</th></tr></thead>
                    <tbody>
                    <?php foreach ($classStudents as $student): ?>
                        <tr>
                            <td><?= e($student['registration_number']) ?></td>
                            <td><?= e($student['name']) ?></td>
                            <td><span class="status-pill <?= $student['account_claimed_at'] ? 'status-published' : 'status-draft' ?>"><?= $student['account_claimed_at'] ? 'Claimed' : 'Waiting for student' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php page_end(); ?>
