<?php

declare(strict_types=1);

// Selbsttest ohne Symcon: php tests/run.php
// Licht- und Filterpakete stammen von echten Geräten (MAC-Adressen ersetzt), die übrigen sind nach EHEIM-Doku gebaut.
error_reporting(E_ALL);
set_error_handler(static function (int $n, string $t, string $f, int $l): bool {
    if (!(error_reporting() & $n)) {
        return false;
    }
    throw new ErrorException($t, 0, $n, $f, $l);
});

$profiles = [];
$values = [];
$parentProps = ['URL' => '', 'Active' => false];

class IPSModule
{
    public int $InstanceID = 1;
    public array $props = [], $attrs = [], $buffers = [], $vars = [], $actions = [], $sent = [], $timers = [], $fields = [];
    public int $status = 0;
    public bool $active = true;
    public function Create() {}
    public function ApplyChanges() {}
    protected function RegisterPropertyString($n, $d) { $this->props += [$n => $d]; }
    protected function RegisterPropertyInteger($n, $d) { $this->props += [$n => $d]; }
    protected function ReadPropertyString($n) { return $this->props[$n]; }
    protected function ReadPropertyInteger($n) { return $this->props[$n]; }
    protected function RegisterAttributeString($n, $d) { $this->attrs += [$n => $d]; }
    protected function ReadAttributeString($n) { return $this->attrs[$n]; }
    protected function WriteAttributeString($n, $v) { $this->attrs[$n] = $v; }
    protected function SetBuffer($n, $v) { $this->buffers[$n] = $v; }
    protected function GetBuffer($n) { return $this->buffers[$n] ?? ''; }
    protected function RegisterTimer($n, $i, $s) { $this->timers[$n] = $i; }
    protected function SetTimerInterval($n, $i) { $this->timers[$n] = $i; }
    protected function RequireParent($g) {}
    protected function HasActiveParent() { return $this->active; }
    protected function SetStatus($s) { $this->status = $s; }
    protected function SetReceiveDataFilter($f) {}
    protected function SendDebug($a, $b, $c) {}
    protected function UpdateFormField($a, $b, $c) { $this->fields[$a] = json_decode($c, true); }
    protected function SendDataToParent($j) { $this->sent[] = json_decode(json_decode($j, true)['Buffer'], true); }
    protected function MaintainVariable($ident, $name, $type, $profile, $pos, $keep) {
        global $profiles;
        if ($profile[0] !== '~' && !isset($profiles[$profile])) {
            throw new Exception("Profil $profile fehlt");
        }
        $this->vars[$ident] = count($this->vars) + 100;
        $GLOBALS['values'][$this->vars[$ident]] = [[false, 0, 0.0][$type], $profile, $name];
    }
    protected function RegisterVariableBoolean($i, $n, $p, $o) { $this->MaintainVariable($i, $n, 0, $p, $o, true); }
    protected function RegisterVariableInteger($i, $n, $p, $o) { $this->MaintainVariable($i, $n, 1, $p, $o, true); }
    protected function EnableAction($i) { $this->actions[$i] = true; }
    protected function GetIDForIdent($i) { return $this->vars[$i] ?? false; }
    protected function SetValue($i, $v) { $GLOBALS['values'][$this->vars[$i]][0] = $v; }
}
function GetValue($id) { return $GLOBALS['values'][$id][0]; }
function IPS_GetVariable($id) { return ['VariableProfile' => $GLOBALS['values'][$id][1]]; }
function IPS_VariableProfileExists($n) { return isset($GLOBALS['profiles'][$n]); }
function IPS_CreateVariableProfile($n, $t) { $GLOBALS['profiles'][$n] = ['Associations' => [], 'MinValue' => 0, 'MaxValue' => 0]; }
function IPS_SetVariableProfileAssociation($n, $v, $c, $i, $f) { $GLOBALS['profiles'][$n]['Associations'][] = ['Value' => $v]; }
function IPS_SetVariableProfileText($n, $p, $s) {}
function IPS_SetVariableProfileDigits($n, $d) {}
function IPS_SetVariableProfileValues($n, $min, $max, $s) { $GLOBALS['profiles'][$n]['MinValue'] = $min; $GLOBALS['profiles'][$n]['MaxValue'] = $max; }
function IPS_GetVariableProfile($n) { return $GLOBALS['profiles'][$n] ?? ['Associations' => [], 'MinValue' => 0, 'MaxValue' => 100]; }
function IPS_GetInstance($id) { return ['ConnectionID' => 5]; }
function IPS_GetProperty($id, $n) { return $id === 5 ? $GLOBALS['parentProps'][$n] : 'AA:BB:CC:00:00:01'; }
function IPS_SetProperty($id, $n, $v) { $GLOBALS['parentProps'][$n] = $v; }
function IPS_ApplyChanges($id) {}
function IPS_GetInstanceListByModuleID($g) { return [77]; }
function IPS_GetName($id) { return 'X'; }

require __DIR__ . '/../EheimDigitalDevice/module.php';
require __DIR__ . '/../EheimDigitalConfigurator/module.php';

$fails = 0;
$total = 0;
function check(bool $ok, string $name): void
{
    global $fails, $total;
    $total++;
    if (!$ok) {
        $fails++;
        echo "FEHLER: $name\n";
    }
}
function device(int $type, string $mac = 'AA:BB:CC:00:00:01'): EheimDigitalDevice
{
    $d = new EheimDigitalDevice();
    $d->Create();
    $d->props = ['MAC' => $mac, 'DeviceType' => $type, 'Interval' => 60];
    $d->ApplyChanges();
    check($d->timers['Update'] === 2000, 'erste Abfrage kurz nach dem Anlegen');
    $d->RequestUpdate();
    return $d;
}
function receive(IPSModule $d, array $msg): void
{
    // wie Symcon: jedes UTF-8-Byte einzeln als Latin-1-Zeichen verpackt
    $text = mb_convert_encoding(json_encode($msg, JSON_UNESCAPED_UNICODE), 'UTF-8', 'ISO-8859-1');
    $d->ReceiveData(json_encode(['Buffer' => $text]));
}
function val(IPSModule $d, string $ident)
{
    return isset($d->vars[$ident]) ? GetValue($d->vars[$ident]) : null;
}
function last(IPSModule $d): array
{
    return end($d->sent);
}
function throws(callable $f): bool
{
    try {
        $f();
    } catch (ErrorException $e) {
        throw $e;
    } catch (Exception $e) {
        return true;
    }
    return false;
}

$mac = 'AA:BB:CC:00:00:01';

// Filter professionel 5e
$filter = json_decode('{"title":"FILTER_DATA","from":"AA:BB:CC:00:00:01","minFreq":3500,"maxFreq":7100,"maxFreqRglOff":7600,"freq":7100,"freqSoll":7100,"dfs":716,"dfsFaktor":1010,"sollStep":10,"rotSpeed":42,"pumpMode":4,"sync":"","partnerName":"","filterActive":1,"runTime":495095,"actualTime":2585,"serviceHour":4320,"pm_dfs_soll_high":11,"pm_dfs_soll_low":1,"pm_time_high":10,"pm_time_low":10,"nm_dfs_soll_day":10,"nm_dfs_soll_night":1,"end_time_night_mode":480,"start_time_night_mode":1080,"version":76,"isEheim":1,"turnOffTime":0,"turnTimeFeeding":0,"to":"USER"}', true);
$d = device(4);
check(last($d)['title'] === 'GET_FILTER_DATA', 'Filter Abfrage');
check(!isset($d->vars['Mode']), 'vor den Daten keine Variablen');
receive($d, [['from' => 'AA:BB:CC:00:00:02'] + $filter]);
check(!isset($d->vars['Mode']), 'fremdes Gerät ignoriert');
receive($d, [$filter]);
check(val($d, 'Online') === true && val($d, 'Active') === true && val($d, 'Mode') === 4 && val($d, 'Speed') === 71.0 && val($d, 'Flow') === 10, 'Filter Werte');
check($GLOBALS['values'][$d->vars['Flow']][1] === 'EHEIM.Flow.76', 'Durchfluss in l/h');
$d->RequestAction('Active', false);
check(last($d) === ['title' => 'SET_FILTER_PUMP', 'to' => $mac, 'from' => 'USER', 'active' => 0], 'Filter aus');
check($d->timers['Update'] === 15000, 'Nachfrage erst, wenn der Filter den neuen Zustand meldet');
$d->RequestAction('NightFlow', 3);
check(last($d) === ['title' => 'START_NOCTURNAL_MODE', 'to' => $mac, 'from' => 'USER', 'dfs_soll_day' => 10, 'dfs_soll_night' => 3, 'end_time_night_mode' => 480, 'start_time_night_mode' => 1080, 'sync' => '', 'partnerName' => ''], 'Bio Nacht');
$d->RequestAction('ManualSpeed', 80);
check(last($d)['frequency'] === 7600, 'Drehzahl auf Gerätemaximum begrenzt');
$d->RequestAction('Mode', 8);
check(last($d)['title'] === 'START_FILTER_PULSE_MODE' && last($d)['time_high'] === 10, 'Puls');
$d->RequestAction('Flow', 14);
check(last($d)['title'] === 'START_FILTER_NORMAL_MODE_WITH_COMP' && last($d)['flow_rate'] === 14, 'konstanter Durchfluss');
check($d->timers['Update'] === 2000, 'Nachfrage nach dem Schalten');
$n = count($d->sent);
check(throws(fn() => $d->RequestAction('Mode', 7)) && throws(fn() => $d->RequestAction('Flow', 15)) && throws(fn() => $d->RequestAction('ManualSpeed', 90)) && throws(fn() => $d->RequestAction('Speed', 50)) && count($d->sent) === $n, 'ungültige Werte abgelehnt');
for ($i = 0; $i < 5; $i++) {
    $d->RequestUpdate();
}
check(val($d, 'Online') === false, 'offline ohne Antwort');

// LEDcontrol+e
$l = device(15);
receive($l, ['title' => 'CCV', 'from' => $mac, 'currentValues' => [53, 47, 63], 'to' => 'USER']);
check(!isset($l->vars['Channel1']), 'ohne Lampenangabe keine Kanäle');
receive($l, ['title' => 'USRDTA', 'from' => $mac, 'name' => 'Licht für Fische', 'mode' => 'DAYCL_MODE', 'version' => 15, 'tankconfig' => '["FRESH_PLANTS","FRESH_PLANTS","FRESH_PLANTS","FRESH_PLANTS"]', 'power' => '[15,15,25,25]']);
receive($l, ['title' => 'CCV', 'from' => $mac, 'currentValues' => [53, 47, 63], 'to' => 'USER']);
receive($l, ['title' => 'MOON', 'from' => $mac, 'maxmoonlight' => 34, 'minmoonlight' => 0, 'moonlightActive' => 1, 'moonlightCycle' => 1, 'to' => 'USER']);
check(val($l, 'Mode') === 1 && val($l, 'Light') === true && val($l, 'Channel3') === 63 && val($l, 'Moon') === true, 'Licht Werte');
check($GLOBALS['values'][$l->vars['Channel2']][2] === 'Kanal 2 (Pflanzen-Gold)', 'Kanalname');
$l->RequestAction('Channel2', 20);
check(last($l) === ['title' => 'CCV-SL', 'to' => $mac, 'from' => 'USER', 'currentValues' => [53, 20, 63]] && $l->sent[count($l->sent) - 2]['title'] === 'MAN_MODE' && val($l, 'Mode') === 0, 'Kanal stellen');
$l->RequestAction('Light', false);
check(last($l)['currentValues'] === [0, 0, 0], 'Licht aus');
$l->RequestAction('Light', true);
check(last($l)['currentValues'] === [53, 20, 63], 'Licht an mit letzten Werten');
$l->RequestAction('Mode', 1);
check(last($l)['title'] === 'DAYCL_MODE', 'Tagesverlauf');
$l->RequestAction('Moon', false);
check(last($l) === ['title' => 'MOON', 'to' => $mac, 'from' => 'USER', 'moonlightActive' => 0, 'maxmoonlight' => 34, 'minmoonlight' => 0, 'moonlightCycle' => 1], 'Mond aus');

// classicLEDcontrol+e: nur Kanal 2 belegt
$c = device(17);
receive($c, ['title' => 'USRDTA', 'from' => $mac, 'mode' => 'MAN_MODE', 'tankconfig' => '[[],["CLASSIC_DAYLIGHT"]]']);
receive($c, ['title' => 'CCV', 'from' => $mac, 'currentValues' => [0, 40]]);
check(!isset($c->vars['Channel1']) && val($c, 'Channel2') === 40, 'classicLED Kanäle');

// Heizer: Schreibbefehl enthält alle Pflichtfelder, Solltemperatur in Zehntelgrad
$h = device(5);
check(throws(function () use ($h) { $h->RequestAction('Target', 25); }), 'ohne Daten kein Schreiben');
receive($h, ['title' => 'HEATER_DATA', 'from' => $mac, 'mUnit' => 0, 'sollTemp' => 250, 'isTemp' => 249, 'hystLow' => 5, 'hystHigh' => 5, 'offset' => 0, 'active' => 1, 'isHeating' => 0, 'mode' => 0, 'sync' => '', 'partnerName' => '', 'dayStartT' => 390, 'nightStartT' => 1080, 'nReduce' => 0, 'alertState' => 0, 'to' => 'USER']);
check(val($h, 'Temperature') === 24.9 && val($h, 'Target') === 25.0, 'Heizer Werte');
$h->RequestAction('Target', 25.7);
$s = last($h);
check($s['title'] === 'SET_EHEATER_PARAM' && $s['sollTemp'] === 257 && $s['dayStartT'] === 390 && count($s) === 15 && !isset($s['isTemp']), 'Heizer stellen');

// Futterautomat
$f = device(6);
receive($f, ['title' => 'FEEDER_DATA', 'from' => $mac, 'weight' => 12.5, 'isSpinning' => 0, 'level' => [50, 1], 'configuration' => [], 'overfeeding' => 1, 'sync' => '', 'partnerName' => '', 'sollRegulation' => 0, 'feedingBreak' => 0, 'breakDay' => 0]);
check(val($f, 'Level') === 50 && val($f, 'LevelState') === 1 && val($f, 'Weight') === 12.5, 'Futterautomat Werte');
$f->RequestAction('Feed', 1);
check(last($f)['title'] === 'SET_MANUAL_FEED', 'Füttern');

// Alle übrigen Typen: Profile vorhanden, Abfrage geht raus
foreach ([3, 7, 9, 11, 16, 18, 19, 20] as $type) {
    $x = device($type);
    check($x->status === 102 && count($x->sent) > 0, "Typ $type");
}
$types = (new ReflectionClassConstant('EheimDigitalDevice', 'TYPES'))->getValue();
foreach ($types as $type => $def) {
    $x = device($type);
    $msg = ['title' => $def['data'], 'from' => $mac];
    foreach ($def['vars'] as $v) {
        if (strpos($v[0], '.') === false) {
            $msg[$v[0]] = 1;
        }
    }
    receive($x, $msg);
    foreach ($def['vars'] as $ident => $v) {
        check(strpos($v[0], '.') !== false || isset($x->vars[$ident]), "Typ $type Variable $ident");
        check(!$v[5] || $type === 4 || in_array($v[0], $def['keep'], true), "Typ $type schreibt $v[0]");
    }
}

// Konfigurator
$k = new EheimDigitalConfigurator();
$k->Create();
$k->ApplyChanges();
check($k->status === 104, 'ohne Adresse inaktiv');
$k->props['Host'] = 'http://x/';
$k->ApplyChanges();
check($k->status === 201, 'ungültige Adresse');
$k->props['Host'] = 'eheimdigital.local';
$k->ApplyChanges();
check($k->status === 102 && $parentProps === ['URL' => 'ws://eheimdigital.local/ws', 'Active' => true], 'WebSocket Client eingerichtet');
receive($k, ['title' => 'MESH_NETWORK', 'from' => $mac, 'to' => 'USER', 'clientList' => ['AA:BB:CC:00:00:09']]);
check(last($k) === ['title' => 'GET_USRDTA', 'to' => 'AA:BB:CC:00:00:09', 'from' => 'USER'], 'unbekannter Mesh-Teilnehmer abgefragt');
receive($k, [['title' => 'USRDTA', 'from' => $mac, 'name' => 'Außenfilter', 'version' => 4], ['title' => 'USRDTA', 'from' => 'AA:BB:CC:00:00:09', 'name' => 'Pumpe', 'version' => 14]]);
$rows = json_decode($k->GetConfigurationForm(), true)['actions'][1]['values'];
check(count($rows) === 2 && $rows[0]['Name'] === 'Außenfilter' && $rows[0]['instanceID'] === 77 && $rows[0]['create']['configuration'] === ['MAC' => $mac, 'DeviceType' => 4] && !isset($rows[1]['create']), 'Geräteliste');

echo $fails ? "$fails von $total Prüfungen fehlgeschlagen\n" : "$total Prüfungen ok\n";
exit($fails ? 1 : 0);
