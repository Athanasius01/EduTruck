ALTER TABLE users
    MODIFY role ENUM('admin','teacher','dos','dod','student','parent') NOT NULL,
    ADD COLUMN registration_number VARCHAR(50) NULL AFTER password_hash,
    ADD COLUMN guardian_email VARCHAR(190) NULL AFTER registration_number,
    ADD COLUMN class_level VARCHAR(80) NULL AFTER guardian_email,
    ADD COLUMN account_claimed_at DATETIME NULL AFTER class_level,
    ADD UNIQUE KEY uq_users_registration_number (registration_number);

ALTER TABLE exam_results
    ADD COLUMN assessment_type VARCHAR(40) NOT NULL DEFAULT 'exam' AFTER exam_name,
    ADD COLUMN term TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER assessment_type,
    ADD COLUMN academic_year VARCHAR(9) NOT NULL DEFAULT '2026-2027' AFTER term;

CREATE TABLE parent_students (
    parent_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (parent_id, student_id),
    KEY idx_parent_students_student (student_id),
    CONSTRAINT fk_parent_students_parent
        FOREIGN KEY (parent_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_parent_students_student
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE student_promotions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    confirmed_by INT UNSIGNED NOT NULL,
    academic_year VARCHAR(9) NOT NULL,
    term TINYINT UNSIGNED NOT NULL,
    from_class VARCHAR(80) NOT NULL,
    decision ENUM('promoted','repeat') NOT NULL,
    to_class VARCHAR(80) NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_promotion_period (student_id, academic_year, term),
    KEY idx_promotion_teacher (confirmed_by),
    CONSTRAINT fk_promotion_student
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_promotion_teacher
        FOREIGN KEY (confirmed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
