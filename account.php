<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login();
require __DIR__ . '/inc/layout.php';

$errors = ['profile' => [], 'password' => [], 'delete' => []];

/** Controleert het huidige wachtwoord van de ingelogde gebruiker. */
function check_current_password(string $userId, string $password): bool
{
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$userId]);
    return password_verify($password, (string) $st->fetchColumn());
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!form_csrf_ok()) {
        $errors[$action === 'password' || $action === 'delete' ? $action : 'profile'][] = 'Sessie verlopen, probeer het opnieuw.';
    } elseif ($action === 'profile') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = normalize_email((string) ($_POST['email'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['profile'][] = 'Vul je naam in (maximaal 100 tekens).';
        }
        if (!valid_email($email)) {
            $errors['profile'][] = 'Vul een geldig e-mailadres in.';
        } elseif ($email !== $user['email']) {
            if (email_taken($email, $user['id'])) {
                $errors['profile'][] = 'Er bestaat al een account met dit e-mailadres.';
            } elseif (!check_current_password($user['id'], (string) ($_POST['current'] ?? ''))) {
                $errors['profile'][] = 'Vul je huidige wachtwoord in om je e-mailadres te wijzigen.';
            }
        }
        if (!$errors['profile']) {
            db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email, $user['id']]);
            flash('Je gegevens zijn opgeslagen.');
            redirect('account.php');
        }
    } elseif ($action === 'password') {
        $new = (string) ($_POST['new'] ?? '');
        if (too_many_attempts($user['email'])) {
            $errors['password'][] = 'Te veel mislukte pogingen. Probeer het over een kwartier opnieuw.';
        } elseif (!check_current_password($user['id'], (string) ($_POST['current'] ?? ''))) {
            record_failed_attempt($user['email']);
            $errors['password'][] = 'Je huidige wachtwoord klopt niet.';
        } elseif ($p = password_problem($new)) {
            $errors['password'][] = $p;
        } elseif ($new !== (string) ($_POST['new2'] ?? '')) {
            $errors['password'][] = 'De nieuwe wachtwoorden zijn niet gelijk.';
        }
        if (!$errors['password']) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('Je wachtwoord is gewijzigd.');
            redirect('account.php');
        }
    } elseif ($action === 'delete') {
        if ($user['role'] === 'admin' && admin_count() <= 1 && user_count() > 1) {
            $errors['delete'][] = 'Je bent de enige beheerder. Maak eerst iemand anders beheerder in Beheer.';
        } elseif (!check_current_password($user['id'], (string) ($_POST['current'] ?? ''))) {
            record_failed_attempt($user['email']);
            $errors['delete'][] = 'Je wachtwoord klopt niet.';
        } else {
            delete_user($user['id']);
            logout_user();
            session_start();
            flash('Je account en al je gegevens zijn verwijderd.');
            redirect(user_count() === 0 ? 'register.php' : 'login.php');
        }
    }
    $user = current_user(true);
}

$st = db()->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(mode = 'dynamic'), 0) AS dynamic FROM codes WHERE user_id = ?");
$st->execute([$user['id']]);
$counts = $st->fetch();
$st = db()->prepare('SELECT COUNT(*) FROM scans s JOIN codes c ON c.id = s.code_id WHERE c.user_id = ?');
$st->execute([$user['id']]);
$scans = (int) $st->fetchColumn();
$used = storage_used($user['id']);
$quota = upload_quota_bytes();
$pct = min(100, (int) round($used / $quota * 100));

$fmtDate = static fn (?string $d): string => $d ? date('d-m-Y H:i', strtotime($d)) : '—';

$errList = static function (array $list): string {
    $out = '';
    foreach ($list as $msg) {
        $out .= '<p class="form-error" role="alert">' . e($msg) . '</p>';
    }
    return $out;
};

page_start('Account', 'account', 'Je gegevens, wachtwoord en opslag.');
?>
<div class="split">
  <div class="stack">
    <section class="card">
      <div class="card-head"><div><h2>Gegevens</h2></div></div>
      <form method="post" action="account.php" class="stack" style="gap:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="profile">
        <div class="form-grid">
          <div class="field"><label for="name">Naam</label>
            <input type="text" id="name" name="name" value="<?= e($user['name']) ?>" maxlength="100" autocomplete="name" required></div>
          <div class="field"><label for="email">E-mailadres</label>
            <input type="email" id="email" name="email" value="<?= e($user['email']) ?>" maxlength="190" autocomplete="username" required></div>
          <div class="field full" id="current-wrap"><label for="p-current">Huidig wachtwoord</label>
            <input type="password" id="p-current" name="current" autocomplete="current-password">
            <span class="hint">Alleen nodig als je je e-mailadres wijzigt.</span></div>
        </div>
        <?= $errList($errors['profile']) ?>
        <div><button class="btn primary" type="submit">Opslaan</button></div>
      </form>
    </section>

    <section class="card">
      <div class="card-head"><div><h2>Wachtwoord wijzigen</h2></div></div>
      <form method="post" action="account.php" class="stack" style="gap:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <input type="email" name="username" value="<?= e($user['email']) ?>" autocomplete="username" hidden>
        <div class="form-grid">
          <div class="field full"><label for="w-current">Huidig wachtwoord</label>
            <input type="password" id="w-current" name="current" autocomplete="current-password" required></div>
          <div class="field"><label for="w-new">Nieuw wachtwoord</label>
            <input type="password" id="w-new" name="new" minlength="8" maxlength="72" autocomplete="new-password" required>
            <span class="hint">Minimaal 8 tekens.</span></div>
          <div class="field"><label for="w-new2">Herhaal nieuw wachtwoord</label>
            <input type="password" id="w-new2" name="new2" minlength="8" maxlength="72" autocomplete="new-password" required></div>
        </div>
        <?= $errList($errors['password']) ?>
        <div><button class="btn primary" type="submit">Wachtwoord wijzigen</button></div>
      </form>
    </section>

    <section class="card danger-zone">
      <div class="card-head"><div><h2>Account verwijderen</h2>
        <p>Verwijdert je account, al je QR-codes, scanstatistieken en geüploade bestanden. Dit kan niet ongedaan worden gemaakt.
        Dynamische codes die al geprint zijn, werken daarna niet meer.</p></div></div>
      <form method="post" action="account.php" class="stack" style="gap:12px" id="delete-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <div class="field" style="max-width:320px"><label for="d-current">Wachtwoord ter bevestiging</label>
          <input type="password" id="d-current" name="current" autocomplete="current-password" required></div>
        <?= $errList($errors['delete']) ?>
        <div><button class="btn danger" type="submit">Account definitief verwijderen</button></div>
      </form>
    </section>
  </div>

  <aside>
    <section class="card">
      <h2 style="margin-bottom:10px">Overzicht</h2>
      <table class="table">
        <tr><td class="muted">QR-codes</td><td class="num"><?= (int) $counts['total'] ?></td></tr>
        <tr><td class="muted">Waarvan dynamisch</td><td class="num"><?= (int) $counts['dynamic'] ?></td></tr>
        <tr><td class="muted">Scans totaal</td><td class="num"><?= number_format($scans, 0, ',', '.') ?></td></tr>
        <tr><td class="muted">Rol</td><td class="num"><?= $user['role'] === 'admin' ? 'Beheerder' : 'Gebruiker' ?></td></tr>
        <tr><td class="muted">Lid sinds</td><td class="num"><?= e($fmtDate($user['created_at'])) ?></td></tr>
      </table>
    </section>
    <section class="card">
      <h2>Opslag</h2>
      <div class="meter<?= $pct >= 90 ? ' full' : '' ?>" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="Gebruikte opslag"><span style="width:<?= max($pct, $used > 0 ? 1 : 0) ?>%"></span></div>
      <p class="muted small" style="margin:0"><?= e(format_bytes($used)) ?> van <?= e(format_bytes($quota)) ?> gebruikt (<?= $pct ?>%) voor bestanden achter dynamische codes.</p>
    </section>
  </aside>
</div>
<script>
document.getElementById('delete-form').addEventListener('submit', (e) => {
  if (!confirm('Weet je het zeker? Je account en al je QR-codes worden definitief verwijderd.')) e.preventDefault();
});
</script>
<?php page_end();
