<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if (current_user()) {
    redirect('index.php');
}
$first = user_count() === 0;
if (!registration_open()) {
    flash('Aanmelden is op dit moment gesloten. Vraag de beheerder om een account.', 'error');
    redirect('login.php');
}

$errors = [];
$name = '';
$email = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = normalize_email((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');

    if (!form_csrf_ok()) {
        $errors[] = 'Sessie verlopen, probeer het opnieuw.';
    } elseif (too_many_attempts($email)) {
        $errors[] = 'Te veel pogingen. Probeer het over een kwartier opnieuw.';
    } else {
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Vul je naam in (maximaal 100 tekens).';
        }
        if (!valid_email($email)) {
            $errors[] = 'Vul een geldig e-mailadres in.';
        } elseif (email_taken($email)) {
            $errors[] = 'Er bestaat al een account met dit e-mailadres.';
            record_failed_attempt($email); // remt het aftasten van e-mailadressen
        }
        if ($p = password_problem($password)) {
            $errors[] = $p;
        } elseif ($password !== $password2) {
            $errors[] = 'De wachtwoorden zijn niet gelijk.';
        }
    }

    if (!$errors) {
        $first = user_count() === 0; // opnieuw bepalen vlak voor het aanmaken
        try {
            $id = create_user($name, $email, $password, $first ? 'admin' : 'user');
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $errors[] = 'Er bestaat al een account met dit e-mailadres.';
        }
        if (!$errors) {
            $st = db()->prepare('SELECT * FROM users WHERE id = ?');
            $st->execute([$id]);
            login_user($st->fetch());
            flash($first ? 'Welkom! Je account is aangemaakt. Als eerste gebruiker ben je beheerder.' : 'Welkom! Je account is aangemaakt.');
            redirect('index.php');
        }
    }
}

auth_page_start('Account aanmaken');
?>
    <h1><?= $first ? 'Welkom bij ' . e(cfg('app_name')) : 'Account aanmaken' ?></h1>
    <?php if ($first): ?><p class="lead">Maak het eerste account aan. Dit wordt het beheerdersaccount.</p><?php endif; ?>
    <form method="post" action="register.php">
      <?= csrf_field() ?>
      <div class="field">
        <label for="name">Naam</label>
        <input type="text" id="name" name="name" value="<?= e($name) ?>" maxlength="100" autocomplete="name" required autofocus>
      </div>
      <div class="field">
        <label for="email">E-mailadres</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="username" required>
      </div>
      <div class="field">
        <label for="password">Wachtwoord</label>
        <input type="password" id="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required>
        <span class="hint">Minimaal 8 tekens.</span>
      </div>
      <div class="field">
        <label for="password2">Herhaal wachtwoord</label>
        <input type="password" id="password2" name="password2" minlength="8" maxlength="72" autocomplete="new-password" required>
      </div>
      <?php foreach ($errors as $err): ?><p class="form-error" role="alert"><?= e($err) ?></p><?php endforeach; ?>
      <button class="btn primary block" type="submit">Account aanmaken</button>
    </form>
    <?php if (!$first): ?><p class="auth-links">Heb je al een account? <a href="login.php">Inloggen</a></p><?php endif; ?>
<?php auth_page_end();
