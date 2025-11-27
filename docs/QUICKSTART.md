# RetainerLink - Quick Start Guide

## ⚡ Get Running in 5 Minutes

### For Local Development (XAMPP)

#### 1. Import Database (2 min)
```bash
# Open phpMyAdmin: http://localhost/phpmyadmin
# Create database: retainerlink
# Go to Import tab
# Select: db/init.sql
# Click Go
```

#### 2. Configure Stripe Keys (2 min)
```bash
# Edit: public_html/config/database.php

# Find these lines and update:
define('STRIPE_PUBLIC_KEY', 'pk_test_YOUR_KEY_HERE');
define('STRIPE_SECRET_KEY', 'sk_test_YOUR_KEY_HERE');

# Get test keys from: https://stripe.com/docs/keys
```

#### 3. Start Application (1 min)
```bash
# In XAMPP, start Apache + MySQL
# Visit: http://localhost:8000
```

#### 4. Create Test Account
- Click "Get Started"
- Email: `test@example.com`
- Password: `TestPassword123!`
- Name: `Test User`

#### 5. Test Full Flow
1. Create retainer on dashboard
2. Click generated link
3. Test payment with: `4242 4242 4242 4242`
4. Verify success page

**Done!** ✅

---

## 🗄️ Database Schema (One Command)

```bash
# If using MySQL command line:
mysql -u root -p retainerlink < db/init.sql

# If using phpMyAdmin:
# 1. Create database "retainerlink"
# 2. Import db/init.sql
```

---

## 🔑 Stripe Test Keys

### Get Your Keys
1. Go to: https://stripe.com/login
2. Go to: Settings → API Keys
3. Copy `pk_test_...` and `sk_test_...`

### Test Card Numbers
| Card | Number | Expiry | CVC |
|------|--------|--------|-----|
| Visa | 4242 4242 4242 4242 | Any future | Any 3 |
| Mastercard | 5555 5555 5555 4444 | Any future | Any 3 |

---

## 📂 Project Structure

```
retainerlink/
├── public_html/              # Web root
│   ├── index.php             # Login page
│   ├── dashboard.php         # LNC dashboard
│   ├── pay.php               # Attorney payment page
│   ├── process_payment.php   # Backend payment processor
│   ├── memberships.php       # Premium upgrade page
│   ├── checkout.php          # Subscription checkout
│   ├── logout.php            # Logout handler
│   ├── config/
│   │   └── database.php      # Configuration (UPDATE THIS!)
│   ├── includes/
│   │   ├── auth.php          # Authentication
│   │   ├── utils.php         # Utilities
│   │   └── fpdf_helper.php   # PDF generation
│   ├── assets/
│   │   ├── css/
│   │   └── js/
│   ├── storage/
│   │   ├── pdfs/
│   │   ├── signatures/
│   │   └── uploads/
│   ├── logs/
│   └── api/
├── libs/                     # External libraries
│   ├── fpdf/                 # FPDF library (download needed)
│   └── stripe-php/           # Stripe SDK (download needed)
├── db/
│   └── init.sql              # Database schema
├── README.md                 # Full documentation
└── QUICKSTART.md             # This file
```

---

## 🚀 Deployment Checklist

### Before Going Live

- [ ] Update `APP_DEBUG` to `false` in config
- [ ] Change `APP_ENV` to `production`
- [ ] Update database credentials
- [ ] Get Stripe live keys
- [ ] Install SSL certificate
- [ ] Set proper file permissions
- [ ] Backup database
- [ ] Test everything

### Deploy to Production

```bash
# 1. Upload files via SFTP
# 2. Update config/database.php with live credentials
# 3. Import database to production
# 4. Update Stripe keys to live mode
# 5. Test payment flow
# 6. Celebrate! 🎉
```

---

## 🆘 Common Issues

### "Database Connection Failed"
- Check credentials in `config/database.php`
- Verify MySQL is running
- Verify database exists

### "Stripe API Error"
- Verify API keys are correct (not reversed)
- Check test keys (pk_test_, sk_test_)
- Check Stripe account is active

### "FPDF Not Found"
- Download FPDF from: https://fpdf.org/
- Extract to: `libs/fpdf/`

### "Stripe PHP SDK Not Found"
- Download from: https://github.com/stripe/stripe-php
- Extract to: `libs/stripe-php/`

---

## 📧 Email Notifications (Optional)

To enable email confirmations:

1. Get SMTP credentials from email provider
2. Update `config/database.php`:

```php
define('MAIL_DRIVER', 'smtp');
define('MAIL_HOST', 'smtp.mailtrap.io');
define('MAIL_PORT', 465);
define('MAIL_USERNAME', 'your_username');
define('MAIL_PASSWORD', 'your_password');
define('MAIL_FROM', 'noreply@retainerlink.com');
```

3. Create `includes/mail.php` with email functions

---

## 🧪 Testing Checklist

- [ ] Register new user
- [ ] Create retainer agreement
- [ ] Copy and open unique link
- [ ] View PDF on payment page
- [ ] Create test signature
- [ ] Process test payment
- [ ] Verify success page
- [ ] Check database for payment
- [ ] Test membership upgrade
- [ ] Check error logs

---

## 📞 Need Help?

1. **Read:** Full README.md
2. **Check:** public_html/logs/error.log
3. **Enable:** APP_DEBUG = true
4. **Search:** Stripe docs at stripe.com/docs
5. **Test:** With test credentials first

---

**Ready to go? Start with Step 1: Import Database** ✅

For full documentation, see README.md
