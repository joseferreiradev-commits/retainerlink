<?php
/**
 * Payouts Management Page
 * Allows experts to manage their Stripe Connect account and view payouts
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/StripeConnectVerifier.php';

// Require login
requireLogin();

// Get current user
$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: index.php');
    exit;
}

// Get Stripe status
$verifier = new StripeConnectVerifier();
$accountStatus = $verifier->getAccountStatus($user['stripe_connect_id']);
$detailedStatus = $verifier->getDetailedAccountStatus($user['stripe_connect_id']);

// Get payouts from database
$stmt = $pdo->prepare('
    SELECT 
        id,
        retainer_id,
        amount_cents,
        status,
        payout_date,
        created_at
    FROM payouts
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 50
');
$stmt->execute([$userId]);
$payouts = $stmt->fetchAll();

// Get earnings summary
$stmt = $pdo->prepare('
    SELECT 
        COUNT(*) as total_payouts,
        SUM(amount_cents) as total_earnings
    FROM payouts
    WHERE user_id = ? AND status = "completed"
');
$stmt->execute([$userId]);
$earnings = $stmt->fetch();

$totalPayouts = $earnings['total_payouts'] ?? 0;
$totalEarnings = $earnings['total_earnings'] ?? 0;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payouts & Earnings - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen">
        <!-- Navigation -->
        <nav class="bg-white shadow-sm border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex items-center">
                        <h1 class="text-xl font-semibold text-gray-900">RetainerLink</h1>
                    </div>
                    <div class="flex items-center gap-4">
                        <a href="dashboard.php" class="text-gray-600 hover:text-gray-900">
                            <i class="fas fa-home"></i> Dashboard
                        </a>
                        <a href="logout.php" class="text-gray-600 hover:text-gray-900">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Main Content -->
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
            <!-- Page Header -->
            <div class="mb-8">
                <h2 class="text-3xl font-bold text-gray-900">Payouts & Earnings</h2>
                <p class="text-gray-600 mt-2">Manage your Stripe account and view your earnings</p>
            </div>

            <!-- Earnings Summary -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <!-- Total Earnings -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm font-medium">Total Earnings</p>
                            <p class="text-2xl font-bold text-gray-900 mt-2">
                                $<?php echo number_format($totalEarnings / 100, 2); ?>
                            </p>
                        </div>
                        <div class="bg-green-100 rounded-full p-3">
                            <i class="fas fa-dollar-sign text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Total Payouts -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm font-medium">Total Payouts</p>
                            <p class="text-2xl font-bold text-gray-900 mt-2"><?php echo $totalPayouts; ?></p>
                        </div>
                        <div class="bg-blue-100 rounded-full p-3">
                            <i class="fas fa-arrow-right text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Account Status -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm font-medium">Account Status</p>
                            <p class="text-sm font-semibold mt-2">
                                <?php if ($detailedStatus['status'] === 'active'): ?>
                                    <span class="text-green-600">✓ Active</span>
                                <?php elseif ($detailedStatus['status'] === 'under_review'): ?>
                                    <span class="text-amber-600">⏳ Under Review</span>
                                <?php elseif ($detailedStatus['status'] === 'submission_required'): ?>
                                    <span class="text-blue-600">📋 Setup Required</span>
                                <?php else: ?>
                                    <span class="text-gray-600">❓ Unknown</span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="bg-purple-100 rounded-full p-3">
                            <i class="fas fa-stripe text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stripe Account Management -->
            <div class="bg-white rounded-lg shadow p-6 mb-8">
                <div class="flex items-start justify-between mb-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Stripe Account</h3>
                        <p class="text-gray-600 text-sm mt-1">Manage your connected Stripe account and view detailed transaction history</p>
                    </div>
                    <a href="https://dashboard.stripe.com/" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-all">
                        <i class="fas fa-external-link-alt"></i>
                        Visit Stripe Dashboard
                    </a>
                </div>
                
                <div class="bg-gray-50 rounded-lg p-4 border border-gray-200">
                    <p class="text-sm text-gray-600">
                        <strong>Account ID:</strong> <code class="bg-gray-100 px-2 py-1 rounded"><?php echo htmlspecialchars($user['stripe_connect_id']); ?></code>
                    </p>
                    <p class="text-sm text-gray-600 mt-2">
                        Click the button above to access your full Stripe dashboard where you can:
                    </p>
                    <ul class="text-sm text-gray-600 mt-3 space-y-1 ml-4">
                        <li>✓ View all transactions and payouts</li>
                        <li>✓ Manage bank account information</li>
                        <li>✓ Update business details</li>
                        <li>✓ View balance and payout schedule</li>
                        <li>✓ Contact Stripe support if needed</li>
                    </ul>
                </div>
            </div>

            <!-- Payout History -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-lg font-semibold text-gray-900">Payout History</h3>
                </div>

                <?php if (count($payouts) > 0): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Retainer ID</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Amount</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($payouts as $payout): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo date('M d, Y', strtotime($payout['created_at'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                            <code class="bg-gray-100 px-2 py-1 rounded text-xs"><?php echo htmlspecialchars($payout['retainer_id']); ?></code>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">
                                            $<?php echo number_format($payout['amount_cents'] / 100, 2); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <?php if ($payout['status'] === 'completed'): ?>
                                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                    <i class="fas fa-check-circle"></i> Completed
                                                </span>
                                            <?php elseif ($payout['status'] === 'pending'): ?>
                                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-medium bg-amber-100 text-amber-800">
                                                    <i class="fas fa-hourglass-end"></i> Pending
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                                    <?php echo ucfirst($payout['status']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="px-6 py-12 text-center">
                        <i class="fas fa-inbox text-4xl text-gray-300 mb-4"></i>
                        <p class="text-gray-600">No payouts yet. Create and complete a retainer to receive your first payout.</p>
                        <a href="dashboard.php" class="inline-block mt-4 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            Create a Retainer
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Help Section -->
            <div class="mt-8 bg-blue-50 border border-blue-200 rounded-lg p-6">
                <h3 class="text-lg font-semibold text-blue-900 mb-3">Need Help?</h3>
                <ul class="text-sm text-blue-800 space-y-2">
                    <li>• <strong>Questions about payouts?</strong> Visit the <a href="https://support.stripe.com/questions/when-do-i-get-paid" target="_blank" class="underline">Stripe Payout Documentation</a></li>
                    <li>• <strong>Account verification issues?</strong> Check your Stripe Dashboard for specific requirements</li>
                    <li>• <strong>Need to update banking info?</strong> Log into your Stripe Dashboard and go to Settings → Bank Account</li>
                </ul>
            </div>
        </div>
    </div>
</body>
</html>
