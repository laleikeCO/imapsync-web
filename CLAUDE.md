# CLAUDE.md – Allgemeine Projektkonventionen

## Stack & Umgebung
- **Sprache:** PHP 8.1+ (CLI & Web)
- **Lokale Entwicklung:** macOS, Homebrew Apache (httpd), PHP via Brew, vHost-Domain `*.local` oder `*.test`
- **Produktion:** Plesk / Apache, STRATO-Hosting
- **Dependencies:** Composer im Root, kein Framework
- **Frontend:** Tailwind CSS via CDN, Dark Mode, Slate-Palette (`bg-slate-950`, `text-slate-100`)
- **Sprache UI:** Deutsch

## Lokale vHost-Einrichtung (macOS / Homebrew Apache)
- Apache-Config: `/opt/homebrew/etc/httpd/httpd.conf`
- vHosts: `/opt/homebrew/etc/httpd/extra/httpd-vhosts.conf`
- PHP-Modul: `/opt/homebrew/opt/php@8.3/lib/httpd/modules/libphp.so`
- Hosts-Einträge: `/etc/hosts` (erfordert `sudo`)
- Neustart: `sudo apachectl restart`
- Alle Projekte liegen unter `/Users/thomaslaleike/LocalDev/{clients,tools,own}/{projektname}/`

## Auth-System
- 4-stelliger numerischer OTP-Code per E-Mail
- Session-basiert, 5 Min. Gültigkeit, max. 3 Versuche → 15 Min. Blockierung
- E-Mail-Eingabefeld im Login – wird gegen SHA256-Whitelist geprüft (Adresse nicht angezeigt)
- SMTP via PHPMailer (Composer), Fallback auf `mail()`
- Klasse `UserAuthentication`, Whitelist in `protected/allowed_emails.txt`

## Coding-Konventionen
- Kein Framework, kein Click-Baukasten
- Front Controller Pattern: `index.php` rendert Views, POST → `api.php` liefert JSON
- API-Aktionen als `action`-Parameter im POST-Body, JSON-Response
- `protected/` für sensitive Daten (JSON-States, Logs, Uploads) – `.htaccess` blockt Direktzugriff
- Zeitzone: `Europe/Berlin` in allen PHP-Dateien setzen
- HTML/CSS: Tailwind CDN, Dark Mode, `bg-slate-950`, `text-slate-100`

## Sicherheit
- Kein Secret im URL-Parameter
- E-Mail-Whitelist als SHA256-Hashes in `protected/allowed_emails.txt`
- `.env` niemals committen – lokal/auf Server manuell anlegen
- Passwort-/Token-Hashing: immer `password_hash()` / `hash_equals()`
- Credentials in `protected/*.json` niemals committen → in `.gitignore`

## Deployment (Plesk)
- `composer.json` liegt im **Root des vHosts** – Plesk kann Composer direkt ausführen
- `vendor/` liegt ebenfalls im Root
- `.env` manuell auf Server anlegen, nie hochladen

## Git-Workflow
- Private Repos auf GitHub
- Branches: `main` (stabil/Produktion), `dev` (aktive Entwicklung)
- Keine automatischen Commits

## Nutzer-Präferenzen
- Kommunikation auf Deutsch
- Kein Over-Engineering – so wenig Abstraktion wie nötig
- Keine automatischen Commits
- Tailwind Dark Mode, Slate-Palette durchgehend
- Logs: `[YYYY-MM-DD HH:MM:SS] Nachricht` Format
