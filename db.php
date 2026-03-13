<?php
// db.php - Database connection configuration
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'volunteer_db'; // Your database name
$username = 'root'; // Your MySQL username
$password = ''; // Your MySQL password

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    // Log error but don't display to users
    error_log("Database connection failed: " . $e->getMessage());
    // Create a basic PDO object that will throw exceptions when used
    // This allows the application to handle database errors gracefully
    $pdo = null;
}

/**
 * Get site statistics
 * @param PDO|null $pdo Database connection object
 * @return array Statistics array
 */
function getSiteStatistics($pdo) {
    $stats = ['volunteers' => 0, 'organizations' => 0, 'events' => 0];
    
    if ($pdo === null) {
        return $stats;
    }
    
    try {
        // Get total volunteers count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE user_type = 'volunteer'");
        $stmt->execute();
        $result = $stmt->fetch();
        $stats['volunteers'] = $result['total'] ?? 0;

        // Get total organizations count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE user_type = 'organizer'");
        $stmt->execute();
        $result = $stmt->fetch();
        $stats['organizations'] = $result['total'] ?? 0;

        // Get total events count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM events");
        $stmt->execute();
        $result = $stmt->fetch();
        $stats['events'] = $result['total'] ?? 0;
    } catch(PDOException $e) {
        error_log("Failed to fetch statistics: " . $e->getMessage());
        // Return default values if tables don't exist
    }
    
    return $stats;
}

/**
 * Check if user is logged in and redirect accordingly
 */
function checkLoggedIn() {
    if (isset($_SESSION['user_id'])) {
        if ($_SESSION['user_type'] === 'organizer') {
            header("Location: organizer-dashboard.php");
        } else {
            header("Location: volunteer-dashboard.php");
        }
        exit();
    }
}

/**
 * Redirect with error message
 * @param string $message Error message
 * @param string $redirect URL to redirect to
 */
function redirectWithError($message, $redirect) {
    $_SESSION['error'] = $message;
    header("Location: $redirect");
    exit();
}

/**
 * Redirect with success message
 * @param string $message Success message
 * @param string $redirect URL to redirect to
 */
function redirectWithSuccess($message, $redirect) {
    $_SESSION['success'] = $message;
    header("Location: $redirect");
    exit();
}
?>