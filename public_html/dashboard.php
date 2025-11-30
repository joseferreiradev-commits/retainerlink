<?php
/**
 * RetainerLink - LNC Dashboard
 * Create and manage retainer agreements
 * Apple-like simple design
 */

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';
require_once '../includes/fpdf_helper.php';
require_once '../includes/PDFIntegrityChecker.php';
require_once '../includes/Logger.php';
require_once '../includes/StripeConnectVerifier.php';
require_once '../includes/StripeAccountLinkManager.php';

requireLogin();
$user = getCurrentUser($pdo);

// Initialize PDF checker and logger
$logger = new Logger($pdo);
$pdfChecker = new PDFIntegrityChecker($logger);

// Verify Pro status with Stripe (sync database if needed)
isProWithStripeVerification($pdo, $user);
$user = getCurrentUser($pdo); // Refresh user data after verification

$isPremiumUser = ($user['membership_tier'] === 'pro');

$error = '';
$success = '';

// Handle retainer deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_retainer'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please try again.';
    } else {
        $retainerId = intval($_POST['retainer_id'] ?? 0);
        
        // Verify ownership
        $stmt = $pdo->prepare('SELECT id, user_id, status FROM retainers WHERE id = ? LIMIT 1');
        $stmt->execute([$retainerId]);
        $retainerToDelete = $stmt->fetch();
        
        if (!$retainerToDelete || $retainerToDelete['user_id'] !== $user['id']) {
            $error = 'Retainer not found or you do not have permission to delete it.';
        } elseif ($retainerToDelete['status'] === 'paid') {
            $error = 'Cannot delete a paid retainer.';
        } else {
            try {
                // Delete the retainer
                $stmt = $pdo->prepare('DELETE FROM retainers WHERE id = ?');
                $stmt->execute([$retainerId]);
                
                // Decrement retainers count if free tier
                if (!$isPremiumUser) {
                    $stmt = $pdo->prepare('UPDATE users SET retainers_count = GREATEST(retainers_count - 1, 0) WHERE id = ?');
                    $stmt->execute([$user['id']]);
                }
                
                // Log action
                logAudit($pdo, $user['id'], 'RETAINER_DELETED', 'retainers', $retainerId);
                
                $_SESSION['success'] = 'Retainer deleted successfully.';
                header('Location: dashboard.php');
                exit;
            } catch (Exception $e) {
                $error = 'Error deleting retainer. Please try again.';
                logError('Retainer deletion failed', ['user_id' => $user['id'], 'retainer_id' => $retainerId, 'error' => $e->getMessage()]);
            }
        }
    }
}

// Handle retainer creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_retainer'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please try again.';
    } else {
        // CRITICAL: Must have Stripe Connect set up before allowing retainer creation
        if (empty($user['stripe_connect_id'])) {
            $error = 'You must connect your Stripe account first. Click "Connect Now" to set up payment processing so attorneys can pay you.';
        }
        
        // Check free tier limit
        if (!$error && !$isPremiumUser) {
            if ($user['retainers_count'] >= FREE_TIER_RETAINER_LIMIT) {
                $error = 'Free plan limited to ' . FREE_TIER_RETAINER_LIMIT . ' retainer. Upgrade to Pro to send unlimited retainers.';
            }
        }
        
        if (!$error) {
            $attorneyEmail = sanitizeInput($_POST['attorney_email'] ?? '');
            $attorneyName = sanitizeInput($_POST['attorney_name'] ?? '');
            $caseName = sanitizeInput($_POST['case_name'] ?? '');
            $amount = floatval($_POST['amount'] ?? 0);
            $templateType = $_POST['template_type'] ?? 'standard';
            
            // Validation
            if (empty($attorneyEmail) || !isValidEmail($attorneyEmail)) {
                $error = 'Please enter a valid attorney email.';
            } elseif (empty($caseName)) {
                $error = 'Case name is required.';
            } elseif (!isValidDollarAmount($amount)) {
                $error = 'Amount must be at least $0.50.';
            } else if (!$isPremiumUser && $templateType === 'uploaded') {
                $error = 'Custom templates require a Pro subscription. Please select Standard Template or upgrade.';
            } else if ($templateType === 'uploaded' && empty($_FILES['custom_pdf']['name'])) {
                $error = 'Please upload a PDF file for custom template.';
            } else {
                // Handle file upload for custom templates
                $customPdfPath = null;
                if ($templateType === 'uploaded' && !empty($_FILES['custom_pdf']['name'])) {
                    // Validate file
                    if ($_FILES['custom_pdf']['error'] !== UPLOAD_ERR_OK) {
                        $error = 'File upload failed. Please try again.';
                    } elseif ($_FILES['custom_pdf']['type'] !== 'application/pdf') {
                        $error = 'Only PDF files are allowed.';
                    } elseif ($_FILES['custom_pdf']['size'] > 10 * 1024 * 1024) {
                        $error = 'File size exceeds 10MB limit.';
                    } else {
                        // Store the file
                        $fileName = 'retainer_' . generateLinkId() . '_' . time() . '.pdf';
                        $uploadDir = STORAGE_PATH . 'pdfs/unsigned/';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }
                        
                        $customPdfPath = $uploadDir . $fileName;
                        if (!move_uploaded_file($_FILES['custom_pdf']['tmp_name'], $customPdfPath)) {
                            $error = 'Failed to save uploaded file.';
                            $customPdfPath = null;
                        }
                    }
                }
                
                if (empty($error)) {
                    $amountCents = toCents($amount);
                    $linkId = generateLinkId();
                    
                    try {
                        // Insert retainer
                        $stmt = $pdo->prepare('
                            INSERT INTO retainers 
                            (user_id, unique_link_id, attorney_email, attorney_name, case_name, amount_cents, template_type, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ');
                        
                        $stmt->execute([$user['id'], $linkId, $attorneyEmail, $attorneyName, $caseName, $amountCents, $templateType, 'draft']);
                        
                        $retainerId = $pdo->lastInsertId();
                        
                        // Prepare retainer data for PDF generation
                        $retainerData = [
                            'case_name' => $caseName,
                            'attorney_name' => $attorneyName,
                            'attorney_email' => $attorneyEmail,
                            'amount_cents' => $amountCents,
                            'template_type' => $templateType,
                            'unsigned_pdf_path' => $customPdfPath ?? null
                        ];
                        
                        // Handle PDF based on template type
                        if ($templateType === 'uploaded' && !empty($customPdfPath)) {
                            // Validate uploaded PDF
                            if (!$pdfChecker->isValidPDF($customPdfPath)) {
                                $error = 'The uploaded PDF file is invalid or corrupted. Please try uploading again.';
                                // Delete the invalid retainer record
                                $stmt = $pdo->prepare('DELETE FROM retainers WHERE id = ?');
                                $stmt->execute([$retainerId]);
                            } else {
                                // Use uploaded PDF, but generate preview for payment page
                                $stmt = $pdo->prepare('UPDATE retainers SET unsigned_pdf_path = ? WHERE id = ?');
                                $stmt->execute([$customPdfPath, $retainerId]);
                                
                                // Generate preview showing signature page
                                $previewPath = generatePreviewPDF($retainerData, $linkId);
                                if ($previewPath) {
                                    // Verify preview PDF is valid
                                    if ($pdfChecker->isValidPDF($previewPath)) {
                                        // Store preview separately for display (we'll use this on pay.php)
                                        $stmt = $pdo->prepare('UPDATE retainers SET preview_pdf_path = ? WHERE id = ?');
                                        $stmt->execute([$previewPath, $retainerId]);
                                        
                                        $logger->info('Custom PDF uploaded and validated', Logger::CATEGORY_PDF, [
                                            'link_id' => $linkId,
                                            'file_size' => $pdfChecker->getFileSizeFormatted($customPdfPath)
                                        ]);
                                    } else {
                                        $logger->error('Generated preview PDF validation failed', Logger::CATEGORY_PDF, [
                                            'link_id' => $linkId,
                                            'preview_path' => $previewPath
                                        ]);
                                    }
                                }
                            }
                        } else if ($templateType === 'standard' || $templateType === 'premium') {
                            // Generate standard PDF
                            $pdfPath = generateStandardPDF($linkId, [
                                'case_name' => $caseName,
                                'attorney_name' => $attorneyName,
                                'attorney_email' => $attorneyEmail,
                                'expert_name' => $user['name'],
                                'amount_cents' => $amountCents
                            ]);
                            
                            if ($pdfPath) {
                                // Verify generated PDF is valid
                                if ($pdfChecker->isValidPDF($pdfPath)) {
                                    $stmt = $pdo->prepare('UPDATE retainers SET unsigned_pdf_path = ? WHERE id = ?');
                                    $stmt->execute([$pdfPath, $retainerId]);
                                    
                                    $logger->info('Standard PDF generated and validated', Logger::CATEGORY_PDF, [
                                        'link_id' => $linkId,
                                        'file_size' => $pdfChecker->getFileSizeFormatted($pdfPath)
                                    ]);
                                } else {
                                    $logger->error('Generated standard PDF validation failed', Logger::CATEGORY_PDF, [
                                        'link_id' => $linkId,
                                        'pdf_path' => $pdfPath
                                    ]);
                                    $error = 'PDF generation failed. Please try again.';
                                }
                            } else {
                                $error = 'Failed to generate PDF. Please try again.';
                                $logger->error('Standard PDF generation returned null', Logger::CATEGORY_PDF, [
                                    'link_id' => $linkId,
                                    'user_id' => $user['id']
                                ]);
                            }
                        }
                        
                        // Increment retainers count for free tier (only if no error)
                        if (empty($error) && !$isPremiumUser) {
                            $stmt = $pdo->prepare('UPDATE users SET retainers_count = retainers_count + 1 WHERE id = ?');
                            $stmt->execute([$user['id']]);
                        }
                        
                        // Log action
                        if (empty($error)) {
                            logAudit($pdo, $user['id'], 'RETAINER_CREATED', 'retainers', $retainerId, [
                                'case_name' => $caseName,
                                'amount_cents' => $amountCents
                            ]);
                        }
                        
                        $_SESSION['success'] = "Retainer created successfully!";
                        $_SESSION['link_id'] = $linkId;
                        $_SESSION['unique_url'] = APP_URL . '/pay.php?id=' . $linkId;
                        
                        header('Location: dashboard.php');
                        exit;
                    } catch (Exception $e) {
                        $error = 'Error creating retainer. Please try again.';
                        logError('Retainer creation failed', ['user_id' => $user['id'], 'error' => $e->getMessage()]);
                    }
                }
            }
        }
    }
}

// Get messages from session
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    $linkId = $_SESSION['link_id'] ?? '';
    $uniqueUrl = $_SESSION['unique_url'] ?? '';
    unset($_SESSION['success']);
    unset($_SESSION['link_id']);
    unset($_SESSION['unique_url']);
}

// Fetch user's retainers
$stmt = $pdo->prepare('SELECT * FROM retainers WHERE user_id = ? ORDER BY created_at DESC LIMIT 20');
$stmt->execute([$user['id']]);
$retainers = $stmt->fetchAll();

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - RetainerLink</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body {
            background: #f5f5f7;
        }
        .nav-link.active {
            color: #667eea;
            border-bottom: 2px solid #667eea;
        }
        /* Status badge responsive styling */
        @media (max-width: 768px) {
            .status-badge {
                font-size: 0.875rem;
                padding: 0.5rem 1rem;
            }
            .status-badge i {
                font-size: 1rem;
            }
        }
        /* Ensure status dot is visible on all screen sizes */
        .status-dot {
            min-width: 0.5rem;
            width: 0.5rem;
            height: 0.5rem;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <h1 class="text-2xl font-light">RetainerLink</h1>
                </div>
                <div class="flex items-center gap-6">
                    <a href="dashboard.php" class="nav-link active text-gray-700 hover:text-gray-900 font-medium pb-4">Dashboard</a>
                    <a href="earnings.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4">Transactions</a>
                    <a href="payouts.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4">Payouts</a>
                    <a href="memberships.php" class="nav-link text-gray-600 hover:text-gray-900 font-medium pb-4 <?php echo !$isPremiumUser ? 'bg-yellow-100 text-yellow-700 px-3 py-1 rounded-full' : ''; ?>">
                        <?php echo !$isPremiumUser ? 'Upgrade' : 'Pro'; ?>
                    </a>
                    <div class="flex items-center gap-3 border-l border-gray-200 pl-6">
                        <div class="text-right">
                            <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($user['name']); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($user['email']); ?></p>
                        </div>
                        <a href="logout.php" class="ml-4 text-gray-600 hover:text-gray-900">Sign Out</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <!-- Success Message -->
        <?php if ($success): ?>
            <div class="mb-8 p-6 bg-green-50 border border-green-200 rounded-2xl">
                <h3 class="text-lg font-medium text-green-900 mb-4">✓ <?php echo htmlspecialchars($success); ?></h3>
                <?php if ($uniqueUrl): ?>
                    <div class="bg-white p-4 rounded-lg mb-4">
                        <p class="text-sm text-gray-600 mb-3">Share this link with the attorney:</p>
                        <div class="flex items-center gap-2">
                            <input
                                type="text"
                                readonly
                                value="<?php echo htmlspecialchars($uniqueUrl); ?>"
                                class="flex-1 px-4 py-2 bg-gray-100 border border-gray-300 rounded-lg text-sm font-mono">
                            <button
                                onclick="copyToClipboard(this)"
                                data-text="<?php echo htmlspecialchars($uniqueUrl); ?>"
                                class="px-6 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium">
                                Copy Link
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Error Message -->
        <?php if ($error): ?>
            <div class="mb-8 p-4 bg-red-50 border border-red-200 rounded-lg">
                <p class="text-red-700 font-medium"><?php echo htmlspecialchars($error); ?></p>
            </div>
        <?php endif; ?>

        <!-- Stripe Connect Status Banner -->
        <?php 
        // Refresh user data to ensure we have the latest Stripe connection status
        // (in case they just came back from payouts.php)
        $user = getCurrentUser($pdo);
        if (empty($user['stripe_connect_id'])): ?>
            <div class="mb-8 p-6 bg-blue-50 border border-blue-200 rounded-2xl flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-medium text-blue-900 mb-1">Connect Your Stripe Account</h3>
                    <p class="text-blue-800">Start receiving payments instantly when attorneys sign your retainers</p>
                </div>
                <a href="payouts.php" class="flex-shrink-0 px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all">
                    Connect Now
                </a>
            </div>
        <?php else: 
            // Get account status using simplified check for Account Link flow
            $verifier = new StripeConnectVerifier();
            $accountLinkManager = new StripeAccountLinkManager(STRIPE_SECRET_KEY, $logger);
            
            // Check current account status (returns: 'active', 'pending', 'restricted', 'error')
            $accountStatus = $verifier->getAccountStatus($user['stripe_connect_id']);
            
            // Display session messaging from Stripe setup callback
            $setupCompleted = isset($_SESSION['stripe_setup_completed']) && $_SESSION['stripe_setup_completed'];
            $setupIncomplete = isset($_SESSION['stripe_setup_incomplete']) && $_SESSION['stripe_setup_incomplete'];
            
            if ($setupCompleted) {
                echo '<div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg flex items-start gap-3">';
                echo '<span class="text-2xl">✅</span>';
                echo '<div>';
                echo '<h3 class="font-semibold text-green-900">Great! Your setup is complete.</h3>';
                echo '<p class="text-sm text-green-700 mt-1">We\'re verifying your account. Check back in a few minutes to see your updated status.</p>';
                echo '</div>';
                echo '</div>';
                unset($_SESSION['stripe_setup_completed']);
            }
            
            if ($setupIncomplete) {
                echo '<div class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg flex items-start gap-3">';
                echo '<span class="text-2xl">⏳</span>';
                echo '<div>';
                echo '<h3 class="font-semibold text-yellow-900">Setup incomplete</h3>';
                echo '<p class="text-sm text-yellow-700 mt-1">Complete all required fields to activate your account and start receiving payments.</p>';
                echo '</div>';
                echo '</div>';
                unset($_SESSION['stripe_setup_incomplete']);
            }
            
            // Store status in variable for display
            $statusDisplay = '';
            $statusColor = '';
            $showSetupButton = false;
            $accountLinkUrl = '';
            $verificationStage = 'unknown'; // 'submission_required', 'under_review', 'active', etc.
            
            // Get DETAILED account status to distinguish between "needs to submit" and "waiting for verification"
            $verifier = new StripeConnectVerifier();
            $detailedStatus = $verifier->getDetailedAccountStatus($user['stripe_connect_id']);
            $verificationStage = $detailedStatus['status'];
            
            // Map detailed status to simplified status for badge display
            if ($verificationStage === 'active') {
                $accountStatus = 'active';
            } elseif ($verificationStage === 'submission_required') {
                $accountStatus = 'pending';
            } elseif ($verificationStage === 'under_review') {
                $accountStatus = 'pending'; // Still shows as pending, but won't show button
            } elseif ($verificationStage === 'restricted') {
                $accountStatus = 'restricted';
            } else {
                $accountStatus = 'error';
            }
            
            // Get badge info for display
            $statusBadgeInfo = $verifier->getStatusBadge(
                $accountStatus === 'active' ? StripeConnectVerifier::STATUS_CONNECTED :
                ($accountStatus === 'pending' ? StripeConnectVerifier::STATUS_PENDING_REVIEW :
                ($accountStatus === 'restricted' ? StripeConnectVerifier::STATUS_RESTRICTED :
                StripeConnectVerifier::STATUS_VERIFICATION_FAILED))
            );
            
            $statusDisplay = $statusBadgeInfo['badge'];
            $statusColor = $statusBadgeInfo['class'];
            $statusIcon = $statusBadgeInfo['icon'] ?? 'fa-circle-question';
            $statusIconClass = $statusBadgeInfo['iconClass'] ?? 'text-gray-600';
            $statusDot = $statusBadgeInfo['dotClass'] ?? 'bg-gray-400';
            
            // Only show "Complete Setup" button if user still needs to SUBMIT data
            // Don't show it if they already submitted and are waiting for Stripe review
            if ($verificationStage === 'submission_required') {
                $showSetupButton = true;
            }
            
            // Generate Account Link URL only if submission is required
            if ($showSetupButton) {
                try {
                    $returnUrl = APP_URL . '/stripe-setup-callback.php?type=success';
                    $refreshUrl = APP_URL . '/stripe-setup-callback.php?type=refresh';
                    $accountLinkUrl = $accountLinkManager->getAccountLinkUrl(
                        $user['stripe_connect_id'],
                        $returnUrl,
                        $refreshUrl
                    );
                    
                    // Log Account Link generation
                    $logger->info('Account Link generated for expert', Logger::CATEGORY_STRIPE, [
                        'user_id' => $user['id'],
                        'stripe_connect_id' => $user['stripe_connect_id'],
                        'verification_stage' => $verificationStage,
                        'account_link_url' => $accountLinkUrl
                    ]);
                    
                    // Add to audit trail
                    logAudit($pdo, $user['id'], 'STRIPE_ACCOUNT_LINK_CREATED', 'users', $user['id']);
                } catch (Exception $e) {
                    // Log the error with full context
                    $logger->error('Failed to generate Account Link', Logger::CATEGORY_STRIPE, [
                        'user_id' => $user['id'],
                        'stripe_connect_id' => $user['stripe_connect_id'],
                        'error_message' => $e->getMessage(),
                        'error_code' => $e->getCode()
                    ]);
                    
                    // Don't expose API error to user - show generic message
                    $accountLinkUrl = null;
                    $statusDisplay = '❓ Status Unknown';
                    $statusColor = 'bg-gray-100 text-gray-800';
                }
            }
        ?>
            <div class="mb-8 p-6 bg-white border rounded-2xl">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <div class="status-badge flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold <?php echo $statusColor; ?>">
                                <i class="fas <?php echo $statusIcon; ?> <?php echo $statusIconClass; ?>"></i>
                                <span><?php echo $statusDisplay; ?></span>
                            </div>
                            <div class="status-dot rounded-full <?php echo $statusDot; ?>"></div>
                        </div>
                        <h3 class="text-lg font-medium text-gray-900 mb-1">Stripe Account Status</h3>
                        
                        <?php if ($accountStatus === 'active'): ?>
                            <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-4">
                                <div class="flex items-start gap-3">
                                    <i class="fas fa-check-circle text-green-600 mt-0.5 flex-shrink-0 text-lg"></i>
                                    <div>
                                        <h4 class="font-semibold text-green-900 mb-1">Your Stripe Account is All Set!</h4>
                                        <p class="text-sm text-green-800">Your account is fully verified and ready to receive payments. Attorneys can now sign agreements and pay retainers immediately.</p>
                                    </div>
                                </div>
                            </div>
                        <?php elseif ($accountStatus === 'pending'): ?>
                            <?php if ($verificationStage === 'submission_required'): ?>
                                <!-- User needs to complete setup -->
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-tasks text-blue-600 mt-0.5 flex-shrink-0 text-lg"></i>
                                        <div>
                                            <h4 class="font-semibold text-blue-900 mb-1">Complete Your Account Setup</h4>
                                            <p class="text-sm text-blue-800">You have some information to provide before we can verify your account. Click below to complete the remaining steps.</p>
                                        </div>
                                    </div>
                                </div>
                                <p class="text-gray-600 mb-4">
                                    Please complete all required information to activate your account.
                                    <span class="inline-flex items-center ml-1 cursor-help" title="Stripe reviews your account to ensure compliance. This usually takes 5-15 minutes in our test environment.">
                                        <i class="fas fa-question-circle text-gray-400 hover:text-gray-600"></i>
                                    </span>
                                </p>
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-info-circle text-blue-600 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <h4 class="font-semibold text-blue-900 mb-2">What information is needed?</h4>
                                            <p class="text-sm text-blue-800 mb-3">Complete your business information, contact details, and banking information so we can verify your account.</p>
                                            <p class="text-xs text-blue-700"><strong>Timeline:</strong> Setup takes about 5-10 minutes. After submission, verification typically takes 5-15 minutes in sandbox or 1-3 business days in production.</p>
                                        </div>
                                    </div>
                                </div>
                                <?php if ($accountLinkUrl): ?>
                                    <a href="<?php echo htmlspecialchars($accountLinkUrl); ?>" class="inline-block px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition-all flex items-center gap-2">
                                        <i class="fas fa-arrow-right"></i>
                                        Complete Your Stripe Setup
                                    </a>
                                <?php endif; ?>
                            <?php elseif ($verificationStage === 'under_review'): ?>
                                <!-- User submitted, waiting for Stripe -->
                                <p class="text-gray-600 mb-4">
                                    Your account is being verified by Stripe. No further action is needed.
                                    <span class="inline-flex items-center ml-1 cursor-help" title="Stripe is reviewing your information to comply with payment regulations.">
                                        <i class="fas fa-question-circle text-gray-400 hover:text-gray-600"></i>
                                    </span>
                                </p>
                                <div class="bg-amber-50 border border-amber-200 rounded-lg p-4 mb-4">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-hourglass-end text-amber-600 mt-0.5 flex-shrink-0 text-lg animate-pulse"></i>
                                        <div>
                                            <h4 class="font-semibold text-amber-900 mb-1">Your Account is Being Verified</h4>
                                            <p class="text-sm text-amber-800">Great! You've submitted all required information. Stripe is now reviewing your account. Check back shortly to see if you're ready to receive payments.</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-info-circle text-blue-600 mt-0.5 flex-shrink-0"></i>
                                        <div>
                                            <h4 class="font-semibold text-blue-900 mb-2">What's happening now?</h4>
                                            <p class="text-sm text-blue-800 mb-3">Stripe is reviewing your information to comply with payment regulations. No further action is needed from you right now.</p>
                                            <p class="text-xs text-blue-700"><strong>Timeline:</strong> Usually 5-15 minutes in sandbox. In production, typically 1-3 business days. We'll notify you when verification is complete.</p>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Collapsible "What's Required?" Section -->
                            <div class="mt-4">
                                <button type="button" onclick="toggleSetupRequirements(this)" class="flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900 font-medium">
                                    <span class="text-lg">▼</span>
                                    <span>What's required for verification?</span>
                                </button>
                                <div class="setup-requirements hidden mt-3 p-4 bg-blue-50 rounded-lg border border-blue-200">
                                    <ul class="space-y-2 text-sm text-gray-700">
                                        <li class="flex items-start gap-2">
                                            <span class="text-blue-600 font-bold mt-0.5">✓</span>
                                            <span><strong>Business Information:</strong> Company name, address, and business type</span>
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-blue-600 font-bold mt-0.5">✓</span>
                                            <span><strong>Contact Details:</strong> Email, phone number, and website (if applicable)</span>
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-blue-600 font-bold mt-0.5">✓</span>
                                            <span><strong>Bank Account:</strong> For receiving payouts (5-10 minutes to add)</span>
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-blue-600 font-bold mt-0.5">✓</span>
                                            <span><strong>Verification Documents:</strong> Stripe may request ID or other documents (3-5 business days typical)</span>
                                        </li>
                                    </ul>
                                    <p class="text-xs text-gray-600 mt-3 leading-relaxed">
                                        You can complete setup step-by-step. Stripe will guide you through each requirement on their secure form.
                                    </p>
                                </div>
                            </div>
                        <?php elseif ($accountStatus === 'restricted'): ?>
                            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-4">
                                <div class="flex items-start gap-3">
                                    <i class="fas fa-exclamation-circle text-red-600 mt-0.5 flex-shrink-0 text-lg"></i>
                                    <div>
                                        <h4 class="font-semibold text-red-900 mb-1">Your Account Needs Attention</h4>
                                        <p class="text-sm text-red-800 mb-3">Your Stripe account has restrictions that prevent receiving payments. Contact our support team or Stripe support for assistance.</p>
                                        <a href="https://dashboard.stripe.com/account/verification" target="_blank" class="inline-flex items-center gap-2 text-sm font-semibold text-red-700 hover:text-red-900 underline">
                                            <i class="fas fa-external-link-alt"></i>
                                            View Stripe Dashboard
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 mb-4">
                                <div class="flex items-start gap-3">
                                    <i class="fas fa-circle-question text-slate-600 mt-0.5 flex-shrink-0 text-lg"></i>
                                    <div>
                                        <h4 class="font-semibold text-slate-900 mb-1">We Couldn't Check Your Account Status</h4>
                                        <p class="text-sm text-slate-800 mb-3">There was a temporary issue retrieving your account information. Please refresh the page to try again.</p>
                                        <button onclick="location.reload()" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-800">
                                            <i class="fas fa-sync-alt"></i>
                                            Refresh Page
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <a href="payouts.php" class="flex-shrink-0 text-gray-600 hover:text-gray-900 font-medium underline">
                        Manage
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Create Retainer Form -->
        <div class="bg-white rounded-2xl shadow-sm p-8 mb-12" <?php 
            // Refresh user data one more time before creating retainer form
            $user = getCurrentUser($pdo);
            $isPremiumUser = ($user['membership_tier'] === 'pro');
            echo empty($user['stripe_connect_id']) ? 'style="opacity: 0.6; pointer-events: none;"' : ''; 
        ?>>
            <h2 class="text-3xl font-light mb-8">Create New Retainer</h2>

            <form method="POST" enctype="multipart/form-data" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="create_retainer" value="1">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <!-- Attorney Email -->
                    <div>
                        <label class="block text-lg font-medium text-gray-900 mb-3">Attorney Email</label>
                        <input
                            type="email"
                            name="attorney_email"
                            required
                            placeholder="attorney@firm.com"
                            class="w-full px-6 py-4 border border-gray-300 rounded-xl text-lg placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>

                    <!-- Attorney Name -->
                    <div>
                        <label class="block text-lg font-medium text-gray-900 mb-3">Attorney Name</label>
                        <input
                            type="text"
                            name="attorney_name"
                            placeholder="John Smith"
                            class="w-full px-6 py-4 border border-gray-300 rounded-xl text-lg placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>

                    <!-- Case Name -->
                    <div>
                        <label class="block text-lg font-medium text-gray-900 mb-3">Case Name</label>
                        <input
                            type="text"
                            name="case_name"
                            required
                            placeholder="Smith v. Johnson"
                            class="w-full px-6 py-4 border border-gray-300 rounded-xl text-lg placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>

                    <!-- Amount -->
                    <div>
                        <label class="block text-lg font-medium text-gray-900 mb-3">Amount ($)</label>
                        <input
                            type="number"
                            name="amount"
                            id="amount-input"
                            required
                            min="0.50"
                            step="0.01"
                            placeholder="5000.00"
                            class="w-full px-6 py-4 border border-gray-300 rounded-xl text-lg placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500">
                        
                        <!-- Fee Calculator -->
                        <div class="mt-3 p-4 bg-blue-50 rounded-lg border border-blue-200">
                            <div class="space-y-2 text-sm">
                                <p class="text-blue-900">
                                    <strong>Retainer Amount:</strong> <span id="retainer-display">$0.00</span>
                                </p>
                                <p class="text-blue-900">
                                    <strong>+ Payment Processing & Handling Fee (3% + $0.30):</strong> <span id="processing-display">$0.00</span>
                                </p>
                                <div class="border-t border-blue-300 pt-2 mt-2">
                                    <p class="text-blue-900 font-semibold">
                                        <strong>Attorney Will Be Charged:</strong> <span id="attorney-charged">$0.00</span>
                                    </p>
                                </div>
                                <div class="border-t border-blue-300 pt-2 mt-2">
                                    <p class="text-green-700 font-semibold">
                                        <strong>You'll Receive:</strong> <span id="you-receive">$0.00</span>
                                    </p>
                                    <p class="text-xs text-green-700 mt-1" id="platform-fee-info"></p>
                                </div>
                            </div>
                            <p class="text-xs text-blue-700 mt-3 leading-relaxed">
                                <?php if ($isPremiumUser): ?>
                                    💎 <strong>Pro Member:</strong> Attorney pays the retainer + Stripe's processing fee. You receive 100% of the retainer, no platform fee.
                                <?php else: ?>
                                    📋 <strong>Free Member:</strong> Attorney pays the retainer + Stripe's processing fee. You receive 99% of the retainer (1% platform fee). <a href="memberships.php" class="underline hover:no-underline">Upgrade to Pro</a> to eliminate the 1% platform fee.
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Template Selection -->
                <div>
                    <label class="block text-lg font-medium text-gray-900 mb-4">Document Template</label>
                    <div class="space-y-3">
                        <label class="flex items-center p-4 border border-gray-300 rounded-xl cursor-pointer hover:bg-gray-50">
                            <input type="radio" name="template_type" value="standard" checked class="w-5 h-5 template-radio">
                            <span class="ml-4">
                                <span class="block font-medium text-gray-900">Use Standard Template</span>
                                <span class="text-sm text-gray-500">We'll generate a professional retainer agreement</span>
                            </span>
                        </label>
                        <label class="flex items-center p-4 border <?php echo !$isPremiumUser ? 'border-gray-200 bg-gray-50 cursor-not-allowed' : 'border-gray-300 hover:bg-gray-50 cursor-pointer'; ?> rounded-xl">
                            <input type="radio" name="template_type" value="uploaded" <?php echo !$isPremiumUser ? 'disabled' : ''; ?> class="w-5 h-5 template-radio">
                            <span class="ml-4">
                                <span class="block font-medium <?php echo !$isPremiumUser ? 'text-gray-400' : 'text-gray-900'; ?>">Upload Custom PDF</span>
                                <span class="text-sm <?php echo !$isPremiumUser ? 'text-gray-400' : 'text-gray-500'; ?>">
                                    <?php echo !$isPremiumUser ? 'Upgrade to Pro to upload custom contracts' : 'Use your own retainer agreement template'; ?>
                                </span>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- File Upload Field (shown only when custom template selected) -->
                <div id="file-upload-section" class="hidden">
                    <label class="block text-lg font-medium text-gray-900 mb-4">Upload Retainer Agreement PDF</label>
                    <div class="border-2 border-dashed border-purple-300 rounded-xl p-8 text-center cursor-pointer hover:border-purple-500 hover:bg-purple-50 transition-all" onclick="document.getElementById('pdf-file-input').click()">
                        <svg class="w-12 h-12 mx-auto text-purple-400 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <p class="text-gray-900 font-medium mb-1">Click to upload your PDF</p>
                        <p class="text-sm text-gray-500">or drag and drop</p>
                        <p class="text-xs text-gray-400 mt-2">PDF files up to 10MB</p>
                        <input type="file" id="pdf-file-input" name="custom_pdf" accept=".pdf" class="hidden">
                    </div>
                    <p id="file-name" class="text-sm text-gray-600 mt-3"></p>
                </div>

                <!-- Submit Button -->
                <div class="pt-6">
                    <button
                        type="submit"
                        class="w-full py-4 px-8 bg-gradient-to-r from-purple-600 to-purple-700 text-white text-xl font-medium rounded-xl hover:shadow-lg transition-all">
                        Create Retainer
                    </button>
                </div>
            </form>
        </div>

        <!-- Recent Retainers -->
        <div class="bg-white rounded-2xl shadow-sm p-8">
            <h2 class="text-3xl font-light mb-8">Recent Retainers</h2>

            <?php if (empty($retainers)): ?>
                <p class="text-gray-500 text-center py-12">No retainers created yet. Create one above to get started!</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="text-left py-3 px-4 font-medium text-gray-700">Case Name</th>
                                <th class="text-left py-3 px-4 font-medium text-gray-700">Attorney Email</th>
                                <th class="text-left py-3 px-4 font-medium text-gray-700">Amount</th>
                                <th class="text-left py-3 px-4 font-medium text-gray-700">Status</th>
                                <th class="text-left py-3 px-4 font-medium text-gray-700">Link</th>
                                <th class="text-left py-3 px-4 font-medium text-gray-700">Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($retainers as $retainer): ?>
                                <tr class="border-b border-gray-100 hover:bg-gray-50">
                                    <td class="py-4 px-4 font-medium text-gray-900"><?php echo htmlspecialchars($retainer['case_name']); ?></td>
                                    <td class="py-4 px-4 text-gray-700"><?php echo htmlspecialchars($retainer['attorney_email']); ?></td>
                                    <td class="py-4 px-4 font-medium text-gray-900"><?php echo formatCurrency($retainer['amount_cents']); ?></td>
                                    <td class="py-4 px-4">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium
                                            <?php echo match($retainer['status']) {
                                                'draft' => 'bg-gray-100 text-gray-800',
                                                'sent' => 'bg-blue-100 text-blue-800',
                                                'signed' => 'bg-yellow-100 text-yellow-800',
                                                'paid' => 'bg-green-100 text-green-800',
                                                default => 'bg-gray-100 text-gray-800'
                                            }; ?>">
                                            <?php echo ucfirst($retainer['status']); ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4">
                                        <button
                                            onclick="copyToClipboard(this)"
                                            data-text="<?php echo htmlspecialchars(APP_URL . '/pay.php?id=' . $retainer['unique_link_id']); ?>"
                                            class="text-purple-600 hover:text-purple-700 font-medium text-sm mr-4">
                                            Copy Link
                                        </button>
                                        <?php if ($retainer['status'] !== 'paid'): ?>
                                        <button
                                            onclick="confirmDelete(<?php echo $retainer['id']; ?>)"
                                            class="text-red-600 hover:text-red-700 font-medium text-sm">
                                            Delete
                                        </button>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-4 px-4 text-gray-600 text-sm"><?php echo formatDate($retainer['created_at'], 'M d, Y'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Fee calculator - Marketplace mode
        const amountInput = document.getElementById('amount-input');
        const attorneyChargedDisplay = document.getElementById('attorney-charged');
        const retainerDisplay = document.getElementById('retainer-display');
        const processingDisplay = document.getElementById('processing-display');
        const youReceiveDisplay = document.getElementById('you-receive');
        const platformFeeInfo = document.getElementById('platform-fee-info');
        const isPremium = <?php echo $isPremiumUser ? 'true' : 'false'; ?>;

        function updateFeeCalculator() {
            const retainerAmount = parseFloat(amountInput.value) || 0;
            
            // Payment processing & handling fee: 3% + $0.30
            const stripeFee = (retainerAmount * 0.03) + 0.30;
            
            // Attorney is charged: retainer + payment processing fee
            const attorneyCharged = retainerAmount + stripeFee;
            
            // Platform fee: 1% for free tier, 0% for pro
            const platformFee = isPremium ? 0 : retainerAmount * 0.01;
            
            // Expert receives: retainer minus platform fee
            const expertReceives = retainerAmount - platformFee;
            
            // Update displays
            retainerDisplay.textContent = '$' + retainerAmount.toFixed(2);
            processingDisplay.textContent = '$' + stripeFee.toFixed(2);
            attorneyChargedDisplay.textContent = '$' + attorneyCharged.toFixed(2);
            youReceiveDisplay.textContent = '$' + expertReceives.toFixed(2);
            
            // Platform fee info
            if (!isPremium && platformFee > 0) {
                platformFeeInfo.innerHTML = '(After 1% platform fee: -$' + platformFee.toFixed(2) + ')';
            } else if (isPremium) {
                platformFeeInfo.innerHTML = '✓ No platform fees (Pro member)';
            } else {
                platformFeeInfo.innerHTML = '';
            }
        }

        amountInput.addEventListener('input', updateFeeCalculator);
        updateFeeCalculator(); // Initialize on page load

        // Template selection toggle
        const templateRadios = document.querySelectorAll('.template-radio');
        const fileUploadSection = document.getElementById('file-upload-section');
        const fileInput = document.getElementById('pdf-file-input');
        const fileName = document.getElementById('file-name');

        function toggleFileUpload() {
            const selectedTemplate = document.querySelector('input[name="template_type"]:checked').value;
            if (selectedTemplate === 'uploaded') {
                fileUploadSection.classList.remove('hidden');
            } else {
                fileUploadSection.classList.add('hidden');
            }
        }

        templateRadios.forEach(radio => {
            radio.addEventListener('change', toggleFileUpload);
        });

        // File input handling
        fileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                const file = e.target.files[0];
                if (file.type === 'application/pdf') {
                    const sizeInBytes = file.size;
                    const sizeInMB = sizeInBytes / (1024 * 1024);
                    const sizeInKB = sizeInBytes / 1024;
                    
                    // Display in KB if less than 1MB, otherwise in MB
                    let sizeDisplay;
                    if (sizeInMB >= 1) {
                        sizeDisplay = sizeInMB.toFixed(2) + ' MB';
                    } else if (sizeInKB >= 1) {
                        sizeDisplay = sizeInKB.toFixed(1) + ' KB';
                    } else {
                        sizeDisplay = sizeInBytes + ' bytes';
                    }
                    
                    if (sizeInMB <= 10) {
                        fileName.textContent = '✓ ' + file.name + ' (' + sizeDisplay + ')';
                        fileName.classList.remove('text-red-600');
                        fileName.classList.add('text-green-600');
                    } else {
                        fileName.textContent = '✗ File size exceeds 10MB limit (' + sizeDisplay + ')';
                        fileName.classList.add('text-red-600');
                        fileInput.value = '';
                    }
                } else {
                    fileName.textContent = '✗ Only PDF files are allowed';
                    fileName.classList.add('text-red-600');
                    fileInput.value = '';
                }
            }
        });

        // Drag and drop
        const uploadSection = document.getElementById('file-upload-section');
        if (uploadSection) {
            const dropZone = uploadSection.querySelector('.border-dashed');
            
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                dropZone.addEventListener(eventName, preventDefaults, false);
            });

            function preventDefaults(e) {
                e.preventDefault();
                e.stopPropagation();
            }

            ['dragenter', 'dragover'].forEach(eventName => {
                dropZone.addEventListener(eventName, () => {
                    dropZone.classList.add('border-purple-500', 'bg-purple-50');
                }, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                dropZone.addEventListener(eventName, () => {
                    dropZone.classList.remove('border-purple-500', 'bg-purple-50');
                }, false);
            });

            dropZone.addEventListener('drop', (e) => {
                const dt = e.dataTransfer;
                const files = dt.files;
                fileInput.files = files;
                const event = new Event('change', { bubbles: true });
                fileInput.dispatchEvent(event);
            }, false);
        }

        function copyToClipboard(button) {
            const text = button.getAttribute('data-text');
            navigator.clipboard.writeText(text).then(() => {
                const original = button.textContent;
                button.textContent = '✓ Copied!';
                setTimeout(() => {
                    button.textContent = original;
                }, 2000);
            });
        }

        function confirmDelete(retainerId) {
            if (confirm('Are you sure you want to delete this retainer? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                form.innerHTML = `
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="delete_retainer" value="1">
                    <input type="hidden" name="retainer_id" value="${retainerId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Toggle collapsible "What's Required?" section
        function toggleSetupRequirements(button) {
            const requirements = button.closest('div').querySelector('.setup-requirements');
            const arrow = button.querySelector('span:first-child');
            requirements.classList.toggle('hidden');
            arrow.textContent = requirements.classList.contains('hidden') ? '▼' : '▲';
        }
    </script>
</body>
</html>
