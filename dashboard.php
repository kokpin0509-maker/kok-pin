<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Handle AJAX request for chart data
if (isset($_GET['action']) && $_GET['action'] == 'get_chart_data') {
    // Suppress any output before JSON
    if (ob_get_level()) {
        ob_clean();
    }
    header('Content-Type: application/json');
    
    try {
        $conn = getDBConnection();
        if (!$conn) {
            throw new Exception('Database connection failed');
        }
        
        $class_filter = $_GET['class'] ?? '';
        $period = $_GET['period'] ?? 'month';
        $month = $_GET['month'] ?? date('m');
        $year = $_GET['year'] ?? date('Y');
        
        // Calculate date range based on period
        $start_date = '';
        $end_date = date('Y-m-d');
        
        if ($period == 'month') {
            $start_date = date("$year-$month-01");
            $end_date = date("$year-$month-t");
        } elseif ($period == 'week') {
            $start_date = date('Y-m-d', strtotime('monday this week'));
        } elseif ($period == 'year') {
            $start_date = "$year-01-01";
            $end_date = "$year-12-31";
        } else {
            // Custom - use current month as default
            $start_date = date("$year-$month-01");
            $end_date = date("$year-$month-t");
        }
        
        // Build WHERE clause for different queries
        $base_where = "date BETWEEN '$start_date' AND '$end_date'";
        $class_where_condition = '';
        
        if (!empty($class_filter)) {
            $class_escaped = $conn->real_escape_string($class_filter);
            $class_where_condition = " AND (
                (class_name IS NOT NULL AND class_name = '$class_escaped') OR
                (class_name IS NULL OR class_name = '') AND student_name IN (
                    SELECT student_name FROM class_assignments WHERE class_name = '$class_escaped'
                )
            )";
        }
        
        $where_clause = "WHERE $base_where" . $class_where_condition;
    
        // Personal Attendance Pie Chart Data
        $personal_query = "SELECT 
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'arrive late' THEN 1 ELSE 0 END) as arrive_late,
            SUM(CASE WHEN status = 'Arrive early' THEN 1 ELSE 0 END) as arrive_early
            FROM attendance $where_clause";
        $personal_result = $conn->query($personal_query);
        if (!$personal_result) {
            throw new Exception('Personal query failed: ' . $conn->error);
        }
        $personal_data = $personal_result->fetch_assoc();
        
        $personal = [
            'labels' => ['Present', 'Late', 'Arrive Late', 'Arrive Early'],
            'values' => [
                $personal_data['present'] ?? 0,
                $personal_data['late'] ?? 0,
                $personal_data['arrive_late'] ?? 0,
                $personal_data['arrive_early'] ?? 0
            ]
        ];
    
        // Class Attendance Comparison Bar Chart Data
        // Build WHERE clause with table alias for subquery
        $class_base_where = "a.date BETWEEN '$start_date' AND '$end_date'";
        $class_where_condition = '';
        
        if (!empty($class_filter)) {
            $class_escaped = $conn->real_escape_string($class_filter);
            $class_where_condition = " AND (
                (a.class_name IS NOT NULL AND a.class_name = '$class_escaped') OR
                (a.class_name IS NULL OR a.class_name = '') AND a.student_name IN (
                    SELECT student_name FROM class_assignments WHERE class_name = '$class_escaped'
                )
            )";
        }
        
        $class_where_clause = "WHERE $class_base_where" . $class_where_condition;
        
        $class_query = "SELECT 
            class_name,
            COUNT(*) as count
            FROM (
                SELECT 
                    COALESCE(
                        NULLIF(a.class_name, ''),
                        (SELECT ca.class_name FROM class_assignments ca WHERE ca.student_name = a.student_name LIMIT 1),
                        'Unassigned'
                    ) as class_name
                FROM attendance a
                $class_where_clause
            ) as attendance_with_class
            GROUP BY class_name
            ORDER BY count DESC
            LIMIT 10";
        $class_result = $conn->query($class_query);
        if (!$class_result) {
            throw new Exception('Class query failed: ' . $conn->error);
        }
        
        $class_labels = [];
        $class_values = [];
        while ($row = $class_result->fetch_assoc()) {
            $class_labels[] = $row['class_name'] ?: 'Unassigned';
            $class_values[] = $row['count'];
        }
        
        $classes = [
            'labels' => $class_labels,
            'values' => $class_values
        ];
    
        // Attendance Trend Line Chart Data
        $trend_query = "SELECT date, COUNT(*) as count
            FROM attendance
            $where_clause
            GROUP BY date
            ORDER BY date ASC";
        $trend_result = $conn->query($trend_query);
        if (!$trend_result) {
            throw new Exception('Trend query failed: ' . $conn->error);
        }
        
        $trend_labels = [];
        $trend_values = [];
        while ($row = $trend_result->fetch_assoc()) {
            $trend_labels[] = date('M d', strtotime($row['date']));
        $trend_values[] = $row['count'];
        }
        
        $trend = [
            'labels' => $trend_labels,
            'values' => $trend_values
        ];
    
        $conn->close();
        
        echo json_encode([
            'success' => true,
            'personal' => $personal,
            'classes' => $classes,
            'trend' => $trend
        ]);
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        * {
            transition: none !important;
            animation: none !important;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 50%, #7e8ba3 100%);
            background-attachment: fixed;
            margin: 0;
            padding: 15px;
            min-height: 100vh;
        }
        .container-fluid {
            padding-left: 0;
            padding-right: 0;
        }
        .row {
            margin-left: 0;
            margin-right: 0;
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
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(30, 60, 114, 0.6);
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
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(30, 60, 114, 0.6);
        }
        .main-content {
            padding: 30px;
            padding-left: 15px;
            padding-right: 15px;
            width: 100%;
            display: block;
            visibility: visible;
            overflow: visible;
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
        .stat-card {
            color: white;
            padding: 28px;
            border-radius: 20px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
            position: relative;
            overflow: hidden;
        }
        .stat-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.15) 0%, transparent 70%);
        }
        .stat-card h3 {
            font-size: 36px;
            font-weight: 800;
            margin: 12px 0;
            position: relative;
            z-index: 1;
        }
        .stat-card p {
            position: relative;
            z-index: 1;
            font-weight: 600;
        }
        .stat-card i {
            position: relative;
            z-index: 1;
            opacity: 0.95;
        }
        .chart-container {
            position: relative;
            height: 250px;
            width: 100%;
        }
        canvas {
            max-height: 250px;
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
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #152a54 0%, #1f3d7a 100%);
            box-shadow: 0 7px 20px rgba(30, 60, 114, 0.5);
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
        .btn-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
            color: white;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #e55555 0%, #d44a5d 100%);
            box-shadow: 0 7px 20px rgba(255, 107, 107, 0.5);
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
            border-color: #1e3c72;
            box-shadow: 0 0 0 0.3rem rgba(30, 60, 114, 0.25);
        }
        .form-label {
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 10px;
            font-size: 1rem;
        }
        .card-header {
            border-radius: 20px 20px 0 0 !important;
            border: none;
            font-weight: 800;
            padding: 20px 28px;
            font-size: 1.15rem;
        }
        .card-header.bg-primary {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%) !important;
        }
        .card-header.bg-info {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%) !important;
        }
        .card-header.bg-success {
            background: linear-gradient(135deg, #00b894 0%, #00cec9 100%) !important;
        }
        .card-header.bg-warning {
            background: linear-gradient(135deg, #fdcb6e 0%, #e17055 100%) !important;
        }
        .card-body {
            padding: 28px;
        }
        .card-title {
            font-weight: 700;
            color: #333;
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
            border-radius: 14px;
            font-size: 15px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
            margin: 0 auto;
        }
        .success-message {
            background: #c6f6d5;
            color: #22543d;
            border-left: 6px solid #38a169;
        }
        .error-message {
            background: #fee2e2;
            color: #dc2626;
            border-left: 6px solid #ef4444;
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
                        <a class="nav-link active" href="dashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
                        <a class="nav-link" href="add_teacher.php"><i class="fas fa-chalkboard-teacher me-2"></i>Add Teacher</a>
                        <a class="nav-link" href="add_student.php"><i class="fas fa-user-graduate me-2"></i>Add Student</a>
                        <a class="nav-link" href="assign_classes.php"><i class="fas fa-users-class me-2"></i>Assign Classes</a>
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
                <h2 class="mb-4"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</h2>
                
                <?php if (isset($_SESSION['login_success'])): ?>
                    <div class="notification success-message" id="notification">
                        <i class="fas fa-check-circle me-2"></i>
                        <span><?php echo htmlspecialchars($_SESSION['login_success']); unset($_SESSION['login_success']); ?></span>
                    </div>
                <?php endif; ?>
                
                <div class="row">
                    <?php
                    $conn = getDBConnection();
                    
                    // Get statistics
                    $teachers_count = $conn->query("SELECT COUNT(*) as count FROM teachers")->fetch_assoc()['count'];
                    $students_count = $conn->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];
                    $classes_count = $conn->query("SELECT COUNT(*) as count FROM classes")->fetch_assoc()['count'];
                    $today_attendance = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE date = CURDATE()")->fetch_assoc()['count'];
                    
                    // Get classes for filter
                    $classes_list = $conn->query("SELECT DISTINCT class_name FROM classes ORDER BY class_name");
                    
                    $conn->close();
                    ?>
                    <div class="col-md-3">
                        <div class="card stat-card" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);">
                            <i class="fas fa-chalkboard-teacher fa-2x mb-2"></i>
                            <h3><?php echo $teachers_count; ?></h3>
                            <p class="mb-0"><i class="fas fa-users me-1"></i>Total Teachers</p>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card" style="background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);">
                            <i class="fas fa-user-graduate fa-2x mb-2"></i>
                            <h3><?php echo $students_count; ?></h3>
                            <p class="mb-0"><i class="fas fa-graduation-cap me-1"></i>Total Students</p>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card" style="background: linear-gradient(135deg, #74b9ff 0%, #0984e3 100%);">
                            <i class="fas fa-users-class fa-2x mb-2"></i>
                            <h3><?php echo $classes_count; ?></h3>
                            <p class="mb-0"><i class="fas fa-book me-1"></i>Total Classes</p>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card" style="background: linear-gradient(135deg, #00b894 0%, #00cec9 100%);">
                            <i class="fas fa-calendar-check fa-2x mb-2"></i>
                            <h3><?php echo $today_attendance; ?></h3>
                            <p class="mb-0"><i class="fas fa-clock me-1"></i>Today's Attendance</p>
                        </div>
                    </div>
                </div>
                <div class="card mt-4">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-info-circle me-2"></i>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h5>
                        <p class="card-text">Use the navigation menu to manage teachers, students, classes, and attendance records.</p>
                    </div>
                </div>

                <!-- Charts Section -->
                <div class="card mt-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Attendance Statistics</h5>
                    </div>
                    <div class="card-body">
                        <!-- Filters -->
                        <div class="row mb-4">
                            <div class="col-md-3 mb-3">
                                <label for="filter_class" class="form-label"><i class="fas fa-users-class me-2"></i>Select Class</label>
                                <select class="form-select" id="filter_class">
                                    <option value="">All Classes</option>
                                    <?php 
                                    $classes_list->data_seek(0);
                                    while ($class = $classes_list->fetch_assoc()): ?>
                                        <option value="<?php echo htmlspecialchars($class['class_name']); ?>">
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="filter_period" class="form-label"><i class="fas fa-calendar-alt me-2"></i>Period</label>
                                <select class="form-select" id="filter_period">
                                    <option value="month">This Month</option>
                                    <option value="week">This Week</option>
                                    <option value="year">This Year</option>
                                    <option value="custom">Custom</option>
                                </select>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label for="filter_month" class="form-label"><i class="fas fa-calendar me-2"></i>Select Month</label>
                                <select class="form-select" id="filter_month">
                                    <?php
                                    $months = ['01' => 'January', '02' => 'February', '03' => 'March', '04' => 'April', 
                                              '05' => 'May', '06' => 'June', '07' => 'July', '08' => 'August', 
                                              '09' => 'September', '10' => 'October', '11' => 'November', '12' => 'December'];
                                    foreach ($months as $num => $name): ?>
                                        <option value="<?php echo $num; ?>" <?php echo ($num == date('m')) ? 'selected' : ''; ?>>
                                            <?php echo $name; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label for="filter_year" class="form-label"><i class="fas fa-calendar-check me-2"></i>Select Year</label>
                                <select class="form-select" id="filter_year">
                                    <?php
                                    $current_year = date('Y');
                                    for ($i = $current_year - 5; $i <= $current_year; $i++): ?>
                                        <option value="<?php echo $i; ?>" <?php echo ($i == $current_year) ? 'selected' : ''; ?>>
                                            <?php echo $i; ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-2 mb-3 d-flex align-items-end">
                                <button type="button" class="btn btn-success w-100" onclick="loadCharts()">
                                    <i class="fas fa-filter me-2"></i>Apply Filter
                                </button>
                            </div>
                        </div>

                        <!-- Charts Row -->
                        <div class="row">
                            <!-- Personal Attendance Pie Chart -->
                            <div class="col-md-4 mb-4">
                                <div class="card">
                                    <div class="card-header bg-info text-white">
                                        <h6 class="mb-0"><i class="fas fa-chart-pie me-2"></i>Personal Attendance</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="chart-container">
                                            <canvas id="personalAttendanceChart"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Class Attendance Comparison Bar Chart -->
                            <div class="col-md-4 mb-4">
                                <div class="card">
                                    <div class="card-header bg-success text-white">
                                        <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Class Attendance Comparison</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="chart-container">
                                            <canvas id="classComparisonChart"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Attendance Trend Line Chart -->
                            <div class="col-md-4 mb-4">
                                <div class="card">
                                    <div class="card-header bg-warning text-dark">
                                        <h6 class="mb-0"><i class="fas fa-chart-line me-2"></i>Attendance Trend</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="chart-container">
                                            <canvas id="attendanceTrendChart"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let personalChart, classChart, trendChart;

        // Auto-close notification after 5 seconds and load charts on page load
        document.addEventListener('DOMContentLoaded', function() {
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(function() {
                    notification.style.display = 'none';
                }, 5000);
            }
            loadCharts();
        });

        function loadCharts() {
            const classFilter = document.getElementById('filter_class').value;
            const period = document.getElementById('filter_period').value;
            const month = document.getElementById('filter_month').value;
            const year = document.getElementById('filter_year').value;

            // Build query parameters
            const params = new URLSearchParams({
                action: 'get_chart_data',
                class: classFilter,
                period: period,
                month: month,
                year: year
            });

            fetch('dashboard.php?' + params.toString())
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.text();
                })
                .then(text => {
                    try {
                        const data = JSON.parse(text);
                        if (data.success) {
                            updatePersonalChart(data.personal);
                            updateClassChart(data.classes);
                            updateTrendChart(data.trend);
                        } else {
                            console.error('Error loading chart data:', data.error);
                            alert('Error loading chart data: ' + (data.error || 'Unknown error'));
                        }
                    } catch (e) {
                        console.error('JSON parse error:', e);
                        console.error('Response text:', text);
                        alert('Error parsing server response. Please check the console for details.');
                    }
                })
                .catch(error => {
                    console.error('Fetch error:', error);
                    alert('Error loading chart data. Please try again.');
                });
        }

        function updatePersonalChart(data) {
            const ctx = document.getElementById('personalAttendanceChart').getContext('2d');
            
            if (personalChart) {
                personalChart.destroy();
            }

            personalChart = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: [
                            '#10b981', // Green for Present
                            '#ef4444', // Red for Late
                            '#f59e0b', // Orange for Arrive Late
                            '#3b82f6'  // Blue for Arrive Early
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        },
                        title: {
                            display: true,
                            text: 'Attendance Status Distribution'
                        }
                    }
                }
            });
        }

        function updateClassChart(data) {
            const ctx = document.getElementById('classComparisonChart').getContext('2d');
            
            if (classChart) {
                classChart.destroy();
            }

            classChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Attendance Count',
                        data: data.values,
                        backgroundColor: '#3b82f6'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        title: {
                            display: true,
                            text: 'Attendance by Class'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }

        function updateTrendChart(data) {
            const ctx = document.getElementById('attendanceTrendChart').getContext('2d');
            
            if (trendChart) {
                trendChart.destroy();
            }

            trendChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Attendance Count',
                        data: data.values,
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        title: {
                            display: true,
                            text: 'Attendance Trend Over Time'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }
    </script>
</body>
</html>

