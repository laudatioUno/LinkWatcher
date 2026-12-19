<?php /** @var ?string $error @var string $csrf @var bool $setup @var bool $setupEnabled @var int $minLength */ ?>
<div class="login">
    <div class="login-card">
        <div class="login-brand">
            <img src="assets/icon.svg" alt="" width="44" height="44">
            <h1><?= h($appName) ?></h1>
            <p><?= $setup ? 'Ersten Admin anlegen' : 'Gesundheitszustand aller URLs in den Textkeys' ?></p>
        </div>
        <?php if ($error): ?>
            <div class="banner banner-error"><?= h($error) ?></div>
        <?php endif; ?>

        <?php if ($setup && !$setupEnabled): ?>
            <div class="banner banner-warning">
                Es gibt noch keinen Admin. Trage in <code>config/config.php</code> unter <code>admin</code> einen
                Setup-Schlüssel mit mindestens 16 Zeichen ein, z.B. <code>'setup_key' => '…'</code>, und lade die Seite neu.
            </div>
        <?php elseif ($setup): ?>
            <p class="muted small">Gib den Setup-Schlüssel aus <code>config.php</code> (<code>admin.setup_key</code>) ein und lege das erste Admin-Konto an.</p>
            <form method="post" action="?p=login" class="stack">
                <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
                <label>Setup-Schlüssel
                    <input type="password" name="setup_key" autocomplete="off" required autofocus>
                </label>
                <label>Benutzername
                    <input type="text" name="username" autocomplete="username" required pattern="[A-Za-z0-9][A-Za-z0-9._@\-]{1,63}">
                </label>
                <label>Passwort <span class="muted small">(mind. <?= (int) $minLength ?> Zeichen)</span>
                    <input type="password" name="password" autocomplete="new-password" minlength="<?= (int) $minLength ?>" required>
                </label>
                <label>Passwort wiederholen
                    <input type="password" name="password_repeat" autocomplete="new-password" minlength="<?= (int) $minLength ?>" required>
                </label>
                <button class="btn btn-primary btn-block" type="submit">Admin anlegen</button>
            </form>
        <?php else: ?>
            <form method="post" action="?p=login" class="stack">
                <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
                <label>Benutzername
                    <input type="text" name="username" autocomplete="username" required autofocus>
                </label>
                <label>Passwort
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <button class="btn btn-primary btn-block" type="submit">Anmelden</button>
            </form>
        <?php endif; ?>
    </div>
</div>
