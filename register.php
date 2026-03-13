<?php
// register.php - Main registration landing page
require_once 'db.php';

// Redirect if already logged in
checkLoggedIn();

// Get site statistics
$stats = getSiteStatistics($pdo ?? null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Volunteer Connect - Register</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        :root { --primary: #1e6f5c; --secondary: #e8aa42; --light-bg: #f0f7f4; }
        
        body { background: linear-gradient(135deg, #f0f7f4 0%, #e1f0ea 100%); min-height: 100vh; display: flex; flex-direction: column; }
        
        .navbar {
            position: sticky; top: 0; z-index: 100;
            display: flex; justify-content: space-between; align-items: center;
            padding: 0.8rem 5%; background: rgba(255,255,255,0.95);
            backdrop-filter: blur(16px); box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .logo { 
            font-weight: 700; font-size: 1.8rem; color: var(--primary); 
            background: rgba(255,255,255,0.5); padding: 0.2rem 0.8rem; border-radius: 60px;
            cursor: pointer; transition: 0.2s;
        }
        .logo:hover { background: rgba(255,255,255,0.8); }
        .nav-links { display: flex; gap: 2rem; }
        .nav-links a { 
            text-decoration: none; color: #1a3a32; cursor: pointer; 
            font-weight: 500; transition: 0.2s;
        }
        .nav-links a:hover { color: var(--primary); }
        
        .register-container {
            max-width: 1200px; margin: 3rem auto; padding: 2rem;
            flex: 1;
        }
        h1 { text-align: center; color: var(--primary); font-size: 2.8rem; margin-bottom: 1rem; }
        .subtitle { text-align: center; color: #2d5a4c; margin-bottom: 1rem; font-size: 1.2rem; }
        
        /* Alert messages */
        .alert {
            padding: 1rem 2rem; border-radius: 40px; margin-bottom: 2rem;
            text-align: center; max-width: 600px; margin-left: auto; margin-right: auto;
        }
        .alert-success {
            background: #d4edda; color: #155724; border: 1px solid #c3e6cb;
        }
        .alert-error {
            background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;
        }
        
        /* Stats section */
        .stats-section {
            display: flex; justify-content: center; gap: 3rem;
            margin: 2rem 0 3rem; flex-wrap: wrap;
        }
        .stat-item {
            text-align: center;
        }
        .stat-number {
            font-size: 2.5rem; font-weight: 700; color: var(--primary);
        }
        .stat-label {
            color: #4a6b60; font-size: 1rem;
        }
        
        .card-container {
            display: flex; gap: 2rem; justify-content: center; flex-wrap: wrap;
            margin: 2rem 0;
        }
        .register-card {
            background: white; border-radius: 48px; padding: 3rem 2rem;
            flex: 1 1 350px; max-width: 400px; text-align: center;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1); transition: 0.3s;
            cursor: pointer; border: 2px solid transparent;
            text-decoration: none; color: inherit; display: block;
        }
        .register-card:hover {
            transform: translateY(-10px); border-color: var(--primary);
            box-shadow: 0 30px 60px rgba(30,111,92,0.15);
        }
        .card-icon {
            width: 120px; height: 120px; background: #e3f0eb; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 2rem; font-size: 3.5rem; color: var(--primary);
            transition: 0.3s;
        }
        .register-card:hover .card-icon {
            background: var(--primary);
            color: white;
        }
        .register-card h2 { color: var(--primary); font-size: 2rem; margin-bottom: 1rem; }
        .register-card p { color: #4a6b60; margin-bottom: 2rem; line-height: 1.6; }
        .card-btn {
            background: transparent; border: 2px solid var(--primary); color: var(--primary);
            padding: 1rem 2rem; border-radius: 40px; font-size: 1.1rem; font-weight: 600;
            cursor: pointer; transition: 0.2s; width: 80%; margin: 0 auto;
            display: block; text-decoration: none;
        }
        .card-btn:hover { background: var(--primary); color: white; }
        
        .features-section {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem; margin: 4rem 0;
        }
        .feature-item {
            text-align: center; padding: 1.5rem;
        }
        .feature-item i {
            font-size: 2.5rem; color: var(--primary); margin-bottom: 1rem;
        }
        .feature-item h3 {
            color: #1a3a32; margin-bottom: 0.5rem;
        }
        .feature-item p {
            color: #4a6b60;
        }
        
        .login-prompt {
            text-align: center; margin: 2rem 0;
            padding: 2rem; background: rgba(255,255,255,0.5);
            border-radius: 40px;
        }
        .login-link {
            color: var(--primary); font-weight: 600; cursor: pointer;
            text-decoration: none; border-bottom: 2px solid transparent;
            transition: 0.2s;
        }
        .login-link:hover {
            border-bottom-color: var(--primary);
        }
        
        .footer { 
            background: #0f2c25; color: #c9e0d9; padding: 2rem 5% 1rem; 
            margin-top: 4rem; text-align: center;
        }
        .footer-links {
            display: flex; justify-content: center; gap: 2rem; margin: 1rem 0;
        }
        .footer-links a {
            color: #c9e0d9; text-decoration: none; cursor: pointer;
        }
        .footer-links a:hover {
            color: white;
        }
        
        @media (max-width: 800px) { 
            .register-card { max-width: 100%; } 
            h1 { font-size: 2rem; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo" onclick="window.location.href='index.php'">🌿 VOLUNTEER<span style="color:#0e4d3e;">Connect</span></div>
        <div class="nav-links">
            <a onclick="window.location.href='index.html'">Home</a>
            <a onclick="window.location.href='about.php'">About</a>
            <a onclick="window.location.href='opportunities.php'">Opportunities</a>
            <a onclick="window.location.href='login.php'">Login</a>
        </div>
    </nav>

    <div class="register-container">
        <!-- Display success/error messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <?php 
                    echo $_SESSION['success']; 
                    unset($_SESSION['success']);
                ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-error">
                <?php 
                    echo $_SESSION['error']; 
                    unset($_SESSION['error']);
                ?>
            </div>
        <?php endif; ?>
        
        <h1>Join Our Community</h1>
        <div class="subtitle">Choose how you want to make a difference</div>
        
        <!-- Statistics Section -->
        <div class="stats-section">
            <div class="stat-item">
                <div class="stat-number"><?php echo number_format($stats['volunteers']); ?>+</div>
                <div class="stat-label">Active Volunteers</div>
            </div>
            <div class="stat-item">
                <div class="stat-number"><?php echo number_format($stats['organizations']); ?>+</div>
                <div class="stat-label">Organizations</div>
            </div>
            <div class="stat-item">
                <div class="stat-number"><?php echo number_format($stats['events']); ?>+</div>
                <div class="stat-label">Events Hosted</div>
            </div>
        </div>
        
        <div class="card-container">
            <a href="volunteer-register.php" class="register-card">
                <div class="card-icon"><i class="fas fa-hands-helping"></i></div>
                <h2>Volunteer</h2>
                <p>Join as an individual volunteer. Participate in events, help communities, and earn recognition for your service hours.</p>
                <span class="card-btn">Register as Volunteer →</span>
            </a>
            
            <a href="organizer-register.php" class="register-card">
                <div class="card-icon"><i class="fas fa-building"></i></div>
                <h2>Organizer / NGO</h2>
                <p>Register your organization, post volunteer opportunities, manage events, and find passionate volunteers.</p>
                <span class="card-btn">Register as NGO →</span>
            </a>
        </div>
        
        <!-- Features Section -->
        <div class="features-section">
            <div class="feature-item">
                <i class="fas fa-clock"></i>
                <h3>Track Hours</h3>
                <p>Easily log and track your volunteer hours</p>
            </div>
            <div class="feature-item">
                <i class="fas fa-award"></i>
                <h3>Earn Badges</h3>
                <p>Get recognized for your contributions</p>
            </div>
            <div class="feature-item">
                <i class="fas fa-users"></i>
                <h3>Connect</h3>
                <p>Meet like-minded volunteers and organizations</p>
            </div>
            <div class="feature-item">
                <i class="fas fa-calendar-alt"></i>
                <h3>Find Events</h3>
                <p>Discover volunteer opportunities near you</p>
            </div>
        </div>
        
        <div class="login-prompt">
            <p style="margin-bottom: 0.5rem;">Already have an account?</p>
            <a href="login.php" class="login-link">
                <i class="fas fa-sign-in-alt"></i> Login here
            </a>
        </div>
    </div>

    <footer class="footer">
        <div class="footer-links">
            <a onclick="window.location.href='about.php'">About Us</a>
            <a onclick="window.location.href='contact.php'">Contact</a>
            <a onclick="window.location.href='faq.php'">FAQ</a>
            <a onclick="window.location.href='privacy.php'">Privacy Policy</a>
        </div>
        <div style="margin-top: 2rem;">© 2026 Volunteer Connect. Join us in making a difference.</div>
    </footer>
</body>
</html>