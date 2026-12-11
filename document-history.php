<?php
/*
|--------------------------------------------------------------------------
| Document history page: who edited what, and when
|--------------------------------------------------------------------------
|
| Open to everyone who may see the document (see DocumentAccess::canView).
|
*/

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/DocumentAccess.php';
require_once __DIR__ . '/includes/DocumentHistory.php';
require_once __DIR__ . '/includes/ApprovalChain.php';
require_once __DIR__ . '/includes/ApprovalRouter.php';
require_once __DIR__ . '/includes/document-history-panel.php';
require_once __DIR__ . '/includes/approval-tracker.php';

Auth::protect();

DocumentHistory::ensureSchema();

$user = Auth::getCurrentUser();
$id = (int) ($_GET['id'] ?? 0);

$document = $id > 0
    ? fetchRow(
        "SELECT d.*, CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) AS uploader
         FROM documents d
         LEFT JOIN users u ON u.id = d.uploaded_by
         WHERE d.id = ?
         LIMIT 1",
        [$id]
    )
    : null;

if (!$document || !DocumentAccess::canView($user, $document)) {
    http_response_code(404);
    exit('Document not found.');
}

$chain = ApprovalChain::summaries([$id])[$id] ?? null;
$statusLabel = DocumentStatus::label(
    $document['status'] ?? '',
    $chain && $chain['current'] !== null ? (int) $chain['current'] : null,
    $chain && $chain['current'] !== null ? (int) $chain['total'] : null
);

$canReview = ApprovalRouter::canUserApproveDocument((int) $user['id'], $id);

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/navbar.php';
?>

<div class="page-header">
    <h1>Document History</h1>
    <p>Every action on this document: who opened, edited, signed, approved or downloaded it, and exactly when.</p>
</div>

<div class="history-page-card">

    <div class="history-page-top">
        <div>
            <h2><?= htmlspecialchars((string) $document['title']) ?></h2>
            <div class="history-page-meta">
                Uploaded by <?= htmlspecialchars(trim((string) $document['uploader']) ?: 'Unknown') ?>
                · <?= htmlspecialchars(date('d M Y H:i', strtotime((string) $document['created_at']))) ?>
                · <strong><?= htmlspecialchars($statusLabel) ?></strong>
            </div>
        </div>

        <div class="history-page-actions">
            <?php if ($canReview): ?>
                <a class="history-btn primary" href="review-document.php?id=<?= (int) $id ?>"><i class="fa fa-file-signature"></i> Review &amp; sign</a>
            <?php endif; ?>
            <a class="history-btn" href="javascript:history.back()"><i class="fa fa-arrow-left"></i> Back</a>
        </div>
    </div>

    <?php if ($chain): ?>
        <h3 style="margin:18px 0 0;font-size:16px"><i class="fa fa-route"></i> Approval progress</h3>
        <?php renderApprovalTracker($document, ['viewer_id' => (int) $user['id']]); ?>
    <?php endif; ?>

    <p class="history-page-note">
        <i class="fa fa-shield-halved"></i>
        History entries cannot be edited or deleted from the application. Each saved version is kept with a
        SHA-256 fingerprint, so any later change to a stored file can be detected.
    </p>

    <?php renderDocumentHistory($id); ?>

</div>

<style>
.history-page-card{background:var(--card-bg, rgba(127,127,127,.06));border:1px solid rgba(127,127,127,.22);border-radius:10px;padding:20px}
.history-page-top{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;align-items:flex-start}
.history-page-top h2{margin:0 0 4px;font-size:20px}
.history-page-meta{opacity:.8;font-size:13px}
.history-page-actions{display:flex;gap:8px}
.history-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:7px;border:1px solid rgba(127,127,127,.35);color:inherit;text-decoration:none;font-size:14px}
.history-btn.primary{background:#2563eb;border-color:#2563eb;color:#fff}
.history-page-note{margin:16px 0 8px;padding:10px 12px;border-radius:8px;background:rgba(37,99,235,.08);font-size:13px}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
