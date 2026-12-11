<?php
/*
|--------------------------------------------------------------------------
| Work Chat
|--------------------------------------------------------------------------
|
| Two-person chats, groups and department channels. The page is filled and
| kept up to date by assets/js/chat.js through api/chat/.
|
|   communication.php?c=ID      open a conversation
|   communication.php?user=ID   open the chat with a person
|
*/

require_once "includes/config.php";
require_once "includes/auth.php";
require_once "includes/Chat.php";

Auth::protect();

Chat::ensureSchema();

$user = Auth::getCurrentUser();

$start = [
    'c' => (int) ($_GET['c'] ?? 0),
    'user' => (int) ($_GET['user'] ?? 0),
    'me' => (int) $user['id'],
    'maxUploadMb' => (int) floor(SystemSettings::maxUploadBytes() / 1048576),
    'reactions' => Chat::REACTIONS,
];

include "includes/header.php";
include "includes/sidebar.php";
include "includes/navbar.php";
?>
<link rel="stylesheet" href="assets/css/chat.css?v=2">

<div class="wc" id="workChat">

    <!-- Conversation list -->
    <aside class="wc-list" id="wcList">
        <div class="wc-list-head">
            <h2>Chats</h2>
            <div class="wc-list-actions">
                <button type="button" class="wc-icon" id="wcNewChat" title="New chat"><i class="fa fa-pen-to-square"></i></button>
                <button type="button" class="wc-icon" id="wcNewGroup" title="New group"><i class="fa fa-users"></i></button>
            </div>
        </div>

        <div class="wc-search">
            <i class="fa fa-search"></i>
            <input type="search" id="wcSearch" placeholder="Search chats and messages" autocomplete="off">
        </div>

        <div class="wc-tabs" role="tablist">
            <button type="button" class="active" data-filter="all">All</button>
            <button type="button" data-filter="unread">Unread</button>
            <button type="button" data-filter="groups">Groups</button>
        </div>

        <div class="wc-items" id="wcItems">
            <div class="wc-empty">Loading…</div>
        </div>
    </aside>

    <!-- Open conversation -->
    <section class="wc-main" id="wcMain">
        <div class="wc-placeholder" id="wcPlaceholder">
            <i class="fa fa-comments"></i>
            <h3>Work Chat</h3>
            <p>Choose a chat, or start a new one with a colleague or a group.</p>
        </div>

        <div class="wc-chat" id="wcChat" hidden>
            <header class="wc-chat-head">
                <button type="button" class="wc-icon wc-back" id="wcBack" title="Back"><i class="fa fa-arrow-left"></i></button>
                <div class="wc-avatar" id="wcHeadAvatar"></div>
                <div class="wc-head-text">
                    <strong id="wcHeadName"></strong>
                    <span id="wcHeadStatus"></span>
                </div>
                <div class="wc-head-actions">
                    <button type="button" class="wc-icon" id="wcFindInChat" title="Search in this chat"><i class="fa fa-magnifying-glass"></i></button>
                    <button type="button" class="wc-icon" id="wcInfo" title="Details"><i class="fa fa-circle-info"></i></button>
                </div>
            </header>

            <div class="wc-messages" id="wcMessages" aria-live="polite"></div>

            <button type="button" class="wc-jump" id="wcJump" hidden><i class="fa fa-arrow-down"></i> New messages</button>

            <div class="wc-reply-bar" id="wcReplyBar" hidden>
                <div><strong id="wcReplyName"></strong><span id="wcReplyText"></span></div>
                <button type="button" class="wc-icon" id="wcReplyCancel" title="Cancel"><i class="fa fa-xmark"></i></button>
            </div>

            <div class="wc-files" id="wcFilesBar" hidden></div>

            <form class="wc-composer" id="wcComposer" autocomplete="off">
                <button type="button" class="wc-icon" id="wcAttach" title="Attach files"><i class="fa fa-paperclip"></i></button>
                <button type="button" class="wc-icon" id="wcShareDoc" title="Share a document from the system"><i class="fa fa-file-lines"></i></button>
                <input type="file" id="wcFileInput" multiple hidden>
                <button type="button" class="wc-icon" id="wcEmoji" title="Emoji" aria-haspopup="true" aria-expanded="false"><i class="fa fa-face-smile"></i></button>
                <textarea id="wcInput" rows="1" maxlength="5000" placeholder="Type a message"></textarea>
                <button type="submit" class="wc-send" id="wcSend" title="Send (Enter)"><i class="fa fa-paper-plane"></i></button>
            </form>
            <div class="wc-emoji-panel" id="wcEmojiPanel" hidden role="dialog" aria-label="Emoji">
                <div class="wc-emoji-tabs" id="wcEmojiTabs"></div>
                <input type="search" class="wc-emoji-search" id="wcEmojiSearch" placeholder="Search emoji" autocomplete="off">
                <div class="wc-emoji-grid" id="wcEmojiGrid"></div>
            </div>
            <div class="wc-drop" id="wcDrop" hidden><i class="fa fa-cloud-arrow-up"></i> Drop files to send</div>
        </div>
    </section>

    <!-- Details panel -->
    <aside class="wc-panel" id="wcPanel" hidden>
        <div class="wc-panel-head">
            <strong>Details</strong>
            <button type="button" class="wc-icon" id="wcPanelClose" title="Close"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="wc-panel-body" id="wcPanelBody"></div>
    </aside>
</div>

<div class="wc-viewer" id="wcViewer" hidden>
    <button type="button" class="wc-viewer-close" id="wcViewerClose" title="Close">&times;</button>
    <img id="wcViewerImage" alt="">
</div>

<script>window.WORK_CHAT = <?= json_encode($start, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="assets/js/chat.js?v=2"></script>

<?php include "includes/footer.php"; ?>
