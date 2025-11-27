# RetainerLink Accessibility & Usability Implementation Guide

**Document Version**: 1.0  
**Last Updated**: November 26, 2025  
**Status**: Ready for Implementation  
**WCAG Target**: Level AA Compliance

---

## 📋 Table of Contents

1. [Overview](#overview)
2. [Critical Issues (Priority 1)](#priority-1-critical-issues)
3. [High-Impact Issues (Priority 2)](#priority-2-high-impact-issues)
4. [Enhancement Issues (Priority 3)](#priority-3-enhancement-issues)
5. [Testing Checklist](#testing-checklist)
6. [Implementation Timeline](#implementation-timeline)

---

## Overview

RetainerLink public pages (`index.php`, `pay.php`, `checkout.php`) require accessibility and usability improvements to meet WCAG 2.1 Level AA standards and improve overall user experience. This guide prioritizes fixes by impact and effort.

**Key Statistics**:
- **Critical Issues**: 5
- **High-Impact Issues**: 5
- **Enhancement Issues**: 5
- **Estimated Implementation Time**: 8-12 hours

---

## Priority 1: Critical Issues

### Issue 1.1: Missing Form Input Accessibility (Severity: HIGH)

**Files**: `index.php`, `pay.php`, `checkout.php`

**Problem**: 
- Form inputs lack connection to their error messages
- Users with screen readers cannot understand validation errors
- No assistive text for field requirements

**WCAG Criterion**: 3.3.1 Error Identification, 4.1.2 Name, Role, Value

#### Solution for `index.php` (Login Form)

**Current Code**:
```php
<div>
    <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
    <input
        type="email"
        name="email"
        required
        placeholder="you@example.com"
        class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
</div>
```

**Changes**:
1. Add `id` to each input
2. Add `aria-describedby` pointing to helper/error text
3. Add helper text element with matching `id`
4. Link error messages to fields

**Implementation**:

```php
<!-- Login Tab -->
<div id="login-content" class="p-8 <?php echo $activeTab === 'login' ? '' : 'hidden'; ?>">
    <form method="POST" class="space-y-5" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="login" value="1">

        <!-- Email Field -->
        <div>
            <label for="login-email" class="block text-sm font-medium text-gray-700 mb-2">
                Email Address
                <span class="text-red-600" aria-label="required">*</span>
            </label>
            <input
                type="email"
                id="login-email"
                name="email"
                required
                placeholder="you@example.com"
                aria-describedby="<?php echo $error && strpos($error, 'Invalid email') !== false ? 'login-email-error' : 'login-email-help'; ?>"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200 <?php echo $error ? 'border-red-500' : ''; ?>">
            <p id="login-email-help" class="text-xs text-gray-500 mt-1">Enter a valid email address</p>
        </div>

        <!-- Password Field -->
        <div>
            <label for="login-password" class="block text-sm font-medium text-gray-700 mb-2">
                Password
                <span class="text-red-600" aria-label="required">*</span>
            </label>
            <input
                type="password"
                id="login-password"
                name="password"
                required
                placeholder="••••••••"
                aria-describedby="login-password-help"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
            <p id="login-password-help" class="text-xs text-gray-500 mt-1">Your account password</p>
        </div>

        <button
            type="submit"
            class="w-full py-3 px-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-offset-2">
            Sign In
        </button>
    </form>
</div>
```

**Registration Form** (Similar structure):

```php
<!-- Register Tab -->
<div id="register-content" class="p-8 <?php echo $activeTab === 'register' ? '' : 'hidden'; ?>">
    <form method="POST" class="space-y-4" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
        <input type="hidden" name="register" value="1">

        <!-- Full Name -->
        <div>
            <label for="reg-name" class="block text-sm font-medium text-gray-700 mb-2">
                Full Name
                <span class="text-red-600" aria-label="required">*</span>
            </label>
            <input
                type="text"
                id="reg-name"
                name="name"
                required
                placeholder="John Doe"
                aria-describedby="reg-name-help"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
            <p id="reg-name-help" class="text-xs text-gray-500 mt-1">Your full legal name</p>
        </div>

        <!-- Company Name -->
        <div>
            <label for="reg-company" class="block text-sm font-medium text-gray-700 mb-2">Company Name</label>
            <input
                type="text"
                id="reg-company"
                name="company"
                placeholder="Your Consulting Firm"
                aria-describedby="reg-company-help"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
            <p id="reg-company-help" class="text-xs text-gray-500 mt-1">Optional - your business name</p>
        </div>

        <!-- Email Address -->
        <div>
            <label for="reg-email" class="block text-sm font-medium text-gray-700 mb-2">
                Email Address
                <span class="text-red-600" aria-label="required">*</span>
            </label>
            <input
                type="email"
                id="reg-email"
                name="reg_email"
                required
                placeholder="you@example.com"
                aria-describedby="reg-email-help"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
            <p id="reg-email-help" class="text-xs text-gray-500 mt-1">We'll use this to send payment updates</p>
        </div>

        <!-- Password -->
        <div>
            <label for="reg-password" class="block text-sm font-medium text-gray-700 mb-2">
                Password
                <span class="text-red-600" aria-label="required">*</span>
            </label>
            <input
                type="password"
                id="reg-password"
                name="reg_password"
                required
                placeholder="At least 8 characters"
                aria-describedby="reg-password-help"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
            <p id="reg-password-help" class="text-xs text-gray-500 mt-1">Minimum 8 characters, mix of letters and numbers recommended</p>
        </div>

        <!-- Confirm Password -->
        <div>
            <label for="reg-password-confirm" class="block text-sm font-medium text-gray-700 mb-2">
                Confirm Password
                <span class="text-red-600" aria-label="required">*</span>
            </label>
            <input
                type="password"
                id="reg-password-confirm"
                name="reg_password_confirm"
                required
                placeholder="Confirm your password"
                aria-describedby="reg-password-confirm-help"
                class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
            <p id="reg-password-confirm-help" class="text-xs text-gray-500 mt-1">Must match password above</p>
        </div>

        <button type="submit" class="w-full py-3 px-4 bg-gradient-to-r from-green-600 to-green-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-green-400 focus:ring-offset-2">
            Get Paid Instantly
        </button>
    </form>
</div>
```

**Update Error Message Display**:

```php
<!-- Error Message -->
<?php if ($error): ?>
    <div class="mx-6 mt-6 p-4 bg-red-50 border border-red-200 rounded-lg" role="alert" aria-live="polite" aria-atomic="true">
        <div class="flex items-start gap-3">
            <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
            </svg>
            <p class="text-red-700 text-sm font-medium"><?php echo htmlspecialchars($error); ?></p>
        </div>
    </div>
<?php endif; ?>
```

---

### Issue 1.2: Missing Icon Accessibility (Severity: HIGH)

**Files**: `index.php`, `pay.php`, `checkout.php`

**Problem**:
- SVG icons have no text alternatives
- Screen reader users don't know what checkmarks, locks, and security badges mean
- Decorative vs. functional icons not distinguished

**WCAG Criterion**: 1.1.1 Non-text Content

#### Solution for `pay.php`

**Current Code**:
```html
<div class="flex items-center gap-2 text-green-400 text-sm">
    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
        <path fill-rule="evenodd" d="M5.293 9.707a1 1 0 010-1.414L9.586 4.414a1 1 0 111.414 1.414L7.414 9l3.586 3.586a1 1 0 01-1.414 1.414L9 10.414l-3.293 3.293a1 1 0 01-1.414-1.414L7.586 9 4 5.414a1 1 0 010-1.414z" clip-rule="evenodd"/>
    </svg>
    Secure & Encrypted
</div>
```

**Changes**: Add `<title>` and `aria-labelledby` to SVG elements:

```html
<div class="flex items-center gap-2 text-green-400 text-sm">
    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-labelledby="secure-icon-title">
        <title id="secure-icon-title">Secure connection indicator</title>
        <path fill-rule="evenodd" d="M5.293 9.707a1 1 0 010-1.414L9.586 4.414a1 1 0 111.414 1.414L7.414 9l3.586 3.586a1 1 0 01-1.414 1.414L9 10.414l-3.293 3.293a1 1 0 01-1.414-1.414L7.586 9 4 5.414a1 1 0 010-1.414z" clip-rule="evenodd"/>
    </svg>
    Secure & Encrypted
</div>
```

**For `pay.php` Success Checkmark**:

```html
<svg class="w-20 h-20 mx-auto text-green-500" fill="currentColor" viewBox="0 0 20 20" aria-labelledby="success-checkmark-title">
    <title id="success-checkmark-title">Payment successful</title>
    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
</svg>
```

**For Trust Badges** (`pay.php` footer):

```html
<div class="flex items-center justify-center gap-6 text-sm text-gray-600">
    <div class="flex items-center gap-2">
        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-labelledby="ssl-icon-title">
            <title id="ssl-icon-title">256-bit SSL encryption</title>
            <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/>
        </svg>
        <span>256-bit SSL</span>
    </div>
    <div class="w-1 h-1 bg-gray-400 rounded-full" aria-hidden="true"></div>
    <span>Powered by Stripe</span>
</div>
```

---

### Issue 1.3: Missing Visible Focus Indicators (Severity: HIGH)

**Files**: `index.php`, `pay.php`, `checkout.php`

**Problem**:
- Interactive elements remove default focus rings with `outline: none`
- No custom focus indicators provided
- Keyboard users can't see where they are on the page

**WCAG Criterion**: 2.4.7 Focus Visible

#### Solution

**Current Problematic Code**:
```css
input:focus {
    outline: none;
    ring: 2px;
    ring-color: #667eea;
}
```

**Better Approach** (Remove harmful CSS, use Tailwind focus utilities):

Update `index.php` style block:

```php
<style>
    body {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        min-height: 100vh;
    }
    .glass-effect {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
    }
    /* Remove the harmful input:focus rule */
    /* Focus indicators are now handled by Tailwind classes */
</style>
```

**Update Button Classes** in `index.php`:

```html
<button
    type="submit"
    class="w-full py-3 px-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-offset-2">
    Sign In
</button>
```

And for registration:

```html
<button type="submit" class="w-full py-3 px-4 bg-gradient-to-r from-green-600 to-green-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-green-400 focus:ring-offset-2">
    Get Paid Instantly
</button>
```

**Update Tab Buttons** in `index.php`:

```html
<button
    onclick="switchTab('login')"
    id="login-tab"
    class="flex-1 py-4 px-6 font-medium text-center transition-all focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-inset <?php echo $activeTab === 'login' ? 'text-gray-900 border-b-2 border-purple-600' : 'text-gray-500 hover:text-gray-700'; ?>">
    Sign In
</button>
```

---

### Issue 1.4: Error Messages Not Announced (Severity: HIGH)

**Files**: `index.php`, `pay.php`, `checkout.php`

**Problem**:
- Error containers lack `role="alert"` and `aria-live`
- Screen readers may not announce errors to users
- Errors don't scroll into view on long forms

**WCAG Criterion**: 4.1.3 Status Messages

#### Solution for All Pages

**Update Error Display with ARIA**:

```php
<?php if ($error): ?>
    <div class="mx-6 mt-6 p-4 bg-red-50 border border-red-200 rounded-lg" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="flex items-start gap-3">
            <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
            </svg>
            <p class="text-red-700 text-sm font-medium" id="error-message"><?php echo htmlspecialchars($error); ?></p>
        </div>
    </div>
    <script>
        // Announce to screen readers and scroll into view
        document.addEventListener('DOMContentLoaded', function() {
            const errorContainer = document.querySelector('[role="alert"]');
            if (errorContainer) {
                errorContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    </script>
<?php endif; ?>
```

**Similar pattern for `pay.php` Stripe errors**:

```html
<div id="stripe-errors" 
     class="text-red-600 text-sm mt-2 p-3 bg-red-50 rounded border border-red-200" 
     role="alert" 
     aria-live="polite" 
     aria-atomic="true"
     aria-hidden="true">
</div>

<script>
    cardElement.addEventListener('change', (event) => {
        const displayError = document.getElementById('stripe-errors');
        if (event.error) {
            displayError.textContent = event.error.message;
            displayError.setAttribute('aria-hidden', 'false');
            displayError.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } else {
            displayError.textContent = '';
            displayError.setAttribute('aria-hidden', 'true');
        }
    });
</script>
```

---

### Issue 1.5: Color Contrast Failures (Severity: HIGH)

**Files**: `index.php`, `pay.php`, `checkout.php`

**Problem**:
- White/light text on gradient backgrounds may fail WCAG AA (4.5:1 for normal text)
- Light gray text on white backgrounds borderline compliant
- Powered by Stripe text very low contrast

**WCAG Criterion**: 1.4.3 Contrast (Minimum)

#### Solution

**Test Current Contrast** using WebAIM Contrast Checker:
- White on `#667eea` (purple): ~3.8:1 (FAILS AA, needs 4.5:1)
- Light gray `#999` on white: ~5.6:1 (PASSES)

**Updates for `index.php`**:

Make hero text darker or larger:

```html
<!-- Logo & Header -->
<div class="text-center mb-8">
    <h1 class="text-4xl font-light text-white mb-2" style="text-shadow: 0 2px 4px rgba(0,0,0,0.3);">RetainerLink</h1>
    <p class="text-white" style="text-shadow: 0 1px 2px rgba(0,0,0,0.2); font-size: 1.125rem;">Start for free. Send your first retainer today.</p>
</div>
```

Or use better contrast text color:

```html
<p class="text-gray-100 font-medium">Start for free. Send your first retainer today.</p>
```

**For `pay.php` trust badges**, increase contrast:

```html
<div class="flex items-center justify-center gap-6 text-sm text-gray-800">
    <!-- Changed from text-gray-600 to text-gray-800 -->
    <div class="flex items-center gap-2">
        <svg class="w-4 h-4 text-gray-700" fill="currentColor" viewBox="0 0 20 20" aria-labelledby="ssl-icon-title">
            <title id="ssl-icon-title">256-bit SSL encryption</title>
            ...
        </svg>
        <span>256-bit SSL</span>
    </div>
</div>
```

**Verify with tools**:
- WebAIM Contrast Checker: https://webaim.org/resources/contrastchecker/
- Test before/after colors
- Aim for 4.5:1 for normal text, 3:1 for large text (18pt+)

---

## Priority 2: High-Impact Issues

### Issue 2.1: Signature Pad UX Problems

**File**: `pay.php`

**Problems**:
- No instruction text
- No visual feedback when focused
- "Clear Signature" button hard to find
- Uses `alert()` for validation (bad UX)
- Canvas may not resize correctly

#### Solution

**Update Signature Pad Section**:

```html
<!-- Signature Pad -->
<div>
    <label for="signature-pad" class="block text-sm font-semibold text-gray-900 mb-3">
        Your Signature
        <span class="text-red-600" aria-label="required">*</span>
    </label>
    <div class="bg-gray-50 border-2 border-gray-200 rounded-lg p-4 focus-within:border-green-500 focus-within:ring-2 focus-within:ring-green-200 transition-all">
        <p class="text-xs text-gray-500 mb-3">Click and drag below to sign. Use your mouse or touch device.</p>
        <canvas 
            id="signature-pad" 
            class="signature-pad w-full bg-white rounded border border-gray-200 cursor-crosshair"
            width="400"
            height="150"
            aria-label="Signature pad. Click and drag to sign the agreement.">
            <!-- Fallback for older browsers -->
            Your browser does not support the HTML5 canvas element. Please use a modern browser.
        </canvas>
        <button 
            type="button" 
            id="clear-sig-btn"
            onclick="clearSignature()" 
            class="text-sm text-blue-600 hover:text-blue-800 hover:underline mt-3 px-3 py-2 rounded focus:outline-none focus:ring-2 focus:ring-blue-400">
            Clear & Start Over
        </button>
    </div>
    <p id="signature-error" class="text-red-600 text-sm mt-2" role="alert" aria-live="polite" aria-hidden="true"></p>
</div>
```

**Update Form Submission JavaScript**:

```javascript
// Form submission
document.getElementById('payment-form').addEventListener('submit', async (e) => {
    e.preventDefault();

    const submitButton = document.getElementById('submit-button');
    const signatureData = document.getElementById('signature-data');
    const signatureError = document.getElementById('signature-error');

    if (signaturePad.isEmpty()) {
        signatureError.textContent = 'Please sign the agreement before submitting.';
        signatureError.setAttribute('aria-hidden', 'false');
        signatureError.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }

    signatureError.setAttribute('aria-hidden', 'true');
    signatureError.textContent = '';

    submitButton.disabled = true;
    submitButton.innerHTML = '<span class="inline-block animate-spin mr-2">⟳</span>Processing...';

    try {
        // Create payment token
        const { token } = await stripe.createToken(cardElement);

        if (token.error) {
            document.getElementById('stripe-errors').textContent = token.error.message;
            document.getElementById('stripe-errors').setAttribute('aria-hidden', 'false');
            document.getElementById('stripe-errors').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            submitButton.disabled = false;
            submitButton.innerHTML = 'Pay & Sign Agreement';
            return;
        }

        // Save signature data
        signatureData.value = signaturePad.toDataURL('image/png');

        // Create FormData
        const formData = new FormData(document.getElementById('payment-form'));
        formData.append('stripeToken', token.id);

        // Submit payment
        const response = await fetch('process_payment.php', {
            method: 'POST',
            body: formData
        });

        const text = await response.text();
        
        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            console.error('Failed to parse JSON response:', e);
            document.getElementById('stripe-errors').textContent = 'Server error: ' + text;
            document.getElementById('stripe-errors').setAttribute('aria-hidden', 'false');
            submitButton.disabled = false;
            submitButton.innerHTML = 'Pay & Sign Agreement';
            return;
        }

        if (data.success) {
            // Show success message
            const successMsg = document.createElement('div');
            successMsg.className = 'fixed top-4 right-4 bg-green-50 border border-green-200 rounded-lg p-4 shadow-lg';
            successMsg.setAttribute('role', 'status');
            successMsg.setAttribute('aria-live', 'polite');
            successMsg.innerHTML = '<div class="flex items-center gap-3"><svg class="w-5 h-5 text-green-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg><p class="text-green-700 font-medium">Processing payment...</p></div>';
            document.body.appendChild(successMsg);
            
            setTimeout(() => {
                window.location.href = 'pay.php?id=<?php echo $linkId; ?>';
            }, 1500);
        } else {
            document.getElementById('stripe-errors').textContent = data.error || 'Payment failed';
            document.getElementById('stripe-errors').setAttribute('aria-hidden', 'false');
            document.getElementById('stripe-errors').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            submitButton.disabled = false;
            submitButton.innerHTML = 'Pay & Sign Agreement';
        }
    } catch (error) {
        console.error('Error:', error);
        document.getElementById('stripe-errors').textContent = 'An error occurred. Please try again.';
        document.getElementById('stripe-errors').setAttribute('aria-hidden', 'false');
        submitButton.disabled = false;
        submitButton.innerHTML = 'Pay & Sign Agreement';
    }
});

// Improve canvas resizing
function resizeCanvas() {
    const ratio = Math.max(window.devicePixelRatio || 1, 1);
    const rect = canvas.getBoundingClientRect();
    canvas.width = rect.width * ratio;
    canvas.height = rect.height * ratio;
    canvas.getContext('2d').scale(ratio, ratio);
}

window.addEventListener('resize', resizeCanvas);
window.addEventListener('load', resizeCanvas);
```

---

### Issue 2.2: Tab Accessibility in `index.php`

**Problem**:
- Tabs use `onclick` instead of proper tab role
- No keyboard support (arrow keys)
- No `aria-selected` attribute

#### Solution

**Update Tab HTML**:

```html
<!-- Tab Headers -->
<div class="flex border-b border-gray-200" role="tablist">
    <button
        type="button"
        role="tab"
        aria-selected="<?php echo $activeTab === 'login' ? 'true' : 'false'; ?>"
        aria-controls="login-content"
        id="login-tab"
        onclick="switchTab('login')"
        class="flex-1 py-4 px-6 font-medium text-center transition-all focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-inset <?php echo $activeTab === 'login' ? 'text-gray-900 border-b-2 border-purple-600' : 'text-gray-500 hover:text-gray-700'; ?>">
        Sign In
    </button>
    <button
        type="button"
        role="tab"
        aria-selected="<?php echo $activeTab === 'register' ? 'true' : 'false'; ?>"
        aria-controls="register-content"
        id="register-tab"
        onclick="switchTab('register')"
        class="flex-1 py-4 px-6 font-medium text-center transition-all focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-inset <?php echo $activeTab === 'register' ? 'text-gray-900 border-b-2 border-purple-600' : 'text-gray-500 hover:text-gray-700'; ?>">
        Get Started
    </button>
</div>

<!-- Tab Content Panels -->
<div id="login-content" role="tabpanel" aria-labelledby="login-tab" class="p-8 <?php echo $activeTab === 'login' ? '' : 'hidden'; ?>">
    <!-- Form goes here -->
</div>

<div id="register-content" role="tabpanel" aria-labelledby="register-tab" class="p-8 <?php echo $activeTab === 'register' ? '' : 'hidden'; ?>">
    <!-- Form goes here -->
</div>
```

**Update Tab Switching JavaScript**:

```javascript
function switchTab(tab) {
    const loginContent = document.getElementById('login-content');
    const registerContent = document.getElementById('register-content');
    const loginTab = document.getElementById('login-tab');
    const registerTab = document.getElementById('register-tab');

    if (tab === 'login') {
        loginContent.classList.remove('hidden');
        registerContent.classList.add('hidden');
        loginTab.setAttribute('aria-selected', 'true');
        registerTab.setAttribute('aria-selected', 'false');
        loginTab.classList.remove('text-gray-500', 'hover:text-gray-700');
        loginTab.classList.add('text-gray-900', 'border-b-2', 'border-purple-600');
        registerTab.classList.remove('text-gray-900', 'border-b-2', 'border-purple-600');
        registerTab.classList.add('text-gray-500', 'hover:text-gray-700');
        loginTab.focus();
    } else {
        registerContent.classList.remove('hidden');
        loginContent.classList.add('hidden');
        registerTab.setAttribute('aria-selected', 'true');
        loginTab.setAttribute('aria-selected', 'false');
        registerTab.classList.remove('text-gray-500', 'hover:text-gray-700');
        registerTab.classList.add('text-gray-900', 'border-b-2', 'border-purple-600');
        loginTab.classList.remove('text-gray-900', 'border-b-2', 'border-purple-600');
        loginTab.classList.add('text-gray-500', 'hover:text-gray-700');
        registerTab.focus();
    }
}

// Add keyboard navigation support
document.querySelectorAll('[role="tab"]').forEach(tab => {
    tab.addEventListener('keydown', (e) => {
        let targetTab = null;
        if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
            targetTab = tab.nextElementSibling;
            if (!targetTab) {
                targetTab = tab.parentElement.firstElementChild;
            }
        } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
            targetTab = tab.previousElementSibling;
            if (!targetTab) {
                targetTab = tab.parentElement.lastElementChild;
            }
        } else if (e.key === 'Home') {
            targetTab = tab.parentElement.firstElementChild;
        } else if (e.key === 'End') {
            targetTab = tab.parentElement.lastElementChild;
        }
        
        if (targetTab) {
            e.preventDefault();
            const tabName = targetTab.id === 'login-tab' ? 'login' : 'register';
            switchTab(tabName);
        }
    });
});
```

---

### Issue 2.3: Skip Links for Keyboard Navigation

**Files**: All public pages

**Problem**:
- Users on keyboard must tab through header before reaching main content
- No escape hatch for screen readers

#### Solution

Add skip link to top of every public page:

```html
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- ... meta tags ... -->
</head>
<body>
    <!-- Skip to main content link (hidden, visible on focus) -->
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:px-4 focus:py-2 focus:bg-purple-600 focus:text-white focus:rounded focus:font-medium">
        Skip to main content
    </a>

    <!-- Header / Navigation -->
    <header class="...">
        <!-- ... header content ... -->
    </header>

    <!-- Main Content -->
    <main id="main-content" class="min-h-screen ...">
        <!-- Page content here -->
    </main>

    <!-- Footer -->
    <footer class="...">
        <!-- ... footer ... -->
    </footer>
</body>
</html>
```

Add to Tailwind CSS config if `sr-only` classes not available:

```css
.sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0,0,0,0);
    white-space: nowrap;
    border-width: 0;
}

.focus\:not-sr-only:focus {
    position: static;
    width: auto;
    height: auto;
    padding: inherit;
    margin: inherit;
    overflow: visible;
    clip: auto;
    white-space: normal;
}
```

---

### Issue 2.4: Mobile Responsiveness for Payment Form

**File**: `pay.php`

**Problem**:
- 2-column layout (PDF + form) problematic on small screens
- Signature pad height too small for touch
- Terms checkbox label may wrap awkwardly

#### Solution

Update responsive layout:

```html
<div class="min-h-screen bg-slate-900 py-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
            <!-- Left: PDF Preview (Hidden on mobile for smaller file size) -->
            <div class="hidden lg:block lg:col-span-3">
                <div class="professional-card rounded-2xl overflow-hidden h-full min-h-96 flex items-center justify-center bg-gray-50">
                    <?php if ($retainer['unsigned_pdf_path'] && file_exists($retainer['unsigned_pdf_path'])): ?>
                        <iframe
                            title="Retainer agreement preview"
                            src="<?php echo htmlspecialchars('/storage/pdfs/unsigned/' . basename($retainer['unsigned_pdf_path'])); ?>"
                            class="w-full h-full"
                            style="min-height: 600px;"></iframe>
                    <?php else: ?>
                        <div class="text-center text-gray-500">
                            <svg class="w-16 h-16 mx-auto mb-4 opacity-50" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path d="M4 4a2 2 0 012-2h6a1 1 0 00-1-1v1a2 2 0 00-2 2v12a2 2 0 002 2h6v1a1 1 0 001 1h-6a2 2 0 01-2-2V4z"/>
                            </svg>
                            <p class="font-medium">PDF Document</p>
                            <p class="text-sm">Standard retainer agreement template</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right: Action Panel (Full width on mobile) -->
            <div class="lg:col-span-2">
                <div class="professional-card rounded-2xl p-6 sm:p-8 sticky top-8">
                    <!-- ... form content ... -->
                </div>
            </div>
        </div>
    </div>
</div>
```

Increase signature pad height on mobile:

```html
<canvas 
    id="signature-pad" 
    class="signature-pad w-full bg-white rounded border border-gray-200 cursor-crosshair"
    width="400"
    height="180"
    style="min-height: 200px;"
    aria-label="Signature pad. Click and drag to sign the agreement.">
</canvas>
```

---

### Issue 2.5: Loading States & Feedback

**Files**: `pay.php`, `checkout.php`

**Problem**:
- Button text changes but no visual spinner
- Users uncertain if processing
- No progress feedback

#### Solution

Update button submission:

```html
<!-- Submit Button with Loading State -->
<button
    type="submit"
    id="submit-button"
    class="w-full py-4 px-6 bg-gradient-to-r from-green-600 to-green-700 text-white font-bold text-lg rounded-lg hover:shadow-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-green-400 focus:ring-offset-2">
    <span id="button-text">Pay & Sign Agreement</span>
    <span id="button-spinner" class="hidden inline-block animate-spin ml-2">⟳</span>
</button>
```

Update JavaScript:

```javascript
submitButton.disabled = true;
const buttonText = document.getElementById('button-text');
const buttonSpinner = document.getElementById('button-spinner');
buttonText.textContent = 'Processing payment';
buttonSpinner.classList.remove('hidden');

// ... after response ...

submitButton.disabled = false;
buttonText.textContent = 'Pay & Sign Agreement';
buttonSpinner.classList.add('hidden');
```

---

## Priority 3: Enhancement Issues

### Issue 3.1: Copy Transaction ID Button

**File**: `pay.php` (success state)

**Solution**:

```html
<div class="bg-gray-50 rounded-lg p-6 text-left mb-8">
    <p class="text-sm text-gray-600 mb-2">Transaction ID</p>
    <div class="flex items-center gap-3">
        <p class="font-mono text-gray-900 flex-1"><?php echo htmlspecialchars($retainer['stripe_transaction_id']); ?></p>
        <button 
            type="button"
            id="copy-txn-btn"
            class="px-3 py-2 bg-blue-100 text-blue-700 rounded hover:bg-blue-200 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-blue-400"
            aria-label="Copy transaction ID to clipboard">
            Copy
        </button>
    </div>
</div>

<script>
    document.getElementById('copy-txn-btn').addEventListener('click', function() {
        const txnId = '<?php echo htmlspecialchars($retainer['stripe_transaction_id']); ?>';
        navigator.clipboard.writeText(txnId).then(() => {
            const btn = this;
            const originalText = btn.textContent;
            btn.textContent = 'Copied!';
            btn.disabled = true;
            setTimeout(() => {
                btn.textContent = originalText;
                btn.disabled = false;
            }, 2000);
        });
    });
</script>
```

---

### Issue 3.2: Improved Fee Explanation

**File**: `pay.php`

**Current**:
```html
<p class="text-xs text-gray-500 mt-2 italic">Stripe processes 2.9% + $0.30 per transaction</p>
```

**Enhanced**:

```html
<div class="text-xs text-gray-600 mt-3 p-3 bg-blue-50 rounded border border-blue-200">
    <details>
        <summary class="cursor-pointer font-medium text-blue-900 hover:underline">Why is there a Stripe fee?</summary>
        <p class="mt-2 text-gray-700">Stripe charges 2.9% + $0.30 per transaction for payment processing. This fee is transparent and added to your card charge—your expert receives 100% of the retainer amount after platform fees.</p>
    </details>
</div>
```

---

### Issue 3.3: Screen Reader Announcements for Async Operations

**Files**: `pay.php`, `checkout.php`

**Solution**: Add live region for status updates:

```html
<!-- Hidden live region for status announcements -->
<div id="status-announcements" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>

<script>
    const announceStatus = (message) => {
        const region = document.getElementById('status-announcements');
        region.textContent = message;
    };

    // Use in payment submission:
    announceStatus('Starting payment processing');
    // ... after response ...
    announceStatus('Payment successful, redirecting');
</script>
```

---

### Issue 3.4: Improved Placeholder Strategy

**Files**: `index.php`, `pay.php`, `checkout.php`

**Problem**: Placeholders disappear on focus, creating confusion

**Solution**: Use labels + assistive text instead of relying on placeholders:

```html
<!-- Before -->
<input placeholder="you@example.com">

<!-- After -->
<label for="email">Email Address</label>
<input id="email" type="email" placeholder="example@yourcompany.com" aria-describedby="email-help">
<p id="email-help" class="text-xs text-gray-500">We'll send payment updates here</p>
```

---

### Issue 3.5: High Contrast Mode Support

**Files**: All public pages

**Solution**: Add media query for high contrast preference:

```css
@media (prefers-contrast: more) {
    .glass-effect {
        background: white;
        border: 2px solid black;
    }
    
    button {
        border: 2px solid currentColor;
    }
    
    input, textarea {
        border-width: 2px;
    }
}

@media (prefers-color-scheme: dark) {
    .glass-effect {
        background: #1a1a1a;
        color: white;
    }
}
```

---

## Testing Checklist

### Automated Testing
- [ ] Run WAVE Web Accessibility Evaluation Tool on all pages
- [ ] Check color contrast with WebAIM Contrast Checker
- [ ] Use Axe DevTools Chrome extension
- [ ] Validate HTML with W3C Validator
- [ ] Test with Lighthouse accessibility audit

### Manual Testing - Keyboard Navigation
- [ ] Tab through all interactive elements (Login → Register → Submit)
- [ ] Verify focus order is logical
- [ ] Test arrow keys on tab elements (index.php)
- [ ] Verify all buttons/links accessible via Enter/Space
- [ ] Tab to end of form without using mouse

### Manual Testing - Screen Readers
Test with NVDA (Windows, free) or JAWS:
- [ ] Announce form labels correctly
- [ ] Read error messages aloud
- [ ] Understand button purposes
- [ ] Navigate tab structure
- [ ] Announce signature pad instructions

### Manual Testing - Mobile
- [ ] Test on iPhone 12 (375px wide)
- [ ] Test on Android phone
- [ ] Verify touch targets ≥44x44px
- [ ] Test signature pad on touch device
- [ ] Verify PDF scales appropriately

### Manual Testing - Visual
- [ ] Check contrast with Windows High Contrast mode enabled
- [ ] Verify focus indicators visible
- [ ] Test zoom to 200% (page functional)
- [ ] Verify icons have text equivalents
- [ ] Check placeholder text not relying on

---

## Implementation Timeline

### Phase 1: Critical Issues (2-3 days)
1. Add ARIA labels to form inputs
2. Add SVG titles and alt text
3. Fix focus indicators
4. Make error messages announced
5. Test color contrast

### Phase 2: High-Impact Issues (2-3 days)
6. Improve signature pad UX
7. Fix tab accessibility
8. Add skip links
9. Improve mobile responsiveness
10. Add loading states

### Phase 3: Enhancements (1-2 days)
11. Add copy transaction ID button
12. Improve fee explanation
13. Add live region announcements
14. Review placeholder strategy
15. Add high contrast mode support

### Phase 4: Testing & QA (2-3 days)
- Automated accessibility testing
- Manual keyboard/screen reader testing
- Mobile device testing
- Cross-browser testing
- Bug fixes and refinements

**Total Estimated Time**: 8-12 hours of development

---

## Success Criteria

✅ **Accessibility**:
- WCAG 2.1 Level AA compliant (≥4.5:1 contrast, proper ARIA, keyboard accessible)
- Zero automated accessibility errors (WAVE, Axe)
- Functional with keyboard only
- Usable with screen readers (NVDA tested)

✅ **Usability**:
- Signature pad intuitive and discoverable
- Error messages clear and actionable
- Forms work on mobile devices
- Loading states provide feedback
- Success confirmations clear

✅ **Performance**:
- Pages load <3 seconds
- No layout shifts (CLS <0.1)
- Touch targets ≥44x44px

---

## References

- **WCAG 2.1 Guidelines**: https://www.w3.org/WAI/WCAG21/quickref/
- **ARIA Authoring Practices**: https://www.w3.org/WAI/ARIA/apg/
- **WebAIM Articles**: https://webaim.org/articles/
- **Tailwind CSS Accessibility**: https://tailwindcss.com/docs/accessibility
- **MDN Accessibility**: https://developer.mozilla.org/en-US/docs/Web/Accessibility

---

**Questions?** Contact the development team or refer to WCAG 2.1 specification for clarification.
