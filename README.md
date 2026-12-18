# imapsync-web

Weboberfläche für den Umzug vieler IMAP-Postfächer mit [imapsync](https://imapsync.lamiral.info/).
Konten per CSV einlesen, Größe prüfen, Migration starten – der Rest läuft im Hintergrund, auch bei geschlossenem Browser.

---

## Funktionen

- **CSV-Import** – Kontenliste hochladen; vorhandene Konten bleiben erhalten, Dubletten werden übersprungen
- **Prüfung (Dry-Run)** – Größe und Mailanzahl des Quellpostfachs ermitteln, bevor Quota auf dem Ziel gesetzt wird
- **Hintergrund-Worker** – startet Läufe, hält das Limit gleichzeitiger Läufe ein, erkennt abgestürzte und hängende Prozesse
- **Automatische Neuversuche** – bei Verbindungsabbrüchen nach 1, 5 und 15 Minuten; imapsync setzt dort fort, wo es aufgehört hat
- **Fehler mit Klartext** – jeder Fehler bekommt Ursache und Handlungsempfehlung (Login abgelehnt, Quota voll, Server nicht erreichbar …)
- **Live-Dashboard** – Fortschritt je Konto, Restzeit, Logs, Filter und Suche
- **Zielpostfach leeren** – einzeln oder für alle, nur nach getippter Bestätigung
- **Login per E-Mail-Code** – Versand über [Resend](https://resend.com), Whitelist als SHA256-Hashes

---

## Voraussetzungen

| | |
|---|---|
| PHP | 8.1+ (Web **und** CLI) mit `pdo_sqlite`, `curl`, `openssl`, `mbstring`; `exec` darf nicht gesperrt sein |
| imapsync | `brew install imapsync` bzw. Paket der Distribution |
| Apache | mit `mod_rewrite` und `AllowOverride All` |
| Resend | API-Key und verifizierte Absender-Domain |

Composer-Pakete werden nicht benötigt.

---

## Einrichtung

```bash
cp .env.example .env
```

In `.env` eintragen:

- `RESEND_API_KEY` – API-Key aus dem Resend-Dashboard
- `MAIL_FROM` – Absender auf einer bei Resend verifizierten Domain, z. B. `"imapsync <login@example.com>"`

Erlaubte Login-Adressen als SHA256-Hash (klein geschrieben) hinterlegen, eine Zeile pro Adresse:

```bash
printf '%s' 'du@example.com' | shasum -a 256 | awk '{print $1}' >> protected/allowed_emails.txt
```

Das Verzeichnis `protected/` muss für den Webserver-Benutzer beschreibbar sein. Dort liegen Datenbank (`app.sqlite`), Schlüssel (`app.key`), Logs und Laufzeitdateien. **`app.key` sichern** – ohne ihn sind die gespeicherten Postfach-Passwörter nicht mehr lesbar.

Nach dem ersten Login führt die Seite *Einstellungen* durch Quell- und Zielserver und zeigt im **Systemcheck**, ob alles bereit ist.

### Lokal ohne Apache

```bash
php -S localhost:8083 router.php
```

`router.php` sorgt dafür, dass der eingebaute PHP-Server nur `index.php` und `/assets/` ausliefert. Mit `DEV_LOGIN_LOG=1` in `.env` steht der Login-Code bei Zugriff von localhost in `protected/app.log`, solange Resend nicht eingerichtet ist.

### Worker

Der Worker (`worker.php`) wird automatisch gestartet, sobald es Arbeit gibt, und beendet sich, wenn alles erledigt ist. Wer ihn dauerhaft laufen lassen will (z. B. als Dienst), startet ihn so:

```bash
php worker.php --daemon
```

Web-PHP und Worker müssen als derselbe Benutzer laufen, sonst passen die Dateirechte in `protected/` nicht zusammen.

---

## CSV-Format

Spalten in dieser Reihenfolge oder mit Kopfzeile; Trennzeichen `,` oder `;` wird erkannt.

| Spalte | Beispiel |
|---|---|
| E-Mail (Quelle) | max@alt.example |
| Altes Passwort | … |
| Neues Passwort | … |
| Neuer Benutzername | max@neu.example |

---

## Ablauf

1. **Einstellungen** – Quell- und Zielserver eintragen
2. **Konten importieren** – CSV hochladen oder einzeln anlegen, bei Bedarf *Zugangsdaten testen*
3. **Alle prüfen** – Größen ermitteln, Quota auf dem Zielserver setzen
4. **Migration starten** – läuft im Hintergrund; fehlgeschlagene Konten zeigen Ursache und Empfehlung
5. **Aufräumen** – Ergebnis als CSV exportieren, *Zugangsdaten fertiger Konten entfernen*

---

## Sicherheit

- Login nur für Adressen der Whitelist; die Antwort verrät nicht, ob eine Adresse zugelassen ist
- 6-stelliger Code, 5 Minuten gültig, 3 Versuche; Sperre nach zu vielen Anfragen oder Fehlversuchen (15 Minuten)
- Sitzung: HttpOnly, SameSite=Strict, auf HTTPS zusätzlich Secure; 2 Stunden Leerlauf, höchstens 12 Stunden
- Jede Anfrage braucht ein CSRF-Token; strikte Content-Security-Policy, kein Inline-JavaScript
- Postfach-Passwörter liegen AES-256-GCM-verschlüsselt in der Datenbank und werden nie an den Browser geschickt
- imapsync erhält Passwörter über Dateien mit Rechten 0600, nicht über die Prozessliste
- Über Apache sind nur `index.php` und `/assets/` erreichbar
- Aktionen werden in `protected/audit.log` protokolliert

In Produktion **nur über HTTPS** betreiben und `DEV_LOGIN_LOG` nicht setzen.

---

## Tests

```bash
php tests/run.php
```

Die Tests nutzen ein temporäres Datenverzeichnis und ein Fake-imapsync (`tests/fake-imapsync.sh`); es wird keine Verbindung zu echten Postfächern aufgebaut.

---

## Hinweis

Das Tool ist ein Werkzeug für die Dauer einer Migration. Danach Zugangsdaten entfernen, vHost abschalten und das Verzeichnis löschen.
