<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; background: #f5f5f7; }
        .email-content { background: white; border-radius: 8px; padding: 40px; }
        .header { color: #667eea; font-size: 24px; font-weight: 300; margin-bottom: 30px; }
        .amount { font-size: 28px; font-weight: 600; color: #667eea; }
        .section { margin: 30px 0; padding: 20px; background: #f9f9f9; border-radius: 8px; }
        .label { color: #666; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
        .value { font-size: 16px; font-weight: 600; color: #333; margin-top: 5px; }
        .divider { border-top: 1px solid #eee; margin: 30px 0; }
        .button { display: inline-block; background: #667eea; color: white; padding: 12px 30px; border-radius: 6px; text-decoration: none; font-weight: 600; }
        .footer { color: #999; font-size: 12px; margin-top: 40px; padding-top: 20px; border-top: 1px solid #eee; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="email-content">
            <div class="header">Payment Confirmation</div>
            
            <p>Hi <?php echo htmlspecialchars($toName); ?>,</p>
            
            <p>Your payment for the retainer agreement has been successfully processed.</p>
            
            <div class="section">
                <div class="label">Case Name</div>
                <div class="value"><?php echo htmlspecialchars($caseName); ?></div>
            </div>
            
            <div class="section">
                <div class="label">Legal Professional</div>
                <div class="value"><?php echo htmlspecialchars($expertName); ?></div>
            </div>
            
            <div class="divider"></div>
            
            <div class="section">
                <div class="label">Retainer Amount</div>
                <div class="value"><?php echo htmlspecialchars($amount); ?></div>
                
                <div style="margin-top: 15px;">
                    <div class="label">Processing Fee (Stripe)</div>
                    <div class="value"><?php echo htmlspecialchars($stripeFee); ?></div>
                </div>
                
                <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                    <div class="label">Total Charged</div>
                    <div class="amount"><?php echo htmlspecialchars($totalCharged); ?></div>
                </div>
            </div>
            
            <div class="section">
                <div class="label">Transaction ID</div>
                <div class="value"><?php echo htmlspecialchars($transactionId); ?></div>
                
                <div style="margin-top: 15px;">
                    <div class="label">Date</div>
                    <div class="value"><?php echo htmlspecialchars($date); ?></div>
                </div>
            </div>
            
            <?php if (!empty($pdfUrl)): ?>
            <div style="text-align: center; margin: 30px 0;">
                <a href="<?php echo htmlspecialchars($pdfUrl); ?>" class="button">View Signed Agreement</a>
            </div>
            <?php endif; ?>
            
            <p style="margin-top: 30px; color: #666; font-size: 14px;">
                If you have any questions about this transaction, please contact <?php echo htmlspecialchars($expertName); ?> or reach out to our support team.
            </p>
            
            <div class="footer">
                <p>RetainerLink - Connecting Legal Professionals with Experts</p>
                <p><a href="https://retainerlink.com" style="color: #667eea; text-decoration: none;">Visit RetainerLink</a></p>
            </div>
        </div>
    </div>
</body>
</html>
