<?php
/**
 * RetainerLink - Attorney Payment & Signature Page
 * Professional bank-grade design
 */

require_once 'config/database.php';
require_once 'includes/utils.php';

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

// Get expert to check membership tier for fee calculation
$stmt = $pdo->prepare('SELECT membership_tier, stripe_connect_id FROM users WHERE id = ?');
$stmt->execute([$retainer['user_id']]);
$expertUser = $stmt->fetch();
$isFreeTier = ($expertUser['membership_tier'] === 'free');
$expertConnected = !empty($expertUser['stripe_connect_id']);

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
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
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
                <?php if (!empty($retainer['signed_pdf_path']) && file_exists($retainer['signed_pdf_path'])): ?>
                <div class="mb-8">
                    <a href="<?php echo htmlspecialchars('/retainerlink/storage/pdfs/signed/' . basename($retainer['signed_pdf_path'])); ?>" 
                       download 
                       class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                        Download Signed PDF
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
                <?php endif; ?>
                
                <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
                    <!-- Left: PDF Preview (Desktop) / Stacked (Mobile) -->
                    <div class="lg:col-span-3">
                        <div class="professional-card rounded-2xl overflow-hidden bg-gray-50" style="height: 500px;">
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
                                    style="width: 100%; height: 100%; border: none;">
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
                            <form id="payment-form" method="POST" action="process_payment.php" class="space-y-6" <?php echo !$expertConnected ? 'style="opacity: 0.5; pointer-events: none;"' : ''; ?>>
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="link_id" value="<?php echo htmlspecialchars($linkId); ?>">
                                <input type="hidden" name="signature_data" id="signature-data">

                                <!-- Signature Pad -->
                                <div>
                                    <label class="block text-sm font-semibold text-gray-900 mb-3">Your Signature</label>
                                    <canvas id="signature-pad" class="signature-pad w-full" height="80" <?php echo !$expertConnected ? 'disabled' : ''; ?>></canvas>
                                    <button type="button" onclick="clearSignature()" class="text-sm text-gray-500 hover:text-gray-700 mt-2" <?php echo !$expertConnected ? 'disabled' : ''; ?>>Clear Signature</button>
                                    
                                    <!-- Info about signed PDF -->
                                    <div class="mt-4 p-3 bg-blue-50 border border-blue-200 rounded-lg">
                                        <p class="text-xs text-blue-900">
                                            <strong>📝 Signed Document:</strong> After payment, a fully signed PDF will be generated and available for download. This process takes a few moments to complete.
                                        </p>
                                    </div>
                                </div>

                                <!-- Stripe Card Element -->
                                <div>
                                    <label class="block text-sm font-semibold text-gray-900 mb-3">Payment Details</label>
                                    <div id="stripe-element" <?php echo !$expertConnected ? 'style="opacity: 0.5;"' : ''; ?>></div>
                                    <div id="stripe-errors" class="text-red-600 text-sm mt-2"></div>
                                </div>

                                <!-- Terms -->
                                <div class="flex items-start gap-3 p-4 bg-blue-50 rounded-lg">
                                    <input type="checkbox" id="agree-terms" required class="mt-1" <?php echo !$expertConnected ? 'disabled' : ''; ?>>
                                    <label for="agree-terms" class="text-sm text-gray-700">
                                        I agree to the terms of this retainer agreement and authorize a charge of <strong><?php echo formatCurrency($totalChargeAmount); ?></strong> (retainer + processing fee) to my card.
                                    </label>
                                </div>

                                <!-- Submit Button -->
                                <button
                                    type="submit"
                                    id="submit-button"
                                    class="w-full py-4 px-6 bg-gradient-to-r from-green-600 to-green-700 text-white font-bold text-lg rounded-lg hover:shadow-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed"
                                    <?php echo !$expertConnected ? 'disabled' : ''; ?>>
                                    <?php echo !$expertConnected ? 'Payment Setup Required' : 'Pay & Sign Agreement'; ?>
                                </button>
                            </form>

                            <!-- Trust Badges -->
                            <div class="mt-8 pt-8 border-t border-gray-200">
                                <div class="flex items-center justify-center gap-6 text-sm text-gray-600">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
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

        // Form submission
        document.getElementById('payment-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const submitButton = document.getElementById('submit-button');
            const signatureData = document.getElementById('signature-data');

            if (signaturePad.isEmpty()) {
                alert('Please sign the agreement');
                return;
            }

            submitButton.disabled = true;
            submitButton.textContent = 'Processing...';

            try {
                // Create payment token
                const { token } = await stripe.createToken(cardElement);

                if (token.error) {
                    document.getElementById('stripe-errors').textContent = token.error.message;
                    submitButton.disabled = false;
                    submitButton.textContent = 'Pay & Sign Agreement';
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
                    document.getElementById('stripe-errors').textContent = data.error || 'Payment failed';
                    submitButton.disabled = false;
                    submitButton.textContent = 'Pay & Sign Agreement';
                    // Clear signature if payment failed so user can try again
                    signaturePad.clear();
                }
            } catch (error) {
                console.error('Error:', error);
                document.getElementById('stripe-errors').textContent = 'An error occurred. Please try again.';
                submitButton.disabled = false;
                submitButton.textContent = 'Pay & Sign Agreement';
                // Clear signature if error occurred
                signaturePad.clear();
            }
        });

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
    </script>
</body>
</html>
