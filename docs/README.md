# RetainerLink - Setup & Configuration Guide

## 🎉 Welcome to RetainerLink

RetainerLink is a complete SaaS platform for Legal Nurse Consultants to send retainer agreements to attorneys for instant signing and payment. This guide will walk you through setting up and configuring the application.

---

## 📋 Table of Contents

1. [Quick Start](#quick-start)
2. [System Requirements](#system-requirements)
3. [Installation Steps](#installation-steps)
4. [Database Setup](#database-setup)
5. [Stripe Configuration](#stripe-configuration)
6. [Environment Configuration](#environment-configuration)
7. [File Uploads & Storage](#file-uploads--storage)
8. [Testing](#testing)
9. [Deployment](#deployment)
10. [Troubleshooting](#troubleshooting)

---

## 🚀 Quick Start

### For Local Development (XAMPP)

1. **Import the database:**
   ```bash
   # Open phpMyAdmin at http://localhost/phpmyadmin
   # Create new database: retainerlink
   # Import db/init.sql
   ```

2. **Update configuration:**
   ```bash
   # Edit: public_html/config/database.php
   # Set your Stripe test keys
   ```

3. **Start the server:**
   ```bash
   # If using XAMPP, start Apache and MySQL
   # Access: http://localhost:8000
   ```

4. **Create test account:**
   - Register a new account
   - Start creating retainers!

---

## ✅ System Requirements

### Minimum Requirements
- **PHP**: 8.0 or higher
- **MySQL**: 5.7 or higher
- **Web Server**: Apache 2.4+ with mod_rewrite
- **SSL/HTTPS**: Required for production
- **Storage**: 1GB minimum

### Recommended Setup
- **PHP**: 8.2+
- **MySQL**: 8.0+
- **Server RAM**: 2GB+
- **Bandwidth**: 10GB/month minimum

### Dependencies (Manual Installation)
- FPDF Library (PDF generation)
- Stripe PHP SDK (Payment processing)
- Signature Pad (Canvas-based signatures via CDN)

---

## 📦 Installation Steps

### Step 1: Download & Extract Files

```bash
# Clone or download the project
cd xampp/htdocs/retainerlink

# Verify directory structure
ls -la public_html/
```

### Step 2: Create Required Directories

```bash
# These should already exist, but verify:
mkdir -p public_html/storage/pdfs/{unsigned,signed}
mkdir -p public_html/storage/signatures
mkdir -p public_html/logs
mkdir -p libs

# Set permissions
chmod 755 public_html/storage
chmod 755 public_html/logs
chmod 755 libs
```

### Step 3: Download & Install Libraries

#### FPDF Library
```bash
# Download from https://fpdf.org/
# Extract to: libs/fpdf/

# Verify installation
ls -la libs/fpdf/fpdf.php
```

#### Stripe PHP SDK
```bash
# Download from: https://github.com/stripe/stripe-php/releases
# Extract to: libs/stripe-php/

# Verify installation
ls -la libs/stripe-php/init.php
```

### Step 4: Set File Permissions

```bash
# Make PHP files readable
chmod 644 public_html/*.php
chmod 644 public_html/includes/*.php
chmod 644 public_html/config/*.php

# Keep storage directories writable
chmod 755 public_html/storage
chmod 755 public_html/logs
```

---

## 🗄️ Database Setup

### Using cPanel (SiteGround/Shared Hosting)

1. **Log in to cPanel**
2. **Go to MySQL Databases**
3. **Create database:**
   - Name: `retainerlink`
   - Collation: `utf8mb4_unicode_ci`

4. **Create database user:**
   - Username: `retainerlink_user`
   - Password: Generate strong password
   - Grant all privileges

5. **Import schema:**
   - Go to phpMyAdmin
   - Select your database
   - Click Import tab
   - Select `db/init.sql`
   - Click Go

### Using Local MySQL

```bash
# Open MySQL command line or terminal
mysql -u root -p

# Create database
CREATE DATABASE retainerlink CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# Create user
CREATE USER 'retainerlink_user'@'localhost' IDENTIFIED BY 'your_password';

# Grant privileges
GRANT ALL PRIVILEGES ON retainerlink.* TO 'retainerlink_user'@'localhost';
FLUSH PRIVILEGES;

# Import schema
USE retainerlink;
SOURCE db/init.sql;

# Verify tables
SHOW TABLES;
```

### Database Schema Overview

**Tables Created:**
- `users` - User accounts (LNCs)
- `retainers` - Retainer agreements
- `memberships` - Premium subscriptions
- `audit_logs` - Action tracking

**Indexes:** Properly configured for performance
**Relationships:** Foreign keys with cascading deletes

---

## 💳 Stripe Configuration

### Get Your API Keys

1. **Create Stripe Account**
   - Visit https://stripe.com
   - Sign up for a free account

2. **Get Test Keys**
   - Go to Dashboard → Settings → API Keys
   - You'll find:
     - `pk_test_...` (Publishable Key)
     - `sk_test_...` (Secret Key)

3. **Test Card Numbers**
   - Visa: `4242 4242 4242 4242`
   - Mastercard: `5555 5555 5555 4444`
   - AmEx: `3782 822463 10005`
   - Expiry: Any future date
   - CVC: Any 3 digits

### Create Subscription Plan

For Premium memberships:

1. **Go to Products in Stripe Dashboard**
2. **Create new product:**
   - Name: "RetainerLink Premium"
   - Type: "Service"

3. **Create pricing:**
   - Recurring: Monthly
   - Amount: $99.00
   - Currency: USD
   - Billing period: Monthly

4. **Copy the Price ID**
   - Format: `price_1234567890abcdef`

### Update Configuration

Edit `public_html/config/database.php`:

```php
// Test Mode (Development)
define('STRIPE_PUBLIC_KEY', 'pk_test_YOUR_KEY_HERE');
define('STRIPE_SECRET_KEY', 'sk_test_YOUR_KEY_HERE');
define('STRIPE_PREMIUM_PRICE_ID', 'price_YOUR_PRICE_ID');

// Live Mode (Production) - Only after testing!
// define('STRIPE_PUBLIC_KEY', 'pk_live_YOUR_KEY_HERE');
// define('STRIPE_SECRET_KEY', 'sk_live_YOUR_KEY_HERE');
```

### Enable Webhooks (Optional but Recommended)

```bash
# For production, enable webhooks:
# Stripe Dashboard → Webhooks
# Add endpoint: https://yourdomain.com/webhooks/stripe.php
# Events: payment_intent.succeeded, charge.failed, customer.subscription.deleted
```

---

## 🔧 Environment Configuration

### Development Mode

Edit `public_html/config/database.php`:

```php
define('APP_ENV', 'development');
define('APP_DEBUG', true);
define('APP_URL', 'http://localhost:8000');
```

### Production Mode

Edit `public_html/config/database.php`:

```php
define('APP_ENV', 'production');
define('APP_DEBUG', false);
define('APP_URL', 'https://yourdomain.com');
```

### Database Credentials

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'retainerlink');
define('DB_USER', 'retainerlink_user');
define('DB_PASS', 'your_database_password');
```

### Email Configuration (Future Enhancement)

To add email notifications, update config/database.php:

```php
define('MAIL_DRIVER', 'smtp');
define('MAIL_HOST', 'smtp.mailtrap.io');
define('MAIL_PORT', 465);
define('MAIL_USERNAME', 'your_username');
define('MAIL_PASSWORD', 'your_password');
define('MAIL_FROM', 'noreply@retainerlink.com');
```

---

## 📁 File Uploads & Storage

### Storage Structure

```
public_html/
├── storage/
│   ├── pdfs/
│   │   ├── unsigned/     # Retainer PDFs before signing
│   │   └── signed/       # Signed PDFs with signatures
│   ├── signatures/       # Signature images (PNG)
│   └── uploads/          # Custom uploaded PDFs
└── logs/
    └── error.log         # Application logs
```

### Upload Limits

```php
// Set in config/database.php
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10 MB
define('ALLOWED_FILE_TYPES', ['pdf']);
```

### File Permissions

```bash
# Storage must be writable by web server
chmod 755 public_html/storage
chmod 755 public_html/storage/pdfs
chmod 755 public_html/storage/signatures
chmod 755 public_html/logs
```

### Securing Files

Create `.htaccess` in storage directory:

```apache
<FilesMatch "\.(php|html|js)$">
    Deny from all
</FilesMatch>

<FilesMatch "\.(pdf|png|jpg)$">
    Allow from all
</FilesMatch>
```

---

## 🧪 Testing

### Create Test User

1. **Go to http://localhost:8000**
2. **Click "Get Started"**
3. **Register with test credentials:**
   - Email: `test@example.com`
   - Password: `TestPassword123!`
   - Name: `John Doe`

### Test Retainer Creation

1. **Log in to dashboard**
2. **Create new retainer:**
   - Attorney Email: `attorney@example.com`
   - Case Name: `Test Case`
   - Amount: `5000.00`
   - Template: Standard

3. **Copy the generated link**

### Test Payment

1. **Open the retainer link**
2. **Fill in payment form:**
   - Card: `4242 4242 4242 4242`
   - Expiry: `12/25`
   - CVC: `123`
3. **Sign the agreement**
4. **Click "Pay & Sign Agreement"**

### Check Logs

```bash
# View application logs
tail -f public_html/logs/error.log

# View PHP errors
tail -f /var/log/php-errors.log  # Linux
# or check Apache error log
```

---

## 🚢 Deployment to Production

### Pre-Deployment Checklist

- [ ] Database backed up
- [ ] All test users removed
- [ ] SSL certificate installed
- [ ] Stripe live keys obtained
- [ ] Email configuration set up
- [ ] File permissions verified
- [ ] Database credentials updated

### Step 1: Upload Files via SFTP

```bash
# Use FileZilla or WinSCP
# Connect to SiteGround server
# Upload all files to /public_html/
```

### Step 2: Update Configuration

Edit `public_html/config/database.php`:

```php
// Disable debug mode
define('APP_DEBUG', false);

// Set production URL
define('APP_URL', 'https://retainerlink.yourdomain.com');

// Update database credentials (for production DB)
define('DB_HOST', 'your.host.com');
define('DB_NAME', 'retainerlink_prod');
define('DB_USER', 'prod_user');
define('DB_PASS', 'strong_password_here');

// Update Stripe live keys
define('STRIPE_PUBLIC_KEY', 'pk_live_YOUR_LIVE_KEY');
define('STRIPE_SECRET_KEY', 'sk_live_YOUR_LIVE_KEY');
```

### Step 3: Set File Permissions

```bash
# Via SSH
chmod 644 public_html/*.php
chmod 755 public_html/storage
chmod 755 public_html/logs
chmod 700 public_html/config
```

### Step 4: Create Production Database

- Create new MySQL database on production server
- Import `db/init.sql`
- Verify with test queries

### Step 5: Test Everything

- [ ] Test login/registration
- [ ] Test retainer creation
- [ ] Test payment with Stripe
- [ ] Verify PDF generation
- [ ] Check logs for errors

### Step 6: Enable HTTPS

- Install SSL certificate
- Update `.htaccess` to force HTTPS:

```apache
RewriteEngine On
RewriteCond %{HTTPS} !=on
RewriteRule ^(.*)$ https://%{HTTP_HOST}/$1 [R=301,L]
```

### Step 7: Set Up Automated Backups

- Database: Daily backups
- Files: Weekly backups
- Logs: Rotate weekly
- Storage: Archive monthly

---

## 🐛 Troubleshooting

### Database Connection Failed

**Error:** `Database connection failed`

**Solutions:**
```bash
# 1. Verify credentials in config/database.php
# 2. Check MySQL is running
mysql -u root -p -e "SELECT 1;"

# 3. Verify user permissions
mysql -u root -p -e "SHOW GRANTS FOR 'retainerlink_user'@'localhost';"

# 4. Check if database exists
mysql -u root -p -e "SHOW DATABASES;"
```

### Stripe Payment Fails

**Error:** `Payment processing failed`

**Solutions:**
1. Verify API keys are correct (not reversed)
2. Check test card is valid: `4242 4242 4242 4242`
3. Ensure Stripe account is active
4. Check webhook logs in Stripe Dashboard

```bash
# View Stripe errors in logs
tail -f public_html/logs/error.log | grep Stripe
```

### FPDF Not Found

**Error:** `Call to undefined class FPDF`

**Solutions:**
```bash
# Verify FPDF installation
ls -la libs/fpdf/fpdf.php

# Check include path in code
grep -r "fpdf.php" public_html/

# Verify permissions
chmod 644 libs/fpdf/*.php
```

### File Upload Fails

**Error:** `File upload failed`

**Solutions:**
```bash
# Check directory permissions
ls -la public_html/storage/

# Must have 755 permissions
chmod 755 public_html/storage/pdfs/unsigned
chmod 755 public_html/storage/signatures

# Check PHP upload limits
php -i | grep upload_max_filesize
php -i | grep post_max_size

# Edit php.ini if needed
upload_max_filesize = 50M
post_max_size = 50M
```

### Signature Pad Not Working

**Error:** Signature doesn't appear

**Solutions:**
1. Check browser console for errors
2. Verify Signature Pad CDN is loading
3. Test on Chrome/Firefox first
4. Check Canvas API support

### Session Issues

**Error:** Logged out unexpectedly

**Solutions:**
```bash
# Check session storage
php -i | grep session.save_path

# Verify session directory is writable
ls -la /var/lib/php/sessions/

# Clear sessions for debugging
rm -f /var/lib/php/sessions/sess_*
```

### Email Not Sending

**Error:** Confirmation emails not received

**Solutions:**
1. Configure SMTP in config/database.php
2. Check spam folder
3. Verify email provider allows SMTP
4. Test with test account: mailtrap.io

---

## 🔐 Security Best Practices

### 1. Change Default Passwords

```bash
# Remove or change test user
mysql -u root -p -e "DELETE FROM retainerlink.users WHERE role='admin';"
```

### 2. Protect Configuration Files

```apache
# In .htaccess
<FilesMatch "^(config|libs)">
    Deny from all
</FilesMatch>
```

### 3. Enable HTTPS Only

```php
// In config/database.php
if (APP_ENV === 'production' && empty($_SERVER['HTTPS'])) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
    exit;
}
```

### 4. Regular Backups

```bash
# Automated daily backup script
#!/bin/bash
BACKUP_DIR="/backups"
DB_NAME="retainerlink"
DATE=$(date +%Y%m%d_%H%M%S)

mysqldump -u root -p $DB_NAME > $BACKUP_DIR/db_$DATE.sql
tar -czf $BACKUP_DIR/files_$DATE.tar.gz /var/www/retainerlink

# Keep only last 30 days
find $BACKUP_DIR -mtime +30 -delete
```

### 5. Monitor Logs

```bash
# Watch for suspicious activity
tail -f public_html/logs/error.log

# Check for security issues
grep -i "error\|warning\|failed" public_html/logs/error.log
```

---

## 📞 Support & Resources

### Documentation
- [Stripe API Docs](https://stripe.com/docs/api)
- [PHP PDO Docs](https://www.php.net/manual/en/book.pdo.php)
- [FPDF Documentation](https://fpdf.org/)
- [Tailwind CSS](https://tailwindcss.com/docs)

### Getting Help

1. **Check error logs:** `public_html/logs/error.log`
2. **Enable debug mode:** Set `APP_DEBUG` to `true`
3. **Test in browser console:** Check for JavaScript errors
4. **Verify Stripe Dashboard:** Check API logs and webhooks

### Common Commands

```bash
# Test database connection
mysql -u retainerlink_user -p -e "SELECT VERSION();"

# Check PHP version
php -v

# List installed PHP extensions
php -m

# Check Stripe PHP SDK
php -r "require 'libs/stripe-php/init.php'; echo 'Stripe SDK loaded';"
```

---

## 📝 Next Steps

1. **Initial Setup:**
   - [ ] Import database schema
   - [ ] Configure Stripe test keys
   - [ ] Create test user account
   - [ ] Test complete flow

2. **Customization:**
   - [ ] Update logo/branding
   - [ ] Customize PDF template
   - [ ] Add company details
   - [ ] Configure email templates

3. **Deployment:**
   - [ ] Set up production database
   - [ ] Configure Stripe live keys
   - [ ] Install SSL certificate
   - [ ] Deploy to production

4. **Ongoing:**
   - [ ] Monitor logs
   - [ ] Regular backups
   - [ ] Update dependencies
   - [ ] Track metrics

---

## 🎯 Feature Overview

### For LNCs (Experts)
- ✅ Apple-like simple interface
- ✅ Create retainers in seconds
- ✅ Generate unique shareable links
- ✅ Track retainer status
- ✅ View payment history
- ✅ Upgrade to premium for unlimited retainers

### For Attorneys
- ✅ Professional payment page
- ✅ View PDF agreement
- ✅ Sign with canvas-based signature pad
- ✅ Secure Stripe payment
- ✅ Instant confirmation

### Admin Features
- ✅ User management
- ✅ Audit logs
- ✅ Payment tracking
- ✅ Subscription management

---

## 📊 System Architecture

```
┌─────────────────────────────────────────────────────┐
│                   Client Browser                     │
└────────────────────┬────────────────────────────────┘
                     │ HTTPS
┌────────────────────▼────────────────────────────────┐
│              Web Server (Apache)                     │
│  ┌────────────────────────────────────────────────┐ │
│  │  public_html/                                  │ │
│  │  ├── index.php (Login)                         │ │
│  │  ├── dashboard.php (LNC)                       │ │
│  │  ├── pay.php (Attorney)                        │ │
│  │  ├── process_payment.php (Backend)             │ │
│  │  └── memberships.php (Premium)                 │ │
│  └────────────────────────────────────────────────┘ │
└──────┬─────────────────────────────────────────┬────┘
       │                                         │
       ▼ PDO                                     ▼ cURL
┌─────────────────┐                    ┌─────────────────┐
│   MySQL DB      │                    │   Stripe API    │
│  (retainers,    │                    │  (Payments,     │
│   users,        │                    │   Subscriptions)│
│  memberships)   │                    └─────────────────┘
└─────────────────┘
```

---

## 📄 License & Terms

RetainerLink is provided as-is. Ensure you have proper licenses for all libraries and comply with local regulations regarding payment processing and legal documents.

**Never store production data in development environments.**

---

**Last Updated:** November 24, 2024
**Version:** 1.0.0
**Status:** Production Ready

For issues or questions, refer to the troubleshooting section above.
