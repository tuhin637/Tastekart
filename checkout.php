<?php
session_start();
include 'includes/db.php';

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Log session ID
error_log("Checkout.php session ID: " . session_id() . " at " . date('Y-m-d H:i:s'));

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    error_log("User not logged in, redirecting to login.php");
    $_SESSION['error'] = 'Please log in to proceed to checkout.';
    header("Location: login.php");
    exit;
}

// Sync cart from POST if present
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_items'])) {
    $cart = json_decode($_POST['cart_items'], true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $_SESSION['cart'] = $cart;
        error_log("Cart synced to session from POST in checkout.php: " . json_encode($_SESSION['cart']));
    } else {
        error_log("Failed to decode cart items in checkout.php: " . json_last_error_msg());
    }
}

// Check if cart exists and is not empty
if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    error_log("Cart is empty or not set in checkout.php: " . json_encode($_SESSION['cart']));
    $_SESSION['error'] = 'Your cart is empty. Please add items to proceed.';
    header("Location: index.php");
    exit;
}

// Fetch cart items for display
$cart = $_SESSION['cart'];
try {
    foreach ($cart as &$item) {
        $stmt = $pdo->prepare("SELECT name, image FROM menu_items WHERE id = ?");
        $stmt->execute([$item['id']]);
        $menu_item = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($menu_item) {
            $item['name'] = $menu_item['name'];
            $item['image'] = $menu_item['image'];
        }
    }
} catch (PDOException $e) {
    error_log("Database error fetching cart items in checkout.php: " . $e->getMessage());
    $_SESSION['error'] = 'Error fetching cart items. Please try again.';
    header("Location: index.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delivery_address'])) {
    $delivery_address = trim($_POST['delivery_address'] ?? '');
    $coupon_code = trim($_POST['coupon_code'] ?? '');
    $latitude = trim($_POST['latitude'] ?? '');
    $longitude = trim($_POST['longitude'] ?? '');

    error_log("Form submission: delivery_address=$delivery_address, latitude=$latitude, longitude=$longitude");

    if (empty($delivery_address)) {
        $error = 'Please enter a delivery address.';
        error_log("Validation failed: Empty delivery address");
    } elseif (!is_numeric($latitude) || !is_numeric($longitude) || $latitude == 0 || $longitude == 0) {
        $error = 'Please provide valid location coordinates.';
        error_log("Validation failed: Invalid or zero coordinates - lat $latitude, lon $longitude");
    } else {
        // Calculate total amount from cart
        $total_amount = array_sum(array_map(function($item) {
            return $item['price'] * $item['qty'];
        }, $cart));

        // Apply coupon if provided
        $discount_percentage = 0;
        if ($coupon_code) {
            try {
                $stmt = $pdo->prepare("SELECT discount, min_order_value FROM coupons WHERE code = ? AND expiry_date >= CURDATE() AND min_order_value <= ?");
                $stmt->execute([$coupon_code, $total_amount]);
                $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($coupon && $total_amount >= $coupon['min_order_value']) {
                    $discount_percentage = $coupon['discount'];
                    $_SESSION['discount_percentage'] = $discount_percentage;
                    $_SESSION['promo_code'] = $coupon_code;
                    $success = 'Coupon applied successfully!';
                    error_log("Coupon $coupon_code applied with discount " . $discount_percentage . "% for total $total_amount");
                } else {
                    $error = 'Invalid or expired coupon code.';
                    error_log("Invalid or expired coupon: $coupon_code");
                }
            } catch (PDOException $e) {
                error_log("Coupon query error: " . $e->getMessage());
                $error = 'Error applying coupon. Please try again.';
            }
        }

        if (!$error) {
            // Store delivery address and coordinates in session
            $_SESSION['delivery_address'] = $delivery_address;
            $_SESSION['latitude'] = $latitude;
            $_SESSION['longitude'] = $longitude;

            // Log session data before redirect
            error_log("Checkout completed. Session data before redirect to payment.php: " . json_encode([
                'cart' => $_SESSION['cart'],
                'delivery_address' => $_SESSION['delivery_address'],
                'latitude' => $_SESSION['latitude'],
                'longitude' => $_SESSION['longitude'],
                'discount_percentage' => $_SESSION['discount_percentage'] ?? 0,
                'promo_code' => $_SESSION['promo_code'] ?? ''
            ], JSON_PRETTY_PRINT));

            // Force session save
            session_write_close();

            // Redirect to payment.php
            header("Location: payment.php");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Complete your order checkout on TasteKart. Enter delivery details and apply coupons." />
    <meta name="keywords" content="TasteKart, checkout, food delivery, Bangladesh" />
    <meta name="author" content="TasteKart Team" />
    <title>TasteKart - Checkout</title>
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
            text-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }

        .checkout-section {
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

        .checkout-section h2 {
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

        .cart-items {
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: var(--card-bg);
            border-radius: 15px;
            box-shadow: 0 5px 15px var(--shadow);
        }

        .cart-items h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.8rem;
            color: var(--primary-color);
            margin-bottom: 1rem;
        }

        .cart-items ul {
            list-style: none;
            padding: 0;
        }

        .cart-items li {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.8rem 0;
            border-bottom: 1px solid #eee;
        }

        .cart-items img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
        }

        .cart-items span {
            flex: 1;
        }

        .cart-items p {
            font-weight: 600;
            color: var(--primary-color);
            margin-top: 1rem;
            text-align: right;
        }

        .checkout-section form {
            background: var(--card-bg);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 15px var(--shadow);
        }

        .checkout-section label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--text-color);
        }

        .checkout-section input {
            width: 100%;
            padding: 0.75rem;
            margin-bottom: 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .checkout-section input:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 5px rgba(0, 196, 180, 0.3);
        }

        .checkout-section button {
            width: 100%;
            background: var(--gradient);
            color: white;
            border: none;
            padding: 1rem 2.5rem;
            border-radius: 30px;
            font-weight: 600;
            letter-spacing: 1.5px;
            cursor: pointer;
            transition: all 0.4s ease;
        }

        .checkout-section button:hover {
            transform: scale(1.05);
            box-shadow: 0 6px 20px rgba(0, 196, 180, 0.4);
        }

        .error, .success {
            color: #e74c3c;
            background-color: #fff4f4;
            padding: 0.5rem;
            border-radius: 4px;
            text-align: center;
            margin-bottom: 1rem;
            animation: fadeIn 0.5s ease-out;
        }

        .success {
            color: #2ecc71;
            background-color: #e8f5e9;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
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

            .checkout-section {
                padding: 1.5rem;
                margin: 1.5rem;
            }

            .checkout-section input {
                padding: 0.6rem;
            }

            .checkout-section button {
                padding: 0.75rem;
            }

            .cart-items li {
                flex-direction: column;
                text-align: center;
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
            <a href="order_history.php">Order History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <section class="checkout-section">
        <h2>Checkout</h2>
        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <div class="cart-items">
            <h3>Your Cart</h3>
            <ul>
                <?php foreach ($cart as $item): ?>
                    <li>
                        <img src="<?php echo htmlspecialchars($item['image'] ?? 'https://via.placeholder.com/50'); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                        <span><?php echo htmlspecialchars($item['name']); ?> (x<?php echo $item['qty']; ?>)</span>
                        <span>BDT <?php echo number_format($item['price'] * $item['qty'], 2); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>Total: BDT <?php echo number_format(array_sum(array_map(function($item) { return $item['price'] * $item['qty']; }, $cart)), 2); ?></p>
        </div>
        <form method="POST" action="checkout.php">
            <label for="delivery_address">Delivery Address</label>
            <input type="text" id="delivery_address" name="delivery_address" required value="<?php echo isset($_SESSION['delivery_address']) ? htmlspecialchars($_SESSION['delivery_address']) : ''; ?>">
            <input type="hidden" id="latitude" name="latitude" value="<?php echo isset($_SESSION['latitude']) ? htmlspecialchars($_SESSION['latitude']) : 0; ?>">
            <input type="hidden" id="longitude" name="longitude" value="<?php echo isset($_SESSION['longitude']) ? htmlspecialchars($_SESSION['longitude']) : 0; ?>">
            <label for="coupon_code">Coupon Code (Optional)</label>
            <input type="text" id="coupon_code" name="coupon_code" value="<?php echo isset($_SESSION['promo_code']) ? htmlspecialchars($_SESSION['promo_code']) : ''; ?>">
            <button type="submit" id="proceed-payment-btn">Proceed to Payment</button>
        </form>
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

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const deliveryAddress = document.getElementById('delivery_address');
            const latitudeInput = document.getElementById('latitude');
            const longitudeInput = document.getElementById('longitude');
            const proceedButton = document.getElementById('proceed-payment-btn');

            if (!deliveryAddress || !latitudeInput || !longitudeInput || !proceedButton) {
                console.error('One or more DOM elements not found:', {
                    deliveryAddress, latitudeInput, longitudeInput, proceedButton
                });
                return;
            }

            // Function to get location and update hidden inputs
            function getLocation() {
                if (!navigator.geolocation) {
                    alert('Geolocation is not supported by your browser.');
                    return;
                }

                proceedButton.disabled = true;
                proceedButton.textContent = 'Locating...';

                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        const lat = position.coords.latitude;
                        const lon = position.coords.longitude;

                        fetch('set_location.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `lat=${lat}&lon=${lon}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                latitudeInput.value = lat;
                                longitudeInput.value = lon;
                                proceedButton.disabled = false;
                                proceedButton.textContent = 'Proceed to Payment';
                                alert('Location updated: ' + data.address);
                            } else {
                                alert(data.message || 'Failed to update location.');
                                proceedButton.disabled = false;
                                proceedButton.textContent = 'Proceed to Payment';
                            }
                        })
                        .catch(error => {
                            console.error('Error fetching location:', error);
                            alert('Error updating location. Please try again or enter manually.');
                            proceedButton.disabled = false;
                            proceedButton.textContent = 'Proceed to Payment';
                        });
                    },
                    function(error) {
                        alert('Unable to retrieve your location: ' + error.message);
                        proceedButton.disabled = false;
                        proceedButton.textContent = 'Proceed to Payment';
                    }
                );
            }

            // Check coordinates and prompt for location if needed
            if (latitudeInput.value == 0 || longitudeInput.value == 0) {
                if (confirm('Location coordinates are not set. Would you like to use your current location?')) {
                    getLocation();
                }
            }

            // Validate form before submission
            proceedButton.addEventListener('click', function(event) {
                if (!deliveryAddress.value.trim()) {
                    event.preventDefault();
                    alert('Please enter a delivery address.');
                    error_log('Form submission prevented: Empty delivery address');
                } else if (latitudeInput.value == 0 || longitudeInput.value == 0) {
                    event.preventDefault();
                    alert('Please update your location to proceed.');
                    error_log('Form submission prevented: Invalid coordinates');
                }
            });
        });
    </script>
</body>
</html>