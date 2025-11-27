<?php
/**
 * RetainerLink - Membership Checkout
 * Process subscription payment with Stripe
 */

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/utils.php';

requireLogin();
$user = getCurrentUser($pdo);

// Check if upgrade was initiated
if (!isset($_SESSION['upgrade_initiated'])) {
    header('Location: memberships.php');
    exit;
}

$error = '';
$priceId = $_SESSION['upgrade_price_id'] ?? STRIPE_PRO_PRICE_ID;

// Handle subscription
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subscribe'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired.';
    } else {
        // Load Stripe SDK
        require_once 'libs/stripe-php/init.php';
        
        \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

        try {
            // If user doesn't have a Stripe customer ID, create one
            if (empty($user['stripe_customer_id'])) {
                $customer = \Stripe\Customer::create([
                    'email' => $user['email'],
                    'name' => $user['name'],
                    'metadata' => [
                        'user_id' => $user['id']
                    ]
                ]);

                // Save customer ID
                $stmt = $pdo->prepare('UPDATE users SET stripe_customer_id = ? WHERE id = ?');
                $stmt->execute([$customer->id, $user['id']]);
            } else {
                $customer = \Stripe\Customer::retrieve($user['stripe_customer_id']);
            }

            // Create subscription with payment method
            $token = sanitizeInput($_POST['stripeToken'] ?? '');

            // Create subscription
            $subscription = \Stripe\Subscription::create([
                'customer' => $customer->id,
                'items' => [['price' => $priceId]],
                'payment_behavior' => 'default_incomplete',
                'payment_settings' => [
                    'save_default_payment_method' => 'on_subscription',
                ],
                'expand' => ['latest_invoice.payment_intent'],
            ]);

            // Update membership
            $stmt = $pdo->prepare('
                UPDATE memberships 
                SET tier = ?, stripe_subscription_id = ?, status = ?, current_period_start = NOW(), current_period_end = DATE_ADD(NOW(), INTERVAL 1 MONTH)
                WHERE user_id = ?
            ');
            $stmt->execute(['pro', $subscription->id, 'active', $user['id']]);

            // Update user tier
            $stmt = $pdo->prepare('UPDATE users SET membership_tier = ? WHERE id = ?');
            $stmt->execute(['pro', $user['id']]);

            // Log action
            logAudit($pdo, $user['id'], 'PRO_UPGRADED', 'memberships', $user['id'], [
                'stripe_subscription_id' => $subscription->id
            ]);

            unset($_SESSION['upgrade_initiated']);
            unset($_SESSION['upgrade_price_id']);

            $_SESSION['success'] = 'Welcome to Premium!';
            header('Location: dashboard.php');
            exit;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $error = 'Payment failed: ' . $e->getMessage();
            logError('Stripe subscription error', ['user_id' => $user['id'], 'error' => $e->getMessage()]);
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
    <title>Upgrade to Pro - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://js.stripe.com/v3/"></script>
</head>
<body class="bg-gray-50">
    <!-- Navigation -->
    <nav class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <h1 class="text-2xl font-light">RetainerLink</h1>
                <a href="memberships.php" class="text-gray-600 hover:text-gray-900">Back to Plans</a>
            </div>
        </div>
    </nav>

    <!-- Checkout -->
    <div class="min-h-screen flex items-center justify-center px-4 py-12">
        <div class="max-w-md w-full bg-white rounded-2xl shadow-lg p-8">
            <h2 class="text-3xl font-bold mb-2">Complete Your Upgrade</h2>
            <p class="text-gray-600 mb-8">Join thousands of legal professionals using RetainerLink Pro</p>

            <!-- Error Message -->
            <?php if ($error): ?>
                <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-red-700 font-medium text-sm"><?php echo htmlspecialchars($error); ?></p>
                </div>
            <?php endif; ?>

            <!-- Order Summary -->
            <div class="bg-gray-50 rounded-lg p-6 mb-8">
                <div class="flex justify-between items-center mb-2">
                    <span class="text-gray-600">Pro Plan (Monthly)</span>
                    <span class="font-bold">$29.00</span>
                </div>
                <div class="border-t border-gray-200 pt-4 mt-4 flex justify-between items-center">
                    <span class="font-bold text-lg">Total</span>
                    <span class="text-2xl font-bold text-green-600">$29.00</span>
                </div>
                <p class="text-xs text-gray-500 mt-4">Cancel anytime. No long-term commitment.</p>
            </div>

            <!-- Payment Form -->
            <form method="POST" id="checkout-form" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="subscribe" value="1">

                <!-- Cardholder Name -->
                <div>
                    <label class="block text-sm font-medium text-gray-900 mb-2">Full Name</label>
                    <input type="text" required value="<?php echo htmlspecialchars($user['name']); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>

                <!-- Email -->
                <div>
                    <label class="block text-sm font-medium text-gray-900 mb-2">Email</label>
                    <input type="email" required value="<?php echo htmlspecialchars($user['email']); ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500" readonly>
                </div>

                <!-- Stripe Card Element -->
                <div>
                    <label class="block text-sm font-medium text-gray-900 mb-2">Card Details</label>
                    <div id="stripe-element" class="px-4 py-3 border border-gray-300 rounded-lg"></div>
                    <div id="stripe-errors" class="text-red-600 text-sm mt-2"></div>
                </div>

                <!-- Agreement -->
                <div class="flex items-start gap-3">
                    <input type="checkbox" id="agree" required class="mt-1">
                    <label for="agree" class="text-sm text-gray-700">
                        I agree to the subscription terms and can cancel anytime.
                    </label>
                </div>

                <!-- Submit Button -->
                <button type="submit" id="submit-button" class="w-full py-4 px-6 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-bold rounded-lg hover:shadow-lg transition-all">
                    Subscribe Now - $29/month
                </button>
            </form>

            <!-- Trust -->
            <div class="mt-8 pt-8 border-t border-gray-200 flex items-center justify-center gap-2 text-sm text-gray-600">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/>
                </svg>
                <span>Secure payment by Stripe</span>
            </div>
        </div>
    </div>

    <script>
        const stripe = Stripe('<?php echo STRIPE_PUBLIC_KEY; ?>');
        const elements = stripe.elements();
        const cardElement = elements.create('card');
        cardElement.mount('#stripe-element');

        cardElement.addEventListener('change', (event) => {
            const displayError = document.getElementById('stripe-errors');
            if (event.error) {
                displayError.textContent = event.error.message;
            } else {
                displayError.textContent = '';
            }
        });

        const form = document.getElementById('checkout-form');
        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const submitButton = document.getElementById('submit-button');
            submitButton.disabled = true;
            submitButton.textContent = 'Processing...';

            const { token } = await stripe.createToken(cardElement);

            if (token.error) {
                document.getElementById('stripe-errors').textContent = token.error.message;
                submitButton.disabled = false;
                submitButton.textContent = 'Subscribe Now - $99/month';
            } else {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'stripeToken';
                input.value = token.id;
                form.appendChild(input);
                form.submit();
            }
        });
    </script>
</body>
</html>
