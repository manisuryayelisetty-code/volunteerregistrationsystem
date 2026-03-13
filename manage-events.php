<?php
// manage-events.php - Manage all events for organizer
require_once 'db.php';

// Check if user is logged in and is an organizer
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'organizer') {
    $_SESSION['error'] = "Please login as an organizer to access this page.";
    header("Location: login.php");
    exit();
}

$organizer_id = $_SESSION['organizer_id'];
$user_id = $_SESSION['user_id'];

// Initialize variables
$success_message = '';
$error_message = '';
$unread_count = 0;

// DELETE EVENT
if (isset($_GET['delete'])) {
    $event_id = (int)$_GET['delete'];
    
    try {
        // First check if event has any registrations
        $check = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id = ?");
        $check->execute([$event_id]);
        $count = $check->fetchColumn();
        
        if ($count > 0) {
            $error_message = "Cannot delete event with existing registrations. Cancel it instead.";
        } else {
            $stmt = $pdo->prepare("DELETE FROM events WHERE event_id = ? AND organizer_id = ?");
            $stmt->execute([$event_id, $organizer_id]);
            $success_message = "Event deleted successfully!";
        }
    } catch(PDOException $e) {
        $error_message = "Error deleting event: " . $e->getMessage();
    }
    
    // Redirect to avoid form resubmission
    header("Location: manage-events.php?msg=" . urlencode($success_message) . "&error=" . urlencode($error_message));
    exit();
}

// Get messages from redirect
if (isset($_GET['msg'])) {
    $success_message = $_GET['msg'];
}
if (isset($_GET['error'])) {
    $error_message = $_GET['error'];
}

// Pagination
$limit = 6;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

try {
    // Get organizer details for display
    $stmt = $pdo->prepare("SELECT organization_name FROM organizers WHERE organizer_id = ?");
    $stmt->execute([$organizer_id]);
    $organizer = $stmt->fetch();

    // Fetch events with correct table name: event_registrations (not volunteer_registrations)
    $stmt = $pdo->prepare("
        SELECT e.*,
               COUNT(er.registration_id) AS registered_count
        FROM events e
        LEFT JOIN event_registrations er ON e.event_id = er.event_id
        WHERE e.organizer_id = ?
        GROUP BY e.event_id
        ORDER BY e.event_date DESC
        LIMIT ? OFFSET ?
    ");
    
    $stmt->execute([$organizer_id, $limit, $offset]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Total events count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM events WHERE organizer_id = ?");
    $stmt->execute([$organizer_id]);
    $total_events = $stmt->fetchColumn();
    $total_pages = ceil($total_events / $limit);

    // Count unread notifications
    $stmt = $pdo->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_data = $stmt->fetch();
    $unread_count = $unread_data['unread'] ?? 0;

} catch(PDOException $e) {
    error_log("Manage events error: " . $e->getMessage());
    $error_message = "An error occurred loading your events.";
    $events = [];
    $total_events = 0;
    $total_pages = 0;
}

// Helper function for status badge
function getStatusBadge($status) {
    switch($status) {
        case 'upcoming':
            return '<span style="background: #e3f2fd; color: #0d47a1; padding: 4px 12px; border-radius: 40px; font-size: 0.8rem;"><i class="fas fa-clock"></i> Upcoming</span>';
        case 'ongoing':
            return '<span style="background: #fff3cd; color: #856404; padding: 4px 12px; border-radius: 40px; font-size: 0.8rem;"><i class="fas fa-play"></i> Ongoing</span>';
        case 'completed':
            return '<span style="background: #e8f5e9; color: #1b5e20; padding: 4px 12px; border-radius: 40px; font-size: 0.8rem;"><i class="fas fa-check-circle"></i> Completed</span>';
        case 'cancelled':
            return '<span style="background: #ffebee; color: #b71c1c; padding: 4px 12px; border-radius: 40px; font-size: 0.8rem;"><i class="fas fa-times-circle"></i> Cancelled</span>';
        default:
            return '<span style="background: #e0e0e0; color: #4a4a4a; padding: 4px 12px; border-radius: 40px; font-size: 0.8rem;">' . ucfirst($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Events - Volunteer Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        :root {
            --primary: #1e6f5c;
            --secondary: #e8aa42;
            --light-bg: #f0f7f4;
            --danger: #dc3545;
            --success: #28a745;
            --warning: #ffc107;
        }
        
        body {
            background: linear-gradient(135deg, #f0f7f4 0%, #e1f0ea 100%);
            min-height: 100vh;
        }
        
        .top-nav {
            background: white;
            padding: 1rem 5%;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .logo {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
            cursor: pointer;
        }
        
        .nav-links {
            display: flex;
            gap: 2rem;
            align-items: center;
        }
        
        .nav-links a {
            text-decoration: none;
            color: #333;
            font-weight: 500;
        }
        
        .nav-links a:hover {
            color: var(--primary);
        }
        
        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .header {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .header h1 {
            color: var(--primary);
            font-size: 2rem;
        }
        
        .header p {
            color: #666;
            margin-top: 0.3rem;
        }
        
        .create-btn {
            background: var(--primary);
            color: white;
            padding: 1rem 2rem;
            border-radius: 40px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            transition: 0.3s;
        }
        
        .create-btn:hover {
            background: #155a4a;
            transform: translateY(-2px);
        }
        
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
        
        .empty-state {
            background: white;
            border-radius: 20px;
            padding: 4rem;
            text-align: center;
            color: #666;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: var(--primary);
            margin-bottom: 1rem;
            opacity: 0.5;
        }
        
        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }
        
        .event-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 2rem;
        }
        
        .event-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: 0.3s;
        }
        
        .event-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(30,111,92,0.15);
        }
        
        .event-header {
            background: var(--primary);
            color: white;
            padding: 1.5rem;
            position: relative;
        }
        
        .event-date {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: rgba(255,255,255,0.2);
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.9rem;
        }
        
        .event-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            padding-right: 100px;
        }
        
        .event-location {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .event-body {
            padding: 1.5rem;
        }
        
        .event-description {
            color: #666;
            margin-bottom: 1rem;
            line-height: 1.6;
        }
        
        .event-stats {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1rem;
        }
        
        .stat {
            text-align: center;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: #666;
        }
        
        .progress-section {
            margin: 1rem 0;
        }
        
        .progress-label {
            display: flex;
            justify-content: space-between;
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 0.3rem;
        }
        
        .progress {
            height: 8px;
            background: #e0e0e0;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .progress-bar {
            height: 100%;
            background: var(--success);
            border-radius: 10px;
        }
        
        .event-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid #e0e0e0;
        }
        
        .status-badge {
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn {
            padding: 0.6rem 1.2rem;
            border-radius: 40px;
            border: none;
            font-weight: 500;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            font-size: 0.9rem;
        }
        
        .btn-edit {
            background: #3498db;
            color: white;
        }
        
        .btn-edit:hover {
            background: #2980b9;
        }
        
        .btn-delete {
            background: #e74c3c;
            color: white;
        }
        
        .btn-delete:hover {
            background: #c0392b;
        }
        
        .btn-view {
            background: var(--primary);
            color: white;
        }
        
        .btn-view:hover {
            background: #155a4a;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 3rem;
        }
        
        .page-link {
            padding: 0.8rem 1.2rem;
            background: white;
            border-radius: 40px;
            text-decoration: none;
            color: #333;
            font-weight: 500;
            transition: 0.2s;
            border: 2px solid transparent;
        }
        
        .page-link:hover {
            border-color: var(--primary);
        }
        
        .page-link.active {
            background: var(--primary);
            color: white;
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                text-align: center;
            }
            
            .event-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Top Navigation -->
    <nav class="top-nav">
        <div class="logo" onclick="window.location.href='index.php'">🌿 VOLUNTEER<span style="color: #0e4d3e;">Connect</span></div>
        <div class="nav-links">
            <a href="organizer-dashboard.php">Dashboard</a>
            <a href="manage-events.php">Events</a>
            <a href="create-event.php">Create Event</a>
            <a href="volunteers-list.php">Volunteers</a>
            <a href="organizer-profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        </div>
    </nav>

    <div class="container">
        <!-- Header -->
        <div class="header">
            <div>
                <h1>📅 Manage Events</h1>
                <p>Create, edit, and manage all your volunteer events</p>
            </div>
            <a href="create-event.php" class="create-btn">
                <i class="fas fa-plus"></i> Create New Event
            </a>
        </div>

        <!-- Alerts -->
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <!-- Events Grid -->
        <?php if (empty($events)): ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <h3>No Events Found</h3>
                <p>You haven't created any events yet. Create your first event to get started!</p>
                <a href="create-event.php" class="create-btn" style="margin-top: 1rem; display: inline-block;">
                    <i class="fas fa-plus"></i> Create Your First Event
                </a>
            </div>
        <?php else: ?>
            <div class="event-grid">
                <?php foreach ($events as $event): ?>
                    <div class="event-card">
                        <div class="event-header">
                            <div class="event-date">
                                <i class="far fa-calendar"></i> 
                                <?php echo date('M d, Y', strtotime($event['event_date'])); ?>
                            </div>
                            <h3 class="event-title"><?php echo htmlspecialchars($event['title']); ?></h3>
                            <div class="event-location">
                                <i class="fas fa-map-marker-alt"></i>
                                <?php echo htmlspecialchars($event['location']); ?>
                                <?php if (!empty($event['city'])): ?>
                                    , <?php echo htmlspecialchars($event['city']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="event-body">
                            <p class="event-description">
                                <?php echo htmlspecialchars(substr($event['description'], 0, 100)) . '...'; ?>
                            </p>
                            
                            <div class="event-stats">
                                <div class="stat">
                                    <div class="stat-value"><?php echo $event['registered_count']; ?></div>
                                    <div class="stat-label">Registered</div>
                                </div>
                                <div class="stat">
                                    <div class="stat-value"><?php echo $event['max_volunteers']; ?></div>
                                    <div class="stat-label">Capacity</div>
                                </div>
                                <div class="stat">
                                    <div class="stat-value"><?php echo $event['hours_per_volunteer'] ?? 0; ?></div>
                                    <div class="stat-label">Hours</div>
                                </div>
                            </div>
                            
                            <?php 
                                $percent = 0;
                                if ($event['max_volunteers'] > 0) {
                                    $percent = ($event['registered_count'] / $event['max_volunteers']) * 100;
                                }
                            ?>
                            
                            <div class="progress-section">
                                <div class="progress-label">
                                    <span>Registration Progress</span>
                                    <span><?php echo round($percent); ?>%</span>
                                </div>
                                <div class="progress">
                                    <div class="progress-bar" style="width: <?php echo $percent; ?>%"></div>
                                </div>
                            </div>
                            
                            <div class="event-footer">
                                <div>
                                    <?php echo getStatusBadge($event['status']); ?>
                                </div>
                                <div class="action-buttons">
                                    <a href="edit-event.php?id=<?php echo $event['event_id']; ?>" class="btn btn-edit" title="Edit Event">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="event-details.php?id=<?php echo $event['event_id']; ?>" class="btn btn-view" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="manage-events.php?delete=<?php echo $event['event_id']; ?>" 
                                       class="btn btn-delete" 
                                       title="Delete Event"
                                       onclick="return confirm('Are you sure you want to delete this event? This action cannot be undone.');">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?php echo $i; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>