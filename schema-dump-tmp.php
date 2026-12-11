<?php
// TEMPORARY: lists the mail/chat table structure for an administrator. Delete after use.
require_once 'includes/config.php';
require_once 'includes/auth.php';
Auth::protect();
$u = Auth::getCurrentUser();
if (!securityIsAdminRole($u['role'] ?? '')) { http_response_code(403); exit('Admins only'); }
header('Content-Type: text/plain; charset=utf-8');
$tables = fetchAll("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME");
echo "TABLES: " . implode(', ', array_column($tables, 'TABLE_NAME')) . "\n\n";
foreach ($tables as $t) {
    $name = $t['TABLE_NAME'];
    if (!preg_match('/^(mail_|conversation|messages|message_|chat|users$|departments$|notifications$)/', $name)) continue;
    echo "== $name (" . (fetchRow("SELECT COUNT(*) c FROM `$name`")['c'] ?? '?') . " rows)\n";
    foreach (fetchAll("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION", [$name]) as $c) {
        echo "  {$c['COLUMN_NAME']} {$c['COLUMN_TYPE']} " . ($c['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL') . " default=" . var_export($c['COLUMN_DEFAULT'], true) . " {$c['COLUMN_KEY']}\n";
    }
    echo "\n";
}
echo "PHP " . PHP_VERSION . "\n";
