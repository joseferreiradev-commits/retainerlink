<?php
/**
 * RetainerLink - Attorney Payment & Signature Page
 * Professional bank-grade design
 */

require_once '../config/database.php';
require_once '../includes/utils.php';
require_once '../includes/stripe_fee_calculator.php';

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
$csrfToken = generateCSRFToken();

// Calculate fee breakdown for display
$feeBreakdown = StripeFeeCalculator::getFeeBreakdown($retainer['amount_cents']);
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
                <p class="text-sm text-gray-500">A confirmation email has been sent to you.</p>
            </div>
        </div>
    <?php else: ?>
        <!-- Main Content -->
        <div class="min-h-screen bg-slate-900 py-12">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
                    <!-- Left: PDF Preview (Desktop) / Stacked (Mobile) -->
                    <div class="lg:col-span-3">
                        <div class="professional-card rounded-2xl overflow-hidden h-full min-h-96 flex items-center justify-center bg-gray-50">
                            <?php if ($retainer['unsigned_pdf_path'] && file_exists($retainer['unsigned_pdf_path'])): ?>
                                <iframe
                                    src="<?php echo htmlspecialchars('/storage/pdfs/unsigned/' . basename($retainer['unsigned_pdf_path'])); ?>"
                                    class="w-full h-full"
                                    style="min-height: 600px;">
                                </iframe>
                            <?php else: ?>
                                <div class="text-center text-gray-500">
                                    <svg class="w-16 h-16 mx-auto mb-4 opacity-50" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M4 4a2 2 0 012-2h6a1 1 0 00-1-1v1a2 2 0 00-2 2v12a2 2 0 002 2h6v1a1 1 0 001 1h-6a2 2 0 01-2-2V4z"/>
                                    </svg>
                                    <p class="font-medium">PDF Document</p>
                                    <p class="text-sm">Standard retainer agreement template</p>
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
                                <p class="text-4xl font-bold text-green-600"><?php echo formatCurrency($retainer['amount_cents']); ?></p>
                            </div>

                            <!-- Payment Form -->
                            <form id="payment-form" method="POST" action="process_payment.php" class="space-y-6">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="link_id" value="<?php echo htmlspecialchars($linkId); ?>">
                                <input type="hidden" name="signature_data" id="signature-data">

                                <!-- Signature Pad -->
                                <div>
                                    <label class="block text-sm font-semibold text-gray-900 mb-3">Your Signature</label>
                                    <canvas id="signature-pad" class="signature-pad w-full" height="120"></canvas>
                                    <button type="button" onclick="clearSignature()" class="text-sm text-gray-500 hover:text-gray-700 mt-2">Clear Signature</button>
                                </div>

                                <!-- Stripe Card Element -->
                                <div>
                                    <label class="block text-sm font-semibold text-gray-900 mb-3">Payment Details</label>
                                    <div id="stripe-element"></div>
                                    <div id="stripe-errors" class="text-red-600 text-sm mt-2"></div>
                                </div>

                                <!-- Fee Breakdown -->
                                <div class="p-4 bg-gray-50 rounded-lg border border-gray-200">
                                    <p class="text-xs text-gray-500 uppercase font-semibold mb-3">Payment Breakdown</p>
                                    <div class="space-y-2 mb-3 pb-3 border-b border-gray-200">
                                        <div class="flex justify-between items-center">
                                            <span class="text-sm text-gray-700">Retainer to Expert:</span>
                                            <span class="font-semibold text-gray-900"><?php echo formatCurrency($feeBreakdown['retainer_cents']); ?></span>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <span class="text-sm text-gray-700">Stripe Processing Fee:</span>
                                            <span class="text-sm text-gray-600"><?php echo formatCurrency($feeBreakdown['stripe_fee_cents']); ?></span>
                                        </div>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-sm font-semibold text-gray-900">Total Card Charge:</span>
                                        <span class="text-lg font-bold text-green-600"><?php echo formatCurrency($feeBreakdown['total_cents']); ?></span>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2 italic">Stripe processes 2.9% + $0.30 per transaction</p>
                                </div>

                                <!-- Terms -->
                                <div class="flex items-start gap-3 p-4 bg-blue-50 rounded-lg border border-blue-200">
                                    <input type="checkbox" id="agree-terms" required class="mt-1">
                                    <label for="agree-terms" class="text-sm text-gray-700">
                                        I agree to the terms of this retainer agreement and authorize the charge of <strong><?php echo formatCurrency($feeBreakdown['total_cents']); ?></strong> to my card (includes <?php echo formatCurrency($feeBreakdown['stripe_fee_cents']); ?> Stripe processing fee).
                                    </label>
                                </div>

                                <!-- Submit Button -->
                                <button
                                    type="submit"
                                    id="submit-button"
                                    class="w-full py-4 px-6 bg-gradient-to-r from-green-600 to-green-700 text-white font-bold text-lg rounded-lg hover:shadow-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                    Pay & Sign Agreement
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

        // Initialize Signature Pad
        const canvas = document.getElementById('signature-pad');
        const signaturePad = new SignaturePad(canvas, {
            backgroundColor: 'rgba(255, 255, 255, 0)',
            penColor: '#000000'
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

                const text = await response.text();
                console.log('Payment response status:', response.status);
                console.log('Payment response text:', text);
                
                let data;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Failed to parse JSON response:', e);
                    document.getElementById('stripe-errors').textContent = 'Server error: ' + text;
                    submitButton.disabled = false;
                    submitButton.textContent = 'Pay & Sign Agreement';
                    return;
                }

                if (data.success) {
                    window.location.href = 'pay.php?id=<?php echo $linkId; ?>';
                } else {
                    document.getElementById('stripe-errors').textContent = data.error || 'Payment failed';
                    submitButton.disabled = false;
                    submitButton.textContent = 'Pay & Sign Agreement';
                }
            } catch (error) {
                console.error('Error:', error);
                document.getElementById('stripe-errors').textContent = 'An error occurred. Please try again.';
                submitButton.disabled = false;
                submitButton.textContent = 'Pay & Sign Agreement';
            }
        });

        // Resize canvas on window resize
        window.addEventListener('resize', () => {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            canvas.width = canvas.offsetWidth * ratio;
            canvas.height = canvas.offsetHeight * ratio;
        });
    </script>
</body>
</html>
