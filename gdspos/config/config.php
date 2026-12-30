<?php
// OmniPOS Application Configuration

define('APP_NAME', 'OmniPOS');
define('APP_VERSION', '2.0.0');

// Database Credentials (update for your MySQL / XAMPP / cPanel environment)
define('DB_HOST', getenv('OMNIPOS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('OMNIPOS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('OMNIPOS_DB_NAME') ?: 'omnipos_pro');
define('DB_USER', getenv('OMNIPOS_DB_USER') ?: 'root');
define('DB_PASS', getenv('OMNIPOS_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// Paths
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('LOGO_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logo');
define('PRODUCT_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'products');

// Security & Session
define('SESSION_NAME', 'OMNIPOS_SESS');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB

// Supported Languages
define('SUPPORTED_LANGS', ['en', 'si', 'ta']);

// Shop Category Presets
define('SHOP_CATEGORIES', [
    'general'     => 'General Retail',
    'grocery'     => 'Supermarket / Grocery',
    'pharmacy'    => 'Pharmacy / Medical',
    'electronics' => 'Electronics & Mobile',
    'clothing'    => 'Clothing & Fashion',
    'restaurant'  => 'Restaurant & Cafe',
    'hardware'    => 'Hardware & Tools',
    'bookstore'   => 'Bookstore & Stationery',
    'salon'       => 'Salon & Cosmetics',
    'bakery'      => 'Bakery & Confectionery',
]);

date_default_timezone_set('Asia/Colombo');
