<?php
/**
 * RetainerLink - Attorney Payment & Signature Page
 * Professional bank-grade design
 */

require_once '../config/database.php';
require_once '../includes/utils.php';
require_once '../includes/PDFIntegrityChecker.php';
require_once '../includes/Logger.php';
require_once '../includes/StripeConnectVerifier.php';

$logger = new Logger($pdo);
$pdfChecker = new PDFIntegrityChecker($logger);
$verifier = new StripeConnectVerifier();

$linkId = sanitizeInput($_GET['id'] ?? '');

if (empty($linkId)) {
    die('Invalid request');
}

// Fetch retainer details
$stmt = $pdo->prepare('SELECT * FROM retainers WHERE unique_link_id = ? LIMIT 1');
$stmt->execute([$linkId]);
$retainer = $stmt->fetch();

if (!$retainer) {
    die('Retainer agreement not found');
}

$showSuccess = ($retainer['status'] === 'paid');
$pdfMissing = false;

// Check PDF file integrity
if (!$showSuccess) {
    // Display the merged preview PDF if available (original + signature page), otherwise the original unsigned PDF
    $displayPdf = !empty($retainer['preview_pdf_path']) && file_exists($retainer['preview_pdf_path']) 
        ? $retainer['preview_pdf_path']
        : $retainer['unsigned_pdf_path'];
    
    // Verify PDF exists and is valid
    if (!empty($displayPdf)) {
        if (!$pdfChecker->isValidPDF($displayPdf)) {
            $pdfMissing = true;
            $logger->error("PDF file is invalid or missing", Logger::CATEGORY_PDF, [
                'link_id' => $linkId,
                'pdf_path' => $displayPdf,
                'retainer_id' => $retainer['id']
            ]);
            
            // Fix permissions just in case
            $dirPath = dirname($displayPdf);
            if (is_dir($dirPath)) {
                $pdfChecker->fixDirectoryPermissions($dirPath);
            }
        }
    } else {
        $pdfMissing = true;
        $logger->error("PDF path not set in database", Logger::CATEGORY_PDF, [
            'link_id' => $linkId,
            'retainer_id' => $retainer['id']
        ]);
    }
}

// Get template type display name
$templateDisplay = 'Standard Retainer Agreement';
if ($retainer['template_type'] === 'uploaded') {
    $templateDisplay = 'Custom Template';
} elseif ($retainer['template_type'] === 'premium') {
    $templateDisplay = 'Premium Retainer Agreement';
}

// Calculate fee breakdown for attorney (Marketplace mode)
// Attorney is charged: Retainer + Payment Processing & Handling Fee (3% + $0.30)
// This ensures Pro users don't subsidize the fee and covers rounding variations

$retainerAmount = $retainer['amount_cents'];

// Get expert to check membership tier and Stripe connection status
$stmt = $pdo->prepare('SELECT membership_tier, stripe_connect_id, stripe_connect_status FROM users WHERE id = ?');
$stmt->execute([$retainer['user_id']]);
$expertUser = $stmt->fetch();
$isFreeTier = ($expertUser['membership_tier'] === 'free');
$expertConnected = !empty($expertUser['stripe_connect_id']);
$expertStripeStatus = $expertUser['stripe_connect_status'] ?? 'not_connected';

// SECURITY CHECK: Free tier users can only have 1 PAID retainer
// Only enforce this check for UNPAID retainers - once paid, attorney can always access
if ($isFreeTier && $retainer['status'] !== 'paid') {
    $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM retainers WHERE user_id = ? AND status = "paid" AND id != ?');
    $stmt->execute([$retainer['user_id'], $retainer['id']]);
    $paidRetainers = $stmt->fetch()['count'];
    
    if ($paidRetainers > 0) {
        // This free tier user already has a paid retainer - they must have been premium when accepting it
        // Block payment to enforce the 1 paid retainer limit for free users
        die('<html><head><title>Access Denied</title><style>body{font-family:system-ui;background:#f3f4f6;padding:2rem}div{max-width:600px;margin:0 auto;background:white;padding:2rem;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.1)}</style></head><body><div><h1 style="color:#dc2626">Access Denied</h1><p>This expert is on the free plan, which allows only 1 paid retainer. Since they already have a paid retainer, this agreement cannot be paid.</p><p style="color:#666;font-size:14px">Free plan users can create multiple draft retainers, but can only accept payment for 1. To accept payments for multiple clients, please upgrade to Pro.</p></div></body></html>');
    }
}

// Check actual Stripe account status using Account Link flow
$expertAccountStatus = 'error';
if ($expertConnected) {
    try {
        $expertAccountStatus = $verifier->getAccountStatus($expertUser['stripe_connect_id']);
    } catch (Exception $e) {
        // Log the error but don't expose it to user
        $logger->error('Failed to check expert account status on payment page', 'stripe_status_check_error', [
            'retainer_id' => $retainer['id'],
            'expert_id' => $retainer['user_id'],
            'stripe_connect_id' => $expertUser['stripe_connect_id'],
            'error_message' => $e->getMessage()
        ]);
        
        // Default to error status - err on side of caution
        $expertAccountStatus = 'error';
    }
}
$expertReady = ($expertConnected && $expertAccountStatus === 'active');

// Calculate payment processing & handling fee
// Formula: (retainer * 3%) + $0.30
$stripeFeeAmount = round($retainerAmount * 0.03) + 30;

// Total amount attorney will be charged
$totalChargeAmount = $retainerAmount + $stripeFeeAmount;

// Platform fee (1% for free tier, 0% for pro) - deducted from what expert receives
$platformFeeCents = $isFreeTier ? round($retainerAmount * 0.01) : 0;

// What expert will receive (after platform fee)
$expertReceivesCents = $retainerAmount - $platformFeeCents;

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Retainer Agreement Payment - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://js.stripe.com/v3/"></script>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.5/dist/signature_pad.umd.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body {
            background: #0f172a;
            color: #1e293b;
        }
        .professional-card {
            background: white;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }
        .signature-pad {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            background: white;
            cursor: crosshair;
        }
        #stripe-element {
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: white;
        }
    </style>
</head>
<body class="bg-slate-900">
    <!-- Header -->
    <header class="bg-gradient-to-r from-slate-900 to-slate-800 border-b border-slate-700 py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between">
            <h1 class="text-2xl font-light text-white">RetainerLink</h1>
            <div class="flex items-center gap-2 text-green-400 text-sm">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-labelledby="secure-icon-title">
                    <title id="secure-icon-title">Secure connection</title>
                    <path fill-rule="evenodd" d="M5.293 9.707a1 1 0 010-1.414L9.586 4.414a1 1 0 111.414 1.414L7.414 9l3.586 3.586a1 1 0 01-1.414 1.414L9 10.414l-3.293 3.293a1 1 0 01-1.414-1.414L7.586 9 4 5.414a1 1 0 010-1.414z" clip-rule="evenodd"/>
                </svg>
                Secure & Encrypted
            </div>
        </div>
    </header>

    <?php if ($showSuccess): ?>
        <!-- Success Message -->
        <div class="min-h-screen flex items-center justify-center px-4">
            <div class="professional-card rounded-2xl p-12 max-w-md w-full text-center">
                <div class="mb-6">
                    <svg class="w-20 h-20 mx-auto text-green-500" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                </div>
                <h2 class="text-3xl font-bold text-gray-900 mb-2">Payment Confirmed</h2>
                <p class="text-gray-600 mb-8">Thank you! Your retainer agreement has been signed and payment processed successfully.</p>
                <div class="bg-gray-50 rounded-lg p-6 text-left mb-8">
                    <p class="text-sm text-gray-600 mb-2">Transaction ID</p>
                    <p class="font-mono text-gray-900"><?php echo htmlspecialchars($retainer['stripe_transaction_id']); ?></p>
                </div>
                
                <!-- Download Signed PDF -->
                <?php 
                $downloadUrl = null;
                $downloadLabel = 'Download PDF';
                
                // Prefer signed PDF if available, fallback to unsigned
                if (!empty($retainer['signed_pdf_path']) && file_exists($retainer['signed_pdf_path'])) {
                    $downloadUrl = 'download.php?id=' . urlencode($linkId) . '&type=signed';
                    $downloadLabel = 'Download Signed PDF';
                } elseif (!empty($retainer['unsigned_pdf_path']) && file_exists($retainer['unsigned_pdf_path'])) {
                    $downloadUrl = 'download.php?id=' . urlencode($linkId) . '&type=unsigned';
                    $downloadLabel = 'Download Retainer Agreement';
                }
                
                if ($downloadUrl):
                ?>
                <div class="mb-8">
                    <a href="<?php echo htmlspecialchars($downloadUrl); ?>" 
                       class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                        <?php echo $downloadLabel; ?>
                    </a>
                </div>
                <?php endif; ?>
                
                <p class="text-sm text-gray-500">A confirmation email has been sent to you.</p>
            </div>
        </div>
    <?php else: ?>
        <!-- Main Content -->
        <div class="min-h-screen bg-slate-900 py-12">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                
                <!-- ERROR: Expert not connected to Stripe -->
                <?php if (!$expertConnected): ?>
                <div class="mb-8 p-6 bg-red-50 border-2 border-red-400 rounded-2xl">
                    <div class="flex items-start gap-4">
                        <svg class="w-8 h-8 text-red-600 flex-shrink-0 mt-1" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                        </svg>
                        <div>
                            <h3 class="text-lg font-bold text-red-900 mb-2">Payment Setup Required</h3>
                            <p class="text-red-800 mb-4">The legal professional who created this retainer has not completed their Stripe payment setup. Payments cannot be processed at this time.</p>
                            <p class="text-red-700 font-medium">Please contact them to set up their payment account before proceeding.</p>
                        </div>
                    </div>
                </div>
                <?php elseif ($expertConnected && !$expertReady): ?>
                <!-- NOTICE: Expert account is not fully ready for payment -->
                <div class="mb-8 p-6 bg-blue-50 border-2 border-blue-200 rounded-2xl">
                    <div class="flex items-start gap-4">
                        <svg class="w-6 h-6 text-blue-600 flex-shrink-0 mt-1" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M18 5v8a2 2 0 01-2 2h-5l-5 4v-4H4a2 2 0 01-2-2V5a2 2 0 012-2h12a2 2 0 012 2zm-11-1a1 1 0 11-2 0 1 1 0 012 0zm3 0a1 1 0 11-2 0 1 1 0 012 0zm3 0a1 1 0 11-2 0 1 1 0 012 0z" clip-rule="evenodd"/>
                        </svg>
                        <div>
                            <h3 class="text-base font-semibold text-blue-900 mb-2">Expert's Payment Account Not Ready</h3>
                            <p class="text-blue-800 text-sm">The legal professional's Stripe account is still being set up. Once they complete their account verification on their dashboard, you'll be able to process this payment.</p>
                        </div>
                    </div>
                </div>
                <?php elseif ($expertConnected && $expertReady): ?>
                <!-- SUCCESS: Expert account is now active and ready for payment -->
                <div class="mb-8 p-6 bg-green-50 border-2 border-green-300 rounded-2xl">
                    <div class="flex items-start gap-4">
                        <svg class="w-6 h-6 text-green-600 flex-shrink-0 mt-1" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                        <div>
                            <h3 class="text-base font-semibold text-green-900 mb-1">✓ Ready for Payment</h3>
                            <p class="text-green-800 text-sm">The legal professional's Stripe account is now fully verified. You can proceed with signing and payment.</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
                    <!-- Left: PDF Preview (Desktop) / Stacked (Mobile) -->
                    <div class="lg:col-span-3">
                        <div class="professional-card rounded-2xl overflow-hidden bg-gray-50" style="height: 500px;">
                            <?php if ($pdfMissing): ?>
                                <!-- PDF Error State -->
                                <div class="flex flex-col items-center justify-center h-full p-8 text-center">
                                    <svg class="w-16 h-16 mx-auto mb-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4v2m0 4v2M9 6l6-6m0 0l6 6m-6-6v12m0 0l-6-6m6 6l6 6"/>
                                    </svg>
                                    <p class="font-semibold text-red-600 mb-2">PDF Not Available</p>
                                    <p class="text-sm text-gray-600 mb-6">The retainer agreement PDF could not be loaded. This may be a temporary issue.</p>
                                    <button onclick="location.reload()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                                        ↻ Refresh Page
                                    </button>
                                    <p class="text-xs text-gray-500 mt-4">If the problem persists, please contact support.</p>
                                </div>
                            <?php else: ?>
                                <?php 
                                // Display the merged preview PDF if available (original + signature page), otherwise the original unsigned PDF
                                $displayPdf = !empty($retainer['preview_pdf_path']) && file_exists($retainer['preview_pdf_path']) 
                                    ? $retainer['preview_pdf_path']
                                    : $retainer['unsigned_pdf_path'];
                                
                                $pdfUrl = '';
                                if (!empty($displayPdf) && file_exists($displayPdf)) {
                                    $pdfUrl = '/retainerlink/storage/pdfs/unsigned/' . basename($displayPdf);
                                }
                                ?>
                                <?php if (!empty($pdfUrl)): ?>
                                    <iframe
                                        src="<?php echo htmlspecialchars($pdfUrl); ?>"
                                        type="application/pdf"
                                        style="width: 100%; height: 100%; border: none;"
                                        onerror="handlePDFLoadError()">
                                    </iframe>
                                <?php else: ?>
                                    <div class="text-center text-gray-500 p-8">
                                        <svg class="w-16 h-16 mx-auto mb-4 opacity-50" fill="currentColor" viewBox="0 0 20 20">
                                            <path d="M4 4a2 2 0 012-2h6a1 1 0 00-1-1v1a2 2 0 00-2 2v12a2 2 0 002 2h6v1a1 1 0 001 1h-6a2 2 0 01-2-2V4z"/>
                                        </svg>
                                        <p class="font-medium">PDF Document</p>
                                        <p class="text-sm">Retainer agreement</p>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Right: Action Panel -->
                    <div class="lg:col-span-2">
                        <div class="professional-card rounded-2xl p-8 sticky top-8">
                            <!-- Case Details -->
                            <div class="mb-8 pb-8 border-b border-gray-200">
                                <p class="text-sm text-gray-500 mb-2">Case Name</p>
                                <h3 class="text-3xl font-bold text-gray-900 mb-6"><?php echo htmlspecialchars($retainer['case_name']); ?></h3>
                                
                                <p class="text-sm text-gray-500 mb-2">Retainer Amount</p>
                                <p class="text-2xl font-bold text-gray-900 mb-6"><?php echo formatCurrency($retainerAmount); ?></p>
                                
                                <!-- Payment Info -->
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
                                    <p class="text-xs text-blue-900 mb-3 font-semibold">💳 WHAT YOU'LL BE CHARGED</p>
                                    <div class="space-y-2 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Retainer Amount</span>
                                            <span class="font-medium text-gray-900"><?php echo formatCurrency($retainerAmount); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Payment Processing & Handling Fee (3% + $0.30)</span>
                                            <span class="text-orange-600"><?php echo formatCurrency($stripeFeeAmount); ?></span>
                                        </div>
                                        <div class="flex justify-between border-t border-blue-300 pt-2 mt-2">
                                            <span class="font-semibold text-gray-900">Total Charge</span>
                                            <span class="text-lg font-bold text-green-600"><?php echo formatCurrency($totalChargeAmount); ?></span>
                                        </div>
                                    </div>
                                    <p class="text-xs text-blue-800 mt-3"><strong>Note:</strong> The payment processing fee covers payment platform costs and handling.</p>
                                </div>

                                <!-- Expert receives info -->
                                <div class="bg-purple-50 border border-purple-200 rounded-lg p-4 mb-6">
                                    <p class="text-xs text-purple-900 mb-3 font-semibold">💰 WHAT THE LEGAL PROFESSIONAL RECEIVES</p>
                                    <div class="space-y-2 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Retainer Amount</span>
                                            <span class="font-medium text-gray-900"><?php echo formatCurrency($retainerAmount); ?></span>
                                        </div>
                                        <?php if ($platformFeeCents > 0): ?>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Platform Fee (1%)</span>
                                            <span class="text-red-600">-<?php echo formatCurrency($platformFeeCents); ?></span>
                                        </div>
                                        <div class="flex justify-between border-t border-purple-300 pt-2 mt-2">
                                            <span class="font-semibold text-gray-900">Professional Receives</span>
                                            <span class="text-lg font-bold text-green-600"><?php echo formatCurrency($expertReceivesCents); ?></span>
                                        </div>
                                        <p class="text-xs text-purple-800 mt-2"><strong>Note:</strong> This professional is on the free plan and pays a 1% platform fee. They can upgrade to Pro to eliminate this fee.</p>
                                        <?php else: ?>
                                        <div class="flex justify-between border-t border-purple-300 pt-2 mt-2">
                                            <span class="font-semibold text-gray-900">Professional Receives</span>
                                            <span class="text-lg font-bold text-green-600"><?php echo formatCurrency($expertReceivesCents); ?></span>
                                        </div>
                                        <p class="text-xs text-purple-800 mt-2"><strong>✓ Pro Member:</strong> This professional has zero platform fees and receives 100% of the retainer amount.</p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Payment Form -->
                            <form id="payment-form" method="POST" action="process_payment.php" class="space-y-6" <?php echo !$expertReady ? 'style="opacity: 0.5; pointer-events: none;"' : ''; ?>>
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="link_id" value="<?php echo htmlspecialchars($linkId); ?>">
                                <input type="hidden" name="signature_data" id="signature-data">

                                <!-- Signature Pad -->
                                <div>
                                    <label for="signature-pad" class="block text-sm font-semibold text-gray-900 mb-3">Your Signature <span aria-label="required">*</span></label>
                                    <canvas id="signature-pad" class="signature-pad w-full border-2 border-gray-300 rounded focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 focus:outline-none" aria-label="Signature pad: Sign here using your mouse or touch" aria-describedby="signature-instructions" height="80" <?php echo !$expertReady ? 'disabled' : ''; ?> style="cursor: crosshair;"></canvas>
                                    <p id="signature-instructions" class="text-xs text-gray-500 mt-2">Sign here using your mouse or touch</p>
                                    <div id="signature-error" role="alert" aria-live="polite" aria-atomic="true" class="hidden mt-2 text-sm text-red-600"></div>
                                    <button type="button" onclick="clearSignature()" class="text-sm text-gray-500 hover:text-gray-700 mt-2 focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 rounded px-2 py-1 focus:outline-none" <?php echo !$expertReady ? 'disabled' : ''; ?>>Clear Signature</button>
                                    
                                    <!-- Info about signed PDF -->
                                    <div class="mt-4 p-3 bg-blue-50 border border-blue-200 rounded-lg">
                                        <p class="text-xs text-blue-900">
                                            <strong>📝 Signed Document:</strong> After payment, a fully signed PDF will be generated and available for download. This process takes a few moments to complete.
                                        </p>
                                    </div>
                                </div>

                                <!-- Stripe Card Element -->
                                <div>
                                    <label for="stripe-element" class="block text-sm font-semibold text-gray-900 mb-3">Payment Details</label>
                                    <div id="stripe-element" class="border border-gray-300 rounded px-4 py-3 focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-blue-500" aria-label="Credit card payment details" aria-describedby="stripe-errors" <?php echo !$expertReady ? 'style="opacity: 0.5;"' : ''; ?>></div>
                                    <div id="stripe-errors" class="text-red-600 text-sm mt-2" role="alert" aria-live="polite" aria-atomic="true"></div>
                                </div>

                                <!-- Terms -->
                                <div class="flex items-start gap-3 p-4 bg-blue-50 rounded-lg">
                                    <input type="checkbox" id="agree-terms" required class="mt-1 focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 cursor-pointer" aria-describedby="terms-description" <?php echo !$expertReady ? 'disabled' : ''; ?>>
                                    <label for="agree-terms" id="terms-description" class="text-sm text-gray-700 cursor-pointer">
                                        I agree to the terms of this retainer agreement and authorize a charge of <strong><?php echo formatCurrency($totalChargeAmount); ?></strong> (retainer + processing fee) to my card.
                                    </label>
                                </div>

                                <!-- Submit Button -->
                                <button
                                    type="submit"
                                    id="submit-button"
                                    class="w-full py-4 px-6 bg-gradient-to-r from-green-600 to-green-700 text-white font-bold text-lg rounded-lg hover:shadow-lg transition-all focus:ring-2 focus:ring-offset-2 focus:ring-green-500 focus:outline-none disabled:opacity-50 disabled:cursor-not-allowed"
                                    <?php echo !$expertReady ? 'disabled' : ''; ?>>
                                    <span id="button-text"><?php echo !$expertReady ? 'Payment Setup Required' : 'Pay & Sign Agreement'; ?></span>
                                    <span id="button-spinner" style="display: none;" class="inline-block ml-2">
                                        <svg class="animate-spin h-5 w-5 text-white inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                    </span>
                                </button>
                            </form>

                            <!-- Trust Badges -->
                            <div class="mt-8 pt-8 border-t border-gray-200">
                                <div class="flex items-center justify-center gap-6 text-sm text-gray-800">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-labelledby="ssl-icon-title">
                                            <title id="ssl-icon-title">256-bit SSL encryption</title>
                                            <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span>256-bit SSL</span>
                                    </div>
                                    <div class="w-1 h-1 bg-gray-400 rounded-full"></div>
                                    <span>Powered by Stripe</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script>
        // Initialize Stripe
        const stripe = Stripe('<?php echo STRIPE_PUBLIC_KEY; ?>');
        const elements = stripe.elements();
        const cardElement = elements.create('card');
        cardElement.mount('#stripe-element');

        // Handle card errors
        cardElement.addEventListener('change', (event) => {
            const displayError = document.getElementById('stripe-errors');
            if (event.error) {
                displayError.textContent = event.error.message;
            } else {
                displayError.textContent = '';
            }
        });

        // Initialize Signature Pad with proper DPI scaling
        const canvas = document.getElementById('signature-pad');
        const rect = canvas.getBoundingClientRect();
        const dpr = window.devicePixelRatio || 1;
        
        canvas.width = rect.width * dpr;
        canvas.height = rect.height * dpr;
        
        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);
        
        const signaturePad = new SignaturePad(canvas, {
            backgroundColor: 'rgba(255, 255, 255, 0)',
            penColor: '#000000',
            dotSize: 2,
            minWidth: 0.5,
            maxWidth: 2.5,
            throttle: 16,
            velocityFilterWeight: 0.7
        });

        function clearSignature() {
            signaturePad.clear();
        }

        // Enhanced error display modal
        function showErrorModal(errorMessage, declineCode, actionText) {
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50';
            modal.innerHTML = `
                <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-8">
                    <div class="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 rounded-full mb-4">
                        <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4v.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 text-center mb-2">Payment Failed</h3>
                    <p class="text-gray-700 text-center mb-4">${escapeHtml(errorMessage)}</p>
                    ${actionText ? `<p class="text-sm text-gray-600 text-center mb-6 p-3 bg-blue-50 rounded-lg">${escapeHtml(actionText)}</p>` : ''}
                    <div class="space-y-3">
                        <button onclick="location.reload()" class="w-full py-3 px-4 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-all">
                            Try Again
                        </button>
                        <button onclick="document.querySelector('[onclick*=showErrorModal]').parentElement.parentElement.removeChild(document.querySelector('[onclick*=showErrorModal]').parentElement);" 
                                class="w-full py-3 px-4 border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 transition-all" onclick="this.parentElement.parentElement.parentElement.remove()">
                            Close
                        </button>
                        <a href="mailto:support@retainerlink.com?subject=Payment%20Issue%20(${declineCode || 'general'})" 
                           class="block w-full py-3 px-4 text-center text-gray-700 border border-gray-300 font-semibold rounded-lg hover:bg-gray-50 transition-all">
                            Contact Support
                        </a>
                    </div>
                </div>
            `;
            
            document.body.appendChild(modal);
            modal.onclick = (e) => {
                if (e.target === modal) modal.remove();
            };
            
            return modal;
        }

        function escapeHtml(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }

        // Form submission with enhanced error handling and rate limiting
        let isSubmitting = false;
        const FORM_SUBMIT_COOLDOWN = 5; // seconds
        let lastSubmitTime = 0;

        document.getElementById('payment-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const submitButton = document.getElementById('submit-button');
            const buttonText = document.getElementById('button-text');
            const buttonSpinner = document.getElementById('button-spinner');
            const signatureData = document.getElementById('signature-data');
            const errorContainer = document.getElementById('stripe-errors');
            const originalButtonText = 'Pay & Sign Agreement';

            // Rate limiting: prevent rapid submission (5 second cooldown)
            const now = Date.now() / 1000;
            if (isSubmitting || (now - lastSubmitTime) < FORM_SUBMIT_COOLDOWN) {
                const remainingSeconds = Math.ceil(FORM_SUBMIT_COOLDOWN - (now - lastSubmitTime));
                showErrorModal(
                    `Please wait ${remainingSeconds} second${remainingSeconds > 1 ? 's' : ''} before trying again.`,
                    'rate_limit',
                    'This prevents accidental duplicate charges.'
                );
                return;
            }

            if (signaturePad.isEmpty()) {
                const sigError = document.getElementById('signature-error');
                sigError.textContent = 'Please sign the agreement before submitting.';
                sigError.classList.remove('hidden');
                sigError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            // Mark as submitting and disable button
            isSubmitting = true;
            lastSubmitTime = now;
            submitButton.disabled = true;
            buttonText.style.display = 'none';
            buttonSpinner.style.display = 'inline-block';
            errorContainer.textContent = '';

            try {
                // Create payment token
                const { token } = await stripe.createToken(cardElement);

                if (token.error) {
                    showErrorModal(token.error.message, 'token_error', 'Please check your card details and try again.');
                    resetSubmitButton(submitButton, buttonText, buttonSpinner, originalButtonText);
                    return;
                }

                // Save signature data
                signatureData.value = signaturePad.toDataURL('image/png');

                // Create FormData
                const formData = new FormData(document.getElementById('payment-form'));
                formData.append('stripeToken', token.id);

                // Submit payment
                const response = await fetch('process_payment.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    // Redirect to success page (which will show success message and PDF download)
                    window.location.href = data.redirect;
                } else {
                    // Show detailed error modal with decline code if available
                    showErrorModal(
                        data.error || 'Payment could not be processed. Please try again.',
                        data.declineCode || 'unknown',
                        data.actionText || 'Try a different card or contact your bank.'
                    );
                    resetSubmitButton(submitButton, buttonText, buttonSpinner, originalButtonText);
                    // Keep signature on form for easier retry - don't clear it
                }
            } catch (error) {
                console.error('Error:', error);
                showErrorModal(
                    'A network error occurred. Please check your connection and try again.',
                    'network_error',
                    'If the problem persists, try using a different browser or network.'
                );
                resetSubmitButton(submitButton, buttonText, buttonSpinner, originalButtonText);
                // Keep signature on form for easier retry
            }
        });

        // Helper function to reset submit button state
        function resetSubmitButton(button, textEl, spinnerEl, originalText) {
            isSubmitting = false;
            button.disabled = false;
            textEl.textContent = originalText;
            textEl.style.display = 'inline';
            spinnerEl.style.display = 'none';
        }

        // Resize canvas on window resize
        window.addEventListener('resize', () => {
            const rect = canvas.getBoundingClientRect();
            const dpr = window.devicePixelRatio || 1;
            canvas.width = rect.width * dpr;
            canvas.height = rect.height * dpr;
            const ctx = canvas.getContext('2d');
            ctx.scale(dpr, dpr);
            signaturePad.clear();
        });

        // Handle PDF loading errors
        function handlePDFLoadError() {
            const pdfContainer = document.querySelector('.professional-card');
            if (pdfContainer) {
                pdfContainer.innerHTML = `
                    <div class="flex flex-col items-center justify-center h-full p-8 text-center">
                        <svg class="w-16 h-16 mx-auto mb-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4v2m0 4v2M9 6l6-6m0 0l6 6m-6-6v12m0 0l-6-6m6 6l6 6"/>
                        </svg>
                        <p class="font-semibold text-red-600 mb-2">PDF Loading Failed</p>
                        <p class="text-sm text-gray-600 mb-6">There was an error loading the PDF. This may be a temporary issue.</p>
                        <button onclick="location.reload()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                            ↻ Refresh Page
                        </button>
                        <p class="text-xs text-gray-500 mt-4">If the problem persists, please contact support.</p>
                    </div>
                `;
            }
        }
    </script>
</body>
</html>
