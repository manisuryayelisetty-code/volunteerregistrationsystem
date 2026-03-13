<?php
// volunteers-list.php - View and manage all volunteers for organizer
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
$volunteers = [];
$events = [];
$skills_list = [];
$stats = [];
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$skill_filter = isset($_GET['skill']) ? (int)$_GET['skill'] : 0;
$event_filter = isset($_GET['event']) ? (int)$_GET['event'] : 0;
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'hours_desc';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 20;
$success_message = '';
$error_message = '';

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

    // Get all events for filter dropdown
    $stmt = $pdo->prepare("
        SELECT event_id, title, event_date 
        FROM events 
        WHERE organizer_id = ? 
        ORDER BY event_date DESC
    ");
    $stmt->execute([$organizer_id]);
    $events = $stmt->fetchAll();

    // Get all skills for filter dropdown
    $stmt = $pdo->query("SELECT skill_id, skill_name FROM skills ORDER BY skill_name");
    $skills_list = $stmt->fetchAll();

    // Get volunteer statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT v.volunteer_id) as total_volunteers,
            COUNT(DISTINCT CASE WHEN v.total_hours >= 50 THEN v.volunteer_id END) as active_volunteers,
            COUNT(DISTINCT CASE WHEN er.registration_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN v.volunteer_id END) as new_volunteers,
            COALESCE(SUM(er.hours_earned), 0) as total_hours,
            COALESCE(AVG(v.rating), 0) as avg_rating,
            COUNT(DISTINCT er.event_id) as total_participations
        FROM volunteers v
        LEFT JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
        LEFT JOIN events e ON er.event_id = e.event_id AND e.organizer_id = ?
        WHERE e.organizer_id = ? OR e.organizer_id IS NULL
    ");
    $stmt->execute([$organizer_id, $organizer_id]);
    $stats_data = $stmt->fetch();
    
    if ($stats_data) {
        $stats = $stats_data;
    }

    // Build query for volunteers
    $where_conditions = ["1=1"];
    $params = [];

    // Filter by volunteers who have participated in organizer's events
    if ($filter == 'participated') {
        $where_conditions[] = "v.volunteer_id IN (SELECT DISTINCT volunteer_id FROM event_registrations er JOIN events e ON er.event_id = e.event_id WHERE e.organizer_id = ?)";
        $params[] = $organizer_id;
    } elseif ($filter == 'active') {
        $where_conditions[] = "v.total_hours >= 50";
    } elseif ($filter == 'new') {
        $where_conditions[] = "v.volunteer_id IN (SELECT DISTINCT volunteer_id FROM event_registrations er JOIN events e ON er.event_id = e.event_id WHERE e.organizer_id = ? AND er.registration_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY))";
        $params[] = $organizer_id;
    } elseif ($filter == 'verified') {
        $where_conditions[] = "v.is_verified = 1";
    }

    // Apply search
    if (!empty($search)) {
        $where_conditions[] = "(v.full_name LIKE ? OR v.email LIKE ? OR v.phone LIKE ? OR v.city LIKE ? OR v.skills LIKE ?)";
        $search_term = "%$search%";
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
    }

    // Apply skill filter
    if ($skill_filter > 0) {
        $where_conditions[] = "v.volunteer_id IN (SELECT volunteer_id FROM volunteer_skills WHERE skill_id = ?)";
        $params[] = $skill_filter;
    }

    // Apply event filter
    if ($event_filter > 0) {
        $where_conditions[] = "v.volunteer_id IN (SELECT volunteer_id FROM event_registrations WHERE event_id = ?)";
        $params[] = $event_filter;
    }

    // Count total volunteers for pagination
    $count_sql = "SELECT COUNT(DISTINCT v.volunteer_id) as total FROM volunteers v LEFT JOIN users u ON v.user_id = u.user_id WHERE " . implode(" AND ", $where_conditions);
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_volunteers = $stmt->fetchColumn(); // Fixed: fetch()['total'] to fetchColumn()
    $total_pages = ceil($total_volunteers / $per_page);
    $offset = ($page - 1) * $per_page;

    // Apply sorting
    switch ($sort) {
        case 'name_asc':
            $order_by = "v.full_name ASC";
            break;
        case 'name_desc':
            $order_by = "v.full_name DESC";
            break;
        case 'hours_desc':
            $order_by = "v.total_hours DESC";
            break;
        case 'hours_asc':
            $order_by = "v.total_hours ASC";
            break;
        case 'rating_desc':
            $order_by = "v.rating DESC";
            break;
        case 'rating_asc':
            $order_by = "v.rating ASC";
            break;
        case 'recent':
            $order_by = "u.created_at DESC";
            break;
        default:
            $order_by = "v.total_hours DESC";
    }

    // Get volunteers with details
    $sql = "
        SELECT 
            v.*,
            u.email,
            u.profile_picture,
            u.created_at as joined_date,
            u.last_login,
            u.is_active,
            COUNT(DISTINCT er.event_id) as events_participated,
            COALESCE(SUM(CASE WHEN e.organizer_id = ? THEN er.hours_earned ELSE 0 END), 0) as hours_with_us,
            COUNT(DISTINCT CASE WHEN e.organizer_id = ? THEN e.event_id END) as events_with_us,
            GROUP_CONCAT(DISTINCT s.skill_name SEPARATOR ', ') as skill_names,
            (
                SELECT e2.title 
                FROM event_registrations er2 
                JOIN events e2 ON er2.event_id = e2.event_id 
                WHERE er2.volunteer_id = v.volunteer_id AND e2.organizer_id = ?
                ORDER BY e2.event_date DESC 
                LIMIT 1
            ) as last_event,
            (
                SELECT e2.event_date 
                FROM event_registrations er2 
                JOIN events e2 ON er2.event_id = e2.event_id 
                WHERE er2.volunteer_id = v.volunteer_id AND e2.organizer_id = ?
                ORDER BY e2.event_date DESC 
                LIMIT 1
            ) as last_event_date
        FROM volunteers v
        LEFT JOIN users u ON v.user_id = u.user_id
        LEFT JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
        LEFT JOIN events e ON er.event_id = e.event_id
        LEFT JOIN volunteer_skills vs ON v.volunteer_id = vs.volunteer_id
        LEFT JOIN skills s ON vs.skill_id = s.skill_id
        WHERE " . implode(" AND ", $where_conditions) . "
        GROUP BY v.volunteer_id
        ORDER BY $order_by
        LIMIT ? OFFSET ?
    ";

    // Add organizer_id parameters for the subqueries
    $execute_params = array_merge([$organizer_id, $organizer_id, $organizer_id, $organizer_id], $params, [$per_page, $offset]);
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($execute_params);
    $volunteers_data = $stmt->fetchAll();
    
    if ($volunteers_data) {
        $volunteers = $volunteers_data;
    }

    // Handle bulk actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // Send message to selected volunteers
        if (isset($_POST['send_message']) && isset($_POST['selected_volunteers'])) {
            $selected = $_POST['selected_volunteers'];
            $message_subject = trim($_POST['message_subject'] ?? '');
            $message_body = trim($_POST['message_body'] ?? '');
            
            if (empty($message_subject) || empty($message_body)) {
                $error_message = "Message subject and body are required.";
            } else {
                $success_count = 0;
                $fail_count = 0;
                
                foreach ($selected as $volunteer_user_id) {
                    $stmt = $pdo->prepare("
                        INSERT INTO messages (sender_id, receiver_id, subject, message, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    
                    $result = $stmt->execute([$user_id, $volunteer_user_id, $message_subject, $message_body]);
                    
                    if ($result) {
                        $success_count++;
                        
                        // Create notification
                        $notif_stmt = $pdo->prepare("
                            INSERT INTO notifications (user_id, title, message, type, link, created_at)
                            VALUES (?, ?, ?, 'info', ?, NOW())
                        ");
                        $notif_stmt->execute([
                            $volunteer_user_id,
                            "New message from " . $organizer['organization_name'],
                            substr($message_body, 0, 100) . (strlen($message_body) > 100 ? '...' : ''),
                            "messages.php"
                        ]);
                    } else {
                        $fail_count++;
                    }
                }
                
                $success_message = "Message sent to $success_count volunteers.";
                if ($fail_count > 0) {
                    $error_message = "Failed to send to $fail_count volunteers.";
                }
            }
        }
        
        // Export selected volunteers
        elseif (isset($_POST['export_selected']) && isset($_POST['selected_volunteers'])) {
            $selected = $_POST['selected_volunteers'];
            
            // Generate CSV
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="volunteers_' . date('Y-m-d') . '.csv"');
            
            $output = fopen('php://output', 'w');
            
            // Add headers
            fputcsv($output, ['Name', 'Email', 'Phone', 'City', 'Total Hours', 'Events Participated', 'Rating', 'Skills', 'Joined Date']);
            
            // Add data
            $placeholders = implode(',', array_fill(0, count($selected), '?'));
            $stmt = $pdo->prepare("
                SELECT v.full_name, u.email, v.phone, v.city, v.total_hours, v.rating, v.skills, u.created_at,
                       (SELECT COUNT(*) FROM event_registrations WHERE volunteer_id = v.volunteer_id) as events_count
                FROM volunteers v
                JOIN users u ON v.user_id = u.user_id
                WHERE u.user_id IN ($placeholders)
            ");
            $stmt->execute($selected);
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($output, [
                    $row['full_name'],
                    $row['email'],
                    $row['phone'],
                    $row['city'],
                    $row['total_hours'],
                    $row['events_count'],
                    number_format($row['rating'], 1),
                    $row['skills'],
                    date('Y-m-d', strtotime($row['created_at']))
                ]);
            }
            
            fclose($output);
            exit();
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
    error_log("Volunteers list error: " . $e->getMessage());
    $error_message = "An error occurred loading volunteers list.";
    
    // Ensure variables are defined
    $organizer = $organizer ?? ['organization_name' => 'Organization'];
    $volunteers = $volunteers ?? [];
    $events = $events ?? [];
    $skills_list = $skills_list ?? [];
    $stats = $stats ?? [];
    $unread_count = $unread_count ?? 0;
}

// Helper function to get volunteer badge
function getVolunteerBadge($hours) {
    if ($hours >= 500) {
        return ['Master Volunteer', 'gold'];
    } elseif ($hours >= 250) {
        return ['Senior Volunteer', 'silver'];
    } elseif ($hours >= 100) {
        return ['Expert Volunteer', 'bronze'];
    } elseif ($hours >= 50) {
        return ['Active Volunteer', '#2ecc71'];
    } elseif ($hours >= 25) {
        return ['Regular Volunteer', '#3498db'];
    } else {
        return ['New Volunteer', '#95a5a6'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Volunteers List - Volunteer Connect</title>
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
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            line-height: 1.2;
        }
        
        .stat-label {
            color: #4a6b60;
            font-size: 0.9rem;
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
        
        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .filter-tab {
            padding: 0.6rem 1.2rem;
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
            gap: 0.3rem;
        }
        
        .filter-tab:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .filter-tab.active {
            background: var(--primary);
            color: white;
        }
        
        .search-form {
            display: flex;
            gap: 0.5rem;
            margin-left: auto;
        }
        
        .search-input {
            padding: 0.6rem 1.2rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            outline: none;
            width: 250px;
            transition: 0.2s;
        }
        
        .search-input:focus {
            border-color: var(--primary);
        }
        
        .search-btn {
            padding: 0.6rem 1.2rem;
            border: 2px solid var(--primary);
            border-radius: 40px;
            background: transparent;
            color: var(--primary);
            cursor: pointer;
            transition: 0.2s;
        }
        
        .search-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        /* Filter Dropdowns */
        .filter-dropdowns {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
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
        
        /* Bulk Actions Bar */
        .bulk-actions-bar {
            background: var(--light-bg);
            border-radius: 40px;
            padding: 1rem 1.5rem;
            margin-bottom: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .bulk-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .selected-count {
            background: var(--primary);
            color: white;
            padding: 0.4rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
        }
        
        /* Volunteers Table */
        .volunteers-table-container {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            overflow-x: auto;
        }
        
        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .table-title {
            color: var(--primary);
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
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
            cursor: pointer;
        }
        
        th:hover {
            color: var(--primary);
        }
        
        th i {
            margin-left: 0.3rem;
            font-size: 0.8rem;
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
            color: #1a3a32;
        }
        
        tr:hover td {
            background: var(--light-bg);
        }
        
        .volunteer-cell {
            display: flex;
            align-items: center;
            gap: 1rem;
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
            flex-shrink: 0;
        }
        
        .volunteer-avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .volunteer-info {
            flex: 1;
        }
        
        .volunteer-name {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .volunteer-email {
            font-size: 0.85rem;
            color: #4a6b60;
        }
        
        .volunteer-badge {
            display: inline-block;
            padding: 0.2rem 0.8rem;
            border-radius: 40px;
            font-size: 0.7rem;
            font-weight: 600;
            color: white;
            margin-top: 0.3rem;
        }
        
        .skill-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.3rem;
        }
        
        .skill-tag {
            background: var(--light-bg);
            padding: 0.2rem 0.6rem;
            border-radius: 40px;
            font-size: 0.8rem;
            color: var(--primary);
        }
        
        .rating-stars {
            color: gold;
            font-size: 0.85rem;
            white-space: nowrap;
        }
        
        .last-active {
            font-size: 0.85rem;
            color: #4a6b60;
        }
        
        .checkbox-cell {
            width: 40px;
            text-align: center;
        }
        
        .checkbox-cell input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--primary);
            cursor: pointer;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.3rem;
        }
        
        .action-btn {
            width: 32px;
            height: 32px;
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
        
        .action-btn:hover {
            background: var(--primary);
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
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 2rem;
        }
        
        .page-link {
            padding: 0.6rem 1.2rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            color: #4a6b60;
            text-decoration: none;
            transition: 0.2s;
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
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .modal-header h2 {
            color: var(--primary);
        }
        
        .modal-close {
            font-size: 1.5rem;
            cursor: pointer;
            color: #4a6b60;
        }
        
        .modal-close:hover {
            color: var(--danger);
        }
        
        .modal-body {
            margin-bottom: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.3rem;
            color: #1a3a32;
            font-weight: 500;
        }
        
        .modal-footer {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem;
            color: #4a6b60;
        }
        
        .empty-state i {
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
            
            .filter-bar {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-form {
                margin-left: 0;
                width: 100%;
            }
            
            .search-input {
                width: 100%;
            }
            
            .filter-dropdowns {
                flex-direction: column;
            }
            
            table {
                font-size: 0.9rem;
            }
            
            th, td {
                padding: 0.8rem;
            }
            
            .action-buttons {
                flex-direction: column;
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
                grid-template-columns: 1fr 1fr;
            }
            
            .filter-tabs {
                justify-content: center;
            }
            
            .bulk-actions-bar {
                flex-direction: column;
                text-align: center;
            }
            
            .volunteer-cell {
                flex-direction: column;
                text-align: center;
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
                <a href="volunteers-list.php" class="active">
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
            <div>
                <h1>👥 Volunteers Directory</h1>
                <p>View and manage all volunteers in your network</p>
            </div>
            <div class="header-actions">
                <button class="btn" onclick="exportAllVolunteers()">
                    <i class="fas fa-download"></i> Export All
                </button>
                <button class="btn btn-primary" onclick="openMessageModal()" id="bulkMessageBtn" disabled>
                    <i class="fas fa-envelope"></i> Message Selected
                </button>
            </div>
        </div>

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

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_volunteers'] ?? 0; ?></div>
                <div class="stat-label">Total Volunteers</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['active_volunteers'] ?? 0; ?></div>
                <div class="stat-label">Active (50+ hrs)</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['new_volunteers'] ?? 0; ?></div>
                <div class="stat-label">New (30 days)</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_hours'] ?? 0; ?></div>
                <div class="stat-label">Total Hours</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></div>
                <div class="stat-label">Avg Rating</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_participations'] ?? 0; ?></div>
                <div class="stat-label">Participations</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-tabs">
                <a href="?filter=all" class="filter-tab <?php echo $filter == 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> All
                </a>
                <a href="?filter=participated" class="filter-tab <?php echo $filter == 'participated' ? 'active' : ''; ?>">
                    <i class="fas fa-hand-holding-heart"></i> Participated
                </a>
                <a href="?filter=active" class="filter-tab <?php echo $filter == 'active' ? 'active' : ''; ?>">
                    <i class="fas fa-bolt"></i> Active
                </a>
                <a href="?filter=new" class="filter-tab <?php echo $filter == 'new' ? 'active' : ''; ?>">
                    <i class="fas fa-star"></i> New
                </a>
                <a href="?filter=verified" class="filter-tab <?php echo $filter == 'verified' ? 'active' : ''; ?>">
                    <i class="fas fa-check-circle"></i> Verified
                </a>
            </div>
            
            <form method="GET" class="search-form">
                <input type="hidden" name="filter" value="<?php echo $filter; ?>">
                <input type="text" name="search" class="search-input" placeholder="Search volunteers..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="search-btn"><i class="fas fa-search"></i></button>
            </form>
        </div>

        <!-- Advanced Filters -->
        <div class="filter-dropdowns">
            <select class="filter-select" onchange="window.location.href='?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=' + this.value + '&event=<?php echo $event_filter; ?>&sort=<?php echo $sort; ?>'">
                <option value="0">All Skills</option>
                <?php foreach ($skills_list as $skill): ?>
                    <option value="<?php echo $skill['skill_id']; ?>" <?php echo $skill_filter == $skill['skill_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($skill['skill_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select class="filter-select" onchange="window.location.href='?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=' + this.value + '&sort=<?php echo $sort; ?>'">
                <option value="0">All Events</option>
                <?php foreach ($events as $event): ?>
                    <option value="<?php echo $event['event_id']; ?>" <?php echo $event_filter == $event['event_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($event['title']); ?> (<?php echo date('M d', strtotime($event['event_date'])); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select class="filter-select" onchange="window.location.href='?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=' + this.value">
                <option value="hours_desc" <?php echo $sort == 'hours_desc' ? 'selected' : ''; ?>>Most Hours</option>
                <option value="hours_asc" <?php echo $sort == 'hours_asc' ? 'selected' : ''; ?>>Least Hours</option>
                <option value="name_asc" <?php echo $sort == 'name_asc' ? 'selected' : ''; ?>>Name A-Z</option>
                <option value="name_desc" <?php echo $sort == 'name_desc' ? 'selected' : ''; ?>>Name Z-A</option>
                <option value="rating_desc" <?php echo $sort == 'rating_desc' ? 'selected' : ''; ?>>Highest Rated</option>
                <option value="recent" <?php echo $sort == 'recent' ? 'selected' : ''; ?>>Newest Members</option>
            </select>
        </div>

        <!-- Bulk Actions Bar -->
        <div class="bulk-actions-bar" id="bulkActionsBar" style="display: none;">
            <div>
                <span class="selected-count" id="selectedCount">0</span> volunteers selected
            </div>
            <div class="bulk-actions">
                <button class="btn btn-success" onclick="openMessageModal()">
                    <i class="fas fa-envelope"></i> Send Message
                </button>
                <button class="btn" onclick="exportSelected()">
                    <i class="fas fa-download"></i> Export Selected
                </button>
                <button class="btn" onclick="clearSelection()">
                    <i class="fas fa-times"></i> Clear
                </button>
            </div>
        </div>

        <!-- Volunteers Table -->
        <div class="volunteers-table-container">
            <div class="table-header">
                <div class="table-title">
                    <i class="fas fa-users"></i>
                    Volunteers (<?php echo $total_volunteers; ?> total)
                </div>
            </div>
            
            <?php if (empty($volunteers)): ?>
                <div class="empty-state">
                    <i class="fas fa-users-slash"></i>
                    <h3>No volunteers found</h3>
                    <p>Try adjusting your filters</p>
                </div>
            <?php else: ?>
                <form id="volunteersForm" method="POST">
                    <table>
                        <thead>
                            <tr>
                                <th class="checkbox-cell">
                                    <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                                </th>
                                <th onclick="window.location.href='?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=<?php echo $sort == 'name_asc' ? 'name_desc' : 'name_asc'; ?>'">
                                    Volunteer <i class="fas fa-sort"></i>
                                </th>
                                <th>Contact</th>
                                <th onclick="window.location.href='?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=<?php echo $sort == 'hours_desc' ? 'hours_asc' : 'hours_desc'; ?>'">
                                    Hours <i class="fas fa-sort"></i>
                                </th>
                                <th>With Us</th>
                                <th onclick="window.location.href='?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=<?php echo $sort == 'rating_desc' ? 'rating_asc' : 'rating_desc'; ?>'">
                                    Rating <i class="fas fa-sort"></i>
                                </th>
                                <th>Skills</th>
                                <th>Last Active</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($volunteers as $volunteer_item): 
                                $badge = getVolunteerBadge($volunteer_item['total_hours'] ?? 0);
                            ?>
                                <tr>
                                    <td class="checkbox-cell">
                                        <input type="checkbox" name="selected_volunteers[]" value="<?php echo $volunteer_item['user_id']; ?>" class="volunteer-checkbox" onchange="updateSelectedCount()">
                                    </td>
                                    <td>
                                        <div class="volunteer-cell">
                                            <div class="volunteer-avatar">
                                                <?php if (!empty($volunteer_item['profile_picture'])): ?>
                                                    <img src="uploads/profiles/<?php echo $volunteer_item['profile_picture']; ?>" alt="">
                                                <?php else: ?>
                                                    <?php echo strtoupper(substr($volunteer_item['full_name'], 0, 1)); ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="volunteer-info">
                                                <div class="volunteer-name"><?php echo htmlspecialchars($volunteer_item['full_name']); ?></div>
                                                <div class="volunteer-email"><?php echo htmlspecialchars($volunteer_item['city'] ?? 'Location not set'); ?></div>
                                                <div class="volunteer-badge" style="background: <?php echo $badge[1]; ?>;">
                                                    <?php echo $badge[0]; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($volunteer_item['email'] ?? ''); ?></div>
                                        <?php if (!empty($volunteer_item['phone'])): ?>
                                            <div><i class="fas fa-phone"></i> <?php echo htmlspecialchars($volunteer_item['phone']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo $volunteer_item['total_hours'] ?? 0; ?></strong> total hours
                                        <?php if (($volunteer_item['events_participated'] ?? 0) > 0): ?>
                                            <div class="last-active">
                                                <?php echo $volunteer_item['events_participated']; ?> events
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (($volunteer_item['hours_with_us'] ?? 0) > 0): ?>
                                            <strong><?php echo $volunteer_item['hours_with_us']; ?></strong> hours
                                            <div class="last-active">
                                                <?php echo $volunteer_item['events_with_us'] ?? 0; ?> events
                                            </div>
                                        <?php else: ?>
                                            <span class="last-active">Never participated</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (($volunteer_item['rating'] ?? 0) > 0): ?>
                                            <div class="rating-stars">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star<?php echo $i <= round($volunteer_item['rating']) ? '' : '-o'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <div class="last-active">(<?php echo number_format($volunteer_item['rating'], 1); ?>)</div>
                                        <?php else: ?>
                                            <span class="last-active">No ratings</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($volunteer_item['skill_names'])): ?>
                                            <div class="skill-tags">
                                                <?php 
                                                    $skills_array = explode(', ', $volunteer_item['skill_names']);
                                                    $display_skills = array_slice($skills_array, 0, 3);
                                                    foreach ($display_skills as $skill):
                                                ?>
                                                    <span class="skill-tag"><?php echo htmlspecialchars($skill); ?></span>
                                                <?php endforeach; ?>
                                                <?php if (count($skills_array) > 3): ?>
                                                    <span class="skill-tag">+<?php echo count($skills_array) - 3; ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="last-active">No skills listed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($volunteer_item['last_event'])): ?>
                                            <div><?php echo htmlspecialchars($volunteer_item['last_event']); ?></div>
                                            <div class="last-active">
                                                <?php echo date('M d, Y', strtotime($volunteer_item['last_event_date'])); ?>
                                            </div>
                                        <?php elseif (!empty($volunteer_item['last_login'])): ?>
                                            <div class="last-active">
                                                Last login: <?php echo date('M d', strtotime($volunteer_item['last_login'])); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="last-active">Never</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="volunteer-profile.php?id=<?php echo $volunteer_item['volunteer_id']; ?>" class="action-btn" title="View Profile">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="messages.php?user=<?php echo $volunteer_item['user_id']; ?>" class="action-btn success" title="Send Message">
                                                <i class="fas fa-envelope"></i>
                                            </a>
                                            <a href="volunteer-history.php?id=<?php echo $volunteer_item['volunteer_id']; ?>" class="action-btn" title="View History">
                                                <i class="fas fa-history"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </form>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=<?php echo $sort; ?>&page=<?php echo $page - 1; ?>" class="page-link">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=<?php echo $sort; ?>&page=<?php echo $i; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&skill=<?php echo $skill_filter; ?>&event=<?php echo $event_filter; ?>&sort=<?php echo $sort; ?>&page=<?php echo $page + 1; ?>" class="page-link">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <!-- Message Modal -->
    <div class="modal" id="messageModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Send Message to Selected Volunteers</h2>
                <span class="modal-close" onclick="closeMessageModal()">&times;</span>
            </div>
            <form method="POST" id="messageForm">
                <div class="modal-body">
                    <div id="selectedVolunteersList" style="margin-bottom: 1rem; padding: 0.5rem; background: var(--light-bg); border-radius: 40px; font-size: 0.9rem;">
                        Loading selected volunteers...
                    </div>
                    
                    <div class="form-group">
                        <label for="message_subject">Subject</label>
                        <input type="text" id="message_subject" name="message_subject" class="search-input" style="width: 100%;" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="message_body">Message</label>
                        <textarea id="message_body" name="message_body" rows="5" class="search-input" style="width: 100%; border-radius: 24px;" required></textarea>
                    </div>
                    
                    <div id="selectedVolunteersInputs"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeMessageModal()">Cancel</button>
                    <button type="submit" name="send_message" class="btn btn-primary">Send Message</button>
                </div>
            </form>
        </div>
    </div>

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

        // Bulk selection functionality
        let selectedCount = 0;
        const bulkActionsBar = document.getElementById('bulkActionsBar');
        const bulkMessageBtn = document.getElementById('bulkMessageBtn');
        const selectAllCheckbox = document.getElementById('selectAll');
        const volunteerCheckboxes = document.querySelectorAll('.volunteer-checkbox');

        function updateSelectedCount() {
            selectedCount = document.querySelectorAll('.volunteer-checkbox:checked').length;
            const selectedCountEl = document.getElementById('selectedCount');
            if (selectedCountEl) {
                selectedCountEl.textContent = selectedCount;
            }
            
            if (selectedCount > 0) {
                if (bulkActionsBar) bulkActionsBar.style.display = 'flex';
                if (bulkMessageBtn) bulkMessageBtn.disabled = false;
            } else {
                if (bulkActionsBar) bulkActionsBar.style.display = 'none';
                if (bulkMessageBtn) bulkMessageBtn.disabled = true;
            }
            
            // Update select all checkbox
            if (selectAllCheckbox && volunteerCheckboxes.length > 0) {
                selectAllCheckbox.checked = selectedCount === volunteerCheckboxes.length;
                selectAllCheckbox.indeterminate = selectedCount > 0 && selectedCount < volunteerCheckboxes.length;
            }
        }

        function toggleSelectAll() {
            if (!selectAllCheckbox) return;
            const isChecked = selectAllCheckbox.checked;
            volunteerCheckboxes.forEach(checkbox => {
                checkbox.checked = isChecked;
            });
            updateSelectedCount();
        }

        function clearSelection() {
            volunteerCheckboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            updateSelectedCount();
        }

        // Message modal
        function openMessageModal() {
            const selected = Array.from(document.querySelectorAll('.volunteer-checkbox:checked')).map(cb => cb.value);
            
            if (selected.length === 0) {
                alert('Please select at least one volunteer.');
                return;
            }
            
            // Display selected volunteers
            const selectedNames = [];
            document.querySelectorAll('.volunteer-checkbox:checked').forEach(cb => {
                const row = cb.closest('tr');
                const nameEl = row?.querySelector('.volunteer-name');
                if (nameEl) {
                    selectedNames.push(nameEl.textContent);
                }
            });
            
            const selectedVolunteersList = document.getElementById('selectedVolunteersList');
            if (selectedVolunteersList) {
                selectedVolunteersList.innerHTML = `<strong>Selected:</strong> ${selectedNames.join(', ')}`;
            }
            
            // Create hidden inputs
            const container = document.getElementById('selectedVolunteersInputs');
            if (container) {
                container.innerHTML = '';
                selected.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'selected_volunteers[]';
                    input.value = id;
                    container.appendChild(input);
                });
            }
            
            const messageModal = document.getElementById('messageModal');
            if (messageModal) {
                messageModal.classList.add('active');
            }
        }

        function closeMessageModal() {
            const messageModal = document.getElementById('messageModal');
            if (messageModal) {
                messageModal.classList.remove('active');
            }
        }

        // Export functions
        function exportAllVolunteers() {
            const form = document.createElement('form');
            form.method = 'POST';
            let html = '<input type="hidden" name="export_selected" value="1">';
            
            volunteerCheckboxes.forEach(cb => {
                html += `<input type="hidden" name="selected_volunteers[]" value="${cb.value}">`;
            });
            
            form.innerHTML = html;
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }

        function exportSelected() {
            const selected = Array.from(document.querySelectorAll('.volunteer-checkbox:checked')).map(cb => cb.value);
            
            if (selected.length === 0) {
                alert('Please select at least one volunteer.');
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            let html = '<input type="hidden" name="export_selected" value="1">';
            
            selected.forEach(id => {
                html += `<input type="hidden" name="selected_volunteers[]" value="${id}">`;
            });
            
            form.innerHTML = html;
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }

        // Initialize
        if (volunteerCheckboxes.length > 0) {
            volunteerCheckboxes.forEach(cb => {
                cb.addEventListener('change', updateSelectedCount);
            });
        }

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', toggleSelectAll);
        }

        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('messageModal');
            if (event.target === modal) {
                closeMessageModal();
            }
        });

        // Reset filters
        function resetFilters() {
            window.location.href = 'volunteers-list.php';
        }
    </script>
</body>
</html>