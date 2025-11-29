<?php
/**
 * Logger Class
 * Centralized logging system for all errors, warnings, and info messages
 */

class Logger {
    private $pdo;
    private $logFile;
    private $environment;
    
    // Log levels
    const LEVEL_DEBUG = 'DEBUG';
    const LEVEL_INFO = 'INFO';
    const LEVEL_WARNING = 'WARNING';
    const LEVEL_ERROR = 'ERROR';
    const LEVEL_CRITICAL = 'CRITICAL';
    
    // Log categories
    const CATEGORY_PAYMENT = 'payment';
    const CATEGORY_PDF = 'pdf';
    const CATEGORY_AUTH = 'auth';
    const CATEGORY_STRIPE = 'stripe';
    const CATEGORY_WEBHOOK = 'webhook';
    const CATEGORY_EMAIL = 'email';
    const CATEGORY_DATABASE = 'database';
    const CATEGORY_GENERAL = 'general';

    public function __construct($pdo, $environment = 'production') {
        $this->pdo = $pdo;
        $this->environment = $environment;
        $this->logFile = __DIR__ . '/../logs/app.log';
        
        // Ensure logs directory exists
        if (!is_dir(dirname($this->logFile))) {
            mkdir(dirname($this->logFile), 0755, true);
        }
    }

    /**
     * Log a debug message (development only)
     */
    public function debug($message, $context = []) {
        return $this->log(self::LEVEL_DEBUG, $message, self::CATEGORY_GENERAL, $context);
    }

    /**
     * Log an info message
     */
    public function info($message, $category = self::CATEGORY_GENERAL, $context = []) {
        return $this->log(self::LEVEL_INFO, $message, $category, $context);
    }

    /**
     * Log a warning
     */
    public function warning($message, $category = self::CATEGORY_GENERAL, $context = []) {
        return $this->log(self::LEVEL_WARNING, $message, $category, $context);
    }

    /**
     * Log an error
     */
    public function error($message, $category = self::CATEGORY_GENERAL, $context = []) {
        return $this->log(self::LEVEL_ERROR, $message, $category, $context);
    }

    /**
     * Log a critical error (requires immediate attention)
     */
    public function critical($message, $category = self::CATEGORY_GENERAL, $context = []) {
        $this->log(self::LEVEL_CRITICAL, $message, $category, $context);
        // Send alert for critical errors
        $this->alertOnCritical($message, $category, $context);
    }

    /**
     * Payment-specific logging
     */
    public function logPaymentError($message, $context = []) {
        return $this->error($message, self::CATEGORY_PAYMENT, $context);
    }

    public function logPaymentInfo($message, $context = []) {
        return $this->info($message, self::CATEGORY_PAYMENT, $context);
    }

    /**
     * PDF-specific logging
     */
    public function logPdfError($message, $context = []) {
        return $this->error($message, self::CATEGORY_PDF, $context);
    }

    /**
     * Stripe-specific logging
     */
    public function logStripeError($message, $context = []) {
        return $this->error($message, self::CATEGORY_STRIPE, $context);
    }

    /**
     * Email-specific logging
     */
    public function logEmailError($message, $context = []) {
        return $this->error($message, self::CATEGORY_EMAIL, $context);
    }

    /**
     * Webhook-specific logging
     */
    public function logWebhookError($message, $context = []) {
        return $this->error($message, self::CATEGORY_WEBHOOK, $context);
    }

    /**
     * Core logging method
     */
    private function log($level, $message, $category, $context = []) {
        $timestamp = date('Y-m-d H:i:s');
        $contextJson = !empty($context) ? json_encode($context) : '';
        
        // Format log entry
        $logEntry = "[$timestamp] [$level] [$category] $message";
        if ($contextJson) {
            $logEntry .= " | Context: $contextJson";
        }
        $logEntry .= "\n";

        // Write to file
        $this->writeToFile($logEntry);

        // Write to database for admin dashboard
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO error_logs (level, category, message, context, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ');
            $stmt->execute([$level, $category, $message, $contextJson]);
        } catch (Exception $e) {
            // If database write fails, just log to file
            $this->writeToFile("Failed to write to error_logs table: " . $e->getMessage() . "\n");
        }

        return true;
    }

    /**
     * Write to log file with rotation
     */
    private function writeToFile($logEntry) {
        // Check file size and rotate if needed (10MB limit)
        if (file_exists($this->logFile) && filesize($this->logFile) > 10485760) {
            $this->rotateLog();
        }

        file_put_contents($this->logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Rotate log file when it gets too large
     */
    private function rotateLog() {
        $timestamp = date('Y-m-d_H-i-s');
        $rotatedFile = str_replace('.log', "_$timestamp.log", $this->logFile);
        
        if (rename($this->logFile, $rotatedFile)) {
            // Delete old rotated logs (keep only 7 days worth)
            $this->cleanOldLogs();
        }
    }

    /**
     * Clean up old rotated log files
     */
    private function cleanOldLogs() {
        $logDir = dirname($this->logFile);
        $pattern = basename($this->logFile, '.log') . '_*.log';
        
        foreach (glob($logDir . '/' . $pattern) as $file) {
            // Delete logs older than 7 days
            if (time() - filemtime($file) > 604800) {
                unlink($file);
            }
        }
    }

    /**
     * Send alert for critical errors (email to admin)
     */
    private function alertOnCritical($message, $category, $context) {
        // This will be called by the email service when ready
        // For now, just log - email alerts can be added later
        // TODO: Implement critical error alerts via email
    }

    /**
     * Get recent logs for admin dashboard
     */
    public static function getRecentLogs($pdo, $limit = 50, $category = null, $level = null) {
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

        try {
            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Clear logs older than specified days
     */
    public static function clearOldLogs($pdo, $days = 30) {
        try {
            $stmt = $pdo->prepare('
                DELETE FROM error_logs 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ');
            $stmt->execute([$days]);
            return $stmt->rowCount();
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Get log statistics for admin dashboard
     */
    public static function getLogStats($pdo) {
        try {
            $stmt = $pdo->prepare('
                SELECT 
                    COUNT(*) as total,
                    SUM(IF(level = "CRITICAL", 1, 0)) as critical_count,
                    SUM(IF(level = "ERROR", 1, 0)) as error_count,
                    SUM(IF(level = "WARNING", 1, 0)) as warning_count,
                    category,
                    level
                FROM error_logs
                WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
                GROUP BY category, level
                ORDER BY critical_count DESC, error_count DESC
            ');
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (Exception $e) {
            return [];
        }
    }
}
