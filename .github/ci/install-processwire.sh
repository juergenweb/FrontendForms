#!/usr/bin/env bash
# Installs a minimal ProcessWire site for the FrontendForms test suite.
#
# Usage: install-processwire.sh <processwire-dir>
#
# Expects:
#   - ProcessWire core checked out in <processwire-dir> (wire/, site-blank/, index.php)
#   - FrontendForms checked out in <processwire-dir>/site-blank/../site/modules/FrontendForms
#     (or it is copied there by the workflow after this script created site/)
#   - A MySQL/MariaDB server reachable with the DB_* environment variables below
#
# Environment variables (with defaults):
#   DB_HOST=127.0.0.1  DB_PORT=3306  DB_NAME=processwire  DB_USER=root  DB_PASS=root
set -euo pipefail

PW_DIR="$(cd "${1:?ProcessWire directory missing}" && pwd)"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-processwire}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"

mysql_cmd() {
    # password via MYSQL_PWD: avoids the "Using a password on the command line" warning
    MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" "$@"
}

echo "::group::Create site from site-blank profile"
if [ ! -d "$PW_DIR/site/install" ] && [ ! -f "$PW_DIR/site/config.php" ]; then
    mkdir -p "$PW_DIR/site"
    # copy the profile next to an already checked out site/modules/FrontendForms
    cp -r "$PW_DIR/site-blank/." "$PW_DIR/site/"
fi
mkdir -p "$PW_DIR/site/assets/"{cache,logs,sessions,files}
if [ -d "$PW_DIR/site/install/files" ]; then
    cp -r "$PW_DIR/site/install/files/." "$PW_DIR/site/assets/files/"
fi
echo "::endgroup::"

echo "::group::Import database"
mysql_cmd -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
# import the core schema and the site profile the same way as the ProcessWire installer
# (the mysql client fails on MySQL 8 because of the "--- WireDatabaseBackup" comment lines)
php "$(dirname "$0")/import-sql.php" "$PW_DIR"
echo "::endgroup::"

echo "::group::Write site/config.php"
cat >> "$PW_DIR/site/config.php" <<PHP

/* --- added by .github/ci/install-processwire.sh --- */
\$config->dbHost = '$DB_HOST';
\$config->dbName = '$DB_NAME';
\$config->dbUser = '$DB_USER';
\$config->dbPass = '$DB_PASS';
\$config->dbPort = '$DB_PORT';
\$config->dbEngine = 'InnoDB';
\$config->dbCharset = 'utf8mb4';
\$config->userAuthSalt = 'ci-user-auth-salt';
\$config->tableSalt = 'ci-table-salt';
\$config->chmodDir = '0755';
\$config->chmodFile = '0644';
\$config->timezone = 'Europe/Vienna';
\$config->defaultAdminTheme = 'AdminThemeUikit';
\$config->installed = 1700000000;
\$config->httpHosts = ['localhost'];
\$config->debug = true;
PHP
touch "$PW_DIR/site/assets/installed.php"
echo "::endgroup::"

echo "::group::Install modules and test fixtures"
php "$(dirname "$0")/setup-site.php" "$PW_DIR" modules
php "$(dirname "$0")/setup-site.php" "$PW_DIR" content
echo "::endgroup::"
