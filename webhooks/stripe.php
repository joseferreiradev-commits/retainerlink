<?php
/**
 * Stripe Webhook Handler with Retry Logic and Monitoring
 * 
 * This file handles webhook events from Stripe with redundancy protection
 * Add this URL to Stripe Dashboard → Webhooks
 * Events: payment_intent.succeeded, charge.failed, customer.subscription.deleted, customer.subscription.updated
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/WebhookHandler.php';
require_once __DIR__ . '/../includes/Logger.php';

// Initialize handler
$logger = new Logger();
$webhookHandler = new WebhookHandler($pdo, $logger);

// Get webhook signature from headers
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$body = file_get_contents('php://input');

// Verify webhook signature
try {
    // Load Stripe SDK (via Composer autoloader in config/database.php)
    
    // Verify the webhook signature
    if (defined('STRIPE_WEBHOOK_SECRET') && !empty(STRIPE_WEBHOOK_SECRET)) {
        $event = \Stripe\Webhook::constructEvent(
            $body,
            $sig_header,
            STRIPE_WEBHOOK_SECRET
        );
    } else {
        // If webhook secret not configured, just parse the JSON
        $event = json_decode($body, true);
    }
    
    $eventId = $event['id'] ?? null;
    $eventType = $event['type'] ?? null;
    
    if (!$eventId || !$eventType) {
        throw new Exception('Invalid event: missing id or type');
    }
    
    // Log the webhook event
    $resourceType = $eventType ? explode('.', $eventType)[0] : 'unknown';
    $resourceId = $event['data']['object']['id'] ?? null;
    
    if (!$resourceId) {
        throw new Exception('Invalid event: missing resource id');
    }
    
    // Store event in database for retry processing
    $webhookHandler->logEvent($eventId, $eventType, $resourceType, $resourceId, $event['data']['object']);
    
    // Process event based on type
    switch ($eventType) {
        case 'payment_intent.succeeded':
            $webhookHandler->processEvent($eventId, $eventType, function($object) {
                handlePaymentSuccess($object);
            });
            break;
            
        case 'charge.failed':
            $webhookHandler->processEvent($eventId, $eventType, function($object) {
                handleChargeFailed($object);
            });
            break;
            
        case 'customer.subscription.deleted':
        case 'customer.subscription.canceled':
            $webhookHandler->processEvent($eventId, $eventType, function($object) {
                handleSubscriptionCancelled($object);
            });
            break;
            
        case 'customer.subscription.updated':
            $webhookHandler->processEvent($eventId, $eventType, function($object) {
                handleSubscriptionUpdated($object);
            });
            break;
            
        default:
            // Unknown event type - log but don't fail
            $logger->info("Unknown webhook event type: $eventType", Logger::CATEGORY_WEBHOOK, ['event_id' => $eventId]);
    }
    
    http_response_code(200);
    echo json_encode(['status' => 'success', 'event_id' => $eventId]);
    
} catch (\Stripe\Exception\SignatureVerificationException $e) {
    http_response_code(400);
    $logger->warning('Invalid webhook signature', Logger::CATEGORY_WEBHOOK, ['error' => $e->getMessage()]);
    echo json_encode(['error' => 'Invalid signature']);
    
} catch (Exception $e) {
    http_response_code(400);
    $logger->error('Webhook processing error: ' . $e->getMessage(), Logger::CATEGORY_WEBHOOK, []);
    echo json_encode(['error' => $e->getMessage()]);
}

function handlePaymentSuccess($payment) {
    global $pdo, $logger;
    
    try {
        // Payment succeeded - log it
        $logger->info('Payment succeeded via webhook', Logger::CATEGORY_PAYMENT,
            ['payment_id' => $payment['id']]
        );
        
        // Additional logic can be added here if needed
        
    } catch (Exception $e) {
        $logger->error('Error handling payment success: ' . $e->getMessage(), Logger::CATEGORY_PAYMENT,
            ['payment_id' => $payment['id']]
        );
        throw $e;
    }
}

function handleChargeFailed($charge) {
    global $pdo, $logger;
    
    try {
        // Log charge failure
        $logger->warning('Charge failed via webhook', Logger::CATEGORY_PAYMENT,
            ['charge_id' => $charge['id'], 'reason' => $charge['failure_message'] ?? 'unknown']
        );
        
        // Additional logic can be added here if needed
        
    } catch (Exception $e) {
        $logger->error('Error handling charge failure: ' . $e->getMessage(), Logger::CATEGORY_PAYMENT,
            ['charge_id' => $charge['id']]
        );
        throw $e;
    }
}

function handleSubscriptionCancelled($subscription) {
    global $pdo, $logger;
    
    try {
        // Find user with this subscription
        $stmt = $pdo->prepare('
            SELECT user_id FROM memberships WHERE stripe_subscription_id = ?
        ');
        $stmt->execute([$subscription['id']]);
        $membership = $stmt->fetch();
        
        if ($membership) {
            // Downgrade user to free tier
            $updateStmt = $pdo->prepare('
                UPDATE users SET membership_tier = ? WHERE id = ?
            ');
            $updateStmt->execute(['free', $membership['user_id']]);
            
            // Update membership record
            $membershipStmt = $pdo->prepare('
                UPDATE memberships SET tier = ?, status = ?, cancelled_at = NOW() WHERE user_id = ?
            ');
            $membershipStmt->execute(['free', 'cancelled', $membership['user_id']]);
            
            $logger->info('Subscription cancelled via webhook', Logger::CATEGORY_PAYMENT,
                ['subscription_id' => $subscription['id'], 'user_id' => $membership['user_id']]
            );
        } else {
            $logger->warning('Subscription cancellation webhook for unknown subscription', Logger::CATEGORY_WEBHOOK,
                ['subscription_id' => $subscription['id']]
            );
        }
        
    } catch (Exception $e) {
        $logger->error('Error handling subscription cancellation: ' . $e->getMessage(), Logger::CATEGORY_PAYMENT,
            ['subscription_id' => $subscription['id']]
        );
        throw $e;
    }
}

function handleSubscriptionUpdated($subscription) {
    global $pdo, $logger;
    
    try {
        // Find user with this subscription
        $stmt = $pdo->prepare('
            SELECT user_id FROM memberships WHERE stripe_subscription_id = ?
        ');
        $stmt->execute([$subscription['id']]);
        $membership = $stmt->fetch();
        
        if ($membership) {
            // Update subscription status
            $updateStmt = $pdo->prepare('
                UPDATE memberships SET status = ? WHERE user_id = ?
            ');
            
            // Map Stripe status to local status
            $status = 'active'; // active, past_due, unpaid, cancelled
            if (in_array($subscription['status'], ['past_due', 'unpaid'])) {
                $status = 'payment_pending';
            } elseif ($subscription['status'] === 'cancelled') {
                $status = 'cancelled';
                // Also downgrade the user
                $downgradeStmt = $pdo->prepare('UPDATE users SET membership_tier = ? WHERE id = ?');
                $downgradeStmt->execute(['free', $membership['user_id']]);
            }
            
            $updateStmt->execute([$status, $membership['user_id']]);
            
            $logger->info('Subscription updated via webhook', Logger::CATEGORY_PAYMENT,
                ['subscription_id' => $subscription['id'], 'user_id' => $membership['user_id'], 'stripe_status' => $subscription['status']]
            );
        } else {
            $logger->warning('Subscription update webhook for unknown subscription', Logger::CATEGORY_WEBHOOK,
                ['subscription_id' => $subscription['id']]
            );
        }
        
    } catch (Exception $e) {
        $logger->error('Error handling subscription update: ' . $e->getMessage(), Logger::CATEGORY_PAYMENT,
            ['subscription_id' => $subscription['id']]
        );
        throw $e;
    }
}
?>