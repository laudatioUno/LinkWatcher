<?php

use LinkWatcher\Util;

/** @var array $user @var array $roles @var int $minLength @var bool $isSelf @var string $csrf */
?>
<div class="page-head">
    <a class="back" href="?p=users">← Benutzer</a>
    <div class="url-head">
        <span class="role role-<?= h($user['role']) ?>"><?= h($roles[$user['role']] ?? $user['role']) ?></span>
        <h1><?= h($user['username']) ?></h1>
        <?php if (!$user['active']): ?><span class="pill pill-ignored">gesperrt</span><?php endif; ?>
    </div>
    <p class="muted small">
        Angelegt am <?= h(Util::fmt($user['created_at'])) ?><?= $user['created_by'] ? ' von ' . h($user['created_by']) : '' ?>
        · letzte Anmeldung: <?= h(Util::fmt($user['last_login_at'])) ?>
    </p>
</div>

<div class="grid-2">
    <section class="card">
        <h2>Konto</h2>
        <form method="post" class="stack">
            <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="user_update">
            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
            <label>Name
                <input type="text" name="display_name" value="<?= h($user['display_name'] ?? '') ?>" maxlength="100">
            </label>
            <label>Rolle
                <select name="role" <?= $isSelf ? 'disabled' : '' ?>>
                    <?php foreach ($roles as $key => $label): ?>
                        <option value="<?= h($key) ?>" <?= $user['role'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ($isSelf): ?>
                <input type="hidden" name="role" value="<?= h($user['role']) ?>">
                <input type="hidden" name="active" value="1">
                <p class="muted small">Die eigene Rolle und den eigenen Status kann nur ein anderer Admin ändern.</p>
            <?php else: ?>
                <label class="check-row"><input type="checkbox" name="active" value="1" <?= $user['active'] ? 'checked' : '' ?>> Aktiv (darf sich anmelden)</label>
            <?php endif; ?>
            <div><button class="btn btn-primary" type="submit">Speichern</button></div>
        </form>
    </section>

    <section class="card">
        <h2>Passwort neu setzen</h2>
        <form method="post" class="stack">
            <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="user_password">
            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
            <label>Neues Passwort <span class="muted small">(mind. <?= (int) $minLength ?> Zeichen)</span>
                <input type="password" name="password" minlength="<?= (int) $minLength ?>" required autocomplete="new-password">
            </label>
            <label>Wiederholen
                <input type="password" name="password_repeat" minlength="<?= (int) $minLength ?>" required autocomplete="new-password">
            </label>
            <div><button class="btn" type="submit">Passwort setzen</button></div>
        </form>
        <p class="muted small">Bestehende Anmeldungen dieses Kontos werden dabei beendet.</p>
    </section>
</div>

<?php if (!$isSelf): ?>
    <section class="card card-danger">
        <h2>Konto löschen</h2>
        <p class="muted">Das Konto wird endgültig entfernt. Wer nur vorübergehend keinen Zugriff haben soll, besser auf „nicht aktiv“ setzen.</p>
        <form method="post" data-confirm="Konto „<?= h($user['username']) ?>“ wirklich löschen?">
            <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="user_delete">
            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
            <button class="btn btn-danger" type="submit">Konto löschen</button>
        </form>
    </section>
<?php endif; ?>
