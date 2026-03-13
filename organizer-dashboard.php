<?php
// organizer-dashboard.php - Organizer/NGO dashboard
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
$stats = [];
$upcoming_events = [];
$past_events = [];
$recent_volunteers = [];
$pending_approvals = [];
$notifications = [];
$unread_count = 0;
$success_message = '';
$error_message = '';

try {
    // Get organizer details
    $stmt = $pdo->prepare("
        SELECT o.*, u.email, u.profile_picture, u.created_at as member_since, u.last_login
        FROM organizers o
        JOIN users u ON o.user_id = u.user_id
        WHERE o.organizer_id = ?
    ");
    $stmt->execute([$organizer_id]);
    $organizer_data = $stmt->fetch();
    
    if ($organizer_data) {
        $organizer = $organizer_data;
    } else {
        $organizer = [
            'organization_name' => 'Organization',
            'email' => '',
            'phone' => '',
            'city' => '',
            'country' => 'India',
            'profile_picture' => 'default-avatar.png',
            'member_since' => date('Y-m-d H:i:s'),
            'verified' => 0
        ];
    }

    // Get organizer statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT e.event_id) as total_events,
            COUNT(DISTINCT CASE WHEN e.event_date >= CURDATE() AND e.status != 'cancelled' THEN e.event_id END) as upcoming_events,
            COUNT(DISTINCT CASE WHEN e.event_date < CURDATE() AND e.status = 'completed' THEN e.event_id END) as completed_events,
            COUNT(DISTINCT er.volunteer_id) as total_volunteers,
            COUNT(DISTINCT CASE WHEN er.status = 'attended' THEN er.volunteer_id END) as active_volunteers,
            COALESCE(SUM(er.hours_earned), 0) as total_hours_contributed,
            COALESCE(AVG(r.rating), 0) as avg_rating,
            COUNT(DISTINCT CASE WHEN er.status = 'pending' THEN er.registration_id END) as pending_approvals
        FROM organizers o
        LEFT JOIN events e ON o.organizer_id = e.organizer_id
        LEFT JOIN event_registrations er ON e.event_id = er.event_id
        LEFT JOIN reviews r ON e.event_id = r.event_id
        WHERE o.organizer_id = ?
    ");
    $stmt->execute([$organizer_id]);
    $stats_data = $stmt->fetch();
    
    if ($stats_data) {
        $stats = $stats_data;
    } else {
        $stats = [
            'total_events' => 0,
            'upcoming_events' => 0,
            'completed_events' => 0,
            'total_volunteers' => 0,
            'active_volunteers' => 0,
            'total_hours_contributed' => 0,
            'avg_rating' => 0,
            'pending_approvals' => 0
        ];
    }

    // Get upcoming events (next 5)
    $stmt = $pdo->prepare("
        SELECT e.*, 
               cat.category_name,
               cat.color as category_color,
               COUNT(er.registration_id) as registered_count,
               (e.max_volunteers - COUNT(er.registration_id)) as spots_left,
               DATEDIFF(e.event_date, CURDATE()) as days_until
        FROM events e
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        LEFT JOIN event_registrations er ON e.event_id = er.event_id AND er.status IN ('registered', 'attended')
        WHERE e.organizer_id = ? AND e.event_date >= CURDATE() AND e.status != 'cancelled'
        GROUP BY e.event_id
        ORDER BY e.event_date ASC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $upcoming_data = $stmt->fetchAll();
    
    if ($upcoming_data) {
        $upcoming_events = $upcoming_data;
    }

    // Get past events (last 5)
    $stmt = $pdo->prepare("
        SELECT e.*, 
               cat.category_name,
               cat.color as category_color,
               COUNT(DISTINCT er.volunteer_id) as volunteer_count,
               COALESCE(AVG(r.rating), 0) as event_rating,
               SUM(er.hours_earned) as total_hours
        FROM events e
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        LEFT JOIN event_registrations er ON e.event_id = er.event_id AND er.status = 'attended'
        LEFT JOIN reviews r ON e.event_id = r.event_id
        WHERE e.organizer_id = ? AND (e.event_date < CURDATE() OR e.status = 'completed')
        GROUP BY e.event_id
        ORDER BY e.event_date DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $past_data = $stmt->fetchAll();
    
    if ($past_data) {
        $past_events = $past_data;
    }

    // Get recent volunteers (last 10 registrations)
    $stmt = $pdo->prepare("
        SELECT 
            v.volunteer_id,
            v.full_name,
            v.phone,
            v.city,
            v.skills,
            v.total_hours,
            v.rating as volunteer_rating,
            e.title as event_title,
            e.event_date,
            er.registration_date,
            er.status as registration_status,
            er.hours_earned,
            CASE 
                WHEN v.volunteer_id IN (
                    SELECT volunteer_id FROM event_registrations 
                    WHERE event_id IN (SELECT event_id FROM events WHERE organizer_id = ?)
                    GROUP BY volunteer_id HAVING COUNT(*) >= 3
                ) THEN 'regular'
                ELSE 'new'
            END as volunteer_type
        FROM event_registrations er
        JOIN volunteers v ON er.volunteer_id = v.volunteer_id
        JOIN events e ON er.event_id = e.event_id
        WHERE e.organizer_id = ?
        ORDER BY er.registration_date DESC
        LIMIT 10
    ");
    $stmt->execute([$organizer_id, $organizer_id]);
    $recent_data = $stmt->fetchAll();
    
    if ($recent_data) {
        $recent_volunteers = $recent_data;
    }

    // Get pending approvals (hours awaiting verification)
    $stmt = $pdo->prepare("
        SELECT 
            vh.hour_id,
            vh.hours_logged,
            vh.date_logged,
            vh.description,
            v.full_name,
            v.volunteer_id,
            e.title as event_title,
            e.event_id,
            e.event_date
        FROM volunteer_hours vh
        JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
        JOIN events e ON vh.event_id = e.event_id
        WHERE e.organizer_id = ? AND vh.status = 'pending'
        ORDER BY vh.created_at ASC
        LIMIT 10
    ");
    $stmt->execute([$organizer_id]);
    $pending_data = $stmt->fetchAll();
    
    if ($pending_data) {
        $pending_approvals = $pending_data;
    }

    // Get recent notifications
    $stmt = $pdo->prepare("
        SELECT * FROM notifications 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $notification_data = $stmt->fetchAll();
    
    if ($notification_data) {
        $notifications = $notification_data;
    }

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_data = $stmt->fetch();
    
    if ($unread_data) {
        $unread_count = $unread_data['unread'];
    }

    // Get category distribution for events
    $stmt = $pdo->prepare("
        SELECT 
            cat.category_name,
            cat.color,
            cat.icon,
            COUNT(e.event_id) as event_count
        FROM events e
        JOIN categories cat ON e.category_id = cat.category_id
        WHERE e.organizer_id = ?
        GROUP BY cat.category_id
        ORDER BY event_count DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $category_stats = $stmt->fetchAll();

    // Get monthly event data for chart
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(event_date, '%Y-%m') as month,
            DATE_FORMAT(event_date, '%b %Y') as month_name,
            COUNT(*) as event_count,
            SUM(max_volunteers) as total_capacity,
            SUM(current_volunteers) as total_registered
        FROM events
        WHERE organizer_id = ? AND event_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(event_date, '%Y-%m')
        ORDER BY month ASC
    ");
    $stmt->execute([$organizer_id]);
    $monthly_data = $stmt->fetchAll();

    // Get top volunteers by hours
    $stmt = $pdo->prepare("
        SELECT 
            v.volunteer_id,
            v.full_name,
            v.total_hours,
            v.rating,
            COUNT(er.registration_id) as events_attended,
            MAX(er.hours_earned) as max_hours_event
        FROM volunteers v
        JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
        JOIN events e ON er.event_id = e.event_id
        WHERE e.organizer_id = ? AND er.status = 'attended'
        GROUP BY v.volunteer_id
        ORDER BY v.total_hours DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $top_volunteers = $stmt->fetchAll();

} catch(PDOException $e) {
    error_log("Organizer dashboard error: " . $e->getMessage());
    $error_message = "An error occurred loading your dashboard.";
    
    // Ensure variables are defined even on error
    $organizer = $organizer ?? ['organization_name' => 'Organization'];
    $stats = $stats ?? [];
    $upcoming_events = $upcoming_events ?? [];
    $past_events = $past_events ?? [];
    $recent_volunteers = $recent_volunteers ?? [];
    $pending_approvals = $pending_approvals ?? [];
    $notifications = $notifications ?? [];
    $category_stats = $category_stats ?? [];
    $monthly_data = $monthly_data ?? [];
    $top_volunteers = $top_volunteers ?? [];
    $unread_count = $unread_count ?? 0;
}

// Calculate verification status
$verification_status = $organizer['verified'] ? 'Verified' : 'Pending Verification';
$verification_color = $organizer['verified'] ? 'var(--success)' : 'var(--warning)';

// Get member since year
$member_year = date('Y', strtotime($organizer['member_since'] ?? 'now'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organizer Dashboard - Volunteer Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        .verification-badge {
            background: <?php echo $verification_color; ?>;
            color: white;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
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
        
        /* Chart Container */
        .chart-container {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .chart-title {
            color: var(--primary);
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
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
        
        .event-stats {
            display: flex;
            gap: 1rem;
            margin-top: 0.5rem;
        }
        
        .stat-tag {
            background: var(--light-bg);
            padding: 0.2rem 0.8rem;
            border-radius: 40px;
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        .stat-tag i {
            margin-right: 0.3rem;
        }
        
        .progress-bar {
            height: 6px;
            background: var(--light-bg);
            border-radius: 40px;
            overflow: hidden;
            margin-top: 0.5rem;
        }
        
        .progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 40px;
        }
        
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
        
        /* Volunteer Items */
        .volunteer-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-radius: 24px;
            transition: 0.2s;
            margin-bottom: 0.5rem;
            align-items: center;
        }
        
        .volunteer-item:hover {
            background: var(--light-bg);
        }
        
        .volunteer-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .volunteer-info {
            flex: 1;
        }
        
        .volunteer-name {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .volunteer-meta {
            font-size: 0.9rem;
            color: #4a6b60;
            display: flex;
            gap: 1rem;
        }
        
        .volunteer-badge {
            background: var(--secondary);
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 40px;
            font-size: 0.7rem;
        }
        
        /* Pending Items */
        .pending-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-radius: 24px;
            background: #fff3cd;
            margin-bottom: 0.5rem;
            align-items: center;
        }
        
        .pending-item .info {
            flex: 1;
        }
        
        .pending-item .hours {
            font-weight: 600;
            color: var(--primary);
        }
        
        .pending-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .approve-btn {
            background: var(--success);
            color: white;
            border: none;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .approve-btn:hover {
            transform: scale(1.1);
        }
        
        .reject-btn {
            background: var(--danger);
            color: white;
            border: none;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .reject-btn:hover {
            transform: scale(1.1);
        }
        
        /* Rating Stars */
        .rating-stars {
            color: gold;
        }
        
        /* Category Tags */
        .category-tags {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .category-tag {
            padding: 0.5rem 1rem;
            background: var(--light-bg);
            border-radius: 40px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.3rem;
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
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 600px) {
            .main-content {
                padding: 1rem;
            }
            
            .welcome-section {
                flex-direction: column;
                text-align: center;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .event-item {
                flex-direction: column;
            }
            
            .event-date {
                align-self: flex-start;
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
        
        /* Empty States */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #4a6b60;
        }
        
        .empty-state i {
            font-size: 3rem;
            color: var(--primary);
            margin-bottom: 1rem;
            opacity: 0.5;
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
                <a href="organizer-dashboard.php" class="active">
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
                <a href="create-event.php">
                    <i class="fas fa-plus-circle"></i>
                    <span>Create Event</span>
                </a>
            </li>
            <li>
                <a href="volunteers-list.php">
                    <i class="fas fa-users"></i>
                    <span>Volunteers</span>
                    <?php if ($stats['pending_approvals'] > 0): ?>
                        <span style="margin-left: auto; background: var(--warning); color: white; padding: 0.2rem 0.5rem; border-radius: 40px; font-size: 0.7rem;">
                            <?php echo $stats['pending_approvals']; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
            <li>
                <a href="approvals.php">
                    <i class="fas fa-clock"></i>
                    <span>Pending Approvals</span>
                    <?php if ($stats['pending_approvals'] > 0): ?>
                        <span style="margin-left: auto; background: var(--warning); color: white; padding: 0.2rem 0.5rem; border-radius: 40px; font-size: 0.7rem;">
                            <?php echo $stats['pending_approvals']; ?>
                        </span>
                    <?php endif; ?>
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
        <!-- Alerts -->
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="welcome-text">
                <h1>Welcome back, <?php echo htmlspecialchars($organizer['organization_name']); ?>! 👋</h1>
                <p>
                    <i class="fas fa-calendar-check"></i> Member since <?php echo $member_year; ?>
                    <span class="verification-badge">
                        <i class="fas fa-<?php echo $organizer['verified'] ? 'check-circle' : 'clock'; ?>"></i>
                        <?php echo $verification_status; ?>
                    </span>
                </p>
            </div>
            <div class="quick-actions">
                <a href="create-event.php" class="action-btn primary">
                    <i class="fas fa-plus"></i> Create Event
                </a>
                <a href="manage-events.php" class="action-btn">
                    <i class="fas fa-calendar-alt"></i> Manage Events
                </a>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_events'] ?? 0; ?></h3>
                    <p>Total Events</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_volunteers'] ?? 0; ?></h3>
                    <p>Total Volunteers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_hours_contributed'] ?? 0; ?></h3>
                    <p>Hours Contributed</p>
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

        <!-- Chart Section -->
        <?php if (!empty($monthly_data)): ?>
        <div class="chart-container">
            <div class="chart-header">
                <div class="chart-title">
                    <i class="fas fa-chart-line"></i>
                    Event Activity - Last 6 Months
                </div>
            </div>
            <canvas id="eventChart" style="width: 100%; height: 300px;"></canvas>
        </div>
        <?php endif; ?>

        <!-- Dashboard Grid -->
        <div class="dashboard-grid">
            <!-- Left Column -->
            <div>
                <!-- Upcoming Events -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-calendar-alt"></i> Upcoming Events</h2>
                        <a href="manage-events.php?filter=upcoming" class="view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <?php if (empty($upcoming_events)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-times"></i>
                            <p>No upcoming events</p>
                            <a href="create-event.php" style="color: var(--primary);">Create your first event</a>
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
                                        <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($event['city'] ?: $event['location']); ?></span>
                                        <span><i class="fas fa-clock"></i> <?php echo date('g:i A', strtotime($event['start_time'])); ?></span>
                                        <?php if ($event['category_name']): ?>
                                            <span><i class="fas fa-tag"></i> <?php echo $event['category_name']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="event-stats">
                                        <span class="stat-tag">
                                            <i class="fas fa-users"></i> <?php echo $event['registered_count']; ?>/<?php echo $event['max_volunteers']; ?>
                                        </span>
                                        <?php if ($event['spots_left'] > 0): ?>
                                            <span class="stat-tag" style="color: var(--success);">
                                                <i class="fas fa-chair"></i> <?php echo $event['spots_left']; ?> spots left
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($event['days_until'] <= 3): ?>
                                            <span class="stat-tag" style="background: var(--warning); color: white;">
                                                <i class="fas fa-exclamation-triangle"></i> <?php echo $event['days_until']; ?> days left
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo ($event['registered_count'] / $event['max_volunteers']) * 100; ?>%;"></div>
                                    </div>
                                </div>
                                <div class="event-actions">
                                    <a href="edit-event.php?id=<?php echo $event['event_id']; ?>" class="btn-icon" title="Edit Event">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="view-event.php?id=<?php echo $event['event_id']; ?>" class="btn-icon" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Past Events -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Recent Events</h2>
                        <a href="manage-events.php?filter=past" class="view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <?php if (empty($past_events)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-check"></i>
                            <p>No past events yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($past_events as $event): ?>
                            <div class="event-item">
                                <div class="event-date" style="background: #4a6b60;">
                                    <div class="day"><?php echo date('d', strtotime($event['event_date'])); ?></div>
                                    <div class="month"><?php echo date('M', strtotime($event['event_date'])); ?></div>
                                </div>
                                <div class="event-details">
                                    <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                                    <div class="event-meta">
                                        <span><i class="fas fa-users"></i> <?php echo $event['volunteer_count']; ?> volunteers</span>
                                        <span><i class="fas fa-clock"></i> <?php echo $event['total_hours']; ?> hours</span>
                                        <span class="rating-stars">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star<?php echo $i <= round($event['event_rating']) ? '' : '-o'; ?>"></i>
                                            <?php endfor; ?>
                                            (<?php echo number_format($event['event_rating'], 1); ?>)
                                        </span>
                                    </div>
                                </div>
                                <div class="event-actions">
                                    <a href="event-report.php?id=<?php echo $event['event_id']; ?>" class="btn-icon" title="View Report">
                                        <i class="fas fa-chart-bar"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column -->
            <div>
                <!-- Pending Approvals -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-clock"></i> Pending Approvals</h2>
                        <a href="approvals.php" class="view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <?php if (empty($pending_approvals)): ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle" style="color: var(--success);"></i>
                            <p>No pending approvals</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($pending_approvals as $pending): ?>
                            <div class="pending-item">
                                <i class="fas fa-user-clock" style="color: var(--warning);"></i>
                                <div class="info">
                                    <strong><?php echo htmlspecialchars($pending['full_name']); ?></strong>
                                    <div style="font-size: 0.9rem;">
                                        <?php echo htmlspecialchars($pending['event_title']); ?> - 
                                        <span class="hours"><?php echo $pending['hours_logged']; ?> hrs</span>
                                    </div>
                                    <div style="font-size: 0.8rem; color: #4a6b60;">
                                        <?php echo date('M d, Y', strtotime($pending['date_logged'])); ?>
                                    </div>
                                </div>
                                <div class="pending-actions">
                                    <button class="approve-btn" onclick="approveHours(<?php echo $pending['hour_id']; ?>)" title="Approve">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <button class="reject-btn" onclick="rejectHours(<?php echo $pending['hour_id']; ?>)" title="Reject">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Recent Volunteers -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-users"></i> Recent Volunteers</h2>
                        <a href="volunteers-list.php" class="view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <?php if (empty($recent_volunteers)): ?>
                        <div class="empty-state">
                            <i class="fas fa-users-slash"></i>
                            <p>No volunteers yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recent_volunteers as $volunteer): ?>
                            <div class="volunteer-item">
                                <div class="volunteer-avatar">
                                    <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
                                </div>
                                <div class="volunteer-info">
                                    <div class="volunteer-name">
                                        <?php echo htmlspecialchars($volunteer['full_name']); ?>
                                        <?php if ($volunteer['volunteer_type'] == 'regular'): ?>
                                            <span class="volunteer-badge">Regular</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="volunteer-meta">
                                        <span><i class="fas fa-clock"></i> <?php echo $volunteer['total_hours']; ?> hrs</span>
                                        <span><i class="fas fa-star" style="color: gold;"></i> <?php echo number_format($volunteer['volunteer_rating'], 1); ?></span>
                                        <span><i class="fas fa-calendar"></i> <?php echo date('M d', strtotime($volunteer['registration_date'])); ?></span>
                                    </div>
                                </div>
                                <a href="volunteer-profile.php?id=<?php echo $volunteer['volunteer_id']; ?>" class="btn-icon" style="width: 32px; height: 32px;">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Top Volunteers -->
                <?php if (!empty($top_volunteers)): ?>
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-trophy"></i> Top Volunteers</h2>
                    </div>
                    
                    <?php foreach ($top_volunteers as $index => $volunteer): ?>
                        <div class="volunteer-item">
                            <div style="width: 30px; text-align: center; font-weight: 600; color: <?php 
                                if ($index == 0) echo 'gold';
                                elseif ($index == 1) echo 'silver';
                                elseif ($index == 2) echo '#cd7f32';
                                else echo '#4a6b60';
                            ?>;">
                                #<?php echo $index + 1; ?>
                            </div>
                            <div class="volunteer-avatar" style="width: 40px; height: 40px; font-size: 1rem;">
                                <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
                            </div>
                            <div class="volunteer-info">
                                <div class="volunteer-name"><?php echo htmlspecialchars($volunteer['full_name']); ?></div>
                                <div class="volunteer-meta">
                                    <span><i class="fas fa-clock"></i> <?php echo $volunteer['total_hours']; ?> hrs</span>
                                    <span><i class="fas fa-calendar-check"></i> <?php echo $volunteer['events_attended']; ?> events</span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Category Distribution -->
                <?php if (!empty($category_stats)): ?>
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-chart-pie"></i> Event Categories</h2>
                    </div>
                    
                    <div class="category-tags">
                        <?php foreach ($category_stats as $category): ?>
                            <span class="category-tag">
                                <i class="fas <?php echo $category['icon'] ?? 'fa-tag'; ?>" style="color: <?php echo $category['color'] ?? 'var(--primary)'; ?>;"></i>
                                <?php echo $category['category_name']; ?> (<?php echo $category['event_count']; ?>)
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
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

        // Chart initialization
        <?php if (!empty($monthly_data)): ?>
        const ctx = document.getElementById('eventChart').getContext('2d');
        
        const months = <?php echo json_encode(array_column($monthly_data, 'month_name')); ?>;
        const events = <?php echo json_encode(array_column($monthly_data, 'event_count')); ?>;
        const capacity = <?php echo json_encode(array_column($monthly_data, 'total_capacity')); ?>;
        const registered = <?php echo json_encode(array_column($monthly_data, 'total_registered')); ?>;

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: months,
                datasets: [{
                    label: 'Events',
                    data: events,
                    borderColor: '#1e6f5c',
                    backgroundColor: 'rgba(30, 111, 92, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Registered Volunteers',
                    data: registered,
                    borderColor: '#e8aa42',
                    backgroundColor: 'rgba(232, 170, 66, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Number of Events'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Volunteers'
                        },
                        grid: {
                            drawOnChartArea: false
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // Approval functions
        function approveHours(hourId) {
            if (confirm('Approve these volunteer hours?')) {
                window.location.href = 'approve-hours.php?id=' + hourId;
            }
        }

        function rejectHours(hourId) {
            if (confirm('Reject these volunteer hours?')) {
                window.location.href = 'reject-hours.php?id=' + hourId;
            }
        }

        // Auto-refresh pending approvals (every 30 seconds)
        // setInterval(function() {
        //     location.reload();
        // }, 30000);
    </script>
</body>
</html>