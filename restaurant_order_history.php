<?php
session_start();
include 'includes/db.php';
include 'includes/functions.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering restaurant_order_history.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'restaurant') {
    error_log("Unauthorized access attempt to restaurant_order_history.php, user_id: " . ($_SESSION['user_id'] ?? 'none'));
    $_SESSION['error'] = 'Please log in as a restaurant to view order history.';
    header("Location: index.php");
    exit;
}

$restaurant_id = (int)$_SESSION['user_id'];

// CSRF token generation
$csrf_token = bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrf_token;

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND status = 'delivered'");
    $stmt->execute([$restaurant_id]);
    $confirmedOrdersCount = $stmt->fetchColumn();
    error_log("Fetched confirmed orders count (delivered) for restaurant ID $restaurant_id: $confirmedOrdersCount");
} catch (PDOException $e) {
    error_log("Error fetching confirmed orders count for restaurant ID $restaurant_id: " . $e->getMessage());
    $confirmedOrdersCount = 0;
    $_SESSION['error'] = 'Error fetching confirmed orders count. Please try again later.';
}

try {
    error_log("Attempting to fetch orders for restaurant_id: $restaurant_id");
    $stmt = $pdo->prepare("SELECT o.*, u.name as customer_name FROM orders o LEFT JOIN users u ON o.user_id = u.id WHERE o.restaurant_id = ? ORDER BY o.created_at DESC");
    $stmt->execute([$restaurant_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($orders)) {
        error_log("No orders found for restaurant ID $restaurant_id. Verifying data...");
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE restaurant_id = ?");
        $countStmt->execute([$restaurant_id]);
        $orderCount = $countStmt->fetchColumn();
        error_log("Verified total orders for restaurant ID $restaurant_id: $orderCount");
    } else {
        error_log("Fetched " . count($orders) . " orders for restaurant ID $restaurant_id. Sample: " . json_encode(array_slice($orders, 0, 1)));
    }
} catch (PDOException $e) {
    error_log("Error fetching orders for restaurant ID $restaurant_id: " . $e->getMessage());
    $orders = [];
    $_SESSION['error'] = 'Error fetching orders. Please ensure the database schema is applied and orders are associated with your restaurant.';
}

$orderHistoryLink = 'restaurant_order_history.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>TasteKart - Restaurant Order History</title>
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
            box-shadow: 0 4px 20px var(--shadow);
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
            background: rgba(255, 255, 255, 0.1);
        }

        nav a:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px) scale(1.05);
            text-shadow: 0 2px 5px var(--shadow);
        }

        .dashboard-section {
            max-width: 1400px;
            margin: 3rem auto;
            padding: 2.5rem;
            background: #fff;
            border-radius: 25px;
            box-shadow: 0 10px 35px var(--shadow);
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
            font-size: 2.5rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 3px;
            text-shadow: 1px 1px 5px rgba(0, 196, 180, 0.2);
        }

        .error, .success {
            text-align: center;
            margin-bottom: 1.5rem;
            padding: 1rem;
            border-radius: 15px;
            box-shadow: 0 4px 15px var(--shadow);
            font-weight: 500;
        }

        .error {
            background: #ffebee;
            color: #e74c3c;
        }

        .success {
            background: #e8f5e9;
            color: #27ae60;
        }

        .confirmed-orders {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 2rem;
            text-align: center;
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--card-bg) 0%, #fafafa 100%);
            border-radius: 20px;
            box-shadow: 0 6px 20px var(--shadow);
            transition: all 0.4s ease;
        }

        .confirmed-orders:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 196, 180, 0.2);
        }

        .confirmed-orders.zero {
            color: #999;
        }

        .confirmed-orders.zero span {
            font-size: 0.9rem;
            color: #666;
        }

        .order-table-container {
            overflow-x: auto;
            background: linear-gradient(135deg, var(--card-bg) 0%, #fafafa 100%);
            border-radius: 20px;
            box-shadow: 0 10px 30px var(--shadow);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .order-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 1rem;
        }

        .order-table th, .order-table td {
            padding: 1.2rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .order-table th {
            background: var(--gradient);
            color: #fff;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.9rem;
            letter-spacing: 1px;
        }

        .order-table tr {
            transition: all 0.4s ease;
        }

        .order-table tr:hover {
            background: #f8f9fa;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .order-table td {
            color: var(--text-color);
        }

        .order-table .status {
            text-transform: capitalize;
            font-weight: 600;
            color: var(--primary-dark);
        }

        .order-table select {
            padding: 0.5rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 0.9rem;
            background: #f9f9f9;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .order-table select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 8px rgba(0, 196, 180, 0.3);
            outline: none;
        }

        .order-table button {
            background: var(--gradient);
            color: #fff;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.4s ease;
        }

        .order-table button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 196, 180, 0.4);
        }

        footer {
            background: var(--gradient);
            color: #fff;
            padding: 3rem 2rem;
            margin-top: 3rem;
            box-shadow: 0 -4px 15px var(--shadow);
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
                font-size: 1rem;
            }

            .dashboard-section {
                padding: 1.5rem;
                margin: 1.5rem;
            }

            .dashboard-section h2 {
                font-size: 2rem;
            }

            .order-table-container {
                overflow-x: auto;
            }

            .order-table th, .order-table td {
                padding: 0.75rem;
                font-size: 0.9rem;
            }

            .order-table select, .order-table button {
                width: 100%;
                padding: 0.6rem;
                font-size: 0.9rem;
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

        @media (max-width: 480px) {
            .dashboard-section {
                margin: 1rem;
                padding: 1rem;
            }

            .dashboard-section h2 {
                font-size: 1.8rem;
            }

            .order-table th, .order-table td {
                padding: 0.5rem;
                font-size: 0.8rem;
            }

            .order-table select, .order-table button {
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <a href="index.php" class="logo">TasteKart</a>
        <nav>
            <a href="index.php">Home</a>
            <a href="restaurant_admin.php">Dashboard</a>
            <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Order History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <section class="dashboard-section" aria-label="Restaurant Order History">
        <h2>Restaurant Order History</h2>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="error"><?php echo htmlspecialchars($_SESSION['error']); ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['success'])): ?>
            <div class="success"><?php echo htmlspecialchars($_SESSION['success']); ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <div class="confirmed-orders <?php echo $confirmedOrdersCount == 0 ? 'zero' : ''; ?>">
            Total Confirmed Orders (Delivered): <?php echo htmlspecialchars($confirmedOrdersCount); ?>
            <?php if ($confirmedOrdersCount == 0 && !empty($orders)): ?>
                <br><span>(No orders delivered yet. Update an order status to 'Delivered' using the form below.)</span>
            <?php elseif ($confirmedOrdersCount == 0): ?>
                <br><span>(No orders exist or are delivered yet. Update orders below.)</span>
            <?php endif; ?>
        </div>

        <div class="order-table-container">
            <table class="order-table" aria-label="Order history table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Order Date</th>
                        <th>Location Status</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #999; padding: 2rem;">
                                No orders available for your restaurant.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                            <?php
                            $location_address = htmlspecialchars($order['delivery_address'] ?? 'No address');
                            $location_status = "Ordered from: $location_address";
                            if ($order['status'] === 'delivered') {
                                $location_status = "Delivered to: $location_address";
                            } elseif ($order['status'] === 'in transit') {
                                $location_status = "In transit to: $location_address";
                            }
                            ?>
                            <tr>
                                <td>#<?php echo htmlspecialchars($order['id']); ?></td>
                                <td><?php echo htmlspecialchars($order['customer_name'] ?? 'Unknown Customer'); ?></td>
                                <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($order['created_at']))); ?></td>
                                <td><?php echo $location_status; ?></td>
                                <td>৳<?php echo htmlspecialchars(number_format($order['total_amount'], 2)); ?></td>
                                <td class="status"><?php echo htmlspecialchars(ucfirst($order['status'] ?? 'Unknown')); ?></td>
                                <td>
                                    <form method="POST" action="update_order.php" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['id']); ?>">
                                        <select name="status" aria-label="Update order status for order <?php echo htmlspecialchars($order['id']); ?>">
                                            <option value="pending" <?php echo isset($order['status']) && $order['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="received" <?php echo isset($order['status']) && $order['status'] === 'received' ? 'selected' : ''; ?>>Received</option>
                                            <option value="preparing" <?php echo isset($order['status']) && $order['status'] === 'preparing' ? 'selected' : ''; ?>>Preparing</option>
                                            <option value="delivered" <?php echo isset($order['status']) && $order['status'] === 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                                            <option value="cancelled" <?php echo isset($order['status']) && $order['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                            <option value="validating" <?php echo isset($order['status']) && $order['status'] === 'validating' ? 'selected' : ''; ?>>Validating</option>
                                        </select>
                                        <button type="submit" name="update_status" aria-label="Update status for order <?php echo htmlspecialchars($order['id']); ?>">Update</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <footer>
        <div class="footer-container">
            <div class="footer-column footer-logo">
                <a href="index.php" class="logo">TasteKart</a>
                <p>Delivering joy, one meal at a time. TasteKart brings you the best local flavors with fast, reliable service across Bangladesh.</p>
                <p>Contact us: +880 01792920637 | support@tastekart.com</p>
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
            <p>© 2025 TasteKart. All rights reserved. Designed inspired by Tuhinuzzaman Tuhin and YourName</p>
        </div>
    </footer>
</body>
</html>