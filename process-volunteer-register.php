<?php
// process-volunteer-register.php - Handle volunteer registration form submission
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: volunteer-register.php");
    exit();
}

// Get form data
$fullname = trim($_POST['fullname'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$skills = trim($_POST['skills'] ?? '');

// Validate form data
$errors = [];

if (empty($fullname)) {
    $errors[] = "Full name is required";
}

if (empty($email)) {
    $errors[] = "Email address is required";
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid email address";
}

if (empty($password)) {
    $errors[] = "Password is required";
} elseif (strlen($password) < 8) {
    $errors[] = "Password must be at least 8 characters long";
}

if ($password !== $confirm_password) {
    $errors[] = "Passwords do not match";
}

// If there are errors, redirect back
if (!empty($errors)) {
    $_SESSION['error'] = implode("<br>", $errors);
    header("Location: volunteer-register.php");
    exit();
}

// Check if database connection exists
if ($pdo === null) {
    $_SESSION['error'] = "Database connection error. Please try again later.";
    header("Location: volunteer-register.php");
    exit();
}

try {
    // Check if email already exists
    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    
    if ($stmt->fetch()) {
        $_SESSION['error'] = "This email address is already registered. Please use a different email or login.";
        header("Location: volunteer-register.php");
        exit();
    }
    
    // Hash the password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Begin transaction
    $pdo->beginTransaction();
    
    // Insert into users table
    $stmt = $pdo->prepare("
        INSERT INTO users (email, password, user_type, created_at) 
        VALUES (?, ?, 'volunteer', NOW())
    ");
    $stmt->execute([$email, $hashed_password]);
    
    $user_id = $pdo->lastInsertId();
    
    // Insert into volunteers table
    $stmt = $pdo->prepare("
        INSERT INTO volunteers (user_id, full_name, phone, skills) 
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$user_id, $fullname, $phone, $skills]);
    
    // Commit transaction
    $pdo->commit();
    
    // Set success message and redirect
    $_SESSION['success'] = "Registration successful! Please login to continue.";
    header("Location: login.php");
    exit();
    
} catch (PDOException $e) {
    // Rollback transaction on error
    $pdo->rollBack();
    error_log("Registration error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred during registration. Please try again.";
    header("Location: volunteer-register.php");
    exit();
}
?>