<?php
/**
 * Admin - Error Logs Dashboard
 * View and manage application error logs
 */

session_start();

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';

// Check admin access
requireLogin();

$pdo = getPDO();
$currentUser = getCurrentUser($pdo);

// Only admins or selected staff can view logs
$adminEmails = ['admin@retainerlink.com', 'support@retainerlink.com'];
if (!in_array($currentUser['email'], $adminEmails)) {
    die('Access Denied');
}

// Handle clear old logs
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'clear_old') {
        $daysOld = intval($_POST['days_old'] ?? 30);
        clearOldErrorLogs($pdo, $daysOld);
        redirectWithMessage('error-logs.php', "Cleared logs older than $daysOld days", 'success');
    }
}

// Filter options
$category = $_GET['category'] ?? null;
$level = $_GET['level'] ?? null;
$limit = intval($_GET['limit'] ?? 100);

// Get logs
$query = 'SELECT * FROM error_logs WHERE 1=1';
$params = [];

if ($category) {
    $query .= ' AND category = ?';
    $params[] = $category;
}

if ($level) {
    $query .= ' AND level = ?';
    $params[] = $level;
}

$query .= ' ORDER BY created_at DESC LIMIT ?';
$params[] = $limit;

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$statsStmt = $pdo->prepare("SELECT level, COUNT(*) as count FROM error_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) GROUP BY level");
$statsStmt->execute();
$stats = $statsStmt->fetchAll(PDO::FETCH_ASSOC);

// Get categories
$catStmt = $pdo->prepare("SELECT DISTINCT category FROM error_logs ORDER BY category");
$catStmt->execute();
$categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);

// Get levels
$levelStmt = $pdo->prepare("SELECT DISTINCT level FROM error_logs ORDER BY level");
$levelStmt->execute();
$levels = $levelStmt->fetchAll(PDO::FETCH_COLUMN);

$msg = getMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error Logs - RetainerLink Admin</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .error-logs-container {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            border-left: 4px solid #7c3aed;
        }
        
        .stat-card.critical {
            border-left-color: #dc2626;
        }
        
        .stat-card.error {
            border-left-color: #ea580c;
        }
        
        .stat-card.warning {
            border-left-color: #ca8a04;
        }
        
        .stat-card.info {
            border-left-color: #0284c7;
        }
        
        .stat-label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #1f2937;
            margin-top: 5px;
        }
        
        .filters {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
        }
        
        .filters select,
        .filters input {
            padding: 8px 12px;
            border: 1px solid #d1d5db;
            border-radius: 4px;
            font-size: 14px;
        }
        
        .filters button {
            padding: 8px 16px;
            background: #7c3aed;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .filters button:hover {
            background: #6d28d9;
        }
        
        .log-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        
        .log-table th {
            background: #f3f4f6;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .log-table td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .log-table tr:hover {
            background: #f9fafb;
        }
        
        .level-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 3px;
            font-weight: 500;
            font-size: 11px;
            text-transform: uppercase;
        }
        
        .level-critical {
            background: #fecaca;
            color: #991b1b;
        }
        
        .level-error {
            background: #fed7aa;
            color: #92400e;
        }
        
        .level-warning {
            background: #fef08a;
            color: #713f12;
        }
        
        .level-info {
            background: #bae6fd;
            color: #0c2d6b;
        }
        
        .level-debug {
            background: #e5e7eb;
            color: #374151;
        }
        
        .message-cell {
            max-width: 300px;
            word-break: break-word;
        }
        
        .context-btn {
            background: #e5e7eb;
            color: #1f2937;
            padding: 4px 8px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 11px;
        }
        
        .context-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
        }
        
        .context-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .context-modal-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .modal-close {
            float: right;
            cursor: pointer;
            font-size: 24px;
            color: #6b7280;
        }
        
        .modal-close:hover {
            color: #1f2937;
        }
        
        .context-json {
            background: #f3f4f6;
            padding: 10px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 12px;
            overflow-x: auto;
        }
        
        .action-buttons {
            margin-bottom: 20px;
        }
        
        .action-buttons button {
            padding: 10px 20px;
            margin-right: 10px;
            background: #7c3aed;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        
        .action-buttons button:hover {
            background: #6d28d9;
        }
        
        .action-buttons .danger {
            background: #dc2626;
        }
        
        .action-buttons .danger:hover {
            background: #b91c1c;
        }
    </style>
</head>
<body>
    <div class="container">
        <nav class="navbar">
            <div class="nav-brand">
                <h1><?php echo APP_NAME; ?> - Error Logs</h1>
            </div>
            <div class="nav-right">
                <span class="user-name"><?php echo htmlspecialchars($currentUser['first_name'] ?? 'Admin'); ?></span>
                <a href="../logout.php" class="nav-link">Sign Out</a>
            </div>
        </nav>

        <?php if ($msg['message']): ?>
            <div class="alert alert-<?php echo $msg['type']; ?>">
                <?php echo htmlspecialchars($msg['message']); ?>
            </div>
        <?php endif; ?>

        <div class="error-logs-container">
            <h2>Statistics (Last 24 Hours)</h2>
            <div class="stats-grid">
                <?php foreach ($stats as $stat): ?>
                    <div class="stat-card <?php echo strtolower($stat['level']); ?>">
                        <div class="stat-label"><?php echo htmlspecialchars($stat['level']); ?></div>
                        <div class="stat-value"><?php echo $stat['count']; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="error-logs-container">
            <h2>Filters</h2>
            <form method="GET" class="filters">
                <select name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php if ($category === $cat) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="level">
                    <option value="">All Levels</option>
                    <?php foreach ($levels as $lev): ?>
                        <option value="<?php echo htmlspecialchars($lev); ?>" <?php if ($level === $lev) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($lev); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="number" name="limit" value="<?php echo $limit; ?>" min="10" max="500" placeholder="Limit">
                <button type="submit">Filter</button>
            </form>
        </div>

        <div class="error-logs-container">
            <h2>Error Logs</h2>
            <div class="action-buttons">
                <button onclick="confirmClearOldLogs()">Clear Old Logs</button>
            </div>

            <?php if (empty($logs)): ?>
                <p>No logs found.</p>
            <?php else: ?>
                <table class="log-table">
                    <thead>
                        <tr>
                            <th>Level</th>
                            <th>Message</th>
                            <th>Category</th>
                            <th>Context</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td>
                                    <span class="level-badge level-<?php echo strtolower($log['level']); ?>">
                                        <?php echo htmlspecialchars($log['level']); ?>
                                    </span>
                                </td>
                                <td class="message-cell"><?php echo htmlspecialchars($log['message']); ?></td>
                                <td><?php echo htmlspecialchars($log['category']); ?></td>
                                <td>
                                    <?php if (!empty($log['context'])): ?>
                                        <button class="context-btn" onclick="showContext(<?php echo htmlspecialchars(json_encode($log['context'])); ?>)">View</button>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo formatDate($log['created_at'], 'M d, H:i'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <div id="contextModal" class="context-modal">
        <div class="context-modal-content">
            <span class="modal-close" onclick="closeContext()">&times;</span>
            <h3>Context Data</h3>
            <div id="contextData" class="context-json"></div>
        </div>
    </div>

    <script>
        function showContext(context) {
            try {
                const contextStr = typeof context === 'string' ? context : JSON.stringify(context, null, 2);
                document.getElementById('contextData').textContent = contextStr;
                document.getElementById('contextModal').classList.add('active');
            } catch (e) {
                alert('Could not parse context data');
            }
        }

        function closeContext() {
            document.getElementById('contextModal').classList.remove('active');
        }

        function confirmClearOldLogs() {
            const days = prompt('Delete logs older than (days):', '30');
            if (days !== null && days > 0) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="clear_old"><input type="hidden" name="days_old" value="' + days + '">';
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modal on outside click
        document.getElementById('contextModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeContext();
            }
        });
    </script>
</body>
</html>
