<?php
/**
 * RetainerLink - Stripe Connect OAuth Handler
 * Experts connect their Stripe account to receive payouts
 */

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/utils.php';
require_once 'includes/Logger.php';
require_once 'includes/StripeConnectVerifier.php';
require_once 'libs/stripe-php/init.php';

requireLogin();
$user = getCurrentUser($pdo);
$logger = new Logger($pdo);

// Check membership tier
\Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);
$isPremiumUser = isProWithStripeVerification($pdo, $user['id']);

$error = '';
$success = '';

// Handle manual connection (for testing)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual_connect'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired.';
    } else {
        $stripeConnectId = sanitizeInput($_POST['stripe_connect_id'] ?? '');
        
        if (empty($stripeConnectId)) {
            $error = 'Stripe Connect ID is required.';
        } elseif (!preg_match('/^acct_[a-zA-Z0-9]{15,}$/', $stripeConnectId)) {
            $error = 'Invalid Stripe Connect ID format. Must start with "acct_"';
        } else {
            // Verify account status
            $verifier = new StripeConnectVerifier($logger);
            $verifyResult = $verifier->verifyAccount($stripeConnectId);
            
            if ($verifyResult['success']) {
                // Store verification result
                $stmt = $pdo->prepare('
                    UPDATE users 
                    SET stripe_connect_id = ?, stripe_connect_status = ?, stripe_verification_checked = NOW()
                    WHERE id = ?
                ');
                $stmt->execute([$stripeConnectId, $verifyResult['status'], $user['id']]);

                $_SESSION['stripe_status'] = $verifyResult['status'];
                $_SESSION['stripe_verification'] = $verifyResult;
                
                $logger->info(
                    'Stripe Connect account verified after manual connection',
                    Logger::CATEGORY_STRIPE,
                    ['stripe_connect_id' => $stripeConnectId, 'status' => $verifyResult['status']]
                );

                logAudit($pdo, $user['id'], 'STRIPE_CONNECT_LINKED', 'users', $user['id'], [
                    'stripe_connect_id' => $stripeConnectId,
                    'method' => 'manual_test',
                    'verification_status' => $verifyResult['status']
                ]);

                header('Location: connect-stripe.php?status_view=1');
                exit;
            } else {
                $error = 'Could not verify Stripe account: ' . $verifyResult['message'];
                $logger->error(
                    'Stripe Connect verification failed during manual connection',
                    Logger::CATEGORY_STRIPE,
                    ['stripe_connect_id' => $stripeConnectId, 'error' => $verifyResult['error'] ?? '']
                );
            }
        }
    }
}

// Handle OAuth callback from Stripe
if (isset($_GET['code']) && isset($_GET['state'])) {
    if (!verifyCSRFToken($_GET['state'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

        try {
            // Exchange authorization code for access token
            $response = \Stripe\OAuth::token([
                'grant_type' => 'authorization_code',
                'code' => $_GET['code']
            ]);

            if ($response && isset($response->stripe_user_id)) {
                // Verify account status after OAuth
                $verifier = new StripeConnectVerifier($logger);
                $verifyResult = $verifier->verifyAccount($response->stripe_user_id);
                
                // Update user with Stripe Connect account and status
                $stmt = $pdo->prepare('
                    UPDATE users 
                    SET stripe_connect_id = ?, stripe_connect_status = ?, stripe_verification_checked = NOW()
                    WHERE id = ?
                ');
                $stmt->execute([$response->stripe_user_id, $verifyResult['status'], $user['id']]);

                $_SESSION['stripe_status'] = $verifyResult['status'];
                $_SESSION['stripe_verification'] = $verifyResult;
                
                $logger->info(
                    'Stripe Connect account verified after OAuth',
                    Logger::CATEGORY_STRIPE,
                    ['stripe_connect_id' => $response->stripe_user_id, 'status' => $verifyResult['status']]
                );

                logAudit($pdo, $user['id'], 'STRIPE_CONNECT_LINKED', 'users', $user['id'], [
                    'stripe_connect_id' => $response->stripe_user_id,
                    'verification_status' => $verifyResult['status']
                ]);

                header('Location: connect-stripe.php?status_view=1');
                exit;
            }
        } catch (\Stripe\Exception\OAuthErrorException $e) {
            $error = 'Failed to connect Stripe account: ' . htmlspecialchars($e->getMessage());
            $logger->error(
                'Stripe Connect OAuth error',
                Logger::CATEGORY_STRIPE,
                ['user_id' => $user['id'], 'error' => $e->getMessage()]
            );
        }
    }
}

// Handle disconnect request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['disconnect'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired.';
    } else {
        $stmt = $pdo->prepare('
            UPDATE users 
            SET stripe_connect_id = NULL, stripe_connect_status = ?
            WHERE id = ?
        ');
        $stmt->execute(['disconnected', $user['id']]);

        $_SESSION['success'] = 'Stripe account disconnected.';
        logAudit($pdo, $user['id'], 'STRIPE_CONNECT_DISCONNECTED', 'users', $user['id'], []);

        header('Location: dashboard.php');
        exit;
    }
}

$csrfToken = generateCSRFToken();
$isConnected = !empty($user['stripe_connect_id']);
$stripeVerification = $_SESSION['stripe_verification'] ?? null;
$stripeStatus = $_SESSION['stripe_status'] ?? $user['stripe_connect_status'] ?? null;
$showStatusView = isset($_GET['status_view']) && $_GET['status_view'] === '1';

// Generate Stripe Connect button URL
$stripeConnectUrl = '';
$useOAuth = false;

// Enable OAuth if we have a valid Client ID
if (STRIPE_CONNECT_CLIENT_ID !== 'ca_test_YOUR_CLIENT_ID_HERE' && strpos(STRIPE_CONNECT_CLIENT_ID, 'ca_') === 0) {
    $useOAuth = true;
    $stripeConnectUrl = 'https://connect.stripe.com/oauth/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => STRIPE_CONNECT_CLIENT_ID,
        'scope' => 'read_write',
        'state' => $csrfToken,
        'stripe_user[email]' => $user['email'],
        'stripe_user[url]' => APP_URL,
        'stripe_user[country]' => 'US',
        'suggested_capabilities' => implode(',', [
            'transfers',
        ])
    ]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stripe Payout Account - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background: #f5f5f7;
        }
        .nav-link.active {
            color: #667eea;
            border-bottom: 2px solid #667eea;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Navigation -->
    <nav class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <h1 class="text-2xl font-light">RetainerLink</h1>
                </div>
                <div class="flex items-center gap-6">
                    <a href="dashboard.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4">Dashboard</a>
                    <a href="earnings.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4">Transactions</a>
                    <a href="connect-stripe.php" class="nav-link active text-gray-700 hover:text-gray-900 font-medium pb-4">Payouts</a>
                    <a href="memberships.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4 <?php echo !$isPremiumUser ? 'bg-yellow-100 text-yellow-700 px-3 py-1 rounded-full' : ''; ?>">
                        <?php echo !$isPremiumUser ? 'Upgrade' : 'Pro'; ?>
                    </a>
                    <div class="flex items-center gap-3 border-l border-gray-200 pl-6">
                        <div class="text-right">
                            <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($user['name']); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($user['email']); ?></p>
                        </div>
                        <a href="logout.php" class="ml-4 text-gray-600 hover:text-gray-900">Sign Out</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <!-- Page Title -->
        <div class="mb-12">
            <h2 class="text-4xl font-light mb-4">Payout Settings</h2>
            <p class="text-xl text-gray-600">Connect your Stripe account to receive payments directly. Actual payout history and amounts are shown in <a href="earnings.php" class="text-purple-600 hover:text-purple-700 font-medium">Transactions</a>.</p>
        </div>

        <!-- Error Message -->
        <?php if ($error): ?>
            <div class="mb-8 p-4 bg-red-50 border border-red-200 rounded-lg">
                <p class="text-red-700 font-medium"><?php echo htmlspecialchars($error); ?></p>
            </div>
        <?php endif; ?>

        <!-- Success Message -->
        <?php if ($success): ?>
            <div class="mb-8 p-4 bg-green-50 border border-green-200 rounded-lg">
                <p class="text-green-700 font-medium"><?php echo htmlspecialchars($success); ?></p>
            </div>
        <?php endif; ?>

        <!-- Stripe Verification Status View -->
        <?php if ($showStatusView && $stripeVerification): ?>
            <div class="mb-8 p-6 bg-white border rounded-lg <?php echo $stripeVerification['success'] ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50'; ?>">
                <div class="flex items-start gap-4">
                    <div>
                        <?php 
                        $verifier = new StripeConnectVerifier();
                        $badgeInfo = $verifier->getStatusBadge($stripeVerification['status']);
                        ?>
                        <div class="mb-4 inline-flex items-center gap-2 px-3 py-2 rounded-full <?php echo $badgeInfo['class']; ?>">
                            <span class="font-semibold text-sm"><?php echo $badgeInfo['badge']; ?></span>
                        </div>
                        <h3 class="text-xl font-bold mb-2 <?php echo $stripeVerification['success'] ? 'text-green-900' : 'text-red-900'; ?>">
                            <?php echo htmlspecialchars($stripeVerification['message']); ?>
                        </h3>
                        <p class="<?php echo $stripeVerification['success'] ? 'text-green-800' : 'text-red-800'; ?> mb-4">
                            <?php echo htmlspecialchars($stripeVerification['recommendation']); ?>
                        </p>

                        <?php if (!empty($stripeVerification['restrictions'])): ?>
                            <div class="mt-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                                <h4 class="font-bold text-yellow-900 mb-2">Required Information:</h4>
                                <ul class="text-sm text-yellow-800 space-y-1">
                                    <?php foreach ($stripeVerification['restrictions'] as $key => $items): ?>
                                        <li>• <strong><?php echo ucfirst(str_replace('_', ' ', $key)); ?>:</strong>
                                            <?php if (is_array($items)): ?>
                                                <?php echo htmlspecialchars(implode(', ', $items)); ?>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($items); ?>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <div class="mt-6 flex gap-3">
                            <a href="dashboard.php" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                                Go to Dashboard
                            </a>
                            <a href="https://dashboard.stripe.com/account/verification" target="_blank" class="px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-medium">
                                Stripe Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Connection Status Card -->
        <div class="bg-white rounded-2xl shadow-sm p-8 mb-12">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-2xl font-light mb-4">Connection Status</h3>
                    <?php if ($isConnected): ?>
                        <?php
                        $verifier = new StripeConnectVerifier();
                        $badgeInfo = $verifier->getStatusBadge($stripeStatus);
                        ?>
                        <div class="flex items-center gap-3 mb-6">
                            <div class="px-4 py-2 rounded-full <?php echo $badgeInfo['class']; ?> font-semibold">
                                <?php echo $badgeInfo['badge']; ?>
                            </div>
                        </div>
                        <p class="text-gray-600 mb-6">
                            <?php 
                            if ($stripeVerification && isset($stripeVerification['message'])) {
                                echo htmlspecialchars($stripeVerification['message']);
                            } else {
                                echo 'Your Stripe account is connected.';
                            }
                            ?>
                        </p>
                        
                        <!-- Connected Account Details -->
                        <div class="bg-gray-50 rounded-lg p-4 mb-6 space-y-2">
                            <p class="text-sm text-gray-600"><strong>Stripe Connect ID:</strong> <code class="bg-gray-100 px-2 py-1 rounded text-xs"><?php echo htmlspecialchars(substr($user['stripe_connect_id'], 0, 20) . '...'); ?></code></p>
                            <p class="text-sm text-gray-600"><strong>Status:</strong> <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $stripeStatus ?? 'unknown'))); ?></p>
                            <p class="text-sm text-gray-600"><strong>Total Earnings:</strong> <?php echo formatCurrency($user['total_earnings_cents']); ?></p>
                            <?php if (!empty($user['stripe_verification_checked'])): ?>
                                <p class="text-sm text-gray-600"><strong>Last Verified:</strong> <?php echo date('M d, Y g:i A', strtotime($user['stripe_verification_checked'])); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Status-specific alerts -->
                        <?php if ($stripeStatus === 'pending_review'): ?>
                            <div class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                                <p class="text-yellow-800 text-sm"><strong>⏳ Your account is under review.</strong> This typically takes 3-5 business days. Stripe should send you an email when verification is complete.</p>
                            </div>
                        <?php elseif ($stripeStatus === 'restricted'): ?>
                            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                                <p class="text-red-800 text-sm"><strong>✗ Your account has limitations.</strong> <a href="https://dashboard.stripe.com/account/verification" target="_blank" class="underline font-semibold">View details in Stripe dashboard</a> or contact Stripe support.</p>
                            </div>
                        <?php endif; ?>

                        <!-- Disconnect Form -->
                        <form method="POST" class="inline">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                            <input type="hidden" name="disconnect" value="1">
                            <button type="submit" onclick="return confirm('Are you sure you want to disconnect your Stripe account?')" class="px-6 py-2 bg-red-50 text-red-600 border border-red-200 rounded-lg hover:bg-red-100 font-medium">
                                Disconnect Account
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="flex items-center gap-3 mb-6">
                            <div class="w-3 h-3 bg-gray-400 rounded-full"></div>
                            <span class="text-lg font-medium text-gray-700">Not Connected</span>
                        </div>
                        <p class="text-gray-600 mb-8">Connect your Stripe account to start receiving payments from attorneys immediately after they sign agreements.</p>
                        
                        <!-- Testing Mode: Manual Connection (for development) -->
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-6 mb-8">
                            <h4 class="font-bold text-blue-900 mb-3">✅ Connect Your Stripe Account (Testing)</h4>
                            <p class="text-blue-800 text-sm mb-4">Enter your Stripe Account ID to connect and start receiving payments:</p>
                            <form method="POST" class="space-y-3">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="manual_connect" value="1">
                                <div>
                                    <label class="block text-sm font-medium text-blue-900 mb-2">Your Stripe Account ID</label>
                                    <input 
                                        type="text" 
                                        name="stripe_connect_id" 
                                        placeholder="acct_1234567890abcdef"
                                        value="<?php echo htmlspecialchars(STRIPE_CONNECT_CLIENT_ID === 'ca_test_YOUR_CLIENT_ID_HERE' ? '' : STRIPE_CONNECT_CLIENT_ID); ?>"
                                        class="w-full px-4 py-2 border border-blue-300 rounded-lg text-sm font-mono"
                                        required>
                                    <p class="text-xs text-blue-700 mt-2">Get your Account ID from: <a href="https://dashboard.stripe.com/settings/account" target="_blank" class="underline">dashboard.stripe.com/settings/account</a></p>
                                </div>
                                <button type="submit" class="w-full px-4 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-bold text-sm">
                                    Connect Stripe Account
                                </button>
                            </form>
                        </div>
                        
                        <!-- Connect Button -->
                        <?php if ($useOAuth && !empty($stripeConnectUrl)): ?>
                            <a href="<?php echo htmlspecialchars($stripeConnectUrl); ?>" class="inline-block px-8 py-4 bg-gradient-to-r from-purple-600 to-blue-600 text-white font-bold rounded-lg hover:shadow-lg transition-all">
                                <svg class="w-5 h-5 inline-block mr-2" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10.293 3.293a1 1 0 011.414 0l6 6a1 1 0 010 1.414l-6 6a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-4.293-4.293a1 1 0 010-1.414z" clip-rule="evenodd"/>
                                </svg>
                                Connect with Stripe (OAuth)
                            </a>
                        <?php else: ?>
                            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-4">
                                <p class="text-red-700 font-medium mb-2">⚠️ OAuth Not Configured</p>
                                <p class="text-red-600 text-sm mb-3">Debug: Client ID = <?php echo htmlspecialchars(STRIPE_CONNECT_CLIENT_ID); ?></p>
                                <p class="text-red-600 text-sm mb-3">useOAuth = <?php echo $useOAuth ? 'true' : 'false'; ?>, URL empty = <?php echo empty($stripeConnectUrl) ? 'true' : 'false'; ?></p>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Information Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-12">
            <!-- How It Works -->
            <div class="bg-white rounded-2xl shadow-sm p-8">
                <h3 class="text-xl font-bold mb-6 flex items-center gap-2">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                    How It Works
                </h3>
                <ol class="space-y-4">
                    <li class="flex gap-4">
                        <span class="flex-shrink-0 w-8 h-8 flex items-center justify-center bg-purple-100 text-purple-600 rounded-full font-bold text-sm">1</span>
                        <div>
                            <p class="font-medium text-gray-900">Connect Your Account</p>
                            <p class="text-sm text-gray-600">Click the button above to link your Stripe account securely</p>
                        </div>
                    </li>
                    <li class="flex gap-4">
                        <span class="flex-shrink-0 w-8 h-8 flex items-center justify-center bg-purple-100 text-purple-600 rounded-full font-bold text-sm">2</span>
                        <div>
                            <p class="font-medium text-gray-900">Attorney Pays</p>
                            <p class="text-sm text-gray-600">Attorneys sign agreements and pay directly through your retainer</p>
                        </div>
                    </li>
                    <li class="flex gap-4">
                        <span class="flex-shrink-0 w-8 h-8 flex items-center justify-center bg-purple-100 text-purple-600 rounded-full font-bold text-sm">3</span>
                        <div>
                            <p class="font-medium text-gray-900">Instant Payout</p>
                            <p class="text-sm text-gray-600">Funds are automatically transferred to your Stripe account</p>
                        </div>
                    </li>
                </ol>
            </div>

            <!-- Fees & Details -->
            <div class="bg-white rounded-2xl shadow-sm p-8">
                <h3 class="text-xl font-bold mb-6 flex items-center gap-2">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    Fees & Details
                </h3>
                <div class="space-y-4">
                    <div class="flex justify-between items-center pb-4 border-b border-gray-200">
                        <span class="text-gray-600">Stripe Processing</span>
                        <span class="font-medium">3% + 30¢</span>
                    </div>
                    <div class="flex justify-between items-center pb-4 border-b border-gray-200">
                        <span class="text-gray-600">RetainerLink Platform Fee</span>
                        <span class="font-medium">0% (Pro) or 1% (Free)</span>
                    </div>
                    <div class="flex justify-between items-center pb-4 border-b border-gray-200">
                        <span class="text-gray-600">Your Payout</span>
                        <span class="font-bold text-green-600">95.0% - 96.0%*</span>
                    </div>
                    <p class="text-xs text-gray-600 mt-4">*Based on membership tier. Free tier: 3% Stripe + 1% platform fee = 95.0% payout. Pro tier: 3% Stripe only = 96.0% payout.</p>
                    <p class="text-sm text-gray-600 mt-6">Funds are transferred daily to your connected Stripe account. Payouts typically arrive within 1-2 business days depending on your bank.</p>
                </div>
            </div>
        </div>

        <!-- Security & Support -->
        <div class="bg-blue-50 border border-blue-200 rounded-2xl p-8">
            <h3 class="text-xl font-bold mb-4 flex items-center gap-2 text-blue-900">
                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/>
                </svg>
                Secure & Trusted
            </h3>
            <p class="text-blue-900 mb-4">We use Stripe's official OAuth connection to securely link your account. Stripe is a PCI-DSS Level 1 certified payment processor trusted by millions of businesses worldwide.</p>
            <p class="text-sm text-blue-800">Your banking information is never shared with RetainerLink. You maintain full control of your Stripe account and can disconnect anytime.</p>
        </div>
    </div>
</body>
</html>