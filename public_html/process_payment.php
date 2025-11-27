<?php
/**
 * RetainerLink - Process Payment
 * Handle Stripe payment processing and status updates
 */

require_once '../config/database.php';
require_once '../includes/utils.php';
require_once '../includes/stripe_fee_calculator.php';
require_once '../includes/fpdf_helper.php';

header('Content-Type: application/json');

// Create logs directory if it doesn't exist
$logsDir = __DIR__ . '/logs';
if (!is_dir($logsDir)) {
    @mkdir($logsDir, 0755, true);
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['error' => 'Method not allowed']));
}

// Verify CSRF token
if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - CSRF token invalid\n", FILE_APPEND);
    die(json_encode(['error' => 'Security token invalid']));
}

$linkId = sanitizeInput($_POST['link_id'] ?? '');
$token = sanitizeInput($_POST['stripeToken'] ?? '');
$signatureData = $_POST['signature_data'] ?? '';

if (empty($linkId) || empty($token)) {
    http_response_code(400);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Missing fields: linkId=" . $linkId . ", token=" . ($token ? 'yes' : 'no') . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Missing required fields']));
}

try {
    // Fetch retainer
    $stmt = $pdo->prepare('SELECT * FROM retainers WHERE unique_link_id = ? LIMIT 1');
    $stmt->execute([$linkId]);
    $retainer = $stmt->fetch();

    if (!$retainer) {
        http_response_code(404);
        die(json_encode(['error' => 'Retainer not found']));
    }

    // Check if already paid
    if ($retainer['status'] === 'paid') {
        die(json_encode(['error' => 'This retainer has already been paid']));
    }

    // Get user to check tier
    $stmt = $pdo->prepare('SELECT membership_tier FROM users WHERE id = ?');
    $stmt->execute([$retainer['user_id']]);
    $userTier = $stmt->fetch();
    $isFreeUser = ($userTier['membership_tier'] === 'free');

    // Load Stripe SDK
    require_once __DIR__ . '/../libs/stripe-php/init.php';
    
    \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

    // Calculate fees based on tier
    $chargeAmount = $retainer['amount_cents'];
    $applicationFeeAmount = 0;

    if ($isFreeUser) {
        // Free tier: 1% platform fee (Stripe fee is separate, handled by Stripe)
        $applicationFeeAmount = round($chargeAmount * 0.01);
    } else {
        // Pro tier: 0% platform fee
        $applicationFeeAmount = 0;
    }

    // Create Stripe charge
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
            'tier' => $isFreeUser ? 'free' : 'pro'
        ]
    ];

    if ($applicationFeeAmount > 0) {
        $chargeParams['application_fee_amount'] = $applicationFeeAmount;
    }

    $charge = \Stripe\Charge::create($chargeParams);

    // Save signature image
    $signaturePath = null;
    $signedPdfPath = null;
    if (!empty($signatureData)) {
        $signaturePath = saveSignatureImage($signatureData, $linkId);
        
        // Try to generate signed PDF with signature overlay, but don't fail if it doesn't work
        if ($signaturePath && file_exists($signaturePath)) {
            $signedPdfPath = generateSignedPDF($retainer['unsigned_pdf_path'], $signaturePath, $linkId);
            // If PDF generation fails, continue anyway - we still have the signature image
            if (!$signedPdfPath) {
                error_log("PDF generation failed for retainer: " . $linkId);
            }
        }
    }

    // Update retainer status - with or without PDF
    $stmt = $pdo->prepare('
        UPDATE retainers 
        SET status = ?, stripe_transaction_id = ?, signature_image_path = ?, signed_pdf_path = ?, updated_at = NOW()
        WHERE unique_link_id = ?
    ');
    $stmt->execute(['paid', $charge->id, $signaturePath, $signedPdfPath, $linkId]);

    // Try to send confirmation email, but don't fail the payment if email fails
    try {
        sendConfirmationEmail($retainer, $charge, $signedPdfPath);
    } catch (Exception $e) {
        error_log("Email sending failed: " . $e->getMessage());
    }

    // Get user for audit log
    $stmt = $pdo->prepare('SELECT user_id FROM retainers WHERE unique_link_id = ?');
    $stmt->execute([$linkId]);
    $retainerData = $stmt->fetch();

    if ($retainerData) {
        logAudit($pdo, $retainerData['user_id'], 'RETAINER_PAID', 'retainers', $retainer['id'], [
            'stripe_charge_id' => $charge->id,
            'amount_cents' => $retainer['amount_cents']
        ]);
    }

    // Log success
    logError('Payment processed successfully', [
        'link_id' => $linkId,
        'charge_id' => $charge->id,
        'amount' => $retainer['amount_cents']
    ]);

    die(json_encode([
        'success' => true,
        'charge_id' => $charge->id,
        'redirect' => APP_URL . '/pay.php?id=' . $linkId
    ]));

} catch (\Stripe\Exception\CardException $e) {
    // Card declined
    http_response_code(400);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Card declined: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Your card was declined. ' . $e->getMessage()]));
    
} catch (\Stripe\Exception\RateLimitException $e) {
    // Rate limit
    http_response_code(429);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Rate limit error: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Service temporarily unavailable. Please try again in a moment.']));
    
} catch (\Stripe\Exception\InvalidRequestException $e) {
    // Invalid parameters
    http_response_code(400);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Invalid request: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Invalid payment details: ' . $e->getMessage()]));
    
} catch (\Stripe\Exception\AuthenticationException $e) {
    // Authentication failed
    http_response_code(500);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Stripe authentication failed: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Payment service authentication error']));
    
} catch (\Stripe\Exception\ApiConnectionException $e) {
    // Network error
    http_response_code(503);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - API connection error: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Network error. Please check your connection and try again.']));
    
} catch (\Stripe\Exception\ApiErrorException $e) {
    // Generic Stripe error
    http_response_code(500);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Stripe API error: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'Payment processing failed. Please try again.']));
    
} catch (Exception $e) {
    // Catch-all for other errors
    http_response_code(500);
    file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Unexpected error: " . $e->getMessage() . "\n", FILE_APPEND);
    die(json_encode(['error' => 'An unexpected error occurred. Please try again.']));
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

/**
 * Send payment confirmation email to attorney
 */
function sendConfirmationEmail($retainer, $charge, $signedPdfPath) {
    try {
        $to = $retainer['attorney_email'];
        $subject = 'Retainer Agreement Signed & Payment Confirmed - ' . $retainer['case_name'];
        
        $message = "
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background-color: #0f172a; color: white; padding: 20px; text-align: center; border-radius: 8px; }
                    .content { padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px; margin-top: 20px; }
                    .details { background-color: #f5f5f5; padding: 15px; border-radius: 5px; margin: 15px 0; }
                    .footer { text-align: center; margin-top: 30px; color: #999; font-size: 12px; }
                </style>
            </head>
            <body>
                <div class=\"container\">
                    <div class=\"header\">
                        <h1>Payment Confirmed</h1>
                    </div>
                    <div class=\"content\">
                        <p>Your retainer agreement has been successfully signed and your payment has been processed.</p>
                        
                        <div class=\"details\">
                            <p><strong>Case:</strong> " . htmlspecialchars($retainer['case_name']) . "</p>
                            <p><strong>Amount:</strong> $" . number_format($retainer['amount_cents'] / 100, 2) . "</p>
                            <p><strong>Transaction ID:</strong> " . htmlspecialchars($charge->id) . "</p>
                            <p><strong>Date:</strong> " . date('F j, Y \a\t g:i A') . "</p>
                        </div>
                        
                        <p>Your signed agreement and payment confirmation have been attached to this email for your records.</p>
                        <p>If you have any questions, please don't hesitate to contact the legal professional who created this agreement.</p>
                    </div>
                    <div class=\"footer\">
                        <p>RetainerLink &copy; " . date('Y') . " - Professional Retainer Agreements</p>
                    </div>
                </div>
            </body>
            </html>
        ";
        
        // Build email with attachment
        $boundary = md5(time());
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: multipart/mixed; boundary=\"$boundary\"\r\n";
        $headers .= "From: noreply@retainerlink.local\r\n";
        
        // Email body
        $body = "--$boundary\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
        $body .= $message . "\r\n\r\n";
        
        // Attach signed PDF if it exists
        if (!empty($signedPdfPath) && file_exists($signedPdfPath)) {
            $fileContent = file_get_contents($signedPdfPath);
            $fileEncoded = chunk_split(base64_encode($fileContent));
            $filename = basename($signedPdfPath);
            
            $body .= "--$boundary\r\n";
            $body .= "Content-Type: application/pdf; name=\"$filename\"\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n";
            $body .= "Content-Disposition: attachment; filename=\"$filename\"\r\n\r\n";
            $body .= $fileEncoded . "\r\n";
        }
        
        $body .= "--$boundary--";
        
        // Send email
        if (mail($to, $subject, $body, $headers)) {
            file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Confirmation email sent to: $to\n", FILE_APPEND);
            return true;
        } else {
            file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Failed to send confirmation email to: $to\n", FILE_APPEND);
            return false;
        }
    } catch (Exception $e) {
        file_put_contents(__DIR__ . '/logs/payment_errors.log', date('Y-m-d H:i:s') . " - Email error: " . $e->getMessage() . "\n", FILE_APPEND);
        return false;
    }
}
?>
