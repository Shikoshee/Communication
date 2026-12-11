<?php
/*
|--------------------------------------------------------------------------
| Settings
|--------------------------------------------------------------------------
|
| Administrators: the settings the system enforces (security, documents,
| notifications), backups and the audit log. Everyone: their own account
| security (password, two-step verification).
|
*/

require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/SystemSettings.php';

Auth::protect();

$user = Auth::getCurrentUser();
$isAdmin = securityIsAdminRole($user['role'] ?? '');

$settings = SystemSettings::all();
$twoFactorOn = TwoFactor::isEnabled((int) $user['id']);
$passwordDaysLeft = Auth::passwordDaysLeft();
$e = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

include "includes/header.php";
include "includes/sidebar.php";
include "includes/navbar.php";

$pageTitle = "Settings";
$breadcrumb = "Dashboard / Settings";

include "includes/page-header.php";
?>

<link rel="stylesheet" href="assets/css/settings.css">

<div class="settings-container">

    <!-- LEFT MENU -->
    <div class="settings-menu">

        <button class="tab-btn <?= $isAdmin ? '' : 'active' ?>" data-tab="account">
            <i class="fa fa-user-shield"></i>
            My Account
        </button>

        <?php if ($isAdmin): ?>
            <button class="tab-btn active" data-tab="security">
                <i class="fa fa-shield-alt"></i>
                Security
            </button>

            <button class="tab-btn" data-tab="documents-settings">
                <i class="fa fa-file-shield"></i>
                Documents
            </button>

            <button class="tab-btn" data-tab="notifications">
                <i class="fa fa-bell"></i>
                Notifications
            </button>

            <button class="tab-btn" data-tab="backup">
                <i class="fa fa-database"></i>
                Backup
            </button>

            <button class="tab-btn" data-tab="signins">
                <i class="fa fa-right-to-bracket"></i>
                Sign-ins
            </button>

            <button class="tab-btn" data-tab="logs">
                <i class="fa fa-history"></i>
                Audit Logs
            </button>
        <?php endif; ?>

    </div>

    <!-- CONTENT -->
    <div class="settings-content">

        <!-- MY ACCOUNT -->
        <div class="tab-content <?= $isAdmin ? '' : 'active' ?>" id="account">
            <div class="settings-section">
                <h2>My Account Security</h2>
                <p class="section-description">Your password and two-step verification.</p>

                <h3 class="sys-subtitle" style="margin-top:0">Appearance</h3>
                <p class="section-description">Choose how the system looks for you. It changes straight away and is remembered on every computer you use.</p>

                <div class="theme-choices" role="group" aria-label="Theme">
                    <button type="button" class="theme-choice" data-theme-option="light">
                        <i class="fa fa-circle-check"></i>
                        <div class="theme-preview light"><span></span><span></span></div>
                        <strong><i class="fa fa-sun"></i> Light</strong>
                        <small>Bright background</small>
                    </button>
                    <button type="button" class="theme-choice" data-theme-option="dark">
                        <i class="fa fa-circle-check"></i>
                        <div class="theme-preview dark"><span></span><span></span></div>
                        <strong><i class="fa fa-moon"></i> Dark</strong>
                        <small>Easier on the eyes in low light</small>
                    </button>
                    <button type="button" class="theme-choice" data-theme-option="system">
                        <i class="fa fa-circle-check"></i>
                        <div class="theme-preview system"><span></span><span></span></div>
                        <strong><i class="fa fa-desktop"></i> Same as my computer</strong>
                        <small>Follows Windows / phone setting</small>
                    </button>
                </div>

                <h3 class="sys-subtitle">Security</h3>

                <div class="sys-cards">
                    <div class="sys-card">
                        <div>
                            <h4><i class="fa fa-key"></i> Password</h4>
                            <p>
                                <?php if ($passwordDaysLeft !== null): ?>
                                    Expires in <?= (int) $passwordDaysLeft ?> day<?= $passwordDaysLeft === 1 ? '' : 's' ?>
                                    (passwords are changed every <?= (int) $settings['password_expiry_days'] ?> days).
                                <?php else: ?>
                                    Your password does not expire.
                                <?php endif; ?>
                            </p>
                        </div>
                        <a class="sys-link" href="change-password.php">Change password</a>
                    </div>

                    <div class="sys-card">
                        <div>
                            <h4><i class="fa fa-shield-halved"></i> Two-step verification</h4>
                            <p><?= $twoFactorOn ? 'On: a code from your authenticator app is asked at sign-in.' : 'Off.' ?>
                               <?= TwoFactor::isRequiredFor((string) $user['role']) ? ' Required for your account.' : '' ?></p>
                        </div>
                        <a class="sys-link" href="two-factor.php"><?= $twoFactorOn ? 'Manage' : 'Set up' ?></a>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($isAdmin): ?>

        <!-- SECURITY -->
        <div class="tab-content active" id="security">
            <div class="settings-section">
                <h2>Security</h2>
                <p class="section-description">Sign-in protection for every account. Changes apply straight away.</p>

                <div class="sys-grid">
                    <div class="form-group">
                        <label for="two_factor_mode">Two-step verification</label>
                        <select id="two_factor_mode" name="two_factor_mode">
                            <option value="off">Off for everyone</option>
                            <option value="optional">Optional (users can turn it on)</option>
                            <option value="admins">Required for administrators and managers</option>
                            <option value="everyone">Required for everyone</option>
                        </select>
                        <small>Uses an authenticator app (Google/Microsoft Authenticator, Authy). Works without internet or e-mail.</small>
                    </div>

                    <div class="form-group">
                        <label for="password_expiry_days">Password expiry (days)</label>
                        <input type="number" id="password_expiry_days" name="password_expiry_days" min="0" max="365">
                        <small>Users must choose a new password after this many days. 0 = never.</small>
                    </div>

                    <div class="form-group">
                        <label for="password_min_length">Minimum password length</label>
                        <input type="number" id="password_min_length" name="password_min_length" min="6" max="64">
                    </div>

                    <div class="form-group sys-check">
                        <label><input type="checkbox" id="password_require_mixed" name="password_require_mixed"> Passwords must contain letters and numbers</label>
                    </div>

                    <div class="form-group">
                        <label for="login_max_attempts">Failed sign-ins before locking</label>
                        <input type="number" id="login_max_attempts" name="login_max_attempts" min="0" max="50">
                        <small>0 = never lock.</small>
                    </div>

                    <div class="form-group">
                        <label for="login_lockout_minutes">Lock duration (minutes)</label>
                        <input type="number" id="login_lockout_minutes" name="login_lockout_minutes" min="1" max="1440">
                    </div>

                    <div class="form-group">
                        <label for="trusted_device_days">Remember a computer after the code (days)</label>
                        <input type="number" id="trusted_device_days" name="trusted_device_days" min="0" max="90">
                        <small>Users can tick "Don't ask on this computer" at sign-in, so the code is asked once per computer in this period (the password is always asked). 0 = ask for the code at every sign-in.</small>
                    </div>

                    <div class="form-group">
                        <label for="trusted_device_scope">What "Remember this computer" remembers</label>
                        <select id="trusted_device_scope" name="trusted_device_scope">
                            <option value="browser">The browser only (safest)</option>
                            <option value="computer">The whole computer, by its network address</option>
                        </select>
                        <small>"Whole computer" covers every browser on it. Use it only if each computer keeps a fixed network (IP) address, e.g. reserved on the router. Otherwise another computer could get that address later (its user still needs your password).</small>
                    </div>

                    <div class="form-group">
                        <label for="session_timeout_minutes">Sign out after inactivity (minutes)</label>
                        <input type="number" id="session_timeout_minutes" name="session_timeout_minutes" min="5" max="720">
                    </div>
                </div>

                <button class="save-btn" type="button"><i class="fa fa-save"></i> Save Security Settings</button>

                <h3 class="sys-subtitle">Users</h3>
                <p class="section-description">Sign-in, two-step verification and password status (updates by itself). Reset two-step verification for someone who lost their phone, or unlock a locked account.</p>

                <div class="table-responsive">
                    <table class="backup-table" id="securityUsersTable">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Role</th>
                                <th>Last sign-in</th>
                                <th>Two-step</th>
                                <th>Password</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="securityUsersBody">
                            <tr><td colspan="6">Loading users...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- DOCUMENTS -->
        <div class="tab-content" id="documents-settings">
            <div class="settings-section">
                <h2>Documents</h2>
                <p class="section-description">Upload limits and how long deleted documents are kept.</p>

                <div class="sys-grid">
                    <div class="form-group">
                        <label for="max_upload_size_mb">Maximum upload size (MB)</label>
                        <input type="number" id="max_upload_size_mb" name="max_upload_size_mb" min="1" max="<?= (int) floor(MAX_FILE_SIZE / 1048576) ?>">
                        <small>Up to <?= (int) floor(MAX_FILE_SIZE / 1048576) ?> MB (the server limit).</small>
                    </div>

                    <div class="form-group">
                        <label for="recycle_bin_days">Keep deleted documents for (days)</label>
                        <input type="number" id="recycle_bin_days" name="recycle_bin_days" min="1" max="365">
                        <small>After this, documents in the recycle bin are deleted permanently.</small>
                    </div>

                    <div class="form-group sys-wide">
                        <label for="allowed_extensions">Allowed file types</label>
                        <input type="text" id="allowed_extensions" name="allowed_extensions">
                        <small>Comma separated, e.g. pdf,docx,xlsx,pptx,jpg. Program and web-page types are never allowed.</small>
                    </div>
                </div>

                <button class="save-btn" type="button"><i class="fa fa-save"></i> Save Document Settings</button>
            </div>
        </div>

        <!-- NOTIFICATIONS -->
        <div class="tab-content" id="notifications">
            <div class="settings-section">
                <h2>Notifications</h2>
                <p class="section-description">Choose which events send in-app notifications to users.</p>

                <div class="notification-settings">
                    <?php foreach ([
                        'notify_document' => ['New documents', 'Someone uploads a document for your department or shares it on upload.'],
                        'notify_mail' => ['Mail', 'New mail, replies and forwards.'],
                        'notify_message' => ['Messages', 'New chat messages and images.'],
                        'notify_approval' => ['Approvals', 'A document needs your approval, moved on, or was approved.'],
                        'notify_rejection' => ['Rejections', 'A document you uploaded or approved was rejected.'],
                        'notify_sharing' => ['Shared documents', 'A document was shared with you.'],
                    ] as $key => [$title, $text]): ?>
                        <div class="setting-card">
                            <div class="setting-info">
                                <h4><?= $e($title) ?></h4>
                                <p><?= $e($text) ?></p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" id="<?= $e($key) ?>" name="<?= $e($key) ?>">
                                <span class="slider"></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>

                <button class="save-btn" type="button"><i class="fa fa-save"></i> Save Notification Settings</button>
            </div>
        </div>

        <!-- SIGN-INS -->
        <div class="tab-content" id="signins">
            <div class="settings-section">
                <h2>Sign-ins</h2>
                <p class="section-description">Who is using the system now, and every sign-in with its time, length and computer. Updates by itself every few seconds.</p>

                <div class="si-stats">
                    <div class="si-stat"><b id="siOnlineCount">0</b><span>Online now</span></div>
                    <div class="si-stat"><b id="siTodayPeople">0</b><span>People signed in today</span></div>
                    <div class="si-stat"><b id="siTodaySignins">0</b><span>Sign-ins today</span></div>
                    <div class="si-stat si-bad"><b id="siTodayFailed">0</b><span>Failed attempts today</span></div>
                </div>

                <h3 class="sys-subtitle">Online now</h3>
                <div class="table-responsive">
                    <table class="backup-table">
                        <thead><tr><th>User</th><th>Signed in at</th><th>Signed in for</th><th>Last active</th><th>How</th><th>Computer</th></tr></thead>
                        <tbody id="siOnline"><tr><td colspan="6">Loading…</td></tr></tbody>
                    </table>
                </div>

                <h3 class="sys-subtitle">Sign-in history</h3>
                <div class="si-filters">
                    <input type="search" id="siSearch" placeholder="Search name, username or IP address">
                    <select id="siStatus">
                        <option value="all">All attempts</option>
                        <option value="success">Successful sign-ins</option>
                        <option value="failed">Failed attempts</option>
                    </select>
                    <label>From <input type="date" id="siFrom"></label>
                    <label>To <input type="date" id="siTo"></label>
                    <a class="si-export" id="siExport" href="#"><i class="fa fa-file-csv"></i> Export</a>
                </div>
                <div class="table-responsive">
                    <table class="backup-table">
                        <thead><tr><th>User</th><th>Signed in</th><th>Ended</th><th>Duration</th><th>Result</th><th>How</th><th>Computer</th></tr></thead>
                        <tbody id="siHistory"><tr><td colspan="7">Loading…</td></tr></tbody>
                    </table>
                </div>
                <div class="si-pager">
                    <span id="siPageInfo"></span>
                    <button type="button" class="sys-action" id="siPrev">Newer</button>
                    <button type="button" class="sys-action" id="siNext">Older</button>
                </div>
            </div>
        </div>

        <!-- BACKUP -->

        <div class="tab-content" id="backup">

<h2>System Backup</h2>

<p class="section-description">
Create and manage database backups.
</p>


<button class="backup-btn" onclick="createBackup()">

<i class="fa fa-database"></i>

Create Backup

</button>


<div class="table-responsive">

<table class="backup-table">

<thead>

<tr>

<th>File</th>

<th>Size</th>

<th>Date</th>

<th>Actions</th>

</tr>

</thead>


<tbody id="backupBody">

<tr>

<td colspan="4">
Loading backups...
</td>

</tr>

</tbody>


</table>

</div>


</div>

        <!-- LOGS -->

        <div class="tab-content" id="logs">

            <div class="logs-header">

    <div>

        <h2>Audit Logs</h2>

        <p class="section-description">
            View recent system activity.
        </p>

    </div>

    <input
        type="text"
        id="auditSearch"
        placeholder="Search logs...">

</div>

<div class="audit-maintenance">
    <div class="audit-maintenance-heading">
        <h3>Audit Log Maintenance</h3>
        <p>
            Remove all existing logs or delete entries before a selected date.
            The cleanup action itself will be recorded.
        </p>
    </div>

    <div class="audit-maintenance-actions">
        <div class="audit-cleanup-group">
            <label for="auditCutoffDate">
                Delete logs older than
            </label>

            <input
                type="date"
                id="auditCutoffDate"
                name="cutoff_date"
            >

            <button
                type="button"
                id="deleteOldAuditLogsBtn"
                class="action-btn">
                Delete Older Logs
            </button>
        </div>

        <button
            type="button"
            id="clearAllAuditLogsBtn"
            class="action-btn delete">
            <i class="fa fa-trash" aria-hidden="true"></i>
            Clear All Logs
        </button>
        <?php endif; ?>

    </div>
</div>


          
<div class="table-responsive">
    <table class="table table-striped table-hover" id="auditTable">
        <thead>
            <tr>
                <th>Date &amp; Time</th>
                <th>User</th>
                <th>Module</th>
                <th>Action</th>
                <th>Record ID</th>
                <th>Change Details</th>
                <th>IP Address</th>
                <th>Browser / Device</th>
            </tr>
        </thead>
        <tbody id="auditBody">
            <tr>
                <td colspan="8" class="text-center">
                    Loading audit logs...
                </td>
            </tr>
        </tbody>
    </table>
</div>


        </div>

    </div>

</div>


<?php if ($isAdmin): ?>
<!-- Audit Log Confirmation Modal -->
<div id="auditConfirmModal" class="audit-modal" hidden>
    <div class="audit-modal-backdrop" data-audit-cancel></div>

    <div
        class="audit-modal-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="auditConfirmTitle"
        aria-describedby="auditConfirmMessage"
    >
        <div class="audit-modal-icon" id="auditConfirmIcon">
            <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
        </div>

        <h3 id="auditConfirmTitle">Confirm action</h3>

        <p id="auditConfirmMessage"></p>

        <div class="audit-modal-actions">
            <button type="button" id="auditConfirmCancel" class="action-btn">
                Cancel
            </button>

            <button type="button" id="auditConfirmProceed" class="action-btn delete">
                Continue
            </button>
        </div>
    </div>
</div>



<?php endif; ?>
<style>
.sys-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px 20px;margin-bottom:18px}
.sys-grid .form-group small{display:block;margin-top:5px;font-size:12px;opacity:.7}
.sys-grid .sys-wide{grid-column:1/-1}
.sys-check{display:flex;align-items:flex-end}
.sys-check label{display:flex;gap:8px;align-items:center;cursor:pointer}
.sys-subtitle{margin:28px 0 4px}
.sys-cards{display:grid;gap:12px}
.sys-card{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:14px 16px;border-radius:10px;border:1px solid rgba(127,127,127,.22)}
.sys-card h4{margin:0 0 4px}
.sys-card p{margin:0;font-size:13px;opacity:.8}
.sys-link{padding:8px 14px;border-radius:8px;background:#2563eb;color:#fff;text-decoration:none;font-size:13px;white-space:nowrap}
.sys-pill{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600}
.sys-pill.ok{background:rgba(22,163,74,.14);color:#16a34a}
.sys-pill.warn{background:rgba(245,158,11,.16);color:#d97706}
.sys-pill.bad{background:rgba(220,38,38,.14);color:#dc2626}
.sys-pill.off{background:rgba(127,127,127,.15)}
.si-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:6px 0 6px}
.si-stat{border:1px solid rgba(127,127,127,.22);border-radius:10px;padding:12px 14px;display:flex;flex-direction:column}
.si-stat b{font-size:24px}
.si-stat span{font-size:12px;opacity:.7}
.si-stat.si-bad b{color:#dc2626}
.si-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:6px 0 10px}
.si-filters input,.si-filters select{padding:7px 10px;border-radius:8px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit}
.si-filters input[type=search]{min-width:240px;flex:1}
.si-filters label{font-size:13px;display:flex;gap:6px;align-items:center}
.si-export{margin-left:auto;font-size:13px;text-decoration:none;color:#2563eb;font-weight:600}
.si-pager{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-top:10px;font-size:13px}
.si-sub{display:block;font-size:11px;opacity:.65}
.si-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#22c55e;margin-right:6px}
.sys-action{border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;border-radius:7px;padding:5px 10px;cursor:pointer;font-size:12px;margin-right:4px}
</style>

<script src="assets/js/settings.js?v=3"></script>

<?php

include "includes/footer.php";

?>