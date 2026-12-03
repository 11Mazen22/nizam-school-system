<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();
$pdo = App\Database::connection();
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    throw new RuntimeException('This fixture requires MySQL/MariaDB');
}
foreach ([
    'users' => 'id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(80) UNIQUE, full_name TEXT, email TEXT, role_id INT, is_active INT, password_hash TEXT, mfa_secret VARCHAR(64), mfa_enabled_at DATETIME, failed_attempts INT DEFAULT 0, locked_until DATETIME NULL, last_login_at DATETIME NULL, session_epoch INT NOT NULL DEFAULT 0, must_change_password INT NOT NULL DEFAULT 0, school_id INT NULL, is_platform_admin INT NOT NULL DEFAULT 0, activated_at DATETIME NULL',
    'roles' => 'id INT, code VARCHAR(30)',
    'permissions' => 'id INT, code VARCHAR(60)',
    'role_permissions' => 'role_id INT, permission_id INT',
    'activity_logs' => 'user_id INT, action TEXT, entity_type TEXT, entity_id INT, description TEXT, metadata TEXT, ip_address TEXT',
] as $table => $columns) {
    $pdo->exec("CREATE TEMPORARY TABLE {$table} ({$columns}) ENGINE=InnoDB");
}
$pdo->exec("INSERT INTO users (id, username, full_name, email, role_id, is_active, password_hash) VALUES (1,'test','Test',NULL,1,1,'unchanged')");
$pdo->exec("INSERT INTO roles VALUES (1,'admin'),(2,'staff')");
$pdo->exec("INSERT INTO permissions VALUES (1,'users.manage')");
$pdo->exec('INSERT INTO role_permissions VALUES (1,1)');
$_SESSION = ['user_id' => 1, 'permissions' => []];
$config = (new ReflectionMethod(App\Controllers\ImportController::class, 'getEntityConfig'))
    ->invoke(new App\Controllers\ImportController(), 'users');
$file = tempnam(sys_get_temp_dir(), 'school-user-import-');
try {
    // User import starts from an authoritative person record, not from a
    // free-text name and password typed into a spreadsheet.
    if ($config['headers'] !== ['Person Type', 'Person ID', 'Role', 'Username']) {
        throw new LogicException('The users import no longer starts from an authoritative person');
    }
    if (in_array('Password', $config['headers'], true)) {
        throw new LogicException('The users import must never carry a password');
    }
    try {
        $config['process'](['Person Type' => '', 'Person ID' => '0', 'Role' => 'staff', 'Username' => 'fixture_import']);
        throw new LogicException('A user row without a person was accepted');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'Missing data') {
            throw $e;
        }
    }
} finally { unlink($file); }
$guard = App\Middleware\RoleGuardMiddleware::requiresAuth();
$request = new App\Request();
if (!$guard->handle($request) || $_SESSION['permissions'] !== ['users.manage']) {
    throw new LogicException('Current permission not loaded');
}
$pdo->exec('UPDATE users SET role_id=2 WHERE id=1');
if (!$guard->handle($request) || $_SESSION['permissions'] !== [] || $_SESSION['role_code'] !== 'staff') {
    throw new LogicException('Revoked permission survived in session');
}
// The archived-user branch redirects and exits; verify the session at shutdown.
$pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
register_shutdown_function(static function (): void {
    if ($_SESSION !== []) {
        fwrite(STDERR, "FAIL: archived account retained session\n");
        exit(1);
    }
    echo "PASS: person-only user import, grants, role revocation, archived session invalidation\n";
});
$guard->handle($request);
throw new LogicException('Archived user was allowed');
