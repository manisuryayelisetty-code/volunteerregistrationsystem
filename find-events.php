<?php
// find-events.php - Browse and search for volunteer events
require_once 'db.php';

// Check if user is logged in and is a volunteer
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'volunteer') {
    $_SESSION['error'] = "Please login as a volunteer to access this page.";
    header("Location: login.php");
    exit();
}

// Get volunteer information for sidebar
$volunteer_id = $_SESSION['volunteer_id'];
$user_id = $_SESSION['user_id'];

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

    // Get categories for filter
    $stmt = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY category_name");
    $categories = $stmt->fetchAll();

    // Get cities for filter (distinct cities from events)
    $stmt = $pdo->query("SELECT DISTINCT city FROM events WHERE city IS NOT NULL AND city != '' ORDER BY city");
    $cities = $stmt->fetchAll();

    // Build the query based on filters
    $where_conditions = ["e.event_date >= CURDATE()", "e.status = 'upcoming'"];
    $params = [];

    // Search filter
    if (isset($_GET['search']) && !empty($_GET['search'])) {
        $where_conditions[] = "(e.title LIKE ? OR e.description LIKE ? OR e.location LIKE ?)";
        $search_term = "%" . $_GET['search'] . "%";
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
    }

    // Category filter
    if (isset($_GET['category']) && !empty($_GET['category'])) {
        $where_conditions[] = "e.category_id = ?";
        $params[] = $_GET['category'];
    }

    // City filter
    if (isset($_GET['city']) && !empty($_GET['city'])) {
        $where_conditions[] = "e.city = ?";
        $params[] = $_GET['city'];
    }

    // Date filter
    if (isset($_GET['date']) && !empty($_GET['date'])) {
        $where_conditions[] = "e.event_date = ?";
        $params[] = $_GET['date'];
    }

    // Date range filter
    if (isset($_GET['date_range']) && !empty($_GET['date_range'])) {
        switch ($_GET['date_range']) {
            case 'this_week':
                $where_conditions[] = "e.event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'this_month':
                $where_conditions[] = "e.event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'next_month':
                $where_conditions[] = "e.event_date BETWEEN DATE_ADD(CURDATE(), INTERVAL 1 MONTH) AND DATE_ADD(CURDATE(), INTERVAL 2 MONTH)";
                break;
        }
    }

    // Build the WHERE clause
    $where_clause = implode(" AND ", $where_conditions);

    // Count total events for pagination
    $count_sql = "
        SELECT COUNT(*) as total 
        FROM events e
        WHERE $where_clause
    ";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_events = $stmt->fetch()['total'];

    // Pagination
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $per_page = 9;
    $offset = ($page - 1) * $per_page;
    $total_pages = ceil($total_events / $per_page);

    // Get events with filters
    $sql = "
        SELECT e.*, 
               cat.category_name, 
               cat.color as category_color,
               cat.icon as category_icon,
               o.organization_name,
               o.city as organizer_city,
               (e.max_volunteers - e.current_volunteers) as spots_left,
               DATEDIFF(e.event_date, CURDATE()) as days_until,
               CASE 
                   WHEN e.event_id IN (SELECT event_id FROM event_registrations WHERE volunteer_id = ?) THEN 1 
                   ELSE 0 
               END as is_registered
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE $where_clause
        ORDER BY 
            CASE WHEN e.is_featured = 1 THEN 0 ELSE 1 END,
            e.event_date ASC
        LIMIT $per_page OFFSET $offset
    ";
    
    // Add volunteer_id as first parameter
    array_unshift($params, $volunteer_id);
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();

    // Get featured events for sidebar
    $stmt = $pdo->prepare("
        SELECT e.*, cat.category_name, o.organization_name,
               (e.max_volunteers - e.current_volunteers) as spots_left
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE e.event_date >= CURDATE() 
        AND e.status = 'upcoming'
        AND e.is_featured = 1
        AND (e.max_volunteers - e.current_volunteers) > 0
        ORDER BY e.event_date ASC
        LIMIT 3
    ");
    $stmt->execute();
    $featured_events = $stmt->fetchAll();

    // Get upcoming deadlines (events closing soon)
    $stmt = $pdo->prepare("
        SELECT e.*, cat.category_name, o.organization_name,
               DATEDIFF(e.deadline_date, CURDATE()) as days_left
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE e.deadline_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        AND e.event_date >= CURDATE()
        AND e.status = 'upcoming'
        ORDER BY e.deadline_date ASC
        LIMIT 3
    ");
    $stmt->execute();
    $deadlines = $stmt->fetchAll();

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetch()['unread'];

} catch(PDOException $e) {
    error_log("Find events error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred loading events.";
    $events = [];
    $categories = [];
    $cities = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Events - Volunteer Connect</title>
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
        }
        
        .page-header h1 {
            color: var(--primary);
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }
        
        .page-header p {
            color: #4a6b60;
            font-size: 1.1rem;
        }
        
        /* Search and Filter Section */
        .search-section {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .search-form {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        .search-input {
            flex: 1;
            min-width: 300px;
            position: relative;
        }
        
        .search-input i {
            position: absolute;
            left: 1.2rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary);
        }
        
        .search-input input {
            width: 100%;
            padding: 1rem 1rem 1rem 3rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            font-size: 1rem;
            transition: 0.2s;
            outline: none;
        }
        
        .search-input input:focus {
            border-color: var(--primary);
        }
        
        .filter-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 1rem 2rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            background: white;
            color: #4a6b60;
            font-weight: 500;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .filter-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .filter-btn.active {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }
        
        .filter-dropdown {
            position: relative;
            display: inline-block;
        }
        
        .filter-dropdown-content {
            display: none;
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            min-width: 250px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            border-radius: 24px;
            padding: 1rem;
            z-index: 10;
            margin-top: 0.5rem;
        }
        
        .filter-dropdown:hover .filter-dropdown-content {
            display: block;
        }
        
        .filter-option {
            display: block;
            padding: 0.8rem 1rem;
            color: #4a6b60;
            text-decoration: none;
            border-radius: 40px;
            transition: 0.2s;
        }
        
        .filter-option:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .active-filters {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            margin-top: 1rem;
        }
        
        .filter-tag {
            background: var(--light-bg);
            padding: 0.5rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .filter-tag i {
            cursor: pointer;
        }
        
        .filter-tag i:hover {
            color: var(--danger);
        }
        
        /* Events Grid */
        .events-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .event-card {
            background: white;
            border-radius: 32px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            position: relative;
            border: 2px solid transparent;
        }
        
        .event-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(30,111,92,0.15);
            border-color: var(--primary);
        }
        
        .event-card.featured {
            border: 2px solid var(--secondary);
        }
        
        .event-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            z-index: 1;
        }
        
        .featured-badge {
            background: var(--secondary);
            color: white;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .spots-badge {
            background: var(--success);
            color: white;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 0.5rem;
        }
        
        .event-image {
            height: 200px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 4rem;
        }
        
        .event-category {
            position: absolute;
            bottom: 1rem;
            left: 1rem;
            background: rgba(255,255,255,0.2);
            backdrop-filter: blur(5px);
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .event-date-badge {
            position: absolute;
            top: 1rem;
            left: 1rem;
            background: rgba(255,255,255,0.2);
            backdrop-filter: blur(5px);
            padding: 0.5rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .event-content {
            padding: 1.5rem;
        }
        
        .event-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.5rem;
        }
        
        .event-org {
            color: var(--primary);
            font-weight: 500;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .event-details {
            margin-bottom: 1rem;
        }
        
        .event-detail {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #4a6b60;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }
        
        .event-detail i {
            width: 20px;
            color: var(--primary);
        }
        
        .event-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px solid var(--light-bg);
        }
        
        .spots-left {
            font-weight: 600;
            color: var(--success);
        }
        
        .spots-left.warning {
            color: var(--warning);
        }
        
        .spots-left.critical {
            color: var(--danger);
        }
        
        .register-btn {
            background: var(--primary);
            color: white;
            padding: 0.8rem 2rem;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 500;
            transition: 0.2s;
            border: 2px solid var(--primary);
        }
        
        .register-btn:hover {
            background: transparent;
            color: var(--primary);
        }
        
        .register-btn.registered {
            background: var(--success);
            border-color: var(--success);
            pointer-events: none;
            opacity: 0.7;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 3rem;
        }
        
        .page-link {
            padding: 0.8rem 1.2rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            color: #4a6b60;
            text-decoration: none;
            transition: 0.2s;
            font-weight: 500;
        }
        
        .page-link:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .page-link.active {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }
        
        /* Sidebar Widgets */
        .sidebar-widget {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .widget-title {
            color: var(--primary);
            font-size: 1.2rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .category-list {
            list-style: none;
        }
        
        .category-item {
            margin-bottom: 0.5rem;
        }
        
        .category-link {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.8rem 1rem;
            color: #4a6b60;
            text-decoration: none;
            border-radius: 40px;
            transition: 0.2s;
        }
        
        .category-link:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .category-link.active {
            background: var(--primary);
            color: white;
        }
        
        .category-count {
            margin-left: auto;
            background: var(--light-bg);
            padding: 0.2rem 0.5rem;
            border-radius: 40px;
            font-size: 0.8rem;
        }
        
        /* Featured Events in Sidebar */
        .featured-event {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-radius: 24px;
            transition: 0.2s;
            margin-bottom: 0.5rem;
            border: 1px solid transparent;
        }
        
        .featured-event:hover {
            background: var(--light-bg);
            border-color: var(--primary);
        }
        
        .featured-event-icon {
            width: 50px;
            height: 50px;
            border-radius: 20px;
            background: var(--secondary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .featured-event-content {
            flex: 1;
        }
        
        .featured-event-title {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
            font-size: 0.95rem;
        }
        
        .featured-event-meta {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        /* Deadline Alerts */
        .deadline-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 1rem;
            background: #fff3cd;
            border-radius: 24px;
            margin-bottom: 0.5rem;
            color: #856404;
        }
        
        .deadline-item i {
            color: var(--warning);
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
            
            .events-grid {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
        }
        
        @media (max-width: 600px) {
            .main-content {
                padding: 1rem;
            }
            
            .page-header h1 {
                font-size: 2rem;
            }
            
            .search-form {
                flex-direction: column;
            }
            
            .search-input {
                min-width: 100%;
            }
            
            .events-grid {
                grid-template-columns: 1fr;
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
                <a href="find-events.php" class="active">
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
            <h1>Find Volunteer Opportunities</h1>
            <p>Discover meaningful ways to contribute to your community</p>
        </div>

        <!-- Search and Filter Section -->
        <div class="search-section">
            <form class="search-form" method="GET" action="find-events.php">
                <div class="search-input">
                    <i class="fas fa-search"></i>
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="Search by event name, description, or location..."
                        value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>"
                    >
                </div>
                
                <div class="filter-buttons">
                    <div class="filter-dropdown">
                        <button type="button" class="filter-btn">
                            <i class="fas fa-filter"></i> Category
                        </button>
                        <div class="filter-dropdown-content">
                            <a href="find-events.php" class="filter-option <?php echo !isset($_GET['category']) ? 'active' : ''; ?>">All Categories</a>
                            <?php foreach ($categories as $category): ?>
                                <a href="?category=<?php echo $category['category_id']; ?>" class="filter-option <?php echo (isset($_GET['category']) && $_GET['category'] == $category['category_id']) ? 'active' : ''; ?>">
                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="filter-dropdown">
                        <button type="button" class="filter-btn">
                            <i class="fas fa-map-marker-alt"></i> City
                        </button>
                        <div class="filter-dropdown-content">
                            <a href="find-events.php" class="filter-option <?php echo !isset($_GET['city']) ? 'active' : ''; ?>">All Cities</a>
                            <?php foreach ($cities as $city): ?>
                                <a href="?city=<?php echo urlencode($city['city']); ?>" class="filter-option <?php echo (isset($_GET['city']) && $_GET['city'] == $city['city']) ? 'active' : ''; ?>">
                                    <?php echo htmlspecialchars($city['city']); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="filter-dropdown">
                        <button type="button" class="filter-btn">
                            <i class="fas fa-calendar"></i> Date
                        </button>
                        <div class="filter-dropdown-content">
                            <a href="find-events.php" class="filter-option <?php echo !isset($_GET['date_range']) ? 'active' : ''; ?>">Any Date</a>
                            <a href="?date_range=this_week" class="filter-option <?php echo (isset($_GET['date_range']) && $_GET['date_range'] == 'this_week') ? 'active' : ''; ?>">This Week</a>
                            <a href="?date_range=this_month" class="filter-option <?php echo (isset($_GET['date_range']) && $_GET['date_range'] == 'this_month') ? 'active' : ''; ?>">This Month</a>
                            <a href="?date_range=next_month" class="filter-option <?php echo (isset($_GET['date_range']) && $_GET['date_range'] == 'next_month') ? 'active' : ''; ?>">Next Month</a>
                        </div>
                    </div>
                    
                    <button type="submit" class="filter-btn" style="background: var(--primary); color: white; border-color: var(--primary);">
                        <i class="fas fa-search"></i> Search
                    </button>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['category']) || isset($_GET['city']) || isset($_GET['date_range'])): ?>
                        <a href="find-events.php" class="filter-btn">
                            <i class="fas fa-times"></i> Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </form>
            
            <!-- Active Filters -->
            <?php if (isset($_GET['search']) || isset($_GET['category']) || isset($_GET['city']) || isset($_GET['date_range'])): ?>
                <div class="active-filters">
                    <span style="color: #4a6b60;">Active filters:</span>
                    
                    <?php if (isset($_GET['search'])): ?>
                        <span class="filter-tag">
                            Search: <?php echo htmlspecialchars($_GET['search']); ?>
                            <a href="?<?php 
                                $params = $_GET;
                                unset($params['search']);
                                echo http_build_query($params);
                            ?>"><i class="fas fa-times"></i></a>
                        </span>
                    <?php endif; ?>
                    
                    <?php if (isset($_GET['category'])): 
                        $category_name = '';
                        foreach ($categories as $cat) {
                            if ($cat['category_id'] == $_GET['category']) {
                                $category_name = $cat['category_name'];
                                break;
                            }
                        }
                    ?>
                        <span class="filter-tag">
                            Category: <?php echo $category_name; ?>
                            <a href="?<?php 
                                $params = $_GET;
                                unset($params['category']);
                                echo http_build_query($params);
                            ?>"><i class="fas fa-times"></i></a>
                        </span>
                    <?php endif; ?>
                    
                    <?php if (isset($_GET['city'])): ?>
                        <span class="filter-tag">
                            City: <?php echo htmlspecialchars($_GET['city']); ?>
                            <a href="?<?php 
                                $params = $_GET;
                                unset($params['city']);
                                echo http_build_query($params);
                            ?>"><i class="fas fa-times"></i></a>
                        </span>
                    <?php endif; ?>
                    
                    <?php if (isset($_GET['date_range'])): ?>
                        <span class="filter-tag">
                            Date: <?php 
                                switch($_GET['date_range']) {
                                    case 'this_week': echo 'This Week'; break;
                                    case 'this_month': echo 'This Month'; break;
                                    case 'next_month': echo 'Next Month'; break;
                                }
                            ?>
                            <a href="?<?php 
                                $params = $_GET;
                                unset($params['date_range']);
                                echo http_build_query($params);
                            ?>"><i class="fas fa-times"></i></a>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Main Grid: Events + Sidebar -->
        <div style="display: grid; grid-template-columns: 1fr 300px; gap: 2rem;">
            <!-- Events Grid -->
            <div>
                <?php if (empty($events)): ?>
                    <div class="no-results">
                        <i class="fas fa-calendar-times"></i>
                        <h3>No events found</h3>
                        <p>Try adjusting your filters or search criteria</p>
                        <a href="find-events.php" class="action-btn primary" style="display: inline-block; margin-top: 1rem;">
                            Clear All Filters
                        </a>
                    </div>
                <?php else: ?>
                    <div class="events-grid">
                        <?php foreach ($events as $event): ?>
                            <div class="event-card <?php echo $event['is_featured'] ? 'featured' : ''; ?>">
                                <?php if ($event['is_featured']): ?>
                                    <div class="event-badge">
                                        <span class="featured-badge">Featured</span>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="event-image">
                                    <i class="fas <?php echo $event['category_icon'] ?? 'fa-calendar-alt'; ?>"></i>
                                    <span class="event-category">
                                        <i class="fas <?php echo $event['category_icon'] ?? 'fa-tag'; ?>"></i>
                                        <?php echo htmlspecialchars($event['category_name'] ?? 'General'); ?>
                                    </span>
                                    <span class="event-date-badge">
                                        <i class="fas fa-calendar"></i>
                                        <?php echo date('M d', strtotime($event['event_date'])); ?>
                                    </span>
                                </div>
                                
                                <div class="event-content">
                                    <h3 class="event-title"><?php echo htmlspecialchars($event['title']); ?></h3>
                                    
                                    <div class="event-org">
                                        <i class="fas fa-building"></i>
                                        <?php echo htmlspecialchars($event['organization_name']); ?>
                                    </div>
                                    
                                    <div class="event-details">
                                        <div class="event-detail">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('g:i A', strtotime($event['start_time'])); ?> - 
                                            <?php echo date('g:i A', strtotime($event['end_time'])); ?>
                                        </div>
                                        
                                        <div class="event-detail">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <?php echo htmlspecialchars($event['city'] ?: $event['location']); ?>
                                        </div>
                                        
                                        <?php if (!empty($event['description'])): ?>
                                            <div class="event-detail">
                                                <i class="fas fa-align-left"></i>
                                                <?php echo substr(htmlspecialchars($event['description']), 0, 100); ?>...
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="event-footer">
                                        <div class="spots-left <?php 
                                            if ($event['spots_left'] <= 3) echo 'critical';
                                            elseif ($event['spots_left'] <= 5) echo 'warning';
                                        ?>">
                                            <i class="fas fa-users"></i>
                                            <?php echo $event['spots_left']; ?> spots left
                                        </div>
                                        
                                        <?php if ($event['is_registered']): ?>
                                            <span class="register-btn registered">
                                                <i class="fas fa-check"></i> Registered
                                            </span>
                                        <?php else: ?>
                                            <a href="register-event.php?id=<?php echo $event['event_id']; ?>" class="register-btn">
                                                Register Now
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php if ($page > 1): ?>
                                <a href="?<?php 
                                    $params = $_GET;
                                    $params['page'] = $page - 1;
                                    echo http_build_query($params);
                                ?>" class="page-link">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <a href="?<?php 
                                    $params = $_GET;
                                    $params['page'] = $i;
                                    echo http_build_query($params);
                                ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="?<?php 
                                    $params = $_GET;
                                    $params['page'] = $page + 1;
                                    echo http_build_query($params);
                                ?>" class="page-link">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Right Sidebar -->
            <div>
                <!-- Categories Widget -->
                <div class="sidebar-widget">
                    <h3 class="widget-title">
                        <i class="fas fa-tags"></i>
                        Categories
                    </h3>
                    <ul class="category-list">
                        <li class="category-item">
                            <a href="find-events.php" class="category-link <?php echo !isset($_GET['category']) ? 'active' : ''; ?>">
                                <i class="fas fa-folder"></i>
                                All Categories
                                
                            </a>
                        </li>
                        <?php foreach ($categories as $category): ?>
                            <li class="category-item">
                                <a href="?category=<?php echo $category['category_id']; ?>" class="category-link <?php echo (isset($_GET['category']) && $_GET['category'] == $category['category_id']) ? 'active' : ''; ?>">
                                    <i class="fas fa-<?php echo $category['icon'] ?? 'folder'; ?>"></i>
                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Featured Events -->
                <?php if (!empty($featured_events)): ?>
                    <div class="sidebar-widget">
                        <h3 class="widget-title">
                            <i class="fas fa-star" style="color: var(--secondary);"></i>
                            Featured Events
                        </h3>
                        <?php foreach ($featured_events as $event): ?>
                            <a href="event-details.php?id=<?php echo $event['event_id']; ?>" style="text-decoration: none;">
                                <div class="featured-event">
                                    <div class="featured-event-icon">
                                        <i class="fas fa-calendar-alt"></i>
                                    </div>
                                    <div class="featured-event-content">
                                        <div class="featured-event-title">
                                            <?php echo htmlspecialchars($event['title']); ?>
                                        </div>
                                        <div class="featured-event-meta">
                                            <i class="fas fa-building"></i> <?php echo htmlspecialchars($event['organization_name']); ?>
                                        </div>
                                        <div class="featured-event-meta">
                                            <i class="fas fa-users"></i> <?php echo $event['spots_left']; ?> spots left
                                        </div>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Registration Deadlines -->
                <?php if (!empty($deadlines)): ?>
                    <div class="sidebar-widget">
                        <h3 class="widget-title">
                            <i class="fas fa-clock" style="color: var(--warning);"></i>
                            Closing Soon
                        </h3>
                        <?php foreach ($deadlines as $deadline): ?>
                            <div class="deadline-item">
                                <i class="fas fa-exclamation-triangle"></i>
                                <div>
                                    <strong><?php echo htmlspecialchars($deadline['title']); ?></strong>
                                    <div style="font-size: 0.9rem;">
                                        <?php echo $deadline['days_left']; ?> days left to register
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Quick Tips -->
                <div class="sidebar-widget">
                    <h3 class="widget-title">
                        <i class="fas fa-lightbulb"></i>
                        Tips for Volunteers
                    </h3>
                    <ul style="list-style: none; color: #4a6b60;">
                        <li style="margin-bottom: 0.8rem;">
                            <i class="fas fa-check-circle" style="color: var(--success); margin-right: 0.5rem;"></i>
                            Register early to secure your spot
                        </li>
                        <li style="margin-bottom: 0.8rem;">
                            <i class="fas fa-check-circle" style="color: var(--success); margin-right: 0.5rem;"></i>
                            Check event requirements before registering
                        </li>
                        <li style="margin-bottom: 0.8rem;">
                            <i class="fas fa-check-circle" style="color: var(--success); margin-right: 0.5rem;"></i>
                            Add events to your calendar
                        </li>
                        <li style="margin-bottom: 0.8rem;">
                            <i class="fas fa-check-circle" style="color: var(--success); margin-right: 0.5rem;"></i>
                            Read reviews from past volunteers
                        </li>
                    </ul>
                </div>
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

        menuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        });

        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });

        // Smooth scroll for filter dropdowns
        document.querySelectorAll('.filter-dropdown').forEach(dropdown => {
            dropdown.addEventListener('mouseenter', function() {
                const content = this.querySelector('.filter-dropdown-content');
                if (content) {
                    content.style.display = 'block';
                }
            });

            dropdown.addEventListener('mouseleave', function() {
                const content = this.querySelector('.filter-dropdown-content');
                if (content) {
                    content.style.display = 'none';
                }
            });
        });

        // Mark notifications as read (demo)
        document.querySelectorAll('.notification-item').forEach(item => {
            item.addEventListener('click', function() {
                if (this.classList.contains('unread')) {
                    this.classList.remove('unread');
                }
            });
        });
    </script>
</body>
</html>