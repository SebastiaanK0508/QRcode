<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$next = safe_next($_GET['next'] ?? 'index.php');
if (current_user()) {
    redirect($next);
}
if (user_count() === 0) {
    redirect('register.php');
}

$error = '';
$email = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $email = normalize_email((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (!form_csrf_ok()) {
        $error = 'Sessie verlopen, probeer het opnieuw.';
    } elseif (too_many_attempts($email)) {
        $error = 'Te veel mislukte pogingen. Probeer het over een kwartier opnieuw.';
    } else {
        $st = db()->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([$email]);
        $user = $st->fetch();
        // Ook zonder gebruiker een hash controleren, zodat de responstijd niets verraadt.
        $ok = password_verify($password, $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ0yJpH7dAqvZzG2RhbN9L4tqU0Qm6Ve');
        if ($user && $ok && (int) $user['is_active'] === 1) {
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            clear_attempts($email);
            login_user($user);
            redirect($next);
        }
        if ($user && $ok) {
            $error = 'Dit account is uitgeschakeld. Neem contact op met de beheerder.';
        } else {
            record_failed_attempt($email);
            $error = 'Onjuist e-mailadres of wachtwoord.';
        }
    }
}

auth_page_start('Inloggen');
?>
    <h1>Inloggen</h1>
    <form method="post" action="login.php?next=<?= e(urlencode($next)) ?>">
      <?= csrf_field() ?>
      <div class="field">
        <label for="email">E-mailadres</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required <?= $email === '' ? 'autofocus' : '' ?>>
      </div>
      <div class="field">
        <label for="password">Wachtwoord</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required <?= $email !== '' ? 'autofocus' : '' ?>>
      </div>
      <?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif; ?>
      <button class="btn primary block" type="submit">Inloggen</button>
    </form>
    <?php if (registration_open()): ?>
      <p class="auth-links">Nog geen account? <a href="register.php">Account aanmaken</a></p>
    <?php else: ?>
      <p class="auth-links">Wachtwoord vergeten? Vraag de beheerder om een nieuw wachtwoord.</p>
    <?php endif; ?>
<?php auth_page_end();
