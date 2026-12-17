# Changelog

Alle nennenswerten Änderungen an diesem Plugin werden in dieser Datei dokumentiert.

Das Format orientiert sich an [Keep a Changelog](https://keepachangelog.com/de/1.0.0/),
die Versionierung folgt so weit sinnvoll [Semantic Versioning](https://semver.org/lang/de/).

## [0.8.0]

### Hinzugefügt
- Dritte Anredeform (`Du / Eure`) in den E-Mail-Einstellungen inklusive Standard-Anrede (`Hallo,`) und passendem E-Mail-Text („Eure Website …“ / „… eurer Website“).

### Geändert
- Einleitungssatz der Update-E-Mail nennt nun zusätzlich die Website-Adresse ohne `www.` (analog zum Betreff), z. B. `Ihre Website example.org ist wieder auf dem aktuellen Stand.`.

## [0.7.0]

### Hinzugefügt
- Optionale `CC`- und `BCC`-Empfängerfelder in den E-Mail-Einstellungen sowie im Bereich „E-Mail vorbereiten“ (inklusive Übernahme in den `mailto:`-Link und deutscher Übersetzung).
- Bereinigung und Validierung kommagetrennter/semikolongetrennter Adresslisten (inklusive Schutz gegen Header-/Query-Parameter-Injektion und beschädigte gespeicherte Einstellungen) sowie entsprechende Unit-Tests.

## [0.6.1]

### Hinzugefügt
- Vollständige WordPress-Multisite-Unterstützung bei Netzwerk-Aktivierung: Speicherung über `site_option` (inklusive Bereinigung in `uninstall.php`), Menüeintrag unter *Netzwerkverwaltung → Einstellungen → Update-Log* (`manage_network_options`) sowie `network_home_url()` im E-Mail-Betreff und GitHub-User-Agent.
- Automatisierter Release-Workflow über GitHub Actions (`.github/workflows/release.yml`), der bei Tag-Pushes (`v*`) die Version prüft, Tests und `./build.sh --clean` ausführt und `dist/gw_wp_update_log.zip` als Release-Asset veröffentlicht.

## [0.6.0]

### Hinzugefügt
- Automatische Plugin-Updates über öffentliche GitHub-Releases (inklusive Plugin-Detail-Modal und Site-Transient-Caching).
- Wählbare Anredeform (`Sie` / `Du`) in den E-Mail-Einstellungen unter *Werkzeuge → Update-Log* inklusive Anpassung des E-Mail-Textes und der Standard-Anrede (`Guten Tag,` bzw. `Hallo,`).
- `uninstall.php` entfernt beim Deinstallieren zusätzlich den Update-Cache (`gw_wp_update_log_github_release`).

## [0.5.1]

### Behoben
- „Als berichtet markieren“ markiert nur noch die Einträge, aus denen die angezeigte E-Mail
  gebaut wurde. Updates, die zwischen Seitenaufruf und Klick eintreffen, bleiben offen.
- Einzelne (zum Beispiel automatische) Updates, die schon beim Herunterladen oder Entpacken
  scheitern, werden als fehlgeschlagen protokolliert.
- Ein Plugin, das aktualisiert und wieder auf die alte Version zurückgesetzt wurde, erscheint
  nicht mehr als „von Version 1.0 auf Version 1.0“ in der E-Mail.
- Unerwartete Formulardaten (Array statt Text) führen nicht mehr zu einem PHP-Fehler.
- Beschädigte oder unvollständige gespeicherte Einträge erzeugen keine PHP-Warnungen mehr.
- „Text kopieren“ meldet, wenn das Kopieren nicht funktioniert hat.
- Keine PHP-Warnung mehr, wenn der alte Log-Ordner nicht lesbar ist.

### Geändert
- Einträge werden unmittelbar vor dem Schreiben frisch gelesen, damit bei zwei gleichzeitigen
  Schreibzugriffen möglichst nichts verloren geht (verkleinert das Zeitfenster, schließt es
  nicht vollständig).
- `build.sh` führt `tests/run.php` aus und bricht bei Fehlern ab.
- Tests erweitert (Formulare, E-Mail-Text, Grenzfälle); Testdaten neutralisiert.

### Entfernt
- Unbenutzte Konstanten `GW_WP_UPDATE_LOG_PLUGIN_ROOT_PATH` und `GW_WP_UPDATE_LOG_PLUGIN_ROOT_URI`.

## [0.5]

### Hinzugefügt
- Liste aller Updates (Plugins, Themes, WordPress-Core) mit alter und neuer Versionsnummer
  unter *Werkzeuge → Update-Log*.
- „E-Mail vorbereiten“: fertiger Betreff und Text für die Update-E-Mail an den Kunden, per
  Knopf im Mailprogramm zu öffnen (`mailto:`) oder zu kopieren. Enthalten sind alle
  erfolgreichen Updates, die noch nicht als berichtet markiert wurden; mehrere Updates
  desselben Plugins werden zu einem Schritt zusammengefasst.
- Einstellungen je Website: Empfänger, Anrede, Name unter der Grußformel.
- Aufräumen: alle Einträge löschen; alte Log-Dateien aus Versionen bis 0.4 löschen
  (ausschließlich Dateien nach dem Muster `JJJJ-MM-TT_gw_wp_update_log*.txt` im eigenen
  Log-Ordner).
- Theme-Updates und einzelne (zum Beispiel automatische) Updates werden protokolliert.
- `uninstall.php` entfernt die Daten des Plugins beim Löschen.
- Einfacher Test ohne WordPress-Installation: `php tests/run.php`.

### Geändert
- Einträge liegen in der Datenbank (Option `gw_wp_update_log_entries`, höchstens 1000)
  statt in Textdateien unter `wp-content/gw_wp_update_logs/`. Es werden keine Dateien mehr
  geschrieben, auch keine Raw-Dumps.
- Zeitangaben in der Zeitzone der Website statt in UTC.

### Behoben
- Alte Versionsnummer stimmte bei Sammel-Updates nicht (es wurde die des zuletzt
  aktualisierten Plugins verwendet); sie wird jetzt vor dem Update je Plugin gemerkt.
- Erfolg/Fehler wird je Plugin bestimmt (Versionsnummer hat sich geändert oder nicht).
- Bei Core-Updates wurde die alte statt der neuen Version protokolliert.

### Entfernt
- Raw-Log, Kurz-Log und die Anzeige der Log-Dateien; leere Stylesheets unter `src/css/`.

## [0.4]

### Hinzugefügt
- Automatisiertes Build- und Packaging-Skript (`build.sh`) zur Erstellung von installationsfertigen WordPress-Plugin-ZIP-Dateien unter `dist/` samt LESS-Kompilierung.
- Schutz des Log-Verzeichnisses (`wp-content/gw_wp_update_logs/`) gegen direkten
  Web-Zugriff durch automatisch angelegte `index.php` und `.htaccess`.
- Fehlerbehandlung für `mkdir()` und `file_put_contents()`: Schreibfehler werden nun via
  `error_log()` protokolliert statt stillschweigend ignoriert.
- Schutz gegen Race Conditions beim Schreiben der Log-Dateien durch `LOCK_EX`.
- Unterstützung für Bulk-Updates mehrerer Plugins in einem Vorgang.
- Dauerhafte Aufbewahrung aller Log-Dateien (keine automatische Löschung).

### Geändert
- Ausgabe von Dateinamen und Dateiinhalten in `gw_wp_display_update_log_page()` wird jetzt
  über `esc_html()`/`esc_textarea()` escaped (Schutz gegen XSS).
- Der `raw`-Parameter der Log-Seite wird nun über `isset()`/`sanitize_text_field()` geprüft;
  zusätzlich wird die Berechtigung explizit per `current_user_can( 'manage_options' )`
  verifiziert.
- Die im Admin-Menü verwendete Capability wurde von der ungültigen Rollen-Bezeichnung
  `administrator` auf die korrekte Capability `manage_options` korrigiert.
- Namensraum-Bereinigung: Konstanten wurden von `GW_WP_UPDATEURLS_*` zu `GW_WP_UPDATE_LOG_*` korrigiert.

### Behoben
- PHP 8+ Kompatibilität und Warning-Behebung bei WordPress-Core-Updates (fehlender `$options['plugins']`-Schlüssel).
- Absicherung der `get_plugin_data()`-Verfügbarkeit bei Cron- und CLI-Aufrufen via `require_once`.

## [0.3]

### Geändert
- Log-Nachricht bei Plugin-Aktivierung angepasst, um klarer zu kennzeichnen, dass es sich
  um die Aktivierung des Plugins handelt.
- Interne Initialisierung von Variablen bereinigt.
- Veraltete `WP_DEBUG`-Definition entfernt.
- Code-Kommentare aktualisiert.

### Behoben
- Diverse kleinere Bugfixes bei der Erzeugung der Log-Dateien.

## [0.2]

### Hinzugefügt
- Zusätzliche "short"-Log-Datei, die Updates kommagetrennt in einer Zeile zusammenfasst,
  um den Text leichter in E-Mails kopieren zu können.
- Kurztext wird beim Anzeigen zusätzlich in einem `<textarea>` dargestellt, damit er sich
  leichter markieren und kopieren lässt.

### Geändert
- Backend-Stylesheet überarbeitet (Umstellung auf LESS-Quelle unter `src/css/`).
- Sprachdateien (`.po`/`.mo`) aktualisiert; nicht mehr benötigte CSS-Dateien entfernt.

### Behoben
- Bugfix bei der Erkennung von Plugin- bzw. Core-Updates.

## [0.1]

### Hinzugefügt
- Initiale Veröffentlichung.
- Protokollierung von Plugin- und WordPress-Core-Updates über den
  `upgrader_process_complete`-Hook.
- Backend-Seite unter *Werkzeuge → Update log* zur Anzeige der Log-Dateien.
