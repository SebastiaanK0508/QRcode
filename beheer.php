<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_admin();
require __DIR__ . '/inc/layout.php';

$formErrors = [];
$form = ['name' => '', 'email' => '', 'role' => 'user'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $targetId = (string) ($_POST['user'] ?? '');
    if (!form_csrf_ok()) {
        flash('Sessie verlopen, probeer het opnieuw.', 'error');
        redirect('beheer.php');
    }

    if ($action === 'registration') {
        set_app_setting('registration', ($_POST['value'] ?? '') === '1');
        flash(($_POST['value'] ?? '') === '1' ? 'Aanmelden staat open: iedereen met de link kan een account maken.' : 'Aanmelden is gesloten. Alleen beheerders kunnen nog accounts aanmaken.');
        redirect('beheer.php');
    }

    if ($action === 'create') {
        $form = [
            'name'  => trim((string) ($_POST['name'] ?? '')),
            'email' => normalize_email((string) ($_POST['email'] ?? '')),
            'role'  => ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'user',
        ];
        if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
            $formErrors[] = 'Vul een naam in (maximaal 100 tekens).';
        }
        if (!valid_email($form['email'])) {
            $formErrors[] = 'Vul een geldig e-mailadres in.';
        } elseif (email_taken($form['email'])) {
            $formErrors[] = 'Er bestaat al een account met dit e-mailadres.';
        }
        if (!$formErrors) {
            $password = random_password();
            create_user($form['name'], $form['email'], $password, $form['role']);
            $_SESSION['reveal'] = ['email' => $form['email'], 'password' => $password, 'new' => true];
            redirect('beheer.php');
        }
    } elseif (is_uuid($targetId)) {
        $st = db()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$targetId]);
        $target = $st->fetch();
        if (!$target) {
            flash('Deze gebruiker bestaat niet meer.', 'error');
            redirect('beheer.php');
        }
        if ($target['id'] === $me['id'] && in_array($action, ['toggle', 'role', 'delete'], true)) {
            flash('Je eigen account wijzig je via Account.', 'error');
            redirect('beheer.php');
        }
        switch ($action) {
            case 'toggle':
                $on = (int) $target['is_active'] === 1 ? 0 : 1;
                db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$on, $target['id']]);
                flash($on ? "{$target['name']} is weer actief." : "{$target['name']} is uitgeschakeld. Inloggen kan niet meer en dynamische codes van dit account werken niet meer.");
                break;
            case 'role':
                $role = $target['role'] === 'admin' ? 'user' : 'admin';
                db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $target['id']]);
                flash($role === 'admin' ? "{$target['name']} is nu beheerder." : "{$target['name']} is nu gewone gebruiker.");
                break;
            case 'reset':
                $password = random_password();
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $target['id']]);
                clear_attempts($target['email']);
                $_SESSION['reveal'] = ['email' => $target['email'], 'password' => $password, 'new' => false];
                break;
            case 'delete':
                delete_user($target['id']);
                flash("{$target['name']} en alle bijbehorende codes en bestanden zijn verwijderd.");
                break;
        }
        redirect('beheer.php');
    }
}

$reveal = $_SESSION['reveal'] ?? null;
unset($_SESSION['reveal']);

$pdo = db();
$totals = $pdo->query("SELECT
    (SELECT COUNT(*) FROM users) AS users,
    (SELECT COUNT(*) FROM codes) AS codes,
    (SELECT COUNT(*) FROM codes WHERE mode = 'dynamic') AS dynamic,
    (SELECT COALESCE(SUM(size), 0) FROM files) AS storage")->fetch();
$st = $pdo->prepare('SELECT COUNT(*) FROM scans WHERE scanned_at >= ?');
$st->execute([date('Y-m-d 00:00:00', strtotime('-29 days'))]);
$scans30 = (int) $st->fetchColumn();

$users = $pdo->query("SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at, u.last_login_at,
        (SELECT COUNT(*) FROM codes c WHERE c.user_id = u.id) AS codes,
        (SELECT COUNT(*) FROM scans s JOIN codes c ON c.id = s.code_id WHERE c.user_id = u.id) AS scans,
        (SELECT COALESCE(SUM(f.size), 0) FROM files f WHERE f.user_id = u.id) AS storage
    FROM users u ORDER BY u.created_at")->fetchAll();

$regOpen = (bool) app_setting('registration', (bool) cfg('registration'));
$fmtDate = static fn (?string $d): string => $d ? date('d-m-Y H:i', strtotime($d)) : 'nooit';
$num = static fn (int|string $n): string => number_format((int) $n, 0, ',', '.');

page_start('Beheer', 'beheer', 'Gebruikers, aanmelden en het gebruik van de hele installatie.');
?>
<?php if ($reveal): ?>
<div class="notice ok" role="status">
  <?= $reveal['new'] ? 'Account aangemaakt voor' : 'Nieuw wachtwoord voor' ?> <strong><?= e($reveal['email']) ?></strong>:
  <span class="secret"><?= e($reveal['password']) ?></span>
  <br><span class="small">Geef dit tijdelijke wachtwoord door; het wordt maar één keer getoond. De gebruiker kan het daarna wijzigen via Account.</span>
</div>
<?php endif; ?>

<div class="stats">
  <div class="card stat"><div class="value"><?= $num($totals['users']) ?></div><div class="label">Gebruikers</div></div>
  <div class="card stat"><div class="value"><?= $num($totals['codes']) ?></div><div class="label">QR-codes (<?= $num($totals['dynamic']) ?> dynamisch)</div></div>
  <div class="card stat"><div class="value"><?= $num($scans30) ?></div><div class="label">Scans (30 dagen)</div></div>
  <div class="card stat"><div class="value"><?= e(format_bytes((int) $totals['storage'])) ?></div><div class="label">Opslag bestanden</div></div>
</div>

<section class="card" style="margin-bottom:16px">
  <div class="card-head"><div><h2>Gebruikers</h2><p>Uitgeschakelde accounts kunnen niet inloggen en hun dynamische codes werken niet meer.</p></div></div>
  <div class="table-scroll">
    <table class="table">
      <thead><tr>
        <th>Gebruiker</th><th>Rol en status</th><th class="num">Codes</th><th class="num">Scans</th><th class="num">Opslag</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($users as $u): $self = $u['id'] === $me['id']; ?>
        <tr>
          <td><strong><?= e($u['name']) ?></strong><?= $self ? ' <span class="muted small">(jij)</span>' : '' ?><br><span class="muted small"><?= e($u['email']) ?></span>
            <br><span class="muted small">Laatst ingelogd: <?= e($fmtDate($u['last_login_at'])) ?></span></td>
          <td><?= $u['role'] === 'admin' ? '<span class="badge accent">Beheerder</span>' : '<span class="badge">Gebruiker</span>' ?>
            <?= (int) $u['is_active'] === 1 ? '<span class="badge dyn">Actief</span>' : '<span class="badge off">Uitgeschakeld</span>' ?></td>
          <td class="num"><?= $num($u['codes']) ?></td>
          <td class="num"><?= $num($u['scans']) ?></td>
          <td class="num"><?= e(format_bytes((int) $u['storage'])) ?></td>
          <td>
            <div class="row-actions">
            <?php if (!$self): ?>
              <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="user" value="<?= e($u['id']) ?>">
                <button class="btn sm" name="action" value="toggle"><?= (int) $u['is_active'] === 1 ? 'Uitschakelen' : 'Inschakelen' ?></button>
                <button class="btn sm" name="action" value="role"><?= $u['role'] === 'admin' ? 'Maak gebruiker' : 'Maak beheerder' ?></button>
                <button class="btn sm" name="action" value="reset" data-confirm="Een nieuw tijdelijk wachtwoord maken voor <?= e($u['name']) ?>? Het oude wachtwoord werkt dan niet meer.">Nieuw wachtwoord</button>
                <button class="btn sm danger" name="action" value="delete" data-confirm="<?= e($u['name']) ?> verwijderen, met alle <?= $num($u['codes']) ?> QR-codes, scans en bestanden? Dit kan niet ongedaan worden gemaakt.">Verwijderen</button>
              </form>
            <?php else: ?>
              <a class="btn sm" href="account.php">Account</a>
            <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="split even">
  <section class="card">
    <div class="card-head"><div><h2>Gebruiker toevoegen</h2><p>Er wordt een tijdelijk wachtwoord gemaakt dat je zelf doorgeeft.</p></div></div>
    <form method="post" action="beheer.php" class="stack" style="gap:12px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div class="field"><label for="n-name">Naam</label><input type="text" id="n-name" name="name" value="<?= e($form['name']) ?>" maxlength="100" required></div>
        <div class="field"><label for="n-email">E-mailadres</label><input type="email" id="n-email" name="email" value="<?= e($form['email']) ?>" maxlength="190" required autocomplete="off"></div>
        <div class="field"><label for="n-role">Rol</label>
          <select id="n-role" name="role">
            <option value="user"<?= $form['role'] === 'user' ? ' selected' : '' ?>>Gebruiker</option>
            <option value="admin"<?= $form['role'] === 'admin' ? ' selected' : '' ?>>Beheerder</option>
          </select></div>
      </div>
      <?php foreach ($formErrors as $err): ?><p class="form-error" role="alert"><?= e($err) ?></p><?php endforeach; ?>
      <div><button class="btn primary" type="submit">Gebruiker toevoegen</button></div>
    </form>
  </section>

  <section class="card">
    <div class="card-head"><div><h2>Aanmelden</h2></div></div>
    <form method="post" action="beheer.php" class="switch-row">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="registration">
      <div>
        <strong><?= $regOpen ? 'Open' : 'Gesloten' ?></strong>
        <p class="muted small" style="margin:2px 0 0"><?= $regOpen
            ? 'Iedereen met de link kan zelf een account aanmaken via register.php.'
            : 'Alleen beheerders kunnen accounts aanmaken.' ?></p>
      </div>
      <button class="btn" name="value" value="<?= $regOpen ? '0' : '1' ?>" style="flex:none"><?= $regOpen ? 'Sluiten' : 'Openzetten' ?></button>
    </form>
    <hr class="divider">
    <table class="table small">
      <tr><td class="muted">Adres voor dynamische codes</td><td class="num"><?= e(public_base()) ?></td></tr>
      <tr><td class="muted">Opslag per gebruiker</td><td class="num"><?= e(format_bytes(upload_quota_bytes())) ?></td></tr>
      <tr><td class="muted">Max. per bestand</td><td class="num"><?= e(format_bytes(max_upload_bytes())) ?></td></tr>
      <tr><td class="muted">PHP / database</td><td class="num"><?= e(PHP_VERSION) ?> / <?= e((string) db()->getAttribute(PDO::ATTR_SERVER_VERSION)) ?></td></tr>
    </table>
  </section>
</div>
<script>
document.querySelectorAll('[data-confirm]').forEach((b) => b.addEventListener('click', (e) => {
  if (!confirm(b.dataset.confirm)) e.preventDefault();
}));
</script>
<?php page_end();
