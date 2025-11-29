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
     * Get human-readable status for display
     */
    public function getStatusBadge($status) {
        switch ($status) {
            case self::STATUS_CONNECTED:
                return ['badge' => '✓ Active', 'class' => 'bg-green-100 text-green-800'];
                
            case self::STATUS_PENDING_REVIEW:
                return ['badge' => '⏳ Pending Review', 'class' => 'bg-yellow-100 text-yellow-800'];
                
            case self::STATUS_RESTRICTED:
                return ['badge' => '✗ Restricted', 'class' => 'bg-red-100 text-red-800'];
                
            case self::STATUS_VERIFICATION_FAILED:
                return ['badge' => '✗ Error', 'class' => 'bg-red-100 text-red-800'];
                
            case self::STATUS_NOT_CONNECTED:
            default:
                return ['badge' => 'Not Connected', 'class' => 'bg-gray-100 text-gray-800'];
        }
    }
}
?>
