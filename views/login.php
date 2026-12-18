<?php // views/login.php – Anmeldung per E-Mail-Code ?>
<main class="min-h-screen flex items-center justify-center px-4 py-12">
  <div class="w-full max-w-sm">
    <div class="text-center mb-8">
      <div class="inline-flex items-center justify-center h-14 w-14 rounded-2xl bg-indigo-500/15 border border-indigo-400/30 mb-4">
        <svg class="h-7 w-7 text-indigo-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                d="M3 8l9 6 9-6M5 6h14a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z"/>
        </svg>
      </div>
      <h1 class="text-2xl font-semibold tracking-tight">imapsync</h1>
      <p class="text-slate-400 text-sm mt-1">Postfächer umziehen</p>
    </div>

    <form id="stepEmail" class="bg-slate-900/70 border border-slate-800 rounded-2xl p-6 space-y-4" novalidate>
      <div>
        <label for="loginEmail" class="block text-sm text-slate-300 mb-1.5">E-Mail-Adresse</label>
        <input id="loginEmail" type="email" autocomplete="email" autofocus required
               class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2.5 text-sm placeholder-slate-500
                      focus:outline-none focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400"
               placeholder="du@example.com">
      </div>
      <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-500 disabled:opacity-60 text-white rounded-lg py-2.5 text-sm font-medium transition">
        Code anfordern
      </button>
      <p class="text-xs text-slate-500">Du bekommst einen 6-stelligen Code per E-Mail. Er ist 5 Minuten gültig.</p>
      <p id="emailError" class="hidden text-sm text-red-300" role="alert"></p>
    </form>

    <form id="stepCode" class="hidden bg-slate-900/70 border border-slate-800 rounded-2xl p-6 space-y-4" novalidate>
      <p id="codeInfo" class="text-sm text-slate-300"></p>
      <div>
        <label for="loginCode" class="block text-sm text-slate-300 mb-1.5">Code</label>
        <input id="loginCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}"
               class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-3 text-center text-2xl font-mono tracking-[0.5em]
                      focus:outline-none focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400"
               placeholder="······">
      </div>
      <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-500 disabled:opacity-60 text-white rounded-lg py-2.5 text-sm font-medium transition">
        Anmelden
      </button>
      <button id="btnBack" type="button" class="w-full text-slate-400 hover:text-slate-200 text-sm transition">Andere Adresse verwenden</button>
      <p id="codeError" class="hidden text-sm text-red-300" role="alert"></p>
    </form>
  </div>
</main>
