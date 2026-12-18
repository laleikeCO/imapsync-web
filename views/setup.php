<?php
// views/setup.php – Einstellungen und Systemcheck
$s = Settings::all();

// --- Systemcheck: [Status ok|warn|fail, Titel, Erläuterung] ---
$checks = [];

$bin = Jobs::imapsyncPath();
$checks[] = $bin
    ? ['ok', 'imapsync gefunden', $bin]
    : ['fail', 'imapsync nicht gefunden', 'Installieren (macOS: brew install imapsync) oder IMAPSYNC_PATH in .env setzen.'];

$php = Jobs::phpCli();
$checks[] = $php
    ? ['ok', 'Hintergrund-Worker möglich', "PHP-CLI: $php – die Migration läuft auch bei geschlossenem Browser weiter."]
    : ['warn', 'PHP-CLI nicht gefunden', 'Ohne Worker läuft die Warteschlange nur, solange das Dashboard offen ist. PHP_CLI_PATH in .env setzen.'];

$writable = is_writable(DATA_DIR) && is_writable(DATA_DIR . '/logs') && is_writable(DATA_DIR . '/work') && is_writable(DATA_DIR . '/work/tmp');
$checks[] = $writable
    ? ['ok', 'Datenverzeichnis beschreibbar', DATA_DIR]
    : ['fail', 'Datenverzeichnis nicht beschreibbar', DATA_DIR . ' samt logs/ und work/ muss dem Nutzer gehören, unter dem PHP läuft.'];

$checks[] = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)
    ? ['ok', 'Prozesse können gestartet werden', 'PHP-Funktion exec ist verfügbar.']
    : ['fail', 'exec ist deaktiviert', 'Ohne exec kann imapsync nicht gestartet werden (disable_functions in der php.ini).'];

if (Mailer::isConfigured()) {
    $checks[] = ['ok', 'Login-Mails über Resend', 'RESEND_API_KEY und MAIL_FROM sind in .env gesetzt.'];
} else {
    $checks[] = ['fail', 'Resend ist nicht eingerichtet', 'RESEND_API_KEY und MAIL_FROM in .env eintragen – sonst kommt kein Login-Code an.'];
}
if (Env::bool('DEV_LOGIN_LOG')) {
    $checks[] = ['warn', 'Entwicklungsmodus für den Login ist an', 'DEV_LOGIN_LOG=1 schreibt Login-Codes bei Zugriff von localhost ins Log. Auf dem Server abschalten.'];
}

$wl      = DATA_DIR . '/allowed_emails.txt';
$wlCount = is_readable($wl) ? count(array_filter(file($wl, FILE_IGNORE_NEW_LINES) ?: [], static fn($l) => preg_match('/^[a-f0-9]{64}$/i', trim($l)))) : 0;
$checks[] = $wlCount > 0
    ? ['ok', 'Zugelassene Adressen', "$wlCount Eintrag/Einträge in allowed_emails.txt"]
    : ['fail', 'Keine zugelassenen Adressen', 'protected/allowed_emails.txt braucht pro Adresse eine SHA256-Zeile.'];

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$https && !$local) {
    $checks[] = ['fail', 'Kein HTTPS', 'Die Seite wird unverschlüsselt aufgerufen. Passwörter und Sitzung sind so mitlesbar.'];
}

$legacy = DATA_DIR . '/accounts.json';
if (is_readable($legacy) && strlen(trim((string)file_get_contents($legacy))) > 2) {
    $checks[] = ['warn', 'Alte accounts.json enthält Klartext-Passwörter', 'Die Konten liegen jetzt verschlüsselt in app.sqlite. Bitte protected/accounts.json löschen.'];
}

$busy  = Jobs::hasWork();
$input = 'w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm placeholder-slate-500 focus:outline-none focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400';
$label = 'block text-sm text-slate-300 mb-1.5';
$dot   = ['ok' => 'bg-emerald-400', 'warn' => 'bg-amber-400', 'fail' => 'bg-red-400'];
$word  = ['ok' => 'In Ordnung', 'warn' => 'Hinweis', 'fail' => 'Handlungsbedarf'];
?>
<header class="border-b border-slate-800 bg-slate-950/80 backdrop-blur sticky top-0 z-30">
  <div class="max-w-4xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
    <div class="flex items-center gap-3">
      <span class="font-semibold tracking-tight">imapsync</span>
      <span class="text-slate-600">/</span>
      <span class="text-sm text-slate-300">Einstellungen</span>
    </div>
    <div class="flex items-center gap-2">
      <?php if (Settings::isConfigured()): ?>
        <a href="/" class="text-sm text-slate-300 hover:text-white px-3 py-1.5 rounded-lg hover:bg-slate-800 transition">Zum Dashboard</a>
      <?php endif; ?>
      <button type="button" data-action="logout" class="text-sm text-slate-400 hover:text-white px-3 py-1.5 rounded-lg hover:bg-slate-800 transition">Abmelden</button>
    </div>
  </div>
</header>

<main class="max-w-4xl mx-auto px-4 sm:px-6 py-8 space-y-8">

  <?php if ($busy): ?>
    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
      Es laufen oder warten noch Jobs. Die Einstellungen lassen sich erst nach „Alles stoppen“ im Dashboard ändern.
    </div>
  <?php endif; ?>

  <form id="setupForm" class="space-y-6" novalidate>
    <div class="grid md:grid-cols-2 gap-6">
      <?php foreach (['source' => ['Quellserver', 'Von hier werden die Mails gelesen. Hier wird nie etwas gelöscht.'],
                      'target' => ['Zielserver', 'Hierhin werden die Mails kopiert.']] as $k => [$title, $hint]): ?>
        <section class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5 space-y-4">
          <div>
            <h2 class="font-medium"><?= $e($title) ?></h2>
            <p class="text-xs text-slate-400 mt-0.5"><?= $e($hint) ?></p>
          </div>
          <div class="grid grid-cols-3 gap-3">
            <div class="col-span-2">
              <label class="<?= $label ?>" for="<?= $k ?>_host">Host</label>
              <input class="<?= $input ?> font-mono" id="<?= $k ?>_host" name="<?= $k ?>_host" required
                     value="<?= $e($s["{$k}_host"]) ?>" placeholder="imap.example.com" autocomplete="off" spellcheck="false">
            </div>
            <div>
              <label class="<?= $label ?>" for="<?= $k ?>_port">Port</label>
              <input class="<?= $input ?> font-mono" id="<?= $k ?>_port" name="<?= $k ?>_port" type="number" min="1" max="65535"
                     value="<?= (int)$s["{$k}_port"] ?>">
            </div>
          </div>
          <label class="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" name="<?= $k ?>_ssl" value="1" <?= $s["{$k}_ssl"] ? 'checked' : '' ?> class="h-4 w-4 rounded border-slate-600 bg-slate-950 text-indigo-500">
            Verschlüsselt verbinden (SSL/TLS, üblich auf Port 993)
          </label>
        </section>
      <?php endforeach; ?>
    </div>

    <section class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5 space-y-4">
      <h2 class="font-medium">Ablauf</h2>
      <div class="grid sm:grid-cols-2 gap-4">
        <div>
          <label class="<?= $label ?>" for="max_concurrent">Gleichzeitige Läufe</label>
          <input class="<?= $input ?>" id="max_concurrent" name="max_concurrent" type="number" min="1" max="10" value="<?= (int)$s['max_concurrent'] ?>">
          <p class="text-xs text-slate-500 mt-1">Wie viele Postfächer parallel kopiert werden (1–10).</p>
        </div>
        <div>
          <label class="<?= $label ?>" for="max_attempts">Versuche pro Konto</label>
          <input class="<?= $input ?>" id="max_attempts" name="max_attempts" type="number" min="1" max="5" value="<?= (int)$s['max_attempts'] ?>">
          <p class="text-xs text-slate-500 mt-1">Bei Verbindungsabbruch wird nach 1, 5 und 15 Minuten neu gestartet.</p>
        </div>
      </div>
      <label class="flex items-start gap-2 text-sm text-slate-300">
        <input type="checkbox" name="tls_verify" value="1" <?= $s['tls_verify'] ? 'checked' : '' ?> class="mt-0.5 h-4 w-4 rounded border-slate-600 bg-slate-950 text-indigo-500">
        <span>TLS-Zertifikate prüfen <span class="block text-xs text-slate-500">Gilt für Login-Test und „Zielpostfach leeren“. Nur abschalten, wenn ein Server ein selbst signiertes Zertifikat hat.</span></span>
      </label>
      <label class="flex items-start gap-2 text-sm text-slate-300">
        <input type="checkbox" name="delete2duplicates" value="1" <?= $s['delete2duplicates'] ? 'checked' : '' ?> class="mt-0.5 h-4 w-4 rounded border-slate-600 bg-slate-950 text-indigo-500">
        <span>Doppelte Mails auf dem Ziel löschen <span class="block text-xs text-slate-500">imapsync-Option <code>--delete2duplicates</code>. Löscht im Zielpostfach – nur einschalten, wenn das Ziel noch nicht anderweitig genutzt wird.</span></span>
      </label>
    </section>

    <div class="flex items-center gap-3">
      <button type="submit" <?= $busy ? 'disabled' : '' ?>
              class="bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-lg px-5 py-2.5 text-sm font-medium transition">
        Speichern
      </button>
      <p id="setupError" class="hidden text-sm text-red-300" role="alert"></p>
    </div>
  </form>

  <section class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5">
    <h2 class="font-medium mb-1">Systemcheck</h2>
    <p class="text-xs text-slate-400 mb-4">Zugangsdaten für Resend und optionale Pfade stehen in der Datei <code>.env</code> (Vorlage: <code>.env.example</code>).</p>
    <ul class="divide-y divide-slate-800">
      <?php foreach ($checks as [$state, $title, $text]): ?>
        <li class="py-3 flex gap-3">
          <span class="mt-1.5 h-2.5 w-2.5 rounded-full flex-none <?= $dot[$state] ?>" aria-hidden="true"></span>
          <div class="min-w-0">
            <p class="text-sm"><?= $e($title) ?> <span class="text-xs text-slate-500">· <?= $word[$state] ?></span></p>
            <p class="text-xs text-slate-400 break-words"><?= $e($text) ?></p>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</main>
