<?php
require_once 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        $conn = getDBConnection();
        $stmt = $conn->prepare("SELECT id, username, email, password FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['username'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['login_success'] = 'Login Successfully! Redirecting...';
                header('Location: dashboard.php');
                exit();
            } else {
                $error = 'Invalid username or password';
            }
        } else {
            $error = 'Invalid username or password';
        }
        
        $stmt->close();
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Attendance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #e8f4f8;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 30px 20px;
            margin: 0;
        }

        .login-container {
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(59, 130, 246, 0.15);
            padding: 50px;
            width: 100%;
            max-width: 480px;
            margin: 20px auto;
            position: relative;
            z-index: 1;
            border: 2px solid #e0f2fe;
        }

        .login-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .login-header h1 {
            color: #1e40af;
            font-size: 38px;
            margin-bottom: 14px;
            font-weight: 800;
            letter-spacing: -0.8px;
        }

        .login-header p {
            color: #64748b;
            font-size: 17px;
            margin: 0;
        }

        .input-wrapper {
            position: relative;
        }

        .form-control {
            padding: 16px 55px 16px 50px;
            border: 2px solid #cbd5e1;
            border-radius: 14px;
            font-size: 16px;
            background: #f8fafc;
        }

        .form-control:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 0.3rem rgba(59, 130, 246, 0.15);
            background: #ffffff;
        }

        .password-toggle {
            position: absolute;
            right: 18px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #94a3b8;
            font-size: 18px;
            padding: 8px;
            z-index: 10;
        }

        .password-toggle:hover {
            color: #3b82f6;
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

        .btn-login {
            width: 100%;
            padding: 16px;
            font-size: 18px;
            font-weight: 700;
            border-radius: 14px;
            letter-spacing: 0.4px;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            border: none;
            color: white;
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            box-shadow: 0 8px 24px rgba(59, 130, 246, 0.5);
        }

        .btn-primary-custom:active {
            background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%);
            color: white;
        }

        .register-link {
            text-align: center;
            margin-top: 32px;
            padding-top: 32px;
            border-top: 2px solid #e2e8f0;
        }

        .register-link p {
            color: #64748b;
            font-size: 16px;
            margin: 0;
        }

        .register-link a {
            color: #3b82f6;
            text-decoration: none;
            font-weight: 700;
        }

        .register-link a:hover {
            color: #2563eb;
            text-decoration: underline;
        }

        .form-label {
            color: #1e293b;
            font-weight: 700;
            font-size: 16px;
            margin-bottom: 12px;
        }

        .input-icon {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: #3b82f6;
            font-size: 18px;
            z-index: 5;
        }

        .input-with-icon {
            padding-left: 52px;
        }

        .header-icon {
            color: #3b82f6;
            font-size: 36px;
            margin-right: 14px;
        }

        .label-icon {
            color: #3b82f6;
            margin-right: 8px;
        }

        .icon-decoration {
            color: #3b82f6;
            opacity: 0.3;
            font-size: 20px;
            margin: 0 4px;
        }

        @media (max-width: 480px) {
            body {
                padding: 20px 15px;
            }
            
            .login-container {
                padding: 40px 30px;
                margin: 15px auto;
            }
            
            .notification {
                width: calc(100% - 30px);
                top: 20px;
            }
        }
    </style>
</head>
<body>
    <?php if ($error): ?>
        <div class="notification error-message" id="notification">
            <i class="fas fa-exclamation-circle me-2"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['login_success'])): ?>
        <div class="notification success-message" id="notification">
            <i class="fas fa-check-circle me-2"></i>
            <span><?php echo htmlspecialchars($_SESSION['login_success']); unset($_SESSION['login_success']); ?></span>
        </div>
    <?php endif; ?>

    <div class="login-container">
        <div class="login-header">
            <h1><i class="fas fa-door-open header-icon"></i>Welcome Back</h1>
            <p><i class="fas fa-hand-sparkles me-1"></i>Sign in to your account<i class="fas fa-hand-sparkles icon-decoration"></i></p>
        </div>

        <form method="POST" action="">
            <div class="mb-4">
                <label for="username" class="form-label">
                    <i class="fas fa-user-astronaut label-icon"></i>Username
                </label>
                <div class="input-wrapper">
                    <i class="fas fa-user-tag input-icon"></i>
                    <input type="text" class="form-control input-with-icon" id="username" name="username" required autocomplete="username" placeholder="Enter your username">
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">
                    <i class="fas fa-fingerprint label-icon"></i>Password
                </label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" class="form-control input-with-icon" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password">
                    <button type="button" class="password-toggle" onclick="togglePassword('password')">
                        <i class="fas fa-eye" id="password-icon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary-custom btn-login">
                <i class="fas fa-sign-in-alt me-2"></i>Sign In
            </button>
        </form>

        <div class="register-link">
            <p>Don't have an account? <a href="register.php"><i class="fas fa-user-plus me-1"></i>Register here</a></p>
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
            // Auto-close notification after 5 seconds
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
