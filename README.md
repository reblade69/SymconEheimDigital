# SymconEheimDigital

> [!CAUTION]
> **Vor der Installation unbedingt ein Backup des Symcon-Systems erstellen!**

**Deutsch** | [English](README.en.md)

IP-Symcon-Modul für **EHEIM Digital**: zeigt Filter, Licht, Heizer und weitere Geräte aus dem EHEIM-WLAN in Symcon an und schaltet sie. Lokal im Heimnetz, **ohne Cloud und ohne Zugangsdaten**.

---

## Inhalt

1. [Unterstützte Geräte](#unterstützte-geräte)
2. [Voraussetzungen](#voraussetzungen)
3. [Installation in Symcon](#installation-in-symcon)
4. [Einrichtung](#einrichtung)
5. [Variablen](#variablen)
6. [Gut zu wissen](#gut-zu-wissen)
7. [PHP-Befehle](#php-befehle)
8. [Fehlersuche](#fehlersuche)
9. [Technik](#technik)
10. [Änderungen](#änderungen)
11. [Entstehung](#entstehung)
12. [Haftungsausschluss](#haftungsausschluss)

---

## Unterstützte Geräte

| Gerät | Anzeigen | Schalten / Stellen | Stand |
|---|---|---|---|
| LEDcontrol+e | Kanäle, Betriebsart, Mondlicht, Wolken | ja | am echten Gerät getestet (Lesen, Licht an/aus, Betriebsart); Mondlicht und Wolken schalten **ungetestet** |
| professionel 5e (350, 450, 600T, 700) | Durchfluss, Drehzahl, Betriebsart, Wartung | ja | am echten Gerät (450) getestet (Lesen, Pumpe an/aus); Durchfluss, Drehzahl und Betriebsart stellen **ungetestet** |
| LEDcontrol+, RGBcontrol+e, classicLEDcontrol+e | wie LEDcontrol+e | ja | **ungetestet** |
| classicVARIO+e, compactON | Leistung, Betriebsart, Störung, Wartung | ja | **ungetestet** |
| thermocontrol+e | Temperatur, Heizt, Alarm | ja | **ungetestet** |
| climacontrol+ | Temperatur, Heizt, Kühlt, Alarm | ja | **ungetestet** |
| pHcontrol+e | pH-Wert, CO2-Ventil, Alarm | ja | **ungetestet** |
| reeflexUV+e | Lampe, Pause, Booster, Wartung | ja | **ungetestet** |
| autofeeder+ | Füllstand, Gewicht | Füttern, Überfütterungsschutz, Fastentag | **ungetestet** |
| aquaAlert+e | Leitwert, Temperatur, Wasserbelastung | nein | **ungetestet** |

„Ungetestet“ heißt: nach der [EHEIM-API-Dokumentation](https://api.eheimdigital.com/) und der Bibliothek [eheimdigital](https://github.com/autinerd/eheimdigital) gebaut, aber noch nicht an einem echten Gerät ausprobiert. Rückmeldungen gern als Issue, am besten mit dem Debug-Ausschnitt der Instanz.

Andere EHEIM-Geräte (z. B. streamcontrol) erscheinen im Konfigurator als „nicht unterstützt“.

## Voraussetzungen

- IP-Symcon ab 6.0
- EHEIM-Digital-Geräte, die mit dem Heimnetz verbunden sind (in der EHEIM-Oberfläche unter Netzwerk)
- Die Adresse des **Masters**. Das ist das Gerät, unter dessen Adresse die EHEIM-Oberfläche im Browser alle Geräte zeigt, oft auch `eheimdigital.local`

Tipp: dem Master im Router eine feste IP-Adresse geben und diese verwenden.

## Installation in Symcon

> **Wichtig:** Vor der Installation ein Backup des Symcon-Systems anlegen.

1. Konsole öffnen → **Kern Instanzen → Modules → Hinzufügen**
2. Adresse eintragen: `https://github.com/reblade69/SymconEheimDigital`

Update: in **Modules** beim Eintrag auf „Aktualisieren“ klicken.

## Einrichtung

1. **Objekt hinzufügen → Instanz → „EHEIM Digital Konfigurator“**. Der zugehörige WebSocket Client wird automatisch mit angelegt; öffnet sich dessen Fenster, einfach leer mit OK bestätigen.
2. Adresse des Masters eintragen und übernehmen.
3. **WebSocket Client öffnen** klicken. Die Adresse ist dort schon eingetragen. **Aktiv** einschalten und die Änderungen übernehmen.
4. Zurück im Konfigurator **Geräte suchen** klicken. Die Liste füllt sich nach wenigen Sekunden.
5. Gewünschte Geräte markieren und **Erstellen** klicken.

Beim ersten Abruf legt jedes Gerät seine Variablen selbst an. Ändert sich später die Adresse des Masters, Schritt 2 und 3 wiederholen.

| Feld der Geräte-Instanz | Bedeutung |
|---|---|
| MAC-Adresse, Gerätetyp | trägt der Konfigurator ein |
| Abfrage alle … Sekunden | Standard 60, mindestens 10 |

## Variablen

Jedes Gerät hat zusätzlich **Online** (falsch, wenn drei Abfragen in Folge ohne Antwort bleiben).

**Licht**

| Variable | Bedeutung |
|---|---|
| Licht | an/aus. Aus merkt sich die Helligkeit, An stellt sie wieder her |
| Betriebsart | Manuell oder Tagesverlauf |
| Kanal 1–3 | Helligkeit 0–100 %, bei bekannten Lampen mit Farbe im Namen |
| Mondlicht, Wolken | Effekte im Tagesverlauf |

**Filter professionel 5e**

| Variable | Bedeutung |
|---|---|
| Filter | Pumpe an/aus |
| Betriebsart | Manuell, Konstanter Durchfluss, Puls, Bio |
| Durchfluss | Vorgabe in l/h |
| Drehzahl manuell / aktuell | in Hz |
| Bio: Durchfluss Tag / Nacht | in l/h |
| Aus: Restzeit, Fütterungspause: Restzeit | in Sekunden |
| Wartung in | Stunden bis zur nächsten Wartung |

## Gut zu wissen

- **Licht oder Kanal stellen schaltet auf „Manuell“.** Zurück in den Tagesverlauf geht es über „Betriebsart“.
- **Beim professionel 5e schaltet jede Vorgabe in die passende Betriebsart:** Durchfluss → Konstanter Durchfluss, Drehzahl → Manuell, Bio-Werte → Bio.
- **Filter aus ist nur eine Pause.** Der professionel 5e läuft nach 10 Minuten von selbst wieder an („Aus: Restzeit“ zählt herunter), laut EHEIM auch der classicVARIO+e. Für längeres Abschalten eine schaltbare Steckdose nehmen.
- Nach dem Schalten fragt das Modul nach 2 Sekunden nach (Filter professionel 5e an/aus: 15 Sekunden). Übernimmt das Gerät einen Wert nicht, springt die Anzeige zurück.
- Zeitpläne, Pulszeiten, Wolken-Details, Eingewöhnung und Futterplan bleiben in der EHEIM-Oberfläche.
- Temperaturen werden in °C erwartet. Geräte bitte nicht auf Fahrenheit stellen.
- Der WebSocket der EHEIM-Geräte ist nicht durch ein Passwort geschützt. Den Master nicht aus dem Internet erreichbar machen.

## PHP-Befehle

```php
EHEIM_RequestUpdate(int $InstanzID);   // Gerät sofort abfragen
EHEIMC_Search(int $InstanzID);         // im Konfigurator nach Geräten suchen

RequestAction($VariablenID, $Wert);    // schalten, z. B. Filter, Kanal 1, Solltemperatur
```

Beispiel, Licht für die Nacht aus und morgens zurück in den Tagesverlauf:

```php
RequestAction($LichtID, false);
RequestAction($BetriebsartID, 1);
```

## Fehlersuche

- **Liste bleibt leer:** Öffnet `http://<Adresse>` im Browser die EHEIM-Oberfläche? Ist der WebSocket Client in Symcon aktiv?
- **Nur ein Gerät in der Liste:** Es ist vermutlich die Adresse eines Clients eingetragen, nicht die des Masters.
- **Keine Variablen:** Im Debug-Fenster der Geräte-Instanz „Jetzt abfragen“ klicken. Dort stehen gesendete Befehle und Antworten.
- **„Noch keine Daten vom Gerät empfangen“:** Das Gerät hat seit dem Start noch nicht geantwortet. Schreibbefehle brauchen den letzten Stand, damit keine Einstellung verloren geht.

## Technik

`EheimDigitalDevice` / `EheimDigitalConfigurator` → `WebSocket Client` → `ws://<Master>/ws` → EHEIM-Mesh

Selbsttest ohne Symcon: `php tests/run.php`

## Änderungen

| Version | Änderung |
|---|---|
| 1.1.1 | Link zur Dokumentation in `module.json` ergänzt, sonst keine Änderung. |
| 1.1 | Der Konfigurator ändert den WebSocket Client nicht mehr selbst. Er gibt die Adresse vor, übernommen wird sie dort von Hand. Bestehende Einrichtungen laufen unverändert weiter. |
| 1.0 | Erste Version |

## Entstehung

Dieses Modul wurde von Reblade gemeinsam mit **Claude** (KI-Assistent von Anthropic) entwickelt.
Konzept, Tests auf dem eigenen System und Freigabe liegen bei Reblade; große Teile des Codes und der
Dokumentation hat Claude geschrieben.

## Haftungsausschluss

Die Nutzung dieses Moduls erfolgt **auf eigene Gefahr**. Die Software wird „wie besehen“ (*as is*)
bereitgestellt, **ohne jede Gewährleistung oder Garantie**, weder ausdrücklich noch stillschweigend,
insbesondere nicht für Funktionsfähigkeit, Fehlerfreiheit oder Eignung für einen bestimmten Zweck.

Soweit gesetzlich zulässig, übernehmen die Autoren **keine Haftung** für Schäden jeglicher Art, die
aus der Nutzung oder Nichtnutzung des Moduls entstehen – etwa Abstürze, Fehlfunktionen oder
Datenverlust in IP-Symcon, Störungen oder Schäden an EHEIM-Geräten sowie Schäden am Aquarium, an Tieren
und Pflanzen. Befehle an die Geräte (z. B. Filter, Heizer, Licht, Fütterung) werden ohne weitere
Sicherheitsabfrage gesendet; Automationen für lebenswichtige Technik bitte immer überwachen. Bitte vor der
Installation ein Backup der Symcon-Installation anlegen.

Dies ist kein offizielles Produkt der EHEIM GmbH & Co. KG, der Symcon GmbH oder von Anthropic.
Alle genannten Marken gehören ihren jeweiligen Inhabern.
