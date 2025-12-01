-- Attendance System Database Setup
-- Run this SQL script in phpMyAdmin or MySQL command line

CREATE DATABASE IF NOT EXISTS attendance_system;
USE attendance_system;

-- Users table (Admin)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Teachers table
CREATE TABLE IF NOT EXISTS teachers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    assigned_class VARCHAR(100),
    assigned_subject VARCHAR(100),
    face_data TEXT,
    face_image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Trigger to auto-generate teacher_id
DELIMITER $$
DROP TRIGGER IF EXISTS generate_teacher_id$$
CREATE TRIGGER generate_teacher_id
BEFORE INSERT ON teachers
FOR EACH ROW
BEGIN
    IF NEW.teacher_id IS NULL OR NEW.teacher_id = '' THEN
        SET NEW.teacher_id = CONCAT('TCH', LPAD((SELECT COALESCE(MAX(CAST(SUBSTRING(teacher_id, 4) AS UNSIGNED)), 0) + 1 FROM (SELECT teacher_id FROM teachers WHERE teacher_id LIKE 'TCH%') AS t), 4, '0'));
    END IF;
END$$
DELIMITER ;

-- Classes table
CREATE TABLE IF NOT EXISTS classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_name ENUM('Programming', 'Electronic', 'Multimedia', 'Accounting', 'Computer Networking', 'Business Administration / Management') NOT NULL,
    teacher_name VARCHAR(100),
    start_time TIME DEFAULT '09:00:00',
    end_time TIME DEFAULT '05:00:00',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Students table
CREATE TABLE IF NOT EXISTS students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    face_data TEXT,
    face_image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Trigger to auto-generate student_id
DELIMITER $$
DROP TRIGGER IF EXISTS generate_student_id$$
CREATE TRIGGER generate_student_id
BEFORE INSERT ON students
FOR EACH ROW
BEGIN
    IF NEW.student_id IS NULL OR NEW.student_id = '' THEN
        SET NEW.student_id = CONCAT('STU', LPAD((SELECT COALESCE(MAX(CAST(SUBSTRING(student_id, 4) AS UNSIGNED)), 0) + 1 FROM (SELECT student_id FROM students WHERE student_id LIKE 'STU%') AS s), 4, '0'));
    END IF;
END$$
DELIMITER ;

-- Attendance table
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_name VARCHAR(100) NOT NULL,
    date DATE NOT NULL,
    check_in TIME,
    check_out TIME,
    status ENUM('present', 'late', 'arrive late', 'Arrive early') DEFAULT 'present',
    class_name ENUM('Programming', 'Electronic', 'Multimedia', 'Accounting', 'Computer Networking', 'Business Administration / Management'),
    teacher_name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_attendance (student_name, date)
);

-- Class assignments table
CREATE TABLE IF NOT EXISTS class_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_name ENUM('Programming', 'Electronic', 'Multimedia', 'Accounting', 'Computer Networking', 'Business Administration / Management') NOT NULL,
    teacher_name VARCHAR(100),
    student_name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
