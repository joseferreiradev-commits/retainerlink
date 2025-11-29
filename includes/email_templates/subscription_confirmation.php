<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%); color: white; padding: 30px; border-radius: 8px 8px 0 0; text-align: center; }
        .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 8px 8px; }
        .section { margin-bottom: 25px; }
        .label { color: #666; font-size: 12px; text-transform: uppercase; margin-bottom: 5px; }
        .value { font-size: 16px; font-weight: 600; color: #000; }
        .button { display: inline-block; padding: 12px 30px; background: #7c3aed; color: white; text-decoration: none; border-radius: 6px; margin-top: 10px; }
        .footer { text-align: center; font-size: 12px; color: #999; margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; }
        .feature-list { list-style: none; padding: 0; margin: 20px 0; }
        .feature-list li { padding: 10px 0 10px 30px; position: relative; }
        .feature-list li:before { content: "✓"; position: absolute; left: 0; color: #7c3aed; font-weight: bold; font-size: 18px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="margin: 0; font-size: 28px;">Welcome to Pro</h1>
            <p style="margin: 10px 0 0 0; opacity: 0.9;">Your subscription is active</p>
        </div>
        <div class="content">
            <p>Hi {to_name},</p>
            <p>Thank you for upgrading to RetainerLink Pro! Your subscription is now active and you have access to all premium features.</p>

            <div class="section">
                <div class="label">Subscription Details</div>
                <div class="value">{tier} Plan</div>
                <div style="margin-top: 15px; color: #666;">
                    <div>Billed: <strong>{amount}</strong> on {billing_date}</div>
                    <div>Next billing date: {renews}</div>
                </div>
            </div>

            <p><strong>What's included with Pro:</strong></p>
            <ul class="feature-list">
                <li>Upload custom PDF retainer templates</li>
                <li>Unlimited retainers per month</li>
                <li>Priority email support</li>
                <li>Advanced analytics and reporting</li>
                <li>0% platform fee on all retainers</li>
            </ul>

            <center>
                <a href="{dashboard_url}" class="button">Start Creating Retainers</a>
            </center>

            <p style="margin-top: 30px; background: #f0f0f0; padding: 15px; border-radius: 6px; font-size: 14px;">
                <strong>Need help?</strong> Our support team is here to help. Just reply to this email or visit our support center.
            </p>

            <div class="footer">
                <p>RetainerLink © 2024 | Simplifying Retainer Agreements</p>
                <p>You can cancel your subscription anytime from your account settings.</p>
            </div>
        </div>
    </div>
</body>
</html>
