<?php
/**
 * StripeConnectVerifier - Verify Stripe Connect Account Status
 * Handles account verification and capability checking
 */

require_once __DIR__ . '/Logger.php';

class StripeConnectVerifier {
    private $logger;
    
    // Account status constants
    const STATUS_NOT_CONNECTED = 'not_connected';
    const STATUS_CONNECTED = 'connected';
    const STATUS_PENDING_REVIEW = 'pending_review';
    const STATUS_VERIFICATION_FAILED = 'verification_failed';
    const STATUS_RESTRICTED = 'restricted';
    
    // Capability status
    const CAPABILITY_ENABLED = 'active';
    const CAPABILITY_PENDING = 'pending';
    const CAPABILITY_DISABLED = 'inactive';
    
    public function __construct($logger = null) {
        $this->logger = $logger;
    }
    
    /**
     * Verify Stripe Connect account status
     * Returns array with status, message, and recommendations
     */
    public function verifyAccount($stripeConnectId) {
        try {
            // Stripe SDK loaded via Composer autoloader
            
            \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);
            
            // Get account details
            $account = \Stripe\Account::retrieve($stripeConnectId);
            
            // Check required capabilities
            $chargesEnabled = $account->charges_enabled ?? false;
            $transfersEnabled = $account->transfers_enabled ?? false;
            $payoutsEnabled = ($account->payouts_enabled ?? false);
            
            // Check if bank account is linked for payouts
            $bankAccountLinked = false;
            if (!empty($account->external_accounts)) {
                $bankAccountLinked = true;
            }
            
            // Determine overall status
            $status = $this->determineStatus($chargesEnabled, $transfersEnabled, $payoutsEnabled, $bankAccountLinked);
            
            // Get restrictions if any
            $restrictions = $this->getRestrictions($account);
            
            // Log verification
            if ($this->logger) {
                $this->logger->info(
                    "Stripe Connect account verified: $status",
                    Logger::CATEGORY_STRIPE,
                    [
                        'stripe_connect_id' => $stripeConnectId,
                        'charges_enabled' => $chargesEnabled,
                        'transfers_enabled' => $transfersEnabled,
                        'payouts_enabled' => $payoutsEnabled,
                        'bank_account_linked' => $bankAccountLinked,
                        'restrictions' => $restrictions
                    ]
                );
            }
            
            return [
                'success' => true,
                'status' => $status,
                'charges_enabled' => $chargesEnabled,
                'transfers_enabled' => $transfersEnabled,
                'payouts_enabled' => $payoutsEnabled,
                'bank_account_linked' => $bankAccountLinked,
                'restrictions' => $restrictions,
                'message' => $this->getStatusMessage($status, $restrictions),
                'recommendation' => $this->getRecommendation($status, $restrictions)
            ];
            
        } catch (\Stripe\Exception\ApiErrorException $e) {
            if ($this->logger) {
                $this->logger->error(
                    "Stripe Connect verification failed: " . $e->getMessage(),
                    Logger::CATEGORY_STRIPE,
                    ['stripe_connect_id' => $stripeConnectId]
                );
            }
            
            return [
                'success' => false,
                'status' => self::STATUS_VERIFICATION_FAILED,
                'error' => $e->getMessage(),
                'message' => 'Could not verify Stripe account status. Please try again.',
                'recommendation' => 'Contact support if this issue persists.'
            ];
        }
    }
    
    /**
     * Determine overall account status based on capabilities
     */
    private function determineStatus($chargesEnabled, $transfersEnabled, $payoutsEnabled, $bankAccountLinked) {
        // Fully operational
        if ($chargesEnabled && $transfersEnabled && $payoutsEnabled && $bankAccountLinked) {
            return self::STATUS_CONNECTED;
        }
        
        // Missing payout setup
        if (!$bankAccountLinked && $chargesEnabled && $transfersEnabled) {
            return self::STATUS_PENDING_REVIEW;
        }
        
        // Account under review or restricted
        if (!$chargesEnabled || !$transfersEnabled) {
            return self::STATUS_PENDING_REVIEW;
        }
        
        // Restricted account
        if (!$payoutsEnabled) {
            return self::STATUS_RESTRICTED;
        }
        
        return self::STATUS_PENDING_REVIEW;
    }
    
    /**
     * Get restrictions from Stripe account
     */
    private function getRestrictions($account) {
        $restrictions = [];
        
        // Check for charges restriction
        if (isset($account->requirements->currently_due) && !empty($account->requirements->currently_due)) {
            $restrictions['pending_verification'] = $account->requirements->currently_due;
        }
        
        // Check for eventual restrictions
        if (isset($account->requirements->eventually_due) && !empty($account->requirements->eventually_due)) {
            $restrictions['eventually_due'] = $account->requirements->eventually_due;
        }
        
        // Check for past due
        if (isset($account->requirements->past_due) && !empty($account->requirements->past_due)) {
            $restrictions['past_due'] = $account->requirements->past_due;
        }
        
        return $restrictions;
    }
    
    /**
     * Get user-friendly status message
     */
    public function getStatusMessage($status, $restrictions = []) {
        switch ($status) {
            case self::STATUS_CONNECTED:
                return '✓ Active - Your Stripe account is fully set up and ready to receive payments.';
                
            case self::STATUS_PENDING_REVIEW:
                if (!empty($restrictions['pending_verification'])) {
                    return '⏳ Pending Verification - Stripe needs: ' . 
                           implode(', ', $restrictions['pending_verification']) . 
                           '. Complete verification in your Stripe dashboard (3-5 business days).';
                } else if (!empty($restrictions['eventually_due'])) {
                    return '⚠ Additional Info Needed - Stripe needs more information. Complete verification in your Stripe dashboard.';
                }
                // Bank account missing - most common case
                return '⚠ Bank Account Required - Add your bank account to your Stripe dashboard to start receiving payments. This takes 5-10 minutes.';
                
            case self::STATUS_RESTRICTED:
                return '✗ Restricted - Your account has limitations. Contact Stripe support to resolve this before accepting payments.';
                
            case self::STATUS_VERIFICATION_FAILED:
                return '✗ Verification Error - Could not verify your Stripe account status.';
                
            case self::STATUS_NOT_CONNECTED:
            default:
                return 'Not Connected - Please connect your Stripe account to receive payments.';
        }
    }
    
    /**
     * Get user-friendly recommendation based on status
     */
    public function getRecommendation($status, $restrictions = []) {
        switch ($status) {
            case self::STATUS_CONNECTED:
                return 'Your account is ready! You can now accept payments on retainer agreements.';
                
            case self::STATUS_PENDING_REVIEW:
                if (!empty($restrictions['pending_verification'])) {
                    return 'Log into your Stripe dashboard and upload the required documents to activate your account (typically 3-5 business days).';
                }
                // Most common: bank account missing
                return 'Add your bank account in your Stripe dashboard: Settings → Bank account & transfers. Takes 5-10 minutes to set up.';
                
            case self::STATUS_RESTRICTED:
                return 'Contact Stripe support at support@stripe.com to review and resolve account restrictions before you can accept payments.';
                
            case self::STATUS_VERIFICATION_FAILED:
                return 'Please try reconnecting your Stripe account or contact support if the problem continues.';
                
            case self::STATUS_NOT_CONNECTED:
            default:
                return 'Click "Connect Stripe Account" to get started with payments.';
        }
    }
    
    /**
     * Get human-readable status for display with Font Awesome icons
     * 
     * Returns array with:
     * - 'badge': Text with icon for display
     * - 'class': Tailwind classes for styling
     * - 'icon': Font Awesome icon class (fa-circle-check, fa-hourglass, fa-circle-exclamation, fa-circle-question)
     */
    public function getStatusBadge($status) {
        switch ($status) {
            case self::STATUS_CONNECTED:
                return [
                    'badge' => 'Account Active',
                    'class' => 'bg-gradient-to-r from-green-50 to-emerald-50 text-green-800 border border-green-300 shadow-sm',
                    'icon' => 'fa-circle-check',
                    'iconClass' => 'text-green-600',
                    'dotClass' => 'bg-green-500'
                ];
                
            case self::STATUS_PENDING_REVIEW:
                return [
                    'badge' => 'Setup Required',
                    'class' => 'bg-gradient-to-r from-yellow-50 to-amber-50 text-yellow-800 border border-yellow-300 shadow-sm',
                    'icon' => 'fa-hourglass-end',
                    'iconClass' => 'text-yellow-600 animate-pulse',
                    'dotClass' => 'bg-yellow-500 animate-pulse'
                ];
                
            case self::STATUS_RESTRICTED:
                return [
                    'badge' => 'Account Restricted',
                    'class' => 'bg-gradient-to-r from-red-50 to-rose-50 text-red-800 border border-red-300 shadow-sm',
                    'icon' => 'fa-circle-exclamation',
                    'iconClass' => 'text-red-600',
                    'dotClass' => 'bg-red-500'
                ];
                
            case self::STATUS_VERIFICATION_FAILED:
                return [
                    'badge' => 'Status Unknown',
                    'class' => 'bg-gradient-to-r from-gray-50 to-slate-50 text-gray-800 border border-gray-300 shadow-sm',
                    'icon' => 'fa-circle-question',
                    'iconClass' => 'text-gray-600',
                    'dotClass' => 'bg-gray-400'
                ];
                
            case self::STATUS_NOT_CONNECTED:
            default:
                return [
                    'badge' => 'Not Connected',
                    'class' => 'bg-gradient-to-r from-gray-50 to-slate-50 text-gray-800 border border-gray-300 shadow-sm',
                    'icon' => 'fa-circle-question',
                    'iconClass' => 'text-gray-600',
                    'dotClass' => 'bg-gray-400'
                ];
        }
    }

    /**
     * Get detailed account verification status
     * 
     * Returns information about what stage of verification the account is in:
     * - 'active': Fully verified, ready to receive payments
     * - 'submission_required': User hasn't submitted required info yet, show "Complete Setup" button
     * - 'under_review': User submitted all info, Stripe is verifying (don't show button, just waiting)
     * - 'restricted': Account has restrictions preventing payouts
     * - 'error': Unable to check status
     * 
     * @param string $stripeConnectId The Stripe Connect Account ID
     * 
     * @return array Status info with keys:
     *   - 'status': One of the values above
     *   - 'requirements': Array of requirements from Stripe
     *   - 'currently_due': Fields still needed from user
     *   - 'eventually_due': Fields needed for future capabilities
     *   - 'pending_verification': Fields user submitted, under review
     */
    public function getDetailedAccountStatus($stripeConnectId)
    {
        try {
            // Validate input
            if (empty($stripeConnectId)) {
                if ($this->logger) {
                    $this->logger->error('getDetailedAccountStatus called with empty account ID', Logger::CATEGORY_STRIPE);
                }
                return [
                    'status' => 'error',
                    'requirements' => null,
                    'currently_due' => [],
                    'eventually_due' => [],
                    'pending_verification' => [],
                ];
            }

            if (!preg_match('/^acct_/', $stripeConnectId)) {
                if ($this->logger) {
                    $this->logger->error('getDetailedAccountStatus called with invalid account ID format', Logger::CATEGORY_STRIPE);
                }
                return [
                    'status' => 'error',
                    'requirements' => null,
                    'currently_due' => [],
                    'eventually_due' => [],
                    'pending_verification' => [],
                ];
            }

            // Set API key
            \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

            // Retrieve account from Stripe
            $account = \Stripe\Account::retrieve($stripeConnectId);

            // Extract requirement details
            $chargesEnabled = $account->charges_enabled ?? false;
            $payoutsEnabled = $account->payouts_enabled ?? false;
            $requirements = $account->requirements ?? null;
            
            $currentlyDue = $requirements->currently_due ?? [];
            $eventuallyDue = $requirements->eventually_due ?? [];
            $pendingVerification = $requirements->pending_verification ?? [];

            // Log detailed status
            if ($this->logger) {
                $this->logger->info(
                    'Detailed account status checked',
                    Logger::CATEGORY_STRIPE,
                    [
                        'stripe_account_id' => $stripeConnectId,
                        'charges_enabled' => $chargesEnabled,
                        'payouts_enabled' => $payoutsEnabled,
                        'currently_due_count' => count($currentlyDue),
                        'pending_verification_count' => count($pendingVerification),
                    ]
                );
            }

            // Determine detailed status
            // Log for debugging
            if ($this->logger) {
                $this->logger->info(
                    'Account status check',
                    Logger::CATEGORY_STRIPE,
                    [
                        'stripe_connect_id' => $stripeConnectId,
                        'charges_enabled' => $chargesEnabled,
                        'payouts_enabled' => $payoutsEnabled,
                        'currently_due_count' => count($currentlyDue),
                        'currently_due' => $currentlyDue,
                        'pending_verification_count' => count($pendingVerification),
                        'pending_verification' => $pendingVerification,
                    ]
                );
            }

            // Active: Both capabilities enabled and no requirements
            if ($chargesEnabled && $payoutsEnabled && empty($currentlyDue) && empty($pendingVerification)) {
                return [
                    'status' => 'active',
                    'requirements' => $requirements,
                    'currently_due' => $currentlyDue,
                    'eventually_due' => $eventuallyDue,
                    'pending_verification' => $pendingVerification,
                ];
            }

            // Under Review: User has submitted data (pending_verification non-empty), regardless of currently_due
            // This is the KEY: If there are pending fields, user already submitted and Stripe is reviewing
            if (!empty($pendingVerification)) {
                return [
                    'status' => 'under_review',
                    'requirements' => $requirements,
                    'currently_due' => $currentlyDue,
                    'eventually_due' => $eventuallyDue,
                    'pending_verification' => $pendingVerification,
                ];
            }

            // Submission Required: User still needs to submit information (has currently_due, no pending_verification)
            if (!empty($currentlyDue)) {
                return [
                    'status' => 'submission_required',
                    'requirements' => $requirements,
                    'currently_due' => $currentlyDue,
                    'eventually_due' => $eventuallyDue,
                    'pending_verification' => $pendingVerification,
                ];
            }

            // Restricted: Account exists but payouts disabled
            if (!$payoutsEnabled && $chargesEnabled) {
                return [
                    'status' => 'restricted',
                    'requirements' => $requirements,
                    'currently_due' => $currentlyDue,
                    'eventually_due' => $eventuallyDue,
                    'pending_verification' => $pendingVerification,
                ];
            }

            // Default to pending if we can't determine
            return [
                'status' => 'pending',
                'requirements' => $requirements,
                'currently_due' => $currentlyDue,
                'eventually_due' => $eventuallyDue,
                'pending_verification' => $pendingVerification,
            ];

        } catch (\Stripe\Exception\InvalidRequestException $e) {
            // Account not found
            if ($this->logger) {
                $this->logger->error(
                    'Account not found: ' . $e->getMessage(),
                    Logger::CATEGORY_STRIPE,
                    ['stripe_account_id' => $stripeConnectId]
                );
            }
            return [
                'status' => 'error',
                'requirements' => null,
                'currently_due' => [],
                'eventually_due' => [],
                'pending_verification' => [],
            ];

        } catch (\Stripe\Exception\ApiErrorException $e) {
            // Other Stripe API errors
            if ($this->logger) {
                $this->logger->error(
                    'Stripe API error checking detailed account status: ' . $e->getMessage(),
                    Logger::CATEGORY_STRIPE,
                    [
                        'stripe_account_id' => $stripeConnectId,
                        'error_code' => $e->getStripeCode(),
                    ]
                );
            }
            return [
                'status' => 'error',
                'requirements' => null,
                'currently_due' => [],
                'eventually_due' => [],
                'pending_verification' => [],
            ];
        }
    }

    /**
     * Get simplified account status for Account Link flow
     * 
     * Returns one of: 'active', 'pending', 'restricted', 'error'
     * 
     * This method is optimized for the Account Link onboarding flow
     * where we need a quick status check without full verification details.
     * 
     * @param string $stripeConnectId The Stripe Connect Account ID
     * 
     * @return string One of: 'active', 'pending', 'restricted', 'error'
     */
    public function getAccountStatus($stripeConnectId)
    {
        try {
            // Validate input
            if (empty($stripeConnectId)) {
                if ($this->logger) {
                    $this->logger->error('getAccountStatus called with empty account ID', Logger::CATEGORY_STRIPE);
                }
                return 'error';
            }

            if (!preg_match('/^acct_/', $stripeConnectId)) {
                if ($this->logger) {
                    $this->logger->error('getAccountStatus called with invalid account ID format', Logger::CATEGORY_STRIPE);
                }
                return 'error';
            }

            // Set API key
            \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);

            // Retrieve account from Stripe
            $account = \Stripe\Account::retrieve($stripeConnectId);

            // Extract capability flags
            $chargesEnabled = $account->charges_enabled ?? false;
            $payoutsEnabled = $account->payouts_enabled ?? false;

            // Log status check
            if ($this->logger) {
                $this->logger->info(
                    'Account status checked',
                    Logger::CATEGORY_STRIPE,
                    [
                        'stripe_account_id' => $stripeConnectId,
                        'charges_enabled' => $chargesEnabled,
                        'payouts_enabled' => $payoutsEnabled,
                    ]
                );
            }

            // Determine status based on capabilities
            // Active: Both charges and payouts enabled
            if ($chargesEnabled && $payoutsEnabled) {
                return 'active';
            }

            // Restricted: Account exists but payouts disabled
            if (!$payoutsEnabled && $chargesEnabled) {
                return 'restricted';
            }

            // Pending: Everything else (needs verification)
            return 'pending';

        } catch (\Stripe\Exception\InvalidRequestException $e) {
            // Account not found
            if ($this->logger) {
                $this->logger->error(
                    'Account not found: ' . $e->getMessage(),
                    Logger::CATEGORY_STRIPE,
                    ['stripe_account_id' => $stripeConnectId]
                );
            }
            return 'error';

        } catch (\Stripe\Exception\ApiErrorException $e) {
            // Other Stripe API errors
            if ($this->logger) {
                $this->logger->error(
                    'Stripe API error checking account status: ' . $e->getMessage(),
                    Logger::CATEGORY_STRIPE,
                    [
                        'stripe_account_id' => $stripeConnectId,
                        'error_code' => $e->getStripeCode(),
                    ]
                );
            }
            return 'error';

        } catch (Exception $e) {
            // Generic exception
            if ($this->logger) {
                $this->logger->error(
                    'Unexpected error checking account status: ' . $e->getMessage(),
                    Logger::CATEGORY_STRIPE,
                    ['stripe_account_id' => $stripeConnectId]
                );
            }
            return 'error';
        }
    }
}
?>
