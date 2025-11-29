<?php
/**
 * EmailService Class
 * Sends emails via SendGrid API
 * Install: composer require sendgrid/sendgrid
 */

use SendGrid\Mail\Mail;

class EmailService {
    private $logger;
    private $sendgridApiKey;
    private $fromEmail;
    private $fromName;

    public function __construct($logger, $sendgridApiKey, $fromEmail = 'noreply@retainerlink.com', $fromName = 'RetainerLink') {
        $this->logger = $logger;
        $this->sendgridApiKey = $sendgridApiKey;
        $this->fromEmail = $fromEmail;
        $this->fromName = $fromName;

        // Verify SendGrid SDK is available
        if (!class_exists('\SendGrid\Mail\Mail')) {
            throw new Exception('SendGrid SDK not installed. Run: composer require sendgrid/sendgrid');
        }
    }

    /**
     * Send a simple email
     */
    public function send($toEmail, $toName, $subject, $htmlContent, $plainTextContent = null) {
        try {
            $mail = new Mail();
            $mail->setFrom($this->fromEmail, $this->fromName);
            $mail->setSubject($subject);
            $mail->addTo($toEmail, $toName);
            
            $mail->addContent('text/html', $htmlContent);
            if ($plainTextContent) {
                $mail->addContent('text/plain', $plainTextContent);
            }

            $sendgrid = new \SendGrid($this->sendgridApiKey);
            $response = $sendgrid->send($mail);

            // Log success
            $this->logger->info("Email sent to $toEmail", $this->logger::CATEGORY_EMAIL, [
                'subject' => $subject,
                'status_code' => $response->statusCode()
            ]);

            return true;
        } catch (Exception $e) {
            $this->logger->logEmailError("Failed to send email to $toEmail: " . $e->getMessage(), [
                'to_email' => $toEmail,
                'subject' => $subject
            ]);
            return false;
        }
    }

    /**
     * Send payment receipt email to attorney
     */
    public function sendPaymentReceipt($toEmail, $toName, $data) {
        $subject = 'Payment Confirmation - RetainerLink Retainer #' . substr($data['link_id'], 0, 8);
        
        $htmlContent = $this->renderTemplate('payment_receipt', [
            'toName' => $toName,
            'caseNa me' => $data['case_name'],
            'amount' => $data['amount_formatted'],
            'stripeFee' => $data['stripe_fee_formatted'],
            'totalCharged' => $data['total_charged_formatted'],
            'transactionId' => $data['transaction_id'],
            'date' => date('F j, Y'),
            'pdfUrl' => $data['pdf_url'] ?? '',
            'expertName' => $data['expert_name'] ?? 'Legal Professional'
        ]);

        return $this->send($toEmail, $toName, $subject, $htmlContent);
    }

    /**
     * Send payment notification email to expert
     */
    public function sendPaymentNotification($toEmail, $toName, $data) {
        $subject = 'New Payment Received - ' . $data['case_name'];
        
        $htmlContent = $this->renderTemplate('payment_notification', [
            'toName' => $toName,
            'caseName' => $data['case_name'],
            'amount' => $data['amount_formatted'],
            'platformFee' => $data['platform_fee_formatted'],
            'expertReceives' => $data['expert_receives_formatted'],
            'attorneyEmail' => $data['attorney_email'],
            'date' => date('F j, Y'),
            'payoutEstimate' => '2-3 business days'
        ]);

        return $this->send($toEmail, $toName, $subject, $htmlContent);
    }

    /**
     * Send subscription confirmation email
     */
    public function sendSubscriptionConfirmation($toEmail, $toName, $data) {
        $subject = 'Welcome to Pro - RetainerLink';
        
        $htmlContent = $this->renderTemplate('subscription_confirmation', [
            'toName' => $toName,
            'planName' => 'Pro',
            'price' => $data['price_formatted'],
            'billingDate' => date('F j, Y'),
            'features' => [
                'Unlimited retainer agreements',
                'Upload custom PDF templates',
                '0% platform fee (save 1% per retainer)',
                'Priority support'
            ]
        ]);

        return $this->send($toEmail, $toName, $subject, $htmlContent);
    }

    /**
     * Send password reset email
     */
    public function sendPasswordReset($toEmail, $toName, $resetToken, $resetLink) {
        $subject = 'Reset Your RetainerLink Password';
        
        $htmlContent = $this->renderTemplate('password_reset', [
            'toName' => $toName,
            'resetLink' => $resetLink,
            'expiresIn' => '1 hour',
            'tokenExpires' => date('F j, Y \a\t g:i A', strtotime('+1 hour'))
        ]);

        return $this->send($toEmail, $toName, $subject, $htmlContent);
    }

    /**
     * Send payment failure notification
     */
    public function sendPaymentFailureNotice($toEmail, $toName, $data) {
        $subject = 'Payment Failed - RetainerLink Retainer';
        
        $htmlContent = $this->renderTemplate('payment_failure', [
            'toName' => $toName,
            'caseName' => $data['case_name'],
            'amount' => $data['amount_formatted'],
            'reason' => $data['decline_reason'] ?? 'Unknown',
            'retryLink' => $data['retry_link'],
            'supportEmail' => 'support@retainerlink.com'
        ]);

        return $this->send($toEmail, $toName, $subject, $htmlContent);
    }

    /**
     * Send Stripe Connect disconnection notice
     */
    public function sendStripeDisconnectNotice($toEmail, $toName) {
        $subject = 'Stripe Account Disconnected - RetainerLink';
        
        $htmlContent = $this->renderTemplate('stripe_disconnect', [
            'toName' => $toName,
            'reconnectLink' => '/connect-stripe.php',
            'message' => 'Your Stripe account has been disconnected. Reconnect to receive future payments.'
        ]);

        return $this->send($toEmail, $toName, $subject, $htmlContent);
    }

    /**
     * Send admin alert for critical errors
     */
    public function sendCriticalErrorAlert($adminEmail, $message, $category, $context) {
        $subject = '[CRITICAL] RetainerLink System Error - ' . $category;
        
        $htmlContent = $this->renderTemplate('error_alert', [
            'message' => $message,
            'category' => $category,
            'context' => json_encode($context, JSON_PRETTY_PRINT),
            'timestamp' => date('F j, Y \a\t g:i A'),
            'environment' => getenv('ENVIRONMENT') ?? 'production'
        ]);

        return $this->send($adminEmail, 'Admin', $subject, $htmlContent);
    }

    /**
     * Render email template with variables
     */
    private function renderTemplate($templateName, $variables = []) {
        $templatePath = __DIR__ . '/../includes/email_templates/' . $templateName . '.php';

        if (!file_exists($templatePath)) {
            throw new Exception("Email template not found: $templateName");
        }

        // Extract variables to make them available in template
        extract($variables);

        // Capture template output
        ob_start();
        include $templatePath;
        $htmlContent = ob_get_clean();

        return $htmlContent;
    }

    /**
     * Queue an email for later sending (for high-volume scenarios)
     */
    public function queueEmail($toEmail, $toName, $subject, $htmlContent, $pdo = null) {
        // Store in database for async processing
        if ($pdo) {
            try {
                $stmt = $pdo->prepare('
                    INSERT INTO email_queue (to_email, to_name, subject, html_content, status, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ');
                $stmt->execute([$toEmail, $toName, $subject, $htmlContent, 'pending']);
                
                $this->logger->info("Email queued for $toEmail", $this->logger::CATEGORY_EMAIL, [
                    'subject' => $subject
                ]);
                
                return true;
            } catch (Exception $e) {
                $this->logger->logEmailError("Failed to queue email: " . $e->getMessage());
                return false;
            }
        }

        return false;
    }

    /**
     * Process queued emails (call from background job/cron)
     */
    public static function processQueuedEmails($pdo, $logger) {
        try {
            // Get pending emails (limit 50 at a time)
            $stmt = $pdo->prepare('
                SELECT id, to_email, to_name, subject, html_content
                FROM email_queue
                WHERE status = "pending"
                ORDER BY created_at ASC
                LIMIT 50
            ');
            $stmt->execute();
            $emails = $stmt->fetchAll();

            $sent = 0;
            $failed = 0;

            foreach ($emails as $email) {
                try {
                    $service = new EmailService($logger, getenv('SENDGRID_API_KEY'));
                    if ($service->send($email['to_email'], $email['to_name'], $email['subject'], $email['html_content'])) {
                        // Mark as sent
                        $updateStmt = $pdo->prepare('
                            UPDATE email_queue SET status = "sent", updated_at = NOW() WHERE id = ?
                        ');
                        $updateStmt->execute([$email['id']]);
                        $sent++;
                    } else {
                        $failed++;
                    }
                } catch (Exception $e) {
                    $logger->logEmailError("Failed to send queued email: " . $e->getMessage());
                    $failed++;
                }
            }

            $logger->info("Processed queued emails: $sent sent, $failed failed", $logger::CATEGORY_EMAIL);
            return ['sent' => $sent, 'failed' => $failed];
        } catch (Exception $e) {
            $logger->logEmailError("Error processing email queue: " . $e->getMessage());
            return ['sent' => 0, 'failed' => 0];
        }
    }
}
