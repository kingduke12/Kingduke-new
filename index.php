<?php
declare(strict_types=1);

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');
}

require_once __DIR__ . '/lib/database.php';
require_once __DIR__ . '/lib/helpers.php';
$pdo = db();
$settings = $pdo->query("SELECT * FROM store_settings WHERE id=1")->fetch();
$page = $_GET['page'] ?? 'home';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            flash('error', 'Enter a valid name and email, with a password of at least 8 characters.');
            redirect('/?page=register');
        }
        $exists = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $exists->execute([$email]);
        if ($exists->fetch()) {
            flash('error', 'An account already exists with that email.');
            redirect('/?page=register');
        }
        $pdo->prepare("INSERT INTO users (name,email,password) VALUES (?,?,?)")
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int)$pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $id, 'name' => $name, 'email' => $email, 'role' => 'customer'];
        redirect('/?page=account');
    }

    if ($action === 'login') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password'])) {
            flash('error', 'The email or password is incorrect.');
            redirect('/?page=login');
        }
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
        redirect($user['role'] === 'admin' ? '/?page=admin' : '/?page=account');
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        redirect('/');
    }

    if ($action === 'cart_add') {
        $productId = (int)$_POST['product_id'];
        $quantity = max(1, (int)($_POST['quantity'] ?? 1));
        $stmt = $pdo->prepare("INSERT INTO cart_items (session_id,product_id,quantity) VALUES (?,?,?)
            ON CONFLICT(session_id,product_id) DO UPDATE SET quantity = quantity + excluded.quantity");
        $stmt->execute([session_id(), $productId, $quantity]);
        flash('success', 'Added to your basket.');
        redirect('/?page=cart');
    }

    if ($action === 'cart_update') {
        foreach (($_POST['quantities'] ?? []) as $itemId => $quantity) {
            $quantity = (int)$quantity;
            if ($quantity <= 0) {
                $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND session_id = ?")->execute([(int)$itemId, session_id()]);
            } else {
                $pdo->prepare("UPDATE cart_items SET quantity = ? WHERE id = ? AND session_id = ?")->execute([$quantity, (int)$itemId, session_id()]);
            }
        }
        redirect('/?page=cart');
    }

    if ($action === 'checkout') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $address = trim((string)($_POST['address'] ?? ''));
        $cart = $pdo->prepare("SELECT ci.*,p.name,p.price,p.stock FROM cart_items ci JOIN products p ON p.id=ci.product_id WHERE ci.session_id=?");
        $cart->execute([session_id()]);
        $items = $cart->fetchAll();
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $address === '' || !$items) {
            flash('error', 'Complete all checkout fields and ensure your basket is not empty.');
            redirect('/?page=checkout');
        }
        $total = 0;
        foreach ($items as $item) {
            if ((int)$item['quantity'] > (int)$item['stock']) {
                flash('error', 'One or more products no longer have enough stock.');
                redirect('/?page=cart');
            }
            $total += (float)$item['price'] * (int)$item['quantity'];
        }
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO orders (user_id,customer_name,email,address,total) VALUES (?,?,?,?,?)")
            ->execute([$_SESSION['user']['id'] ?? null, $name, $email, $address, $total]);
        $orderId = (int)$pdo->lastInsertId();
        $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id,product_name,quantity,price) VALUES (?,?,?,?)");
        $stockStmt = $pdo->prepare("UPDATE products SET stock=stock-? WHERE id=?");
        foreach ($items as $item) {
            $itemStmt->execute([$orderId, $item['name'], $item['quantity'], $item['price']]);
            $stockStmt->execute([$item['quantity'], $item['product_id']]);
        }
        $pdo->prepare("DELETE FROM cart_items WHERE session_id=?")->execute([session_id()]);
        $pdo->commit();
        flash('success', 'Order #' . $orderId . ' was placed successfully.');
        redirect('/?page=order-confirmation&id=' . $orderId);
    }

    if ($action === 'admin_save_product') {
        requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $fields = [
            trim((string)$_POST['name']),
            trim((string)$_POST['category']),
            (float)$_POST['price'],
            (int)$_POST['stock'],
            trim((string)$_POST['description']),
            trim((string)$_POST['image_url']),
            trim((string)$_POST['status']),
        ];
        if ($id) {
            $pdo->prepare("UPDATE products SET name=?,category=?,price=?,stock=?,description=?,image_url=?,status=? WHERE id=?")
                ->execute([...$fields, $id]);
        } else {
            $pdo->prepare("INSERT INTO products (name,category,price,stock,description,image_url,status) VALUES (?,?,?,?,?,?,?)")
                ->execute($fields);
        }
        flash('success', 'Product saved.');
        redirect('/?page=admin&tab=products');
    }

    if ($action === 'admin_save_settings') {
        requireAdmin();
        $pdo->prepare("UPDATE store_settings SET store_name=?,store_address=?,phone=?,delivery_provider=?,delivery_phone=?,video_url=? WHERE id=1")
            ->execute([
                trim((string)$_POST['store_name']),
                trim((string)$_POST['store_address']),
                trim((string)$_POST['phone']),
                trim((string)$_POST['delivery_provider']),
                trim((string)$_POST['delivery_phone']),
                trim((string)$_POST['video_url']),
            ]);
        flash('success', 'Store settings saved.');
        redirect('/?page=admin&tab=settings');
    }

    if ($action === 'admin_delete_product') {
        requireAdmin();
        $pdo->prepare("DELETE FROM products WHERE id=?")->execute([(int)$_POST['id']]);
        flash('success', 'Product deleted.');
        redirect('/?page=admin&tab=products');
    }

    if ($action === 'admin_update_order') {
        requireAdmin();
        $pdo->prepare("UPDATE orders SET status=?,delivery_status=?,courier=?,tracking_number=? WHERE id=?")
            ->execute([
                trim((string)$_POST['status']),
                trim((string)$_POST['delivery_status']),
                trim((string)$_POST['courier']),
                trim((string)$_POST['tracking_number']),
                (int)$_POST['id'],
            ]);
        redirect('/?page=admin&tab=orders');
    }
}

function getCart(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT ci.*,p.name,p.price,p.image_url,p.stock FROM cart_items ci JOIN products p ON p.id=ci.product_id WHERE ci.session_id=?");
    $stmt->execute([session_id()]);
    return $stmt->fetchAll();
}

function layoutStart(string $title): void
{
    $settings = $GLOBALS['settings'];
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Kingduke Books and Stationery - books, gifts, and beautiful desk essentials.">
    <title><?= h($title) ?> | <?= h($settings['store_name']) ?></title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="/" aria-label="<?= h($settings['store_name']) ?> home"><span class="brand-mark"><?= h(mb_strtoupper(mb_substr($settings['store_name'], 0, 1))) ?></span><span><?= h(mb_strtoupper($settings['store_name'])) ?></span></a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="/?page=shop">Shop</a>
        <a href="/?page=shop&category=books">Books</a>
        <a href="/?page=shop&category=stationery">Stationery</a>
        <a href="/?page=cart">Basket <span class="cart-count"><?= count(getCart($GLOBALS['pdo'])) ?></span></a>
    </nav>
    <div class="header-actions">
        <?php if (isset($_SESSION['user'])): ?>
            <a class="text-link" href="/?page=account"><?= h($_SESSION['user']['name']) ?></a>
            <?php if ($_SESSION['user']['role'] === 'admin'): ?><a class="text-link" href="/?page=admin">Admin</a><?php endif ?>
            <form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="logout"><button class="icon-button" type="submit" aria-label="Log out">↗</button></form>
        <?php else: ?>
            <a class="button button-small button-outline" href="/?page=login">Sign in</a>
        <?php endif ?>
    </div>
</header>
<main>
<?php if ($message = flash('success')): ?><div class="alert success"><?= h($message) ?></div><?php endif ?>
<?php if ($message = flash('error')): ?><div class="alert error"><?= h($message) ?></div><?php endif ?>
<?php
}

function layoutEnd(): void
{
    $settings = $GLOBALS['settings'];
    ?>
</main>
<footer class="site-footer">
    <div><a class="brand footer-brand" href="/"><span class="brand-mark"><?= h(mb_strtoupper(mb_substr($settings['store_name'], 0, 1))) ?></span><span><?= h(mb_strtoupper($settings['store_name'])) ?></span></a><p><?= h($settings['store_address'] ?: 'Books and beautiful things for thoughtful everyday moments.') ?></p></div>
    <div><strong>Explore</strong><a href="/?page=shop&category=books">Books</a><a href="/?page=shop&category=stationery">Stationery</a></div>
    <div><strong>Account</strong><a href="/?page=login">Sign in</a><a href="/?page=register">Create account</a></div>
</footer>
<script src="/assets/app.js"></script>
</body>
</html>
<?php
}

$category = $_GET['category'] ?? '';

if ($page === 'home') {
    $featured = $pdo->query("SELECT * FROM products WHERE status='featured' ORDER BY id LIMIT 3")->fetchAll();
    layoutStart('Discover');
    ?>
    <section class="hero">
        <div class="hero-copy">
            <p class="eyebrow">Curated books & stationery</p>
            <h1>Stories to keep.<br><em>Tools to create.</em></h1>
            <p>Discover a thoughtful collection of books, notebooks, writing tools, and desk pieces.</p>
            <a class="button" href="/?page=shop">Explore the collection <span>→</span></a>
        </div>
        <div class="hero-media">
            <img src="/assets/images/hero.svg" alt="A welcoming collection of books and stationery">
            <div class="hero-card"><strong>New reading list</strong><span>Handpicked for the season</span></div>
        </div>
    </section>
    <section class="section">
        <div class="section-heading"><div><p class="eyebrow">Picked for you</p><h2>Trending now</h2></div><a class="text-link" href="/?page=shop">View all →</a></div>
        <div class="product-grid">
            <?php foreach ($featured as $product): ?>
                <article class="product-card">
                    <a class="product-image" href="/?page=product&id=<?= (int)$product['id'] ?>"><img src="<?= h($product['image_url']) ?>" alt="<?= h($product['name']) ?>"></a>
                    <div class="product-meta"><div><p><?= h($product['category']) ?></p><h3><a href="/?page=product&id=<?= (int)$product['id'] ?>"><?= h($product['name']) ?></a></h3></div><strong>$<?= number_format((float)$product['price'], 2) ?></strong></div>
                </article>
            <?php endforeach ?>
        </div>
    </section>
    <section class="story-section">
        <div><p class="eyebrow">Inside the shop</p><h2>Made for curious minds</h2><p>From opening pages to finishing plans, find objects selected to inspire your next idea.</p></div>
        <video controls preload="metadata" poster="/assets/images/story.svg">
            <source src="<?= h($settings['video_url'] ?: '/assets/store-film.mp4') ?>" type="video/mp4">
            Your browser does not support the video element.
        </video>
    </section>
    <?php layoutEnd();
}

elseif ($page === 'shop') {
    $search = trim((string)($_GET['q'] ?? ''));
    $where = ["1=1"];
    $params = [];
    if ($category !== '') { $where[] = "category = ?"; $params[] = $category; }
    if ($search !== '') { $where[] = "(name LIKE ? OR description LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
    $stmt = $pdo->prepare("SELECT * FROM products WHERE " . implode(' AND ', $where) . " ORDER BY id DESC");
    $stmt->execute($params);
    $products = $stmt->fetchAll();
    layoutStart('Shop');
    ?>
    <section class="shop-page">
        <div class="section-heading"><div><p class="eyebrow">The collection</p><h1><?= $category ? h(ucfirst($category)) : 'All products' ?></h1></div><form class="search-form"><input type="hidden" name="page" value="shop"><?php if ($category): ?><input type="hidden" name="category" value="<?= h($category) ?>"><?php endif ?><input name="q" value="<?= h($search) ?>" placeholder="Search the shop" aria-label="Search products"></form></div>
        <div class="product-grid">
            <?php foreach ($products as $product): ?>
                <article class="product-card">
                    <a class="product-image" href="/?page=product&id=<?= (int)$product['id'] ?>"><img src="<?= h($product['image_url']) ?>" alt="<?= h($product['name']) ?>"></a>
                    <div class="product-meta"><div><p><?= h($product['category']) ?></p><h3><a href="/?page=product&id=<?= (int)$product['id'] ?>"><?= h($product['name']) ?></a></h3></div><strong>$<?= number_format((float)$product['price'], 2) ?></strong></div>
                </article>
            <?php endforeach ?>
        </div>
        <?php if (!$products): ?><div class="empty-state"><h2>No matches yet</h2><p>Try a different search or browse the full collection.</p><a class="button" href="/?page=shop">View all</a></div><?php endif ?>
    </section>
    <?php layoutEnd();
}

elseif ($page === 'product') {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id=?");
    $stmt->execute([(int)($_GET['id'] ?? 0)]);
    $product = $stmt->fetch();
    if (!$product) { http_response_code(404); layoutStart('Not found'); echo '<div class="empty-state"><h1>Product not found</h1></div>'; layoutEnd(); exit; }
    layoutStart($product['name']);
    ?>
    <section class="product-detail">
        <div class="detail-image"><img src="<?= h($product['image_url']) ?>" alt="<?= h($product['name']) ?>"></div>
        <div class="detail-copy"><p class="eyebrow"><?= h($product['category']) ?></p><h1><?= h($product['name']) ?></h1><p class="detail-price">$<?= number_format((float)$product['price'], 2) ?></p><p><?= h($product['description']) ?></p>
            <p class="<?= (int)$product['stock'] ? 'in-stock' : 'out-stock' ?>"><?= (int)$product['stock'] ? 'In stock · ' . (int)$product['stock'] . ' available' : 'Currently out of stock' ?></p>
            <?php if ((int)$product['stock']): ?><form method="post" class="cart-form"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="cart_add"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><label>Quantity <input type="number" name="quantity" min="1" max="<?= (int)$product['stock'] ?>" value="1"></label><button class="button" type="submit">Add to basket</button></form><?php endif ?>
        </div>
    </section>
    <?php layoutEnd();
}

elseif ($page === 'cart') {
    $cart = getCart($pdo);
    $total = array_sum(array_map(fn($item) => (float)$item['price'] * (int)$item['quantity'], $cart));
    layoutStart('Basket');
    ?>
    <section class="cart-page"><div class="section-heading"><div><p class="eyebrow">Your selection</p><h1>Shopping basket</h1></div></div>
        <?php if ($cart): ?>
        <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="cart_update"><div class="cart-layout"><div class="cart-items"><?php foreach ($cart as $item): ?>
            <article class="cart-item"><img src="<?= h($item['image_url']) ?>" alt=""><div><p><?= h($item['name']) ?></p><strong>$<?= number_format((float)$item['price'], 2) ?></strong></div><label>Qty <input type="number" name="quantities[<?= (int)$item['id'] ?>]" min="0" max="<?= (int)$item['stock'] ?>" value="<?= (int)$item['quantity'] ?>"></label></article>
        <?php endforeach ?><button class="button button-outline" type="submit">Update basket</button></div><aside class="order-summary"><h2>Summary</h2><div><span>Subtotal</span><strong>$<?= number_format($total, 2) ?></strong></div><a class="button" href="/?page=checkout">Continue to checkout</a></aside></div></form>
        <?php else: ?><div class="empty-state"><h2>Your basket is empty</h2><p>Find something thoughtful in the collection.</p><a class="button" href="/?page=shop">Start shopping</a></div><?php endif ?>
    </section>
    <?php layoutEnd();
}

elseif (in_array($page, ['login', 'register'], true)) {
    $register = $page === 'register';
    layoutStart($register ? 'Create account' : 'Sign in');
    ?>
    <section class="auth-page"><div class="auth-card"><p class="eyebrow"><?= $register ? 'Join Kingduke' : 'Welcome back' ?></p><h1><?= $register ? 'Create an account' : 'Sign in' ?></h1>
        <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="<?= $register ? 'register' : 'login' ?>">
            <?php if ($register): ?><label>Full name<input name="name" autocomplete="name" required></label><?php endif ?>
            <label>Email address<input type="email" name="email" autocomplete="email" required></label><label>Password<input type="password" name="password" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>" minlength="<?= $register ? 8 : 1 ?>" required></label>
            <button class="button" type="submit"><?= $register ? 'Create account' : 'Sign in' ?></button>
        </form><p><?= $register ? 'Already have an account?' : 'New to Kingduke?' ?> <a href="/?page=<?= $register ? 'login' : 'register' ?>"><?= $register ? 'Sign in' : 'Create account' ?></a></p>
    </div></section>
    <?php layoutEnd();
}

elseif ($page === 'checkout') {
    requireLogin();
    $cart = getCart($pdo);
    if (!$cart) redirect('/?page=cart');
    $total = array_sum(array_map(fn($item) => (float)$item['price'] * (int)$item['quantity'], $cart));
    layoutStart('Checkout');
    ?>
    <section class="checkout-page"><div><p class="eyebrow">Secure checkout</p><h1>Delivery details</h1><form method="post" class="checkout-form"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="checkout"><label>Full name<input name="name" value="<?= h($_SESSION['user']['name']) ?>" required></label><label>Email address<input type="email" name="email" value="<?= h($_SESSION['user']['email']) ?>" required></label><label>Delivery address<textarea name="address" rows="4" required></textarea></label><button class="button" type="submit">Place order · $<?= number_format($total, 2) ?></button></form></div><aside class="order-summary"><h2>Order summary</h2><?php foreach ($cart as $item): ?><div><span><?= h($item['name']) ?> × <?= (int)$item['quantity'] ?></span><strong>$<?= number_format((float)$item['price'] * (int)$item['quantity'], 2) ?></strong></div><?php endforeach ?><hr><div><span>Total</span><strong>$<?= number_format($total, 2) ?></strong></div></aside></section>
    <?php layoutEnd();
}

elseif ($page === 'account') {
    requireLogin();
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE user_id=? ORDER BY id DESC");
    $stmt->execute([$_SESSION['user']['id']]);
    $orders = $stmt->fetchAll();
    layoutStart('My account');
    ?>
    <section class="account-page"><div class="section-heading"><div><p class="eyebrow">My account</p><h1>Hello, <?= h($_SESSION['user']['name']) ?></h1></div></div><h2>Order history & delivery tracking</h2><?php if ($orders): ?><div class="order-list"><?php foreach ($orders as $order): ?><article><div><strong>Order #<?= (int)$order['id'] ?></strong><p><?= h($order['created_at']) ?></p><p>Deliver to: <?= h($order['address']) ?></p></div><div><span class="status"><?= h(str_replace('_', ' ', $order['delivery_status'])) ?></span><?php if ($order['tracking_number']): ?><p><?= h($order['courier'] ?: 'Courier') ?> · <?= h($order['tracking_number']) ?></p><?php endif ?></div><strong>$<?= number_format((float)$order['total'], 2) ?></strong></article><?php endforeach ?></div><?php else: ?><div class="empty-state"><p>You have not placed an order yet.</p><a class="button" href="/?page=shop">Shop now</a></div><?php endif ?></section>
    <?php layoutEnd();
}

elseif ($page === 'order-confirmation') {
    requireLogin();
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id=? AND (user_id=? OR user_id IS NULL)");
    $stmt->execute([(int)($_GET['id'] ?? 0), $_SESSION['user']['id']]);
    $order = $stmt->fetch();
    layoutStart('Order confirmed');
    ?>
    <section class="empty-state confirmation"><div class="success-mark">✓</div><p class="eyebrow">Thank you</p><h1>Order confirmed</h1><?php if ($order): ?><p>Your order <strong>#<?= (int)$order['id'] ?></strong> has been placed for <strong>$<?= number_format((float)$order['total'], 2) ?></strong>.</p><?php endif ?><a class="button" href="/?page=shop">Continue shopping</a></section>
    <?php layoutEnd();
}

elseif ($page === 'admin') {
    requireAdmin();
    $tab = $_GET['tab'] ?? 'overview';
    $products = $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
    $orders = $pdo->query("SELECT * FROM orders ORDER BY id DESC")->fetchAll();
    $customers = $pdo->query("SELECT * FROM users WHERE role='customer' ORDER BY id DESC")->fetchAll();
    $stats = ['sales' => (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders")->fetchColumn(), 'orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(), 'customers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn(), 'products' => (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn()];
    layoutStart('Admin');
    ?>
    <section class="admin-page"><aside class="admin-sidebar"><div><p class="eyebrow"><?= h($settings['store_name']) ?></p><h2>Admin portal</h2></div><nav><a class="<?= $tab === 'overview' ? 'active' : '' ?>" href="/?page=admin&tab=overview">Overview</a><a class="<?= $tab === 'products' ? 'active' : '' ?>" href="/?page=admin&tab=products">Products</a><a class="<?= $tab === 'orders' ? 'active' : '' ?>" href="/?page=admin&tab=orders">Orders</a><a class="<?= $tab === 'customers' ? 'active' : '' ?>" href="/?page=admin&tab=customers">Customers</a><a class="<?= $tab === 'settings' ? 'active' : '' ?>" href="/?page=admin&tab=settings">Store settings</a></nav></aside><div class="admin-content">
        <?php if ($tab === 'overview'): ?><h1>Store overview</h1><div class="stat-grid"><div><span>Total sales</span><strong>$<?= number_format($stats['sales'], 2) ?></strong></div><div><span>Orders</span><strong><?= $stats['orders'] ?></strong></div><div><span>Customers</span><strong><?= $stats['customers'] ?></strong></div><div><span>Products</span><strong><?= $stats['products'] ?></strong></div></div>
        <?php elseif ($tab === 'products'): ?><div class="section-heading"><h1>Products</h1><button class="button button-small" type="button" data-open-product>Add product</button></div><div class="admin-table"><table><thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($products as $product): ?><tr><td><strong><?= h($product['name']) ?></strong></td><td><?= h($product['category']) ?></td><td>$<?= number_format((float)$product['price'], 2) ?></td><td><?= (int)$product['stock'] ?></td><td><?= h($product['status']) ?></td><td><button class="text-link edit-product" type="button" data-product="<?= h(json_encode($product, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">Edit</button></td></tr><?php endforeach ?></tbody></table></div>
        <?php elseif ($tab === 'orders'): ?><h1>Orders & delivery</h1><div class="admin-table"><table><thead><tr><th>Order</th><th>Customer location</th><th>Total</th><th>Delivery update</th></tr></thead><tbody><?php foreach ($orders as $order): ?><tr><td>#<?= (int)$order['id'] ?><br><small><?= h($order['status']) ?></small></td><td><?= h($order['customer_name']) ?><br><small><?= h($order['address']) ?></small></td><td>$<?= number_format((float)$order['total'], 2) ?></td><td><form method="post" class="delivery-form"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="admin_update_order"><input type="hidden" name="id" value="<?= (int)$order['id'] ?>"><input type="hidden" name="status" value="<?= h($order['status']) ?>"><select name="delivery_status"><option<?= $order['delivery_status'] === 'processing' ? ' selected' : '' ?>>processing</option><option<?= $order['delivery_status'] === 'packed' ? ' selected' : '' ?>>packed</option><option<?= $order['delivery_status'] === 'in_transit' ? ' selected' : '' ?>>in_transit</option><option<?= $order['delivery_status'] === 'out_for_delivery' ? ' selected' : '' ?>>out_for_delivery</option><option<?= $order['delivery_status'] === 'delivered' ? ' selected' : '' ?>>delivered</option></select><input name="courier" placeholder="Courier" value="<?= h($order['courier']) ?>"><input name="tracking_number" placeholder="Tracking number" value="<?= h($order['tracking_number']) ?>"><button class="text-link" type="submit">Save tracking</button></form></td></tr><?php endforeach ?></tbody></table></div>
        <?php elseif ($tab === 'customers'): ?><h1>Customers</h1><div class="admin-table"><table><thead><tr><th>Name</th><th>Email</th><th>Joined</th></tr></thead><tbody><?php foreach ($customers as $customer): ?><tr><td><?= h($customer['name']) ?></td><td><?= h($customer['email']) ?></td><td><?= h($customer['created_at']) ?></td></tr><?php endforeach ?></tbody></table></div>
        <?php elseif ($tab === 'settings'): ?><h1>Store settings</h1><form method="post" class="settings-form"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="admin_save_settings"><label>Store name<input name="store_name" value="<?= h($settings['store_name']) ?>" required></label><label>Store address<textarea name="store_address" rows="3"><?= h($settings['store_address']) ?></textarea></label><div class="form-row"><label>Store phone<input name="phone" value="<?= h($settings['phone']) ?>"></label><label>Delivery provider<input name="delivery_provider" value="<?= h($settings['delivery_provider']) ?>"></label></div><label>Delivery support phone<input name="delivery_phone" value="<?= h($settings['delivery_phone']) ?>"></label><label>Public video URL or path (.mp4)<input type="text" name="video_url" value="<?= h($settings['video_url']) ?>" placeholder="/assets/store-film.mp4 or https://..."></label><button class="button" type="submit">Save store settings</button></form><?php endif ?>
    </div></section>
    <dialog id="product-dialog"><form method="dialog" class="dialog-close"><button aria-label="Close">×</button></form><form method="post" class="product-form"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="admin_save_product"><input type="hidden" name="id" id="product-id" value="0"><h2 id="product-dialog-title">Add product</h2><label>Name<input name="name" id="product-name" required></label><label>Category<input name="category" id="product-category" required></label><div class="form-row"><label>Price<input type="number" name="price" id="product-price" min="0" step="0.01" required></label><label>Stock<input type="number" name="stock" id="product-stock" min="0" required></label></div><label>Description<textarea name="description" id="product-description" rows="3" required></textarea></label><label>Image URL or path<input type="text" name="image_url" id="product-image" required></label><label>Status<select name="status" id="product-status"><option value="regular">Regular</option><option value="featured">Featured</option></select></label><button class="button" type="submit">Save product</button></form></dialog>
    <?php layoutEnd();
}

else {
    http_response_code(404);
    layoutStart('Page not found');
    echo '<section class="empty-state"><h1>Page not found</h1><a class="button" href="/">Return home</a></section>';
    layoutEnd();
}
