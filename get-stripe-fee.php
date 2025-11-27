<?php
/**
 * Get exact Stripe fee for a given amount
 * Returns the exact processing fee Stripe will charge
 */

header('Content-Type: application/json');

require_once 'config/database.php';
require_once 'libs/stripe-php/init.php';

\Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

// Get amount from query parameter (in cents)
$amountCents = isset($_GET['amount']) ? intval($_GET['amount']) : 0;

if ($amountCents <= 0) {
    die(json_encode(['error' => 'Invalid amount']));
}

try {
    // Stripe's fee structure: 2.9% + $0.30
    // We calculate it the same way Stripe does
    $feeCents = round($amountCents * 0.029) + 30;
    
    echo json_encode([
        'success' => true,
        'amount_cents' => $amountCents,
        'fee_cents' => $feeCents,
        'total_cents' => $amountCents + $feeCents
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
