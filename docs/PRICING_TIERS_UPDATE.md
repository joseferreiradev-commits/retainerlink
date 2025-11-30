# RetainerLink - Pricing Tiers Update

## Overview
Updated RetainerLink to implement two user tiers with distinct limitations, features, and fee structures.

---

## 1. Database Schema Changes

### Users Table
Added two new fields:
- `logo_path VARCHAR(500)` - For Pro tier custom branding
- `retainers_count INT DEFAULT 0` - Track free tier retainer usage

Updated enum:
- `membership_tier` changed from `ENUM('free', 'premium')` to `ENUM('free', 'pro')`

### Memberships Table
Updated enum:
- `tier` changed from `ENUM('free', 'premium')` to `ENUM('free', 'pro')`

---

## 2. Configuration Updates (`config/database.php`)

### Renamed Constants
- `STRIPE_PREMIUM_PRICE_ID` → `STRIPE_PRO_PRICE_ID`

### New Constants
```php
// Pricing Tiers & Fees
define('FREE_TIER_RETAINER_LIMIT', 1);     // One retainer lifetime
define('FREE_TIER_FEE_PERCENT', 0.035);    // 3.5% (2.9% Stripe + 0.6% Platform Fee)
define('PRO_TIER_FEE_PERCENT', 0.029);     // 2.9% (Stripe only)
define('PRO_TIER_PRICE_CENTS', 2900);      // $29/month in cents
```

---

## 3. Free Tier Limitations

### Retainer Limit
- **Limited to 1 retainer for life**
- Once used, cannot create another without upgrading to Pro
- Enforced in `dashboard.php` on form submission
- Shows error: "Free plan limited to 1 retainer. Upgrade to Pro to send unlimited retainers."

### Template Restrictions
- **Standard Template Only** - Can use the default PDF template
- **Upload Disabled** - Custom PDF upload radio button is:
  - Disabled (greyed out)
  - Shows tooltip: "Upgrade to Pro to upload custom contracts"
  - Validation prevents submission if selected

### Processing Fees
- **3.5% total** charged to attorney
  - 2.9% Stripe standard processing fee
  - 0.6% RetainerLink platform fee
- Platform fee sent to RetainerLink as `application_fee_amount`

---

## 4. Pro Tier Features ($29/month)

### Retainer Limit
- **Unlimited retainers** - Send as many as needed

### Template Features
- **Upload PDF Enabled** - Custom contracts supported
- **Custom Branding** - Upload logo to replace default header

### Processing Fees
- **2.9% only** - Standard Stripe processing fee
- **No platform fee** - Pro users keep maximum amount
- No `application_fee_amount` sent to Stripe

---

## 5. Frontend Changes

### Login Page (`index.php`)
**Updated copy:**
- Headline: "Start for free. Send your first retainer today."
- CTA Button: Changed from "Create Account" to "**Get Paid Instantly**"

### Dashboard (`dashboard.php`)

**Retainer Creation Form:**
1. Added retainer count check for free tier
2. Added template type validation
3. Increment `retainers_count` when free tier user creates retainer

**Fee Calculator:**
- Added below amount input field
- Displays: "Attorney will be charged: **$X.XX**"
- Formula: `Amount + (Amount × Fee Percentage)`
- Updates dynamically as user types
- Shows fee percentage: "Pro Fee: 2.9%" or "Free Plan Fee: 3.5%"

**Template Selection:**
- Free tier: Upload PDF radio button is disabled/greyed out
- Shows tooltip: "Upgrade to Pro to upload custom contracts"
- Pro tier: Both options fully enabled
- JavaScript enforces server-side validation

**Navigation:**
- Changed "Premium" text to "Pro" when user has active pro subscription
- "Upgrade" badge shown for free tier users

### Memberships Page (`memberships.php`)

**Pricing Cards:**
- **Free Plan ($0/month)**
  - 1 Retainer Link
  - Standard Template Only
  - 3.5% Processing Fee

- **Pro Plan ($29/month)** - Featured/Popular
  - Unlimited Links
  - Custom PDF Uploads
  - Custom Branding
  - 2.9% Processing Fee

**Updated copy:**
- Page title: "Choose Your Plan"
- Subtitle: "Start for free. Upgrade to Pro to scale your retainer business."
- Changed all "Premium" references to "Pro"
- CTA button: "Get Paid Instantly" (instead of "Upgrade to Premium")

### Checkout Page (`checkout.php`)
- Updated page title: "Upgrade to Pro - RetainerLink"
- Updated success message: "Welcome to Pro!"
- Updated plan description: "Pro Plan (Monthly - $29)"
- Updated membership tier references from 'premium' to 'pro'

---

## 6. Backend Logic Changes

### Process Payment (`process_payment.php`)

**Dynamic Fee Calculation:**
```php
// Get user tier
$isFreeUser = ($userTier['membership_tier'] === 'free');

if ($isFreeUser) {
    // Free tier: 3.5% total
    $feeAmount = round($chargeAmount * 0.006); // 0.6% platform fee
    $applicationFeeAmount = $feeAmount;
} else {
    // Pro tier: 2.9% (Stripe handles it)
    $applicationFeeAmount = 0;
}

// Stripe charge includes application_fee_amount
```

**Metadata:**
- Added 'tier' field to track free vs pro in Stripe

### Dashboard Payment Processing
- Increments `users.retainers_count` for free tier users
- Validates template type against tier

---

## 7. User Experience Flow

### Free Tier User:
1. Creates account (starts as free)
2. Navigates to dashboard
3. Creates first retainer (limit set to 1)
4. Can use standard template only
5. Sees upload button disabled
6. Attorney pays with 3.5% fee
7. Tries to create second retainer → blocked
8. Sees "Upgrade to Pro" message
9. Clicks upgrade → goes to memberships page
10. Pays $29/month to unlock unlimited

### Pro Tier User:
1. Creates account
2. Upgrades to Pro (pays $29/month)
3. Can create unlimited retainers
4. Can upload custom PDF templates
5. Can upload custom logo
6. Attorney pays with 2.9% fee only
7. Full access to all features

---

## 8. Validation & Error Handling

### Free Tier Limits:
- "Free plan limited to 1 retainer. Upgrade to Pro to send unlimited retainers."

### Template Type Validation:
- "Custom templates require a Pro subscription. Please select Standard Template or upgrade."

### Server-side Validation:
- All tier restrictions enforced on backend
- Frontend UI just reflects the rules

---

## 9. Database Queries Updated

All queries now use 'pro' instead of 'premium':
- Membership tier checks
- User tier lookups
- Audit logs
- Status updates

---

## 10. Files Modified

1. ✅ `db/init.sql` - Schema changes
2. ✅ `public_html/config/database.php` - New constants
3. ✅ `public_html/index.php` - Updated copy & CTA
4. ✅ `public_html/dashboard.php` - Tier limits, fee calculator, template restrictions
5. ✅ `public_html/memberships.php` - New pricing, Pro plan details
6. ✅ `public_html/checkout.php` - Pro tier references
7. ✅ `public_html/process_payment.php` - Dynamic fee calculation

---

## 11. Testing Checklist

- [ ] Create free account, verify 1 retainer limit
- [ ] Try to create 2nd retainer, verify error message
- [ ] Verify upload template is disabled for free tier
- [ ] Test fee calculator shows 3.5% for free user
- [ ] Verify fee calculator shows 2.9% for pro user
- [ ] Upgrade to Pro, verify unlimited retainers work
- [ ] Verify custom template upload works for Pro
- [ ] Test payment: free tier should include platform fee
- [ ] Test payment: pro tier should NOT include platform fee
- [ ] Verify Stripe metadata shows tier correctly

---

## 12. Production Deployment Notes

Before going live:
1. **Backup existing database** - Schema changed
2. **Run migration** for existing users:
   ```sql
   -- Set existing "premium" users to "pro"
   UPDATE users SET membership_tier = 'pro' WHERE membership_tier = 'premium';
   UPDATE memberships SET tier = 'pro' WHERE tier = 'premium';
   
   -- Initialize retainers_count for existing free users
   UPDATE users SET retainers_count = 
     (SELECT COUNT(*) FROM retainers WHERE user_id = users.id)
   WHERE membership_tier = 'free';
   ```
3. **Update Stripe dashboard** with new Pro price ID
4. **Test all fee calculations** with test cards
5. **Monitor logs** for tier validation errors

---

**Implementation Date:** November 24, 2025
**Status:** Complete & Ready for Testing
