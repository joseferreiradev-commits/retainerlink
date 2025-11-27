# Stripe Connect Setup - Quick Start (No Fuss)

## The Simplest Approach for Testing

You don't need to find an "Applications" area. Just do this:

### Step 1: Get Your Account ID (30 seconds)

1. Open https://dashboard.stripe.com/settings/account
2. Look for **Account ID** - it looks like: `acct_1SXFC9RZIlvPyBdx`
3. Copy it

### Step 2: Update Your Config (1 minute)

1. Open `/config/database.php`
2. Find this line (around line 38):
   ```php
   define('STRIPE_CONNECT_CLIENT_ID', 'ca_test_YOUR_CLIENT_ID_HERE');
   ```
3. Replace `ca_test_YOUR_CLIENT_ID_HERE` with your Account ID you just copied
4. Save the file

Example - before:
```php
define('STRIPE_CONNECT_CLIENT_ID', 'ca_test_YOUR_CLIENT_ID_HERE');
```

After:
```php
define('STRIPE_CONNECT_CLIENT_ID', 'acct_1SXFC9RZIlvPyBdx');
```

### Step 3: Test It (1 minute)

1. Go to: http://localhost/retainerlink/connect-stripe.php
2. You should see a section that says "🧪 Testing Mode - Manual Connection"
3. Enter your Account ID in the text field (same one as step 1)
4. Click "Connect (Testing)"
5. **Done!** You're connected

## That's It!

Your expert account is now set up to receive payments. No "Applications" section needed.

## What This Does

When an attorney pays a retainer:
1. Payment goes to Stripe
2. Stripe automatically transfers the funds to **your** account (the one you just connected)
3. Expert sees the money in their Stripe dashboard
4. Payout goes to their bank account

## What's Different Between Test & Production

| | Development | Production |
|---|---|---|
| Where you start | http://localhost | https://yourdomain.com |
| Credentials use | `pk_test_`, `sk_test_` | `pk_live_`, `sk_live_` |
| Test cards work | Yes (4242 4242...) | No (need real cards) |
| Real money moves | No | Yes |
| Client ID type | Account ID or Restricted Key | Account ID or OAuth Client ID |

## If You Want Production OAuth Later

When you deploy to production and want proper OAuth:

1. Go to https://dashboard.stripe.com/settings/applications/overview
2. If you see "Create Application" - click it
3. If you DON'T see this option, that's fine - your account might not have it
4. You can still use Account ID or Restricted Keys (works just as well)

## Troubleshooting

**"I can't find anything on my Stripe Dashboard"**

Try this:
1. Open https://dashboard.stripe.com/dashboard
2. On the left sidebar, look for "Settings" (gear icon at the bottom)
3. Click Settings
4. You should see "Account settings"
5. Your Account ID is there

**"The manual connection button doesn't show"**

You probably already connected. Check:
1. Your `STRIPE_CONNECT_CLIENT_ID` is set to something (not the placeholder)
2. Go to http://localhost/retainerlink/dashboard.php
3. Look for "Payout Account" or "Connected Account"
4. If you see "Connected", you're good

**"I want to disconnect and start over"**

1. Go to http://localhost/retainerlink/connect-stripe.php
2. If you see "Connected" status, click "Disconnect Account"
3. Then start over at Step 1

## Need More Help?

See `STRIPE_CONNECT_OAUTH_SETUP.md` for the full detailed guide.
