<?php
// organizer-profile.php - View and edit organizer/NGO profile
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
$recent_events = [];
$top_volunteers = [];
$testimonials = [];
$unread_count = 0;
$success_message = '';
$error_message = '';

try {
    // Get organizer details with user information
    $stmt = $pdo->prepare("
        SELECT o.*, 
               u.email, 
               u.profile_picture, 
               u.created_at as member_since,
               u.last_login,
               u.is_active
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
            'address' => '',
            'city' => '',
            'state' => '',
            'postal_code' => '',
            'country' => 'India',
            'website' => '',
            'description' => '',
            'mission_statement' => '',
            'founded_year' => null,
            'registration_number' => '',
            'profile_picture' => 'default-avatar.png',
            'member_since' => date('Y-m-d H:i:s'),
            'verified' => 0,
            'last_login' => null,
            'is_active' => 1
        ];
    }

    // Get organization statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT e.event_id) as total_events,
            COUNT(DISTINCT CASE WHEN e.event_date >= CURDATE() AND e.status != 'cancelled' THEN e.event_id END) as upcoming_events,
            COUNT(DISTINCT CASE WHEN e.event_date < CURDATE() AND e.status = 'completed' THEN e.event_id END) as completed_events,
            COUNT(DISTINCT er.volunteer_id) as total_volunteers,
            COUNT(DISTINCT CASE WHEN er.status = 'attended' THEN er.volunteer_id END) as active_volunteers,
            COALESCE(SUM(CASE WHEN er.status = 'attended' THEN er.hours_earned ELSE 0 END), 0) as total_hours,
            COALESCE(AVG(r.rating), 0) as avg_rating,
            COUNT(DISTINCT r.review_id) as total_reviews,
            MAX(e.event_date) as last_event_date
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
            'total_hours' => 0,
            'avg_rating' => 0,
            'total_reviews' => 0,
            'last_event_date' => null
        ];
    }

    // Get recent events
    $stmt = $pdo->prepare("
        SELECT e.*, 
               cat.category_name,
               cat.color as category_color,
               COUNT(DISTINCT er.volunteer_id) as volunteer_count,
               COALESCE(AVG(r.rating), 0) as event_rating
        FROM events e
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        LEFT JOIN event_registrations er ON e.event_id = er.event_id
        LEFT JOIN reviews r ON e.event_id = r.event_id
        WHERE e.organizer_id = ?
        GROUP BY e.event_id
        ORDER BY e.event_date DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $recent_data = $stmt->fetchAll();
    
    if ($recent_data) {
        $recent_events = $recent_data;
    }

    // Get top volunteers for this organization
    $stmt = $pdo->prepare("
        SELECT 
            v.volunteer_id,
            v.full_name,
            v.profile_picture,
            v.total_hours,
            v.rating,
            COUNT(DISTINCT e.event_id) as events_attended,
            SUM(er.hours_earned) as hours_with_us,
            MAX(e.event_date) as last_event
        FROM volunteers v
        JOIN event_registrations er ON v.volunteer_id = er.volunteer_id
        JOIN events e ON er.event_id = e.event_id
        WHERE e.organizer_id = ? AND er.status = 'attended'
        GROUP BY v.volunteer_id
        ORDER BY hours_with_us DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $top_volunteers_data = $stmt->fetchAll();
    
    if ($top_volunteers_data) {
        $top_volunteers = $top_volunteers_data;
    }

    // Get recent testimonials/reviews
    $stmt = $pdo->prepare("
        SELECT 
            r.*,
            v.full_name as volunteer_name,
            v.profile_picture,
            e.title as event_title
        FROM reviews r
        JOIN volunteers v ON r.volunteer_id = v.volunteer_id
        JOIN events e ON r.event_id = e.event_id
        WHERE e.organizer_id = ? AND r.is_approved = 1
        ORDER BY r.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $testimonials_data = $stmt->fetchAll();
    
    if ($testimonials_data) {
        $testimonials = $testimonials_data;
    }

    // Handle profile update
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // Update basic information
        if (isset($_POST['update_profile'])) {
            $organization_name = trim($_POST['organization_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $city = trim($_POST['city'] ?? '');
            $state = trim($_POST['state'] ?? '');
            $postal_code = trim($_POST['postal_code'] ?? '');
            $country = trim($_POST['country'] ?? 'India');
            $website = trim($_POST['website'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $mission_statement = trim($_POST['mission_statement'] ?? '');
            $founded_year = !empty($_POST['founded_year']) ? (int)$_POST['founded_year'] : null;
            $registration_number = trim($_POST['registration_number'] ?? '');

            // Validate required fields
            if (empty($organization_name)) {
                $error_message = "Organization name is required.";
            } else {
                // Update organizers table
                $stmt = $pdo->prepare("
                    UPDATE organizers 
                    SET organization_name = ?,
                        phone = ?,
                        address = ?,
                        city = ?,
                        state = ?,
                        postal_code = ?,
                        country = ?,
                        website = ?,
                        description = ?,
                        mission_statement = ?,
                        founded_year = ?,
                        registration_number = ?
                    WHERE organizer_id = ?
                ");
                
                $result = $stmt->execute([
                    $organization_name,
                    $phone,
                    $address,
                    $city,
                    $state,
                    $postal_code,
                    $country,
                    $website,
                    $description,
                    $mission_statement,
                    $founded_year,
                    $registration_number,
                    $organizer_id
                ]);

                if ($result) {
                    $success_message = "Profile updated successfully!";
                    
                    // Refresh organizer data
                    $stmt = $pdo->prepare("
                        SELECT o.*, u.email, u.profile_picture, u.created_at as member_since, u.last_login
                        FROM organizers o
                        JOIN users u ON o.user_id = u.user_id
                        WHERE o.organizer_id = ?
                    ");
                    $stmt->execute([$organizer_id]);
                    $organizer = $stmt->fetch();
                } else {
                    $error_message = "Failed to update profile. Please try again.";
                }
            }
        }
        
        // Handle profile picture upload
        if (isset($_POST['upload_picture']) && isset($_FILES['profile_picture'])) {
            $file = $_FILES['profile_picture'];
            
            // Check for errors
            if ($file['error'] === UPLOAD_ERR_OK) {
                // Validate file type
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                $file_info = finfo_open(FILEINFO_MIME_TYPE);
                $mime_type = finfo_file($file_info, $file['tmp_name']);
                finfo_close($file_info);
                
                if (in_array($mime_type, $allowed_types)) {
                    // Validate file size (max 2MB)
                    if ($file['size'] <= 2 * 1024 * 1024) {
                        // Generate unique filename
                        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $filename = 'org_' . $user_id . '_' . time() . '.' . $extension;
                        $upload_path = 'uploads/organizations/' . $filename;
                        
                        // Create directory if it doesn't exist
                        if (!is_dir('uploads/organizations')) {
                            mkdir('uploads/organizations', 0755, true);
                        }
                        
                        // Move uploaded file
                        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                            // Update database
                            $stmt = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE user_id = ?");
                            $stmt->execute([$filename, $user_id]);
                            
                            $success_message = "Logo updated successfully!";
                            
                            // Refresh organizer data
                            $stmt = $pdo->prepare("
                                SELECT o.*, u.email, u.profile_picture, u.created_at as member_since, u.last_login
                                FROM organizers o
                                JOIN users u ON o.user_id = u.user_id
                                WHERE o.organizer_id = ?
                            ");
                            $stmt->execute([$organizer_id]);
                            $organizer = $stmt->fetch();
                        } else {
                            $error_message = "Failed to upload file. Please try again.";
                        }
                    } else {
                        $error_message = "File size too large. Maximum size is 2MB.";
                    }
                } else {
                    $error_message = "Invalid file type. Only JPG, PNG and GIF are allowed.";
                }
            } else {
                $error_message = "Error uploading file. Please try again.";
            }
        }
        
        // Handle verification request
        if (isset($_POST['request_verification'])) {
            // This would send a verification request to admin
            $success_message = "Verification request submitted successfully! We'll review your information and get back to you soon.";
            
            // You could create a notification for admin here
        }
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

} catch(PDOException $e) {
    error_log("Organizer profile error: " . $e->getMessage());
    $error_message = "An error occurred loading your profile.";
    
    // Ensure variables are defined even on error
    $organizer = $organizer ?? ['organization_name' => 'Organization'];
    $stats = $stats ?? [];
    $recent_events = $recent_events ?? [];
    $top_volunteers = $top_volunteers ?? [];
    $testimonials = $testimonials ?? [];
    $unread_count = $unread_count ?? 0;
}

// Calculate profile completion percentage
$profile_fields = [
    'organization_name' => 10,
    'phone' => 5,
    'address' => 5,
    'city' => 5,
    'state' => 5,
    'postal_code' => 5,
    'country' => 5,
    'website' => 5,
    'description' => 15,
    'mission_statement' => 15,
    'founded_year' => 5,
    'registration_number' => 10,
    'profile_picture' => 10
];

$completion_score = 0;
foreach ($profile_fields as $field => $weight) {
    if (!empty($organizer[$field])) {
        $completion_score += $weight;
    }
}

// Get member since
$member_since = date('F Y', strtotime($organizer['member_since'] ?? 'now'));

// Verification status
$verification_status = $organizer['verified'] ? 'Verified Organization' : 'Unverified';
$verification_color = $organizer['verified'] ? 'var(--success)' : 'var(--warning)';
$verification_icon = $organizer['verified'] ? 'fa-check-circle' : 'fa-clock';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organization Profile - Volunteer Connect</title>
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
        
        /* Profile Header */
        .profile-header {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
            align-items: center;
        }
        
        .profile-logo-large {
            position: relative;
            width: 150px;
            height: 150px;
        }
        
        .profile-logo-large img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--primary);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        
        .logo-upload {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: var(--primary);
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            border: 2px solid white;
            transition: 0.2s;
        }
        
        .logo-upload:hover {
            background: var(--secondary);
            transform: scale(1.1);
        }
        
        .profile-info {
            flex: 1;
        }
        
        .profile-name {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }
        
        .profile-meta {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }
        
        .profile-meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #4a6b60;
        }
        
        .profile-meta-item i {
            color: var(--primary);
        }
        
        .verification-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.3rem 1rem;
            background: <?php echo $verification_color; ?>;
            color: white;
            border-radius: 40px;
            font-size: 0.9rem;
        }
        
        /* Profile Stats */
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            text-align: center;
            transition: 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30,111,92,0.15);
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
        
        /* Progress Bar */
        .progress-section {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .progress-title {
            color: var(--primary);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .progress-percent {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .progress-bar {
            height: 10px;
            background: var(--light-bg);
            border-radius: 40px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 40px;
            transition: width 0.3s;
        }
        
        /* Tabs */
        .profile-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            background: white;
            padding: 0.5rem;
            border-radius: 60px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            flex-wrap: wrap;
        }
        
        .tab-btn {
            padding: 1rem 2rem;
            border-radius: 40px;
            border: none;
            background: transparent;
            color: #4a6b60;
            font-weight: 500;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .tab-btn:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .tab-btn.active {
            background: var(--primary);
            color: white;
        }
        
        /* Tab Content */
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Profile Form */
        .profile-form {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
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
            min-height: 100px;
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
        }
        
        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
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
        
        .btn-success {
            background: var(--success);
            border-color: var(--success);
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        /* Recent Events */
        .events-list {
            list-style: none;
        }
        
        .event-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
            align-items: center;
        }
        
        .event-item:last-child {
            border-bottom: none;
        }
        
        .event-icon {
            width: 50px;
            height: 50px;
            border-radius: 20px;
            background: var(--light-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.5rem;
        }
        
        .event-content {
            flex: 1;
        }
        
        .event-title {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .event-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.9rem;
            color: #4a6b60;
        }
        
        .event-stats {
            display: flex;
            gap: 0.5rem;
        }
        
        .stat-tag {
            background: var(--light-bg);
            padding: 0.2rem 0.8rem;
            border-radius: 40px;
            font-size: 0.8rem;
            color: var(--primary);
        }
        
        /* Top Volunteers */
        .volunteers-list {
            list-style: none;
        }
        
        .volunteer-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
            align-items: center;
        }
        
        .volunteer-item:last-child {
            border-bottom: none;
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
        
        .volunteer-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.9rem;
            color: #4a6b60;
        }
        
        /* Testimonials */
        .testimonials-list {
            list-style: none;
        }
        
        .testimonial-item {
            padding: 1.5rem;
            background: var(--light-bg);
            border-radius: 32px;
            margin-bottom: 1rem;
        }
        
        .testimonial-header {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
            align-items: center;
        }
        
        .testimonial-avatar {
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
        
        .testimonial-info {
            flex: 1;
        }
        
        .testimonial-name {
            font-weight: 600;
            color: #1a3a32;
        }
        
        .testimonial-event {
            font-size: 0.9rem;
            color: var(--primary);
        }
        
        .testimonial-rating {
            color: gold;
            margin-bottom: 0.5rem;
        }
        
        .testimonial-text {
            color: #4a6b60;
            line-height: 1.6;
            font-style: italic;
        }
        
        /* Verification Card */
        .verification-card {
            background: linear-gradient(135deg, #fff3cd, #ffe69c);
            border-radius: 32px;
            padding: 1.5rem;
            margin-top: 2rem;
            text-align: center;
        }
        
        .verification-icon {
            font-size: 3rem;
            color: var(--warning);
            margin-bottom: 1rem;
        }
        
        .verification-title {
            color: #856404;
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
        }
        
        .verification-text {
            color: #856404;
            margin-bottom: 1.5rem;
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
            
            .profile-tabs {
                justify-content: center;
            }
        }
        
        @media (max-width: 600px) {
            .main-content {
                padding: 1rem;
            }
            
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-meta {
                justify-content: center;
            }
            
            .profile-stats {
                grid-template-columns: 1fr 1fr;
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
        
        /* File Upload */
        .file-upload {
            display: none;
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
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i>
                    <span>Reports</span>
                </a>
            </li>
            
            <div class="sidebar-divider"></div>
            
            <li>
                <a href="organizer-profile.php" class="active">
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

        <!-- Profile Header -->
        <div class="profile-header">
            <div class="profile-logo-large">
                <img src="<?php 
                    $profile_pic = $organizer['profile_picture'] ?? 'default-organization.png';
                    if (strpos($profile_pic, 'http') === 0) {
                        echo $profile_pic;
                    } else {
                        echo 'uploads/organizations/' . $profile_pic;
                    }
                ?>" alt="Organization Logo">
                <form method="POST" enctype="multipart/form-data" id="logoForm">
                    <label for="profile_picture" class="logo-upload">
                        <i class="fas fa-camera"></i>
                    </label>
                    <input type="file" id="profile_picture" name="profile_picture" class="file-upload" accept="image/*" onchange="document.getElementById('logoForm').submit()">
                    <input type="hidden" name="upload_picture" value="1">
                </form>
            </div>
            
            <div class="profile-info">
                <h1 class="profile-name"><?php echo htmlspecialchars($organizer['organization_name'] ?? 'Organization'); ?></h1>
                
                <div class="profile-meta">
                    <div class="profile-meta-item">
                        <i class="fas fa-envelope"></i>
                        <span><?php echo htmlspecialchars($organizer['email'] ?? ''); ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <i class="fas fa-phone"></i>
                        <span><?php echo htmlspecialchars($organizer['phone'] ?? 'Not added'); ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <span><?php 
                            $location = [];
                            if (!empty($organizer['city'])) $location[] = $organizer['city'];
                            if (!empty($organizer['country'])) $location[] = $organizer['country'];
                            echo !empty($location) ? implode(', ', $location) : 'Location not set';
                        ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Member since <?php echo $member_since; ?></span>
                    </div>
                </div>
                
                <div class="verification-badge">
                    <i class="fas <?php echo $verification_icon; ?>"></i>
                    <?php echo $verification_status; ?>
                </div>
            </div>
        </div>

        <!-- Profile Stats -->
        <div class="profile-stats">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_events'] ?? 0; ?></div>
                <div class="stat-label">Total Events</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['upcoming_events'] ?? 0; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['completed_events'] ?? 0; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_volunteers'] ?? 0; ?></div>
                <div class="stat-label">Volunteers</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_hours'] ?? 0; ?></div>
                <div class="stat-label">Hours</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></div>
                <div class="stat-label">Rating</div>
            </div>
        </div>

        <!-- Profile Completion Progress -->
        <div class="progress-section">
            <div class="progress-header">
                <div class="progress-title">
                    <i class="fas fa-chart-line"></i>
                    Profile Completion
                </div>
                <div class="progress-percent"><?php echo $completion_score; ?>%</div>
            </div>
            <div class="progress-bar">
                <div class="progress-fill" style="width: <?php echo $completion_score; ?>%;"></div>
            </div>
            <p style="color: #4a6b60; margin-top: 1rem; font-size: 0.9rem;">
                <i class="fas fa-info-circle"></i>
                Complete your profile to build trust with volunteers
            </p>
        </div>

        <!-- Profile Tabs -->
        <div class="profile-tabs">
            <button class="tab-btn active" onclick="showTab('about')">
                <i class="fas fa-info-circle"></i> About
            </button>
            <button class="tab-btn" onclick="showTab('edit')">
                <i class="fas fa-edit"></i> Edit Profile
            </button>
            <button class="tab-btn" onclick="showTab('events')">
                <i class="fas fa-calendar-alt"></i> Recent Events
            </button>
            <button class="tab-btn" onclick="showTab('volunteers')">
                <i class="fas fa-users"></i> Top Volunteers
            </button>
            <button class="tab-btn" onclick="showTab('testimonials')">
                <i class="fas fa-star"></i> Testimonials
            </button>
        </div>

        <!-- Tab: About -->
        <div id="about-tab" class="tab-content active">
            <div class="profile-form">
                <div class="form-group full-width">
                    <h3 style="color: var(--primary); margin-bottom: 1rem;">Organization Description</h3>
                    <p style="color: #4a6b60; line-height: 1.8; white-space: pre-line;">
                        <?php echo !empty($organizer['description']) ? nl2br(htmlspecialchars($organizer['description'])) : 'No description provided.'; ?>
                    </p>
                </div>
                
                <?php if (!empty($organizer['mission_statement'])): ?>
                <div class="form-group full-width" style="margin-top: 2rem;">
                    <h3 style="color: var(--primary); margin-bottom: 1rem;">Mission Statement</h3>
                    <p style="color: #4a6b60; line-height: 1.8; font-style: italic; white-space: pre-line;">
                        "<?php echo nl2br(htmlspecialchars($organizer['mission_statement'])); ?>"
                    </p>
                </div>
                <?php endif; ?>
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-top: 2rem;">
                    <?php if (!empty($organizer['founded_year'])): ?>
                    <div>
                        <div style="color: #4a6b60; font-size: 0.9rem;">Founded</div>
                        <div style="font-weight: 600;"><?php echo $organizer['founded_year']; ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($organizer['registration_number'])): ?>
                    <div>
                        <div style="color: #4a6b60; font-size: 0.9rem;">Registration No.</div>
                        <div style="font-weight: 600;"><?php echo htmlspecialchars($organizer['registration_number']); ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($organizer['website'])): ?>
                    <div>
                        <div style="color: #4a6b60; font-size: 0.9rem;">Website</div>
                        <div style="font-weight: 600;">
                            <a href="<?php echo htmlspecialchars($organizer['website']); ?>" target="_blank" style="color: var(--primary);">
                                <?php echo htmlspecialchars($organizer['website']); ?>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!$organizer['verified']): ?>
                <div class="verification-card">
                    <div class="verification-icon">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <div class="verification-title">Get Verified</div>
                    <div class="verification-text">
                        Verified organizations get a badge and appear higher in search results.
                    </div>
                    <form method="POST">
                        <button type="submit" name="request_verification" class="btn btn-success">
                            <i class="fas fa-check-circle"></i> Request Verification
                        </button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tab: Edit Profile -->
        <div id="edit-tab" class="tab-content">
            <form method="POST" class="profile-form">
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label for="organization_name">Organization Name *</label>
                        <input type="text" id="organization_name" name="organization_name" 
                               value="<?php echo htmlspecialchars($organizer['organization_name'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($organizer['phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="website">Website</label>
                        <input type="url" id="website" name="website" value="<?php echo htmlspecialchars($organizer['website'] ?? ''); ?>" placeholder="https://example.com">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="address">Address</label>
                        <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($organizer['address'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" value="<?php echo htmlspecialchars($organizer['city'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="state">State</label>
                        <input type="text" id="state" name="state" value="<?php echo htmlspecialchars($organizer['state'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="postal_code">Postal Code</label>
                        <input type="text" id="postal_code" name="postal_code" value="<?php echo htmlspecialchars($organizer['postal_code'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="country">Country</label>
                        <select id="country" name="country">
                            <option value="India" <?php echo ($organizer['country'] ?? '') == 'India' ? 'selected' : ''; ?>>India</option>
                            <option value="USA" <?php echo ($organizer['country'] ?? '') == 'USA' ? 'selected' : ''; ?>>USA</option>
                            <option value="UK" <?php echo ($organizer['country'] ?? '') == 'UK' ? 'selected' : ''; ?>>UK</option>
                            <option value="Canada" <?php echo ($organizer['country'] ?? '') == 'Canada' ? 'selected' : ''; ?>>Canada</option>
                            <option value="Australia" <?php echo ($organizer['country'] ?? '') == 'Australia' ? 'selected' : ''; ?>>Australia</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="founded_year">Founded Year</label>
                        <input type="number" id="founded_year" name="founded_year" 
                               value="<?php echo $organizer['founded_year'] ?? ''; ?>" 
                               min="1900" max="<?php echo date('Y'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="registration_number">Registration Number</label>
                        <input type="text" id="registration_number" name="registration_number" 
                               value="<?php echo htmlspecialchars($organizer['registration_number'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="description">Organization Description</label>
                        <textarea id="description" name="description" rows="5"><?php echo htmlspecialchars($organizer['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="mission_statement">Mission Statement</label>
                        <textarea id="mission_statement" name="mission_statement" rows="3"><?php echo htmlspecialchars($organizer['mission_statement'] ?? ''); ?></textarea>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_profile" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                    <button type="reset" class="btn">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Tab: Recent Events -->
        <div id="events-tab" class="tab-content">
            <div class="profile-form">
                <?php if (empty($recent_events)): ?>
                    <div style="text-align: center; padding: 3rem; color: #4a6b60;">
                        <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                        <p>No events yet. Create your first event!</p>
                        <a href="create-event.php" class="btn btn-primary" style="margin-top: 1rem; display: inline-block;">
                            Create Event
                        </a>
                    </div>
                <?php else: ?>
                    <div class="events-list">
                        <?php foreach ($recent_events as $event): ?>
                            <div class="event-item">
                                <div class="event-icon" style="background: <?php echo $event['category_color'] ?? 'var(--light-bg)'; ?>;">
                                    <i class="fas fa-calendar-alt"></i>
                                </div>
                                <div class="event-content">
                                    <div class="event-title"><?php echo htmlspecialchars($event['title']); ?></div>
                                    <div class="event-meta">
                                        <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($event['event_date'])); ?></span>
                                        <span><i class="fas fa-users"></i> <?php echo $event['volunteer_count']; ?> volunteers</span>
                                        <?php if ($event['event_rating'] > 0): ?>
                                            <span><i class="fas fa-star" style="color: gold;"></i> <?php echo number_format($event['event_rating'], 1); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="event-stats">
                                    <span class="stat-tag"><?php echo ucfirst($event['status']); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div style="text-align: center; margin-top: 2rem;">
                        <a href="manage-events.php" class="btn">
                            View All Events
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tab: Top Volunteers -->
        <div id="volunteers-tab" class="tab-content">
            <div class="profile-form">
                <?php if (empty($top_volunteers)): ?>
                    <div style="text-align: center; padding: 3rem; color: #4a6b60;">
                        <i class="fas fa-users-slash" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                        <p>No volunteers yet. Volunteers will appear here after they attend your events.</p>
                    </div>
                <?php else: ?>
                    <div class="volunteers-list">
                        <?php foreach ($top_volunteers as $volunteer): ?>
                            <div class="volunteer-item">
                                <div class="volunteer-avatar">
                                    <?php if (!empty($volunteer['profile_picture'])): ?>
                                        <img src="uploads/profiles/<?php echo $volunteer['profile_picture']; ?>" alt="">
                                    <?php else: ?>
                                        <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="volunteer-info">
                                    <div class="volunteer-name"><?php echo htmlspecialchars($volunteer['full_name']); ?></div>
                                    <div class="volunteer-meta">
                                        <span><i class="fas fa-clock"></i> <?php echo $volunteer['hours_with_us']; ?> hrs</span>
                                        <span><i class="fas fa-calendar-check"></i> <?php echo $volunteer['events_attended']; ?> events</span>
                                        <span><i class="fas fa-star" style="color: gold;"></i> <?php echo number_format($volunteer['rating'], 1); ?></span>
                                    </div>
                                </div>
                                <a href="volunteer-profile.php?id=<?php echo $volunteer['volunteer_id']; ?>" class="btn" style="padding: 0.5rem 1rem;">
                                    View
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tab: Testimonials -->
        <div id="testimonials-tab" class="tab-content">
            <div class="profile-form">
                <?php if (empty($testimonials)): ?>
                    <div style="text-align: center; padding: 3rem; color: #4a6b60;">
                        <i class="fas fa-star-half-alt" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                        <p>No testimonials yet. Reviews from volunteers will appear here.</p>
                    </div>
                <?php else: ?>
                    <div class="testimonials-list">
                        <?php foreach ($testimonials as $testimonial): ?>
                            <div class="testimonial-item">
                                <div class="testimonial-header">
                                    <div class="testimonial-avatar">
                                        <?php if (!empty($testimonial['profile_picture'])): ?>
                                            <img src="uploads/profiles/<?php echo $testimonial['profile_picture']; ?>" alt="" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;">
                                        <?php else: ?>
                                            <?php echo strtoupper(substr($testimonial['volunteer_name'], 0, 1)); ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="testimonial-info">
                                        <div class="testimonial-name"><?php echo htmlspecialchars($testimonial['volunteer_name']); ?></div>
                                        <div class="testimonial-event"><?php echo htmlspecialchars($testimonial['event_title']); ?></div>
                                    </div>
                                    <div class="testimonial-rating">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star<?php echo $i <= $testimonial['rating'] ? '' : '-o'; ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                <div class="testimonial-text">
                                    "<?php echo htmlspecialchars($testimonial['review_text']); ?>"
                                </div>
                                <div style="margin-top: 0.5rem; font-size: 0.8rem; color: #4a6b60;">
                                    <?php echo date('F j, Y', strtotime($testimonial['created_at'])); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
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

        // Tab switching
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName + '-tab').classList.add('active');
            
            // Add active class to clicked button
            event.target.classList.add('active');
        }

        // Auto-submit logo form on file select
        document.getElementById('profile_picture')?.addEventListener('change', function() {
            if (this.files.length > 0) {
                document.getElementById('logoForm').submit();
            }
        });

        // Character counter for description
        const description = document.getElementById('description');
        if (description) {
            const counter = document.createElement('div');
            counter.className = 'char-counter';
            counter.style.cssText = 'text-align: right; font-size: 0.8rem; color: #4a6b60; margin-top: 0.3rem;';
            description.parentNode.appendChild(counter);
            
            description.addEventListener('input', function() {
                const length = this.value.length;
                counter.textContent = length + ' characters';
            });
        }

        // Preview website URL
        const website = document.getElementById('website');
        if (website) {
            website.addEventListener('blur', function() {
                let url = this.value;
                if (url && !url.startsWith('http://') && !url.startsWith('https://')) {
                    this.value = 'https://' + url;
                }
            });
        }
    </script>
</body>
</html>