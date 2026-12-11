<?php

require_once 'includes/config.php';
require_once 'includes/auth.php';

Auth::protect();

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    die('Invalid department.');
}
if ($isManager && $id !== $userDepartmentId) {
    die('You can only view your assigned department.');
}

$department = fetchRow(
    "SELECT *
     FROM departments
     WHERE id = ?",
    [$id]
);

if (!$department) {
    die('Department not found.');
}

/*
|--------------------------------------------------------------------------
| Manager
|--------------------------------------------------------------------------
*/

$manager = fetchRow(
    "
    SELECT
        first_name,
        last_name,
        email
    FROM users
    WHERE department_id = ?
    AND LOWER(role) LIKE '%manager%'
    LIMIT 1
    ",
    [$id]
);

$managerName = $manager
    ? trim(
        ($manager['first_name'] ?? '') .
        ' ' .
        ($manager['last_name'] ?? '')
    )
    : '-';

/*
|--------------------------------------------------------------------------
| Administrator
|--------------------------------------------------------------------------
*/

$admin = fetchRow(
    "
    SELECT
        first_name,
        last_name,
        email
    FROM users
    WHERE department_id = ?
    AND (
        LOWER(role) = 'admin'
        OR LOWER(role) = 'administrator'
    )
    LIMIT 1
    ",
    [$id]
);

$adminName = $admin
    ? trim(
        ($admin['first_name'] ?? '') .
        ' ' .
        ($admin['last_name'] ?? '')
    )
    : '-';

/*
|--------------------------------------------------------------------------
| Employees
|--------------------------------------------------------------------------
*/

$employees = fetchAll(
    "
    SELECT *
    FROM users
    WHERE department_id = ?
    ORDER BY first_name, last_name
    ",
    [$id]
);

/*
|--------------------------------------------------------------------------
| Documents
|--------------------------------------------------------------------------
*/

$documents = fetchAll(
    "
    SELECT *
    FROM documents
    WHERE department_id = ?
    AND is_deleted = 0
    ORDER BY created_at DESC
    ",
    [$id]
);

/*
|--------------------------------------------------------------------------
| Activity
|--------------------------------------------------------------------------
*/

$activities = fetchAll(
    "
    SELECT
        a.*,
        CONCAT(
            u.first_name,
            ' ',
            u.last_name
        ) AS user_name
    FROM activity_logs a
    LEFT JOIN users u
        ON u.id = a.user_id
    WHERE a.department_id = ?
    ORDER BY a.created_at DESC
    LIMIT 20
    ",
    [$id]
);

include 'includes/header.php';
include 'includes/sidebar.php';
include 'includes/navbar.php';

?>

<link rel="stylesheet"
      href="assets/css/departments-view.css">

<div class="department-view-page">

<div class="department-view-header">

    <div>

        <span class="department-eyebrow">
            Department
        </span>

        <h1>
            <?= htmlspecialchars(
                $department['name']
            ) ?>
        </h1>

        <p>
            Department overview and activity.
        </p>

    </div>

</div>
<div class="department-overview">

    <div class="overview-card">

        <h2>
            <?= count($employees) ?>
        </h2>

        <p>
            Employees
        </p>

    </div>

    <div class="overview-card">

        <h2>
            <?= count($documents) ?>
        </h2>

        <p>
            Documents
        </p>

    </div>

    <div class="overview-card">

        <h2>
            Active
        </h2>

        <p>
            Status
        </p>

    </div>

</div>
<!-- =====================================================
     TABS
===================================================== -->

<div class="department-tabs">

    <button
        type="button"
        class="tab-btn active"
        data-tab="overview">
        Overview
    </button>

    <button
        type="button"
        class="tab-btn"
        data-tab="employees">
        Employees
    </button>

    <button
        type="button"
        class="tab-btn"
        data-tab="documents">
        Documents
    </button>

    <button
        type="button"
        class="tab-btn"
        data-tab="activity">
        Activity
    </button>

</div>
<!-- =====================================================
     OVERVIEW
===================================================== -->


 <div
    id="overview"
    class="tab-content active"
>

    <h3 class="section-title">
        Department Information
    </h3>

    <div class="department-info-grid">

        <div class="info-card">

            <span class="info-label">
                Department
            </span>

            <strong>
                <?= htmlspecialchars(
                    $department['name']
                ) ?>
            </strong>

        </div>

        <div class="info-card">

            <span class="info-label">
                Manager
            </span>

            <strong>
                <?= htmlspecialchars(
                    $managerName ?? '-'
                ) ?>
            </strong>

        </div>

        <div class="info-card">

            <span class="info-label">
                Administrator
            </span>

            <strong>
                <?= htmlspecialchars(
                    $adminName ?? '-'
                ) ?>
            </strong>

        </div>

        <div class="info-card">

            <span class="info-label">
                Status
            </span>

            <strong>
                <?= htmlspecialchars(
                    ucfirst(
                        $department['status']
                    )
                ) ?>
            </strong>

        </div>

    </div>

</div>

<!-- =====================================================
     EMPLOYEES
===================================================== -->

<div
    id="employees"
    class="tab-content"
>

    <h3 class="section-title">
        Department Employees
    </h3>

    <table class="employee-table">

        <thead>

            <tr>

                <th>Name</th>

                <th>Email</th>

                <th>Role</th>

            </tr>

        </thead>

        <tbody>

        <?php foreach ($employees as $employee): ?>

            <?php
            $employeeName =
                trim(
                    ($employee['first_name'] ?? '')
                    . ' ' .
                    ($employee['last_name'] ?? '')
                );

            $initial =
                strtoupper(
                    substr(
                        $employeeName ?: 'U',
                        0,
                        1
                    )
                );
            ?>

            <tr>

                <td>

                    <div class="employee-name">

                        <div class="employee-avatar">
                            <?= $initial ?>
                        </div>

                        <div>

                            <strong>
                                <?= htmlspecialchars(
                                    $employeeName
                                ) ?>
                            </strong>

                        </div>

                    </div>

                </td>

                <td>

                    <?= htmlspecialchars(
                        $employee['email']
                    ) ?>

                </td>

                <td>

                    <span class="employee-role">

                        <?= htmlspecialchars(
                            ucfirst(
                                $employee['role']
                                ?? 'User'
                            )
                        ) ?>

                    </span>

                </td>

            </tr>

        <?php endforeach; ?>

        </tbody>

    </table>

</div>

<!-- =====================================================
     DOCUMENTS
===================================================== -->

<div
    id="documents"
    class="tab-content"
>

    <h3 class="section-title">
        Department Documents
    </h3>

    <div class="document-list">

        <?php foreach ($documents as $document): ?>

            <div class="document-item">

                <div>

                    <strong>
                        <?= htmlspecialchars(
                            $document['title']
                        ) ?>
                    </strong>

                    <small>

                        <?= date(
                            "d M Y",
                            strtotime(
                                $document['created_at']
                            )
                        ) ?>

                    </small>

                </div>

                <a
                    href="view-document.php?id=<?= (int)$document['id'] ?>"
                    class="document-action"
                >

                    View

                </a>

            </div>

        <?php endforeach; ?>

    </div>

</div>

<!-- =====================================================
     ACTIVITY
===================================================== -->

<div
    id="activity"
    class="tab-content"
>

    <h3 class="section-title">
        Recent Activity
    </h3>

    <div class="timeline">

        <?php foreach ($activities as $activity): ?>

            <div class="timeline-item">

                <div class="timeline-dot"></div>

                <div class="timeline-content">

                    <strong>

                        <?= htmlspecialchars(
    $activity['user_name']
    ?? 'System'
) ?>

                    </strong>

                    <p>

                        <?= htmlspecialchars(
                            $activity['activity']
                        ) ?>

                    </p>

                    <small>

                        <?= date(
                            "d M Y H:i",
                            strtotime(
                                $activity['created_at']
                            )
                        ) ?>

                    </small>

                </div>

            </div>

        <?php endforeach; ?>

    </div>





</div>

</div>

<script src="assets/js/departments-view.js"></script>

<?php include "includes/footer.php"; ?>