<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
wajib_csrf();

$pdo = db();
$tabelUrut = ['admin', 'produk', 'pesanan', 'kas', 'ulasan'];
$filename = 'backup-' . DB_NAME . '-' . date('Ymd-His') . '.sql';

header('Content-Type: application/sql; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

echo "-- Backup Database " . DB_NAME . " (" . UMKM_NAMA . ")\n";
echo "-- Tanggal: " . date('Y-m-d H:i:s') . " WIB\n\n";
echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

foreach ($tabelUrut as $tabel) {
    $createRow = $pdo->query("SHOW CREATE TABLE `{$tabel}`")->fetch(PDO::FETCH_NUM);
    if (!$createRow) {
        continue;
    }
    echo "DROP TABLE IF EXISTS `{$tabel}`;\n";
    echo $createRow[1] . ";\n\n";

    $rows = $pdo->query("SELECT * FROM `{$tabel}`")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $cols = array_map(fn($c) => "`{$c}`", array_keys($row));
        $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
        echo "INSERT INTO `{$tabel}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
    }
    echo "\n";
}

echo "SET FOREIGN_KEY_CHECKS = 1;\n";
exit;
