EDUCTRUCK - LOCAL XAMPP SETUP
=============================

1. Copy the EducTruck folder into C:\xampp\htdocs\
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Import EducTruck\database.sql in phpMyAdmin.
   The SQL creates the educ_truck database and application tables.
4. Open http://localhost/EducTruck/setup_admin.php to create the first
   administrator, then sign in at http://localhost/EducTruck/login.php.

DATABASE CONFIGURATION
The defaults in config.php are for a local XAMPP installation:
DB_HOST=127.0.0.1, DB_PORT=3306, DB_NAME=educ_truck, DB_USER=root.
For a password-protected MySQL account, set DB_PASS in the Apache/PHP
environment. For production, use a dedicated database account and a strong
password rather than the XAMPP root account.

APPLICATION CONFIGURATION
APP_ENV defaults to development. Set APP_ENV=production for deployment.
APP_BASE_PATH defaults to /EducTruck and should match the URL path where the
project is installed. Set COOKIE_SECURE=true only when serving through HTTPS.

FEATURES
- Role-based accounts: administrator, Teacher, Director of Studies (DOS),
  Director of Discipline (DOD), student, and parent/guardian.
- Administrators create staff accounts. Teachers and DOS enter grades;
  Teachers and DOD record attendance.
- Teachers provision student portal records from a CSV roster. Students claim
  their account using the school registration number, then choose a password.
  Their login email alias is generated from that registration number using
  STUDENT_EMAIL_DOMAIN (default: students.educ-truck.com). This alias does not
  receive email; the student signs in with it directly.
- Parents register with their own email and a student registration number.
  If the email matches the school guardian record, the student is linked
  immediately; otherwise, the administrator must approve the link request
  before any student data is visible. The same rules apply to additional
  students.
- Teachers and DOS enter marks by subject, assessment type, term, and academic
  year, individually or using CSV. Imports are transactional and limited to
  1,000 records / 1 MB. All marks start unpublished.
- Administrators publish or unpublish grades. Students and linked parents see
  only published marks in term report cards.
- Teachers confirm promoted/repeat decisions. Promotion decisions are never
  calculated automatically; a promotion updates the student's current class.
- Administrators and authorized attendance staff have pie and seven-day trend
  charts. Parents see only records for linked students.
- Password hashing, CSRF protection, secure session settings, and PDO
  prepared statements.

NOTES
Configure HTTPS and a dedicated database account before public deployment.

Existing-database upgrade
-------------------------
For an existing EducTruck database created before these features, apply each
not-yet-applied migration exactly once in order:
migrations\001_results_and_teacher_rosters.sql, then
migrations\002_school_accounts_and_report_cards.sql, then
migrations\003_parent_link_approval.sql.
For a fresh database, import database.sql instead.

Teacher roster CSV
------------------
Use the provided assets\student-roster-template.csv header:
registration_number,name,guardian_email

Select a class level on the roster page to import a separate class list, or use
a fourth class_level column to include multiple classes in one file. Comma,
semicolon, and tab-delimited files are accepted.

The guardian email is optional, but is required for a parent to register and
link that student. The class level is needed before a teacher can confirm a
promotion decision. Existing claimed accounts are not overwritten on re-import.

Grades CSV
----------
Use assets\grades-template.csv:
registration_number,subject,assessment_type,score,max_score,term,academic_year

Supported assessment types are exercise, homework, test, exam, quiz, project,
and other. Academic years must use YYYY-YYYY format (for example 2026-2027).
