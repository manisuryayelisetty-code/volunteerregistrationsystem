<?php
// settings.php - Manage volunteer settings and preferences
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
$settings = [];
$notification_settings = [];
$privacy_settings = [];
$categories = [];
$unread_count = 0;
$success_message = '';
$error_message = '';

try {
    // Get volunteer details
    $stmt = $pdo->prepare("
        SELECT v.*, u.email, u.profile_picture, u.created_at as member_since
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
            'city' => '',
            'country' => 'India'
        ];
    }

    // Get or create user settings
    $stmt = $pdo->prepare("
        SELECT * FROM user_settings WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $settings_data = $stmt->fetch();
    
    if ($settings_data) {
        $settings = $settings_data;
    } else {
        // Create default settings
        $default_settings = [
            'user_id' => $user_id,
            'language' => 'en',
            'timezone' => 'Asia/Kolkata',
            'date_format' => 'd M, Y',
            'time_format' => '12h',
            'items_per_page' => 10,
            'dashboard_layout' => 'default',
            'theme' => 'light',
            'font_size' => 'medium',
            'animations' => 1,
            'compact_view' => 0
        ];
        
        $stmt = $pdo->prepare("
            INSERT INTO user_settings 
            (user_id, language, timezone, date_format, time_format, items_per_page, dashboard_layout, theme, font_size, animations, compact_view)
            VALUES 
            (:user_id, :language, :timezone, :date_format, :time_format, :items_per_page, :dashboard_layout, :theme, :font_size, :animations, :compact_view)
        ");
        $stmt->execute($default_settings);
        $settings = $default_settings;
    }

    // Get notification preferences
    $stmt = $pdo->prepare("
        SELECT * FROM notification_preferences WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $notification_data = $stmt->fetch();
    
    if ($notification_data) {
        $notification_settings = $notification_data;
    } else {
        // Create default notification preferences
        $default_notifications = [
            'user_id' => $user_id,
            'email_notifications' => 1,
            'push_notifications' => 1,
            'sms_notifications' => 0,
            'event_reminders' => 1,
            'reminder_time' => 24,
            'new_event_alerts' => 1,
            'event_updates' => 1,
            'registration_confirmation' => 1,
            'hours_approved' => 1,
            'achievement_earned' => 1,
            'newsletter' => 0,
            'weekly_digest' => 1,
            'marketing_emails' => 0,
            'message_notifications' => 1,
            'friend_activity' => 0
        ];
        
        $stmt = $pdo->prepare("
            INSERT INTO notification_preferences 
            (user_id, email_notifications, push_notifications, sms_notifications, event_reminders, reminder_time, 
             new_event_alerts, event_updates, registration_confirmation, hours_approved, achievement_earned, 
             newsletter, weekly_digest, marketing_emails, message_notifications, friend_activity)
            VALUES 
            (:user_id, :email_notifications, :push_notifications, :sms_notifications, :event_reminders, :reminder_time,
             :new_event_alerts, :event_updates, :registration_confirmation, :hours_approved, :achievement_earned,
             :newsletter, :weekly_digest, :marketing_emails, :message_notifications, :friend_activity)
        ");
        $stmt->execute($default_notifications);
        $notification_settings = $default_notifications;
    }

    // Get privacy settings
    $stmt = $pdo->prepare("
        SELECT * FROM privacy_settings WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $privacy_data = $stmt->fetch();
    
    if ($privacy_data) {
        $privacy_settings = $privacy_data;
    } else {
        // Create default privacy settings
        $default_privacy = [
            'user_id' => $user_id,
            'profile_visibility' => 'public',
            'show_email' => 0,
            'show_phone' => 0,
            'show_address' => 0,
            'show_hours' => 1,
            'show_achievements' => 1,
            'show_upcoming_events' => 1,
            'show_past_events' => 1,
            'allow_messages' => 1,
            'allow_friend_requests' => 1,
            'show_on_leaderboard' => 1,
            'data_sharing' => 0,
            'activity_visibility' => 'public'
        ];
        
        $stmt = $pdo->prepare("
            INSERT INTO privacy_settings 
            (user_id, profile_visibility, show_email, show_phone, show_address, show_hours, show_achievements,
             show_upcoming_events, show_past_events, allow_messages, allow_friend_requests, show_on_leaderboard,
             data_sharing, activity_visibility)
            VALUES 
            (:user_id, :profile_visibility, :show_email, :show_phone, :show_address, :show_hours, :show_achievements,
             :show_upcoming_events, :show_past_events, :allow_messages, :allow_friend_requests, :show_on_leaderboard,
             :data_sharing, :activity_visibility)
        ");
        $stmt->execute($default_privacy);
        $privacy_settings = $default_privacy;
    }

    // Get event categories for preferences
    $stmt = $pdo->prepare("
        SELECT * FROM categories WHERE is_active = 1 ORDER BY category_name
    ");
    $stmt->execute();
    $categories_data = $stmt->fetchAll();
    
    if ($categories_data) {
        $categories = $categories_data;
    }

    // Get preferred categories for the user
    $stmt = $pdo->prepare("
        SELECT category_id FROM user_category_preferences WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $preferred_categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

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

    // Handle form submissions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // General Settings
        if (isset($_POST['update_general'])) {
            $language = $_POST['language'] ?? 'en';
            $timezone = $_POST['timezone'] ?? 'Asia/Kolkata';
            $date_format = $_POST['date_format'] ?? 'd M, Y';
            $time_format = $_POST['time_format'] ?? '12h';
            $items_per_page = (int)($_POST['items_per_page'] ?? 10);
            $dashboard_layout = $_POST['dashboard_layout'] ?? 'default';
            $theme = $_POST['theme'] ?? 'light';
            $font_size = $_POST['font_size'] ?? 'medium';
            $animations = isset($_POST['animations']) ? 1 : 0;
            $compact_view = isset($_POST['compact_view']) ? 1 : 0;
            
            $stmt = $pdo->prepare("
                UPDATE user_settings SET
                    language = ?,
                    timezone = ?,
                    date_format = ?,
                    time_format = ?,
                    items_per_page = ?,
                    dashboard_layout = ?,
                    theme = ?,
                    font_size = ?,
                    animations = ?,
                    compact_view = ?
                WHERE user_id = ?
            ");
            
            $result = $stmt->execute([
                $language, $timezone, $date_format, $time_format, $items_per_page,
                $dashboard_layout, $theme, $font_size, $animations, $compact_view, $user_id
            ]);
            
            if ($result) {
                $success_message = "General settings updated successfully!";
                
                // Refresh settings
                $stmt = $pdo->prepare("SELECT * FROM user_settings WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $settings = $stmt->fetch();
            } else {
                $error_message = "Failed to update settings.";
            }
        }
        
        // Notification Settings
        elseif (isset($_POST['update_notifications'])) {
            $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
            $push_notifications = isset($_POST['push_notifications']) ? 1 : 0;
            $sms_notifications = isset($_POST['sms_notifications']) ? 1 : 0;
            $event_reminders = isset($_POST['event_reminders']) ? 1 : 0;
            $reminder_time = (int)($_POST['reminder_time'] ?? 24);
            $new_event_alerts = isset($_POST['new_event_alerts']) ? 1 : 0;
            $event_updates = isset($_POST['event_updates']) ? 1 : 0;
            $registration_confirmation = isset($_POST['registration_confirmation']) ? 1 : 0;
            $hours_approved = isset($_POST['hours_approved']) ? 1 : 0;
            $achievement_earned = isset($_POST['achievement_earned']) ? 1 : 0;
            $newsletter = isset($_POST['newsletter']) ? 1 : 0;
            $weekly_digest = isset($_POST['weekly_digest']) ? 1 : 0;
            $marketing_emails = isset($_POST['marketing_emails']) ? 1 : 0;
            $message_notifications = isset($_POST['message_notifications']) ? 1 : 0;
            $friend_activity = isset($_POST['friend_activity']) ? 1 : 0;
            
            $stmt = $pdo->prepare("
                UPDATE notification_preferences SET
                    email_notifications = ?,
                    push_notifications = ?,
                    sms_notifications = ?,
                    event_reminders = ?,
                    reminder_time = ?,
                    new_event_alerts = ?,
                    event_updates = ?,
                    registration_confirmation = ?,
                    hours_approved = ?,
                    achievement_earned = ?,
                    newsletter = ?,
                    weekly_digest = ?,
                    marketing_emails = ?,
                    message_notifications = ?,
                    friend_activity = ?
                WHERE user_id = ?
            ");
            
            $result = $stmt->execute([
                $email_notifications, $push_notifications, $sms_notifications,
                $event_reminders, $reminder_time, $new_event_alerts, $event_updates,
                $registration_confirmation, $hours_approved, $achievement_earned,
                $newsletter, $weekly_digest, $marketing_emails, $message_notifications,
                $friend_activity, $user_id
            ]);
            
            if ($result) {
                $success_message = "Notification preferences updated successfully!";
                
                // Refresh settings
                $stmt = $pdo->prepare("SELECT * FROM notification_preferences WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $notification_settings = $stmt->fetch();
            } else {
                $error_message = "Failed to update notification preferences.";
            }
        }
        
        // Privacy Settings
        elseif (isset($_POST['update_privacy'])) {
            $profile_visibility = $_POST['profile_visibility'] ?? 'public';
            $show_email = isset($_POST['show_email']) ? 1 : 0;
            $show_phone = isset($_POST['show_phone']) ? 1 : 0;
            $show_address = isset($_POST['show_address']) ? 1 : 0;
            $show_hours = isset($_POST['show_hours']) ? 1 : 0;
            $show_achievements = isset($_POST['show_achievements']) ? 1 : 0;
            $show_upcoming_events = isset($_POST['show_upcoming_events']) ? 1 : 0;
            $show_past_events = isset($_POST['show_past_events']) ? 1 : 0;
            $allow_messages = isset($_POST['allow_messages']) ? 1 : 0;
            $allow_friend_requests = isset($_POST['allow_friend_requests']) ? 1 : 0;
            $show_on_leaderboard = isset($_POST['show_on_leaderboard']) ? 1 : 0;
            $data_sharing = isset($_POST['data_sharing']) ? 1 : 0;
            $activity_visibility = $_POST['activity_visibility'] ?? 'public';
            
            $stmt = $pdo->prepare("
                UPDATE privacy_settings SET
                    profile_visibility = ?,
                    show_email = ?,
                    show_phone = ?,
                    show_address = ?,
                    show_hours = ?,
                    show_achievements = ?,
                    show_upcoming_events = ?,
                    show_past_events = ?,
                    allow_messages = ?,
                    allow_friend_requests = ?,
                    show_on_leaderboard = ?,
                    data_sharing = ?,
                    activity_visibility = ?
                WHERE user_id = ?
            ");
            
            $result = $stmt->execute([
                $profile_visibility, $show_email, $show_phone, $show_address,
                $show_hours, $show_achievements, $show_upcoming_events, $show_past_events,
                $allow_messages, $allow_friend_requests, $show_on_leaderboard,
                $data_sharing, $activity_visibility, $user_id
            ]);
            
            if ($result) {
                $success_message = "Privacy settings updated successfully!";
                
                // Refresh settings
                $stmt = $pdo->prepare("SELECT * FROM privacy_settings WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $privacy_settings = $stmt->fetch();
            } else {
                $error_message = "Failed to update privacy settings.";
            }
        }
        
        // Category Preferences
        elseif (isset($_POST['update_categories'])) {
            $selected_categories = $_POST['preferred_categories'] ?? [];
            
            // Delete existing preferences
            $stmt = $pdo->prepare("DELETE FROM user_category_preferences WHERE user_id = ?");
            $stmt->execute([$user_id]);
            
            // Insert new preferences
            if (!empty($selected_categories)) {
                $stmt = $pdo->prepare("
                    INSERT INTO user_category_preferences (user_id, category_id) 
                    VALUES (?, ?)
                ");
                
                foreach ($selected_categories as $category_id) {
                    $stmt->execute([$user_id, $category_id]);
                }
            }
            
            $success_message = "Category preferences updated successfully!";
        }
        
        // Data Management
        elseif (isset($_POST['export_data'])) {
            // Generate data export
            $export_data = [
                'profile' => $volunteer,
                'settings' => $settings,
                'notifications' => $notification_settings,
                'privacy' => $privacy_settings
            ];
            
            // Get event history
            $stmt = $pdo->prepare("
                SELECT e.title, e.event_date, o.organization_name, er.hours_earned, er.rating, er.status
                FROM event_registrations er
                JOIN events e ON er.event_id = e.event_id
                JOIN organizers o ON e.organizer_id = o.organizer_id
                WHERE er.volunteer_id = ?
                ORDER BY e.event_date DESC
            ");
            $stmt->execute([$volunteer_id]);
            $export_data['events'] = $stmt->fetchAll();
            
            // Get hours log
            $stmt = $pdo->prepare("
                SELECT * FROM volunteer_hours WHERE volunteer_id = ? ORDER BY date_logged DESC
            ");
            $stmt->execute([$volunteer_id]);
            $export_data['hours'] = $stmt->fetchAll();
            
            // Convert to JSON
            $json_data = json_encode($export_data, JSON_PRETTY_PRINT);
            
            // Set headers for download
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="volunteer_data_' . date('Y-m-d') . '.json"');
            header('Content-Length: ' . strlen($json_data));
            
            echo $json_data;
            exit();
        }
        
        elseif (isset($_POST['clear_all_data'])) {
            // This would clear all user data - for demo purposes
            $success_message = "This feature is disabled in demo mode.";
        }
    }

} catch(PDOException $e) {
    error_log("Settings error: " . $e->getMessage());
    $error_message = "An error occurred loading your settings.";
    
    // Ensure variables are defined even on error
    $volunteer = $volunteer ?? ['full_name' => 'Volunteer'];
    $settings = $settings ?? [];
    $notification_settings = $notification_settings ?? [];
    $privacy_settings = $privacy_settings ?? [];
    $categories = $categories ?? [];
    $unread_count = $unread_count ?? 0;
}

// Language options
$languages = [
    'en' => 'English',
    'hi' => 'Hindi',
    'te' => 'Telugu',
    'ta' => 'Tamil',
    'bn' => 'Bengali',
    'mr' => 'Marathi',
    'gu' => 'Gujarati',
    'kn' => 'Kannada',
    'ml' => 'Malayalam',
    'or' => 'Odia',
    'pa' => 'Punjabi',
    'ur' => 'Urdu'
];

// Timezone options (major Indian timezones)
$timezones = [
    'Asia/Kolkata' => 'India Standard Time (IST)',
    'Asia/Kolkata' => 'Kolkata (GMT+5:30)',
    'Asia/Kolkata' => 'Mumbai (GMT+5:30)',
    'Asia/Kolkata' => 'Delhi (GMT+5:30)',
    'Asia/Kolkata' => 'Chennai (GMT+5:30)'
];

// Date format options
$date_formats = [
    'd M, Y' => date('d M, Y'),
    'M d, Y' => date('M d, Y'),
    'Y-m-d' => date('Y-m-d'),
    'd/m/Y' => date('d/m/Y'),
    'm/d/Y' => date('m/d/Y')
];

// Time format options
$time_formats = [
    '12h' => '12-hour (02:30 PM)',
    '24h' => '24-hour (14:30)'
];

// Items per page options
$items_per_page_options = [10, 25, 50, 100];

// Dashboard layout options
$dashboard_layouts = [
    'default' => 'Default Layout',
    'compact' => 'Compact Layout',
    'detailed' => 'Detailed Layout',
    'minimal' => 'Minimal Layout'
];

// Theme options
$themes = [
    'light' => 'Light Theme',
    'dark' => 'Dark Theme',
    'auto' => 'Auto (System Default)'
];

// Font size options
$font_sizes = [
    'small' => 'Small',
    'medium' => 'Medium',
    'large' => 'Large',
    'x-large' => 'Extra Large'
];

// Profile visibility options
$visibility_options = [
    'public' => 'Public - Anyone can view',
    'registered' => 'Registered Users Only',
    'private' => 'Private - Only Me'
];

// Activity visibility options
$activity_visibility_options = [
    'public' => 'Public',
    'friends' => 'Friends Only',
    'private' => 'Private'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Volunteer Connect</title>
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
        }
        
        .page-header h1 {
            color: var(--primary);
            font-size: 2rem;
            margin-bottom: 0.3rem;
        }
        
        .page-header p {
            color: #4a6b60;
        }
        
        /* Settings Navigation */
        .settings-nav {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            background: white;
            padding: 0.5rem;
            border-radius: 60px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            flex-wrap: wrap;
        }
        
        .settings-nav-item {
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
            text-decoration: none;
        }
        
        .settings-nav-item:hover {
            background: var(--light-bg);
            color: var(--primary);
        }
        
        .settings-nav-item.active {
            background: var(--primary);
            color: white;
        }
        
        /* Settings Sections */
        .settings-section {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .section-title {
            color: var(--primary);
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--light-bg);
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
        
        input[type="text"],
        input[type="email"],
        input[type="password"],
        input[type="number"],
        select,
        textarea {
            width: 100%;
            padding: 1rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            font-size: 1rem;
            transition: 0.2s;
            outline: none;
        }
        
        input:focus,
        select:focus,
        textarea:focus {
            border-color: var(--primary);
        }
        
        input[type="number"] {
            -moz-appearance: textfield;
        }
        
        input[type="number"]::-webkit-outer-spin-button,
        input[type="number"]::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        
        /* Checkbox and Radio Styles */
        .checkbox-group {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
        }
        
        .checkbox-item input[type="checkbox"] {
            width: 20px;
            height: 20px;
            accent-color: var(--primary);
        }
        
        .radio-group {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
        }
        
        .radio-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
        }
        
        .radio-item input[type="radio"] {
            width: 18px;
            height: 18px;
            accent-color: var(--primary);
        }
        
        /* Toggle Switch */
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 34px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 26px;
            width: 26px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .toggle-slider {
            background-color: var(--primary);
        }
        
        input:focus + .toggle-slider {
            box-shadow: 0 0 1px var(--primary);
        }
        
        input:checked + .toggle-slider:before {
            transform: translateX(26px);
        }
        
        .toggle-label {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        /* Category Grid */
        .category-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
        }
        
        .category-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .category-item:hover {
            background: var(--primary);
            color: white;
        }
        
        .category-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--primary);
        }
        
        /* Form Actions */
        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 1rem;
            border-top: 2px solid var(--light-bg);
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
        
        .btn-warning {
            border-color: var(--warning);
            color: var(--warning);
        }
        
        .btn-warning:hover {
            background: var(--warning);
            color: white;
        }
        
        /* Info Box */
        .info-box {
            background: var(--light-bg);
            border-radius: 24px;
            padding: 1.5rem;
            margin: 1rem 0;
        }
        
        .info-box-title {
            color: var(--primary);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        /* Data Management */
        .data-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            border-bottom: 1px solid var(--light-bg);
        }
        
        .data-item:last-child {
            border-bottom: none;
        }
        
        .data-info h3 {
            color: #1a3a32;
            margin-bottom: 0.3rem;
        }
        
        .data-info p {
            color: #4a6b60;
            font-size: 0.9rem;
        }
        
        /* Danger Zone */
        .danger-zone {
            border: 2px solid var(--danger);
            border-radius: 48px;
            padding: 2rem;
            margin-top: 2rem;
        }
        
        .danger-zone-title {
            color: var(--danger);
            font-weight: 600;
            margin-bottom: 1rem;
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
            
            .settings-nav {
                justify-content: center;
            }
            
            .settings-nav-item {
                padding: 0.8rem 1.2rem;
                font-size: 0.9rem;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .data-item {
                flex-direction: column;
                gap: 1rem;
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
                <a href="profile.php">
                    <i class="fas fa-user"></i>
                    <span>My Profile</span>
                </a>
            </li>
            <li>
                <a href="settings.php" class="active">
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
            <h1>⚙️ Settings</h1>
            <p>Customize your Volunteer Connect experience</p>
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

        <!-- Settings Navigation -->
        <div class="settings-nav">
            <a href="#general" class="settings-nav-item active" onclick="showSection('general')">
                <i class="fas fa-sliders-h"></i> General
            </a>
            <a href="#notifications" class="settings-nav-item" onclick="showSection('notifications')">
                <i class="fas fa-bell"></i> Notifications
            </a>
            <a href="#privacy" class="settings-nav-item" onclick="showSection('privacy')">
                <i class="fas fa-lock"></i> Privacy
            </a>
            <a href="#preferences" class="settings-nav-item" onclick="showSection('preferences')">
                <i class="fas fa-heart"></i> Preferences
            </a>
            <a href="#data" class="settings-nav-item" onclick="showSection('data')">
                <i class="fas fa-database"></i> Data
            </a>
        </div>

        <!-- General Settings Section -->
        <div id="general-section" class="settings-section" style="display: block;">
            <h2 class="section-title">
                <i class="fas fa-sliders-h"></i>
                General Settings
            </h2>
            
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="language">Language</label>
                        <select id="language" name="language">
                            <?php foreach ($languages as $code => $name): ?>
                                <option value="<?php echo $code; ?>" <?php echo ($settings['language'] ?? 'en') == $code ? 'selected' : ''; ?>>
                                    <?php echo $name; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="timezone">Timezone</label>
                        <select id="timezone" name="timezone">
                            <?php foreach ($timezones as $tz => $name): ?>
                                <option value="<?php echo $tz; ?>" <?php echo ($settings['timezone'] ?? 'Asia/Kolkata') == $tz ? 'selected' : ''; ?>>
                                    <?php echo $name; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="date_format">Date Format</label>
                        <select id="date_format" name="date_format">
                            <?php foreach ($date_formats as $format => $example): ?>
                                <option value="<?php echo $format; ?>" <?php echo ($settings['date_format'] ?? 'd M, Y') == $format ? 'selected' : ''; ?>>
                                    <?php echo $example; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="time_format">Time Format</label>
                        <select id="time_format" name="time_format">
                            <?php foreach ($time_formats as $format => $label): ?>
                                <option value="<?php echo $format; ?>" <?php echo ($settings['time_format'] ?? '12h') == $format ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="items_per_page">Items Per Page</label>
                        <select id="items_per_page" name="items_per_page">
                            <?php foreach ($items_per_page_options as $num): ?>
                                <option value="<?php echo $num; ?>" <?php echo ($settings['items_per_page'] ?? 10) == $num ? 'selected' : ''; ?>>
                                    <?php echo $num; ?> items
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="dashboard_layout">Dashboard Layout</label>
                        <select id="dashboard_layout" name="dashboard_layout">
                            <?php foreach ($dashboard_layouts as $layout => $label): ?>
                                <option value="<?php echo $layout; ?>" <?php echo ($settings['dashboard_layout'] ?? 'default') == $layout ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="theme">Theme</label>
                        <select id="theme" name="theme">
                            <?php foreach ($themes as $theme_value => $theme_label): ?>
                                <option value="<?php echo $theme_value; ?>" <?php echo ($settings['theme'] ?? 'light') == $theme_value ? 'selected' : ''; ?>>
                                    <?php echo $theme_label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="font_size">Font Size</label>
                        <select id="font_size" name="font_size">
                            <?php foreach ($font_sizes as $size_value => $size_label): ?>
                                <option value="<?php echo $size_value; ?>" <?php echo ($settings['font_size'] ?? 'medium') == $size_value ? 'selected' : ''; ?>>
                                    <?php echo $size_label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group full-width">
                        <div class="toggle-label">
                            <span style="flex: 1;">Enable Animations</span>
                            <label class="toggle-switch">
                                <input type="checkbox" name="animations" <?php echo ($settings['animations'] ?? 1) ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                        
                        <div class="toggle-label">
                            <span style="flex: 1;">Compact View</span>
                            <label class="toggle-switch">
                                <input type="checkbox" name="compact_view" <?php echo ($settings['compact_view'] ?? 0) ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_general" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save General Settings
                    </button>
                    <button type="reset" class="btn">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Notifications Settings Section -->
        <div id="notifications-section" class="settings-section" style="display: none;">
            <h2 class="section-title">
                <i class="fas fa-bell"></i>
                Notification Preferences
            </h2>
            
            <form method="POST">
                <div class="info-box">
                    <div class="info-box-title">Notification Channels</div>
                    <p style="color: #4a6b60;">Choose how you want to receive notifications</p>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="email_notifications" <?php echo ($notification_settings['email_notifications'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Email Notifications</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="push_notifications" <?php echo ($notification_settings['push_notifications'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Push Notifications (Browser)</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="sms_notifications" <?php echo ($notification_settings['sms_notifications'] ?? 0) ? 'checked' : ''; ?>>
                        <span>SMS Notifications</span>
                    </label>
                </div>
                
                <div class="info-box" style="margin-top: 2rem;">
                    <div class="info-box-title">Event Notifications</div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="event_reminders" <?php echo ($notification_settings['event_reminders'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Event Reminders</span>
                    </label>
                    
                    <div style="margin-left: 2rem; margin-bottom: 1rem;">
                        <label for="reminder_time">Remind me</label>
                        <select id="reminder_time" name="reminder_time" style="width: auto; display: inline-block; margin-left: 0.5rem;">
                            <option value="1" <?php echo ($notification_settings['reminder_time'] ?? 24) == 1 ? 'selected' : ''; ?>>1 hour before</option>
                            <option value="2" <?php echo ($notification_settings['reminder_time'] ?? 24) == 2 ? 'selected' : ''; ?>>2 hours before</option>
                            <option value="6" <?php echo ($notification_settings['reminder_time'] ?? 24) == 6 ? 'selected' : ''; ?>>6 hours before</option>
                            <option value="12" <?php echo ($notification_settings['reminder_time'] ?? 24) == 12 ? 'selected' : ''; ?>>12 hours before</option>
                            <option value="24" <?php echo ($notification_settings['reminder_time'] ?? 24) == 24 ? 'selected' : ''; ?>>1 day before</option>
                            <option value="48" <?php echo ($notification_settings['reminder_time'] ?? 24) == 48 ? 'selected' : ''; ?>>2 days before</option>
                        </select>
                    </div>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="new_event_alerts" <?php echo ($notification_settings['new_event_alerts'] ?? 1) ? 'checked' : ''; ?>>
                        <span>New Event Alerts (matching your interests)</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="event_updates" <?php echo ($notification_settings['event_updates'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Event Updates (schedule changes, cancellations)</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="registration_confirmation" <?php echo ($notification_settings['registration_confirmation'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Registration Confirmation</span>
                    </label>
                </div>
                
                <div class="info-box" style="margin-top: 2rem;">
                    <div class="info-box-title">Activity Notifications</div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="hours_approved" <?php echo ($notification_settings['hours_approved'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Hours Approved</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="achievement_earned" <?php echo ($notification_settings['achievement_earned'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Achievement Earned</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="message_notifications" <?php echo ($notification_settings['message_notifications'] ?? 1) ? 'checked' : ''; ?>>
                        <span>New Messages</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="friend_activity" <?php echo ($notification_settings['friend_activity'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Friend Activity</span>
                    </label>
                </div>
                
                <div class="info-box" style="margin-top: 2rem;">
                    <div class="info-box-title">Email Digest</div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="weekly_digest" <?php echo ($notification_settings['weekly_digest'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Weekly Digest (summary of your week)</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="newsletter" <?php echo ($notification_settings['newsletter'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Newsletter (monthly updates)</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="marketing_emails" <?php echo ($notification_settings['marketing_emails'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Marketing Emails (promotions and tips)</span>
                    </label>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_notifications" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Notification Preferences
                    </button>
                </div>
            </form>
        </div>

        <!-- Privacy Settings Section -->
        <div id="privacy-section" class="settings-section" style="display: none;">
            <h2 class="section-title">
                <i class="fas fa-lock"></i>
                Privacy Settings
            </h2>
            
            <form method="POST">
                <div class="form-group">
                    <label for="profile_visibility">Profile Visibility</label>
                    <select id="profile_visibility" name="profile_visibility">
                        <?php foreach ($visibility_options as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo ($privacy_settings['profile_visibility'] ?? 'public') == $value ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="activity_visibility">Activity Visibility</label>
                    <select id="activity_visibility" name="activity_visibility">
                        <?php foreach ($activity_visibility_options as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo ($privacy_settings['activity_visibility'] ?? 'public') == $value ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="info-box" style="margin-top: 2rem;">
                    <div class="info-box-title">Profile Information Visibility</div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_email" <?php echo ($privacy_settings['show_email'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Show Email on Profile</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_phone" <?php echo ($privacy_settings['show_phone'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Show Phone Number</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_address" <?php echo ($privacy_settings['show_address'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Show Address</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_hours" <?php echo ($privacy_settings['show_hours'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Show Total Hours</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_achievements" <?php echo ($privacy_settings['show_achievements'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Show Achievements</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_upcoming_events" <?php echo ($privacy_settings['show_upcoming_events'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Show Upcoming Events</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_past_events" <?php echo ($privacy_settings['show_past_events'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Show Past Events</span>
                    </label>
                </div>
                
                <div class="info-box" style="margin-top: 2rem;">
                    <div class="info-box-title">Social & Communication</div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="allow_messages" <?php echo ($privacy_settings['allow_messages'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Allow Others to Message Me</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="allow_friend_requests" <?php echo ($privacy_settings['allow_friend_requests'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Allow Friend Requests</span>
                    </label>
                    
                    <label class="checkbox-item">
                        <input type="checkbox" name="show_on_leaderboard" <?php echo ($privacy_settings['show_on_leaderboard'] ?? 1) ? 'checked' : ''; ?>>
                        <span>Show on Leaderboard</span>
                    </label>
                </div>
                
                <div class="info-box" style="margin-top: 2rem;">
                    <div class="info-box-title">Data & Analytics</div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="data_sharing" <?php echo ($privacy_settings['data_sharing'] ?? 0) ? 'checked' : ''; ?>>
                        <span>Share Anonymous Data for Research</span>
                    </label>
                    <p style="color: #4a6b60; font-size: 0.9rem; margin-left: 2rem;">
                        Help us improve the platform by sharing anonymous usage data
                    </p>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_privacy" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Privacy Settings
                    </button>
                </div>
            </form>
        </div>

        <!-- Preferences Section -->
        <div id="preferences-section" class="settings-section" style="display: none;">
            <h2 class="section-title">
                <i class="fas fa-heart"></i>
                Category Preferences
            </h2>
            
            <p style="color: #4a6b60; margin-bottom: 2rem;">
                Select the types of events you're interested in. We'll recommend events based on your preferences.
            </p>
            
            <form method="POST">
                <div class="category-grid">
                    <?php foreach ($categories as $category): ?>
                        <label class="category-item">
                            <input type="checkbox" name="preferred_categories[]" value="<?php echo $category['category_id']; ?>"
                                <?php echo in_array($category['category_id'], $preferred_categories ?? []) ? 'checked' : ''; ?>>
                            <i class="fas <?php echo $category['icon'] ?? 'fa-tag'; ?>"></i>
                            <?php echo htmlspecialchars($category['category_name']); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_categories" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Preferences
                    </button>
                </div>
            </form>
        </div>

        <!-- Data Management Section -->
        <div id="data-section" class="settings-section" style="display: none;">
            <h2 class="section-title">
                <i class="fas fa-database"></i>
                Data Management
            </h2>
            
            <div class="data-item">
                <div class="data-info">
                    <h3>Export Your Data</h3>
                    <p>Download all your personal data, including profile, events, and hours</p>
                </div>
                <form method="POST">
                    <button type="submit" name="export_data" class="btn btn-primary">
                        <i class="fas fa-download"></i> Export Data
                    </button>
                </form>
            </div>
            
            <div class="data-item">
                <div class="data-info">
                    <h3>Download Certificate History</h3>
                    <p>Get a PDF of all your earned certificates</p>
                </div>
                <form method="POST" action="download-certificates.php">
                    <button type="submit" class="btn">
                        <i class="fas fa-certificate"></i> Download Certificates
                    </button>
                </form>
            </div>
            
            <div class="data-item">
                <div class="data-info">
                    <h3>Activity Report</h3>
                    <p>Generate a detailed report of your volunteering activity</p>
                </div>
                <form method="POST" action="generate-report.php">
                    <button type="submit" class="btn">
                        <i class="fas fa-file-pdf"></i> Generate Report
                    </button>
                </form>
            </div>
            
            <div class="danger-zone">
                <h3 class="danger-zone-title">⚠️ Danger Zone</h3>
                
                <div class="data-item">
                    <div class="data-info">
                        <h3>Clear All Data</h3>
                        <p>Remove all your activity data but keep your account</p>
                    </div>
                    <form method="POST" onsubmit="return confirm('Are you sure you want to clear all your activity data? This cannot be undone.');">
                        <button type="submit" name="clear_all_data" class="btn btn-warning">
                            <i class="fas fa-eraser"></i> Clear Data
                        </button>
                    </form>
                </div>
                
                <div class="data-item">
                    <div class="data-info">
                        <h3>Deactivate Account</h3>
                        <p>Temporarily disable your account</p>
                    </div>
                    <form method="POST" action="deactivate-account.php">
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Are you sure you want to deactivate your account? You can reactivate anytime by logging in.');">
                            <i class="fas fa-ban"></i> Deactivate
                        </button>
                    </form>
                </div>
                
                <div class="data-item">
                    <div class="data-info">
                        <h3>Delete Account</h3>
                        <p>Permanently delete your account and all data</p>
                    </div>
                    <form method="POST" action="delete-account.php">
                        <button type="submit" class="btn btn-danger" onclick="return confirm('WARNING: This will permanently delete all your data. This action cannot be undone. Are you absolutely sure?');">
                            <i class="fas fa-trash"></i> Delete Permanently
                        </button>
                    </form>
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

        // Section switching
        function showSection(section) {
            // Hide all sections
            document.querySelectorAll('.settings-section').forEach(s => {
                s.style.display = 'none';
            });
            
            // Remove active class from all nav items
            document.querySelectorAll('.settings-nav-item').forEach(item => {
                item.classList.remove('active');
            });
            
            // Show selected section
            document.getElementById(section + '-section').style.display = 'block';
            
            // Add active class to clicked nav item
            event.target.classList.add('active');
        }

        // Handle hash navigation
        window.addEventListener('load', function() {
            const hash = window.location.hash.substring(1);
            if (hash) {
                showSection(hash);
            }
        });

        // Confirmation for data actions
        document.querySelectorAll('[onclick*="confirm"]').forEach(btn => {
            btn.addEventListener('click', function(e) {
                if (!confirm('Are you sure?')) {
                    e.preventDefault();
                }
            });
        });

        // Toggle reminder time based on event reminders checkbox
        const eventReminders = document.querySelector('input[name="event_reminders"]');
        const reminderTime = document.getElementById('reminder_time');
        
        if (eventReminders && reminderTime) {
            function toggleReminderTime() {
                reminderTime.disabled = !eventReminders.checked;
            }
            
            eventReminders.addEventListener('change', toggleReminderTime);
            toggleReminderTime();
        }
    </script>
</body>
</html>