# Stripe Connect Integration - Testing Guide

## Overview

RetainerLink now supports Stripe Connect, allowing experts (LNCs) to connect their Stripe accounts and receive payments directly from attorneys when they sign and pay for retainer agreements.

## How It Works

1. **Expert Connects Account**: Expert goes to `connect-stripe.php` and clicks "Connect with Stripe"
2. **Stripe OAuth**: Expert authorizes RetainerLink to access their Stripe account
3. **Attorney Pays**: Attorney signs agreement and pays via the payment page
4. **Automatic Transfer**: Funds are automatically transferred to the expert's Stripe account
5. **Expert Sees Earnings**: Dashboard shows total earnings and payout status

## Testing Setup

### Step 1: Update Dashboard Config with Test Stripe Keys

Your `config/database.php` already has the test keys. Make sure they're set:

```php
define('STRIPE_PUBLIC_KEY', 'pk_test_YOUR_TEST_KEY');
define('STRIPE_SECRET_KEY', 'sk_test_YOUR_TEST_KEY');
```

### Step 2: Test Stripe Connect Flow

#### As Expert (LNC):

1. Log in to your expert account at `http://localhost/retainerlink/dashboard.php`
2. You'll see a blue banner: "Connect Your Stripe Account"
3. Click "Connect Now" → redirects to `connect-stripe.php`
4. Click "Connect with Stripe" button
5. **In test mode**, Stripe will show a test redirect page (not full OAuth flow)
6. In production, you'd be redirected to Stripe's authorization page

### Step 3: Create Test Retainer

Once connected (or without connecting):

1. Create a new retainer on dashboard
2. Fill in test attorney email and amount
3. Copy the share link and test it

### Step 4: Test Payment Flow

#### As Attorney:

1. Visit the retainer payment link
2. View PDF and signature pad
3. Fill in the signature
4. Use Stripe test card: **4242 4242 4242 4242**
   - Expiry: Any future date (e.g., 12/25)
   - CVC: Any 3 digits (e.g., 123)
5. Click "Pay & Sign Agreement"

### Step 5: Verify Payout (If Expert Connected)

Check database for payout records:

```sql
-- View retainer with payout info
SELECT id, status, stripe_transaction_id, payout_id, payout_amount_cents, payout_status 
FROM retainers 
ORDER BY created_at DESC LIMIT 1;

-- View expert earnings
SELECT name, email, stripe_connect_id, stripe_connect_status, total_earnings_cents 
FROM users 
WHERE stripe_connect_id IS NOT NULL;
```

## Testing Scenarios

### Scenario 1: Expert Without Stripe Connect

**Expected Behavior:**
- Payment goes through
- Payout status: `pending` (in database)
- Expert needs to manually request payout from admin

### Scenario 2: Expert With Stripe Connect

**Expected Behavior:**
- Payment goes through (attorney charged total)
- Automatic transfer to expert's Stripe Connect account
- Payout status: `completed` (in database)
- Expert receives funds in 1-2 business days

### Scenario 3: Expert With Stripe Connect - Failed Transfer

**Expected Behavior:**
- Payment still succeeds (attorney charged)
- Transfer fails (invalid account, etc.)
- Payout status: `failed` (in database)
- Admin receives alert in logs
- Manual intervention needed

## Database Changes Made

```sql
-- Added to users table:
- stripe_connect_id VARCHAR(255) - Expert's Stripe Connect account ID
- stripe_connect_status ENUM - Status of connection
- total_earnings_cents INT - Total earnings accumulated

-- Added to retainers table:
- payout_id VARCHAR(255) - Stripe transfer ID
- payout_amount_cents INT - Amount transferred
- payout_status ENUM - pending/processing/completed/failed
- payout_date TIMESTAMP - When payout was initiated
```

## File Changes

### New Files Created:
- `connect-stripe.php` - Stripe Connect UI and OAuth handler
- `db/migration_stripe_connect.sql` - Database schema updates

### Modified Files:
- `process_payment.php` - Added automatic transfer logic
- `dashboard.php` - Added Stripe Connect status banner and link

## Testing Checklist

- [ ] Expert can access connect-stripe.php
- [ ] Expert can click "Connect with Stripe" (even in test mode)
- [ ] Expert can disconnect their account
- [ ] Attorney can pay for retainer (with or without expert connected)
- [ ] Database records payout correctly when expert is connected
- [ ] Expert sees "Stripe Connected" banner after connection
- [ ] Dashboard shows total earnings if connected

## Troubleshooting

### "Connection status not showing"
- Clear browser cache
- Verify database migration ran successfully
- Check that stripe_connect_id column exists in users table

### "Can't connect to Stripe"
- Verify STRIPE_PUBLIC_KEY is correct in config/database.php
- Check that Stripe is in test mode (pk_test_ prefix)
- Ensure OAuth is enabled in Stripe account

### "Transfer fails silently"
- Check logs in `/logs/error.log`
- Verify expert's Stripe Connect account is valid
- Ensure payment was actually successful before transfer attempt

### "Payout shows but expert doesn't receive money"
- This is normal in test mode - test transfers don't move real money
- Check Stripe Dashboard → Transfers to see test transfers
- In production, transfers happen within 1-2 business days

## Next Steps (Future Enhancements)

- [ ] Webhook handling for transfer status updates
- [ ] Payout history and analytics for experts
- [ ] Admin dashboard to manage payouts
- [ ] Email notifications for payouts
- [ ] Custom fee structures by tier
- [ ] Payout scheduling (weekly, monthly, etc.)
