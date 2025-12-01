<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$error = '';
$success = '';

// Get success message from URL if redirected
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}

$conn = getDBConnection();

// Handle delete student assignment
if (isset($_GET['delete_assignment'])) {
    $class_name = $_GET['class_name'] ?? '';
    $student_name = $_GET['student_name'] ?? '';
    
    if (!empty($class_name) && !empty($student_name)) {
        $stmt = $conn->prepare("DELETE FROM class_assignments WHERE class_name = ? AND student_name = ?");
        $stmt->bind_param("ss", $class_name, $student_name);
        if ($stmt->execute()) {
            $success = 'Student assignment deleted successfully!';
        } else {
            $error = 'Failed to delete student assignment.';
        }
        $stmt->close();
        header('Location: assign_classes.php?success=' . urlencode($success ?? 'Student assignment deleted successfully!'));
        exit();
    }
}

// Handle delete all students for a teacher in a class
if (isset($_GET['delete_teacher_class'])) {
    $class_name = $_GET['class_name'] ?? '';
    $teacher_name = $_GET['teacher_name'] ?? '';
    
    if (!empty($class_name) && !empty($teacher_name)) {
        $stmt = $conn->prepare("DELETE FROM class_assignments WHERE class_name = ? AND teacher_name = ?");
        $stmt->bind_param("ss", $class_name, $teacher_name);
        if ($stmt->execute()) {
            $success = 'All students for this teacher in this class deleted successfully!';
        } else {
            $error = 'Failed to delete teacher assignments.';
        }
        $stmt->close();
        header('Location: assign_classes.php?success=' . urlencode($success ?? 'All students for this teacher in this class deleted successfully!'));
        exit();
    }
}

// Handle delete all students for a class
if (isset($_GET['delete_class_all'])) {
    $class_name = $_GET['class_name'] ?? '';
    
    if (!empty($class_name)) {
        $stmt = $conn->prepare("DELETE FROM class_assignments WHERE class_name = ?");
        $stmt->bind_param("s", $class_name);
        if ($stmt->execute()) {
            $success = 'All students for this class deleted successfully!';
        } else {
            $error = 'Failed to delete class assignments.';
        }
        $stmt->close();
        header('Location: assign_classes.php?success=' . urlencode($success ?? 'All students for this class deleted successfully!'));
        exit();
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['create_class'])) {
        $class_name = trim($_POST['class_name'] ?? '');
        $teacher_name = trim($_POST['teacher_name'] ?? '');
        $start_time = $_POST['start_time'] ?? '09:00:00';
        $end_time = $_POST['end_time'] ?? '17:00:00';
        
        if (empty($class_name)) {
            $error = 'Class name is required';
        } else {
            $stmt = $conn->prepare("INSERT INTO classes (class_name, teacher_name, start_time, end_time) VALUES (?, ?, ?, ?)");
            $teacher_name = !empty($teacher_name) ? $teacher_name : null;
            $stmt->bind_param("ssss", $class_name, $teacher_name, $start_time, $end_time);
            
            if ($stmt->execute()) {
                $success = 'Class created successfully!';
            } else {
                $error = 'Failed to create class. Class name may already exist.';
            }
            $stmt->close();
        }
    } elseif (isset($_POST['assign_student'])) {
        $class_name = $_POST['class_name'] ?? '';
        $student_name = trim($_POST['student_name'] ?? '');
        $teacher_name = trim($_POST['teacher_name'] ?? '');
        
        if (empty($class_name) || empty($student_name) || empty($teacher_name)) {
            $error = 'Please select class, teacher, and student';
        } else {
            // Check if assignment already exists for this student in this class
            $check_stmt = $conn->prepare("SELECT id FROM class_assignments WHERE class_name = ? AND student_name = ?");
            $check_stmt->bind_param("ss", $class_name, $student_name);
            $check_stmt->execute();
            $result = $check_stmt->get_result();
            
            if ($result->num_rows > 0) {
                // Update existing assignment with new teacher
                $update_stmt = $conn->prepare("UPDATE class_assignments SET teacher_name = ? WHERE class_name = ? AND student_name = ?");
                $update_stmt->bind_param("sss", $teacher_name, $class_name, $student_name);
                
                if ($update_stmt->execute()) {
                    if ($update_stmt->affected_rows > 0) {
                        $success = 'Student assignment updated successfully!';
                        // Refresh page to show updated data
                        header('Location: assign_classes.php?success=' . urlencode('Student assignment updated successfully!'));
                        exit();
                    } else {
                        $error = 'No changes made. Student may already be assigned to this teacher.';
                    }
                } else {
                    $error = 'Failed to update student assignment: ' . $conn->error;
                }
                $update_stmt->close();
            } else {
                // Insert new assignment with the selected teacher
                $stmt = $conn->prepare("INSERT INTO class_assignments (class_name, teacher_name, student_name) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $class_name, $teacher_name, $student_name);
                
                if ($stmt->execute()) {
                    $success = 'Student assigned to class successfully!';
                    // Refresh page to show updated data
                    header('Location: assign_classes.php?success=' . urlencode('Student assigned to class successfully!'));
                    exit();
                } else {
                    $error = 'Failed to assign student: ' . $conn->error;
                }
                $stmt->close();
            }
            $check_stmt->close();
        }
    }
}

// Get data for dropdowns
$teachers = $conn->query("SELECT name, teacher_id FROM teachers ORDER BY name");
$students = $conn->query("SELECT name, student_id FROM students ORDER BY name");
$classes = $conn->query("SELECT * FROM classes ORDER BY class_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Classes - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            transition: none !important;
            animation: none !important;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #f093fb 100%);
            background-attachment: fixed;
            margin: 0;
            padding: 15px;
            min-height: 100vh;
        }
        .sidebar-horizontal {
            background: linear-gradient(180deg, #0f1419 0%, #1a2332 100%);
            color: white;
            border-radius: 20px;
            margin-bottom: 20px;
            box-shadow: 0 12px 35px rgba(0, 0, 0, 0.5);
        }
        .sidebar-horizontal .d-flex {
            flex-wrap: wrap;
        }
        .sidebar-horizontal h4 {
            margin-right: 20px;
            white-space: nowrap;
        }
        .sidebar-horizontal .nav {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            align-items: center;
        }
        .sidebar-horizontal .nav-link {
            color: rgba(255, 255, 255, 0.9);
            padding: 12px 18px;
            border-radius: 14px;
            font-weight: 600;
            white-space: nowrap;
            transition: none !important;
        }
        .sidebar-horizontal .nav-link:hover,
        .sidebar-horizontal .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.6);
        }
        @media (max-width: 768px) {
            .sidebar-horizontal .d-flex {
                flex-direction: column;
                align-items: flex-start !important;
            }
            .sidebar-horizontal h4 {
                margin-right: 0;
                margin-bottom: 15px;
            }
            .sidebar-horizontal .nav {
                width: 100%;
                flex-direction: column;
                gap: 5px;
            }
            .sidebar-horizontal .nav-link {
                width: 100%;
                text-align: left;
            }
        }
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(180deg, #0f1419 0%, #1a2332 100%);
            color: white;
            padding: 20px 0;
            border-radius: 20px;
            margin-right: 15px;
            box-shadow: 0 12px 35px rgba(0, 0, 0, 0.5);
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.9);
            padding: 15px 22px;
            margin: 7px 14px;
            border-radius: 14px;
            font-weight: 600;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.6);
        }
        .main-content {
            padding: 30px;
            margin: 0 auto;
            max-width: 100%;
        }
        .main-content h2 {
            color: white;
            font-weight: 800;
            text-shadow: 0 3px 10px rgba(0, 0, 0, 0.4);
            font-size: 2rem;
        }
        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.25);
            margin-bottom: 25px;
            background: rgba(255, 255, 255, 0.99);
            backdrop-filter: blur(12px);
        }
        .card-header {
            border-radius: 20px 20px 0 0 !important;
            border: none;
            font-weight: 800;
            padding: 20px 28px;
            font-size: 1.15rem;
        }
        .card-header.bg-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
        }
        .card-header.bg-success {
            background: linear-gradient(135deg, #00b894 0%, #00cec9 100%) !important;
        }
        .card-header.bg-info {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%) !important;
        }
        .card-header.bg-secondary {
            background: linear-gradient(135deg, #0f1419 0%, #1a2332 100%) !important;
        }
        .card-body {
            padding: 28px;
        }
        .notification {
            position: fixed;
            top: 25px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 2000;
            max-width: 540px;
            width: calc(100% - 60px);
            padding: 18px 24px;
            border-radius: 16px;
            font-size: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
        }
        .error-message {
            background: #fee2e2;
            color: #dc2626;
            border-left: 6px solid #ef4444;
        }
        .success-message {
            background: #c6f6d5;
            color: #22543d;
            border-left: 6px solid #38a169;
        }
        .btn {
            border-radius: 12px;
            font-weight: 700;
            padding: 13px 26px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.25);
            border: none;
            font-size: 1rem;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #5568d3 0%, #653a9f 100%);
            box-shadow: 0 7px 20px rgba(102, 126, 234, 0.5);
            color: white;
        }
        .btn-success {
            background: linear-gradient(135deg, #00b894 0%, #00cec9 100%);
            color: white;
        }
        .btn-success:hover {
            background: linear-gradient(135deg, #009975 0%, #00b3ae 100%);
            box-shadow: 0 7px 20px rgba(0, 184, 148, 0.5);
            color: white;
        }
        .btn-info {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-info:hover {
            background: linear-gradient(135deg, #3d9be8 0%, #00d9e6 100%);
            box-shadow: 0 7px 20px rgba(79, 172, 254, 0.5);
            color: white;
        }
        .btn-danger {
            background: linear-gradient(135deg, #d63031 0%, #e17055 100%);
            color: white;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0292a 0%, #d15f44 100%);
            box-shadow: 0 7px 20px rgba(214, 48, 49, 0.5);
            color: white;
        }
        .btn-warning {
            background: linear-gradient(135deg, #fdcb6e 0%, #e17055 100%);
            color: white;
        }
        .btn-warning:hover {
            background: linear-gradient(135deg, #fdc04a 0%, #d15f44 100%);
            box-shadow: 0 7px 20px rgba(253, 203, 110, 0.5);
            color: white;
        }
        .btn-secondary {
            background: linear-gradient(135deg, #2d3436 0%, #636e72 100%);
            color: white;
        }
        .btn-secondary:hover {
            background: linear-gradient(135deg, #1e2224 0%, #525a5e 100%);
            box-shadow: 0 7px 20px rgba(45, 52, 54, 0.5);
            color: white;
        }
        .btn-sm {
            padding: 9px 18px;
            font-size: 0.875rem;
        }
        .form-select, .form-control {
            border-radius: 12px;
            border: 2px solid #d1d5db;
            padding: 11px 16px;
            font-weight: 500;
        }
        .form-select:focus, .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.3rem rgba(102, 126, 234, 0.25);
        }
        .form-label {
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 10px;
            font-size: 1rem;
        }
        .table {
            border-radius: 12px;
            overflow: hidden;
        }
        .table thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .table thead th {
            border: none;
            font-weight: 700;
            padding: 18px;
            font-size: 1rem;
        }
        .table tbody tr {
            border-bottom: 1px solid #e5e7eb;
        }
        .table tbody tr:hover {
            background-color: #f3f4f6;
        }
        .badge {
            font-weight: 600;
            padding: 6px 12px;
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- Top Navigation Bar -->
        <div class="row">
            <div class="col-12 sidebar-horizontal">
                <div class="d-flex align-items-center justify-content-between px-4 py-3">
                    <h4 class="mb-0"><i class="fas fa-graduation-cap me-2"></i>Attendance System</h4>
                    <nav class="nav">
                        <a class="nav-link" href="dashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
                        <a class="nav-link" href="add_teacher.php"><i class="fas fa-chalkboard-teacher me-2"></i>Add Teacher</a>
                        <a class="nav-link" href="add_student.php"><i class="fas fa-user-graduate me-2"></i>Add Student</a>
                        <a class="nav-link active" href="assign_classes.php"><i class="fas fa-users-class me-2"></i>Assign Classes</a>
                        <a class="nav-link" href="face_scanner.php"><i class="fas fa-camera me-2"></i>Face Scanner</a>
                        <a class="nav-link" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a>
                        <a class="nav-link" href="time_management.php"><i class="fas fa-clock me-2"></i>Time Management</a>
                        <a class="nav-link" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                    </nav>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 main-content">
                <h2 class="mb-4"><i class="fas fa-users-class me-2"></i>Assign Classes</h2>
                
                <?php if ($error): ?>
                    <div class="notification error-message" id="notification">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="notification success-message" id="notification">
                        <i class="fas fa-check-circle me-2"></i>
                        <span><?php echo htmlspecialchars($success); ?></span>
                    </div>
                <?php endif; ?>

                <!-- Create Class -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Create New Class</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="create_class" value="1">
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label for="class_name" class="form-label">Class Name <span class="text-danger">*</span></label>
                                    <select class="form-select" id="class_name" name="class_name" required>
                                        <option value="">Select Class</option>
                                        <option value="Programming">Programming</option>
                                        <option value="Electronic">Electronic</option>
                                        <option value="Multimedia">Multimedia</option>
                                        <option value="Accounting">Accounting</option>
                                        <option value="Computer Networking">Computer Networking</option>
                                        <option value="Business Administration / Management">Business Administration / Management</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="teacher_name" class="form-label">Assign Teacher</label>
                                    <select class="form-select" id="teacher_name" name="teacher_name">
                                        <option value="">Select Teacher</option>
                                        <?php 
                                        $teachers->data_seek(0);
                                        while ($teacher = $teachers->fetch_assoc()): ?>
                                            <option value="<?php echo htmlspecialchars($teacher['name']); ?>"><?php echo htmlspecialchars($teacher['name'] . ' (' . $teacher['teacher_id'] . ')'); ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="start_time" class="form-label">Start Time</label>
                                    <input type="time" class="form-control" id="start_time" name="start_time" value="09:00">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="end_time" class="form-label">End Time</label>
                                    <input type="time" class="form-control" id="end_time" name="end_time" value="17:00">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Create Class
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Assign Student to Class -->
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-user-graduate me-2"></i>Assign Student to Class</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="assign_student" value="1">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="class_name_student" class="form-label">Select Class <span class="text-danger">*</span></label>
                                    <select class="form-select" id="class_name_student" name="class_name" required>
                                        <option value="">Select Class</option>
                                        <?php 
                                        $classes->data_seek(0);
                                        while ($class = $classes->fetch_assoc()): ?>
                                            <option value="<?php echo htmlspecialchars($class['class_name']); ?>">
                                                <?php echo htmlspecialchars($class['class_name']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="teacher_name_student" class="form-label">Select Teacher <span class="text-danger">*</span></label>
                                    <select class="form-select" id="teacher_name_student" name="teacher_name" required>
                                        <option value="">Select Teacher</option>
                                        <?php 
                                        $teachers->data_seek(0);
                                        while ($teacher = $teachers->fetch_assoc()): ?>
                                            <option value="<?php echo htmlspecialchars($teacher['name']); ?>">
                                                <?php echo htmlspecialchars($teacher['name'] . ' (' . $teacher['teacher_id'] . ')'); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="student_name_assign" class="form-label">Select Student <span class="text-danger">*</span></label>
                                    <select class="form-select" id="student_name_assign" name="student_name" required>
                                        <option value="">Select Student</option>
                                        <?php 
                                        $students->data_seek(0);
                                        while ($student = $students->fetch_assoc()): ?>
                                            <option value="<?php echo htmlspecialchars($student['name']); ?>">
                                                <?php echo htmlspecialchars($student['name'] . ' (' . $student['student_id'] . ')'); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-info text-white">
                                <i class="fas fa-link me-2"></i>Assign Student
                            </button>
                        </form>
                    </div>
                </div>

                <!-- List All Classes -->
                <div class="card">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>All Classes</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Teacher</th>
                                        <th>Students</th>
                                        <th>Start Time</th>
                                        <th>End Time</th>
                                        <th>Total Students</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    // Get unique classes to avoid duplicates
                                    $unique_classes = [];
                                    $classes->data_seek(0);
                                    while ($class = $classes->fetch_assoc()) {
                                        $class_name = $class['class_name'];
                                        if (!isset($unique_classes[$class_name])) {
                                            $unique_classes[$class_name] = $class;
                                        }
                                    }
                                    
                                    foreach ($unique_classes as $class): 
                                        $class_name_escaped = $conn->real_escape_string($class['class_name']);
                                        
                                        // Get all teachers and their students for this class
                                        $assignments_query = "SELECT teacher_name, GROUP_CONCAT(student_name ORDER BY student_name SEPARATOR ', ') as students, COUNT(*) as count 
                                                             FROM class_assignments 
                                                             WHERE class_name = '$class_name_escaped' 
                                                             GROUP BY teacher_name 
                                                             ORDER BY teacher_name";
                                        $assignments = $conn->query($assignments_query);
                                        
                                        $total_students = $conn->query("SELECT COUNT(*) as count FROM class_assignments WHERE class_name = '$class_name_escaped'")->fetch_assoc()['count'];
                                        
                                        $rowspan = $assignments->num_rows > 0 ? $assignments->num_rows : 1;
                                        $is_first_row = true;
                                        
                                        if ($assignments->num_rows > 0):
                                            $assignments->data_seek(0);
                                            while ($assignment = $assignments->fetch_assoc()):
                                    ?>
                                        <tr>
                                            <?php if ($is_first_row): ?>
                                                <td rowspan="<?php echo $rowspan; ?>"><strong><?php echo htmlspecialchars($class['class_name']); ?></strong></td>
                                            <?php endif; ?>
                                            <td><?php echo htmlspecialchars($assignment['teacher_name'] ?? 'Not Assigned'); ?></td>
                                            <td>
                                                <?php 
                                                if (!empty($assignment['students'])) {
                                                    $students_list = explode(', ', $assignment['students']);
                                                    foreach ($students_list as $student) {
                                                        $student_trimmed = trim($student);
                                                        echo '<span class="badge bg-info me-1 mb-1">' . htmlspecialchars($student_trimmed);
                                                        echo ' <a href="?delete_assignment=1&class_name=' . urlencode($class['class_name']) . '&student_name=' . urlencode($student_trimmed) . '" class="text-white" onclick="return confirm(\'Are you sure you want to remove ' . htmlspecialchars($student_trimmed) . ' from ' . htmlspecialchars($class['class_name']) . '?\');" title="Remove student"><i class="fas fa-times"></i></a>';
                                                        echo '</span>';
                                                    }
                                                } else {
                                                    echo '<span class="text-muted">No students</span>';
                                                }
                                                ?>
                                            </td>
                                            <?php if ($is_first_row): ?>
                                                <td rowspan="<?php echo $rowspan; ?>"><?php echo date('h:i A', strtotime($class['start_time'])); ?></td>
                                                <td rowspan="<?php echo $rowspan; ?>"><?php echo date('h:i A', strtotime($class['end_time'])); ?></td>
                                                <td rowspan="<?php echo $rowspan; ?>"><span class="badge bg-primary"><?php echo $total_students; ?></span></td>
                                            <?php endif; ?>
                                            <td>
                                                <?php if (!empty($assignment['teacher_name'])): ?>
                                                    <a href="?delete_teacher_class=1&class_name=<?php echo urlencode($class['class_name']); ?>&teacher_name=<?php echo urlencode($assignment['teacher_name']); ?>" 
                                                       class="btn btn-sm btn-danger" 
                                                       onclick="return confirm('Are you sure you want to delete all students for <?php echo htmlspecialchars($assignment['teacher_name']); ?> in <?php echo htmlspecialchars($class['class_name']); ?>? This action cannot be undone.');" 
                                                       title="Delete all students for this teacher">
                                                        <i class="fas fa-trash me-1"></i>Delete
                                                    </a>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php 
                                                $is_first_row = false;
                                            endwhile;
                                        else:
                                    ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($class['class_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($class['teacher_name'] ?? 'Not Assigned'); ?></td>
                                            <td><span class="text-muted">No students assigned</span></td>
                                            <td><?php echo date('h:i A', strtotime($class['start_time'])); ?></td>
                                            <td><?php echo date('h:i A', strtotime($class['end_time'])); ?></td>
                                            <td><span class="badge bg-primary">0</span></td>
                                            <td>
                                                <a href="?delete_class_all=1&class_name=<?php echo urlencode($class['class_name']); ?>" 
                                                   class="btn btn-sm btn-danger" 
                                                   onclick="return confirm('Are you sure you want to delete ALL students from <?php echo htmlspecialchars($class['class_name']); ?>? This action cannot be undone.');" 
                                                   title="Delete all students from this class">
                                                    <i class="fas fa-trash me-1"></i>Delete All
                                                </a>
                                            </td>
                                        </tr>
                                    <?php 
                                        endif;
                                    endforeach; 
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(function() {
                    notification.style.display = 'none';
                }, 3000);
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>
