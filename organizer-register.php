<?php
// organizer-register.php - Organizer/NGO registration form
require_once 'db.php';

// Redirect if already logged in
checkLoggedIn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Volunteer Connect - NGO Registration</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Similar styles as volunteer-register.php */
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        :root { --primary: #1e6f5c; --secondary: #e8aa42; --light-bg: #f0f7f4; }
        
        body { background: linear-gradient(135deg, #f0f7f4 0%, #e1f0ea 100%); min-height: 100vh; display: flex; flex-direction: column; }
        
        .navbar { /* Same as before */ }
        .logo { /* Same as before */ }
        .nav-links { /* Same as before */ }
        
        .container {
            max-width: 600px; margin: 3rem auto; padding: 2rem;
            background: white; border-radius: 48px; box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            flex: 1;
        }
        
        h1 { color: var(--primary); font-size: 2.5rem; margin-bottom: 2rem; text-align: center; }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        label {
            display: block; margin-bottom: 0.5rem; color: #1a3a32; font-weight: 500;
        }
        
        input, select, textarea {
            width: 100%; padding: 1rem; border: 2px solid #e0e0e0; border-radius: 40px;
            font-size: 1rem; transition: 0.2s; outline: none;
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
        }
        
        .btn {
            background: var(--primary); color: white; border: none;
            padding: 1rem 2rem; border-radius: 40px; font-size: 1.1rem;
            font-weight: 600; cursor: pointer; width: 100%; transition: 0.2s;
        }
        
        .btn:hover {
            background: #155a4a; transform: translateY(-2px);
        }
        
        .login-link {
            text-align: center; margin-top: 2rem;
        }
        
        .login-link a {
            color: var(--primary); text-decoration: none;
        }
        
        .footer { /* Same as before */ }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo" onclick="window.location.href='index.php'">🌿 VOLUNTEER<span style="color:#0e4d3e;">Connect</span></div>
        <div class="nav-links">
            <a onclick="window.location.href='index.php'">Home</a>
            <a onclick="window.location.href='about.php'">About</a>
            <a onclick="window.location.href='opportunities.php'">Opportunities</a>
            <a onclick="window.location.href='login.php'">Login</a>
        </div>
    </nav>

    <div class="container">
        <h1>Register as NGO/Organizer</h1>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-error">
                <?php 
                    echo $_SESSION['error']; 
                    unset($_SESSION['error']);
                ?>
            </div>
        <?php endif; ?>
        
        <form action="process-organizer-register.php" method="POST">
            <div class="form-group">
                <label for="org_name">Organization Name *</label>
                <input type="text" id="org_name" name="org_name" required>
            </div>
            
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" required>
            </div>
            
            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="tel" id="phone" name="phone">
            </div>
            
            <div class="form-group">
                <label for="address">Address</label>
                <textarea id="address" name="address" rows="3"></textarea>
            </div>
            
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password *</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            
            <div class="form-group">
                <label for="description">Organization Description</label>
                <textarea id="description" name="description" rows="4" placeholder="Tell us about your organization's mission..."></textarea>
            </div>
            
            <button type="submit" class="btn">Create Account</button>
        </form>
        
        <div class="login-link">
            Already have an account? <a href="login.php">Login here</a>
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