CREATE DATABASE IF NOT EXISTS educ_truck CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE educ_truck;

CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 registration_number VARCHAR(50) NULL UNIQUE,
 guardian_email VARCHAR(190) NULL,
 class_level VARCHAR(80) NULL,
 account_claimed_at DATETIME NULL,
 role ENUM('admin','teacher','dos','dod','student','parent') NOT NULL,
 status ENUM('pending','approved','declined','suspended') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 student_id INT UNSIGNED NOT NULL,
 marked_by INT UNSIGNED NOT NULL,
 attendance_date DATE NOT NULL,
 status ENUM('present','absent','late') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_student_day(student_id,attendance_date),
 CONSTRAINT fk_att_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_att_marker FOREIGN KEY(marked_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS exam_results (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 student_id INT UNSIGNED NOT NULL,
 recorded_by INT UNSIGNED NOT NULL,
 subject VARCHAR(120) NOT NULL,
 exam_name VARCHAR(120) NOT NULL,
 assessment_type VARCHAR(40) NOT NULL DEFAULT 'exam',
 term TINYINT UNSIGNED NOT NULL DEFAULT 1,
 academic_year VARCHAR(9) NOT NULL DEFAULT '2026-2027',
 score DECIMAL(7,2) NOT NULL,
 max_score DECIMAL(7,2) NOT NULL DEFAULT 100,
 exam_date DATE NOT NULL,
 published TINYINT(1) NOT NULL DEFAULT 0,
 published_at DATETIME NULL,
 published_by INT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_exam_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_exam_recorder FOREIGN KEY(recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_exam_publisher FOREIGN KEY(published_by) REFERENCES users(id) ON DELETE SET NULL,
 KEY idx_exam_published_student(published,student_id,exam_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_students (
 teacher_id INT UNSIGNED NOT NULL,
 student_id INT UNSIGNED NOT NULL,
 linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(teacher_id,student_id),
 KEY idx_teacher_students_student(student_id),
 CONSTRAINT fk_teacher_students_teacher FOREIGN KEY(teacher_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_teacher_students_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parent_students (
 parent_id INT UNSIGNED NOT NULL,
 student_id INT UNSIGNED NOT NULL,
 linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(parent_id,student_id),
 KEY idx_parent_students_student(student_id),
 CONSTRAINT fk_parent_students_parent FOREIGN KEY(parent_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_parent_students_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parent_link_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 parent_id INT UNSIGNED NOT NULL,
 student_id INT UNSIGNED NOT NULL,
 status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
 requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_by INT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 KEY idx_parent_link_status(status,requested_at),
 KEY idx_parent_link_parent(parent_id),
 CONSTRAINT fk_parent_link_parent FOREIGN KEY(parent_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_parent_link_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_parent_link_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_promotions (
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
 UNIQUE KEY uq_student_promotion_period(student_id,academic_year,term),
 KEY idx_promotion_teacher(confirmed_by),
 CONSTRAINT fk_promotion_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_promotion_teacher FOREIGN KEY(confirmed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- The setup page creates the first administrator securely on first use.
