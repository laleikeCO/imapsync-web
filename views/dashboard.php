<?php
// views/dashboard.php – Gerüst des Dashboards; Inhalte rendert assets/app.js aus den Boot-Daten
$s = Settings::all();
?>
<header class="border-b border-slate-800 bg-slate-950/80 backdrop-blur sticky top-0 z-30">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-4">
    <div class="flex items-center gap-3 min-w-0">
      <span class="font-semibold tracking-tight">imapsync</span>
      <span class="hidden sm:flex items-center gap-2 text-xs font-mono text-slate-400 bg-slate-900 border border-slate-800 rounded-full px-3 py-1 min-w-0">
        <span class="truncate"><?= $e($s['source_host']) ?></span>
        <svg class="h-3.5 w-3.5 flex-none text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-5-5l5 5-5 5"/></svg>
        <span class="truncate"><?= $e($s['target_host']) ?></span>
      </span>
    </div>
    <div class="flex items-center gap-1">
      <span id="workerState" class="hidden md:inline-flex items-center gap-2 text-xs text-slate-400 mr-2"></span>
      <a href="/?view=setup" class="text-sm text-slate-300 hover:text-white px-3 py-1.5 rounded-lg hover:bg-slate-800 transition">Einstellungen</a>
      <button type="button" data-action="logout" class="text-sm text-slate-400 hover:text-white px-3 py-1.5 rounded-lg hover:bg-slate-800 transition">Abmelden</button>
    </div>
  </div>
</header>

<main class="max-w-7xl mx-auto px-4 sm:px-6 py-6 space-y-6">
  <section id="summary" aria-label="Überblick"></section>

  <section class="space-y-3" aria-label="Konten">
    <div id="toolbar" class="flex flex-wrap items-center gap-2"></div>
    <div id="filters" class="flex flex-wrap items-center gap-2"></div>
    <div id="list" class="bg-slate-900/60 border border-slate-800 rounded-2xl overflow-hidden"></div>
  </section>

  <input id="csvFile" type="file" accept=".csv,text/csv,text/plain" class="hidden">
</main>
