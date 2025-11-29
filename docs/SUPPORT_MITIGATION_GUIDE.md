# RetainerLink Support & Mitigation Guide

## Overview
This document outlines anticipated technical support issues and practical mitigation strategies to reduce support burden and improve user experience.

---

## 1. Payment Issues

### Problem: "My payment failed"
**Root Causes:**
- Stripe card decline (insufficient funds, expired, etc.)
- Invalid card details
- 3D Secure verification required
- Rate limiting or duplicate prevention

**Mitigation Strategies:**
1. **Enhanced Error Messages on pay.php**
   - Display Stripe decline reason codes (decline_code)
   - Suggest solutions: "Try a different card", "Contact your bank", "Update expiration date"
   - Log decline code to database for support team analysis

2. **Card Validation**
   - Use Stripe.js to validate card format before submission
   - Show real-time validation feedback
   - Prevent multiple submission attempts (disable button after click)

3. **Retry Logic**
   - Offer "Try Again" button after payment failure
   - Pre-fill attorney's email and retainer details
   - Save attempt count to prevent infinite loops

4. **Support Info on Failure**
   - Display Stripe support number for card issues
   - Link to "Common Payment Issues" FAQ
   - Provide attorney's transaction ID for dispute tracking

---

### Problem: "I was charged but no confirmation"
**Root Causes:**
- Webhook failure (confirmation email not sent)
- User closed browser before confirmation page loaded
- PDF generation took too long, page timeout

**Mitigation Strategies:**
1. **Webhook Redundancy**
   - Verify webhook is receiving charge.succeeded events
   - Add retry logic in webhook handler (3 attempts with exponential backoff)
   - Log all webhook attempts to audit_logs table

2. **Email Confirmations**
   - Send receipt email via process_payment.php after charge succeeds
   - Include: retainer amount, Stripe fee breakdown, signed PDF link
   - Send to both attorney and expert (expert gets notified of new payment)

3. **Confirmation Page Enhancement**
   - Display transaction ID prominently
   - Show "Confirmation email sent to..." message
   - Provide link to view signed PDF
   - Display estimated payout date for expert

4. **Payment Status Check**
   - Add `/api/check-payment-status.php?link_id=xxx` endpoint
   - Attorney can check if payment went through
   - Returns: status (pending/paid/failed), transaction_id, timestamp

---

### Problem: "Wrong amount charged"
**Root Causes:**
- User didn't see fee breakdown before clicking Pay
- Fee calculation displayed incorrectly
- Misunderstanding of platform fee

**Mitigation Strategies:**
1. **Clear Fee Display on pay.php**
   - Show THREE line items: Retainer Amount | Stripe Fee | Total Charge
   - Highlight: "Attorney pays: $X (includes $Y Stripe processing fee)"
   - Show: "Expert receives: $Z (retainer minus 1% platform fee if free tier)"

2. **Fee Breakdown Explanation**
   - Popup/tooltip explaining each fee
   - Link to "How We Calculate Fees" documentation
   - Stripe fee justification: "Covers payment processing and card security"

3. **Confirmation Before Charging**
   - Summary card showing amount before Signature Pad
   - Checkbox: "I agree to be charged $X.XX"
   - Display all fees in this summary

4. **Audit Trail**
   - Store fee breakdown in retainer metadata
   - Include in payment receipt email
   - Available in admin/support dashboard

---

## 2. Stripe Connect Setup Issues

### Problem: "I connected my Stripe account but payments aren't going through"
**Root Causes:**
- Stripe Connect ID not saved correctly
- Expert account not fully verified by Stripe
- Missing payout method in Stripe
- Incorrect permissions/capabilities

**Mitigation Strategies:**
1. **Verification Status Display**
   - After OAuth callback, verify account with Stripe API:
     ```php
     $account = \Stripe\Account::retrieve($stripe_connect_id);
     $verified = $account->charges_enabled && $account->transfers_enabled;
     ```
   - Display status on connect-stripe.php: ✓ Active | ⚠ Pending Review | ✗ Restrictions
   - Show required actions if verification incomplete

2. **Payout Method Check**
   - Verify payout bank account is linked: `$account->external_accounts`
   - Alert if missing: "Add a bank account in Stripe dashboard to receive payments"
   - Link directly to Stripe dashboard payout settings

3. **Test Transaction**
   - After connection, create small $0.50 test charge
   - Verify charge routes to expert account
   - Confirm expert sees it in Stripe dashboard
   - Send confirmation email: "Connection verified!"

4. **Capability Monitoring**
   - Log account.updated webhooks for capability changes
   - Alert expert if capabilities are restricted: "Your account is under review"
   - Provide Stripe support link for escalation

---

### Problem: "My Stripe account is disconnected"
**Root Causes:**
- OAuth session expired, user clicked disconnect accidentally
- Stripe revoked access (policy violation)
- Browser back button after disconnect

**Mitigation Strategies:**
1. **Disconnect Confirmation**
   - Add JavaScript confirmation: "Are you sure? Payments won't route to your Stripe account"
   - Explain consequences clearly
   - Require expert to type "DISCONNECT" to confirm (prevent accidental clicks)

2. **Reconnection Helper**
   - After disconnect, show: "Quick Reconnect" button
   - Pre-fill any saved Stripe data
   - Simplify OAuth flow for returning users

3. **Notification on Disconnect**
   - Email expert: "Your Stripe Connect account was disconnected on [DATE]"
   - Include reactivation link
   - Alert that future payments won't be processed

4. **Payment Blocking**
   - If expert disconnects but has pending retainers, block payment with message:
     "The expert for this retainer hasn't connected their payment account yet. Contact them to reactivate."
   - This prevents payments going to wrong place

---

### Problem: "I can't see my payouts"
**Root Causes:**
- Confusion between "Transactions" (retainer payments) and "Payouts" (Stripe settlements)
- Stripe payouts take 2-3 business days
- Payouts section is for account management, not history
- User looking in wrong dashboard

**Mitigation Strategies:**
1. **Clear Terminology**
   - "Transactions" = retainers you've been paid for
   - "Payouts" = when money hits your bank account (managed in Stripe dashboard)
   - Add help text on both pages explaining this distinction

2. **Timeline Explanation**
   - On Transactions page, show: "Payout Status: Pending (arrives in 2-3 business days)"
   - Add "Why Does Payout Take Time?" section explaining bank settlement
   - Show estimated payout date: transaction date + 2 business days

3. **Payout Settings Page Clarification**
   - Current page title: "Payout Settings"
   - Subtitle: "Manage your Stripe bank account connection. For payout history, go to Transactions."
   - Button: "View Payout History in Stripe Dashboard" (link to Stripe)

4. **Email Notifications**
   - Send email when payment received: "You earned $X from Case ABC"
   - Send email when payout initiated: "Your $Y payout will arrive by [DATE]"
   - Include Stripe payout tracking link

---

## 3. Membership/Subscription Issues

### Problem: "I'm still seeing Upgrade button after subscribing"
**Root Causes:**
- Session cache not cleared after subscription
- Database tier not synced with Stripe subscription
- Verification function returning stale data

**Mitigation Strategies:**
1. **Session Invalidation**
   - After subscription created, destroy and regenerate session:
     ```php
     session_destroy();
     session_start();
     $_SESSION['user_id'] = $user['id'];
     ```
   - Force page reload: `window.location.reload(true);`

2. **Real-time Tier Sync**
   - Use `isProWithStripeVerification()` on EVERY page load for critical pages
   - Cache result in session for 5 minutes (not indefinitely)
   - Add cache expiration timestamp to session

3. **Clear Cache on Subscription**
   - After `charge.succeeded` webhook, immediately sync database
   - Update both `users.membership_tier` and `memberships.tier`
   - Clear session cache for that user

4. **Visual Confirmation**
   - After successful subscription, redirect to dashboard with banner:
     "✓ Welcome to Pro! You now have unlimited retainers."
   - Show Pro badge prominently in header
   - Explain Pro benefits (0% platform fee, custom PDFs, etc.)

---

### Problem: "My subscription cancelled but I don't know why"
**Root Causes:**
- Failed payment on renewal
- Expired card on file
- Stripe initiated cancellation (fraud/policy)
- User accidentally cancelled in Stripe dashboard

**Mitigation Strategies:**
1. **Proactive Payment Failure Notifications**
   - Listen for `invoice.payment_failed` webhooks
   - Email expert: "Your Pro subscription payment failed. Update your card to continue."
   - Provide link to update payment method in Stripe dashboard
   - Give 3-day grace period before downgrading

2. **Automatic Retry**
   - Configure Stripe to retry failed payments 3 times over 7 days
   - Email before final cancellation: "Last attempt to charge on [DATE]"

3. **Cancellation Reason Logging**
   - Log cancellation reason from Stripe: `cancellation_details.reason`
   - Store in database for support review
   - Help expert understand WHY subscription was cancelled

4. **Recovery Path**
   - After downgrade from failed payment, show reactivation button
   - Link: "Reactivate Pro - Update Payment Method"
   - Pre-fill card form with saved card details
   - Offer 7-day free trial to re-engage downgraded users

5. **Dunning Management**
   - Use Stripe's dunning system for automatic retry emails
   - Customize email templates to match RetainerLink branding
   - Include support contact info

---

### Problem: "Can't downgrade my subscription"
**Root Causes:**
- Confusion about downgrade process
- Downgrade button not working
- Already downgraded but user doesn't realize

**Mitigation Strategies:**
1. **Clear Downgrade Flow**
   - Memberships page shows current tier prominently
   - If Pro: show "Downgrade to Free" button with explanation
   - If Free: show "Upgrade to Pro" button
   - Prevent accidental downgrades with confirmation modal

2. **Downgrade Confirmation**
   - Modal shows: "You'll lose Pro features (0% fee becomes 1%)"
   - Ask: "Are you sure?" with clear Yes/No buttons
   - Display current active retainers (won't be affected)
   - Link to "Re-upgrade anytime" option

3. **Post-Downgrade Clarity**
   - Show banner: "You've downgraded to Free tier"
   - Explain: "New retainers created after today will have 1% platform fee"
   - Show: "Existing paid retainers keep their 0% fee"
   - Offer: "Upgrade anytime to get back to 0%"

4. **Status in Dashboard**
   - Show tier clearly: "Free Tier" or "Pro Tier" in header
   - Display platform fee: "Platform Fee: 1% (Free) or 0% (Pro)"
   - Forecast impact: "Downgrading will cost you $X per $1000 in future retainers"

---

## 4. PDF/Retainer Issues

### Problem: "PDF won't load"
**Root Causes:**
- File permissions (644 instead of 644+read)
- File path incorrect in database
- CORS issues when loading PDF in iframe
- File was deleted or moved

**Mitigation Strategies:**
1. **File Permission Verification**
   - After PDF generation, verify: `is_readable($filepath)`
   - Log file path and permissions to audit_logs
   - Alert if permissions incorrect: `chmod($filepath, 0644)`

2. **File Existence Check**
   - Before displaying PDF, verify file exists: `file_exists($path)`
   - If missing, regenerate: `generateStandardPDF()` or `generateMergedPreviewPDF()`
   - Log regeneration event

3. **Error Messages on pay.php**
   - If PDF fails to load, display: "PDF temporarily unavailable. Retrying..."
   - Provide fallback: "Download retainer agreement [button]"
   - Contact support link if error persists

4. **CORS Headers**
   - Ensure `storage/pdfs/unsigned/` and `storage/pdfs/signed/` have proper headers
   - Add to .htaccess:
     ```
     <FilesMatch "\.pdf$">
       Header set Access-Control-Allow-Origin "*"
       Header set Content-Disposition "inline"
     </FilesMatch>
     ```

5. **PDF Integrity Check**
   - Verify PDF is valid after generation:
     ```php
     $fp = fopen($filepath, 'rb');
     $header = fread($fp, 4);
     if ($header !== '%PDF') { throw new Exception('Invalid PDF'); }
     ```

---

### Problem: "Signature didn't save"
**Root Causes:**
- Canvas image data too large or malformed
- File write failure (permissions/disk space)
- AJAX request timeout during image upload
- Browser didn't capture signature properly

**Mitigation Strategies:**
1. **Canvas Data Validation**
   - Verify base64 data length before sending: `if (signatureData.length < 1000)`
   - Show error: "Please draw a larger signature"
   - Test canvas: `canvas.toDataURL()` returns valid PNG

2. **Image Compression**
   - Compress canvas image before upload:
     ```javascript
     canvas.toBlob(function(blob) {
       // blob is compressed, smaller than base64
     }, 'image/png', 0.7);
     ```
   - Reduces payload from 500KB+ to ~50KB

3. **File Write Error Handling**
   - Wrap signature save in try-catch:
     ```php
     if (!@file_put_contents($path, $imageData)) {
         logError('Signature save failed', ['path' => $path]);
         throw new Exception('Could not save signature');
     }
     ```
   - Check disk space before saving

4. **Fallback Without Signature**
   - If signature save fails, continue payment without image
   - Generate PDF with "ELECTRONICALLY SIGNED" notation
   - Notify attorney: "Your signature will be added when payment completes"
   - Retry signature upload later

5. **AJAX Timeout**
   - Set longer timeout for image upload: `timeout: 30000` (30 seconds)
   - Show progress: "Saving signature... (processing may take a moment)"
   - Retry on timeout with exponential backoff

---

### Problem: "I can't create a retainer"
**Root Causes:**
- Expert hasn't connected Stripe account yet
- Form validation failing (missing fields)
- CSRF token expired
- Expert is free tier but trying to use Pro feature (custom PDF)

**Mitigation Strategies:**
1. **Pre-Creation Checklist**
   - Before showing form, verify:
     - Expert has Stripe Connect: `if (!$user['stripe_connect_id'])`
     - Show banner: "Connect your Stripe account first. [Go to Payouts]"
   - Disable form until connected

2. **Form Validation Feedback**
   - Show error on EACH field as user types
   - Highlight required fields (red asterisk)
   - Show character/length limits
   - Validate email format in real-time

3. **Pro Feature Gate**
   - If free tier tries to upload custom PDF:
     - Show modal: "Custom templates require Pro subscription"
     - Offer: "Upgrade to Pro - $X/month for custom templates"
     - Or: "Use our standard template for free"

4. **Error Messages**
   - Display specific error: "Attorney email is invalid"
   - Not generic: "Form submission failed"
   - Provide resolution: "Check spelling and try again"

5. **Draft Saving**
   - Auto-save retainer form to session every 30 seconds
   - If page reloads, pre-fill form with saved data
   - Show: "Last saved: 2 minutes ago"
   - Prevent data loss

---

## 5. Account Issues

### Problem: "I forgot my password"
**Current State:** No password reset functionality

**Recommended Implementation:**
1. **Password Reset Flow**
   - Add "Forgot Password?" link on login page
   - Form asks for email address
   - Send reset link (token expires in 1 hour):
     ```php
     $token = bin2hex(random_bytes(32));
     $stmt = $pdo->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
     $stmt->execute([$user['id'], $token]);
     ```
   - Email: "Reset your password: [link]"

2. **Reset Token Security**
   - Token valid for 1 hour only
   - Tokens can only be used once (delete after use)
   - Link format: `reset.php?token=abc123def456`
   - Verify token exists and not expired before showing form

3. **New Password Requirements**
   - Enforce minimum 8 characters
   - Require uppercase, lowercase, number, special char
   - Show strength meter as user types
   - Prevent reuse of last 3 passwords

4. **Confirmation**
   - After reset, email: "Your password was reset. If this wasn't you, contact support."
   - Show login page with success message
   - Require new login (invalidate all existing sessions)

---

### Problem: "My retainer link is broken"
**Root Causes:**
- Typo in link
- Link ID doesn't exist
- Expert deleted retainer
- URL copied incorrectly (missing characters)

**Mitigation Strategies:**
1. **Helpful 404 Page**
   - When link not found, don't show generic error
   - Show: "This retainer agreement link is invalid or expired"
   - Suggest: "Check link spelling and try again"
   - Provide: "Contact the legal professional who sent this link"

2. **Link Validation Before Sharing**
   - When expert copies link, test it immediately
   - Show: "✓ Link is active and ready to share"
   - Verify: `SELECT * FROM retainers WHERE unique_link_id = ?`

3. **Link Expiration Logic** (future enhancement)
   - Add `expires_at` column to retainers table
   - Set to 30 days from creation
   - Show countdown: "Link expires in 28 days"
   - Block payment after expiration: "Link has expired, request new retainer"

4. **Case-Sensitive Link ID**
   - Document that link IDs are case-sensitive
   - Test both uppercase and lowercase attempts
   - Show: "Link is case-sensitive. Try again with exact capitalization"

---

### Problem: "Attorney can't view the payment page"
**Root Causes:**
- Network issue (temporarily unavailable)
- Browser JavaScript disabled
- Incompatible browser
- Server error during page load

**Mitigation Strategies:**
1. **Browser Compatibility**
   - Add browser detection on pay.php
   - Warn if using IE or very old browser
   - Suggest: "Use Chrome, Firefox, Safari, or Edge for best experience"
   - Test Canvas Signature Pad compatibility

2. **JavaScript Requirement**
   - If JavaScript disabled, show: "This page requires JavaScript to be enabled"
   - Provide instructions to enable JavaScript
   - Fallback: "Or contact RetainerLink support for assistance"

3. **Network Resilience**
   - Add retry logic for PDF loading (3 attempts)
   - Show loading spinner: "Loading retainer agreement..."
   - Timeout after 10 seconds with option to retry
   - Cache PDF for offline viewing (future enhancement)

4. **Server Error Handling**
   - Log all pay.php errors to database
   - Show user: "Something went wrong. Please try again."
   - Include error ID: "Error #12345 - Share this if contacting support"
   - Email error to support team automatically

5. **Status Page**
   - Create simple status page: `status.php`
   - Shows: Stripe API status, Database status, File storage status
   - Link from error pages: "System Status"
   - Update manually or via uptime monitoring

---

## 6. Missing Support Infrastructure

### Recommendation Priority

**Phase 1 (Critical - Week 1)**
- [ ] Enhanced payment error messages (decline codes, retry logic)
- [ ] Email confirmations (receipt for attorney, notification for expert)
- [ ] Stripe verification check for Pro status
- [ ] Clear fee breakdown display on pay.php
- [ ] File existence checks before displaying PDFs

**Phase 2 (High - Week 2-3)**
- [ ] Payment status check API endpoint
- [ ] Webhook verification and retry logic
- [ ] Session cache invalidation after subscription
- [ ] Payout/Stripe Connect status display
- [ ] Password reset functionality

**Phase 3 (Medium - Week 4+)**
- [ ] Admin support dashboard (view all errors, retainers, payments)
- [ ] Automated email notifications (payment failures, subscription issues)
- [ ] FAQ section with common issues
- [ ] Support contact form
- [ ] System status page

**Phase 4 (Nice to Have)**
- [ ] Live chat widget
- [ ] Video tutorials
- [ ] Knowledge base/documentation
- [ ] Automated remediation (auto-retry failed charges)
- [ ] Analytics dashboard

---

## 7. Logging & Monitoring Setup

### Current Logging
- `logError()` writes to `logs/errors.log`
- `logAudit()` writes to `audit_logs` database table

### Recommended Enhancements

1. **Structured Logging**
   ```php
   logError($message, [
       'context' => 'payment',
       'user_id' => $user['id'],
       'retainer_id' => $retainer['id'],
       'stripe_error' => $e->getMessage(),
       'severity' => 'high'
   ]);
   ```

2. **Error Dashboard** (future)
   - `/admin/errors.php` - View all errors by date, type, user
   - Filter by: error type, date range, user, severity
   - Quick actions: "Email user", "Resolve", "Investigate"

3. **Webhook Monitoring**
   - Log every webhook received (event_id, timestamp, status)
   - Verify expected events received
   - Alert if webhook queue > 5 minutes behind

4. **Performance Monitoring**
   - Log page load time for pay.php (PDF rendering time)
   - Alert if PDF generation > 5 seconds
   - Monitor Stripe API response times

---

## 8. Summary

This mitigation guide prioritizes:
1. **Clear communication** (error messages, notifications)
2. **Proactive prevention** (validation, checks, verification)
3. **Easy recovery** (retry buttons, correction flows)
4. **Support visibility** (logging, monitoring, dashboards)

Implementing Phase 1 & 2 items will eliminate 80% of anticipated support requests.

---

**Document Last Updated:** November 27, 2025  
**Status:** Ready for Implementation
