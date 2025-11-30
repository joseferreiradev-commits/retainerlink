<?php
/**
 * RetainerLink - Admin Dashboard
 * View retainers, payments, users, and analytics
 */

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/utils.php';
require_once '../../includes/Logger.php';

// Require admin role
$user = getCurrentUser($pdo);
if (!$user || !$user['is_admin']) {
    header('Location: ../index.php');
    exit;
}

$logger = new Logger($pdo);

// Get filter parameters
$filter = sanitizeInput($_GET['filter'] ?? 'all'); // all, draft, sent, paid, expired
$dateFrom = sanitizeInput($_GET['date_from'] ?? '');
$dateTo = sanitizeInput($_GET['date_to'] ?? '');
$searchEmail = sanitizeInput($_GET['search'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Build query based on filters
$where = [];
$params = [];

if ($filter !== 'all') {
    $where[] = 'r.status = ?';
    $params[] = $filter;
}

if (!empty($dateFrom)) {
    $where[] = 'DATE(r.created_at) >= ?';
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $where[] = 'DATE(r.created_at) <= ?';
    $params[] = $dateTo;
}

if (!empty($searchEmail)) {
    $where[] = '(r.attorney_email LIKE ? OR u.email LIKE ? OR u.name LIKE ?)';
    $searchTerm = "%$searchEmail%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Get total retainers for pagination
$countQuery = "SELECT COUNT(*) as count FROM retainers r LEFT JOIN users u ON r.user_id = u.id $whereClause";
$stmt = $pdo->prepare($countQuery);
$stmt->execute($params);
$totalRetainers = $stmt->fetch()['count'];
$totalPages = ceil($totalRetainers / $perPage);

// Get retainers with pagination
$query = "
    SELECT 
        r.*,
        u.name as expert_name,
        u.email as expert_email,
        u.membership_tier,
        COUNT(r.id) as retainer_count
    FROM retainers r
    LEFT JOIN users u ON r.user_id = u.id
    $whereClause
    GROUP BY r.id
    ORDER BY r.created_at DESC
    LIMIT ? OFFSET ?
";
$stmt = $pdo->prepare($query);
$stmt->execute(array_merge($params, [$perPage, $offset]));
$retainers = $stmt->fetchAll();

// Calculate analytics
$analyticsQuery = "
    SELECT 
        COUNT(DISTINCT r.id) as total_retainers,
        COUNT(DISTINCT CASE WHEN r.status = 'paid' THEN r.id END) as paid_retainers,
        COUNT(DISTINCT CASE WHEN r.status = 'draft' THEN r.id END) as draft_retainers,
        COUNT(DISTINCT CASE WHEN r.status = 'sent' THEN r.id END) as sent_retainers,
        SUM(CASE WHEN r.status = 'paid' THEN r.amount_cents ELSE 0 END) as total_revenue_cents,
        AVG(CASE WHEN r.status = 'paid' THEN r.amount_cents END) as avg_paid_retainer_cents,
        COUNT(DISTINCT u.id) as total_users,
        COUNT(DISTINCT CASE WHEN u.membership_tier = 'pro' THEN u.id END) as pro_users,
        COUNT(DISTINCT CASE WHEN u.membership_tier = 'free' THEN u.id END) as free_users
    FROM retainers r
    LEFT JOIN users u ON r.user_id = u.id
";
$stmt = $pdo->prepare($analyticsQuery);
$stmt->execute();
$analytics = $stmt->fetch();

// Get recent errors
$stmt = $pdo->prepare('
    SELECT id, level, category, message, context, created_at
    FROM error_logs
    ORDER BY created_at DESC
    LIMIT 10
');
$stmt->execute();
$recentErrors = $stmt->fetchAll();

// Get webhook statistics
$stmt = $pdo->prepare('
    SELECT 
        COUNT(*) as total_events,
        COUNT(CASE WHEN status = "success" THEN 1 END) as successful,
        COUNT(CASE WHEN status = "failed" THEN 1 END) as failed,
        COUNT(CASE WHEN status = "pending" THEN 1 END) as pending
    FROM webhook_events
');
$stmt->execute();
$webhookStats = $stmt->fetch();

// Get failed webhooks
$stmt = $pdo->prepare('
    SELECT * FROM webhook_dead_letter_queue
    ORDER BY created_at DESC
    LIMIT 5
');
$stmt->execute();
$failedWebhooks = $stmt->fetchAll();

$csrfToken = generateCSRFToken();
$totalRevenue = $analytics['total_revenue_cents'] ?? 0;
$avgRetainer = $analytics['avg_paid_retainer_cents'] ?? 0;
$conversionRate = $analytics['total_retainers'] > 0 
    ? round(($analytics['paid_retainers'] / $analytics['total_retainers']) * 100, 1)
    : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background: #f5f5f7; }
        .sidebar { background: #1f2937; }
        .stat-card { transition: transform 0.2s, box-shadow 0.2s; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(0,0,0,0.1); }
    </style>
</head>
<body class="bg-gray-50">
    <div class="flex h-screen">
        <!-- Sidebar -->
        <div class="sidebar w-64 text-white p-6 overflow-y-auto">
            <h1 class="text-2xl font-bold mb-8">RetainerLink Admin</h1>
            
            <nav class="space-y-3 mb-8">
                <a href="dashboard.php" class="block px-4 py-2 rounded-lg bg-blue-600 font-medium">
                    📊 Dashboard
                </a>
                <a href="error-logs.php" class="block px-4 py-2 rounded-lg hover:bg-gray-700 transition">
                    🔴 Error Logs
                </a>
                <a href="webhooks.php" class="block px-4 py-2 rounded-lg hover:bg-gray-700 transition">
                    🔗 Webhooks
                </a>
            </nav>

            <hr class="border-gray-600 mb-6">

            <div class="text-sm text-gray-400">
                <p class="mb-2"><strong>Logged in as:</strong></p>
                <p class="text-gray-300 mb-4"><?php echo htmlspecialchars($user['name']); ?></p>
                <a href="../logout.php" class="block px-4 py-2 rounded-lg hover:bg-gray-700 transition text-gray-300">
                    🚪 Logout
                </a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto">
            <div class="p-8">
                <!-- Header -->
                <div class="mb-8">
                    <h2 class="text-4xl font-light mb-2">Admin Dashboard</h2>
                    <p class="text-gray-600">System overview and analytics</p>
                </div>

                <!-- Analytics Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="stat-card bg-white rounded-lg p-6 shadow-sm border-l-4 border-blue-500">
                        <p class="text-gray-600 text-sm font-medium">Total Revenue</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2"><?php echo formatCurrency($totalRevenue); ?></p>
                        <p class="text-xs text-gray-500 mt-2"><?php echo $analytics['paid_retainers']; ?> paid retainers</p>
                    </div>

                    <div class="stat-card bg-white rounded-lg p-6 shadow-sm border-l-4 border-green-500">
                        <p class="text-gray-600 text-sm font-medium">Avg Retainer</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2"><?php echo formatCurrency($avgRetainer); ?></p>
                        <p class="text-xs text-gray-500 mt-2">Per paid agreement</p>
                    </div>

                    <div class="stat-card bg-white rounded-lg p-6 shadow-sm border-l-4 border-purple-500">
                        <p class="text-gray-600 text-sm font-medium">Conversion Rate</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2"><?php echo $conversionRate; ?>%</p>
                        <p class="text-xs text-gray-500 mt-2"><?php echo $analytics['paid_retainers']; ?> of <?php echo $analytics['total_retainers']; ?> signed</p>
                    </div>

                    <div class="stat-card bg-white rounded-lg p-6 shadow-sm border-l-4 border-yellow-500">
                        <p class="text-gray-600 text-sm font-medium">Total Users</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2"><?php echo $analytics['total_users']; ?></p>
                        <p class="text-xs text-gray-500 mt-2"><?php echo $analytics['pro_users']; ?> Pro · <?php echo $analytics['free_users']; ?> Free</p>
                    </div>
                </div>

                <!-- Webhook Status Alert -->
                <?php if ($webhookStats['failed'] > 0): ?>
                    <div class="mb-8 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <p class="text-red-700 font-medium">⚠️ Failed Webhooks Detected</p>
                        <p class="text-red-600 text-sm mt-1"><?php echo $webhookStats['failed']; ?> webhooks have failed processing. <a href="webhooks.php" class="underline font-semibold">View details</a></p>
                    </div>
                <?php endif; ?>

                <!-- Filters -->
                <div class="bg-white rounded-lg shadow-sm p-6 mb-8">
                    <h3 class="text-lg font-semibold mb-4">Filters</h3>
                    <form method="GET" class="flex flex-wrap gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                            <select name="filter" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                <option value="draft" <?php echo $filter === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                <option value="sent" <?php echo $filter === 'sent' ? 'selected' : ''; ?>>Sent</option>
                                <option value="paid" <?php echo $filter === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                <option value="expired" <?php echo $filter === 'expired' ? 'selected' : ''; ?>>Expired</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                            <input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                            <input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>

                        <div class="flex-1 min-w-64">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                            <input type="text" name="search" placeholder="Email or name..." value="<?php echo htmlspecialchars($searchEmail); ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>

                        <div class="flex items-end">
                            <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition">
                                Apply Filters
                            </button>
                            <a href="dashboard.php" class="ml-2 px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-medium transition">
                                Reset
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Retainers Table -->
                <div class="bg-white rounded-lg shadow-sm overflow-hidden mb-8">
                    <div class="p-6 border-b border-gray-200">
                        <h3 class="text-lg font-semibold">Retainers (<?php echo $totalRetainers; ?> total)</h3>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Case Name</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Expert</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Attorney</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Amount</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Status</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($retainers)): ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                                            No retainers found matching your filters
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($retainers as $retainer): ?>
                                        <tr class="border-b border-gray-200 hover:bg-gray-50 transition">
                                            <td class="px-6 py-4 text-sm text-gray-900 font-medium">
                                                <?php echo htmlspecialchars($retainer['case_name']); ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-700">
                                                <?php echo htmlspecialchars($retainer['expert_name'] ?? 'Unknown'); ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-700">
                                                <?php echo htmlspecialchars($retainer['attorney_email']); ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm font-medium text-gray-900">
                                                <?php echo formatCurrency($retainer['amount_cents']); ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm">
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold
                                                    <?php 
                                                    echo match($retainer['status']) {
                                                        'paid' => 'bg-green-100 text-green-800',
                                                        'sent' => 'bg-blue-100 text-blue-800',
                                                        'draft' => 'bg-gray-100 text-gray-800',
                                                        'expired' => 'bg-red-100 text-red-800',
                                                        default => 'bg-gray-100 text-gray-800'
                                                    };
                                                    ?>">
                                                    <?php echo ucfirst($retainer['status']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-700">
                                                <?php echo date('M d, Y', strtotime($retainer['created_at'])); ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm">
                                                <a href="../pay.php?id=<?php echo htmlspecialchars($retainer['unique_link_id']); ?>" target="_blank" class="text-blue-600 hover:text-blue-800 font-medium">
                                                    View Payment Link
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                            <p class="text-sm text-gray-600">
                                Page <strong><?php echo $page; ?></strong> of <strong><?php echo $totalPages; ?></strong>
                            </p>
                            <div class="flex gap-2">
                                <?php if ($page > 1): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition">
                                        ← Previous
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition">
                                        Next →
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Recent Errors -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                        <div class="p-6 border-b border-gray-200">
                            <h3 class="text-lg font-semibold">Recent Errors</h3>
                        </div>
                        <div class="divide-y divide-gray-200 max-h-96 overflow-y-auto">
                            <?php if (empty($recentErrors)): ?>
                                <p class="px-6 py-4 text-sm text-gray-500 text-center">No errors logged</p>
                            <?php else: ?>
                                <?php foreach ($recentErrors as $error): ?>
                                    <div class="px-6 py-4">
                                        <div class="flex items-start justify-between mb-2">
                                            <span class="text-xs font-semibold px-2 py-1 rounded
                                                <?php 
                                                echo match($error['level']) {
                                                    'CRITICAL' => 'bg-red-100 text-red-800',
                                                    'ERROR' => 'bg-orange-100 text-orange-800',
                                                    'WARNING' => 'bg-yellow-100 text-yellow-800',
                                                    'INFO' => 'bg-blue-100 text-blue-800',
                                                    default => 'bg-gray-100 text-gray-800'
                                                };
                                                ?>">
                                                <?php echo $error['level']; ?>
                                            </span>
                                            <span class="text-xs text-gray-500">
                                                <?php echo date('M d, g:i A', strtotime($error['created_at'])); ?>
                                            </span>
                                        </div>
                                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($error['category']); ?></p>
                                        <p class="text-xs text-gray-600 mt-1 line-clamp-2">
                                            <?php echo htmlspecialchars(substr($error['message'], 0, 100)); ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="p-4 border-t border-gray-200 bg-gray-50">
                            <a href="error-logs.php" class="text-sm text-blue-600 hover:text-blue-800 font-medium">
                                View All Error Logs →
                            </a>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                        <div class="p-6 border-b border-gray-200">
                            <h3 class="text-lg font-semibold">Failed Webhooks</h3>
                        </div>
                        <div class="divide-y divide-gray-200 max-h-96 overflow-y-auto">
                            <?php if (empty($failedWebhooks)): ?>
                                <p class="px-6 py-4 text-sm text-gray-500 text-center">No failed webhooks</p>
                            <?php else: ?>
                                <?php foreach ($failedWebhooks as $webhook): ?>
                                    <div class="px-6 py-4">
                                        <div class="flex items-start justify-between mb-2">
                                            <span class="text-xs font-semibold px-2 py-1 rounded bg-red-100 text-red-800">
                                                FAILED
                                            </span>
                                            <span class="text-xs text-gray-500">
                                                <?php echo date('M d, g:i A', strtotime($webhook['created_at'])); ?>
                                            </span>
                                        </div>
                                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($webhook['event_type']); ?></p>
                                        <p class="text-xs text-gray-600 mt-1 line-clamp-2">
                                            <?php echo htmlspecialchars(substr($webhook['error_message'] ?? 'Unknown error', 0, 100)); ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="p-4 border-t border-gray-200 bg-gray-50">
                            <a href="webhooks.php" class="text-sm text-blue-600 hover:text-blue-800 font-medium">
                                View Webhook Details →
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
