<?php
require_once 'config.php';

// Set timezone to Asia/Kuala_Lumpur
date_default_timezone_set('Asia/Kuala_Lumpur');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$error = '';
$success = '';

$conn = getDBConnection();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_start_time'])) {
        $class_id = $_POST['class_id'] ?? '';
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        
        if (empty($class_id) || empty($start_time)) {
            $error = 'Please select class and set start time';
        } else {
            if (!empty($end_time)) {
                $stmt = $conn->prepare("UPDATE classes SET start_time = ?, end_time = ? WHERE id = ?");
                $stmt->bind_param("ssi", $start_time, $end_time, $class_id);
            } else {
                $stmt = $conn->prepare("UPDATE classes SET start_time = ? WHERE id = ?");
                $stmt->bind_param("si", $start_time, $class_id);
            }
            
            if ($stmt->execute()) {
                $success = 'Start time and end time updated successfully!';
                // Recalculate attendance status for today
                recalculateAttendanceStatus($conn, $class_id);
            } else {
                $error = 'Failed to update start time';
            }
            $stmt->close();
        }
    } elseif (isset($_POST['adjust_time'])) {
        $attendance_id = $_POST['attendance_id'] ?? '';
        $check_in = $_POST['check_in'] ?? '';
        $check_out = $_POST['check_out'] ?? '';
        
        if (empty($attendance_id)) {
            $error = 'Please select attendance record';
        } else {
            // Get attendance and class info
            $stmt = $conn->prepare("SELECT a.*, c.start_time FROM attendance a LEFT JOIN classes c ON a.class_name = c.class_name WHERE a.id = ?");
            $stmt->bind_param("i", $attendance_id);
            $stmt->execute();
            $attendance = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            // Calculate status based on check-in time
            $status = calculateArrivalStatus($check_in, $attendance['start_time'] ?? '09:00:00');
            
            $stmt = $conn->prepare("UPDATE attendance SET check_in = ?, check_out = ?, status = ? WHERE id = ?");
            $stmt->bind_param("sssi", $check_in, $check_out, $status, $attendance_id);
            
            if ($stmt->execute()) {
                $success = 'Attendance time adjusted successfully!';
            } else {
                $error = 'Failed to adjust time';
            }
            $stmt->close();
        }
    }
}

// Function to calculate arrival status
function calculateArrivalStatus($check_in, $start_time) {
    if (empty($check_in)) return 'present';
    
    $check_in_time = strtotime($check_in);
    $start_time_ts = strtotime($start_time);
    
    $diff = $check_in_time - $start_time_ts;
    $minutes = $diff / 60;
    
    if ($minutes < -10) {
        return 'Arrive early';
    } elseif ($minutes > 10) {
        return 'late';
    } else {
        return 'present';
    }
}

// Function to recalculate attendance status
function recalculateAttendanceStatus($conn, $class_id) {
    $today = date('Y-m-d');
    $class = $conn->query("SELECT class_name, start_time FROM classes WHERE id = $class_id")->fetch_assoc();
    
    if ($class) {
        $class_name = $conn->real_escape_string($class['class_name']);
        $attendances = $conn->query("SELECT * FROM attendance WHERE class_name = '$class_name' AND date = '$today'");
        
        while ($attendance = $attendances->fetch_assoc()) {
            if ($attendance['check_in']) {
                $status = calculateArrivalStatus($attendance['check_in'], $class['start_time']);
                
                $stmt = $conn->prepare("UPDATE attendance SET status = ? WHERE id = ?");
                $stmt->bind_param("si", $status, $attendance['id']);
                $stmt->execute();
                $stmt->close();
            }
        }
    }
}

// Get classes
$classes = $conn->query("SELECT * FROM classes ORDER BY class_name");

// Get today's summary
$today = date('Y-m-d');
$summary = $conn->query("
    SELECT 
        COUNT(*) as total_present,
        SUM(CASE WHEN status = 'Arrive early' THEN 1 ELSE 0 END) as early_count,
        SUM(CASE WHEN status IN ('late', 'arrive late') THEN 1 ELSE 0 END) as late_count,
        SUM(CASE WHEN status = 'present' OR status IS NULL THEN 1 ELSE 0 END) as ontime_count,
        AVG(TIME_TO_SEC(check_in)) as avg_checkin_seconds
    FROM attendance 
    WHERE date = '$today'
")->fetch_assoc();

$avg_time = $summary['avg_checkin_seconds'] ? date('h:i A', $summary['avg_checkin_seconds']) : 'N/A';

// Get recent attendance for adjustment - Use subquery to get class_name to avoid duplicates
$recent_attendance = $conn->query("
    SELECT 
        a.id,
        a.student_name,
        a.date,
        a.check_in,
        a.check_out,
        a.status,
        a.created_at,
        a.updated_at,
        COALESCE(
            NULLIF(a.class_name, ''),
            (SELECT ca.class_name FROM class_assignments ca WHERE ca.student_name = a.student_name LIMIT 1)
        ) as class_name,
        (SELECT c.start_time FROM classes c 
         WHERE c.class_name = COALESCE(
             NULLIF(a.class_name, ''),
             (SELECT ca.class_name FROM class_assignments ca WHERE ca.student_name = a.student_name LIMIT 1)
         ) LIMIT 1) as start_time
    FROM attendance a
    WHERE a.date = '$today'
    ORDER BY a.student_name ASC, a.check_in DESC
    LIMIT 20
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Time Management - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            transition: none !important;
            animation: none !important;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #0c3487 0%, #a2b6df 50%, #6b8dd6 100%);
            background-attachment: fixed;
            margin: 0;
            padding: 15px;
            min-height: 100vh;
        }
        .container-fluid {
            padding-left: 15px;
            padding-right: 15px;
            max-width: 100%;
            margin: 0 auto;
        }
        .row {
            margin-left: -15px;
            margin-right: -15px;
        }
        .row > [class*="col-"] {
            padding-left: 15px;
            padding-right: 15px;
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
            background: linear-gradient(135deg, #0c3487 0%, #6b8dd6 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(12, 52, 135, 0.6);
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
            background: linear-gradient(135deg, #0c3487 0%, #6b8dd6 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(12, 52, 135, 0.6);
        }
        .main-content {
            padding: 30px;
            padding-left: 15px;
            padding-right: 15px;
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
            background: linear-gradient(135deg, #0c3487 0%, #6b8dd6 100%) !important;
        }
        .card-header.bg-success {
            background: linear-gradient(135deg, #00b894 0%, #00cec9 100%) !important;
        }
        .card-header.bg-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%) !important;
        }
        .card-header.bg-info {
            background: linear-gradient(135deg, #74b9ff 0%, #0984e3 100%) !important;
        }
        .card-header.bg-warning {
            background: linear-gradient(135deg, #fdcb6e 0%, #e17055 100%) !important;
        }
        .card-header.bg-secondary {
            background: linear-gradient(135deg, #636e72 0%, #2d3436 100%) !important;
        }
        .card-body {
            padding: 28px;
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
            background: linear-gradient(135deg, #0c3487 0%, #6b8dd6 100%);
            color: white;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #0a2a6f 0%, #5a7bc6 100%);
            box-shadow: 0 7px 20px rgba(12, 52, 135, 0.5);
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
        .btn-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
            color: white;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #e55555 0%, #d44a5d 100%);
            box-shadow: 0 7px 20px rgba(255, 107, 107, 0.5);
            color: white;
        }
        .btn-info {
            background: linear-gradient(135deg, #74b9ff 0%, #0984e3 100%);
            color: white;
        }
        .btn-info:hover {
            background: linear-gradient(135deg, #5aa3e6 0%, #0769c4 100%);
            box-shadow: 0 7px 20px rgba(116, 185, 255, 0.5);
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
            background: linear-gradient(135deg, #636e72 0%, #2d3436 100%);
            color: white;
        }
        .btn-secondary:hover {
            background: linear-gradient(135deg, #525a5e 0%, #1e2224 100%);
            box-shadow: 0 7px 20px rgba(45, 52, 54, 0.5);
            color: white;
        }
        .form-select, .form-control {
            border-radius: 12px;
            border: 2px solid #d1d5db;
            padding: 11px 16px;
            font-weight: 500;
        }
        .form-select:focus, .form-control:focus {
            border-color: #0c3487;
            box-shadow: 0 0 0 0.3rem rgba(12, 52, 135, 0.25);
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
            background: linear-gradient(135deg, #0c3487 0%, #6b8dd6 100%);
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
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.875rem;
        }
        .notification {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 2000;
            max-width: 540px;
            width: calc(100% - 60px);
            padding: 18px 24px;
            border-radius: 16px;
            font-size: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
            margin: 0 auto;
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
                        <a class="nav-link" href="assign_classes.php"><i class="fas fa-users-class me-2"></i>Assign Classes</a>
                        <a class="nav-link" href="face_scanner.php"><i class="fas fa-camera me-2"></i>Face Scanner</a>
                        <a class="nav-link" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a>
                        <a class="nav-link active" href="time_management.php"><i class="fas fa-clock me-2"></i>Time Management</a>
                        <a class="nav-link" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                    </nav>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 main-content">
                <h2 class="mb-4"><i class="fas fa-clock me-2"></i>Time Management</h2>
                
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

                <!-- Daily Summary -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Daily Summary - <?php echo date('F d, Y'); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <h6><i class="fas fa-users me-2"></i>Total Present</h6>
                                <h3><?php echo $summary['total_present'] ?? 0; ?></h3>
                            </div>
                            <div class="col-md-3">
                                <h6><i class="fas fa-clock me-2"></i>Early Arrivals</h6>
                                <h3 class="text-success"><?php echo $summary['early_count'] ?? 0; ?></h3>
                            </div>
                            <div class="col-md-3">
                                <h6><i class="fas fa-exclamation-triangle me-2"></i>Late Arrivals</h6>
                                <h3 class="text-danger"><?php echo $summary['late_count'] ?? 0; ?></h3>
                            </div>
                            <div class="col-md-3">
                                <h6><i class="fas fa-percentage me-2"></i>Average Arrival Time</h6>
                                <h3><?php echo $avg_time; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Set Start Time and End Time -->
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-cog me-2"></i>Set School/Office Start Time and End Time</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="update_start_time" value="1">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="class_id" class="form-label"><i class="fas fa-users-class me-2"></i>Select Class</label>
                                    <select class="form-select" id="class_id" name="class_id" required onchange="loadClassTimes()">
                                        <option value="">Select Class</option>
                                        <?php 
                                        $classes->data_seek(0);
                                        while ($class = $classes->fetch_assoc()): 
                                            $current_start = date('H:i', strtotime($class['start_time']));
                                            $current_end = !empty($class['end_time']) ? date('H:i', strtotime($class['end_time'])) : '17:00';
                                        ?>
                                            <option value="<?php echo $class['id']; ?>" 
                                                data-start="<?php echo $current_start; ?>"
                                                data-end="<?php echo $current_end; ?>">
                                                <?php echo htmlspecialchars($class['class_name']); ?> 
                                                (Start: <?php echo date('h:i A', strtotime($class['start_time'])); ?><?php echo !empty($class['end_time']) ? ', End: ' . date('h:i A', strtotime($class['end_time'])) : ''; ?>)
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="start_time" class="form-label"><i class="fas fa-clock me-2"></i>Start Time</label>
                                    <input type="time" class="form-control" id="start_time" name="start_time" value="09:00" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="end_time" class="form-label"><i class="fas fa-stopwatch me-2"></i>End Time</label>
                                    <input type="time" class="form-control" id="end_time" name="end_time" value="17:00">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save me-2"></i>Update Start Time and End Time
                            </button>
                            <small class="text-muted d-block mt-2">System will automatically recalculate attendance status based on the start time.</small>
                        </form>
                    </div>
                </div>

                <!-- Time Adjustment -->
                <div class="card">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Time Adjustment (Admin Only)</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="" id="adjustForm">
                            <input type="hidden" name="adjust_time" value="1">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="attendance_id" class="form-label"><i class="fas fa-list me-2"></i>Select Attendance Record</label>
                                    <select class="form-select" id="attendance_id" name="attendance_id" required onchange="loadAttendanceData()">
                                        <option value="">Select Record</option>
                                        <?php 
                                        $recent_attendance->data_seek(0);
                                        while ($att = $recent_attendance->fetch_assoc()): ?>
                                            <option value="<?php echo $att['id']; ?>" 
                                                data-checkin="<?php echo $att['check_in'] ?? ''; ?>"
                                                data-checkout="<?php echo $att['check_out'] ?? ''; ?>">
                                                <?php echo htmlspecialchars($att['student_name'] . ' - ' . date('h:i A', strtotime($att['check_in'] ?? '00:00:00'))); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="check_in" class="form-label"><i class="fas fa-sign-in-alt me-2"></i>Check-In Time</label>
                                    <input type="time" class="form-control" id="check_in" name="check_in" step="1">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="check_out" class="form-label"><i class="fas fa-sign-out-alt me-2"></i>Check-Out Time</label>
                                    <input type="time" class="form-control" id="check_out" name="check_out" step="1">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-save me-2"></i>Adjust Time
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Recent Attendance Records -->
                <div class="card">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Recent Attendance Records</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th><i class="fas fa-user me-2"></i>Student</th>
                                        <th><i class="fas fa-users-class me-2"></i>Class Name</th>
                                        <th><i class="fas fa-sign-in-alt me-2"></i>Check-In</th>
                                        <th><i class="fas fa-sign-out-alt me-2"></i>Check-Out</th>
                                        <th><i class="fas fa-info-circle me-2"></i>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $recent_attendance->data_seek(0);
                                    while ($att = $recent_attendance->fetch_assoc()): 
                                        $status_badge = '';
                                        $status = $att['status'] ?? 'present';
                                        if ($status == 'Arrive early') {
                                            $status_badge = '<span class="badge bg-success">Early</span>';
                                        } elseif (in_array($status, ['late', 'arrive late'])) {
                                            $status_badge = '<span class="badge bg-danger">Late</span>';
                                        } else {
                                            $status_badge = '<span class="badge bg-primary">On Time</span>';
                                        }
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($att['student_name']); ?></td>
                                            <td><?php echo !empty($att['class_name']) ? htmlspecialchars($att['class_name']) : 'N/A'; ?></td>
                                            <td><?php echo $att['check_in'] ? date('h:i A', strtotime($att['check_in'])) : 'N/A'; ?></td>
                                            <td><?php echo $att['check_out'] ? date('h:i A', strtotime($att['check_out'])) : 'N/A'; ?></td>
                                            <td><?php echo $status_badge; ?></td>
                                        </tr>
                                    <?php endwhile; ?>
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
        function loadAttendanceData() {
            const select = document.getElementById('attendance_id');
            const option = select.options[select.selectedIndex];
            if (option.value) {
                document.getElementById('check_in').value = option.dataset.checkin ? option.dataset.checkin.substring(0, 5) : '';
                document.getElementById('check_out').value = option.dataset.checkout ? option.dataset.checkout.substring(0, 5) : '';
            }
        }
        
        function loadClassTimes() {
            const select = document.getElementById('class_id');
            const option = select.options[select.selectedIndex];
            if (option.value) {
                const startTime = option.dataset.start || '09:00';
                const endTime = option.dataset.end || '17:00';
                document.getElementById('start_time').value = startTime;
                document.getElementById('end_time').value = endTime;
            }
        }
        
        // Auto-hide notifications after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(function() {
                    notification.style.display = 'none';
                }, 5000);
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>

