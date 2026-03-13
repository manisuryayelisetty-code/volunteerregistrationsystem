<?php
// create-event.php - Create new volunteer event
require_once 'db.php';

// Check if user is logged in and is an organizer
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'organizer') {
    $_SESSION['error'] = "Please login as an organizer to access this page.";
    header("Location: login.php");
    exit();
}

// Get organizer information
$organizer_id = $_SESSION['organizer_id'];
$user_id = $_SESSION['user_id'];

// Initialize variables
$organizer = [];
$categories = [];
$success_message = '';
$error_message = '';
$form_data = [
    'title' => '',
    'category_id' => '',
    'description' => '',
    'location' => '',
    'city' => '',
    'state' => '',
    'country' => 'India',
    'event_date' => '',
    'start_time' => '',
    'end_time' => '',
    'deadline_date' => '',
    'required_skills' => '',
    'max_volunteers' => 10,
    'hours_per_volunteer' => '',
    'is_featured' => 0,
    'status' => 'upcoming'
];

try {
    // Get organizer details
    $stmt = $pdo->prepare("
        SELECT o.*, u.email
        FROM organizers o
        JOIN users u ON o.user_id = u.user_id
        WHERE o.organizer_id = ?
    ");
    $stmt->execute([$organizer_id]);
    $organizer_data = $stmt->fetch();
    
    if ($organizer_data) {
        $organizer = $organizer_data;
    }

    // Get categories for dropdown
    $stmt = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY category_name");
    $categories = $stmt->fetchAll();

    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // Validate and sanitize input
        $title = trim($_POST['title'] ?? '');
        $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $description = trim($_POST['description'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $state = trim($_POST['state'] ?? '');
        $country = trim($_POST['country'] ?? 'India');
        $event_date = $_POST['event_date'] ?? '';
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        $deadline_date = $_POST['deadline_date'] ?? '';
        $required_skills = trim($_POST['required_skills'] ?? '');
        $max_volunteers = (int)($_POST['max_volunteers'] ?? 10);
        $hours_per_volunteer = !empty($_POST['hours_per_volunteer']) ? (float)$_POST['hours_per_volunteer'] : null;
        $is_featured = isset($_POST['is_featured']) ? 1 : 0;
        $status = $_POST['status'] ?? 'upcoming';

        // Validation
        $errors = [];

        if (empty($title)) {
            $errors[] = "Event title is required.";
        } elseif (strlen($title) < 5) {
            $errors[] = "Event title must be at least 5 characters long.";
        } elseif (strlen($title) > 200) {
            $errors[] = "Event title must not exceed 200 characters.";
        }

        if (empty($description)) {
            $errors[] = "Event description is required.";
        } elseif (strlen($description) < 20) {
            $errors[] = "Description must be at least 20 characters long.";
        }

        if (empty($location)) {
            $errors[] = "Location is required.";
        }

        if (empty($event_date)) {
            $errors[] = "Event date is required.";
        } else {
            $event_date_obj = new DateTime($event_date);
            $today = new DateTime('today');
            if ($event_date_obj < $today) {
                $errors[] = "Event date cannot be in the past.";
            }
        }

        if (empty($start_time)) {
            $errors[] = "Start time is required.";
        }

        if (empty($end_time)) {
            $errors[] = "End time is required.";
        } else if (!empty($start_time) && !empty($end_time)) {
            $start = new DateTime($start_time);
            $end = new DateTime($end_time);
            if ($end <= $start) {
                $errors[] = "End time must be after start time.";
            }
        }

        if (!empty($deadline_date)) {
            $deadline_obj = new DateTime($deadline_date);
            $event_obj = new DateTime($event_date);
            if ($deadline_obj > $event_obj) {
                $errors[] = "Registration deadline must be before the event date.";
            }
        }

        if ($max_volunteers < 1) {
            $errors[] = "Maximum volunteers must be at least 1.";
        } elseif ($max_volunteers > 1000) {
            $errors[] = "Maximum volunteers cannot exceed 1000.";
        }

        if (!empty($hours_per_volunteer) && ($hours_per_volunteer < 0.5 || $hours_per_volunteer > 24)) {
            $errors[] = "Hours per volunteer must be between 0.5 and 24.";
        }

        // If no errors, insert event
        if (empty($errors)) {
            $stmt = $pdo->prepare("
                INSERT INTO events (
                    organizer_id, category_id, title, description, location, city, state, country,
                    event_date, start_time, end_time, deadline_date, required_skills,
                    max_volunteers, hours_per_volunteer, is_featured, status, created_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                )
            ");

            $result = $stmt->execute([
                $organizer_id,
                $category_id,
                $title,
                $description,
                $location,
                $city,
                $state,
                $country,
                $event_date,
                $start_time,
                $end_time,
                $deadline_date ?: null,
                $required_skills,
                $max_volunteers,
                $hours_per_volunteer,
                $is_featured,
                $status
            ]);

            if ($result) {
                $event_id = $pdo->lastInsertId();
                
                // Create notification for followers (if any)
                // You could implement a notification system here
                
                $_SESSION['success'] = "Event created successfully!";
                header("Location: edit-event.php?id=$event_id&created=1");
                exit();
            } else {
                $error_message = "Failed to create event. Please try again.";
            }
        } else {
            $error_message = implode("<br>", $errors);
            // Preserve form data
            $form_data = [
                'title' => $title,
                'category_id' => $category_id,
                'description' => $description,
                'location' => $location,
                'city' => $city,
                'state' => $state,
                'country' => $country,
                'event_date' => $event_date,
                'start_time' => $start_time,
                'end_time' => $end_time,
                'deadline_date' => $deadline_date,
                'required_skills' => $required_skills,
                'max_volunteers' => $max_volunteers,
                'hours_per_volunteer' => $hours_per_volunteer,
                'is_featured' => $is_featured,
                'status' => $status
            ];
        }
    }

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_data = $stmt->fetch();
    $unread_count = $unread_data['unread'] ?? 0;

} catch(PDOException $e) {
    error_log("Create event error: " . $e->getMessage());
    $error_message = "An error occurred. Please try again.";
    $unread_count = $unread_count ?? 0;
}

// Set minimum date to today
$today = date('Y-m-d');
$next_week = date('Y-m-d', strtotime('+7 days'));
$next_month = date('Y-m-d', strtotime('+30 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Event - Volunteer Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        :root { 
            --primary: #1e6f5c; 
            --secondary: #e8aa42; 
            --light-bg: #f0f7f4;
            --danger: #dc3545;
            --success: #28a745;
            --warning: #ffc107;
            --info: #17a2b8;
            --sidebar-width: 280px;
        }
        
        body { 
            background: linear-gradient(135deg, #f0f7f4 0%, #e1f0ea 100%); 
            min-height: 100vh; 
            display: flex; 
            flex-direction: column; 
        }
        
        /* Top Navigation */
        .top-nav {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 70px;
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(16px);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 2rem;
            z-index: 100;
        }
        
        .logo { 
            font-weight: 700; font-size: 1.8rem; color: var(--primary); 
            background: rgba(255,255,255,0.5); padding: 0.2rem 0.8rem; border-radius: 60px;
            cursor: pointer; transition: 0.2s;
        }
        .logo:hover { background: rgba(255,255,255,0.8); }
        
        .top-nav-right {
            display: flex;
            align-items: center;
            gap: 2rem;
        }
        
        .notification-badge {
            position: relative;
            display: inline-block;
        }
        
        .badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--danger);
            color: white;
            border-radius: 50%;
            padding: 0.2rem 0.5rem;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            padding: 0.5rem 1rem;
            border-radius: 40px;
            transition: 0.2s;
        }
        
        .user-menu:hover {
            background: rgba(30,111,92,0.1);
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.2rem;
        }
        
        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 70px;
            bottom: 0;
            width: var(--sidebar-width);
            background: white;
            box-shadow: 2px 0 10px rgba(0,0,0,0.05);
            padding: 2rem 0;
            overflow-y: auto;
            z-index: 90;
        }
        
        .sidebar-menu {
            list-style: none;
        }
        
        .sidebar-menu li {
            margin-bottom: 0.5rem;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 2rem;
            color: #4a6b60;
            text-decoration: none;
            transition: 0.2s;
            border-left: 4px solid transparent;
        }
        
        .sidebar-menu a:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .sidebar-menu a.active {
            background: var(--light-bg);
            color: var(--primary);
            border-left-color: var(--primary);
            font-weight: 600;
        }
        
        .sidebar-menu i {
            width: 24px;
            font-size: 1.2rem;
        }
        
        .sidebar-divider {
            height: 1px;
            background: #e0e0e0;
            margin: 1.5rem 0;
        }
        
        .sidebar-profile {
            padding: 1.5rem 2rem;
            background: var(--light-bg);
            margin: 1rem 1rem 2rem;
            border-radius: 24px;
            text-align: center;
        }
        
        .sidebar-profile-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--primary);
            margin: 0 auto 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            border: 3px solid white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .sidebar-profile-name {
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 0.3rem;
        }
        
        .sidebar-profile-role {
            font-size: 0.9rem;
            color: #4a6b60;
            background: white;
            padding: 0.2rem 1rem;
            border-radius: 40px;
            display: inline-block;
        }
        
        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            margin-top: 70px;
            padding: 2rem;
            flex: 1;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem 2rem;
            border-radius: 40px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        /* Page Header */
        .page-header {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .page-header h1 {
            color: var(--primary);
            font-size: 2rem;
            margin-bottom: 0.3rem;
        }
        
        .page-header p {
            color: #4a6b60;
        }
        
        /* Form Container */
        .form-container {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .form-section {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 2px solid var(--light-bg);
        }
        
        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .section-title {
            color: var(--primary);
            font-size: 1.2rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group.full-width {
            grid-column: span 2;
        }
        
        label {
            display: block;
            margin-bottom: 0.5rem;
            color: #1a3a32;
            font-weight: 500;
        }
        
        .required::after {
            content: " *";
            color: var(--danger);
        }
        
        input, select, textarea {
            width: 100%;
            padding: 1rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            font-size: 1rem;
            transition: 0.2s;
            outline: none;
            font-family: inherit;
        }
        
        textarea {
            border-radius: 24px;
            resize: vertical;
            min-height: 120px;
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(30,111,92,0.1);
        }
        
        input[type="number"] {
            -moz-appearance: textfield;
        }
        
        input[type="number"]::-webkit-outer-spin-button,
        input[type="number"]::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        
        /* Checkbox and Radio Styles */
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-top: 0.5rem;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
        }
        
        .checkbox-item input[type="checkbox"] {
            width: 20px;
            height: 20px;
            accent-color: var(--primary);
        }
        
        /* Help Text */
        .help-text {
            font-size: 0.85rem;
            color: #4a6b60;
            margin-top: 0.3rem;
        }
        
        /* Form Row */
        .form-row {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .form-row .form-group {
            flex: 1;
        }
        
        /* Time Inputs */
        .time-inputs {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .time-inputs .form-group {
            flex: 1;
        }
        
        .time-separator {
            color: var(--primary);
            font-weight: 600;
            margin-top: -0.5rem;
        }
        
        /* Tips Box */
        .tips-box {
            background: var(--light-bg);
            border-radius: 32px;
            padding: 1.5rem;
            margin-top: 2rem;
        }
        
        .tips-title {
            color: var(--primary);
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .tips-list {
            list-style: none;
        }
        
        .tips-list li {
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #4a6b60;
        }
        
        .tips-list i {
            color: var(--success);
        }
        
        /* Form Actions */
        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 1rem;
            border-top: 2px solid var(--light-bg);
        }
        
        .btn {
            padding: 1rem 2rem;
            border-radius: 40px;
            border: 2px solid var(--primary);
            background: transparent;
            color: var(--primary);
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
        
        .btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: #155a4a;
        }
        
        .btn-large {
            padding: 1.2rem 2.5rem;
            font-size: 1.1rem;
        }
        
        /* Preview Card */
        .preview-card {
            background: var(--light-bg);
            border-radius: 32px;
            padding: 1.5rem;
            margin-top: 2rem;
            border: 2px dashed var(--primary);
        }
        
        .preview-title {
            color: var(--primary);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .preview-content {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
        }
        
        .preview-item {
            flex: 1;
            min-width: 200px;
        }
        
        .preview-label {
            font-size: 0.85rem;
            color: #4a6b60;
            margin-bottom: 0.2rem;
        }
        
        .preview-value {
            font-weight: 600;
            color: #1a3a32;
        }
        
        /* Footer */
        .footer { 
            background: #0f2c25; 
            color: #c9e0d9; 
            padding: 2rem 5% 1rem; 
            margin-left: var(--sidebar-width);
            text-align: center;
        }
        
        .footer-links {
            display: flex; 
            justify-content: center; 
            gap: 2rem; 
            margin: 1rem 0;
            flex-wrap: wrap;
        }
        
        .footer-links a {
            color: #c9e0d9; 
            text-decoration: none; 
            cursor: pointer;
            transition: 0.2s;
        }
        
        .footer-links a:hover {
            color: white;
        }
        
        /* Responsive */
        @media (max-width: 1000px) {
            .sidebar {
                transform: translateX(-100%);
                transition: 0.3s;
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content, .footer {
                margin-left: 0;
            }
            
            .menu-toggle {
                display: block;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-group.full-width {
                grid-column: span 1;
            }
            
            .form-row {
                flex-direction: column;
            }
            
            .time-inputs {
                flex-direction: column;
            }
            
            .time-separator {
                display: none;
            }
        }
        
        @media (max-width: 600px) {
            .main-content {
                padding: 1rem;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
        
        .menu-toggle {
            display: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--primary);
            margin-right: 1rem;
        }
        
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 95;
        }
        
        .sidebar-overlay.active {
            display: block;
        }
        
        /* Character Counter */
        .char-counter {
            text-align: right;
            font-size: 0.8rem;
            color: #4a6b60;
            margin-top: 0.3rem;
        }
        
        .char-counter.warning {
            color: var(--warning);
        }
        
        .char-counter.danger {
            color: var(--danger);
        }
    </style>
</head>
<body>
    <!-- Sidebar Overlay for Mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Top Navigation -->
    <nav class="top-nav">
        <div style="display: flex; align-items: center; gap: 1rem;">
            <i class="fas fa-bars menu-toggle" id="menuToggle"></i>
            <div class="logo" onclick="window.location.href='index.php'">🌿 VOLUNTEER<span style="color:#0e4d3e;">Connect</span></div>
        </div>
        
        <div class="top-nav-right">
            <div class="notification-badge">
                <a href="notifications.php" style="color: #1a3a32;">
                    <i class="fas fa-bell"></i>
                    <?php if ($unread_count > 0): ?>
                        <span class="badge"><?php echo $unread_count; ?></span>
                    <?php endif; ?>
                </a>
            </div>
            <div class="user-menu" onclick="window.location.href='organizer-profile.php'">
                <div class="user-avatar">
                    <?php echo isset($organizer['organization_name']) ? strtoupper(substr($organizer['organization_name'], 0, 1)) : 'O'; ?>
                </div>
                <span><?php echo isset($organizer['organization_name']) ? htmlspecialchars($organizer['organization_name']) : 'Organization'; ?></span>
                <i class="fas fa-chevron-down"></i>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-profile">
            <div class="sidebar-profile-avatar">
                <?php echo isset($organizer['organization_name']) ? strtoupper(substr($organizer['organization_name'], 0, 1)) : 'O'; ?>
            </div>
            <div class="sidebar-profile-name"><?php echo isset($organizer['organization_name']) ? htmlspecialchars($organizer['organization_name']) : 'Organization'; ?></div>
            <div class="sidebar-profile-role">NGO / Organizer</div>
        </div>
        
        <ul class="sidebar-menu">
            <li>
                <a href="organizer-dashboard.php">
                    <i class="fas fa-home"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="manage-events.php">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Manage Events</span>
                </a>
            </li>
            <li>
                <a href="create-event.php" class="active">
                    <i class="fas fa-plus-circle"></i>
                    <span>Create Event</span>
                </a>
            </li>
            <li>
                <a href="volunteers-list.php">
                    <i class="fas fa-users"></i>
                    <span>Volunteers</span>
                </a>
            </li>
            <li>
                <a href="approvals.php">
                    <i class="fas fa-clock"></i>
                    <span>Pending Approvals</span>
                </a>
            </li>
            <li>
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i>
                    <span>Reports</span>
                </a>
            </li>
            
            <div class="sidebar-divider"></div>
            
            <li>
                <a href="organizer-profile.php">
                    <i class="fas fa-user"></i>
                    <span>Organization Profile</span>
                </a>
            </li>
            <li>
                <a href="settings.php">
                    <i class="fas fa-cog"></i>
                    <span>Settings</span>
                </a>
            </li>
            <li>
                <a href="messages.php">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            </li>
            
            <div class="sidebar-divider"></div>
            
            <li>
                <a href="logout.php" style="color: var(--danger);">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </li>
        </ul>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h1>✨ Create New Event</h1>
            <p>Fill in the details to create a new volunteer opportunity</p>
        </div>

        <!-- Alerts -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <!-- Form Container -->
        <div class="form-container">
            <form method="POST" id="eventForm" onsubmit="return validateForm()">
                <!-- Basic Information Section -->
                <div class="form-section">
                    <h2 class="section-title">
                        <i class="fas fa-info-circle"></i>
                        Basic Information
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label for="title" class="required">Event Title</label>
                            <input type="text" id="title" name="title" 
                                   value="<?php echo htmlspecialchars($form_data['title']); ?>" 
                                   placeholder="e.g., Beach Cleanup Drive" 
                                   maxlength="200" required
                                   onkeyup="updatePreview()">
                            <div class="char-counter" id="title-counter">0/200</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="category_id">Category</label>
                            <select id="category_id" name="category_id" onchange="updatePreview()">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['category_id']; ?>" 
                                            <?php echo $form_data['category_id'] == $category['category_id'] ? 'selected' : ''; ?>>
                                        <i class="fas <?php echo $category['icon'] ?? 'fa-tag'; ?>"></i>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="status">Event Status</label>
                            <select id="status" name="status">
                                <option value="upcoming" <?php echo $form_data['status'] == 'upcoming' ? 'selected' : ''; ?>>Upcoming (Visible to volunteers)</option>
                                <option value="draft" <?php echo $form_data['status'] == 'draft' ? 'selected' : ''; ?>>Draft (Save for later)</option>
                            </select>
                            <div class="help-text">
                                <i class="fas fa-info-circle"></i>
                                Draft events are only visible to you
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label for="description" class="required">Event Description</label>
                            <textarea id="description" name="description" 
                                      placeholder="Describe the event, tasks, and what volunteers can expect..." 
                                      required onkeyup="updatePreview()"><?php echo htmlspecialchars($form_data['description']); ?></textarea>
                            <div class="help-text">
                                <i class="fas fa-lightbulb"></i>
                                Include details about the work, required skills, and what to bring
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Date and Time Section -->
                <div class="form-section">
                    <h2 class="section-title">
                        <i class="fas fa-calendar-alt"></i>
                        Date & Time
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="event_date" class="required">Event Date</label>
                            <input type="date" id="event_date" name="event_date" 
                                   value="<?php echo $form_data['event_date'] ?: $next_week; ?>" 
                                   min="<?php echo $today; ?>" required
                                   onchange="updatePreview()">
                        </div>
                        
                        <div class="form-group">
                            <label for="deadline_date">Registration Deadline</label>
                            <input type="date" id="deadline_date" name="deadline_date" 
                                   value="<?php echo $form_data['deadline_date']; ?>" 
                                   min="<?php echo $today; ?>">
                            <div class="help-text">
                                <i class="fas fa-info-circle"></i>
                                Leave empty for no deadline
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="required">Event Time</label>
                            <div class="time-inputs">
                                <div class="form-group">
                                    <input type="time" id="start_time" name="start_time" 
                                           value="<?php echo $form_data['start_time'] ?: '09:00'; ?>" 
                                           required onchange="updatePreview()">
                                </div>
                                <span class="time-separator">to</span>
                                <div class="form-group">
                                    <input type="time" id="end_time" name="end_time" 
                                           value="<?php echo $form_data['end_time'] ?: '17:00'; ?>" 
                                           required onchange="updatePreview()">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Location Section -->
                <div class="form-section">
                    <h2 class="section-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Location
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label for="location" class="required">Street Address / Location</label>
                            <input type="text" id="location" name="location" 
                                   value="<?php echo htmlspecialchars($form_data['location']); ?>" 
                                   placeholder="e.g., 123 Main Street, Community Center" required
                                   onkeyup="updatePreview()">
                        </div>
                        
                        <div class="form-group">
                            <label for="city">City</label>
                            <input type="text" id="city" name="city" 
                                   value="<?php echo htmlspecialchars($form_data['city']); ?>" 
                                   placeholder="e.g., Mumbai" onkeyup="updatePreview()">
                        </div>
                        
                        <div class="form-group">
                            <label for="state">State</label>
                            <input type="text" id="state" name="state" 
                                   value="<?php echo htmlspecialchars($form_data['state']); ?>" 
                                   placeholder="e.g., Maharashtra">
                        </div>
                        
                        <div class="form-group">
                            <label for="country">Country</label>
                            <input type="text" id="country" name="country" 
                                   value="<?php echo htmlspecialchars($form_data['country']); ?>" 
                                   placeholder="e.g., India">
                        </div>
                    </div>
                </div>

                <!-- Volunteer Requirements Section -->
                <div class="form-section">
                    <h2 class="section-title">
                        <i class="fas fa-users"></i>
                        Volunteer Requirements
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="max_volunteers" class="required">Maximum Volunteers</label>
                            <input type="number" id="max_volunteers" name="max_volunteers" 
                                   value="<?php echo $form_data['max_volunteers']; ?>" 
                                   min="1" max="1000" required onchange="updatePreview()">
                        </div>
                        
                        <div class="form-group">
                            <label for="hours_per_volunteer">Hours per Volunteer</label>
                            <input type="number" id="hours_per_volunteer" name="hours_per_volunteer" 
                                   value="<?php echo $form_data['hours_per_volunteer']; ?>" 
                                   min="0.5" max="24" step="0.5">
                            <div class="help-text">
                                <i class="fas fa-info-circle"></i>
                                Estimated hours for this event
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label for="required_skills">Required Skills</label>
                            <textarea id="required_skills" name="required_skills" 
                                      placeholder="List any specific skills needed (e.g., First Aid, Teaching, Photography)"><?php echo htmlspecialchars($form_data['required_skills']); ?></textarea>
                            <div class="help-text">
                                <i class="fas fa-lightbulb"></i>
                                Separate skills with commas
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Additional Options -->
                <div class="form-section">
                    <h2 class="section-title">
                        <i class="fas fa-cog"></i>
                        Additional Options
                    </h2>
                    
                    <div class="checkbox-group">
                        <label class="checkbox-item">
                            <input type="checkbox" name="is_featured" value="1" 
                                   <?php echo $form_data['is_featured'] ? 'checked' : ''; ?>>
                            <span>Feature this event <span class="help-text">(Appears in featured section)</span></span>
                        </label>
                    </div>
                    
                    <div class="tips-box">
                        <div class="tips-title">
                            <i class="fas fa-lightbulb"></i>
                            Tips for a Successful Event
                        </div>
                        <ul class="tips-list">
                            <li><i class="fas fa-check-circle"></i> Write a clear and detailed description</li>
                            <li><i class="fas fa-check-circle"></i> Include specific tasks volunteers will do</li>
                            <li><i class="fas fa-check-circle"></i> Mention any provided equipment or materials</li>
                            <li><i class="fas fa-check-circle"></i> Set a reasonable registration deadline</li>
                            <li><i class="fas fa-check-circle"></i> Specify age requirements if any</li>
                        </ul>
                    </div>
                </div>

                <!-- Live Preview -->
                <div class="preview-card" id="previewCard">
                    <div class="preview-title">
                        <i class="fas fa-eye"></i>
                        Live Preview
                    </div>
                    <div class="preview-content">
                        <div class="preview-item">
                            <div class="preview-label">Event Title</div>
                            <div class="preview-value" id="preview-title"><?php echo $form_data['title'] ?: 'Your event title'; ?></div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-label">Date & Time</div>
                            <div class="preview-value" id="preview-datetime">
                                <?php 
                                    if (!empty($form_data['event_date'])) {
                                        echo date('M d, Y', strtotime($form_data['event_date']));
                                        if (!empty($form_data['start_time'])) {
                                            echo ' at ' . date('g:i A', strtotime($form_data['start_time']));
                                        }
                                    } else {
                                        echo 'Not set';
                                    }
                                ?>
                            </div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-label">Location</div>
                            <div class="preview-value" id="preview-location">
                                <?php 
                                    $location_parts = [];
                                    if (!empty($form_data['city'])) $location_parts[] = $form_data['city'];
                                    if (!empty($form_data['country'])) $location_parts[] = $form_data['country'];
                                    echo !empty($location_parts) ? implode(', ', $location_parts) : ($form_data['location'] ?: 'Location not set');
                                ?>
                            </div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-label">Volunteers Needed</div>
                            <div class="preview-value" id="preview-volunteers"><?php echo $form_data['max_volunteers'] ?: '10'; ?></div>
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="button" class="btn" onclick="window.location.href='manage-events.php'">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="reset" class="btn">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                    <button type="submit" class="btn btn-primary btn-large">
                        <i class="fas fa-plus-circle"></i> Create Event
                    </button>
                </div>
            </form>
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-links">
            <a href="about.php">About Us</a>
            <a href="contact.php">Contact</a>
            <a href="faq.php">FAQ</a>
            <a href="privacy.php">Privacy Policy</a>
            <a href="terms.php">Terms of Service</a>
        </div>
        <div style="margin-top: 2rem;">
            <i class="far fa-copyright"></i> 2026 Volunteer Connect. Join us in making a difference.
        </div>
    </footer>

    <script>
        // Mobile menu toggle
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');

        if (menuToggle) {
            menuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('active');
                overlay.classList.toggle('active');
            });
        }

        if (overlay) {
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('active');
                overlay.classList.remove('active');
            });
        }

        // Character counter for title
        const titleInput = document.getElementById('title');
        const titleCounter = document.getElementById('title-counter');
        
        if (titleInput && titleCounter) {
            titleInput.addEventListener('keyup', function() {
                const length = this.value.length;
                titleCounter.textContent = length + '/200';
                
                if (length > 180) {
                    titleCounter.classList.add('warning');
                } else {
                    titleCounter.classList.remove('warning');
                }
                
                if (length > 195) {
                    titleCounter.classList.add('danger');
                } else {
                    titleCounter.classList.remove('danger');
                }
            });
            
            // Initial count
            titleInput.dispatchEvent(new Event('keyup'));
        }

        // Live preview update
        function updatePreview() {
            // Title
            const title = document.getElementById('title').value;
            document.getElementById('preview-title').textContent = title || 'Your event title';
            
            // Date and Time
            const eventDate = document.getElementById('event_date').value;
            const startTime = document.getElementById('start_time').value;
            
            if (eventDate) {
                const date = new Date(eventDate);
                const options = { month: 'short', day: 'numeric', year: 'numeric' };
                let datetimeStr = date.toLocaleDateString('en-US', options);
                
                if (startTime) {
                    const timeStr = new Date('1970-01-01T' + startTime).toLocaleTimeString('en-US', 
                        { hour: 'numeric', minute: '2-digit', hour12: true });
                    datetimeStr += ' at ' + timeStr;
                }
                document.getElementById('preview-datetime').textContent = datetimeStr;
            } else {
                document.getElementById('preview-datetime').textContent = 'Not set';
            }
            
            // Location
            const city = document.getElementById('city').value;
            const country = document.getElementById('country').value;
            const location = document.getElementById('location').value;
            
            let locationStr = '';
            if (city || country) {
                locationStr = [city, country].filter(Boolean).join(', ');
            } else if (location) {
                locationStr = location;
            } else {
                locationStr = 'Location not set';
            }
            document.getElementById('preview-location').textContent = locationStr;
            
            // Volunteers
            const maxVolunteers = document.getElementById('max_volunteers').value;
            document.getElementById('preview-volunteers').textContent = maxVolunteers || '10';
        }

        // Form validation
        function validateForm() {
            const title = document.getElementById('title').value.trim();
            const description = document.getElementById('description').value.trim();
            const location = document.getElementById('location').value.trim();
            const eventDate = document.getElementById('event_date').value;
            const startTime = document.getElementById('start_time').value;
            const endTime = document.getElementById('end_time').value;
            const maxVolunteers = parseInt(document.getElementById('max_volunteers').value);
            
            let errors = [];
            
            if (title.length < 5) {
                errors.push('Title must be at least 5 characters long');
            }
            
            if (description.length < 20) {
                errors.push('Description must be at least 20 characters long');
            }
            
            if (!location) {
                errors.push('Location is required');
            }
            
            if (!eventDate) {
                errors.push('Event date is required');
            } else {
                const selectedDate = new Date(eventDate);
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                
                if (selectedDate < today) {
                    errors.push('Event date cannot be in the past');
                }
            }
            
            if (!startTime || !endTime) {
                errors.push('Both start and end times are required');
            } else {
                const start = new Date('1970-01-01T' + startTime);
                const end = new Date('1970-01-01T' + endTime);
                
                if (end <= start) {
                    errors.push('End time must be after start time');
                }
            }
            
            if (maxVolunteers < 1 || maxVolunteers > 1000) {
                errors.push('Maximum volunteers must be between 1 and 1000');
            }
            
            if (errors.length > 0) {
                alert('Please fix the following errors:\n\n' + errors.join('\n'));
                return false;
            }
            
            return true;
        }

        // Auto-populate city from location (simplified)
        document.getElementById('location').addEventListener('blur', function() {
            // This could be enhanced with geocoding API
        });

        // Set default dates
        window.addEventListener('load', function() {
            // Set default event date to next week if not set
            const eventDate = document.getElementById('event_date');
            if (!eventDate.value) {
                const nextWeek = new Date();
                nextWeek.setDate(nextWeek.getDate() + 7);
                eventDate.value = nextWeek.toISOString().split('T')[0];
            }
            
            // Set default deadline to 3 days before event
            const deadlineDate = document.getElementById('deadline_date');
            if (!deadlineDate.value && eventDate.value) {
                const deadline = new Date(eventDate.value);
                deadline.setDate(deadline.getDate() - 3);
                deadlineDate.value = deadline.toISOString().split('T')[0];
            }
            
            updatePreview();
        });
    </script>
</body>
</html>