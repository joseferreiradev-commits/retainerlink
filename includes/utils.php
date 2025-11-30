<?php
/**
 * Utility Functions
 * Helper functions for common operations
 */

// Generate unique 8-character link ID
function generateLinkId() {
    return strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
}

// Format cents to USD string
function formatCurrency($cents) {
    return '$' . number_format($cents / 100, 2);
}

// Format currency for Stripe (dollars to cents)
function toCents($dollars) {
    return intval($dollars * 100);
}

// Sanitize input
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return trim(htmlspecialchars($input, ENT_QUOTES, 'UTF-8'));
}

// Validate email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Validate amount (in cents)
function isValidAmount($amount) {
    return is_numeric($amount) && $amount >= 50; // Stripe minimum is 50 cents
}

// Validate amount in dollars
function isValidDollarAmount($amount) {
    return is_numeric($amount) && $amount >= 0.50;
}

// Generate CSRF token
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token ?? '');
}

// Log errors (backward compatible wrapper for Logger class)
function logError($message, $context = []) {
    try {
        if (class_exists('Logger')) {
            $logger = new Logger($GLOBALS['pdo']);
            $logger->error($message, Logger::CATEGORY_GENERAL, $context);
        } else {
            // Fallback to simple file logging if Logger not available
            $logFile = LOGS_PATH . 'error.log';
            $timestamp = date('Y-m-d H:i:s');
            $entry = "[$timestamp] $message";
            
            if (!empty($context)) {
                $entry .= ' | ' . json_encode($context);
            }
            
            error_log($entry . PHP_EOL, 3, $logFile);
        }
    } catch (Exception $e) {
        // Silent fail - never throw from logging function
        $logFile = LOGS_PATH . 'error.log';
        $timestamp = date('Y-m-d H:i:s');
        error_log("[$timestamp] $message " . json_encode($context) . PHP_EOL, 3, $logFile);
    }
}

// Redirect with message
function redirectWithMessage($url, $message, $type = 'success') {
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $type;
    header('Location: ' . $url);
    exit;
}

// Get and clear message
function getMessage() {
    $message = $_SESSION['message'] ?? null;
    $type = $_SESSION['message_type'] ?? 'success';
    
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
    
    return ['message' => $message, 'type' => $type];
}

// Validate file upload
function validateFileUpload($file) {
    if (!isset($file['error'])) {
        return false;
    }
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    $allowed = ALLOWED_FILE_TYPES;
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    
    if (!in_array(strtolower($ext), $allowed)) {
        return false;
    }
    
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return false;
    }
    
    // Check MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    return $mime === 'application/pdf';
}

// Save uploaded file
function saveUploadedFile($file, $directory) {
    if (!validateFileUpload($file)) {
        return false;
    }
    
    $filename = 'upload_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
    $filepath = $directory . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return $filepath;
    }
    
    return false;
}

// Generate random token
function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

// Check if array has all required keys
function hasRequiredKeys($array, $keys) {
    return !array_diff($keys, array_keys($array));
}

// Safe JSON encode
function safeJsonEncode($data) {
    return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

// Format date
function formatDate($date, $format = 'M d, Y') {
    if (is_string($date)) {
        $date = strtotime($date);
    }
    return date($format, $date);
}

// Get days remaining in trial (if applicable)
function getDaysRemainingInTrial($pdo, $userId) {
    $user = $pdo->prepare('SELECT created_at FROM users WHERE id = ?');
    $user->execute([$userId]);
    $userData = $user->fetch();
    
    if (!$userData) {
        return 0;
    }
    
    $created = strtotime($userData['created_at']);
    $trialEnd = $created + (14 * 24 * 60 * 60); // 14 days
    $daysRemaining = ceil(($trialEnd - time()) / (24 * 60 * 60));
    
    return max(0, $daysRemaining);
}

// Truncate text
function truncate($text, $length = 100, $suffix = '...') {
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length) . $suffix;
}

// Escape for JavaScript
function escapeJs($data) {
    if (is_array($data)) {
        return array_map('escapeJs', $data);
    }
    return addslashes(str_replace(["\r", "\n", "\t"], "", htmlspecialchars($data, ENT_QUOTES, 'UTF-8')));
}

// Get recent errors (admin dashboard)
function getRecentErrors($pdo, $limit = 50, $category = null) {
    $query = 'SELECT * FROM error_logs';
    $params = [];
    
    if ($category) {
        $query .= ' WHERE category = ?';
        $params[] = $category;
    }
    
    $query .= ' ORDER BY created_at DESC LIMIT ?';
    $params[] = $limit;
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get error statistics
function getErrorStats($pdo, $hoursBack = 24) {
    $cutoff = date('Y-m-d H:i:s', time() - ($hoursBack * 3600));
    
    $query = "SELECT level, COUNT(*) as count FROM error_logs WHERE created_at >= ? GROUP BY level";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$cutoff]);
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Clear old error logs
function clearOldErrorLogs($pdo, $daysOld = 30) {
    $cutoff = date('Y-m-d H:i:s', time() - ($daysOld * 24 * 3600));
    
    $stmt = $pdo->prepare('DELETE FROM error_logs WHERE created_at < ?');
    return $stmt->execute([$cutoff]);
}
?>
