ALTER TABLE exam_results
    ADD COLUMN published TINYINT(1) NOT NULL DEFAULT 0 AFTER exam_date,
    ADD COLUMN published_at DATETIME NULL AFTER published,
    ADD COLUMN published_by INT UNSIGNED NULL AFTER published_at,
    ADD KEY idx_exam_published_student (published, student_id, exam_date),
    ADD CONSTRAINT fk_exam_publisher
        FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE teacher_students (
    teacher_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (teacher_id, student_id),
    KEY idx_teacher_students_student (student_id),
    CONSTRAINT fk_teacher_students_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_teacher_students_student
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
