<?php
/**
 * Stripe Account Link Callback Handler
 * 
 * Handles returns from Stripe onboarding when expert completes or exits setup
 * Shows status update and next steps based on verification completion
 */

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/StripeConnectVerifier.php';
require_once '../includes/Logger.php';

// Check if expert is logged in
requireLogin();
$user = getCurrentUser($pdo);

// Get return type from URL parameter
$returnType = $_GET['type'] ?? 'success';

// Initialize logger
$logger = new Logger($pdo);
$verifier = new StripeConnectVerifier($logger);

// Get expert's Stripe Connect ID
$stripeConnectId = $user['stripe_connect_id'] ?? null;

// Variables for display
$pageTitle = '';
$statusMessage = '';
$actionMessage = '';
$statusIcon = '';
$statusColor = '';
$showContinueButton = false;
$continueUrl = '';

// Check if expert has Stripe account connected
if (empty($stripeConnectId)) {
    $pageTitle = 'Setup Required';
    $statusIcon = '❓';
    $statusColor = 'text-red-600';
    $statusMessage = 'No Stripe account found.';
    $actionMessage = 'Please <a href="connect-stripe.php" class="underline font-semibold">connect your Stripe account</a> to continue.';
} else {
    // Check current account status after returning from Stripe
    try {
        $accountStatus = $verifier->getAccountStatus($stripeConnectId);
    } catch (Exception $e) {
        // Log the error with full context
        $logger->error('Failed to check account status after Stripe return', 'stripe_status_check_error', [
            'user_id' => $user['id'],
            'stripe_connect_id' => $stripeConnectId,
            'error_message' => $e->getMessage(),
            'return_type' => $returnType
        ]);
        
        // Set to error status without exposing API details
        $accountStatus = 'error';
    }
    
    if ($returnType === 'success') {
        // Expert completed onboarding and was redirected back
        if ($accountStatus === 'active') {
            // Account is now fully verified!
            $_SESSION['stripe_setup_completed'] = true;
            
            $pageTitle = 'Setup Complete! 🎉';
            $statusIcon = '✅';
            $statusColor = 'text-green-600';
            $statusMessage = 'Your Stripe account is now fully verified and active!';
            $actionMessage = 'You can now start receiving payments when attorneys sign retainer agreements. Return to your dashboard to create retainers.';
            $continueUrl = 'dashboard.php';
        } else if ($accountStatus === 'pending') {
            // Still pending, needs more time or more info
            $_SESSION['stripe_setup_incomplete'] = true;
            
            $pageTitle = 'Setup Incomplete';
            $statusIcon = '⏳';
            $statusColor = 'text-yellow-600';
            $statusMessage = 'Your Stripe account setup is not yet complete.';
            $actionMessage = 'You may need to provide additional information or wait for Stripe to verify your details (typically 3-5 business days). You can return to complete setup anytime.';
            $showContinueButton = true;
            $continueUrl = 'dashboard.php';
        } else if ($accountStatus === 'restricted') {
            $pageTitle = 'Account Restricted';
            $statusIcon = '⚠️';
            $statusColor = 'text-red-600';
            $statusMessage = 'Your Stripe account has restrictions.';
            $actionMessage = 'Please <a href="https://dashboard.stripe.com/account/verification" target="_blank" class="underline font-semibold">contact Stripe support</a> to resolve account restrictions before you can receive payments.';
            $showContinueButton = true;
            $continueUrl = 'dashboard.php';
        } else {
            // Error checking status
            $pageTitle = 'Unable to Check Status';
            $statusIcon = '❓';
            $statusColor = 'text-gray-600';
            $statusMessage = 'We couldn\'t verify your account status.';
            $actionMessage = 'Please refresh the page or return to your dashboard. If the issue persists, contact support.';
            $continueUrl = 'dashboard.php';
        }
        
        // Log the return with detailed information
        $logger->info('Expert returned from Stripe Account Link onboarding', 'stripe_setup_return', [
            'user_id' => $user['id'],
            'return_type' => $returnType,
            'account_status_after' => $accountStatus,
            'page_title' => $pageTitle
        ]);
        
        // Add to audit trail with status information
        logAudit($pdo, $user['id'], 'STRIPE_SETUP_RETURNED', 'users', $user['id']);
        
        // If setup is now complete, log completion event
        if ($accountStatus === 'active') {
            logAudit($pdo, $user['id'], 'STRIPE_SETUP_COMPLETED', 'users', $user['id']);
        }
        
    } else if ($returnType === 'refresh') {
        // Expert clicked "Refresh" during onboarding (usually means they left incomplete)
        $pageTitle = 'Onboarding Refreshed';
        $statusIcon = '🔄';
        $statusColor = 'text-blue-600';
        $statusMessage = 'Returning to Stripe to complete your setup.';
        $actionMessage = 'You should be redirected shortly. If not, you can <a href="dashboard.php" class="underline font-semibold">return to your dashboard</a>.';
        
        // Auto-redirect back to dashboard after 3 seconds
        header('Refresh: 3; url=dashboard.php');
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stripe Setup - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">
    <!-- Navigation -->
    <nav class="bg-white border-b border-gray-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <h1 class="text-2xl font-light">RetainerLink</h1>
                </div>
                <div class="flex items-center gap-3">
                    <div class="text-right">
                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($user['name']); ?></p>
                        <p class="text-xs text-gray-500"><?php echo htmlspecialchars($user['email']); ?></p>
                    </div>
                    <a href="logout.php" class="ml-4 text-gray-600 hover:text-gray-900">Sign Out</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <!-- Status Card -->
        <div class="bg-white rounded-2xl shadow-sm p-8 text-center">
            <!-- Status Icon -->
            <div class="text-6xl mb-6">
                <?php echo $statusIcon; ?>
            </div>

            <!-- Title -->
            <h1 class="text-3xl font-light mb-4 text-gray-900">
                <?php echo $pageTitle; ?>
            </h1>

            <!-- Status Message -->
            <p class="text-lg font-medium mb-6 <?php echo $statusColor; ?>">
                <?php echo $statusMessage; ?>
            </p>

            <!-- Action Message -->
            <div class="mb-8 p-6 bg-gray-50 rounded-lg border border-gray-200">
                <p class="text-gray-700 leading-relaxed">
                    <?php echo $actionMessage; ?>
                </p>
            </div>

            <!-- Buttons -->
            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <?php if ($showContinueButton && $continueUrl): ?>
                    <a href="<?php echo htmlspecialchars($continueUrl); ?>" class="px-8 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                        Return to Dashboard
                    </a>
                    <a href="dashboard.php" class="px-8 py-3 bg-gray-200 text-gray-900 rounded-lg hover:bg-gray-300 font-medium transition-all">
                        Try Again
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($continueUrl); ?>" class="px-8 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                        Return to Dashboard
                    </a>
                <?php endif; ?>
            </div>

            <!-- Help Text -->
            <div class="mt-12 pt-8 border-t border-gray-200">
                <p class="text-sm text-gray-600 mb-3">
                    Need help?
                </p>
                <p class="text-sm text-gray-600">
                    You can always manage your Stripe account from the <a href="connect-stripe.php" class="text-blue-600 hover:underline">Payouts</a> page,
                    or contact <a href="mailto:support@retainerlink.com" class="text-blue-600 hover:underline">support@retainerlink.com</a>
                </p>
            </div>
        </div>

        <!-- Info Boxes -->
        <div class="mt-12 grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- What Happens Next -->
            <div class="bg-white rounded-lg p-6 border border-gray-200">
                <h3 class="font-semibold text-gray-900 mb-3">📋 What Happens Next?</h3>
                <ul class="space-y-2 text-sm text-gray-700">
                    <li>✓ Stripe will verify your information</li>
                    <li>✓ You'll receive a confirmation email</li>
                    <li>✓ Your dashboard will show "Account Active"</li>
                    <li>✓ You can start creating retainers</li>
                </ul>
            </div>

            <!-- Verification Timeline -->
            <div class="bg-white rounded-lg p-6 border border-gray-200">
                <h3 class="font-semibold text-gray-900 mb-3">⏱️ Timeline</h3>
                <ul class="space-y-2 text-sm text-gray-700">
                    <li><strong>Bank Account:</strong> 5-10 min to add</li>
                    <li><strong>Initial Review:</strong> A few minutes to hours</li>
                    <li><strong>Full Verification:</strong> 3-5 business days</li>
                    <li><strong>Payouts Ready:</strong> Once verified</li>
                </ul>
            </div>
        </div>
    </div>
</body>
</html>
