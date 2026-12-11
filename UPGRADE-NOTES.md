# Upgrade notes - 30 Nov 2026

## Multi-stage approval chain

- On **Upload**, tick *Send for approval* and add approvers in order
  (1 to 10). The last person is the **final approver**.
- The document goes to stage 1 only. When that person approves (after signing),
  it moves to stage 2, and so on. After the final approval it becomes
  **Approved**. A rejection at any stage stops the chain and notifies the
  uploader and everyone who already approved.
- Each approver signs on top of the previous signatures (the signed PDF from
  one stage is the file the next approver opens).
- Admins can act on any stage on the assigned approver's behalf (recorded).
- Anyone can be an approver (not only managers). Approvers see the
  **Approvals** menu while something is waiting on them. Uploaders see their
  documents' progress there too.
- Documents submitted before this change keep the old department/manager rules.
- The database table `document_approval_steps` and two columns
  (`documents.pre_sign_file`, `document_upload_drafts.approver_ids`) are
  created automatically on first use. The SQL is in `migrations/` if you
  prefer to run it yourself.

## Things you need to do by hand

1. **Rotate the ONLYOFFICE secret.** The old one was in `config.php` and in
   `Communication.zip`. Generate a new one in ONLYOFFICE Docs Cloud and paste it
   into `includes/secrets.php`.
2. **Delete these files** (they are blocked by `.htaccess` for now):
   `Communication.zip`, `communication_system.sql`, `debug_upload.txt`,
   `test.php`, `test-signing.php`, `appcheck.php`, `configcheck.php`,
   `dbportcheck.php`, `healthcheck.php`, `onlyoffice-test.php`,
   `api/documents/editor-test.php`, `api/documents/editor-file-test.php`,
   `api/documents/generate-signed-copy.backup.php`,
   `api/documents/editor-access.log`, the two `.docx` files in the root,
   `manager-review.php`, `final-approval.php`, `includes/api/`,
   `includes/ApprovalWorkflow.php`, `includes/ApprovalNotification.php`,
   the empty `api/*.php` stubs, and the old `lo_profile_*` / `conversion_*`
   folders under `uploads/documents/signed*`.
3. **Use a dedicated MySQL user**: run `migrations/2026_11_30_db_user.sql`
   and put the credentials in `includes/secrets.php`. Set a root password.
4. **Tunnel address**: when the Cloudflare URL changes, update
   `ONLYOFFICE_PUBLIC_APP_URL` in `includes/secrets.php` and the CORS line in
   `.htaccess`.
5. Never zip or copy `includes/secrets.php` with the project.

## Security changes (summary)

- User, department, settings and backup APIs check the caller's role.
- Uploads: file-type allow-list, random stored names, no script execution in
  `uploads/`, no directory listings.
- Backups, `includes/`, `vendor/`, `migrations/` are not reachable from the web.
- CSRF token on every POST (added automatically by `assets/js/csrf.js`).
- Sessions: HttpOnly/SameSite cookies, new ID at login, 30-minute idle
  timeout, role/status re-checked on every request, temporary passwords must
  be changed at first sign-in.
- ONLYOFFICE callbacks must carry a valid JWT; file links expire after 12 h.
- Approved documents are locked (view-only in the editor).
- **Uploaded files are private.** `uploads/` refuses every direct request.
  All links now go through `file.php?path=...`, which checks that the
  signed-in user may see the document (uploader, admins, people it is shared
  with, managers of its department, its approvers) or, for chat images and
  attachments, that they are one of the two people in the conversation.
  Old links such as `/communication/uploads/documents/x.pdf` that were saved
  or bookmarked will stop working; open the file from the app instead.

## Editing and signing by every approver, document history, approvals open to all

- **Working copy.** Each document now keeps an editable copy (`documents.source_file`,
  docx/xlsx/pptx/pdf) next to the signed PDF (`file_path`). When an approver signs,
  the plugin exports both the PDF and the edited source, so the next approver opens
  a file that still contains the earlier text and signatures and can add their own
  text and signature. Only the approver of the current stage (or an admin) can save
  changes while a document is pending; other saves are refused and recorded.
- **Document history** (`document-history.php?id=…`, the clock icon in the
  documents list, Approvals page and Review page). Records uploads, editor opens,
  saves (lines added/removed, images/signatures added, who edited and when),
  signed copies, approvals, rejections, shares, views and downloads, with user,
  time and IP. Every saved version is kept under
  `uploads/documents/versions/<id>/` with its SHA-256 fingerprint. History starts
  from this update; earlier activity was not recorded.
- **Approvals page for everyone.** Any user can be chosen as an approver, so the
  Approvals link shows for all users, with a red badge for documents waiting on
  them. People who can see a document but are not its current approver get a
  read-only review page.
- Schema is created automatically on first use; `migrations/2026_12_01_document_history.sql`
  is the same change for reference.
- The ONLYOFFICE container must keep `ALLOW_PRIVATE_IP_ADDRESS=true` so it can send
  the edited copy back to the app over the LAN.
- Documents already part-way through a chain whose only file is a PDF: the next
  approver edits that PDF; a working copy is kept from the next signing onward.

## Signed documents keep their original format

- Signing no longer converts a document to PDF. A Word file stays .docx, a
  spreadsheet .xlsx, a presentation .pptx (and a PDF stays a PDF). The signed
  file is both the main document and the file the next approver edits.
- Signature plugin 1.3.0: close and reopen any open editor tabs.
- Documents that were already turned into PDFs are switched back to their
  editable copy automatically the first time the app runs after this update
  (when that copy exists). The PDFs stay available in each document's history.

## Notifications and document counts

- Notifications are sent for: new documents (to the people the document is
  shared with on upload and to the managers of its departments), new mail
  (including replies and forwards), chat messages, approval requests, stage
  and final approvals, rejections, and documents shared with you.
- The notifications table's `type` column is changed to a plain text column
  (it was an ENUM that rejected "message" and "rejection"), and a `link`
  column is added. This happens automatically on first use.
- The bell dropdown now loads on every page, shows an icon per kind, pops up
  new notifications, and opens the related page when clicked. The
  Notifications page can be filtered by kind.
- Document counts (Documents page and Dashboard cards): admins count every
  document in every department, managers count their department, users
  count only the documents they uploaded ("Received" counts documents
  shared with them).
- Dashboard chart for admins: documents per month for the last 12 months,
  one colour per department. Managers see the same chart for their
  department.

## Recycle bin: permanent deletion after 30 days

- Documents stay in the recycle bin for 30 days (`RecycleBin::RETENTION_DAYS`)
  and are then deleted permanently: their records, signed copies, editable
  copy and saved versions. This runs automatically (at most once an hour)
  when the Documents page, Dashboard or Recycle Bin is opened.
- To run it even when nobody uses the app, add a daily task in Windows Task
  Scheduler: `C:\xampp\php\php.exe C:\xampp\htdocs\Communication\tools\purge-recycle-bin.php`
- The Recycle Bin page shows how many days are left for each item, and has
  Restore, Delete permanently and Empty Recycle Bin.
- Admins see every deleted document, managers their department's, users
  their own.

## Permissions now apply across the system

- View: see every document of the user's own department.
- Edit: edit documents they can see in ONLYOFFICE.
- Approve: approve documents of their department.
- Delete: move to the recycle bin, restore, delete permanently (own
  uploads; managers their department).
- Share: share documents they can see.
- "Access to a Single Document" on the Permissions page now really gives
  View/Edit/Share on that document, and lists who has access with Remove.
- Managers can only change the permissions of ordinary users in their
  department (not themselves, other managers or admins).
- The documents page no longer refuses users without the View permission;
  they see their own documents, documents shared with them and documents
  they are approving.

## Security settings, two-step verification and password expiry

- **Settings page** (administrators): Security, Documents, Notifications, Backup and Audit Logs. Every user sees "My Account" (password and two-step status). Organization, SMTP and Appearance were removed because nothing in the system used them.
- **Password expiry**: 30 days by default (Settings > Security). After that, users can only open the Change Password page until they choose a new password. Existing users' 30 days start from the moment this update first runs. A reminder bar appears 5 days before expiry.
- **Password rules**: minimum length (8) and letters + numbers, enforced on change.
- **Sign-in lockout**: 5 failed attempts lock the account for 15 minutes. Admins unlock from Settings > Security > Users (or Reset password).
- **Two-step verification**: authenticator app codes (Google/Microsoft Authenticator, Authy), 8 one-time recovery codes. Modes: off, optional (default), required for admins and managers, required for everyone. Users set it up at Two-step Verification in the sidebar or profile menu. Admins reset it for a lost phone from Settings > Security > Users.
- **Notifications**: each kind (documents, mail, messages, approvals, rejections, sharing) can be switched off.
- **Documents**: upload size, allowed file types and recycle-bin retention are set in Settings > Documents.
- The server clock must be correct for authenticator codes to work.
- New database columns on `users` are added automatically on first load.

## Work Mail and Work Chat rebuilt (real e-mail and chat behaviour)

**Work Mail** (mail/index.php, api/mail/box.php + do.php, includes/Mail.php)
- Several recipients with To, Cc and Bcc; whole departments can be added as recipients. Bcc names are only shown to the sender.
- Conversation threads (replies grouped with the original), Reply, Reply all, Forward (with the original attachments).
- Formatting (bold, italic, lists, quotes, links, alignment) and a personal signature. Bodies are cleaned on the server: no scripts, styles, frames or outside images.
- Folders: Inbox, Starred, Important, Sent, Drafts (auto-saved), Archive, All mail, Trash (emptied after 30 days); own labels; filters for unread and attachments; search; pages of 25.
- Attachments stay in storage/mail/attachments and are only served to the sender and recipients of sent mail.
- Old pages (view.php, compose.php, sent.php, drafts.php, trash.php) redirect to the new page; old api/mail endpoints are retired.

**Work Chat** (communication.php, api/chat/*, includes/Chat.php)
- Two-person chats, named groups (admins add/remove people, rename) and an automatic channel for each department.
- Sent / delivered / seen ticks, "typing…", online and last seen.
- Reply to a message, edit (24 hours) or delete your own messages, reactions, search, mute.
- Any file type except programs and scripts (size limit from Settings > Documents), drag and drop, paste images, share system documents.
- Every chat request checks that the user belongs to the conversation (the old api/communication endpoints did not and are retired). Files are served by file.php only to members.

**Sessions**: automatic background refreshes (chat, notifications) no longer count as activity, so the inactivity sign-out works while those pages are open.

New tables/columns are added automatically on first use.
