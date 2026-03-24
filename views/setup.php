<?php
// views/setup.php
$cfg = Config::all();
$imapsyncFound = '';
foreach (['/opt/homebrew/bin/imapsync', '/usr/local/bin/imapsync', '/usr/bin/imapsync'] as $p) {
    if (is_executable($p)) { $imapsyncFound = $p; break; }
}
$smtp = $cfg['smtp'] ?? [];
?>
<div class="max-w-2xl mx-auto px-4 py-10 space-y-8">

  <div class="flex items-center justify-between">
    <div>
      <h1 class="text-xl font-bold text-slate-100">Einrichtung</h1>
      <p class="text-slate-500 text-sm mt-0.5">Server-Konfiguration und Konten-Import</p>
    </div>
    <a href="/?logout" class="text-xs text-slate-500 hover:text-slate-300 transition">Abmelden</a>
  </div>

  <?php if (!$imapsyncFound): ?>
  <div class="bg-amber-950/50 border border-amber-700/50 rounded-xl p-4 text-sm text-amber-300">
    <strong>imapsync nicht gefunden.</strong> Bitte zuerst installieren:<br>
    <code class="font-mono text-amber-200 mt-1 block">brew install imapsync</code>
  </div>
  <?php endif; ?>

  <!-- IMAP-Server -->
  <div class="bg-slate-900 border border-slate-700 rounded-2xl p-6 space-y-5">
    <h2 class="text-sm font-semibold text-slate-300 uppercase tracking-wide">IMAP-Server</h2>

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Quell-Host</label>
        <input id="src_host" type="text" value="<?= htmlspecialchars($cfg['source_host'] ?? '') ?>"
          class="inp w-full" placeholder="imap.beispiel.de">
      </div>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Port</label>
        <input id="src_port" type="number" value="<?= (int)($cfg['source_port'] ?? 993) ?>"
          class="inp w-full" placeholder="993">
      </div>
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-400 cursor-pointer">
      <input id="src_ssl" type="checkbox" class="w-4 h-4 accent-indigo-500"
        <?= !isset($cfg['source_ssl']) || $cfg['source_ssl'] ? 'checked' : '' ?>>
      SSL/TLS (empfohlen)
    </label>

    <hr class="border-slate-700">

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Ziel-Host (neuer Server)</label>
        <input id="tgt_host" type="text" value="<?= htmlspecialchars($cfg['target_host'] ?? '') ?>"
          class="inp w-full" placeholder="mail.neuerserver.de">
      </div>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Port</label>
        <input id="tgt_port" type="number" value="<?= (int)($cfg['target_port'] ?? 993) ?>"
          class="inp w-full" placeholder="993">
      </div>
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-400 cursor-pointer">
      <input id="tgt_ssl" type="checkbox" class="w-4 h-4 accent-indigo-500"
        <?= !isset($cfg['target_ssl']) || $cfg['target_ssl'] ? 'checked' : '' ?>>
      SSL/TLS (empfohlen)
    </label>

    <hr class="border-slate-700">

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Max. parallele Jobs</label>
        <input id="max_concurrent" type="number" min="1" max="10"
          value="<?= (int)($cfg['max_concurrent'] ?? 3) ?>"
          class="inp w-full" placeholder="3">
      </div>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">imapsync Pfad (optional)</label>
        <input id="imapsync_path" type="text"
          value="<?= htmlspecialchars($cfg['imapsync_path'] ?? $imapsyncFound) ?>"
          class="inp w-full" placeholder="/opt/homebrew/bin/imapsync">
      </div>
    </div>
  </div>

  <!-- SMTP für OTP -->
  <div class="bg-slate-900 border border-slate-700 rounded-2xl p-6 space-y-4">
    <h2 class="text-sm font-semibold text-slate-300 uppercase tracking-wide">SMTP (für OTP-Codes)</h2>
    <div class="grid grid-cols-2 gap-4">
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">SMTP-Host</label>
        <input id="smtp_host" type="text" value="<?= htmlspecialchars($smtp['host'] ?? '') ?>"
          class="inp w-full" placeholder="smtp.example.com">
      </div>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Port</label>
        <input id="smtp_port" type="number" value="<?= (int)($smtp['port'] ?? 587) ?>"
          class="inp w-full">
      </div>
    </div>
    <div class="grid grid-cols-3 gap-4">
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Verschlüsselung</label>
        <select id="smtp_enc" class="inp w-full">
          <?php foreach (['tls' => 'STARTTLS', 'ssl' => 'SSL', 'none' => 'Keine'] as $v => $l): ?>
          <option value="<?= $v ?>" <?= ($smtp['encryption'] ?? 'tls') === $v ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Benutzername</label>
        <input id="smtp_user" type="text" value="<?= htmlspecialchars($smtp['username'] ?? '') ?>"
          class="inp w-full">
      </div>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5">Passwort</label>
        <input id="smtp_pass" type="password" value="<?= htmlspecialchars($smtp['password'] ?? '') ?>"
          class="inp w-full">
      </div>
    </div>
    <div>
      <label class="block text-xs text-slate-500 mb-1.5">Absender-E-Mail</label>
      <input id="smtp_from" type="email" value="<?= htmlspecialchars($smtp['from_email'] ?? '') ?>"
        class="inp w-full max-w-xs" placeholder="no-reply@example.com">
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-400 cursor-pointer">
      <input id="smtp_auth" type="checkbox" class="w-4 h-4 accent-indigo-500"
        <?= !empty($smtp['auth']) ? 'checked' : '' ?>>
      SMTP-Authentifizierung
    </label>
  </div>

  <p id="cfgMsg" class="text-sm hidden"></p>
  <button id="btnSaveCfg" type="button"
    class="w-full bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl py-3 text-sm font-medium transition">
    Konfiguration speichern
  </button>

  <!-- CSV-Upload -->
  <div id="csvSection" class="bg-slate-900 border border-slate-700 rounded-2xl p-6 space-y-4 <?= Config::isConfigured() ? '' : 'opacity-40 pointer-events-none' ?>" id="csvSection">
    <h2 class="text-sm font-semibold text-slate-300 uppercase tracking-wide">Konten importieren (CSV)</h2>
    <p class="text-xs text-slate-500">
      Numbers → Ablage → Exportieren → CSV.<br>
      Erwartete Spalten: <code class="text-slate-400">E-Mail, Aktuelles PW, Neues PW, Neuer Benutzername</code>
    </p>
    <div>
      <input id="csvFile" type="file" accept=".csv,.txt"
        class="block w-full text-sm text-slate-400 file:mr-3 file:py-1.5 file:px-4
               file:rounded-lg file:border-0 file:bg-slate-700 file:text-slate-200
               file:hover:bg-slate-600 file:cursor-pointer file:transition">
    </div>
    <p id="csvMsg" class="text-sm hidden"></p>
    <button id="btnUpload" type="button"
      class="bg-slate-700 hover:bg-slate-600 text-slate-200 rounded-xl px-5 py-2.5 text-sm font-medium transition">
      Hochladen &amp; importieren
    </button>
  </div>

</div>

<style>
.inp {
  background: rgb(30 41 59);
  border: 1px solid rgb(71 85 105);
  border-radius: 0.5rem;
  padding: 0.5rem 0.75rem;
  font-size: 0.875rem;
  color: rgb(226 232 240);
  outline: none;
  transition: border-color .15s;
}
.inp:focus { border-color: #6366f1; box-shadow: 0 0 0 1px #6366f1; }
select.inp option { background: rgb(15 23 42); }
</style>

<script>
(function () {
  function post(data) {
    return fetch('/', { method: 'POST', body: new URLSearchParams(data) }).then(r => r.json());
  }

  document.getElementById('btnSaveCfg').addEventListener('click', async () => {
    const msg = document.getElementById('cfgMsg');
    msg.className = 'text-sm';
    const data = {
      action:         'save_config',
      source_host:    document.getElementById('src_host').value,
      source_port:    document.getElementById('src_port').value,
      source_ssl:     document.getElementById('src_ssl').checked ? '1' : '',
      target_host:    document.getElementById('tgt_host').value,
      target_port:    document.getElementById('tgt_port').value,
      target_ssl:     document.getElementById('tgt_ssl').checked ? '1' : '',
      max_concurrent: document.getElementById('max_concurrent').value,
      imapsync_path:  document.getElementById('imapsync_path').value,
      smtp_host:      document.getElementById('smtp_host').value,
      smtp_port:      document.getElementById('smtp_port').value,
      smtp_enc:       document.getElementById('smtp_enc').value,
      smtp_user:      document.getElementById('smtp_user').value,
      smtp_pass:      document.getElementById('smtp_pass').value,
      smtp_from:      document.getElementById('smtp_from').value,
      smtp_auth:      document.getElementById('smtp_auth').checked ? '1' : '',
    };
    const res = await post(data);
    if (res.status === 'ok') {
      msg.textContent = 'Gespeichert.';
      msg.classList.add('text-green-400');
      msg.classList.remove('hidden');
      document.getElementById('csvSection').classList.remove('opacity-40', 'pointer-events-none');
      setTimeout(() => msg.classList.add('hidden'), 3000);
    } else {
      msg.textContent = res.message || 'Fehler beim Speichern.';
      msg.classList.add('text-red-400');
      msg.classList.remove('hidden');
    }
  });

  document.getElementById('btnUpload').addEventListener('click', async () => {
    const file = document.getElementById('csvFile').files[0];
    const msg  = document.getElementById('csvMsg');
    if (!file) { msg.textContent = 'Bitte eine CSV-Datei auswählen.'; msg.className = 'text-sm text-red-400'; msg.classList.remove('hidden'); return; }
    const fd = new FormData();
    fd.append('action', 'upload_csv');
    fd.append('csv', file);
    const res = await fetch('/', { method: 'POST', body: fd }).then(r => r.json());
    if (res.status === 'ok') {
      msg.textContent = res.count + ' Konten importiert. Weiter zum Dashboard…';
      msg.className = 'text-sm text-green-400';
      msg.classList.remove('hidden');
      setTimeout(() => window.location.href = '/', 1500);
    } else {
      msg.textContent = res.message || 'Fehler beim Importieren.';
      msg.className = 'text-sm text-red-400';
      msg.classList.remove('hidden');
    }
  });
})();
</script>
