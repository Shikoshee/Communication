<?php
/*
|--------------------------------------------------------------------------
| View a document in ONLYOFFICE (read-only)
|--------------------------------------------------------------------------
|
|   view-document.php?id=DOCUMENT_ID        the document's current file
|   view-document.php?path=uploads/...      any stored file the user may see
|                                           (earlier version, stage copy,
|                                           chat attachment)
|
| Word, Excel, PowerPoint and PDF files open in the ONLYOFFICE viewer, so
| nothing is downloaded unless the user presses Download. Other files
| (images) are shown by the browser through file.php.
|
*/

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/DocumentAccess.php';
require_once __DIR__ . '/includes/DocumentHistory.php';
require_once __DIR__ . '/includes/OnlyOfficeFiles.php';
require_once __DIR__ . '/includes/Permission.php';

Auth::protect();

$user = Auth::getCurrentUser();
$userId = (int) ($user['id'] ?? 0);

function viewNotFound(string $message = 'Document not found.'): void
{
    http_response_code(404);
    exit(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
}

$documentId = (int) ($_GET['id'] ?? 0);
$title = '';
$resolved = null;
$editUrl = '';

if ($documentId > 0) {
    $document = fetchRow(
        'SELECT * FROM documents WHERE id = ? AND COALESCE(is_deleted, 0) = 0 LIMIT 1',
        [$documentId]
    );

    if (!$document || !DocumentAccess::canView($user, $document)) {
        viewNotFound();
    }

    // The current file: the signed copy when there is one, else the main file.
    $stored = trim((string) ($document['reviewed_file'] ?? '')) !== ''
        ? $document['reviewed_file']
        : $document['file_path'];

    $resolved = DocumentAccess::resolveFile($user, $stored);

    if (!$resolved) {
        // Fall back to the main file if the signed copy is gone.
        $resolved = DocumentAccess::resolveFile($user, $document['file_path'] ?? '');
    }

    $title = (string) ($document['title'] ?? '');

    $status = strtolower((string) ($document['status'] ?? ''));

    if ($status !== 'approved' && Permission::canEditDocument($document)) {
        $editUrl = DocumentAccess::basePath() . '/document-editor.php?id=' . $documentId;
    }
} else {
    $resolved = DocumentAccess::resolveFile($user, $_GET['path'] ?? '');
}

if (!$resolved) {
    viewNotFound('File not found.');
}

$path = $resolved['path'];
$fileType = strtolower(pathinfo($path, PATHINFO_EXTENSION));

// Not a document type ONLYOFFICE shows (e.g. an image): let the browser show it.
if (!DocumentAccess::opensInViewer($path)) {
    header('Location: ' . DocumentAccess::fileUrl($path));
    exit;
}

if ($title === '') {
    $title = $resolved['document']['title'] ?? $resolved['name'];

    if (strpos($path, 'uploads/documents/versions/') === 0) {
        $title .= ' (earlier version)';
    }
}

if (!empty($resolved['document_id'])) {
    DocumentHistory::logAccess(
        (int) $resolved['document_id'],
        $userId,
        'viewed',
        (strpos($path, 'uploads/documents/versions/') === 0 ? 'Earlier version: ' : '') . basename($path)
    );
}

$word = ['doc', 'docx', 'docm', 'dot', 'dotx', 'dotm', 'odt', 'ott', 'rtf', 'txt'];
$cell = ['xls', 'xlsx', 'xlsm', 'xlsb', 'xlt', 'xltx', 'xltm', 'ods', 'ots', 'csv', 'tsv'];
$slide = ['ppt', 'pptx', 'pptm', 'pps', 'ppsx', 'ppsm', 'pot', 'potx', 'potm', 'odp', 'otp'];

$documentType = in_array($fileType, $word, true) ? 'word'
    : (in_array($fileType, $cell, true) ? 'cell'
    : (in_array($fileType, $slide, true) ? 'slide' : 'pdf'));

$appBaseUrl = rtrim((string) ONLYOFFICE_PUBLIC_APP_URL, '/');
$docsBaseUrl = rtrim((string) ONLYOFFICE_DOCS_URL, '/');

if ($appBaseUrl === '' || $docsBaseUrl === '' || (string) ONLYOFFICE_JWT_SECRET === '') {
    http_response_code(500);
    exit('ONLYOFFICE is not configured.');
}

$expires = time() + ONLYOFFICE_LINK_TTL;
$fileUrl = $appBaseUrl . '/api/documents/view-file.php?path=' . rawurlencode($path) .
    '&expires=' . $expires . '&token=' . rawurlencode(signedLinkToken('view-file', [$path], $expires));

// Same key for the same file content, so ONLYOFFICE can reuse its cache.
$key = 'view-' . substr(sha1($path . '|' . filesize($resolved['absolute']) . '|' . filemtime($resolved['absolute'])), 0, 40);

$userName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: (string) ($user['username'] ?? 'User');

$config = [
    'documentType' => $documentType,
    'type' => 'desktop',
    'height' => '100%',
    'width' => '100%',
    'document' => [
        'fileType' => $fileType,
        'key' => $key,
        'title' => $title . '.' . $fileType,
        'url' => $fileUrl,
        'permissions' => [
            'edit' => false,
            'comment' => false,
            'review' => false,
            'fillForms' => false,
            'download' => true,
            'print' => true,
            'copy' => true
        ]
    ],
    'editorConfig' => [
        'mode' => 'view',
        'lang' => 'en',
        'user' => ['id' => (string) $userId, 'name' => $userName],
        'customization' => [
            'compactHeader' => true,
            'hideRightMenu' => true,
            'plugins' => false
        ]
    ]
];

$config['token'] = OnlyOfficeFiles::jwt($config, (string) ONLYOFFICE_JWT_SECRET);

$downloadUrl = DocumentAccess::fileUrl($path, true);
$e = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($title) ?> - View</title>
    <style>
        html, body { margin: 0; height: 100%; overflow: hidden; font-family: Arial, Helvetica, sans-serif; background: #f3f4f6; }
        .view-bar { height: 44px; display: flex; align-items: center; gap: 10px; padding: 0 14px; background: #1f2937; color: #fff; font-size: 14px; }
        .view-bar strong { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .view-bar span { opacity: .7; font-size: 12px; }
        .view-bar a { color: #fff; text-decoration: none; padding: 6px 12px; border-radius: 6px; background: rgba(255,255,255,.12); font-size: 13px; }
        .view-bar a:hover { background: rgba(255,255,255,.22); }
        .view-bar a.primary { background: #2563eb; }
        #viewer { height: calc(100% - 44px); }
        #viewer-error { display: none; margin: 30px; padding: 20px; border-radius: 8px; background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>

<div class="view-bar">
    <strong><?= $e($title) ?></strong>
    <span>Read-only</span>
    <?php if ($editUrl !== ''): ?>
        <a class="primary" href="<?= $e($editUrl) ?>">Edit</a>
    <?php endif; ?>
    <a href="<?= $e($downloadUrl) ?>">Download</a>
    <a href="javascript:window.close()" onclick="if (history.length > 1) { history.back(); return false; }">Close</a>
</div>

<div id="viewer"></div>
<div id="viewer-error" role="alert"></div>

<script src="<?= $e($docsBaseUrl . '/web-apps/apps/api/documents/api.js') ?>"></script>
<script>
(function () {
    "use strict";

    var config = <?= json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    try {
        if (typeof DocsAPI === "undefined") {
            throw new Error("ONLYOFFICE could not be reached.");
        }

        window.docViewer = new DocsAPI.DocEditor("viewer", config);
    } catch (error) {
        var box = document.getElementById("viewer-error");
        box.style.display = "block";
        box.textContent = "The document viewer could not start: " + error.message +
            " You can still use Download above.";
    }
})();
</script>
</body>
</html>
