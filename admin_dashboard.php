<?php
session_start();
include 'includes/db.php';

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Log entry to admin_dashboard.php
error_log("Entering admin_dashboard.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    error_log("Unauthorized access attempt to admin_dashboard.php, user_id: " . ($_SESSION['user_id'] ?? 'none'));
    $_SESSION['error'] = 'Please log in as an admin to access this page.';
    header("Location: index.php");
    exit;
}

// Fetch total orders count
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders");
    $stmt->execute();
    $totalOrders = $stmt->fetchColumn();
    error_log("Fetched total orders count: $totalOrders");
} catch (PDOException $e) {
    error_log("Error fetching total orders count: " . $e->getMessage());
    $totalOrders = 0;
    $_SESSION['error'] = 'Error fetching total orders count.';
}

// Fetch total revenue
try {
    $stmt = $pdo->prepare("SELECT SUM(total_amount) FROM orders");
    $stmt->execute();
    $totalRevenue = $stmt->fetchColumn() ?? 0;
    error_log("Fetched total revenue: ৳$totalRevenue");
} catch (PDOException $e) {
    error_log("Error fetching total revenue: " . $e->getMessage());
    $totalRevenue = 0;
    $_SESSION['error'] = 'Error fetching total revenue.';
}

// Fetch confirmed orders count (status = 'delivered')
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status = 'delivered'");
    $stmt->execute();
    $confirmedOrdersCount = $stmt->fetchColumn();
    error_log("Fetched confirmed orders count (delivered) system-wide: $confirmedOrdersCount");
} catch (PDOException $e) {
    error_log("Error fetching confirmed orders count: " . $e->getMessage());
    $confirmedOrdersCount = 0;
    $_SESSION['error'] = 'Error fetching confirmed orders count.';
}

// Fetch order trends (daily count) for the last two days
try {
    $stmt = $pdo->prepare("
        SELECT DATE(created_at) as order_date, COUNT(*) as order_count 
        FROM orders 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 2 DAY) 
        GROUP BY DATE(created_at)
    ");
    $stmt->execute();
    $orderTrends = $stmt->fetchAll(PDO::FETCH_ASSOC);
    // Format dates for better readability (e.g., "06/04" instead of "2025-06-04")
    foreach ($orderTrends as &$trend) {
        $trend['order_date'] = date('m/d', strtotime($trend['order_date']));
    }
    unset($trend);
    error_log("Fetched order trends: " . json_encode($orderTrends));
} catch (PDOException $e) {
    error_log("Error fetching order trends: " . $e->getMessage());
    $orderTrends = [];
    $_SESSION['error'] = 'Error fetching order trends.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>TasteKart - Admin Dashboard</title>
    <!-- Include Chart.js library -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <!-- ✅ Font Awesome FREE CDN -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #00c4b4; /* Vibrant Teal */
            --primary-dark: #009688;
            --secondary-color: #6a1b9a; /* Deep Plum */
            --accent-color: #ff7f50; /* Soft Coral */
            --card-bg: #f5f5f0; /* Creamy Off-White */
            --shadow: rgba(0, 0, 0, 0.1);
            --text-color: #333333; /* Charcoal Gray */
            --gradient: linear-gradient(135deg, #00c4b4, #6a1b9a); /* Teal to Plum */
            --gradient-overlay: linear-gradient(135deg, rgba(0, 196, 180, 0.8), rgba(106, 27, 154, 0.8));
            --background-gradient: linear-gradient(135deg, #e6e6fa 0%, #e0f7f9 100%); /* Lavender to Mint */
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--background-gradient);
            color: var(--text-color);
            line-height: 1.6;
            overflow-x: hidden;
        }

        header {
            background: var(--gradient);
            color: #fff;
            padding: 1.5rem 3rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            animation: slideDown 0.5s ease-out;
        }

        @keyframes slideDown {
            from { transform: translateY(-100%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .logo {
            font-size: 2rem;
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-decoration: none;
            text-transform: uppercase;
            letter-spacing: 2px;
            transition: transform 0.3s ease;
        }

        .logo:hover {
            transform: scale(1.05);
        }

        nav {
            display: flex;
            align-items: center;
        }

        nav a {
            color: #fff;
            margin-left: 1.5rem;
            text-decoration: none;
            font-size: 1.1rem;
            font-weight: 500;
            padding: 0.5rem 1.2rem;
            border-radius: 25px;
            transition: all 0.3s ease;
            position: relative;
            background: rgba(255, 255, 255, 0.1);
        }

        nav a:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px) scale(1.05);
            text-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }

        .dashboard-section {
            max-width: 1400px;
            margin: 3rem auto;
            padding: 2.5rem;
            background: #fff;
            border-radius: 25px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.1);
            animation: fadeInUp 0.5s ease-out;
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dashboard-section h2 {
            text-align: center;
            font-family: 'Playfair Display', serif;
            color: var(--primary-color);
            margin-bottom: 2rem;
            font-size: 2.2rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 2px;
            text-shadow: 1px 1px 5px rgba(0, 196, 180, 0.2);
        }

        .dashboard-card {
            background: linear-gradient(135deg, var(--card-bg) 0%, #fafafa 100%);
            padding: 1.5rem;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            transition: all 0.4s ease;
            text-align: center;
            margin-bottom: 2rem;
        }

        .dashboard-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 40px rgba(0, 196, 180, 0.2);
        }

        .dashboard-card h3 {
            margin: 0 0 0.5rem;
            font-family: 'Playfair Display', serif;
            color: var(--primary-color);
            font-size: 1.4rem;
            font-weight: 700;
            text-transform: capitalize;
            text-shadow: 1px 1px 3px rgba(0, 196, 180, 0.3);
        }

        .dashboard-card p {
            margin: 0;
            font-size: 1.3rem;
            color: #444;
            font-weight: 600;
        }

        .error, .success {
            text-align: center;
            margin-bottom: 1.5rem;
            padding: 1rem;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .error {
            color: #e74c3c;
            background-color: #ffebee;
        }

        .success {
            color: #27ae60;
            background-color: #e8f5e9;
        }

        .confirmed-orders {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 1.5rem;
            text-align: center;
            padding: 1rem;
            background: var(--card-bg);
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .confirmed-orders.zero {
            color: #999;
        }

        .confirmed-orders:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0, 196, 180, 0.2);
        }

        #orderTrendsChart {
            max-width: 600px;
            margin: 0 auto;
            margin-bottom: 2rem;
        }

        footer {
            background: var(--gradient);
            color: #fff;
            padding: 3rem 2rem;
            margin-top: 3rem;
            box-shadow: 0 -4px 15px rgba(0, 0, 0, 0.1);
        }

        .footer-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 2rem;
        }

        .footer-column {
            flex: 1;
            min-width: 200px;
        }

        .footer-logo .logo {
            font-size: 2.5rem;
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            color: #fff;
            text-decoration: none;
            text-transform: uppercase;
            letter-spacing: 2px;
            transition: transform 0.3s ease;
        }

        .footer-logo .logo:hover {
            transform: scale(1.05);
            color: #e0f7f9;
        }

        .footer-logo p {
            font-size: 0.9rem;
            margin-top: 1rem;
            color: #e0e0e0;
            line-height: 1.5;
        }

        .footer-links h4 {
            font-size: 1.2rem;
            margin-bottom: 1rem;
            font-weight: 600;
            color: var(--accent-color);
        }

        .footer-links a {
            color: #fff;
            text-decoration: none;
            display: block;
            margin-bottom: 0.5rem;
            font-size: 1rem;
            transition: color 0.3s ease;
        }

        .footer-links a:hover {
            color: var(--accent-color);
        }

        .footer-social h4 {
            font-size: 1.2rem;
            margin-bottom: 1rem;
            font-weight: 600;
            color: var(--accent-color);
        }

        .social-icons {
            display: flex;
            gap: 1rem;
        }

        .social-icons .icon {
            color: #fff;
            font-size: 1.8rem;
            text-decoration: none;
            transition: all 0.3s ease;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
        }

        .social-icons .icon:hover {
            transform: scale(1.2);
            background: var(--gradient-overlay);
            color: #fff;
        }

        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            margin-top: 2rem;
            font-size: 0.9rem;
            color: #e0e0e0;
        }

        @media (max-width: 768px) {
            header {
                padding: 1rem 1.5rem;
                flex-direction: column;
                gap: 1rem;
            }

            nav a {
                margin: 0.5rem;
                padding: 0.4rem 1rem;
            }

            .dashboard-section {
                padding: 1.5rem;
                margin: 1.5rem auto;
            }

            .dashboard-card {
                margin-bottom: 1rem;
            }

            .footer-container {
                flex-direction: column;
                text-align: center;
            }

            .footer-column {
                margin-bottom: 1.5rem;
            }

            .footer-bottom {
                margin-top: 1rem;
            }

            .social-icons .icon {
                font-size: 1.6rem;
                width: 45px;
                height: 45px;
            }
        }
    </style>
</head>
<body>
    <header>
        <a href="index.php" class="logo">TasteKart</a>
        <nav>
            <a href="index.php">Home</a>
            <a href="admin_order_history.php">Order History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <section class="dashboard-section">
        <h2>Admin Dashboard</h2>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="error"><?php echo htmlspecialchars($_SESSION['error']); ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['success'])): ?>
            <div class="success"><?php echo htmlspecialchars($_SESSION['success']); ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <div class="dashboard-card">
            <h3>Total Orders</h3>
            <p><?php echo htmlspecialchars($totalOrders); ?></p>
        </div>
        <div class="dashboard-card">
            <h3>Total Revenue (৳)</h3>
            <p><?php echo htmlspecialchars(number_format($totalRevenue, 2)); ?></p>
        </div>
        <div class="dashboard-card">
            <h3>Order Trends</h3>
            <?php if (!empty($orderTrends)): ?>
                <div id="orderTrendsChart">
                    <canvas id="chart-canvas"></canvas>
                </div>
                <script>
                    const ctx = document.getElementById('chart-canvas').getContext('2d');
                    const orderTrendsData = {
                        labels: <?php echo json_encode(array_column($orderTrends, 'order_date')); ?>,
                        datasets: [{
                            label: 'Orders per Day',
                            data: <?php echo json_encode(array_column($orderTrends, 'order_count')); ?>,
                            fill: false,
                            borderColor: '#00c4b4',
                            tension: 0.1
                        }]
                    };
                    const orderTrendsChart = new Chart(ctx, {
                        type: 'line',
                        data: orderTrendsData,
                        options: {
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    title: {
                                        display: true,
                                        text: 'Number of Orders'
                                    }
                                },
                                x: {
                                    title: {
                                        display: true,
                                        text: 'Date (MM/DD)'
                                    }
                                }
                            },
                            plugins: {
                                legend: {
                                    display: true,
                                    position: 'top'
                                }
                            }
                        }
                    });
                </script>
            <?php else: ?>
                <p style="text-align: center; color: #999;">No order trends available for the last 2 days.</p>
            <?php endif; ?>
        </div>

        <div class="confirmed-orders <?php echo $confirmedOrdersCount == 0 ? 'zero' : ''; ?>">
            Total Confirmed Orders (Delivered): <?php echo htmlspecialchars($confirmedOrdersCount); ?>
            <?php if ($confirmedOrdersCount == 0 && $totalOrders > 0): ?>
                <br><span style="font-size: 0.9rem; color: #666;">(No orders delivered yet.)</span>
            <?php elseif ($confirmedOrdersCount == 0): ?>
                <br><span style="font-size: 0.9rem; color: #666;">(No orders exist or are delivered yet.)</span>
            <?php endif; ?>
        </div>
    </section>

    <footer>
        <div class="footer-container">
            <div class="footer-column footer-logo">
                <a href="index.php" class="logo">TasteKart</a>
                <p>Delivering joy, one meal at a time. TasteKart brings you the best local flavors with fast, reliable service across Bangladesh.</p>
                <p>Contact us: +880 01792920637 | tastekart@gmail.com</p>
            </div>
            <div class="footer-column footer-links">
                <h4>Quick Links</h4>
                <a href="about.php">About Us</a>
                <a href="contact.php">Contact</a>
                <a href="terms.php">Terms & Conditions</a>
                <a href="privacy.php">Privacy Policy</a>
            </div>
            <div class="footer-column footer-social">
                <h4>Follow Us</h4>
                <div class="social-icons">
                    <a href="https://www.facebook.com" target="_blank" class="icon"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://www.linkedin.com" target="_blank" class="icon"><i class="fab fa-linkedin-in"></i></a>
                    <a href="https://www.instagram.com" target="_blank" class="icon"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.youtube.com" target="_blank" class="icon"><i class="fab fa-youtube"></i></a>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <p>© 2025 TasteKart. All rights reserved. Designed inspired by Tuhinuzzaman Tuhin</p>
        </div>
    </footer>
</body>
</html>