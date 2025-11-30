<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Logger.php';

class StripeAccountLinkManager
{
    private $apiKey;
    private $logger;

    /**
     * Initialize StripeAccountLinkManager with Stripe API key
     * 
     * @param string $apiKey Stripe secret key from environment
     * @param object $logger Optional logger instance for error tracking
     */
    public function __construct($apiKey, $logger = null)
    {
        if (empty($apiKey)) {
            throw new Exception('Stripe API key is required');
        }

        $this->apiKey = $apiKey;
        $this->logger = $logger;

        // Set Stripe API key for this instance
        \Stripe\Stripe::setApiKey($apiKey);
    }

    /**
     * Generate an Account Link for Stripe onboarding
     * 
     * This creates a URL that the expert can visit to complete their
     * Stripe account setup and verification. The expert will be redirected
     * back to your app after completing or exiting the onboarding.
     * 
     * @param string $stripeConnectId The Stripe Connect Account ID (acct_xxx)
     * @param string $returnUrl URL to redirect to after successful setup
     * @param string $refreshUrl URL to redirect to if expert needs to refresh
     * 
     * @return \Stripe\AccountLink|false Account Link object on success, false on error
     */
    public function generateAccountLink($stripeConnectId, $returnUrl, $refreshUrl)
    {
        try {
            // Validate inputs
            if (empty($stripeConnectId)) {
                throw new Exception('Stripe Connect ID is required');
            }

            if (!preg_match('/^acct_/', $stripeConnectId)) {
                throw new Exception('Invalid Stripe Connect ID format');
            }

            if (empty($returnUrl) || empty($refreshUrl)) {
                throw new Exception('Return URL and Refresh URL are required');
            }

            // Verify the account exists before creating link
            try {
                \Stripe\Account::retrieve($stripeConnectId);
            } catch (\Stripe\Exception\InvalidRequestException $e) {
                throw new Exception('Stripe account not found: ' . $e->getMessage());
            }

            // Create the Account Link
            $accountLink = \Stripe\AccountLink::create([
                'account' => $stripeConnectId,
                'type' => 'account_onboarding',
                'return_url' => $returnUrl,
                'refresh_url' => $refreshUrl,
            ]);

            // Log successful creation
            if ($this->logger) {
                $this->logger->info('Account Link created', Logger::CATEGORY_STRIPE, [
                    'stripe_account_id' => $stripeConnectId,
                    'link_expires_at' => $accountLink->expires_at,
                ]);
            }

            return $accountLink;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $errorMsg = 'Stripe API Error: ' . $e->getMessage();
            if ($this->logger) {
                $this->logger->error($errorMsg, Logger::CATEGORY_STRIPE, [
                    'stripe_account_id' => $stripeConnectId,
                    'error_type' => get_class($e),
                    'error_code' => $e->getStripeCode(),
                ]);
            }
            return false;

        } catch (Exception $e) {
            $errorMsg = 'Account Link Generation Error: ' . $e->getMessage();
            if ($this->logger) {
                $this->logger->error($errorMsg, Logger::CATEGORY_STRIPE, [
                    'stripe_account_id' => $stripeConnectId,
                ]);
            }
            return false;
        }
    }

    /**
     * Get the onboarding URL from an Account Link
     * 
     * This is a convenience method that generates an Account Link
     * and returns just the URL string for immediate use.
     * 
     * @param string $stripeConnectId The Stripe Connect Account ID
     * @param string $returnUrl URL to redirect to after setup
     * @param string $refreshUrl URL to redirect to if refresh needed
     * 
     * @return string|false The onboarding URL on success, false on error
     */
    public function getAccountLinkUrl($stripeConnectId, $returnUrl, $refreshUrl)
    {
        try {
            $accountLink = $this->generateAccountLink($stripeConnectId, $returnUrl, $refreshUrl);

            if ($accountLink === false) {
                return false;
            }

            return $accountLink->url;

        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error('Error getting Account Link URL: ' . $e->getMessage(), Logger::CATEGORY_STRIPE, [
                    'stripe_account_id' => $stripeConnectId,
                ]);
            }
            return false;
        }
    }

    /**
     * Check if an Account Link is still valid (not expired)
     * 
     * Account Links expire after 24 hours. This method checks
     * if a previously created link is still usable.
     * 
     * @param int $expiresAt Unix timestamp of link expiration
     * 
     * @return bool True if link is still valid, false if expired
     */
    public function isAccountLinkValid($expiresAt)
    {
        $currentTime = time();
        return $currentTime < $expiresAt;
    }
}
