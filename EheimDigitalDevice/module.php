<?php

declare(strict_types=1);

/**
 * Ein Gerät aus dem EHEIM-Digital-Netz (Filter, Licht, Heizer, Kühler, pH, UV, Futterautomat, Leitwert).
 *
 * Kommunikation: JSON über den WebSocket des EHEIM-Masters, Zielgerät im Feld "to" (MAC-Adresse).
 * Kette in Symcon: EheimDigitalDevice -> WebSocket Client (ws://<Master>/ws)
 */
class EheimDigitalDevice extends IPSModule
{
    private const TX_GUID = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';

    private const LIGHT = [3, 15, 16, 17];
    private const FILTER_5E = 4;
    private const FEEDER = 6;

    // Durchfluss in l/h je Stufe 0-14, nach Hardware-Version (74 = 350, 76 = 450, 78 = 600T/700)
    private const FLOW = [
        74 => [400, 440, 480, 515, 550, 585, 620, 650, 680, 710, 740, 770, 800, 830, 860],
        76 => [400, 460, 515, 565, 610, 650, 690, 730, 770, 805, 840, 875, 910, 945, 980],
        78 => [400, 470, 540, 600, 650, 700, 745, 785, 825, 865, 905, 945, 985, 1025, 1065],
    ];

    // Kanalfarben laut EHEIM-API-Dokumentation
    private const CHANNELS = [
        'FRESH_PLANTS' => ['Weiß', 'Pflanzen-Gold', 'Royalblau'],
        'FRESH_DAYLIGHT' => ['Weiß', '', ''],
        'MARINE_ACTINIC' => ['', '', 'Royalblau'],
        'MARINE_HYBRID' => ['Weiß', '', 'Royalblau'],
        'RGB_AMBIENT' => ['Rot', 'Grün', 'Royalblau'],
        'RGB_LIGHT' => ['Rot', 'Grün', 'Royalblau'],
    ];

    /**
     * Gerätetyp => get: Abfrage, data: Antwort, set: Schreibbefehl,
     * keep: Felder, die der Schreibbefehl immer vollständig enthalten muss,
     * vars: Ident => [Feld, Name, Variablentyp (0 bool, 1 int, 2 float), Profil, Teiler, schaltbar]
     */
    private const TYPES = [
        4 => [
            'get'  => 'GET_FILTER_DATA',
            'data' => 'FILTER_DATA',
            'vars' => [
                'Active'      => ['filterActive', 'Filter', 0, '~Switch', 1, true],
                'Mode'        => ['pumpMode', 'Betriebsart', 1, 'EHEIM.FilterMode5e', 1, true],
                'Flow'        => ['sollStep', 'Durchfluss', 1, 'EHEIM.Flow', 1, true],
                'ManualSpeed' => ['freqSoll', 'Drehzahl manuell', 2, 'EHEIM.Hertz', 100, true],
                'DayFlow'     => ['nm_dfs_soll_day', 'Bio: Durchfluss Tag', 1, 'EHEIM.Flow', 1, true],
                'NightFlow'   => ['nm_dfs_soll_night', 'Bio: Durchfluss Nacht', 1, 'EHEIM.Flow', 1, true],
                'Speed'       => ['freq', 'Drehzahl aktuell', 2, 'EHEIM.Hertz', 100, false],
                'OffTime'     => ['turnOffTime', 'Aus: Restzeit', 1, 'EHEIM.Seconds', 1, false],
                'FeedPause'   => ['turnTimeFeeding', 'Fütterungspause: Restzeit', 1, 'EHEIM.Seconds', 1, false],
                'Service'     => ['serviceHour', 'Wartung in', 1, 'EHEIM.Hours', 1, false],
            ],
        ],
        5 => [
            'get'  => 'GET_EHEATER_DATA',
            'data' => 'HEATER_DATA',
            'set'  => 'SET_EHEATER_PARAM',
            'keep' => ['mUnit', 'sollTemp', 'active', 'hystLow', 'hystHigh', 'offset', 'mode', 'sync', 'partnerName', 'dayStartT', 'nightStartT', 'nReduce'],
            'vars' => [
                'Active'      => ['active', 'Heizer', 0, '~Switch', 1, true],
                'Temperature' => ['isTemp', 'Wassertemperatur', 2, '~Temperature', 10, false],
                'Target'      => ['sollTemp', 'Solltemperatur', 2, 'EHEIM.HeaterTarget', 10, true],
                'Mode'        => ['mode', 'Betriebsart', 1, 'EHEIM.HeaterMode', 1, true],
                'Heating'     => ['isHeating', 'Heizt', 0, '~Switch', 1, false],
                'Alert'       => ['alertState', 'Alarm', 1, 'EHEIM.TempAlert', 1, false],
            ],
        ],
        6 => [
            'get'  => 'GET_FEEDER_DATA',
            'data' => 'FEEDER_DATA',
            'set'  => 'SET_FEEDER_DATA',
            'keep' => ['configuration', 'overfeeding', 'sync', 'partnerName', 'sollRegulation', 'feedingBreak', 'breakDay'],
            'vars' => [
                'Level'        => ['level.0', 'Füllstand', 1, '~Intensity.100', 1, false],
                'LevelState'   => ['level.1', 'Füllstand Ampel', 1, 'EHEIM.DrumState', 1, false],
                'Weight'       => ['weight', 'Futtergewicht', 2, 'EHEIM.Gram', 1, false],
                'Spinning'     => ['isSpinning', 'Trommel dreht', 0, '~Switch', 1, false],
                'Overfeeding'  => ['overfeeding', 'Überfütterungsschutz', 0, '~Switch', 1, true],
                'FeedingBreak' => ['feedingBreak', 'Zufälliger Fastentag', 0, '~Switch', 1, true],
                'BreakDay'     => ['breakDay', 'Heute Fastentag', 0, '~Switch', 1, false],
            ],
        ],
        7 => [
            'get'  => 'GET_CHILLER_DATA',
            'data' => 'CHILLER_DATA',
            'set'  => 'SET_CHILLER_PARAM',
            'keep' => ['mUnit', 'sollTemp', 'active', 'hyst', 'offset', 'mode', 'sync', 'partnerName', 'dayStartT', 'nightStartT', 'nReduce'],
            'vars' => [
                'Active'      => ['active', 'Klimagerät', 0, '~Switch', 1, true],
                'Temperature' => ['isTemp', 'Wassertemperatur', 2, '~Temperature', 10, false],
                'Target'      => ['sollTemp', 'Solltemperatur', 2, 'EHEIM.ClimateTarget', 10, true],
                'Mode'        => ['mode', 'Betriebsart', 1, 'EHEIM.ClimateMode', 1, true],
                'Heating'     => ['isHeating', 'Heizt', 0, '~Switch', 1, false],
                'Cooling'     => ['isCooling', 'Kühlt', 0, '~Switch', 1, false],
                'Alert'       => ['alertState', 'Alarm', 1, 'EHEIM.TempAlert', 1, false],
            ],
        ],
        9 => [
            'get'  => 'GET_PH_DATA',
            'data' => 'PH_DATA',
            'set'  => 'SET_PH_PARAM',
            'keep' => ['sollPH', 'active', 'hystLow', 'hystHigh', 'offset', 'acclimatization', 'mode', 'expert', 'kH', 'schedule', 'sync', 'partnerName', 'nightStartT', 'dayStartT', 'nReduce'],
            'vars' => [
                'Active'  => ['active', 'pH-Regelung', 0, '~Switch', 1, true],
                'PH'      => ['isPH', 'pH-Wert', 2, 'EHEIM.pH', 10, false],
                'Target'  => ['sollPH', 'pH-Sollwert', 2, 'EHEIM.pHTarget', 10, true],
                'Mode'    => ['mode', 'Betriebsart', 1, 'EHEIM.DayMode', 1, true],
                'Valve'   => ['valveIsActive', 'CO2-Ventil', 0, '~Switch', 1, false],
                'KH'      => ['kH', 'Karbonathärte', 1, 'EHEIM.dKH', 1, false],
                'Alert'   => ['alertState', 'Alarm', 1, 'EHEIM.pHAlert', 1, false],
                'Service' => ['serviceTime', 'Kalibrierung in', 1, 'EHEIM.Days', 1, false],
            ],
        ],
        11 => [
            'get'  => 'GET_REEFLEX_UVC_DATA',
            'data' => 'REEFLEX_DATA',
            'set'  => 'SET_REEFLEX_UVC_PARAM',
            'keep' => ['startTime', 'dailyBurnTime', 'isActive', 'swOnDay', 'swOnNight', 'pause', 'booster', 'expert', 'mode', 'pauseTime', 'boosterTime', 'remainingPauseTime', 'remainingBoosterTime', 'isUVCConnected', 'timeUntilNextService', 'sync', 'partnerName'],
            'vars' => [
                'Active'    => ['isActive', 'UV-Klärer', 0, '~Switch', 1, true],
                'Lighting'  => ['isLighting', 'Lampe leuchtet', 0, '~Switch', 1, false],
                'Mode'      => ['mode', 'Betriebsart', 1, 'EHEIM.UVMode', 1, true],
                'Pause'     => ['pause', 'Pause', 0, '~Switch', 1, true],
                'PauseRest' => ['remainingPauseTime', 'Pause: Restzeit', 1, 'EHEIM.Minutes', 1, false],
                'Boost'     => ['booster', 'Booster', 0, '~Switch', 1, true],
                'BoostRest' => ['remainingBoosterTime', 'Booster: Restzeit', 1, 'EHEIM.Minutes', 1, false],
                'Lamp'      => ['isUVCConnected', 'Lampe erkannt', 0, '~Switch', 1, false],
                'Service'   => ['timeUntilNextService', 'Wartung in', 1, 'EHEIM.Hours', 1, false],
            ],
        ],
        18 => [
            'get'  => 'GET_CLASSIC_VARIO_DATA',
            'data' => 'CLASSIC_VARIO_DATA',
            'set'  => 'SET_CLASSIC_VARIO_PARAM',
        ] + self::VARIO,
        20 => [
            'get'  => 'GET_COMPACT_ON_DATA',
            'data' => 'COMPACT_ON_DATA',
            'set'  => 'SET_COMPACT_ON_PARAM',
        ] + self::VARIO,
        19 => [
            'get'  => 'GET_CONDUCTANCE_DATA',
            'data' => 'CONDUCTANCE_DATA',
            'vars' => [
                'Temperature'  => ['isTemperature', 'Wassertemperatur', 2, '~Temperature', 10, false],
                'Conductance'  => ['isConductance', 'Leitwert', 1, 'EHEIM.Conductance', 1, false],
                'Pollution'    => ['waterPollutionLevel', 'Wasserbelastung', 1, '~Intensity.100', 1, false],
                'WaterChange'  => ['serviceTimeWaterChange', 'Wasserwechsel in', 1, 'EHEIM.Days', 1, false],
                'SensorClean'  => ['serviceTimeSensor', 'Sensorreinigung in', 1, 'EHEIM.Days', 1, false],
                'Alert'        => ['alertState', 'Alarm', 0, '~Alert', 1, false],
            ],
        ],
    ];

    private const VARIO = [
        'keep' => ['filterActive', 'rel_manual_motor_speed', 'rel_motor_speed_day', 'rel_motor_speed_night', 'startTime_day', 'startTime_night', 'pulse_motorSpeed_High', 'pulse_motorSpeed_Low', 'pulse_Time_High', 'pulse_Time_Low', 'pumpMode'],
        'vars' => [
            'Active'      => ['filterActive', 'Filter', 0, '~Switch', 1, true],
            'Mode'        => ['pumpMode', 'Betriebsart', 1, 'EHEIM.FilterMode', 1, true],
            'ManualSpeed' => ['rel_manual_motor_speed', 'Leistung manuell', 1, '~Intensity.100', 1, true],
            'DaySpeed'    => ['rel_motor_speed_day', 'Bio: Leistung Tag', 1, '~Intensity.100', 1, true],
            'NightSpeed'  => ['rel_motor_speed_night', 'Bio: Leistung Nacht', 1, '~Intensity.100', 1, true],
            'Speed'       => ['rel_speed', 'Leistung aktuell', 1, '~Intensity.100', 1, false],
            'OffTime'     => ['turnOffTime', 'Aus: Restzeit', 1, 'EHEIM.Seconds', 1, false],
            'FeedPause'   => ['turnTimeFeeding', 'Fütterungspause: Restzeit', 1, 'EHEIM.Seconds', 1, false],
            'Error'       => ['errorCode', 'Störung', 1, 'EHEIM.FilterError', 1, false],
            'Service'     => ['serviceHour', 'Wartung in', 1, 'EHEIM.Hours', 1, false],
        ],
    ];

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('MAC', '');
        $this->RegisterPropertyInteger('DeviceType', 0);
        $this->RegisterPropertyInteger('Interval', 60);
        $this->RegisterAttributeString('LastLevels', '[]');
        $this->RegisterTimer('Update', 0, 'EHEIM_RequestUpdate($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $mac = $this->mac();
        if (!preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac) || $this->type() === 0) {
            $this->SetReceiveDataFilter('.*NOTHING_TO_RECEIVE.*');
            $this->SetTimerInterval('Update', 0);
            $this->SetStatus(104);
            return;
        }

        $this->registerProfiles();
        $this->RegisterVariableBoolean('Online', 'Online', '~Alert.Reversed', 0);
        if ($this->type() === self::FEEDER) {
            $this->RegisterVariableInteger('Feed', 'Füttern', 'EHEIM.Feed', 1);
            $this->EnableAction('Feed');
        }

        $this->SetReceiveDataFilter('.*' . $mac . '.*');
        // Erst kurz danach abfragen: beim Anlegen ist der WebSocket Client noch nicht verbunden
        $this->SetTimerInterval('Update', 2000);
        $this->SetStatus(102);
    }

    /** Fragt den aktuellen Zustand ab. Dreimal ohne Antwort = offline. */
    public function RequestUpdate(): void
    {
        $this->SetTimerInterval('Update', $this->interval());

        $missed = (int) $this->GetBuffer('Missed') + 1;
        $this->SetBuffer('Missed', (string) $missed);
        if ($missed > 3) {
            $this->setIfChanged('Online', false);
        }
        if (!$this->HasActiveParent()) {
            return;
        }
        if ($this->isLight()) {
            foreach (['GET_USRDTA', 'REQ_CCV', 'GET_CLOCK', 'GET_MOON', 'GET_CLOUD'] as $title) {
                $this->send($title);
            }
        } else {
            $this->send(self::TYPES[$this->type()]['get']);
        }
    }

    public function RequestAction($Ident, $Value)
    {
        if (!$this->HasActiveParent()) {
            throw new Exception('Keine Verbindung zum EHEIM-Master');
        }
        $this->checkValue($Ident, $Value);

        if ($Ident === 'Feed') {
            $this->send('SET_MANUAL_FEED');
        } elseif ($this->isLight()) {
            $this->lightAction($Ident, $Value);
        } else {
            $var = self::TYPES[$this->type()]['vars'][$Ident] ?? null;
            if ($var === null || !$var[5]) {
                throw new Exception('Unbekannte Aktion: ' . $Ident);
            }
            $raw = (int) round($Value * $var[4]);
            if ($this->type() === self::FILTER_5E) {
                $this->filter5eAction($Ident, $raw);
            } else {
                $def = self::TYPES[$this->type()];
                $this->send($def['set'], [$var[0] => $raw] + array_intersect_key($this->last($def['data']), array_flip($def['keep'])));
            }
        }

        $this->SetValue($Ident, $Value);
        // Kurz danach nachfragen: die Anzeige soll zeigen, was das Gerät wirklich übernommen hat.
        // Der professionel 5e meldet filterActive erst einige Sekunden nach dem Schalten richtig.
        $this->SetTimerInterval('Update', $Ident === 'Active' && $this->type() === self::FILTER_5E ? 15000 : 2000);
    }

    public function ReceiveData($JSONString)
    {
        foreach ($this->decode($JSONString) as $msg) {
            if (strtoupper((string) ($msg['from'] ?? '')) !== $this->mac()) {
                continue;
            }
            $title = (string) ($msg['title'] ?? '');
            $this->SendDebug($title, json_encode($msg, JSON_UNESCAPED_UNICODE), 0);
            $this->SetBuffer('Missed', '0');
            $this->setIfChanged('Online', true);

            if ($this->isLight()) {
                $this->processLight($title, $msg);
            } elseif ($title === self::TYPES[$this->type()]['data']) {
                $this->SetBuffer($title, json_encode($msg));
                $this->processData($msg);
            }
        }
        return '';
    }

    // ------------------------------------------------------------------
    // Filter professionel 5e: je Betriebsart ein eigener Befehl
    // ------------------------------------------------------------------

    private function filter5eAction(string $ident, int $raw): void
    {
        $d = $this->last('FILTER_DATA');
        if ($ident === 'Active') {
            $this->send('SET_FILTER_PUMP', ['active' => $raw]);
            return;
        }
        // Eine Vorgabe schaltet wie in der EHEIM-Oberfläche in die passende Betriebsart
        $mode = $ident === 'Mode' ? $raw : ['Flow' => 1, 'ManualSpeed' => 16, 'DayFlow' => 4, 'NightFlow' => 4][$ident];
        switch ($mode) {
            case 16:
                $frequency = $ident === 'ManualSpeed' ? $raw : $d['freqSoll'];
                $this->send('START_FILTER_NORMAL_MODE_WITHOUT_COMP', [
                    'frequency' => max($d['minFreq'], min($d['maxFreqRglOff'], $frequency)),
                ]);
                break;
            case 1:
                $this->send('START_FILTER_NORMAL_MODE_WITH_COMP', ['flow_rate' => $ident === 'Flow' ? $raw : $d['sollStep']]);
                break;
            case 8:
                $this->send('START_FILTER_PULSE_MODE', [
                    'time_high'     => $d['pm_time_high'],
                    'time_low'      => $d['pm_time_low'],
                    'dfs_soll_high' => $d['pm_dfs_soll_high'],
                    'dfs_soll_low'  => $d['pm_dfs_soll_low'],
                ]);
                break;
            case 4:
                $this->send('START_NOCTURNAL_MODE', [
                    'dfs_soll_day'          => $ident === 'DayFlow' ? $raw : $d['nm_dfs_soll_day'],
                    'dfs_soll_night'        => $ident === 'NightFlow' ? $raw : $d['nm_dfs_soll_night'],
                    'end_time_night_mode'   => $d['end_time_night_mode'],
                    'start_time_night_mode' => $d['start_time_night_mode'],
                    'sync'                  => $d['sync'],
                    'partnerName'           => $d['partnerName'],
                ]);
                break;
        }
    }

    private function processData(array $msg): void
    {
        $pos = 10;
        foreach (self::TYPES[$this->type()]['vars'] as $ident => [$key, $name, $type, $profile, $divisor, $writable]) {
            $pos++;
            $value = $msg;
            foreach (explode('.', $key) as $part) {
                $value = $value[$part] ?? null;
            }
            if (!is_numeric($value) && !is_bool($value)) {
                continue;
            }
            if ($this->type() === self::FILTER_5E && $ident === 'Mode') {
                $value &= 255;
            }
            if ($profile === 'EHEIM.Flow' && isset(self::FLOW[$msg['version'] ?? 0])) {
                $profile .= '.' . $msg['version'];
            }
            $this->ensureVar($ident, $name, $type, $profile, $pos, $writable);
            $this->setIfChanged($ident, [(bool) $value, (int) $value, round($value / $divisor, 2)][$type]);
        }
    }

    // ------------------------------------------------------------------
    // Licht
    // ------------------------------------------------------------------

    private function lightAction(string $ident, $value): void
    {
        if ($ident === 'Mode') {
            $this->send($value ? 'DAYCL_MODE' : 'MAN_MODE');
            return;
        }
        if ($ident === 'Moon' || $ident === 'Cloud') {
            $title = strtoupper($ident);
            $this->send($title, [$ident === 'Moon' ? 'moonlightActive' : 'cloudActive' => (int) $value] + $this->last($title));
            return;
        }

        $levels = $this->last('CCV')['currentValues'];
        if ($ident === 'Light') {
            if (!$value) {
                if (array_sum($levels) > 0) {
                    $this->WriteAttributeString('LastLevels', json_encode($levels));
                }
                $levels = array_fill(0, count($levels), 0);
            } elseif (array_sum($levels) === 0) {
                $levels = json_decode($this->ReadAttributeString('LastLevels'), true) ?: array_fill(0, count($levels), 50);
            }
        } else {
            $levels[(int) substr($ident, strlen('Channel')) - 1] = (int) $value;
        }
        $this->send('MAN_MODE');
        $this->send('CCV-SL', ['currentValues' => $levels]);
        $this->SetBuffer('CCV', json_encode(['currentValues' => $levels]));
        $this->setIfChanged('Mode', 0);
    }

    private function processLight(string $title, array $msg): void
    {
        switch ($title) {
            case 'USRDTA':
                $this->SetBuffer('Tank', json_encode(json_decode((string) ($msg['tankconfig'] ?? ''), true) ?? []));
                // no break: USRDTA enthält ebenfalls die Betriebsart
            case 'CLOCK':
                if (isset($msg['mode'])) {
                    $this->ensureVar('Mode', 'Betriebsart', 1, 'EHEIM.DayMode', 12, true);
                    $this->setIfChanged('Mode', (int) ($msg['mode'] === 'DAYCL_MODE'));
                }
                break;
            case 'CCV':
                $tank = json_decode($this->GetBuffer('Tank'), true);
                // Ohne Lampenangabe sind die Kanalnamen noch unbekannt, die nächste Abfrage bringt sie
                if (!is_array($tank) || !is_array($msg['currentValues'] ?? null)) {
                    break;
                }
                $this->SetBuffer('CCV', json_encode($msg));
                $this->ensureVar('Light', 'Licht', 0, '~Switch', 11, true);
                $this->setIfChanged('Light', array_sum($msg['currentValues']) > 0);
                foreach ($msg['currentValues'] as $i => $level) {
                    $color = $this->channelName($tank, $i);
                    if ($color === null) {
                        continue;
                    }
                    $n = $i + 1;
                    $this->ensureVar('Channel' . $n, rtrim("Kanal $n $color"), 1, '~Intensity.100', 20 + $n, true);
                    $this->setIfChanged('Channel' . $n, (int) $level);
                }
                break;
            case 'MOON':
            case 'CLOUD':
                $this->SetBuffer($title, json_encode($msg));
                $moon = $title === 'MOON';
                $ident = $moon ? 'Moon' : 'Cloud';
                $this->ensureVar($ident, $moon ? 'Mondlicht' : 'Wolken', 0, '~Switch', $moon ? 40 : 41, true);
                $this->setIfChanged($ident, (bool) ($msg[$moon ? 'moonlightActive' : 'cloudActive'] ?? false));
                break;
        }
    }

    /** Farbe des Kanals, '' wenn unbekannt, null wenn an dem Kanal keine Lampe hängt. */
    private function channelName(array $tank, int $i): ?string
    {
        if (is_array($tank[$i] ?? null)) {
            // classicLEDcontrol+e: je Kanal eine Liste der Lampen
            return $tank[$i] === [] ? null : '';
        }
        $colors = self::CHANNELS[$tank[0] ?? ''] ?? null;
        if ($colors === null) {
            return '';
        }
        return ($colors[$i] ?? '') === '' ? null : '(' . $colors[$i] . ')';
    }

    // ------------------------------------------------------------------
    // Hilfsfunktionen
    // ------------------------------------------------------------------

    private function mac(): string
    {
        return strtoupper(trim($this->ReadPropertyString('MAC')));
    }

    private function type(): int
    {
        return $this->ReadPropertyInteger('DeviceType');
    }

    private function interval(): int
    {
        return max(10, $this->ReadPropertyInteger('Interval')) * 1000;
    }

    private function isLight(): bool
    {
        return in_array($this->type(), self::LIGHT, true);
    }

    /** Letztes Datenpaket; ohne dieses wären Schreibbefehle unvollständig. */
    private function last(string $title): array
    {
        $data = json_decode($this->GetBuffer($title), true);
        if (!is_array($data)) {
            throw new Exception('Noch keine Daten vom Gerät empfangen');
        }
        return $data;
    }

    private function send(string $title, array $data = []): void
    {
        $json = json_encode(['title' => $title, 'to' => $this->mac(), 'from' => 'USER'] + $data);
        $this->SendDebug('Senden', $json, 0);
        $this->SendDataToParent(json_encode(['DataID' => self::TX_GUID, 'Buffer' => $json]));
    }

    private function decode(string $JSONString): array
    {
        $buffer = (string) (json_decode($JSONString, true)['Buffer'] ?? '');
        // Symcon reicht den Text als UTF-8-kodierte Latin-1-Bytes weiter
        $data = json_decode(mb_convert_encoding($buffer, 'ISO-8859-1', 'UTF-8'), true) ?? json_decode($buffer, true);
        if (!is_array($data)) {
            return [];
        }
        return array_filter(isset($data['title']) ? [$data] : $data, 'is_array');
    }

    /** Lässt nur Werte durch, die das Profil der Variable kennt. */
    private function checkValue(string $ident, $value): void
    {
        $id = @$this->GetIDForIdent($ident);
        if (!$id) {
            throw new Exception('Unbekannte Aktion: ' . $ident);
        }
        if (is_bool($value)) {
            return;
        }
        $profile = IPS_GetVariableProfile(IPS_GetVariable($id)['VariableProfile']);
        if ($profile['Associations']) {
            $ok = in_array((float) $value, array_map('floatval', array_column($profile['Associations'], 'Value')), true);
        } else {
            $ok = $profile['MaxValue'] <= $profile['MinValue'] || ($value >= $profile['MinValue'] && $value <= $profile['MaxValue']);
        }
        if (!$ok) {
            throw new Exception('Wert ' . $value . ' ist für "' . $ident . '" nicht erlaubt');
        }
    }

    private function setIfChanged(string $ident, $value): void
    {
        $id = @$this->GetIDForIdent($ident);
        if ($id && GetValue($id) !== $value) {
            $this->SetValue($ident, $value);
        }
    }

    private function ensureVar(string $ident, string $name, int $type, string $profile, int $pos, bool $writable): void
    {
        if (@$this->GetIDForIdent($ident)) {
            return;
        }
        $this->MaintainVariable($ident, $name, $type, $profile, $pos, true);
        if ($writable) {
            $this->EnableAction($ident);
        }
    }

    private function registerProfiles(): void
    {
        $lists = [
            'FilterMode5e' => [16 => 'Manuell', 1 => 'Konstanter Durchfluss', 8 => 'Puls', 4 => 'Bio'],
            'FilterMode'   => [16 => 'Manuell', 8 => 'Puls', 4 => 'Bio'],
            'FilterError'  => [0 => 'Keine', 1 => 'Rotor blockiert', 2 => 'Luft im Filter'],
            'HeaterMode'   => [0 => 'Manuell', 1 => 'Smart', 2 => 'Bio'],
            'ClimateMode'  => [0 => 'Manuell', 1 => 'Bio'],
            'DayMode'      => [0 => 'Manuell', 1 => 'Tagesverlauf'],
            'UVMode'       => [0 => 'Dauerbetrieb', 1 => 'Tagesverlauf'],
            'TempAlert'    => [0 => 'Kein Alarm', 1 => 'Temperatur zu hoch', 2 => 'Temperatur zu niedrig'],
            'pHAlert'      => [0 => 'Kein Alarm', 1 => 'pH zu hoch', 2 => 'pH zu niedrig', 3 => 'Elektrode fehlt'],
            'DrumState'    => [0 => 'Grün', 1 => 'Gelb', 2 => 'Rot', 5 => 'Misst'],
            'Feed'         => [1 => 'Jetzt füttern'],
        ];
        foreach (self::FLOW as $version => $steps) {
            foreach ($steps as $step => $flow) {
                $lists['Flow.' . $version][$step] = $flow . ' l/h';
            }
        }
        foreach ($lists as $name => $entries) {
            if ($this->newProfile($name, 1)) {
                foreach ($entries as $value => $caption) {
                    IPS_SetVariableProfileAssociation('EHEIM.' . $name, $value, $caption, '', -1);
                }
            }
        }

        // Name => [Variablentyp, Einheit, Nachkommastellen, Minimum, Maximum, Schrittweite]
        foreach ([
            'Flow'          => [1, '', 0, 0, 14, 1],
            'Hertz'         => [2, ' Hz', 1, 35, 80, 0.5],
            'HeaterTarget'  => [2, ' °C', 1, 18, 32, 0.5],
            'ClimateTarget' => [2, ' °C', 1, 12, 32, 0.5],
            'pH'            => [2, '', 1, 0, 14, 0.1],
            'pHTarget'      => [2, '', 1, 6, 9, 0.1],
            'Gram'          => [2, ' g', 1, 0, 0, 0],
            'dKH'           => [1, ' °dH', 0, 0, 0, 0],
            'Conductance'   => [1, ' µS/cm', 0, 0, 0, 0],
            'Seconds'       => [1, ' s', 0, 0, 0, 0],
            'Minutes'       => [1, ' min', 0, 0, 0, 0],
            'Hours'         => [1, ' h', 0, 0, 0, 0],
            'Days'          => [1, ' Tagen', 0, 0, 0, 0],
        ] as $name => [$type, $suffix, $digits, $min, $max, $step]) {
            if ($this->newProfile($name, $type)) {
                IPS_SetVariableProfileText('EHEIM.' . $name, '', $suffix);
                IPS_SetVariableProfileValues('EHEIM.' . $name, $min, $max, $step);
                if ($type === 2) {
                    IPS_SetVariableProfileDigits('EHEIM.' . $name, $digits);
                }
            }
        }
    }

    private function newProfile(string $name, int $type): bool
    {
        if (IPS_VariableProfileExists('EHEIM.' . $name)) {
            return false;
        }
        IPS_CreateVariableProfile('EHEIM.' . $name, $type);
        return true;
    }
}
