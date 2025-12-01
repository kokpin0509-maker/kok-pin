<?php
require_once 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($username) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = 'Please fill in all fields';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long';
    } else {
        $conn = getDBConnection();
        
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $error = 'Email already registered';
            $stmt->close();
        } else {
            $stmt->close();
            
            // Insert new user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $username, $email, $hashed_password);
            
            if ($stmt->execute()) {
                $success = 'Registration successful! You can now login.';
                // Clear form data
                $username = $email = '';
            } else {
                $error = 'Registration failed. Please try again.';
            }
            
            $stmt->close();
        }
        
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #1a1d29;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .register-container {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.3);
            padding: 45px;
            width: 100%;
            max-width: 500px;
            border: 1px solid #e8e9eb;
        }

        .register-header {
            text-align: center;
            margin-bottom: 35px;
        }

        .register-header h1 {
            color: #2d3748;
            font-size: 36px;
            margin-bottom: 12px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        .register-header p {
            color: #718096;
            font-size: 16px;
            margin: 0;
        }

        .input-wrapper {
            position: relative;
        }

        .form-control {
            padding: 14px 50px 14px 45px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 15px;
            background: #f7fafc;
        }

        .form-control:focus {
            border-color: #805ad5;
            box-shadow: 0 0 0 0.25rem rgba(128, 90, 213, 0.2);
            background: #ffffff;
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #a0aec0;
            font-size: 17px;
            padding: 6px;
            z-index: 10;
        }

        .password-toggle:hover {
            color: #805ad5;
        }

        .notification {
            position: fixed;
            top: 25px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 1050;
            max-width: 520px;
            width: calc(100% - 40px);
            padding: 16px 22px;
            border-radius: 12px;
            font-size: 14px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
        }

        .error-message {
            background: #fed7d7;
            color: #c53030;
            border-left: 5px solid #e53e3e;
        }

        .success-message {
            background: #c6f6d5;
            color: #22543d;
            border-left: 5px solid #38a169;
        }

        .btn-register {
            width: 100%;
            padding: 14px;
            font-size: 17px;
            font-weight: 700;
            border-radius: 12px;
            letter-spacing: 0.3px;
        }

        .btn-success-custom {
            background: linear-gradient(135deg, #48bb78 0%, #38a169 100%);
            border: none;
            color: white;
            box-shadow: 0 4px 15px rgba(72, 187, 120, 0.4);
        }

        .btn-success-custom:hover {
            background: linear-gradient(135deg, #38a169 0%, #2f855a 100%);
            color: white;
            box-shadow: 0 6px 20px rgba(72, 187, 120, 0.5);
        }

        .btn-success-custom:active {
            background: linear-gradient(135deg, #2f855a 0%, #276749 100%);
            color: white;
        }

        .login-link {
            text-align: center;
            margin-top: 28px;
            padding-top: 28px;
            border-top: 2px solid #e2e8f0;
        }

        .login-link p {
            color: #718096;
            font-size: 15px;
            margin: 0;
        }

        .login-link a {
            color: #805ad5;
            text-decoration: none;
            font-weight: 700;
        }

        .login-link a:hover {
            color: #6b46c1;
            text-decoration: underline;
        }

        .form-label {
            color: #2d3748;
            font-weight: 700;
            font-size: 15px;
            margin-bottom: 10px;
        }

        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #805ad5;
            font-size: 16px;
            z-index: 5;
        }

        .input-with-icon {
            padding-left: 48px;
        }

        .header-icon {
            color: #805ad5;
            font-size: 32px;
            margin-right: 12px;
        }

        .label-icon {
            color: #805ad5;
            margin-right: 6px;
        }
    </style>
</head>
<body>
    <?php if ($error): ?>
        <div class="notification error-message" id="notification">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="notification success-message" id="notification">
            <i class="fas fa-check-circle me-2"></i>
            <span><?php echo htmlspecialchars($success); ?></span>
        </div>
    <?php endif; ?>

    <div class="register-container">
        <div class="register-header">
            <h1><i class="fas fa-user-circle header-icon"></i>Create Account</h1>
            <p><i class="fas fa-rocket me-1"></i>Sign up to get started</p>
        </div>

        <form method="POST" action="">
            <div class="mb-4">
                <label for="username" class="form-label">
                    <i class="fas fa-user-circle label-icon"></i>Username
                </label>
                <div class="input-wrapper">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" class="form-control input-with-icon" id="username" name="username" required autocomplete="username" placeholder="Enter your username" value="<?php echo htmlspecialchars($username ?? ''); ?>">
                </div>
            </div>

            <div class="mb-4">
                <label for="email" class="form-label">
                    <i class="fas fa-envelope label-icon"></i>Email Address
                </label>
                <div class="input-wrapper">
                    <i class="fas fa-at input-icon"></i>
                    <input type="email" class="form-control input-with-icon" id="email" name="email" required autocomplete="email" placeholder="Enter your email" value="<?php echo htmlspecialchars($email ?? ''); ?>">
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">
                    <i class="fas fa-key label-icon"></i>Password
                </label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" class="form-control input-with-icon" id="password" name="password" required autocomplete="new-password" placeholder="Enter your password">
                    <button type="button" class="password-toggle" onclick="togglePassword('password')">
                        <i class="fas fa-eye" id="password-icon"></i>
                    </button>
                </div>
            </div>

            <div class="mb-4">
                <label for="confirm_password" class="form-label">
                    <i class="fas fa-shield-alt label-icon"></i>Confirm Password
                </label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" class="form-control input-with-icon" id="confirm_password" name="confirm_password" required autocomplete="new-password" placeholder="Confirm your password">
                    <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                        <i class="fas fa-eye" id="confirm_password-icon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-success-custom btn-register">
                <i class="fas fa-user-plus me-2"></i><i class="fas fa-check me-1"></i>Create Account
            </button>
        </form>

        <div class="login-link">
            <p>Already have an account? <a href="login.php"><i class="fas fa-sign-in-alt me-1"></i>Login here</a></p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(inputId + '-icon');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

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
