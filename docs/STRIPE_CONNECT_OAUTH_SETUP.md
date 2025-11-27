# Stripe Connect OAuth Setup Guide

## The Problem You're Seeing

```
Error: No application matches the supplied client identifier
```

This error occurs when you try to use Stripe Connect OAuth without properly configuring your application in the Stripe Dashboard.

## Why This Happens

Stripe requires you to:
1. **Register your application** in the Stripe Dashboard
2. Get a **Client ID** (different from your Account ID)
3. Configure the **Redirect URI**

Many developers confuse:
- **Account ID** (acct_...) - Your Stripe account
- **Client ID** (ca_...) - OAuth application credentials

These are different!

## Finding Your Client ID (CORRECT LOCATION - 2024+)

**The actual location is buried in Stripe Connect settings:**

1. Go to https://dashboard.stripe.com/settings/connect/onboarding_options
2. Or navigate: Settings → Connect → Onboarding Options
3. Look for **Client ID** on this page
4. It will look like: `ca_test_1234567890abcdef`
5. Copy it

### Why It's Hard to Find

Stripe moved this from "Applications" to "Connect Settings" → "Onboarding Options". Most documentation still points to the old location.

### Update Your Config

Open `/config/database.php` and replace:

```php
define('STRIPE_CONNECT_CLIENT_ID', 'ca_test_YOUR_CLIENT_ID_HERE');
```

With your actual Client ID:

```php
define('STRIPE_CONNECT_CLIENT_ID', 'ca_test_1234567890abcdef');
```

**Key point:** Must start with `ca_test_` (not `acct_`)

## Manual Testing (No OAuth Needed)

**This is the easiest way to test locally:**

1. Go to https://dashboard.stripe.com/settings/account
2. Copy your **Account ID** (starts with `acct_`)
3. Open `/config/database.php`
4. Find this line:
   ```php
   define('STRIPE_CONNECT_CLIENT_ID', 'ca_test_YOUR_CLIENT_ID_HERE');
   ```
5. Replace with:
   ```php
   define('STRIPE_CONNECT_CLIENT_ID', 'acct_YOUR_ACCOUNT_ID_HERE');
   ```
6. Go to http://localhost/retainerlink/connect-stripe.php
7. Scroll to "Testing Mode - Manual Connection"
8. Enter your Account ID again
9. Click "Connect (Testing)"
10. Done! You're connected

This works perfectly for development and testing. OAuth is only needed for production.

## What Each ID Means

| ID | Format | What It Is | Where to Get It |
|---|---|---|---|
| **Account ID** | `acct_1ABC...` | Your Stripe account | https://dashboard.stripe.com/settings/account |
| **Client ID** | `ca_test_1ABC...` | OAuth app credential | https://dashboard.stripe.com/settings/applications/overview |
| **Public Key** | `pk_test_1ABC...` | For frontend Stripe.js | https://dashboard.stripe.com/apikeys |
| **Secret Key** | `sk_test_1ABC...` | For backend API calls | https://dashboard.stripe.com/apikeys |

## When to Use Each

- **Account ID**: Only used in some legacy configurations
- **Client ID**: OAuth flow (expert connecting their account)
- **Public Key**: Stripe.js on payment pages
- **Secret Key**: Backend payment processing

## Troubleshooting

### "No application matches the supplied client identifier"

**Cause:** Wrong or missing Client ID  
**Solution:** 
1. Verify you copied the Client ID correctly (starts with `ca_`)
2. Make sure it's the test key (if in development)
3. Restart your PHP server

### "Redirect URI mismatch"

**Cause:** Redirect URI in Stripe Dashboard doesn't match your code  
**Solution:**
1. Check exact URL in Stripe Dashboard settings
2. It must match exactly: `http://localhost/retainerlink/connect-stripe.php`
3. Protocol (http vs https) matters

### "Invalid state token"

**Cause:** CSRF token verification failed  
**Solution:**
1. Make sure cookies are enabled
2. Session timeout - try again
3. Check that `session_start()` is in config/database.php

## Production Checklist

When moving to production:

- [ ] Use HTTPS URLs everywhere
- [ ] Get live mode credentials (keys starting with `pk_live_` and `sk_live_`)
- [ ] Update `APP_URL` in config/database.php to your production domain
- [ ] Register new OAuth application for production domain
- [ ] Set production Redirect URI
- [ ] Update `STRIPE_CONNECT_CLIENT_ID` to live Client ID
- [ ] Test full flow with real test cards
- [ ] Verify payouts go to correct account

## Files Modified

- `/config/database.php` - Added OAuth configuration
- `/connect-stripe.php` - Fixed OAuth flow with proper client ID
- Manual connection still works for testing

## Test Yourself

**To verify OAuth is configured correctly:**

1. In Stripe Dashboard, go to Settings → Connect
2. You should see your application listed
3. Client ID should be visible (ca_test_...)
4. Redirect URI should show your exact URL

**To test the flow:**

1. Go to connect-stripe.php
2. Click "Connect with Stripe"
3. You should see Stripe's authorization page
4. Authorize the connection
5. Should redirect back to your site with success message

## Still Having Issues?

**Check these things:**

1. Is STRIPE_CONNECT_CLIENT_ID actually set in database.php?
   - Open database.php and search for `ca_test_`
   - Should NOT be `'ca_test_YOUR_CLIENT_ID_HERE'`

2. Does the redirect URI match exactly?
   - Check Stripe Dashboard
   - Compare to your actual URL
   - Case sensitive!

3. Is PHP session working?
   - CSRF tokens rely on sessions
   - Make sure `session_start()` is called

4. Are you using test or live keys?
   - Test keys start with `pk_test_` / `sk_test_`
   - Must use test Client ID for test API keys
   - Must use live Client ID for live API keys

## References

- [Stripe Connect OAuth Docs](https://stripe.com/docs/connect/oauth-quickstart)
- [Stripe Applications & Credentials](https://dashboard.stripe.com/settings/applications/overview)
- [Stripe Account Settings](https://dashboard.stripe.com/settings/account)
