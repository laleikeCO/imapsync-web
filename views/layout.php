<?php
// views/layout.php – HTML-Rahmen für alle Ansichten
// Erwartet: $view (login|setup|dashboard), $boot (Daten für app.js), $csrf
$e   = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$ver = (string)@filemtime(APP_ROOT . '/assets/app.js');
?>
<!DOCTYPE html>
<html lang="de" class="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf" content="<?= $e($csrf) ?>">
  <meta name="robots" content="noindex, nofollow">
  <title>imapsync</title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script src="/assets/tw.js?v=<?= $e($ver) ?>"></script>
  <link rel="stylesheet" href="/assets/app.css?v=<?= $e($ver) ?>">
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen antialiased" data-page="<?= $e($view) ?>">
<?php require __DIR__ . '/' . $view . '.php'; ?>

<div id="toasts" class="fixed bottom-4 right-4 z-50 flex flex-col gap-2 w-[22rem] max-w-[calc(100vw-2rem)]" role="status" aria-live="polite"></div>
<div id="overlays"></div>

<script type="application/json" id="boot"><?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="/assets/app.js?v=<?= $e($ver) ?>" defer></script>
</body>
</html>
