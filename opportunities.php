<?php
require_once 'db.php';

// Get filter parameters
$category = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$location = isset($_GET['location']) ? trim($_GET['location']) : '';
$date = isset($_GET['date']) ? $_GET['date'] : '';

try {
    // Get categories for filter
    $stmt = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY category_name");
    $categories = $stmt->fetchAll();

    // Build query for opportunities
    $where_conditions = ["e.event_date >= CURDATE()", "e.status = 'upcoming'"];
    $params = [];

    if ($category > 0) {
        $where_conditions[] = "e.category_id = ?";
        $params[] = $category;
    }

    if (!empty($search)) {
        $where_conditions[] = "(e.title LIKE ? OR e.description LIKE ? OR e.location LIKE ?)";
        $search_term = "%$search%";
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
    }

    if (!empty($location)) {
        $where_conditions[] = "(e.city LIKE ? OR e.location LIKE ?)";
        $loc_term = "%$location%";
        $params[] = $loc_term;
        $params[] = $loc_term;
    }

    if (!empty($date)) {
        $where_conditions[] = "e.event_date = ?";
        $params[] = $date;
    }

    $where_clause = implode(" AND ", $where_conditions);

    // Get opportunities with details
    $sql = "
        SELECT 
            e.*,
            cat.category_name,
            cat.color as category_color,
            cat.icon as category_icon,
            o.organization_name,
            o.city as organizer_city,
            o.verified as organizer_verified,
            COUNT(er.registration_id) as registered_count,
            (e.max_volunteers - COUNT(er.registration_id)) as spots_left,
            DATEDIFF(e.event_date, CURDATE()) as days_until,
            DATEDIFF(e.deadline_date, CURDATE()) as deadline_days,
            CASE 
                WHEN e.event_id IN (SELECT event_id FROM event_registrations WHERE volunteer_id IN 
                    (SELECT volunteer_id FROM volunteers WHERE user_id = ?)) THEN 1 
                ELSE 0 
            END as is_registered
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        LEFT JOIN event_registrations er ON e.event_id = er.event_id
        WHERE $where_clause
        GROUP BY e.event_id
        ORDER BY 
            CASE WHEN e.is_featured = 1 THEN 0 ELSE 1 END,
            e.event_date ASC
        LIMIT 12
    ";

    $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$user_id], $params));
    $opportunities = $stmt->fetchAll();

    // Get featured opportunities
    $stmt = $pdo->prepare("
        SELECT e.*, cat.category_name, cat.color, o.organization_name
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE e.event_date >= CURDATE() AND e.status = 'upcoming' AND e.is_featured = 1
        ORDER BY e.event_date ASC
        LIMIT 3
    ");
    $stmt->execute();
    $featured = $stmt->fetchAll();

    // Get stats
    $stmt = $pdo->query("
        SELECT 
            COUNT(DISTINCT e.event_id) as total_opportunities,
            COUNT(DISTINCT o.organizer_id) as total_organizations,
            COUNT(DISTINCT cat.category_id) as total_categories,
            COALESCE(SUM(e.max_volunteers), 0) as total_spots
        FROM events e
        JOIN organizers o ON e.organizer_id = o.organizer_id
        LEFT JOIN categories cat ON e.category_id = cat.category_id
        WHERE e.event_date >= CURDATE() AND e.status = 'upcoming'
    ");
    $stats = $stmt->fetch();

} catch(PDOException $e) {
    error_log("Opportunities error: " . $e->getMessage());
    $opportunities = [];
    $categories = [];
    $featured = [];
    $stats = ['total_opportunities' => 0, 'total_organizations' => 0, 'total_categories' => 0, 'total_spots' => 0];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Volunteer Opportunities - Volunteer Connect</title>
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
            --accent: #f5874f;
            --light: #f0f7f4;
            --dark: #0f2c25;
            --gray: #6c757d;
            --light-gray: #e9ecef;
        }

        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            min-height: 100vh;
        }

        /* NAVBAR */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            color: var(--dark);
            padding: 15px 40px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
            cursor: pointer;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo span {
            background: var(--secondary);
            color: white;
            padding: 5px 10px;
            border-radius: 30px;
            font-size: 14px;
        }

        .nav-links a {
            color: var(--dark);
            margin-left: 25px;
            text-decoration: none;
            font-weight: 500;
            transition: 0.3s;
            padding: 8px 15px;
            border-radius: 30px;
        }

        .nav-links a:hover {
            background: var(--light);
            color: var(--primary);
        }

        .nav-links a.active {
            background: var(--primary);
            color: white;
        }

        /* HERO SECTION */
        .hero {
            background: linear-gradient(rgba(15, 44, 37, 0.8), rgba(15, 44, 37, 0.8)),
                url('https://images.unsplash.com/photo-1559027615-cd4628902d4a?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80');
            background-size: cover;
            background-position: center;
            padding: 80px 20px;
            text-align: center;
            color: white;
        }

        .hero h1 {
            font-size: 48px;
            margin-bottom: 20px;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.3);
        }

        .hero p {
            font-size: 20px;
            max-width: 700px;
            margin: 0 auto 30px;
            line-height: 1.8;
        }

        .hero-stats {
            display: flex;
            justify-content: center;
            gap: 50px;
            margin-top: 40px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 36px;
            font-weight: bold;
            color: var(--secondary);
        }

        .stat-label {
            font-size: 16px;
            opacity: 0.9;
        }

        /* SEARCH SECTION */
        .search-section {
            max-width: 1200px;
            margin: -40px auto 40px;
            padding: 0 20px;
            position: relative;
            z-index: 10;
        }

        .search-container {
            background: white;
            border-radius: 60px;
            padding: 10px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .search-box {
            flex: 2;
            min-width: 250px;
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 20px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        .search-box input {
            width: 100%;
            padding: 15px 20px 15px 50px;
            border: 2px solid transparent;
            border-radius: 40px;
            font-size: 16px;
            transition: 0.3s;
            outline: none;
        }

        .search-box input:focus {
            border-color: var(--primary);
        }

        .filter-box {
            flex: 1;
            min-width: 150px;
            position: relative;
        }

        .filter-box i {
            position: absolute;
            left: 20px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        .filter-box select {
            width: 100%;
            padding: 15px 20px 15px 50px;
            border: 2px solid transparent;
            border-radius: 40px;
            font-size: 16px;
            background: white;
            cursor: pointer;
            outline: none;
            appearance: none;
        }

        .filter-box select:focus {
            border-color: var(--primary);
        }

        .search-btn {
            padding: 15px 40px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 40px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            min-width: 120px;
        }

        .search-btn:hover {
            background: var(--secondary);
            transform: translateY(-2px);
        }

        /* FEATURED SECTION */
        .featured-section {
            max-width: 1200px;
            margin: 60px auto;
            padding: 0 20px;
        }

        .section-title {
            text-align: center;
            margin-bottom: 40px;
        }

        .section-title h2 {
            font-size: 36px;
            color: var(--dark);
            margin-bottom: 10px;
        }

        .section-title p {
            color: var(--gray);
            font-size: 18px;
        }

        .featured-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
        }

        .featured-card {
            background: white;
            border-radius: 30px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: 0.3s;
            position: relative;
        }

        .featured-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(30, 111, 92, 0.2);
        }

        .featured-badge {
            position: absolute;
            top: 20px;
            right: 20px;
            background: var(--secondary);
            color: white;
            padding: 8px 15px;
            border-radius: 30px;
            font-size: 14px;
            font-weight: 600;
            z-index: 1;
        }

        .featured-image {
            height: 200px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .featured-image i {
            font-size: 60px;
            color: rgba(255, 255, 255, 0.3);
        }

        .featured-content {
            padding: 25px;
        }

        .featured-org {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }

        .featured-org i {
            color: var(--primary);
        }

        .featured-org span {
            color: var(--gray);
            font-size: 14px;
        }

        .featured-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 10px;
        }

        .featured-meta {
            display: flex;
            gap: 20px;
            color: var(--gray);
            font-size: 14px;
            margin-bottom: 15px;
        }

        .featured-meta i {
            color: var(--primary);
            margin-right: 5px;
        }

        .featured-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .spots {
            color: var(--accent);
            font-weight: 600;
        }

        .view-btn {
            padding: 8px 20px;
            background: var(--light);
            color: var(--primary);
            text-decoration: none;
            border-radius: 30px;
            font-weight: 500;
            transition: 0.3s;
        }

        .view-btn:hover {
            background: var(--primary);
            color: white;
        }

        /* OPPORTUNITIES GRID */
        .opportunities-section {
            max-width: 1200px;
            margin: 60px auto;
            padding: 0 20px;
        }

        .category-filters {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 40px;
        }

        .category-btn {
            padding: 12px 25px;
            background: white;
            border: 2px solid var(--light-gray);
            border-radius: 40px;
            color: var(--gray);
            font-weight: 500;
            cursor: pointer;
            transition: 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .category-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .category-btn.active {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }

        .opportunities-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 30px;
            margin-bottom: 40px;
        }

        .opportunity-card {
            background: white;
            border-radius: 30px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: 0.3s;
            position: relative;
        }

        .opportunity-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30, 111, 92, 0.15);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            padding: 20px;
            color: white;
            position: relative;
        }

        .card-category {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255, 255, 255, 0.2);
            padding: 5px 12px;
            border-radius: 30px;
            font-size: 12px;
            backdrop-filter: blur(5px);
        }

        .card-org {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            font-size: 14px;
            opacity: 0.9;
        }

        .card-title {
            font-size: 22px;
            font-weight: 600;
            margin-bottom: 10px;
            padding-right: 80px;
        }

        .card-meta {
            display: flex;
            gap: 20px;
            font-size: 13px;
            opacity: 0.9;
        }

        .card-meta i {
            margin-right: 5px;
        }

        .card-body {
            padding: 20px;
        }

        .card-description {
            color: var(--gray);
            line-height: 1.6;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .card-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--gray);
        }

        .detail-item i {
            color: var(--primary);
            width: 16px;
        }

        .progress-section {
            margin: 15px 0;
        }

        .progress-label {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            color: var(--gray);
            margin-bottom: 5px;
        }

        .progress-bar {
            height: 8px;
            background: var(--light-gray);
            border-radius: 10px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 10px;
            transition: width 0.3s;
        }

        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 2px solid var(--light);
        }

        .deadline {
            font-size: 13px;
            color: var(--accent);
        }

        .deadline i {
            margin-right: 5px;
        }

        .register-btn {
            padding: 10px 25px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 30px;
            font-weight: 500;
            font-size: 14px;
            transition: 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .register-btn:hover {
            background: var(--secondary);
            transform: translateY(-2px);
        }

        .register-btn.registered {
            background: var(--light-gray);
            color: var(--gray);
            pointer-events: none;
        }

        /* LOAD MORE */
        .load-more {
            text-align: center;
            margin-top: 40px;
        }

        .load-more-btn {
            padding: 15px 50px;
            background: white;
            border: 2px solid var(--primary);
            border-radius: 40px;
            color: var(--primary);
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .load-more-btn:hover {
            background: var(--primary);
            color: white;
        }

        /* NEWSLETTER */
        .newsletter {
            background: linear-gradient(135deg, var(--dark), var(--primary));
            padding: 80px 20px;
            text-align: center;
            color: white;
            margin-top: 60px;
        }

        .newsletter h2 {
            font-size: 36px;
            margin-bottom: 20px;
        }

        .newsletter p {
            font-size: 18px;
            margin-bottom: 30px;
            opacity: 0.9;
        }

        .newsletter-form {
            max-width: 500px;
            margin: 0 auto;
            display: flex;
            gap: 10px;
        }

        .newsletter-input {
            flex: 1;
            padding: 15px 20px;
            border: none;
            border-radius: 40px;
            font-size: 16px;
            outline: none;
        }

        .newsletter-btn {
            padding: 15px 30px;
            background: var(--secondary);
            color: white;
            border: none;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
        }

        .newsletter-btn:hover {
            background: var(--accent);
            transform: translateY(-2px);
        }

        /* FOOTER */
        .footer {
            background: var(--dark);
            color: white;
            padding: 60px 20px 30px;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 40px;
        }

        .footer-col h3 {
            margin-bottom: 20px;
            font-size: 18px;
            position: relative;
            padding-bottom: 10px;
        }

        .footer-col h3:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 50px;
            height: 3px;
            background: var(--secondary);
        }

        .footer-col p {
            line-height: 1.8;
            opacity: 0.8;
            font-size: 14px;
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 10px;
        }

        .footer-links a {
            color: white;
            text-decoration: none;
            opacity: 0.8;
            transition: 0.3s;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .footer-links a:hover {
            opacity: 1;
            padding-left: 5px;
        }

        .footer-bottom {
            max-width: 1200px;
            margin: 40px auto 0;
            padding-top: 30px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
            font-size: 14px;
            opacity: 0.8;
        }

        /* RESPONSIVE */
        @media (max-width: 1024px) {
            .featured-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .footer-content {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .navbar {
                flex-direction: column;
                gap: 15px;
                padding: 15px 20px;
            }

            .hero h1 {
                font-size: 32px;
            }

            .hero-stats {
                flex-direction: column;
                gap: 20px;
            }

            .search-container {
                flex-direction: column;
                border-radius: 30px;
            }

            .featured-grid {
                grid-template-columns: 1fr;
            }

            .opportunities-grid {
                grid-template-columns: 1fr;
            }

            .newsletter-form {
                flex-direction: column;
            }

            .footer-content {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <div class="navbar">
        <div class="logo" onclick="window.location.href='index.html'">
            🌿 Volunteer Connect <span>Opportunities</span>
        </div>
        <div class="nav-links">
            <a href="index.html">Home</a>
            <a href="about.php">About</a>
            <a href="opportunities.php" class="active">Opportunities</a>
            <a href="login.php">Login</a>
        </div>
    </div>

    <!-- HERO SECTION -->
    <div class="hero">
        <h1>Find Your Perfect Volunteer Opportunity</h1>
        <p>Discover meaningful ways to contribute to your community. Browse through hundreds of opportunities and start making a difference today.</p>
        <div class="hero-stats">
            <div class="stat-item">
                <div class="stat-number"><?php echo $stats['total_opportunities']; ?>+</div>
                <div class="stat-label">Active Opportunities</div>
            </div>
            <div class="stat-item">
                <div class="stat-number"><?php echo $stats['total_organizations']; ?>+</div>
                <div class="stat-label">Organizations</div>
            </div>
            <div class="stat-item">
                <div class="stat-number"><?php echo $stats['total_spots']; ?>+</div>
                <div class="stat-label">Volunteer Spots</div>
            </div>
        </div>
    </div>

    <!-- SEARCH SECTION -->
    <div class="search-section">
        <form method="GET" class="search-container">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" name="search" placeholder="Search opportunities..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="filter-box">
                <i class="fas fa-map-marker-alt"></i>
                <select name="location">
                    <option value="">All Locations</option>
                    <option value="Mumbai" <?php echo $location == 'Mumbai' ? 'selected' : ''; ?>>Mumbai</option>
                    <option value="Delhi" <?php echo $location == 'Delhi' ? 'selected' : ''; ?>>Delhi</option>
                    <option value="Bangalore" <?php echo $location == 'Bangalore' ? 'selected' : ''; ?>>Bangalore</option>
                    <option value="Chennai" <?php echo $location == 'Chennai' ? 'selected' : ''; ?>>Chennai</option>
                    <option value="Kolkata" <?php echo $location == 'Kolkata' ? 'selected' : ''; ?>>Kolkata</option>
                    <option value="Pune" <?php echo $location == 'Pune' ? 'selected' : ''; ?>>Pune</option>
                </select>
            </div>
            <button type="submit" class="search-btn">Search</button>
        </form>
    </div>

    <!-- FEATURED OPPORTUNITIES -->
    <?php if (!empty($featured)): ?>
    <div class="featured-section">
        <div class="section-title">
            <h2>🌟 Featured Opportunities</h2>
            <p>Hand-picked opportunities that need your attention</p>
        </div>
        <div class="featured-grid">
            <?php foreach ($featured as $event): ?>
            <div class="featured-card">
                <div class="featured-badge">Featured</div>
                <div class="featured-image">
                    <i class="fas fa-star"></i>
                </div>
                <div class="featured-content">
                    <div class="featured-org">
                        <i class="fas fa-building"></i>
                        <span><?php echo htmlspecialchars($event['organization_name']); ?></span>
                    </div>
                    <h3 class="featured-title"><?php echo htmlspecialchars($event['title']); ?></h3>
                    <div class="featured-meta">
                        <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($event['event_date'])); ?></span>
                        <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($event['city'] ?: $event['location']); ?></span>
                    </div>
                    <div class="featured-footer">
                        <span class="spots"><i class="fas fa-users"></i> <?php echo $event['max_volunteers']; ?> spots</span>
                        <a href="event-details.php?id=<?php echo $event['event_id']; ?>" class="view-btn">View Details</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ALL OPPORTUNITIES -->
    <div class="opportunities-section">
        <div class="section-title">
            <h2>📋 All Opportunities</h2>
            <p>Browse through all available volunteer opportunities</p>
        </div>

        <!-- Category Filters -->
        <div class="category-filters">
            <a href="opportunities.php" class="category-btn <?php echo $category == 0 ? 'active' : ''; ?>">
                <i class="fas fa-th-large"></i> All
            </a>
            <?php foreach ($categories as $cat): ?>
            <a href="?category=<?php echo $cat['category_id']; ?>" class="category-btn <?php echo $category == $cat['category_id'] ? 'active' : ''; ?>">
                <i class="fas <?php echo $cat['icon'] ?? 'fa-tag'; ?>"></i>
                <?php echo htmlspecialchars($cat['category_name']); ?>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Opportunities Grid -->
        <?php if (empty($opportunities)): ?>
        <div style="text-align: center; padding: 60px 20px; background: white; border-radius: 30px;">
            <i class="fas fa-search" style="font-size: 60px; color: var(--primary); opacity: 0.3; margin-bottom: 20px;"></i>
            <h3 style="color: var(--dark); margin-bottom: 10px;">No opportunities found</h3>
            <p style="color: var(--gray);">Try adjusting your filters or check back later for new opportunities.</p>
        </div>
        <?php else: ?>
        <div class="opportunities-grid">
            <?php foreach ($opportunities as $event): 
                $fill_percentage = $event['max_volunteers'] > 0 ? ($event['registered_count'] / $event['max_volunteers']) * 100 : 0;
                $is_urgent = $event['deadline_days'] <= 3 && $event['deadline_days'] > 0;
            ?>
            <div class="opportunity-card">
                <div class="card-header">
                    <?php if ($event['is_featured']): ?>
                        <div class="card-category">
                            <i class="fas fa-star"></i> Featured
                        </div>
                    <?php endif; ?>
                    <div class="card-org">
                        <i class="fas fa-building"></i>
                        <span><?php echo htmlspecialchars($event['organization_name']); ?></span>
                        <?php if ($event['organizer_verified']): ?>
                            <i class="fas fa-check-circle" style="color: var(--secondary);" title="Verified Organization"></i>
                        <?php endif; ?>
                    </div>
                    <h3 class="card-title"><?php echo htmlspecialchars($event['title']); ?></h3>
                    <div class="card-meta">
                        <span><i class="fas fa-calendar"></i> <?php echo date('M d', strtotime($event['event_date'])); ?></span>
                        <span><i class="fas fa-clock"></i> <?php echo date('g:i A', strtotime($event['start_time'])); ?></span>
                    </div>
                </div>
                <div class="card-body">
                    <p class="card-description">
                        <?php echo htmlspecialchars(substr($event['description'], 0, 100)) . '...'; ?>
                    </p>
                    <div class="card-details">
                        <div class="detail-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($event['city'] ?: $event['location']); ?></span>
                        </div>
                        <div class="detail-item">
                            <i class="fas fa-tag"></i>
                            <span><?php echo htmlspecialchars($event['category_name'] ?? 'General'); ?></span>
                        </div>
                        <?php if ($event['hours_per_volunteer']): ?>
                        <div class="detail-item">
                            <i class="fas fa-clock"></i>
                            <span><?php echo $event['hours_per_volunteer']; ?> hours</span>
                        </div>
                        <?php endif; ?>
                        <div class="detail-item">
                            <i class="fas fa-users"></i>
                            <span><?php echo $event['spots_left']; ?> spots left</span>
                        </div>
                    </div>

                    <!-- Progress Bar -->
                    <div class="progress-section">
                        <div class="progress-label">
                            <span>Registration Progress</span>
                            <span><?php echo round($fill_percentage); ?>%</span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo $fill_percentage; ?>%;"></div>
                        </div>
                    </div>

                    <div class="card-footer">
                        <div class="deadline">
                            <?php if ($is_urgent): ?>
                                <i class="fas fa-exclamation-triangle" style="color: var(--accent);"></i>
                                <span style="color: var(--accent);">Urgent! <?php echo $event['deadline_days']; ?> days left</span>
                            <?php elseif ($event['deadline_days'] > 0): ?>
                                <i class="far fa-clock"></i>
                                <span><?php echo $event['deadline_days']; ?> days left to register</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($event['is_registered']): ?>
                            <span class="register-btn registered">
                                <i class="fas fa-check"></i> Registered
                            </span>
                        <?php else: ?>
                            <a href="register-event.php?id=<?php echo $event['event_id']; ?>" class="register-btn">
                                <i class="fas fa-hand-holding-heart"></i> Register
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Load More Button -->
        <div class="load-more">
            <button class="load-more-btn" onclick="loadMore()">
                <i class="fas fa-sync-alt"></i> Load More Opportunities
            </button>
        </div>
        <?php endif; ?>
    </div>

    <!-- NEWSLETTER SECTION -->
    <div class="newsletter">
        <h2>Stay Updated</h2>
        <p>Get notified about new volunteer opportunities that match your interests</p>
        <form class="newsletter-form" onsubmit="event.preventDefault(); alert('Thank you for subscribing!');">
            <input type="email" class="newsletter-input" placeholder="Enter your email address" required>
            <button type="submit" class="newsletter-btn">Subscribe</button>
        </form>
    </div>

    <!-- FOOTER -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-col">
                <h3>Volunteer Connect</h3>
                <p>Connecting passionate volunteers with meaningful opportunities to create positive change in communities.</p>
            </div>
            <div class="footer-col">
                <h3>Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="index.php"><i class="fas fa-chevron-right"></i> Home</a></li>
                    <li><a href="about.php"><i class="fas fa-chevron-right"></i> About Us</a></li>
                    <li><a href="opportunities.php"><i class="fas fa-chevron-right"></i> Opportunities</a></li>
                    <li><a href="contact.php"><i class="fas fa-chevron-right"></i> Contact</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h3>Categories</h3>
                <ul class="footer-links">
                    <?php foreach (array_slice($categories, 0, 4) as $cat): ?>
                    <li><a href="opportunities.php?category=<?php echo $cat['category_id']; ?>">
                        <i class="fas fa-chevron-right"></i> <?php echo htmlspecialchars($cat['category_name']); ?>
                    </a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="footer-col">
                <h3>Connect With Us</h3>
                <ul class="footer-links">
                    <li><a href="#"><i class="fab fa-facebook"></i> Facebook</a></li>
                    <li><a href="#"><i class="fab fa-twitter"></i> Twitter</a></li>
                    <li><a href="#"><i class="fab fa-instagram"></i> Instagram</a></li>
                    <li><a href="#"><i class="fab fa-linkedin"></i> LinkedIn</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; 2026 Volunteer Connect. All rights reserved. | Together we make a difference.</p>
        </div>
    </footer>

    <script>
        // Load more functionality (demo)
        function loadMore() {
            alert('In a real application, this would load more opportunities. This is a demo.');
        }

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });

        // Animate stats on scroll
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = 1;
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        });

        document.querySelectorAll('.stat-item').forEach(item => {
            item.style.opacity = 0;
            item.style.transform = 'translateY(20px)';
            item.style.transition = 'all 0.6s';
            observer.observe(item);
        });
    </script>
</body>

</html>