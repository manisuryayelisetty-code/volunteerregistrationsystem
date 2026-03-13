<?php
// my-events.php - View and manage volunteer's events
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

// Get filter from URL
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'upcoming';

try {
    // Get volunteer details
    $stmt = $pdo->prepare("
        SELECT v.*, u.email, u.profile_picture
        FROM volunteers v
        JOIN users u ON v.user_id = u.user_id
        WHERE v.volunteer_id = ?
    ");
    $stmt->execute([$volunteer_id]);
    $volunteer = $stmt->fetch();

    // Get statistics for the volunteer
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(CASE WHEN e.event_date >= CURDATE() AND er.status IN ('registered', 'attended') THEN 1 END) as upcoming_count,
            COUNT(CASE WHEN e.event_date < CURDATE() AND er.status = 'attended' THEN 1 END) as completed_count,
            COUNT(CASE WHEN er.status = 'cancelled' THEN 1 END) as cancelled_count,
            COALESCE(SUM(CASE WHEN er.status = 'attended' THEN er.hours_earned ELSE 0 END), 0) as total_hours,
            COUNT(DISTINCT e.organizer_id) as unique_organizations
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        WHERE er.volunteer_id = ?
    ");
    $stmt->execute([$volunteer_id]);
    $stats = $stmt->fetch();

    // Build query based on filter
    $where_conditions = ["er.volunteer_id = ?"];
    $params = [$volunteer_id];

    switch ($filter) {
        case 'upcoming':
            $where_conditions[] = "e.event_date >= CURDATE()";
            $where_conditions[] = "er.status IN ('registered', 'attended')";
            break;
        case 'completed':
            $where_conditions[] = "e.event_date < CURDATE()";
            $where_conditions[] = "er.status = 'attended'";
            break;
        case 'cancelled':
            $where_conditions[] = "er.status = 'cancelled'";
            break;
        case 'pending':
            $where_conditions[] = "er.status = 'pending'";
            break;
        default:
            $where_conditions[] = "e.event_date >= CURDATE()";
            $where_conditions[] = "er.status IN ('registered', 'attended')";
    }

    $where_clause = implode(" AND ", $where_conditions);

    // Get events with registration details
    $sql = "
        SELECT 
            e.*,
            cat.category_name,
            cat.color as category_color,
            cat.icon as category_icon,
            o.organization_name,
            o.phone as organizer_phone,
            o.email as organizer_email,
            o.address as organizer_address,
            er.registration_id,
            er.registration_date,
            er.status as registration_status,
            er.hours_earned,
            er.feedback,
            er.rating,
            er.certificate_issued,
            er.certificate_url,
            er.checked_in,
            er.checked_in_at,
            DATEDIFF(e.event_date, CURDATE()) as days_until,
            CASE 
                WHEN e.event_date < CURDATE() THEN 'past'
                WHEN e.event_date = CURDATE() THEN 'today'
                ELSE 'upcoming'
            END as date_status,
            (e.max_volunteers - e.current_volunteers) as spots_left,
            TIMEDIFF(e.start_time, CURTIME()) as time_until_start
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE $where_clause
        ORDER BY 
            CASE 
                WHEN e.event_date < CURDATE() THEN e.event_date 
                ELSE e.event_date 
            END DESC,
            e.start_time ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();

    // Group events by month for better organization
    $grouped_events = [];
    foreach ($events as $event) {
        $month_year = date('F Y', strtotime($event['event_date']));
        if (!isset($grouped_events[$month_year])) {
            $grouped_events[$month_year] = [];
        }
        $grouped_events[$month_year][] = $event;
    }

    // Get certificates for completed events
    if ($filter == 'completed') {
        $stmt = $pdo->prepare("
            SELECT c.*, e.title, e.event_date
            FROM certificates c
            JOIN events e ON c.event_id = e.event_id
            WHERE c.volunteer_id = ?
            ORDER BY c.issue_date DESC
        ");
        $stmt->execute([$volunteer_id]);
        $certificates = $stmt->fetchAll();
    }

    // Get upcoming deadlines for registered events
    $stmt = $pdo->prepare("
        SELECT e.event_id, e.title, e.deadline_date,
               DATEDIFF(e.deadline_date, CURDATE()) as days_left
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        WHERE er.volunteer_id = ?
        AND e.deadline_date IS NOT NULL
        AND e.deadline_date >= CURDATE()
        AND er.status = 'registered'
        ORDER BY e.deadline_date ASC
        LIMIT 3
    ");
    $stmt->execute([$volunteer_id]);
    $deadlines = $stmt->fetchAll();

    // Get calendar data for the next 30 days
    $stmt = $pdo->prepare("
        SELECT e.event_id, e.title, e.event_date, e.start_time, e.end_time,
               o.organization_name, cat.color
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE er.volunteer_id = ?
        AND e.event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        AND er.status = 'registered'
        ORDER BY e.event_date ASC, e.start_time ASC
    ");
    $stmt->execute([$volunteer_id]);
    $calendar_events = $stmt->fetchAll();

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetch()['unread'];

} catch(PDOException $e) {
    error_log("My events error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred loading your events.";
    $events = [];
    $grouped_events = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Events - Volunteer Connect</title>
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
        
        /* Page Header */
        .page-header {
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
        
        .page-header h1 {
            color: var(--primary);
            font-size: 2rem;
            margin-bottom: 0.3rem;
        }
        
        .page-header p {
            color: #4a6b60;
        }
        
        .header-actions {
            display: flex;
            gap: 1rem;
        }
        
        .btn {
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
        
        /* Stats Cards */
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
        
        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            background: white;
            padding: 1rem;
            border-radius: 60px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .filter-tab {
            padding: 0.8rem 1.5rem;
            border-radius: 40px;
            border: none;
            background: transparent;
            color: #4a6b60;
            font-weight: 500;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .filter-tab:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .filter-tab.active {
            background: var(--primary);
            color: white;
        }
        
        .filter-tab i {
            font-size: 0.9rem;
        }
        
        /* Month Group */
        .month-group {
            margin-bottom: 2rem;
        }
        
        .month-title {
            font-size: 1.3rem;
            color: var(--primary);
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid rgba(30,111,92,0.2);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        /* Event Cards */
        .events-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .event-card {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }
        
        .event-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(30,111,92,0.15);
            border-color: var(--primary);
        }
        
        .event-card.today {
            border-left: 6px solid var(--warning);
        }
        
        .event-card.completed {
            opacity: 0.9;
        }
        
        .event-card.cancelled {
            opacity: 0.7;
            background: #f8f9fa;
        }
        
        .event-status-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        
        .status-registered { background: #e3f2fd; color: #0d47a1; }
        .status-attended { background: #e8f5e9; color: #1b5e20; }
        .status-cancelled { background: #ffebee; color: #b71c1c; }
        .status-pending { background: #fff3e0; color: #e65100; }
        
        .event-header {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        
        .event-date-large {
            min-width: 100px;
            text-align: center;
            padding: 1rem;
            background: var(--primary);
            color: white;
            border-radius: 24px;
        }
        
        .event-date-large .day {
            font-size: 2.5rem;
            font-weight: 700;
            line-height: 1;
        }
        
        .event-date-large .month {
            font-size: 1.2rem;
            text-transform: uppercase;
        }
        
        .event-date-large .year {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .event-title-section {
            flex: 1;
        }
        
        .event-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.3rem;
        }
        
        .event-organization {
            color: var(--primary);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .event-category {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.3rem 1rem;
            background: var(--light-bg);
            border-radius: 40px;
            font-size: 0.9rem;
            color: var(--primary);
        }
        
        .event-details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1.5rem 0;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: 24px;
        }
        
        .event-detail-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #4a6b60;
        }
        
        .event-detail-item i {
            width: 20px;
            color: var(--primary);
        }
        
        .event-detail-item strong {
            color: #1a3a32;
            margin-right: 0.3rem;
        }
        
        .event-actions {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px solid var(--light-bg);
        }
        
        .action-btn {
            padding: 0.6rem 1.2rem;
            border-radius: 40px;
            border: 2px solid var(--primary);
            background: transparent;
            color: var(--primary);
            font-weight: 500;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }
        
        .action-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .action-btn.danger {
            border-color: var(--danger);
            color: var(--danger);
        }
        
        .action-btn.danger:hover {
            background: var(--danger);
            color: white;
        }
        
        .action-btn.success {
            border-color: var(--success);
            color: var(--success);
        }
        
        .action-btn.success:hover {
            background: var(--success);
            color: white;
        }
        
        /* Certificate Badge */
        .certificate-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.3rem 1rem;
            background: var(--success);
            color: white;
            border-radius: 40px;
            font-size: 0.8rem;
            text-decoration: none;
        }
        
        /* Feedback Section */
        .feedback-section {
            margin-top: 1rem;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: 24px;
        }
        
        .rating-stars {
            color: gold;
            margin-bottom: 0.5rem;
        }
        
        .feedback-text {
            color: #4a6b60;
            font-style: italic;
        }
        
        /* Mini Calendar */
        .mini-calendar {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .calendar-title {
            color: var(--primary);
            font-weight: 600;
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 0.5rem;
            text-align: center;
        }
        
        .calendar-day-header {
            font-weight: 600;
            color: #4a6b60;
            font-size: 0.8rem;
            padding: 0.5rem;
        }
        
        .calendar-day {
            padding: 0.5rem;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
            font-size: 0.9rem;
        }
        
        .calendar-day:hover {
            background: var(--light-bg);
        }
        
        .calendar-day.has-event {
            background: var(--primary);
            color: white;
            font-weight: 600;
        }
        
        .calendar-day.today {
            border: 2px solid var(--secondary);
        }
        
        /* Deadlines List */
        .deadlines-list {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .deadline-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: #fff3cd;
            border-radius: 24px;
            margin-bottom: 0.5rem;
            color: #856404;
        }
        
        .deadline-item i {
            color: var(--warning);
        }
        
        .deadline-item.urgent {
            background: #f8d7da;
            color: #721c24;
        }
        
        .deadline-item.urgent i {
            color: var(--danger);
        }
        
        /* No Results */
        .no-results {
            text-align: center;
            padding: 4rem;
            background: white;
            border-radius: 48px;
            color: #4a6b60;
        }
        
        .no-results i {
            font-size: 4rem;
            color: var(--primary);
            margin-bottom: 1rem;
            opacity: 0.5;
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
        }
        
        @media (max-width: 600px) {
            .main-content {
                padding: 1rem;
            }
            
            .page-header {
                flex-direction: column;
                text-align: center;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .event-header {
                flex-direction: column;
            }
            
            .event-date-large {
                align-self: flex-start;
            }
            
            .event-actions {
                flex-direction: column;
            }
            
            .action-btn {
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
        <div class="sidebar-profile">
            <div class="sidebar-profile-avatar">
                <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
            </div>
            <div class="sidebar-profile-name"><?php echo htmlspecialchars($volunteer['full_name']); ?></div>
            <div class="sidebar-profile-role">Volunteer</div>
        </div>
        
        <ul class="sidebar-menu">
            <li>
                <a href="volunteer-dashboard.php">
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
                <a href="my-events.php" class="active">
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
            <div>
                <h1>My Events</h1>
                <p>Track and manage all your volunteer activities</p>
            </div>
            <div class="header-actions">
                <a href="find-events.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Find New Events
                </a>
                <a href="export-events.php" class="btn">
                    <i class="fas fa-download"></i> Export
                </a>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['upcoming_count'] ?? 0; ?></h3>
                    <p>Upcoming Events</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['completed_count'] ?? 0; ?></h3>
                    <p>Completed Events</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['total_hours'] ?? 0; ?></h3>
                    <p>Total Hours</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-details">
                    <h3><?php echo $stats['unique_organizations'] ?? 0; ?></h3>
                    <p>Organizations</p>
                </div>
            </div>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="?filter=upcoming" class="filter-tab <?php echo $filter == 'upcoming' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i> Upcoming
            </a>
            <a href="?filter=completed" class="filter-tab <?php echo $filter == 'completed' ? 'active' : ''; ?>">
                <i class="fas fa-check-circle"></i> Completed
            </a>
            <a href="?filter=cancelled" class="filter-tab <?php echo $filter == 'cancelled' ? 'active' : ''; ?>">
                <i class="fas fa-times-circle"></i> Cancelled
            </a>
            <a href="?filter=pending" class="filter-tab <?php echo $filter == 'pending' ? 'active' : ''; ?>">
                <i class="fas fa-hourglass-half"></i> Pending
            </a>
        </div>

        <!-- Mini Calendar (for upcoming events) -->
        <?php if ($filter == 'upcoming' && !empty($calendar_events)): ?>
            <div class="mini-calendar">
                <div class="calendar-header">
                    <span class="calendar-title">
                        <i class="fas fa-calendar"></i> Your Events - Next 30 Days
                    </span>
                    <a href="calendar-view.php" style="color: var(--primary);">View Full Calendar</a>
                </div>
                <div class="calendar-grid">
                    <div class="calendar-day-header">S</div>
                    <div class="calendar-day-header">M</div>
                    <div class="calendar-day-header">T</div>
                    <div class="calendar-day-header">W</div>
                    <div class="calendar-day-header">T</div>
                    <div class="calendar-day-header">F</div>
                    <div class="calendar-day-header">S</div>
                    
                    <?php
                    // Generate calendar days (simplified version)
                    $today = date('Y-m-d');
                    $event_dates = array_column($calendar_events, 'event_date');
                    
                    for ($i = 0; $i < 35; $i++) {
                        $date = date('Y-m-d', strtotime("+$i days"));
                        $day = date('j', strtotime($date));
                        $classes = 'calendar-day';
                        
                        if (in_array($date, $event_dates)) {
                            $classes .= ' has-event';
                        }
                        
                        if ($date == $today) {
                            $classes .= ' today';
                        }
                        
                        echo "<div class='$classes' title='" . count(array_filter($calendar_events, function($e) use ($date) {
                            return $e['event_date'] == $date;
                        })) . " events'>$day</div>";
                    }
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Registration Deadlines -->
        <?php if (!empty($deadlines)): ?>
            <div class="deadlines-list">
                <h3 style="color: var(--primary); margin-bottom: 1rem;">
                    <i class="fas fa-clock"></i> Upcoming Registration Deadlines
                </h3>
                <?php foreach ($deadlines as $deadline): ?>
                    <div class="deadline-item <?php echo $deadline['days_left'] <= 2 ? 'urgent' : ''; ?>">
                        <i class="fas fa-exclamation-triangle"></i>
                        <div style="flex: 1;">
                            <strong><?php echo htmlspecialchars($deadline['title']); ?></strong>
                            <div style="font-size: 0.9rem;">
                                <?php 
                                    if ($deadline['days_left'] == 0) {
                                        echo "Deadline is today!";
                                    } elseif ($deadline['days_left'] == 1) {
                                        echo "Deadline is tomorrow!";
                                    } else {
                                        echo $deadline['days_left'] . " days left to register";
                                    }
                                ?>
                            </div>
                        </div>
                        <a href="event-details.php?id=<?php echo $deadline['event_id']; ?>" class="btn" style="padding: 0.3rem 1rem; font-size: 0.9rem;">
                            View
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Events List -->
        <?php if (empty($events)): ?>
            <div class="no-results">
                <i class="fas fa-calendar-times"></i>
                <h3>No events found</h3>
                <p>
                    <?php if ($filter == 'upcoming'): ?>
                        You haven't registered for any upcoming events yet.
                        <br>
                        <a href="find-events.php" style="color: var(--primary);">Find events to join!</a>
                    <?php elseif ($filter == 'completed'): ?>
                        You haven't completed any events yet.
                        <br>
                        <a href="find-events.php" style="color: var(--primary);">Start volunteering today!</a>
                    <?php else: ?>
                        No events in this category.
                    <?php endif; ?>
                </p>
            </div>
        <?php else: ?>
            <?php foreach ($grouped_events as $month => $month_events): ?>
                <div class="month-group">
                    <h3 class="month-title">
                        <i class="fas fa-calendar-alt"></i>
                        <?php echo $month; ?>
                    </h3>
                    
                    <div class="events-list">
                        <?php foreach ($month_events as $event): ?>
                            <div class="event-card 
                                <?php 
                                    echo $event['date_status'] == 'today' ? 'today' : '';
                                    echo $event['registration_status'] == 'attended' ? 'completed' : '';
                                    echo $event['registration_status'] == 'cancelled' ? 'cancelled' : '';
                                ?>"
                            >
                                <!-- Status Badge -->
                                <div class="event-status-badge status-<?php echo $event['registration_status']; ?>">
                                    <i class="fas fa-<?php 
                                        echo $event['registration_status'] == 'registered' ? 'clock' : 
                                            ($event['registration_status'] == 'attended' ? 'check-circle' : 
                                            ($event['registration_status'] == 'cancelled' ? 'times-circle' : 'hourglass-half')); 
                                    ?>"></i>
                                    <?php echo ucfirst($event['registration_status']); ?>
                                </div>

                                <!-- Event Header -->
                                <div class="event-header">
                                    <div class="event-date-large">
                                        <div class="day"><?php echo date('d', strtotime($event['event_date'])); ?></div>
                                        <div class="month"><?php echo date('M', strtotime($event['event_date'])); ?></div>
                                        <div class="year"><?php echo date('Y', strtotime($event['event_date'])); ?></div>
                                    </div>
                                    
                                    <div class="event-title-section">
                                        <h2 class="event-title"><?php echo htmlspecialchars($event['title']); ?></h2>
                                        <div class="event-organization">
                                            <i class="fas fa-building"></i>
                                            <?php echo htmlspecialchars($event['organization_name']); ?>
                                        </div>
                                        <?php if ($event['category_name']): ?>
                                            <span class="event-category">
                                                <i class="fas fa-<?php echo $event['category_icon'] ?? 'tag'; ?>"></i>
                                                <?php echo $event['category_name']; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Event Details Grid -->
                                <div class="event-details-grid">
                                    <div class="event-detail-item">
                                        <i class="fas fa-clock"></i>
                                        <div>
                                            <strong>Time:</strong> 
                                            <?php echo date('g:i A', strtotime($event['start_time'])); ?> - 
                                            <?php echo date('g:i A', strtotime($event['end_time'])); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="event-detail-item">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <div>
                                            <strong>Location:</strong> 
                                            <?php echo htmlspecialchars($event['city'] ?: $event['location']); ?>
                                        </div>
                                    </div>
                                    
                                    <?php if ($event['hours_earned'] > 0): ?>
                                        <div class="event-detail-item">
                                            <i class="fas fa-hourglass-half"></i>
                                            <div>
                                                <strong>Hours Earned:</strong> 
                                                <?php echo $event['hours_earned']; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($event['spots_left'] !== null): ?>
                                        <div class="event-detail-item">
                                            <i class="fas fa-users"></i>
                                            <div>
                                                <strong>Spots Left:</strong> 
                                                <span class="<?php 
                                                    echo $event['spots_left'] <= 3 ? 'danger' : 
                                                        ($event['spots_left'] <= 5 ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo $event['spots_left']; ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="event-detail-item">
                                        <i class="fas fa-calendar-check"></i>
                                        <div>
                                            <strong>Registered on:</strong> 
                                            <?php echo date('M d, Y', strtotime($event['registration_date'])); ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- Feedback Section (for completed events) -->
                                <?php if ($event['feedback'] || $event['rating']): ?>
                                    <div class="feedback-section">
                                        <div class="rating-stars">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star<?php echo $i <= $event['rating'] ? '' : '-o'; ?>"></i>
                                            <?php endfor; ?>
                                        </div>
                                        <?php if ($event['feedback']): ?>
                                            <p class="feedback-text">"<?php echo htmlspecialchars($event['feedback']); ?>"</p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Action Buttons -->
                                <div class="event-actions">
                                    <a href="event-details.php?id=<?php echo $event['event_id']; ?>" class="action-btn">
                                        <i class="fas fa-eye"></i> View Details
                                    </a>
                                    
                                    <?php if ($event['registration_status'] == 'registered' && $event['date_status'] != 'past'): ?>
                                        <?php if ($event['date_status'] == 'today'): ?>
                                            <a href="check-in.php?event=<?php echo $event['event_id']; ?>" class="action-btn success">
                                                <i class="fas fa-check-circle"></i> Check In
                                            </a>
                                        <?php endif; ?>
                                        
                                        <a href="cancel-registration.php?id=<?php echo $event['registration_id']; ?>" 
                                           class="action-btn danger" 
                                           onclick="return confirm('Are you sure you want to cancel your registration?');">
                                            <i class="fas fa-times"></i> Cancel
                                        </a>
                                        
                                        <a href="add-to-calendar.php?event=<?php echo $event['event_id']; ?>" class="action-btn">
                                            <i class="fas fa-calendar-plus"></i> Add to Calendar
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($event['certificate_issued']): ?>
                                        <a href="<?php echo $event['certificate_url']; ?>" class="certificate-badge" target="_blank">
                                            <i class="fas fa-certificate"></i> View Certificate
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($event['registration_status'] == 'attended' && !$event['feedback']): ?>
                                        <a href="leave-feedback.php?event=<?php echo $event['event_id']; ?>" class="action-btn">
                                            <i class="fas fa-star"></i> Leave Feedback
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="contact-organizer.php?event=<?php echo $event['event_id']; ?>" class="action-btn">
                                        <i class="fas fa-envelope"></i> Contact Organizer
                                    </a>
                                </div>

                                <!-- Check-in status (if checked in) -->
                                <?php if ($event['checked_in']): ?>
                                    <div style="margin-top: 0.5rem; font-size: 0.9rem; color: var(--success);">
                                        <i class="fas fa-check-circle"></i> 
                                        Checked in at <?php echo date('g:i A', strtotime($event['checked_in_at'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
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

        menuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        });

        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });

        // Calendar day click (demo)
        document.querySelectorAll('.calendar-day').forEach(day => {
            day.addEventListener('click', function() {
                if (this.classList.contains('has-event')) {
                    alert('You have events on this day!');
                }
            });
        });

        // Filter tabs smooth scroll
        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', function(e) {
                // Let the link work normally
            });
        });

        // Cancel registration confirmation
        document.querySelectorAll('.action-btn.danger').forEach(btn => {
            btn.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to cancel your registration?')) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>