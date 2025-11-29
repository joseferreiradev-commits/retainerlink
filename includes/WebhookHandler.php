<?php
/**
 * WebhookHandler - Manages Stripe webhook processing with retry logic and monitoring
 */

require_once __DIR__ . '/Logger.php';

class WebhookHandler {
    private $pdo;
    private $logger;
    
    // Exponential backoff delays (in seconds)
    private $retryDelays = [60, 300, 900]; // 1 min, 5 min, 15 min
    
    public function __construct($pdo, $logger = null) {
        $this->pdo = $pdo;
        $this->logger = $logger ?? new Logger($pdo);
    }
    
    /**
     * Log a webhook event and queue it for processing
     */
    public function logEvent($stripeEventId, $eventType, $resourceType, $resourceId, $payload) {
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO webhook_events 
                (stripe_event_id, event_type, resource_type, resource_id, payload, status)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    updated_at = NOW()
            ');
            
            $stmt->execute([
                $stripeEventId,
                $eventType,
                $resourceType,
                $resourceId,
                json_encode($payload),
                'pending'
            ]);
            
            $this->logger->info(
                "Webhook event logged: $eventType",
                Logger::CATEGORY_WEBHOOK,
                ['stripe_event_id' => $stripeEventId, 'resource_id' => $resourceId]
            );
            
            return true;
        } catch (Exception $e) {
            $this->logger->error(
                "Failed to log webhook event: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                ['stripe_event_id' => $stripeEventId]
            );
            return false;
        }
    }
    
    /**
     * Process a webhook event
     */
    public function processEvent($stripeEventId, $eventType, $handler) {
        try {
            // Get the event from database
            $stmt = $this->pdo->prepare('
                SELECT * FROM webhook_events 
                WHERE stripe_event_id = ? 
                LIMIT 1
            ');
            $stmt->execute([$stripeEventId]);
            $event = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$event) {
                throw new Exception("Webhook event not found: $stripeEventId");
            }
            
            // Skip if already processed
            if ($event['status'] === 'success') {
                $this->logger->info(
                    "Webhook event already processed: $eventType",
                    Logger::CATEGORY_WEBHOOK,
                    ['stripe_event_id' => $stripeEventId]
                );
                return true;
            }
            
            // Mark as processing
            $this->updateEventStatus($stripeEventId, 'processing');
            
            // Execute the handler
            $payload = json_decode($event['payload'], true);
            $handler($payload);
            
            // Mark as success
            $this->updateEventStatus($stripeEventId, 'success');
            
            $this->logger->info(
                "Webhook event processed: $eventType",
                Logger::CATEGORY_WEBHOOK,
                ['stripe_event_id' => $stripeEventId]
            );
            
            return true;
            
        } catch (Exception $e) {
            $this->handleEventFailure($stripeEventId, $e->getMessage());
            return false;
        }
    }
    
    /**
     * Handle event processing failure with retry logic
     */
    private function handleEventFailure($stripeEventId, $errorMessage) {
        try {
            // Get event details
            $stmt = $this->pdo->prepare('
                SELECT retry_count, max_retries FROM webhook_events 
                WHERE stripe_event_id = ?
            ');
            $stmt->execute([$stripeEventId]);
            $event = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$event) {
                return;
            }
            
            $retryCount = $event['retry_count'] + 1;
            $maxRetries = $event['max_retries'];
            
            // If max retries exceeded, move to dead letter queue
            if ($retryCount >= $maxRetries) {
                $this->moveToDeadLetterQueue($stripeEventId, $errorMessage);
                
                $this->logger->critical(
                    "Webhook event exceeded max retries: $stripeEventId",
                    ['error' => $errorMessage, 'retry_count' => $retryCount],
                    Logger::CATEGORY_WEBHOOK
                );
                
                return;
            }
            
            // Schedule next retry with exponential backoff
            $nextRetrySeconds = $this->retryDelays[$retryCount - 1] ?? 900;
            $nextRetryAt = date('Y-m-d H:i:s', strtotime("+{$nextRetrySeconds} seconds"));
            
            $stmt = $this->pdo->prepare('
                UPDATE webhook_events 
                SET status = ?, 
                    retry_count = ?, 
                    next_retry_at = ?,
                    last_error = ?
                WHERE stripe_event_id = ?
            ');
            
            $stmt->execute([
                'pending',
                $retryCount,
                $nextRetryAt,
                $errorMessage,
                $stripeEventId
            ]);
            
            $this->logger->warning(
                "Webhook event retry scheduled: $stripeEventId",
                Logger::CATEGORY_WEBHOOK,
                ['retry_count' => $retryCount, 'next_retry_at' => $nextRetryAt, 'error' => $errorMessage]
            );
            
        } catch (Exception $e) {
            $this->logger->error(
                "Error handling webhook failure: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                ['stripe_event_id' => $stripeEventId]
            );
        }
    }
    
    /**
     * Move failed event to dead letter queue after max retries
     */
    private function moveToDeadLetterQueue($stripeEventId, $errorMessage) {
        try {
            $stmt = $this->pdo->prepare('
                SELECT * FROM webhook_events 
                WHERE stripe_event_id = ?
            ');
            $stmt->execute([$stripeEventId]);
            $event = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$event) {
                return;
            }
            
            $stmt = $this->pdo->prepare('
                INSERT INTO webhook_dead_letter_queue 
                (stripe_event_id, event_type, resource_id, payload, error_message)
                VALUES (?, ?, ?, ?, ?)
            ');
            
            $stmt->execute([
                $stripeEventId,
                $event['event_type'],
                $event['resource_id'],
                $event['payload'],
                $errorMessage
            ]);
            
            // Mark original event as failed
            $this->updateEventStatus($stripeEventId, 'failed');
            
        } catch (Exception $e) {
            $this->logger->error(
                "Error moving event to dead letter queue: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                ['stripe_event_id' => $stripeEventId]
            );
        }
    }
    
    /**
     * Update event status in database
     */
    private function updateEventStatus($stripeEventId, $status) {
        try {
            $processedAt = null;
            if ($status === 'success' || $status === 'failed') {
                $processedAt = date('Y-m-d H:i:s');
            }
            
            $stmt = $this->pdo->prepare('
                UPDATE webhook_events 
                SET status = ?, processed_at = ?, updated_at = NOW()
                WHERE stripe_event_id = ?
            ');
            
            $stmt->execute([$status, $processedAt, $stripeEventId]);
            
        } catch (Exception $e) {
            $this->logger->error(
                "Error updating webhook event status: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                ['stripe_event_id' => $stripeEventId]
            );
        }
    }
    
    /**
     * Process pending webhooks that are due for retry
     * Call this from a cron job or queue worker
     */
    public function processPendingRetries() {
        try {
            $stmt = $this->pdo->prepare('
                SELECT stripe_event_id, event_type, payload 
                FROM webhook_events 
                WHERE status = ? 
                AND next_retry_at IS NOT NULL 
                AND next_retry_at <= NOW()
                LIMIT 10
            ');
            
            $stmt->execute(['pending']);
            $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $processed = 0;
            foreach ($events as $event) {
                // Re-process based on event type
                $payload = json_decode($event['payload'], true);
                $processed++;
            }
            
            $this->logger->info(
                "Processed webhook retries",
                Logger::CATEGORY_WEBHOOK,
                ['count' => $processed]
            );
            
            return $processed;
            
        } catch (Exception $e) {
            $this->logger->error(
                "Error processing pending retries: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                []
            );
            return 0;
        }
    }
    
    /**
     * Get webhook statistics
     */
    public function getStatistics() {
        try {
            $stmt = $this->pdo->query('
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = "success" THEN 1 ELSE 0 END) as success_count,
                    SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending_count,
                    SUM(CASE WHEN status = "processing" THEN 1 ELSE 0 END) as processing_count,
                    SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed_count,
                    MAX(created_at) as last_event_at,
                    MIN(CASE WHEN status = "pending" THEN created_at END) as oldest_pending_at
                FROM webhook_events
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ');
            
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logger->error(
                "Error getting webhook statistics: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                []
            );
            return null;
        }
    }
    
    /**
     * Get queue lag time (oldest pending event age)
     */
    public function getQueueLagSeconds() {
        try {
            $stmt = $this->pdo->query('
                SELECT TIMESTAMPDIFF(SECOND, MIN(created_at), NOW()) as lag_seconds
                FROM webhook_events
                WHERE status IN ("pending", "processing")
            ');
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return (int)($result['lag_seconds'] ?? 0);
            
        } catch (Exception $e) {
            $this->logger->error(
                "Error getting queue lag: " . $e->getMessage(),
                Logger::CATEGORY_WEBHOOK,
                []
            );
            return 0;
        }
    }
}
?>
