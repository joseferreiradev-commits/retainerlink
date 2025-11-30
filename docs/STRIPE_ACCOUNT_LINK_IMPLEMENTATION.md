# Stripe Account Link Implementation Guide

**Objective**: Migrate from Express Accounts (OAuth-only) to Account Links (Onboarding flow) for better UX and clearer verification path for LNCs.

**Status**: Draft - Ready to implement  
**Date**: November 29, 2025

---

## Overview

This guide walks through replacing the current OAuth Express flow with Stripe's Account Link onboarding. Experts will see real-time verification status and a clear button to continue setup if pending.

**Key Changes**:
- ✅ No financial data collected by RetainerLink
- ✅ All sensitive info handled by Stripe
- ✅ Better UX with "Continue Setup" button for pending accounts
- ✅ Closer to production-ready architecture

---

## Phase 1: Create Account Link Helper Functions

### Step 1.1: Create StripeAccountLinkManager.php
- [x] Create file: `includes/StripeAccountLinkManager.php`
- [x] Add class `StripeAccountLinkManager` with methods:
  - [x] `generateAccountLink($stripeConnectId, $returnUrl, $refreshUrl)` - Creates Stripe Account Link
  - [x] `getAccountLinkUrl($stripeConnectId)` - Returns onboarding URL
- [x] Include Stripe SDK: `\Stripe\AccountLink`
- [x] Add error handling for invalid account IDs
- [x] Test method exists and returns valid URL

### Step 1.2: Create Account Status Check Method
- [x] Add method `getAccountStatus($stripeConnectId)` to `StripeConnectVerifier.php`
- [x] Method should return:
  - `active` - Fully verified
  - `pending` - Needs verification
  - `restricted` - Account flagged
  - `error` - Unable to check
- [x] Use Stripe API: `\Stripe\Account::retrieve($stripeConnectId)`
- [x] Extract status from `charges_enabled` and `payouts_enabled` fields
- [x] Add logging for status checks

---

## Phase 2: Update Dashboard to Show Setup Status

### Step 2.1: Modify dashboard.php
- [x] Import new `StripeAccountLinkManager` class
- [x] After expert's Stripe account is created/loaded:
  - [x] Check account status using `getAccountStatus()`
  - [x] Store status in variable for display
- [x] Create conditional display logic:
  - [x] If `active`: Show "✅ Account Active" (green)
  - [x] If `pending`: Show "⏳ Setup Required" (yellow) + button
  - [x] If `restricted`: Show "⚠️ Account Restricted" (red)
  - [x] If `error`: Show generic error message

### Step 2.2: Add "Complete Setup" Button for Pending Accounts
- [x] If status is `pending`:
  - [x] Generate Account Link using `StripeAccountLinkManager`
  - [x] Display button: `<a href="[ACCOUNT_LINK_URL]" class="btn btn-primary">Complete Your Stripe Setup</a>`
  - [x] Add styling to make button prominent
- [x] Button text should be clear: "Complete Your Stripe Setup" or "Finish Verification"
- [x] Add helper text: "Complete verification on Stripe to receive payments"

### Step 2.3: Update Dashboard Styling/Layout
- [x] Create visual status indicator (badge, icon, color coding)
- [x] Move Stripe status section to prominent location (top of dashboard)
- [x] Add collapsible "What's Required?" section showing pending requirements
- [x] Test layout on mobile (responsive)

---

## Phase 3: Handle Account Link Redirects

### Step 3.1: Create Redirect Handler Page
- [x] Create file: `public_html/stripe-setup-callback.php`
- [x] Purpose: Handle returns from Stripe onboarding
- [x] Add logic:
  - [x] Check if expert is logged in
  - [x] Get their Stripe Connect ID from database
  - [x] Check new account status
  - [x] If now `active`: Show success message
  - [x] If still `pending`: Show next steps with link back to setup
  - [x] If `error`: Show error and support contact info

### Step 3.2: Update Return/Refresh URLs
- [x] In `StripeAccountLinkManager::generateAccountLink()`:
  - [x] `return_url` = `http://retainerlink.localhost/stripe-setup-callback.php?type=success`
  - [x] `refresh_url` = `http://retainerlink.localhost/stripe-setup-callback.php?type=refresh`
- [x] Update these to match your `APP_URL` from config
- [x] Test URLs are reachable and handled correctly

### Step 3.3: Add Session Messaging
- [x] When returning from Stripe (success):
  - [x] Set session flag: `$_SESSION['stripe_setup_completed'] = true`
  - [x] Display success message: "Great! We're verifying your account. Check back in a few minutes."
- [x] When returning from Stripe (still pending):
  - [x] Set session flag: `$_SESSION['stripe_setup_incomplete'] = true`
  - [x] Display message: "Setup incomplete. Complete all required fields to activate."

---

## Phase 4: Integrate Account Link into Payment Flow

### Step 4.1: Add Status Check Before Payment
- [x] In `pay.php` (attorney payment page):
  - [x] Fetch expert's Stripe status
  - [x] If expert's account is not `active`:
    - [x] Show message: "Expert's payment account is not ready. Please ask them to complete setup."
    - [x] Disable payment button

### Step 4.2: Update Process Payment Logic
- [x] In `process_payment.php`:
  - [x] Before charging attorney, verify expert's account status is `active`
  - [x] If not active, return error: "Cannot process payment - expert account not verified"
- [ ] Add test for this in sandbox

### Step 4.3: Add Retry Logic
- [x] After expert completes Stripe setup:
  - [x] Show message: "Setup complete! Attorney can now send payments."
  - [x] Provide link: "Go back to retainer" (back to view retainer page)

---

## Phase 5: Update Logging and Monitoring

### Step 5.1: Add Account Link Events to Logger
- [x] Log when Account Link is generated:
  - [x] Expert ID
  - [x] Account status before
  - [x] Account Link URL
- [x] Log when expert returns from Stripe:
  - [x] Return URL parameters
  - [x] Account status after
  - [x] Success/failure

### Step 5.2: Update Audit Trail
- [x] Log to audit table:
  - [x] `STRIPE_ACCOUNT_LINK_CREATED` - When link generated
  - [x] `STRIPE_SETUP_COMPLETED` - When expert finishes
  - [x] `STRIPE_SETUP_RETURNED` - When expert returns to your app
- [x] Include all relevant data (account ID, status, timestamps)

### Step 5.3: Error Handling
- [x] Wrap all Stripe API calls in try-catch
- [x] Log exceptions with full context
- [x] Show user-friendly error messages
- [x] Never expose API errors to frontend

---

## Phase 6: Testing in Sandbox

### Step 6.1: Manual Testing Flow
- [ ] Create test expert account
- [ ] Don't have Stripe account yet
- [ ] Dashboard shows: "Setup Required" button
- [ ] Click button → Redirects to Stripe onboarding form
- [ ] Fill out test form on Stripe:
  - [ ] Business info
  - [ ] Contact details
  - [ ] Test bank account: `110000000000`
- [ ] Return to callback page
- [ ] Dashboard now shows: "✅ Account Active" (or still pending if incomplete)

### Step 6.2: Test Pending Status Loop
- [ ] Start account setup but DON'T complete all fields
- [ ] Return to dashboard → Still shows "Setup Required"
- [ ] Click button again → Should return to same incomplete form
- [ ] Complete remaining fields
- [ ] Should transition to active

### Step 6.3: Test Payment Blocking
- [ ] Create retainer as attorney
- [ ] Expert account is pending
- [ ] Try to make payment → Should be blocked with clear message
- [ ] Expert completes setup
- [ ] Payment should now work

### Step 6.4: Test Redirect Handling
- [ ] Test `return_url` parameter received correctly
- [ ] Test `refresh_url` parameter received correctly
- [ ] Test session data set after return
- [ ] Test messages display correctly

---

## Phase 7: Remove Old OAuth Code

### Step 7.1: Deprecate Express Account Flow
- [x] In `connect-stripe.php`:
  - [x] Keep OAuth code but add deprecation warning
  - [x] Add comment: "Legacy Express Account flow - deprecated in favor of Account Links"
  - [x] Don't delete yet - keep for reference

### Step 7.2: Update Documentation
- [x] Update `copilot-instructions.md`:
  - [x] Mark Express Accounts as deprecated
  - [x] Document new Account Link flow
  - [x] Add troubleshooting section

### Step 7.3: Plan OAuth Removal (Post-Launch)
- [x] Note: OAuth code can be fully removed after v1.0 launch
- [x] Document removal steps for future
- [x] OAuth code fully removed - connect-stripe.php deleted

---

## Phase 8: UI/UX Polish

### Step 8.1: Add Visual Indicators
- [x] Create status badge component:
  - [x] Green (✅): "Account Active" with fa-circle-check icon
  - [x] Yellow (⏳): "Setup Required" with fa-hourglass-end icon (animated)
  - [x] Red (⚠️): "Account Restricted" with fa-circle-exclamation icon
  - [x] Gray (?): "Status Unknown" with fa-circle-question icon
- [x] Add Font Awesome (v6.5.1) integration to dashboard.php and pay.php
- [x] Test responsive design on mobile with media queries

### Step 8.2: Add Helper Text/Tooltips
- [x] "What does 'Setup Required' mean?" → Explains verification process with blue info box
- [x] "Why can't I receive payments?" → Points to Stripe restrictions and Stripe dashboard link
- [x] "How long does verification take?" → "Usually 5-15 minutes in sandbox, 1-3 days in production"
- [x] Add Font Awesome icons to all helper sections
- [x] Add collapsible "What's required for verification?" section

### Step 8.3: Add Success/Error Messages
- [x] Success: "✅ Your Stripe Account is All Set!" with green box and check icon
- [x] Pending: "⏳ Your Account is Being Verified. Check back shortly." with amber box and hourglass icon
- [x] Restricted: "⚠️ Your Account Needs Attention. Contact support." with red box and exclamation icon
- [x] Error: "❓ We Couldn't Check Your Account Status. Please refresh." with slate box and question icon
- [x] All messages styled with Font Awesome icons and Tailwind colors

---

## Phase 9: Documentation and Cleanup

### Step 9.1: Update README
- [ ] Add section: "Stripe Account Link Setup"
- [ ] Explain flow for developers
- [ ] Link to this implementation guide

### Step 9.2: Add Code Comments
- [ ] Comment all new methods in StripeAccountLinkManager
- [ ] Comment flow in dashboard.php
- [ ] Comment redirect logic in callback handler
- [ ] Document expected return URL parameters

### Step 9.3: Create Troubleshooting Guide
- [ ] Document common issues:
  - [ ] "Account Link returns 404" → Check APP_URL
  - [ ] "Account stays pending" → Check Stripe dashboard directly
  - [ ] "Button doesn't appear" → Check account status retrieval
  - [ ] "Redirect not happening" → Check return_url configuration

---

## Implementation Checklist Summary

### Core Functionality (Required)
- [ ] Phase 1: Account Link Helper Functions created
- [ ] Phase 2: Dashboard displays status and button
- [ ] Phase 3: Redirect handling works
- [ ] Phase 4: Payment flow checks expert status
- [ ] Phase 5: Logging implemented

### Testing (Required)
- [ ] Phase 6: All sandbox tests passing
- [ ] Verified status changes from pending → active
- [ ] Verified payment blocking works
- [ ] Verified redirect URLs work correctly

### Polish (Recommended)
- [x] Phase 7: Old code cleaned up/deprecated
- [x] Phase 8: UI looks professional
- [ ] Phase 9: Documentation complete

---

## Expected Outcomes

After implementation:
- ✅ Experts see clear verification status on dashboard
- ✅ "Setup Required" button links to Stripe onboarding
- ✅ Experts complete verification without leaving RetainerLink context
- ✅ Payment blocked until expert account is active
- ✅ Clear messaging at every step
- ✅ No financial data stored by RetainerLink
- ✅ Stripe handles all compliance and security

---

## Timeline Estimate

| Phase | Effort | Time |
|-------|--------|------|
| Phase 1 | Low | 1 hour |
| Phase 2 | Medium | 2 hours |
| Phase 3 | Medium | 1.5 hours |
| Phase 4 | Medium | 1.5 hours |
| Phase 5 | Low | 1 hour |
| Phase 6 | Medium | 2 hours |
| Phase 7 | Low | 0.5 hours |
| Phase 8 | Low | 1 hour |
| Phase 9 | Low | 1 hour |
| **Total** | **Medium** | **~11 hours** |

---

## Notes

- Work can be done incrementally - don't need to complete all phases in one sitting
- Test thoroughly in sandbox before moving to production
- Keep old OAuth code as reference during transition
- Update this guide as you implement (check off boxes)

---

**Status**: Ready to begin implementation  
**Last Updated**: November 29, 2025
