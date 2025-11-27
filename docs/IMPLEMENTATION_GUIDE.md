# RetainerLink Implementation Guide

## Overview

RetainerLink is a micro-SaaS platform that enables Legal Nurse Consultants (LNCs) to send retainer agreements to attorneys for instant signing and payment. This guide provides complete specifications for building the application using vanilla PHP 8.x on SiteGround shared hosting.

---

## Table of Contents

1. [Technical Stack](#technical-stack)
2. [Project Architecture](#project-architecture)
3. [Database Schema](#database-schema)
4. [File Structure](#file-structure)
5. [Dependencies & Libraries](#dependencies--libraries)
6. [Configuration](#configuration)
7. [Core Components](#core-components)
8. [Page Specifications](#page-specifications)
9. [Security Considerations](#security-considerations)
10. [Deployment Guide](#deployment-guide)

---

## Technical Stack

### Language & Environment
- **Language**: PHP 8.x (Vanilla - no frameworks)
- **Hosting**: SiteGround Shared Hosting
- **Database**: MySQL (via PDO)
- **Frontend**: Plain HTML5 + Tailwind CSS (CDN)
- **Package Manager**: NO Composer (manual library installation)

### Key Libraries (Manual Installation)
- **FPDF**: PDF generation for standard templates
- **Stripe PHP SDK**: Payment processing
- **Signature Pad**: JavaScript library for signature capture (CDN)

---

## Project Architecture

### Design Principles

1. **No Framework Dependency**: Pure PHP routing via request URIs
2. **Minimal Dependencies**: Only FPDF and Stripe SDK in `/libs/`
3. **Security-First**: PDO prepared statements, CSRF protection, input validation
4. **Responsive Design**: Mobile-first Tailwind CSS approach
5. **Shared Hosting Optimized**: No Node.js build process, no complex dependencies

### Request Flow

```
User (LNC) → Login/Dashboard → Create Retainer → Generate Unique Link
                                                  ↓
User (Attorney) → Unique Link (pay.php?id=xyz) → Review PDF
                                                  ↓
                  Signature Pad + Stripe Payment → process_payment.php
                                                  ↓
                  DB Status Update + Email Confirmation
```

---

## Database Schema

### Users Table

```sql
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    role ENUM('lnc', 'admin') DEFAULT 'lnc',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email)
);
```

### Retainers Table

```sql
CREATE TABLE retainers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    unique_link_id VARCHAR(8) UNIQUE NOT NULL,
    attorney_email VARCHAR(255) NOT NULL,
    case_name VARCHAR(255) NOT NULL,
    amount_cents INT NOT NULL,
    status ENUM('draft', 'sent', 'signed', 'paid') DEFAULT 'draft',
    template_type ENUM('standard', 'uploaded') DEFAULT 'standard',
    unsigned_pdf_path VARCHAR(500),
    signed_pdf_path VARCHAR(500),
    stripe_transaction_id VARCHAR(255),
    signature_image_path VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_link_id (unique_link_id),
    INDEX idx_status (status),
    INDEX idx_user_id (user_id)
);
```

### Database Initialization Script

**File**: `/db/schema.sql`

Contains all CREATE TABLE statements with proper indexing for performance on shared hosting.

---

## File Structure

```
/public_html/
├── index.php                  # Login/Landing Page
├── dashboard.php              # LNC Dashboard - Create Retainers
├── pay.php                    # Attorney Payment & Signature Page
├── process_payment.php        # Backend Payment Processing
├── logout.php                 # Session Logout
├── api/
│   ├── get_retainer.php      # AJAX: Fetch retainer details
│   └── upload_pdf.php        # AJAX: Handle PDF upload
├── assets/
│   ├── css/
│   │   └── style.css         # Custom Tailwind overrides (minimal)
│   ├── js/
│   │   ├── signature.js      # Signature pad initialization
│   │   └── utils.js          # Utility functions
│   └── images/
│       └── lock-icon.svg     # SSL badge icon
├── storage/
│   ├── pdfs/
│   │   ├── unsigned/         # Unsigned PDF files
│   │   └── signed/           # Signed PDF files
│   └── signatures/           # Signature images
└── config/
    └── database.php          # PDO connection setup

/libs/
├── fpdf/                      # FPDF library files
└── stripe-php/               # Stripe PHP SDK files

/db/
└── schema.sql                # Database initialization

```

---

## Dependencies & Libraries

### FPDF (PDF Generation)

**Location**: `/libs/fpdf/`

**Installation**:
1. Download FPDF from https://fpdf.org/
2. Extract to `/libs/fpdf/`
3. Include in code: `require_once __DIR__ . '/../libs/fpdf/fpdf.php';`

**Purpose**: Generate standard retainer agreement PDFs programmatically

**Usage Example**:
```php
$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont("Arial", "B", 16);
$pdf->Cell(0, 10, "Retainer Agreement", 0, 1);
$pdf->Output("F", $filepath);
```

### Stripe PHP SDK

**Location**: `/libs/stripe-php/`

**Installation**:
1. Download from https://github.com/stripe/stripe-php
2. Extract to `/libs/stripe-php/`
3. Include in code: `require_once __DIR__ . '/../libs/stripe-php/init.php';`

**Configuration**:
- Store API key in `config/database.php` or environment variable
- Never commit API keys to version control

**Usage Example**:
```php
\Stripe\Stripe::setApiKey('sk_live_...');
$charge = \Stripe\Charge::create([
    'amount' => 5000,          // Amount in cents
    'currency' => 'usd',
    'source' => $token,
    'description' => 'Retainer Agreement - Case: ' . $case_name
]);
```

### Signature Pad (Canvas-based Signature Capture)

**Location**: CDN (no installation needed)

**CDN Links**:
```html
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.5/dist/signature_pad.umd.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/signature_pad@4.1.5/dist/signature_pad.css">
```

**Purpose**: Capture attorney signature on payment page

**Usage**: Embedded in `pay.php` with canvas element

---

## Configuration

### Database Configuration

**File**: `/public_html/config/database.php`

```php
<?php
// Database configuration for PDO
define('DB_HOST', 'localhost');
define('DB_NAME', 'retainerlink');
define('DB_USER', 'root');
define('DB_PASS', '');

// Stripe configuration
define('STRIPE_PUBLIC_KEY', 'pk_live_...');
define('STRIPE_SECRET_KEY', 'sk_live_...');

// Application configuration
define('APP_URL', 'https://retainerlink.com');
define('APP_NAME', 'RetainerLink');

// File upload configuration
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10 MB
define('ALLOWED_FILE_TYPES', ['pdf']);
define('STORAGE_PATH', __DIR__ . '/../storage/');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}
?>
```

---

## Core Components

### Authentication System

**File**: `/public_html/includes/auth.php`

```php
<?php
session_start();

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Redirect to login if not authenticated
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/index.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

// Get current user
function getCurrentUser($pdo) {
    if (!isLoggedIn()) {
        return null;
    }
    
    $stmt = $pdo->prepare('SELECT id, email, name, role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

// Login function
function login($pdo, $email, $password) {
    $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        return true;
    }
    return false;
}

// Logout function
function logout() {
    session_destroy();
}
?>
```

### Utility Functions

**File**: `/public_html/includes/utils.php`

```php
<?php
// Generate unique 8-character link ID
function generateLinkId() {
    return strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
}

// Format cents to USD string
function formatCurrency($cents) {
    return '$' . number_format($cents / 100, 2);
}

// Sanitize input
function sanitizeInput($input) {
    return trim(htmlspecialchars($input, ENT_QUOTES, 'UTF-8'));
}

// Validate email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Validate amount (in cents)
function isValidAmount($amount) {
    return is_numeric($amount) && $amount > 0;
}

// Create storage directories if they don't exist
function ensureStorageDirectories() {
    $dirs = [
        STORAGE_PATH . 'pdfs/unsigned/',
        STORAGE_PATH . 'pdfs/signed/',
        STORAGE_PATH . 'signatures/'
    ];
    
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}

// Log errors for debugging
function logError($message, $context = []) {
    $logFile = __DIR__ . '/../logs/error.log';
    $timestamp = date('Y-m-d H:i:s');
    $entry = "[$timestamp] $message";
    
    if (!empty($context)) {
        $entry .= ' | ' . json_encode($context);
    }
    
    error_log($entry . PHP_EOL, 3, $logFile);
}
?>
```

---

## Page Specifications

### 1. index.php (Login/Landing Page)

**Purpose**: Authentication entry point

**Features**:
- Login form for existing LNCs
- Registration form for new LNCs
- Responsive design with Tailwind CSS
- Session management

**Key Logic**:
```php
<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        $email = sanitizeInput($_POST['email']);
        $password = $_POST['password'];
        
        if (login($pdo, $email, $password)) {
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid email or password';
        }
    } elseif (isset($_POST['register'])) {
        // Registration logic here
    }
}
?>
```

**UI/UX**:
- White background with centered card
- "Apple-like" simplicity
- Large, readable input fields
- Clear call-to-action buttons

---

### 2. dashboard.php (LNC Dashboard)

**Purpose**: Create and manage retainer agreements

**Features**:
- Form to create new retainers
- Display list of previously created retainers with status
- Copy unique link functionality
- Template selection (standard or custom upload)

**Form Inputs**:
1. Attorney Email (email input)
2. Case Name (text input)
3. Amount in $ (number input, converted to cents)
4. Template Selection (radio buttons):
   - "Use Standard Template"
   - "Upload Custom PDF"

**Key Logic**:
```php
<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/utils.php';

requireLogin();
$user = getCurrentUser($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $attorneyEmail = sanitizeInput($_POST['attorney_email']);
    $caseName = sanitizeInput($_POST['case_name']);
    $amountDollars = (float) $_POST['amount'];
    $amountCents = intval($amountDollars * 100);
    $templateType = $_POST['template_type']; // 'standard' or 'uploaded'
    
    // Validation
    if (!isValidEmail($attorneyEmail) || empty($caseName) || !isValidAmount($amountCents)) {
        $error = 'Invalid input data';
    } else {
        $linkId = generateLinkId();
        
        // Insert into database
        $stmt = $pdo->prepare('
            INSERT INTO retainers 
            (user_id, unique_link_id, attorney_email, case_name, amount_cents, template_type, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        
        $stmt->execute([$user['id'], $linkId, $attorneyEmail, $caseName, $amountCents, $templateType, 'draft']);
        
        // Generate PDF if standard template
        if ($templateType === 'standard') {
            generateStandardPDF($pdo, $linkId, $caseName, $amountCents, $attorneyEmail);
        }
        
        $success = true;
        $uniqueLink = APP_URL . '/pay.php?id=' . $linkId;
    }
}

// Fetch user's retainers
$stmt = $pdo->prepare('SELECT * FROM retainers WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$user['id']]);
$retainers = $stmt->fetchAll();
?>
```

**UI/UX**:
- Large input fields with proper spacing
- Clear form labels
- Status badges for existing retainers
- Copy-to-clipboard functionality for unique links
- Success message showing generated link

---

### 3. pay.php (Attorney Payment & Signature Page)

**Purpose**: Attorney-facing payment and signature capture

**Layout**:
- **Desktop**: Split screen (left: PDF preview, right: action panel)
- **Mobile**: Stacked layout

**Action Panel Components**:
1. Case Name (large, bold)
2. Amount (large, bold, formatted as currency)
3. Signature Pad (HTML5 Canvas)
4. Stripe Elements container for card input
5. "Pay & Sign" button
6. Trust badges (Lock icon + "256-bit SSL Encrypted", "Powered by Stripe")

**Key Logic**:
```php
<?php
require_once 'config/database.php';
require_once 'includes/utils.php';

$linkId = sanitizeInput($_GET['id'] ?? '');

if (empty($linkId)) {
    die('Invalid request');
}

// Fetch retainer details
$stmt = $pdo->prepare('SELECT * FROM retainers WHERE unique_link_id = ?');
$stmt->execute([$linkId]);
$retainer = $stmt->fetch();

if (!$retainer) {
    die('Retainer not found');
}

if ($retainer['status'] === 'paid') {
    // Show success message
    $showSuccess = true;
} else {
    $showSuccess = false;
}
?>
```

**Form Action**:
- POST to `process_payment.php` with:
  - Stripe token
  - Signature image (canvas data)
  - Retainer ID

**Trust Badges**:
```html
<div class="flex items-center justify-center gap-4 mt-6 text-sm text-gray-600">
    <div class="flex items-center gap-2">
        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
            <!-- Lock SVG -->
        </svg>
        <span>256-bit SSL Encrypted</span>
    </div>
    <span>•</span>
    <span>Powered by Stripe</span>
</div>
```

---

### 4. process_payment.php (Backend Payment Processing)

**Purpose**: Handle payment processing and signature storage

**Process Flow**:
1. Validate incoming POST request
2. Retrieve retainer from database
3. Process Stripe charge
4. Save signature image
5. Update database status to 'paid'
6. Send confirmation emails

**Key Logic**:
```php
<?php
require_once 'config/database.php';
require_once 'includes/utils.php';
require_once '../libs/stripe-php/init.php';

header('Content-Type: application/json');

// Validate POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['error' => 'Method not allowed']));
}

$linkId = sanitizeInput($_POST['link_id'] ?? '');
$token = sanitizeInput($_POST['stripeToken'] ?? '');
$signatureData = $_POST['signature'] ?? '';

// Fetch retainer
$stmt = $pdo->prepare('SELECT * FROM retainers WHERE unique_link_id = ?');
$stmt->execute([$linkId]);
$retainer = $stmt->fetch();

if (!$retainer) {
    http_response_code(404);
    die(json_encode(['error' => 'Retainer not found']));
}

try {
    // Process Stripe charge
    \Stripe\Stripe::setApiKey(STRIPE_SECRET_KEY);
    
    $charge = \Stripe\Charge::create([
        'amount' => $retainer['amount_cents'],
        'currency' => 'usd',
        'source' => $token,
        'description' => 'Retainer - Case: ' . $retainer['case_name'],
        'receipt_email' => $retainer['attorney_email']
    ]);
    
    // Save signature image
    $signaturePath = null;
    if (!empty($signatureData)) {
        $signaturePath = saveSignatureImage($signatureData, $linkId);
    }
    
    // Update database
    $stmt = $pdo->prepare('
        UPDATE retainers 
        SET status = ?, stripe_transaction_id = ?, signature_image_path = ?
        WHERE unique_link_id = ?
    ');
    $stmt->execute(['paid', $charge->id, $signaturePath, $linkId]);
    
    // Log success
    logError("Payment processed successfully", ['link_id' => $linkId, 'charge_id' => $charge->id]);
    
    echo json_encode(['success' => true, 'charge_id' => $charge->id]);
    
} catch (\Stripe\Exception\CardException $e) {
    // Card declined
    http_response_code(400);
    echo json_encode(['error' => 'Card declined: ' . $e->getMessage()]);
} catch (\Stripe\Exception\RateLimitException $e) {
    // API rate limit
    http_response_code(429);
    echo json_encode(['error' => 'Service temporarily unavailable']);
} catch (\Stripe\Exception\InvalidRequestException $e) {
    // Invalid parameters
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payment details']);
} catch (\Stripe\Exception\AuthenticationException $e) {
    // Authentication failed
    http_response_code(500);
    logError("Stripe authentication failed", ['error' => $e->getMessage()]);
    echo json_encode(['error' => 'Payment service error']);
} catch (\Stripe\Exception\ApiConnectionException $e) {
    // Network error
    http_response_code(503);
    echo json_encode(['error' => 'Network error. Please try again.']);
} catch (\Stripe\Exception\ApiErrorException $e) {
    // Generic Stripe error
    http_response_code(500);
    logError("Stripe API error", ['error' => $e->getMessage()]);
    echo json_encode(['error' => 'Payment processing failed']);
}

// Helper function to save signature
function saveSignatureImage($signatureData, $linkId) {
    // Remove data:image/png;base64, prefix
    $signatureData = str_replace('data:image/png;base64,', '', $signatureData);
    $signatureData = base64_decode($signatureData);
    
    $filename = 'signature_' . $linkId . '_' . time() . '.png';
    $filepath = STORAGE_PATH . 'signatures/' . $filename;
    
    file_put_contents($filepath, $signatureData);
    
    return $filepath;
}
?>
```

**Response**:
- JSON response with `success` or `error` fields
- Client-side JavaScript handles redirect on success

---

## Security Considerations

### 1. SQL Injection Prevention
- **Implementation**: Always use PDO prepared statements
- **Example**:
```php
// WRONG
$query = "SELECT * FROM users WHERE email = '" . $_GET['email'] . "'";

// RIGHT
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$_GET['email']]);
```

### 2. CSRF Protection
- **Implementation**: Use session tokens in forms
- **Code**:
```php
// Generate token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// In form
<input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

// In POST handler
if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    die('CSRF token validation failed');
}
```

### 3. Input Validation
- **Email**: Use `filter_var($email, FILTER_VALIDATE_EMAIL)`
- **Amount**: Ensure numeric and positive: `is_numeric($amount) && $amount > 0`
- **Text inputs**: Use `htmlspecialchars()` and `trim()`

### 4. Password Security
- **Hashing**: Always use `password_hash()` with default algorithm
- **Verification**: Use `password_verify()`
- **Never store plaintext passwords**

### 5. API Key Security
- **Stripe Keys**: Store in environment variables or secure config
- **Never commit keys**: Add `config/database.php` to `.gitignore`
- **Server-only keys**: Use secret key only on backend, public key on frontend

### 6. HTTPS Enforcement
- **Requirement**: Always use HTTPS in production
- **Redirect**: Force HTTPS at application level
```php
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
    exit;
}
```

### 7. File Upload Security
- **Whitelist**: Only allow `.pdf` files
- **Validation**: Check MIME type and file size
- **Storage**: Store outside web root if possible
- **Sanitize filenames**: Remove special characters

```php
function validateFileUpload($file) {
    $allowed = ['pdf'];
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    
    if (!in_array(strtolower($ext), $allowed)) {
        return false;
    }
    
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return false;
    }
    
    // Check MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    return $mime === 'application/pdf';
}
```

### 8. Error Handling
- **Production**: Never expose stack traces to users
- **Logging**: Log errors server-side for debugging
- **User-friendly**: Show generic error messages to users

```php
if (defined('APP_DEBUG') && APP_DEBUG) {
    // Show detailed errors in development
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    // Hide errors in production
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}
```

---

## Deployment Guide

### Prerequisites
- SiteGround shared hosting account
- SSH access enabled
- PHP 8.0+ support
- MySQL database access

### Step 1: Database Setup

1. Log in to SiteGround cPanel
2. Navigate to MySQL Databases
3. Create new database: `retainerlink`
4. Create new user and assign to database
5. Import schema:
   ```bash
   mysql -u username -p retainerlink < /path/to/db/schema.sql
   ```

### Step 2: Upload Files

1. Connect via SFTP (WinSCP, Filezilla)
2. Upload all files to `/public_html/`
3. Create directories:
   ```bash
   mkdir -p /public_html/storage/{pdfs/{unsigned,signed},signatures}
   mkdir -p /public_html/logs
   chmod 755 /public_html/storage
   chmod 755 /public_html/logs
   ```

### Step 3: Library Installation

1. Download FPDF from https://fpdf.org/
2. Download Stripe PHP from https://github.com/stripe/stripe-php
3. Extract to `/libs/` directory
4. Verify paths in code match installation

### Step 4: Configuration

1. Update `/public_html/config/database.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'retainerlink');
   define('DB_USER', 'your_db_user');
   define('DB_PASS', 'your_db_password');
   define('STRIPE_PUBLIC_KEY', 'pk_live_...');
   define('STRIPE_SECRET_KEY', 'sk_live_...');
   define('APP_URL', 'https://yourdomain.com');
   ```

2. Create `.htaccess` for URL routing (if needed)

### Step 5: Security

1. Set proper file permissions:
   ```bash
   chmod 644 /public_html/*.php
   chmod 755 /public_html/storage
   ```

2. Disable directory listing:
   ```apache
   # In .htaccess
   Options -Indexes
   ```

3. Protect sensitive files:
   ```apache
   # Block direct access to config
   <FilesMatch "^config|libs">
       Deny from all
   </FilesMatch>
   ```

4. Enable HTTPS via AutoSSL in SiteGround

### Step 6: Testing

1. Access `https://yourdomain.com`
2. Test login/registration
3. Create test retainer
4. Test payment flow with Stripe test mode
5. Verify database updates
6. Check file uploads and PDF generation

---

## Development Workflow

### Local Development
1. Set up local MySQL database
2. Copy schema to local database
3. Update config for local environment
4. Use Stripe test keys

### Testing Stripe Payments
- **Test Card**: 4242 4242 4242 4242
- **Expiry**: Any future date
- **CVC**: Any 3 digits

### Debugging
- Enable `APP_DEBUG` in config
- Check `/public_html/logs/error.log`
- Use browser developer tools for frontend issues

---

## Common Issues & Solutions

### Issue: "Database connection failed"
- **Solution**: Verify credentials in `config/database.php`
- Check MySQL is running
- Ensure user has database permissions

### Issue: "FPDF not found"
- **Solution**: Verify FPDF is in `/libs/fpdf/`
- Check include path in code

### Issue: "Stripe payment fails"
- **Solution**: Verify API keys are correct
- Check amount is in cents (multiply by 100)
- Test with Stripe test keys first

### Issue: "File upload fails"
- **Solution**: Check directory permissions (755)
- Verify file size is under limit
- Ensure file is valid PDF

---

## Future Enhancements

1. **Email Notifications**: Send links to attorneys automatically
2. **PDF Merging**: Merge signature onto original PDF
3. **Payment Plans**: Support recurring payments
4. **Multi-language**: Internationalization support
5. **Two-Factor Authentication**: Enhanced security
6. **Payment Webhooks**: Stripe webhook handling for verification
7. **Document Templates**: Multiple agreement templates
8. **Analytics Dashboard**: Track conversion metrics

---

## Support & Resources

- **PHP Docs**: https://www.php.net/manual/
- **Stripe API**: https://stripe.com/docs/api
- **FPDF**: https://fpdf.org/
- **Tailwind CSS**: https://tailwindcss.com/docs
- **PDO**: https://www.php.net/manual/en/book.pdo.php

---

## Version History

| Version | Date       | Changes                      |
|---------|------------|------------------------------|
| 1.0     | 2024-11-24 | Initial implementation guide |

---

**Last Updated**: November 24, 2024
**Author**: Development Team
**Status**: Complete Implementation Guide
