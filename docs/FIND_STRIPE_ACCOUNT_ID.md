# Visual Guide: Finding Your Stripe Account ID

## Where to Find It (With Screenshots Description)

### Method 1: Settings → Account (Fastest)

1. **Go to:** https://dashboard.stripe.com/settings/account

2. **What you'll see:**
   - Page title: "Account settings"
   - On this page, look for a section labeled "Account information"
   - You'll see **Account ID** listed
   - Format: `acct_` followed by alphanumeric characters
   - Example: `acct_1SXFC9RZIlvPyBdx`

3. **Copy it** - Click the copy icon next to it

### Method 2: Dashboard → Settings

If the direct link above doesn't work:

1. Go to https://dashboard.stripe.com
2. Look for Settings (usually a gear icon at the bottom left)
3. Click "Account settings"
4. Find "Account ID" in the Account information section
5. Copy it

### Method 3: API Keys Page

Your Account ID is also visible at:
https://dashboard.stripe.com/apikeys

- At the top of the page, you'll see your Account ID
- Or near your API keys, there's account info

## What It Looks Like

Your Account ID will look like ONE of these:

- `acct_1SXFC9RZIlvPyBdx` (numbers and letters)
- `acct_1234567890abcdef` (always starts with `acct_`)

**NOT like these:**
- ❌ `pk_test_...` (this is your public key)
- ❌ `sk_test_...` (this is your secret key)
- ❌ `ca_test_...` (this is OAuth client, might not exist)

## Once You Have It

Paste it into `/config/database.php`:

```php
// Find this line:
define('STRIPE_CONNECT_CLIENT_ID', 'ca_test_YOUR_CLIENT_ID_HERE');

// Replace with your Account ID:
define('STRIPE_CONNECT_CLIENT_ID', 'acct_1SXFC9RZIlvPyBdx');
```

## Then Test

1. Go to: http://localhost/retainerlink/connect-stripe.php
2. Enter the same Account ID in "Manual Connection" form
3. Click "Connect (Testing)"
4. You should see "Stripe account connected successfully!"

## Common Issues

**"I don't see Account ID on the settings page"**
- Try refreshing the page (Ctrl+F5)
- Try a different browser
- Log out and back in

**"I see multiple IDs on the page"**
- The one you want is labeled **"Account ID"**
- It's in the "Account information" section
- NOT your API keys (those are separate)

**"My Account ID starts with something else"**
- It MUST start with `acct_`
- If it doesn't, you're looking at the wrong field
- Check the label says "Account ID"

## Once Connected

Your expert account will:
- Receive payments directly to their Stripe account
- See funds available in their Stripe dashboard
- Get automatic payouts to their bank account
- Be able to view transaction history in Stripe

## Support

If you still can't find it:
1. Screenshot your Stripe dashboard
2. Look for any field that says "Account" or "ID"
3. Anything starting with `acct_` is what you need
4. Paste it in the config file
5. Test on the connect-stripe.php page
