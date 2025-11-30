<?php
/**
 * Reset Password
 * User enters new password using reset token
 */

session_start();

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$pdo = getPDO();
$token = $_GET['token'] ?? '';
$message = '';
$messageType = '';
$tokenValid = false;
$user = null;

if (!empty($token)) {
    // Validate token
    $stmt = $pdo->prepare('
        SELECT pr.user_id, pr.expires_at, u.email, u.first_name 
        FROM password_resets pr
        JOIN users u ON pr.user_id = u.id
        WHERE pr.token = ? AND pr.expires_at > NOW() AND pr.used = 0
    ');
    $stmt->execute([$token]);
    $resetRecord = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($resetRecord) {
        $tokenValid = true;
        $user = $resetRecord;
    } else {
        $message = 'This password reset link is invalid or has expired. Please request a new one.';
        $messageType = 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValid) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Security token expired. Please try again.';
        $messageType = 'error';
    } else {
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';
        
        if (empty($password) || empty($passwordConfirm)) {
            $message = 'Please enter and confirm your new password.';
            $messageType = 'error';
        } elseif ($password !== $passwordConfirm) {
            $message = 'Passwords do not match.';
            $messageType = 'error';
        } elseif (strlen($password) < 8) {
            $message = 'Password must be at least 8 characters long.';
            $messageType = 'error';
        } else {
            // Hash password
            $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            
            // Update password and mark token as used
            $updateStmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $updateStmt->execute([$passwordHash, $user['user_id']]);
            
            $usedStmt = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE token = ?');
            $usedStmt->execute([$token]);
            
            $message = 'Your password has been reset successfully. You can now sign in with your new password.';
            $messageType = 'success';
            $tokenValid = false; // Prevent form from showing again
            
            logAudit('password_reset_completed', ['user_id' => $user['user_id']]);
        }
    }
}

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Password - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
        }
    </style>
</head>
<body class="flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <h1 class="text-4xl font-light text-white mb-2">RetainerLink</h1>
            <p class="text-white text-opacity-80">Create a new password</p>
        </div>

        <div class="glass-effect rounded-2xl shadow-2xl overflow-hidden p-8">
            <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?>">
                    <p class="<?php echo $messageType === 'success' ? 'text-green-700' : 'text-red-700'; ?> text-sm font-medium">
                        <?php echo htmlspecialchars($message); ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if ($tokenValid): ?>
                <form method="POST" class="space-y-6" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                            New Password <span class="text-red-600">*</span>
                        </label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            required
                            placeholder="At least 8 characters"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p class="text-xs text-gray-500 mt-1">Minimum 8 characters</p>
                    </div>

                    <div>
                        <label for="password_confirm" class="block text-sm font-medium text-gray-700 mb-2">
                            Confirm Password <span class="text-red-600">*</span>
                        </label>
                        <input
                            type="password"
                            id="password_confirm"
                            name="password_confirm"
                            required
                            placeholder="Repeat your password"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p class="text-xs text-gray-500 mt-1">Must match password above</p>
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 px-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-offset-2"
                        style="text-shadow: 0 1px 2px rgba(0,0,0,0.2);">
                        Reset Password
                    </button>
                </form>
            <?php else: ?>
                <?php if ($messageType === 'success'): ?>
                    <div class="text-center">
                        <p class="text-gray-700 mb-6">
                            Your password has been successfully reset. You can now sign in with your new password.
                        </p>
                        <a href="index.php?tab=login" class="inline-block py-3 px-6 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-medium rounded-lg hover:shadow-lg transition-all">
                            Sign In
                        </a>
                    </div>
                <?php else: ?>
                    <p class="text-center text-gray-700 mb-6">
                        Please request a new password reset link to continue.
                    </p>
                    <a href="password-reset-request.php" class="block text-center py-3 px-4 bg-purple-600 text-white font-medium rounded-lg hover:bg-purple-700 transition-all">
                        Request New Link
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <div class="pt-4 border-t border-gray-200 mt-6">
                <a href="index.php" class="text-center block text-sm text-purple-600 hover:text-purple-700 font-medium">
                    Back to Sign In
                </a>
            </div>
        </div>

        <p class="text-center text-white text-opacity-70 mt-8 text-sm">
            RetainerLink © 2024
        </p>
    </div>
</body>
</html>
