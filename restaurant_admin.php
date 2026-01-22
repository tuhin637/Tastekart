<?php
session_start();
include 'includes/db.php';
include 'includes/functions.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering restaurant_admin.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'restaurant') {
    error_log("Unauthorized access attempt to restaurant_admin.php, user_id: " . ($_SESSION['user_id'] ?? 'none'));
    header("Location: index.php");
    exit;
}

$restaurant_id = (int)$_SESSION['user_id'];

// Generate CSRF token only if it doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrf_token;
} else {
    $csrf_token = $_SESSION['csrf_token'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        error_log("CSRF validation failed for restaurant ID $restaurant_id");
        $_SESSION['error'] = 'Invalid CSRF token.';
        header("Location: restaurant_admin.php");
        exit;
    }

    // Regenerate CSRF token after successful validation to prevent reuse
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrf_token;

    if (isset($_POST['add_item'])) {
        $name = sanitize(trim($_POST['name']));
        $category = sanitize(trim($_POST['category']));
        $price = (float)$_POST['price'];
        $prep_time = (int)$_POST['prep_time'];
        $image = sanitize(trim($_POST['image']) ?: 'https://via.placeholder.com/800x400?text=Image+Not+Found');

        if (empty($name) || empty($category) || $price <= 0 || $prep_time <= 0) {
            $_SESSION['error'] = 'Please fill all required fields with valid values.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO menu_items (restaurant_id, name, category, price, prep_time, image, availability) VALUES (?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$restaurant_id, $name, $category, $price, $prep_time, $image]);
                error_log("Menu item '$name' added by restaurant ID $restaurant_id");
                $_SESSION['success'] = 'Menu item added successfully.';
            } catch (PDOException $e) {
                error_log("Error adding menu item: " . $e->getMessage());
                $_SESSION['error'] = 'Error adding menu item: ' . htmlspecialchars($e->getMessage());
            }
        }
    } elseif (isset($_POST['update_item'])) {
        $id = (int)$_POST['id'];
        $name = sanitize(trim($_POST['name']));
        $category = sanitize(trim($_POST['category']));
        $price = (float)$_POST['price'];
        $prep_time = (int)$_POST['prep_time'];
        $image = sanitize(trim($_POST['image']) ?: 'https://via.placeholder.com/800x400?text=Image+Not+Found');

        if (empty($name) || empty($category) || $price <= 0 || $prep_time <= 0) {
            $_SESSION['error'] = 'Please fill all required fields with valid values.';
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE menu_items SET name = ?, category = ?, price = ?, prep_time = ?, image = ? WHERE id = ? AND restaurant_id = ?");
                $stmt->execute([$name, $category, $price, $prep_time, $image, $id, $restaurant_id]);
                error_log("Menu item ID $id updated by restaurant ID $restaurant_id");
                $_SESSION['success'] = 'Menu item updated successfully.';
            } catch (PDOException $e) {
                error_log("Error updating menu item ID $id: " . $e->getMessage());
                $_SESSION['error'] = 'Error updating menu item: ' . htmlspecialchars($e->getMessage());
            }
        }
    } elseif (isset($_POST['delete_item'])) {
        $id = (int)$_POST['id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ? AND restaurant_id = ?");
            $stmt->execute([$id, $restaurant_id]);
            error_log("Menu item ID $id deleted by restaurant ID $restaurant_id");
            $_SESSION['success'] = 'Menu item deleted successfully.';
        } catch (PDOException $e) {
            error_log("Error deleting menu item ID $id: " . $e->getMessage());
            $_SESSION['error'] = 'Error deleting menu item: ' . htmlspecialchars($e->getMessage());
        }
    }
    header("Location: restaurant_admin.php");
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE restaurant_id = ?");
    $stmt->execute([$restaurant_id]);
    $menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    error_log("Fetched " . count($menuItems) . " menu items for restaurant ID $restaurant_id");
} catch (PDOException $e) {
    error_log("Error fetching menu items: " . $e->getMessage());
    $menuItems = [];
    $_SESSION['error'] = 'Error fetching menu items. Please try again later.';
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND status = 'delivered'");
    $stmt->execute([$restaurant_id]);
    $confirmedOrdersCount = $stmt->fetchColumn();
    error_log("Fetched confirmed orders count (delivered) for restaurant ID $restaurant_id: $confirmedOrdersCount");
} catch (PDOException $e) {
    error_log("Error fetching confirmed orders count for restaurant ID $restaurant_id: " . $e->getMessage());
    $confirmedOrdersCount = 0;
    $_SESSION['error'] = 'Error fetching confirmed orders count.';
}

$orderHistoryLink = '#';
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            $orderHistoryLink = 'admin.php';
            break;
        case 'customer':
            $orderHistoryLink = 'order_history.php';
            break;
        case 'restaurant':
            $orderHistoryLink = 'restaurant_order_history.php';
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>TasteKart - Restaurant Dashboard</title>
    <!-- ✅ Font Awesome FREE CDN -->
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
            position: relative;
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

        .dashboard-section h2, .dashboard-section h3 {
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

        .dashboard-section h3 {
            font-size: 2rem;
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

        .dashboard-section form {
            background: linear-gradient(135deg, var(--card-bg) 0%, #fafafa 100%);
            padding: 2rem;
            border-radius: 20px;
            box-shadow: 0 10px 30px var(--shadow);
            margin-bottom: 2rem;
            transition: all 0.4s ease;
        }

        .dashboard-section form:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 196, 180, 0.2);
        }

        .dashboard-section label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--text-color);
        }

        .dashboard-section input, .dashboard-section select {
            width: 100%;
            padding: 0.75rem;
            margin-bottom: 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            background: #f9f9f9;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .dashboard-section input:focus, .dashboard-section select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 8px rgba(0, 196, 180, 0.3);
            outline: none;
        }

        .dashboard-section button {
            background: var(--gradient);
            color: #fff;
            border: none;
            padding: 0.8rem 1.8rem;
            border-radius: 25px;
            cursor: pointer;
            font-weight: 600;
            letter-spacing: 1px;
            transition: all 0.4s ease;
            width: 100%;
        }

        .dashboard-section button:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 196, 180, 0.4);
        }

        .delete-button {
            background: #e74c3c;
        }

        .delete-button:hover {
            background: #c0392b;
            box-shadow: 0 6px 20px rgba(231, 76, 60, 0.4);
        }

        .toggle-update-form {
            background: var(--accent-color);
            margin-right: 0.5rem;
        }

        .toggle-update-form:hover {
            background: #ff6f40;
            box-shadow: 0 6px 20px rgba(255, 127, 80, 0.4);
        }

        .menu-table-container {
            overflow-x: auto;
            background: linear-gradient(135deg, var(--card-bg) 0%, #fafafa 100%);
            border-radius: 20px;
            box-shadow: 0 10px 30px var(--shadow);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .menu-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 1rem;
        }

        .menu-table th, .menu-table td {
            padding: 1.2rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .menu-table th {
            background: var(--gradient);
            color: #fff;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.9rem;
            letter-spacing: 1px;
        }

        .menu-table tr {
            transition: all 0.4s ease;
        }

        .menu-table tr:hover {
            background: #f8f9fa;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .menu-table td {
            color: var(--text-color);
        }

        .menu-table .image {
            width: 100px;
            height: 60px;
            overflow: hidden;
            border-radius: 10px;
        }

        .menu-table .image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 10px;
            transition: transform 0.4s ease;
        }

        .menu-table .image img:hover {
            transform: scale(1.1);
        }

        .update-form {
            margin-top: 1rem;
            padding: 1.5rem;
            border: 1px solid #eee;
            border-radius: 15px;
            background: linear-gradient(135deg, var(--card-bg) 0%, #fafafa 100%);
            box-shadow: 0 4px 15px var(--shadow);
            transition: all 0.4s ease;
        }

        .update-form:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 196, 180, 0.2);
        }

        .update-form button {
            margin-top: 1rem;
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

            .dashboard-section h3 {
                font-size: 1.6rem;
            }

            .menu-table-container {
                overflow-x: auto;
            }

            .menu-table th, .menu-table td {
                padding: 0.75rem;
                font-size: 0.9rem;
            }

            .menu-table .image {
                width: 80px;
                height: 50px;
            }

            .menu-table .image img {
                max-width: 100%;
            }

            .dashboard-section form {
                padding: 1.5rem;
            }

            .dashboard-section button, .delete-button, .toggle-update-form {
                padding: 0.6rem;
                font-size: 0.9rem;
            }

            .update-form {
                padding: 1rem;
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

            .menu-table th, .menu-table td {
                padding: 0.5rem;
                font-size: 0.8rem;
            }

            .menu-table .image {
                width: 60px;
                height: 40px;
            }

            .dashboard-section input, .dashboard-section select {
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <a href="index.php" class="logo">TasteKart</a>
        <nav>
            <a href="index.php">Home</a>
            <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Order History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        </nav>
    </header>

    <section class="dashboard-section" aria-label="Restaurant Dashboard">
        <h2>Restaurant Dashboard</h2>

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
            <?php if ($confirmedOrdersCount == 0): ?>
                <br><span>(No orders delivered yet. View and update orders in Order History.)</span>
            <?php endif; ?>
        </div>

        <h3>Add New Menu Item</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" required aria-label="Menu item name">
            <label for="category">Category</label>
            <select id="category" name="category" required aria-label="Menu item category">
                <option value="pizza">Pizza</option>
                <option value="burgers">Burgers</option>
                <option value="asian">Asian</option>
                <option value="desserts">Desserts</option>
                <option value="beverages">Beverages</option>
            </select>
            <label for="price">Price (৳)</label>
            <input type="number" id="price" name="price" step="0.01" min="0.01" required aria-label="Menu item price in BDT">
            <label for="prep_time">Preparation Time (minutes)</label>
            <input type="number" id="prep_time" name="prep_time" min="1" required aria-label="Preparation time in minutes">
            <label for="image">Image URL</label>
            <input type="text" id="image" name="image" placeholder="Optional (defaults to placeholder)" aria-label="Menu item image URL">
            <button type="submit" name="add_item">Add Item</button>
        </form>

        <h3>Your Menu Items</h3>
        <div class="menu-table-container">
            <table class="menu-table" aria-label="Menu items table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Prep Time</th>
                        <th>Image</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($menuItems)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #999; padding: 2rem;">
                                No menu items available.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($menuItems as $item): ?>
                            <tr>
                                <td>#<?php echo htmlspecialchars($item['id']); ?></td>
                                <td><?php echo htmlspecialchars($item['name']); ?></td>
                                <td><?php echo htmlspecialchars(ucfirst($item['category'])); ?></td>
                                <td>৳<?php echo htmlspecialchars(number_format($item['price'], 2)); ?></td>
                                <td><?php echo htmlspecialchars($item['prep_time']); ?> mins</td>
                                <td class="image">
                                    <img src="<?php echo htmlspecialchars($item['image'] ?: 'https://via.placeholder.com/800x400?text=Image+Not+Found'); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" loading="lazy" onerror="this.src='https://via.placeholder.com/800x400?text=Image+Not+Found'">
                                </td>
                                <td>
                                    <button type="button" class="toggle-update-form" onclick="toggleUpdateForm(<?php echo $item['id']; ?>)" aria-label="Update menu item <?php echo htmlspecialchars($item['name']); ?>">Update</button>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this item?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($item['id']); ?>">
                                        <button type="submit" name="delete_item" class="delete-button" aria-label="Delete menu item <?php echo htmlspecialchars($item['name']); ?>">Delete</button>
                                    </form>
                                </td>
                            </tr>
                            <tr class="update-form" id="update-form-<?php echo $item['id']; ?>" style="display: none;">
                                <td colspan="7">
                                    <form method="POST" class="update-form">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($item['id']); ?>">
                                        <label for="name_<?php echo $item['id']; ?>">Name</label>
                                        <input type="text" id="name_<?php echo $item['id']; ?>" name="name" value="<?php echo htmlspecialchars($item['name']); ?>" required aria-label="Update menu item name">
                                        <label for="category_<?php echo $item['id']; ?>">Category</label>
                                        <select id="category_<?php echo $item['id']; ?>" name="category" required aria-label="Update menu item category">
                                            <option value="pizza" <?php echo $item['category'] === 'pizza' ? 'selected' : ''; ?>>Pizza</option>
                                            <option value="burgers" <?php echo $item['category'] === 'burgers' ? 'selected' : ''; ?>>Burgers</option>
                                            <option value="asian" <?php echo $item['category'] === 'asian' ? 'selected' : ''; ?>>Asian</option>
                                            <option value="desserts" <?php echo $item['category'] === 'desserts' ? 'selected' : ''; ?>>Desserts</option>
                                            <option value="beverages" <?php echo $item['category'] === 'beverages' ? 'selected' : ''; ?>>Beverages</option>
                                        </select>
                                        <label for="price_<?php echo $item['id']; ?>">Price (৳)</label>
                                        <input type="number" id="price_<?php echo $item['id']; ?>" name="price" step="0.01" min="0.01" value="<?php echo htmlspecialchars($item['price']); ?>" required aria-label="Update menu item price in BDT">
                                        <label for="prep_time_<?php echo $item['id']; ?>">Preparation Time (minutes)</label>
                                        <input type="number" id="prep_time_<?php echo $item['id']; ?>" name="prep_time" min="1" value="<?php echo htmlspecialchars($item['prep_time']); ?>" required aria-label="Update preparation time in minutes">
                                        <label for="image_<?php echo $item['id']; ?>">Image URL</label>
                                        <input type="text" id="image_<?php echo $item['id']; ?>" name="image" value="<?php echo htmlspecialchars($item['image']); ?>" placeholder="Optional (defaults to placeholder)" aria-label="Update menu item image URL">
                                        <button type="submit" name="update_item">Update Item</button>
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

    <script>
        function toggleUpdateForm(itemId) {
            const form = document.getElementById(`update-form-${itemId}`);
            if (form.style.display === 'none') {
                form.style.display = 'table-row';
                form.querySelector('input').focus();
            } else {
                form.style.display = 'none';
            }
        }

        document.querySelectorAll('.toggle-update-form').forEach(button => {
            button.addEventListener('keydown', e => {
                if (e.key === 'Enter' || e.key === 'Space') {
                    e.preventDefault();
                    button.click();
                }
            });
        });
    </script>
</body>
</html>