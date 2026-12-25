# SymconEheimDigital

> [!CAUTION]
> **Always back up your Symcon system before installing!**

[Deutsch](README.md) | **English**

IP-Symcon module for **EHEIM Digital**: shows filters, lights, heaters and other devices from the EHEIM Wi-Fi network in Symcon and controls them. Local network only, **no cloud, no credentials**.

---

## Contents

1. [Supported devices](#supported-devices)
2. [Requirements](#requirements)
3. [Installation in Symcon](#installation-in-symcon)
4. [Setup](#setup)
5. [Variables](#variables)
6. [Good to know](#good-to-know)
7. [PHP commands](#php-commands)
8. [Troubleshooting](#troubleshooting)
9. [Internals](#internals)
10. [Changes](#changes)
11. [Origin](#origin)
12. [Disclaimer](#disclaimer)

---

## Supported devices

| Device | Shows | Control | State |
|---|---|---|---|
| LEDcontrol+e | channels, mode, moonlight, clouds | yes | tested on a real device (reading, light on/off, mode); switching moonlight and clouds **untested** |
| professionel 5e (350, 450, 600T, 700) | flow, pump speed, mode, service | yes | tested on a real device (450): reading, pump on/off; setting flow, speed and mode **untested** |
| LEDcontrol+, RGBcontrol+e, classicLEDcontrol+e | same as LEDcontrol+e | yes | **untested** |
| classicVARIO+e, compactON | power, mode, fault, service | yes | **untested** |
| thermocontrol+e | temperature, heating, alarm | yes | **untested** |
| climacontrol+ | temperature, heating, cooling, alarm | yes | **untested** |
| pHcontrol+e | pH value, CO2 valve, alarm | yes | **untested** |
| reeflexUV+e | lamp, pause, booster, service | yes | **untested** |
| autofeeder+ | fill level, weight | feeding, overfeeding protection, fasting day | **untested** |
| aquaAlert+e | conductivity, temperature, water pollution | no | **untested** |

"Untested" means: built from the [EHEIM API documentation](https://api.eheimdigital.com/) and the [eheimdigital](https://github.com/autinerd/eheimdigital) library, but not yet tried on a real device. Feedback is welcome as an issue, ideally with the debug output of the instance.

Other EHEIM devices (e.g. streamcontrol) are listed as "nicht unterstützt" (not supported) in the configurator.

## Requirements

- IP-Symcon 6.0 or later
- EHEIM Digital devices connected to your home network (network settings in the EHEIM web interface)
- The address of the **master**. This is the device whose address shows all devices in the EHEIM web interface, often also `eheimdigital.local`

Tip: give the master a fixed IP address in your router and use that one.

## Installation in Symcon

> **Important:** Back up your Symcon system before installing.

1. Open the console → **Core Instances → Modules → Add**
2. Enter the address: `https://github.com/reblade69/SymconEheimDigital`

Update: click "Update" next to the entry in **Modules**.

## Setup

1. **Add object → Instance → "EHEIM Digital Konfigurator"**. The required WebSocket Client is created automatically; if its window opens, leave it empty and click OK.
2. Enter the address of the master and apply.
3. Click **WebSocket Client öffnen** (open WebSocket Client). The address is already filled in there. Switch on **Active** and apply the changes.
4. Back in the configurator, click **Geräte suchen** (search devices). The list fills within a few seconds.
5. Select the devices and click **Create**.

Each device creates its variables on the first response. If the address of the master changes later, repeat steps 2 and 3. The module's user interface and variable names are in German.

| Device instance field | Meaning |
|---|---|
| MAC-Adresse, Gerätetyp | MAC address and device type, filled in by the configurator |
| Abfrage alle … Sekunden | polling interval, default 60, minimum 10 seconds |

## Variables

Every device also has **Online** (false after three polls in a row without a response).

**Light**

| Variable | Meaning |
|---|---|
| Licht | on/off. Off remembers the brightness, on restores it |
| Betriebsart | mode: manual or day cycle |
| Kanal 1–3 | brightness 0–100 %, with the colour in the name for known lamps |
| Mondlicht, Wolken | moonlight and cloud effects in the day cycle |

**Filter professionel 5e**

| Variable | Meaning |
|---|---|
| Filter | pump on/off |
| Betriebsart | mode: manual, constant flow, pulse, bio |
| Durchfluss | target flow in l/h |
| Drehzahl manuell / aktuell | manual / current pump speed in Hz |
| Bio: Durchfluss Tag / Nacht | flow by day / night in l/h |
| Aus: Restzeit, Fütterungspause: Restzeit | remaining off time / feeding pause in seconds |
| Wartung in | hours until the next service |

## Good to know

- **Setting the light or a channel switches to manual mode.** Use "Betriebsart" to return to the day cycle.
- **On the professionel 5e every setpoint switches to its mode:** flow → constant flow, pump speed → manual, bio values → bio.
- **Switching the filter off is only a pause.** The professionel 5e restarts by itself after 10 minutes (see the remaining off time), according to EHEIM so does the classicVARIO+e. Use a switchable socket for longer periods.
- The module asks again 2 seconds after switching (professionel 5e on/off: 15 seconds). If the device did not accept a value, the display jumps back.
- Schedules, pulse times, cloud details, acclimatisation and the feeding plan stay in the EHEIM web interface.
- Temperatures are expected in °C. Do not switch the devices to Fahrenheit.
- The WebSocket of EHEIM devices is not password protected. Do not expose the master to the internet.

## PHP commands

```php
EHEIM_RequestUpdate(int $InstanceID);  // poll the device now
EHEIMC_Search(int $InstanceID);        // search for devices in the configurator

RequestAction($VariableID, $Value);    // control, e.g. filter, channel 1, target temperature
```

Example, light off for the night and back to the day cycle in the morning:

```php
RequestAction($LightID, false);
RequestAction($ModeID, 1);
```

## Troubleshooting

- **The list stays empty:** Does `http://<address>` open the EHEIM web interface in a browser? Is the WebSocket Client active in Symcon?
- **Only one device in the list:** You probably entered the address of a client instead of the master.
- **No variables:** Open the debug window of the device instance and click "Jetzt abfragen". It shows sent commands and responses.
- **"Noch keine Daten vom Gerät empfangen":** The device has not answered since startup. Write commands need the last state so that no setting is lost.

## Internals

`EheimDigitalDevice` / `EheimDigitalConfigurator` → `WebSocket Client` → `ws://<master>/ws` → EHEIM mesh

Self-test without Symcon: `php tests/run.php`

## Changes

| Version | Change |
|---|---|
| 1.1.1 | Added the documentation link to `module.json`, no other change. |
| 1.1 | The configurator no longer changes the WebSocket Client itself. It provides the address, which you apply there. Existing setups keep running unchanged. |
| 1.0 | First version |

## Origin

This module was developed by Reblade together with **Claude** (AI assistant by Anthropic).
Concept, testing on a real system and release are Reblade's; large parts of the code and documentation
were written by Claude.

## Disclaimer

Use this module **at your own risk**. The software is provided "as is", **without warranty of any
kind**, express or implied, including but not limited to the warranties of merchantability, fitness
for a particular purpose and non-infringement.

To the extent permitted by law, the authors accept **no liability** for any damage arising from the
use of, or inability to use, this module – such as crashes, malfunctions or data loss in IP-Symcon,
disruptions of or damage to EHEIM devices, or harm to the aquarium, its animals and plants. Commands to
the devices (e.g. filter, heater, light, feeding) are sent without further confirmation; always monitor
automations that control life-supporting equipment. Please back up your Symcon installation before
installing.

This is not an official product of EHEIM GmbH & Co. KG, Symcon GmbH or Anthropic. All trademarks
belong to their respective owners.
