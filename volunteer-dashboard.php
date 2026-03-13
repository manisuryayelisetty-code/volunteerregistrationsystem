<?php
// volunteer-dashboard.php - Volunteer dashboard with sidebar
require_once 'db.php';

// Check if user is logged in and is a volunteer
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'volunteer') {
    $_SESSION['error'] = "Please login as a volunteer to access this page.";
    header("Location: login.php");
    exit();
}

// Get volunteer information
$volunteer_id = $_SESSION['volunteer_id'];
$user_id = $_SESSION['user_id'];

try {
    // Get volunteer details
    $stmt = $pdo->prepare("
        SELECT v.*, u.email, u.profile_picture, u.created_at as member_since, u.last_login
        FROM volunteers v
        JOIN users u ON v.user_id = u.user_id
        WHERE v.volunteer_id = ?
    ");
    $stmt->execute([$volunteer_id]);
    $volunteer = $stmt->fetch();

    // Get upcoming events
    $stmt = $pdo->prepare("
        SELECT e.*, cat.category_name, cat.color, o.organization_name,
               er.registration_id, er.status as registration_status,
               DATEDIFF(e.event_date, CURDATE()) as days_until
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE er.volunteer_id = ? 
        AND e.event_date >= CURDATE() 
        AND er.status IN ('registered', 'attended')
        ORDER BY e.event_date ASC
        LIMIT 5
    ");
    $stmt->execute([$volunteer_id]);
    $upcoming_events = $stmt->fetchAll();

    // Get past events
    $stmt = $pdo->prepare("
        SELECT e.*, cat.category_name, cat.color, o.organization_name,
               er.registration_id, er.status, er.hours_earned,
               er.feedback, er.rating, er.certificate_issued
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE er.volunteer_id = ? 
        AND e.event_date < CURDATE()
        AND er.status IN ('attended', 'no-show')
        ORDER BY e.event_date DESC
        LIMIT 5
    ");
    $stmt->execute([$volunteer_id]);
    $past_events = $stmt->fetchAll();

    // Get volunteer statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT e.event_id) as total_events,
            SUM(CASE WHEN e.event_date >= CURDATE() THEN 1 ELSE 0 END) as upcoming_events,
            SUM(CASE WHEN e.event_date < CURDATE() AND er.status = 'attended' THEN 1 ELSE 0 END) as completed_events,
            COALESCE(SUM(er.hours_earned), 0) as total_hours,
            COALESCE(AVG(er.rating), 0) as avg_rating,
            COUNT(DISTINCT o.organization_id) as organizations_worked_with
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        WHERE er.volunteer_id = ? AND er.status = 'attended'
    ");
    $stmt->execute([$volunteer_id]);
    $stats = $stmt->fetch();

    // Get achievements/badges
    $stmt = $pdo->prepare("
        SELECT * FROM (
            SELECT 'First Event' as badge_name, 'fa-star' as icon, 'gold' as color, 
                   CASE WHEN COUNT(*) >= 1 THEN 'Earned' ELSE 'Locked' END as status
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '5 Events', 'fa-medal', 'silver',
                   CASE WHEN COUNT(*) >= 5 THEN 'Earned' ELSE 'Locked' END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '10 Events', 'fa-trophy', 'bronze',
                   CASE WHEN COUNT(*) >= 10 THEN 'Earned' ELSE 'Locked' END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '50 Hours', 'fa-clock', 'green',
                   CASE WHEN COALESCE(SUM(hours_earned), 0) >= 50 THEN 'Earned' ELSE 'Locked' END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '100 Hours', 'fa-hourglass', 'blue',
                   CASE WHEN COALESCE(SUM(hours_earned), 0) >= 100 THEN 'Earned' ELSE 'Locked' END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
        ) as badges
    ");
    $stmt->execute([$volunteer_id, $volunteer_id, $volunteer_id, $volunteer_id, $volunteer_id]);
    $badges = $stmt->fetchAll();

    // Get recommended events
    $stmt = $pdo->prepare("
        SELECT e.*, cat.category_name, cat.color, o.organization_name,
               (e.max_volunteers - e.current_volunteers) as spots_left,
               DATEDIFF(e.event_date, CURDATE()) as days_until
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE e.event_date >= CURDATE() 
        AND e.status = 'upcoming'
        AND e.event_id NOT IN (
            SELECT event_id FROM event_registrations WHERE volunteer_id = ?
        )
        AND (e.max_volunteers - e.current_volunteers) > 0
        ORDER BY e.event_date ASC
        LIMIT 3
    ");
    $stmt->execute([$volunteer_id]);
    $recommended_events = $stmt->fetchAll();

    // Get recent notifications
    $stmt = $pdo->prepare("
        SELECT * FROM notifications 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $notifications = $stmt->fetchAll();

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetch()['unread'];

} catch(PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred loading your dashboard.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Volunteer Dashboard - Volunteer Connect</title>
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
        
        /* Welcome Section */
        .welcome-section {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .welcome-text h1 {
            color: var(--primary);
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }
        
        .welcome-text p {
            color: #4a6b60;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .member-badge {
            background: var(--light-bg);
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
            color: var(--primary);
        }
        
        .quick-actions {
            display: flex;
            gap: 1rem;
        }
        
        .action-btn {
            padding: 0.8rem 1.5rem;
            border-radius: 40px;
            border: 2px solid var(--primary);
            background: transparent;
            color: var(--primary);
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
        
        .action-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .action-btn.primary {
            background: var(--primary);
            color: white;
        }
        
        .action-btn.primary:hover {
            background: #155a4a;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30,111,92,0.15);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 20px;
            background: var(--light-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: var(--primary);
        }
        
        .stat-details h3 {
            font-size: 2rem;
            color: var(--primary);
            line-height: 1.2;
        }
        
        .stat-details p {
            color: #4a6b60;
            font-size: 0.9rem;
        }
        
        /* Cards */
        .card {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            margin-bottom: 2rem;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .card-header h2 {
            color: var(--primary);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .view-all {
            color: var(--primary);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            transition: 0.2s;
        }
        
        .view-all:hover {
            text-decoration: underline;
        }
        
        /* Event Items */
        .event-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-radius: 24px;
            transition: 0.2s;
            margin-bottom: 0.5rem;
            border: 1px solid transparent;
        }
        
        .event-item:hover {
            background: var(--light-bg);
            border-color: var(--primary);
        }
        
        .event-date {
            min-width: 60px;
            text-align: center;
            padding: 0.5rem;
            background: var(--primary);
            color: white;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .event-date .day {
            font-size: 1.5rem;
            line-height: 1;
        }
        
        .event-date .month {
            font-size: 0.8rem;
            text-transform: uppercase;
        }
        
        .event-details {
            flex: 1;
        }
        
        .event-details h3 {
            color: #1a3a32;
            margin-bottom: 0.3rem;
            font-size: 1.1rem;
        }
        
        .event-meta {
            display: flex;
            gap: 1rem;
            color: #4a6b60;
            font-size: 0.9rem;
            flex-wrap: wrap;
        }
        
        .event-meta i {
            color: var(--primary);
            width: 16px;
            margin-right: 0.3rem;
        }
        
        .event-status {
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-upcoming { background: #fff3cd; color: #856404; }
        .status-attended { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .event-actions {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }
        
        .btn-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: 2px solid var(--primary);
            background: transparent;
            color: var(--primary);
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
        }
        
        .btn-icon:hover {
            background: var(--primary);
            color: white;
        }
        
        /* Badges Grid */
        .badges-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .badge-item {
            text-align: center;
            padding: 1rem;
            border-radius: 24px;
            background: var(--light-bg);
            opacity: 0.5;
            transition: 0.2s;
        }
        
        .badge-item.earned {
            opacity: 1;
            background: linear-gradient(135deg, #fff, var(--light-bg));
            box-shadow: 0 5px 15px rgba(30,111,92,0.1);
        }
        
        .badge-item i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }
        
        .badge-item .badge-name {
            font-weight: 600;
            color: #1a3a32;
            font-size: 0.9rem;
        }
        
        /* Notifications */
        .notification-item {
            padding: 1rem;
            border-radius: 24px;
            background: var(--light-bg);
            margin-bottom: 0.5rem;
            display: flex;
            gap: 1rem;
            align-items: start;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .notification-item:hover {
            transform: translateX(5px);
        }
        
        .notification-item.unread {
            background: white;
            border-left: 4px solid var(--primary);
        }
        
        .notification-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-title {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.3rem;
        }
        
        .notification-time {
            font-size: 0.8rem;
            color: #888;
        }
        
        /* Responsive Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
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
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .menu-toggle {
                display: block;
                font-size: 1.5rem;
                cursor: pointer;
                color: var(--primary);
            }
        }
        
        @media (max-width: 600px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .welcome-section {
                flex-direction: column;
                text-align: center;
            }
            
            .event-item {
                flex-direction: column;
            }
            
            .event-date {
                align-self: flex-start;
            }
            
            .badges-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        .menu-toggle {
            display: none;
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
                    
                </a>
            </div>
            <div class="user-menu" onclick="window.location.href='profile.php'">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
                </div>
                <span><?php echo htmlspecialchars($volunteer['full_name']); ?></span>
                <i class="fas fa-chevron-down"></i>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <!-- Profile Summary in Sidebar -->
        <div class="sidebar-profile">
            <div class="sidebar-profile-avatar">
                <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
            </div>
            <div class="sidebar-profile-name"><?php echo htmlspecialchars($volunteer['full_name']); ?></div>
            <div class="sidebar-profile-role">
                <?php 
                    $hours = $stats['total_hours'] ?? 0;
                    if ($hours >= 100) echo "Master Volunteer";
                    elseif ($hours >= 50) echo "Senior Volunteer";
                    elseif ($hours >= 25) echo "Junior Volunteer";
                    else echo "New Volunteer";
                ?>
            </div>
        </div>
        
        <ul class="sidebar-menu">
            <li>
                <a href="volunteer-dashboard.php" class="active">
                    <i class="fas fa-home"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="find-events.php">
                    <i class="fas fa-search"></i>
                    <span>Find Events</span>
                </a>
            </li>
            <li>
                <a href="my-events.php">
                    <i class="fas fa-calendar-check"></i>
                    <span>My Events</span>
                </a>
            </li>
            <li>
                <a href="hours-log.php">
                    <i class="fas fa-clock"></i>
                    <span>Hours Log</span>
                </a>
            </li>
            <li>
                <a href="achievements.php">
                    <i class="fas fa-trophy"></i>
                    <span>Achievements</span>
                </a>
            </li>
            
            <div class="sidebar-divider"></div>
            
            <li>
                <a href="profile.php">
                    <i class="fas fa-user"></i>
                    <span>My Profile</span>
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
                    <span style="margin-left: auto; background: var(--primary); color: white; padding: 0.2rem 0.5rem; border-radius: 40px; font-size: 0.7rem;">3</span>
                </a>
            </li>
            
            <div class="sidebar-divider"></div>
            
            <li>
                <a href="help.php">
                    <i class="fas fa-question-circle"></i>
                    <span>Help & Support</span>
                </a>
            </li>
            <li>
                <a href="logout.php" style="color: var(--danger);">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </li>
        </ul>
        
        <!-- Quick Stats in Sidebar -->
        <div style="padding: 1rem 2rem;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                <span style="color: #4a6b60;">Events</span>
                <span style="font-weight: 600; color: var(--primary);"><?php echo $stats['total_events'] ?? 0; ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                <span style="color: #4a6b60;">Hours</span>
                <span style="font-weight: 600; color: var(--primary);"><?php echo $stats['total_hours'] ?? 0; ?></span>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: #4a6b60;">Rating</span>
                <span style="font-weight: 600; color: var(--primary);"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?> ★</span>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="welcome-text">
                <h1>Welcome back, <?php echo htmlspecialchars($volunteer['full_name']); ?>! 👋</h1>
                <p>
                    <i class="fas fa-calendar-check"></i> Member since <?php echo date('F Y', strtotime($volunteer['member_since'])); ?>
                    <span class="member-badge">
                        <i class="fas fa-star"></i> 
                        <?php 
                            $hours = $stats['total_hours'] ?? 0;
                            if ($hours >= 100) echo "Master Volunteer";
                            elseif ($hours >= 50) echo "Senior Volunteer";
                            elseif ($hours >= 25) echo "Junior Volunteer";
                            else echo "New Volunteer";
                        ?>
                    </span>
                </p>
            </div>
            <div class="quick-actions">
                <a href="find-events.php" class="action-btn primary">
                    <i class="fas fa-search"></i> Find Events
                </a>
                <a href="track-hours.php" class="action-btn">
                    <i class="fas fa-clock"></i> Track Hours
                </a>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_events'] ?? 0; ?></h3>
                    <p>Total Events</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_hours'] ?? 0; ?></h3>
                    <p>Hours Volunteered</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['organizations_worked_with'] ?? 0; ?></h3>
                    <p>Organizations</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-star"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></h3>
                    <p>Average Rating</p>
                </div>
            </div>
        </div>

        <!-- Dashboard Grid -->
        <div class="dashboard-grid">
            <!-- Left Column -->
            <div>
                <!-- Upcoming Events -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-calendar-alt"></i> Upcoming Events</h2>
                        <a href="my-events.php?filter=upcoming" class="view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <?php if (empty($upcoming_events)): ?>
                        <div style="text-align: center; padding: 2rem; color: #4a6b60;">
                            <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                            <p>You haven't registered for any upcoming events yet.</p>
                            <a href="find-events.php" class="action-btn primary" style="display: inline-block; margin-top: 1rem;">
                                Find Events
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcoming_events as $event): ?>
                            <div class="event-item">
                                <div class="event-date">
                                    <div class="day"><?php echo date('d', strtotime($event['event_date'])); ?></div>
                                    <div class="month"><?php echo date('M', strtotime($event['event_date'])); ?></div>
                                </div>
                                <div class="event-details">
                                    <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                                    <div class="event-meta">
                                        <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($event['organization_name']); ?></span>
                                        <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($event['city'] ?: $event['location']); ?></span>
                                        <span><i class="fas fa-clock"></i> <?php echo date('g:i A', strtotime($event['start_time'])); ?></span>
                                    </div>
                                </div>
                                <div class="event-actions">
                                    <span class="event-status status-upcoming">
                                        <?php echo $event['days_until'] == 0 ? 'Today' : ($event['days_until'] == 1 ? 'Tomorrow' : $event['days_until'] . ' days'); ?>
                                    </span>
                                    <a href="event-details.php?id=<?php echo $event['event_id']; ?>" class="btn-icon">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Past Events -->
                <div class="