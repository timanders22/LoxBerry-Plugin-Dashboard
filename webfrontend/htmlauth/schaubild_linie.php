<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('db_config')) {
    $db_sb = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $db_sb . '/db_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('db_schaubild')) {

function db_schaubild_seiten()
{
    $aus = array();
    foreach (db_seiten() as $s) {
        if (is_array($s) && isset($s['schluessel'], $s['name']) && is_string($s['schluessel']) && is_string($s['name'])) {
            $aus[$s['schluessel']] = array($s['name'], count(db_kacheln_sichtbar($s)));
        }
    }
    return $aus;
}

function db_schaubild()
{
    $cfg = db_config();
    $L = db_schaubild_linie();
    $seiten = db_schaubild_seiten();
    $karten = array();
    $regler = array();
    $stand = null;
    $ohne = 0;
    foreach (db_tafeln_lage()['zeilen'] as $z) {
        if ($z['name'] === '') { $ohne++; }
        $stand = $stand === null ? $z['ts'] : max($stand, $z['ts']);
        $k = array('name' => $z['name'] !== '' ? $z['name'] : db_t('BILD.UNBENANNT') . ' ' . $ohne, 'lage' => $z['aus'] ? 'weg' : 'an',
            'text' => db_t($z['aus'] ? 'BILD.STILL' : 'BILD.DA'),
            'werte' => array(array(db_t('BILD.GEMELDET'), sprintf(schaubild_t('VOR', $L), schaubild_dauer($z['alter'], $L))),
                array(db_t('BILD.SEITE'), isset($seiten[$z['seite']]) ? $seiten[$z['seite']][0] : ($z['seite'] !== '' ? $z['seite'] : '–'))), 'regler' => array());
        if ($z['name'] !== '' && count($regler) < 12) {
            foreach (array('hell', 'wecken') as $b) {
                $id = $b . '_' . $z['name'];
                $regler[] = array('id' => $id, 'name' => db_t('BILD.R_' . strtoupper($b)), 'befehl' => 'tafel/{tafel}/' . $b, 'teile' => array('tafel' => $z['name']),
                    'rueckmeldung' => false, 'http' => db_schaubild_adresse($cfg, $b, $z['name'])) + ($b === 'hell' ? array('wert' => 100, 'einheit' => '%', 'schritt' => 5) : array());
                $k['regler'][] = $id;
            }
        }
        $karten[] = $k;
    }
    $b = array();
    foreach ($seiten as $s) { $b[] = array('name' => $s[0], 'wert' => $s[1]); }
    foreach (array('hell', 'seite', 'wecken', 'ruhe') as $x) {
        if ($x === 'seite' && !$seiten) { continue; }
        $r = array('id' => 'alle_' . $x, 'name' => db_t('BILD.A_' . strtoupper($x)), 'befehl' => $x, 'rueckmeldung' => false, 'http' => db_schaubild_adresse($cfg, $x, ''));
        if ($x === 'hell') { $r += array('wert' => 100, 'einheit' => '%', 'schritt' => 5); }
        if ($x === 'seite') { $r += array('wert' => (string) key($seiten), 'werte' => array_map(function ($s) { return $s[0]; }, $seiten)); }
        $regler[] = $r;
    }
    return array(
        'stand' => $stand,
        'alt_ab' => 3 * DB_TAFEL_AUS_S,
        'teile' => array(
            array('art' => 'karten', 'titel' => db_t('BILD.T_TAFELN'), 'text' => db_t('BILD.X_TAFELN'), 'leer' => db_t('BILD.LEER_TAFELN'), 'karten' => $karten),
            array('art' => 'balken', 'titel' => db_t('BILD.T_SEITEN'), 'text' => db_t('BILD.X_SEITEN'), 'leer' => db_t('BILD.LEER_SEITEN'), 'balken' => $b),
        ),
        'regler' => $regler,
    );
}

function db_schaubild_adresse($cfg, $b, $tafel)
{
    if ((int) $cfg['endpunkt_ein'] !== 1 || !db_token_gueltig($cfg['aktionstoken'])) { return ''; }
    $h = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) && preg_match('/^[A-Za-z0-9.:\[\]-]+\z/', $_SERVER['HTTP_HOST']) === 1 ? $_SERVER['HTTP_HOST'] : 'loxberry';
    return 'http://' . $h . '/plugins/' . db_paths()['plugin'] . '/index.php?token=' . rawurlencode((string) $cfg['aktionstoken']) . '&aktion=tafel'
        . ($tafel !== '' ? '&tafel=' . rawurlencode($tafel) : '') . '&' . ($b === 'wecken' ? 'wach=1' : $b . '={w}');
}

function db_schaubild_linie()
{
    static $l = null;
    if ($l !== null) { return $l; }
    return $l = array(
        't' => 'db_t',
        'titel' => 'Dashboard',
        'bild' => 'db_schaubild',
        'cfg' => 'db_config',
        'speichern' => function ($block) {
            $d = db_json_lesen_streng(db_paths()['config'], $lage);
            if ($lage !== 'ok' && $lage !== 'fehlt') { return db_t('BILD.F_SPEICHERN'); }
            $c = array_merge(db_vorgaben(), $d);
            $c['schaubild'] = $block;
            return db_config_speichern($c) ? true : db_t('BILD.F_SPEICHERN');
        },
        'befehle' => function () {
            $f = db_bin_datei('befehle_zuordnung.php');
            if ($f === '') { return array(); }
            $z = require $f;
            $z['befehle']['seite']['art'] = 'auswahl';
            $z['befehle']['seite']['werte'] = array_map('strval', array_keys(db_schaubild_seiten()));
            return $z;
        },
        'sperre' => function ($befehl, $wert) {
            $c = db_config();
            if (!empty(db_upgrade_marke()[1])) { return db_t('EP.AKTUALISIERUNG'); }
            if (empty($c['tafelsteuerung'])) { return db_t('BILD.G_STEUERUNG'); }
            if ($befehl === 'ruhe' && empty($c['ruhe_nach'])) { return db_t('BILD.G_RUHE'); }
            return '';
        },
    );
}

}

return db_schaubild_linie();
