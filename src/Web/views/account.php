<?php /** @var array $me @var array $roles @var int $minLength @var string $csrf */ ?>
<div class="page-head">
    <h1>Mein Konto</h1>
    <p class="muted">
        Angemeldet als <strong><?= h($me['username']) ?></strong>
        <span class="role role-<?= h($me['role']) ?>"><?= h($roles[$me['role']] ?? $me['role']) ?></span>
    </p>
</div>

<section class="card narrow">
    <h2>Passwort ändern</h2>
    <?php if ($me['source'] === 'config'): ?>
        <p>Du bist mit dem <strong>Haupt-Admin aus <code>config.php</code></strong> angemeldet. Dessen Passwort wird dort unter
            <code>admin.password_hash</code> gesetzt und lässt sich hier nicht ändern.</p>
        <p class="muted small">Tipp: Lege dir unter „Benutzer“ ein eigenes Admin-Konto an und nutze den Haupt-Admin nur noch als Notzugang.</p>
    <?php else: ?>
        <form method="post" class="stack">
            <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="account_password">
            <label>Aktuelles Passwort
                <input type="password" name="current" required autocomplete="current-password">
            </label>
            <label>Neues Passwort <span class="muted small">(mind. <?= (int) $minLength ?> Zeichen)</span>
                <input type="password" name="password" minlength="<?= (int) $minLength ?>" required autocomplete="new-password">
            </label>
            <label>Neues Passwort wiederholen
                <input type="password" name="password_repeat" minlength="<?= (int) $minLength ?>" required autocomplete="new-password">
            </label>
            <div><button class="btn btn-primary" type="submit">Passwort ändern</button></div>
        </form>
        <p class="muted small">Andere Anmeldungen mit diesem Konto (z.B. auf einem anderen Gerät) werden dabei beendet.</p>
    <?php endif; ?>
</section>
