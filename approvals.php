<?php
// approvals.php - Manage pending volunteer hour approvals for organizer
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
$pending_approvals = [];
$approved_history = [];
$rejected_history = [];
$events = [];
$volunteers = [];
$stats = [];
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'pending';
$event_filter = isset($_GET['event']) ? (int)$_GET['event'] : 0;
$volunteer_filter = isset($_GET['volunteer']) ? (int)$_GET['volunteer'] : 0;
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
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

    // Get all volunteers who have pending approvals
    $stmt = $pdo->prepare("
        SELECT DISTINCT v.volunteer_id, v.full_name
        FROM volunteer_hours vh
        JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
        JOIN events e ON vh.event_id = e.event_id
        WHERE e.organizer_id = ?
        ORDER BY v.full_name
    ");
    $stmt->execute([$organizer_id]);
    $volunteers = $stmt->fetchAll();

    // Get statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(CASE WHEN vh.status = 'pending' THEN 1 END) as pending_count,
            COALESCE(SUM(CASE WHEN vh.status = 'pending' THEN vh.hours_logged END), 0) as pending_hours,
            COUNT(CASE WHEN vh.status = 'approved' AND vh.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as approved_30d,
            COALESCE(SUM(CASE WHEN vh.status = 'approved' AND vh.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN vh.hours_logged END), 0) as approved_hours_30d,
            COUNT(CASE WHEN vh.status = 'rejected' AND vh.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as rejected_30d,
            AVG(CASE WHEN vh.status = 'approved' THEN TIMESTAMPDIFF(HOUR, vh.created_at, vh.verified_at) END) as avg_approval_time
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        WHERE e.organizer_id = ?
    ");
    $stmt->execute([$organizer_id]);
    $stats_data = $stmt->fetch();
    
    if ($stats_data) {
        $stats = $stats_data;
    }

    // Build query based on filter
    $where_conditions = ["e.organizer_id = ?"];
    $params = [$organizer_id];

    if ($filter == 'pending') {
        $where_conditions[] = "vh.status = 'pending'";
    } elseif ($filter == 'approved') {
        $where_conditions[] = "vh.status = 'approved'";
    } elseif ($filter == 'rejected') {
        $where_conditions[] = "vh.status = 'rejected'";
    }

    // Apply event filter
    if ($event_filter > 0) {
        $where_conditions[] = "vh.event_id = ?";
        $params[] = $event_filter;
    }

    // Apply volunteer filter
    if ($volunteer_filter > 0) {
        $where_conditions[] = "vh.volunteer_id = ?";
        $params[] = $volunteer_filter;
    }

    // Apply date range filter
    if (!empty($date_from)) {
        $where_conditions[] = "vh.date_logged >= ?";
        $params[] = $date_from;
    }
    if (!empty($date_to)) {
        $where_conditions[] = "vh.date_logged <= ?";
        $params[] = $date_to;
    }

    // Count total for pagination
    $count_sql = "
        SELECT COUNT(*) as total 
        FROM volunteer_hours vh
        JOIN events e ON vh.event_id = e.event_id
        WHERE " . implode(" AND ", $where_conditions);
    
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_items = $stmt->fetch()['total'];
    $total_pages = ceil($total_items / $per_page);
    $offset = ($page - 1) * $per_page;

    // Get approval records
    $sql = "
        SELECT 
            vh.*,
            v.full_name as volunteer_name,
            v.volunteer_id,
            v.phone as volunteer_phone,
            u.email as volunteer_email,
            e.title as event_title,
            e.event_date,
            e.event_id,
            o.organization_name,
            verifier.full_name as verified_by_name,
            DATEDIFF(vh.verified_at, vh.created_at) as approval_days,
            CASE 
                WHEN vh.hours_logged > e.hours_per_volunteer * 1.5 THEN 'high'
                WHEN vh.hours_logged > e.hours_per_volunteer * 1.2 THEN 'medium'
                ELSE 'normal'
            END as hours_flag
        FROM volunteer_hours vh
        JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
        JOIN users u ON v.user_id = u.user_id
        JOIN events e ON vh.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN users verifier ON vh.verified_by = verifier.user_id
        WHERE " . implode(" AND ", $where_conditions) . "
        ORDER BY 
            CASE WHEN vh.status = 'pending' THEN vh.created_at END ASC,
            vh.date_logged DESC
        LIMIT ? OFFSET ?
    ";

    $execute_params = array_merge($params, [$per_page, $offset]);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($execute_params);
    $approvals_data = $stmt->fetchAll();
    
    if ($approvals_data) {
        if ($filter == 'pending') {
            $pending_approvals = $approvals_data;
        } elseif ($filter == 'approved') {
            $approved_history = $approvals_data;
        } elseif ($filter == 'rejected') {
            $rejected_history = $approvals_data;
        }
    }

    // Handle approval actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // Approve single hour entry
        if (isset($_POST['approve_single'])) {
            $hour_id = (int)$_POST['hour_id'];
            $verified_by = $user_id;
            
            $stmt = $pdo->prepare("
                UPDATE volunteer_hours 
                SET status = 'approved', verified_by = ?, verified_at = NOW()
                WHERE hour_id = ? AND status = 'pending'
            ");
            
            $result = $stmt->execute([$verified_by, $hour_id]);
            
            if ($result) {
                // Get details for notification
                $stmt = $pdo->prepare("
                    SELECT vh.volunteer_id, v.user_id, vh.hours_logged, e.title
                    FROM volunteer_hours vh
                    JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
                    JOIN events e ON vh.event_id = e.event_id
                    WHERE vh.hour_id = ?
                ");
                $stmt->execute([$hour_id]);
                $details = $stmt->fetch();
                
                // Create notification for volunteer
                $notif_stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type, link, created_at)
                    VALUES (?, ?, ?, 'success', ?, NOW())
                ");
                $notif_stmt->execute([
                    $details['user_id'],
                    "Hours Approved!",
                    "Your " . $details['hours_logged'] . " hours for '" . $details['title'] . "' have been approved.",
                    "hours-log.php"
                ]);
                
                // Update volunteer total hours
                $stmt = $pdo->prepare("
                    UPDATE volunteers 
                    SET total_hours = total_hours + ?
                    WHERE volunteer_id = ?
                ");
                $stmt->execute([$details['hours_logged'], $details['volunteer_id']]);
                
                $success_message = "Hours approved successfully!";
            } else {
                $error_message = "Failed to approve hours.";
            }
        }
        
        // Reject single hour entry
        elseif (isset($_POST['reject_single'])) {
            $hour_id = (int)$_POST['hour_id'];
            $rejection_reason = trim($_POST['rejection_reason'] ?? '');
            $verified_by = $user_id;
            
            $stmt = $pdo->prepare("
                UPDATE volunteer_hours 
                SET status = 'rejected', verified_by = ?, verified_at = NOW(), rejection_reason = ?
                WHERE hour_id = ? AND status = 'pending'
            ");
            
            $result = $stmt->execute([$verified_by, $rejection_reason, $hour_id]);
            
            if ($result) {
                // Get details for notification
                $stmt = $pdo->prepare("
                    SELECT v.user_id, vh.hours_logged, e.title
                    FROM volunteer_hours vh
                    JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
                    JOIN events e ON vh.event_id = e.event_id
                    WHERE vh.hour_id = ?
                ");
                $stmt->execute([$hour_id]);
                $details = $stmt->fetch();
                
                // Create notification for volunteer
                $notif_stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type, link, created_at)
                    VALUES (?, ?, ?, 'error', ?, NOW())
                ");
                $notif_stmt->execute([
                    $details['user_id'],
                    "Hours Rejected",
                    "Your " . $details['hours_logged'] . " hours for '" . $details['title'] . "' were rejected." . 
                    ($rejection_reason ? " Reason: " . $rejection_reason : ""),
                    "hours-log.php"
                ]);
                
                $success_message = "Hours rejected.";
            } else {
                $error_message = "Failed to reject hours.";
            }
        }
        
        // Approve multiple entries
        elseif (isset($_POST['approve_multiple']) && isset($_POST['selected_hours'])) {
            $selected = $_POST['selected_hours'];
            $verified_by = $user_id;
            
            $placeholders = implode(',', array_fill(0, count($selected), '?'));
            $params = array_merge($selected, [$verified_by]);
            
            // Get details for notifications
            $stmt = $pdo->prepare("
                SELECT vh.hour_id, vh.volunteer_id, v.user_id, vh.hours_logged, e.title
                FROM volunteer_hours vh
                JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
                JOIN events e ON vh.event_id = e.event_id
                WHERE vh.hour_id IN ($placeholders)
            ");
            $stmt->execute($selected);
            $approvals = $stmt->fetchAll();
            
            // Update status
            $stmt = $pdo->prepare("
                UPDATE volunteer_hours 
                SET status = 'approved', verified_by = ?, verified_at = NOW()
                WHERE hour_id IN ($placeholders) AND status = 'pending'
            ");
            $result = $stmt->execute(array_merge([$verified_by], $selected));
            
            if ($result) {
                // Create notifications and update totals
                foreach ($approvals as $approval) {
                    // Notification
                    $notif_stmt = $pdo->prepare("
                        INSERT INTO notifications (user_id, title, message, type, link, created_at)
                        VALUES (?, ?, ?, 'success', ?, NOW())
                    ");
                    $notif_stmt->execute([
                        $approval['user_id'],
                        "Hours Approved!",
                        "Your " . $approval['hours_logged'] . " hours for '" . $approval['title'] . "' have been approved.",
                        "hours-log.php"
                    ]);
                    
                    // Update total
                    $update_stmt = $pdo->prepare("
                        UPDATE volunteers 
                        SET total_hours = total_hours + ?
                        WHERE volunteer_id = ?
                    ");
                    $update_stmt->execute([$approval['hours_logged'], $approval['volunteer_id']]);
                }
                
                $success_message = count($selected) . " hour entries approved successfully!";
            } else {
                $error_message = "Failed to approve selected entries.";
            }
        }
        
        // Reject multiple entries
        elseif (isset($_POST['reject_multiple']) && isset($_POST['selected_hours'])) {
            $selected = $_POST['selected_hours'];
            $rejection_reason = trim($_POST['bulk_rejection_reason'] ?? '');
            $verified_by = $user_id;
            
            $placeholders = implode(',', array_fill(0, count($selected), '?'));
            $params = array_merge($selected, [$verified_by, $rejection_reason]);
            
            // Get details for notifications
            $stmt = $pdo->prepare("
                SELECT vh.hour_id, v.user_id, vh.hours_logged, e.title
                FROM volunteer_hours vh
                JOIN volunteers v ON vh.volunteer_id = v.volunteer_id
                JOIN events e ON vh.event_id = e.event_id
                WHERE vh.hour_id IN ($placeholders)
            ");
            $stmt->execute($selected);
            $rejections = $stmt->fetchAll();
            
            // Update status
            $stmt = $pdo->prepare("
                UPDATE volunteer_hours 
                SET status = 'rejected', verified_by = ?, verified_at = NOW(), rejection_reason = ?
                WHERE hour_id IN ($placeholders) AND status = 'pending'
            ");
            $result = $stmt->execute(array_merge([$verified_by, $rejection_reason], $selected));
            
            if ($result) {
                // Create notifications
                foreach ($rejections as $rejection) {
                    $notif_stmt = $pdo->prepare("
                        INSERT INTO notifications (user_id, title, message, type, link, created_at)
                        VALUES (?, ?, ?, 'error', ?, NOW())
                    ");
                    $notif_stmt->execute([
                        $rejection['user_id'],
                        "Hours Rejected",
                        "Your " . $rejection['hours_logged'] . " hours were rejected." . 
                        ($rejection_reason ? " Reason: " . $rejection_reason : ""),
                        "hours-log.php"
                    ]);
                }
                
                $success_message = count($selected) . " hour entries rejected.";
            } else {
                $error_message = "Failed to reject selected entries.";
            }
        }
        
        // Redirect to refresh page
        if (!empty($success_message) || !empty($error_message)) {
            header("Location: approvals.php?filter=" . $filter . "&msg=" . urlencode($success_message) . "&error=" . urlencode($error_message));
            exit();
        }
    }

    // Handle messages from redirect
    if (isset($_GET['msg'])) {
        $success_message = $_GET['msg'];
    }
    if (isset($_GET['error'])) {
        $error_message = $_GET['error'];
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
    error_log("Approvals error: " . $e->getMessage());
    $error_message = "An error occurred loading approvals.";
    
    // Ensure variables are defined
    $organizer = $organizer ?? ['organization_name' => 'Organization'];
    $pending_approvals = $pending_approvals ?? [];
    $approved_history = $approved_history ?? [];
    $rejected_history = $rejected_history ?? [];
    $events = $events ?? [];
    $volunteers = $volunteers ?? [];
    $stats = $stats ?? [];
    $unread_count = $unread_count ?? 0;
}

// Helper function to format time
function formatTimeAgo($timestamp) {
    if (!$timestamp) return 'Never';
    $time = strtotime($timestamp);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $time);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approvals - Volunteer Connect</title>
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
        
        .btn-danger {
            background: var(--danger);
            border-color: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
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
        
        .stat-footer {
            font-size: 0.8rem;
            color: #4a6b60;
            margin-top: 0.5rem;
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
        
        .filter-tab i {
            font-size: 0.9rem;
        }
        
        .filter-controls {
            display: flex;
            gap: 1rem;
            margin-left: auto;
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
        
        /* Approvals Table */
        .approvals-container {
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
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
            color: #1a3a32;
        }
        
        tr:hover td {
            background: var(--light-bg);
        }
        
        .volunteer-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .volunteer-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1rem;
        }
        
        .volunteer-details {
            flex: 1;
        }
        
        .volunteer-name {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .volunteer-contact {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        .event-info {
            max-width: 250px;
        }
        
        .event-title {
            font-weight: 500;
            color: var(--primary);
            margin-bottom: 0.2rem;
        }
        
        .event-date {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        .hours-badge {
            font-weight: 600;
            font-size: 1.1rem;
            color: var(--primary);
        }
        
        .hours-flag {
            display: inline-block;
            padding: 0.2rem 0.5rem;
            border-radius: 40px;
            font-size: 0.7rem;
            margin-left: 0.5rem;
        }
        
        .flag-high {
            background: var(--danger);
            color: white;
        }
        
        .flag-medium {
            background: var(--warning);
            color: white;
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
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-approved { background: #d4edda; color: #155724; }
        .status-rejected { background: #f8d7da; color: #721c24; }
        
        .action-buttons {
            display: flex;
            gap: 0.3rem;
        }
        
        .action-btn {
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
        
        .action-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .action-btn.approve {
            border-color: var(--success);
            color: var(--success);
        }
        
        .action-btn.approve:hover {
            background: var(--success);
            color: white;
        }
        
        .action-btn.reject {
            border-color: var(--danger);
            color: var(--danger);
        }
        
        .action-btn.reject:hover {
            background: var(--danger);
            color: white;
        }
        
        .action-btn.view {
            border-color: var(--info);
            color: var(--info);
        }
        
        .action-btn.view:hover {
            background: var(--info);
            color: white;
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
        
        .description-preview {
            max-width: 200px;
            font-size: 0.9rem;
            color: #4a6b60;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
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
        
        .modal-footer {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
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
        
        .form-group textarea {
            width: 100%;
            padding: 1rem;
            border: 2px solid #e0e0e0;
            border-radius: 24px;
            resize: vertical;
            font-family: inherit;
        }
        
        .form-group textarea:focus {
            border-color: var(--primary);
            outline: none;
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
            
            .filter-controls {
                margin-left: 0;
                width: 100%;
            }
            
            .filter-select, .date-input {
                width: 100%;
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
            
            .volunteer-info {
                flex-direction: column;
                text-align: center;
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
                <a href="approvals.php" class="active">
                    <i class="fas fa-clock"></i>
                    <span>Approvals</span>
                    <?php if (($stats['pending_count'] ?? 0) > 0): ?>
                        <span style="margin-left: auto; background: var(--warning); color: white; padding: 0.2rem 0.5rem; border-radius: 40px; font-size: 0.7rem;">
                            <?php echo $stats['pending_count']; ?>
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
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1>⏳ Pending Approvals</h1>
                <p>Review and verify volunteer hours</p>
            </div>
            <div class="header-actions">
                <button class="btn" onclick="window.location.href='?filter=pending'">
                    <i class="fas fa-clock"></i> Pending (<?php echo $stats['pending_count'] ?? 0; ?>)
                </button>
                <button class="btn btn-success" id="bulkApproveBtn" style="display: none;" onclick="openBulkApproveModal()">
                    <i class="fas fa-check-double"></i> Approve Selected
                </button>
                <button class="btn btn-danger" id="bulkRejectBtn" style="display: none;" onclick="openBulkRejectModal()">
                    <i class="fas fa-times-double"></i> Reject Selected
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
                <div class="stat-value"><?php echo $stats['pending_count'] ?? 0; ?></div>
                <div class="stat-label">Pending Approvals</div>
                <div class="stat-footer"><?php echo $stats['pending_hours'] ?? 0; ?> hours to review</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['approved_30d'] ?? 0; ?></div>
                <div class="stat-label">Approved (30d)</div>
                <div class="stat-footer"><?php echo $stats['approved_hours_30d'] ?? 0; ?> hours</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['rejected_30d'] ?? 0; ?></div>
                <div class="stat-label">Rejected (30d)</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">
                    <?php 
                        $avg_time = $stats['avg_approval_time'] ?? 0;
                        if ($avg_time < 24) {
                            echo round($avg_time) . 'h';
                        } else {
                            echo round($avg_time / 24, 1) . 'd';
                        }
                    ?>
                </div>
                <div class="stat-label">Avg. Approval Time</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-tabs">
                <a href="?filter=pending" class="filter-tab <?php echo $filter == 'pending' ? 'active' : ''; ?>">
                    <i class="fas fa-clock"></i> Pending
                </a>
                <a href="?filter=approved" class="filter-tab <?php echo $filter == 'approved' ? 'active' : ''; ?>">
                    <i class="fas fa-check-circle"></i> Approved
                </a>
                <a href="?filter=rejected" class="filter-tab <?php echo $filter == 'rejected' ? 'active' : ''; ?>">
                    <i class="fas fa-times-circle"></i> Rejected
                </a>
            </div>
            
            <form method="GET" class="filter-controls">
                <input type="hidden" name="filter" value="<?php echo $filter; ?>">
                
                <select name="event" class="filter-select" onchange="this.form.submit()">
                    <option value="0">All Events</option>
                    <?php foreach ($events as $event): ?>
                        <option value="<?php echo $event['event_id']; ?>" <?php echo $event_filter == $event['event_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($event['title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <select name="volunteer" class="filter-select" onchange="this.form.submit()">
                    <option value="0">All Volunteers</option>
                    <?php foreach ($volunteers as $volunteer_item): ?>
                        <option value="<?php echo $volunteer_item['volunteer_id']; ?>" <?php echo $volunteer_filter == $volunteer_item['volunteer_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($volunteer_item['full_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <input type="date" name="date_from" class="date-input" value="<?php echo $date_from; ?>" placeholder="From" onchange="this.form.submit()">
                <input type="date" name="date_to" class="date-input" value="<?php echo $date_to; ?>" placeholder="To" onchange="this.form.submit()">
                
                <button type="submit" class="btn btn-primary" style="padding: 0.6rem 1.2rem;">Filter</button>
                <a href="?filter=<?php echo $filter; ?>" class="btn" style="padding: 0.6rem 1.2rem;">Clear</a>
            </form>
        </div>

        <!-- Bulk Actions Bar (for pending only) -->
        <?php if ($filter == 'pending' && !empty($pending_approvals)): ?>
        <div class="bulk-actions-bar" id="bulkActionsBar" style="display: none;">
            <div>
                <span class="selected-count" id="selectedCount">0</span> entries selected
            </div>
            <div class="bulk-actions">
                <button class="btn btn-success" onclick="openBulkApproveModal()">
                    <i class="fas fa-check-double"></i> Approve Selected
                </button>
                <button class="btn btn-danger" onclick="openBulkRejectModal()">
                    <i class="fas fa-times-double"></i> Reject Selected
                </button>
                <button class="btn" onclick="clearSelection()">
                    <i class="fas fa-times"></i> Clear
                </button>
            </div>
        </div>
        <?php endif; ?>

        <!-- Approvals Table -->
        <div class="approvals-container">
            <div class="table-header">
                <div class="table-title">
                    <i class="fas fa-<?php echo $filter == 'pending' ? 'clock' : ($filter == 'approved' ? 'check-circle' : 'times-circle'); ?>"></i>
                    <?php 
                        if ($filter == 'pending') echo 'Pending Approvals';
                        elseif ($filter == 'approved') echo 'Approved History';
                        else echo 'Rejected History';
                    ?>
                    (<?php echo $total_items; ?> total)
                </div>
            </div>
            
            <?php 
            $current_data = [];
            if ($filter == 'pending') $current_data = $pending_approvals;
            elseif ($filter == 'approved') $current_data = $approved_history;
            elseif ($filter == 'rejected') $current_data = $rejected_history;
            
            if (empty($current_data)): 
            ?>
                <div class="empty-state">
                    <i class="fas fa-<?php echo $filter == 'pending' ? 'check-circle' : 'clock'; ?>"></i>
                    <h3>No <?php echo $filter; ?> entries found</h3>
                    <p>
                        <?php if ($filter == 'pending'): ?>
                            Great! All caught up with approvals.
                        <?php else: ?>
                            No history available for this filter.
                        <?php endif; ?>
                    </p>
                </div>
            <?php else: ?>
                <form id="approvalsForm" method="POST">
                    <table>
                        <thead>
                            <tr>
                                <?php if ($filter == 'pending'): ?>
                                    <th class="checkbox-cell">
                                        <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                                    </th>
                                <?php endif; ?>
                                <th>Volunteer</th>
                                <th>Event</th>
                                <th>Date</th>
                                <th>Hours</th>
                                <th>Description</th>
                                <th>Submitted</th>
                                <?php if ($filter != 'pending'): ?>
                                    <th>Status</th>
                                    <th>Reviewed By</th>
                                <?php endif; ?>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($current_data as $item): ?>
                                <tr>
                                    <?php if ($filter == 'pending'): ?>
                                        <td class="checkbox-cell">
                                            <input type="checkbox" name="selected_hours[]" value="<?php echo $item['hour_id']; ?>" class="approval-checkbox" onchange="updateSelectedCount()">
                                        </td>
                                    <?php endif; ?>
                                    
                                    <td>
                                        <div class="volunteer-info">
                                            <div class="volunteer-avatar">
                                                <?php echo strtoupper(substr($item['volunteer_name'], 0, 1)); ?>
                                            </div>
                                            <div class="volunteer-details">
                                                <div class="volunteer-name"><?php echo htmlspecialchars($item['volunteer_name']); ?></div>
                                                <div class="volunteer-contact"><?php echo htmlspecialchars($item['volunteer_email']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    <td>
                                        <div class="event-info">
                                            <div class="event-title"><?php echo htmlspecialchars($item['event_title']); ?></div>
                                            <div class="event-date"><?php echo date('M d, Y', strtotime($item['event_date'])); ?></div>
                                        </div>
                                    </td>
                                    
                                    <td><?php echo date('M d, Y', strtotime($item['date_logged'])); ?></td>
                                    
                                    <td>
                                        <span class="hours-badge"><?php echo $item['hours_logged']; ?></span>
                                        <?php if (isset($item['hours_flag']) && $item['hours_flag'] != 'normal'): ?>
                                            <span class="hours-flag flag-<?php echo $item['hours_flag']; ?>">
                                                <?php echo $item['hours_flag'] == 'high' ? 'High' : 'Medium'; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td>
                                        <div class="description-preview" title="<?php echo htmlspecialchars($item['description'] ?? ''); ?>">
                                            <?php echo htmlspecialchars($item['description'] ?? 'No description'); ?>
                                        </div>
                                    </td>
                                    
                                    <td>
                                        <div><?php echo date('M d, Y', strtotime($item['created_at'])); ?></div>
                                        <div class="event-date"><?php echo formatTimeAgo($item['created_at']); ?></div>
                                    </td>
                                    
                                    <?php if ($filter != 'pending'): ?>
                                        <td>
                                            <span class="status-badge status-<?php echo $item['status']; ?>">
                                                <i class="fas fa-<?php echo $item['status'] == 'approved' ? 'check-circle' : 'times-circle'; ?>"></i>
                                                <?php echo ucfirst($item['status']); ?>
                                            </span>
                                            <?php if (!empty($item['rejection_reason'])): ?>
                                                <div class="event-date" title="<?php echo htmlspecialchars($item['rejection_reason']); ?>">
                                                    Reason: <?php echo substr(htmlspecialchars($item['rejection_reason']), 0, 30); ?>...
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><?php echo htmlspecialchars($item['verified_by_name'] ?? 'System'); ?></div>
                                            <div class="event-date"><?php echo $item['verified_at'] ? date('M d, Y', strtotime($item['verified_at'])) : ''; ?></div>
                                        </td>
                                    <?php endif; ?>
                                    
                                    <td>
                                        <div class="action-buttons">
                                            <?php if ($filter == 'pending'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="hour_id" value="<?php echo $item['hour_id']; ?>">
                                                    <button type="submit" name="approve_single" class="action-btn approve" title="Approve" onclick="return confirm('Approve these hours?')">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                </form>
                                                
                                                <button class="action-btn reject" onclick="openRejectModal(<?php echo $item['hour_id']; ?>)" title="Reject">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <a href="view-volunteer.php?id=<?php echo $item['volunteer_id']; ?>" class="action-btn view" title="View Volunteer">
                                                <i class="fas fa-user"></i>
                                            </a>
                                            
                                            <a href="view-event.php?id=<?php echo $item['event_id']; ?>" class="action-btn view" title="View Event">
                                                <i class="fas fa-calendar"></i>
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
                            <a href="?filter=<?php echo $filter; ?>&event=<?php echo $event_filter; ?>&volunteer=<?php echo $volunteer_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&page=<?php echo $page - 1; ?>" class="page-link">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?filter=<?php echo $filter; ?>&event=<?php echo $event_filter; ?>&volunteer=<?php echo $volunteer_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&page=<?php echo $i; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?filter=<?php echo $filter; ?>&event=<?php echo $event_filter; ?>&volunteer=<?php echo $volunteer_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&page=<?php echo $page + 1; ?>" class="page-link">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <!-- Reject Single Modal -->
    <div class="modal" id="rejectModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Reject Hours</h2>
                <span class="modal-close" onclick="closeRejectModal()">&times;</span>
            </div>
            <form method="POST" id="rejectForm">
                <div class="modal-body">
                    <p>Please provide a reason for rejection:</p>
                    <div class="form-group">
                        <textarea name="rejection_reason" rows="4" placeholder="e.g., Hours exceed event duration, Incorrect date, etc." required></textarea>
                    </div>
                    <input type="hidden" name="hour_id" id="rejectHourId">
                    <input type="hidden" name="reject_single" value="1">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeRejectModal()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Hours</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Approve Modal -->
    <div class="modal" id="bulkApproveModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Approve Selected Hours</h2>
                <span class="modal-close" onclick="closeBulkApproveModal()">&times;</span>
            </div>
            <form method="POST" id="bulkApproveForm">
                <div class="modal-body">
                    <p>Are you sure you want to approve the selected hour entries?</p>
                    <p><strong id="bulkApproveCount">0</strong> entries will be approved.</p>
                    <div id="bulkApproveInputs"></div>
                    <input type="hidden" name="approve_multiple" value="1">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeBulkApproveModal()">Cancel</button>
                    <button type="submit" class="btn btn-success">Approve All</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Reject Modal -->
    <div class="modal" id="bulkRejectModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Reject Selected Hours</h2>
                <span class="modal-close" onclick="closeBulkRejectModal()">&times;</span>
            </div>
            <form method="POST" id="bulkRejectForm">
                <div class="modal-body">
                    <p>Please provide a reason for rejection (optional):</p>
                    <div class="form-group">
                        <textarea name="bulk_rejection_reason" rows="4" placeholder="e.g., Hours exceed event duration, Incorrect date, etc."></textarea>
                    </div>
                    <p><strong id="bulkRejectCount">0</strong> entries will be rejected.</p>
                    <div id="bulkRejectInputs"></div>
                    <input type="hidden" name="reject_multiple" value="1">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeBulkRejectModal()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject All</button>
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
        const bulkApproveBtn = document.getElementById('bulkApproveBtn');
        const bulkRejectBtn = document.getElementById('bulkRejectBtn');
        const selectAllCheckbox = document.getElementById('selectAll');
        const approvalCheckboxes = document.querySelectorAll('.approval-checkbox');

        function updateSelectedCount() {
            if (!approvalCheckboxes.length) return;
            
            selectedCount = document.querySelectorAll('.approval-checkbox:checked').length;
            
            if (bulkActionsBar) {
                if (selectedCount > 0) {
                    bulkActionsBar.style.display = 'flex';
                    if (bulkApproveBtn) bulkApproveBtn.style.display = 'inline-flex';
                    if (bulkRejectBtn) bulkRejectBtn.style.display = 'inline-flex';
                    document.getElementById('selectedCount').textContent = selectedCount;
                } else {
                    bulkActionsBar.style.display = 'none';
                    if (bulkApproveBtn) bulkApproveBtn.style.display = 'none';
                    if (bulkRejectBtn) bulkRejectBtn.style.display = 'none';
                }
            }
            
            // Update select all checkbox
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = selectedCount === approvalCheckboxes.length;
                selectAllCheckbox.indeterminate = selectedCount > 0 && selectedCount < approvalCheckboxes.length;
            }
        }

        function toggleSelectAll() {
            const isChecked = selectAllCheckbox.checked;
            approvalCheckboxes.forEach(checkbox => {
                checkbox.checked = isChecked;
            });
            updateSelectedCount();
        }

        function clearSelection() {
            approvalCheckboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            updateSelectedCount();
        }

        // Reject single modal
        function openRejectModal(hourId) {
            document.getElementById('rejectHourId').value = hourId;
            document.getElementById('rejectModal').classList.add('active');
        }

        function closeRejectModal() {
            document.getElementById('rejectModal').classList.remove('active');
        }

        // Bulk approve modal
        function openBulkApproveModal() {
            const selected = Array.from(document.querySelectorAll('.approval-checkbox:checked')).map(cb => cb.value);
            
            if (selected.length === 0) {
                alert('Please select at least one entry.');
                return;
            }
            
            document.getElementById('bulkApproveCount').textContent = selected.length;
            
            // Create hidden inputs
            const container = document.getElementById('bulkApproveInputs');
            container.innerHTML = '';
            selected.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'selected_hours[]';
                input.value = id;
                container.appendChild(input);
            });
            
            document.getElementById('bulkApproveModal').classList.add('active');
        }

        function closeBulkApproveModal() {
            document.getElementById('bulkApproveModal').classList.remove('active');
        }

        // Bulk reject modal
        function openBulkRejectModal() {
            const selected = Array.from(document.querySelectorAll('.approval-checkbox:checked')).map(cb => cb.value);
            
            if (selected.length === 0) {
                alert('Please select at least one entry.');
                return;
            }
            
            document.getElementById('bulkRejectCount').textContent = selected.length;
            
            // Create hidden inputs
            const container = document.getElementById('bulkRejectInputs');
            container.innerHTML = '';
            selected.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'selected_hours[]';
                input.value = id;
                container.appendChild(input);
            });
            
            document.getElementById('bulkRejectModal').classList.add('active');
        }

        function closeBulkRejectModal() {
            document.getElementById('bulkRejectModal').classList.remove('active');
        }

        // Initialize
        if (approvalCheckboxes.length > 0) {
            approvalCheckboxes.forEach(cb => {
                cb.addEventListener('change', updateSelectedCount);
            });
        }

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', toggleSelectAll);
        }

        // Close modals when clicking outside
        window.addEventListener('click', function(event) {
            const rejectModal = document.getElementById('rejectModal');
            const bulkApproveModal = document.getElementById('bulkApproveModal');
            const bulkRejectModal = document.getElementById('bulkRejectModal');
            
            if (event.target === rejectModal) {
                closeRejectModal();
            }
            if (event.target === bulkApproveModal) {
                closeBulkApproveModal();
            }
            if (event.target === bulkRejectModal) {
                closeBulkRejectModal();
            }
        });

        // Auto-submit filters on date change
        document.querySelectorAll('.date-input').forEach(input => {
            input.addEventListener('change', function() {
                this.form.submit();
            });
        });
    </script>
</body>
</html>