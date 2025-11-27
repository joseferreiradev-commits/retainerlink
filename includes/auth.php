<?php
/**
 * Authentication Functions
 * Handles user login, registration, and session management
 */

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Require user to be logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/index.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

// Get current logged-in user
function getCurrentUser($pdo) {
    if (!isLoggedIn()) {
        return null;
    }
    
    $stmt = $pdo->prepare('SELECT id, email, name, company_name, phone, role, membership_tier, stripe_customer_id, stripe_connect_id, stripe_connect_status, retainers_count, total_earnings_cents, created_at FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

// Login user
function login($pdo, $email, $password) {
    $stmt = $pdo->prepare('SELECT id, password_hash, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_role'] = $user['role'];
        return true;
    }
    return false;
}

// Register new user
function register($pdo, $email, $password, $name, $company_name = '') {
    // Check if email already exists
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        return ['success' => false, 'error' => 'Email already registered'];
    }
    
    // Validate password
    if (strlen($password) < 8) {
        return ['success' => false, 'error' => 'Password must be at least 8 characters'];
    }
    
    // Hash password and insert
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    
    try {
        $stmt = $pdo->prepare('
            INSERT INTO users (email, password_hash, name, company_name, role, membership_tier)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([$email, $passwordHash, $name, $company_name, 'lnc', 'free']);
        
        $userId = $pdo->lastInsertId();
        
        // Create free membership record
        $stmt = $pdo->prepare('
            INSERT INTO memberships (user_id, tier, status)
            VALUES (?, ?, ?)
        ');
        $stmt->execute([$userId, 'free', 'active']);
        
        // Log the action
        logAudit($pdo, $userId, 'USER_REGISTERED', 'users', $userId);
        
        return ['success' => true, 'user_id' => $userId];
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Registration failed'];
    }
}

// Logout user
function logout() {
    $_SESSION = [];
    session_destroy();
    setcookie('retainerlink_session', '', time() - 3600, '/');
}

// Check if user is pro tier
function isPro($pdo) {
    $user = getCurrentUser($pdo);
    return $user && $user['membership_tier'] === 'pro';
}

// Log audit trail
function logAudit($pdo, $userId, $action, $entityType, $entityId, $details = []) {
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    
    $stmt = $pdo->prepare('
        INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    
    $stmt->execute([
        $userId,
        $action,
        $entityType,
        $entityId,
        !empty($details) ? json_encode($details) : null,
        $ipAddress
    ]);
}
?>
