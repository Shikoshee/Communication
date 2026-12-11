<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/Permission.php';
require_once 'includes/Dashboard.php';
require_once __DIR__ . '/includes/RecycleBin.php';

Auth::protect();

// Documents kept in the recycle bin for 30 days are deleted permanently.
RecycleBin::purgeExpiredIfDue();

$user = Auth::getCurrentUser();
$userId = (int)($user['id'] ?? 0);
$userRole = strtolower(trim((string)($user['role'] ?? 'user')));
$departmentId = (int)($user['department_id'] ?? 0);

if ($departmentId <= 0) {
    $row = fetchRow('SELECT department_id FROM users WHERE id = ? LIMIT 1', [$userId]);
    $departmentId = (int)($row['department_id'] ?? 0);
}

$canView = Permission::canView();
$canApprove = Permission::canApprove();
$canDelete = Permission::canDelete();
$canShare = Permission::canShare();

// Everyone sees the documents they are entitled to (see includes/Permission.php);
// the "View" permission widens that to the whole department.

$isAdmin = in_array($userRole, ['admin', 'administrator'], true);
$isManager = $userRole === 'manager' || str_contains($userRole, 'manager');

$documents = Dashboard::getScopedDocuments($userId, $userRole, $departmentId);
$stats = Dashboard::getStatistics($userId, $userRole, $departmentId, $documents);

$departments = [];
foreach ($documents as $document) {
    $name = trim((string)($document['department_name'] ?? ''));
    if ($name !== '') $departments[strtolower($name)] = $name;
}
asort($departments);

$pageTitle = $isAdmin ? 'All Documents' : ($isManager ? 'Department Documents' : 'My Documents');
$pageDescription = $isAdmin
    ? 'View and manage organization-wide documents.'
    : ($isManager ? 'View and manage documents in your department.' : 'View and manage documents related to your account.');

include 'includes/header.php';
include 'includes/sidebar.php';
include 'includes/navbar.php';
?>
<link rel="stylesheet" href="assets/css/documents.css?v=2">
<div class="documents-page">
    <div class="page-header documents-header">
        <div><span class="documents-eyebrow">Library</span><h1><?= htmlspecialchars($pageTitle) ?></h1><p><?= htmlspecialchars($pageDescription) ?></p></div>
        <a href="upload.php" class="upload-btn"><i class="fa fa-upload"></i> Upload Document</a>
    </div>

    <div class="document-summary">
        <?php
        $cards = $isAdmin
            ? [
                ['blue','fa-file',$stats['total_documents'],'Total Documents'],
                ['green','fa-check-circle',$stats['approved_documents'],'Approved'],
                ['orange','fa-clock',$stats['pending_documents'],'Pending'],
                ['red','fa-times-circle',$stats['rejected_documents'],'Rejected'],
                ['purple','fa-share-alt',$stats['shared_documents'],'Shared'],
                ['cyan','fa-users',$stats['users'],'Active Users']
            ]
            : ($isManager
                ? [
                    ['blue','fa-file',$stats['total_documents'],'Department Documents'],
                    ['green','fa-check-circle',$stats['approved_documents'],'Approved'],
                    ['orange','fa-clock',$stats['pending_documents'],'Pending'],
                    ['red','fa-times-circle',$stats['rejected_documents'],'Rejected'],
                    ['purple','fa-share-alt',$stats['shared_documents'],'Shared'],
                    ['cyan','fa-users',$stats['users'],'Department Users']
                ]
                : [
                    ['blue','fa-file',$stats['total_documents'],'My Documents'],
                    ['green','fa-check-circle',$stats['approved_documents'],'Approved'],
                    ['orange','fa-clock',$stats['pending_documents'],'Pending'],
                    ['red','fa-times-circle',$stats['rejected_documents'],'Rejected'],
                    ['purple','fa-share-alt',$stats['shared_documents'],'Shared'],
                    ['cyan','fa-inbox',$stats['received_documents'],'Received']
                ]);
        ?>
        <?php foreach ($cards as $card): ?>
        <?php $statKey = strtolower(trim((string)$card[3])); ?>
        <div class="summary-card <?= htmlspecialchars($card[0]) ?>" data-stat-label="<?= htmlspecialchars($statKey) ?>">
            <i class="fa <?= htmlspecialchars($card[1]) ?>"></i>
            <div>
                <h2><?= (int)$card[2] ?></h2>
                <p><?= htmlspecialchars($card[3]) ?></p>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <section class="document-panel">
        <div class="document-panel-header"><div><h2>Document library</h2><p>Search or filter the documents available in this view.</p></div><span class="document-count"><span id="visibleDocumentCount"><?= count($documents) ?></span> documents</span></div>
        <div class="document-controls"><div class="search-box"><i class="fa fa-search"></i><input type="search" id="documentSearch" placeholder="Search documents by title..." autocomplete="off"></div><select id="departmentFilter"><option value="">All Departments</option><?php foreach ($departments as $key=>$name): ?><option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($name) ?></option><?php endforeach; ?></select><select id="statusFilter"><option value="">All Statuses</option><option value="approved">Approved</option><option value="pending">Pending</option><option value="rejected">Rejected</option></select><button type="button" class="clear-filters" id="clearDocumentFilters"><i class="fa fa-rotate-left"></i> Reset</button></div>

        <div class="document-card"><table><thead><tr><th>Document</th><th>Department</th><th>Owner</th><th>Status</th><th>Version</th><th>Date</th><th>Actions</th></tr></thead><tbody id="documentsTable">
            <?php if (empty($documents)): ?><tr><td colspan="7" class="empty-documents"><i class="fa fa-folder-open"></i><p>No documents are available in this view.</p></td></tr><?php endif; ?>
            <?php
            require_once __DIR__ . '/includes/ApprovalChain.php';
            require_once __DIR__ . '/includes/DocumentAccess.php';
            $chainSummaries = ApprovalChain::summaries(array_column($documents, 'id'));
            $viewerId = (int)($user['id'] ?? ($_SESSION['user_id'] ?? 0));
            $viewerIsAdmin = securityIsAdminRole($user['role'] ?? ($_SESSION['role'] ?? ''));
            ?>
            <?php foreach ($documents as $doc):
                $status = Dashboard::normalizeDocumentStatus($doc['status'] ?? '');
                $chainInfo = $chainSummaries[(int)$doc['id']] ?? null;
                $stageHint = ($chainInfo && $chainInfo['current'] !== null)
                    ? ($chainInfo['current'] >= $chainInfo['total']
                        ? ($chainInfo['total'] > 1 ? 'Final stage' : 'Awaiting approver')
                        : 'Stage ' . $chainInfo['current'] . ' of ' . $chainInfo['total'])
                    : '';
                $canDecideHere = !$chainInfo || $viewerIsAdmin || (int)$chainInfo['approver_id'] === $viewerId;
                $title = $doc['title'] ?? 'Untitled Document';
                $department = $doc['department_name'] ?? 'No Department';
                $owner = trim((string)($doc['owner_name'] ?? '')) ?: '-';
                $initial = strtoupper(substr($owner !== '-' ? $owner : 'U', 0, 1));
                $originalPath = trim((string)($doc['file_path'] ?? ''));
                $signedPath = trim((string)($doc['reviewed_file'] ?? ''));
                $path = $signedPath !== '' ? $signedPath : $originalPath;
                $parsed = parse_url($path, PHP_URL_PATH);
                $extension = strtolower(pathinfo($parsed ?: $path, PATHINFO_EXTENSION));
                $onlyOfficeExtensions = [
                    'pdf',
                    'doc','docx','docm','dot','dotx','dotm','odt','ott','rtf','txt',
                    'xls','xlsx','xlsm','xlsb','xlt','xltx','xltm','ods','ots','csv','tsv',
                    'ppt','pptx','pptm','pps','ppsx','ppsm','pot','potx','potm','odp','otp'
                ];
                $canOpenInOnlyOffice = in_array($extension, $onlyOfficeExtensions, true);
                // Files are served through file.php (access-checked), never directly.
                $url = DocumentAccess::fileUrl($path);
                $downloadUrl = DocumentAccess::fileUrl($path, true);
                $wordTypes = ['doc','docx','docm','dot','dotx','dotm','odt','ott','rtf','txt'];
                $cellTypes = ['xls','xlsx','xlsm','xlsb','xlt','xltx','xltm','ods','ots','csv','tsv'];
                $slideTypes = ['ppt','pptx','pptm','pps','ppsx','ppsm','pot','potx','potm','odp','otp'];
                if ($extension === 'pdf') $icon = 'fa-file-pdf pdf';
                elseif (in_array($extension, $wordTypes, true)) $icon = 'fa-file-word word';
                elseif (in_array($extension, $cellTypes, true)) $icon = 'fa-file-excel excel';
                elseif (in_array($extension, $slideTypes, true)) $icon = 'fa-file-powerpoint powerpoint';
                elseif (in_array($extension, ['jpg','jpeg','png','gif','webp'], true)) $icon = 'fa-file-image image';
                else $icon = 'fa-file';
            ?>
            <tr data-name="<?= htmlspecialchars(strtolower($title)) ?>" data-department="<?= htmlspecialchars(strtolower($department)) ?>" data-status="<?= htmlspecialchars($status) ?>">
                <td><div class="document-cell"><span class="file-tile"><i class="fa <?= htmlspecialchars($icon) ?>"></i></span><div><strong><?= htmlspecialchars($title) ?></strong><small><?= htmlspecialchars(strtoupper($extension ?: 'FILE')) ?></small></div></div></td>
                <td><?= htmlspecialchars($department) ?></td>
                <td><div class="owner-cell"><span class="owner-avatar"><?= htmlspecialchars($initial) ?></span><div class="owner-copy"><strong><?= htmlspecialchars($owner) ?></strong><?php if (!empty($doc['shared_by_name'])): ?><span class="owner-shared"><i class="fa fa-share-nodes"></i> Shared by <strong><?= htmlspecialchars($doc['shared_by_name']) ?></strong></span><?php else: ?><span class="owner-shared owner-original"><i class="fa fa-user"></i> Owner</span><?php endif; ?></div></div></td>
                <td><span class="status <?= htmlspecialchars($status) ?>"><?= htmlspecialchars(ucfirst($status)) ?></span><?php if ($stageHint !== ''): ?><small class="stage-hint" style="display:block;margin-top:4px;color:#64748b;font-size:12px" title="<?= htmlspecialchars('Waiting on ' . ($chainInfo['approver_name'] ?: 'approver')) ?>"><?= htmlspecialchars($stageHint) ?></small><?php endif; ?></td>
                <td><span class="version-pill">v<?= htmlspecialchars($doc['version'] ?? '1') ?></span></td>
                <td><?= !empty($doc['created_at']) ? date('d M Y', strtotime($doc['created_at'])) : '-' ?></td>
                <td class="actions-cell">
                    <?php if ($path !== ''): ?>
                        <a href="<?= htmlspecialchars($canOpenInOnlyOffice ? DocumentAccess::viewDocumentUrl((int)$doc['id']) : $url) ?>" target="_blank" rel="noopener" class="action view" title="View"><i class="fa fa-eye"></i></a>
                        <?php if ($canOpenInOnlyOffice && $status !== 'approved' && Permission::canEditDocument($doc)): ?><a href="<?= htmlspecialchars(rtrim(APP_URL,'/').'/document-editor.php?id='.(int)$doc['id']) ?>" target="_blank" rel="noopener" class="action edit" title="Edit in ONLYOFFICE"><i class="fa fa-pen-to-square"></i></a><?php endif; ?>
                        <a href="<?= htmlspecialchars($downloadUrl) ?>" class="action download" title="Download"><i class="fa fa-download"></i></a>
                    <?php endif; ?>
                    <?php if ($canApprove && $status === 'pending' && $canDecideHere): ?><button type="button" class="action approve" onclick="approveDocument(<?= (int)$doc['id'] ?>)" title="Approve"><i class="fa fa-check"></i></button><button type="button" class="action reject" onclick="rejectDocument(<?= (int)$doc['id'] ?>)" title="Reject"><i class="fa fa-times"></i></button><?php endif; ?>
                    <?php if ($chainInfo): ?><a href="review-document.php?id=<?= (int)$doc['id'] ?>" class="action track" title="Track approval progress"><i class="fa fa-route"></i></a><?php endif; ?>
                    <a href="document-history.php?id=<?= (int)$doc['id'] ?>" class="action history" title="History: who changed what, and when"><i class="fa fa-clock-rotate-left"></i></a>
                    <?php if (Permission::canShareDocument($doc)): ?><button type="button" class="action share" onclick="shareDocument(<?= (int)$doc['id'] ?>)" title="Share"><i class="fa fa-share"></i></button><?php endif; ?>
                    <?php if (Permission::canDeleteDocument($doc)): ?><button type="button" class="action delete" onclick='deleteDocument(<?= (int)$doc['id'] ?>, <?= json_encode($title, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP) ?>)' title="Move to Recycle Bin"><i class="fa fa-trash"></i></button><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr id="documentFilterEmpty" hidden><td colspan="7"><div class="filter-empty"><i class="fa fa-search"></i> No documents match the selected filters.</div></td></tr>
        </tbody></table></div>
    </section>
</div>
<script src="assets/js/documents.js"></script>
<?php include 'includes/footer.php'; ?>
