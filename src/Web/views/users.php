<?php

use LinkWatcher\Util;

/** @var array $users @var array $roles @var int $minLength @var array $form @var ?array $me @var string $csrf */
?>
<div class="page-head">
    <h1>Benutzer</h1>
    <p class="muted">
        <strong>Admins</strong> dürfen alles: Einstellungen, Testmail, URLs von der Prüfung ausnehmen, Prüfung mit Mail starten und Benutzer verwalten.
        <strong>Benutzer</strong> sehen alle Ergebnisse und dürfen Prüfungen starten (ohne Mail) und einzelne URLs neu prüfen.
    </p>
</div>

<section class="card">
    <h2>Konten</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>Benutzername</th><th>Name</th><th>Rolle</th><th>Status</th><th>Letzte Anmeldung</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr class="<?= $u['active'] ? '' : 'is-archived' ?>">
                    <td>
                        <strong><?= h($u['username']) ?></strong>
                        <?php if ($me && $me['id'] === $u['id']): ?><span class="muted small">(du)</span><?php endif; ?>
                    </td>
                    <td><?= h($u['display_name'] ?? '') ?></td>
                    <td><span class="role role-<?= h($u['role']) ?>"><?= h($roles[$u['role']] ?? $u['role']) ?></span></td>
                    <td>
                        <?php if ($u['source'] === 'config'): ?>
                            <span class="muted small">Haupt-Admin aus config.php</span>
                        <?php elseif ($u['active']): ?>
                            <span class="pill pill-ok">aktiv</span>
                        <?php else: ?>
                            <span class="pill pill-ignored">gesperrt</span>
                        <?php endif; ?>
                    </td>
                    <td class="nowrap small muted"><?= $u['source'] === 'db' ? h(Util::fmt($u['last_login_at'])) : '–' ?></td>
                    <td class="right">
                        <?php if ($u['source'] === 'db'): ?><a class="btn btn-small" href="?p=user&amp;id=<?= (int) $u['id'] ?>">Bearbeiten</a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Neues Konto</h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="user_create">
        <label>Benutzername
            <input type="text" name="username" value="<?= h($form['username'] ?? '') ?>" required pattern="[A-Za-z0-9][A-Za-z0-9._@\-]{1,63}" autocomplete="off">
        </label>
        <label>Name <span class="muted small">(optional)</span>
            <input type="text" name="display_name" value="<?= h($form['display_name'] ?? '') ?>" maxlength="100" autocomplete="off">
        </label>
        <label>Rolle
            <select name="role">
                <?php foreach ($roles as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= ($form['role'] ?? 'user') === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Passwort <span class="muted small">(mind. <?= (int) $minLength ?> Zeichen)</span>
            <input type="password" name="password" minlength="<?= (int) $minLength ?>" required autocomplete="new-password">
        </label>
        <label>Passwort wiederholen
            <input type="password" name="password_repeat" minlength="<?= (int) $minLength ?>" required autocomplete="new-password">
        </label>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Konto anlegen</button></div>
    </form>
    <p class="muted small">Gib das Passwort der Person auf einem sicheren Weg weiter. Sie kann es danach unter „Mein Konto“ selbst ändern.</p>
</section>
