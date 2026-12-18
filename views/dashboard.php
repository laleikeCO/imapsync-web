<?php
// views/dashboard.php
$cfg      = Config::all();
$accounts = loadAccounts();

function fmtBytes(int|null $bytes): string
{
    if ($bytes === null) return '–';
    if ($bytes < 1024 * 1024) return round($bytes / 1024, 1) . ' KB';
    if ($bytes < 1024 * 1024 * 1024) return round($bytes / (1024 * 1024), 1) . ' MB';
    return round($bytes / (1024 * 1024 * 1024), 2) . ' GB';
}

$total   = count($accounts);
$done    = count(array_filter($accounts, fn($a) => $a['status'] === 'done'));
$running = count(array_filter($accounts, fn($a) => $a['status'] === 'running'));
$errors  = count(array_filter($accounts, fn($a) => $a['status'] === 'error'));
?>
<div class="flex flex-col min-h-screen">

  <!-- Header -->
  <header class="sticky top-0 z-20 bg-slate-950/95 border-b border-slate-800 backdrop-blur">
    <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <h1 class="text-base font-bold text-slate-100">imapsync</h1>
        <span class="text-xs text-slate-500 hidden sm:block">
          <?= htmlspecialchars($cfg['source_host'] ?? '?') ?> → <?= htmlspecialchars($cfg['target_host'] ?? '?') ?>
        </span>
      </div>

      <div class="flex items-center gap-3">

        <!-- Kreisdiagramm Fortschritt -->
        <?php if ($total > 0): ?>
        <div class="flex items-center gap-2" id="progressRing" title="<?= $done ?> / <?= $total ?> fertig">
          <svg width="48" height="48" viewBox="0 0 48 48">
            <!-- Hintergrundkreis -->
            <circle cx="24" cy="24" r="19" fill="none" stroke="rgb(51 65 85)" stroke-width="4"/>
            <!-- Fehler-Segment (rot) -->
            <circle cx="24" cy="24" r="19" fill="none" stroke="rgb(239 68 68 / .7)" stroke-width="4"
              stroke-dasharray="<?= round(($errors / $total) * 119.38, 2) ?> 119.38"
              stroke-dashoffset="<?= round(119.38 - ($done / $total) * 119.38, 2) ?>"
              transform="rotate(-90 24 24)" id="ringErrors"/>
            <!-- Fertig-Segment (grün) -->
            <circle cx="24" cy="24" r="19" fill="none" stroke="rgb(74 222 128 / .8)" stroke-width="4"
              stroke-dasharray="<?= round(($done / $total) * 119.38, 2) ?> 119.38"
              stroke-dashoffset="0"
              transform="rotate(-90 24 24)" id="ringDone"/>
            <!-- Laufend-Segment (blau, animiert) -->
            <circle cx="24" cy="24" r="19" fill="none" stroke="rgb(96 165 250)" stroke-width="4"
              stroke-dasharray="<?= round(($running / $total) * 119.38, 2) ?> 119.38"
              stroke-dashoffset="<?= round(-($done / $total) * 119.38, 2) ?>"
              transform="rotate(-90 24 24)" id="ringRunning"
              <?= $running > 0 ? 'style="animation: ringPulse 1.5s ease-in-out infinite"' : '' ?>/>
            <!-- Prozentzahl -->
            <text x="24" y="29" text-anchor="middle" fill="white"
              font-size="10" font-weight="600" font-family="system-ui" id="ringPct">
              <?= $total > 0 ? round(($done / $total) * 100) : 0 ?>%
            </text>
          </svg>
          <div class="text-xs leading-tight hidden sm:block">
            <div class="text-slate-300 font-medium" id="ringLabel"><?= $done ?>/<?= $total ?></div>
            <?php if ($errors > 0): ?>
            <div class="text-red-400" id="ringErr"><?= $errors ?> Fehler</div>
            <?php else: ?>
            <div class="text-slate-600" id="ringErr"></div>
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>

      <div class="flex items-center gap-2">
        <button id="btnDryAll"
          class="flex items-center gap-1.5 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg px-3 py-1.5 text-xs font-medium transition"
          title="Postfachgrößen ermitteln (Dry Run)">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
          </svg>
          Größen ermitteln
        </button>
        <button id="btnPurgeAll"
          class="flex items-center gap-1.5 bg-red-950/40 hover:bg-red-900/60 text-red-500 hover:text-red-300 border border-red-900/40 rounded-lg px-3 py-1.5 text-xs font-medium transition"
          title="Alle Zielpostfächer leeren und Sync-Status zurücksetzen">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
          </svg>
          Postfächer leeren
        </button>
        <button id="btnStartAll"
          class="flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg px-3 py-1.5 text-xs font-medium transition">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          Alle starten
        </button>
        <button id="btnStopAll"
          class="flex items-center gap-1.5 bg-slate-800 hover:bg-red-900/50 text-slate-400 hover:text-red-400 rounded-lg px-3 py-1.5 text-xs font-medium transition hidden">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0zM9 10a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"/>
          </svg>
          Stopp
        </button>
        <a href="/?logout" class="text-sm text-slate-600 hover:text-slate-400 transition px-1">Abmelden</a>
        <a href="/?view=setup" class="text-slate-600 hover:text-slate-400 transition px-1" title="Einstellungen">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
          </svg>
        </a>
      </div>
      </div><!-- end outer flex -->
    </div>
  </header>

  <!-- Statistik-Leiste -->
  <div class="bg-slate-900/50 border-b border-slate-800">
    <div class="max-w-7xl mx-auto px-4 py-2 flex items-center gap-6 text-sm text-slate-500">
      <span><span class="text-slate-300 font-semibold"><?= $total ?></span> Konten</span>
      <span><span id="statDone" class="text-green-400 font-semibold"><?= $done ?></span> fertig</span>
      <span><span id="statRunning" class="text-blue-400 font-semibold"><?= $running ?></span> laufend</span>
      <?php if ($errors > 0): ?>
      <span><span id="statErrors" class="text-red-400 font-semibold"><?= $errors ?></span> Fehler</span>
      <?php endif; ?>
      <span id="autoRunIndicator" class="hidden text-indigo-400 flex items-center gap-1">
        <span class="spinner"></span> läuft automatisch
      </span>
    </div>
  </div>

  <!-- Tabelle -->
  <div class="flex-1 overflow-x-auto">
    <div class="max-w-7xl mx-auto px-4 py-4">
      <?php if (empty($accounts)): ?>
      <div class="text-center py-20 text-slate-500">
        <p class="mb-3">Noch keine Konten importiert.</p>
        <a href="/?view=setup" class="text-indigo-400 hover:text-indigo-300 text-sm">→ Zur Einrichtung</a>
      </div>
      <?php else: ?>
      <table class="w-full" id="accountTable">
        <thead>
          <tr class="text-xs text-slate-500 uppercase tracking-wide border-b border-slate-800">
            <th class="text-left pb-3 pl-1 w-10">#</th>
            <th class="text-left pb-3">E-Mail</th>
            <th class="text-left pb-3 w-52">Neuer Nutzer</th>
            <th class="text-left pb-3 w-48">Größe</th>
            <th class="text-left pb-3 w-32">Dry Run</th>
            <th class="text-left pb-3 w-32">Sync</th>
            <th class="text-right pb-3 pr-1 w-40">Aktionen</th>
          </tr>
        </thead>
        <tbody id="accountBody">
          <?php foreach ($accounts as $acc): ?>
          <tr data-id="<?= $acc['id'] ?>" data-disabled="<?= !empty($acc['disabled']) ? '1' : '0' ?>"
            class="border-b border-slate-800/50 hover:bg-slate-900/40 transition<?= !empty($acc['disabled']) ? ' opacity-40' : '' ?>">
            <td class="py-3 pl-1 text-slate-600 text-sm"><?= $acc['id'] ?></td>
            <td class="py-3 font-mono text-sm text-slate-200"><?= htmlspecialchars($acc['email']) ?></td>
            <td class="py-3 font-mono text-sm text-slate-400"><?= htmlspecialchars($acc['new_username']) ?></td>
            <td class="py-3 text-sm text-slate-300 size-cell">
              <?php if ($acc['size_bytes'] !== null): ?>
                <span class="font-medium"><?= fmtBytes($acc['size_bytes']) ?></span>
                <?php if ($acc['message_count']): ?>
                  <span class="text-slate-500 ml-1.5"><?= number_format($acc['message_count']) ?> Mails</span>
                <?php endif; ?>
              <?php else: ?><span class="text-slate-600">–</span><?php endif; ?>
            </td>
            <?php $errTitle = htmlspecialchars((string)($acc['error'] ?? '')); ?>
            <td class="py-3">
              <span class="badge badge-<?= htmlspecialchars($acc['dry_status']) ?> dry-badge"
                title="<?= $acc['dry_status'] === 'check_error' ? $errTitle : '' ?>">
                <?php
                  $dryLabels = ['pending' => 'ausstehend', 'checking' => 'prüft…', 'checked' => 'geprüft', 'check_error' => 'Fehler'];
                  if ($acc['dry_status'] === 'checking') echo '<span class="spinner mr-1.5"></span>';
                  echo $dryLabels[$acc['dry_status']] ?? $acc['dry_status'];
                ?>
              </span>
            </td>
            <td class="py-3">
              <span class="badge badge-<?= htmlspecialchars($acc['status']) ?> sync-badge"
                title="<?= $acc['status'] === 'error' ? $errTitle : '' ?>">
                <?php
                  $labels = ['pending' => 'ausstehend', 'running' => 'läuft…', 'done' => 'fertig', 'error' => 'Fehler', 'checked' => 'bereit'];
                  if ($acc['status'] === 'running') echo '<span class="spinner mr-1.5"></span>';
                  echo $labels[$acc['status']] ?? $acc['status'];
                ?>
              </span>
              <div class="sync-progress mt-1.5" data-progress="<?= htmlspecialchars(json_encode($acc['status'] === 'running' ? syncProgress((int)$acc['id']) : null)) ?>"></div>
            </td>
            <td class="py-3 pr-1 text-right">
              <div class="flex items-center justify-end gap-1.5">
                <button class="btn-log text-sm text-slate-500 hover:text-slate-300 px-2.5 py-1 rounded transition"
                  title="Sync-Log" data-id="<?= $acc['id'] ?>" data-dry="0">Log</button>
                <button class="btn-log text-sm text-slate-600 hover:text-slate-400 px-2.5 py-1 rounded transition"
                  title="Dry-Run-Log" data-id="<?= $acc['id'] ?>" data-dry="1">DLog</button>
                <button class="btn-test text-sm text-slate-500 hover:text-cyan-400 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>" data-user1="<?= htmlspecialchars(($acc['old_username'] ?? '') ?: $acc['email']) ?>"
                  title="Zugangsdaten testen">⚡</button>
                <button class="btn-dry-retry text-sm text-amber-600 hover:text-amber-400 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>"
                  title="Postfachgröße erneut prüfen"
                  <?= $acc['dry_status'] !== 'check_error' ? 'style="display:none"' : '' ?>>↻</button>
                <?php if (in_array($acc['status'], ['done', 'error', 'pending'])): ?>
                <button class="btn-start text-sm text-indigo-500 hover:text-indigo-300 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>" title="Einzeln starten">▶</button>
                <?php endif; ?>
                <?php if (in_array($acc['status'], ['done', 'error'])): ?>
                <button class="btn-reset text-sm text-slate-600 hover:text-amber-400 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>" title="Zurücksetzen">↺</button>
                <?php endif; ?>
                <?php if (empty($acc['disabled'])): ?>
                <button class="btn-purge-single text-sm text-slate-600 hover:text-red-400 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>"
                  data-email="<?= htmlspecialchars($acc['email']) ?>"
                  title="Zielpostfach leeren">
                  <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
                <?php endif; ?>
                <button class="btn-toggle-disable text-sm px-2 py-1 rounded transition <?= !empty($acc['disabled']) ? 'text-amber-500 hover:text-green-400' : 'text-slate-600 hover:text-orange-400' ?>"
                  data-id="<?= $acc['id'] ?>"
                  title="<?= !empty($acc['disabled']) ? 'Konto aktivieren' : 'Konto deaktivieren' ?>">
                  <?= !empty($acc['disabled']) ? '✓' : '⊘' ?>
                </button>
                <button class="btn-edit text-sm text-slate-600 hover:text-indigo-300 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>"
                  data-email="<?= htmlspecialchars($acc['email']) ?>"
                  data-old-username="<?= htmlspecialchars(($acc['old_username'] ?? '') ?: $acc['email']) ?>"
                  data-new-username="<?= htmlspecialchars($acc['new_username']) ?>"
                  title="Konto bearbeiten">✎</button>
                <button class="btn-delete text-sm text-slate-600 hover:text-red-400 px-2 py-1 rounded transition"
                  data-id="<?= $acc['id'] ?>"
                  data-email="<?= htmlspecialchars($acc['email']) ?>"
                  title="Konto aus der Liste entfernen">✕</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- Konto hinzufügen -->
  <div class="max-w-7xl mx-auto px-4 pb-4 w-full">
    <form id="addAccountForm" class="border border-slate-800 rounded-xl p-4 bg-slate-900/40" autocomplete="off">
      <div class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-3">Konto hinzufügen</div>
      <div class="flex flex-col gap-1 mb-3 max-w-md">
        <label class="text-xs text-slate-500">E-Mail-Adresse (Postfach)</label>
        <input name="email" type="email" required placeholder="max@firma.de"
          class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
      </div>
      <div class="grid gap-3 md:grid-cols-2">
        <fieldset class="border border-slate-800 rounded-lg p-3 space-y-2">
          <legend class="px-1 text-xs text-slate-400">Alter Server – <?= htmlspecialchars($cfg['source_host'] ?? '?') ?></legend>
          <div class="flex flex-col gap-1">
            <label class="text-xs text-slate-500">Benutzername <span class="text-slate-600">(leer = E-Mail-Adresse)</span></label>
            <input name="old_username" type="text" autocomplete="off"
              class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
          </div>
          <div class="flex flex-col gap-1">
            <label class="text-xs text-slate-500">Passwort</label>
            <input name="old_password" type="password" required autocomplete="new-password"
              class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
          </div>
        </fieldset>
        <fieldset class="border border-slate-800 rounded-lg p-3 space-y-2">
          <legend class="px-1 text-xs text-slate-400">Neuer Server – <?= htmlspecialchars($cfg['target_host'] ?? '?') ?></legend>
          <div class="flex flex-col gap-1">
            <label class="text-xs text-slate-500">Benutzername</label>
            <input name="new_username" type="text" required autocomplete="off"
              class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
          </div>
          <div class="flex flex-col gap-1">
            <label class="text-xs text-slate-500">Passwort</label>
            <input name="new_password" type="password" required autocomplete="new-password"
              class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
          </div>
        </fieldset>
      </div>
      <div class="flex items-center gap-3 mt-3">
        <button type="submit"
          class="bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg px-4 py-2 text-sm font-medium transition">
          Hinzufügen
        </button>
      </div>
      <p id="addAccountMsg" class="text-sm text-red-400 mt-2 hidden"></p>
    </form>
  </div>

  <!-- IMAP-Tester -->
  <div class="max-w-7xl mx-auto px-4 pb-8 w-full">
    <div class="border border-slate-800 rounded-xl p-4 bg-slate-900/40">
      <div class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-3">IMAP-Zugangsdaten testen</div>
      <div class="flex flex-wrap gap-2 items-end">
        <div class="flex flex-col gap-1">
          <label class="text-xs text-slate-500">Server</label>
          <select id="imapTestServer"
            class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500">
            <option value="source">Quellserver – <?= htmlspecialchars($cfg['source_host'] ?? '?') ?></option>
            <option value="target">Zielserver – <?= htmlspecialchars($cfg['target_host'] ?? '?') ?></option>
          </select>
        </div>
        <div class="flex flex-col gap-1 flex-1 min-w-40">
          <label class="text-xs text-slate-500">Benutzername</label>
          <input id="imapTestUser" type="text" placeholder="user@domain.de oder web15pX"
            class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
        </div>
        <div class="flex flex-col gap-1 flex-1 min-w-40">
          <label class="text-xs text-slate-500">Passwort</label>
          <div class="relative">
            <input id="imapTestPass" type="password" placeholder="Passwort"
              class="w-full bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 pr-9 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
            <button type="button" id="imapTestPassToggle"
              class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-300 transition text-xs">👁</button>
          </div>
        </div>
        <button id="imapTestBtn"
          class="flex items-center gap-1.5 bg-cyan-800/40 hover:bg-cyan-700/50 text-cyan-400 border border-cyan-800/50 rounded-lg px-4 py-2 text-sm font-medium transition">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
          </svg>
          Testen
        </button>
        <div id="imapTestResult" class="text-sm hidden flex items-center gap-2 px-3 py-2 rounded-lg"></div>
      </div>
    </div>
  </div>

  <!-- Fortschrittsbalken -->
  <div class="fixed bottom-0 left-0 right-0 z-30 hidden" id="progressBar">
    <div class="h-1 bg-slate-800">
      <div id="progressFill" class="h-1 bg-indigo-500 transition-all duration-500" style="width:0%"></div>
    </div>
  </div>
</div>

<!-- Log-Modal -->
<div id="logModal" class="fixed inset-0 z-50 hidden">
  <div class="absolute inset-0 bg-black/70" id="modalBg"></div>
  <div class="absolute inset-4 sm:inset-8 bg-slate-900 border border-slate-700 rounded-2xl flex flex-col overflow-hidden">
    <div class="flex items-center justify-between px-4 py-3 border-b border-slate-700">
      <div>
        <span class="font-semibold text-sm text-slate-200" id="logModalTitle">Log</span>
        <span class="text-xs text-slate-500 ml-2" id="logModalSub"></span>
      </div>
      <button id="btnCloseModal" class="text-slate-500 hover:text-slate-300 transition p-1">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
        </svg>
      </button>
    </div>
    <pre id="logContent" class="flex-1 overflow-auto p-4 font-mono text-xs text-slate-300 whitespace-pre-wrap leading-relaxed bg-slate-950 m-3 rounded-xl"></pre>
  </div>
</div>

<!-- Bearbeiten-Modal -->
<div id="editModal" class="fixed inset-0 z-50 hidden">
  <div class="absolute inset-0 bg-black/70" data-close-edit></div>
  <form id="editAccountForm" autocomplete="off"
    class="relative mx-auto mt-16 max-w-2xl bg-slate-900 border border-slate-700 rounded-2xl p-5 space-y-4">
    <div class="flex items-center justify-between">
      <span class="font-semibold text-sm text-slate-200">Konto bearbeiten <span id="editTitleId" class="text-slate-500"></span></span>
      <button type="button" data-close-edit class="text-slate-500 hover:text-slate-300 transition p-1">✕</button>
    </div>
    <input type="hidden" name="id">
    <div class="flex flex-col gap-1">
      <label class="text-xs text-slate-500">E-Mail-Adresse (Postfach)</label>
      <input name="email" type="email" required
        class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
    </div>
    <div class="grid gap-3 md:grid-cols-2">
      <fieldset class="border border-slate-800 rounded-lg p-3 space-y-2">
        <legend class="px-1 text-xs text-slate-400">Alter Server – <?= htmlspecialchars($cfg['source_host'] ?? '?') ?></legend>
        <div class="flex flex-col gap-1">
          <label class="text-xs text-slate-500">Benutzername <span class="text-slate-600">(leer = E-Mail-Adresse)</span></label>
          <input name="old_username" type="text"
            class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
        </div>
        <div class="flex flex-col gap-1">
          <label class="text-xs text-slate-500">Passwort</label>
          <input name="old_password" type="password" placeholder="leer = unverändert" autocomplete="new-password"
            class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
        </div>
      </fieldset>
      <fieldset class="border border-slate-800 rounded-lg p-3 space-y-2">
        <legend class="px-1 text-xs text-slate-400">Neuer Server – <?= htmlspecialchars($cfg['target_host'] ?? '?') ?></legend>
        <div class="flex flex-col gap-1">
          <label class="text-xs text-slate-500">Benutzername</label>
          <input name="new_username" type="text" required
            class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
        </div>
        <div class="flex flex-col gap-1">
          <label class="text-xs text-slate-500">Passwort</label>
          <input name="new_password" type="password" placeholder="leer = unverändert" autocomplete="new-password"
            class="bg-slate-800 border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-indigo-500 font-mono" />
        </div>
      </fieldset>
    </div>
    <p id="editAccountMsg" class="text-sm text-red-400 hidden"></p>
    <div class="flex justify-end gap-2">
      <button type="button" data-close-edit
        class="bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg px-4 py-2 text-sm font-medium transition">Abbrechen</button>
      <button type="submit"
        class="bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg px-4 py-2 text-sm font-medium transition">Speichern</button>
    </div>
  </form>
</div>

<script>
(function () {
  let autoRun   = false;
  let autoDry   = false;
  let pollTimer = null;

  // --- Util ---
  function post(data) {
    return fetch('/', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(data)
    }).then(r => r.json());
  }

  function fmtBytes(b) {
    if (b == null) return '–';
    if (b < 1048576)    return (b / 1024).toFixed(1) + ' KB';
    if (b < 1073741824) return (b / 1048576).toFixed(1) + ' MB';
    return (b / 1073741824).toFixed(2) + ' GB';
  }

  // Badge mit optionalem Spinner (läuft/prüft) und Fehler-Tooltip setzen
  function setBadge(el, cls, label, busy, title) {
    el.className = cls;
    el.title = title || '';
    el.textContent = label;
    if (busy) {
      const sp = document.createElement('span');
      sp.className = 'spinner mr-1.5';
      el.prepend(sp);
    }
  }

  // Fortschritt unter dem Sync-Badge: "468/701 Mails · 113.6 MB · noch ~5 Min" + Balken
  function setProgress(el, p) {
    if (!p || !p.total) { el.innerHTML = ''; return; }
    const done = p.total - p.left;
    const pct  = Math.min(100, Math.round((done / p.total) * 100));
    const eta  = p.eta_s >= 3600 ? `noch ~${(p.eta_s / 3600).toFixed(1)} Std`
               : p.eta_s >= 60   ? `noch ~${Math.round(p.eta_s / 60)} Min`
               : `noch ${p.eta_s} s`;
    el.innerHTML =
      `<div class="text-xs text-slate-400 whitespace-nowrap">${done}/${p.total} Mails · ${p.mib.toFixed(1)} MB · ${eta}</div>` +
      `<div class="h-1 mt-1 w-full max-w-48 bg-slate-800 rounded-full overflow-hidden">` +
      `<div class="h-1 bg-blue-400 rounded-full transition-all duration-500" style="width:${pct}%"></div></div>`;
  }
  document.querySelectorAll('.sync-progress').forEach(el => setProgress(el, JSON.parse(el.dataset.progress || 'null')));

  const dryLabels  = { pending: 'ausstehend', checking: 'prüft…', checked: 'geprüft', check_error: 'Fehler' };
  const syncLabels = { pending: 'ausstehend', running: 'läuft…', done: 'fertig', error: 'Fehler', checked: 'bereit' };

  // --- Ring updaten ---
  const CIRC = 119.38; // 2π × r (r=19)
  function updateRing(accounts) {
    const active  = accounts.filter(a => !a.disabled);
    const total   = active.length;
    if (!total) return;
    const done    = active.filter(a => a.status === 'done').length;
    const running = active.filter(a => a.status === 'running').length;
    const errors  = active.filter(a => a.status === 'error').length;
    const pct     = Math.round((done / total) * 100);

    const doneArc    = (done    / total) * CIRC;
    const runningArc = (running / total) * CIRC;
    const errorArc   = (errors  / total) * CIRC;

    const rDone    = document.getElementById('ringDone');
    const rRunning = document.getElementById('ringRunning');
    const rErrors  = document.getElementById('ringErrors');
    const rPct     = document.getElementById('ringPct');
    const rLabel   = document.getElementById('ringLabel');
    const rErr     = document.getElementById('ringErr');

    if (rDone)    { rDone.setAttribute('stroke-dasharray',    `${doneArc.toFixed(2)} ${CIRC}`); }
    if (rRunning) {
      rRunning.setAttribute('stroke-dasharray', `${runningArc.toFixed(2)} ${CIRC}`);
      rRunning.setAttribute('stroke-dashoffset', `${(-doneArc).toFixed(2)}`);
      rRunning.style.animation = running > 0 ? 'ringPulse 1.5s ease-in-out infinite' : 'none';
    }
    if (rErrors)  {
      rErrors.setAttribute('stroke-dasharray', `${errorArc.toFixed(2)} ${CIRC}`);
      rErrors.setAttribute('stroke-dashoffset', `${(CIRC - doneArc).toFixed(2)}`);
    }
    if (rPct)   rPct.textContent   = pct + '%';
    if (rLabel) rLabel.textContent = `${done}/${total}`;
    if (rErr)   { rErr.textContent = errors > 0 ? `${errors} Fehler` : ''; rErr.className = errors > 0 ? 'text-red-400' : ''; }
  }

  // --- Render ---
  function renderAccounts(accounts) {
    const tbody = document.getElementById('accountBody');
    if (!tbody) return;
    updateRing(accounts);

    const active  = accounts.filter(a => !a.disabled);
    const total   = active.length;
    const done    = active.filter(a => a.status === 'done').length;
    const running = active.filter(a => a.status === 'running').length;
    const errors  = active.filter(a => a.status === 'error').length;

    document.getElementById('statDone').textContent    = done;
    document.getElementById('statRunning').textContent = running;
    const errEl = document.getElementById('statErrors');
    if (errEl) errEl.textContent = errors;

    // Fortschrittsbalken
    const bar = document.getElementById('progressBar');
    const fill = document.getElementById('progressFill');
    if (total > 0 && (running > 0 || done > 0)) {
      bar.classList.remove('hidden');
      fill.style.width = Math.round((done / total) * 100) + '%';
    } else {
      bar.classList.add('hidden');
    }

    // Zeilen aktualisieren (DOM-Update ohne Re-Render)
    accounts.forEach(acc => {
      const row = tbody.querySelector(`tr[data-id="${acc.id}"]`);
      if (!row) return;

      // Größe
      const sizeEl = row.querySelector('.size-cell');
      if (sizeEl) {
        if (acc.size_bytes != null) {
          sizeEl.innerHTML = fmtBytes(acc.size_bytes)
            + (acc.message_count ? ` <span class="text-slate-600 ml-1">${acc.message_count.toLocaleString()} Mails</span>` : '');
        }
      }

      // Dry-Badge
      const dryBadge = row.querySelector('.dry-badge');
      if (dryBadge) {
        setBadge(dryBadge, `badge badge-${acc.dry_status} dry-badge`,
          dryLabels[acc.dry_status] || acc.dry_status, acc.dry_status === 'checking',
          acc.dry_status === 'check_error' ? acc.error : '');
      }

      // Sync-Badge
      const syncBadge = row.querySelector('.sync-badge');
      if (syncBadge) {
        setBadge(syncBadge, `badge badge-${acc.status} sync-badge`,
          syncLabels[acc.status] || acc.status, acc.status === 'running',
          acc.status === 'error' ? acc.error : '');
      }
      const progEl = row.querySelector('.sync-progress');
      if (progEl) setProgress(progEl, acc.progress);

      // Aktionen: Reset-Button zeigen/verbergen
      const resetBtn = row.querySelector('.btn-reset');
      if (resetBtn) {
        resetBtn.style.display = ['done', 'error'].includes(acc.status) ? '' : 'none';
      }
      const startBtn = row.querySelector('.btn-start');
      if (startBtn) {
        startBtn.style.display = ['done', 'error', 'pending', 'checked'].includes(acc.status) ? '' : 'none';
      }

      // Dry-Retry Button
      const dryRetryBtn = row.querySelector('.btn-dry-retry');
      if (dryRetryBtn) {
        dryRetryBtn.style.display = acc.dry_status === 'check_error' ? '' : 'none';
      }

      // Disabled-State
      const isDisabled = !!acc.disabled;
      row.dataset.disabled = isDisabled ? '1' : '0';
      if (isDisabled) row.classList.add('opacity-40');
      else row.classList.remove('opacity-40');
      const disableBtn = row.querySelector('.btn-toggle-disable');
      if (disableBtn) {
        disableBtn.title       = isDisabled ? 'Konto aktivieren' : 'Konto deaktivieren';
        disableBtn.textContent = isDisabled ? '✓' : '⊘';
        disableBtn.className   = `btn-toggle-disable text-sm px-2 py-1 rounded transition ${isDisabled ? 'text-amber-500 hover:text-green-400' : 'text-slate-600 hover:text-orange-400'}`;
      }
      const purgeBtn = row.querySelector('.btn-purge-single');
      if (purgeBtn) purgeBtn.style.display = isDisabled ? 'none' : '';
    });
  }

  function updateAutoRunUI(hasActive) {
    const ind = document.getElementById('autoRunIndicator');
    const stopBtn = document.getElementById('btnStopAll');
    if (autoRun && hasActive) {
      ind.classList.remove('hidden');
      stopBtn.classList.remove('hidden');
    } else {
      ind.classList.add('hidden');
      if (!hasActive) stopBtn.classList.add('hidden');
    }
  }

  // --- Poll ---
  async function poll() {
    try {
      // Dry-Run-Queue automatisch befüllen
      if (autoDry) {
        const dryRes = await post({ action: 'dry_run_all' });
        if (dryRes.accounts) {
          renderAccounts(dryRes.accounts);
          const pendingDry = dryRes.accounts.filter(a => !a.disabled && a.dry_status === 'pending').length;
          const activeDry  = dryRes.accounts.filter(a => !a.disabled && a.dry_status === 'checking').length;
          if (pendingDry === 0 && activeDry === 0) autoDry = false;
          if (autoRun) return; // kein doppelter Status-Call
        }
      }

      const action = autoRun ? 'start_all' : 'status';
      const res = await post({ action });
      if (res.accounts) renderAccounts(res.accounts);
      updateAutoRunUI(res.has_active);

      if (autoRun && !res.has_active) {
        const pending = (res.accounts || []).filter(a =>
          a.status === 'pending' || a.status === 'checked'
        ).length;
        if (pending === 0) {
          autoRun = false;
          updateAutoRunUI(false);
        }
      }
      if (!res.has_active && !autoRun && !autoDry) {
        stopPoll();
      }
    } catch (e) {
      console.error('Poll-Fehler:', e);
    }
  }

  function startPoll() {
    if (!pollTimer) pollTimer = setInterval(poll, 5000);
  }

  function stopPoll() {
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
  }

  // --- Buttons ---
  document.getElementById('btnStartAll').addEventListener('click', async () => {
    autoRun = true;
    updateAutoRunUI(true);
    startPoll();
    await poll();
  });

  document.getElementById('btnDryAll').addEventListener('click', async () => {
    autoDry = true;
    startPoll();
    const res = await post({ action: 'dry_run_all' });
    if (res.accounts) renderAccounts(res.accounts);
  });

  document.getElementById('btnStopAll').addEventListener('click', async () => {
    autoRun = false;
    stopPoll();
    const res = await post({ action: 'stop_all' });
    if (res.accounts) renderAccounts(res.accounts);
    updateAutoRunUI(false);
  });

  const TARGET_HOST = <?= json_encode($cfg['target_host'] ?? '') ?>;

  const SERVER_CFG = {
    source: { host: <?= json_encode($cfg['source_host'] ?? '') ?>, port: <?= (int)($cfg['source_port'] ?? 993) ?>, ssl: <?= !empty($cfg['source_ssl']) ? 'true' : 'false' ?> },
    target: { host: <?= json_encode($cfg['target_host'] ?? '') ?>, port: <?= (int)($cfg['target_port'] ?? 993) ?>, ssl: <?= !empty($cfg['target_ssl']) ? 'true' : 'false' ?> },
  };

  // --- IMAP-Tester ---
  document.getElementById('imapTestPassToggle')?.addEventListener('click', () => {
    const inp = document.getElementById('imapTestPass');
    inp.type = inp.type === 'password' ? 'text' : 'password';
  });

  document.getElementById('imapTestBtn')?.addEventListener('click', async () => {
    const serverKey = document.getElementById('imapTestServer').value;
    const srv  = SERVER_CFG[serverKey];
    const user = document.getElementById('imapTestUser').value.trim();
    const pass = document.getElementById('imapTestPass').value;
    const resultEl = document.getElementById('imapTestResult');

    if (!user || !pass) {
      resultEl.className = 'text-sm flex items-center gap-2 px-3 py-2 rounded-lg bg-amber-900/30 text-amber-400';
      resultEl.textContent = '⚠ Benutzername und Passwort eingeben';
      resultEl.classList.remove('hidden');
      return;
    }

    const btn = document.getElementById('imapTestBtn');
    btn.disabled = true;
    btn.querySelector('svg').style.display = 'none';
    btn.insertAdjacentHTML('afterbegin', '<span class="spinner" data-busy></span>');
    btn.childNodes[btn.childNodes.length - 1].textContent = ' Verbinde…';
    resultEl.classList.add('hidden');

    try {
      const res = await post({ action: 'test_imap', host: srv.host, port: srv.port, ssl: srv.ssl ? '1' : '0', user, pass });
      if (res.status === 'error') {
        resultEl.className = 'text-sm flex items-center gap-2 px-3 py-2 rounded-lg bg-red-900/30 text-red-400';
        resultEl.textContent = '❌ ' + res.message;
      } else if (res.ok) {
        resultEl.className = 'text-sm flex items-center gap-2 px-3 py-2 rounded-lg bg-green-900/30 text-green-400';
        resultEl.textContent = '✅ Login erfolgreich – ' + srv.host;
      } else {
        resultEl.className = 'text-sm flex items-center gap-2 px-3 py-2 rounded-lg bg-red-900/30 text-red-400';
        resultEl.textContent = '❌ ' + (res.msg || 'Login fehlgeschlagen');
      }
    } catch (e) {
      resultEl.className = 'text-sm flex items-center gap-2 px-3 py-2 rounded-lg bg-red-900/30 text-red-400';
      resultEl.textContent = '❌ Netzwerkfehler';
    }

    resultEl.classList.remove('hidden');
    btn.disabled = false;
    btn.querySelector('[data-busy]')?.remove();
    btn.querySelector('svg').style.display = '';
    btn.childNodes[btn.childNodes.length - 1].textContent = ' Testen';
  });

  // --- Konto bearbeiten ---
  const editModal = document.getElementById('editModal');
  editModal.querySelectorAll('[data-close-edit]').forEach(el =>
    el.addEventListener('click', () => editModal.classList.add('hidden')));

  document.getElementById('editAccountForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form  = e.target;
    const msgEl = document.getElementById('editAccountMsg');
    const btn   = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    msgEl.classList.add('hidden');
    try {
      const res = await post({ action: 'update_account', ...Object.fromEntries(new FormData(form)) });
      if (res.status === 'ok') { location.reload(); return; }
      msgEl.textContent = res.message || 'Fehler beim Speichern';
    } catch (err) {
      msgEl.textContent = 'Netzwerkfehler';
    }
    msgEl.classList.remove('hidden');
    btn.disabled = false;
  });

  // --- Konto hinzufügen ---
  document.getElementById('addAccountForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const form  = e.target;
    const msgEl = document.getElementById('addAccountMsg');
    const btn   = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    msgEl.classList.add('hidden');
    try {
      const res = await post({ action: 'add_account', ...Object.fromEntries(new FormData(form)) });
      if (res.status === 'ok') { location.reload(); return; }
      msgEl.textContent = res.message || 'Fehler beim Speichern';
    } catch (err) {
      msgEl.textContent = 'Netzwerkfehler';
    }
    msgEl.classList.remove('hidden');
    btn.disabled = false;
  });

  document.getElementById('btnPurgeAll')?.addEventListener('click', async () => {
    const rows = [...document.querySelectorAll('#accountBody tr[data-id]')]
      .filter(r => r.dataset.disabled !== '1');
    if (!rows.length) return;

    const confirmed = confirm(
      `⚠️  ACHTUNG: ${rows.length} Postfächer werden geleert!\n\n` +
      `Ziel-Server: ${TARGET_HOST}\n\n` +
      `Alle E-Mails auf dem Ziel-Server werden UNWIDERRUFLICH gelöscht.\n` +
      `Quell-Server wird NICHT verändert.\n` +
      `Der Sync-Status wird auf „ausstehend" zurückgesetzt.\n\n` +
      `Zum Fortfahren „OK" klicken.`
    );
    if (!confirmed) return;

    // Laufende Jobs erst stoppen
    autoRun = false;
    stopPoll();
    await post({ action: 'stop_all' });

    const btn      = document.getElementById('btnPurgeAll');
    const origHTML = btn.innerHTML;
    btn.disabled   = true;

    const ids = rows.map(r => parseInt(r.dataset.id));
    let lastAccounts = null;

    for (let i = 0; i < ids.length; i++) {
      btn.textContent = `${i + 1} / ${ids.length} geleert…`;
      try {
        const res = await post({ action: 'purge_target', id: ids[i] });
        if (res.accounts) { lastAccounts = res.accounts; renderAccounts(res.accounts); }
        if (res.status !== 'ok') console.warn(`Konto ${ids[i]}: ${res.message}`);
      } catch (e) {
        console.error('Purge-Fehler für Konto', ids[i], e);
      }
    }

    btn.innerHTML = origHTML;
    btn.disabled  = false;
    if (lastAccounts) renderAccounts(lastAccounts);
  });

  // Delegated Events für Zeilen-Buttons
  document.getElementById('accountBody')?.addEventListener('click', async e => {
    const btn = e.target.closest('button');
    if (!btn) return;
    const id = btn.dataset.id;

    if (btn.classList.contains('btn-edit')) {
      const f = document.getElementById('editAccountForm');
      f.reset();
      f.elements['id'].value = id;
      f.email.value        = btn.dataset.email;
      f.old_username.value = btn.dataset.oldUsername;
      f.new_username.value = btn.dataset.newUsername;
      document.getElementById('editTitleId').textContent = '#' + id;
      document.getElementById('editAccountMsg').classList.add('hidden');
      document.getElementById('editModal').classList.remove('hidden');
      f.email.focus();
      return;
    }
    if (btn.classList.contains('btn-test')) {
      const orig = btn.textContent;
      btn.innerHTML = '<span class="spinner text-cyan-400"></span>';
      btn.disabled = true;
      const res = await post({ action: 'test_credentials', id });
      btn.textContent = orig;
      btn.disabled = false;
      if (res.status !== 'ok') { alert('Fehler: ' + res.message); return; }

      const fmt = (r) => (r.ok ? '✅ Login erfolgreich' : '❌ Login fehlgeschlagen') + '\n   ' + r.msg;
      const cfg = <?= json_encode(['src_host' => $cfg['source_host'] ?? '?', 'tgt_host' => $cfg['target_host'] ?? '?']) ?>;
      const email = btn.dataset.user1 || '#' + id;
      const user2 = btn.closest('tr').querySelector('td:nth-child(3)')?.textContent?.trim() || '';

      const text =
        'QUELLSERVER   ' + cfg.src_host + '\n' +
        'Benutzer:     ' + email + '\n' +
        fmt(res.source) + '\n\n' +
        'ZIELSERVER    ' + cfg.tgt_host + '\n' +
        'Benutzer:     ' + user2 + '\n' +
        fmt(res.target);

      document.getElementById('logModalTitle').textContent = 'Zugangsdaten-Test #' + id;
      document.getElementById('logModalSub').textContent = '';
      document.getElementById('logContent').textContent = text;
      document.getElementById('logModal').classList.remove('hidden');
      return;
    }
    if (btn.classList.contains('btn-log')) {
      const dry = btn.dataset.dry === '1';
      const res = await post({ action: 'get_log', id, dry: dry ? '1' : '0' });
      openLog(id, res.log || '', dry);
    }
    if (btn.classList.contains('btn-start')) {
      const res = await post({ action: 'start_job', id });
      if (res.accounts) renderAccounts(res.accounts);
      startPoll();
    }
    if (btn.classList.contains('btn-reset')) {
      const res = await post({ action: 'reset_job', id });
      if (res.accounts) renderAccounts(res.accounts);
    }
    if (btn.classList.contains('btn-dry-retry')) {
      const res = await post({ action: 'dry_run', id });
      if (res.accounts) renderAccounts(res.accounts);
      startPoll();
    }
    if (btn.classList.contains('btn-toggle-disable')) {
      const res = await post({ action: 'toggle_disabled', id });
      if (res.accounts) renderAccounts(res.accounts);
    }
    if (btn.classList.contains('btn-delete')) {
      if (!confirm(
        `Konto aus der Liste entfernen?\n\n` +
        `Konto: ${btn.dataset.email}\n\n` +
        `Laufende Jobs für dieses Konto werden gestoppt.\n` +
        `Postfächer auf Quell- und Zielserver werden NICHT verändert.`
      )) return;
      btn.disabled = true;
      const res = await post({ action: 'delete_account', id });
      if (res.status === 'ok') { location.reload(); return; }
      btn.disabled = false;
      alert('Fehler: ' + res.message);
    }
    if (btn.classList.contains('btn-purge-single')) {
      const email = btn.dataset.email;
      if (!confirm(
        `Zielpostfach leeren?\n\n` +
        `Konto: ${email}\n` +
        `Ziel-Server: ${TARGET_HOST}\n\n` +
        `Alle E-Mails auf dem Ziel-Server werden unwiderruflich gelöscht.\n` +
        `Quell-Server wird NICHT verändert.`
      )) return;
      btn.disabled = true;
      const res = await post({ action: 'purge_target', id });
      btn.disabled = false;
      if (res.accounts) renderAccounts(res.accounts);
      if (res.status !== 'ok') alert('Fehler: ' + res.message);
    }
  });

  // --- Log-Modal ---
  function openLog(id, text, isDry) {
    document.getElementById('logModalTitle').textContent = 'Log #' + id;
    document.getElementById('logModalSub').textContent = isDry ? '(Dry Run)' : '(Sync)';
    document.getElementById('logContent').textContent = text || 'Kein Log vorhanden.';
    document.getElementById('logModal').classList.remove('hidden');
  }

  document.getElementById('btnCloseModal').addEventListener('click', () => {
    document.getElementById('logModal').classList.add('hidden');
  });
  document.getElementById('modalBg').addEventListener('click', () => {
    document.getElementById('logModal').classList.add('hidden');
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      document.getElementById('logModal').classList.add('hidden');
      document.getElementById('editModal').classList.add('hidden');
    }
  });

  // Initial: pollen wenn Jobs aktiv sind
  const initRunning = document.querySelectorAll('.badge-running, .badge-checking').length;
  if (initRunning > 0) startPoll();
})();
</script>
