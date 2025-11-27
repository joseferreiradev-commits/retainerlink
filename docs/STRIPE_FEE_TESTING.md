# Testing Stripe Fee Calculation Accuracy

## Quick Test: Verify Our Fee Calculator Is Correct

### Test Case 1: $5,000 Retainer
```
Amount: $5,000.00 (500,000 cents)
Stripe Fee: ($500,000 * 0.029) + 30 = $14,500 + 30 = $14,530 cents = $145.30
Total Charge: $5,145.30
```

**To verify in Stripe Dashboard:**
1. Create a test retainer for $5,000
2. Go to pay.php and note the total shown: should be $5,145.30
3. Complete payment with test card: 4242 4242 4242 4242
4. Check Stripe Dashboard → Payments
5. Find the $514,530 cent charge (or $5,145.30)
6. Click to view details
7. See the fee breakdown - should match our calculation

### Test Case 2: $1,000 Retainer
```
Amount: $1,000.00 (100,000 cents)
Stripe Fee: ($100,000 * 0.029) + 30 = $2,900 + 30 = $2,930 cents = $29.30
Total Charge: $1,029.30
```

### Test Case 3: $100 Retainer (minimum)
```
Amount: $100.00 (10,000 cents)
Stripe Fee: ($10,000 * 0.029) + 30 = $290 + 30 = $320 cents = $3.20
Total Charge: $103.20
```

## PHP Unit Test

```php
<?php
require_once '../includes/stripe_fee_calculator.php';

// Test Case 1: $5,000
$fee = StripeFeeCalculator::calculateStripeFee(500000);
assert($fee === 14530, "Expected 14530, got {$fee}"); // $145.30

// Test Case 2: $1,000
$fee = StripeFeeCalculator::calculateStripeFee(100000);
assert($fee === 2930, "Expected 2930, got {$fee}"); // $29.30

// Test Case 3: $100
$fee = StripeFeeCalculator::calculateStripeFee(10000);
assert($fee === 320, "Expected 320, got {$fee}"); // $3.20

echo "All tests passed!";
?>
```

## Manual Testing Steps

1. **Create Test Retainer**
   - Go to admin panel
   - Create a retainer for $5,000 (fixed amount for testing)
   - Get the unique link

2. **View Payment Page**
   - Open the pay.php link
   - Look at "Payment Breakdown" section
   - Should show:
     - Retainer to Expert: $5,000.00
     - Stripe Processing Fee: $145.30
     - Total Card Charge: $5,145.30

3. **Complete Payment**
   - Use test card: 4242 4242 4242 4242
   - Expiry: 12/34 (any future date)
   - CVC: 567 (any 3 digits)
   - ZIP: 12345 (any ZIP)
   - Click "Pay & Sign Agreement"

4. **Verify in Stripe Dashboard**
   - Go to Stripe Dashboard
   - View Payments/Charges
   - Find the charge of $514,530 (or $5,145.30)
   - Click the charge to view details
   - See "Fee" field
   - Compare to our calculation: should be $145.30

5. **Check Database**
   ```sql
   SELECT stripe_transaction_id, status FROM retainers 
   WHERE unique_link_id = '[your_link_id]';
   ```
   - Status should be 'paid'
   - stripe_transaction_id should match the charge ID from Stripe

## What To Expect

### Attorney Sees (on pay.php):
```
Retainer Amount:  $5,000.00
Stripe Fee:       $  145.30  (2.9% + $0.30)
─────────────────────────────
Total Charge:     $5,145.30
```

### Expert Receives (to their Stripe account):
- Direct charge case: Full $5,000.00 (after platform fee if free tier)
- Marketplace: Only $5,000.00 goes to expert's connected account

### Stripe Gets:
- Stripe keeps: $145.30 (their processing fee)

## Troubleshooting

**Q: Why does the fee look different?**
A: Stripe might be deducting additional fees (connected account, marketplace, etc). Check the charge details in Stripe Dashboard.

**Q: Can we verify the Stripe API doesn't provide fee calculation?**
A: Yes - try making a test request to any Stripe fee endpoint. There isn't one. All payment processors use published formulas.

**Q: What if Stripe changes fees?**
A: 
1. They announce it in advance
2. Update the constants in stripe_fee_calculator.php
3. Test with a sample charge
4. Fee will instantly be correct everywhere

## Related Files
- `/includes/stripe_fee_calculator.php` - The calculator
- `/public_html/pay.php` - Payment page (shows fee breakdown)
- `/public_html/process_payment.php` - Payment processor (uses calculator)
