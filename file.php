<?php
/*
|--------------------------------------------------------------------------
| file.php - the only way to download a stored file
|--------------------------------------------------------------------------
|
|   file.php?path=uploads/documents/xyz.pdf[&download=1]
|
| The uploads/ folder is blocked from the web (uploads/.htaccess). This
| script checks that the signed-in user is allowed to see the file, then
| streams it.
|
| A file is served when it is:
|   - a document's main file, signed copy or earlier version, or a signed
|     copy from an approval stage, and the user may see that document
|     (see includes/DocumentAccess.php); or
|   - a chat image or attachment, or a document attached in a chat, and
|     the user is a member of that conversation (see includes/Chat.php).
|
| Anything else returns 404, so the response never reveals whether a file
| exists.
|
*/

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/DocumentAccess.php';
require_once __DIR__ . '/includes/DocumentHistory.php';
require_once __DIR__ . '/includes/Chat.php';

Auth::protect();

ApprovalChain::ensureSchema();
DocumentHistory::ensureSchema();

$user = Auth::getCurrentUser();
$userId = (int)($user['id'] ?? 0);

function fileNotFound(): void
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('File not found.');
}

/*
|--------------------------------------------------------------------------
| Validate the requested path
|--------------------------------------------------------------------------
*/

$path = DocumentAccess::normalizePath($_GET['path'] ?? '');

if ($path === '' || $userId <= 0) {
    fileNotFound();
}

$uploadsRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads');
$absolutePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));

if (
    $uploadsRoot === false ||
    $absolutePath === false ||
    strpos($absolutePath, rtrim($uploadsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0 ||
    !is_file($absolutePath) ||
    !is_readable($absolutePath)
) {
    fileNotFound();
}

// Paths may be stored with a leading slash or Windows backslashes.
$variants = array_values(array_unique([
    $path,
    '/' . $path,
    str_replace('/', '\\', $path)
]));
$in = implode(',', array_fill(0, count($variants), '?'));

$allowed = false;
$downloadName = basename($path);

/*
|--------------------------------------------------------------------------
| 1. Document files (main file, signed copy, pre-signing version)
|--------------------------------------------------------------------------
*/

$documents = fetchAll(
    "SELECT id, title, file_name, file_path, reviewed_file, uploaded_by,
            department_id, reviewed_by, is_deleted
     FROM documents
     WHERE file_path IN ($in)
        OR reviewed_file IN ($in)
        OR pre_sign_file IN ($in)
        OR source_file IN ($in)",
    array_merge($variants, $variants, $variants, $variants)
);

/*
| Versions kept in the document history (uploads/documents/versions/...)
*/
foreach (fetchAll(
    "SELECT DISTINCT d.id, d.title, d.file_name, d.file_path, d.reviewed_file, d.uploaded_by,
            d.department_id, d.reviewed_by, d.is_deleted
     FROM document_history h
     INNER JOIN documents d ON d.id = h.document_id
     WHERE h.version_file IN ($in)",
    $variants
) as $row) {
    $documents[] = $row;
}

/*
|--------------------------------------------------------------------------
| 2. Signed copies kept for each approval stage
|--------------------------------------------------------------------------
*/

foreach (fetchAll(
    "SELECT d.id, d.title, d.file_name, d.file_path, d.reviewed_file, d.uploaded_by,
            d.department_id, d.reviewed_by, d.is_deleted
     FROM document_approval_steps s
     INNER JOIN documents d ON d.id = s.document_id
     WHERE s.signed_file IN ($in)",
    $variants
) as $row) {
    $documents[] = $row;
}

$accessedDocumentId = 0;

foreach ($documents as $document) {
    if (DocumentAccess::canView($user, $document)) {
        $allowed = true;
        $accessedDocumentId = (int)$document['id'];

        // Show the document's real name for its main file.
        $storedMain = DocumentAccess::normalizePath($document['file_path'] ?? '');
        $displayName = trim((string)($document['file_name'] ?? ''));

        if ($storedMain === $path && $displayName !== '' && strtolower(pathinfo($displayName, PATHINFO_EXTENSION)) === strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            $downloadName = $displayName;
        }

        break;
    }
}

/*
|--------------------------------------------------------------------------
| 3. Chat images and attachments (and documents attached in a chat)
|--------------------------------------------------------------------------
*/

if (!$allowed) {
    // Member of the conversation (two-person chat, group or department
    // channel); deleted messages no longer give access.
    $message = Chat::fileMessageForUser($user, $variants);

    if ($message) {
        $allowed = true;

        if (
            DocumentAccess::normalizePath($message['attachment_path'] ?? '') === $path &&
            trim((string)($message['attachment_name'] ?? '')) !== ''
        ) {
            $downloadName = (string)$message['attachment_name'];
        }
    }
}

if (!$allowed) {
    fileNotFound();
}

/*
| Record who opened which document file (at most once per 10 minutes).
*/
if ($accessedDocumentId > 0) {
    $isVersion = strpos($path, 'uploads/documents/versions/') === 0;

    DocumentHistory::logAccess(
        $accessedDocumentId,
        $userId,
        !empty($_GET['download']) ? 'downloaded' : 'viewed',
        ($isVersion ? 'Earlier version: ' : '') . basename($path)
    );
}

/*
|--------------------------------------------------------------------------
| Stream the file
|--------------------------------------------------------------------------
*/

// Release the session lock so other tabs are not blocked while downloading.
session_write_close();

$extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

$mimeType = 'application/octet-stream';

if (class_exists('finfo')) {
    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($absolutePath);

    if (is_string($detected) && $detected !== '') {
        $mimeType = $detected;
    }
}

// Only these open in the browser; everything else downloads.
$inlineTypes = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'txt' => 'text/plain; charset=UTF-8'
];

$forceDownload = !empty($_GET['download']);

if (isset($inlineTypes[$extension]) && !$forceDownload) {
    $mimeType = $inlineTypes[$extension];
    $disposition = 'inline';
} else {
    if (in_array($extension, ['html', 'htm', 'xhtml', 'svg', 'xml', 'js', 'mjs'], true) || stripos($mimeType, 'html') !== false) {
        $mimeType = 'application/octet-stream';
    }

    $disposition = 'attachment';
}

$downloadName = preg_replace('/[\x00-\x1F\x7F"\\\\]+/u', '', $downloadName);

if ($downloadName === '' || $downloadName === null) {
    $downloadName = 'download' . ($extension !== '' ? '.' . $extension : '');
}

$asciiName = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $downloadName);
$size = filesize($absolutePath);
$lastModified = filemtime($absolutePath);

if ($lastModified !== false) {
    $etag = '"' . sha1($path . '|' . $size . '|' . $lastModified) . '"';

    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }

    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mimeType);
header('Content-Disposition: ' . $disposition . '; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-cache');

if ($size !== false) {
    header('Content-Length: ' . $size);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}

readfile($absolutePath);
exit;
