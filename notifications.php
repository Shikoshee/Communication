<?php

require_once "includes/config.php";
require_once "includes/auth.php";
require_once "includes/notifications.php";

Auth::protect();

notificationsEnsureSchema();

$user = Auth::getCurrentUser();

$notifications = fetchAll(
    "SELECT id, title, message, type, related_document_id, related_conversation_id,
            link, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 300",
    [(int) $user['id']]
);

$typeInfo = [
    'document' => ['fa-file-circle-plus', '#2563eb', 'New documents'],
    'mail' => ['fa-envelope', '#7c3aed', 'Mail'],
    'message' => ['fa-comment-dots', '#0891b2', 'Messages'],
    'approval' => ['fa-circle-check', '#16a34a', 'Approvals'],
    'rejection' => ['fa-circle-xmark', '#dc2626', 'Rejections'],
    'sharing' => ['fa-share-nodes', '#ea580c', 'Shared'],
    'announcement' => ['fa-bullhorn', '#ca8a04', 'Announcements'],
    'system' => ['fa-bell', '#64748b', 'System']
];

$counts = [];
$unread = 0;

foreach ($notifications as &$notification) {
    $type = strtolower((string) $notification['type']);
    $notification['type'] = isset($typeInfo[$type]) ? $type : 'system';
    $counts[$notification['type']] = ($counts[$notification['type']] ?? 0) + 1;

    if (!(int) $notification['is_read']) {
        $unread++;
    }

    if (empty($notification['link'])) {
        $notification['link'] = notificationDefaultLink(
            $notification['type'],
            $notification['related_document_id'],
            $notification['related_conversation_id']
        );
    }
}
unset($notification);

include "includes/header.php";
include "includes/sidebar.php";
include "includes/navbar.php";
?>

<link rel="stylesheet" href="assets/css/notifications.css">

<div class="notification-page-actions">
    <button type="button" class="notification-back-btn" onclick="history.back()">
        <i class="fa fa-arrow-left"></i> Back
    </button>
</div>

<div class="page-header">
    <h1>Notifications</h1>
    <p>New documents, mail, messages, approvals, rejections and shared documents. Click one to open it.</p>
</div>

<div class="notification-toolbar nf-toolbar">
    <div class="nf-filters" role="tablist">
        <button type="button" class="nf-filter active" data-filter="all">All <span><?= count($notifications) ?></span></button>
        <button type="button" class="nf-filter" data-filter="unread">Unread <span id="nfUnreadCount"><?= (int) $unread ?></span></button>
        <?php foreach ($typeInfo as $type => $info): ?>
            <?php if (!empty($counts[$type])): ?>
                <button type="button" class="nf-filter" data-filter="<?= htmlspecialchars($type) ?>">
                    <i class="fa <?= htmlspecialchars($info[0]) ?>" style="color:<?= htmlspecialchars($info[1]) ?>"></i>
                    <?= htmlspecialchars($info[2]) ?> <span><?= (int) $counts[$type] ?></span>
                </button>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <button id="markAllNotificationsRead" class="btn-primary" type="button">
        <i class="fa fa-check-double"></i> Mark All Read
    </button>
</div>

<div id="notificationContainer">

<?php if (empty($notifications)): ?>

    <div class="empty-state">
        <i class="fa fa-bell-slash"></i>
        <h3>No Notifications</h3>
        <p>You don't have any notifications yet.</p>
    </div>

<?php else: ?>

<?php foreach ($notifications as $notification): ?>
    <?php $info = $typeInfo[$notification['type']]; ?>

    <div
        class="notification-card <?= !(int) $notification['is_read'] ? 'unread' : '' ?>"
        data-id="<?= (int) $notification['id'] ?>"
        data-type="<?= htmlspecialchars($notification['type']) ?>"
        data-link="<?= htmlspecialchars((string) $notification['link']) ?>"
        tabindex="0"
        role="link"
    >
        <div class="notification-left" style="background:<?= htmlspecialchars($info[1]) ?>22;color:<?= htmlspecialchars($info[1]) ?>">
            <i class="fa <?= htmlspecialchars($info[0]) ?>"></i>
        </div>

        <div class="notification-middle">
            <h3><?= htmlspecialchars($notification['title']) ?></h3>
            <p><?= htmlspecialchars($notification['message']) ?></p>
            <small><?= htmlspecialchars(rtrim($info[2], 's')) ?> · <?= date("d M Y H:i", strtotime($notification['created_at'])) ?></small>
        </div>

        <div class="notification-right">
            <?php if (!(int) $notification['is_read']): ?>
                <button class="mark-read" data-id="<?= (int) $notification['id'] ?>" title="Mark as read" type="button">
                    <i class="fa fa-check"></i>
                </button>
            <?php endif; ?>

            <button class="delete-notification" data-id="<?= (int) $notification['id'] ?>" title="Delete notification" type="button">
                <i class="fa fa-trash"></i>
            </button>
        </div>
    </div>

<?php endforeach; ?>

<?php endif; ?>

</div>

<style>
.nf-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.nf-filters{display:flex;gap:6px;flex-wrap:wrap}
.nf-filter{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;border:1px solid rgba(127,127,127,.3);background:transparent;color:inherit;cursor:pointer;font-size:13px}
.nf-filter span{min-width:18px;padding:0 6px;border-radius:9px;background:rgba(127,127,127,.18);font-size:11px;text-align:center}
.nf-filter.active{background:#2563eb;border-color:#2563eb;color:#fff}
.nf-filter.active i{color:#fff !important}
.nf-filter.active span{background:rgba(255,255,255,.25)}
.notification-card{cursor:pointer}
.notification-card[hidden]{display:none !important}
</style>

<script src="assets/js/notifications-page.js?v=2"></script>

<?php include "includes/footer.php"; ?>
