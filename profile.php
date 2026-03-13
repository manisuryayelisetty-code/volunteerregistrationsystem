<?php
// profile.php - View and edit volunteer profile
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

// Initialize variables
$volunteer = [];
$stats = [];
$recent_activities = [];
$upcoming_events = [];
$skills_list = [];
$badges = [];
$unread_count = 0;
$success_message = '';
$error_message = '';

try {
    // Get volunteer details with user information
    $stmt = $pdo->prepare("
        SELECT v.*, 
               u.email, 
               u.profile_picture, 
               u.created_at as member_since,
               u.last_login,
               u.is_active
        FROM volunteers v
        JOIN users u ON v.user_id = u.user_id
        WHERE v.volunteer_id = ?
    ");
    $stmt->execute([$volunteer_id]);
    $volunteer_data = $stmt->fetch();
    
    if ($volunteer_data) {
        $volunteer = $volunteer_data;
    } else {
        $volunteer = [
            'full_name' => 'Volunteer',
            'email' => '',
            'phone' => '',
            'date_of_birth' => null,
            'address' => '',
            'city' => '',
            'state' => '',
            'postal_code' => '',
            'country' => 'India',
            'skills' => '',
            'interests' => '',
            'availability' => '',
            'emergency_contact_name' => '',
            'emergency_contact_phone' => '',
            'profile_picture' => 'default-avatar.png',
            'member_since' => date('Y-m-d H:i:s'),
            'last_login' => null,
            'is_active' => 1
        ];
    }

    // Get volunteer statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT e.event_id) as total_events,
            SUM(CASE WHEN e.event_date >= CURDATE() AND er.status = 'registered' THEN 1 ELSE 0 END) as upcoming_events,
            SUM(CASE WHEN e.event_date < CURDATE() AND er.status = 'attended' THEN 1 ELSE 0 END) as completed_events,
            COALESCE(SUM(er.hours_earned), 0) as total_hours,
            COALESCE(AVG(er.rating), 0) as avg_rating,
            COUNT(DISTINCT o.organization_id) as organizations_worked_with,
            MAX(e.event_date) as last_event_date
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        WHERE er.volunteer_id = ? AND er.status = 'attended'
    ");
    $stmt->execute([$volunteer_id]);
    $stats_data = $stmt->fetch();
    
    if ($stats_data) {
        $stats = $stats_data;
    } else {
        $stats = [
            'total_events' => 0,
            'upcoming_events' => 0,
            'completed_events' => 0,
            'total_hours' => 0,
            'avg_rating' => 0,
            'organizations_worked_with' => 0,
            'last_event_date' => null
        ];
    }

    // Get upcoming events (next 3)
    $stmt = $pdo->prepare("
        SELECT e.*, 
               cat.category_name,
               cat.color as category_color,
               o.organization_name,
               DATEDIFF(e.event_date, CURDATE()) as days_until
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE er.volunteer_id = ? 
        AND e.event_date >= CURDATE() 
        AND er.status = 'registered'
        ORDER BY e.event_date ASC
        LIMIT 3
    ");
    $stmt->execute([$volunteer_id]);
    $upcoming_data = $stmt->fetchAll();
    
    if ($upcoming_data) {
        $upcoming_events = $upcoming_data;
    }

    // Get recent activity (last 5 events attended)
    $stmt = $pdo->prepare("
        SELECT e.title, 
               e.event_date,
               o.organization_name,
               er.hours_earned,
               er.rating,
               er.feedback,
               er.registration_date
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        JOIN organizers o ON e.organizer_id = o.organizer_id
        WHERE er.volunteer_id = ? AND er.status = 'attended'
        ORDER BY e.event_date DESC
        LIMIT 5
    ");
    $stmt->execute([$volunteer_id]);
    $recent_data = $stmt->fetchAll();
    
    if ($recent_data) {
        $recent_activities = $recent_data;
    }

    // Get skills from database
    $stmt = $pdo->prepare("
        SELECT s.skill_name, vs.proficiency_level
        FROM volunteer_skills vs
        JOIN skills s ON vs.skill_id = s.skill_id
        WHERE vs.volunteer_id = ?
        ORDER BY vs.proficiency_level DESC
    ");
    $stmt->execute([$volunteer_id]);
    $skills_data = $stmt->fetchAll();
    
    if ($skills_data) {
        $skills_list = $skills_data;
    }

    // Get badges/achievements
    $stmt = $pdo->prepare("
        SELECT * FROM (
            SELECT 'First Event' as badge_name, 'fa-star' as icon, '#ffd700' as color, 
                   CASE WHEN COUNT(*) >= 1 THEN 1 ELSE 0 END as earned
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '5 Events', 'fa-medal', '#c0c0c0',
                   CASE WHEN COUNT(*) >= 5 THEN 1 ELSE 0 END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '10 Events', 'fa-trophy', '#cd7f32',
                   CASE WHEN COUNT(*) >= 10 THEN 1 ELSE 0 END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '50 Hours', 'fa-clock', '#2ecc71',
                   CASE WHEN COALESCE(SUM(hours_earned), 0) >= 50 THEN 1 ELSE 0 END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
            UNION ALL
            SELECT '100 Hours', 'fa-hourglass', '#3498db',
                   CASE WHEN COALESCE(SUM(hours_earned), 0) >= 100 THEN 1 ELSE 0 END
            FROM event_registrations WHERE volunteer_id = ? AND status = 'attended'
        ) as badges
        WHERE earned = 1
        LIMIT 3
    ");
    $stmt->execute([$volunteer_id, $volunteer_id, $volunteer_id, $volunteer_id, $volunteer_id]);
    $badges_data = $stmt->fetchAll();
    
    if ($badges_data) {
        $badges = $badges_data;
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

    // Handle profile update if form submitted
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['update_profile'])) {
            // Update basic information
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $date_of_birth = !empty($_POST['date_of_birth']) ? $_POST['date_of_birth'] : null;
            $address = trim($_POST['address'] ?? '');
            $city = trim($_POST['city'] ?? '');
            $state = trim($_POST['state'] ?? '');
            $postal_code = trim($_POST['postal_code'] ?? '');
            $country = trim($_POST['country'] ?? 'India');
            $skills = trim($_POST['skills'] ?? '');
            $interests = trim($_POST['interests'] ?? '');
            $availability = trim($_POST['availability'] ?? '');
            $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
            $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');

            // Validate required fields
            if (empty($full_name)) {
                $error_message = "Full name is required.";
            } else {
                // Update volunteers table
                $stmt = $pdo->prepare("
                    UPDATE volunteers 
                    SET full_name = ?,
                        phone = ?,
                        date_of_birth = ?,
                        address = ?,
                        city = ?,
                        state = ?,
                        postal_code = ?,
                        country = ?,
                        skills = ?,
                        interests = ?,
                        availability = ?,
                        emergency_contact_name = ?,
                        emergency_contact_phone = ?
                    WHERE volunteer_id = ?
                ");
                
                $result = $stmt->execute([
                    $full_name,
                    $phone,
                    $date_of_birth,
                    $address,
                    $city,
                    $state,
                    $postal_code,
                    $country,
                    $skills,
                    $interests,
                    $availability,
                    $emergency_contact_name,
                    $emergency_contact_phone,
                    $volunteer_id
                ]);

                if ($result) {
                    $success_message = "Profile updated successfully!";
                    
                    // Refresh volunteer data
                    $stmt = $pdo->prepare("
                        SELECT v.*, u.email, u.profile_picture, u.created_at as member_since, u.last_login
                        FROM volunteers v
                        JOIN users u ON v.user_id = u.user_id
                        WHERE v.volunteer_id = ?
                    ");
                    $stmt->execute([$volunteer_id]);
                    $volunteer = $stmt->fetch();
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
                        $filename = 'profile_' . $user_id . '_' . time() . '.' . $extension;
                        $upload_path = 'uploads/profiles/' . $filename;
                        
                        // Create directory if it doesn't exist
                        if (!is_dir('uploads/profiles')) {
                            mkdir('uploads/profiles', 0755, true);
                        }
                        
                        // Move uploaded file
                        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                            // Update database
                            $stmt = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE user_id = ?");
                            $stmt->execute([$filename, $user_id]);
                            
                            $success_message = "Profile picture updated successfully!";
                            
                            // Refresh volunteer data
                            $stmt = $pdo->prepare("
                                SELECT v.*, u.email, u.profile_picture, u.created_at as member_since, u.last_login
                                FROM volunteers v
                                JOIN users u ON v.user_id = u.user_id
                                WHERE v.volunteer_id = ?
                            ");
                            $stmt->execute([$volunteer_id]);
                            $volunteer = $stmt->fetch();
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
        
        // Handle password change
        if (isset($_POST['change_password'])) {
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            // Validate inputs
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $error_message = "All password fields are required.";
            } elseif ($new_password !== $confirm_password) {
                $error_message = "New passwords do not match.";
            } elseif (strlen($new_password) < 8) {
                $error_message = "Password must be at least 8 characters long.";
            } else {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password FROM users WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($current_password, $user['password'])) {
                    // Update password
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                    $stmt->execute([$hashed_password, $user_id]);
                    
                    $success_message = "Password changed successfully!";
                } else {
                    $error_message = "Current password is incorrect.";
                }
            }
        }
    }

} catch(PDOException $e) {
    error_log("Profile error: " . $e->getMessage());
    $error_message = "An error occurred loading your profile.";
    
    // Ensure variables are defined even on error
    $volunteer = $volunteer ?? ['full_name' => 'Volunteer'];
    $stats = $stats ?? [];
    $recent_activities = $recent_activities ?? [];
    $upcoming_events = $upcoming_events ?? [];
    $skills_list = $skills_list ?? [];
    $badges = $badges ?? [];
    $unread_count = $unread_count ?? 0;
}

// Calculate profile completion percentage
$profile_fields = [
    'full_name' => 10,
    'phone' => 10,
    'date_of_birth' => 5,
    'address' => 10,
    'city' => 5,
    'state' => 5,
    'postal_code' => 5,
    'country' => 5,
    'skills' => 15,
    'interests' => 10,
    'availability' => 10,
    'emergency_contact_name' => 5,
    'emergency_contact_phone' => 5
];

$completion_score = 0;
foreach ($profile_fields as $field => $weight) {
    if (!empty($volunteer[$field])) {
        $completion_score += $weight;
    }
}

// Get member since year
$member_year = date('Y', strtotime($volunteer['member_since'] ?? 'now'));
$member_days = isset($volunteer['member_since']) ? floor((time() - strtotime($volunteer['member_since'])) / (60 * 60 * 24)) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Volunteer Connect</title>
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
        
        .profile-avatar-large {
            position: relative;
            width: 150px;
            height: 150px;
        }
        
        .profile-avatar-large img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--primary);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        
        .avatar-upload {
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
        
        .avatar-upload:hover {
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
        
        .profile-badges {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .badge-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--light-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.2rem;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .badge-icon:hover {
            transform: scale(1.1);
            background: var(--primary);
            color: white;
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
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
        }
        
        textarea {
            border-radius: 24px;
            resize: vertical;
            min-height: 100px;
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
        
        .btn-danger {
            border-color: var(--danger);
            color: var(--danger);
        }
        
        .btn-danger:hover {
            background: var(--danger);
            color: white;
        }
        
        /* Activity List */
        .activity-list {
            list-style: none;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid var(--light-bg);
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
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
        
        .activity-content {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .activity-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.9rem;
            color: #4a6b60;
        }
        
        .rating-stars {
            color: gold;
        }
        
        /* Skills Tags */
        .skills-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .skill-tag {
            padding: 0.5rem 1rem;
            background: var(--light-bg);
            border-radius: 40px;
            color: var(--primary);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        
        .skill-tag i {
            color: var(--secondary);
        }
        
        /* Upcoming Events */
        .event-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            border-radius: 24px;
            transition: 0.2s;
            margin-bottom: 0.5rem;
        }
        
        .event-item:hover {
            background: var(--light-bg);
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
        
        .event-details h4 {
            color: #1a3a32;
            margin-bottom: 0.3rem;
        }
        
        .event-meta {
            display: flex;
            gap: 1rem;
            color: #4a6b60;
            font-size: 0.9rem;
        }
        
        /* Security Section */
        .security-section {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .security-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            border-bottom: 1px solid var(--light-bg);
        }
        
        .security-item:last-child {
            border-bottom: none;
        }
        
        .security-info h3 {
            color: #1a3a32;
            margin-bottom: 0.3rem;
        }
        
        .security-info p {
            color: #4a6b60;
            font-size: 0.9rem;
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
            
            .profile-tabs {
                justify-content: center;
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
            <div class="user-menu" onclick="window.location.href='profile.php'">
                <div class="user-avatar">
                    <?php echo isset($volunteer['full_name']) ? strtoupper(substr($volunteer['full_name'], 0, 1)) : 'V'; ?>
                </div>
                <span><?php echo isset($volunteer['full_name']) ? htmlspecialchars($volunteer['full_name']) : 'Volunteer'; ?></span>
                <i class="fas fa-chevron-down"></i>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-profile">
            <div class="sidebar-profile-avatar">
                <?php echo isset($volunteer['full_name']) ? strtoupper(substr($volunteer['full_name'], 0, 1)) : 'V'; ?>
            </div>
            <div class="sidebar-profile-name"><?php echo isset($volunteer['full_name']) ? htmlspecialchars($volunteer['full_name']) : 'Volunteer'; ?></div>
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
                <a href="profile.php" class="active">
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
            <div class="profile-avatar-large">
                <img src="<?php 
                    $profile_pic = $volunteer['profile_picture'] ?? 'default-avatar.png';
                    if (strpos($profile_pic, 'http') === 0) {
                        echo $profile_pic;
                    } else {
                        echo 'uploads/profiles/' . $profile_pic;
                    }
                ?>" alt="Profile Picture">
                <form method="POST" enctype="multipart/form-data" id="avatarForm">
                    <label for="profile_picture" class="avatar-upload">
                        <i class="fas fa-camera"></i>
                    </label>
                    <input type="file" id="profile_picture" name="profile_picture" class="file-upload" accept="image/*" onchange="document.getElementById('avatarForm').submit()">
                    <input type="hidden" name="upload_picture" value="1">
                </form>
            </div>
            
            <div class="profile-info">
                <h1 class="profile-name"><?php echo htmlspecialchars($volunteer['full_name'] ?? 'Volunteer'); ?></h1>
                
                <div class="profile-meta">
                    <div class="profile-meta-item">
                        <i class="fas fa-envelope"></i>
                        <span><?php echo htmlspecialchars($volunteer['email'] ?? ''); ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <i class="fas fa-phone"></i>
                        <span><?php echo htmlspecialchars($volunteer['phone'] ?? 'Not added'); ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <span><?php 
                            $location = [];
                            if (!empty($volunteer['city'])) $location[] = $volunteer['city'];
                            if (!empty($volunteer['country'])) $location[] = $volunteer['country'];
                            echo !empty($location) ? implode(', ', $location) : 'Location not set';
                        ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Member since <?php echo $member_year; ?> (<?php echo $member_days; ?> days)</span>
                    </div>
                </div>
                
                <?php if (!empty($badges)): ?>
                    <div class="profile-badges">
                        <?php foreach ($badges as $badge): ?>
                            <div class="badge-icon" title="<?php echo $badge['badge_name']; ?>">
                                <i class="fas <?php echo $badge['icon']; ?>" style="color: <?php echo $badge['color']; ?>;"></i>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Profile Stats -->
        <div class="profile-stats">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_events'] ?? 0; ?></div>
                <div class="stat-label">Total Events</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['completed_events'] ?? 0; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['upcoming_events'] ?? 0; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_hours'] ?? 0; ?></div>
                <div class="stat-label">Hours</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></div>
                <div class="stat-label">Rating</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['organizations_worked_with'] ?? 0; ?></div>
                <div class="stat-label">Organizations</div>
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
                Complete your profile to get better event recommendations
            </p>
        </div>

        <!-- Profile Tabs -->
        <div class="profile-tabs">
            <button class="tab-btn active" onclick="showTab('profile')">
                <i class="fas fa-user-edit"></i> Profile Information
            </button>
            <button class="tab-btn" onclick="showTab('activity')">
                <i class="fas fa-history"></i> Activity
            </button>
            <button class="tab-btn" onclick="showTab('skills')">
                <i class="fas fa-code"></i> Skills & Interests
            </button>
            <button class="tab-btn" onclick="showTab('security')">
                <i class="fas fa-shield-alt"></i> Security
            </button>
        </div>

        <!-- Tab: Profile Information -->
        <div id="profile-tab" class="tab-content active">
            <form method="POST" class="profile-form">
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($volunteer['full_name'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($volunteer['phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" value="<?php echo $volunteer['date_of_birth'] ?? ''; ?>">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="address">Address</label>
                        <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($volunteer['address'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" value="<?php echo htmlspecialchars($volunteer['city'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="state">State</label>
                        <input type="text" id="state" name="state" value="<?php echo htmlspecialchars($volunteer['state'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="postal_code">Postal Code</label>
                        <input type="text" id="postal_code" name="postal_code" value="<?php echo htmlspecialchars($volunteer['postal_code'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="country">Country</label>
                        <select id="country" name="country">
                            <option value="India" <?php echo ($volunteer['country'] ?? '') == 'India' ? 'selected' : ''; ?>>India</option>
                            <option value="USA" <?php echo ($volunteer['country'] ?? '') == 'USA' ? 'selected' : ''; ?>>USA</option>
                            <option value="UK" <?php echo ($volunteer['country'] ?? '') == 'UK' ? 'selected' : ''; ?>>UK</option>
                            <option value="Canada" <?php echo ($volunteer['country'] ?? '') == 'Canada' ? 'selected' : ''; ?>>Canada</option>
                            <option value="Australia" <?php echo ($volunteer['country'] ?? '') == 'Australia' ? 'selected' : ''; ?>>Australia</option>
                        </select>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="emergency_contact_name">Emergency Contact Name</label>
                        <input type="text" id="emergency_contact_name" name="emergency_contact_name" value="<?php echo htmlspecialchars($volunteer['emergency_contact_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="emergency_contact_phone">Emergency Contact Phone</label>
                        <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" value="<?php echo htmlspecialchars($volunteer['emergency_contact_phone'] ?? ''); ?>">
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

        <!-- Tab: Activity -->
        <div id="activity-tab" class="tab-content">
            <div class="profile-form">
                <h3 style="color: var(--primary); margin-bottom: 1.5rem;">Recent Activity</h3>
                
                <?php if (empty($recent_activities)): ?>
                    <div style="text-align: center; padding: 3rem; color: #4a6b60;">
                        <i class="fas fa-history" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                        <p>No activity yet. Start volunteering to see your history!</p>
                        <a href="find-events.php" class="btn btn-primary" style="margin-top: 1rem; display: inline-block;">
                            Find Events
                        </a>
                    </div>
                <?php else: ?>
                    <div class="activity-list">
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-calendar-check"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title"><?php echo htmlspecialchars($activity['title']); ?></div>
                                    <div class="activity-meta">
                                        <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($activity['organization_name']); ?></span>
                                        <span><i class="fas fa-clock"></i> <?php echo $activity['hours_earned']; ?> hrs</span>
                                        <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($activity['event_date'])); ?></span>
                                        <?php if ($activity['rating']): ?>
                                            <span class="rating-stars">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star<?php echo $i <= $activity['rating'] ? '' : '-o'; ?>"></i>
                                                <?php endfor; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($activity['feedback']): ?>
                                        <p style="font-size: 0.9rem; color: #4a6b60; margin-top: 0.5rem;">
                                            "<?php echo htmlspecialchars($activity['feedback']); ?>"
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h3 style="color: var(--primary); margin: 2rem 0 1.5rem;">Upcoming Events</h3>
                
                <?php if (empty($upcoming_events)): ?>
                    <div style="text-align: center; padding: 2rem; background: var(--light-bg); border-radius: 24px;">
                        <p style="color: #4a6b60;">No upcoming events</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($upcoming_events as $event): ?>
                        <div class="event-item">
                            <div class="event-date">
                                <div class="day"><?php echo date('d', strtotime($event['event_date'])); ?></div>
                                <div class="month"><?php echo date('M', strtotime($event['event_date'])); ?></div>
                            </div>
                            <div class="event-details">
                                <h4><?php echo htmlspecialchars($event['title']); ?></h4>
                                <div class="event-meta">
                                    <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($event['organization_name']); ?></span>
                                    <span><i class="fas fa-clock"></i> <?php echo date('g:i A', strtotime($event['start_time'])); ?></span>
                                    <span><i class="fas fa-hourglass-half"></i> <?php echo $event['days_until']; ?> days left</span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tab: Skills & Interests -->
        <div id="skills-tab" class="tab-content">
            <form method="POST" class="profile-form">
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label for="skills">Skills</label>
                        <textarea id="skills" name="skills" placeholder="e.g., Teaching, First Aid, Event Management, Photography..."><?php echo htmlspecialchars($volunteer['skills'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="interests">Interests</label>
                        <textarea id="interests" name="interests" placeholder="e.g., Education, Environment, Healthcare, Animals..."><?php echo htmlspecialchars($volunteer['interests'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="availability">Availability</label>
                        <textarea id="availability" name="availability" placeholder="e.g., Weekends, Evenings, Flexible..."><?php echo htmlspecialchars($volunteer['availability'] ?? ''); ?></textarea>
                    </div>
                </div>
                
                <?php if (!empty($skills_list)): ?>
                    <div style="margin-top: 2rem;">
                        <h4 style="color: var(--primary); margin-bottom: 1rem;">Your Skills (from database)</h4>
                        <div class="skills-tags">
                            <?php foreach ($skills_list as $skill): ?>
                                <span class="skill-tag">
                                    <i class="fas fa-check-circle"></i>
                                    <?php echo htmlspecialchars($skill['skill_name']); ?>
                                    (<?php echo $skill['proficiency_level']; ?>)
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="form-actions">
                    <button type="submit" name="update_profile" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>

        <!-- Tab: Security -->
        <div id="security-tab" class="tab-content">
            <div class="security-section">
                <h3 style="color: var(--primary); margin-bottom: 2rem;">Account Security</h3>
                
                <form method="POST">
                    <div class="security-item">
                        <div class="security-info">
                            <h3>Change Password</h3>
                            <p>Update your password regularly to keep your account secure</p>
                        </div>
                    </div>
                    
                    <div class="form-grid" style="padding: 1.5rem;">
                        <div class="form-group full-width">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password" name="current_password">
                        </div>
                        
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" name="new_password">
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password">
                        </div>
                    </div>
                    
                    <div class="security-item">
                        <div class="security-info">
                            <h3>Two-Factor Authentication</h3>
                            <p>Add an extra layer of security to your account</p>
                        </div>
                        <button type="button" class="btn" onclick="alert('2FA setup would be implemented here')">
                            <i class="fas fa-mobile-alt"></i> Setup
                        </button>
                    </div>
                    
                    <div class="security-item">
                        <div class="security-info">
                            <h3>Login History</h3>
                            <p>Last login: <?php echo $volunteer['last_login'] ? date('M d, Y H:i', strtotime($volunteer['last_login'])) : 'Never'; ?></p>
                        </div>
                        <button type="button" class="btn" onclick="alert('Login history would be shown here')">
                            <i class="fas fa-history"></i> View History
                        </button>
                    </div>
                    
                    <div class="form-actions" style="margin-top: 2rem;">
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-key"></i> Update Password
                        </button>
                    </div>
                </form>
                
                <div style="margin-top: 3rem; padding-top: 2rem; border-top: 2px solid var(--light-bg);">
                    <h3 style="color: var(--danger); margin-bottom: 1rem;">Danger Zone</h3>
                    
                    <div class="security-item">
                        <div class="security-info">
                            <h3>Deactivate Account</h3>
                            <p>This will temporarily disable your account</p>
                        </div>
                        <button type="button" class="btn btn-danger" onclick="confirmDeactivate()">
                            <i class="fas fa-ban"></i> Deactivate
                        </button>
                    </div>
                    
                    <div class="security-item">
                        <div class="security-info">
                            <h3>Delete Account</h3>
                            <p>This action cannot be undone</p>
                        </div>
                        <button type="button" class="btn btn-danger" onclick="confirmDelete()">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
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

        // Auto-submit avatar form on file select
        document.getElementById('profile_picture').addEventListener('change', function() {
            if (this.files.length > 0) {
                document.getElementById('avatarForm').submit();
            }
        });

        // Confirmation dialogs
        function confirmDeactivate() {
            if (confirm('Are you sure you want to deactivate your account? You can reactivate it later by logging in.')) {
                window.location.href = 'deactivate-account.php';
            }
        }

        function confirmDelete() {
            if (confirm('WARNING: This action is permanent and cannot be undone. All your data will be lost. Are you absolutely sure you want to delete your account?')) {
                if (confirm('Please confirm again: This will permanently delete all your volunteer history, achievements, and personal information.')) {
                    window.location.href = 'delete-account.php';
                }
            }
        }

        // Password strength indicator (optional enhancement)
        document.getElementById('new_password')?.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            if (password.length >= 8) strength++;
            if (password.match(/[a-z]+/)) strength++;
            if (password.match(/[A-Z]+/)) strength++;
            if (password.match(/[0-9]+/)) strength++;
            if (password.match(/[$@#&!]+/)) strength++;
            
            // You could add visual indicator here
        });
    </script>
</body>
</html>