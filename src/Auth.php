<?php

declare(strict_types=1);

namespace LinkWatcher;

use PDO;

/**
 * Accounts and roles.
 *
 * - The admin from config.php (admin.username / admin.password_hash) always exists as main admin.
 *   It cannot be changed in the GUI – this is the way back in if all other admins are lost.
 * - Further accounts live in the database and are managed in the GUI by admins.
 * - Roles: "admin" may do everything, "user" may look at everything and trigger checks.
 */
final class Auth
{
    public const ROLES = [
        'admin' => 'Admin',
        'user' => 'Benutzer',
    ];

    /** Which role may do what. Pages and actions ask can('<permission>'). */
    private const PERMISSIONS = [
        'view' => ['admin', 'user'],      // overview, matrix, keys, URL detail, runs
        'recheck' => ['admin', 'user'],   // re-check a single URL
        'run' => ['admin', 'user'],       // start a full check (without mail)
        'run_mail' => ['admin'],          // … and send the summary mail
        'ignore' => ['admin'],            // exclude a URL from checking / include again
        'settings' => ['admin'],          // settings page, test mail (later: edit config)
        'users' => ['admin'],             // manage accounts
    ];

    public const MIN_PASSWORD_LENGTH = 10;
    private const CONFIG_ID = 'config';

    private ?array $user = null;

    public function __construct(private Config $config, private PDO $pdo)
    {
    }

    // ------------------------------------------------------------ login

    /** Checks the credentials and returns the account, or null. Does not touch the session. */
    public function attempt(string $username, string $password): ?array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return null;
        }

        $configUser = $this->configAdmin();
        if ($configUser !== null && strcasecmp($username, $configUser['username']) === 0) {
            return password_verify($password, (string) $this->config->get('admin.password_hash')) ? $configUser : null;
        }

        $row = $this->findByUsername($username);
        if ($row === null || !$row['active'] || !password_verify($password, $row['password_hash'])) {
            return null;
        }
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
            $row = $this->findByUsername($username);
        }
        $this->pdo->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([Util::now(), $row['id']]);
        return self::publicUser($row);
    }

    /** Stores the account in the session (after attempt() succeeded). */
    public function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['auth'] = ['id' => $user['id'], 'ver' => $user['ver']];
        unset($_SESSION['user']); // pre-1.2 sessions
        $this->user = $user;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $this->user = null;
    }

    /**
     * The logged-in account, re-read on every request: a deactivated or deleted account,
     * a changed role or a changed password takes effect immediately.
     */
    public function current(): ?array
    {
        if ($this->user !== null) {
            return $this->user;
        }
        $auth = $_SESSION['auth'] ?? null;
        if (!is_array($auth) || !isset($auth['id'], $auth['ver'])) {
            return null;
        }
        $user = $auth['id'] === self::CONFIG_ID ? $this->configAdmin() : $this->find((int) $auth['id']);
        if ($user === null || !$user['active'] || !hash_equals($user['ver'], (string) $auth['ver'])) {
            unset($_SESSION['auth']);
            return null;
        }
        return $this->user = $user;
    }

    public function can(string $permission): bool
    {
        $user = $this->current();
        return $user !== null && in_array($user['role'], self::PERMISSIONS[$permission] ?? [], true);
    }

    // ------------------------------------------------------------ first admin

    /** True when nobody could log in as admin: no config admin and no active admin account. */
    public function needsSetup(): bool
    {
        return $this->configAdmin() === null && $this->activeAdminCount() === 0;
    }

    /** First-run setup is only offered when admin.setup_key is set in config.php (proves access to the server). */
    public function setupKeyValid(string $key): bool
    {
        $expected = (string) $this->config->get('admin.setup_key', '');
        return strlen($expected) >= 16 && hash_equals($expected, $key);
    }

    public function setupEnabled(): bool
    {
        return strlen((string) $this->config->get('admin.setup_key', '')) >= 16;
    }

    // ------------------------------------------------------------ accounts

    /** @return list<array> all accounts, config admin first */
    public function all(): array
    {
        $out = [];
        if ($admin = $this->configAdmin()) {
            $out[] = $admin;
        }
        foreach ($this->pdo->query('SELECT * FROM users ORDER BY role, username COLLATE NOCASE') as $row) {
            $out[] = self::publicUser($row);
        }
        return $out;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? self::publicUser($row) : null;
    }

    /** @throws \InvalidArgumentException with a message for the user */
    public function create(string $username, ?string $displayName, string $role, string $password, string $createdBy): int
    {
        $username = trim($username);
        self::validateUsername($username);
        self::validateRole($role);
        self::validatePassword($password);
        if ($this->usernameTaken($username)) {
            throw new \InvalidArgumentException("Der Benutzername „{$username}“ ist bereits vergeben.");
        }
        $now = Util::now();
        $this->pdo->prepare(
            'INSERT INTO users (username, display_name, password_hash, role, active, created_at, created_by, password_changed_at) VALUES (?, ?, ?, ?, 1, ?, ?, ?)'
        )->execute([$username, self::cleanName($displayName), password_hash($password, PASSWORD_DEFAULT), $role, $now, $createdBy, $now]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Changes name, role and active flag of a database account. */
    public function update(int $id, ?string $displayName, string $role, bool $active): void
    {
        $user = $this->requireDbUser($id);
        self::validateRole($role);
        $me = $this->current();
        if ($me !== null && $me['id'] === $user['id'] && ($role !== $user['role'] || !$active)) {
            throw new \InvalidArgumentException('Die eigene Rolle und den eigenen Status kann man nicht ändern – das muss ein anderer Admin tun.');
        }
        if ($user['role'] === 'admin' && $user['active'] && ($role !== 'admin' || !$active)) {
            $this->guardLastAdmin();
        }
        $this->pdo->prepare('UPDATE users SET display_name = ?, role = ?, active = ? WHERE id = ?')
            ->execute([self::cleanName($displayName), $role, $active ? 1 : 0, $id]);
    }

    public function setPassword(int $id, string $password): void
    {
        $this->requireDbUser($id);
        self::validatePassword($password);
        $this->pdo->prepare('UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), Util::now(), $id]);
        $this->refreshOwnSession($id);
    }

    /** The logged-in account changes its own password (requires the current one). */
    public function changeOwnPassword(string $current, string $new, string $repeat): void
    {
        $me = $this->current();
        if ($me === null || $me['source'] !== 'db') {
            throw new \InvalidArgumentException('Das Passwort des Haupt-Admins wird in config.php gesetzt (admin.password_hash).');
        }
        $row = $this->findByUsername($me['username']);
        if ($row === null || !password_verify($current, $row['password_hash'])) {
            throw new \InvalidArgumentException('Das aktuelle Passwort ist falsch.');
        }
        if ($new !== $repeat) {
            throw new \InvalidArgumentException('Die beiden neuen Passwörter stimmen nicht überein.');
        }
        $this->setPassword((int) $me['id'], $new);
    }

    public function delete(int $id): void
    {
        $user = $this->requireDbUser($id);
        $me = $this->current();
        if ($me !== null && $me['id'] === $user['id']) {
            throw new \InvalidArgumentException('Das eigene Konto kann man nicht löschen.');
        }
        if ($user['role'] === 'admin' && $user['active']) {
            $this->guardLastAdmin();
        }
        $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }

    // ------------------------------------------------------------ helpers

    /** The main admin from config.php, or null if no password hash is configured. */
    private function configAdmin(): ?array
    {
        $hash = (string) $this->config->get('admin.password_hash', '');
        $username = trim((string) $this->config->get('admin.username', 'admin'));
        if ($hash === '' || $username === '') {
            return null;
        }
        return [
            'id' => self::CONFIG_ID,
            'username' => $username,
            'display_name' => null,
            'role' => 'admin',
            'active' => true,
            'source' => 'config',
            'created_at' => null,
            'created_by' => null,
            'last_login_at' => null,
            // Session version: changes when the hash in config.php changes → other sessions end.
            'ver' => substr(hash('sha256', $hash), 0, 16),
        ];
    }

    private static function publicUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'username' => $row['username'],
            'display_name' => $row['display_name'],
            'role' => $row['role'],
            'active' => (bool) $row['active'],
            'source' => 'db',
            'created_at' => $row['created_at'],
            'created_by' => $row['created_by'],
            'last_login_at' => $row['last_login_at'],
            'ver' => substr(hash('sha256', $row['password_hash'] . '|' . $row['role']), 0, 16),
        ];
    }

    private function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = ? COLLATE NOCASE');
        $stmt->execute([$username]);
        return $stmt->fetch() ?: null;
    }

    private function usernameTaken(string $username): bool
    {
        $configName = (string) $this->config->get('admin.username', 'admin');
        return strcasecmp($username, $configName) === 0 || $this->findByUsername($username) !== null;
    }

    private function requireDbUser(int $id): array
    {
        $user = $this->find($id);
        if ($user === null) {
            throw new \InvalidArgumentException('Konto nicht gefunden.');
        }
        return $user;
    }

    private function activeAdminCount(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn();
    }

    /** At least one admin must remain – the config admin counts. */
    private function guardLastAdmin(): void
    {
        if ($this->configAdmin() === null && $this->activeAdminCount() <= 1) {
            throw new \InvalidArgumentException('Das ist der letzte Admin. Lege zuerst einen weiteren Admin an.');
        }
    }

    /** Own password changed: keep this session valid, all other sessions of the account end. */
    private function refreshOwnSession(int $id): void
    {
        $me = $this->current();
        if ($me !== null && $me['id'] === $id && ($fresh = $this->find($id))) {
            $_SESSION['auth']['ver'] = $fresh['ver'];
            $this->user = $fresh;
        }
    }

    private static function validateUsername(string $username): void
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]{1,63}$/', $username)) {
            throw new \InvalidArgumentException('Benutzername: 2–64 Zeichen, nur Buchstaben, Ziffern und . _ @ -');
        }
    }

    private static function validateRole(string $role): void
    {
        if (!isset(self::ROLES[$role])) {
            throw new \InvalidArgumentException('Unbekannte Rolle.');
        }
    }

    public static function validatePassword(string $password): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new \InvalidArgumentException('Das Passwort muss mindestens ' . self::MIN_PASSWORD_LENGTH . ' Zeichen lang sein.');
        }
        if (strlen($password) > 4096) {
            throw new \InvalidArgumentException('Das Passwort ist zu lang.');
        }
    }

    private static function cleanName(?string $name): ?string
    {
        $name = trim((string) $name);
        return $name === '' ? null : mb_substr($name, 0, 100);
    }

    public static function label(array $user): string
    {
        return (string) ($user['display_name'] ?: $user['username']);
    }
}
