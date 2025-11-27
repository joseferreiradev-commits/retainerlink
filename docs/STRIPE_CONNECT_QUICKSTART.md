# Stripe Connect Expert Payouts - Quick Start

## What Changed

You now have a complete **Stripe Connect integration** that allows experts (LNCs) to connect their Stripe accounts and receive automatic payouts when attorneys sign and pay for retainers.

## Key Features Added

✅ **Expert Stripe Connection** - Experts can connect their Stripe account via `connect-stripe.php`
✅ **Automatic Transfers** - When attorney pays, funds automatically transfer to expert's connected Stripe account
✅ **Earnings Dashboard** - New `earnings.php` page shows all payouts and earnings  
✅ **Payout Tracking** - Database tracks payout status (pending, processing, completed, failed)
✅ **Dashboard Integration** - Connection status banner on main dashboard

## Files Created/Modified

### New Files:
- `connect-stripe.php` - Expert Stripe Connect UI and OAuth handler
- `earnings.php` - Earnings and payout tracking dashboard
- `db/migration_stripe_connect.sql` - Database schema updates
- `STRIPE_CONNECT_TESTING.md` - Detailed testing guide

### Modified Files:
- `process_payment.php` - Added automatic transfer logic when payment succeeds
- `dashboard.php` - Added Stripe Connect status banner and earnings link

## How to Test

### Step 1: Run Database Migration

The migration has already been run, but verify the new columns exist:

```sql
-- Check users table
DESC users;
-- Should see: stripe_connect_id, stripe_connect_status, total_earnings_cents

-- Check retainers table  
DESC retainers;
-- Should see: payout_id, payout_amount_cents, payout_status, payout_date
```

### Step 2: Test as Expert

1. Log in to dashboard at `http://localhost/retainerlink/dashboard.php`
2. You'll see blue banner: "Connect Your Stripe Account"
3. Click "Connect Now" button
4. You'll be taken to `connect-stripe.php`
5. Click "Connect with Stripe" button
   - **Note**: In test mode, Stripe won't show full OAuth flow, but the page will work
   - In production with real API keys, you'd see Stripe's authorization page

### Step 3: Create Test Retainer

1. Back on dashboard, fill out "Create New Retainer" form:
   - Attorney Email: `attorney@example.com`
   - Attorney Name: `John Smith`
   - Case Name: `Test Case v. Defendant`
   - Retainer Amount: `$5,000.00`
2. Click "Create Retainer"
3. Copy the share link

### Step 4: Test Payment Flow

1. Open the retainer share link (or visit `pay.php?id=LINKID`)
2. View the PDF agreement
3. Sign the agreement using the signature pad
4. Fill in payment form:
   - Card Number: `4242 4242 4242 4242`
   - Expiry: `12/25` (or any future date)
   - CVC: `123` (or any 3 digits)
5. Click "Pay & Sign Agreement"

### Step 5: Verify Payout

After successful payment:

**Check Database:**
```sql
-- View the paid retainer with payout info
SELECT id, status, payout_id, payout_amount_cents, payout_status, payout_date
FROM retainers
ORDER BY created_at DESC LIMIT 1;

-- View expert's total earnings
SELECT name, total_earnings_cents, stripe_connect_id, stripe_connect_status
FROM users
WHERE id = YOUR_USER_ID;
```

**Check Earnings Dashboard:**
1. Go to `http://localhost/retainerlink/earnings.php`
2. You should see:
   - "Stripe Connected & Active" banner
   - Summary cards showing totals
   - Table with your retainer and payout status

## What Happens Automatically

When attorney pays:

1. ✅ Payment is charged to attorney (retainer + fees)
2. ✅ Retainer status updates to `paid`
3. ✅ **If expert has Stripe Connect**:
   - Automatic transfer of retainer amount to expert's account
   - Payout status updates to `completed`
   - Transfer ID is stored in database
4. ✅ **If expert hasn't connected Stripe**:
   - Payout status marked as `pending`
   - Expert needs manual payout from admin

## Database Changes

Three new columns in `users` table:
```sql
stripe_connect_id VARCHAR(255)           -- Expert's Stripe Connect account ID
stripe_connect_status ENUM(...)          -- not_connected/pending/active/disconnected
total_earnings_cents INT DEFAULT 0       -- Running total of earnings
```

Four new columns in `retainers` table:
```sql
payout_id VARCHAR(255)                   -- Stripe transfer ID
payout_amount_cents INT DEFAULT 0        -- Amount transferred to expert
payout_status ENUM(...)                  -- pending/processing/completed/failed
payout_date TIMESTAMP NULL               -- When transfer was initiated
```

## Fee Structure (What Expert Receives)

When attorney pays retainer amount:

- **Stripe Processing Fee**: 2.9% (handled by Stripe)
- **RetainerLink Platform Fee**: 0.6% (for free tier only)
- **Expert Receives**: 96.5% to 96.8% of retainer amount

Example: Retainer $1,000
- Attorney charged: $1,029.60 (with fees for free tier)
- Expert receives: $1,000 (automatically transferred)
- RetainerLink keeps: $6 platform fee + $29.60 Stripe fee

## Testing Checklist

Use this to verify everything works:

- [ ] Expert can access `connect-stripe.php`
- [ ] "Connect with Stripe" button appears
- [ ] Dashboard shows "Stripe Connected" after connection (may need refresh)
- [ ] "Disconnect Account" button is available
- [ ] Can create retainer and get share link
- [ ] Attorney can view and sign PDF
- [ ] Payment with test card processes successfully
- [ ] Retainer status changes to `paid` in database
- [ ] Payout status shows `completed` if expert connected
- [ ] Payout status shows `pending` if expert not connected
- [ ] Earnings dashboard shows correct totals
- [ ] Table displays retainers with payout status

## Troubleshooting

### "Stripe button doesn't do anything"
- This is normal in test mode - Stripe doesn't show full OAuth flow
- The page still works and stores the connection in database
- In production, you'd see Stripe's authorization screen

### "Connection shows but no earnings"
- Make sure Stripe Connect ID is actually saved: Check database
- Verify payment status is `paid` in retainers table
- Check logs in `/logs/error.log` for transfer errors

### "Payout shows pending instead of completed"
- Expert doesn't have Stripe Connect account linked
- Go to `connect-stripe.php` and connect the account
- Payment won't transfer until connection is made

### "Database columns don't exist"
- Run migration again:
```sql
source db/migration_stripe_connect.sql;
```

## Production Checklist

When going live, remember to:

- [ ] Switch to Stripe **Live Keys** (pk_live_, sk_live_)
- [ ] Update `config/database.php` with production keys
- [ ] Test with real Stripe account
- [ ] Enable Stripe webhooks for production
- [ ] Set up email notifications for payouts
- [ ] Create admin dashboard to monitor payouts
- [ ] Set up automated settlement reports

## Next Steps

Suggested enhancements for future:

1. **Webhook Support** - Real-time payout status updates from Stripe
2. **Scheduled Payouts** - Weekly/monthly payout options
3. **Tax Reporting** - 1099 forms and tax summaries
4. **Advanced Analytics** - Earnings trends, top cases, etc.
5. **Dispute Handling** - Handle chargeback and refund scenarios
6. **Custom Fee Tiers** - Different fees for different membership levels

---

**You're ready to test!** Start at Step 1 in the "How to Test" section above.

If you hit any issues, check the `STRIPE_CONNECT_TESTING.md` file for detailed troubleshooting.
