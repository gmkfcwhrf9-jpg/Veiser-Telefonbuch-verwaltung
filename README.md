# Veiser Telefonbuch Verwaltung 2.1
Native Symcon 9 Visualisierung nach OCPP-Vorlage. Bestehende GUIDs, Eigenschaften, Datenattribute und JSON-Variable bleiben erhalten. Alte HTMLBox wird entfernt, alte Hook-Registrierung entfernt. JSON und letzte Anruferwerte sind ausgeblendet.

Update im bestehenden Repository, Modul aktualisieren und Instanzkonfiguration übernehmen. Keine neue Instanz nötig.

VTB_NameSuchen($instanzID, $nummer) liefert Namen anhand der letzten sieben Ziffern. VTB_AnrufSpeichern($instanzID, $vollstaendigeNummer, $voipID, $freigabe) speichert den Anruf. VoIP-Ziele inklusive angerufener Nummer in der Konfiguration hinterlegen. Freigabe wird vom bestehenden Skript gemeldet, nicht vom Modul geschaltet. Importquelle 53680 auswählen und Import auslösen, sofern noch nicht importiert.

## 2.2
VoIP-Ziele per Instanzauswahl statt numerischer ID. Leere Bezeichnung nutzt den Instanznamen. Eigene Rufnummer wird nur aus eindeutig benannten Konfigurationsfeldern gelesen; ansonsten manuell hinterlegen. Die Auswahl allein erfasst keine Anrufe: bestehendes VoIP-Skript muss weiterhin VTB_AnrufSpeichern aufrufen. Keine automatische Änderung von Incoming-Skripten oder Freigaben. Native Kachel bleibt wie in 2.1. Bei abgelehnter Kontaktbearbeitung bleiben Eingaben erhalten.
