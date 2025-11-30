<?php
/**
 * Password Reset Request
 * User enters email to request password reset
 */

session_start();

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';
require_once '../includes/Logger.php';
require_once '../includes/EmailService.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$pdo = getPDO();
$message = '';
$messageType = '';
$logger = new Logger();
$emailService = new EmailService($logger, getenv('SENDGRID_API_KEY'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Security token expired. Please try again.';
        $messageType = 'error';
    } else {
        $email = sanitizeInput($_POST['email'] ?? '');
        
        if (empty($email)) {
            $message = 'Please enter your email address.';
            $messageType = 'error';
        } elseif (!isValidEmail($email)) {
            $message = 'Please enter a valid email address.';
            $messageType = 'error';
        } else {
            // Check if user exists
            $stmt = $pdo->prepare('SELECT id, email, first_name FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                // Generate reset token
                $resetToken = bin2hex(random_bytes(32));
                $tokenExpiry = date('Y-m-d H:i:s', time() + 3600); // 1 hour
                
                // Store reset token
                $insertStmt = $pdo->prepare('
                    INSERT INTO password_resets (user_id, token, expires_at)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at)
                ');
                $insertStmt->execute([$user['id'], $resetToken, $tokenExpiry]);
                
                // Send reset email via EmailService
                $resetLink = 'https://' . $_SERVER['HTTP_HOST'] . '/retainerlink/reset-password.php?token=' . urlencode($resetToken);
                
                if ($emailService->sendPasswordReset($user['email'], $user['first_name'], $resetLink)) {
                    $message = 'We sent a password reset link to your email. Check your inbox (and spam folder) within the next hour.';
                    $messageType = 'success';
                    logAudit('password_reset_requested', ['user_id' => $user['id'], 'email' => $email]);
                } else {
                    $message = 'Error sending reset email. Please try again later.';
                    $messageType = 'error';
                    $logger->logEmailError('Password reset email failed', ['user_id' => $user['id'], 'email' => $email]);
                }
            } else {
                // For security, don't reveal if email exists
                $message = 'If an account exists with that email, we\'ve sent a password reset link.';
                $messageType = 'success';
                logAudit('password_reset_requested_nonexistent', ['email' => $email]);
            }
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
    <title>Reset Password - RetainerLink</title>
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
            <p class="text-white text-opacity-80">Reset your password</p>
        </div>

        <div class="glass-effect rounded-2xl shadow-2xl overflow-hidden p-8">
            <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?>">
                    <p class="<?php echo $messageType === 'success' ? 'text-green-700' : 'text-red-700'; ?> text-sm font-medium">
                        <?php echo htmlspecialchars($message); ?>
                    </p>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-6" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                        Email Address <span class="text-red-600">*</span>
                    </label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        required
                        placeholder="you@example.com"
                        class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200"
                        autocomplete="email">
                    <p class="text-xs text-gray-500 mt-1">Enter the email associated with your account</p>
                </div>

                <button
                    type="submit"
                    class="w-full py-3 px-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-offset-2"
                    style="text-shadow: 0 1px 2px rgba(0,0,0,0.2);">
                    Send Reset Link
                </button>

                <div class="pt-4 border-t border-gray-200">
                    <a href="index.php" class="text-center block text-sm text-purple-600 hover:text-purple-700 font-medium">
                        Back to Sign In
                    </a>
                </div>
            </form>
        </div>

        <p class="text-center text-white text-opacity-70 mt-8 text-sm">
            RetainerLink © 2024
        </p>
    </div>
</body>
</html>
