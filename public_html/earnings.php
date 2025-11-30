<?php
/**
 * RetainerLink - Transaction History
 * View all paid retainers and payout status
 */

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';
require_once '../includes/StripeConnectVerifier.php';

requireLogin();
$user = getCurrentUser($pdo);

// Check membership tier
\Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);
$isPremiumUser = isProWithStripeVerification($pdo, $user['id']);

// Get all paid retainers with payout info
$stmt = $pdo->prepare('
    SELECT 
        id,
        unique_link_id,
        attorney_email,
        case_name,
        amount_cents,
        status,
        payout_amount_cents,
        payout_status,
        payout_date,
        created_at,
        stripe_transaction_id
    FROM retainers
    WHERE user_id = ? AND status = "paid"
    ORDER BY created_at DESC
');
$stmt->execute([$user['id']]);
$transactions = $stmt->fetchAll();

// Check Stripe Connect status
$isConnected = !empty($user['stripe_connect_id']);
$stripeStatus = $user['stripe_connect_status'] ?? 'not_connected';
$verifier = new StripeConnectVerifier();
$statusBadge = $verifier->getStatusBadge($stripeStatus);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transactions - RetainerLink</title>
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
                    <a href="earnings.php" class="nav-link active text-gray-700 hover:text-gray-900 font-medium pb-4">Transactions</a>
                    <a href="connect-stripe.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4">Payouts</a>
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
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <!-- Page Header -->
        <div class="mb-8">
            <h2 class="text-4xl font-light mb-4">Transaction History</h2>
            <p class="text-xl text-gray-600">View all paid retainers and payout status</p>
        </div>

        <!-- Stripe Connect Status -->
        <?php if (!$isConnected): ?>
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-8 flex items-center justify-between">
                <div>
                    <p class="text-yellow-900 font-medium">Stripe Account Not Connected</p>
                    <p class="text-yellow-800 text-sm">Connect your Stripe account to receive automatic payouts</p>
                </div>
                <a href="connect-stripe.php" class="px-4 py-2 bg-yellow-600 text-white rounded hover:bg-yellow-700 font-medium whitespace-nowrap ml-4">Connect Now</a>
            </div>
        <?php else: ?>
            <div class="bg-white border rounded-lg p-4 mb-8">
                <div class="flex items-center gap-3">
                    <div class="px-3 py-1 rounded-full text-sm font-semibold <?php echo $statusBadge['class']; ?>">
                        <?php echo $statusBadge['badge']; ?>
                    </div>
                    <div>
                        <p class="font-medium text-gray-900">
                            <?php 
                            if ($stripeStatus === 'connected') {
                                echo '✓ Stripe Connected & Active';
                            } else {
                                echo htmlspecialchars($verifier->getStatusMessage($stripeStatus));
                            }
                            ?>
                        </p>
                        <?php if ($stripeStatus === 'pending_review'): ?>
                            <p class="text-sm text-yellow-700">Your account is under review (3-5 business days)</p>
                        <?php elseif ($stripeStatus === 'restricted'): ?>
                            <p class="text-sm text-red-700"><a href="https://dashboard.stripe.com/account/verification" target="_blank" class="underline font-semibold">View restrictions in Stripe dashboard</a></p>
                        <?php elseif ($stripeStatus !== 'connected'): ?>
                            <p class="text-sm text-gray-600">Payouts are transferred to your Stripe account</p>
                        <?php else: ?>
                            <p class="text-sm text-green-700">Payouts are transferred to your Stripe account</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Transactions Table -->
        <div class="bg-white rounded-lg shadow">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-100 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-900">Case Name</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-900">Attorney Email</th>
                            <th class="px-6 py-4 text-right text-sm font-semibold text-gray-900">Amount</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-900">Payout Status</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-900">Payout Date</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-900">Date Paid</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($transactions as $txn): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 text-sm text-gray-900 font-medium">
                                    <?php echo htmlspecialchars($txn['case_name']); ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600">
                                    <?php echo htmlspecialchars($txn['attorney_email']); ?>
                                </td>
                                <td class="px-6 py-4 text-right text-sm font-medium text-gray-900">
                                    <?php echo formatCurrency($txn['amount_cents']); ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php
                                    $status = $txn['payout_status'] ?: 'pending';
                                    $statusColors = [
                                        'completed' => 'bg-green-100 text-green-800',
                                        'processing' => 'bg-blue-100 text-blue-800',
                                        'pending' => 'bg-yellow-100 text-yellow-800',
                                        'failed' => 'bg-red-100 text-red-800'
                                    ];
                                    $color = $statusColors[$status] ?? 'bg-gray-100 text-gray-800';
                                    ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium <?php echo $color; ?>">
                                        <?php echo ucfirst($status); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600">
                                    <?php 
                                    if ($txn['payout_date']) {
                                        echo date('M d, Y', strtotime($txn['payout_date']));
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600">
                                    <?php echo date('M d, Y', strtotime($txn['created_at'])); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-gray-600">
                                    No transactions yet. <a href="dashboard.php" class="text-purple-600 hover:text-purple-700 font-medium">Create a retainer</a>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Help Text -->
        <div class="mt-8 bg-blue-50 border border-blue-200 rounded-lg p-6">
            <p class="text-blue-900 font-medium mb-2">How Payouts Work</p>
            <ul class="text-blue-800 text-sm space-y-2">
                <li>• <strong>Completed:</strong> Payment has been transferred to your Stripe account</li>
                <li>• <strong>Processing:</strong> Transfer is in progress</li>
                <li>• <strong>Pending:</strong> Your Stripe account is not connected. <a href="connect-stripe.php" class="underline font-medium">Connect now</a> to receive this payment</li>
                <li>• <strong>Failed:</strong> Transfer failed. Check your Stripe account or contact support</li>
            </ul>
        </div>
    </div>
</body>
</html>
