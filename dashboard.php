<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/Dashboard.php';
require_once __DIR__ . '/includes/RecycleBin.php';

Auth::protect();

// Documents kept in the recycle bin for 30 days are deleted permanently.
RecycleBin::purgeExpiredIfDue();

$user = Auth::getCurrentUser();
$userId = (int)($user['id'] ?? 0);
$userRole = strtolower(trim((string)($user['role'] ?? 'user')));
$departmentId = (int)($user['department_id'] ?? 0);

if ($userId <= 0) {
    die('Invalid user session.');
}

if ($departmentId <= 0) {
    $row = fetchRow('SELECT department_id FROM users WHERE id = ? LIMIT 1', [$userId]);
    $departmentId = (int)($row['department_id'] ?? 0);
}

$isAdmin = in_array($userRole, ['admin', 'administrator'], true);
$isManager = $userRole === 'manager' || str_contains($userRole, 'manager');
$isManagerOrAdmin = $isAdmin || $isManager;

$stats = Dashboard::getStatistics($userId, $userRole, $departmentId);
$activity = Dashboard::getRecentActivity($userId, 100, $userRole, $departmentId);
$activityShown = 5;
$approvals = Dashboard::getPendingApprovals($userId, $userRole, $departmentId, 5);
$storage = Dashboard::getStorageUsage($userId);

$departmentMonthly = ['labels' => [], 'series' => []];
$statusChart = [];
$monthlyUploads = [];
$recentDocuments = [];
$uploaders = [];

if ($isManagerOrAdmin) {
    $departmentMonthly = Dashboard::getMonthlyDocumentsByDepartment($userRole, $departmentId, 12);
    // Same numbers as the cards (and the Documents page list).
    $statusChart = [
        ['status' => 'Approved', 'total' => (int)$stats['approved_documents']],
        ['status' => 'Pending', 'total' => (int)$stats['pending_documents']],
        ['status' => 'Rejected', 'total' => (int)$stats['rejected_documents']]
    ];
    $monthlyUploads = Dashboard::getMonthlyUploads($userRole, $departmentId);
    $recentDocuments = Dashboard::getRecentDocuments($userId, $userRole, $departmentId, 10);
    $uploaders = Dashboard::getTopUploaders($userRole, $departmentId);
}

include 'includes/header.php';
include 'includes/sidebar.php';
include 'includes/navbar.php';
?>
<link rel="stylesheet" href="assets/css/dashboard.css?v=2">
<div class="dashboard-page">
    <section class="welcome dashboard-hero">
        <div>
            <span class="eyebrow">Overview</span>
            <h1>Dashboard</h1>
            <p>Welcome back, <strong><?= htmlspecialchars(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))) ?></strong>. Here is your workspace at a glance.</p>
        </div>
        <div class="hero-actions">
            <a href="documents.php" class="dashboard-btn secondary"><i class="fas fa-folder-open"></i> Documents</a>
            <a href="upload.php" class="dashboard-btn primary"><i class="fas fa-plus"></i> Upload document</a>
        </div>
    </section>

    <section class="cards" aria-label="Dashboard statistics">
        <?php if ($isAdmin): ?>
            <?php $cards = [
                ['blue','fa-folder','Total Documents',$stats['total_documents']],
                ['green','fa-check-circle','Approved Documents',$stats['approved_documents']],
                ['orange','fa-clock','Pending Approval',$stats['pending_documents']],
                ['red','fa-times-circle','Rejected Documents',$stats['rejected_documents']],
                ['purple','fa-share-alt','Shared Documents',$stats['shared_documents']],
                ['cyan','fa-users','Active Users',$stats['users']],
                ['dark','fa-building','Departments',$stats['departments']]
            ]; ?>
        <?php elseif ($isManager): ?>
            <?php $cards = [
                ['blue','fa-folder','Department Documents',$stats['total_documents']],
                ['green','fa-check-circle','Department Approved',$stats['approved_documents']],
                ['orange','fa-clock','Department Pending',$stats['pending_documents']],
                ['red','fa-times-circle','Department Rejected',$stats['rejected_documents']],
                ['purple','fa-share-alt','Department Shared',$stats['shared_documents']],
                ['cyan','fa-users','Department Users',$stats['users']]
            ]; ?>
        <?php else: ?>
            <?php $cards = [
                ['blue','fa-folder','My Documents',$stats['total_documents']],
                ['green','fa-check-circle','Approved',$stats['approved_documents']],
                ['orange','fa-clock','My Pending',$stats['pending_documents']],
                ['red','fa-times-circle','Rejected',$stats['rejected_documents']],
                ['purple','fa-share-alt','Shared',$stats['shared_documents']],
                ['cyan','fa-inbox','Received',$stats['received_documents']]
            ]; ?>
        <?php endif; ?>

        <?php foreach ($cards as $card): ?>
            <div class="card <?= htmlspecialchars($card[0]) ?>" data-dashboard-stat="<?= htmlspecialchars(strtolower(str_replace(' ', '-', $card[2]))) ?>">
                <span class="card-icon"><i class="fas <?= htmlspecialchars($card[1]) ?>"></i></span>
                <div class="card-copy"><p><?= htmlspecialchars($card[2]) ?></p><h2><?= (int)$card[3] ?></h2></div>
            </div>
        <?php endforeach; ?>

        <a href="notifications.php" class="card yellow card-link" data-dashboard-stat="unread-notifications">
            <span class="card-icon"><i class="fas fa-bell"></i></span>
            <div class="card-copy"><p>Unread Notifications</p><h2><?= (int)$stats['notifications'] ?></h2></div>
            <i class="fas fa-arrow-right card-arrow"></i>
        </a>
        <div class="card dark" data-dashboard-storage>
            <span class="card-icon"><i class="fas fa-database"></i></span>
            <div class="card-copy"><p>My Storage</p><h2 class="storage-value"><?= htmlspecialchars($storage) ?></h2></div>
        </div>
    </section>

    <?php if ($isManagerOrAdmin): ?>
        <section class="dashboard-section">
            <div class="section-heading"><div><span class="eyebrow">Insights</span><h2>Document overview</h2></div></div>
            <div class="charts">
                <div class="chart-card"><div class="panel-title"><span><i class="fas fa-building"></i></span><div><h3><?= $isAdmin ? 'Documents per Month by Department' : 'Documents In My Department' ?></h3><p>Number of documents per month, last 12 months</p></div></div><div class="chart-wrap"><canvas id="departmentChart"></canvas></div></div>
                <div class="chart-card"><div class="panel-title"><span><i class="fas fa-chart-pie"></i></span><div><h3>Document Status</h3><p>Current workflow status</p></div></div><div class="chart-wrap"><canvas id="statusChart"></canvas></div></div>
                <div class="chart-card"><div class="panel-title"><span><i class="fas fa-chart-line"></i></span><div><h3>Monthly Uploads</h3><p><?= $isAdmin ? 'All departments, last 12 months' : 'Last 12 months' ?></p></div></div><div class="chart-wrap"><canvas id="uploadChart"></canvas></div></div>
            </div>
        </section>

        <section class="table-card recent-documents">
            <div class="section-heading"><div><span class="eyebrow">Latest files</span><h2><?= $isAdmin ? 'Recent Documents' : 'Recent Department Documents' ?></h2></div><a href="documents.php" class="text-link">View all <i class="fas fa-arrow-right"></i></a></div>
            <div class="table-responsive"><table><thead><tr><th>Document</th><th>Department</th><th>Uploaded By</th><th>Status</th><th>Date</th></tr></thead><tbody>
                <?php if (empty($recentDocuments)): ?><tr><td colspan="5"><div class="empty-state compact"><i class="fas fa-folder-open"></i><span>No recent documents found.</span></div></td></tr><?php endif; ?>
                <?php foreach ($recentDocuments as $doc): ?>
                    <tr><td><div class="document-name"><span class="file-icon"><i class="fas fa-file-alt"></i></span><strong><?= htmlspecialchars($doc['title'] ?? 'Untitled') ?></strong></div></td><td><?= htmlspecialchars($doc['department'] ?? '-') ?></td><td><?= htmlspecialchars($doc['uploaded_by'] ?? '-') ?></td><td><span class="badge <?= htmlspecialchars($doc['status'] ?? 'pending') ?>"><?= htmlspecialchars(ucfirst($doc['status'] ?? 'pending')) ?></span></td><td class="muted"><?= !empty($doc['created_at']) ? date('d M Y', strtotime($doc['created_at'])) : '-' ?></td></tr>
                <?php endforeach; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>

    <section class="dashboard-grid <?= $isManagerOrAdmin ? 'three-column' : 'two-column' ?>">
        <div class="table-card panel-card">
            <div class="section-heading"><div><span class="eyebrow">Timeline</span><h2>Recent Activity</h2></div></div>
            <?php if (empty($activity)): ?><div class="empty-state"><i class="fas fa-history"></i><span>No recent activity.</span></div><?php endif; ?>
            <div class="activity-list" id="activityList"><?php foreach ($activity as $activityIndex => $item): ?><div class="activity-item<?= $activityIndex >= $activityShown ? ' activity-extra' : '' ?>"<?= $activityIndex >= $activityShown ? ' hidden' : '' ?>><span class="activity-dot"><i class="fas fa-bolt"></i></span><div><strong><?= htmlspecialchars($item['user_name'] ?? 'User') ?></strong><p><?= htmlspecialchars($item['action'] ?? '') ?></p><small><?= !empty($item['created_at']) ? date('d M Y H:i', strtotime($item['created_at'])) : '-' ?></small></div></div><?php endforeach; ?></div>
            <?php if (count($activity) > $activityShown): ?>
                <button type="button" class="activity-toggle" id="activityToggle" aria-expanded="false" aria-controls="activityList"
                        data-more="Show all <?= count($activity) ?> activities" data-less="Show less">
                    <i class="fas fa-chevron-down"></i> <span>Show all <?= count($activity) ?> activities</span>
                </button>
            <?php endif; ?>
        </div>

        <div class="table-card panel-card">
            <div class="section-heading"><div><span class="eyebrow">Attention</span><h2><?= $isAdmin ? 'Pending Approvals' : ($isManager ? 'Department Pending' : 'My Pending Documents') ?></h2></div><?php if ($isManagerOrAdmin): ?><a href="approvals.php" class="text-link">View all <i class="fas fa-arrow-right"></i></a><?php endif; ?></div>
            <?php if (empty($approvals)): ?><div class="empty-state"><i class="fas fa-check-circle"></i><span>No pending documents.</span></div><?php endif; ?>
            <?php foreach ($approvals as $approval): ?><div class="approval-item"><div class="approval-copy"><span class="approval-icon"><i class="fas fa-file-signature"></i></span><div><strong><?= htmlspecialchars($approval['title'] ?? 'Untitled') ?></strong><p><?= htmlspecialchars($approval['department'] ?? '-') ?></p><small><?= htmlspecialchars($approval['uploaded_by'] ?? '-') ?></small></div></div><span class="mini-badge">Pending</span></div><?php endforeach; ?>
        </div>

        <?php if ($isManagerOrAdmin): ?>
            <div class="table-card panel-card"><div class="section-heading"><div><span class="eyebrow">Contributors</span><h2>Top Uploaders</h2></div></div><?php if (empty($uploaders)): ?><div class="empty-state"><i class="fas fa-users"></i><span>No upload activity found.</span></div><?php endif; ?><div class="uploader-list"><?php foreach ($uploaders as $person): $name=trim((string)($person['name'] ?? 'User')); ?><div class="uploader-item"><span class="avatar"><?= htmlspecialchars(strtoupper(substr($name,0,1))) ?></span><strong><?= htmlspecialchars($name) ?></strong><span class="count"><?= (int)($person['total'] ?? 0) ?></span></div><?php endforeach; ?></div></div>
        <?php endif; ?>
    </section>
</div>

<?php if ($isManagerOrAdmin): ?>
<script>
window.dashboardChartData = <?= json_encode([
    'departmentMonthLabels' => $departmentMonthly['labels'],
    'departmentSeries' => $departmentMonthly['series'],
    'statusLabels' => array_values(array_column($statusChart, 'status')),
    'statusValues' => array_map('intval', array_column($statusChart, 'total')),
    'uploadLabels' => array_values(array_column($monthlyUploads, 'month')),
    'uploadValues' => array_map('intval', array_column($monthlyUploads, 'total'))
], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
</script>
<?php endif; ?>
<script src="assets/js/dashboard.js?v=3"></script>
<?php include 'includes/footer.php'; ?>
