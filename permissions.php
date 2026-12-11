<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/Permission.php';

Auth::protect();

$user = Auth::getCurrentUser();
$userId = (int)($user['id'] ?? 0);
$userRole = strtolower(trim((string)($user['role'] ?? 'user')));
$canShare = Permission::canShare();

$isAdmin = in_array($userRole, ['admin', 'administrator'], true);
$isManager = ($userRole === 'manager' || str_contains($userRole, 'manager'));

if (!$isAdmin && !$isManager) {
    die('Access Denied.');
}

$departmentId = (int)($user['department_id'] ?? 0);
if ($departmentId <= 0) {
    $departmentRow = fetchRow(
        "SELECT department_id FROM users WHERE id = ? LIMIT 1",
        [$userId]
    );
    $departmentId = (int)($departmentRow['department_id'] ?? 0);
}

if ($isManager && $departmentId <= 0) {
    die('Your account is not assigned to a department.');
}

if ($isAdmin) {
    $totalUsers = countRows("SELECT id FROM users WHERE status = 'active'");
    $totalAdmins = countRows("SELECT id FROM users WHERE role IN ('admin', 'administrator')");
    $totalDepartments = countRows("SELECT id FROM departments");
    $usersWithPermissions = countRows("SELECT DISTINCT user_id FROM permissions");
} else {
    $totalUsers = countRows(
        "SELECT id FROM users WHERE department_id = ? AND status = 'active'",
        [$departmentId]
    );
    $totalAdmins = countRows(
        "SELECT id FROM users WHERE department_id = ? AND role IN ('admin', 'administrator')",
        [$departmentId]
    );
    $usersWithPermissions = countRows(
        "SELECT DISTINCT p.user_id
         FROM permissions p
         INNER JOIN users u ON u.id = p.user_id
         WHERE u.department_id = ?",
        [$departmentId]
    );
}

if ($isAdmin) {
    $documents = fetchAll("SELECT id, title FROM documents WHERE COALESCE(is_deleted, 0) = 0 ORDER BY title");
    $shareUsers = fetchAll(
        "SELECT id, first_name, last_name, email, department_id
         FROM users
         WHERE status = 'active'
         ORDER BY first_name, last_name"
    );
    $departments = fetchAll("SELECT id, name FROM departments ORDER BY name");
} else {
    $documents = fetchAll(
        "SELECT id, title FROM documents WHERE department_id = ? AND COALESCE(is_deleted, 0) = 0 ORDER BY title",
        [$departmentId]
    );
    $shareUsers = fetchAll(
        "SELECT id, first_name, last_name, email, department_id
         FROM users
         WHERE status = 'active' AND department_id = ?
         ORDER BY first_name, last_name",
        [$departmentId]
    );
    $departments = fetchAll(
        "SELECT id, name FROM departments WHERE id = ? ORDER BY name",
        [$departmentId]
    );
}

$managerDepartment = null;
if ($isManager) {
    $managerDepartment = fetchRow(
        "SELECT name FROM departments WHERE id = ? LIMIT 1",
        [$departmentId]
    );
}

include 'includes/header.php';
include 'includes/sidebar.php';
include 'includes/navbar.php';
?>

<link rel="stylesheet" href="assets/css/permissions.css">

<div class="permissions-page">
    <div class="page-header permissions-header">
        <div>
            <span class="permissions-eyebrow">Administration</span>
            <h1>Permissions Management</h1>
            <p>
                <?= $isAdmin
                    ? 'Control document permissions across the organization.'
                    : 'Manage document permissions for members of your department.' ?>
            </p>
        </div>
    </div>

    <div class="permission-cards">
        <div class="permission-card blue">
            <i class="fa fa-users"></i>
            <div>
                <h2><?= (int)$totalUsers ?></h2>
                <p><?= $isAdmin ? 'Total Users' : 'Department Users' ?></p>
            </div>
        </div>

        <div class="permission-card green">
            <i class="fa fa-user-shield"></i>
            <div>
                <h2><?= (int)$totalAdmins ?></h2>
                <p><?= $isAdmin ? 'Administrators' : 'Department Administrators' ?></p>
            </div>
        </div>

        <div class="permission-card permission-purple">
            <i class="fa fa-user-check"></i>
            <div>
                <h2><?= (int)$usersWithPermissions ?></h2>
                <p><?= $isAdmin ? 'Users With Permissions' : 'Department Users With Permissions' ?></p>
            </div>
        </div>

        <?php if ($isAdmin): ?>
            <div class="permission-card orange">
                <i class="fa fa-building"></i>
                <div>
                    <h2><?= (int)$totalDepartments ?></h2>
                    <p>Departments</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <section class="permission-legend">
        <h3><i class="fa fa-circle-info"></i> What each permission does</h3>
        <div class="legend-grid">
            <div><strong><i class="fa fa-eye"></i> View</strong><span>See every document of their own department. Everyone always sees their own uploads, documents shared with them and documents they are approving.</span></div>
            <div><strong><i class="fa fa-pen"></i> Edit</strong><span>Edit documents they can see in ONLYOFFICE. Their own uploads are always editable until approval locks them.</span></div>
            <div><strong><i class="fa fa-check-double"></i> Approve</strong><span>Approve documents of their department (the Approvals page). Anyone picked as an approver can still approve that document.</span></div>
            <div><strong><i class="fa fa-trash"></i> Delete</strong><span>Move documents to the recycle bin, restore them and delete them permanently: their own uploads (managers: their department).</span></div>
            <div><strong><i class="fa fa-share-nodes"></i> Share</strong><span>Share any document they can see with other people.</span></div>
        </div>
        <p class="legend-note">Administrators always have every permission. Managers can change the permissions of ordinary users in their department, not of other managers, administrators or themselves.</p>
    </section>

    <section class="permission-container">
        <div class="table-header">
            <div>
                <h3><?= $isAdmin ? 'User Access Permissions' : 'Department Member Permissions' ?></h3>

                <?php if ($isManager): ?>
                    <p class="permission-scope">
                        <i class="fa fa-building"></i>
                        Managing permissions for:
                        <strong><?= htmlspecialchars($managerDepartment['name'] ?? 'Your Department', ENT_QUOTES, 'UTF-8') ?></strong>
                    </p>
                <?php endif; ?>
            </div>

            <button type="button" class="add-user-btn" onclick="loadPermissions()">
                <i class="fa fa-refresh"></i>
                Refresh Permissions
            </button>
        </div>

        <div class="permission-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Department</th>
                        <th>View</th>
                        <th>Edit</th>
                        <th>Approve</th>
                        <th>Delete</th>
                        <th>Share</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="permissionsTable"></tbody>
            </table>
        </div>
    </section>

    <?php if ($isAdmin || $isManager): ?>
        <section class="share-container">
            <div class="share-header">
                <h3>Access to a Single Document</h3>
                <p>Give chosen people View, Edit or Share access to one document, without changing their overall permissions.</p>
            </div>

            <div class="share-box">
                <div class="share-field">
                    <label for="documentSelect">Select Document</label>
                    <select id="documentSelect">
                        <option value="">Select Document</option>
                        <?php foreach ($documents as $doc): ?>
                            <option value="<?= (int)$doc['id'] ?>">
                                <?= htmlspecialchars($doc['title'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="share-field">
                    <label for="userSelect">Allow Access To</label>
                    <select id="userSelect" multiple>
                        <?php foreach ($shareUsers as $shareUser): ?>
                            <?php
                            $shareUserName = trim(
                                ($shareUser['first_name'] ?? '') . ' ' .
                                ($shareUser['last_name'] ?? '')
                            );
                            ?>
                            <option value="<?= (int)$shareUser['id'] ?>">
                                <?= htmlspecialchars($shareUserName, ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($shareUser['email'])): ?>
                                    (<?= htmlspecialchars($shareUser['email'], ENT_QUOTES, 'UTF-8') ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Hold CTRL on Windows or CMD on Mac to select multiple users.</small>
                </div>

                <div class="permission-options">
                    <label><input type="checkbox" id="shareView"> Can View</label>
                    <label><input type="checkbox" id="shareEdit"> Can Edit</label>
                    <label><input type="checkbox" id="shareShare"> Can Share</label>
                </div>

                <div id="documentAccessList" class="document-access-list" hidden></div>

                <div class="share-actions">
                    <button type="button" class="save-btn" onclick="saveSharing()">
                        <i class="fa fa-save"></i>
                        Save Permissions
                    </button>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>

<style>
.permission-legend{margin:18px 0;padding:16px 18px;border-radius:12px;border:1px solid rgba(127,127,127,.22)}
.permission-legend h3{margin:0 0 12px;font-size:16px}
.legend-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}
.legend-grid div{display:flex;flex-direction:column;gap:4px;font-size:13px;padding:10px 12px;border-radius:8px;background:rgba(127,127,127,.07)}
.legend-grid span{opacity:.8;line-height:1.4}
.legend-note{margin:12px 0 0;font-size:12px;opacity:.75}
.permission-toggle{width:18px;height:18px;cursor:pointer;accent-color:#2563eb}
.permission-toggle:disabled{cursor:not-allowed;opacity:.55}
.permission-always{font-size:12px;opacity:.7}
.permission-locked{font-size:12px;opacity:.6}
.document-access-list{margin-top:14px;border:1px solid rgba(127,127,127,.22);border-radius:10px;padding:12px}
.document-access-list h4{margin:0 0 8px;font-size:14px}
.document-access-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px dashed rgba(127,127,127,.25);font-size:13px}
.document-access-row:last-child{border-bottom:0}
.access-chip{display:inline-block;margin-left:4px;padding:1px 8px;border-radius:999px;background:rgba(37,99,235,.14);color:#2563eb;font-size:11px}
.document-access-row button{border:0;background:rgba(220,38,38,.12);color:#dc2626;border-radius:7px;padding:5px 10px;cursor:pointer;font-size:12px}
</style>

<script src="assets/js/permissions.js?v=3"></script>

<?php include 'includes/footer.php'; ?>
