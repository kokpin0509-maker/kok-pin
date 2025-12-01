<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$conn = getDBConnection();

// Get filter parameters
$date_filter = $_GET['date'] ?? date('Y-m-d');
$class_filter = $_GET['class_name'] ?? '';

// Build query - Join with class_assignments to get class_name and teacher_name if missing
// Use COALESCE to get value from attendance table first, then from class_assignments if null or empty
$query = "SELECT 
    a.id,
    a.student_name,
    a.date,
    a.check_in,
    a.check_out,
    a.status,
    a.created_at,
    a.updated_at,
    CASE 
        WHEN a.class_name IS NOT NULL AND a.class_name != '' THEN a.class_name
        ELSE ca.class_name
    END as class_name,
    CASE 
        WHEN a.teacher_name IS NOT NULL AND a.teacher_name != '' THEN a.teacher_name
        ELSE ca.teacher_name
    END as teacher_name
FROM attendance a
LEFT JOIN class_assignments ca ON a.student_name = ca.student_name
WHERE a.date = ?";
$params = [$date_filter];
$types = "s";

if (!empty($class_filter)) {
    $query .= " AND (
        (a.class_name IS NOT NULL AND a.class_name != '' AND a.class_name = ?) OR
        (a.class_name IS NULL OR a.class_name = '') AND ca.class_name = ?
    )";
    $params[] = $class_filter;
    $params[] = $class_filter;
    $types .= "ss";
}

$query .= " ORDER BY a.student_name ASC, a.check_in DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$attendance_records = $stmt->get_result();

// Get classes for filter
$classes = $conn->query("SELECT DISTINCT class_name FROM classes ORDER BY class_name");

// Get statistics
$total_present = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE date = '$date_filter'")->fetch_assoc()['count'];
$early_arrivals = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE date = '$date_filter' AND status = 'Arrive early'")->fetch_assoc()['count'];
$late_arrivals = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE date = '$date_filter' AND (status = 'late' OR status = 'arrive late')")->fetch_assoc()['count'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            transition: none !important;
            animation: none !important;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 50%, #c44569 100%);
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
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(255, 107, 107, 0.6);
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
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(255, 107, 107, 0.6);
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
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%) !important;
        }
        .card-header.bg-success {
            background: linear-gradient(135deg, #00b894 0%, #00cec9 100%) !important;
        }
        .card-header.bg-danger {
            background: linear-gradient(135deg, #d63031 0%, #c44569 100%) !important;
        }
        .card-header.bg-info {
            background: linear-gradient(135deg, #74b9ff 0%, #0984e3 100%) !important;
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
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
            color: white;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #e55555 0%, #d44a5d 100%);
            box-shadow: 0 7px 20px rgba(255, 107, 107, 0.5);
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
            background: linear-gradient(135deg, #d63031 0%, #c44569 100%);
            color: white;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0292a 0%, #b03a5a 100%);
            box-shadow: 0 7px 20px rgba(214, 48, 49, 0.5);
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
            border-color: #ff6b6b;
            box-shadow: 0 0 0 0.3rem rgba(255, 107, 107, 0.25);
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
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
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
        .badge-early { 
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        .badge-late { 
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }
        .badge-ontime { 
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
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
                        <a class="nav-link active" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a>
                        <a class="nav-link" href="time_management.php"><i class="fas fa-clock me-2"></i>Time Management</a>
                        <a class="nav-link" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                    </nav>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 main-content">
                <h2 class="mb-4"><i class="fas fa-calendar-check me-2"></i>Student Attendance</h2>
                
                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card" style="background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%); color: white;">
                            <div class="card-body">
                                <h5><i class="fas fa-users me-2"></i>Total Present</h5>
                                <h2><?php echo $total_present; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card" style="background: linear-gradient(135deg, #00b894 0%, #00cec9 100%); color: white;">
                            <div class="card-body">
                                <h5><i class="fas fa-clock me-2"></i>Early Arrivals</h5>
                                <h2><?php echo $early_arrivals; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card" style="background: linear-gradient(135deg, #d63031 0%, #c44569 100%); color: white;">
                            <div class="card-body">
                                <h5><i class="fas fa-exclamation-triangle me-2"></i>Late Arrivals</h5>
                                <h2><?php echo $late_arrivals; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card" style="background: linear-gradient(135deg, #74b9ff 0%, #0984e3 100%); color: white;">
                            <div class="card-body">
                                <h5><i class="fas fa-percentage me-2"></i>On Time</h5>
                                <h2><?php echo $total_present - $early_arrivals - $late_arrivals; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card">
                    <div class="card-body">
                        <form method="GET" action="" class="row g-3">
                            <div class="col-md-4">
                                <label for="date" class="form-label"><i class="fas fa-calendar me-2"></i>Date</label>
                                <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="class_name" class="form-label"><i class="fas fa-users-class me-2"></i>Class</label>
                                <select class="form-select" id="class_name" name="class_name">
                                    <option value="">All Classes</option>
                                    <?php while ($class = $classes->fetch_assoc()): ?>
                                        <option value="<?php echo htmlspecialchars($class['class_name']); ?>" <?php echo ($class_filter == $class['class_name']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-filter me-2"></i>Filter
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Attendance Records -->
                <div class="card">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Attendance Records</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th><i class="fas fa-user me-2"></i>Student Name</th>
                                        <th><i class="fas fa-users-class me-2"></i>Class Name</th>
                                        <th><i class="fas fa-chalkboard-teacher me-2"></i>Teacher Name</th>
                                        <th><i class="fas fa-sign-in-alt me-2"></i>Check-In</th>
                                        <th><i class="fas fa-sign-out-alt me-2"></i>Check-Out</th>
                                        <th><i class="fas fa-info-circle me-2"></i>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($record = $attendance_records->fetch_assoc()): 
                                        // Format check-in time
                                        if (!empty($record['check_in']) && $record['check_in'] != '00:00:00') {
                                            $check_in_time = strtotime($record['check_in']);
                                            $check_in = $check_in_time !== false ? date('h:i A', $check_in_time) : 'N/A';
                                        } else {
                                            $check_in = 'N/A';
                                        }
                                        
                                        // Format check-out time - ensure proper handling of NULL, empty, and zero values
                                        if (!empty($record['check_out']) && $record['check_out'] != '00:00:00') {
                                            $check_out_time = strtotime($record['check_out']);
                                            $check_out = $check_out_time !== false ? date('h:i A', $check_out_time) : 'N/A';
                                        } else {
                                            $check_out = 'N/A';
                                        }
                                        
                                        $status_badge = '';
                                        if ($record['status'] == 'Arrive early') {
                                            $status_badge = '<span class="badge badge-early">Arrive Early</span>';
                                        } elseif ($record['status'] == 'late' || $record['status'] == 'arrive late') {
                                            $status_badge = '<span class="badge badge-late">Late</span>';
                                        } else {
                                            $status_badge = '<span class="badge badge-ontime">Present</span>';
                                        }
                                        
                                        // Get class_name and teacher_name, use N/A if empty
                                        $class_name = !empty($record['class_name']) ? htmlspecialchars($record['class_name']) : 'N/A';
                                        $teacher_name = !empty($record['teacher_name']) ? htmlspecialchars($record['teacher_name']) : 'N/A';
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($record['student_name']); ?></td>
                                            <td><?php echo $class_name; ?></td>
                                            <td><?php echo $teacher_name; ?></td>
                                            <td><?php echo $check_in; ?></td>
                                            <td><?php echo $check_out; ?></td>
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
</body>
</html>
<?php $conn->close(); ?>
