<?php
/*
|--------------------------------------------------------------------------
| Two-step verification (the signed-in user's own account)
|--------------------------------------------------------------------------
*/

require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/QrCode.php';

Auth::protect();

$user = Auth::getCurrentUser();
$userId = (int) $user['id'];

$available = TwoFactor::isAvailable();
$required = TwoFactor::isRequiredFor((string) $user['role']);
$enabled = TwoFactor::isEnabled($userId);
$remaining = $enabled ? TwoFactor::remainingRecoveryCodes($userId) : 0;
$rememberDays = TrustedDevices::days();
$devices = $enabled ? TrustedDevices::listFor($userId) : [];
$currentDevice = TrustedDevices::currentId();

$secret = '';
$qrSvg = '';
$otpauth = '';

if ($available && !$enabled) {
    // Keep the same key while this set-up is in progress.
    if (empty($_SESSION['two_factor_setup_secret'])) {
        $_SESSION['two_factor_setup_secret'] = TwoFactor::newSecret();
    }

    $secret = (string) $_SESSION['two_factor_setup_secret'];
    $otpauth = TwoFactor::otpauthUri($secret, (string) ($user['username'] ?? ('user' . $userId)));
    $qrSvg = QrCode::svg($otpauth, 5);
}

$e = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

include "includes/header.php";
include "includes/sidebar.php";
include "includes/navbar.php";
?>

<div class="page-header">
    <h1><i class="fa fa-shield-halved"></i> Two-step verification</h1>
    <p>Protect your account with a code from an authenticator app on your phone, in addition to your password.</p>
</div>

<div class="tfa-card">

<?php if (!$available): ?>

    <div class="tfa-notice">
        <i class="fa fa-circle-info"></i>
        Two-step verification is turned off for this system by the administrator.
    </div>

<?php elseif ($enabled): ?>

    <div class="tfa-status on">
        <i class="fa fa-circle-check"></i>
        <div>
            <strong>Two-step verification is on.</strong>
            <p>When you sign in, you will be asked for the 6-digit code from your authenticator app.
               You have <?= (int) $remaining ?> unused recovery code<?= $remaining === 1 ? '' : 's' ?>.</p>
        </div>
    </div>

    <?php if ($remaining <= 2): ?>
        <div class="tfa-notice warn"><i class="fa fa-triangle-exclamation"></i> You are running out of recovery codes. Create new ones below.</div>
    <?php endif; ?>

    <div class="tfa-actions">
        <button type="button" class="tfa-btn" id="tfaNewCodes"><i class="fa fa-rotate"></i> New recovery codes</button>

        <?php if (!$required): ?>
            <button type="button" class="tfa-btn danger" id="tfaDisable"><i class="fa fa-power-off"></i> Turn off</button>
        <?php else: ?>
            <span class="tfa-required"><i class="fa fa-lock"></i> Required for your account by the administrator</span>
        <?php endif; ?>
    </div>

    <?php if ($rememberDays > 0): ?>
    <div class="tfa-devices">
        <h3><i class="fa fa-laptop"></i> Remembered computers</h3>
        <p class="tfa-small">
            When you tick "Don't ask for a code on this computer" at sign-in,
            <?= TrustedDevices::scope() === 'computer' ? 'every browser on that computer (recognised by its network address)' : 'that browser' ?>
            only needs your password for <?= (int) $rememberDays ?> days.
            Signing out or changing your password makes it ask for the code again.
        </p>

        <?php if (!$devices): ?>
            <p class="tfa-small">No computers are remembered.</p>
        <?php else: ?>
            <table class="tfa-table">
                <thead><tr><th>Computer</th><th>Last used</th><th>Remembered until</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($devices as $device): ?>
                    <tr>
                        <td>
                            <?= $e($device['device_name'] ?: 'Browser') ?>
                            <?php if ((int) $device['id'] === $currentDevice || (TrustedDevices::scope() === 'computer' && ($device['ip_address'] ?? '') !== '' && $device['ip_address'] === TrustedDevices::clientIp())): ?><span class="tfa-this">This computer</span><?php endif; ?>
                            <br><small>Address <?= $e($device['ip_address'] ?: 'unknown') ?></small>
                        </td>
                        <td><?= $e($device['last_used_at'] ? date('d M Y H:i', strtotime($device['last_used_at'])) : '-') ?></td>
                        <td><?= $e(date('d M Y', min(strtotime($device['expires_at']), strtotime($device['created_at']) + $rememberDays * 86400))) ?></td>
                        <td><button type="button" class="tfa-btn small" data-forget-device="<?= (int) $device['id'] ?>">Forget</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <button type="button" class="tfa-btn" id="tfaForgetAll"><i class="fa fa-broom"></i> Forget all computers</button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

<?php else: ?>

    <?php if ($required): ?>
        <div class="tfa-notice warn">
            <i class="fa fa-user-shield"></i>
            Your administrator requires two-step verification for your account. Set it up to continue.
        </div>
    <?php endif; ?>

    <ol class="tfa-steps">
        <li>
            <strong>Install an authenticator app</strong> on your phone, for example Google Authenticator,
            Microsoft Authenticator or Authy (free in the App Store / Play Store).
        </li>
        <li>
            <strong>Scan this code</strong> with the app (choose "Add account" / "+" and "Scan a QR code").
            <div class="tfa-qr-row">
                <div class="tfa-qr"><?= $qrSvg ?></div>
                <div class="tfa-manual">
                    <p>Can't scan it? Choose "Enter a setup key" and type:</p>
                    <code id="tfaSecret"><?= $e(trim(chunk_split($secret, 4, ' '))) ?></code>
                    <p class="tfa-small">Account: <?= $e($user['username'] ?? '') ?> · Type: time-based</p>
                    <p class="tfa-small"><a href="<?= $e($otpauth) ?>">Open in an authenticator app on this device</a></p>
                </div>
            </div>
        </li>
        <li>
            <strong>Enter the 6-digit code</strong> the app shows for <em>Communication System</em>.
            <form id="tfaEnableForm" class="tfa-form" autocomplete="off">
                <input type="text" id="tfaCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456" required>
                <button type="submit" class="tfa-btn primary"><i class="fa fa-check"></i> Turn on</button>
            </form>
        </li>
    </ol>

<?php endif; ?>

</div>

<style>
.tfa-card{max-width:760px;padding:22px;border-radius:12px;border:1px solid rgba(127,127,127,.22)}
.tfa-status{display:flex;gap:12px;align-items:flex-start;padding:14px;border-radius:10px;margin-bottom:14px}
.tfa-status.on{background:rgba(22,163,74,.1);border:1px solid rgba(22,163,74,.3)}
.tfa-status i{font-size:22px;color:#16a34a;margin-top:2px}
.tfa-status p{margin:4px 0 0;font-size:14px;opacity:.85}
.tfa-notice{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border-radius:8px;margin-bottom:14px;background:rgba(37,99,235,.08);border:1px solid rgba(37,99,235,.25);font-size:14px}
.tfa-notice.warn{background:rgba(245,158,11,.12);border-color:rgba(245,158,11,.4)}
.tfa-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.tfa-btn{display:inline-flex;align-items:center;gap:6px;padding:10px 16px;border-radius:8px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;cursor:pointer;font-size:14px}
.tfa-btn.primary{background:#2563eb;border-color:#2563eb;color:#fff}
.tfa-btn.danger{color:#dc2626;border-color:rgba(220,38,38,.45)}
.tfa-required{font-size:13px;opacity:.75}
.tfa-steps{margin:0;padding-left:20px;display:grid;gap:18px}
.tfa-steps li{line-height:1.5}
.tfa-qr-row{display:flex;gap:20px;align-items:center;flex-wrap:wrap;margin-top:10px}
.tfa-qr{background:#fff;padding:6px;border-radius:8px;line-height:0}
.tfa-manual code{display:inline-block;padding:8px 12px;border-radius:6px;background:rgba(127,127,127,.12);font-size:15px;letter-spacing:1px;user-select:all}
.tfa-small{font-size:12px;opacity:.75;margin:6px 0 0}
.tfa-form{display:flex;gap:10px;margin-top:10px;flex-wrap:wrap}
.tfa-form input{width:160px;padding:10px 12px;border-radius:8px;border:1px solid rgba(127,127,127,.4);background:transparent;color:inherit;font-size:18px;letter-spacing:4px}
.tfa-codes{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin:12px 0;font-family:Consolas,monospace;font-size:16px}
.tfa-devices{margin-top:22px;padding-top:16px;border-top:1px solid rgba(127,127,127,.22)}
.tfa-devices h3{margin:0 0 4px;font-size:16px}
.tfa-table{width:100%;border-collapse:collapse;margin:12px 0;font-size:13px}
.tfa-table th,.tfa-table td{padding:8px;border-bottom:1px solid rgba(127,127,127,.18);text-align:left;vertical-align:top}
.tfa-this{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:999px;background:rgba(37,99,235,.12);color:#2563eb;font-size:11px}
.tfa-btn.small{padding:4px 10px;font-size:12px}
.tfa-codes span{padding:6px;border-radius:6px;background:#f1f5f9;color:#0f172a}
</style>

<script>
(function () {
    "use strict";

    function post(data) {
        return fetch("api/account/two-factor.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: new URLSearchParams(data).toString()
        }).then(function (response) { return response.json(); });
    }

    function escapeHtml(value) {
        var div = document.createElement("div");
        div.textContent = value;
        return div.innerHTML;
    }

    function showRecoveryCodes(codes, title) {
        var list = codes.map(function (code) { return "<span>" + escapeHtml(code) + "</span>"; }).join("");
        var text = codes.join("\n");

        return Swal.fire({
            icon: "success",
            title: title,
            html: "<p style='margin:0'>Save these recovery codes somewhere safe (print them or keep them in a password manager). " +
                  "Each one lets you sign in once if your phone is not available. They will not be shown again.</p>" +
                  "<div class='tfa-codes'>" + list + "</div>",
            showDenyButton: true,
            denyButtonText: "Copy codes",
            confirmButtonText: "I saved them",
            allowOutsideClick: false,
            preDeny: function () {
                if (navigator.clipboard) navigator.clipboard.writeText(text);
                Swal.showValidationMessage("Copied to the clipboard");
                return false;
            }
        });
    }

    var enableForm = document.getElementById("tfaEnableForm");

    if (enableForm) {
        enableForm.addEventListener("submit", function (event) {
            event.preventDefault();

            post({ action: "enable", code: document.getElementById("tfaCode").value }).then(function (data) {
                if (!data.success) {
                    Swal.fire("Not turned on", data.message, "error");
                    return;
                }

                showRecoveryCodes(data.recovery_codes || [], "Two-step verification is on").then(function () {
                    window.location.href = "dashboard.php";
                });
            });
        });
    }

    var newCodes = document.getElementById("tfaNewCodes");

    if (newCodes) {
        newCodes.addEventListener("click", function () {
            Swal.fire({
                title: "New recovery codes",
                text: "Enter the current 6-digit code from your app. Your old recovery codes will stop working.",
                input: "text",
                inputAttributes: { inputmode: "numeric", maxlength: 9, autocomplete: "one-time-code" },
                showCancelButton: true,
                confirmButtonText: "Create codes"
            }).then(function (result) {
                if (!result.isConfirmed) return;

                post({ action: "recovery", code: result.value || "" }).then(function (data) {
                    if (!data.success) {
                        Swal.fire("Error", data.message, "error");
                        return;
                    }

                    showRecoveryCodes(data.recovery_codes || [], "New recovery codes").then(function () {
                        window.location.reload();
                    });
                });
            });
        });
    }

    var disable = document.getElementById("tfaDisable");

    if (disable) {
        disable.addEventListener("click", function () {
            Swal.fire({
                title: "Turn off two-step verification?",
                html: "<input id='tfaPassword' type='password' class='swal2-input' placeholder='Your password' autocomplete='current-password'>" +
                      "<input id='tfaOffCode' type='text' class='swal2-input' placeholder='6-digit code' inputmode='numeric' autocomplete='one-time-code'>",
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#dc2626",
                confirmButtonText: "Turn off",
                preConfirm: function () {
                    return {
                        password: document.getElementById("tfaPassword").value,
                        code: document.getElementById("tfaOffCode").value
                    };
                }
            }).then(function (result) {
                if (!result.isConfirmed) return;

                post({ action: "disable", password: result.value.password, code: result.value.code }).then(function (data) {
                    Swal.fire(data.success ? "Done" : "Error", data.message, data.success ? "success" : "error").then(function () {
                        if (data.success) window.location.reload();
                    });
                });
            });
        });
    }
    document.querySelectorAll("[data-forget-device]").forEach(function (button) {
        button.addEventListener("click", function () {
            post({ action: "forget_device", device_id: button.getAttribute("data-forget-device") }).then(function (data) {
                if (data.success) {
                    location.reload();
                } else {
                    Swal.fire("Error", data.message, "error");
                }
            });
        });
    });

    var forgetAll = document.getElementById("tfaForgetAll");

    if (forgetAll) {
        forgetAll.addEventListener("click", function () {
            Swal.fire({
                icon: "question",
                title: "Forget all computers?",
                text: "Every computer, including this one, will ask for a code at the next sign-in.",
                showCancelButton: true,
                confirmButtonText: "Forget all"
            }).then(function (answer) {
                if (!answer.isConfirmed) {
                    return;
                }

                post({ action: "forget_all" }).then(function (data) {
                    if (data.success) {
                        location.reload();
                    } else {
                        Swal.fire("Error", data.message, "error");
                    }
                });
            });
        });
    }
})();
</script>

<?php include "includes/footer.php"; ?>
