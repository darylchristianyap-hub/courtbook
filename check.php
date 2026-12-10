<?php
// CourtBook setup checker. Open  http://localhost/courtbook/check.php  to find out why something does not work.
// Only works from the same computer (localhost) because it shows technical details.
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('Open this page on the server computer itself: http://localhost/courtbook/check.php'); }
ini_set('display_errors', '0');
$rows = []; $todo = [];
function row(string $name, bool $ok, string $detail = '', string $fix = '', bool $required = true) { global $rows, $todo; $rows[] = [$name, $ok, $detail, $required]; if (!$ok && $fix !== '' && $required) $todo[] = $fix; }
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// 1. PHP
row('PHP version', version_compare(PHP_VERSION, '7.4', '>='), PHP_VERSION, 'Use a newer XAMPP (PHP 7.4 or newer; 8.1+ recommended).');
foreach ([['pdo_mysql', true, 'In XAMPP: edit php.ini and remove the ; before extension=pdo_mysql, then restart Apache.'], ['json', true, ''], ['session', true, ''], ['mbstring', false, ''], ['curl', false, 'Optional, but needed for online payments/SMS (or enable allow_url_fopen).'], ['openssl', false, 'Needed for secure email (SMTP) and PayMongo/Semaphore (https).'], ['gd', false, 'Optional: used to resize/clean uploaded pictures.']] as [$ext, $req, $fix]) row("PHP extension: $ext", extension_loaded($ext), $req ? 'required' : 'optional', $fix, $req);

// 2. Files: stray bytes before <?php (a Notepad "BOM") break every reply
$bad = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) { if ($f->getExtension() !== 'php' || strpos($f->getPathname(), DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR) !== false) continue; $s = (string)file_get_contents($f->getPathname(), false, null, 0, 8); if (substr($s, 0, 5) !== '<?php') $bad[] = str_replace(__DIR__, '', $f->getPathname()); }
row('PHP files start cleanly (no hidden characters / BOM)', !$bad, $bad ? 'Problem in: ' . implode(', ', array_slice($bad, 0, 5)) : 'ok', 'Re-copy those PHP files, or save them as "UTF-8 without BOM" (use VS Code or Notepad++, not old Notepad).');
foreach (['includes/http.php', 'includes/payments.php', 'includes/sms.php', 'includes/mailer.php', 'includes/reminders.php', 'includes/uploads.php', 'api/me.php', 'api/forgot_password.php'] as $f) $miss = (!isset($miss) ? [] : $miss) + (is_file(__DIR__ . '/' . $f) ? [] : [$f => 1]);
row('All program files are present', empty($miss), empty($miss) ? 'ok' : 'Missing: ' . implode(', ', array_keys($miss)), 'Copy the COMPLETE courtbook folder from the zip again (some files were not copied).');
foreach (['uploads/avatars', 'uploads/proofs', 'uploads/qr'] as $d) row("Folder writable: $d", is_dir(__DIR__ . "/$d") && is_writable(__DIR__ . "/$d"), '', "Create the folder $d and make it writable (on Linux/macOS: chmod 775).", $d !== 'uploads/qr');

// 3. Database
$pdo = null; $dbErr = '';
try { require_once __DIR__ . '/config/database.php'; $pdo = db(); } catch (Throwable $e) { $dbErr = $e->getMessage(); }
row('Database connection', $pdo !== null, $pdo ? 'connected to ' . (getenv('CB_DB_NAME') ?: DB_NAME) : $dbErr, 'Start MySQL in the XAMPP Control Panel. Then check config/database.php: host, user (root), password (empty by default) and database name (courtbook_db). If the database does not exist, import database/courtbook_db.sql in phpMyAdmin.');
if ($pdo) {
    $cols = []; foreach ($pdo->query("SELECT table_name t, column_name c FROM information_schema.columns WHERE table_schema = DATABASE()")->fetchAll() as $r) $cols[$r['t']][$r['c']] = 1;
    $need = ['users' => ['id', 'password', 'avatar', 'pw_version', 'sms_opt_in'], 'courts' => ['id'], 'bookings' => ['id', 'duration_hours', 'pay_at_venue', 'soon_reminder_sent'], 'booking_slots' => ['booking_id'], 'payments' => ['id', 'gateway', 'reference_no', 'proof_image'], 'settings' => ['setting_key'], 'password_resets' => ['token_hash'], 'sms_log' => ['id'], 'mail_log' => ['id'], 'notifications' => ['id']];
    $missing = []; foreach ($need as $t => $cs) foreach ($cs as $c) if (empty($cols[$t][$c])) $missing[] = isset($cols[$t]) ? "$t.$c" : "table $t";
    $missing = array_values(array_unique($missing));
    $noTables = empty($cols);
    $fix = $noTables ? 'The database is empty: import database/courtbook_db.sql in phpMyAdmin (Import tab).' : 'Your database is from an older version. In phpMyAdmin select courtbook_db > Import and run database/upgrade_v2.sql first (if you never did), then database/upgrade_v3.sql.';
    row('Database is up to date', !$missing, $missing ? 'Missing: ' . implode(', ', array_slice($missing, 0, 8)) . (count($missing) > 8 ? ' ...' : '') : 'all tables and columns found', $fix);
    if (!$missing) { $n = (int)$pdo->query('SELECT COUNT(*) FROM courts')->fetchColumn(); row('Courts set up', $n > 0, "$n court(s)", 'Add courts in Admin > Courts, or re-import the sample data.'); }
}
// 4. Can the web server answer an API request with clean JSON?
$self = (!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/api/me.php';
$ctx = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true]]); $raw = @file_get_contents($self, false, $ctx); $j = $raw !== false ? json_decode($raw, true) : null;
row('API answers with clean JSON', is_array($j) && !empty($j['ok']), $raw === false ? "Could not request $self from the server itself" : (is_array($j) ? (!empty($j['ok']) ? 'api/me.php works' : 'api/me.php replied with an error: ' . ($j['error'] ?? 'unknown')) : 'The server replied with this instead of JSON: ' . mb_substr(trim(strip_tags($raw)), 0, 300)), 'If it shows a PHP error message, send that message to whoever maintains the site. If it says "could not request", try opening ' . $self . ' in your browser: you should see {"ok":true ...}.');
foreach (['config/payments.php' => 'PayMongo (optional)', 'config/sms.php' => 'SMS reminders (optional)', 'config/mail.php' => 'Email for "forgot password" (optional)'] as $f => $label) row("Settings file: $label", is_file(__DIR__ . '/' . $f), is_file(__DIR__ . '/' . $f) ? 'found' : 'not created yet (using safe defaults)', '', false);
$allOk = !array_filter($rows, fn($r) => !$r[1] && $r[3]);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>CourtBook setup check</title>
<style>body{font-family:system-ui,Segoe UI,sans-serif;background:#f4f8f6;color:#1f2a26;margin:0;padding:24px}.w{max-width:820px;margin:0 auto}h1{color:#245a42;margin:0 0 4px}.card{background:#fff;border:1px solid #e1e9e4;border-radius:18px;padding:20px 24px;margin:16px 0}
table{width:100%;border-collapse:collapse}td{padding:9px 6px;border-top:1px solid #e1e9e4;vertical-align:top;font-size:14px}td:first-child{width:46%}.ok{color:#245a42;font-weight:700}.no{color:#9b3b34;font-weight:700}.opt{color:#8a5a10;font-weight:700}small{color:#5d6b65}
.banner{padding:14px 18px;border-radius:14px;font-weight:600}.good{background:#e4f3ea;color:#245a42}.badb{background:#fbe6e3;color:#9b3b34}li{margin:6px 0}</style></head><body><div class="w">
<h1>CourtBook setup check</h1><small>Page: <?= $h($_SERVER['HTTP_HOST'] ?? '') . $h($_SERVER['SCRIPT_NAME'] ?? '') ?> · PHP <?= $h(PHP_VERSION) ?></small>
<div class="card"><div class="banner <?= $allOk ? 'good' : 'badb' ?>"><?= $allOk ? 'Everything required looks fine. Open the site: ' : 'Something needs attention. Fix the items marked ✗ below, then reload this page.' ?><?= $allOk ? '<a href="index.html">index.html</a>' : '' ?></div>
<?php if ($todo): ?><ol><?php foreach (array_unique($todo) as $t): ?><li><?= $h($t) ?></li><?php endforeach; ?></ol><?php endif; ?></div>
<div class="card"><table><?php foreach ($rows as [$n, $ok, $d, $req]): ?><tr><td><?= $h($n) ?></td><td><?= $ok ? '<span class="ok">✓</span>' : ($req ? '<span class="no">✗</span>' : '<span class="opt">–</span>') ?> <small><?= $h($d) ?></small></td></tr><?php endforeach; ?></table></div>
<p><small>Tip: the site must be opened as <b>http://localhost/courtbook/</b> (Apache and MySQL both started in XAMPP). Opening the .html files by double-clicking does not work. Delete check.php when you put the site online.</small></p></div></body></html>
