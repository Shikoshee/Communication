<?php

require_once 'includes/config.php';
require_once 'includes/auth.php';

Auth::protect();

$user = Auth::getCurrentUser();

$expired = !empty($_SESSION['password_expired']);
$temporary = !empty($_SESSION['must_change_password']);
$expiryDays = SystemSettings::passwordExpiryDays();
$daysLeft = Auth::passwordDaysLeft();

include "includes/header.php";
include "includes/sidebar.php";
include "includes/navbar.php";

?>

<link rel="stylesheet" href="assets/css/change-password.css">

<div class="page-header">
    <h1>Change Password</h1>
    <p>Update your account password.</p>
</div>

<div class="password-container">

    <?php if ($expired): ?>
        <div class="password-notice danger">
            <i class="fa fa-clock"></i>
            Your password is more than <?= (int) $expiryDays ?> days old and has expired. Choose a new password to continue.
        </div>
    <?php elseif ($temporary): ?>
        <div class="password-notice">
            <i class="fa fa-key"></i>
            You signed in with a temporary password. Choose your own password to continue.
        </div>
    <?php elseif ($daysLeft !== null): ?>
        <div class="password-notice info">
            <i class="fa fa-circle-info"></i>
            Passwords must be changed every <?= (int) $expiryDays ?> days. Yours expires in
            <?= (int) $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?>.
        </div>
    <?php endif; ?>

    <form id="changePasswordForm" autocomplete="off">

        <div class="form-group">
            <label for="currentPassword">Current Password</label>
            <input type="password" id="currentPassword" autocomplete="current-password" required>
        </div>

        <div class="form-group">
            <label for="newPassword">New Password</label>
            <input type="password" id="newPassword" autocomplete="new-password" required>
            <small class="password-rules"><?= htmlspecialchars(SystemSettings::passwordRules()) ?> It must differ from your current password.</small>
        </div>

        <div class="form-group">
            <label for="confirmPassword">Confirm New Password</label>
            <input type="password" id="confirmPassword" autocomplete="new-password" required>
        </div>

        <button type="submit">
            <i class="fa fa-key"></i>
            Change Password
        </button>

    </form>

</div>

<style>
.password-notice{display:flex;gap:10px;align-items:flex-start;margin-bottom:18px;padding:12px 14px;border-radius:8px;background:rgba(245,158,11,.14);border:1px solid rgba(245,158,11,.35);font-size:14px}
.password-notice.danger{background:rgba(220,38,38,.1);border-color:rgba(220,38,38,.35)}
.password-notice.info{background:rgba(37,99,235,.08);border-color:rgba(37,99,235,.25)}
.password-notice i{margin-top:3px}
.password-rules{display:block;margin-top:6px;font-size:12px;opacity:.75}
</style>

<script src="assets/js/change-password.js?v=2"></script>

<?php include "includes/footer.php"; ?>
