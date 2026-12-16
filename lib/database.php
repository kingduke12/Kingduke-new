<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $directory = dirname(DB_PATH);
    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $schema = file_get_contents(__DIR__ . '/../schema.sql');
    $pdo->exec($schema);

    $orderColumns = $pdo->query("PRAGMA table_info(orders)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('tracking_number', $orderColumns, true)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN tracking_number TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('courier', $orderColumns, true)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN courier TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('delivery_status', $orderColumns, true)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_status TEXT NOT NULL DEFAULT 'processing'");
    }
    seedDatabase($pdo);
    return $pdo;
}

function seedDatabase(PDO $pdo): void
{
    $count = (int)$pdo->query("SELECT COUNT(*) FROM store_settings")->fetchColumn();
    if ($count === 0) {
        $pdo->exec("INSERT INTO store_settings (id,store_name,store_address,phone,delivery_provider,delivery_phone,video_url)
            VALUES (1,'Kingduke','Main City Store','', 'Local Delivery','', '')");
    }

    $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count === 0) {
        $pdo->prepare("INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)")
            ->execute(['Store Admin', 'admin@kingduke.com', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);
    }

    $count = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    if ($count === 0) {
        $categories = $pdo->prepare("INSERT INTO categories (name,slug) VALUES (?,?)");
        foreach ([['Books', 'books'], ['Stationery', 'stationery'], ['Desk Accessories', 'desk']] as $category) {
            $categories->execute($category);
        }
    }

    $count = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    if ($count === 0) {
        $products = [
            ['The Midnight Library', 'books', 14.99, 42, 'A moving novel about the choices that shape a life.', '/assets/images/midnight.svg', 'featured'],
            ['Creative Thinking', 'books', 18.50, 31, 'Practical ideas for creative minds and imaginative teams.', '/assets/images/creative.svg', 'featured'],
            ['Classic Fountain Pen', 'stationery', 22.00, 18, 'A smooth writing pen with a timeless design.', '/assets/images/pen.svg', 'featured'],
            ['Leather Journal', 'stationery', 16.75, 24, 'A refillable journal for notes, sketches, and plans.', '/assets/images/journal.svg', 'regular'],
            ['Wooden Desk Tray', 'desk', 27.99, 12, 'A warm, organized home for your daily essentials.', '/assets/images/tray.svg', 'regular'],
            ['Architecture Notebook', 'stationery', 12.50, 36, 'Graph paper notebook for diagrams and bright ideas.', '/assets/images/notebook.svg', 'regular'],
        ];
        $stmt = $pdo->prepare("INSERT INTO products (name,category,price,stock,description,image_url,status) VALUES (?,?,?,?,?,?,?)");
        foreach ($products as $product) {
            $stmt->execute($product);
        }
    }
}
