<?php
/**
 * RetainerLink Configuration
 * Database and Application Settings
 */

// ============================================
// Load Composer Autoloader
// ============================================
require_once __DIR__ . '/../vendor/autoload.php';

// ============================================
// Load Environment Variables from .env file
// ============================================
if (!function_exists('loadEnv')) {
    function loadEnv($filePath = __DIR__ . '/../.env') {
        if (!file_exists($filePath)) {
            return;
        }
        
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            // Skip comments
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            
            // Parse KEY=VALUE
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                
                // Remove quotes if present
                if (preg_match('/^"(.*)"$/', $value, $matches)) {
                    $value = $matches[1];
                } elseif (preg_match('/^\'(.*)\'$/', $value, $matches)) {
                    $value = $matches[1];
                }
                
                putenv("$key=$value");
            }
        }
    }
    
    loadEnv();
}

// ============================================
// Environment (development/production)
// ============================================
if (!defined('APP_ENV')) {
    define('APP_ENV', 'development'); // Set to 'production' on live server
    define('APP_DEBUG', APP_ENV === 'development');
}

// ============================================
// Application Settings
// ============================================
if (!defined('APP_NAME')) {
    define('APP_NAME', 'RetainerLink');
    define('APP_URL', 'http://retainerlink.localhost'); // Change for production
    define('APP_TIMEZONE', 'America/New_York');
}

// ============================================
// Database Configuration
// ============================================
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'retainerlink');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_CHARSET', 'utf8mb4');
}

// ============================================
// Stripe Configuration
// ============================================
if (!defined('STRIPE_PUBLIC_KEY')) {
    // Load from .env file - REQUIRED for payment processing
    // Get these from https://dashboard.stripe.com/apikeys
    $stripePublicKey = getenv('STRIPE_PUBLIC_KEY');
    $stripeSecretKey = getenv('STRIPE_SECRET_KEY');
    $stripeAccountId = getenv('STRIPE_ACCOUNT_ID');
    $stripePriceId = getenv('STRIPE_PRO_PRICE_ID');
    $stripeConnectClientId = getenv('STRIPE_CONNECT_CLIENT_ID');

    // Validate that required keys are set
    if (!$stripePublicKey || !$stripeSecretKey) {
        error_log('ERROR: Stripe API keys not configured in .env file');
        if (APP_DEBUG) {
            die('ERROR: Stripe API keys not configured. Please create .env file with STRIPE_PUBLIC_KEY and STRIPE_SECRET_KEY');
        }
    }

    define('STRIPE_PUBLIC_KEY', $stripePublicKey);
    define('STRIPE_SECRET_KEY', $stripeSecretKey);
    define('STRIPE_ACCOUNT_ID', $stripeAccountId ?: '');
    define('STRIPE_PRO_PRICE_ID', $stripePriceId ?: '');

    // Stripe Connect OAuth
    // Get from https://dashboard.stripe.com/settings/connect/onboarding_options
    define('STRIPE_CONNECT_CLIENT_ID', $stripeConnectClientId ?: '');
    define('STRIPE_CONNECT_REDIRECT_URI', APP_URL . '/connect-stripe.php');
}

// ============================================
// Pricing Tiers & Fees (Marketplace Mode)
// ============================================
if (!defined('FREE_TIER_RETAINER_LIMIT')) {
    // Note: Attorney is charged Stripe fee (2.9% + $0.30)
    // Expert receives full retainer amount minus platform fee
    define('FREE_TIER_RETAINER_LIMIT', 1);     // One retainer lifetime (then must upgrade)
    define('FREE_TIER_PLATFORM_FEE_PERCENT', 0.01);    // 1% RetainerLink fee (nudges to Pro)
    define('PRO_TIER_PLATFORM_FEE_PERCENT', 0.00);     // 0% for Pro members (Stripe fee only)
    define('PRO_TIER_PRICE_CENTS', 2900);      // $29/month in cents
}

// ============================================
// File Upload Configuration
// ============================================
if (!defined('MAX_UPLOAD_SIZE')) {
    define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10 MB
    define('ALLOWED_FILE_TYPES', ['pdf']);
    define('STORAGE_PATH', __DIR__ . '/../storage/');
    define('LOGS_PATH', __DIR__ . '/../logs/');
}

// ============================================
// Session Configuration
// ============================================
if (!defined('SESSION_CONFIGURED')) {
    ini_set('session.name', 'retainerlink_session');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    define('SESSION_CONFIGURED', true);
}

// ============================================
// Error Handling
// ============================================
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}

// ============================================
// Database Connection (PDO)
// ============================================
if (!isset($pdo)) {
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        if (APP_DEBUG) {
            die('Database connection failed: ' . $e->getMessage());
        } else {
            die('A database error occurred. Please try again later.');
        }
    }
}

// Set timezone
if (!defined('TIMEZONE_SET')) {
    date_default_timezone_set(APP_TIMEZONE);
    define('TIMEZONE_SET', true);
}

// Ensure storage directories exist
if (!defined('STORAGE_DIRS_CREATED')) {
    $storageDirs = [
        STORAGE_PATH . 'pdfs/unsigned/',
        STORAGE_PATH . 'pdfs/signed/',
        STORAGE_PATH . 'signatures/',
        LOGS_PATH
    ];

    foreach ($storageDirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
    define('STORAGE_DIRS_CREATED', true);
}
?>
