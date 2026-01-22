<?php
session_start();
include 'includes/db.php';

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering order_confirmation.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", order_id: " . ($_GET['order_id'] ?? 'none'));

// Check if user is logged in and order ID is provided
if (!isset($_SESSION['user_id']) || !isset($_GET['order_id'])) {
    error_log("Unauthorized access or missing order_id in order_confirmation.php");
    $_SESSION['error'] = 'Please log in and select an order.';
    header("Location: index.php");
    exit;
}

$order_id = (int)$_GET['order_id'];
$user_id = (int)$_SESSION['user_id'];

// Fetch order details
try {
    $stmt = $pdo->prepare("SELECT o.*, u.name as restaurant_name FROM orders o JOIN users u ON o.restaurant_id = u.id WHERE o.id = ? AND o.user_id = ?");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        error_log("Order ID $order_id not found or not authorized for user ID $user_id");
        $_SESSION['error'] = 'Order not found or you are not authorized to view it.';
        header("Location: order_history.php");
        exit;
    }
} catch (PDOException $e) {
    error_log("Database error fetching order details for order ID $order_id: " . $e->getMessage());
    $_SESSION['error'] = 'Error fetching order details. Please try again later.';
    header("Location: order_history.php");
    exit;
}

// Fetch order items
try {
    $stmt = $pdo->prepare("SELECT oi.*, mi.name as item_name FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
    $stmt->execute([$order_id]);
    $order_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Database error fetching order items for order ID $order_id: " . $e->getMessage());
    $_SESSION['error'] = 'Error fetching order items. Please try again later.';
    header("Location: order_history.php");
    exit;
}

// Fetch coordinates from delivery_locations
try {
    $stmt = $pdo->prepare("SELECT latitude, longitude FROM delivery_locations WHERE order_id = ?");
    $stmt->execute([$order_id]);
    $coords = $stmt->fetch(PDO::FETCH_ASSOC);
    error_log("Step 9: Fetched coordinates for order ID $order_id: " . json_encode($coords));
} catch (PDOException $e) {
    error_log("Database error fetching coordinates for order ID $order_id: " . $e->getMessage());
    $coords = null;
}

// Fallback to session coordinates if database is missing them
if (!$coords || $coords['latitude'] == 0 || $coords['longitude'] == 0) {
    $coords = [
        'latitude' => $_SESSION['latitude'] ?? 0,
        'longitude' => $_SESSION['longitude'] ?? 0
    ];
    error_log("Step 10: Using session coordinates for order ID $order_id: lat $coords[latitude], lon $coords[longitude]");
}

// Derive location status based on order status
$location_address = $_SESSION['location_address'] ?? htmlspecialchars($order['delivery_address']);
$location_status = "Ordered from: $location_address";
if ($order['status'] === 'delivered') {
    $location_status = "Delivered to: $location_address";
} elseif ($order['status'] === 'in transit') {
    $location_status = "In transit to: $location_address";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Order confirmation for your TasteKart purchase." />
    <meta name="keywords" content="TasteKart, order confirmation, food delivery, Bangladesh" />
    <meta name="author" content="TasteKart Team" />
    <title>TasteKart - Order Confirmation</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #00c4b4;
            --primary-dark: #009688;
            --secondary-color: #6a1b9a;
            --accent-color: #ff7f50;
            --card-bg: #f5f5f0;
            --shadow: rgba(0, 0, 0, 0.1);
            --text-color: #333333;
            --gradient: linear-gradient(135deg, #00c4b4, #6a1b9a);
            --gradient-overlay: linear-gradient(135deg, rgba(0, 196, 180, 0.8), rgba(106, 27, 154, 0.8));
            --background-gradient: linear-gradient(135deg, #e6e6fa 0%, #e0f7f9 100%);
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
            cursor: pointer;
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
            background: rgba(255, 255, 255, 0.1);
            display: inline-block;
            text-align: center;
            cursor: pointer;
        }
        nav a:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px) scale(1.05);
            text-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }
        .confirmation-container {
            max-width: 800px;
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
        .confirmation-card {
            background: var(--card-bg);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 15px var(--shadow);
        }
        .confirmation-card h2 {
            text-align: center;
            font-family: 'Playfair Display', serif;
            color: var(--primary-color);
            margin-bottom: 1.5rem;
            font-size: 2.5rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 3px;
            text-shadow: 1px 1px 5px rgba(0, 196, 180, 0.2);
        }
        .confirmation-card h3 {
            font-size: 1.5rem;
            color: var(--text-color);
            margin-bottom: 1rem;
        }
        .error, .success {
            text-align: center;
            margin-bottom: 1rem;
            padding: 0.5rem;
            border-radius: 4px;
            animation: fadeIn 0.5s ease-out;
        }
        .error {
            color: #e74c3c;
            background-color: #fff4f4;
        }
        .success {
            color: #27ae60;
            background-color: #e8f5e9;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        .order-details, .order-items {
            margin-top: 1.5rem;
        }
        .order-details p, .order-items p {
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
        }
        .order-items ul {
            list-style: none;
            padding: 0;
        }
        .order-items li {
            padding: 0.5rem 0;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
        }
        .order-items li:last-child {
            border-bottom: none;
        }
        .order-actions {
            margin-top: 2rem;
            text-align: center;
            display: flex;
            justify-content: center;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .order-actions a {
            background: var(--gradient);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            letter-spacing: 1.5px;
            transition: all 0.4s ease;
            display: inline-block;
            text-align: center;
            cursor: pointer;
            width: auto;
            min-width: 150px;
            text-decoration: none;
        }
        .order-actions a:hover {
            transform: scale(1.05);
            box-shadow: 0 6px 20px rgba(0, 196, 180, 0.4);
        }
        .order-actions a:disabled,
        .order-actions a[disabled] {
            background: #ccc;
            cursor: not-allowed;
            opacity: 0.6;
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
            .confirmation-container {
                padding: 1.5rem;
            }
            .confirmation-card {
                padding: 1rem;
            }
            .order-actions a {
                display: inline-block;
                margin: 0.5rem;
                padding: 0.6rem 1.2rem;
                min-width: 120px;
            }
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
            <a href="order_history.php">Order History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <div class="confirmation-container">
        <div class="confirmation-card">
            <h2>Order Confirmed!</h2>
            <?php if (isset($_SESSION['success'])): ?>
                <div class="success"><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error"><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
            <?php endif; ?>
            <h3>Order #<?php echo htmlspecialchars($order['id']); ?> from <?php echo htmlspecialchars($order['restaurant_name']); ?></h3>
            <div class="order-details">
                <p>Total Amount: BDT <?php echo number_format($order['total_amount'], 2); ?></p>
                <p>Delivery Address: <?php echo htmlspecialchars($order['delivery_address']); ?></p>
                <p>Estimated Delivery: <?php echo htmlspecialchars($order['estimated_delivery']); ?></p>
                <p>Status: <?php echo htmlspecialchars($order['status']); ?></p>
                <p>Location Status: <?php echo htmlspecialchars($location_status); ?></p>
                <?php if ($coords['latitude'] != 0 && $coords['longitude'] != 0): ?>
                    <p>Coordinates: Latitude <?php echo htmlspecialchars($coords['latitude']); ?>, Longitude <?php echo htmlspecialchars($coords['longitude']); ?></p>
                <?php else: ?>
                    <p>Coordinates: Not available (Please update your location during checkout for future orders)</p>
                <?php endif; ?>
            </div>
            <div class="order-items">
                <h3>Order Items</h3>
                <ul>
                    <?php foreach ($order_items as $item): ?>
                        <li>
                            <span><?php echo htmlspecialchars($item['item_name']); ?> (x<?php echo $item['quantity']; ?>)</span>
                            <span>BDT <?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="order-actions">
                <a href="order_history.php" target="_self">View Order History</a>
                <a href="review.php?order_id=<?php echo htmlspecialchars($order['id']); ?>" target="_self">Write a Review</a>
                <a href="download_file.php?order_id=<?php echo htmlspecialchars($order['id']); ?>&type=pdf" target="_self" onclick="return confirmDownload(this, 'PDF receipt')">Download Receipt</a>
            </div>
        </div>
    </div>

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

    <script>
        function confirmDownload(link, type) {
            if (confirm(`Are you sure you want to download the ${type}?`)) {
                return true;
            }
            return false;
        }
    </script>
</body>
</html>