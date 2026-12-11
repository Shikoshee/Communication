
<?php

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/Permission.php';
require_once __DIR__ . '/includes/ApprovalRouter.php';
require_once __DIR__ . '/includes/ApprovalChain.php';
require_once __DIR__ . '/includes/approval-tracker.php';
require_once __DIR__ . '/includes/DocumentAccess.php';

Auth::protect();

$user = Auth::getCurrentUser();

$userId = (int) ($user['id'] ?? 0);
$userRole = strtolower(trim((string) ($user['role'] ?? 'user')));

if ($userId <= 0) {
    http_response_code(401);
    exit('Invalid session. Please sign in again.');
}

/*
|--------------------------------------------------------------------------
| ROLE CHECK
|--------------------------------------------------------------------------
*/

$isAdmin = in_array(
    $userRole,
    ['admin', 'administrator'],
    true
);

$isManager = ($userRole === 'manager');

/*
|--------------------------------------------------------------------------
| APPROVAL PERMISSION
|--------------------------------------------------------------------------
*/

$canApprove = Permission::canApprove();

// Anyone who is an approver in a chain, or who submitted a document into
// a chain, can open this page.
$hasChainWork = ApprovalChain::userHasOpenSteps($userId);
$submittedDocuments = ApprovalChain::submittedBy($userId, 15);
$participatingDocuments = ApprovalChain::participatingIn($userId, 15);

// The page is open to every user: anyone can be chosen as an approver.
// Users without the general "approve" permission only see the stages
// assigned to them and the documents they submitted.

$userDepartmentId = (int) (
    Permission::getDepartmentId() ?? 0
);

/*
|--------------------------------------------------------------------------
| PENDING STATUSES
|--------------------------------------------------------------------------
*/

$pendingStatuses = DocumentStatus::pending();

/*
|--------------------------------------------------------------------------
| LOAD PENDING DOCUMENTS
|--------------------------------------------------------------------------
|
| Administrators and managers use ApprovalRouter.
|
| Other users with approval permission can see documents in their
| department or documents explicitly shared with them.
|
| All paths exclude deleted documents.
|
*/

$pendingDocuments = [];

if ($isAdmin || $isManager) {

    $pendingDocuments =
        ApprovalRouter::getPendingDocumentsForUser($userId);

} elseif (!$canApprove) {

    // Not a general approver: only chain stages assigned to this user.
    $pendingDocuments = ApprovalChain::pendingDocumentsFor($userId, false);

} else {

    $pendingDocuments = fetchAll(
        "
        SELECT DISTINCT
            d.id,
            d.title,
            d.file_type,
            d.file_path,
            d.status,
            d.created_at,
            d.department_id,
            d.uploaded_by,
            dept.name AS department_name,
            CONCAT(
                COALESCE(u.first_name, ''),
                ' ',
                COALESCE(u.last_name, '')
            ) AS owner_name

        FROM documents d

        LEFT JOIN departments dept
            ON dept.id = d.department_id

        LEFT JOIN users u
            ON u.id = d.uploaded_by

        LEFT JOIN document_shares ds
            ON ds.document_id = d.id
           AND ds.user_id = ?

        WHERE COALESCE(d.is_deleted, 0) = 0

          AND LOWER(TRIM(COALESCE(d.status, ''))) IN (
              '',
              'pending',
              'pending_manager_approval',
              'pending_final_approval'
          )

          AND (
              d.department_id = ?
              OR ds.user_id = ?
          )

          AND NOT EXISTS (
              SELECT 1
              FROM document_approval_steps s
              WHERE s.document_id = d.id
          )

        ORDER BY d.created_at DESC, d.id DESC
        ",
        [
            $userId,
            $userDepartmentId,
            $userId
        ]
    );

    // Plus chain stages assigned to this user.
    $pendingDocuments = array_merge(
        ApprovalChain::pendingDocumentsFor($userId, false),
        is_array($pendingDocuments) ? $pendingDocuments : []
    );
}

if (!is_array($pendingDocuments)) {
    $pendingDocuments = [];
}

/*
|--------------------------------------------------------------------------
| NORMALIZE PENDING DOCUMENTS
|--------------------------------------------------------------------------
*/

foreach ($pendingDocuments as &$doc) {
    $doc['id'] = (int) ($doc['id'] ?? 0);
    $doc['title'] = $doc['title'] ?? 'Untitled Document';
    $doc['file_type'] = $doc['file_type'] ?? '';
    $doc['file_path'] = $doc['file_path'] ?? '';
    $doc['status'] = strtolower(
        trim((string) ($doc['status'] ?? 'pending'))
    );
    $doc['department_name'] =
        $doc['department_name'] ?? 'No Department';

    $doc['owner_name'] = trim(
        (string) ($doc['owner_name'] ?? '')
    );

    if ($doc['owner_name'] === '') {
        $doc['owner_name'] = 'Unknown';
    }
}
unset($doc);

/*
|--------------------------------------------------------------------------
| REMOVE DUPLICATES AND INVALID STATUSES
|--------------------------------------------------------------------------
*/

$uniqueDocuments = [];

foreach ($pendingDocuments as $doc) {
    $documentId = (int) ($doc['id'] ?? 0);
    $status = strtolower(
        trim((string) ($doc['status'] ?? ''))
    );

    if ($documentId <= 0) {
        continue;
    }

    if (!DocumentStatus::isPending($status)) {
        continue;
    }

    if (!isset($uniqueDocuments[$documentId])) {
        $uniqueDocuments[$documentId] = $doc;
    }
}

$pendingDocuments = array_values($uniqueDocuments);

/*
|--------------------------------------------------------------------------
| PENDING COUNT
|--------------------------------------------------------------------------
*/

$pendingCount = count($pendingDocuments);

/*
|--------------------------------------------------------------------------
| APPROVED / REJECTED COUNTS
|--------------------------------------------------------------------------
*/

if ($isAdmin || $isManager) {

    $stats = ApprovalRouter::getApprovalStats($userId);

    $approvedCount = (int) ($stats['approved'] ?? 0);
    $rejectedCount = (int) ($stats['rejected'] ?? 0);

} else {

    $approvedCount = (int) (
        fetchRow(
            "
            SELECT COUNT(DISTINCT d.id) AS total
            FROM documents d

            LEFT JOIN document_shares ds
                ON ds.document_id = d.id
               AND ds.user_id = ?

            WHERE COALESCE(d.is_deleted, 0) = 0
              AND LOWER(TRIM(COALESCE(d.status, ''))) = 'approved'
              AND (
                  d.department_id = ?
                  OR ds.user_id = ?
              )
            ",
            [
                $userId,
                $userDepartmentId,
                $userId
            ]
        )['total'] ?? 0
    );

    $rejectedCount = (int) (
        fetchRow(
            "
            SELECT COUNT(DISTINCT d.id) AS total
            FROM documents d

            LEFT JOIN document_shares ds
                ON ds.document_id = d.id
               AND ds.user_id = ?

            WHERE COALESCE(d.is_deleted, 0) = 0
              AND LOWER(TRIM(COALESCE(d.status, ''))) = 'rejected'
              AND (
                  d.department_id = ?
                  OR ds.user_id = ?
              )
            ",
            [
                $userId,
                $userDepartmentId,
                $userId
            ]
        )['total'] ?? 0
    );
}

/*
|--------------------------------------------------------------------------
| APPROVAL HISTORY
|--------------------------------------------------------------------------
*/

if ($isAdmin) {

    $history = fetchAll(
        "
        SELECT
            d.title,
            d.status,
            d.reviewed_at,
            d.reviewed_file,
            CONCAT(
                COALESCE(u.first_name, ''),
                ' ',
                COALESCE(u.last_name, '')
            ) AS reviewer

        FROM documents d

        LEFT JOIN users u
            ON u.id = d.reviewed_by

        WHERE COALESCE(d.is_deleted, 0) = 0
          AND LOWER(TRIM(COALESCE(d.status, '')))
              IN ('approved', 'rejected')

        ORDER BY d.reviewed_at DESC, d.id DESC
        LIMIT 10
        "
    );

} else {

    $history = fetchAll(
        "
        SELECT DISTINCT
            d.title,
            d.status,
            d.reviewed_at,
            d.reviewed_file,
            CONCAT(
                COALESCE(u.first_name, ''),
                ' ',
                COALESCE(u.last_name, '')
            ) AS reviewer

        FROM documents d

        LEFT JOIN users u
            ON u.id = d.reviewed_by

        LEFT JOIN document_shares ds
            ON ds.document_id = d.id
           AND ds.user_id = ?

        WHERE COALESCE(d.is_deleted, 0) = 0
          AND LOWER(TRIM(COALESCE(d.status, '')))
              IN ('approved', 'rejected')
          AND (
              d.department_id = ?
              OR ds.user_id = ?
          )

        ORDER BY d.reviewed_at DESC, d.id DESC
        LIMIT 10
        ",
        [
            $userId,
            $userDepartmentId,
            $userId
        ]
    );
}

if (!is_array($history)) {
    $history = [];
}

/*
|--------------------------------------------------------------------------
| HELPER: ESCAPE HTML
|--------------------------------------------------------------------------
*/

function approvalEscape($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| PAGE LAYOUT
|--------------------------------------------------------------------------
*/

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/navbar.php';

?>

<link
    rel="stylesheet"
    href="assets/css/approvals.css"
>

<div class="page-header">
    <div>
        <h1>Document Approvals</h1>
        <p>Review and approve documents submitted by departments.</p>
    </div>
</div>

<!-- SUMMARY CARDS -->

<div class="approval-cards">

    <div class="approval-card pending-card">
        <i class="fa fa-clock"></i>
        <div>
            <h2><?= $pendingCount ?></h2>
            <p>Pending Review</p>
        </div>
    </div>

    <div class="approval-card approved-card">
        <i class="fa fa-check-circle"></i>
        <div>
            <h2><?= $approvedCount ?></h2>
            <p>Approved Documents</p>
        </div>
    </div>

    <div class="approval-card rejected-card">
        <i class="fa fa-times-circle"></i>
        <div>
            <h2><?= $rejectedCount ?></h2>
            <p>Rejected Documents</p>
        </div>
    </div>

</div>

<!-- PENDING APPROVALS -->

<div class="approval-container">

    <h3>Pending Approval Requests</h3>

    <table>
        <thead>
            <tr>
                <th>Document</th>
                <th>Department</th>
                <th>Submitted By</th>
                <th>Date Submitted</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody>

        <?php if (!empty($pendingDocuments)): ?>

            <?php foreach ($pendingDocuments as $doc): ?>

                <?php
                $fileType = strtolower(
                    trim((string) ($doc['file_type'] ?? ''))
                );

                $title = $doc['title'] ?? 'Untitled Document';

                $department =
                    $doc['department_name'] ?? 'No Department';

                $owner = trim(
                    (string) ($doc['owner_name'] ?? '')
                );

                if ($owner === '') {
                    $owner = 'Unknown';
                }

                $fileIcon = 'fa-file';

                if (str_contains($fileType, 'pdf')) {
                    $fileIcon = 'fa-file-pdf pdf-icon';
                } elseif (
                    str_contains($fileType, 'word') ||
                    str_contains($fileType, 'doc')
                ) {
                    $fileIcon = 'fa-file-word word-icon';
                } elseif (
                    str_contains($fileType, 'excel') ||
                    str_contains($fileType, 'sheet') ||
                    str_contains($fileType, 'xls')
                ) {
                    $fileIcon = 'fa-file-excel';
                } elseif (str_contains($fileType, 'image')) {
                    $fileIcon = 'fa-file-image';
                }

                $status = strtolower(
                    trim((string) ($doc['status'] ?? 'pending'))
                );

                $hasStages = !empty($doc['total_steps']);

                $statusLabel = DocumentStatus::label(
                    $status,
                    $hasStages ? (int) $doc['current_step'] : null,
                    $hasStages ? (int) $doc['total_steps'] : null
                );

                $assignedElsewhere = (
                    $hasStages &&
                    (int) ($doc['current_approver_id'] ?? 0) !== $userId
                );

                $documentId = (int) $doc['id'];

                $createdAt = $doc['created_at'] ?? null;
                ?>

                <tr>
                    <td>

    <div class="document-cell">

        <span class="document-icon">

            <i
                class="fa <?= approvalEscape($fileIcon) ?>"
            ></i>

        </span>

        <div>

            <strong>
                <?= approvalEscape($title) ?>
            </strong>

            <small>
                <?= approvalEscape(
                    strtoupper(
                        str_replace(
                            ['fa-file-','-icon'],
                            '',
                            $fileIcon
                        )
                    )
                ) ?>
            </small>

        </div>

    </div>

</td>

                    <td><?= approvalEscape($department) ?></td>

                    <td><?= approvalEscape($owner) ?></td>

                    <td>
                        <?php if (!empty($createdAt) && strtotime($createdAt) !== false): ?>
                            <?= date('d M Y', strtotime($createdAt)) ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>

                    <td>
                        <span class="approval-status pending">
                            <?= approvalEscape($statusLabel) ?>
                        </span>

                        <?php if ($assignedElsewhere): ?>
                            <small class="assigned-to">
                                With <?= approvalEscape(trim((string) $doc['current_approver_name'])) ?>
                            </small>
                        <?php endif; ?>
                    </td>

                    <td>
                        <button
                            type="button"
                            class="review-btn"
                            onclick="reviewDocument(<?= $documentId ?>)"
                        >
                            <i class="fa fa-eye"></i>
                            Review
                        </button>

                        <button
                            type="button"
                            class="reject-btn"
                            onclick="rejectDocument(<?= $documentId ?>)"
                        >
                            <i class="fa fa-times"></i>
                            Reject
                        </button>

                        <a
                            href="document-history.php?id=<?= $documentId ?>"
                            class="review-btn"
                            title="Who changed what, and when"
                            style="text-decoration:none"
                        >
                            <i class="fa fa-clock-rotate-left"></i>
                            History
                        </a>
                    </td>
                </tr>

            <?php endforeach; ?>

        <?php else: ?>

            <tr>
                <td colspan="6">

    <div class="empty-approval">

        <i class="fa fa-check-circle"></i>

        <h4>No Pending Approvals</h4>

        <p>

            All approval requests
            have been processed.

        </p>

    </div>

</td>
            </tr>

        <?php endif; ?>

        </tbody>
    </table>

</div>

<!-- APPROVAL TRACKERS -->

<?php if (!empty($submittedDocuments) || !empty($participatingDocuments)): ?>

<div class="history-container tracker-container">

    <div class="tracker-tabs" role="tablist">
        <?php if (!empty($submittedDocuments)): ?>
            <button type="button" class="tracker-tab active" data-tab="tracker-mine">
                <i class="fa fa-paper-plane"></i> Documents I uploaded
                <span><?= count($submittedDocuments) ?></span>
            </button>
        <?php endif; ?>
        <?php if (!empty($participatingDocuments)): ?>
            <button type="button" class="tracker-tab <?= empty($submittedDocuments) ? 'active' : '' ?>" data-tab="tracker-approving">
                <i class="fa fa-users"></i> Documents I'm approving
                <span><?= count($participatingDocuments) ?></span>
            </button>
        <?php endif; ?>
    </div>

    <p class="tracker-intro">
        <i class="fa fa-route"></i>
        Follow each document through its approval stages: who has signed, who it is waiting on, and what comes next.
    </p>

    <?php if (!empty($submittedDocuments)): ?>
        <div class="tracker-panel" id="tracker-mine">
            <?php foreach ($submittedDocuments as $item): ?>
                <?php renderApprovalTrackerCard(
                    $item,
                    $userId,
                    'Uploaded ' . date('d M Y H:i', strtotime((string) $item['created_at']))
                ); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($participatingDocuments)): ?>
        <div class="tracker-panel" id="tracker-approving" <?= !empty($submittedDocuments) ? 'hidden' : '' ?>>
            <?php foreach ($participatingDocuments as $item): ?>
                <?php renderApprovalTrackerCard(
                    $item,
                    $userId,
                    'From ' . (trim((string) $item['owner_name']) ?: 'Unknown') . ' · ' . date('d M Y H:i', strtotime((string) $item['created_at']))
                ); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<style>
.approval-status + .assigned-to{display:block;margin-top:4px;color:#64748b;font-size:12px}
.history-icon.pending{background:#dbeafe;color:#1d4ed8}
.tracker-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:6px}
.tracker-tab{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;border:1px solid rgba(127,127,127,.3);background:transparent;color:inherit;cursor:pointer;font-size:14px}
.tracker-tab span{min-width:20px;padding:0 6px;border-radius:10px;background:rgba(127,127,127,.2);font-size:12px}
.tracker-tab.active{background:#2563eb;border-color:#2563eb;color:#fff}
.tracker-tab.active span{background:rgba(255,255,255,.25)}
.tracker-intro{font-size:13px;opacity:.75;margin:8px 0 12px}
</style>

<script>
document.querySelectorAll('.tracker-tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
        document.querySelectorAll('.tracker-tab').forEach(function (t) { t.classList.toggle('active', t === tab); });
        document.querySelectorAll('.tracker-panel').forEach(function (panel) {
            panel.hidden = panel.id !== tab.dataset.tab;
        });
    });
});
</script>

<?php endif; ?>

<!-- APPROVAL HISTORY -->

<div class="history-container">

    <h3>Approval History</h3>

    <?php if (!empty($history)): ?>

        <?php foreach ($history as $item): ?>

            <?php
            $historyStatus = strtolower(
                trim((string) ($item['status'] ?? ''))
            );

            $reviewer = trim(
                (string) ($item['reviewer'] ?? '')
            );
            ?>

            <div class="history-item">

                <div class="history-icon <?= approvalEscape($historyStatus) ?>">
                    <?php if ($historyStatus === 'approved'): ?>
                        <i class="fa fa-check"></i>
                    <?php else: ?>
                        <i class="fa fa-times"></i>
                    <?php endif; ?>
                </div>

                <div>
                    <h4>
                        <?= approvalEscape($item['title'] ?? 'Untitled Document') ?>
                        <?= approvalEscape(ucfirst($historyStatus)) ?>
                    </h4>

                    <?php if (!empty($item['reviewed_file'])): ?>
                        <p>
                            <a
                                href="<?= approvalEscape(DocumentAccess::viewUrl($item['reviewed_file'])) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <i class="fa fa-file-signature"></i>
                                View Signed Copy
                            </a>
                        </p>
                    <?php endif; ?>

                    <p>
                        <?= approvalEscape(ucfirst($historyStatus)) ?>
                        by
                        <strong>
                            <?= approvalEscape($reviewer !== '' ? $reviewer : 'Unknown') ?>
                        </strong>
                        on

                        <?php
                        $reviewedAt = $item['reviewed_at'] ?? null;
                        ?>

                        <?php if (!empty($reviewedAt) && strtotime($reviewedAt) !== false): ?>
                            <?= date('d M Y H:i', strtotime($reviewedAt)) ?>
                        <?php else: ?>
                            Not recorded
                        <?php endif; ?>
                    </p>
                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p>No approval history available.</p>

    <?php endif; ?>

</div>

<script src="assets/js/approvals.js"></script>

<?php include __DIR__ . '/includes/footer.php'; ?>

