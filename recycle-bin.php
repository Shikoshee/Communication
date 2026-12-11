<?php

require_once "includes/config.php";
require_once "includes/auth.php";
require_once "includes/Permission.php";
require_once "includes/RecycleBin.php";

Auth::protect();

$user = Auth::getCurrentUser();

if (!$user) {
    die("Authentication required.");
}

RecycleBin::purgeExpiredIfDue();

$retentionDays = RecycleBin::days();

include "includes/header.php";
include "includes/sidebar.php";
include "includes/navbar.php";

?>

<link rel="stylesheet" href="assets/css/documents.css">

<div class="page-header rb-header">

    <div>
        <h1><i class="fa fa-trash"></i> Recycle Bin</h1>
        <p>
            Deleted documents are kept here for <strong><?= (int) $retentionDays ?> days</strong>.
            You can restore them during that time; after that they are deleted permanently.
        </p>
    </div>

    <div class="rb-header-actions">
        <button type="button" id="emptyRecycleBin" class="rb-btn rb-danger" hidden>
            <i class="fa fa-trash-can"></i> Empty Recycle Bin
        </button>

        <a href="documents.php" class="upload-btn">
            <i class="fa fa-arrow-left"></i> Back to Documents
        </a>
    </div>

</div>

<div class="rb-notice">
    <i class="fa fa-circle-info"></i>
    Items are deleted automatically <?= (int) $retentionDays ?> days after they were moved here.
    Permanent deletion removes the document, its signed copies and its saved versions, and cannot be undone.
</div>

<div class="rb-toolbar">
    <input type="search" id="recycleSearch" placeholder="Search deleted documents..." aria-label="Search deleted documents">
    <span id="recycleCount" class="rb-count"></span>
</div>

<div class="document-card">

    <table>

        <thead>
            <tr>
                <th>Document</th>
                <th>Department</th>
                <th>Owner</th>
                <th>Deleted By</th>
                <th>Deleted At</th>
                <th>Permanent deletion</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody id="recycleBinTable">
            <tr>
                <td colspan="7" class="rb-empty">
                    <i class="fa fa-spinner fa-spin"></i> Loading recycle bin...
                </td>
            </tr>
        </tbody>

    </table>

</div>

<style>
.rb-header{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap}
.rb-header-actions{display:flex;gap:10px;flex-wrap:wrap}
.rb-btn{display:inline-flex;align-items:center;gap:6px;padding:10px 16px;border-radius:8px;border:1px solid transparent;cursor:pointer;font-size:14px}
.rb-danger{background:#dc2626;color:#fff}
.rb-danger:hover{background:#b91c1c}
.rb-notice{margin:0 0 14px;padding:10px 14px;border-radius:8px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35);font-size:13px}
.rb-toolbar{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.rb-toolbar input{flex:1;max-width:360px;padding:9px 12px;border-radius:8px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit}
.rb-count{font-size:13px;opacity:.7}
.rb-empty{text-align:center;padding:45px !important;opacity:.8}
.rb-days{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
.rb-days.ok{background:rgba(22,163,74,.14);color:#16a34a}
.rb-days.soon{background:rgba(245,158,11,.16);color:#d97706}
.rb-days.urgent{background:rgba(220,38,38,.14);color:#dc2626}
.rb-days small{display:block;font-weight:normal;opacity:.75}
.rb-date{font-size:11px;opacity:.65;margin-top:3px}
.rb-actions{display:flex;gap:6px}
.rb-actions button{border:0;width:34px;height:34px;border-radius:8px;cursor:pointer;font-size:14px}
.rb-restore{background:rgba(37,99,235,.14);color:#2563eb}
.rb-restore:hover{background:rgba(37,99,235,.25)}
.rb-purge{background:rgba(220,38,38,.12);color:#dc2626}
.rb-purge:hover{background:rgba(220,38,38,.22)}
.rb-locked{font-size:12px;opacity:.6}
</style>

<script>
(function () {
    "use strict";

    var table = document.getElementById("recycleBinTable");
    var search = document.getElementById("recycleSearch");
    var counter = document.getElementById("recycleCount");
    var emptyButton = document.getElementById("emptyRecycleBin");
    var allDocuments = [];

    function escapeHtml(value) {
        return String(value == null ? "" : value)
            .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    function formatDate(value) {
        if (!value) return "-";
        var date = new Date(String(value).replace(" ", "T"));
        return isNaN(date.getTime()) ? escapeHtml(value) : escapeHtml(date.toLocaleString());
    }

    function message(text, icon) {
        table.innerHTML = '<tr><td colspan="7" class="rb-empty"><i class="fa ' + (icon || "fa-trash") +
            '" style="font-size:38px;opacity:.4;display:block;margin-bottom:12px"></i>' + escapeHtml(text) + "</td></tr>";
    }

    function daysBadge(doc) {
        var days = Number(doc.days_left) || 0;
        var kind = days <= 3 ? "urgent" : (days <= 7 ? "soon" : "ok");
        var label = days <= 0 ? "Today" : (days === 1 ? "In 1 day" : "In " + days + " days");

        return '<span class="rb-days ' + kind + '"><i class="fa fa-hourglass-half"></i>' + label + "</span>" +
            '<div class="rb-date">' + formatDate(doc.purge_at) + "</div>";
    }

    function render() {
        var term = (search.value || "").trim().toLowerCase();
        var documents = allDocuments.filter(function (doc) {
            return !term || [doc.title, doc.department_name, doc.owner_name, doc.deleted_by_name]
                .join(" ").toLowerCase().indexOf(term) !== -1;
        });

        counter.textContent = allDocuments.length
            ? (documents.length === allDocuments.length
                ? allDocuments.length + " item(s)"
                : documents.length + " of " + allDocuments.length + " item(s)")
            : "";

        emptyButton.hidden = !allDocuments.some(function (doc) { return doc.can_manage; });

        if (!allDocuments.length) {
            message("The recycle bin is empty.");
            return;
        }

        if (!documents.length) {
            message("No deleted documents match your search.", "fa-magnifying-glass");
            return;
        }

        table.innerHTML = documents.map(function (doc) {
            var title = doc.title || "Untitled Document";
            var actions = doc.can_manage
                ? '<div class="rb-actions">' +
                    '<button type="button" class="rb-restore" data-action="restore" data-id="' + Number(doc.id) + '" title="Restore"><i class="fa fa-rotate-left"></i></button>' +
                    '<button type="button" class="rb-purge" data-action="purge" data-id="' + Number(doc.id) + '" title="Delete permanently"><i class="fa fa-trash-can"></i></button>' +
                  "</div>"
                : '<span class="rb-locked" title="You do not have permission to restore or delete this document">View only</span>';

            return "<tr>" +
                '<td><i class="fa fa-file"></i> ' + escapeHtml(title) + "</td>" +
                "<td>" + escapeHtml(doc.department_name || "No Department") + "</td>" +
                "<td>" + escapeHtml((doc.owner_name || "").trim() || "-") + "</td>" +
                "<td>" + escapeHtml((doc.deleted_by_name || "").trim() || "-") + "</td>" +
                "<td>" + formatDate(doc.deleted_at) + "</td>" +
                "<td>" + daysBadge(doc) + "</td>" +
                "<td>" + actions + "</td>" +
            "</tr>";
        }).join("");
    }

    function load() {
        message("Loading recycle bin...", "fa-spinner fa-spin");

        fetch("api/documents/recycle-bin.php", { cache: "no-store", headers: { Accept: "application/json" } })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || data.success !== true) {
                    throw new Error((data && data.message) || "Failed to load recycle bin.");
                }

                allDocuments = Array.isArray(data.documents) ? data.documents : [];
                render();
            })
            .catch(function (error) {
                message(error.message || "Failed to load recycle bin.", "fa-triangle-exclamation");
            });
    }

    function post(url, data) {
        return fetch(url, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: new URLSearchParams(data).toString()
        }).then(function (response) { return response.json(); });
    }

    function confirmThen(options, action) {
        if (typeof Swal === "undefined") {
            if (window.confirm(options.text)) action();
            return;
        }

        Swal.fire(Object.assign({ showCancelButton: true, cancelButtonText: "Cancel" }, options))
            .then(function (result) { if (result.isConfirmed) action(); });
    }

    function done(data, fallback) {
        var ok = data && data.success;

        if (typeof Swal !== "undefined") {
            Swal.fire(ok ? "Done" : "Error", (data && data.message) || fallback, ok ? "success" : "error");
        }

        load();
    }

    function find(id) {
        return allDocuments.filter(function (doc) { return Number(doc.id) === id; })[0] || {};
    }

    table.addEventListener("click", function (event) {
        var button = event.target.closest("button[data-action]");

        if (!button) return;

        var id = Number(button.dataset.id);
        var title = find(id).title || "this document";

        if (button.dataset.action === "restore") {
            confirmThen({
                title: "Restore document?",
                text: 'Restore "' + title + '" back to the documents?',
                icon: "question",
                confirmButtonText: "Restore"
            }, function () {
                post("api/documents/restore.php", { id: id }).then(function (data) {
                    done(data, "Restore failed.");
                }, function () { done(null, "Restore failed."); });
            });
        }

        if (button.dataset.action === "purge") {
            confirmThen({
                title: "Delete permanently?",
                text: '"' + title + '" and all its signed copies and versions will be deleted for good. This cannot be undone.',
                icon: "warning",
                confirmButtonColor: "#dc2626",
                confirmButtonText: "Delete permanently"
            }, function () {
                post("api/documents/purge.php", { id: id }).then(function (data) {
                    done(data, "Permanent deletion failed.");
                }, function () { done(null, "Permanent deletion failed."); });
            });
        }
    });

    emptyButton.addEventListener("click", function () {
        var count = allDocuments.filter(function (doc) { return doc.can_manage; }).length;

        confirmThen({
            title: "Empty the recycle bin?",
            text: count + " document(s) you are allowed to manage will be deleted permanently. This cannot be undone.",
            icon: "warning",
            confirmButtonColor: "#dc2626",
            confirmButtonText: "Delete all permanently"
        }, function () {
            post("api/documents/purge.php", { all: 1 }).then(function (data) {
                done(data, "Emptying the recycle bin failed.");
            }, function () { done(null, "Emptying the recycle bin failed."); });
        });
    });

    search.addEventListener("input", render);

    load();
})();
</script>

<?php include "includes/footer.php"; ?>
