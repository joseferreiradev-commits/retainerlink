<?php
/**
 * RetainerLink - Process Payment
 * Handle Stripe payment processing and status updates
 */

// Ensure NO output before JSON response
if (ob_get_level()) {
    ob_end_clean();
}
ob_start();

require_once '../config/database.php';
require_once '../includes/utils.php';
require_once '../includes/auth.php';
require_once '../includes/Logger.php';
require_once '../includes/EmailService.php';
require_once '../includes/PDFIntegrityChecker.php';
require_once '../includes/StripeConnectVerifier.php';
require_once '../includes/RateLimiter.php';

// Clear any buffered output that might have been added
ob_end_clean();

// Set JSON header FIRST, before any other output
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Initialize logger and PDF checker
$logger = new Logger($pdo);
$pdfChecker = new PDFIntegrityChecker($logger);

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['error' => 'Method not allowed']));
}

// Set error handler to prevent HTML error output
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    http_response_code(500);
    exit(json_encode(['error' => 'Server error: ' . $errstr]));
});

// Set exception handler
set_exception_handler(function($exception) {
    http_response_code(500);
    exit(json_encode(['error' => 'Server error: ' . $exception->getMessage()]));
});

// Verify CSRF token
if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit(json_encode(['error' => 'Security token invalid']));
}

$linkId = sanitizeInput($_POST['link_id'] ?? '');
$token = sanitizeInput($_POST['stripeToken'] ?? '');
$signatureData = $_POST['signature_data'] ?? '';

if (empty($linkId) || empty($token)) {
    http_response_code(400);
    exit(json_encode(['error' => 'Missing required fields']));
}

try {
    // Fetch retainer and expert's Stripe Connect ID
    $stmt = $pdo->prepare('
        SELECT r.*, u.stripe_connect_id, u.name as expert_name, u.email as expert_email
        FROM retainers r
        LEFT JOIN users u ON r.user_id = u.id
        WHERE r.unique_link_id = ? LIMIT 1
    ');
    $stmt->execute([$linkId]);
    $retainer = $stmt->fetch();

    if (!$retainer) {
        http_response_code(404);
        exit(json_encode(['error' => 'Retainer not found']));
    }

    // Check if already paid
    if ($retainer['status'] === 'paid') {
        exit(json_encode(['error' => 'This retainer has already been paid']));
    }

    // Initialize logger and rate limiter
    $logger = new Logger($pdo);
    $rateLimiter = new RateLimiter($pdo, $logger);
    
    // Rate limiting: Check payment attempts for this retainer
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $rateCheckResult = $rateLimiter->checkPaymentAttempt($linkId, $clientIp);
    
    if (!$rateCheckResult['allowed']) {
        http_response_code(429); // Too Many Requests
        exit(json_encode([
            'error' => $rateCheckResult['message'],
            'retry_after' => $rateCheckResult['retry_after'],
            'waitSeconds' => $rateCheckResult['wait_seconds'],
            'rateLimit' => true
        ]));
    }

    // Get user to check tier
    $stmt = $pdo->prepare('SELECT membership_tier, stripe_connect_id, stripe_connect_status FROM users WHERE id = ?');
    $stmt->execute([$retainer['user_id']]);
    $userTier = $stmt->fetch();
    $isFreeUser = ($userTier['membership_tier'] === 'free');
    $expertStripeConnectId = $userTier['stripe_connect_id'];
    
    // CRITICAL: Expert MUST have connected their Stripe Connect account
    // Otherwise the payment cannot be routed to them
    if (empty($expertStripeConnectId)) {
        http_response_code(403);
        exit(json_encode([
            'error' => 'The legal professional who created this retainer has not set up their payment account. Payments cannot be processed at this time. Please contact them to complete their Stripe Connect setup.',
            'requiresExpertSetup' => true
        ]));
    }
    
    // Check expert's actual Stripe account status via Account Link flow
    $verifier = new StripeConnectVerifier();
    
    try {
        $expertAccountStatus = $verifier->getAccountStatus($expertStripeConnectId);
    } catch (Exception $e) {
        // Log the error but don't expose API details to user
        $logger->error('Failed to check expert account status during payment', 'stripe_status_check_error', [
            'retainer_id' => $retainer['id'],
            'expert_id' => $retainer['user_id'],
            'stripe_connect_id' => $expertStripeConnectId,
            'error_message' => $e->getMessage()
        ]);
        
        // Err on side of caution - block payment if we can't verify
        http_response_code(503);
        exit(json_encode([
            'error' => 'We\'re unable to verify the expert\'s payment account at this moment. Please try again in a few minutes.',
            'shouldRetry' => true
        ]));
    }
    
    // Only allow payment if expert's account is fully active
    if ($expertAccountStatus !== 'active') {
        http_response_code(403);
        exit(json_encode([
            'error' => 'The legal professional\'s Stripe account is not yet ready to receive payments. Status: ' . ucfirst(str_replace('_', ' ', $expertAccountStatus)) . '. Please try again later.',
            'accountStatus' => $expertAccountStatus,
            'requiresExpertVerification' => true
        ]));
    }

    // Load Stripe SDK
    require_once '../includes/fpdf_helper.php';
    
    $emailService = new EmailService($logger, getenv('SENDGRID_API_KEY'));
    
    \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

    // Calculate fees - Marketplace mode
    // Attorney is charged: Retainer + Stripe's processing fee (2.9% + $0.30)
    // This way, Pro users don't subsidize Stripe fees
    // 
    // Note: Stripe's actual fee may differ by $0.01-$0.05 due to rounding - this is normal
    
    $retainerAmount = $retainer['amount_cents'];
    
    // Calculate payment processing & handling fee
    // Formula: (amount * 3%) + $0.30
    $stripeFeeAmount = round($retainerAmount * 0.03) + 30;
    
    // Total amount to charge attorney
    $chargeAmount = $retainerAmount + $stripeFeeAmount;
    
    // Platform fee (1% for free, 0% for pro)
    $platformFeeAmount = $isFreeUser ? round($retainerAmount * 0.01) : 0;
    
    // Amount expert receives (after platform fee deduction)
    $expertReceivesAmount = $retainerAmount - $platformFeeAmount;

    // Marketplace charge: to expert's connected account with application fee
    $chargeParams = [
        'amount' => $chargeAmount,
        'currency' => 'usd',
        'source' => $token,
        'description' => 'Retainer Agreement - Case: ' . $retainer['case_name'],
        'receipt_email' => $retainer['attorney_email'],
        'metadata' => [
            'link_id' => $linkId,
            'case_name' => $retainer['case_name'],
            'user_id' => $retainer['user_id'],
            'retainer_amount_cents' => $retainerAmount,
            'stripe_fee_cents' => $stripeFeeAmount,
            'platform_fee_cents' => $platformFeeAmount,
            'total_charge_cents' => $chargeAmount,
            'tier' => $isFreeUser ? 'free' : 'pro'
        ]
    ];
    
    // If expert is connected to Stripe Connect, charge via their account
    // Otherwise charge to your account (and manually payout later)
    if (!empty($expertStripeConnectId)) {
        $chargeParams['on_behalf_of'] = $expertStripeConnectId;
        // Use transfer_data to route funds to expert
        // For free tier: transfer only what expert receives (after platform fee deduction)
        // For pro tier: transfer the full retainer amount (no platform fee)
        $chargeParams['transfer_data'] = [
            'destination' => $expertStripeConnectId,
            'amount' => $expertReceivesAmount  // This is already platform_fee deducted for free users
        ];
    }

    $charge = \Stripe\Charge::create($chargeParams);

    // Save signature image
    $signaturePath = null;
    if (!empty($signatureData)) {
        $signaturePath = saveSignatureImage($signatureData, $linkId);
    }

    // Update retainer status
    $stmt = $pdo->prepare('
        UPDATE retainers 
        SET status = ?, stripe_transaction_id = ?, signature_image_path = ?, updated_at = NOW()
        WHERE unique_link_id = ?
    ');
    $stmt->execute(['paid', $charge->id, $signaturePath, $linkId]);

    // Validate unsigned PDF before signing
    $signedPdfPath = null;
    if (!empty($signaturePath) && !empty($retainer['unsigned_pdf_path'])) {
        // Check if PDF is valid before attempting to sign it
        if (!$pdfChecker->isValidPDF($retainer['unsigned_pdf_path'])) {
            $logger->error('Cannot sign invalid PDF', Logger::CATEGORY_PDF, [
                'link_id' => $linkId,
                'pdf_path' => $retainer['unsigned_pdf_path']
            ]);
            // Continue without signed PDF - at least payment succeeded
        } else {
            // Generate signed PDF with signature
            $signedPdfPath = generateSignedPDF($retainer, $signaturePath, $linkId);
            
            if ($signedPdfPath) {
                // Verify signed PDF was created successfully
                if ($pdfChecker->isValidPDF($signedPdfPath)) {
                    // Update retainer with signed PDF path
                    $stmt = $pdo->prepare('
                        UPDATE retainers 
                        SET signed_pdf_path = ?
                        WHERE unique_link_id = ?
                    ');
                    $stmt->execute([$signedPdfPath, $linkId]);
                    
                    $logger->info('Signed PDF generated successfully', Logger::CATEGORY_PDF, [
                        'link_id' => $linkId,
                        'pdf_path' => $signedPdfPath,
                        'file_size' => filesize($signedPdfPath)
                    ]);
                } else {
                    $logger->error('Generated PDF failed validation', Logger::CATEGORY_PDF, [
                        'link_id' => $linkId,
                        'pdf_path' => $signedPdfPath
                    ]);
                }
            } else {
                $logger->warning('Failed to generate signed PDF', Logger::CATEGORY_PDF, [
                    'link_id' => $linkId
                ]);
            }
        }
    }

    // Track payout
    $payoutStatus = 'completed';
    $payoutAmount = $expertReceivesAmount;
    
    if (empty($expertStripeConnectId)) {
        // Expert not connected - mark for manual payout
        $payoutStatus = 'pending';
        $payoutAmount = $retainerAmount; // They'll get full retainer when you pay them
    }

    // Update retainer with payout info
    $stmt = $pdo->prepare('
        UPDATE retainers 
        SET payout_amount_cents = ?, payout_status = ?, payout_date = NOW()
        WHERE unique_link_id = ?
    ');
    $stmt->execute([$payoutAmount, $payoutStatus, $linkId]);

    // Update user's total earnings (if connected)
    if (!empty($expertStripeConnectId)) {
        $stmt = $pdo->prepare('
            UPDATE users 
            SET total_earnings_cents = total_earnings_cents + ?
            WHERE id = ?
        ');
        $stmt->execute([$payoutAmount, $retainer['user_id']]);
    }

    logAudit($pdo, $retainer['user_id'], 'RETAINER_PAID', 'retainers', $retainer['id'], [
        'charge_id' => $charge->id,
        'retainer_amount_cents' => $retainerAmount,
        'expert_receives_cents' => $payoutAmount,
        'platform_fee_cents' => $platformFeeAmount,
        'stripe_fee_cents' => $stripeFeeAmount,
        'connected' => !empty($expertStripeConnectId) ? 'yes' : 'no'
    ]);

    // Log success
    logError('Payment processed successfully', [
        'link_id' => $linkId,
        'charge_id' => $charge->id,
        'amount' => $retainer['amount_cents']
    ]);

    // Send payment confirmation email to attorney
    $emailService->sendPaymentReceipt($retainer['attorney_email'], $retainer['attorney_name'], [
        'link_id' => $linkId,
        'case_name' => $retainer['case_name'],
        'amount_formatted' => formatCurrency($retainer['amount_cents']),
        'stripe_fee_formatted' => formatCurrency($stripeFeeAmount),
        'total_charged_formatted' => formatCurrency($retainerAmount + $stripeFeeAmount),
        'transaction_id' => $charge->id,
        'expert_name' => $retainer['expert_name'],
        'pdf_url' => APP_URL . '/storage/pdfs/signed/' . basename($signedPdfPath ?? $retainer['unsigned_pdf_path'] ?? '')
    ]);

    // Send payment notification email to expert
    $expertPaymentAmount = $isFreeUser ? ($retainerAmount - $platformFeeAmount) : $retainerAmount;
    $emailService->sendPaymentNotification($retainer['expert_email'], $retainer['expert_name'], [
        'link_id' => $linkId,
        'case_name' => $retainer['case_name'],
        'amount_formatted' => formatCurrency($expertPaymentAmount),
        'attorney_name' => $retainer['attorney_name'],
        'transaction_id' => $charge->id
    ]);

    exit(json_encode([
        'success' => true,
        'charge_id' => $charge->id,
        'redirect' => APP_URL . '/pay.php?id=' . $linkId,
        'signed_pdf' => $signedPdfPath ? basename($signedPdfPath) : null
    ]));

} catch (\Stripe\Exception\CardException $e) {
    // Card declined - provide detailed error messaging
    http_response_code(400);
    
    $declineCode = $e->getDeclineCode();
    $declineMessage = 'Your card was declined.';
    
    // Map Stripe decline codes to user-friendly messages
    $declineMessages = [
        'card_declined' => 'Your card was declined. Please check your card details and try again.',
        'insufficient_funds' => 'Your card has insufficient funds. Please use a different card or add funds to your account.',
        'lost_card' => 'Your card has been reported as lost. Please use a different card.',
        'stolen_card' => 'Your card has been reported as stolen. Please use a different card.',
        'expired_card' => 'Your card has expired. Please use a different card.',
        'incorrect_cvc' => 'The security code (CVV) you entered is incorrect. Please check and try again.',
        'processing_error' => 'A processing error occurred. Please try again.',
        'rate_limit' => 'Too many requests. Please wait a moment and try again.',
        'authentication_error' => '3D Secure authentication failed. Please try a different card or contact your bank.',
        'fraudulent' => 'This transaction was flagged as fraudulent. Please contact your bank or try a different card.',
    ];
    
    if (isset($declineMessages[$declineCode])) {
        $declineMessage = $declineMessages[$declineCode];
    }
    
    $logger->error('Card declined', Logger::CATEGORY_PAYMENT, [
        'link_id' => $linkId,
        'decline_code' => $declineCode,
        'message' => $e->getMessage()
    ]);
    
    exit(json_encode([
        'error' => $declineMessage,
        'declineCode' => $declineCode,
        'actionText' => 'Try a different card or contact your bank for more details.'
    ]));
    
} catch (\Stripe\Exception\RateLimitException $e) {
    // Rate limit
    http_response_code(429);
    $logger->error('Stripe rate limit', Logger::CATEGORY_PAYMENT, ['link_id' => $linkId]);
    exit(json_encode(['error' => 'Service temporarily unavailable. Please try again in a moment.']));
    
} catch (\Stripe\Exception\InvalidRequestException $e) {
    // Invalid parameters
    http_response_code(400);
    $logger->error('Invalid request', Logger::CATEGORY_PAYMENT, [
        'link_id' => $linkId,
        'error' => $e->getMessage()
    ]);
    exit(json_encode(['error' => 'Please check your card information and try again.']));
    
} catch (\Stripe\Exception\AuthenticationException $e) {
    // Authentication failed
    http_response_code(500);
    $logger->error('Stripe authentication failed', Logger::CATEGORY_PAYMENT, ['error' => $e->getMessage()]);
    exit(json_encode(['error' => 'A payment service error occurred. Please contact support.']));
    
} catch (\Stripe\Exception\ApiConnectionException $e) {
    // Network error
    http_response_code(503);
    $logger->error('Stripe API connection error', Logger::CATEGORY_PAYMENT, ['error' => $e->getMessage()]);
    exit(json_encode(['error' => 'Network error. Please check your connection and try again.']));
    
} catch (\Stripe\Exception\ApiErrorException $e) {
    // Generic Stripe error
    http_response_code(500);
    $logger->error('Stripe API error', Logger::CATEGORY_PAYMENT, ['error' => $e->getMessage()]);
    exit(json_encode(['error' => 'Payment processing failed. Please try again.']));
    
} catch (Exception $e) {
    // Catch-all for other errors
    http_response_code(500);
    $logger->error('Unexpected error in payment processing', Logger::CATEGORY_PAYMENT, ['error' => $e->getMessage()]);
    exit(json_encode(['error' => 'An unexpected error occurred. Please try again.']));
}

/**
 * Save signature image from canvas data URL
 */
function saveSignatureImage($signatureData, $linkId) {
    try {
        // Remove data:image/png;base64, prefix
        $signatureData = str_replace('data:image/png;base64,', '', $signatureData);
        $signatureData = base64_decode($signatureData, true);
        
        if ($signatureData === false) {
            throw new Exception('Failed to decode signature data');
        }
        
        $filename = 'signature_' . $linkId . '_' . time() . '.png';
        $filepath = STORAGE_PATH . 'signatures/' . $filename;
        
        if (!file_put_contents($filepath, $signatureData)) {
            throw new Exception('Failed to save signature file');
        }
        
        return $filepath;
    } catch (Exception $e) {
        logError('Signature save failed', ['link_id' => $linkId, 'error' => $e->getMessage()]);
        return null;
    }
}
?>
