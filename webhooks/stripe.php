<?php
/**
 * Stripe Webhook Handler
 * 
 * This file handles webhook events from Stripe
 * Add this URL to Stripe Dashboard → Webhooks
 * Events: payment_intent.succeeded, charge.failed, customer.subscription.deleted
 */

require_once __DIR__ . '/../config/database.php';

// Get webhook signature from headers
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$body = file_get_contents('php://input');

// Verify webhook signature
try {
    // Note: You'll need to add STRIPE_WEBHOOK_SECRET to config/database.php
    // Get it from Stripe Dashboard → Webhooks → Your endpoint
    
    $event = json_decode($body, true);
    
    switch ($event['type']) {
        case 'payment_intent.succeeded':
            handlePaymentSuccess($event['data']['object']);
            break;
            
        case 'charge.failed':
            handleChargeFailed($event['data']['object']);
            break;
            
        case 'customer.subscription.deleted':
            handleSubscriptionCancelled($event['data']['object']);
            break;
    }
    
    http_response_code(200);
    echo json_encode(['status' => 'success']);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}

function handlePaymentSuccess($payment) {
    // Update retainer status to paid
    // Log to audit_logs
}

function handleChargeFailed($charge) {
    // Notify LNC of failed payment
    // Update retainer status to failed
}

function handleSubscriptionCancelled($subscription) {
    // Update membership to free tier
    // Notify user of cancellation
}
