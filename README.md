# Veiser Telefonbuch Verwaltung

IP-Symcon ab 7.0 (Laufzeittest noch offen). Repository-Inhalt direkt ins GitHub-Repository hochladen, nicht den ZIP-Ordner als Unterordner. In Symcon unter Modulverwaltung Repository hinzufügen und Instanz erstellen. Die Bibliotheks- und Modul-GUIDs der ersten Telefonbuch-Version bleiben erhalten; der Funktionspräfix lautet jetzt VTB statt TB.

## Einrichtung
1. Alte Telefonbuchvariable 53680 als Importquelle auswählen, Einstellungen übernehmen, dann Importieren drücken. Die Quelle wird nicht verändert. Import ergänzt nur noch nicht vorhandene Sieben-Stellen-Schlüssel.
2. VoIP-Ziele mit Instanz-ID, Bezeichnung und vollständiger angerufener Rufnummer konfigurieren. Pro Instanz wird eine Zielrufnummer angenommen.
3. Bearbeitung in der Visualisierung bei Bedarf aktivieren. Die Variable Telefonbuch in die Visualisierung aufnehmen. Die HTMLBox verwendet einen lokalen WebHook mit einem zufälligen Zugriffstoken. Nur vertrauenswürdigen Nutzern Zugriff auf diese Anzeige geben; der Token gewährt Zugriff auf Kontakte und Historie und bei aktivierter Bearbeitung auch Schreibzugriff. Nicht öffentlich freigeben. Die iframe-/WebHook-Kompatibilität der eingesetzten Visualisierung muss vor Ort geprüft werden.
4. Die neue JSON-Variable kontrollieren und mit der alten vergleichen. Erst danach das VoIP-Skript auf die neue JSON-Variable umstellen. Alte Skripte zur Telefonbuchbearbeitung deaktivieren, sobald das Modul die Verwaltung übernimmt.

## VoIP-Integration
Im bestehenden Incoming-Skript unmittelbar vor der Bereinigung der Rufnummer ergänzen:

```php
$vollstaendigeNummer = (string) $_IPS['DATA'];
$freigabeErfolgt = false;
```

Nach dem erfolgreichen SetValue($freigabeID, true) ergänzen:

```php
$freigabeErfolgt = true;
```

Nach dem bestehenden VoIP_Disconnect-Aufruf (noch innerhalb des Incoming-Blocks) ergänzen:

```php
try {
    VTB_AnrufSpeichern(12345, $vollstaendigeNummer, (int) $_IPS['INSTANCE'], $freigabeErfolgt);
} catch (Throwable $e) {
    IPS_LogMessage('Telefonbuch', $e->getMessage());
}
```

12345 durch die Modulinstanz-ID ersetzen. Die Freigabe bedeutet ausgelöster Impuls, nicht bestätigte Toröffnung. Das Modul schaltet nichts und legt nicht auf. Die Historie wird nur bei diesem expliziten Aufruf erfasst. Alte separate Historienaufrufe können danach entfallen. Die alte letzte Nummer bleibt im bisherigen Skript siebenstellig; die neue Modulvariable zeigt die volle Nummer.

`VTB_NameSuchen($instanzID, $nummer)` liefert den Namen oder Unbekannt. `VTB_Aktualisieren($instanzID)` aktualisiert die Anzeige. Die JSON-Variable enthält das alte Format Nummer => Name. Die vollständigen Rufnummern und Historie werden separat persistent gespeichert. Bereits gekürzte Importnummern bleiben gekürzt. Neue Nummern mit identischer Sieben-Stellen-Endung werden abgelehnt; mehrdeutige Schlüssel aus der Vorversion werden nicht in die Freigabeliste exportiert. Sieben-Stellen-Abgleich und Rufnummernanzeige sind keine sichere Authentifizierung; bestehende Zutrittslogik bleibt unverändert.

Mehrere Nummern können beim Anlegen mit Semikolon getrennt werden. Sie werden als einzelne bearbeitbare Zeilen gespeichert. Die Historie enthält standardmäßig 20 Anrufe und wird alle fünf Sekunden in der geöffneten Anzeige neu geladen.
