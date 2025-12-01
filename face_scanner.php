<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$error = '';
$success = '';
$student_info = null;

// Load student info from session if available (after page reload)
if (isset($_SESSION['scanned_student_info'])) {
    $student_info = $_SESSION['scanned_student_info'];
    // Clear session after loading to prevent showing old data
    unset($_SESSION['scanned_student_info']);
}

// Also check URL parameter for scanned student (from AJAX redirect)
if (isset($_GET['scanned']) && isset($_GET['student']) && !$student_info) {
    $conn = getDBConnection();
    $student_name = urldecode($_GET['student']);
    $student_query = $conn->prepare("SELECT * FROM students WHERE name = ?");
    $student_query->bind_param("s", $student_name);
    $student_query->execute();
    $student_result = $student_query->get_result();
    if ($student_result->num_rows > 0) {
        $student_info = $student_result->fetch_assoc();
        // Also set success message
        $success = 'Face recognized! Attendance recorded successfully for ' . htmlspecialchars($student_name) . '!';
    }
    $student_query->close();
    $conn->close();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['scan_face'])) {
    // Handle AJAX request for face scanning
    header('Content-Type: application/json');
    
    if (isset($_FILES['face_image']) && $_FILES['face_image']['error'] == 0) {
        $conn = getDBConnection();
        
        // Save uploaded face image temporarily
        $upload_dir = 'uploads/temp/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $temp_file = $upload_dir . 'scan_' . time() . '.jpg';
        move_uploaded_file($_FILES['face_image']['tmp_name'], $temp_file);
        
        // Get all students with face images
        $students = $conn->query("SELECT * FROM students WHERE face_image IS NOT NULL AND face_image != ''");
        
        $matched_student = null;
        $best_match_score = 0;
        
        // Improved face recognition using image comparison
        function compareImages($img1_path, $img2_path) {
            if (!file_exists($img1_path) || !file_exists($img2_path)) {
                return 0;
            }
            
            try {
                // Get image info
                $img1_info = getimagesize($img1_path);
                $img2_info = getimagesize($img2_path);
                
                if (!$img1_info || !$img2_info) {
                    return 0;
                }
                
                // Create image resources
                $img1 = null;
                $img2 = null;
                
                switch ($img1_info[2]) {
                    case IMAGETYPE_JPEG:
                        $img1 = imagecreatefromjpeg($img1_path);
                        break;
                    case IMAGETYPE_PNG:
                        $img1 = imagecreatefrompng($img1_path);
                        break;
                    case IMAGETYPE_GIF:
                        $img1 = imagecreatefromgif($img1_path);
                        break;
                }
                
                switch ($img2_info[2]) {
                    case IMAGETYPE_JPEG:
                        $img2 = imagecreatefromjpeg($img2_path);
                        break;
                    case IMAGETYPE_PNG:
                        $img2 = imagecreatefrompng($img2_path);
                        break;
                    case IMAGETYPE_GIF:
                        $img2 = imagecreatefromgif($img2_path);
                        break;
                }
                
                if (!$img1 || !$img2) {
                    return 0;
                }
                
                // Resize both images to same size for comparison (8x8 for faster comparison)
                $size = 8;
                $resized1 = imagecreatetruecolor($size, $size);
                $resized2 = imagecreatetruecolor($size, $size);
                
                imagecopyresampled($resized1, $img1, 0, 0, 0, 0, $size, $size, $img1_info[0], $img1_info[1]);
                imagecopyresampled($resized2, $img2, 0, 0, 0, 0, $size, $size, $img2_info[0], $img2_info[1]);
                
                // Calculate average color for each image
                $avg1 = 0;
                $avg2 = 0;
                $pixel_count = $size * $size;
                
                for ($x = 0; $x < $size; $x++) {
                    for ($y = 0; $y < $size; $y++) {
                        $rgb1 = imagecolorat($resized1, $x, $y);
                        $rgb2 = imagecolorat($resized2, $x, $y);
                        
                        $r1 = ($rgb1 >> 16) & 0xFF;
                        $g1 = ($rgb1 >> 8) & 0xFF;
                        $b1 = $rgb1 & 0xFF;
                        $gray1 = ($r1 + $g1 + $b1) / 3;
                        
                        $r2 = ($rgb2 >> 16) & 0xFF;
                        $g2 = ($rgb2 >> 8) & 0xFF;
                        $b2 = $rgb2 & 0xFF;
                        $gray2 = ($r2 + $g2 + $b2) / 3;
                        
                        $avg1 += $gray1;
                        $avg2 += $gray2;
                    }
                }
                
                $avg1 /= $pixel_count;
                $avg2 /= $pixel_count;
                
                // Calculate similarity based on pixel differences
                $similarity = 0;
                $total_diff = 0;
                
                for ($x = 0; $x < $size; $x++) {
                    for ($y = 0; $y < $size; $y++) {
                        $rgb1 = imagecolorat($resized1, $x, $y);
                        $rgb2 = imagecolorat($resized2, $x, $y);
                        
                        $r1 = ($rgb1 >> 16) & 0xFF;
                        $g1 = ($rgb1 >> 8) & 0xFF;
                        $b1 = $rgb1 & 0xFF;
                        $gray1 = ($r1 + $g1 + $b1) / 3;
                        
                        $r2 = ($rgb2 >> 16) & 0xFF;
                        $g2 = ($rgb2 >> 8) & 0xFF;
                        $b2 = $rgb2 & 0xFF;
                        $gray2 = ($r2 + $g2 + $b2) / 3;
                        
                        // Compare if pixel is above or below average
                        $bit1 = ($gray1 >= $avg1) ? 1 : 0;
                        $bit2 = ($gray2 >= $avg2) ? 1 : 0;
                        
                        if ($bit1 == $bit2) {
                            $similarity++;
                        }
                        
                        $total_diff += abs($gray1 - $gray2);
                    }
                }
                
                // Calculate match score (0-1)
                $bit_similarity = $similarity / $pixel_count;
                $pixel_similarity = 1 - min($total_diff / ($pixel_count * 255), 1);
                
                // More lenient matching: use higher weight for bit similarity
                $match_score = ($bit_similarity * 0.7 + $pixel_similarity * 0.3);
                
                // Boost score if images are very similar
                if ($bit_similarity > 0.7) {
                    $match_score = min($match_score * 1.2, 1.0);
                }
                
                // Additional boost for higher pixel similarity
                if ($pixel_similarity > 0.6) {
                    $match_score = min($match_score * 1.1, 1.0);
                }
                
                // Clean up
                imagedestroy($img1);
                imagedestroy($img2);
                imagedestroy($resized1);
                imagedestroy($resized2);
                
                return $match_score;
            } catch (Exception $e) {
                return 0;
            }
        }
        
        // Compare scanned image with all student images
        $match_details = []; // Store match details for debugging
        $second_best_score = 0;
        $second_best_student = null;
        $students_compared = 0;
        $perfect_matches = []; // Track all students with perfect score (1.00)
        
        while ($student = $students->fetch_assoc()) {
            if ($student['face_image'] && file_exists($student['face_image'])) {
                $students_compared++;
                $match_score = compareImages($temp_file, $student['face_image']);
                
                // Store match details for debugging
                $match_details[] = [
                    'name' => $student['name'],
                    'score' => $match_score
                ];
                
                // Track perfect matches (score = 1.00)
                if ($match_score >= 0.999) { // Use 0.999 to account for floating point precision
                    $perfect_matches[] = [
                        'name' => $student['name'],
                        'score' => $match_score
                    ];
                }
                
                if ($match_score > $best_match_score) {
                    // Update second best before updating best
                    $second_best_score = $best_match_score;
                    $second_best_student = $matched_student;
                    
                    // Update best match
                    $best_match_score = $match_score;
                    $matched_student = $student;
                } elseif ($match_score > $second_best_score) {
                    // Update second best
                    $second_best_score = $match_score;
                    $second_best_student = $student;
                }
            }
        }
        
        // Log comparison summary
        error_log('Face comparison completed. Students compared: ' . $students_compared . ', Best score: ' . $best_match_score . ', Second best: ' . $second_best_score);
        
        // Sort match details by score for debugging
        usort($match_details, function($a, $b) {
            return $b['score'] <=> $a['score'];
        });
        
        // Adaptive threshold for more accurate recognition
        // Require higher base score and appropriate difference from second best based on score range
        $base_threshold = 0.40; // Minimum match score required
        $medium_score_threshold = 0.60; // Medium score threshold
        $high_score_threshold = 0.90; // Very high score threshold
        $perfect_score_threshold = 0.999; // Perfect or near-perfect score
        
        // Different difference requirements based on score range
        $low_score_difference_required = 0.10; // For scores 0.40-0.60, require 0.10 difference
        $medium_score_difference_required = 0.05; // For scores 0.60-0.90, require 0.05 difference (stricter to avoid misidentification)
        $high_score_difference_required = 0.05; // For scores >= 0.90, require 0.05 difference
        
        // Check for multiple perfect matches (ambiguous identification)
        if (count($perfect_matches) > 1) {
            $matched_student = null;
            error_log('Face recognition failed: Multiple perfect matches detected (' . count($perfect_matches) . ' students with score >= 0.999)');
            error_log('Perfect matches: ' . json_encode($perfect_matches));
            error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
        } elseif ($best_match_score < $base_threshold) {
            $matched_student = null;
            // Log match details for debugging
            error_log('Face recognition failed. Best match score: ' . $best_match_score . ' (threshold: ' . $base_threshold . ')');
            error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
        } elseif ($best_match_score >= $perfect_score_threshold) {
            // Perfect or near-perfect match (>= 0.999) - accept if only one perfect match
            if (count($perfect_matches) == 1) {
                // Only one perfect match - accept it
                error_log('Face recognized (perfect score): ' . $matched_student['name'] . ' with score: ' . $best_match_score);
                if ($second_best_student) {
                    error_log('Second best: ' . $second_best_student['name'] . ' with score: ' . $second_best_score);
                    error_log('Score difference: ' . ($best_match_score - $second_best_score));
                }
            } else {
                // Multiple perfect matches - already handled above
                $matched_student = null;
            }
        } elseif ($best_match_score >= $high_score_threshold) {
            // Very high match score (>= 0.90 but < 0.999) - require minimum difference
            if ($second_best_score > 0 && ($best_match_score - $second_best_score) < $high_score_difference_required) {
                // Even high scores need some difference
                $matched_student = null;
                error_log('Face recognition failed (high score but small difference). Best: ' . $best_match_score . ' vs second: ' . $second_best_score);
                error_log('Difference: ' . ($best_match_score - $second_best_score) . ' (required: ' . $high_score_difference_required . ')');
                error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
            } else {
                // High score with sufficient difference
                error_log('Face recognized (high score): ' . $matched_student['name'] . ' with score: ' . $best_match_score);
                if ($second_best_student) {
                    error_log('Second best: ' . $second_best_student['name'] . ' with score: ' . $second_best_score);
                    error_log('Score difference: ' . ($best_match_score - $second_best_score));
                }
            }
        } elseif ($best_match_score >= $medium_score_threshold) {
            // Medium match score (>= 0.60 but < 0.90) - require meaningful difference to avoid misidentification
            if ($second_best_score > 0 && ($best_match_score - $second_best_score) < $medium_score_difference_required) {
                // Medium scores need meaningful difference to avoid false positives
                $matched_student = null;
                error_log('Face recognition failed (medium score but small difference). Best: ' . $best_match_score . ' vs second: ' . $second_best_score);
                error_log('Difference: ' . ($best_match_score - $second_best_score) . ' (required: ' . $medium_score_difference_required . ')');
                error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
            } elseif ($best_match_score < 0.65) {
                // For scores between 0.60-0.65, require even larger difference (0.08) for safety
                if ($second_best_score > 0 && ($best_match_score - $second_best_score) < 0.08) {
                    $matched_student = null;
                    error_log('Face recognition failed (low-medium score requires larger difference). Best: ' . $best_match_score . ' vs second: ' . $second_best_score);
                    error_log('Difference: ' . ($best_match_score - $second_best_score) . ' (required: 0.08 for scores < 0.65)');
                    error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
                } else {
                    // Low-medium score with sufficient difference
                    error_log('Face recognized (low-medium score): ' . $matched_student['name'] . ' with score: ' . $best_match_score);
                    if ($second_best_student) {
                        error_log('Second best: ' . $second_best_student['name'] . ' with score: ' . $second_best_score);
                        error_log('Score difference: ' . ($best_match_score - $second_best_score));
                    }
                }
            } else {
                // Medium score (>= 0.65) with sufficient difference
                error_log('Face recognized (medium score): ' . $matched_student['name'] . ' with score: ' . $best_match_score);
                if ($second_best_student) {
                    error_log('Second best: ' . $second_best_student['name'] . ' with score: ' . $second_best_score);
                    error_log('Score difference: ' . ($best_match_score - $second_best_score));
                }
            }
        } elseif ($second_best_score > 0 && ($best_match_score - $second_best_score) < $low_score_difference_required) {
            // Low match score (>= 0.40 but < 0.60) - require larger difference
            $matched_student = null;
            error_log('Face recognition failed (low score). Best match score: ' . $best_match_score . ' vs second best: ' . $second_best_score);
            error_log('Difference: ' . ($best_match_score - $second_best_score) . ' (required: ' . $low_score_difference_required . ')');
            error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
        } else {
            // Log successful match for debugging
            error_log('Face recognized: ' . $matched_student['name'] . ' with score: ' . $best_match_score);
            if ($second_best_student) {
                error_log('Second best: ' . $second_best_student['name'] . ' with score: ' . $second_best_score);
                error_log('Score difference: ' . ($best_match_score - $second_best_score));
            }
        }
        
        // Clean up temp file
        if (file_exists($temp_file)) {
            unlink($temp_file);
        }
        
        if ($matched_student) {
            $student_info = $matched_student;
            $student_name = $student_info['name'];
            $today = date('Y-m-d');
            
            // Log the matched student for debugging with detailed information
            error_log('=== FACE RECOGNITION SUCCESS ===');
            error_log('Matched student: ' . $student_name . ' (ID: ' . $student_info['student_id'] . ')');
            error_log('Match score: ' . $best_match_score);
            if ($second_best_student) {
                error_log('Second best: ' . $second_best_student['name'] . ' (ID: ' . $second_best_student['student_id'] . ') with score: ' . $second_best_score);
                error_log('Score difference: ' . ($best_match_score - $second_best_score));
            }
            error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
            error_log('================================');
            
            // Additional validation: Double-check that the matched student is indeed the best match
            // Verify that the best match score is significantly higher than others
            if (count($match_details) > 1) {
                $top_2_scores = array_slice($match_details, 0, 2);
                if (count($top_2_scores) == 2) {
                    $top_score = $top_2_scores[0]['score'];
                    $second_score = $top_2_scores[1]['score'];
                    $score_diff = $top_score - $second_score;
                    
                    // If the difference is too small, reject to avoid misidentification
                    if ($score_diff < 0.03) {
                        error_log('WARNING: Score difference too small (' . $score_diff . '). Rejecting match to avoid misidentification.');
                        $matched_student = null;
                        echo json_encode([
                            'success' => false,
                            'error' => 'Face recognition confidence too low. Please ensure your face is clearly visible and try again.',
                            'best_match_score' => $best_match_score,
                            'second_best_score' => $second_best_score,
                            'match_details' => array_slice($match_details, 0, 5)
                        ]);
                        $conn->close();
                        exit();
                    }
                }
            }
            
            // Store student info in session for display after page reload
            $_SESSION['scanned_student_info'] = $student_info;
            
            // Get class assignment info
            $class_stmt = $conn->prepare("SELECT class_name, teacher_name FROM class_assignments WHERE student_name = ? LIMIT 1");
            $class_stmt->bind_param("s", $student_name);
            $class_stmt->execute();
            $class_result = $class_stmt->get_result();
            $class_data = $class_result->fetch_assoc();
            $class_name = $class_data['class_name'] ?? null;
            $teacher_name = $class_data['teacher_name'] ?? null;
            $class_stmt->close();
            
            // Get class start time
            $start_time = '09:00:00';
            if ($class_name) {
                $time_stmt = $conn->prepare("SELECT start_time FROM classes WHERE class_name = ?");
                $time_stmt->bind_param("s", $class_name);
                $time_stmt->execute();
                $time_result = $time_stmt->get_result();
                if ($time_result->num_rows > 0) {
                    $time_data = $time_result->fetch_assoc();
                    $start_time = $time_data['start_time'];
                }
                $time_stmt->close();
            }
            
            // Check if attendance already exists for today
            $check_stmt = $conn->prepare("SELECT * FROM attendance WHERE student_name = ? AND date = ?");
            $check_stmt->bind_param("ss", $student_name, $today);
            $check_stmt->execute();
            $attendance_check = $check_stmt->get_result();
            
            if ($attendance_check->num_rows == 0) {
                // Check-in - Calculate arrival status
                $current_time = date('H:i:s');
                
                // Calculate arrival status
                $check_in_ts = strtotime($current_time);
                $start_ts = strtotime($start_time);
                $diff_minutes = ($check_in_ts - $start_ts) / 60;
                
                if ($diff_minutes < -10) {
                    $status = 'Arrive early';
                } elseif ($diff_minutes > 10) {
                    $status = 'late';
                } else {
                    $status = 'present';
                }
                
                // Insert attendance record - ensure all values are properly set
                $stmt = $conn->prepare("INSERT INTO attendance (student_name, date, check_in, status, class_name, teacher_name) VALUES (?, ?, ?, ?, ?, ?)");
                if (!$stmt) {
                    $error = 'Database error: ' . $conn->error;
                    unset($_SESSION['scanned_student_info']);
                    echo json_encode([
                        'success' => false,
                        'error' => $error
                    ]);
                    $check_stmt->close();
                    $conn->close();
                    exit();
                } else {
                    // Handle NULL values for class_name and teacher_name
                    $class_name_insert = $class_name ?? null;
                    $teacher_name_insert = $teacher_name ?? null;
                    
                    // Double-check student_name before inserting
                    // Ensure we're using the matched student's name, not any other variable
                    $final_student_name = $matched_student['name'];
                    
                    // Log before insertion for debugging
                    error_log('About to insert attendance for: ' . $final_student_name);
                    error_log('Matched student ID: ' . $matched_student['student_id']);
                    error_log('Student info name: ' . $student_info['name']);
                    
                    $stmt->bind_param("ssssss", $final_student_name, $today, $current_time, $status, $class_name_insert, $teacher_name_insert);
                    if ($stmt->execute()) {
                        // Log attendance insertion for debugging
                        error_log('Attendance inserted for: ' . $student_name . ' on ' . $today . ' at ' . $current_time);
                        
                        $success = 'Face recognized! Check-in recorded successfully for ' . htmlspecialchars($student_name) . '!';
                        // Return JSON response for AJAX
                        echo json_encode([
                            'success' => true,
                            'message' => $success,
                            'student_name' => $final_student_name,
                            'student_id' => $student_info['student_id'],
                            'check_in' => $current_time,
                            'match_score' => $best_match_score,
                            'matched_student_id' => $matched_student['student_id'],
                            'second_best_score' => $second_best_score,
                            'second_best_name' => $second_best_student ? $second_best_student['name'] : null,
                            'score_difference' => $second_best_score > 0 ? ($best_match_score - $second_best_score) : $best_match_score,
                            'match_details' => array_slice($match_details, 0, 10) // Top 10 matches for debugging
                        ]);
                        $stmt->close();
                        $check_stmt->close();
                        $conn->close();
                        exit();
                    } else {
                        $error = 'Failed to record attendance: ' . $stmt->error;
                        unset($_SESSION['scanned_student_info']);
                        echo json_encode([
                            'success' => false,
                            'error' => $error
                        ]);
                        $stmt->close();
                        $check_stmt->close();
                        $conn->close();
                        exit();
                    }
                }
            } else {
                // Check-out
                $attendance = $attendance_check->fetch_assoc();
                if (empty($attendance['check_out']) || $attendance['check_out'] == '00:00:00') {
                    $current_time = date('H:i:s');
                    
                    // Double-check student_name before updating
                    $final_student_name = $matched_student['name'];
                    
                    // Verify the attendance record belongs to the matched student
                    if ($attendance['student_name'] !== $final_student_name) {
                        error_log('ERROR: Attendance record student_name mismatch!');
                        error_log('Expected: ' . $final_student_name);
                        error_log('Found in DB: ' . $attendance['student_name']);
                        echo json_encode([
                            'success' => false,
                            'error' => 'Attendance record mismatch detected. Please contact administrator.'
                        ]);
                        $check_stmt->close();
                        $conn->close();
                        exit();
                    }
                    
                    $update_stmt = $conn->prepare("UPDATE attendance SET check_out = ? WHERE id = ?");
                    if (!$update_stmt) {
                        $error = 'Database error: ' . $conn->error;
                        unset($_SESSION['scanned_student_info']);
                        echo json_encode([
                            'success' => false,
                            'error' => $error
                        ]);
                        $check_stmt->close();
                        $conn->close();
                        exit();
                    } else {
                        $update_stmt->bind_param("si", $current_time, $attendance['id']);
                        if ($update_stmt->execute()) {
                            error_log('Check-out updated for: ' . $final_student_name . ' on ' . $today . ' at ' . $current_time);
                            
                            $success = 'Face recognized! Check-out recorded successfully for ' . htmlspecialchars($final_student_name) . '!';
                            // Return JSON response for AJAX
                            echo json_encode([
                                'success' => true,
                                'message' => $success,
                                'student_name' => $final_student_name,
                                'student_id' => $student_info['student_id'],
                                'check_out' => $current_time,
                                'match_score' => $best_match_score,
                                'second_best_score' => $second_best_score,
                                'second_best_name' => $second_best_student ? $second_best_student['name'] : null,
                                'score_difference' => $second_best_score > 0 ? ($best_match_score - $second_best_score) : $best_match_score,
                                'match_details' => array_slice($match_details, 0, 10)
                            ]);
                            $update_stmt->close();
                            $check_stmt->close();
                            $conn->close();
                            exit();
                        } else {
                            $error = 'Failed to update check-out: ' . $update_stmt->error;
                            unset($_SESSION['scanned_student_info']);
                            echo json_encode([
                                'success' => false,
                                'error' => $error
                            ]);
                            $update_stmt->close();
                            $check_stmt->close();
                            $conn->close();
                            exit();
                        }
                    }
                } else {
                    // Attendance already completed (both check-in and check-out done)
                    // Return a special status to stop auto-scanning
                    $final_student_name = $matched_student['name'];
                    echo json_encode([
                        'success' => true,
                        'message' => 'Attendance already completed for ' . htmlspecialchars($final_student_name) . ' today.',
                        'student_name' => $final_student_name,
                        'student_id' => $student_info['student_id'],
                        'already_completed' => true,
                        'check_in' => $attendance['check_in'],
                        'check_out' => $attendance['check_out'],
                        'match_score' => $best_match_score,
                        'second_best_score' => $second_best_score,
                        'second_best_name' => $second_best_student ? $second_best_student['name'] : null,
                        'score_difference' => $second_best_score > 0 ? ($best_match_score - $second_best_score) : $best_match_score,
                        'match_details' => array_slice($match_details, 0, 10) // Top 10 matches for debugging
                    ]);
                    $check_stmt->close();
                    $conn->close();
                    exit();
                }
            }
            
            $check_stmt->close();
        } else {
            // Check if any students have face images
            $conn_check = getDBConnection();
            $has_faces = $conn_check->query("SELECT COUNT(*) as count FROM students WHERE face_image IS NOT NULL AND face_image != ''")->fetch_assoc()['count'];
            $conn_check->close();
            
            if ($has_faces == 0) {
                $error = 'No student face images found in database. Please add face images for students first.';
            } else {
                // Provide more helpful error message with match score info
                $error_msg = 'Face not recognized. Match score: ' . number_format($best_match_score, 2);
                if ($second_best_score > 0) {
                    $error_msg .= ' (Second best: ' . number_format($second_best_score, 2) . ', Difference: ' . number_format($best_match_score - $second_best_score, 2) . ')';
                }
                $error_msg .= '. Please ensure your face is clearly visible, well-lit, and facing the camera directly. Try again.';
                $error = $error_msg;
                
                // Log detailed match information for debugging
                error_log('Face recognition failed - Final check. Best score: ' . $best_match_score . ', Second best: ' . $second_best_score);
                error_log('Top 5 matches: ' . json_encode(array_slice($match_details, 0, 5)));
            }
            echo json_encode([
                'success' => false,
                'error' => $error,
                'best_match_score' => $best_match_score,
                'second_best_score' => $second_best_score,
                'match_details' => array_slice($match_details, 0, 5) // Top 5 matches for debugging
            ]);
            $conn->close();
            exit();
        }
        
        $conn->close();
    } else {
        $error = 'Please capture your face image first.';
        echo json_encode([
            'success' => false,
            'error' => $error
        ]);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Face Scanner - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            transition: none !important;
            animation: none !important;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #8360c3 0%, #2ebf91 50%, #0093d5 100%);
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
            background: linear-gradient(135deg, #8360c3 0%, #2ebf91 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(131, 96, 195, 0.6);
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
            background: linear-gradient(135deg, #8360c3 0%, #2ebf91 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(131, 96, 195, 0.6);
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
            background: linear-gradient(135deg, #8360c3 0%, #2ebf91 100%) !important;
        }
        .card-header.bg-success {
            background: linear-gradient(135deg, #00b894 0%, #00cec9 100%) !important;
        }
        .card-header.bg-info {
            background: linear-gradient(135deg, #0093d5 0%, #00b4db 100%) !important;
        }
        .card-header.bg-warning {
            background: linear-gradient(135deg, #ffa726 0%, #ffcc02 100%) !important;
        }
        .card-header.bg-secondary {
            background: linear-gradient(135deg, #636e72 0%, #2d3436 100%) !important;
        }
        .card-body {
            padding: 28px;
        }
        .scanner-box {
            border: 3px dashed #8360c3;
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            background: #f8fafc;
            min-height: 300px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        .scan-frame {
            position: absolute;
            width: 200px;
            height: 200px;
            border: 3px solid #8360c3;
            border-radius: 50%;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 10;
            pointer-events: none;
            box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.3);
        }
        .scan-frame::before {
            content: '';
            position: absolute;
            top: -3px;
            left: -3px;
            right: -3px;
            bottom: -3px;
            border: 2px solid #2ebf91;
            border-radius: 50%;
        }
        .scan-frame::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 180px;
            height: 180px;
            border: 1px solid rgba(0, 184, 148, 0.3);
            border-radius: 50%;
            transform: translate(-50%, -50%);
        }
        #video {
            position: relative;
            z-index: 5;
        }
        #video {
            width: 100%;
            max-width: 100%;
            max-height: 300px;
            border-radius: 8px;
            background-color: #000;
            transform: translateZ(0);
            will-change: contents;
            image-rendering: -webkit-optimize-contrast;
            image-rendering: crisp-edges;
        }
        #canvas {
            display: none;
            will-change: contents;
        }
        #capturedPreview {
            display: none;
            margin-top: 10px;
        }
        #capturedImage {
            max-width: 100%;
            max-height: 200px;
            border-radius: 8px;
            border: 2px solid #28a745;
        }
        .btn {
            border-radius: 12px;
            font-weight: 700;
            padding: 13px 26px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.25);
            border: none;
            font-size: 1rem;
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
            background: linear-gradient(135deg, #d63031 0%, #e17055 100%);
            color: white;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0292a 0%, #d15f44 100%);
            box-shadow: 0 7px 20px rgba(214, 48, 49, 0.5);
            color: white;
        }
        .btn-primary {
            background: linear-gradient(135deg, #8360c3 0%, #2ebf91 100%);
            color: white;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #7350b3 0%, #28af81 100%);
            box-shadow: 0 7px 20px rgba(131, 96, 195, 0.5);
            color: white;
        }
        .btn-info {
            background: linear-gradient(135deg, #0093d5 0%, #00b4db 100%);
            color: white;
        }
        .btn-info:hover {
            background: linear-gradient(135deg, #0080b8 0%, #0099b8 100%);
            box-shadow: 0 7px 20px rgba(0, 147, 213, 0.5);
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
        .btn-warning {
            background: linear-gradient(135deg, #ffa726 0%, #ffcc02 100%);
            color: white;
        }
        .btn-warning:hover {
            background: linear-gradient(135deg, #e6941a 0%, #e6b800 100%);
            box-shadow: 0 7px 20px rgba(255, 167, 38, 0.5);
            color: white;
        }
        #startCamera, #stopCamera {
            user-select: none;
            -webkit-user-select: none;
            cursor: pointer;
        }
        #startCamera:disabled, #stopCamera:disabled {
            cursor: not-allowed;
            opacity: 0.7;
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
        #digital-clock {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-weight: bold;
            color: white;
        }
        #date-display {
            font-size: 18px;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        #time-display {
            font-size: 32px;
            letter-spacing: 2px;
            font-weight: 700;
        }
        .table {
            border-radius: 12px;
            overflow: hidden;
        }
        .table thead {
            background: linear-gradient(135deg, #8360c3 0%, #2ebf91 100%);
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
                        <a class="nav-link active" href="face_scanner.php"><i class="fas fa-camera me-2"></i>Face Scanner</a>
                        <a class="nav-link" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a>
                        <a class="nav-link" href="time_management.php"><i class="fas fa-clock me-2"></i>Time Management</a>
                        <a class="nav-link" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                    </nav>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 main-content">
                <h2 class="mb-4"><i class="fas fa-camera me-2"></i>Face Scanner</h2>
                
                <!-- Digital Clock Widget -->
                <div class="card mb-4" style="background: linear-gradient(135deg, #8360c3 0%, #2ebf91 100%); border: none; border-radius: 20px;">
                    <div class="card-body text-white p-4">
                        <div id="digital-clock">
                            <div id="date-display"></div>
                            <div id="time-display"></div>
                        </div>
                    </div>
                </div>
                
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

                <div class="row">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-camera me-2"></i>Face Recognition Scanner</h5>
                            </div>
                            <div class="card-body">
                                <div class="scanner-box">
                                    <div class="scan-frame" id="scanFrame" style="display: none;"></div>
                                    <video id="video" autoplay playsinline style="display: none;"></video>
                                    <canvas id="canvas" style="display: none;"></canvas>
                                    <div id="capturedPreview">
                                        <p class="text-success"><i class="fas fa-check-circle me-2"></i>Face captured! Ready to scan.</p>
                                        <img id="capturedImage" src="" alt="Captured Face">
                                    </div>
                                    <div id="placeholder" style="display: block;">
                                        <i class="fas fa-user-circle fa-5x text-primary mb-3"></i>
                                        <p class="text-muted">Position your face in front of the camera</p>
                                    </div>
                                </div>
                                <form method="POST" action="" enctype="multipart/form-data" id="scanForm" class="mt-3" style="display: none;">
                                    <input type="hidden" name="scan_face" value="1">
                                    <input type="file" id="face_image" name="face_image" accept="image/*" style="display: none;">
                                </form>
                                <div class="d-flex gap-2 mt-4 mb-3">
                                    <button type="button" class="btn btn-success flex-fill" id="startCamera">
                                        <i class="fas fa-video me-2"></i>Start Camera
                                    </button>
                                    <button type="button" class="btn btn-danger flex-fill" id="stopCamera" disabled>
                                        <i class="fas fa-stop me-2"></i>Stop Camera
                                    </button>
                                </div>
                                <div id="scanStatus" class="text-center mt-3" style="display: none;">
                                    <p class="text-info"><i class="fas fa-spinner fa-spin me-2"></i>Scanning face...</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <?php if ($student_info): ?>
                            <div class="card">
                                <div class="card-header bg-success text-white">
                                    <h5 class="mb-0"><i class="fas fa-user-check me-2"></i>Student Information</h5>
                                </div>
                                <div class="card-body">
                                    <div class="text-center mb-3">
                                        <?php if ($student_info['face_image']): ?>
                                            <img src="<?php echo htmlspecialchars($student_info['face_image']); ?>" alt="Face" style="width: 100px; height: 100px; object-fit: cover; border-radius: 50%;">
                                        <?php else: ?>
                                            <i class="fas fa-user-circle fa-4x text-success"></i>
                                        <?php endif; ?>
                                    </div>
                                    <table class="table">
                                        <tr>
                                            <th><i class="fas fa-id-card me-2"></i>Student ID:</th>
                                            <td><?php echo htmlspecialchars($student_info['student_id']); ?></td>
                                        </tr>
                                        <tr>
                                            <th><i class="fas fa-user me-2"></i>Name:</th>
                                            <td><?php echo htmlspecialchars($student_info['name']); ?></td>
                                        </tr>
                                        <tr>
                                            <th><i class="fas fa-phone me-2"></i>Phone:</th>
                                            <td><?php echo htmlspecialchars($student_info['phone'] ?? 'N/A'); ?></td>
                                        </tr>
                                        <tr>
                                            <th><i class="fas fa-clock me-2"></i>Time:</th>
                                            <td><?php echo date('Y-m-d H:i:s'); ?></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="card">
                                <div class="card-body text-center">
                                    <i class="fas fa-info-circle fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">Scan a face to see student information here</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-close notification after 5 seconds
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(function() {
                    notification.style.display = 'none';
                }, 5000);
            }
            
            // Digital Clock Functionality
            function updateClock() {
                const now = new Date();
                
                // Format date: Fri, 07 Nov 2025 •
                const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                
                const dayName = days[now.getDay()];
                const day = String(now.getDate()).padStart(2, '0');
                const month = months[now.getMonth()];
                const year = now.getFullYear();
                
                const dateString = `${dayName}, ${day} ${month} ${year} •`;
                
                // Format time: 09:27:49 (24-hour format)
                const hours = String(now.getHours()).padStart(2, '0');
                const minutes = String(now.getMinutes()).padStart(2, '0');
                const seconds = String(now.getSeconds()).padStart(2, '0');
                
                const timeString = `${hours}:${minutes}:${seconds}`;
                
                // Update display
                document.getElementById('date-display').textContent = dateString;
                document.getElementById('time-display').textContent = timeString;
            }
            
            // Update clock immediately and then every second
            updateClock();
            setInterval(updateClock, 1000);
            
            // Camera functionality - Optimized for smooth performance
            const video = document.getElementById('video');
            const canvas = document.getElementById('canvas');
            const startCameraBtn = document.getElementById('startCamera');
            const stopCameraBtn = document.getElementById('stopCamera');
            const faceImageInput = document.getElementById('face_image');
            const capturedPreview = document.getElementById('capturedPreview');
            const capturedImage = document.getElementById('capturedImage');
            const placeholder = document.getElementById('placeholder');
            const scanForm = document.getElementById('scanForm');
            const scanStatus = document.getElementById('scanStatus');
            let stream = null;
            let isProcessing = false;
            let autoScanInterval = null;
            let lastScanTime = 0;
            
            // Function to capture face from video - Enhanced for smooth performance
            function captureFace() {
                return new Promise(function(resolve, reject) {
                    if (!stream || video.readyState !== video.HAVE_ENOUGH_DATA) {
                        reject('Camera not ready');
                        return;
                    }
                    
                    try {
                        const width = video.videoWidth;
                        const height = video.videoHeight;
                        
                        if (width === 0 || height === 0) {
                            reject('Invalid video dimensions');
                            return;
                        }
                        
                        canvas.width = width;
                        canvas.height = height;
                        
                        // Draw video frame to canvas with optimized context
                        const ctx = canvas.getContext('2d', { 
                            willReadFrequently: false,
                            alpha: false,
                            desynchronized: true
                        });
                        ctx.imageSmoothingEnabled = true;
                        ctx.imageSmoothingQuality = 'high';
                        ctx.drawImage(video, 0, 0, width, height);
                        
                        // Convert canvas to blob asynchronously with optimized quality
                        canvas.toBlob(function(blob) {
                            if (!blob) {
                                reject('Failed to create blob');
                                return;
                            }
                            
                            const file = new File([blob], 'captured_face_' + Date.now() + '.png', { type: 'image/png' });
                            const dataTransfer = new DataTransfer();
                            dataTransfer.items.add(file);
                            faceImageInput.files = dataTransfer.files;
                            
                            const imageUrl = URL.createObjectURL(blob);
                            capturedImage.src = imageUrl;
                            resolve(blob);
                        }, 'image/png', 0.92);
                    } catch (error) {
                        reject(error);
                    }
                });
            }
            
            // Auto scan function - automatically capture and recognize face
            function autoScan() {
                if (isProcessing || !stream || video.readyState !== video.HAVE_ENOUGH_DATA) {
                    return;
                }
                
                // Throttle: only scan every 2 seconds
                const now = Date.now();
                if (now - lastScanTime < 2000) {
                    return;
                }
                lastScanTime = now;
                
                isProcessing = true;
                scanStatus.style.display = 'block';
                
                captureFace().then(function(blob) {
                    // Create form data and submit via AJAX
                    const formData = new FormData();
                    formData.append('scan_face', '1');
                    formData.append('face_image', blob, 'captured_face_' + Date.now() + '.png');
                    
                    fetch('face_scanner.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(function(response) {
                        return response.json();
                    })
                    .then(function(data) {
                        if (data.success) {
                            // Log match details for debugging
                            if (data.match_details) {
                                console.log('=== FACE RECOGNITION RESULTS ===');
                                console.log('Top matches:', data.match_details);
                                console.log('Matched student:', data.student_name, 'Score:', data.match_score);
                                if (data.second_best_name) {
                                    console.log('Second best:', data.second_best_name, 'Score:', data.second_best_score);
                                    console.log('Score difference:', data.score_difference);
                                }
                                console.log('================================');
                            }
                            
                            // Verify the matched student name matches what we expect
                            // This is a safety check
                            if (data.student_name && data.match_score) {
                                console.log('Face recognized:', data.student_name, 'with score:', data.match_score);
                                
                                // Warn if score difference is small
                                if (data.score_difference && data.score_difference < 0.15) {
                                    console.warn('WARNING: Small score difference (' + data.score_difference + '). Possible misidentification!');
                                }
                            }
                            
                            // Check if attendance is already completed
                            if (data.already_completed) {
                                // Stop auto-scanning and show message
                                if (autoScanInterval) {
                                    clearInterval(autoScanInterval);
                                    autoScanInterval = null;
                                }
                                scanStatus.style.display = 'none';
                                isProcessing = false;
                                
                                // Show success message (attendance already completed)
                                alert(data.message);
                                
                                // Reload page to show student info
                                window.location.href = 'face_scanner.php?scanned=1&student=' + encodeURIComponent(data.student_name);
                            } else {
                                // Reload page to show student info and attendance record
                                // Pass student name via URL parameter
                                window.location.href = 'face_scanner.php?scanned=1&student=' + encodeURIComponent(data.student_name);
                            }
                        } else {
                            // Display error but continue scanning (only for real errors, not "already completed")
                            if (data.error && !data.error.includes('already completed')) {
                                console.error('Scan error:', data.error);
                            }
                            isProcessing = false;
                            scanStatus.style.display = 'none';
                        }
                    })
                    .catch(function(error) {
                        console.error('Error scanning face:', error);
                        isProcessing = false;
                        scanStatus.style.display = 'none';
                    });
                }).catch(function(error) {
                    console.error('Error capturing face:', error);
                    isProcessing = false;
                    scanStatus.style.display = 'none';
                });
            }
            
            // Optimized start camera - Enhanced for smooth performance
            startCameraBtn.addEventListener('click', function() {
                if (isProcessing || stream) return;
                isProcessing = true;
                
                // Immediate UI update using requestAnimationFrame for smooth rendering
                requestAnimationFrame(function() {
                    startCameraBtn.disabled = true;
                    startCameraBtn.style.cursor = 'not-allowed';
                    startCameraBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Starting...';
                });
                
                // Start camera stream with optimized settings
                navigator.mediaDevices.getUserMedia({ 
                    video: { 
                        facingMode: 'user',
                        width: { ideal: 640, max: 1280 },
                        height: { ideal: 480, max: 720 },
                        frameRate: { ideal: 24, max: 30 }
                    } 
                }).then(function(mediaStream) {
                    stream = mediaStream;
                    
                    // Use requestAnimationFrame for smooth rendering
                    requestAnimationFrame(function() {
                        video.srcObject = stream;
                        video.setAttribute('playsinline', '');
                        video.setAttribute('webkit-playsinline', '');
                        video.play().then(function() {
                            requestAnimationFrame(function() {
                                video.style.display = 'block';
                                video.style.transform = 'translateZ(0)';
                                video.style.willChange = 'contents';
                                placeholder.style.display = 'none';
                                capturedPreview.style.display = 'none';
                                const scanFrame = document.getElementById('scanFrame');
                                if (scanFrame) {
                                    scanFrame.style.display = 'block';
                                }
                                stopCameraBtn.disabled = false;
                                stopCameraBtn.style.cursor = 'pointer';
                                startCameraBtn.innerHTML = '<i class="fas fa-video me-2"></i>Start Camera';
                                startCameraBtn.disabled = false;
                                startCameraBtn.style.cursor = 'pointer';
                                isProcessing = false;
                                
                                // Start auto-scanning every 2 seconds
                                autoScanInterval = setInterval(function() {
                                    autoScan();
                                }, 2000);
                                
                                // Also try immediately after a short delay
                                setTimeout(function() {
                                    autoScan();
                                }, 1000);
                            });
                        }).catch(function(err) {
                            console.error('Error playing video:', err);
                            requestAnimationFrame(function() {
                                startCameraBtn.disabled = false;
                                startCameraBtn.style.cursor = 'pointer';
                                startCameraBtn.innerHTML = '<i class="fas fa-video me-2"></i>Start Camera';
                                isProcessing = false;
                            });
                        });
                    });
                }).catch(function(error) {
                    alert('Error accessing camera: ' + error.message);
                    console.error('Error accessing camera:', error);
                    requestAnimationFrame(function() {
                        startCameraBtn.disabled = false;
                        startCameraBtn.style.cursor = 'pointer';
                        startCameraBtn.innerHTML = '<i class="fas fa-video me-2"></i>Start Camera';
                        isProcessing = false;
                    });
                });
            });
            
            // Optimized stop camera - Enhanced for smooth performance
            stopCameraBtn.addEventListener('click', function() {
                if (isProcessing || !stream) return;
                isProcessing = true;
                
                // Immediate UI update
                requestAnimationFrame(function() {
                    stopCameraBtn.disabled = true;
                    stopCameraBtn.style.cursor = 'not-allowed';
                    stopCameraBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Stopping...';
                });
                
                // Stop auto-scanning
                if (autoScanInterval) {
                    clearInterval(autoScanInterval);
                    autoScanInterval = null;
                }
                
                // Stop all tracks immediately
                if (stream) {
                    stream.getTracks().forEach(function(track) {
                        track.stop();
                    });
                    stream = null;
                }
                
                // Update UI smoothly
                requestAnimationFrame(function() {
                    video.srcObject = null;
                    video.style.display = 'none';
                    placeholder.style.display = 'block';
                    scanStatus.style.display = 'none';
                    const scanFrame = document.getElementById('scanFrame');
                    if (scanFrame) {
                        scanFrame.style.display = 'none';
                    }
                    startCameraBtn.disabled = false;
                    startCameraBtn.style.cursor = 'pointer';
                    stopCameraBtn.disabled = true;
                    stopCameraBtn.style.cursor = 'not-allowed';
                    stopCameraBtn.innerHTML = '<i class="fas fa-stop me-2"></i>Stop Camera';
                    isProcessing = false;
                });
            });
            
            // Clean up on page unload
            window.addEventListener('beforeunload', function() {
                if (stream) {
                    stream.getTracks().forEach(function(track) {
                        track.stop();
                    });
                }
            });
        });
    </script>
</body>
</html>
