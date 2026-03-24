# imapsync-web

Webbasiertes Tool zur Bulk-Migration von IMAP-Postfächern über [imapsync](https://imapsync.lamiral.info/).
Entwickelt für die Migration von 30+ Postfächern von Telekom (secureimap.t-online.de) auf einen neuen Plesk-Server, ohne manuellen Aufwand.

---

## Features

- **CSV-Import** – Kontenliste aus Numbers/Excel exportieren, direkt hochladen
- **Dry-Run** – Quellpostfachgröße und Mailanzahl ermitteln, bevor Quota auf dem Zielserver gesetzt werden
- **Hintergrundmigration** – imapsync läuft per `nohup` im Hintergrund, kein offenes Terminal nötig
- **Parallelität** – konfigurierbares Limit gleichzeitiger Sync-Jobs (Standard: 3)
- **Live-Dashboard** – Status aller Konten, Fortschrittsring, Auto-Polling alle 5 Sekunden
- **Postfach leeren** – Zielpostfächer einzeln oder alle auf einmal über eigenen IMAP-Client leeren (mit Quell/Ziel-Schutz)
- **Konten deaktivieren** – einzelne Konten vom Import ausschließen (z. B. bei ausstehenden Zugangsdaten)
- **OTP-Login** – 4-stelliger Code per E-Mail, SHA256-Whitelist, Brute-Force-Schutz

---

## Voraussetzungen

| Tool | Version |
|------|---------|
| PHP | 8.1+ (CLI & Web) |
| imapsync | beliebig (`brew install imapsync` auf macOS) |
| Apache / Nginx | mit PHP-Modul |
| Composer | für PHPMailer |

---

## Installation

```bash
git clone https://github.com/DEIN-USER/imapsync-web.git
cd imapsync-web
composer install
```

### protected/-Verzeichnis einrichten

Diese Dateien müssen **manuell angelegt** werden (nie ins Repository):

**`protected/allowed_emails.txt`** – eine SHA256-Hash-Zeile pro erlaubter E-Mail-Adresse:
```bash
echo -n "deine@email.de" | sha256sum | awk '{print $1}' >> protected/allowed_emails.txt
```

**`protected/config.json`** – wird beim ersten Speichern über die Setup-Seite automatisch angelegt.

### Apache vHost (macOS / Homebrew)

```apache
<VirtualHost *:80>
    ServerName imapsync.local
    DocumentRoot "/pfad/zum/projekt"
    <Directory "/pfad/zum/projekt">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

```bash
echo "127.0.0.1 imapsync.local" | sudo tee -a /etc/hosts
sudo apachectl restart
```

---

## CSV-Format

Die CSV-Datei sollte folgende Spalten enthalten (Reihenfolge oder Spaltenname):

| Spalte | Beispiel |
|--------|---------|
| E-Mail (Quelle) | max@telekom.de |
| Altes Passwort | geheim123 |
| Neues Passwort | neugeheim456 |
| Neuer Benutzername | max@neuserver.de |

Trennzeichen `,` oder `;` werden automatisch erkannt.

---

## Ablauf

1. **Einrichtung** – Quell-/Ziel-IMAP-Server + SMTP konfigurieren, CSV hochladen
2. **Größen ermitteln** – Dry-Run für alle Konten starten → Quota auf dem Zielserver setzen
3. **Migration starten** – „Alle starten" → imapsync läuft im Hintergrund
4. **Fortschritt beobachten** – Dashboard pollt alle 5 Sekunden, Logs per Klick einsehbar

---

## Sicherheit

- Nur gelistete E-Mail-Adressen (SHA256-Hash) dürfen sich einloggen
- OTP-Code ist 5 Minuten gültig, max. 3 Versuche → 15 Min. Sperre
- **Fallback:** Schlägt der Mailversand fehl (z. B. SMTP nicht konfiguriert), wird der Code ins PHP-Error-Log geschrieben (`error_log`). Der Code ist dann per `tail -f /pfad/zum/error.log` abrufbar – nützlich beim ersten Setup, bevor SMTP eingerichtet ist.
- `protected/` ist per `.htaccess` gegen Direktzugriff gesperrt
- Purge-Funktion prüft, dass Quell- ≠ Ziel-Server und übergibt nur explizite Ziel-Credentials
- Keine Secrets in URLs oder GET-Parametern

---

## Hinweis

Dieses Tool ist als **temporäres Einweg-Migrations-Werkzeug** konzipiert.
Nach erfolgreicher Migration empfiehlt sich das Entfernen des vHosts und Löschen des Verzeichnisses.
