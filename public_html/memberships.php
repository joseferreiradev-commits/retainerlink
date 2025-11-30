<?php
/**
 * RetainerLink - Membership & Premium Upgrade
 * Stripe subscription integration
 */

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';

requireLogin();
$user = getCurrentUser($pdo);

// Verify Pro status with Stripe (sync database if needed)
isProWithStripeVerification($pdo, $user);
$user = getCurrentUser($pdo); // Refresh user data after verification

// Get membership info (refresh after verification)
$stmt = $pdo->prepare('SELECT * FROM memberships WHERE user_id = ?');
$stmt->execute([$user['id']]);
$membership = $stmt->fetch();

if (!$membership) {
    // Create free membership if doesn't exist
    $stmt = $pdo->prepare('INSERT INTO memberships (user_id, tier, status) VALUES (?, ?, ?)');
    $stmt->execute([$user['id'], 'free', 'active']);
    $membership = ['tier' => 'free', 'status' => 'active', 'stripe_subscription_id' => null];
}

$error = '';
$success = '';

// Handle upgrade
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upgrade'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired.';
    } else {
        if ($user['membership_tier'] === 'pro') {
            $error = 'You are already a Pro member.';
        } else {
            // Redirect to payment page
            $_SESSION['upgrade_initiated'] = true;
            $_SESSION['upgrade_price_id'] = STRIPE_PRO_PRICE_ID;
            
            header('Location: checkout.php');
            exit;
        }
    }
}

// Handle downgrade
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['downgrade'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired.';
    } else {
        if ($user['membership_tier'] !== 'pro') {
            $error = 'You are not currently a Pro member.';
        } else {
            // Cancel subscription on Stripe
            \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);
            
            try {
                // Get subscription ID from database
                $stmt = $pdo->prepare('SELECT stripe_subscription_id FROM memberships WHERE user_id = ?');
                $stmt->execute([$user['id']]);
                $membershipRecord = $stmt->fetch();
                
                if ($membershipRecord && !empty($membershipRecord['stripe_subscription_id'])) {
                    // Cancel subscription on Stripe
                    \Stripe\Subscription::retrieve($membershipRecord['stripe_subscription_id'])->cancel();
                    
                    // Update database
                    $downgradeStmt = $pdo->prepare('
                        UPDATE users SET membership_tier = ? WHERE id = ?
                    ');
                    $downgradeStmt->execute(['free', $user['id']]);
                    
                    $membershipStmt = $pdo->prepare('
                        UPDATE memberships SET tier = ?, status = ?, stripe_subscription_id = NULL, cancelled_at = NOW() WHERE user_id = ?
                    ');
                    $membershipStmt->execute(['free', 'cancelled', $user['id']]);
                    
                    // Log action
                    logAudit($pdo, $user['id'], 'PRO_DOWNGRADED', 'memberships', $user['id']);
                    
                    $success = 'You have been downgraded to the Free plan. Your Pro membership is now cancelled.';
                    
                    // Refresh user data
                    $user = getCurrentUser($pdo);
                    $stmt = $pdo->prepare('SELECT * FROM memberships WHERE user_id = ?');
                    $stmt->execute([$user['id']]);
                    $membership = $stmt->fetch();
                } else {
                    $error = 'No active subscription found to cancel.';
                }
            } catch (\Stripe\Exception\ApiErrorException $e) {
                $error = 'Failed to cancel subscription: ' . $e->getMessage();
                logError('Stripe downgrade error', ['user_id' => $user['id'], 'error' => $e->getMessage()]);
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
    <title>Premium Membership - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background: #f5f5f7;
        }
        .pricing-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .pricing-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }
        .pricing-card.featured {
            border: 2px solid #667eea;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <h1 class="text-2xl font-light">RetainerLink</h1>
                <div class="flex items-center gap-6">
                    <a href="dashboard.php" class="text-gray-600 hover:text-gray-900 font-medium">Back to Dashboard</a>
                    <a href="logout.php" class="text-gray-600 hover:text-gray-900">Sign Out</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <!-- Page Title -->
        <div class="text-center mb-12">
            <h2 class="text-4xl font-light mb-4">Choose Your Plan</h2>
            <p class="text-xl text-gray-600">Start for free. Upgrade to Pro to scale your retainer business.</p>
        </div>

        <!-- Error Message -->
        <?php if ($error): ?>
            <div class="mb-8 p-4 bg-red-50 border border-red-200 rounded-lg max-w-2xl mx-auto">
                <p class="text-red-700 font-medium"><?php echo htmlspecialchars($error); ?></p>
            </div>
        <?php endif; ?>

        <!-- Success Message -->
        <?php if ($success): ?>
            <div class="mb-8 p-4 bg-green-50 border border-green-200 rounded-lg max-w-2xl mx-auto">
                <p class="text-green-700 font-medium"><?php echo htmlspecialchars($success); ?></p>
            </div>
        <?php endif; ?>

        <!-- Current Status -->
        <div class="bg-white rounded-2xl shadow-sm p-8 mb-12">
            <h3 class="text-2xl font-light mb-4">Your Current Plan</h3>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-600 mb-1">Current Plan</p>
                    <p class="text-3xl font-bold capitalize"><?php echo htmlspecialchars($membership['tier']); ?></p>
                </div>
                <?php if ($membership['tier'] === 'pro'): ?>
                    <div class="flex items-center gap-2 text-green-600">
                        <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                        <span class="font-medium">Active</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pricing Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-12">
            <!-- Free Plan -->
            <div class="pricing-card bg-white rounded-2xl shadow-sm p-8">
                <h3 class="text-2xl font-bold mb-2">Free</h3>
                <p class="text-gray-600 mb-6">Perfect for getting started</p>
                
                <div class="mb-8">
                    <p class="text-5xl font-bold">$0<span class="text-lg text-gray-600">/month</span></p>
                </div>

                <ul class="space-y-4 mb-8">
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>1 Retainer Link (Lifetime Limit)</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>Standard Template Only</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>2.9% + 1% Platform Fee</span>
                    </li>
                </ul>

                <?php if ($membership['tier'] === 'free'): ?>
                    <button disabled class="w-full py-3 px-6 bg-gray-200 text-gray-700 font-medium rounded-lg cursor-not-allowed">
                        Current Plan
                    </button>
                <?php else: ?>
                    <form method="POST" onsubmit="return confirm('⚠️ IMPORTANT: Downgrading to Free means:\n\n• You can only accept payment for 1 retainer\n• Any unpaid retainers will NOT be payable\n• Attorneys will see an access denied message\n• You\'ll need to upgrade again or delete unpaid agreements\n\nContinue with downgrade?');" class="w-full">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="downgrade" value="1">
                        <button type="submit" class="w-full py-3 px-6 bg-gray-200 text-gray-700 font-medium rounded-lg hover:bg-gray-300 transition-all">
                            Downgrade to Free
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- Pro Plan -->
            <div class="pricing-card featured bg-gradient-to-br from-purple-50 to-blue-50 rounded-2xl shadow-sm p-8 border-2 border-purple-600">
                <div class="flex items-start justify-between mb-4">
                    <div>
                        <h3 class="text-2xl font-bold">Pro</h3>
                        <p class="text-gray-600">Everything you need to scale</p>
                    </div>
                    <span class="bg-purple-600 text-white text-xs font-bold px-3 py-1 rounded-full">POPULAR</span>
                </div>
                
                <div class="mb-8">
                    <p class="text-5xl font-bold">$29<span class="text-lg text-gray-600">/month</span></p>
                    <p class="text-sm text-gray-600 mt-2">Billed monthly, cancel anytime</p>
                </div>

                <ul class="space-y-4 mb-8">
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>Unlimited Links</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>Custom PDF Uploads</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>Custom Branding</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                        <span>2.9% Processing Fee</span>
                    </li>
                </ul>

                <?php if ($membership['tier'] === 'pro'): ?>
                    <button disabled class="w-full py-3 px-6 bg-gray-300 text-gray-700 font-medium rounded-lg cursor-not-allowed">
                        Current Plan
                    </button>
                <?php else: ?>
                    <form method="POST" class="space-y-3">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="upgrade" value="1">
                        <button type="submit" class="w-full py-3 px-6 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-bold rounded-lg hover:shadow-lg transition-all">
                            Get Paid Instantly
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- FAQ -->
        <div class="bg-white rounded-2xl shadow-sm p-8 max-w-4xl mx-auto">
            <h3 class="text-2xl font-light mb-8">Frequently Asked Questions</h3>
            
            <div class="space-y-6">
                <div>
                    <h4 class="font-bold text-gray-900 mb-2">Can I cancel anytime?</h4>
                    <p class="text-gray-600">Yes! Cancel your premium subscription anytime without penalties. You'll keep access through the end of your billing period.</p>
                </div>

                <div>
                    <h4 class="font-bold text-gray-900 mb-2">What payment methods do you accept?</h4>
                    <p class="text-gray-600">We accept all major credit cards, debit cards, and digital payment methods through our secure Stripe integration.</p>
                </div>

                <div>
                    <h4 class="font-bold text-gray-900 mb-2">Can I upgrade or downgrade anytime?</h4>
                    <p class="text-gray-600">Absolutely. Changes take effect immediately on your next billing cycle.</p>
                </div>

                <div>
                    <h4 class="font-bold text-gray-900 mb-2">Do you offer refunds?</h4>
                    <p class="text-gray-600">We offer a 14-day money-back guarantee if you're not satisfied with your premium subscription.</p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
