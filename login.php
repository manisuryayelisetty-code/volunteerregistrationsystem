<?php
// login.php - User login page
require_once 'db.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['user_type'] === 'organizer') {
        header("Location: organizer-dashboard.php");
    } else {
        header("Location: volunteer-dashboard.php");
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In · Volunteer Connect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,100..900;1,14..32,100..900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Inter", -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f8fafc;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            color: #0b1c2e;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        /* Professional Navbar */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.25rem 5%;
            background: #ffffff;
            border-bottom: 1px solid #e9edf2;
            position: sticky;
            top: 0;
            z-index: 50;
        }

        .logo {
            font-weight: 700;
            font-size: 1.5rem;
            letter-spacing: -0.02em;
            color: #0f2b3c;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .logo i {
            color: #2b7d5c;
            font-size: 1.8rem;
        }

        .logo span {
            font-weight: 400;
            color: #2b7d5c;
        }

        .nav-links {
            display: flex;
            gap: 2.5rem;
        }

        .nav-links a {
            text-decoration: none;
            color: #40566e;
            font-size: 0.95rem;
            font-weight: 500;
            transition: color 0.2s ease;
            cursor: pointer;
        }

        .nav-links a:hover {
            color: #2b7d5c;
        }

        .nav-links a.active {
            color: #2b7d5c;
            font-weight: 600;
        }

        /* Main Layout */
        .login-container {
            max-width: 480px;
            margin: 3rem auto;
            padding: 0 2rem;
            flex: 1;
            width: 100%;
        }

        /* Professional Card Design */
        .login-card {
            background: #ffffff;
            border-radius: 28px;
            padding: 2.75rem 2.5rem;
            box-shadow: 0 20px 40px -15px rgba(0,20,10,0.15);
            border: 1px solid #edf2f7;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .login-card:hover {
            box-shadow: 0 25px 50px -15px rgba(0,40,20,0.2);
        }

        /* Header Section */
        .header-section {
            margin-bottom: 2.25rem;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: #eaf6f1;
            color: #1e6b4c;
            padding: 0.4rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            margin-bottom: 1.25rem;
        }

        h1 {
            font-size: 2rem;
            font-weight: 700;
            color: #0b1c2e;
            letter-spacing: -0.02em;
            line-height: 1.2;
            margin-bottom: 0.5rem;
        }

        .subtitle {
            color: #5e6f88;
            font-size: 0.95rem;
            font-weight: 400;
        }

        /* Alert Messages - Professional */
        .alert {
            padding: 1rem 1.25rem;
            border-radius: 18px;
            margin-bottom: 1.75rem;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            border-left: 4px solid transparent;
        }

        .alert-success {
            background: #eef9f2;
            border-left-color: #2b7d5c;
            color: #1a5e43;
        }

        .alert-error {
            background: #fef2f2;
            border-left-color: #dc2626;
            color: #991b1b;
        }

        .alert-info {
            background: #f0f7fe;
            border-left-color: #2563eb;
            color: #1e40af;
        }

        .alert i {
            font-size: 1.1rem;
        }

        /* Form Elements - Professional */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: #334e68;
            margin-bottom: 0.5rem;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .input-group {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 1.2rem;
            color: #7e8b9d;
            font-size: 1rem;
            pointer-events: none;
            transition: color 0.2s;
        }

        input {
            width: 100%;
            padding: 1rem 1rem 1rem 3rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 20px;
            font-size: 0.95rem;
            font-family: "Inter", sans-serif;
            transition: all 0.2s;
            background: #ffffff;
            color: #0b1c2e;
        }

        input:hover {
            border-color: #b8c5d6;
        }

        input:focus {
            outline: none;
            border-color: #2b7d5c;
            box-shadow: 0 0 0 4px rgba(43,125,92,0.12);
        }

        input::placeholder {
            color: #a3b3c9;
            font-weight: 400;
        }

        .password-toggle {
            position: absolute;
            right: 1.2rem;
            color: #7e8b9d;
            cursor: pointer;
            font-size: 1rem;
            transition: color 0.2s;
            background: white;
            padding: 0.2rem;
        }

        .password-toggle:hover {
            color: #2b7d5c;
        }

        /* Remember & Forgot */
        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 1.75rem 0 2rem;
            font-size: 0.9rem;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            color: #40566e;
            cursor: pointer;
        }

        .remember input[type="checkbox"] {
            width: 1.1rem;
            height: 1.1rem;
            accent-color: #2b7d5c;
            margin: 0;
        }

        .forgot-link {
            color: #2b7d5c;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            transition: color 0.2s;
        }

        .forgot-link:hover {
            color: #1a5e43;
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        /* Primary Button */
        .btn-login {
            background: #1a2e3f;
            color: white;
            border: none;
            padding: 1.1rem;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            letter-spacing: 0.02em;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .btn-login:hover {
            background: #0f2b3c;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(26,46,63,0.2);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .btn-login i {
            font-size: 1rem;
        }

        /* Divider */
        .divider {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 2rem 0 1.8rem;
            color: #8495aa;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #e6eef5;
        }

        .divider span {
            padding: 0 1.2rem;
        }

        /* Social Login - Professional */
        .social-login {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .social-btn {
            flex: 1;
            padding: 0.9rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 40px;
            background: white;
            color: #334e68;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
        }

        .social-btn:hover {
            border-color: #2b7d5c;
            background: #fafefc;
            color: #1a5e43;
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(43,125,92,0.1);
        }

        .social-btn i {
            font-size: 1.1rem;
        }

        /* Test Credentials - Professional */
        .test-credentials {
            margin: 1.5rem 0;
            padding: 1.25rem;
            background: #f8fbfe;
            border-radius: 20px;
            border: 1px solid #e6edf5;
        }

        .test-credentials-header {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            margin-bottom: 1rem;
            padding-bottom: 0.8rem;
            border-bottom: 1px dashed #d0ddee;
        }

        .test-credentials-header i {
            color: #2b7d5c;
            font-size: 1rem;
        }

        .test-credentials-header span {
            font-weight: 600;
            color: #1a2e3f;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .credential-item {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            padding: 0.6rem 0;
            color: #40566e;
            font-size: 0.9rem;
            font-family: 'SF Mono', 'Fira Code', monospace;
        }

        .credential-item i {
            color: #7e8b9d;
            width: 18px;
            font-size: 0.85rem;
        }

        .credential-item strong {
            color: #1a2e3f;
            font-weight: 600;
        }

        .test-note {
            margin-top: 0.8rem;
            padding-top: 0.8rem;
            border-top: 1px solid #e6edf5;
            color: #7e8b9d;
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Register Prompt */
        .register-prompt {
            text-align: center;
            margin-top: 2rem;
            padding: 1.25rem;
            background: #f9fcff;
            border-radius: 20px;
            border: 1px solid #e6edf5;
        }

        .register-prompt p {
            color: #40566e;
            font-size: 0.95rem;
        }

        .register-link {
            color: #2b7d5c;
            font-weight: 700;
            text-decoration: none;
            margin-left: 0.4rem;
            border-bottom: 2px solid transparent;
            transition: border-color 0.2s;
        }

        .register-link:hover {
            border-bottom-color: #2b7d5c;
        }

        /* Professional Footer */
        .footer {
            background: #ffffff;
            border-top: 1px solid #e9edf2;
            padding: 2.5rem 5% 2rem;
            margin-top: 5rem;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .footer-links {
            display: flex;
            gap: 2.5rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            justify-content: center;
        }

        .footer-links a {
            color: #5f748e;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            transition: color 0.2s;
            cursor: pointer;
        }

        .footer-links a:hover {
            color: #2b7d5c;
        }

        .footer-copyright {
            color: #8b9bb5;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .footer-copyright i {
            font-size: 0.7rem;
        }

        /* Responsive */
        @media (max-width: 520px) {
            .login-container {
                padding: 0 1.25rem;
            }
            
            .login-card {
                padding: 2rem 1.5rem;
            }
            
            h1 {
                font-size: 1.75rem;
            }
            
            .social-login {
                flex-direction: column;
            }
            
            .nav-links {
                gap: 1.5rem;
            }
            
            .footer-links {
                gap: 1.5rem;
                flex-direction: column;
                align-items: center;
            }
        }

        @media (max-width: 380px) {
            .remember-forgot {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
        }

        /* Loading state */
        .btn-login.loading {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .btn-login.loading i {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo" onclick="window.location.href='index.php'">
            <i class="fas fa-hands-helping"></i>
            Volunteer<span>Connect</span>
        </div>
        <div class="nav-links">
            <a onclick="window.location.href='index.html'">Home</a>
            <a onclick="window.location.href='about.php'">About</a>
            <a onclick="window.location.href='opportunities.php'">Opportunities</a>
            <a onclick="window.location.href='register.php'" class="active">Register</a>
        </div>
    </nav>

    <div class="login-container">
        <div class="login-card">
            <div class="header-section">
                <div class="badge">
                    <i class="fas fa-lock"></i>
                    SECURE LOGIN
                </div>
                <h1>Welcome back</h1>
                <div class="subtitle">Sign in to access your volunteer dashboard</div>
            </div>
            
            <!-- Display success/error messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php 
                        echo $_SESSION['success']; 
                        unset($_SESSION['success']);
                    ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php 
                        echo $_SESSION['error']; 
                        unset($_SESSION['error']);
                    ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['info'])): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <?php 
                        echo $_SESSION['info']; 
                        unset($_SESSION['info']);
                    ?>
                </div>
            <?php endif; ?>
            
            <form action="process-login.php" method="POST" id="loginForm">
                <div class="form-group">
                    <label for="email">EMAIL ADDRESS</label>
                    <div class="input-group">
                        <i class="fas fa-envelope input-icon"></i>
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            placeholder="name@organization.com"
                            required
                            value="<?php echo isset($_COOKIE['remembered_email']) ? htmlspecialchars($_COOKIE['remembered_email']) : ''; ?>"
                        >
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">PASSWORD</label>
                    <div class="input-group">
                        <i class="fas fa-lock input-icon"></i>
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            placeholder="Enter your password"
                            required
                        >
                        <i class="fas fa-eye password-toggle" id="togglePassword" onclick="togglePassword()"></i>
                    </div>
                </div>
                
                <div class="remember-forgot">
                    <label class="remember">
                        <input type="checkbox" name="remember" <?php echo isset($_COOKIE['remembered_email']) ? 'checked' : ''; ?>>
                        <span>Keep me signed in</span>
                    </label>
                    <a href="forgot-password.php" class="forgot-link">Forgot password?</a>
                </div>
                
                <button type="submit" class="btn-login" id="loginBtn">
                    <i class="fas fa-sign-in-alt"></i>
                    Sign in to account
                </button>
            </form>
            
            <div class="divider">
                <span>OR</span>
            </div>
            
            <div class="social-login">
                <button class="social-btn" onclick="socialLogin('google')">
                    <i class="fab fa-google"></i>
                    Google
                </button>
                <button class="social-btn" onclick="socialLogin('facebook')">
                    <i class="fab fa-facebook-f"></i>
                    Facebook
                </button>
            </div>
            
            <!-- Test credentials - Professional display -->
            <div class="test-credentials">
                <div class="test-credentials-header">
                    <i class="fas fa-flask"></i>
                    <span>Demo credentials</span>
                </div>
                <div class="credential-item">
                    <i class="fas fa-user"></i>
                    <span><strong>Volunteer:</strong> volunteer@example.com / password123</span>
                </div>
                <div class="credential-item">
                    <i class="fas fa-building"></i>
                    <span><strong>NGO:</strong> ngo@example.com / password123</span>
                </div>
                <div class="test-note">
                    <i class="fas fa-info-circle"></i>
                    <span>For testing purposes only</span>
                </div>
            </div>
            
            <div class="register-prompt">
                <p>
                    New to Volunteer Connect?
                    <a href="register.php" class="register-link">Create an account →</a>
                </p>
            </div>
        </div>
    </div>

    <footer class="footer">
        <div class="footer-content">
            <div class="footer-links">
                <a onclick="window.location.href='about.php'">About Us</a>
                <a onclick="window.location.href='contact.php'">Contact</a>
                <a onclick="window.location.href='faq.php'">FAQ</a>
                <a onclick="window.location.href='privacy.php'">Privacy Policy</a>
                <a onclick="window.location.href='terms.php'">Terms of Service</a>
            </div>
            <div class="footer-copyright">
                <i class="far fa-copyright"></i>
                <span>2026 Volunteer Connect. All rights reserved.</span>
            </div>
        </div>
    </footer>

    <script>
        // Toggle password visibility
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('togglePassword');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }
        
        // Social login - professional demo
        function socialLogin(provider) {
            const btn = event.currentTarget;
            const originalText = btn.innerHTML;
            
            btn.innerHTML = `<i class="fas fa-spinner fa-pulse"></i> Connecting...`;
            btn.disabled = true;
            
            setTimeout(() => {
                btn.innerHTML = originalText;
                btn.disabled = false;
                alert(`${provider} authentication would be implemented here. This is a demo.`);
            }, 1000);
        }
        
        // Professional form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            const loginBtn = document.getElementById('loginBtn');
            
            if (!email || !password) {
                e.preventDefault();
                
                // Highlight empty fields
                if (!email) {
                    document.getElementById('email').style.borderColor = '#dc2626';
                    setTimeout(() => {
                        document.getElementById('email').style.borderColor = '#e2e8f0';
                    }, 2000);
                }
                
                if (!password) {
                    document.getElementById('password').style.borderColor = '#dc2626';
                    setTimeout(() => {
                        document.getElementById('password').style.borderColor = '#e2e8f0';
                    }, 2000);
                }
                
                // Show error message
                const alert = document.createElement('div');
                alert.className = 'alert alert-error';
                alert.innerHTML = '<i class="fas fa-exclamation-circle"></i> Please enter both email and password';
                
                const existingAlert = document.querySelector('.alert');
                if (existingAlert) {
                    existingAlert.remove();
                }
                
                this.parentNode.insertBefore(alert, this);
                
                setTimeout(() => alert.remove(), 3000);
            } else {
                // Show loading state
                loginBtn.classList.add('loading');
                loginBtn.innerHTML = '<i class="fas fa-circle-notch"></i> Signing in...';
            }
        });
        
        // Auto-focus email field
        document.getElementById('email').focus();
        
        // Input validation indicators
        const emailInput = document.getElementById('email');
        emailInput.addEventListener('blur', function() {
            if (this.value && !this.value.includes('@')) {
                this.style.borderColor = '#f59e0b';
            } else if (this.value && this.value.includes('@')) {
                this.style.borderColor = '#2b7d5c';
            }
        });
        
        emailInput.addEventListener('focus', function() {
            this.style.borderColor = '#e2e8f0';
        });
    </script>
</body>
</html>