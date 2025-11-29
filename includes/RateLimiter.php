<?php
/**
 * RateLimiter - Payment Processing Rate Limiting
 * Prevents brute force attacks and duplicate charges
 */

require_once __DIR__ . '/Logger.php';

class RateLimiter {
    private $pdo;
    private $logger;
    
    // Rate limit constants
    const MAX_ATTEMPTS_PER_HOUR = 3;        // Max 3 payment attempts per retainer per hour
    const ATTEMPT_TIMEOUT_SECONDS = 3600;   // 1 hour window
    const FORM_SUBMIT_COOLDOWN = 5;         // Minimum 5 seconds between form submissions
    const SESSION_TIMEOUT = 1800;           // 30 minutes
    
    public function __construct($pdo, $logger = null) {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }
    
    /**
     * Check if payment attempt is allowed for this retainer
     * Returns array with 'allowed' and 'remaining_attempts' and 'wait_until' if not allowed
     */
    public function checkPaymentAttempt($linkId, $ipAddress) {
        try {
            // Get recent payment attempts for this retainer in the last hour
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*) as attempt_count, MAX(attempted_at) as last_attempt
                FROM payment_attempts
                WHERE link_id = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ' . self::ATTEMPT_TIMEOUT_SECONDS . ' SECOND)
            ');
            $stmt->execute([$linkId]);
            $result = $stmt->fetch();
            
            $attemptCount = $result['attempt_count'] ?? 0;
            $lastAttempt = $result['last_attempt'];
            
            // If max attempts reached
            if ($attemptCount >= self::MAX_ATTEMPTS_PER_HOUR) {
                $waitUntil = strtotime($lastAttempt) + self::ATTEMPT_TIMEOUT_SECONDS;
                
                if ($this->logger) {
                    $this->logger->warning(
                        "Payment rate limit exceeded for retainer",
                        Logger::CATEGORY_PAYMENT,
                        [
                            'link_id' => $linkId,
                            'attempt_count' => $attemptCount,
                            'ip_address' => $ipAddress,
                            'max_allowed' => self::MAX_ATTEMPTS_PER_HOUR,
                            'wait_until' => date('Y-m-d H:i:s', $waitUntil)
                        ]
                    );
                }
                
                return [
                    'allowed' => false,
                    'attempt_count' => $attemptCount,
                    'max_attempts' => self::MAX_ATTEMPTS_PER_HOUR,
                    'wait_seconds' => max(0, $waitUntil - time()),
                    'retry_after' => date('g:i A', $waitUntil),
                    'message' => 'Too many payment attempts. Please wait before trying again.'
                ];
            }
            
            // Record this attempt
            $stmt = $this->pdo->prepare('
                INSERT INTO payment_attempts (link_id, ip_address, attempted_at)
                VALUES (?, ?, NOW())
            ');
            $stmt->execute([$linkId, $ipAddress]);
            
            if ($this->logger) {
                $this->logger->info(
                    "Payment attempt recorded",
                    Logger::CATEGORY_PAYMENT,
                    [
                        'link_id' => $linkId,
                        'ip_address' => $ipAddress,
                        'attempt_number' => $attemptCount + 1,
                        'max_allowed' => self::MAX_ATTEMPTS_PER_HOUR
                    ]
                );
            }
            
            return [
                'allowed' => true,
                'attempt_count' => $attemptCount + 1,
                'max_attempts' => self::MAX_ATTEMPTS_PER_HOUR,
                'remaining_attempts' => self::MAX_ATTEMPTS_PER_HOUR - ($attemptCount + 1)
            ];
            
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error(
                    "Rate limit check failed",
                    Logger::CATEGORY_PAYMENT,
                    ['link_id' => $linkId, 'error' => $e->getMessage()]
                );
            }
            // If check fails, allow the attempt (don't block legitimate traffic)
            return ['allowed' => true];
        }
    }
    
    /**
     * Check if a payment session is expired
     * Sessions expire after 30 minutes of inactivity
     */
    public function checkSessionTimeout($linkId, $lastActivity) {
        try {
            $secondsInactive = time() - strtotime($lastActivity);
            
            if ($secondsInactive > self::SESSION_TIMEOUT) {
                if ($this->logger) {
                    $this->logger->info(
                        "Payment session expired",
                        Logger::CATEGORY_PAYMENT,
                        [
                            'link_id' => $linkId,
                            'inactive_seconds' => $secondsInactive,
                            'timeout_seconds' => self::SESSION_TIMEOUT
                        ]
                    );
                }
                
                return [
                    'expired' => true,
                    'message' => 'Your payment session has expired due to inactivity. Please refresh and try again.'
                ];
            }
            
            return ['expired' => false];
            
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error(
                    "Session timeout check failed",
                    Logger::CATEGORY_PAYMENT,
                    ['link_id' => $linkId, 'error' => $e->getMessage()]
                );
            }
            return ['expired' => false];
        }
    }
    
    /**
     * Get remaining attempts for display on UI
     */
    public function getRemainingAttempts($linkId) {
        try {
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*) as attempt_count
                FROM payment_attempts
                WHERE link_id = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ' . self::ATTEMPT_TIMEOUT_SECONDS . ' SECOND)
            ');
            $stmt->execute([$linkId]);
            $result = $stmt->fetch();
            
            $attemptCount = $result['attempt_count'] ?? 0;
            return max(0, self::MAX_ATTEMPTS_PER_HOUR - $attemptCount);
            
        } catch (Exception $e) {
            return self::MAX_ATTEMPTS_PER_HOUR;
        }
    }
    
    /**
     * Clear old payment attempt records (cleanup)
     * Call this periodically to prevent table growth
     */
    public function cleanupOldAttempts($daysOld = 7) {
        try {
            $stmt = $this->pdo->prepare('
                DELETE FROM payment_attempts
                WHERE attempted_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ');
            $stmt->execute([$daysOld]);
            
            $deletedCount = $stmt->rowCount();
            
            if ($this->logger && $deletedCount > 0) {
                $this->logger->info(
                    "Cleaned up old payment attempts",
                    Logger::CATEGORY_PAYMENT,
                    ['deleted_count' => $deletedCount, 'older_than_days' => $daysOld]
                );
            }
            
            return ['deleted_count' => $deletedCount];
            
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error(
                    "Cleanup of old payment attempts failed",
                    Logger::CATEGORY_PAYMENT,
                    ['error' => $e->getMessage()]
                );
            }
            return ['deleted_count' => 0, 'error' => $e->getMessage()];
        }
    }
}
?>
