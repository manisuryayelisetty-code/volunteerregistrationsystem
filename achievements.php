<?php
// achievements.php - View and track volunteer achievements and badges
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

// Initialize all variables to prevent undefined warnings
$volunteer = [];
$stats = [
    'total_events' => 0,
    'events_attended' => 0,
    'total_hours' => 0,
    'unique_organizations' => 0,
    'unique_categories' => 0,
    'avg_rating' => 0,
    'max_hours_single_event' => 0,
    'months_active' => 0,
    'days_since_first' => 0,
    'events_last_30_days' => 0,
    'hours_this_month' => 0
];
$achievements = [];
$recent_achievements = [];
$next_achievements = [];
$unread_count = 0;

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
            'profile_picture' => 'default.png',
            'member_since' => date('Y-m-d H:i:s')
        ];
    }

    // Get volunteer statistics for achievements
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(COUNT(DISTINCT e.event_id), 0) as total_events,
            COALESCE(SUM(CASE WHEN er.status = 'attended' THEN 1 ELSE 0 END), 0) as events_attended,
            COALESCE(SUM(er.hours_earned), 0) as total_hours,
            COUNT(DISTINCT o.organization_id) as unique_organizations,
            COUNT(DISTINCT cat.category_id) as unique_categories,
            COALESCE(AVG(er.rating), 0) as avg_rating,
            COALESCE(MAX(er.hours_earned), 0) as max_hours_single_event,
            COUNT(DISTINCT DATE_FORMAT(e.event_date, '%Y-%m')) as months_active,
            COALESCE(DATEDIFF(CURDATE(), MIN(e.event_date)), 0) as days_since_first,
            COUNT(CASE WHEN e.event_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND er.status = 'attended' THEN 1 END) as events_last_30_days,
            COALESCE(SUM(CASE WHEN MONTH(e.event_date) = MONTH(CURDATE()) AND YEAR(e.event_date) = YEAR(CURDATE()) AND er.status = 'attended' THEN er.hours_earned ELSE 0 END), 0) as hours_this_month
        FROM event_registrations er
        RIGHT JOIN events e ON er.event_id = e.event_id AND er.volunteer_id = :volunteer_id AND er.status = 'attended'
        LEFT JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
    ");
    $stmt->execute(['volunteer_id' => $volunteer_id]);
    $stats_data = $stmt->fetch();
    
    if ($stats_data) {
        $stats = array_merge($stats, $stats_data);
    }

    // Define all achievements with proper structure
    $achievements = [
        // Event-based achievements
        [
            'category' => 'Events',
            'icon' => 'fa-calendar-check',
            'color' => '#1e6f5c',
            'items' => [
                [
                    'name' => 'First Step',
                    'description' => 'Attend your first volunteer event',
                    'icon' => 'fa-star',
                    'color' => 'gold',
                    'target' => 1,
                    'current' => $stats['events_attended'],
                    'unit' => 'event',
                    'progress' => min(100, ($stats['events_attended'] / 1) * 100)
                ],
                [
                    'name' => 'Getting Involved',
                    'description' => 'Attend 5 volunteer events',
                    'icon' => 'fa-medal',
                    'color' => 'silver',
                    'target' => 5,
                    'current' => $stats['events_attended'],
                    'unit' => 'events',
                    'progress' => min(100, ($stats['events_attended'] / 5) * 100)
                ],
                [
                    'name' => 'Active Volunteer',
                    'description' => 'Attend 10 volunteer events',
                    'icon' => 'fa-trophy',
                    'color' => 'bronze',
                    'target' => 10,
                    'current' => $stats['events_attended'],
                    'unit' => 'events',
                    'progress' => min(100, ($stats['events_attended'] / 10) * 100)
                ],
                [
                    'name' => 'Dedicated Volunteer',
                    'description' => 'Attend 25 volunteer events',
                    'icon' => 'fa-crown',
                    'color' => 'silver',
                    'target' => 25,
                    'current' => $stats['events_attended'],
                    'unit' => 'events',
                    'progress' => min(100, ($stats['events_attended'] / 25) * 100)
                ],
                [
                    'name' => 'Champion Volunteer',
                    'description' => 'Attend 50 volunteer events',
                    'icon' => 'fa-gem',
                    'color' => 'gold',
                    'target' => 50,
                    'current' => $stats['events_attended'],
                    'unit' => 'events',
                    'progress' => min(100, ($stats['events_attended'] / 50) * 100)
                ],
                [
                    'name' => 'Legendary Volunteer',
                    'description' => 'Attend 100 volunteer events',
                    'icon' => 'fa-star',
                    'color' => 'rainbow',
                    'target' => 100,
                    'current' => $stats['events_attended'],
                    'unit' => 'events',
                    'progress' => min(100, ($stats['events_attended'] / 100) * 100)
                ]
            ]
        ],
        
        // Hours-based achievements
        [
            'category' => 'Hours of Service',
            'icon' => 'fa-clock',
            'color' => '#e8aa42',
            'items' => [
                [
                    'name' => 'Time Keeper',
                    'description' => 'Complete 10 hours of volunteer service',
                    'icon' => 'fa-hourglass-start',
                    'color' => 'bronze',
                    'target' => 10,
                    'current' => $stats['total_hours'],
                    'unit' => 'hours',
                    'progress' => min(100, ($stats['total_hours'] / 10) * 100)
                ],
                [
                    'name' => 'Dedicated Server',
                    'description' => 'Complete 25 hours of volunteer service',
                    'icon' => 'fa-hourglass-half',
                    'color' => 'silver',
                    'target' => 25,
                    'current' => $stats['total_hours'],
                    'unit' => 'hours',
                    'progress' => min(100, ($stats['total_hours'] / 25) * 100)
                ],
                [
                    'name' => 'Century Club',
                    'description' => 'Complete 50 hours of volunteer service',
                    'icon' => 'fa-hourglass-end',
                    'color' => 'gold',
                    'target' => 50,
                    'current' => $stats['total_hours'],
                    'unit' => 'hours',
                    'progress' => min(100, ($stats['total_hours'] / 50) * 100)
                ],
                [
                    'name' => 'Double Century',
                    'description' => 'Complete 100 hours of volunteer service',
                    'icon' => 'fa-clock',
                    'color' => 'platinum',
                    'target' => 100,
                    'current' => $stats['total_hours'],
                    'unit' => 'hours',
                    'progress' => min(100, ($stats['total_hours'] / 100) * 100)
                ],
                [
                    'name' => 'Master Volunteer',
                    'description' => 'Complete 250 hours of volunteer service',
                    'icon' => 'fa-crown',
                    'color' => 'diamond',
                    'target' => 250,
                    'current' => $stats['total_hours'],
                    'unit' => 'hours',
                    'progress' => min(100, ($stats['total_hours'] / 250) * 100)
                ],
                [
                    'name' => 'Legend of Service',
                    'description' => 'Complete 500 hours of volunteer service',
                    'icon' => 'fa-star',
                    'color' => 'legendary',
                    'target' => 500,
                    'current' => $stats['total_hours'],
                    'unit' => 'hours',
                    'progress' => min(100, ($stats['total_hours'] / 500) * 100)
                ]
            ]
        ],

        // Organization diversity achievements
        [
            'category' => 'Organization Explorer',
            'icon' => 'fa-building',
            'color' => '#3498db',
            'items' => [
                [
                    'name' => 'New Explorer',
                    'description' => 'Volunteer with 2 different organizations',
                    'icon' => 'fa-compass',
                    'color' => 'bronze',
                    'target' => 2,
                    'current' => $stats['unique_organizations'],
                    'unit' => 'orgs',
                    'progress' => min(100, ($stats['unique_organizations'] / 2) * 100)
                ],
                [
                    'name' => 'Community Builder',
                    'description' => 'Volunteer with 5 different organizations',
                    'icon' => 'fa-handshake',
                    'color' => 'silver',
                    'target' => 5,
                    'current' => $stats['unique_organizations'],
                    'unit' => 'orgs',
                    'progress' => min(100, ($stats['unique_organizations'] / 5) * 100)
                ],
                [
                    'name' => 'Networker',
                    'description' => 'Volunteer with 10 different organizations',
                    'icon' => 'fa-globe',
                    'color' => 'gold',
                    'target' => 10,
                    'current' => $stats['unique_organizations'],
                    'unit' => 'orgs',
                    'progress' => min(100, ($stats['unique_organizations'] / 10) * 100)
                ],
                [
                    'name' => 'Community Champion',
                    'description' => 'Volunteer with 15 different organizations',
                    'icon' => 'fa-users',
                    'color' => 'platinum',
                    'target' => 15,
                    'current' => $stats['unique_organizations'],
                    'unit' => 'orgs',
                    'progress' => min(100, ($stats['unique_organizations'] / 15) * 100)
                ]
            ]
        ],

        // Category diversity achievements
        [
            'category' => 'Skill Explorer',
            'icon' => 'fa-tags',
            'color' => '#9b59b6',
            'items' => [
                [
                    'name' => 'Curious Mind',
                    'description' => 'Volunteer in 3 different cause categories',
                    'icon' => 'fa-brain',
                    'color' => 'bronze',
                    'target' => 3,
                    'current' => $stats['unique_categories'],
                    'unit' => 'categories',
                    'progress' => min(100, ($stats['unique_categories'] / 3) * 100)
                ],
                [
                    'name' => 'Versatile Volunteer',
                    'description' => 'Volunteer in 5 different cause categories',
                    'icon' => 'fa-puzzle-piece',
                    'color' => 'silver',
                    'target' => 5,
                    'current' => $stats['unique_categories'],
                    'unit' => 'categories',
                    'progress' => min(100, ($stats['unique_categories'] / 5) * 100)
                ],
                [
                    'name' => 'Renaissance Volunteer',
                    'description' => 'Volunteer in 8 different cause categories',
                    'icon' => 'fa-mask',
                    'color' => 'gold',
                    'target' => 8,
                    'current' => $stats['unique_categories'],
                    'unit' => 'categories',
                    'progress' => min(100, ($stats['unique_categories'] / 8) * 100)
                ]
            ]
        ],

        // Rating achievements
        [
            'category' => 'Excellence Awards',
            'icon' => 'fa-star',
            'color' => '#f1c40f',
            'items' => [
                [
                    'name' => 'Rising Star',
                    'description' => 'Maintain an average rating of 4.0+ from 3 events',
                    'icon' => 'fa-star',
                    'color' => 'bronze',
                    'target' => 4.0,
                    'current' => $stats['avg_rating'],
                    'condition' => $stats['events_attended'] >= 3,
                    'unit' => 'rating',
                    'progress' => $stats['events_attended'] >= 3 ? min(100, ($stats['avg_rating'] / 4.0) * 100) : 0
                ],
                [
                    'name' => 'Star Performer',
                    'description' => 'Maintain an average rating of 4.5+ from 5 events',
                    'icon' => 'fa-star',
                    'color' => 'silver',
                    'target' => 4.5,
                    'current' => $stats['avg_rating'],
                    'condition' => $stats['events_attended'] >= 5,
                    'unit' => 'rating',
                    'progress' => $stats['events_attended'] >= 5 ? min(100, ($stats['avg_rating'] / 4.5) * 100) : 0
                ],
                [
                    'name' => 'Superstar',
                    'description' => 'Maintain an average rating of 4.8+ from 10 events',
                    'icon' => 'fa-star',
                    'color' => 'gold',
                    'target' => 4.8,
                    'current' => $stats['avg_rating'],
                    'condition' => $stats['events_attended'] >= 10,
                    'unit' => 'rating',
                    'progress' => $stats['events_attended'] >= 10 ? min(100, ($stats['avg_rating'] / 4.8) * 100) : 0
                ]
            ]
        ],

        // Consistency achievements
        [
            'category' => 'Consistency Awards',
            'icon' => 'fa-calendar-alt',
            'color' => '#2ecc71',
            'items' => [
                [
                    'name' => 'Regular Volunteer',
                    'description' => 'Volunteer in 3 different months',
                    'icon' => 'fa-calendar-check',
                    'color' => 'bronze',
                    'target' => 3,
                    'current' => $stats['months_active'],
                    'unit' => 'months',
                    'progress' => min(100, ($stats['months_active'] / 3) * 100)
                ],
                [
                    'name' => 'Seasoned Volunteer',
                    'description' => 'Volunteer in 6 different months',
                    'icon' => 'fa-calendar-alt',
                    'color' => 'silver',
                    'target' => 6,
                    'current' => $stats['months_active'],
                    'unit' => 'months',
                    'progress' => min(100, ($stats['months_active'] / 6) * 100)
                ],
                [
                    'name' => 'Year Round Volunteer',
                    'description' => 'Volunteer in 12 different months',
                    'icon' => 'fa-calendar',
                    'color' => 'gold',
                    'target' => 12,
                    'current' => $stats['months_active'],
                    'unit' => 'months',
                    'progress' => min(100, ($stats['months_active'] / 12) * 100)
                ]
            ]
        ],

        // Special achievements
        [
            'category' => 'Special Achievements',
            'icon' => 'fa-gem',
            'color' => '#e74c3c',
            'items' => [
                [
                    'name' => 'Early Bird',
                    'description' => 'Complete an event that started before 8 AM',
                    'icon' => 'fa-sun',
                    'color' => 'gold',
                    'special' => true,
                    'earned' => checkEarlyBirdAchievement($pdo, $volunteer_id)
                ],
                [
                    'name' => 'Night Owl',
                    'description' => 'Complete an event that ended after 8 PM',
                    'icon' => 'fa-moon',
                    'color' => 'silver',
                    'special' => true,
                    'earned' => checkNightOwlAchievement($pdo, $volunteer_id)
                ],
                [
                    'name' => 'Weekend Warrior',
                    'description' => 'Complete 5 events on weekends',
                    'icon' => 'fa-umbrella-beach',
                    'color' => 'bronze',
                    'special' => true,
                    'earned' => checkWeekendWarriorAchievement($pdo, $volunteer_id)
                ],
                [
                    'name' => 'Holiday Hero',
                    'description' => 'Volunteer on a public holiday',
                    'icon' => 'fa-gift',
                    'color' => 'gold',
                    'special' => true,
                    'earned' => checkHolidayHeroAchievement($pdo, $volunteer_id)
                ],
                [
                    'name' => 'First Responder',
                    'description' => 'Register for an event within 24 hours of posting',
                    'icon' => 'fa-rocket',
                    'color' => 'silver',
                    'special' => true,
                    'earned' => checkFirstResponderAchievement($pdo, $volunteer_id)
                ],
                [
                    'name' => 'Team Player',
                    'description' => 'Volunteer in an event with 10+ other volunteers',
                    'icon' => 'fa-users',
                    'color' => 'gold',
                    'special' => true,
                    'earned' => checkTeamPlayerAchievement($pdo, $volunteer_id)
                ],
                [
                    'name' => 'Mentor',
                    'description' => 'Bring 3 new volunteers to events',
                    'icon' => 'fa-chalkboard-teacher',
                    'color' => 'platinum',
                    'special' => true,
                    'earned' => checkMentorAchievement($pdo, $volunteer_id)
                ]
            ]
        ]
    ];

    // Get recently earned achievements (last 5)
    $stmt = $pdo->prepare("
        SELECT 
            'Event' as type,
            e.title as name,
            er.hours_earned as value,
            er.registration_date as earned_date,
            cat.color
        FROM event_registrations er
        JOIN events e ON er.event_id = e.event_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE er.volunteer_id = ? AND er.status = 'attended'
        ORDER BY er.registration_date DESC
        LIMIT 5
    ");
    $stmt->execute([$volunteer_id]);
    $recent_data = $stmt->fetchAll();
    
    if ($recent_data) {
        $recent_achievements = $recent_data;
    }

    // Get next achievements to unlock
    $next_temp = [];
    foreach ($achievements as $category) {
        foreach ($category['items'] as $item) {
            if (!isset($item['special']) && $item['current'] < $item['target']) {
                $next_temp[] = [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'progress' => $item['progress'],
                    'current' => $item['current'],
                    'target' => $item['target'],
                    'unit' => $item['unit'],
                    'icon' => $item['icon'],
                    'color' => $item['color'],
                    'category' => $category['category']
                ];
            }
        }
    }
    
    // Sort by progress descending
    if (!empty($next_temp)) {
        usort($next_temp, function($a, $b) {
            return $b['progress'] <=> $a['progress'];
        });
        $next_achievements = array_slice($next_temp, 0, 3);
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
    error_log("Achievements error: " . $e->getMessage());
    $_SESSION['error'] = "An error occurred loading your achievements.";
    
    // Ensure variables are defined even on error
    $volunteer = $volunteer ?? ['full_name' => 'Volunteer'];
    $stats = $stats ?? [
        'total_events' => 0,
        'events_attended' => 0,
        'total_hours' => 0,
        'unique_organizations' => 0,
        'unique_categories' => 0,
        'avg_rating' => 0,
        'months_active' => 0,
        'events_last_30_days' => 0,
        'hours_this_month' => 0
    ];
    $achievements = $achievements ?? [];
    $recent_achievements = $recent_achievements ?? [];
    $next_achievements = $next_achievements ?? [];
    $unread_count = $unread_count ?? 0;
}

// Helper functions for special achievements
function checkEarlyBirdAchievement($pdo, $volunteer_id) {
    try {
        if (!$pdo) return false;
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE er.volunteer_id = ? AND er.status = 'attended' AND HOUR(e.start_time) < 8
        ");
        $stmt->execute([$volunteer_id]);
        $result = $stmt->fetch();
        return $result && $result['count'] > 0;
    } catch(Exception $e) {
        return false;
    }
}

function checkNightOwlAchievement($pdo, $volunteer_id) {
    try {
        if (!$pdo) return false;
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE er.volunteer_id = ? AND er.status = 'attended' AND HOUR(e.end_time) >= 20
        ");
        $stmt->execute([$volunteer_id]);
        $result = $stmt->fetch();
        return $result && $result['count'] > 0;
    } catch(Exception $e) {
        return false;
    }
}

function checkWeekendWarriorAchievement($pdo, $volunteer_id) {
    try {
        if (!$pdo) return false;
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE er.volunteer_id = ? AND er.status = 'attended' AND DAYOFWEEK(e.event_date) IN (1,7)
        ");
        $stmt->execute([$volunteer_id]);
        $result = $stmt->fetch();
        return $result && $result['count'] >= 5;
    } catch(Exception $e) {
        return false;
    }
}

function checkHolidayHeroAchievement($pdo, $volunteer_id) {
    // This would need a holidays table - simplified version
    return false;
}

function checkFirstResponderAchievement($pdo, $volunteer_id) {
    try {
        if (!$pdo) return false;
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE er.volunteer_id = ? AND TIMESTAMPDIFF(HOUR, e.created_at, er.registration_date) <= 24
        ");
        $stmt->execute([$volunteer_id]);
        $result = $stmt->fetch();
        return $result && $result['count'] > 0;
    } catch(Exception $e) {
        return false;
    }
}

function checkTeamPlayerAchievement($pdo, $volunteer_id) {
    try {
        if (!$pdo) return false;
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT e.event_id) as count
            FROM event_registrations er
            JOIN events e ON er.event_id = e.event_id
            WHERE er.volunteer_id = ? AND er.status = 'attended' AND e.max_volunteers >= 10
        ");
        $stmt->execute([$volunteer_id]);
        $result = $stmt->fetch();
        return $result && $result['count'] > 0;
    } catch(Exception $e) {
        return false;
    }
}

function checkMentorAchievement($pdo, $volunteer_id) {
    // This would require a referrals system - simplified
    return false;
}

// Calculate level based on hours
$volunteer_level = 'Beginner';
$level_icon = 'fa-seedling';
$next_level_hours = 25;
$current_level_hours = 0;

if ($stats['total_hours'] >= 500) {
    $volunteer_level = 'Legend';
    $level_icon = 'fa-crown';
    $next_level_hours = 500;
    $current_level_hours = 500;
} elseif ($stats['total_hours'] >= 250) {
    $volunteer_level = 'Master';
    $level_icon = 'fa-star';
    $next_level_hours = 500;
    $current_level_hours = 250;
} elseif ($stats['total_hours'] >= 100) {
    $volunteer_level = 'Expert';
    $level_icon = 'fa-medal';
    $next_level_hours = 250;
    $current_level_hours = 100;
} elseif ($stats['total_hours'] >= 50) {
    $volunteer_level = 'Intermediate';
    $level_icon = 'fa-award';
    $next_level_hours = 100;
    $current_level_hours = 50;
} elseif ($stats['total_hours'] >= 25) {
    $volunteer_level = 'Novice';
    $level_icon = 'fa-seedling';
    $next_level_hours = 50;
    $current_level_hours = 25;
} else {
    $volunteer_level = 'Beginner';
    $level_icon = 'fa-seedling';
    $next_level_hours = 25;
    $current_level_hours = 0;
}

$level_progress = $stats['total_hours'] > 0 ? min(100, (($stats['total_hours'] - $current_level_hours) / ($next_level_hours - $current_level_hours)) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Achievements - Volunteer Connect</title>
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
            
            /* Achievement colors */
            --bronze: #cd7f32;
            --silver: #c0c0c0;
            --gold: #ffd700;
            --platinum: #e5e4e2;
            --diamond: #b9f2ff;
            --legendary: #ff4500;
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
        
        .header-stats {
            display: flex;
            gap: 2rem;
        }
        
        .header-stat {
            text-align: center;
        }
        
        .header-stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .header-stat-label {
            font-size: 0.9rem;
            color: #4a6b60;
        }
        
        /* Progress Overview */
        .progress-overview {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .overview-title {
            color: var(--primary);
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .level-progress {
            display: flex;
            align-items: center;
            gap: 2rem;
            flex-wrap: wrap;
        }
        
        .level-badge {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: white;
            text-align: center;
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
        }
        
        .level-badge i {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }
        
        .level-name {
            font-weight: 600;
            font-size: 1.2rem;
        }
        
        .level-stats {
            flex: 1;
        }
        
        .level-stat-item {
            margin-bottom: 1rem;
        }
        
        .level-stat-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.3rem;
            color: #4a6b60;
        }
        
        .level-progress-bar {
            height: 10px;
            background: var(--light-bg);
            border-radius: 40px;
            overflow: hidden;
        }
        
        .level-progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 40px;
            transition: width 0.3s;
        }
        
        /* Next Achievements */
        .next-achievements {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .next-title {
            color: var(--primary);
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .next-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
        }
        
        .next-card {
            background: var(--light-bg);
            border-radius: 32px;
            padding: 1.5rem;
            transition: 0.3s;
            border: 2px solid transparent;
        }
        
        .next-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary);
        }
        
        .next-icon {
            width: 60px;
            height: 60px;
            border-radius: 20px;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            margin-bottom: 1rem;
        }
        
        .next-name {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.3rem;
            font-size: 1.1rem;
        }
        
        .next-desc {
            color: #4a6b60;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }
        
        .next-progress-text {
            display: flex;
            justify-content: space-between;
            font-size: 0.9rem;
            color: #4a6b60;
            margin-bottom: 0.3rem;
        }
        
        /* Achievement Categories */
        .achievement-section {
            margin-bottom: 3rem;
        }
        
        .category-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .category-icon {
            width: 50px;
            height: 50px;
            border-radius: 20px;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .category-title {
            color: var(--primary);
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .category-subtitle {
            color: #4a6b60;
            margin-top: 0.2rem;
        }
        
        .achievement-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        
        .achievement-card {
            background: white;
            border-radius: 32px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }
        
        .achievement-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(30,111,92,0.15);
        }
        
        .achievement-card.earned {
            border-color: var(--success);
            background: linear-gradient(135deg, #fff, #f0fff4);
        }
        
        .achievement-card.special {
            border-color: var(--secondary);
        }
        
        .achievement-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .achievement-badge.earned {
            background: var(--success);
            color: white;
        }
        
        .achievement-badge.locked {
            background: var(--light-bg);
            color: #4a6b60;
        }
        
        .achievement-icon {
            width: 70px;
            height: 70px;
            border-radius: 24px;
            background: var(--light-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin-bottom: 1rem;
            transition: 0.3s;
        }
        
        .achievement-card:hover .achievement-icon {
            transform: scale(1.1);
        }
        
        .achievement-name {
            font-size: 1.2rem;
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.3rem;
        }
        
        .achievement-desc {
            color: #4a6b60;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }
        
        .achievement-progress {
            margin-top: 1rem;
        }
        
        .progress-text {
            display: flex;
            justify-content: space-between;
            font-size: 0.9rem;
            color: #4a6b60;
            margin-bottom: 0.3rem;
        }
        
        .progress-bar {
            height: 8px;
            background: var(--light-bg);
            border-radius: 40px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            transition: width 0.3s;
        }
        
        .achievement-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px solid var(--light-bg);
        }
        
        .achievement-points {
            display: flex;
            align-items: center;
            gap: 0.3rem;
            color: var(--primary);
            font-weight: 600;
        }
        
        .achievement-date {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        /* Recent Achievements */
        .recent-section {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .recent-title {
            color: var(--primary);
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .recent-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        
        .recent-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: 24px;
            transition: 0.2s;
        }
        
        .recent-item:hover {
            background: linear-gradient(135deg, var(--light-bg), white);
        }
        
        .recent-icon {
            width: 50px;
            height: 50px;
            border-radius: 16px;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .recent-content {
            flex: 1;
        }
        
        .recent-name {
            font-weight: 600;
            color: #1a3a32;
            margin-bottom: 0.2rem;
        }
        
        .recent-meta {
            font-size: 0.8rem;
            color: #4a6b60;
        }
        
        /* Share Section */
        .share-section {
            background: white;
            border-radius: 48px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        
        .share-title {
            color: var(--primary);
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
        }
        
        .share-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 1.5rem;
            flex-wrap: wrap;
        }
        
        .share-btn {
            padding: 0.8rem 2rem;
            border-radius: 40px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
        
        .share-btn.facebook {
            background: #3b5998;
            color: white;
        }
        
        .share-btn.twitter {
            background: #1da1f2;
            color: white;
        }
        
        .share-btn.linkedin {
            background: #0077b5;
            color: white;
        }
        
        .share-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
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
            
            .achievement-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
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
            
            .header-stats {
                width: 100%;
                justify-content: center;
            }
            
            .level-progress {
                flex-direction: column;
                text-align: center;
            }
            
            .achievement-grid {
                grid-template-columns: 1fr;
            }
            
            .recent-list {
                grid-template-columns: 1fr;
            }
            
            .share-buttons {
                flex-direction: column;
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
        
        /* Color classes for achievements */
        .color-bronze { color: var(--bronze); }
        .color-silver { color: var(--silver); }
        .color-gold { color: var(--gold); }
        .color-platinum { color: var(--platinum); }
        .color-diamond { color: var(--diamond); }
        .color-legendary { color: var(--legendary); }
        .bg-bronze { background: var(--bronze); }
        .bg-silver { background: var(--silver); }
        .bg-gold { background: var(--gold); }
        .bg-platinum { background: var(--platinum); }
        .bg-diamond { background: var(--diamond); }
        .bg-legendary { background: var(--legendary); }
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
                <a href="achievements.php" class="active">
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
                <h1>🏆 Your Achievements</h1>
                <p>Track your progress and celebrate your impact</p>
            </div>
            <div class="header-stats">
                <div class="header-stat">
                    <div class="header-stat-value"><?php echo $stats['events_attended']; ?></div>
                    <div class="header-stat-label">Events</div>
                </div>
                <div class="header-stat">
                    <div class="header-stat-value"><?php echo $stats['total_hours']; ?></div>
                    <div class="header-stat-label">Hours</div>
                </div>
                <div class="header-stat">
                    <div class="header-stat-value"><?php echo $stats['unique_organizations']; ?></div>
                    <div class="header-stat-label">Orgs</div>
                </div>
            </div>
        </div>

        <!-- Progress Overview -->
        <div class="progress-overview">
            <h2 class="overview-title">
                <i class="fas fa-chart-line"></i>
                Your Progress
            </h2>
            
            <div class="level-progress">
                <div class="level-badge">
                    <i class="fas <?php echo $level_icon; ?>"></i>
                    <div class="level-name"><?php echo $volunteer_level; ?></div>
                </div>
                
                <div class="level-stats">
                    <div class="level-stat-item">
                        <div class="level-stat-header">
                            <span>Next Level: 
                                <?php 
                                    if ($stats['total_hours'] < 25) echo 'Novice (25 hours)';
                                    elseif ($stats['total_hours'] < 50) echo 'Intermediate (50 hours)';
                                    elseif ($stats['total_hours'] < 100) echo 'Expert (100 hours)';
                                    elseif ($stats['total_hours'] < 250) echo 'Master (250 hours)';
                                    elseif ($stats['total_hours'] < 500) echo 'Legend (500 hours)';
                                    else echo 'Maximum Level Reached!';
                                ?>
                            </span>
                            <span>
                                <?php 
                                    if ($stats['total_hours'] < 25) echo $stats['total_hours'] . '/25';
                                    elseif ($stats['total_hours'] < 50) echo $stats['total_hours'] . '/50';
                                    elseif ($stats['total_hours'] < 100) echo $stats['total_hours'] . '/100';
                                    elseif ($stats['total_hours'] < 250) echo $stats['total_hours'] . '/250';
                                    elseif ($stats['total_hours'] < 500) echo $stats['total_hours'] . '/500';
                                    else echo '500/500';
                                ?>
                            </span>
                        </div>
                        <div class="level-progress-bar">
                            <div class="level-progress-fill" style="width: <?php echo $level_progress; ?>%;"></div>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 2rem; margin-top: 1rem; flex-wrap: wrap;">
                        <div>
                            <div style="font-size: 1.2rem; font-weight: 600; color: var(--primary);"><?php echo $stats['events_last_30_days']; ?></div>
                            <div style="color: #4a6b60;">Events (30 days)</div>
                        </div>
                        <div>
                            <div style="font-size: 1.2rem; font-weight: 600; color: var(--primary);"><?php echo $stats['hours_this_month']; ?></div>
                            <div style="color: #4a6b60;">Hours this month</div>
                        </div>
                        <div>
                            <div style="font-size: 1.2rem; font-weight: 600; color: var(--primary);"><?php echo number_format($stats['avg_rating'], 1); ?> ★</div>
                            <div style="color: #4a6b60;">Average rating</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Next Achievements -->
        <?php if (!empty($next_achievements)): ?>
            <div class="next-achievements">
                <h2 class="next-title">
                    <i class="fas fa-rocket"></i>
                    Next Achievements to Unlock
                </h2>
                
                <div class="next-grid">
                    <?php foreach ($next_achievements as $next): ?>
                        <div class="next-card">
                            <div class="next-icon">
                                <i class="fas <?php echo $next['icon']; ?>"></i>
                            </div>
                            <div class="next-name"><?php echo $next['name']; ?></div>
                            <div class="next-desc"><?php echo $next['description']; ?></div>
                            <div class="next-progress-text">
                                <span>Progress</span>
                                <span><?php echo $next['current']; ?>/<?php echo $next['target']; ?> <?php echo $next['unit']; ?></span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $next['progress']; ?>%; background: var(--primary);"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Recent Achievements -->
        <?php if (!empty($recent_achievements)): ?>
            <div class="recent-section">
                <h2 class="recent-title">
                    <i class="fas fa-clock"></i>
                    Recently Earned
                </h2>
                
                <div class="recent-list">
                    <?php foreach ($recent_achievements as $recent): ?>
                        <div class="recent-item">
                            <div class="recent-icon" style="background: <?php echo $recent['color'] ?? 'var(--primary)'; ?>;">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <div class="recent-content">
                                <div class="recent-name"><?php echo htmlspecialchars($recent['name']); ?></div>
                                <div class="recent-meta">
                                    <?php echo date('M d, Y', strtotime($recent['earned_date'])); ?>
                                    <?php if ($recent['value']): ?> • <?php echo $recent['value']; ?> hrs<?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Achievement Categories -->
        <?php if (!empty($achievements)): ?>
            <?php foreach ($achievements as $category): ?>
                <div class="achievement-section">
                    <div class="category-header">
                        <div class="category-icon" style="background: <?php echo $category['color']; ?>;">
                            <i class="fas <?php echo $category['icon']; ?>"></i>
                        </div>
                        <div>
                            <div class="category-title"><?php echo $category['category']; ?></div>
                            <div class="category-subtitle">
                                <?php 
                                    $earned = 0;
                                    $total = 0;
                                    foreach ($category['items'] as $item) {
                                        $total++;
                                        if (isset($item['special'])) {
                                            if ($item['earned']) $earned++;
                                        } else {
                                            if ($item['current'] >= $item['target']) $earned++;
                                        }
                                    }
                                    echo $earned . '/' . $total . ' earned';
                                ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="achievement-grid">
                        <?php foreach ($category['items'] as $item): ?>
                            <?php 
                                $is_earned = false;
                                if (isset($item['special'])) {
                                    $is_earned = $item['earned'];
                                } else {
                                    $is_earned = $item['current'] >= $item['target'];
                                }
                            ?>
                            <div class="achievement-card <?php echo $is_earned ? 'earned' : ''; ?> <?php echo isset($item['special']) ? 'special' : ''; ?>">
                                <div class="achievement-badge <?php echo $is_earned ? 'earned' : 'locked'; ?>">
                                    <i class="fas fa-<?php echo $is_earned ? 'check' : 'lock'; ?>"></i>
                                </div>
                                
                                <div class="achievement-icon">
                                    <i class="fas <?php echo $item['icon']; ?> color-<?php echo $item['color']; ?>"></i>
                                </div>
                                
                                <div class="achievement-name"><?php echo $item['name']; ?></div>
                                <div class="achievement-desc"><?php echo $item['description']; ?></div>
                                
                                <?php if (!isset($item['special'])): ?>
                                    <div class="achievement-progress">
                                        <div class="progress-text">
                                            <span>Progress</span>
                                            <span>
                                                <?php 
                                                    if (isset($item['condition'])) {
                                                        echo $item['condition'] ? $item['current'] . '/' . $item['target'] . ' ' . $item['unit'] : 'Not started';
                                                    } else {
                                                        echo $item['current'] . '/' . $item['target'] . ' ' . $item['unit'];
                                                    }
                                                ?>
                                            </span>
                                        </div>
                                        <div class="progress-bar">
                                            <div class="progress-fill" style="width: <?php echo $item['progress']; ?>%; background: <?php 
                                                if ($item['color'] == 'bronze') echo 'var(--bronze)';
                                                elseif ($item['color'] == 'silver') echo 'var(--silver)';
                                                elseif ($item['color'] == 'gold') echo 'var(--gold)';
                                                elseif ($item['color'] == 'platinum') echo 'var(--platinum)';
                                                elseif ($item['color'] == 'diamond') echo 'var(--diamond)';
                                                elseif ($item['color'] == 'legendary') echo 'var(--legendary)';
                                                else echo $category['color'];
                                            ?>;"></div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="achievement-footer">
                                    <div class="achievement-points">
                                        <i class="fas fa-star"></i>
                                        <span>
                                            <?php 
                                                if (isset($item['target'])) {
                                                    echo $item['target'] * 10 . ' pts';
                                                } else {
                                                    echo '100 pts';
                                                }
                                            ?>
                                        </span>
                                    </div>
                                    <?php if ($is_earned): ?>
                                        <div class="achievement-date">
                                            <i class="fas fa-check-circle" style="color: var(--success);"></i> Earned
                                        </div>
                                    <?php else: ?>
                                        <div class="achievement-date">
                                            <i class="fas fa-clock" style="color: var(--warning);"></i> In progress
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="achievement-section">
                <div class="category-header">
                    <div class="category-icon" style="background: var(--primary);">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div>
                        <div class="category-title">No Achievements Yet</div>
                        <div class="category-subtitle">Start volunteering to earn achievements!</div>
                    </div>
                </div>
                <div style="text-align: center; padding: 3rem; background: white; border-radius: 32px;">
                    <i class="fas fa-star" style="font-size: 4rem; color: var(--primary); opacity: 0.3; margin-bottom: 1rem;"></i>
                    <h3 style="color: #4a6b60; margin-bottom: 1rem;">Your achievement journey starts here</h3>
                    <p style="color: #4a6b60; margin-bottom: 2rem;">Join events and start earning badges and achievements!</p>
                    <a href="find-events.php" class="btn" style="display: inline-block; padding: 1rem 2rem; background: var(--primary); color: white; text-decoration: none; border-radius: 40px;">Find Events</a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Share Section -->
        <div class="share-section">
            <h2 class="share-title">Share Your Achievements</h2>
            <p style="color: #4a6b60; margin-bottom: 1.5rem;">Celebrate your impact and inspire others to volunteer!</p>
            
            <div class="share-buttons">
                <a href="#" class="share-btn facebook" onclick="shareOnFacebook()">
                    <i class="fab fa-facebook-f"></i>
                    Share on Facebook
                </a>
                <a href="#" class="share-btn twitter" onclick="shareOnTwitter()">
                    <i class="fab fa-twitter"></i>
                    Share on Twitter
                </a>
                <a href="#" class="share-btn linkedin" onclick="shareOnLinkedIn()">
                    <i class="fab fa-linkedin-in"></i>
                    Share on LinkedIn
                </a>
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

        // Share functions
        function shareOnFacebook() {
            const url = encodeURIComponent(window.location.href);
            const text = encodeURIComponent("Check out my volunteer achievements on Volunteer Connect!");
            window.open(`https://www.facebook.com/sharer/sharer.php?u=${url}&quote=${text}`, '_blank');
        }

        function shareOnTwitter() {
            const url = encodeURIComponent(window.location.href);
            const text = encodeURIComponent("I've been making a difference through volunteering! Check out my achievements:");
            window.open(`https://twitter.com/intent/tweet?url=${url}&text=${text}`, '_blank');
        }

        function shareOnLinkedIn() {
            const url = encodeURIComponent(window.location.href);
            const title = encodeURIComponent("My Volunteer Achievements");
            const summary = encodeURIComponent("See my impact and achievements on Volunteer Connect!");
            window.open(`https://www.linkedin.com/sharing/share-offsite/?url=${url}`, '_blank');
        }

        // Animate progress bars on scroll
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.width = entry.target.getAttribute('data-width') || '0%';
                }
            });
        });

        document.querySelectorAll('.progress-fill').forEach(fill => {
            if (fill) {
                const width = fill.style.width;
                fill.setAttribute('data-width', width);
                fill.style.width = '0%';
                observer.observe(fill);
            }
        });

        // Achievement card hover effects
        document.querySelectorAll('.achievement-card').forEach(card => {
            if (card) {
                card.addEventListener('mouseenter', function() {
                    const icon = this.querySelector('.achievement-icon i');
                    if (icon) {
                        icon.style.transform = 'scale(1.2)';
                    }
                });

                card.addEventListener('mouseleave', function() {
                    const icon = this.querySelector('.achievement-icon i');
                    if (icon) {
                        icon.style.transform = 'scale(1)';
                    }
                });
            }
        });

        // Celebration animation for earned achievements
        document.querySelectorAll('.achievement-card.earned').forEach(card => {
            if (card) {
                card.addEventListener('mouseenter', function() {
                    if (typeof confetti === 'function') {
                        confetti({
                            particleCount: 50,
                            spread: 70,
                            origin: { y: 0.6 }
                        });
                    }
                });
            }
        });
    </script>

    <!-- Add confetti library for celebrations -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1"></script>
</body>
</html>