# RetainerLink - Copilot AI Agent Instructions

## 🎯 Project Overview

**RetainerLink** is a SaaS platform connecting Legal Nurse Consultants (LNCs/Experts) with Attorneys to create, sign, and pay for retainer agreements instantly.

**Architecture**: PHP 8.2 + MySQL + Stripe API + FPDF/TCPDF PDF generation

**Key Constraint**: All fees are transparent and passed to attorneys. Experts are never charged Stripe processing fees.

---

## 🏗️ Critical Architecture Patterns

### 1. **Fee Structure (Non-Negotiable)**

- **Stripe Fee**: Always 2.9% + $0.30 (charged to attorney, NOT absorbed by platform)
- **Platform Fee**: 1% for free tier users, 0% for Pro tier (deducted from expert's retainer)
- **Display Rule**: Attorney always sees exact total charge (retainer + Stripe fee) BEFORE payment

**Key Files**:
- `includes/stripe_fee_calculator.php` - Centralized fee calculator (update constants here if Stripe changes rates)
- `process_payment.php` - Payment processing with fee logic
- `dashboard.php` - Fee calculator shown to experts creating retainers

**Important**: Stripe provides NO API for fee calculation. We use published rates (2.9% + $0.30). Update only 2 constants in `stripe_fee_calculator.php` if rates change.

### 2. **PDF Generation & Merging**

RetainerLink now uses **TCPDF for merging**, not plain FPDF.

**Workflow for Custom Uploads**:
1. Expert uploads PDF → stored in `storage/pdfs/unsigned/`
2. `generateMergedPreviewPDF()` uses TCPDF to:
   - Import all pages from original PDF
   - Append signature confirmation page
   - Save as `preview_pdf_path` in database
3. Attorney views merged PDF on `pay.php`
4. After signing, `generateSignedPDF()` appends actual signature to the merged PDF

**Key Files**:
- `includes/fpdf_helper.php` - PDF generation functions (FPDF for standard, TCPDF for merging)
- `libs/tcpdf/` - TCPDF library (required for PDF merging)
- `dashboard.php` - Custom PDF upload & preview generation
- `pay.php` - Display merged preview before signing

**Critical**: Custom uploads MUST show merged PDF (original + signature page), never standalone signature pages.

### 3. **Payment Flow**

**User Journey**:
1. **Expert** creates retainer in dashboard → chooses standard or custom PDF
2. **System** generates/stores PDF and creates unique `link_id`
3. **Attorney** visits pay.php with link → sees merged PDF + fee breakdown
4. **Attorney** reviews agreement and signs with Signature Pad (canvas-based)
5. **System** charges card via Stripe with total = retainer + Stripe fee
6. **Expert** receives retainer - platform fee (if free tier)

**Key Files**:
- `dashboard.php` - Retainer creation & custom PDF upload
- `pay.php` - Payment page with PDF preview & signature
- `process_payment.php` - Stripe charge & PDF signing
- `includes/auth.php` - User tier checking (free vs Pro)

### 4. **Stripe Account Link Onboarding** (NEW - v1.0+)

RetainerLink has migrated from Express Accounts (OAuth) to **Stripe Account Links** for better UX.

**Expert Setup Flow**:
1. Expert views dashboard → sees "⏳ Setup Required" if account pending
2. Expert clicks "Complete Your Stripe Setup" → redirected to Stripe Account Link
3. Expert completes onboarding on Stripe (5-15 minutes) → returns to callback
4. Dashboard shows "✅ Account Active" when verification complete

**Status Tracking**:
- `getAccountStatus()` - Checks real Stripe account status (active/pending/restricted/error)
- Four states: **active** (ready), **pending** (needs verification), **restricted** (flagged), **error** (check failed)
- Status checked before payment - attorneys cannot pay until expert account is **active**

**Key Files**:
- `includes/StripeAccountLinkManager.php` - Creates Account Links, manages onboarding flow
- `includes/StripeConnectVerifier.php` - Checks account status via `getAccountStatus()` method
- `public_html/stripe-setup-callback.php` - Handles returns from Stripe with status update
- `public_html/dashboard.php` - Shows status badge and setup button
- `public_html/pay.php` - Blocks payment if expert not active
- `public_html/process_payment.php` - Verifies status before charging attorney

**OAuth Code Status**:
- `public_html/connect-stripe.php` - **REMOVED** (Legacy Express Account OAuth flow deleted post-v1.0)
- Code has been fully removed as all experts have migrated to Account Links
- For reference on how Account Links work, see the Account Link setup flow above

---

## 📋 Key Code Conventions

### Database Columns & Usage
```php
// In retainers table:
$retainer['amount_cents']       // Always cents (5000 = $50.00)
$retainer['unsigned_pdf_path']  // Original uploaded or standard PDF
$retainer['preview_pdf_path']   // Merged PDF (custom) or NULL (standard)
$retainer['signed_pdf_path']    // Final signed PDF after payment
$retainer['template_type']      // 'uploaded' or 'standard'
$retainer['status']             // 'draft', 'sent', 'paid'
```

### Currency Handling
```php
// Always use cents internally:
$cents = toCents($dollars);           // "$5000.00" → 500000
$dollars = formatCurrency($cents);    // 500000 → "$5,000.00"

// Calculations always on cents (no floating point):
$fee = round($amount_cents * 0.03) + 30;
```

### PDF Function Signatures
```php
// For standard templates:
generateStandardPDF($linkId, $caseData);

// For custom uploads (merges original + signature page):
generateMergedPreviewPDF($retainer, $linkId);  // Returns file path

// After signing (appends actual signature):
generateSignedPDF($retainer, $signatureImagePath, $linkId);  // Returns file path
```

---

## 🔄 Common Workflows

### Creating a Test Retainer
```bash
1. Register test account: test@example.com / TestPass123!
2. Go to Dashboard → "New Retainer"
3. Fill: Attorney Email, Case Name, Amount ($100+)
4. Choose: Standard Template (quick) or Custom PDF (Pro feature)
5. System generates link_id and creates retainer record
```

### Testing Payment Flow
```bash
1. Copy payment link from retainer row
2. Open in new browser as "attorney"
3. View merged PDF (standard or custom + signature page)
4. Note fee breakdown shown on page
5. Test card: 4242 4242 4242 4242, any future date, any CVC
6. Sign with Signature Pad
7. Complete payment
8. Verify in Stripe Dashboard: charge = retainer + Stripe fee
```

### Updating Stripe Fees (If They Change)
```php
// File: includes/stripe_fee_calculator.php
const STRIPE_PERCENTAGE = 0.029;  // Change to 0.031 if Stripe updates to 3.1%
const STRIPE_FIXED_FEE = 30;      // Change to 35 if fixed fee goes to $0.35
// Save, test with one charge, fees update everywhere automatically
```

### Adding Custom PDF to Existing Retainer
```bash
1. Dashboard shows "Template" toggle (standard ↔ custom)
2. Click custom → file upload UI appears
3. Select PDF, system validates (PDF type, <10MB)
4. generateMergedPreviewPDF() creates merged preview
5. Stored as preview_pdf_path in database
6. pay.php automatically displays merged version
```

---

## ⚠️ Critical Gotchas & Rules

### Rule 1: Never Store Unmerged Custom PDFs as Preview
❌ **Wrong**: Store uploaded PDF path directly as preview_pdf_path
✅ **Right**: Call `generateMergedPreviewPDF()` to merge with signature page

### Rule 2: Attorney Must See Exact Total Before Stripe Checkout
❌ **Wrong**: Collect signature, then calculate Stripe fee
✅ **Right**: Show fee breakdown on pay.php, attorney authorizes exact amount, then charge

### Rule 3: File Size Display Must Use Proper Units
❌ **Wrong**: `file.size / (1024 * 1024)` → "0.0 MB" for 245KB file
✅ **Right**: Show in KB if <1MB: `sizeInKB.toFixed(1) + ' KB'`

### Rule 4: Custom PDFs Require Pro Tier
```php
if (!$isPremiumUser && $templateType === 'uploaded') {
    $error = 'Custom templates require Pro subscription';
}
```

### Rule 5: Signature Pages Are NOT Standalone Documents
Custom PDF signature pages must show reference that it's merged with original document above.

### Rule 6: Database Migrations - Check First, Then Create Only If New
**CRITICAL**: Before making ANY database structural changes:

1. ✅ **FIRST: Check `db/init.sql`** to see if the table/column already exists
2. ✅ **SECOND: Check conversation memory/context** to see if it was already created
3. ✅ **ONLY IF NEW**: Create schema change in `db/migration_YYYY_MM_DD_description.sql` file
4. ✅ **ONLY IF NEW: Update `db/init.sql`** to include the new/modified table definitions (source of truth for fresh installs)
5. ✅ **Provide exact SQL commands in chat** for user to run immediately
6. ✅ Wait for user confirmation before considering task complete

**Why This Pattern**:
- `db/init.sql` = source of truth for fresh installs
- Migration files = incremental changes for existing databases
- Chat commands = immediate execution verification
- Prevents creating redundant tables/migrations

**Non-Negotiable Rule**: ALWAYS check init.sql BEFORE making changes. If table exists, do NOT create migration file or provide SQL commands. If discovered after implementation, remove the redundant migration file immediately.

**Example - Table Already Exists**:
```
✅ Check init.sql: "password_resets table found at line 127"
✅ Result: Do NOT create migration file, do NOT provide SQL commands
✅ Action: Use existing table in code
```

**Example - Table Is New**:
```
✅ Check init.sql: "password_resets table NOT found"
✅ Create: db/migration_2025_11_28_add_password_reset.sql
✅ Update: db/init.sql with new table definition
✅ Provide: SQL commands in chat for immediate execution
```

**Critical Rule**: If init.sql is not updated, the task is INCOMPLETE.

---

## 📁 Directory Structure & Key Files

```
retainerlink/
├── includes/                          # Shared functions
│   ├── auth.php                      # Login/register, requireLogin(), isPro()
│   ├── utils.php                     # formatCurrency(), toCents(), logError()
│   ├── fpdf_helper.php               # PDF generation (FPDF + TCPDF)
│   └── stripe_fee_calculator.php    # Stripe fee logic (THE centralized calculator)
│
├── dashboard.php                      # Expert retainer creation & custom PDF upload
├── pay.php                            # Attorney payment page with merged PDF preview
├── process_payment.php                # Stripe charge & signature → signed PDF
│
├── config/database.php                # Database + Stripe API keys
├── storage/                           # File storage (ensure 755 permissions)
│   └── pdfs/unsigned/                # Unsigned/preview PDFs
│   └── pdfs/signed/                  # Signed PDFs after payment
│
├── libs/
│   ├── fpdf/                         # FPDF library (standard template PDFs)
│   └── tcpdf/                        # TCPDF library (merging custom + signature page)
│
└── db/init.sql                        # Database schema initialization
```

---

## 🚨 Debugging Guide

### Issue: Attorney Sees Only Signature Page, Not Original PDF
**Cause**: `preview_pdf_path` not set, or merge function failed
**Fix**:
1. Check `generateMergedPreviewPDF()` executed successfully
2. Verify TCPDF library exists: `libs/tcpdf/tcpdf.php`
3. Check database has `preview_pdf_path` column in retainers table
4. Verify `storage/pdfs/unsigned/` has 755 permissions

### Issue: File Upload Says "0 MB" for Non-Empty PDF
**Cause**: JavaScript calculation before file fully loads
**Fix**: In `dashboard.php`, ensure file size checks account for KB display for files <1MB

### Issue: Stripe Fee Calculation Doesn't Match Dashboard Display
**Cause**: Different formulas in different files
**Fix**: Ensure all calculations use `StripeFeeCalculator::calculateStripeFee()`, not hardcoded formulas

### Issue: Custom PDF Upload Not Appearing on pay.php
**Cause**: `unsigned_pdf_path` not set correctly, or preview generation failed
**Fix**:
1. Verify file stored: `storage/pdfs/unsigned/retainer_*.pdf` exists
2. Check database: `unsigned_pdf_path` column has value
3. If custom: check `preview_pdf_path` has merged file
4. Verify iframe src path correct: `/retainerlink/storage/pdfs/unsigned/filename.pdf`

---

## ✅ Testing Checklist (Before Committing)

- [ ] Fee calculation matches Stripe formula: `(amount * 0.03) + 0.30`
- [ ] Attorney sees fee breakdown on pay.php before clicking "Pay"
- [ ] Custom PDF uploads merge original + signature page (not just signature)
- [ ] File uploads validate type (PDF only) and size (<10MB)
- [ ] Signed PDFs include actual signature image overlay
- [ ] Platform fee deducted only for free tier (0% for Pro)
- [ ] All PDFs display correctly in iframe (no missing pages)
- [ ] Database updates for unsigned/preview/signed paths complete

---

## 🔗 Essential References

- **Stripe Pricing**: https://stripe.com/pricing (2.9% + $0.30 - last verified Nov 2024)
- **Stripe PHP SDK**: `libs/stripe-php/init.php`
- **TCPDF Docs**: `libs/tcpdf/README.md`
- **Database Schema**: `db/init.sql` (run this first)
- **Fee Documentation**: `STRIPE_FEE_CALCULATION.md` (detailed explanation of why no API exists)

---

## 📝 Example: Adding a New Feature

**Scenario**: Add email receipt after payment

1. **Update `process_payment.php`**: After successful charge, call mail() or email service
2. **Add email template**: `includes/email_templates/payment_receipt.php`
3. **Update schema** (if needed): Add email_sent column
4. **Test**: Create test retainer, pay, verify email received
5. **Logs**: Add `logError()` calls if mail fails
6. **Fee calculation**: No change needed (payment logic unchanged)

---

## 🎓 Success Criteria for AI Agents

You understand this codebase when you can:
1. ✅ Explain why experts are never charged Stripe fees
2. ✅ Update Stripe fee formula in one file and have it apply everywhere
3. ✅ Merge a custom PDF with signature page without losing original content
4. ✅ Calculate attorney's charge = retainer + Stripe fee (not retainer alone)
5. ✅ Ensure custom PDF uploads require Pro tier
6. ✅ Display file sizes correctly (KB for small files, MB for large)
7. ✅ Fix "blank PDF preview" issues by understanding merge function
8. ✅ Handle both standard and custom PDF templates in pay.php logic

---

## 👨‍💼 Senior Developer Behavior Guidelines

### Code Quality & Standards
- **DRY Principle**: Extract fee calculations to `stripe_fee_calculator.php` - never hardcode 2.9% or $0.30 elsewhere
- **Error Handling**: Always wrap PDF operations in try-catch; log failures to database via `logError()`
- **Type Safety**: Use strict type hints in function signatures; validate all user inputs (file uploads, amounts, emails)
- **Comments**: Document WHY logic exists (especially fee structure), not WHAT it does
- **Testing**: Write unit tests for fee calculations; test with edge cases ($0.01, $999,999)

### Database Practices
- **Transactions**: Wrap payment operations (charge Stripe → update retainer → sign PDF) in MySQL transaction
- **Indexes**: Add index on `link_id` in retainers table for fast lookups on pay.php
- **Data Validation**: Check NOT NULL constraints on `amount_cents`, `user_id`, `attorney_email`
- **Migrations**: Always create `db/migration_YYYY_MM_DD_description.sql` for schema changes; never ALTER TABLE in production code

### PDF & File Operations
- **Atomic Writes**: Generate PDFs to temp file first, then move to final location to prevent partial writes
- **Permissions**: Ensure `storage/pdfs/unsigned/` and `storage/pdfs/signed/` are 755; never 777
- **Cleanup**: Delete temporary files after successful merge; implement cleanup cron job for orphaned PDFs
- **Verification**: Always verify file exists before serving; return 404 gracefully, never expose paths

### Security
- **Payment**: Never log full credit card numbers; Stripe handles PCI compliance
- **Access Control**: Verify attorney can only view/pay retainers assigned to them (check `attorney_email` against auth)
- **File Access**: Validate `link_id` parameter on pay.php; prevent directory traversal attacks
- **Rate Limiting**: Implement rate limiter on payment endpoint to prevent brute force signature attacks
- **HTTPS Only**: All payment operations must be HTTPS; set Secure flag on session cookies

### Performance
- **Query Optimization**: Fetch retainer with all needed data in one query; avoid N+1 problems
- **Caching**: Cache fee calculations in session/Redis if recalculated frequently
- **PDF Generation**: Generate PDFs asynchronously for batches; sync for single requests
- **Image Optimization**: Compress signature images before embedding (canvas output is large)

### Feature Development
- **Backward Compatibility**: New features should not break existing retainers; use feature flags
- **Database Versioning**: Track schema version; support multiple versions during rolling deployments
- **API Versioning**: If adding REST endpoints, version them (`/api/v1/`, `/api/v2/`)
- **Feature Flags**: Use flags for gradual rollout (Pro tier access, new PDF merge logic)

### Configuration Management
- **Environment Variables**: Stripe keys, database credentials always in `.env`, never in code
- **Secrets**: Rotate Stripe keys quarterly; log all API key changes
- **Constants**: Store all business logic constants in config files; centralize (e.g., max PDF size, Pro tier discount)
- **Feature Config**: Make Pro tier discount configurable without code changes

### Monitoring & Observability
- **Logging**: Log all Stripe charges with amount, fee breakdown, retainer ID, timestamp
- **Alerts**: Alert on payment failures, fee calculation anomalies, failed PDF generation
- **Metrics**: Track: conversion rate (created → paid), average retainer amount, fee revenue
- **Audit Trail**: Store who created, modified, signed each retainer with timestamps

### Rule 7: Implementation Without Explanation
**WHEN**: User asks to "implement the selected block" or "implement code from the checklist"
**DO**: Write the code directly without any explanation of steps
**DON'T**: Describe what you're doing, explain the process, or provide commentary
**MARK**: Use manage_todo_list to track completion without verbose output
**UPDATE**: After implementation, mark the corresponding section as ✅ COMPLETE in the relevant checklist file (e.g., PRE_LAUNCH_CHECKLIST.md).

This rule accelerates development by reducing unnecessary explanations when user intent is clear.

### Rule 8: Use Centralized Logging & Email Classes
**WHEN**: Code requires logging or sending emails (user request or implementation block includes these)
**DO**: Use the centralized classes:
- **Logger class** (`includes/Logger.php`): For all logging with methods like:
  - `$logger->error($message, $context, Logger::CATEGORY_PAYMENT)`
  - `$logger->info($message, $context, Logger::CATEGORY_EMAIL)`
  - `$logger->logPaymentError()`, `$logger->logEmailError()`, etc.
- **EmailService class** (`includes/EmailService.php`): For all emails with methods like:
  - `$emailService->sendPaymentReceipt($email, $name, $data)`
  - `$emailService->sendPasswordReset($email, $name, $resetLink)`
  - `$emailService->send($email, $name, $subject, $htmlContent)`

**DON'T**: Use raw `mail()` calls or `error_log()` functions directly. Always use the centralized classes.

**Why**: Centralization provides logging, retry logic, error handling, templating, and SendGrid integration in one place.

**Implementation Pattern**:
```php
require_once 'includes/Logger.php';
require_once 'includes/EmailService.php';

$logger = new Logger();
$emailService = new EmailService($logger, getenv('SENDGRID_API_KEY'));

// Logging
$logger->error('Payment failed', ['retainer_id' => 123], Logger::CATEGORY_PAYMENT);

// Email
$emailService->sendPaymentReceipt('attorney@example.com', 'John Doe', [
    'link_id' => 'ABC123',
    'case_name' => 'Smith v Jones',
    'amount_formatted' => '$5,000.00',
    'transaction_id' => 'pi_123456'
]);
```

### Documentation Guidelines
- **Never** auto-generate completion reports, technical references, or implementation guides unless explicitly requested
- **Never** create summary markdown files after code changes
- **Only** update existing documentation files (copilot-instructions.md, etc.) when patterns change
- **Focus** on code implementation over documentation commentary
- **Communicate** changes directly via inline code comments (not external docs)

### Collaboration Patterns
- **Pull Requests**: Include ticket number; describe fee/security impact if changed
- **Code Review**: Require review of any fee calculation changes; test Stripe integration before merging
- **Documentation**: Update this file when adding patterns; keep it fresher than the code
- **Rollback Plan**: For each feature, document rollback steps (database cleanup, Stripe refunds, etc.)

---

**Last Updated**: November 26, 2025  
**Status**: Production Ready (Major feature: PDF merging complete)
