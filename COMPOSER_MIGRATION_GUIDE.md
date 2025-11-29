# RetainerLink Composer Migration Guide

**Objective**: Migrate from manual library management (`/libs` directory) to Composer package management for cleaner dependencies, easier updates, and better maintainability.

---

## Phase 1: Pre-Migration Setup

### Step 1.1: Install Composer
**Windows**:
```bash
# Download and run installer from https://getcomposer.org/download/
# Or use Chocolatey
choco install composer
```

**Verify installation**:
```bash
composer --version
```

### Step 1.2: Initialize Composer Project
Run from project root (`c:\xampp\htdocs\retainerlink`):
```bash
composer init
```

**Answer prompts** (suggested values):
- **Package name**: `joseferreiradev/retainerlink`
- **Description**: `SaaS platform for Legal Nurse Consultants and Attorneys`
- **Author**: Your name <your.email@example.com>
- **License**: MIT (or your choice)
- **Type**: `library`
- **PHP version**: `>=8.2`

This creates `composer.json` and `composer.lock` files.

---

## Phase 2: Add Composer Dependencies

### Step 2.1: Install Required Packages

Run these commands from project root:

```bash
# Stripe PHP SDK (replaces /libs/stripe-php)
composer require stripe/stripe-php:^14.0

# TCPDF (replaces /libs/tcpdf - for PDF merging)
composer require tecnickcom/tcpdf:^6.7

# FPDF (replaces /libs/fpdf - for PDF generation)
composer require setasign/fpdf:^1.8

# FPDI (replaces /libs/FPDI-2.6.4 - for PDF importing)
composer require setasign/fpdi:^2.6

# SendGrid (if using for email, optional)
composer require sendgrid/sendgrid:^7.11
```

**What this does**:
- Creates `/vendor` directory with all dependencies
- Generates `composer.lock` with exact versions
- Updates `composer.json` with all packages

### Step 2.2: Verify Installation
```bash
# Check /vendor directory exists
ls vendor/

# Should see:
# - vendor/stripe/stripe-php/
# - vendor/tecnickcom/tcpdf/
# - vendor/setasign/fpdf/
# - vendor/setasign/fpdi/
# - vendor/autoload.php (THE KEY FILE)
```

---

## Phase 3: Update Code to Use Composer Autoloader

### Step 3.1: Replace Manual Library Includes

**Current approach** (remove these):
```php
require_once 'libs/stripe-php/init.php';
require_once 'libs/tcpdf/tcpdf.php';
require_once 'libs/fpdf/fpdf.php';
```

**New approach** (add to `config/database.php` or main bootstrap file):
```php
<?php
// At the very top of config/database.php, after opening PHP tag
require_once __DIR__ . '/../vendor/autoload.php';
```

### Step 3.2: Update All Files Using Libraries

**Files that need updating** (10 total):

1. **process_payment.php** - Line 136
   - Remove: `require_once 'libs/stripe-php/init.php';`
   - (Autoloader handles it via config/database.php)

2. **connect-stripe.php** - Lines 12, 84
   - Remove: `require_once 'libs/stripe-php/init.php';` (both occurrences)

3. **checkout.php** - Line 33
   - Remove: `require_once 'libs/stripe-php/init.php';`

4. **includes/auth.php** - Line 126
   - Remove: `require_once __DIR__ . '/../libs/stripe-php/init.php';`

5. **memberships.php** - Line 60
   - Remove: `require_once 'libs/stripe-php/init.php';`

6. **webhooks/stripe.php** - Line 25
   - Remove: `require_once __DIR__ . '/../libs/stripe-php/init.php';`

7. **earnings.php** - Line 10
   - Remove: `require_once 'libs/stripe-php/init.php';`

8. **includes/StripeConnectVerifier.php** - Line 34
   - Remove: `require_once __DIR__ . '/../libs/stripe-php/init.php';`

9. **get-stripe-fee.php** - Line 10
   - Remove: `require_once 'libs/stripe-php/init.php';`

10. **includes/fpdf_helper.php** - Check for manual includes
    - Replace TCPDF/FPDF requires with class usage (Composer handles autoloading)

**Implementation Pattern**:
```php
// BEFORE
<?php
require_once 'libs/stripe-php/init.php';

// AFTER
<?php
// No requires needed - Composer autoloader in config/database.php handles everything
```

### Step 3.3: Update fpdf_helper.php

**Current approach** (manual class loading):
```php
require_once 'libs/fpdf/fpdf.php';
require_once 'libs/tcpdf/tcpdf.php';
class FPDI_PDF_Parser {...}
```

**New approach** (Composer autoloading):
```php
<?php
// Composer autoloader is already loaded from config/database.php
// Just use the classes directly - no requires needed

use setasign\Fpdf\Fpdf;
use TCPDF;

// Classes are auto-available via namespace
```

**Namespace updates**:
- `FPDF` → Use directly (Composer version)
- `TCPDF` → Use directly (Composer version)
- `FPDI` → Use `setasign\Fpdi\Fpdi` (if needed)

---

## Phase 4: Update .env and Configuration

### Step 4.1: Update .gitignore

Add Composer-related entries:

```bash
# .gitignore (add these lines)

# Composer
/vendor/
composer.lock  # Optional: some teams commit this, others don't
/bin/

# If using Composer plugins
/composer.phar
```

**Decision**: 
- **Commit `composer.lock`?** YES (ensures reproducible installs across environments)
- **Commit `/vendor`?** NO (it's ~50MB+, rebuilt from composer.lock)

### Step 4.2: Update Deployment Instructions

**Old workflow**:
```bash
# Clone repo with /libs included
git clone [repo]
cd retainerlink
# Ready to go - libs already here
```

**New workflow**:
```bash
# Clone repo (no /vendor, no /libs)
git clone [repo]
cd retainerlink

# Install dependencies
composer install  # Uses composer.lock for exact versions

# Ready to go
```

---

## Phase 5: Remove Old Library Files

### Step 5.1: Delete Old Library Directories

⚠️ **ONLY after confirming Composer install works and all tests pass**:

```bash
# Backup first (optional)
mkdir /backups/libs_backup
cp -r libs /backups/libs_backup

# Then delete
rm -r libs/stripe-php
rm -r libs/tcpdf
rm -r libs/fpdf
rm -r libs/FPDI-2.6.4
rm -r libs/fpdf
rm libs/tcpdf.zip

# Keep /libs if it has custom code, otherwise delete
# rm -r libs/
```

### Step 5.2: Clean Up .env Files

No changes needed to `.env` - Composer doesn't add new env vars for Stripe/standard libraries.

---

## Phase 6: Testing Checklist

Before going to production, verify everything works:

- [ ] `composer install` runs without errors
- [ ] `/vendor/autoload.php` exists
- [ ] `composer.json` and `composer.lock` are committed to git
- [ ] Dashboard loads without errors
- [ ] Payment page works (Stripe integration)
- [ ] PDF generation works (TCPDF/FPDF)
- [ ] Webhook processing works (Stripe)
- [ ] SendGrid email sending works (if implemented)
- [ ] No `require 'libs/...'` statements in production code
- [ ] No PHP warnings about undefined classes

### Test Commands:
```bash
# Check for PHP errors
composer diagnose

# Verify autoloader
php -r "require 'vendor/autoload.php'; echo 'Autoloader OK';"

# Test Stripe class
php -r "require 'vendor/autoload.php'; echo class_exists('Stripe\Stripe') ? 'Stripe class OK' : 'Stripe class NOT FOUND';"

# Test TCPDF class
php -r "require 'vendor/autoload.php'; echo class_exists('TCPDF') ? 'TCPDF class OK' : 'TCPDF class NOT FOUND';"
```

---

## Phase 7: Maintenance & Updates

### Regular Updates

**Check for outdated packages**:
```bash
composer outdated
```

**Update all packages**:
```bash
composer update
```

**Update specific package**:
```bash
composer update stripe/stripe-php
```

**Update to specific version**:
```bash
composer require stripe/stripe-php:^15.0
```

### Security

**Check for security vulnerabilities**:
```bash
composer audit
```

**Fix vulnerable packages**:
```bash
composer update
```

---

## Phase 8: Complete composer.json Example

After migration, your `composer.json` should look like:

```json
{
    "name": "joseferreiradev/retainerlink",
    "description": "SaaS platform for Legal Nurse Consultants and Attorneys",
    "type": "project",
    "require": {
        "php": ">=8.2",
        "stripe/stripe-php": "^14.0",
        "tecnickcom/tcpdf": "^6.7",
        "setasign/fpdf": "^1.8",
        "setasign/fpdi": "^2.6"
    },
    "require-dev": {
        "phpunit/phpunit": "^11.0"
    },
    "autoload": {
        "psr-4": {
            "RetainerLink\\": "includes/"
        },
        "files": [
            "config/database.php",
            "includes/utils.php"
        ]
    },
    "config": {
        "allow-plugins": {
            "composer/installers": true
        }
    }
}
```

---

## Implementation Order (Step-by-Step)

1. ✅ **Install Composer** (`composer --version`)
2. ✅ **Run `composer init`** in project root
3. ✅ **Install dependencies** (`composer require ...`)
4. ✅ **Add autoloader** to `config/database.php`
5. ✅ **Remove require statements** from 10 files
6. ✅ **Test everything** (dashboard, payments, PDFs, webhooks)
7. ✅ **Commit `composer.json` and `composer.lock`** to git
8. ✅ **Remove old `/libs` directories** (after backup)
9. ✅ **Update `.gitignore`**
10. ✅ **Test fresh `composer install`** on clean checkout

---

## Troubleshooting

### Issue: "Class not found: Stripe\Stripe"
**Solution**: Verify autoloader is loaded first:
```php
<?php
require_once __DIR__ . '/../vendor/autoload.php';  // Must be FIRST
require_once 'includes/auth.php';  // Now safe to use classes
```

### Issue: "TCPDF not found"
**Solution**: Check class name is `TCPDF`, not `Tcpdf`
```php
$pdf = new TCPDF();  // Correct
$pdf = new Tcpdf();  // Wrong - class not found
```

### Issue: Composer runs out of memory
**Solution**: Increase PHP memory limit
```bash
php -d memory_limit=512M $(which composer) install
```

### Issue: Old code still references /libs
**Solution**: Search and remove all manual requires:
```bash
grep -r "require.*libs/" --include="*.php"
# Should return nothing
```

---

## Production Deployment

### Before Going Live:

1. **Test locally** - full workflow, all features
2. **Commit to git**: 
   - `composer.json`
   - `composer.lock`
   - Updated `.gitignore`
3. **Remove old /libs from git history** (if sensitive):
   ```bash
   git rm -r libs/
   git commit -m "Remove manual library files - now using Composer"
   ```
4. **Update deployment script** to run:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
5. **Test on staging** - full payment flow, PDF generation, webhooks

### Production `.htaccess` Updates

If using web root as project root, protect `/vendor`:

```apache
# Protect vendor directory
<Directory "/var/www/retainerlink/vendor">
    Deny from all
</Directory>
```

---

## Benefits After Migration

✅ **Automatic updates** - One command to update all libraries  
✅ **Security monitoring** - `composer audit` catches vulnerabilities  
✅ **Cleaner git repo** - No 50MB+ `/libs` directory  
✅ **Standards compliance** - PSR-4 autoloading, PHP standards  
✅ **Team collaboration** - `composer.lock` ensures consistent environments  
✅ **Future-ready** - Easy to add new packages (SendGrid, logging, etc.)  

---

**Status**: Ready for implementation  
**Estimated Time**: 30-60 minutes (testing included)  
**Risk Level**: Low (backward compatible, can rollback by uncommitting)
