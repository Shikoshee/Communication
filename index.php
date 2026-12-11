<?php
/**
 * Login Page - Communication System
 * Uses database authentication
 */

require_once 'includes/config.php';
require_once 'includes/auth.php';

// If already logged in, redirect to dashboard
if (Auth::isAuthenticated()) {
    header('Location: dashboard.php');
    exit();
}

$error_message = '';
$success_message = '';

if (isset($_GET['timeout']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $success_message = 'You were signed out after a period of inactivity. Sign in with your password to continue.';
}

// "Use a different account" while waiting for the code.
if (isset($_GET['cancel'])) {
    unset($_SESSION['two_factor_pending']);
    header('Location: index.php');
    exit();
}

$afterLogin = static function (array $result): void {
    if (!empty($result['must_change_password'])) {
        header('Location: change-password.php');
        exit();
    }

    if (!empty($result['must_setup_two_factor'])) {
        header('Location: two-factor.php');
        exit();
    }

    header('Location: dashboard.php');
    exit();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['step'] ?? '') === 'two_factor') {
        // Second step: the authenticator code.
        $result = Auth::verifyTwoFactor(
            (string) ($_POST['code'] ?? ''),
            !empty($_POST['remember_device'])
        );

        if ($result['success']) {
            $afterLogin($result);
        }

        $error_message = $result['message'];
    } else {
        $username = isset($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';

        if (!empty($username) && !empty($password)) {
            $result = Auth::login($username, $password);

            if ($result['success'] && empty($result['two_factor_required'])) {
                $afterLogin($result);
            }

            if (!$result['success']) {
                $error_message = $result['message'];
            }
        } else {
            $error_message = "Please enter both username and password";
        }
    }
}

$askForCode = Auth::twoFactorPending();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>NexusFlow System | Login</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/login.css">

    <!-- Font Awesome -->
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            padding: 12px 20px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #dc3545;
        }

        .success-message {
            background-color: #d4edda;
            color: #155724;
            padding: 12px 20px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #28a745;
        }

        .demo-credentials {
            background-color: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 5px;
            padding: 15px;
            margin-top: 20px;
            font-size: 13px;
        }

        .demo-credentials h4 {
            margin-top: 0;
            color: #004085;
        }

        .demo-credentials p {
            margin: 5px 0;
            color: #0c5460;
        }

        .demo-credentials code {
            background-color: #fff;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: 'Courier New', monospace;
        }
    </style>

</head>

<body>

    <div class="login-container">

        <div class="login-box">

            <div class="login-brand">

    <i class="fa-solid fa-comments"></i>

    <h1>NexusFlow System</h1>

    <p>
        Document & Department Communication Platform
    </p>

    <div class="login-features">

        <div>
            <i class="fa-solid fa-folder"></i>
            Document Management
        </div>

        <div>
            <i class="fa-solid fa-check"></i>
            Approval Workflows
        </div>

        <div>
            <i class="fa-solid fa-share-nodes"></i>
            Secure Collaboration
        </div>

        <div>
            <i class="fa-solid fa-chart-line"></i>
            Reporting & Analytics
        </div>

    </div>

</div>

<div class="login-form">

    <h2>Welcome Back</h2>

    <p class="subtitle">
        Sign in to continue.
    </p>


            <!-- Error Message -->
            <?php if (!empty($error_message)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <!-- Success Message -->
            <?php if (!empty($success_message)): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <?php if ($askForCode): ?>

            <!-- Two-step verification -->
            <form method="POST" action="index.php" id="twoFactorForm" autocomplete="off">
                <input type="hidden" name="step" value="two_factor">

                <div class="two-factor-intro">
                    <i class="fa-solid fa-shield-halved"></i>
                    <div>
                        <strong>Two-step verification</strong>
                        <p>Open your authenticator app and enter the 6-digit code for <em>Communication System</em>.</p>
                    </div>
                </div>

                <div class="input-group">
                    <label for="code">Verification code</label>
                    <div class="input-field">
                        <i class="fa fa-key"></i>
                        <input
                            type="text"
                            id="code"
                            name="code"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="9"
                            placeholder="123456"
                            required
                            autofocus>
                    </div>
                    <small class="two-factor-help">No phone? Enter one of your recovery codes (XXXX-XXXX) instead.</small>
                </div>

                <?php $rememberDays = TrustedDevices::days(); ?>
                <?php if ($rememberDays > 0): ?>
                <label class="two-factor-remember">
                    <input type="checkbox" name="remember_device" value="1">
                    <span>
                        Don't ask for a code on this computer for <?= (int) $rememberDays ?> days
                        <small>
                            <?= TrustedDevices::scope() === 'computer' ? 'Applies to every browser on this computer.' : 'Applies to this browser.' ?>
                            Only tick this on your own computer, not a shared one.
                        </small>
                    </span>
                </label>
                <?php endif; ?>

                <button type="submit" class="login-btn">
                    <i class="fa-solid fa-check"></i>
                    <span>Verify</span>
                </button>

                <p class="two-factor-cancel"><a href="index.php?cancel=1">Use a different account</a></p>
            </form>

            <style>
                .two-factor-intro{display:flex;gap:12px;align-items:flex-start;margin-bottom:18px;padding:12px 14px;border-radius:8px;background:rgba(37,99,235,.08)}
                .two-factor-intro i{font-size:24px;color:#2563eb;margin-top:2px}
                .two-factor-intro p{margin:4px 0 0;font-size:13px;opacity:.85}
                .two-factor-help{display:block;margin-top:6px;font-size:12px;opacity:.75}
                .two-factor-cancel{text-align:center;margin-top:14px;font-size:13px}
                #code{letter-spacing:4px;font-size:18px}
                .two-factor-remember{display:flex;gap:10px;align-items:flex-start;margin:4px 0 16px;font-size:13px;cursor:pointer}
                .two-factor-remember input{margin-top:3px;width:16px;height:16px}
                .two-factor-remember small{display:block;opacity:.7;font-size:12px;margin-top:2px}
            </style>

            <?php else: ?>

            <!-- Login Form -->
            <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="loginForm">

                <div class="input-group">
                    <label>Username</label>
                    <div class="input-field">
                        <i class="fa fa-user"></i>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Enter Username"
                            value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                            required
                            autocomplete="username">
                    </div>

                </div>

                <div class="input-group">
                    <label>Password</label>
                    <div class="input-field">
                        <i class="fa fa-lock"></i>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter Password"
                            required
                            autocomplete="current-password">
                        <i
                            class="fa-solid fa-eye toggle-password"
                            id="togglePassword"></i>
                    </div>
                </div>

                <button type="submit" class="login-btn">

    <i class="fa-solid fa-right-to-bracket"></i>

    <span>Sign In</span>

</button>

            </form>

            <?php endif; ?>

          

    <!-- JavaScript for password toggle -->
    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordField = document.getElementById('password');

        if (togglePassword && passwordField) togglePassword.addEventListener('click', function() {
            const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordField.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });

        // Form validation
        const loginForm = document.getElementById('loginForm');

        if (loginForm) loginForm.addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;

            if (!username || !password) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Missing Fields',
                    text: 'Please enter both username and password'
                });
            }
        });
    </script>

</body>

</html>