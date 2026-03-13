<?php
require_once 'db.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us · Volunteer Connect</title>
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
            color: #0b1c2e;
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Custom Cursor */
        .cursor {
            width: 10px;
            height: 10px;
            background: #2b7d5c;
            border-radius: 50%;
            position: fixed;
            pointer-events: none;
            z-index: 9999;
            transition: transform 0.2s ease;
            transform: translate(-50%, -50%);
            mix-blend-mode: difference;
        }

        .cursor-follower {
            width: 30px;
            height: 30px;
            border: 2px solid #2b7d5c;
            border-radius: 50%;
            position: fixed;
            pointer-events: none;
            z-index: 9998;
            transition: all 0.3s ease;
            transform: translate(-50%, -50%);
        }

        /* Animated Background */
        .animated-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            overflow: hidden;
        }

        .bg-shape {
            position: absolute;
            background: linear-gradient(135deg, rgba(43,125,92,0.03) 0%, rgba(232,170,66,0.03) 100%);
            border-radius: 50%;
            filter: blur(60px);
            animation: float 20s infinite ease-in-out;
        }

        @keyframes float {
            0%, 100% { transform: translate(0, 0) scale(1); }
            25% { transform: translate(-2%, -2%) scale(1.05); }
            50% { transform: translate(2%, 2%) scale(0.95); }
            75% { transform: translate(-2%, 2%) scale(1.02); }
        }

        /* Navbar */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.25rem 5%;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(43,125,92,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
            animation: slideDown 0.8s ease-out;
        }

        @keyframes slideDown {
            from {
                transform: translateY(-100%);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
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
            transition: all 0.3s ease;
        }

        .logo i {
            color: #2b7d5c;
            font-size: 1.8rem;
            animation: spin 10s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .logo span {
            font-weight: 400;
            color: #2b7d5c;
        }

        .logo:hover {
            transform: scale(1.05);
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
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
            padding: 0.5rem 0;
        }

        .nav-links a::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: #2b7d5c;
            transition: width 0.3s ease;
        }

        .nav-links a:hover {
            color: #2b7d5c;
            transform: translateY(-2px);
        }

        .nav-links a:hover::before {
            width: 100%;
        }

        .nav-links a.active {
            color: #2b7d5c;
            font-weight: 600;
        }

        .nav-links a.active::before {
            width: 100%;
        }

        /* Hero Section */
        .hero {
            position: relative;
            min-height: 70vh;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: white;
            overflow: hidden;
        }

        .hero-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
        }

        .hero-bg img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            filter: brightness(0.6) saturate(1.2);
            transform: scale(1.1);
            animation: zoomInOut 30s infinite alternate;
        }

        @keyframes zoomInOut {
            from { transform: scale(1); }
            to { transform: scale(1.1); }
        }

        .hero-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(11,28,46,0.8) 0%, rgba(43,125,92,0.6) 100%);
            z-index: -1;
        }

        .hero-content {
            max-width: 900px;
            padding: 2rem;
            animation: fadeInUp 1s ease-out;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(10px);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 600;
            letter-spacing: 1px;
            margin-bottom: 2rem;
            border: 1px solid rgba(255,255,255,0.2);
            animation: slideInDown 0.8s ease-out;
        }

        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .hero h1 {
            font-size: 4.5rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 1.5rem;
            line-height: 1.1;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
            animation: fadeIn 1s ease-out 0.3s both;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .hero h1 span {
            color: #e8aa42;
            position: relative;
            display: inline-block;
        }

        .hero h1 span::after {
            content: '';
            position: absolute;
            bottom: 10px;
            left: 0;
            width: 100%;
            height: 20px;
            background: rgba(232,170,66,0.2);
            z-index: -1;
            animation: widthGrow 1s ease-out 0.8s both;
        }

        @keyframes widthGrow {
            from { width: 0; }
            to { width: 100%; }
        }

        .hero p {
            font-size: 1.25rem;
            max-width: 700px;
            margin: 0 auto;
            line-height: 1.8;
            opacity: 0.9;
            animation: fadeIn 1s ease-out 0.6s both;
        }

        .hero-stats {
            display: flex;
            justify-content: center;
            gap: 4rem;
            margin-top: 4rem;
            animation: fadeInUp 1s ease-out 0.9s both;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            color: #e8aa42;
            margin-bottom: 0.5rem;
            position: relative;
            display: inline-block;
        }

        .stat-number::after {
            content: '+';
            font-size: 1.5rem;
            position: absolute;
            top: -5px;
            right: -20px;
        }

        .stat-label {
            font-size: 0.95rem;
            opacity: 0.8;
            letter-spacing: 1px;
        }

        /* Section Styles */
        .section {
            padding: 6rem 5%;
            position: relative;
        }

        .section-header {
            text-align: center;
            margin-bottom: 4rem;
            position: relative;
        }

        .section-subtitle {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(135deg, #eaf6f1 0%, #fef9e7 100%);
            color: #2b7d5c;
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            font-size: 0.85rem;
            font-weight: 600;
            letter-spacing: 1px;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(43,125,92,0.1);
        }

        .section-header h2 {
            font-size: 3rem;
            font-weight: 700;
            color: #0b1c2e;
            letter-spacing: -0.02em;
            margin-bottom: 1rem;
            position: relative;
            display: inline-block;
        }

        .section-header h2::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 4px;
            background: linear-gradient(90deg, #2b7d5c, #e8aa42);
            border-radius: 2px;
            animation: widthExpand 1s ease-out;
        }

        @keyframes widthExpand {
            from { width: 0; }
            to { width: 80px; }
        }

        .section-header p {
            color: #5e6f88;
            font-size: 1.1rem;
            max-width: 600px;
            margin: 1.5rem auto 0;
        }

        /* Mission Cards */
        .mission-section {
            background: linear-gradient(135deg, #f8fafc 0%, #f0f7f4 100%);
        }

        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 2rem;
            max-width: 1200px;
            margin: 0 auto;
        }

        .card {
            background: white;
            border-radius: 30px;
            padding: 2.5rem;
            box-shadow: 0 20px 40px -15px rgba(0,20,10,0.1);
            border: 1px solid rgba(43,125,92,0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            animation: cardAppear 0.8s ease-out;
            animation-fill-mode: both;
        }

        .cards-grid .card:nth-child(1) { animation-delay: 0.2s; }
        .cards-grid .card:nth-child(2) { animation-delay: 0.4s; }
        .cards-grid .card:nth-child(3) { animation-delay: 0.6s; }

        @keyframes cardAppear {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(43,125,92,0.05) 0%, rgba(232,170,66,0.05) 100%);
            transform: translateX(-100%);
            transition: transform 0.6s ease;
        }

        .card:hover::before {
            transform: translateX(0);
        }

        .card:hover {
            transform: translateY(-15px) scale(1.02);
            box-shadow: 0 40px 60px -15px rgba(43,125,92,0.3);
        }

        .card-icon {
            font-size: 3rem;
            margin-bottom: 1.5rem;
            display: inline-block;
            padding: 1rem;
            background: linear-gradient(135deg, #eaf6f1 0%, #fef9e7 100%);
            border-radius: 30px;
            transition: all 0.3s ease;
        }

        .card:hover .card-icon {
            transform: scale(1.1) rotate(360deg);
        }

        .card h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #0b1c2e;
            margin-bottom: 1rem;
        }

        .card p {
            color: #5e6f88;
            line-height: 1.8;
        }

        /* SDG Section */
        .sdg-section {
            background: linear-gradient(135deg, #0b2b3c 0%, #1e5e4a 100%);
            color: white;
        }

        .sdg-section .section-header h2 {
            color: white;
        }

        .sdg-section .section-header p {
            color: rgba(255,255,255,0.8);
        }

        .sdg-section .card {
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .sdg-section .card h3 {
            color: white;
        }

        .sdg-section .card p {
            color: rgba(255,255,255,0.8);
        }

        .sdg-section .card-icon {
            background: rgba(255,255,255,0.15);
            color: #e8aa42;
        }

        /* Team Section */
        .team-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 1.5rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .team-member {
            background: white;
            border-radius: 30px;
            padding: 1.5rem;
            box-shadow: 0 20px 40px -15px rgba(0,0,0,0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            animation: memberAppear 0.8s ease-out;
            animation-fill-mode: both;
        }

        .team-member:nth-child(1) { animation-delay: 0.1s; }
        .team-member:nth-child(2) { animation-delay: 0.2s; }
        .team-member:nth-child(3) { animation-delay: 0.3s; }
        .team-member:nth-child(4) { animation-delay: 0.4s; }
        .team-member:nth-child(5) { animation-delay: 0.5s; }

        @keyframes memberAppear {
            from {
                opacity: 0;
                transform: translateY(30px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .team-member::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, #2b7d5c, #e8aa42);
            transform: translateX(-100%);
            transition: transform 0.6s ease;
        }

        .team-member:hover::before {
            transform: translateX(0);
        }

        .team-member:hover {
            transform: translateY(-10px) scale(1.03);
            box-shadow: 0 30px 50px -15px rgba(43,125,92,0.3);
        }

        .member-image {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            margin: 0 auto 1.5rem;
            overflow: hidden;
            border: 4px solid #2b7d5c;
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
            transition: all 0.4s ease;
            position: relative;
        }

        .team-member:hover .member-image {
            border-color: #e8aa42;
            transform: scale(1.05) rotate(5deg);
            box-shadow: 0 20px 30px rgba(43,125,92,0.3);
        }

        .member-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.4s ease;
        }

        .team-member:hover .member-image img {
            transform: scale(1.1);
        }

        .member-name {
            font-size: 1.25rem;
            font-weight: 700;
            color: #0b1c2e;
            margin-bottom: 0.3rem;
            text-align: center;
        }

        .member-role {
            color: #e8aa42;
            font-weight: 600;
            font-size: 0.85rem;
            margin-bottom: 0.8rem;
            text-align: center;
            letter-spacing: 0.5px;
        }

        .member-bio {
            color: #5e6f88;
            font-size: 0.9rem;
            line-height: 1.6;
            text-align: center;
            margin-bottom: 1rem;
        }

        .member-social {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
        }

        .social-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: #f0f7f4;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #2b7d5c;
            text-decoration: none;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 0.9rem;
            position: relative;
            overflow: hidden;
        }

        .social-icon::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(43,125,92,0.2);
            transform: translate(-50%, -50%);
            transition: width 0.4s ease, height 0.4s ease;
        }

        .social-icon:hover::before {
            width: 100%;
            height: 100%;
        }

        .social-icon:hover {
            background: #2b7d5c;
            color: white;
            transform: translateY(-5px) rotate(360deg);
        }

        /* Features Section */
        .features-section {
            background: linear-gradient(135deg, #f8fafc 0%, #eaf6f1 100%);
        }

        /* Footer */
        .footer {
            background: #0b1c2e;
            color: white;
            padding: 4rem 5% 2rem;
            position: relative;
            overflow: hidden;
        }

        .footer::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(232,170,66,0.5), transparent);
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .footer-logo {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .footer-logo i {
            color: #e8aa42;
        }

        .footer-text {
            max-width: 600px;
            margin-bottom: 2rem;
            opacity: 0.8;
            line-height: 1.8;
        }

        .footer-social {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .footer-social a {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            font-size: 1.2rem;
        }

        .footer-social a:hover {
            background: #e8aa42;
            transform: translateY(-5px) rotate(360deg);
        }

        .footer-copyright {
            opacity: 0.6;
            font-size: 0.9rem;
        }

        /* Scroll Animations */
        .scroll-reveal {
            opacity: 0;
            transform: translateY(30px);
            transition: all 0.8s ease;
        }

        .scroll-reveal.revealed {
            opacity: 1;
            transform: translateY(0);
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .team-grid {
                grid-template-columns: repeat(3, 1fr);
            }
            
            .hero h1 {
                font-size: 3.5rem;
            }
        }

        @media (max-width: 768px) {
            .navbar {
                flex-direction: column;
                gap: 1rem;
                padding: 1rem 5%;
            }

            .nav-links {
                gap: 1.5rem;
            }

            .hero h1 {
                font-size: 2.5rem;
            }

            .hero-stats {
                flex-direction: column;
                gap: 2rem;
            }

            .section-header h2 {
                font-size: 2.2rem;
            }

            .team-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .team-grid {
                grid-template-columns: 1fr;
            }

            .cards-grid {
                grid-template-columns: 1fr;
            }

            .hero h1 {
                font-size: 2rem;
            }
        }

        /* Loading Animation */
        .loading {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: white;
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            transition: opacity 0.5s ease;
        }

        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 3px solid #eaf6f1;
            border-top-color: #2b7d5c;
            border-radius: 50%;
            animation: spinner 1s linear infinite;
        }

        @keyframes spinner {
            to { transform: rotate(360deg); }
        }
    </style>
</head>

<body>
    <!-- Loading Animation -->
    <div class="loading" id="loading">
        <div class="loading-spinner"></div>
    </div>

    <!-- Custom Cursor -->
    <div class="cursor" id="cursor"></div>
    <div class="cursor-follower" id="cursorFollower"></div>

    <!-- Animated Background -->
    <div class="animated-bg">
        <div class="bg-shape" style="width: 400px; height: 400px; top: 10%; left: 5%;"></div>
        <div class="bg-shape" style="width: 300px; height: 300px; bottom: 10%; right: 5%; animation-delay: -5s;"></div>
        <div class="bg-shape" style="width: 500px; height: 500px; top: 50%; left: 50%; transform: translate(-50%, -50%); animation-delay: -10s;"></div>
    </div>

    <!-- NAVBAR -->
    <nav class="navbar">
        <div class="logo" onclick="window.location.href='index.php'">
            <i class="fas fa-hands-helping"></i>
            Volunteer<span>Connect</span>
        </div>
        <div class="nav-links">
            <a href="index.html">Home</a>
            <a href="about.php" class="active">About</a>
            <a href="opportunities.php">Opportunities</a>
            <a href="login.php">Login</a>
        </div>
    </nav>

    <!-- HERO SECTION -->
    <section class="hero">
        <div class="hero-bg">
            <img src="https://images.unsplash.com/photo-1559027615-cd4628902d4a?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80" alt="Volunteers">
            <div class="hero-overlay"></div>
        </div>
        <div class="hero-content">
            <div class="hero-badge">
                <i class="fas fa-heart"></i>
                SINCE 2020
            </div>
            <h1>Making <span>Change</span><br>Together</h1>
            <p>Volunteer Connect is a platform designed to connect passionate volunteers with NGOs and community organizations. Our goal is to make volunteering easier, more impactful, and accessible to everyone.</p>
            <div class="hero-stats">
                <div class="stat-item">
                    <div class="stat-number">10K</div>
                    <div class="stat-label">Active Volunteers</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">500</div>
                    <div class="stat-label">Partner NGOs</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">50K</div>
                    <div class="stat-label">Hours Served</div>
                </div>
            </div>
        </div>
    </section>

    <!-- MISSION SECTION -->
    <section class="section mission-section">
        <div class="section-header">
            <div class="section-subtitle">
                <i class="fas fa-bullseye"></i>
                OUR MISSION
            </div>
            <h2>What Drives Us</h2>
            <p>Creating meaningful connections between those who want to help and those who need support</p>
        </div>
        <div class="cards-grid">
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-globe-asia"></i>
                </div>
                <h3>Connect Volunteers</h3>
                <p>We connect individuals who want to help with organizations that need support, creating a bridge between those who give and those who need.</p>
            </div>
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-hand-holding-heart"></i>
                </div>
                <h3>Support NGOs</h3>
                <p>Provide NGOs with a simple system to manage events, track volunteers, and maximize their community impact.</p>
            </div>
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <h3>Create Impact</h3>
                <p>Together we create positive change in communities and society through collective action and dedicated service.</p>
            </div>
        </div>
    </section>

    <!-- SDG SECTION -->
    <section class="section sdg-section">
        <div class="section-header">
            <div class="section-subtitle" style="background: rgba(255,255,255,0.15); color: white;">
                <i class="fas fa-flag"></i>
                GLOBAL GOALS
            </div>
            <h2>Supporting Sustainable Development</h2>
            <p>Aligned with the United Nations Sustainable Development Goals</p>
        </div>
        <div class="cards-grid">
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-book-open"></i>
                </div>
                <h3>Quality Education</h3>
                <p>Volunteers help teach and mentor students in underserved communities, supporting SDG 4: Quality Education.</p>
            </div>
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-heartbeat"></i>
                </div>
                <h3>Good Health</h3>
                <p>Support healthcare camps and community awareness programs, contributing to SDG 3: Good Health and Well-being.</p>
            </div>
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-leaf"></i>
                </div>
                <h3>Climate Action</h3>
                <p>Participate in environmental activities like tree plantation drives, supporting SDG 13: Climate Action.</p>
            </div>
        </div>
    </section>

    <!-- TEAM SECTION -->
    <section class="section team-section">
        <div class="section-header">
            <div class="section-subtitle">
                <i class="fas fa-users"></i>
                OUR TEAM
            </div>
            <h2>Meet the Minds Behind the Mission</h2>
            <p>Dedicated professionals working to make volunteering accessible for everyone</p>
        </div>
        <div class="team-grid">
            <!-- Team Member 1 -->
            <div class="team-member">
                <div class="member-image">
                    <img src="public/lohith1.jpeg" alt="Lohith kumar">
                </div>
                <div class="member-name">Lohith Kumar</div>
                <div class="member-role">Founder & CEO</div>
                <div class="member-bio">Passionate about social impact with 15 years of experience in nonprofit leadership.</div>
                <div class="member-social">
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-twitter"></i></a>
                </div>
            </div>

            <!-- Team Member 2 -->
            <div class="team-member">
                <div class="member-image">
                    <img src="public/mani.jpeg" alt="Mani Surya">
                </div>
                <div class="member-name">Mani Surya</div>
                <div class="member-role">Technical Director</div>
                <div class="member-bio">Tech innovator building platforms for social good. Previously at Google for 8 years.</div>
                <div class="member-social">
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-github"></i></a>
                </div>
            </div>

            <!-- Team Member 3 -->
            <div class="team-member">
                <div class="member-image">
                    <img src="public/nivas.jpeg" alt="Nivas">
                </div>
                <div class="member-name">Nivas</div>
                <div class="member-role">Community Manager</div>
                <div class="member-bio">Connecting volunteers with opportunities. Former NGO coordinator with 10 years experience.</div>
                <div class="member-social">
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-twitter"></i></a>
                </div>
            </div>

            <!-- Team Member 4 -->
            <div class="team-member">
                <div class="member-image">
                    <img src="public/guru charan.jpeg" alt="Guru charan">
                </div>
                <div class="member-name">Guru Charan</div>
                <div class="member-role">Partnerships Lead</div>
                <div class="member-bio">Building relationships with NGOs and corporate partners for maximum impact.</div>
                <div class="member-social">
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#" class="social-icon"><i class="fas fa-link"></i></a>
                </div>
            </div>

            <!-- Team Member 5 -->
            <div class="team-member">
                <div class="member-image">
                    <img src="public/pushpa.jpeg" alt="Pushpa Vardhan">
                </div>
                <div class="member-name">Pushpa Vardhan</div>
                <div class="member-role">Impact Analyst</div>
                <div class="member-bio">Measuring and reporting our collective impact. Data-driven social change advocate.</div>
                <div class="member-social">
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-twitter"></i></a>
                </div>
            </div>
        </div>
    </section>

    <!-- FEATURES SECTION -->
    <section class="section features-section">
        <div class="section-header">
            <div class="section-subtitle">
                <i class="fas fa-cog"></i>
                PLATFORM FEATURES
            </div>
            <h2>Everything You Need</h2>
            <p>Powerful tools to make volunteering and organizing seamless</p>
        </div>
        <div class="cards-grid">
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-user-plus"></i>
                </div>
                <h3>Volunteer Registration</h3>
                <p>Easy registration process for volunteers to join events and track their contributions.</p>
            </div>
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <h3>Event Management</h3>
                <p>Organizers can create, manage, and promote volunteering events effortlessly.</p>
            </div>
            <div class="card">
                <div class="card-icon">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <h3>Impact Tracking</h3>
                <p>Track volunteer hours, contributions, and measure the real impact of your service.</p>
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-logo">
                <i class="fas fa-hands-helping"></i>
                Volunteer Connect
            </div>
            <div class="footer-text">
                Together we make a difference. Join us in creating positive change in communities around the world.
            </div>
            <div class="footer-social">
                <a href="#"><i class="fab fa-facebook-f"></i></a>
                <a href="#"><i class="fab fa-twitter"></i></a>
                <a href="#"><i class="fab fa-instagram"></i></a>
                <a href="#"><i class="fab fa-linkedin-in"></i></a>
            </div>
            <div class="footer-copyright">
                <i class="far fa-copyright"></i> 2026 Volunteer Connect. All rights reserved.
            </div>
        </div>
    </footer>

    <script>
        // Loading Animation
        window.addEventListener('load', function() {
            setTimeout(function() {
                document.getElementById('loading').style.opacity = '0';
                setTimeout(function() {
                    document.getElementById('loading').style.display = 'none';
                }, 500);
            }, 500);
        });

        // Custom Cursor
        const cursor = document.getElementById('cursor');
        const follower = document.getElementById('cursorFollower');

        document.addEventListener('mousemove', function(e) {
            cursor.style.left = e.clientX + 'px';
            cursor.style.top = e.clientY + 'px';
            
            setTimeout(function() {
                follower.style.left = e.clientX + 'px';
                follower.style.top = e.clientY + 'px';
            }, 100);
        });

        // Hover effect on interactive elements
        const interactiveElements = document.querySelectorAll('a, button, .card, .team-member, .social-icon');
        
        interactiveElements.forEach(el => {
            el.addEventListener('mouseenter', () => {
                cursor.style.transform = 'translate(-50%, -50%) scale(1.5)';
                follower.style.transform = 'translate(-50%, -50%) scale(1.5)';
                follower.style.borderColor = '#e8aa42';
            });
            
            el.addEventListener('mouseleave', () => {
                cursor.style.transform = 'translate(-50%, -50%) scale(1)';
                follower.style.transform = 'translate(-50%, -50%) scale(1)';
                follower.style.borderColor = '#2b7d5c';
            });
        });

        // Scroll Animation
        const scrollElements = document.querySelectorAll('.card, .team-member, .section-header');

        const elementInView = (el, offset = 100) => {
            const elementTop = el.getBoundingClientRect().top;
            return (
                elementTop <= (window.innerHeight - offset)
            );
        };

        const displayScrollElement = (element) => {
            element.classList.add('revealed');
        };

        const hideScrollElement = (element) => {
            element.classList.remove('revealed');
        };

        const handleScrollAnimation = () => {
            scrollElements.forEach((el) => {
                if (elementInView(el, 100)) {
                    displayScrollElement(el);
                } else {
                    hideScrollElement(el);
                }
            });
        };

        scrollElements.forEach(el => el.classList.add('scroll-reveal'));

        window.addEventListener('scroll', () => {
            handleScrollAnimation();
        });

        // Initial check
        setTimeout(handleScrollAnimation, 100);

        // Counter Animation for Stats
        const stats = document.querySelectorAll('.stat-number');
        
        const animateValue = (element, start, end, duration) => {
            let startTimestamp = null;
            const step = (timestamp) => {
                if (!startTimestamp) startTimestamp = timestamp;
                const progress = Math.min((timestamp - startTimestamp) / duration, 1);
                const value = Math.floor(progress * (end - start) + start);
                element.textContent = value + (element.textContent.includes('+') ? '' : '');
                if (progress < 1) {
                    window.requestAnimationFrame(step);
                }
            };
            window.requestAnimationFrame(step);
        };

        // Trigger counter when stats are in view
        const observerOptions = {
            threshold: 0.5
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const statNumbers = document.querySelectorAll('.stat-number');
                    statNumbers.forEach((stat, index) => {
                        const value = index === 0 ? 10000 : index === 1 ? 500 : 50000;
                        animateValue(stat, 0, value, 2000);
                    });
                    observer.unobserve(entry.target);
                }
            });
        }, observerOptions);

        observer.observe(document.querySelector('.hero-stats'));

        // Parallax effect on hero image
        window.addEventListener('scroll', () => {
            const heroBg = document.querySelector('.hero-bg img');
            const scrolled = window.pageYOffset;
            heroBg.style.transform = `translateY(${scrolled * 0.5}px) scale(1.1)`;
        });

        // Mouse move parallax on cards
        document.querySelectorAll('.card').forEach(card => {
            card.addEventListener('mousemove', (e) => {
                const rect = card.getBoundingClientRect();
                const x = e.clientX - rect.left;
                const y = e.clientY - rect.top;
                
                const centerX = rect.width / 2;
                const centerY = rect.height / 2;
                
                const rotateX = (y - centerY) / 20;
                const rotateY = (centerX - x) / 20;
                
                card.style.transform = `perspective(1000px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) translateY(-15px) scale(1.02)`;
            });
            
            card.addEventListener('mouseleave', () => {
                card.style.transform = '';
            });
        });

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>

</html>