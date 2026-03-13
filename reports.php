<?php
// reports.php - Generate and view reports for organizer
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
$report_type = isset($_GET['type']) ? $_GET['type'] : 'overview';
$date_range = isset($_GET['range']) ? $_GET['range'] : 'this_month';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
$format = isset($_GET['format']) ? $_GET['format'] : 'html';
$unread_count = 0;

// Report data arrays
$overview_data = [];
$event_data = [];
$volunteer_data = [];
$hour_data = [];
$trend_data = [];
$category_data = [];
$top_volunteers = [];
$monthly_data = [];

try {
    // Get organizer details
    $stmt = $pdo->prepare("
        SELECT o.*, u.email, u.profile_picture
        FROM organizers o
        JOIN users u ON o.user_id = u.user_id
        WHERE o.organizer_id = ?
    ");
    $stmt->execute([$organizer_id]);
    $organizer_data = $stmt->fetch();
    
    if ($organizer_data) {
        $organizer = $organizer_data;
    }

    // Set date range based on selection
    switch ($date_range) {
        case 'today':
            $start_date = date('Y-m-d');
            $end_date = date('Y-m-d');
            break;
        case 'yesterday':
            $start_date = date('Y-m-d', strtotime('-1 day'));
            $end_date = date('Y-m-d', strtotime('-1 day'));
            break;
        case 'this_week':
            $start_date = date('Y-m-d', strtotime('monday this week'));
            $end_date = date('Y-m-d');
            break;
        case 'last_week':
            $start_date = date('Y-m-d', strtotime('monday last week'));
            $end_date = date('Y-m-d', strtotime('sunday last week'));
            break;
        case 'this_month':
            $start_date = date('Y-m-01');
            $end_date = date('Y-m-t');
            break;
        case 'last_month':
            $start_date = date('Y-m-01', strtotime('first day of last month'));
            $end_date = date('Y-m-t', strtotime('last day of last month'));
            break;
        case 'this_quarter':
            $quarter = ceil(date('n') / 3);
            $start_date = date('Y-' . (($quarter - 1) * 3 + 1) . '-01');
            $end_date = date('Y-m-t', strtotime($start_date . ' +2 months'));
            break;
        case 'this_year':
            $start_date = date('Y-01-01');
            $end_date = date('Y-12-31');
            break;
        case 'last_year':
            $start_date = date('Y-01-01', strtotime('-1 year'));
            $end_date = date('Y-12-31', strtotime('-1 year'));
            break;
        case 'custom':
            // Keep user-provided dates
            break;
    }

    // Get all events for dropdown
    $stmt = $pdo->prepare("
        SELECT event_id, title, event_date 
        FROM events 
        WHERE organizer_id = ? 
        ORDER BY event_date DESC
    ");
    $stmt->execute([$organizer_id]);
    $events = $stmt->fetchAll();

    // =====================================================
    // OVERVIEW REPORT
    // =====================================================
    if ($report_type == 'overview') {
        // Summary statistics
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(DISTINCT e.event_id) as total_events,
                COUNT(DISTINCT CASE WHEN e.event_date >= CURDATE() THEN e.event_id END) as upcoming_events,
                COUNT(DISTINCT CASE WHEN e.event_date < CURDATE() AND e.status = 'completed' THEN e.event_id END) as completed_events,
                COUNT(DISTINCT er.volunteer_id) as total_volunteers,
                COUNT(DISTINCT CASE WHEN er.registration_date >= ? THEN er.volunteer_id END) as new_volunteers,
                COUNT(er.registration_id) as total_registrations,
                COALESCE(SUM(er.hours_earned), 0) as total_hours,
                COALESCE(AVG(r.rating), 0) as avg_rating,
                COUNT(DISTINCT CASE WHEN er.status = 'attended' THEN er.volunteer_id END) as active_volunteers
            FROM events e
            LEFT JOIN event_registrations er ON e.event_id = er.event_id
            LEFT JOIN reviews r ON e.event_id = r.event_id
            WHERE e.organizer_id = ?
        ");
        $stmt->execute([$start_date, $organizer_id]);
        $overview_data = $stmt->fetch();

        // Monthly trend for the year
        $stmt = $pdo->prepare("
            SELECT 
                DATE_FORMAT(e.event_date, '%Y-%m') as month,
                DATE_FORMAT(e.event_date, '%b %Y') as month_name,
                COUNT(DISTINCT e.event_id) as event_count,
                COUNT(DISTINCT er.volunteer_id) as volunteer_count,
                COALESCE(SUM(er.hours_earned), 0) as hours_logged,
                COUNT(er.registration_id) as registrations
            FROM events e
            LEFT JOIN event_registrations er ON e.event_id = er.event_id AND er.status = 'attended'
            WHERE e.organizer_id = ? AND e.event_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(e.event_date, '%Y-%m')
            ORDER BY month ASC
        ");
        $stmt->execute([$organizer_id]);
        $monthly_data = $stmt->fetchAll();

        // Category breakdown
        $stmt = $pdo->prepare("
            SELECT 
                c.category_name,
                c.color,
                c.icon,
                COUNT(DISTINCT e.event_id) as event_count,
                COUNT(DISTINCT er.volunteer_id) as volunteer_count,
                COALESCE(SUM(er.hours_earned), 0) as total_hours
            FROM categories c
            LEFT JOIN events e ON c.category_id = e.category_id AND e.organizer_id = ?
            LEFT JOIN event_registrations er ON e.event_id = er.event_id AND er.status = 'attended'
            WHERE c.is_active = 1
            GROUP BY c.category_id
            HAVING event_count > 0
            ORDER BY event_count DESC
        ");
        $stmt->execute([$organizer_id]);
        $category_data = $stmt->fetchAll();

        // Top volunteers
        $stmt = $pdo->prepare("
            SELECT 
                v.volunteer_id,
                v.full_name,
                v.total_hours,
                v.rating,
                COUNT(DISTINCT er.event_id) as events_attended,
                SUM(er.hours_earned) as hours_with_us,
                MAX(e.event_date) as last_event
            FROM volunteers v
            JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
            JOIN events e ON er.event_id = e.event_id
            WHERE e.organizer_id = ? AND er.status = 'attended'
            GROUP BY v.volunteer_id
            ORDER BY hours_with_us DESC
            LIMIT 10
        ");
        $stmt->execute([$organizer_id]);
        $top_volunteers = $stmt->fetchAll();
    }

    // =====================================================
    // EVENTS REPORT
    // =====================================================
    elseif ($report_type == 'events') {
        $event_where = "";
        $event_params = [$organizer_id];
        
        if ($event_id > 0) {
            $event_where = " AND e.event_id = ?";
            $event_params[] = $event_id;
        }

        // Event performance summary
        $stmt = $pdo->prepare("
            SELECT 
                e.event_id,
                e.title,
                e.event_date,
                e.max_volunteers,
                e.current_volunteers,
                e.status,
                COUNT(DISTINCT er.volunteer_id) as registered_count,
                COUNT(DISTINCT CASE WHEN er.status = 'attended' THEN er.volunteer_id END) as attended_count,
                COALESCE(SUM(CASE WHEN er.status = 'attended' THEN er.hours_earned END), 0) as total_hours,
                COALESCE(AVG(r.rating), 0) as avg_rating,
                COUNT(DISTINCT r.review_id) as review_count,
                (COUNT(DISTINCT er.volunteer_id) / e.max_volunteers * 100) as fill_rate
            FROM events e
            LEFT JOIN event_registrations er ON e.event_id = er.event_id
            LEFT JOIN reviews r ON e.event_id = r.event_id
            WHERE e.organizer_id = ? $event_where
            GROUP BY e.event_id
            ORDER BY e.event_date DESC
        ");
        $stmt->execute($event_params);
        $event_data = $stmt->fetchAll();

        // Event with highest attendance
        $stmt = $pdo->prepare("
            SELECT e.title, COUNT(er.volunteer_id) as count
            FROM events e
            JOIN event_registrations er ON e.event_id = er.event_id
            WHERE e.organizer_id = ? AND er.status = 'attended'
            GROUP BY e.event_id
            ORDER BY count DESC
            LIMIT 1
        ");
        $stmt->execute([$organizer_id]);
        $most_popular = $stmt->fetch();

        // Event with highest rating
        $stmt = $pdo->prepare("
            SELECT e.title, AVG(r.rating) as rating
            FROM events e
            JOIN reviews r ON e.event_id = r.event_id
            WHERE e.organizer_id = ?
            GROUP BY e.event_id
            ORDER BY rating DESC
            LIMIT 1
        ");
        $stmt->execute([$organizer_id]);
        $highest_rated = $stmt->fetch();
    }

    // =====================================================
    // VOLUNTEERS REPORT
    // =====================================================
    elseif ($report_type == 'volunteers') {
        // Volunteer statistics
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(DISTINCT v.volunteer_id) as total_volunteers,
                COUNT(DISTINCT CASE WHEN er.registration_date >= ? THEN v.volunteer_id END) as new_volunteers,
                COUNT(DISTINCT CASE WHEN v.total_hours >= 50 THEN v.volunteer_id END) as active_volunteers,
                COUNT(DISTINCT CASE WHEN v.total_hours >= 100 THEN v.volunteer_id END) as expert_volunteers,
                COALESCE(AVG(v.rating), 0) as avg_rating,
                COUNT(DISTINCT er.event_id) as total_participations,
                COALESCE(SUM(er.hours_earned), 0) as total_hours
            FROM volunteers v
            LEFT JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
            LEFT JOIN events e ON er.event_id = e.event_id AND e.organizer_id = ?
            WHERE e.organizer_id = ? OR e.organizer_id IS NULL
        ");
        $stmt->execute([$start_date, $organizer_id, $organizer_id]);
        $volunteer_data = $stmt->fetch();

        // Volunteer retention
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(DISTINCT v.volunteer_id) as one_time,
                COUNT(DISTINCT CASE WHEN event_count >= 2 AND event_count <= 3 THEN v.volunteer_id END) as occasional,
                COUNT(DISTINCT CASE WHEN event_count >= 4 AND event_count <= 6 THEN v.volunteer_id END) as regular,
                COUNT(DISTINCT CASE WHEN event_count >= 7 THEN v.volunteer_id END) as core
            FROM (
                SELECT v.volunteer_id, COUNT(DISTINCT e.event_id) as event_count
                FROM volunteers v
                JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
                JOIN events e ON er.event_id = e.event_id
                WHERE e.organizer_id = ? AND er.status = 'attended'
                GROUP BY v.volunteer_id
            ) as stats
        ");
        $stmt->execute([$organizer_id]);
        $retention_data = $stmt->fetch();

        // Geographic distribution
        $stmt = $pdo->prepare("
            SELECT 
                v.city,
                COUNT(DISTINCT v.volunteer_id) as volunteer_count,
                COUNT(DISTINCT er.event_id) as event_count,
                SUM(er.hours_earned) as total_hours
            FROM volunteers v
            JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
            JOIN events e ON er.event_id = e.event_id
            WHERE e.organizer_id = ? AND er.status = 'attended' AND v.city IS NOT NULL
            GROUP BY v.city
            ORDER BY volunteer_count DESC
            LIMIT 10
        ");
        $stmt->execute([$organizer_id]);
        $geo_data = $stmt->fetchAll();
    }

    // =====================================================
    // HOURS REPORT
    // =====================================================
    elseif ($report_type == 'hours') {
        // Hours summary
        $stmt = $pdo->prepare("
            SELECT 
                COALESCE(SUM(er.hours_earned), 0) as total_hours,
                AVG(er.hours_earned) as avg_hours_per_event,
                MAX(er.hours_earned) as max_hours_single,
                COUNT(DISTINCT er.volunteer_id) as volunteers_with_hours,
                COUNT(DISTINCT CASE WHEN er.hours_earned >= 10 THEN er.volunteer_id END) as high_contributors
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE e.organizer_id = ? AND er.status = 'attended'
            AND e.event_date BETWEEN ? AND ?
        ");
        $stmt->execute([$organizer_id, $start_date, $end_date]);
        $hour_data = $stmt->fetch();

        // Daily hours trend
        $stmt = $pdo->prepare("
            SELECT 
                DATE(er.verified_at) as date,
                COUNT(DISTINCT er.volunteer_id) as volunteer_count,
                SUM(er.hours_earned) as hours_logged
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE e.organizer_id = ? AND er.status = 'attended'
            AND er.verified_at BETWEEN ? AND ?
            GROUP BY DATE(er.verified_at)
            ORDER BY date ASC
        ");
        $stmt->execute([$organizer_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        $trend_data = $stmt->fetchAll();

        // Hours by event
        $stmt = $pdo->prepare("
            SELECT 
                e.title,
                COUNT(DISTINCT er.volunteer_id) as volunteers,
                SUM(er.hours_earned) as total_hours,
                AVG(er.hours_earned) as avg_hours
            FROM events e
            JOIN event_registrations er ON e.event_id = er.event_id
            WHERE e.organizer_id = ? AND er.status = 'attended'
            AND e.event_date BETWEEN ? AND ?
            GROUP BY e.event_id
            ORDER BY total_hours DESC
            LIMIT 10
        ");
        $stmt->execute([$organizer_id, $start_date, $end_date]);
        $event_hours = $stmt->fetchAll();
    }

    // Count unread notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as unread FROM notifications 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_data = $stmt->fetch();
    $unread_count = $unread_data['unread'] ?? 0;

    // =====================================================
    // EXPORT HANDLING (CSV/PDF)
    // =====================================================
    if ($format == 'csv') {
        $filename = 'report_' . $report_type . '_' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // Add headers based on report type
        if ($report_type == 'overview') {
            fputcsv($output, ['Metric', 'Value']);
            fputcsv($output, ['Total Events', $overview_data['total_events'] ?? 0]);
            fputcsv($output, ['Upcoming Events', $overview_data['upcoming_events'] ?? 0]);
            fputcsv($output, ['Completed Events', $overview_data['completed_events'] ?? 0]);
            fputcsv($output, ['Total Volunteers', $overview_data['total_volunteers'] ?? 0]);
            fputcsv($output, ['New Volunteers', $overview_data['new_volunteers'] ?? 0]);
            fputcsv($output, ['Total Registrations', $overview_data['total_registrations'] ?? 0]);
            fputcsv($output, ['Total Hours', $overview_data['total_hours'] ?? 0]);
            fputcsv($output, ['Average Rating', number_format($overview_data['avg_rating'] ?? 0, 2)]);
            
            fputcsv($output, []);
            fputcsv($output, ['Monthly Trend']);
            fputcsv($output, ['Month', 'Events', 'Volunteers', 'Hours']);
            foreach ($monthly_data as $row) {
                fputcsv($output, [
                    $row['month_name'],
                    $row['event_count'],
                    $row['volunteer_count'],
                    $row['hours_logged']
                ]);
            }
        }
        elseif ($report_type == 'events') {
            fputcsv($output, ['Event', 'Date', 'Registered', 'Attended', 'Hours', 'Rating', 'Fill Rate']);
            foreach ($event_data as $row) {
                fputcsv($output, [
                    $row['title'],
                    $row['event_date'],
                    $row['registered_count'],
                    $row['attended_count'],
                    $row['total_hours'],
                    number_format($row['avg_rating'], 2),
                    round($row['fill_rate'], 1) . '%'
                ]);
            }
        }
        elseif ($report_type == 'volunteers') {
            fputcsv($output, ['Volunteer', 'Total Hours', 'Events', 'Rating', 'Last Event']);
            // You'd need to fetch detailed volunteer data here
        }
        elseif ($report_type == 'hours') {
            fputcsv($output, ['Date', 'Volunteers', 'Hours Logged']);
            foreach ($trend_data as $row) {
                fputcsv($output, [
                    $row['date'],
                    $row['volunteer_count'],
                    $row['hours_logged']
                ]);
            }
        }
        
        fclose($output);
        exit();
    }

} catch(PDOException $e) {
    error_log("Reports error: " . $e->getMessage());
    $error_message = "An error occurred generating the report.";
    
    // Ensure variables are defined
    $organizer = $organizer ?? ['organization_name' => 'Organization'];
    $unread_count = $unread_count ?? 0;
}

// Helper function to format numbers
function formatNumber($num) {
    if ($num >= 1000000) {
        return round($num / 1000000, 1) . 'M';
    } elseif ($num >= 1000) {
        return round($num / 1000, 1) . 'K';
    }
    return $num;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Volunteer Connect</title>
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
        
        /* Report Navigation */
        .report-nav {
            background: white;
            border-radius: 60px;
            padding: 0.5rem;
            margin-bottom: 2rem;
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .report-nav-item {
            padding: 1rem 2rem;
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
            flex: 1;
            justify-content: center;
        }
        
        .report-nav-item:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .report-nav-item.active {
            background: var(--primary);
            color: white;
        }
        
        /* Filter Bar */
        .filter-bar {
            background: white;
            border-radius: 60px;
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .filter-group {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .filter-select {
            padding: 0.6rem 1.2rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            outline: none;
            background: white;
            color: #4a6b60;
            cursor: pointer;
            min-width: 150px;
        }
        
        .filter-select:focus {
            border-color: var(--primary);
        }
        
        .date-input {
            padding: 0.6rem 1.2rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            outline: none;
        }
        
        .date-input:focus {
            border-color: var(--primary);
        }
        
        /* Report Cards */
        .report-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .report-card {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
        }
        
        .report-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30,111,92,0.15);
        }
        
        .card-title {
            color: var(--primary);
            font-size: 1.1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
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
        
        canvas {
            width: 100%;
            height: 300px;
        }
        
        /* Data Table */
        .data-table-container {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            overflow-x: auto;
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
        
        tr:hover td {
            background: var(--light-bg);
        }
        
        /* Progress Bar */
        .progress-bar {
            height: 8px;
            background: var(--light-bg);
            border-radius: 40px;
            overflow: hidden;
            width: 100px;
        }
        
        .progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 40px;
        }
        
        /* Rating Stars */
        .rating-stars {
            color: gold;
        }
        
        /* Category Tags */
        .category-tag {
            display: inline-block;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            color: white;
        }
        
        /* Export Options */
        .export-options {
            display: flex;
            gap: 0.5rem;
            margin-left: auto;
        }
        
        .export-btn {
            padding: 0.6rem 1.2rem;
            border: 2px solid var(--primary);
            border-radius: 40px;
            background: transparent;
            color: var(--primary);
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }
        
        .export-btn:hover {
            background: var(--primary);
            color: white;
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
            
            .report-nav {
                flex-direction: column;
            }
            
            .filter-bar {
                flex-direction: column;
                align-items: stretch;
            }
            
            .filter-group {
                flex-direction: column;
                width: 100%;
            }
            
            .filter-select, .date-input {
                width: 100%;
            }
            
            .export-options {
                margin-left: 0;
                width: 100%;
                justify-content: center;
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
            
            .header-actions {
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
                <a href="create-event.php">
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
                    <span>Approvals</span>
                </a>
            </li>
            <li>
                <a href="reports.php" class="active">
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
            <div>
                <h1>📊 Reports & Analytics</h1>
                <p>View insights about your events and volunteers</p>
            </div>
            <div class="header-actions">
                <div class="export-options">
                    <a href="?type=<?php echo $report_type; ?>&range=<?php echo $date_range; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&event_id=<?php echo $event_id; ?>&format=csv" class="export-btn">
                        <i class="fas fa-file-csv"></i> CSV
                    </a>
                    <a href="?type=<?php echo $report_type; ?>&range=<?php echo $date_range; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&event_id=<?php echo $event_id; ?>&format=pdf" class="export-btn">
                        <i class="fas fa-file-pdf"></i> PDF
                    </a>
                    <button class="export-btn" onclick="window.print()">
                        <i class="fas fa-print"></i> Print
                    </button>
                </div>
            </div>
        </div>

        <!-- Report Navigation -->
        <div class="report-nav">
            <a href="?type=overview&range=<?php echo $date_range; ?>" class="report-nav-item <?php echo $report_type == 'overview' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i> Overview
            </a>
            <a href="?type=events&range=<?php echo $date_range; ?>" class="report-nav-item <?php echo $report_type == 'events' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i> Events
            </a>
            <a href="?type=volunteers&range=<?php echo $date_range; ?>" class="report-nav-item <?php echo $report_type == 'volunteers' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i> Volunteers
            </a>
            <a href="?type=hours&range=<?php echo $date_range; ?>" class="report-nav-item <?php echo $report_type == 'hours' ? 'active' : ''; ?>">
                <i class="fas fa-clock"></i> Hours
            </a>
        </div>

        <!-- Filter Bar -->
        <form method="GET" class="filter-bar">
            <input type="hidden" name="type" value="<?php echo $report_type; ?>">
            
            <div class="filter-group">
                <select name="range" class="filter-select" onchange="this.form.submit()">
                    <option value="today" <?php echo $date_range == 'today' ? 'selected' : ''; ?>>Today</option>
                    <option value="yesterday" <?php echo $date_range == 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                    <option value="this_week" <?php echo $date_range == 'this_week' ? 'selected' : ''; ?>>This Week</option>
                    <option value="last_week" <?php echo $date_range == 'last_week' ? 'selected' : ''; ?>>Last Week</option>
                    <option value="this_month" <?php echo $date_range == 'this_month' ? 'selected' : ''; ?>>This Month</option>
                    <option value="last_month" <?php echo $date_range == 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                    <option value="this_quarter" <?php echo $date_range == 'this_quarter' ? 'selected' : ''; ?>>This Quarter</option>
                    <option value="this_year" <?php echo $date_range == 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    <option value="last_year" <?php echo $date_range == 'last_year' ? 'selected' : ''; ?>>Last Year</option>
                    <option value="custom" <?php echo $date_range == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                </select>
                
                <?php if ($date_range == 'custom'): ?>
                    <input type="date" name="start_date" class="date-input" value="<?php echo $start_date; ?>">
                    <input type="date" name="end_date" class="date-input" value="<?php echo $end_date; ?>">
                <?php endif; ?>
                
                <?php if ($report_type == 'events'): ?>
                    <select name="event_id" class="filter-select" onchange="this.form.submit()">
                        <option value="0">All Events</option>
                        <?php foreach ($events as $event): ?>
                            <option value="<?php echo $event['event_id']; ?>" <?php echo $event_id == $event['event_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($event['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            
            <div class="filter-group">
                <button type="submit" class="btn btn-primary">Apply Filters</button>
            </div>
        </form>

        <!-- Report Content -->
        <?php if ($report_type == 'overview'): ?>
            <!-- Overview Report -->
            <div class="report-grid">
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-calendar-check"></i> Events</div>
                    <div class="stat-value"><?php echo $overview_data['total_events'] ?? 0; ?></div>
                    <div class="stat-label">Total Events</div>
                    <div style="display: flex; justify-content: space-between; margin-top: 1rem;">
                        <span><i class="fas fa-clock" style="color: var(--warning);"></i> <?php echo $overview_data['upcoming_events'] ?? 0; ?> Upcoming</span>
                        <span><i class="fas fa-check-circle" style="color: var(--success);"></i> <?php echo $overview_data['completed_events'] ?? 0; ?> Completed</span>
                    </div>
                </div>
                
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-users"></i> Volunteers</div>
                    <div class="stat-value"><?php echo formatNumber($overview_data['total_volunteers'] ?? 0); ?></div>
                    <div class="stat-label">Total Volunteers</div>
                    <div style="display: flex; justify-content: space-between; margin-top: 1rem;">
                        <span><i class="fas fa-star" style="color: gold;"></i> <?php echo $overview_data['new_volunteers'] ?? 0; ?> New</span>
                        <span><i class="fas fa-bolt" style="color: var(--primary);"></i> <?php echo $overview_data['active_volunteers'] ?? 0; ?> Active</span>
                    </div>
                </div>
                
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-clock"></i> Hours</div>
                    <div class="stat-value"><?php echo formatNumber($overview_data['total_hours'] ?? 0); ?></div>
                    <div class="stat-label">Total Hours Contributed</div>
                    <div style="margin-top: 1rem;">
                        <i class="fas fa-ticket-alt"></i> <?php echo $overview_data['total_registrations'] ?? 0; ?> Total Registrations
                    </div>
                </div>
                
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-star"></i> Rating</div>
                    <div class="stat-value"><?php echo number_format($overview_data['avg_rating'] ?? 0, 1); ?></div>
                    <div class="stat-label">Average Rating</div>
                    <div class="rating-stars" style="margin-top: 1rem;">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star<?php echo $i <= round($overview_data['avg_rating'] ?? 0) ? '' : '-o'; ?>"></i>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <!-- Monthly Trend Chart -->
            <?php if (!empty($monthly_data)): ?>
            <div class="chart-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-chart-line"></i>
                        Monthly Activity Trend
                    </div>
                </div>
                <canvas id="trendChart"></canvas>
            </div>
            <?php endif; ?>

            <!-- Category Breakdown -->
            <?php if (!empty($category_data)): ?>
            <div class="chart-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-chart-pie"></i>
                        Events by Category
                    </div>
                </div>
                <canvas id="categoryChart"></canvas>
            </div>
            <?php endif; ?>

            <!-- Top Volunteers -->
            <?php if (!empty($top_volunteers)): ?>
            <div class="data-table-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-trophy"></i>
                        Top Volunteers
                    </div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Volunteer</th>
                            <th>Events</th>
                            <th>Hours</th>
                            <th>Rating</th>
                            <th>Last Event</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_volunteers as $index => $volunteer): ?>
                            <tr>
                                <td>
                                    <?php if ($index == 0) echo '<i class="fas fa-crown" style="color: gold;"></i> '; ?>
                                    <?php echo htmlspecialchars($volunteer['full_name']); ?>
                                </td>
                                <td><?php echo $volunteer['events_attended']; ?></td>
                                <td><strong><?php echo $volunteer['hours_with_us']; ?></strong> hrs</td>
                                <td><?php echo number_format($volunteer['rating'], 1); ?> ★</td>
                                <td><?php echo $volunteer['last_event'] ? date('M d', strtotime($volunteer['last_event'])) : 'N/A'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

        <?php elseif ($report_type == 'events'): ?>
            <!-- Events Report -->
            <div class="report-grid">
                <div class="report-card">
                    <div class="card-title">Most Popular Event</div>
                    <div class="stat-value"><?php echo $most_popular['title'] ?? 'N/A'; ?></div>
                    <div class="stat-label"><?php echo $most_popular['count'] ?? 0; ?> volunteers</div>
                </div>
                <div class="report-card">
                    <div class="card-title">Highest Rated</div>
                    <div class="stat-value"><?php echo $highest_rated['title'] ?? 'N/A'; ?></div>
                    <div class="stat-label"><?php echo number_format($highest_rated['rating'] ?? 0, 1); ?> ★ rating</div>
                </div>
            </div>

            <div class="data-table-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-calendar-alt"></i>
                        Event Performance
                    </div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Date</th>
                            <th>Registered</th>
                            <th>Attended</th>
                            <th>Hours</th>
                            <th>Rating</th>
                            <th>Fill Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($event_data as $event): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($event['title']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($event['event_date'])); ?></td>
                                <td><?php echo $event['registered_count']; ?></td>
                                <td><?php echo $event['attended_count']; ?></td>
                                <td><?php echo $event['total_hours']; ?></td>
                                <td>
                                    <?php if ($event['avg_rating'] > 0): ?>
                                        <?php echo number_format($event['avg_rating'], 1); ?> ★
                                        <div class="stat-label">(<?php echo $event['review_count']; ?> reviews)</div>
                                    <?php else: ?>
                                        No ratings
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                                        <div class="progress-bar">
                                            <div class="progress-fill" style="width: <?php echo min(100, $event['fill_rate']); ?>%;"></div>
                                        </div>
                                        <?php echo round($event['fill_rate'], 1); ?>%
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($report_type == 'volunteers'): ?>
            <!-- Volunteers Report -->
            <div class="report-grid">
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-users"></i> Total Volunteers</div>
                    <div class="stat-value"><?php echo formatNumber($volunteer_data['total_volunteers'] ?? 0); ?></div>
                </div>
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-star"></i> New (30d)</div>
                    <div class="stat-value"><?php echo $volunteer_data['new_volunteers'] ?? 0; ?></div>
                </div>
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-bolt"></i> Active</div>
                    <div class="stat-value"><?php echo $volunteer_data['active_volunteers'] ?? 0; ?></div>
                </div>
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-crown"></i> Expert</div>
                    <div class="stat-value"><?php echo $volunteer_data['expert_volunteers'] ?? 0; ?></div>
                </div>
            </div>

            <!-- Retention Chart -->
            <?php if (!empty($retention_data)): ?>
            <div class="chart-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-chart-pie"></i>
                        Volunteer Retention
                    </div>
                </div>
                <canvas id="retentionChart"></canvas>
            </div>
            <?php endif; ?>

            <!-- Geographic Distribution -->
            <?php if (!empty($geo_data)): ?>
            <div class="data-table-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Top Cities
                    </div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>City</th>
                            <th>Volunteers</th>
                            <th>Events</th>
                            <th>Hours</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($geo_data as $city): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($city['city']); ?></td>
                                <td><?php echo $city['volunteer_count']; ?></td>
                                <td><?php echo $city['event_count']; ?></td>
                                <td><?php echo $city['total_hours']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

        <?php elseif ($report_type == 'hours'): ?>
            <!-- Hours Report -->
            <div class="report-grid">
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-clock"></i> Total Hours</div>
                    <div class="stat-value"><?php echo $hour_data['total_hours'] ?? 0; ?></div>
                </div>
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-chart-line"></i> Avg per Event</div>
                    <div class="stat-value"><?php echo number_format($hour_data['avg_hours_per_event'] ?? 0, 1); ?></div>
                </div>
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-rocket"></i> Max Single</div>
                    <div class="stat-value"><?php echo $hour_data['max_hours_single'] ?? 0; ?></div>
                </div>
                <div class="report-card">
                    <div class="card-title"><i class="fas fa-users"></i> Contributors</div>
                    <div class="stat-value"><?php echo $hour_data['volunteers_with_hours'] ?? 0; ?></div>
                </div>
            </div>

            <!-- Hours Trend Chart -->
            <?php if (!empty($trend_data)): ?>
            <div class="chart-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-chart-line"></i>
                        Daily Hours Trend
                    </div>
                </div>
                <canvas id="hoursTrendChart"></canvas>
            </div>
            <?php endif; ?>

            <!-- Hours by Event -->
            <?php if (!empty($event_hours)): ?>
            <div class="data-table-container">
                <div class="chart-header">
                    <div class="chart-title">
                        <i class="fas fa-chart-bar"></i>
                        Hours by Event
                    </div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Volunteers</th>
                            <th>Total Hours</th>
                            <th>Avg Hours</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($event_hours as $event): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($event['title']); ?></td>
                                <td><?php echo $event['volunteers']; ?></td>
                                <td><strong><?php echo $event['total_hours']; ?></strong></td>
                                <td><?php echo number_format($event['avg_hours'], 1); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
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

        // Charts
        <?php if (!empty($monthly_data) && $report_type == 'overview'): ?>
        // Monthly Trend Chart
        const trendCtx = document.getElementById('trendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($monthly_data, 'month_name')); ?>,
                datasets: [{
                    label: 'Events',
                    data: <?php echo json_encode(array_column($monthly_data, 'event_count')); ?>,
                    borderColor: '#1e6f5c',
                    backgroundColor: 'rgba(30, 111, 92, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Volunteers',
                    data: <?php echo json_encode(array_column($monthly_data, 'volunteer_count')); ?>,
                    borderColor: '#e8aa42',
                    backgroundColor: 'rgba(232, 170, 66, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Events'
                        }
                    },
                    y1: {
                        beginAtZero: true,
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

        // Category Chart
        const categoryCtx = document.getElementById('categoryChart').getContext('2d');
        new Chart(categoryCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_column($category_data, 'category_name')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($category_data, 'event_count')); ?>,
                    backgroundColor: <?php echo json_encode(array_column($category_data, 'color')); ?>,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
        <?php endif; ?>

        <?php if (!empty($retention_data) && $report_type == 'volunteers'): ?>
        // Retention Chart
        const retentionCtx = document.getElementById('retentionChart').getContext('2d');
        new Chart(retentionCtx, {
            type: 'pie',
            data: {
                labels: ['One-Time', 'Occasional (2-3)', 'Regular (4-6)', 'Core (7+)'],
                datasets: [{
                    data: [
                        <?php echo $retention_data['one_time'] ?? 0; ?>,
                        <?php echo $retention_data['occasional'] ?? 0; ?>,
                        <?php echo $retention_data['regular'] ?? 0; ?>,
                        <?php echo $retention_data['core'] ?? 0; ?>
                    ],
                    backgroundColor: ['#95a5a6', '#3498db', '#f39c12', '#2ecc71'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
        <?php endif; ?>

        <?php if (!empty($trend_data) && $report_type == 'hours'): ?>
        // Hours Trend Chart
        const hoursCtx = document.getElementById('hoursTrendChart').getContext('2d');
        new Chart(hoursCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($trend_data, 'date')); ?>,
                datasets: [{
                    label: 'Hours Logged',
                    data: <?php echo json_encode(array_column($trend_data, 'hours_logged')); ?>,
                    backgroundColor: '#1e6f5c',
                    borderRadius: 8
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
                }
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>