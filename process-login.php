<?php
// process-login.php - Handle login form submission
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit();
}

// Get form data
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$remember = isset($_POST['remember']);

// Validate form data
$errors = [];

if (empty($email)) {
    $errors[] = "Email address is required";
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid email address";
}

if (empty($password)) {
    $errors[] = "Password is required";
}

// If there are errors, redirect back
if (!empty($errors)) {
    $_SESSION['error'] = implode("<br>", $errors);
    header("Location: login.php");
    exit();
}

// Check if database connection exists
if ($pdo === null) {
    $_SESSION['error'] = "Database connection error. Please try again later.";
    header("Location: login.php");
    exit();
}

try {
    // Get user from database
    $stmt = $pdo->prepare("
        SELECT u.*, 
               v.volunteer_id, v.full_name as volunteer_name,
               o.organizer_id, o.organization_name
        FROM users u
        LEFT JOIN volunteers v ON u.user_id = v.user_id
        LEFT JOIN organizers o ON u.user_id = o.user_id
        WHERE u.email = ? AND u.is_active = 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    // Check if user exists and password is correct
    if ($user && password_verify($password, $user['password'])) {
        // Password is correct, start session
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['user_type'] = $user['user_type'];
        $_SESSION['email'] = $user['email'];
        
        // Set user-specific session data
        if ($user['user_type'] === 'volunteer') {
            $_SESSION['volunteer_id'] = $user['volunteer_id'];
            $_SESSION['name'] = $user['volunteer_name'];
        } else {
            $_SESSION['organizer_id'] = $user['organizer_id'];
            $_SESSION['name'] = $user['organization_name'];
        }
        
        // Update last login timestamp
        $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
        $updateStmt->execute([$user['user_id']]);
        
        // Handle "Remember me" functionality
        if ($remember) {
            // Set cookie for 30 days
            setcookie('remembered_email', $email, time() + (86400 * 30), '/');
        } else {
            // Clear remember me cookie if exists
            if (isset($_COOKIE['remembered_email'])) {
                setcookie('remembered_email', '', time() - 3600, '/');
            }
        }
        
        // Redirect to appropriate dashboard
        if ($user['user_type'] === 'organizer') {
            $_SESSION['success'] = "Welcome back, " . htmlspecialchars($user['organization_name']) . "!";
            header("Location: organizer-dashboard.php");
        } else {
            $_SESSION['success'] = "Welcome back, " . htmlspecialchars($user['volunteer_name']) . "!";
            header("Location: volunteer-dashboard.php");
        }
        exit();
        
    } else {
        // Invalid credentials
        $_SESSION['error'] = "Invalid email or password. Please try again.";
        
        // Log failed attempt (optional)
        error_log("Failed login attempt for email: " . $email);
        
        header("Location: login.php");
        exit();
    }
    
} catch (PDOException $e) {
    error_log("Login error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred. Please try again later.";
    header("Location: login.php");
    exit();
}
?>