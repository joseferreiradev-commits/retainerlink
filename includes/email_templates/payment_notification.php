<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; background: #f5f5f7; }
        .email-content { background: white; border-radius: 8px; padding: 40px; }
        .header { color: #667eea; font-size: 24px; font-weight: 300; margin-bottom: 30px; }
        .amount { font-size: 28px; font-weight: 600; color: #22c55e; }
        .section { margin: 30px 0; padding: 20px; background: #f9f9f9; border-radius: 8px; }
        .label { color: #666; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
        .value { font-size: 16px; font-weight: 600; color: #333; margin-top: 5px; }
        .divider { border-top: 1px solid #eee; margin: 30px 0; }
        .button { display: inline-block; background: #667eea; color: white; padding: 12px 30px; border-radius: 6px; text-decoration: none; font-weight: 600; }
        .alert { background: #fef3c7; border-left: 4px solid #f59e0b; padding: 15px; border-radius: 4px; margin: 20px 0; }
        .footer { color: #999; font-size: 12px; margin-top: 40px; padding-top: 20px; border-top: 1px solid #eee; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="email-content">
            <div class="header">🎉 Payment Received!</div>
            
            <p>Hi <?php echo htmlspecialchars($toName); ?>,</p>
            
            <p>Great news! You've received a payment for a retainer agreement.</p>
            
            <div class="section">
                <div class="label">Case Name</div>
                <div class="value"><?php echo htmlspecialchars($caseName); ?></div>
            </div>
            
            <div class="section">
                <div class="label">Attorney Email</div>
                <div class="value"><?php echo htmlspecialchars($attorneyEmail); ?></div>
            </div>
            
            <div class="divider"></div>
            
            <div class="section">
                <div class="label">Retainer Amount</div>
                <div class="value"><?php echo htmlspecialchars($amount); ?></div>
                
                <div style="margin-top: 15px;">
                    <div class="label">Platform Fee (Free Tier)</div>
                    <div class="value">-<?php echo htmlspecialchars($platformFee); ?></div>
                </div>
                
                <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                    <div class="label">You Receive</div>
                    <div class="amount"><?php echo htmlspecialchars($expertReceives); ?></div>
                </div>
            </div>
            
            <div class="alert">
                <strong>💰 Payout Timeline:</strong> Your payment will be transferred to your Stripe account within <?php echo htmlspecialchars($payoutEstimate); ?>.
            </div>
            
            <div style="text-align: center; margin: 30px 0;">
                <a href="https://retainerlink.com/earnings.php" class="button">View in Dashboard</a>
            </div>
            
            <p style="margin-top: 30px; color: #666; font-size: 14px;">
                All your payments are automatically transferred to your connected Stripe account. You can track the status and payout details in your <strong>Transactions</strong> dashboard.
            </p>
            
            <p style="color: #666; font-size: 14px;">
                If you haven't connected your Stripe account yet, please do so in your <strong>Payout Settings</strong> to receive this payment.
            </p>
            
            <div class="footer">
                <p>RetainerLink - Connecting Legal Professionals with Experts</p>
                <p><a href="https://retainerlink.com" style="color: #667eea; text-decoration: none;">Visit RetainerLink</a></p>
            </div>
        </div>
    </div>
</body>
</html>
