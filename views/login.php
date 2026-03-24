<?php // views/login.php ?>
<div class="flex justify-center items-start pt-14 px-4">
  <div class="w-full max-w-sm">
    <div class="text-center mb-8">
      <div class="inline-flex items-center justify-center h-14 w-14 rounded-2xl bg-indigo-600/20 border border-indigo-500/30 mb-4">
        <svg class="h-7 w-7 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
            d="M8 4H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-2m-4-1v8m0 0l-3-3m3 3l3-3"/>
        </svg>
      </div>
      <h1 class="text-2xl font-bold text-slate-100">imapsync</h1>
      <p class="text-slate-500 text-sm mt-1">IMAP-Migration Manager</p>
    </div>

    <div id="stepEmail" class="bg-slate-900 border border-slate-700 rounded-2xl p-6 space-y-4">
      <p class="text-sm text-slate-400">Gib deine E-Mail-Adresse ein – du erhältst einen 4-stelligen Code.</p>
      <div>
        <label class="block text-xs text-slate-500 mb-1.5 uppercase tracking-wide">E-Mail</label>
        <input id="loginEmail" type="email" autocomplete="email" placeholder="du@example.com"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2.5 text-sm text-slate-100
                 placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
      </div>
      <button id="btnRequestCode" type="button"
        class="w-full bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg py-2.5 text-sm font-medium transition">
        Code anfordern
      </button>
      <p id="emailError" class="text-red-400 text-xs hidden"></p>
    </div>

    <div id="stepCode" class="hidden bg-slate-900 border border-slate-700 rounded-2xl p-6 space-y-4">
      <p class="text-sm text-slate-400">Code gesendet. Gib die 4 Ziffern ein:</p>
      <div class="flex gap-3 justify-center">
        <?php for ($i = 0; $i < 4; $i++): ?>
        <input type="text" maxlength="1" inputmode="numeric" pattern="[0-9]"
          class="digit w-14 h-14 text-center text-2xl font-mono bg-slate-800 border border-slate-700
                 rounded-xl text-slate-100 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500">
        <?php endfor; ?>
      </div>
      <button id="btnVerifyCode" type="button"
        class="w-full bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg py-2.5 text-sm font-medium transition">
        Anmelden
      </button>
      <button id="btnBackToEmail" type="button"
        class="w-full text-slate-500 hover:text-slate-300 text-sm transition">← Zurück</button>
      <p id="codeError" class="text-red-400 text-xs hidden"></p>
    </div>
  </div>
</div>

<script>
(function () {
  const stepEmail  = document.getElementById('stepEmail');
  const stepCode   = document.getElementById('stepCode');
  const emailInput = document.getElementById('loginEmail');
  const digits     = document.querySelectorAll('.digit');
  const emailErr   = document.getElementById('emailError');
  const codeErr    = document.getElementById('codeError');

  digits.forEach((d, i) => {
    d.addEventListener('input', () => {
      d.value = d.value.replace(/\D/g, '');
      if (d.value && i < digits.length - 1) digits[i + 1].focus();
    });
    d.addEventListener('keydown', e => {
      if (e.key === 'Backspace' && !d.value && i > 0) digits[i - 1].focus();
    });
    d.addEventListener('paste', e => {
      const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
      e.preventDefault();
      [...text.slice(0, 4)].forEach((ch, j) => { if (digits[i + j]) digits[i + j].value = ch; });
      digits[Math.min(i + text.length, digits.length - 1)].focus();
    });
  });

  function post(data) {
    return fetch('/', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(data)
    }).then(r => r.json());
  }

  document.getElementById('btnRequestCode').addEventListener('click', async () => {
    const email = emailInput.value.trim();
    emailErr.classList.add('hidden');
    if (!email) { emailErr.textContent = 'E-Mail eingeben.'; emailErr.classList.remove('hidden'); return; }
    const btn = document.getElementById('btnRequestCode');
    btn.disabled = true; btn.textContent = '…';
    const res = await post({ action: 'request_code', email });
    btn.disabled = false; btn.textContent = 'Code anfordern';
    if (res.status === 'ok') {
      stepEmail.classList.add('hidden');
      stepCode.classList.remove('hidden');
      digits[0].focus();
    } else {
      emailErr.textContent = res.message || 'Fehler';
      emailErr.classList.remove('hidden');
    }
  });

  emailInput.addEventListener('keydown', e => {
    if (e.key === 'Enter') document.getElementById('btnRequestCode').click();
  });

  document.getElementById('btnVerifyCode').addEventListener('click', async () => {
    const code = [...digits].map(d => d.value).join('');
    codeErr.classList.add('hidden');
    if (code.length !== 4) { codeErr.textContent = 'Alle 4 Ziffern eingeben.'; codeErr.classList.remove('hidden'); return; }
    const btn = document.getElementById('btnVerifyCode');
    btn.disabled = true; btn.textContent = '…';
    const res = await post({ action: 'verify_code', code });
    btn.disabled = false; btn.textContent = 'Anmelden';
    if (res.status === 'verified') {
      window.location.href = '/';
    } else {
      codeErr.textContent = res.message || 'Fehler';
      codeErr.classList.remove('hidden');
      digits.forEach(d => d.value = '');
      digits[0].focus();
    }
  });

  document.getElementById('btnBackToEmail').addEventListener('click', () => {
    stepCode.classList.add('hidden');
    stepEmail.classList.remove('hidden');
    digits.forEach(d => d.value = '');
    codeErr.classList.add('hidden');
  });
})();
</script>
