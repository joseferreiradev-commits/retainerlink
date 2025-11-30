<?php
/**
 * RetainerLink - Login & Registration Page
 * Apple-like simple design with Tailwind CSS
 */

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/utils.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF token validation
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please try again.';
    } elseif (isset($_POST['login'])) {
        // Login process
        $email = sanitizeInput($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($email) || empty($password)) {
            $error = 'Email and password are required.';
            $activeTab = 'login';
        } elseif (login($pdo, $email, $password)) {
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid email or password.';
            $activeTab = 'login';
        }
    } elseif (isset($_POST['register'])) {
        // Registration process
        $email = sanitizeInput($_POST['reg_email'] ?? '');
        $password = $_POST['reg_password'] ?? '';
        $passwordConfirm = $_POST['reg_password_confirm'] ?? '';
        $name = sanitizeInput($_POST['name'] ?? '');
        $company = sanitizeInput($_POST['company'] ?? '');
        
        if (empty($email) || empty($password) || empty($name)) {
            $error = 'Email, password, and name are required.';
            $activeTab = 'register';
        } elseif (!isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
            $activeTab = 'register';
        } elseif ($password !== $passwordConfirm) {
            $error = 'Passwords do not match.';
            $activeTab = 'register';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long.';
            $activeTab = 'register';
        } else {
            $result = register($pdo, $email, $password, $name, $company);
            if ($result['success']) {
                $_SESSION['user_id'] = $result['user_id'];
                $_SESSION['user_role'] = 'lnc';
                header('Location: dashboard.php');
                exit;
            } else {
                $error = $result['error'];
                $activeTab = 'register';
            }
        }
    }
}

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RetainerLink - Sign In</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
        }
        input:focus {
            outline: none;
            ring: 2px;
            ring-color: #667eea;
        }
    </style>
</head>
<body class="flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <h1 class="text-4xl font-light text-white mb-2">RetainerLink</h1>
            <p class="text-white text-opacity-80">Start for free. Send your first retainer today.</p>
        </div>

        <!-- Main Card -->
        <div class="glass-effect rounded-2xl shadow-2xl overflow-hidden">
            <!-- Tab Headers -->
            <div class="flex border-b border-gray-200" role="tablist">
                <button
                    type="button"
                    role="tab"
                    aria-selected="<?php echo $activeTab === 'login' ? 'true' : 'false'; ?>"
                    aria-controls="login-content"
                    onclick="switchTab('login')"
                    id="login-tab"
                    class="flex-1 py-4 px-6 font-medium text-center transition-all focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-inset <?php echo $activeTab === 'login' ? 'text-gray-900 border-b-2 border-purple-600' : 'text-gray-500 hover:text-gray-700'; ?>">
                    Sign In
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="<?php echo $activeTab === 'register' ? 'true' : 'false'; ?>"
                    aria-controls="register-content"
                    onclick="switchTab('register')"
                    id="register-tab"
                    class="flex-1 py-4 px-6 font-medium text-center transition-all focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-inset <?php echo $activeTab === 'register' ? 'text-gray-900 border-b-2 border-purple-600' : 'text-gray-500 hover:text-gray-700'; ?>">
                    Get Started
                </button>
            </div>

            <!-- Error Message -->
            <?php if ($error): ?>
                <div class="mx-6 mt-6 p-4 bg-red-50 border border-red-200 rounded-lg" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
                        <p class="text-red-700 text-sm font-medium"><?php echo htmlspecialchars($error); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Success Message -->
            <?php if ($success): ?>
                <div class="mx-6 mt-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                    <p class="text-green-700 text-sm font-medium"><?php echo htmlspecialchars($success); ?></p>
                </div>
            <?php endif; ?>

            <!-- Login Tab -->
            <div id="login-content" role="tabpanel" aria-labelledby="login-tab" class="p-8 <?php echo $activeTab === 'login' ? '' : 'hidden'; ?>">
                <form method="POST" class="space-y-5" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="login" value="1">

                    <div>
                        <label for="login-email" class="block text-sm font-medium text-gray-700 mb-2">Email Address <span class="text-red-600" aria-label="required">*</span></label>
                        <input
                            type="email"
                            id="login-email"
                            name="email"
                            required
                            placeholder="you@example.com"
                            aria-describedby="login-email-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="login-email-help" class="text-xs text-gray-500 mt-1">Enter a valid email address</p>
                    </div>

                    <div>
                        <label for="login-password" class="block text-sm font-medium text-gray-700 mb-2">Password <span class="text-red-600" aria-label="required">*</span></label>
                        <input
                            type="password"
                            id="login-password"
                            name="password"
                            required
                            placeholder="••••••••"
                            aria-describedby="login-password-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="login-password-help" class="text-xs text-gray-500 mt-1">Your account password</p>
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 px-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-purple-400 focus:ring-offset-2"
                        style="text-shadow: 0 1px 2px rgba(0,0,0,0.2);">
                        Sign In
                    </button>

                    <div class="text-center pt-4 border-t border-gray-200">
                        <a href="password-reset-request.php" class="text-sm text-purple-600 hover:text-purple-700 font-medium">
                            Forgot Password?
                        </a>
                    </div>
                </form>
            </div>

            <!-- Register Tab -->
            <div id="register-content" role="tabpanel" aria-labelledby="register-tab" class="p-8 <?php echo $activeTab === 'register' ? '' : 'hidden'; ?>">
                <form method="POST" class="space-y-4" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="register" value="1">

                    <div>
                        <label for="reg-name" class="block text-sm font-medium text-gray-700 mb-2">Full Name <span class="text-red-600" aria-label="required">*</span></label>
                        <input
                            type="text"
                            id="reg-name"
                            name="name"
                            required
                            placeholder="John Doe"
                            aria-describedby="reg-name-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="reg-name-help" class="text-xs text-gray-500 mt-1">Your full legal name</p>
                    </div>

                    <div>
                        <label for="reg-company" class="block text-sm font-medium text-gray-700 mb-2">Company Name</label>
                        <input
                            type="text"
                            id="reg-company"
                            name="company"
                            placeholder="Your Consulting Firm"
                            aria-describedby="reg-company-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="reg-company-help" class="text-xs text-gray-500 mt-1">Optional - your business name</p>
                    </div>

                    <div>
                        <label for="reg-email" class="block text-sm font-medium text-gray-700 mb-2">Email Address <span class="text-red-600" aria-label="required">*</span></label>
                        <input
                            type="email"
                            id="reg-email"
                            name="reg_email"
                            required
                            placeholder="you@example.com"
                            aria-describedby="reg-email-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="reg-email-help" class="text-xs text-gray-500 mt-1">We'll use this to send payment updates</p>
                    </div>

                    <div>
                        <label for="reg-password" class="block text-sm font-medium text-gray-700 mb-2">Password <span class="text-red-600" aria-label="required">*</span></label>
                        <input
                            type="password"
                            id="reg-password"
                            name="reg_password"
                            required
                            placeholder="At least 8 characters"
                            aria-describedby="reg-password-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="reg-password-help" class="text-xs text-gray-500 mt-1">Minimum 8 characters, mix of letters and numbers recommended</p>
                    </div>

                    <div>
                        <label for="reg-password-confirm" class="block text-sm font-medium text-gray-700 mb-2">Confirm Password <span class="text-red-600" aria-label="required">*</span></label>
                        <input
                            type="password"
                            id="reg-password-confirm"
                            name="reg_password_confirm"
                            required
                            placeholder="Confirm your password"
                            aria-describedby="reg-password-confirm-help"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 placeholder-gray-400 transition-all focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-200">
                        <p id="reg-password-confirm-help" class="text-xs text-gray-500 mt-1">Must match password above</p>
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 px-4 bg-gradient-to-r from-green-600 to-green-700 text-white font-medium rounded-lg hover:shadow-lg transition-all text-lg focus:outline-none focus:ring-2 focus:ring-green-400 focus:ring-offset-2" style="text-shadow: 0 1px 2px rgba(0,0,0,0.2);">
                        Get Paid Instantly
                    </button>
                </form>
            </div>
        </div>

        <!-- Footer -->
        <p class="text-center text-white text-opacity-70 mt-8 text-sm">
            RetainerLink © 2024 - Simplifying retainer agreements
        </p>
    </div>

    <script>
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

        // Keyboard navigation for tabs (arrow keys)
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
                
                if (targetTab && targetTab.hasAttribute('role') && targetTab.getAttribute('role') === 'tab') {
                    e.preventDefault();
                    const tabName = targetTab.id === 'login-tab' ? 'login' : 'register';
                    switchTab(tabName);
                }
            });
        });
    </script>
</body>
</html>
