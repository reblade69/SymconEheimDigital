<?php

declare(strict_types=1);

/**
 * EHEIM Digital Konfigurator: verbindet Symcon mit dem EHEIM-Master und listet alle Geräte im EHEIM-Netz.
 *
 * Kette in Symcon: Konfigurator / Geräte -> WebSocket Client (ws://<Master>/ws)
 */
class EheimDigitalConfigurator extends IPSModule
{
    private const WS_CLIENT_GUID = '{D68FD31F-0E90-7019-F16C-1949BD3079EF}';
    private const TX_GUID = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';
    private const DEVICE_GUID = '{389D8FB6-ADF2-4A6E-ABE0-7903A4B369DB}';

    private const HOST_PATTERN = '/^[A-Za-z0-9.\-]+$/';

    private const TYPE_NAMES = [
        3  => 'LEDcontrol+',
        4  => 'professionel 5e',
        5  => 'thermocontrol+e',
        6  => 'autofeeder+',
        7  => 'climacontrol+',
        9  => 'pHcontrol+e',
        11 => 'reeflexUV+e',
        15 => 'LEDcontrol+e',
        16 => 'RGBcontrol+e',
        17 => 'classicLEDcontrol+e',
        18 => 'classicVARIO+e',
        19 => 'aquaAlert+e',
        20 => 'compactON',
    ];

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('Host', '');
        $this->RegisterAttributeString('Devices', '{}');
        // Eigener WebSocket Client: ConnectParent würde einen fremden, schon vorhandenen Client übernehmen
        $this->RequireParent(self::WS_CLIENT_GUID);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $host = trim($this->ReadPropertyString('Host'));
        if ($host === '') {
            $this->SetStatus(104);
            return;
        }
        if (!preg_match(self::HOST_PATTERN, $host)) {
            $this->SetStatus(201);
            return;
        }
        $this->SetStatus(102);
    }

    /** Symcon trägt die Adresse im WebSocket Client ein, der Benutzer übernimmt sie dort und schaltet ihn aktiv. */
    public function GetConfigurationForParent()
    {
        $host = trim($this->ReadPropertyString('Host'));
        return preg_match(self::HOST_PATTERN, $host) ? json_encode(['URL' => 'ws://' . $host . '/ws']) : '{}';
    }

    /** Fragt alle Geräte im EHEIM-Netz ab; die Antworten füllen die Liste. */
    public function Search(): bool
    {
        if (!$this->HasActiveParent()) {
            return false;
        }
        $this->send('GET_USRDTA', 'ALL');
        $this->send('GET_MESH_NETWORK', 'ALL');
        return true;
    }

    public function GetConfigurationForm()
    {
        $this->Search();
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $form['actions'][1]['objectID'] = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $form['actions'][3]['values'] = $this->listValues();
        return json_encode($form);
    }

    public function ReceiveData($JSONString)
    {
        $devices = json_decode($this->ReadAttributeString('Devices'), true);
        $before = $devices;
        foreach ($this->decode($JSONString) as $msg) {
            if (($msg['title'] ?? '') === 'MESH_NETWORK') {
                foreach ($msg['clientList'] ?? [] as $mac) {
                    if (!isset($devices[$mac])) {
                        $this->send('GET_USRDTA', (string) $mac);
                    }
                }
            }
            if (($msg['title'] ?? '') === 'USRDTA' && isset($msg['from'], $msg['version'])) {
                $devices[$msg['from']] = [
                    'name' => (string) ($msg['name'] ?? ''),
                    'type' => (int) $msg['version'],
                ];
            }
        }
        if ($devices !== $before) {
            $this->WriteAttributeString('Devices', json_encode($devices));
            $this->UpdateFormField('Devices', 'values', json_encode($this->listValues()));
        }
        return '';
    }

    private function listValues(): array
    {
        $parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $instances = [];
        foreach (IPS_GetInstanceListByModuleID(self::DEVICE_GUID) as $id) {
            if (IPS_GetInstance($id)['ConnectionID'] === $parent) {
                $instances[strtoupper(IPS_GetProperty($id, 'MAC'))] = $id;
            }
        }

        $values = [];
        foreach (json_decode($this->ReadAttributeString('Devices'), true) as $mac => $device) {
            $row = [
                'Name'       => $device['name'],
                'MAC'        => $mac,
                'Type'       => self::TYPE_NAMES[$device['type']] ?? 'nicht unterstützt (Typ ' . $device['type'] . ')',
                'instanceID' => $instances[strtoupper($mac)] ?? 0,
            ];
            if (isset(self::TYPE_NAMES[$device['type']])) {
                $row['create'] = [
                    'moduleID'      => self::DEVICE_GUID,
                    'name'          => $device['name'],
                    'configuration' => ['MAC' => $mac, 'DeviceType' => $device['type']],
                ];
            }
            $values[] = $row;
            unset($instances[strtoupper($mac)]);
        }
        foreach ($instances as $mac => $id) {
            $values[] = ['Name' => IPS_GetName($id), 'MAC' => $mac, 'Type' => 'nicht gefunden', 'instanceID' => $id];
        }
        return $values;
    }

    private function send(string $title, string $to): void
    {
        $this->SendDataToParent(json_encode([
            'DataID' => self::TX_GUID,
            'Buffer' => json_encode(['title' => $title, 'to' => $to, 'from' => 'USER']),
        ]));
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
}
