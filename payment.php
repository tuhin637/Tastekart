<?php
session_start();
include 'includes/db.php';

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Log entry to payment.php
error_log("Step 1: Entering payment.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id());

// Log session data
error_log("Step 2: Session data in payment.php: " . json_encode($_SESSION, JSON_PRETTY_PRINT));

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    error_log("Step 3: User not logged in, redirecting to login.php");
    $_SESSION['error'] = 'Please log in to continue with payment.';
    session_write_close();
    header("Location: login.php");
    exit;
}

// Set time zone to Asia/Dhaka (UTC+6)
date_default_timezone_set('Asia/Dhaka');
error_log("Step 4: Time zone set to Asia/Dhaka");

// Check if cart exists and is not empty
if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    error_log("Step 5: Cart is empty or not set in payment.php: " . json_encode($_SESSION['cart']));
    $_SESSION['error'] = 'Your cart is empty. Please add items to proceed.';
    session_write_close();
    header("Location: index.php");
    exit;
}
error_log("Step 6: Cart exists and is not empty");

// Check if delivery address exists
if (!isset($_SESSION['delivery_address']) || empty($_SESSION['delivery_address'])) {
    error_log("Step 7: Delivery address missing in payment.php");
    $_SESSION['error'] = 'Delivery address is missing. Please go back to checkout.';
    header("Location: checkout.php");
    exit;
}
error_log("Step 8: Delivery address check completed");

// Ensure coordinates are set, prompt if missing
if (!isset($_SESSION['latitude']) || !isset($_SESSION['longitude']) || $_SESSION['latitude'] == 0 || $_SESSION['longitude'] == 0) {
    error_log("Step 8a: Coordinates missing or zero, redirecting to checkout for update");
    $_SESSION['error'] = 'Please provide your location coordinates to proceed.';
    header("Location: checkout.php");
    exit;
}
error_log("Step 8b: Coordinates check completed: Latitude " . ($_SESSION['latitude'] ?? 'null') . ", Longitude " . ($_SESSION['longitude'] ?? 'null'));

// Calculate total amount
$cart = $_SESSION['cart'];
$total_amount = array_sum(array_map(function($item) {
    return $item['price'] * $item['qty'];
}, $cart));

// Apply discount if applicable
$discount_percentage = isset($_SESSION['discount_percentage']) ? $_SESSION['discount_percentage'] : 0;
$discount_amount = $total_amount * ($discount_percentage / 100);
$final_amount = $total_amount - $discount_amount;
error_log("Step 9: Calculated total: $total_amount, discount: $discount_amount, final: $final_amount");

// Get restaurant_id from cart (assuming all items are from the same restaurant)
$restaurant_id = $cart[0]['restaurant_id'] ?? 0;

// Validate restaurant_id
try {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'restaurant'");
    $stmt->execute([$restaurant_id]);
    if (!$stmt->fetch()) {
        error_log("Step 10: Invalid restaurant ID: $restaurant_id in payment.php");
        $_SESSION['error'] = 'Invalid restaurant selected.';
        header("Location: checkout.php");
        exit;
    }
} catch (PDOException $e) {
    error_log("Step 11: Database error validating restaurant ID in payment.php: " . $e->getMessage());
    $_SESSION['error'] = 'Error processing payment. Please try again.';
    header("Location: checkout.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_method']) && isset($_POST['phone_number']) && isset($_POST['otp_code'])) {
    error_log("Step 12: Processing POST request for payment at " . date('Y-m-d H:i:s') . " with session ID: " . session_id());
    $payment_method = trim($_POST['payment_method'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $otp_code = trim($_POST['otp_code'] ?? '');
    $delivery_address = $_SESSION['delivery_address'];
    $latitude = $_SESSION['latitude'] ?? 0;
    $longitude = $_SESSION['longitude'] ?? 0;

    $valid_payment_methods = ['bkash', 'nagad', 'rocket'];
    if (!in_array($payment_method, $valid_payment_methods)) {
        $error = 'Invalid payment method selected.';
        error_log("Step 13: Invalid payment method: $payment_method");
    } elseif (empty($phone_number) || !preg_match('/^\+?1?\d{10,15}$/', $phone_number)) {
        $error = 'Please enter a valid phone number (e.g., +8801234567890).';
        error_log("Step 14: Invalid phone number: $phone_number");
    } elseif (empty($otp_code)) {
        $error = 'Please enter the OTP code received.';
        error_log("Step 15: Missing OTP code");
    } elseif (empty($delivery_address)) {
        $error = 'Delivery address is missing.';
        error_log("Step 16: Missing delivery address");
    } elseif (!$restaurant_id) {
        $error = 'Restaurant information is missing from the cart.';
        error_log("Step 17: Missing restaurant ID");
    } else {
        // Check OTP validity
        error_log("Step 18: Checking OTP - Submitted: $otp_code, Session OTP: " . ($_SESSION['otp_code'] ?? 'null') . ", Session ID: " . session_id() . ", Session Data: " . json_encode($_SESSION));
        if (!isset($_SESSION['otp_code']) || !isset($_SESSION['otp_timestamp']) || !isset($_SESSION['otp_expires'])) {
            $error = 'No valid OTP available. Please request a new one.';
            error_log("Step 18a: OTP session data missing or invalid");
        } elseif (time() - $_SESSION['otp_timestamp'] > $_SESSION['otp_expires']) {
            $error = 'OTP has expired. Please request a new one.';
            error_log("Step 18b: OTP expired at " . date('Y-m-d H:i:s'));
            unset($_SESSION['otp_code'], $_SESSION['otp_timestamp'], $_SESSION['otp_expires']);
        } elseif (trim($otp_code) !== trim($_SESSION['otp_code'])) {
            $error = 'Invalid OTP code. Submitted: ' . trim($otp_code) . ', Expected: ' . trim($_SESSION['otp_code']);
            error_log("Step 18c: OTP mismatch - Submitted: $otp_code, Expected: " . ($_SESSION['otp_code'] ?? 'null') . ", Session ID: " . session_id());
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO orders (user_id, restaurant_id, total_amount, status, delivery_address, created_at, estimated_delivery) VALUES (?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 1 HOUR))");
                $stmt->execute([$_SESSION['user_id'], $restaurant_id, $final_amount, 'validating', $delivery_address]);
                $order_id = $pdo->lastInsertId();
                error_log("Step 19: Order created with ID $order_id for user ID {$_SESSION['user_id']}");

                foreach ($cart as $item) {
                    $stmt = $pdo->prepare("INSERT INTO order_items (order_id, menu_item_id, quantity, price) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$order_id, $item['id'], $item['qty'], $item['price']]);
                }
                error_log("Step 20: Order items inserted for order ID $order_id");

                $stmt = $pdo->prepare("INSERT INTO payment_transactions (order_id, payment_method, phone_number, otp_code, amount) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$order_id, $payment_method, $phone_number, $otp_code, $final_amount]);
                error_log("Step 21: Payment transaction recorded for order ID $order_id");

                $stmt = $pdo->prepare("INSERT INTO delivery_locations (order_id, latitude, longitude) VALUES (?, ?, ?)");
                $stmt->execute([$order_id, $latitude, $longitude]);
                error_log("Step 22: Coordinates saved for order ID $order_id: Latitude $latitude, Longitude $longitude");

                $pdo->commit();

                // Clear session data
                unset($_SESSION['cart'], $_SESSION['promo_code'], $_SESSION['discount_percentage'], $_SESSION['delivery_address'], $_SESSION['latitude'], $_SESSION['longitude'], $_SESSION['otp_code'], $_SESSION['otp_timestamp'], $_SESSION['otp_expires']);
                $success = 'Payment successful! Order confirmed.';
                error_log("Step 23: Payment processed successfully, redirecting to order_confirmation.php?order_id=$order_id");
                session_write_close();
                header("Location: order_confirmation.php?order_id=$order_id");
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'Error processing payment: ' . $e->getMessage();
                error_log("Step 24: Database error processing order in payment.php: " . $e->getMessage());
            }
        }
    }
}
error_log("Step 25: Preparing to render payment page");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Complete your payment on TasteKart with secure OTP verification." />
    <meta name="keywords" content="TasteKart, payment, food delivery, Bangladesh" />
    <meta name="author" content="TasteKart Team" />
    <title>Payment - TasteKart</title>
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
        .container {
            max-width: 600px;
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
        .payment-section {
            background: var(--card-bg);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 15px var(--shadow);
        }
        .payment-section h2 {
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
        .order-summary {
            margin: 1rem 0;
            background: #fff;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 4px 15px var(--shadow);
        }
        .order-summary div {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #ddd;
        }
        .order-summary div span {
            color: var(--text-color);
        }
        .order-summary .total {
            font-weight: 700;
            color: var(--primary-color);
        }
        .payment-form {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .payment-form select, .payment-form input {
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }
        .payment-form select:focus, .payment-form input:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 5px rgba(0, 196, 180, 0.3);
        }
        .payment-form button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 0.75rem;
            border-radius: 25px;
            font-weight: 600;
            letter-spacing: 1.5px;
            cursor: pointer;
            transition: all 0.4s ease;
        }
        .payment-form button:hover {
            transform: scale(1.05);
            box-shadow: 0 6px 20px rgba(0, 196, 180, 0.4);
        }
        .payment-form button:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        #send-otp-btn {
            background: var(--primary-dark);
        }
        #send-otp-btn:hover {
            background: #00796b;
        }
        #otp-section {
            display: none;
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
            .container {
                padding: 1.5rem;
            }
            .payment-section {
                padding: 1rem;
            }
            .payment-form select, .payment-form input {
                padding: 0.6rem;
            }
            .payment-form button {
                padding: 0.6rem;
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
<?php error_log("Step 26: Starting HTML rendering"); ?>
<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Home</a>
        <a href="order_history.php">Order History</a>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<div class="container">
    <div class="payment-section">
        <?php error_log("Step 27: Rendering payment section"); ?>
        <h2>Complete Your Payment</h2>
        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php error_log("Step 28: Calculating totals for display"); ?>
        <div class="order-summary">
            <div><span>Subtotal</span><span>৳<?php echo number_format($total_amount, 2); ?></span></div>
            <?php if ($discount_amount > 0): ?>
                <div><span>Discount (<?php echo $discount_percentage; ?>%)</span><span>-৳<?php echo number_format($discount_amount, 2); ?></span></div>
            <?php endif; ?>
            <div class="total"><span>Total</span><span>৳<?php echo number_format($final_amount, 2); ?></span></div>
        </div>
        <?php error_log("Step 29: Rendering payment form"); ?>
        <form class="payment-form" method="POST" action="payment.php">
            <select name="payment_method" id="payment-method" required>
                <option value="">Select Payment Method</option>
                <option value="bkash">bKash</option>
                <option value="nagad">Nagad</option>
                <option value="rocket">Rocket</option>
            </select>
            <input type="tel" name="phone_number" id="phone-number" placeholder="Enter Phone Number (e.g., +8801234567890)" required pattern="\+?1?\d{10,15}" title="Please enter a valid phone number (e.g., +8801234567890)">
            <button type="button" id="send-otp-btn">Send OTP</button>
            <div id="otp-section">
                <input type="text" name="otp_code" id="otp-code" placeholder="Enter OTP Code (4 digits)" maxlength="4" required pattern="\d{4}" title="Please enter a 4-digit OTP">
                <button type="submit" id="pay-now-btn" disabled>Pay Now</button>
            </div>
        </form>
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
    </footer>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const sendOtpBtn = document.getElementById('send-otp-btn');
    const otpSection = document.getElementById('otp-section');
    const payNowBtn = document.getElementById('pay-now-btn');
    const phoneNumber = document.getElementById('phone-number');
    const paymentMethod = document.getElementById('payment-method');
    const otpCode = document.getElementById('otp-code');

    if (!sendOtpBtn || !otpSection || !payNowBtn || !phoneNumber || !paymentMethod || !otpCode) {
        console.error('One or more DOM elements not found:', {
            sendOtpBtn, otpSection, payNowBtn, phoneNumber, paymentMethod, otpCode
        });
        return;
    }

    sendOtpBtn.addEventListener('click', function() {
        console.log('Send OTP button clicked at ' + new Date().toISOString());

        const phoneRegex = /^\+?1?\d{10,15}$/;
        if (!phoneNumber.value || !phoneRegex.test(phoneNumber.value)) {
            alert('Please enter a valid phone number (e.g., +8801234567890).');
            return;
        }
        if (!paymentMethod.value) {
            alert('Please select a payment method.');
            return;
        }

        sendOtpBtn.disabled = true;
        sendOtpBtn.textContent = 'Sending...';

        fetch('send_otp.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `phone_number=${encodeURIComponent(phoneNumber.value)}&payment_method=${encodeURIComponent(paymentMethod.value)}`
        })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! Status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Response from send_otp.php:', data);
            if (data.success) {
                alert('OTP sent to your phone number. Please enter the OTP code: ' + data.otp);
                otpSection.style.display = 'block';
                payNowBtn.disabled = true;
                setTimeout(() => {
                    sendOtpBtn.disabled = false;
                    sendOtpBtn.textContent = 'Resend OTP';
                }, 30000);
            } else {
                alert(data.message || 'Failed to send OTP. Please try again.');
                sendOtpBtn.disabled = false;
                sendOtpBtn.textContent = 'Send OTP';
            }
        })
        .catch(error => {
            console.error('Error sending OTP:', error);
            alert('An error occurred while sending OTP. Please check the console for details or try again.');
            sendOtpBtn.disabled = false;
            sendOtpBtn.textContent = 'Send OTP';
        });
    });

    otpCode.addEventListener('input', function() {
        console.log('OTP input changed at ' + new Date().toISOString() + ' to: ' + this.value);
        payNowBtn.disabled = this.value.trim().length < 4 || !/^\d{4}$/.test(this.value);
    });
});
</script>
<?php error_log("Step 30: HTML rendering completed"); ?>
</body>
</html>