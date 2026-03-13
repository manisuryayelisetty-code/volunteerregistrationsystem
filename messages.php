<?php
// messages.php - Message system for volunteers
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
$conversations = [];
$current_conversation = null;
$messages = [];
$contacts = [];
$unread_count = 0;
$total_unread = 0;
$success_message = '';
$error_message = '';

// Get conversation ID from URL
$conversation_id = isset($_GET['conversation']) ? (int)$_GET['conversation'] : 0;
$action = isset($_GET['action']) ? $_GET['action'] : '';

try {
    // Get volunteer details
    $stmt = $pdo->prepare("
        SELECT v.*, u.email, u.profile_picture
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
            'profile_picture' => 'default-avatar.png'
        ];
    }

    // Handle message actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // Send new message
        if (isset($_POST['send_message'])) {
            $receiver_id = (int)($_POST['receiver_id'] ?? 0);
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');
            $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
            
            if (empty($message)) {
                $error_message = "Message cannot be empty.";
            } elseif ($receiver_id <= 0) {
                $error_message = "Please select a recipient.";
            } else {
                // Check if receiver exists and allows messages
                $stmt = $pdo->prepare("
                    SELECT u.user_id, u.user_type, ps.allow_messages 
                    FROM users u
                    LEFT JOIN privacy_settings ps ON u.user_id = ps.user_id
                    WHERE u.user_id = ? AND u.is_active = 1
                ");
                $stmt->execute([$receiver_id]);
                $receiver = $stmt->fetch();
                
                if (!$receiver) {
                    $error_message = "Recipient not found.";
                } elseif (isset($receiver['allow_messages']) && $receiver['allow_messages'] == 0) {
                    $error_message = "This user does not accept messages.";
                } else {
                    // Insert message
                    $stmt = $pdo->prepare("
                        INSERT INTO messages 
                        (sender_id, receiver_id, subject, message, parent_message_id, created_at) 
                        VALUES (?, ?, ?, ?, ?, NOW())
                    ");
                    
                    $result = $stmt->execute([
                        $user_id, 
                        $receiver_id, 
                        $subject, 
                        $message, 
                        $parent_id
                    ]);
                    
                    if ($result) {
                        $message_id = $pdo->lastInsertId();
                        
                        // Create notification for receiver
                        $sender_name = $volunteer['full_name'];
                        $notif_stmt = $pdo->prepare("
                            INSERT INTO notifications 
                            (user_id, title, message, type, link, created_at) 
                            VALUES (?, ?, ?, 'info', ?, NOW())
                        ");
                        $notif_stmt->execute([
                            $receiver_id,
                            "New message from $sender_name",
                            substr($message, 0, 100) . (strlen($message) > 100 ? '...' : ''),
                            "messages.php?conversation=$message_id"
                        ]);
                        
                        $success_message = "Message sent successfully!";
                        
                        // Redirect to conversation
                        header("Location: messages.php?conversation=$message_id");
                        exit();
                    } else {
                        $error_message = "Failed to send message.";
                    }
                }
            }
        }
        
        // Reply to message
        elseif (isset($_POST['reply_message'])) {
            $conversation_id = (int)($_POST['conversation_id'] ?? 0);
            $message = trim($_POST['reply'] ?? '');
            $parent_id = (int)($_POST['parent_id'] ?? 0);
            
            if (empty($message)) {
                $error_message = "Reply cannot be empty.";
            } elseif ($conversation_id <= 0) {
                $error_message = "Invalid conversation.";
            } else {
                // Get conversation details
                $stmt = $pdo->prepare("
                    SELECT * FROM messages 
                    WHERE message_id = ? 
                    AND (sender_id = ? OR receiver_id = ?)
                ");
                $stmt->execute([$conversation_id, $user_id, $user_id]);
                $original = $stmt->fetch();
                
                if ($original) {
                    $receiver_id = ($original['sender_id'] == $user_id) ? $original['receiver_id'] : $original['sender_id'];
                    
                    // Insert reply
                    $stmt = $pdo->prepare("
                        INSERT INTO messages 
                        (sender_id, receiver_id, subject, message, parent_message_id, created_at) 
                        VALUES (?, ?, ?, ?, ?, NOW())
                    ");
                    
                    $subject = "Re: " . ($original['subject'] ?? 'No Subject');
                    
                    $result = $stmt->execute([
                        $user_id,
                        $receiver_id,
                        $subject,
                        $message,
                        $conversation_id
                    ]);
                    
                    if ($result) {
                        // Mark original as read
                        $stmt = $pdo->prepare("
                            UPDATE messages SET is_read = 1 
                            WHERE message_id = ? AND receiver_id = ?
                        ");
                        $stmt->execute([$conversation_id, $user_id]);
                        
                        $success_message = "Reply sent successfully!";
                        
                        // Redirect back to conversation
                        header("Location: messages.php?conversation=$conversation_id");
                        exit();
                    } else {
                        $error_message = "Failed to send reply.";
                    }
                } else {
                    $error_message = "Conversation not found.";
                }
            }
        }
        
        // Mark as read
        elseif (isset($_POST['mark_read'])) {
            $message_ids = $_POST['message_ids'] ?? [];
            
            if (!empty($message_ids)) {
                $placeholders = implode(',', array_fill(0, count($message_ids), '?'));
                $params = array_merge($message_ids, [$user_id]);
                
                $stmt = $pdo->prepare("
                    UPDATE messages SET is_read = 1 
                    WHERE message_id IN ($placeholders) AND receiver_id = ?
                ");
                $stmt->execute($params);
                
                $success_message = "Messages marked as read.";
            }
        }
        
        // Delete conversation
        elseif (isset($_POST['delete_conversation'])) {
            $conversation_id = (int)($_POST['conversation_id'] ?? 0);
            
            if ($conversation_id > 0) {
                // Soft delete or hide from user (we'll just mark as deleted for this user)
                // In a real app, you might want to implement a deleted_for column
                $stmt = $pdo->prepare("
                    DELETE FROM messages 
                    WHERE (message_id = ? OR parent_message_id = ?)
                    AND (sender_id = ? OR receiver_id = ?)
                ");
                $result = $stmt->execute([$conversation_id, $conversation_id, $user_id, $user_id]);
                
                if ($result) {
                    $success_message = "Conversation deleted.";
                    header("Location: messages.php");
                    exit();
                } else {
                    $error_message = "Failed to delete conversation.";
                }
            }
        }
        
        // Archive conversation
        elseif (isset($_POST['archive_conversation'])) {
            $conversation_id = (int)($_POST['conversation_id'] ?? 0);
            
            if ($conversation_id > 0) {
                // You could implement an archive column in messages table
                $success_message = "Conversation archived (demo feature).";
            }
        }
        
        // Create new conversation
        elseif (isset($_POST['start_conversation'])) {
            $contact_id = (int)($_POST['contact_id'] ?? 0);
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');
            
            if (empty($message)) {
                $error_message = "Message cannot be empty.";
            } elseif ($contact_id <= 0) {
                $error_message = "Please select a contact.";
            } else {
                // Check if contact exists
                $stmt = $pdo->prepare("
                    SELECT user_id, user_type FROM users WHERE user_id = ? AND is_active = 1
                ");
                $stmt->execute([$contact_id]);
                $contact = $stmt->fetch();
                
                if ($contact) {
                    // Insert message
                    $stmt = $pdo->prepare("
                        INSERT INTO messages 
                        (sender_id, receiver_id, subject, message, created_at) 
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    
                    $result = $stmt->execute([
                        $user_id,
                        $contact_id,
                        $subject ?: 'New Conversation',
                        $message
                    ]);
                    
                    if ($result) {
                        $message_id = $pdo->lastInsertId();
                        $success_message = "Conversation started!";
                        header("Location: messages.php?conversation=$message_id");
                        exit();
                    }
                }
            }
        }
    }

    // Get all conversations for the user
    $stmt = $pdo->prepare("
        SELECT 
            m.message_id,
            m.sender_id,
            m.receiver_id,
            m.subject,
            m.message,
            m.created_at,
            m.is_read,
            m.parent_message_id,
            CASE 
                WHEN m.sender_id = ? THEN m.receiver_id 
                ELSE m.sender_id 
            END as other_user_id,
            CASE 
                WHEN m.sender_id = ? THEN 'sent' 
                ELSE 'received' 
            END as direction,
            u.profile_picture,
            u.user_type,
            COALESCE(v.full_name, o.organization_name, 'Unknown') as other_user_name,
            v.volunteer_id,
            o.organizer_id,
            (SELECT COUNT(*) FROM messages WHERE parent_message_id = m.message_id) as reply_count,
            (SELECT COUNT(*) FROM messages WHERE parent_message_id = m.message_id AND receiver_id = ? AND is_read = 0) as unread_replies
        FROM messages m
        LEFT JOIN users u ON CASE 
            WHEN m.sender_id = ? THEN m.receiver_id 
            ELSE m.sender_id 
        END = u.user_id
        LEFT JOIN volunteers v ON u.user_id = v.user_id AND u.user_type = 'volunteer'
        LEFT JOIN organizers o ON u.user_id = o.user_id AND u.user_type = 'organizer'
        WHERE (m.sender_id = ? OR m.receiver_id = ?)
        AND m.parent_message_id IS NULL
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
    $conversations_data = $stmt->fetchAll();
    
    if ($conversations_data) {
        $conversations = $conversations_data;
    }

    // Get total unread count
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total FROM messages 
        WHERE receiver_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $unread_data = $stmt->fetch();
    $total_unread = $unread_data['total'] ?? 0;

    // Get specific conversation if requested
    if ($conversation_id > 0) {
        // Verify user has access to this conversation
        $stmt = $pdo->prepare("
            SELECT * FROM messages 
            WHERE message_id = ? 
            AND (sender_id = ? OR receiver_id = ?)
        ");
        $stmt->execute([$conversation_id, $user_id, $user_id]);
        $current_conversation = $stmt->fetch();
        
        if ($current_conversation) {
            // Get all messages in this conversation
            $stmt = $pdo->prepare("
                SELECT 
                    m.*,
                    CASE 
                        WHEN m.sender_id = ? THEN 'me' 
                        ELSE 'them' 
                    END as message_type,
                    CASE 
                        WHEN m.sender_id = ? THEN m.receiver_id 
                        ELSE m.sender_id 
                    END as other_user_id,
                    u.profile_picture,
                    COALESCE(v.full_name, o.organization_name, 'Unknown') as sender_name
                FROM messages m
                LEFT JOIN users u ON m.sender_id = u.user_id
                LEFT JOIN volunteers v ON u.user_id = v.user_id AND u.user_type = 'volunteer'
                LEFT JOIN organizers o ON u.user_id = o.user_id AND u.user_type = 'organizer'
                WHERE (m.message_id = ? OR m.parent_message_id = ?)
                AND (m.sender_id = ? OR m.receiver_id = ?)
                ORDER BY m.created_at ASC
            ");
            $stmt->execute([$user_id, $user_id, $conversation_id, $conversation_id, $user_id, $user_id]);
            $messages_data = $stmt->fetchAll();
            
            if ($messages_data) {
                $messages = $messages_data;
            }
            
            // Mark unread messages in this conversation as read
            $stmt = $pdo->prepare("
                UPDATE messages SET is_read = 1 
                WHERE (message_id = ? OR parent_message_id = ?)
                AND receiver_id = ? AND is_read = 0
            ");
            $stmt->execute([$conversation_id, $conversation_id, $user_id]);
        } else {
            $error_message = "Conversation not found.";
            $conversation_id = 0;
        }
    }

    // Get contacts for new message (recent conversations and organizations)
    $stmt = $pdo->prepare("
        SELECT DISTINCT 
            u.user_id,
            u.user_type,
            COALESCE(v.full_name, o.organization_name) as name,
            v.volunteer_id,
            o.organizer_id,
            u.profile_picture,
            (
                SELECT message FROM messages 
                WHERE (sender_id = u.user_id OR receiver_id = u.user_id)
                AND (sender_id = ? OR receiver_id = ?)
                ORDER BY created_at DESC LIMIT 1
            ) as last_message,
            (
                SELECT created_at FROM messages 
                WHERE (sender_id = u.user_id OR receiver_id = u.user_id)
                AND (sender_id = ? OR receiver_id = ?)
                ORDER BY created_at DESC LIMIT 1
            ) as last_contact
        FROM users u
        LEFT JOIN volunteers v ON u.user_id = v.user_id AND u.user_type = 'volunteer'
        LEFT JOIN organizers o ON u.user_id = o.user_id AND u.user_type = 'organizer'
        WHERE u.user_id != ?
        AND u.is_active = 1
        AND EXISTS (
            SELECT 1 FROM messages 
            WHERE (sender_id = u.user_id OR receiver_id = u.user_id)
            AND (sender_id = ? OR receiver_id = ?)
        )
        ORDER BY last_contact DESC
        LIMIT 10
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
    $recent_contacts = $stmt->fetchAll();

    // Get organizations for new message
    $stmt = $pdo->prepare("
        SELECT 
            u.user_id,
            o.organization_name as name,
            u.profile_picture
        FROM users u
        JOIN organizers o ON u.user_id = o.user_id
        WHERE u.user_type = 'organizer' AND u.is_active = 1
        ORDER BY o.organization_name
        LIMIT 20
    ");
    $stmt->execute();
    $organizations = $stmt->fetchAll();

    // Merge contacts
    $contacts = array_merge($recent_contacts, $organizations);
    
    // Remove duplicates by user_id
    $unique_contacts = [];
    foreach ($contacts as $contact) {
        if (!isset($unique_contacts[$contact['user_id']])) {
            $unique_contacts[$contact['user_id']] = $contact;
        }
    }
    $contacts = array_values($unique_contacts);

} catch(PDOException $e) {
    error_log("Messages error: " . $e->getMessage());
    $error_message = "An error occurred loading your messages.";
    
    // Ensure variables are defined even on error
    $volunteer = $volunteer ?? ['full_name' => 'Volunteer'];
    $conversations = $conversations ?? [];
    $messages = $messages ?? [];
    $contacts = $contacts ?? [];
    $total_unread = $total_unread ?? 0;
}

// Format time for display
function formatMessageTime($timestamp) {
    $now = time();
    $msg_time = strtotime($timestamp);
    $diff = $now - $msg_time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 172800) {
        return 'Yesterday';
    } elseif ($diff < 604800) {
        return date('l', $msg_time); // Day name
    } else {
        return date('M d', $msg_time);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Volunteer Connect</title>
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
        
        .header-stats {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .unread-badge {
            background: var(--danger);
            color: white;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .new-message-btn {
            background: var(--primary);
            color: white;
            padding: 0.8rem 1.5rem;
            border-radius: 40px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: 0.2s;
        }
        
        .new-message-btn:hover {
            background: #155a4a;
            transform: translateY(-2px);
        }
        
        /* Messages Container */
        .messages-container {
            background: white;
            border-radius: 48px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            display: flex;
            height: calc(100vh - 250px);
            min-height: 500px;
        }
        
        /* Conversations List */
        .conversations-list {
            width: 350px;
            border-right: 2px solid var(--light-bg);
            overflow-y: auto;
        }
        
        .conversations-header {
            padding: 1.5rem;
            border-bottom: 2px solid var(--light-bg);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .conversations-title {
            color: var(--primary);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .conversation-search {
            padding: 1rem 1.5rem;
            border-bottom: 2px solid var(--light-bg);
        }
        
        .conversation-search input {
            width: 100%;
            padding: 0.8rem 1rem;
            border: 2px solid #e0e0e0;
            border-radius: 40px;
            outline: none;
            transition: 0.2s;
        }
        
        .conversation-search input:focus {
            border-color: var(--primary);
        }
        
        .conversation-item {
            display: flex;
            gap: 1rem;
            padding: 1rem 1.5rem;
            cursor: pointer;
            transition: 0.2s;
            border-bottom: 1px solid var(--light-bg);
            position: relative;
        }
        
        .conversation-item:hover {
            background: var(--light-bg);
        }
        
        .conversation-item.active {
            background: var(--light-bg);
            border-left: 4px solid var(--primary);
        }
        
        .conversation-item.unread {
            background: #fff3e0;
        }
        
        .conversation-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            flex-shrink: 0;
        }
        
        .conversation-avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .conversation-info {
            flex: 1;
            min-width: 0;
        }
        
        .conversation-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.3rem;
        }
        
        .conversation-name {
            font-weight: 600;
            color: #1a3a32;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .conversation-time {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        .conversation-subject {
            font-size: 0.9rem;
            color: var(--primary);
            margin-bottom: 0.2rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .conversation-preview {
            font-size: 0.9rem;
            color: #4a6b60;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .conversation-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--danger);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        /* Message Area */
        .message-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .message-header {
            padding: 1.5rem;
            border-bottom: 2px solid var(--light-bg);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .message-contact-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .message-contact-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .message-contact-details h3 {
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .message-contact-details p {
            color: #4a6b60;
            font-size: 0.9rem;
        }
        
        .message-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .message-action-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid var(--primary);
            background: transparent;
            color: var(--primary);
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .message-action-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .message-action-btn.danger:hover {
            background: var(--danger);
            border-color: var(--danger);
        }
        
        /* Messages Thread */
        .messages-thread {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .message-bubble {
            display: flex;
            gap: 1rem;
            max-width: 80%;
        }
        
        .message-bubble.me {
            align-self: flex-end;
            flex-direction: row-reverse;
        }
        
        .message-bubble-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        
        .message-bubble-content {
            background: var(--light-bg);
            border-radius: 24px;
            padding: 1rem;
            position: relative;
        }
        
        .message-bubble.me .message-bubble-content {
            background: var(--primary);
            color: white;
        }
        
        .message-bubble-sender {
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
            color: var(--primary);
        }
        
        .message-bubble.me .message-bubble-sender {
            color: rgba(255,255,255,0.9);
        }
        
        .message-bubble-text {
            margin-bottom: 0.3rem;
            line-height: 1.5;
        }
        
        .message-bubble-time {
            font-size: 0.7rem;
            color: #4a6b60;
            text-align: right;
        }
        
        .message-bubble.me .message-bubble-time {
            color: rgba(255,255,255,0.7);
        }
        
        .message-divider {
            text-align: center;
            margin: 1rem 0;
            position: relative;
        }
        
        .message-divider::before {
            content: '';
            position: absolute;
            left: 0;
            top: 50%;
            width: 100%;
            height: 1px;
            background: var(--light-bg);
        }
        
        .message-divider span {
            background: white;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            color: #4a6b60;
            position: relative;
            z-index: 1;
        }
        
        /* Message Input */
        .message-input-area {
            padding: 1.5rem;
            border-top: 2px solid var(--light-bg);
        }
        
        .message-form {
            display: flex;
            gap: 1rem;
            align-items: flex-end;
        }
        
        .message-input {
            flex: 1;
        }
        
        .message-input textarea {
            width: 100%;
            padding: 1rem;
            border: 2px solid #e0e0e0;
            border-radius: 24px;
            resize: none;
            outline: none;
            transition: 0.2s;
            font-family: inherit;
        }
        
        .message-input textarea:focus {
            border-color: var(--primary);
        }
        
        .message-send-btn {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            border: none;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .message-send-btn:hover {
            background: #155a4a;
            transform: scale(1.1);
        }
        
        /* Empty States */
        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 3rem;
            text-align: center;
            color: #4a6b60;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: var(--primary);
            margin-bottom: 1rem;
            opacity: 0.5;
        }
        
        .empty-state h3 {
            color: #1a3a32;
            margin-bottom: 0.5rem;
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
            transition: 0.2s;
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
            
            .messages-container {
                flex-direction: column;
                height: auto;
            }
            
            .conversations-list {
                width: 100%;
                max-height: 300px;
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
            
            .message-bubble {
                max-width: 100%;
            }
            
            .modal-content {
                padding: 1.5rem;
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
        
        /* Contact List */
        .contact-list {
            max-height: 300px;
            overflow-y: auto;
        }
        
        .contact-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.8rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .contact-item:hover {
            background: var(--light-bg);
        }
        
        .contact-item.selected {
            background: var(--primary);
            color: white;
        }
        
        .contact-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .contact-info {
            flex: 1;
        }
        
        .contact-name {
            font-weight: 600;
            color: #1a3a32;
        }
        
        .contact-item.selected .contact-name {
            color: white;
        }
        
        .contact-type {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        .contact-item.selected .contact-type {
            color: rgba(255,255,255,0.8);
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
                <a href="settings.php">
                    <i class="fas fa-cog"></i>
                    <span>Settings</span>
                </a>
            </li>
            <li>
                <a href="messages.php" class="active">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                    <?php if ($total_unread > 0): ?>
                        <span style="margin-left: auto; background: var(--danger); color: white; padding: 0.2rem 0.5rem; border-radius: 40px; font-size: 0.7rem;"><?php echo $total_unread; ?></span>
                    <?php endif; ?>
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
                <h1>📨 Messages</h1>
                <p>Connect with organizers and other volunteers</p>
            </div>
            <div class="header-stats">
                <?php if ($total_unread > 0): ?>
                    <div class="unread-badge">
                        <i class="fas fa-envelope"></i> <?php echo $total_unread; ?> unread
                    </div>
                <?php endif; ?>
                <a href="#" class="new-message-btn" onclick="openNewMessageModal()">
                    <i class="fas fa-plus"></i> New Message
                </a>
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

        <!-- Messages Container -->
        <div class="messages-container">
            <!-- Conversations List -->
            <div class="conversations-list">
                <div class="conversations-header">
                    <div class="conversations-title">
                        <i class="fas fa-comments"></i>
                        Conversations
                    </div>
                    <span style="color: #4a6b60;"><?php echo count($conversations); ?></span>
                </div>
                
                <div class="conversation-search">
                    <input type="text" placeholder="Search conversations..." id="searchConversations">
                </div>
                
                <?php if (empty($conversations)): ?>
                    <div style="text-align: center; padding: 2rem; color: #4a6b60;">
                        <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                        <p>No conversations yet</p>
                        <a href="#" onclick="openNewMessageModal()" style="color: var(--primary);">Start a conversation</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($conversations as $conv): ?>
                        <a href="messages.php?conversation=<?php echo $conv['message_id']; ?>" style="text-decoration: none;">
                            <div class="conversation-item <?php echo $conv['message_id'] == $conversation_id ? 'active' : ''; ?> 
                                <?php echo ($conv['unread_replies'] > 0 || ($conv['direction'] == 'received' && !$conv['is_read'])) ? 'unread' : ''; ?>">
                                
                                <div class="conversation-avatar">
                                    <?php if (!empty($conv['profile_picture'])): ?>
                                        <img src="uploads/profiles/<?php echo $conv['profile_picture']; ?>" alt="">
                                    <?php else: ?>
                                        <?php echo strtoupper(substr($conv['other_user_name'], 0, 1)); ?>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="conversation-info">
                                    <div class="conversation-header">
                                        <span class="conversation-name"><?php echo htmlspecialchars($conv['other_user_name']); ?></span>
                                        <span class="conversation-time"><?php echo formatMessageTime($conv['created_at']); ?></span>
                                    </div>
                                    
                                    <div class="conversation-subject">
                                        <?php echo htmlspecialchars($conv['subject'] ?? 'No Subject'); ?>
                                    </div>
                                    
                                    <div class="conversation-preview">
                                        <?php echo htmlspecialchars(substr($conv['message'], 0, 60)) . (strlen($conv['message']) > 60 ? '...' : ''); ?>
                                    </div>
                                </div>
                                
                                <?php if ($conv['unread_replies'] > 0): ?>
                                    <div class="conversation-badge"><?php echo $conv['unread_replies']; ?></div>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Message Area -->
            <div class="message-area">
                <?php if ($conversation_id > 0 && $current_conversation): ?>
                    <!-- Message Header -->
                    <div class="message-header">
                        <div class="message-contact-info">
                            <div class="message-contact-avatar">
                                <?php 
                                    $other_user = null;
                                    foreach ($conversations as $conv) {
                                        if ($conv['message_id'] == $conversation_id) {
                                            $other_user = $conv;
                                            break;
                                        }
                                    }
                                ?>
                                <?php if ($other_user && !empty($other_user['profile_picture'])): ?>
                                    <img src="uploads/profiles/<?php echo $other_user['profile_picture']; ?>" alt="" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;">
                                <?php else: ?>
                                    <?php echo $other_user ? strtoupper(substr($other_user['other_user_name'], 0, 1)) : '?'; ?>
                                <?php endif; ?>
                            </div>
                            <div class="message-contact-details">
                                <h3><?php echo $other_user ? htmlspecialchars($other_user['other_user_name']) : 'Unknown'; ?></h3>
                                <p>
                                    <?php 
                                        if ($other_user) {
                                            if ($other_user['user_type'] == 'volunteer') {
                                                echo 'Volunteer';
                                            } else {
                                                echo 'Organization';
                                            }
                                        }
                                    ?>
                                </p>
                            </div>
                        </div>
                        
                        <div class="message-actions">
                            <button class="message-action-btn" onclick="archiveConversation(<?php echo $conversation_id; ?>)" title="Archive">
                                <i class="fas fa-archive"></i>
                            </button>
                            <button class="message-action-btn danger" onclick="deleteConversation(<?php echo $conversation_id; ?>)" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Messages Thread -->
                    <div class="messages-thread" id="messageThread">
                        <?php 
                        $last_date = null;
                        foreach ($messages as $msg): 
                            $msg_date = date('Y-m-d', strtotime($msg['created_at']));
                            if ($last_date != $msg_date):
                                $last_date = $msg_date;
                        ?>
                            <div class="message-divider">
                                <span>
                                    <?php 
                                        if (date('Y-m-d') == $msg_date) {
                                            echo 'Today';
                                        } elseif (date('Y-m-d', strtotime('-1 day')) == $msg_date) {
                                            echo 'Yesterday';
                                        } else {
                                            echo date('F j, Y', strtotime($msg['created_at']));
                                        }
                                    ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        
                            <div class="message-bubble <?php echo $msg['message_type']; ?>">
                                <div class="message-bubble-avatar">
                                    <?php if ($msg['message_type'] == 'me'): ?>
                                        <?php echo strtoupper(substr($volunteer['full_name'], 0, 1)); ?>
                                    <?php else: ?>
                                        <?php echo $msg['sender_name'] ? strtoupper(substr($msg['sender_name'], 0, 1)) : '?'; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="message-bubble-content">
                                    <?php if ($msg['message_type'] != 'me'): ?>
                                        <div class="message-bubble-sender"><?php echo htmlspecialchars($msg['sender_name']); ?></div>
                                    <?php endif; ?>
                                    <div class="message-bubble-text">
                                        <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                                    </div>
                                    <div class="message-bubble-time">
                                        <?php echo date('g:i A', strtotime($msg['created_at'])); ?>
                                        <?php if ($msg['message_type'] == 'me' && $msg['is_read']): ?>
                                            <i class="fas fa-check-circle" style="margin-left: 0.3rem; color: var(--success);" title="Read"></i>
                                        <?php elseif ($msg['message_type'] == 'me'): ?>
                                            <i class="fas fa-check" style="margin-left: 0.3rem;" title="Sent"></i>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <div id="scrollAnchor"></div>
                    </div>

                    <!-- Message Input -->
                    <div class="message-input-area">
                        <form method="POST" class="message-form">
                            <input type="hidden" name="conversation_id" value="<?php echo $conversation_id; ?>">
                            <input type="hidden" name="parent_id" value="<?php echo $conversation_id; ?>">
                            
                            <div class="message-input">
                                <textarea name="reply" placeholder="Type your message..." rows="3" required></textarea>
                            </div>
                            
                            <button type="submit" name="reply_message" class="message-send-btn">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <!-- Empty State -->
                    <div class="empty-state">
                        <i class="fas fa-comments"></i>
                        <h3>Select a conversation</h3>
                        <p>Choose a conversation from the list or start a new one</p>
                        <a href="#" class="new-message-btn" onclick="openNewMessageModal()" style="margin-top: 1rem; display: inline-block;">
                            <i class="fas fa-plus"></i> New Message
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- New Message Modal -->
    <div class="modal" id="newMessageModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>New Message</h2>
                <span class="modal-close" onclick="closeNewMessageModal()">&times;</span>
            </div>
            
            <form method="POST" id="newMessageForm">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="contact_select">Select Recipient</label>
                        <div class="contact-list">
                            <?php if (!empty($contacts)): ?>
                                <?php foreach ($contacts as $contact): ?>
                                    <div class="contact-item" onclick="selectContact(<?php echo $contact['user_id']; ?>, '<?php echo htmlspecialchars($contact['name']); ?>')">
                                        <div class="contact-avatar">
                                            <?php if (!empty($contact['profile_picture'])): ?>
                                                <img src="uploads/profiles/<?php echo $contact['profile_picture']; ?>" alt="" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;">
                                            <?php else: ?>
                                                <?php echo strtoupper(substr($contact['name'], 0, 1)); ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="contact-info">
                                            <div class="contact-name"><?php echo htmlspecialchars($contact['name']); ?></div>
                                            <div class="contact-type">
                                                <?php echo $contact['user_type'] ?? 'Volunteer'; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p style="text-align: center; color: #4a6b60;">No contacts available</p>
                            <?php endif; ?>
                        </div>
                        
                        <input type="hidden" name="receiver_id" id="selected_receiver" required>
                        <input type="hidden" name="send_message" value="1">
                    </div>
                    
                    <div class="form-group" style="margin-top: 1rem;">
                        <label for="subject">Subject (Optional)</label>
                        <input type="text" id="subject" name="subject" placeholder="Enter subject...">
                    </div>
                    
                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" rows="5" placeholder="Type your message..." required></textarea>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeNewMessageModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Send Message</button>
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

        // Scroll to bottom of messages
        const messageThread = document.getElementById('messageThread');
        if (messageThread) {
            messageThread.scrollTop = messageThread.scrollHeight;
        }

        // Modal functions
        function openNewMessageModal() {
            document.getElementById('newMessageModal').classList.add('active');
        }

        function closeNewMessageModal() {
            document.getElementById('newMessageModal').classList.remove('active');
        }

        // Select contact
        function selectContact(userId, userName) {
            // Remove previous selection
            document.querySelectorAll('.contact-item').forEach(item => {
                item.classList.remove('selected');
            });
            
            // Add selection to clicked item
            event.currentTarget.classList.add('selected');
            
            // Set hidden input value
            document.getElementById('selected_receiver').value = userId;
        }

        // Search conversations
        document.getElementById('searchConversations')?.addEventListener('keyup', function() {
            const searchText = this.value.toLowerCase();
            const conversations = document.querySelectorAll('.conversation-item');
            
            conversations.forEach(conv => {
                const name = conv.querySelector('.conversation-name')?.textContent.toLowerCase() || '';
                const subject = conv.querySelector('.conversation-subject')?.textContent.toLowerCase() || '';
                const preview = conv.querySelector('.conversation-preview')?.textContent.toLowerCase() || '';
                
                if (name.includes(searchText) || subject.includes(searchText) || preview.includes(searchText)) {
                    conv.style.display = 'flex';
                } else {
                    conv.style.display = 'none';
                }
            });
        });

        // Delete conversation
        function deleteConversation(convId) {
            if (confirm('Are you sure you want to delete this conversation? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="delete_conversation" value="1">
                    <input type="hidden" name="conversation_id" value="${convId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Archive conversation
        function archiveConversation(convId) {
            if (confirm('Archive this conversation?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="archive_conversation" value="1">
                    <input type="hidden" name="conversation_id" value="${convId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Auto-resize textarea
        const textareas = document.querySelectorAll('textarea');
        textareas.forEach(textarea => {
            textarea.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight) + 'px';
            });
        });

        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('newMessageModal');
            if (event.target === modal) {
                closeNewMessageModal();
            }
        });

        // Handle Enter key in message input (Shift+Enter for new line, Enter to send)
        document.querySelectorAll('.message-input textarea').forEach(textarea => {
            textarea.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    this.form.submit();
                }
            });
        });

        // Refresh messages every 30 seconds (optional)
        function refreshMessages() {
            const conversationId = <?php echo $conversation_id ?: 0; ?>;
            if (conversationId > 0) {
                // You could implement AJAX refresh here
                console.log('Refresh messages for conversation', conversationId);
            }
        }
        
        // Uncomment to enable auto-refresh
        // setInterval(refreshMessages, 30000);
    </script>
</body>
</html>