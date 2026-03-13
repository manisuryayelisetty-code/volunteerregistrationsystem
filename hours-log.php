<?php
// hours-log.php - Track and manage volunteer hours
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
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$period = isset($_GET['period']) ? $_GET['period'] : 'all';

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

    // Get comprehensive hour statistics
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN vh.status = 'approved' THEN vh.hours_logged ELSE 0 END), 0) as total_approved_hours,
            COALESCE(SUM(CASE WHEN vh.status = 'pending' THEN vh.hours_logged ELSE 0 END), 0) as total_pending_hours,
            COALESCE(SUM(CASE WHEN vh.status = 'rejected' THEN vh.hours_logged ELSE 0 END), 0) as total_rejected_hours,
            COUNT(CASE WHEN vh.status = 'approved' THEN 1 END) as approved_entries,
            COUNT(CASE WHEN vh.status = 'pending' THEN 1 END) as pending_entries,
            COUNT(CASE WHEN vh.status = 'rejected' THEN 1 END) as rejected_entries,
            COALESCE(AVG(CASE WHEN vh.status = 'approved' THEN vh.hours_logged END), 0) as avg_hours_per_event,
            MAX(CASE WHEN vh.status = 'approved' THEN vh.hours_logged END) as max_hours_event,
            MIN(CASE WHEN vh.status = 'approved' AND vh.hours_logged > 0 THEN vh.hours_logged END) as min_hours_event
        FROM volunteer_hours vh
        WHERE vh.volunteer_id = ?
    ");
    $stmt->execute([$volunteer_id]);
    $hour_stats = $stmt->fetch();

    // Get monthly breakdown for the last 12 months
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(vh.date_logged, '%Y-%m') as month,
            DATE_FORMAT(vh.date_logged, '%M %Y') as month_name,
            SUM(CASE WHEN vh.status = 'approved' THEN vh.hours_logged ELSE 0 END) as approved_hours,
            SUM(CASE WHEN vh.status = 'pending' THEN vh.hours_logged ELSE 0 END) as pending_hours,
            COUNT(CASE WHEN vh.status = 'approved' THEN 1 END) as event_count,
            GROUP_CONCAT(DISTINCT e.category_id) as categories
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        WHERE vh.volunteer_id = ?
        AND vh.date_logged >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(vh.date_logged, '%Y-%m')
        ORDER BY month DESC
    ");
    $stmt->execute([$volunteer_id]);
    $monthly_stats = $stmt->fetchAll();

    // Get category breakdown
    $stmt = $pdo->prepare("
        SELECT 
            cat.category_name,
            cat.color,
            cat.icon,
            COUNT(DISTINCT vh.hour_id) as entry_count,
            SUM(vh.hours_logged) as total_hours,
            AVG(vh.hours_logged) as avg_hours,
            COUNT(DISTINCT e.event_id) as event_count
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE vh.volunteer_id = ? AND vh.status = 'approved'
        GROUP BY cat.category_id
        ORDER BY total_hours DESC
    ");
    $stmt->execute([$volunteer_id]);
    $category_stats = $stmt->fetchAll();

    // Get organization breakdown
    $stmt = $pdo->prepare("
        SELECT 
            o.organization_name,
            o.organizer_id,
            COUNT(DISTINCT vh.hour_id) as entry_count,
            SUM(vh.hours_logged) as total_hours,
            COUNT(DISTINCT e.event_id) as event_count,
            MAX(vh.date_logged) as last_volunteered
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        WHERE vh.volunteer_id = ? AND vh.status = 'approved'
        GROUP BY o.organizer_id
        ORDER BY total_hours DESC
        LIMIT 5
    ");
    $stmt->execute([$volunteer_id]);
    $org_stats = $stmt->fetchAll();

    // Build query for hour entries based on filters
    $where_conditions = ["vh.volunteer_id = ?"];
    $params = [$volunteer_id];

    if ($filter != 'all') {
        $where_conditions[] = "vh.status = ?";
        $params[] = $filter;
    }

    if ($period != 'all') {
        switch ($period) {
            case 'week':
                $where_conditions[] = "vh.date_logged >= DATE_SUB(CURDATE(), INTERVAL 1 WEEK)";
                break;
            case 'month':
                $where_conditions[] = "vh.date_logged >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
                break;
            case 'quarter':
                $where_conditions[] = "vh.date_logged >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)";
                break;
            case 'year':
                $where_conditions[] = "vh.date_logged >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
                break;
        }
    }

    $where_clause = implode(" AND ", $where_conditions);

    // Get detailed hour entries
    $sql = "
        SELECT 
            vh.*,
            e.title as event_title,
            e.event_date,
            e.event_id,
            e.description as event_description,
            o.organization_name,
            o.organizer_id,
            cat.category_name,
            cat.color as category_color,
            cat.icon as category_icon,
            u_verifier.full_name as verified_by_name,
            DATEDIFF(vh.date_logged, e.event_date) as days_after_event
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        LEFT JOIN users u_verifier ON vh.verified_by = u_verifier.user_id
        WHERE $where_clause
        ORDER BY vh.date_logged DESC, vh.created_at DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $hour_entries = $stmt->fetchAll();

    // Get pending hours summary
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as pending_count,
            SUM(hours_logged) as pending_hours
        FROM volunteer_hours
        WHERE volunteer_id = ? AND status = 'pending'
    ");
    $stmt->execute([$volunteer_id]);
    $pending_summary = $stmt->fetch();

    // Get achievements related to hours
    $stmt = $pdo->prepare("
        SELECT * FROM (
            SELECT '50 Hours Club' as achievement, 
                   CASE WHEN SUM(hours_logged) >= 50 THEN 'Earned' ELSE 'In Progress' END as status,
                   50 as target,
                   SUM(hours_logged) as current,
                   'fa-clock' as icon,
                   'gold' as color
            FROM volunteer_hours WHERE volunteer_id = ? AND status = 'approved'
            UNION ALL
            SELECT '100 Hours Club',
                   CASE WHEN SUM(hours_logged) >= 100 THEN 'Earned' ELSE 'In Progress' END,
                   100,
                   SUM(hours_logged),
                   'fa-hourglass',
                   'blue'
            FROM volunteer_hours WHERE volunteer_id = ? AND status = 'approved'
            UNION ALL
            SELECT '200 Hours Club',
                   CASE WHEN SUM(hours_logged) >= 200 THEN 'Earned' ELSE 'In Progress' END,
                   200,
                   SUM(hours_logged),
                   'fa-trophy',
                   'bronze'
            FROM volunteer_hours WHERE volunteer_id = ? AND status = 'approved'
            UNION ALL
            SELECT '500 Hours Club',
                   CASE WHEN SUM(hours_logged) >= 500 THEN 'Earned' ELSE 'In Progress' END,
                   500,
                   SUM(hours_logged),
                   'fa-crown',
                   'silver'
            FROM volunteer_hours WHERE volunteer_id = ? AND status = 'approved'
        ) as achievements
    ");
    $stmt->execute([$volunteer_id, $volunteer_id, $volunteer_id, $volunteer_id]);
    $achievements = $stmt->fetchAll();

    // Get recent activity for timeline
    $stmt = $pdo->prepare("
        SELECT 
            vh.date_logged,
            vh.hours_logged,
            vh.status,
            e.title,
            o.organization_name,
            vh.created_at,
            vh.verified_at
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        WHERE vh.volunteer_id = ?
        ORDER BY vh.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$volunteer_id]);
    $recent_activity = $stmt->fetchAll();

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetch()['unread'];

} catch(PDOException $e) {
    error_log("Hours log error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred loading your hours log.";
    $hour_entries = [];
    $monthly_stats = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hours Log - Volunteer Connect</title>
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
        
        .btn-success {
            background: var(--success);
            border-color: var(--success);
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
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
            transition: 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30,111,92,0.15);
        }
        
        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 16px;
            background: var(--light-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--primary);
        }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            line-height: 1.2;
        }
        
        .stat-label {
            color: #4a6b60;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .stat-footer {
            font-size: 0.9rem;
            color: #4a6b60;
            padding-top: 0.5rem;
            border-top: 2px solid var(--light-bg);
        }
        
        /* Progress bars */
        .progress {
            height: 8px;
            background: var(--light-bg);
            border-radius: 40px;
            overflow: hidden;
            margin: 0.5rem 0;
        }
        
        .progress-bar {
            height: 100%;
            background: var(--primary);
            border-radius: 40px;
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
        
        .chart-legend {
            display: flex;
            gap: 1rem;
        }
        
        .legend-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            color: #4a6b60;
        }
        
        .legend-color {
            width: 12px;
            height: 12px;
            border-radius: 4px;
        }
        
        /* Filter Bar */
        .filter-bar {
            background: white;
            border-radius: 60px;
            padding: 1rem;
            margin-bottom: 2rem;
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .filter-group {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 0.6rem 1.2rem;
            border-radius: 40px;
            border: 2px solid #e0e0e0;
            background: transparent;
            color: #4a6b60;
            font-weight: 500;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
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
        
        .filter-btn i {
            font-size: 0.9rem;
        }
        
        /* Hours Table */
        .hours-table-container {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            overflow-x: auto;
        }
        
        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .table-title {
            color: var(--primary);
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .table-actions {
            display: flex;
            gap: 1rem;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            text-align: left;
            padding: 1rem;
            color: #4a6b60;
            font-weight: 600;
            font-size: 0.9rem;
            border-bottom: 2px solid var(--light-bg);
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
            color: #1a3a32;
        }
        
        tr:hover {
            background: var(--light-bg);
        }
        
        .status-badge {
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }
        
        .status-approved { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-rejected { background: #f8d7da; color: #721c24; }
        
        .category-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.3rem 1rem;
            background: var(--light-bg);
            border-radius: 40px;
            font-size: 0.8rem;
            color: var(--primary);
        }
        
        /* Achievement Cards */
        .achievement-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .achievement-card {
            background: white;
            border-radius: 24px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            border: 2px solid transparent;
        }
        
        .achievement-card.earned {
            border-color: var(--success);
            background: linear-gradient(135deg, #fff, #d4edda);
        }
        
        .achievement-card i {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 1rem;
        }
        
        .achievement-title {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.5rem;
        }
        
        .achievement-progress {
            font-size: 0.9rem;
            color: #4a6b60;
            margin-bottom: 0.5rem;
        }
        
        .achievement-status {
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .achievement-status.earned {
            color: var(--success);
        }
        
        .achievement-status.in-progress {
            color: var(--warning);
        }
        
        /* Organization Stats */
        .org-list {
            margin-top: 1rem;
        }
        
        .org-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.8rem;
            border-bottom: 1px solid var(--light-bg);
        }
        
        .org-item:last-child {
            border-bottom: none;
        }
        
        .org-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .org-name {
            font-weight: 500;
            color: #1a3a32;
        }
        
        .org-hours {
            font-weight: 600;
            color: var(--primary);
        }
        
        /* Quick Stats */
        .quick-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .quick-stat {
            text-align: center;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: 24px;
        }
        
        .quick-stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .quick-stat-label {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        /* Timeline */
        .timeline {
            margin-top: 1rem;
        }
        
        .timeline-item {
            display: flex;
            gap: 1rem;
            padding: 0.8rem;
            border-left: 2px solid var(--primary);
            margin-left: 1rem;
            position: relative;
        }
        
        .timeline-item::before {
            content: '';
            width: 12px;
            height: 12px;
            background: var(--primary);
            border-radius: 50%;
            position: absolute;
            left: -7px;
            top: 1rem;
        }
        
        .timeline-date {
            min-width: 80px;
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        .timeline-content {
            flex: 1;
        }
        
        .timeline-title {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .timeline-meta {
            font-size: 0.8rem;
            color: #4a6b60;
            display: flex;
            gap: 1rem;
        }
        
        /* No Results */
        .no-results {
            text-align: center;
            padding: 4rem;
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
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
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
            
            .filter-bar {
                flex-direction: column;
                align-items: stretch;
            }
            
            .filter-group {
                justify-content: center;
            }
            
            table {
                font-size: 0.9rem;
            }
            
            th, td {
                padding: 0.8rem;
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
        
        /* Print styles */
        @media print {
            .sidebar, .top-nav, .footer, .filter-bar, .btn {
                display: none !important;
            }
            
            .main-content {
                margin: 0;
                padding: 0;
            }
            
            .page-header {
                box-shadow: none;
                border: 1px solid #ddd;
            }
            
            table {
                border: 1px solid #ddd;
            }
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
                <a href="my-events.php">
                    <i class="fas fa-calendar-check"></i>
                    <span>My Events</span>
                </a>
            </li>
            <li>
                <a href="hours-log.php" class="active">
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
                <h1>Volunteer Hours Log</h1>
                <p>Track and manage all your volunteer hours</p>
            </div>
            <div class="header-actions">
                <a href="add-hours.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Log Hours
                </a>
                <a href="export-hours.php?filter=<?php echo $filter; ?>&period=<?php echo $period; ?>" class="btn">
                    <i class="fas fa-download"></i> Export
                </a>
                <a href="#" onclick="window.print()" class="btn">
                    <i class="fas fa-print"></i> Print
                </a>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-value"><?php echo $hour_stats['total_approved_hours']; ?></div>
                </div>
                <div class="stat-label">Total Approved Hours</div>
                <div class="stat-footer">
                    <i class="fas fa-calendar"></i> Lifetime total
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                    <div class="stat-value"><?php echo $hour_stats['total_pending_hours']; ?></div>
                </div>
                <div class="stat-label">Pending Hours</div>
                <div class="progress">
                    <div class="progress-bar" style="width: <?php echo ($hour_stats['pending_entries'] / max(1, $hour_stats['approved_entries'] + $hour_stats['pending_entries'])) * 100; ?>%"></div>
                </div>
                <div class="stat-footer">
                    <?php echo $hour_stats['pending_entries']; ?> entries awaiting approval
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-value"><?php echo $hour_stats['approved_entries']; ?></div>
                </div>
                <div class="stat-label">Total Events</div>
                <div class="stat-footer">
                    Avg. <?php echo number_format($hour_stats['avg_hours_per_event'], 1); ?> hours per event
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="stat-value"><?php echo $hour_stats['max_hours_event'] ?: 0; ?></div>
                </div>
                <div class="stat-label">Most Hours (Single Event)</div>
                <div class="stat-footer">
                    <i class="fas fa-star"></i> Best achievement
                </div>
            </div>
        </div>

        <!-- Achievement Progress -->
        <div class="achievement-grid">
            
        </div>

        <!-- Chart Section -->
        <div class="chart-container">
            <div class="chart-header">
                <div class="chart-title">
                    <i class="fas fa-chart-line"></i>
                    Hours Overview - Last 12 Months
                </div>
                <div class="chart-legend">
                    <div class="legend-item">
                        <div class="legend-color" style="background: var(--primary);"></div>
                        <span>Approved Hours</span>
                    </div>
                    <div class="legend-item">
                        <div class="legend-color" style="background: var(--warning);"></div>
                        <span>Pending Hours</span>
                    </div>
                </div>
            </div>
            <canvas id="hoursChart" style="width: 100%; height: 300px;"></canvas>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-group">
                <a href="?filter=all&period=<?php echo $period; ?>" class="filter-btn <?php echo $filter == 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-list"></i> All
                </a>
                <a href="?filter=approved&period=<?php echo $period; ?>" class="filter-btn <?php echo $filter == 'approved' ? 'active' : ''; ?>">
                    <i class="fas fa-check-circle"></i> Approved
                </a>
                <a href="?filter=pending&period=<?php echo $period; ?>" class="filter-btn <?php echo $filter == 'pending' ? 'active' : ''; ?>">
                    <i class="fas fa-hourglass-half"></i> Pending
                </a>
                <a href="?filter=rejected&period=<?php echo $period; ?>" class="filter-btn <?php echo $filter == 'rejected' ? 'active' : ''; ?>">
                    <i class="fas fa-times-circle"></i> Rejected
                </a>
            </div>
            
            <div class="filter-group">
                <a href="?filter=<?php echo $filter; ?>&period=all" class="filter-btn <?php echo $period == 'all' ? 'active' : ''; ?>">
                    All Time
                </a>
                <a href="?filter=<?php echo $filter; ?>&period=week" class="filter-btn <?php echo $period == 'week' ? 'active' : ''; ?>">
                    This Week
                </a>
                <a href="?filter=<?php echo $filter; ?>&period=month" class="filter-btn <?php echo $period == 'month' ? 'active' : ''; ?>">
                    This Month
                </a>
                <a href="?filter=<?php echo $filter; ?>&period=quarter" class="filter-btn <?php echo $period == 'quarter' ? 'active' : ''; ?>">
                    Last 3 Months
                </a>
                <a href="?filter=<?php echo $filter; ?>&period=year" class="filter-btn <?php echo $period == 'year' ? 'active' : ''; ?>">
                    This Year
                </a>
            </div>
        </div>

        <!-- Main Grid: Hours Table + Sidebar Stats -->
        <div style="display: grid; grid-template-columns: 1fr 350px; gap: 2rem;">
            <!-- Hours Table -->
            <div class="hours-table-container">
                <div class="table-header">
                    <div class="table-title">
                        <i class="fas fa-history"></i>
                        Hour Entries
                        <?php if ($pending_summary['pending_count'] > 0): ?>
                            <span class="status-badge status-pending" style="margin-left: 1rem;">
                                <i class="fas fa-clock"></i>
                                <?php echo $pending_summary['pending_count']; ?> pending (<?php echo $pending_summary['pending_hours']; ?> hrs)
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="table-actions">
                        <input type="text" placeholder="Search entries..." id="tableSearch" style="padding: 0.5rem 1rem; border: 2px solid #e0e0e0; border-radius: 40px; outline: none;">
                    </div>
                </div>
                
                <?php if (empty($hour_entries)): ?>
                    <div class="no-results">
                        <i class="fas fa-clock"></i>
                        <h3>No hour entries found</h3>
                        <p>Start logging your volunteer hours!</p>
                        <a href="add-hours.php" class="btn btn-primary" style="margin-top: 1rem;">
                            <i class="fas fa-plus"></i> Log Your First Hours
                        </a>
                    </div>
                <?php else: ?>
                    <table id="hoursTable">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Event</th>
                                <th>Organization</th>
                                <th>Category</th>
                                <th>Hours</th>
                                <th>Status</th>
                                <th>Verified By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hour_entries as $entry): ?>
                                <tr>
                                    <td>
                                        <?php echo date('M d, Y', strtotime($entry['date_logged'])); ?>
                                        <div style="font-size: 0.8rem; color: #4a6b60;">
                                            <?php echo date('D', strtotime($entry['date_logged'])); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($entry['event_title']); ?></strong>
                                        <?php if ($entry['days_after_event'] > 0): ?>
                                            <div style="font-size: 0.8rem; color: #4a6b60;">
                                                <?php echo $entry['days_after_event']; ?> days after event
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($entry['organization_name']); ?></td>
                                    <td>
                                        <?php if ($entry['category_name']): ?>
                                            <span class="category-badge">
                                                <i class="fas fa-<?php echo $entry['category_icon'] ?? 'tag'; ?>"></i>
                                                <?php echo $entry['category_name']; ?>
                                            </span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo $entry['hours_logged']; ?></strong>
                                        <?php if ($entry['description']): ?>
                                            <i class="fas fa-info-circle" title="<?php echo htmlspecialchars($entry['description']); ?>" style="color: var(--primary); margin-left: 0.3rem;"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $entry['status']; ?>">
                                            <i class="fas fa-<?php 
                                                echo $entry['status'] == 'approved' ? 'check-circle' : 
                                                    ($entry['status'] == 'pending' ? 'clock' : 'times-circle'); 
                                            ?>"></i>
                                            <?php echo ucfirst($entry['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($entry['verified_by_name']): ?>
                                            <?php echo htmlspecialchars($entry['verified_by_name']); ?>
                                            <div style="font-size: 0.8rem; color: #4a6b60;">
                                                <?php echo $entry['verified_at'] ? date('M d, Y', strtotime($entry['verified_at'])) : ''; ?>
                                            </div>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 0.5rem;">
                                            <a href="view-hour.php?id=<?php echo $entry['hour_id']; ?>" class="btn-icon" style="width: 32px; height: 32px;">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($entry['status'] == 'pending'): ?>
                                                <a href="edit-hour.php?id=<?php echo $entry['hour_id']; ?>" class="btn-icon" style="width: 32px; height: 32px;">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="delete-hour.php?id=<?php echo $entry['hour_id']; ?>" class="btn-icon" style="width: 32px; height: 32px; border-color: var(--danger); color: var(--danger);" onclick="return confirm('Are you sure you want to delete this hour entry?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Right Sidebar Stats -->
            <div>
                <!-- Category Breakdown -->
                <div class="hours-table-container" style="margin-bottom: 2rem;">
                    <div class="table-header">
                        <div class="table-title">
                            <i class="fas fa-chart-pie"></i>
                            Hours by Category
                        </div>
                    </div>
                    
                    <?php if (empty($category_stats)): ?>
                        <div style="text-align: center; padding: 2rem; color: #4a6b60;">
                            No category data yet
                        </div>
                    <?php else: ?>
                        <?php foreach ($category_stats as $category): ?>
                            <div style="margin-bottom: 1rem;">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 0.3rem;">
                                    <span style="display: flex; align-items: center; gap: 0.5rem;">
                                        <i class="fas fa-<?php echo $category['icon'] ?? 'tag'; ?>" style="color: <?php echo $category['color'] ?? 'var(--primary)'; ?>;"></i>
                                        <span><?php echo $category['category_name'] ?? 'Uncategorized'; ?></span>
                                    </span>
                                    <span style="font-weight: 600;"><?php echo $category['total_hours']; ?> hrs</span>
                                </div>
                                <div class="progress">
                                    <div class="progress-bar" style="width: <?php echo ($category['total_hours'] / $hour_stats['total_approved_hours']) * 100; ?>%; background: <?php echo $category['color'] ?? 'var(--primary)'; ?>;"></div>
                                </div>
                                <div style="display: flex; justify-content: space-between; font-size: 0.8rem; color: #4a6b60;">
                                    <span><?php echo $category['event_count']; ?> events</span>
                                    <span>Avg. <?php echo number_format($category['avg_hours'], 1); ?> hrs</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Top Organizations -->
                <div class="hours-table-container" style="margin-bottom: 2rem;">
                    <div class="table-header">
                        <div class="table-title">
                            <i class="fas fa-building"></i>
                            Top Organizations
                        </div>
                    </div>
                    
                    <div class="org-list">
                        <?php if (empty($org_stats)): ?>
                            <div style="text-align: center; padding: 2rem; color: #4a6b60;">
                                No organization data yet
                            </div>
                        <?php else: ?>
                            <?php foreach ($org_stats as $org): ?>
                                <div class="org-item">
                                    <div class="org-info">
                                        <i class="fas fa-building" style="color: var(--primary);"></i>
                                        <span class="org-name"><?php echo htmlspecialchars($org['organization_name']); ?></span>
                                    </div>
                                    <div class="org-hours"><?php echo $org['total_hours']; ?> hrs</div>
                                </div>
                                <div style="font-size: 0.8rem; color: #4a6b60; padding-left: 2.5rem; margin-top: -0.5rem; margin-bottom: 0.5rem;">
                                    <?php echo $org['event_count']; ?> events • Last: <?php echo date('M d', strtotime($org['last_volunteered'])); ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="hours-table-container">
                    <div class="table-header">
                        <div class="table-title">
                            <i class="fas fa-bolt"></i>
                            Quick Stats
                        </div>
                    </div>
                    
                    <div class="quick-stats">
                        <div class="quick-stat">
                            <div class="quick-stat-value"><?php echo number_format($hour_stats['avg_hours_per_event'], 1); ?></div>
                            <div class="quick-stat-label">Avg Hours/Event</div>
                        </div>
                        <div class="quick-stat">
                            <div class="quick-stat-value"><?php echo $hour_stats['approved_entries'] + $hour_stats['pending_entries']; ?></div>
                            <div class="quick-stat-label">Total Entries</div>
                        </div>
                        <div class="quick-stat">
                            <div class="quick-stat-value"><?php echo $hour_stats['min_hours_event'] ?: 0; ?></div>
                            <div class="quick-stat-label">Min Hours</div>
                        </div>
                        <div class="quick-stat">
                            <div class="quick-stat-value"><?php echo $hour_stats['max_hours_event'] ?: 0; ?></div>
                            <div class="quick-stat-label">Max Hours</div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activity Timeline -->
                <?php if (!empty($recent_activity)): ?>
                    <div class="hours-table-container" style="margin-top: 2rem;">
                        <div class="table-header">
                            <div class="table-title">
                                <i class="fas fa-history"></i>
                                Recent Activity
                            </div>
                        </div>
                        
                        <div class="timeline">
                            <?php foreach ($recent_activity as $activity): ?>
                                <div class="timeline-item">
                                    <div class="timeline-date">
                                        <?php echo date('M d', strtotime($activity['created_at'])); ?>
                                    </div>
                                    <div class="timeline-content">
                                        <div class="timeline-title">
                                            <?php echo htmlspecialchars($activity['title']); ?>
                                        </div>
                                        <div class="timeline-meta">
                                            <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($activity['organization_name']); ?></span>
                                            <span><i class="fas fa-clock"></i> <?php echo $activity['hours_logged']; ?> hrs</span>
                                            <span class="status-badge status-<?php echo $activity['status']; ?>" style="padding: 0.1rem 0.5rem;">
                                                <?php echo ucfirst($activity['status']); ?>
                                            </span>
                                        </div>
                                        <?php if ($activity['verified_at']): ?>
                                            <div style="font-size: 0.8rem; color: var(--success); margin-top: 0.3rem;">
                                                <i class="fas fa-check-circle"></i> Verified on <?php echo date('M d', strtotime($activity['verified_at'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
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

        menuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        });

        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });

        // Chart initialization
        const ctx = document.getElementById('hoursChart').getContext('2d');
        
        // Prepare data from PHP
        const months = <?php echo json_encode(array_column($monthly_stats, 'month_name')); ?>;
        const approvedHours = <?php echo json_encode(array_column($monthly_stats, 'approved_hours')); ?>;
        const pendingHours = <?php echo json_encode(array_column($monthly_stats, 'pending_hours')); ?>;

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: months.reverse(),
                datasets: [{
                    label: 'Approved Hours',
                    data: approvedHours.reverse(),
                    backgroundColor: 'rgba(30, 111, 92, 0.8)',
                    borderColor: '#1e6f5c',
                    borderWidth: 1
                }, {
                    label: 'Pending Hours',
                    data: pendingHours.reverse(),
                    backgroundColor: 'rgba(232, 170, 66, 0.8)',
                    borderColor: '#e8aa42',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Hours'
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });

        // Table search functionality
        document.getElementById('tableSearch').addEventListener('keyup', function() {
            const searchText = this.value.toLowerCase();
            const table = document.getElementById('hoursTable');
            const rows = table.getElementsByTagName('tr');

            for (let i = 1; i < rows.length; i++) {
                const row = rows[i];
                const cells = row.getElementsByTagName('td');
                let found = false;
                
                for (let j = 0; j < cells.length; j++) {
                    const cell = cells[j];
                    if (cell && cell.textContent.toLowerCase().indexOf(searchText) > -1) {
                        found = true;
                        break;
                    }
                }
                
                row.style.display = found ? '' : 'none';
            }
        });

        // Print functionality
        document.querySelectorAll('[onclick="window.print()"]').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                window.print();
            });
        });

        // Tooltips for info icons
        document.querySelectorAll('.fa-info-circle').forEach(icon => {
            icon.addEventListener('mouseenter', function() {
                const title = this.getAttribute('title');
                if (title) {
                    // You could implement a custom tooltip here
                }
            });
        });

        // Confirm delete
        document.querySelectorAll('.btn-icon[onclick*="confirm"]').forEach(btn => {
            btn.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to delete this hour entry?')) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>