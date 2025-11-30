<?php
/**
 * Webhook Monitoring Dashboard
 * Admin view for webhook processing, retry queue, and dead letter queue
 */

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/utils.php';
require_once '../../includes/WebhookHandler.php';
require_once '../../includes/Logger.php';

requireLogin();

// Only admin can view
$currentUser = getCurrentUser($pdo);
if (!$currentUser['is_admin']) {
    die('Access denied');
}

$logger = new Logger($pdo);
$webhookHandler = new WebhookHandler($pdo, $logger);

// Get statistics
$stats = $webhookHandler->getStatistics();
$queueLag = $webhookHandler->getQueueLagSeconds();

// Get recent events
$filter = $_GET['filter'] ?? 'all';
$perPage = 25;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$whereClause = '';
$params = [];

if ($filter === 'pending') {
    $whereClause = 'WHERE status = ?';
    $params[] = 'pending';
} elseif ($filter === 'failed') {
    $whereClause = 'WHERE status = ?';
    $params[] = 'failed';
} elseif ($filter === 'errors') {
    $whereClause = 'WHERE status IN (?, ?)';
    $params[] = 'failed';
    $params[] = 'processing';
}

// Get total count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM webhook_events $whereClause");
$countStmt->execute($params);
$totalCount = $countStmt->fetchColumn();
$totalPages = ceil($totalCount / $perPage);

// Get events
$stmt = $pdo->prepare("
    SELECT * FROM webhook_events 
    $whereClause
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
");
$stmt->execute(array_merge($params, [$perPage, $offset]));
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get dead letter queue
$dlqStmt = $pdo->prepare('
    SELECT * FROM webhook_dead_letter_queue 
    ORDER BY created_at DESC 
    LIMIT 10
');
$dlqStmt->execute();
$deadLetterQueue = $dlqStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Webhook Monitoring - RetainerLink Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 0.375rem;
            font-size: 0.875rem;
            font-weight: 500;
        }
        .status-pending { background-color: #fef3c7; color: #92400e; }
        .status-processing { background-color: #dbeafe; color: #1e40af; }
        .status-success { background-color: #dcfce7; color: #166534; }
        .status-failed { background-color: #fee2e2; color: #991b1b; }
        
        .metric-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            padding: 1.5rem;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Header -->
    <header class="bg-white border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            <div class="flex items-center justify-between">
                <h1 class="text-3xl font-bold text-gray-900">Webhook Monitoring</h1>
                <a href="dashboard.php" class="text-blue-600 hover:text-blue-700">← Back to Dashboard</a>
            </div>
        </div>
    </header>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        
        <!-- Status Alert -->
        <?php if ($queueLag > 300): ?>
        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
            <div class="flex items-start">
                <svg class="w-5 h-5 text-red-600 mt-0.5 mr-3" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
                <div>
                    <h3 class="font-semibold text-red-900">Webhook Queue Lag</h3>
                    <p class="text-red-800 text-sm mt-1">The webhook queue is lagging by <?php echo gmdate('i:s', $queueLag); ?>. Check for processing errors.</p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Key Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
            <div class="metric-card">
                <div class="text-sm text-gray-600">Total Events (24h)</div>
                <div class="text-3xl font-bold text-gray-900 mt-2"><?php echo $stats['total'] ?? 0; ?></div>
            </div>
            <div class="metric-card">
                <div class="text-sm text-gray-600">Successful</div>
                <div class="text-3xl font-bold text-green-600 mt-2"><?php echo $stats['success_count'] ?? 0; ?></div>
            </div>
            <div class="metric-card">
                <div class="text-sm text-gray-600">Pending</div>
                <div class="text-3xl font-bold text-yellow-600 mt-2"><?php echo $stats['pending_count'] ?? 0; ?></div>
            </div>
            <div class="metric-card">
                <div class="text-sm text-gray-600">Processing</div>
                <div class="text-3xl font-bold text-blue-600 mt-2"><?php echo $stats['processing_count'] ?? 0; ?></div>
            </div>
            <div class="metric-card">
                <div class="text-sm text-gray-600">Failed</div>
                <div class="text-3xl font-bold text-red-600 mt-2"><?php echo $stats['failed_count'] ?? 0; ?></div>
            </div>
        </div>

        <!-- Queue Lag -->
        <div class="metric-card mb-8">
            <div class="text-sm text-gray-600">Queue Lag Time</div>
            <div class="text-2xl font-bold text-gray-900 mt-2">
                <?php echo $queueLag > 0 ? gmdate('H:i:s', $queueLag) : '0s'; ?>
                <span class="text-sm text-gray-500">(oldest pending event age)</span>
            </div>
            <?php if ($queueLag > 300): ?>
            <p class="text-red-600 text-sm mt-2">⚠️ Queue lag exceeds 5 minutes - investigate immediately</p>
            <?php elseif ($queueLag > 60): ?>
            <p class="text-yellow-600 text-sm mt-2">⚠️ Queue lag exceeds 1 minute - monitor closely</p>
            <?php else: ?>
            <p class="text-green-600 text-sm mt-2">✓ Queue lag is acceptable</p>
            <?php endif; ?>
        </div>

        <!-- Filters -->
        <div class="mb-6 flex gap-2">
            <a href="?filter=all" class="px-4 py-2 rounded <?php echo $filter === 'all' ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 border border-gray-200'; ?>">All Events</a>
            <a href="?filter=pending" class="px-4 py-2 rounded <?php echo $filter === 'pending' ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 border border-gray-200'; ?>">Pending</a>
            <a href="?filter=failed" class="px-4 py-2 rounded <?php echo $filter === 'failed' ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 border border-gray-200'; ?>">Failed</a>
            <a href="?filter=errors" class="px-4 py-2 rounded <?php echo $filter === 'errors' ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 border border-gray-200'; ?>">Errors</a>
        </div>

        <!-- Recent Events Table -->
        <div class="bg-white rounded-lg border border-gray-200 mb-8">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Event Type</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Resource</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Status</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Retries</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($events as $event): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-3 text-sm text-gray-900"><?php echo htmlspecialchars($event['event_type']); ?></td>
                            <td class="px-6 py-3 text-sm text-gray-900 font-mono text-xs"><?php echo htmlspecialchars(substr($event['resource_id'], 0, 20) . '...'); ?></td>
                            <td class="px-6 py-3 text-sm">
                                <span class="status-badge status-<?php echo $event['status']; ?>">
                                    <?php echo ucfirst($event['status']); ?>
                                </span>
                            </td>
                            <td class="px-6 py-3 text-sm text-gray-900">
                                <?php echo $event['retry_count']; ?>/<?php echo $event['max_retries']; ?>
                            </td>
                            <td class="px-6 py-3 text-sm text-gray-600">
                                <?php echo date('M d, H:i:s', strtotime($event['created_at'])); ?>
                            </td>
                            <td class="px-6 py-3 text-sm">
                                <button onclick="showEventDetails('<?php echo htmlspecialchars(json_encode($event)); ?>')" class="text-blue-600 hover:text-blue-700 font-medium">
                                    Details
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                <span class="text-sm text-gray-600">Page <?php echo $page; ?> of <?php echo $totalPages; ?> (<?php echo $totalCount; ?> total)</span>
                <div class="flex gap-2">
                    <?php if ($page > 1): ?>
                    <a href="?filter=<?php echo htmlspecialchars($filter); ?>&page=<?php echo $page - 1; ?>" class="px-3 py-1 border border-gray-200 rounded text-gray-700 hover:bg-gray-50">← Previous</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                    <a href="?filter=<?php echo htmlspecialchars($filter); ?>&page=<?php echo $page + 1; ?>" class="px-3 py-1 border border-gray-200 rounded text-gray-700 hover:bg-gray-50">Next →</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Dead Letter Queue -->
        <?php if (!empty($deadLetterQueue)): ?>
        <div class="bg-white rounded-lg border border-red-200 mb-8">
            <div class="px-6 py-4 bg-red-50 border-b border-red-200">
                <h2 class="text-lg font-semibold text-red-900">Dead Letter Queue</h2>
                <p class="text-sm text-red-800 mt-1">Events that exceeded max retries and need manual intervention</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Event Type</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Resource</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Error</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Created</th>
                            <th class="px-6 py-3 text-left text-sm font-semibold text-gray-700">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($deadLetterQueue as $dlq): ?>
                        <tr>
                            <td class="px-6 py-3 text-sm text-gray-900"><?php echo htmlspecialchars($dlq['event_type']); ?></td>
                            <td class="px-6 py-3 text-sm text-gray-900 font-mono text-xs"><?php echo htmlspecialchars(substr($dlq['resource_id'], 0, 20) . '...'); ?></td>
                            <td class="px-6 py-3 text-sm text-red-600 max-w-xs truncate"><?php echo htmlspecialchars($dlq['error_message']); ?></td>
                            <td class="px-6 py-3 text-sm text-gray-600">
                                <?php echo date('M d, H:i:s', strtotime($dlq['created_at'])); ?>
                            </td>
                            <td class="px-6 py-3 text-sm">
                                <button onclick="showDLQDetails('<?php echo htmlspecialchars(json_encode($dlq)); ?>')" class="text-blue-600 hover:text-blue-700 font-medium">
                                    Details
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- Detail Modal -->
    <div id="detail-modal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-lg max-w-2xl w-full max-h-96 overflow-y-auto">
            <div class="sticky top-0 bg-gray-50 px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h3 class="text-lg font-semibold">Event Details</h3>
                <button onclick="document.getElementById('detail-modal').classList.add('hidden')" class="text-gray-500 hover:text-gray-700">✕</button>
            </div>
            <pre id="detail-content" class="px-6 py-4 text-sm bg-gray-50 overflow-x-auto"></pre>
        </div>
    </div>

    <script>
        function showEventDetails(json) {
            const event = JSON.parse(json);
            const content = document.getElementById('detail-content');
            content.textContent = JSON.stringify(event, null, 2);
            document.getElementById('detail-modal').classList.remove('hidden');
        }

        function showDLQDetails(json) {
            const event = JSON.parse(json);
            const content = document.getElementById('detail-content');
            content.textContent = JSON.stringify(event, null, 2);
            document.getElementById('detail-modal').classList.remove('hidden');
        }

        document.getElementById('detail-modal').addEventListener('click', (e) => {
            if (e.target === document.getElementById('detail-modal')) {
                document.getElementById('detail-modal').classList.add('hidden');
            }
        });
    </script>
</body>
</html>
