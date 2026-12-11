<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ApprovalChain.php';
require_once __DIR__ . '/includes/OnlyOfficeFiles.php';
Auth::protect();
ApprovalChain::ensureSchema();
$user = Auth::getCurrentUser();
$userId = (int)($user['id'] ?? 0);
$draftId = (int)($_GET['draft_id'] ?? 0);
$draftToken = trim((string)($_GET['draft_token'] ?? ''));
$draft = null;
$draftError = '';
$draftDepartments = [];
$draftShareUsers = [];
$draftApprovers = [];
$signedPdfReady = false;
if ($draftId > 0) {
    if (!preg_match('/^[a-f0-9]{64}$/i', $draftToken)) {
        $draftError = 'The draft access link is invalid.';
    } else {
        $draft = fetchRow("SELECT * FROM document_upload_drafts WHERE id = ? AND user_id = ? LIMIT 1", [$draftId, $userId]);
        if (!$draft || !hash_equals((string)$draft['draft_token'], $draftToken)) {
            $draft = null;
            $draftError = 'The draft was not found or you do not have access to it.';
        } elseif (strtolower((string)$draft['status']) !== 'draft') {
            $draftError = 'This draft is no longer available for finalization.';
            $draft = null;
        } elseif (strtotime((string)$draft['expires_at']) === false || strtotime((string)$draft['expires_at']) <= time()) {
            $draftError = 'This draft has expired. Please start a new upload.';
            $draft = null;
        } else {
            $decodedDepartments = json_decode((string)$draft['department_ids'], true);
            $decodedShareUsers = json_decode((string)($draft['share_user_ids'] ?? '[]'), true);
            $draftDepartments = is_array($decodedDepartments) ? array_map('intval', $decodedDepartments) : [];
            $draftShareUsers = is_array($decodedShareUsers) ? array_map('intval', $decodedShareUsers) : [];
            $decodedApprovers = json_decode((string)($draft['approver_ids'] ?? '[]'), true);
            $draftApprovers = is_array($decodedApprovers) ? array_values(array_map('intval', $decodedApprovers)) : [];
            $relativeSignedPath = str_replace('\\', '/', (string)($draft['signed_file_path'] ?? ''));
            $appRoot = realpath(__DIR__);
            $tempRoot = realpath(__DIR__ . '/uploads/documents/temp');
            if ($appRoot !== false && $tempRoot !== false && $relativeSignedPath !== '' && strpos($relativeSignedPath, 'uploads/documents/temp/') === 0) {
                $candidate = realpath(__DIR__ . '/' . $relativeSignedPath);
                if ($candidate !== false && strpos($candidate, $tempRoot . DIRECTORY_SEPARATOR) === 0 && is_file($candidate) && filesize($candidate) > 0) {
                    // The signed copy keeps the document's own format (docx, xlsx, pdf...).
                    $signedDraftExtension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
                    $signedPdfReady = in_array($signedDraftExtension, OnlyOfficeFiles::SIGNED_FORMATS, true)
                        && OnlyOfficeFiles::fileMatchesFormat($candidate, $signedDraftExtension);
                }
            }
        }
    }
}
$departments = fetchAll("SELECT id, name FROM departments ORDER BY name");
$users = fetchAll("SELECT id, CONCAT(first_name, ' ', last_name) AS name, email FROM users WHERE status = 'active' ORDER BY first_name");
$approverOptions = ApprovalChain::eligibleApprovers($userId);
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/navbar.php';
function uploadEscape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<link rel="stylesheet" href="assets/css/upload.css">
<style>
.approval-chain{margin-top:14px;padding:16px;border:1px solid #dbeafe;border-radius:10px;background:#f8fbff}
.approval-chain[hidden]{display:none}
.approval-chain-head strong{display:block;color:#1e3a8a;margin-bottom:4px}
.approval-chain-head small{display:block;color:#475569;line-height:1.5}
.approval-chain-picker{display:flex;gap:10px;margin:14px 0 10px;flex-wrap:wrap}
.approval-chain-picker select{flex:1;min-width:220px}
.chain-add-btn{border:0;border-radius:7px;padding:10px 16px;background:#2563eb;color:#fff;font-weight:600;cursor:pointer}
.chain-add-btn:hover{background:#1d4ed8}
.approval-chain-list{list-style:none;margin:0;padding:0;counter-reset:stage}
.approval-chain-list li{display:flex;align-items:center;gap:12px;padding:10px 12px;margin-bottom:8px;background:#fff;border:1px solid #e2e8f0;border-radius:8px}
.approval-chain-list .stage-no{flex:0 0 auto;min-width:64px;font-size:12px;font-weight:700;color:#2563eb;text-transform:uppercase}
.approval-chain-list li.final .stage-no{color:#16a34a}
.approval-chain-list .stage-person{flex:1}
.approval-chain-list .stage-person small{display:block;color:#64748b}
.approval-chain-list .stage-actions{display:flex;gap:4px}
.approval-chain-list .stage-actions button{border:1px solid #cbd5e1;background:#fff;border-radius:6px;width:32px;height:32px;cursor:pointer;color:#334155}
.approval-chain-list .stage-actions button:disabled{opacity:.35;cursor:default}
.approval-chain-list .stage-actions button.remove{color:#dc2626}
.approval-chain-empty{margin:6px 0 0;color:#64748b;font-size:13px}
</style>
<div class="upload-page">
  <div class="page-header upload-header">
    <div><span class="upload-eyebrow"><?= $draft ? 'Signing workflow' : 'Documents' ?></span><h1><?= $draft ? 'Finalize Document Upload' : 'Upload Document' ?></h1><p><?= $draft ? 'Review your saved document and complete the upload.' : 'Add a document, choose its destination and optionally share or request approval.' ?></p></div>
    <a class="upload-back" href="documents.php"><i class="fa fa-arrow-left"></i> Back to documents</a>
  </div>

  <div class="upload-layout">
    <main class="upload-container">
      <?php if ($draftError !== ''): ?>
        <div class="upload-alert danger" role="alert"><i class="fa fa-circle-exclamation"></i><div><strong>Draft unavailable</strong><p><?= uploadEscape($draftError) ?></p><a href="upload.php">Start a new upload</a></div></div>
      <?php endif; ?>
      <?php if ($draft): ?>
        <div class="upload-alert info" role="status"><i class="fa fa-file-signature"></i><div><strong>Saved signing draft</strong><p>Your original file is preserved. Review the signed copy below, then finalize the upload.</p></div></div>
        <?php if ($signedPdfReady): ?>
          <?php $signedDraftExtension = $signedDraftExtension ?? 'pdf'; ?><section class="signed-document-preview"><div class="upload-section-title"><span class="step-icon"><i class="fa <?= $signedDraftExtension === 'pdf' ? 'fa-file-pdf' : 'fa-file-signature' ?>"></i></span><div><h2>Signed <?= uploadEscape(strtoupper($signedDraftExtension)) ?> Document</h2><p><?= uploadEscape(basename((string)$draft['signed_file_path'])) ?></p></div></div><?php if ($signedDraftExtension === 'pdf'): ?><iframe title="Signed document preview" src="api/documents/draft-signed-file.php?draft_id=<?= (int)$draftId ?>&amp;draft_token=<?= rawurlencode($draftToken) ?>"></iframe><?php else: ?><p>Your signed document is kept in its original <strong>.<?= uploadEscape($signedDraftExtension) ?></strong> format, so approvers can keep editing it and add their own signatures. <a class="inline-link" href="document-editor.php?draft_id=<?= (int)$draftId ?>&amp;draft_token=<?= rawurlencode($draftToken) ?>"><i class="fa fa-pen-to-square"></i> Review it in the editor</a></p><?php endif; ?><a class="inline-link" href="api/documents/draft-signed-file.php?download=1&amp;draft_id=<?= (int)$draftId ?>&amp;draft_token=<?= rawurlencode($draftToken) ?>" target="_blank" rel="noopener"><i class="fa fa-download"></i> Download the signed copy</a></section>
        <?php else: ?>
          <div class="upload-alert warning"><i class="fa fa-triangle-exclamation"></i><div><strong>Signed copy required</strong><p>A valid signed copy has not been saved for this draft yet. Return to the editor and generate the signed copy before finalizing.</p><a href="document-editor.php?draft_id=<?= (int)$draftId ?>&amp;draft_token=<?= rawurlencode($draftToken) ?>">Return to document editor</a></div></div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (!$draftError): ?>
      <form id="uploadForm" enctype="multipart/form-data">
        <?php if ($draft): ?><input type="hidden" id="draftId" value="<?= (int)$draftId ?>"><input type="hidden" id="draftToken" value="<?= uploadEscape($draftToken) ?>"><?php endif; ?>

        <section class="upload-section">
          <div class="upload-section-title"><span class="step-icon">1</span><div><h2>Document details</h2><p>Name and describe the document.</p></div></div>
          <div class="form-group"><label for="title">Document Title <span class="required">*</span></label><input type="text" id="title" name="title" required maxlength="255" placeholder="Enter a clear document title" value="<?= uploadEscape($draft['title'] ?? '') ?>" <?= $draft && !$signedPdfReady ? 'readonly' : '' ?>></div>
          <div class="form-row"><div class="form-group"><label for="description">Description</label><textarea id="description" name="description" rows="5" placeholder="Briefly describe this document"><?= uploadEscape($draft['description'] ?? '') ?></textarea></div><div class="form-group"><label for="tags">Tags</label><input type="text" id="tags" name="tags" placeholder="e.g. finance, policy, quarterly" value="<?= uploadEscape($draft['tags'] ?? '') ?>"><small>Use descriptive tags to make the document easier to find.</small></div></div>
        </section>

        <section class="upload-section">
          <div class="upload-section-title"><span class="step-icon">2</span><div><h2>File</h2><p><?= $draft ? 'The original file is already saved in this draft.' : 'Choose the document you want to upload.' ?></p></div></div>
          <div class="form-group file-form-group"><label for="documentFile"><?= $draft ? 'Original File' : 'Select File' ?> <?= !$draft ? '<span class="required">*</span>' : '' ?></label><label class="file-upload" for="documentFile"><span class="file-upload-icon"><i class="fa fa-cloud-arrow-up"></i></span><span class="file-upload-copy"><strong><?= $draft ? 'Original file saved' : 'Choose a file to upload' ?></strong><small><?= $draft ? 'You do not need to select it again.' : 'Word, Excel, PowerPoint and PDF files (images too when uploading normally). All four can be signed in ONLYOFFICE.' ?></small></span><input type="file" id="documentFile" name="document" accept=".pdf,.doc,.docx,.docm,.dot,.dotx,.dotm,.odt,.ott,.rtf,.txt,.xls,.xlsx,.xlsm,.xlsb,.xlt,.xltx,.xltm,.ods,.ots,.csv,.tsv,.ppt,.pptx,.pptm,.pps,.ppsx,.ppsm,.pot,.potx,.potm,.odp,.otp,.jpg,.jpeg,.png,.gif,.webp,.xml,.md" <?= $draft ? '' : 'required' ?> <?= $draft ? 'disabled' : '' ?>></label><p id="fileName" class="selected-file"><?= $draft ? uploadEscape($draft['original_file_name']) : '' ?></p></div>
        </section>

        <section class="upload-section">
          <div class="upload-section-title"><span class="step-icon">3</span><div><h2>Access and routing</h2><p>Choose departments, sharing and approval options.</p></div></div>
          <div class="form-row"><div class="form-group"><label for="department">Departments <span class="required">*</span></label><select id="department" name="department_id[]" multiple required><?php foreach ($departments as $dept): ?><option value="<?= (int)$dept['id'] ?>" <?= in_array((int)$dept['id'], $draftDepartments, true) ? 'selected' : '' ?>><?= uploadEscape($dept['name']) ?></option><?php endforeach; ?></select><small>Hold CTRL (Windows) or CMD (Mac) to select multiple departments.</small></div><div class="form-group"><label for="shareUsers">Share With</label><select multiple id="shareUsers" name="shareUsers[]"><?php foreach ($users as $shareUser): ?><option value="<?= (int)$shareUser['id'] ?>" <?= in_array((int)$shareUser['id'], $draftShareUsers, true) ? 'selected' : '' ?>><?= uploadEscape($shareUser['name']) ?> (<?= uploadEscape($shareUser['email']) ?>)</option><?php endforeach; ?></select><small>Hold CTRL or CMD to select multiple users.</small></div></div>
          <label class="option-card" for="approval"><input type="checkbox" id="approval" name="approval" <?= !empty($draft['approval_requested']) ? 'checked' : '' ?>><span class="option-check"><i class="fa fa-check"></i></span><span><strong>Send for approval after upload</strong><small>Choose who approves this document and in which order.</small></span></label>

          <div class="approval-chain" id="approvalChain" <?= empty($draft['approval_requested']) ? 'hidden' : '' ?>>
            <div class="approval-chain-head">
              <strong><i class="fa fa-route"></i> Approval chain</strong>
              <small>The document goes to each approver in turn. The next person only receives it after the previous one approves. The last person is the <b>final approver</b>. Add between 1 and <?= (int) ApprovalChain::MAX_STAGES ?> approvers.</small>
            </div>
            <div class="approval-chain-picker">
              <select id="approverPicker" aria-label="Choose an approver">
                <option value="">Select an approver…</option>
                <?php foreach ($approverOptions as $approver): ?>
                  <option value="<?= (int)$approver['id'] ?>" data-label="<?= uploadEscape(trim($approver['name'])) ?>" data-meta="<?= uploadEscape(ucfirst((string)$approver['role']) . ($approver['department_name'] ? ' · ' . $approver['department_name'] : '')) ?>"><?= uploadEscape(trim($approver['name'])) ?> (<?= uploadEscape(ucfirst((string)$approver['role'])) ?><?= $approver['department_name'] ? ' · ' . uploadEscape($approver['department_name']) : '' ?>)</option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="chain-add-btn" id="addApproverButton"><i class="fa fa-plus"></i> Add stage</button>
            </div>
            <ol class="approval-chain-list" id="approvalChainList" data-max="<?= (int) ApprovalChain::MAX_STAGES ?>" data-initial="<?= uploadEscape(json_encode($draftApprovers)) ?>"></ol>
            <p class="approval-chain-empty" id="approvalChainEmpty">No approvers added yet.</p>
          </div>
        </section>

        <section class="upload-section final-section">
          <div class="upload-section-title"><span class="step-icon">4</span><div><h2><?= $draft ? 'Finalize' : 'Upload method' ?></h2><p><?= $draft ? 'Complete the saved signing workflow.' : 'Upload normally or sign the document first.' ?></p></div></div>
          <div class="form-group"><label for="uploadMode">How would you like to proceed?</label><select id="uploadMode" name="upload_mode" required <?= $draft ? 'disabled' : '' ?>><option value="normal" <?= !$draft ? 'selected' : '' ?>>Upload Normally</option><option value="sign" <?= $draft ? 'selected' : '' ?>>Sign Before Submitting</option></select><small id="uploadModeHelp"><?= $draft ? 'Finalize the saved signed copy when you are ready.' : 'Upload the document using the existing workflow.' ?></small></div>
          <div class="progress-container" aria-label="Upload progress"><div id="progressBar"></div></div>
          <div class="upload-actions">
          <?php if ($draft): ?>
            <button type="submit" class="upload-submit primary" id="finalizeUploadButton" <?= !$signedPdfReady ? 'disabled' : '' ?>><i class="fa fa-check"></i> Finalize Upload</button>
            <a class="upload-submit secondary" href="document-editor.php?draft_id=<?= (int)$draftId ?>&amp;draft_token=<?= rawurlencode($draftToken) ?>"><i class="fa fa-pen-to-square"></i> Return to Editor</a>
          <?php else: ?>
            <button type="submit" class="upload-submit primary" id="uploadDocumentButton"><i class="fa fa-upload"></i> Upload Document</button>
            <button type="button" class="upload-submit primary" id="signDocumentButton" style="display:none;"><i class="fa fa-pen-to-square"></i> Sign Document</button>
            <a class="upload-submit secondary" href="documents.php">Cancel</a>
          <?php endif; ?>
          </div>
        </section>
      </form>
      <?php endif; ?>
    </main>

    <?php if (!$draftError): ?><aside class="upload-help"><div class="help-card"><span class="help-icon"><i class="fa fa-circle-info"></i></span><h3><?= $draft ? 'Finalize checklist' : 'Upload checklist' ?></h3><ul><li><i class="fa fa-check"></i><span>Use a clear document title.</span></li><li><i class="fa fa-check"></i><span>Select the correct department.</span></li><li><i class="fa fa-check"></i><span>Choose recipients only when sharing is needed.</span></li><li><i class="fa fa-check"></i><span><?= $draft ? 'Confirm the signed copy before finalizing.' : 'Choose signing mode only when a signature is required.' ?></span></li></ul></div></aside><?php endif; ?>
  </div>
</div>
<script src="assets/js/upload.js"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
