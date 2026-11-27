# Veiser Telefonbuch Verwaltung 2.5
Update: ZIP-Inhalt im bestehenden Repository ersetzen; alte Modulordner entfernen. GUIDs unveraendert. Bestehende Instanz behalten.
VoIP-Ziele auswaehlen, Erfassung aktiv lassen. Bei vorhandenem Handler die Uebernahme explizit erlauben und Aenderungen uebernehmen. Das Modul legt einen versteckten Handler an. Alte Skripte bleiben erhalten; beim Entfernen eines Ziels oder Abschalten der Erfassung wird die vorherige Zuordnung wiederhergestellt, sofern der Handler noch dem Modul gehoert. Vor Loeschen der Modulinstanz alle Ziele entfernen und uebernehmen.
Freigabe separat aktivieren, Boolean-Variable auswaehlen. Standard 1000 ms. Alle erfassten Anrufe werden beendet, auch ohne Freigabe. Native VoIP-Whitelist muss leer sein, wenn auch unbekannte Anrufer erfasst werden sollen; das Modul aendert sie nicht. Angerufene Rufnummer optional manuell hinterlegen; SIP-Benutzername wird nicht als Rufnummer angenommen. Telefonnummernabgleich ist keine starke Authentifizierung.
Tests: php tests/test.php (simulierte API, kein echter Symcon-Test).

Version 2.6: Zustimmung zur Skriptzuordnung erforderlich. Vollbetrieb ausgeschaltet lassen fuer Weiterleitung an Alt-Skript. IPS_RunScriptEx Weitergabe der VoIP-Systemvariablen muss auf realer Symbox geprueft werden; kein passiver Betrieb.
