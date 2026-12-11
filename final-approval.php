<?php
/*
 * Retired: the old fixed two-stage (manager -> final approver) workflow was
 * replaced by the multi-stage approval chain (includes/ApprovalChain.php).
 * Approvers now work from approvals.php and review-document.php.
 * This file can be deleted.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

Auth::protect();

$id = (int)($_GET['id'] ?? 0);

header('Location: ' . ($id > 0 ? 'review-document.php?id=' . $id : 'approvals.php'));
exit;
