<?php

/**
 * Imports the ProcessWire core schema and the site profile into the database,
 * exactly like the ProcessWire installer does (install.php, profileImportSQL()):
 * with WireDatabaseBackup::restoreMerge() and the same engine/charset replacements.
 *
 * Importing the files with the mysql command line client does not work on MySQL 8:
 * the profile's install.sql contains "--- WireDatabaseBackup" comment lines, which
 * MySQL (unlike MariaDB) rejects as a syntax error.
 *
 * Usage: php import-sql.php <processwire-dir>
 * Uses the DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS environment variables.
 */

namespace ProcessWire;

$pwDir = $argv[1] ?? '';
if ($pwDir === '' || !is_file($pwDir . '/wire/core/WireDatabaseBackup.php')) {
    fwrite(STDERR, "Usage: php import-sql.php <processwire-dir>\n");
    exit(1);
}

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'processwire';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : 'root';
$dbEngine = 'InnoDB';
$dbCharset = 'utf8mb4';

$database = new \PDO(
    "mysql:dbname=$dbName;host=$dbHost;port=$dbPort;charset=$dbCharset",
    $dbUser,
    $dbPass,
    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
);

// same replacements as install.php for InnoDB + utf8mb4
$replace = [
    'ENGINE=InnoDB' => "ENGINE=$dbEngine",
    'ENGINE=MyISAM' => "ENGINE=$dbEngine",
    'CHARSET=utf8mb4;' => "CHARSET=$dbCharset;",
    'CHARSET=utf8;' => "CHARSET=$dbCharset;",
    'CHARSET=utf8 COLLATE=' => "CHARSET=$dbCharset COLLATE=",
    '(255)' => '(191)',
    '(250)' => '(191)',
];

require $pwDir . '/wire/core/WireDatabaseBackup.php';
$backup = new WireDatabaseBackup();
$backup->setDatabase($database);

$file1 = $pwDir . '/wire/core/install.sql';
$file2 = $pwDir . '/site/install/install.sql';

if (!$backup->restoreMerge($file1, $file2, ['findReplaceCreateTable' => $replace])) {
    foreach ($backup->errors() as $error) {
        fwrite(STDERR, $error . "\n");
    }
    exit(1);
}

echo "Imported $file1\nImported $file2\n";
