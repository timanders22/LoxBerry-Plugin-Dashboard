<?php
/**
 * Dashboard-Designer - die Anzeigeseite fuer das Tablet
 *
 * Diese Seite liegt im unangemeldeten Bereich, damit ein Wandtablet sie ohne
 * Anmeldung dauerhaft offen halten kann. Geschuetzt ist sie durch dasselbe
 * Token wie der Endpunkt.
 *
 * Sie ist bewusst EINE Datei ohne fremde Bibliotheken: kein jQuery, kein
 * Framework, keine Schrift aus dem Netz. Ein Wandtablet soll auch dann
 * funktionieren, wenn das Haus kein Internet hat - und genau darum geht es
 * bei diesem Plugin.
 *
 * Sie holt einmal ihre Struktur (aktion=seite) und danach nur noch Werte -
 * entweder im Takt (aktion=werte) oder geschoben (aktion=strom). Geschaltet
 * wird ueber aktion=befehl beziehungsweise aktion=szene.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/db_lib.php';

/* bis 0.9.38 hiess dieses Feld $cfg: das LoxBerry-SDK ueberschreibt ein globales $cfg beim ersten Lesen von general.json (Ausfall MGiSmart 01.11.2026). */
$db_lauf_cfg = db_config();
/* C5 (Durchgang 29.09.2026): Token und Angabe aus der Adresse als
 * Zeichenkette geprueft, bevor verglichen wird - bis 0.9.25 lieferte
 * ?token=Array bzw. ?token[]=x die Anzeigeseite aus, wenn das Token als Liste
 * in einer Sicherung stand (gemessen). */
$soll = db_token_soll($db_lauf_cfg);
$ist = db_get('token');
if (!is_string($ist)) { $ist = ''; }
/* O13: die Sprache der Anlage (Base.Lang), nicht fest Deutsch. */
$db_lang = db_sprache();
/* C10 (Durchgang 29.09.2026): JSON im Skriptblock mit HEX_TAG, HEX_AMP,
 * HEX_APOS und HEX_QUOT. Bis 0.9.25 beendete ein Bausteinname mit
 * Kommentaranfang und Skripttag aus Loxone Config den Skriptblock: DATEN war
 * undefined, auf der Seite standen 0 Kacheln (gemessen). */
$db_jf = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

header('Content-Type: text/html; charset=utf-8');

if ($soll === '' || !hash_equals($soll, $ist)) {
    http_response_code(403);
    // C13: gebremst, mit Absender und Grund, nie mit dem Token.
    db_abweisung('Anzeigeseite', $soll === '' ? 'KEIN_TOKEN' : 'TOKEN');
    echo '<!DOCTYPE html><html lang="' . db_e($db_lang) . '"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . db_e(db_t('TAFEL.KEIN_ZUGANG')) . '</title></head>'
       . '<body style="font-family:system-ui;padding:2em">'
       . '<h1>' . db_e(db_t('TAFEL.KEIN_ZUGANG')) . '</h1><p>' . db_t('TAFEL.KEIN_ZUGANG_TEXT')
       . '</p></body></html>';
    exit;
}

/* 0.9.39: der Name dieser Tafel steht in ihrer Adresse (&tafel=flur) und reist bei jedem Seitenwechsel mit. Was dem
 * Muster nicht genuegt, gilt als "kein Name"; die Tafel sagt das und meldet sich als unbenannt. */
$db_tafel_roh = db_get('tafel');
$db_tafel_name = db_tafel_name_gueltig($db_tafel_roh) ? $db_tafel_roh : '';
$db_tafel_falsch = ($db_tafel_name === '' && $db_tafel_roh !== null && $db_tafel_roh !== '') ? 1 : 0;
$db_tafel_anhang = $db_tafel_name !== '' ? '&tafel=' . $db_tafel_name : '';

$seiten = db_seiten();
$wunsch = db_get('seite');
if (!is_string($wunsch)) { $wunsch = ''; }
if ($wunsch !== '' && !preg_match('/^[a-z0-9-]{1,60}$/', $wunsch)) { $wunsch = ''; }
if ($wunsch === '' && $seiten) { $wunsch = (string) $seiten[0]['schluessel']; }
$daten = $wunsch !== '' ? db_tafel_ziel_anhaengen(db_seite_daten($wunsch), $db_tafel_name) : null;

$dunkel = ((string) $db_lauf_cfg['farbe']) !== 'hell';
$db_sb_da = false;
foreach ($daten ? $daten['kacheln'] : array() as $db_k) { if ($db_k['kachel'] === 'schaubild') { $db_sb_da = true; } }
$basis = '/plugins/' . db_paths()['plugin'] . '/index.php?token=' . rawurlencode($ist) . $db_tafel_anhang;

/* Was die Anzeigeseite von der Konfiguration wissen muss - und nur das.
 * Zugangsdaten, Token des Miniservers und Pfade gehen sie nichts an. */
$konf = array(
    'takt'      => max(1, min(30, (int) $db_lauf_cfg['takt'])),
    'sse'       => !empty($db_lauf_cfg['sse']) ? 1 : 0,
    'rotation'  => max(0, min(3600, (int) $db_lauf_cfg['rotation'])),
    'nacht_von' => preg_match('/^\d{1,2}:\d{2}$/', (string) $db_lauf_cfg['nacht_von'])
                   ? (string) $db_lauf_cfg['nacht_von'] : '',
    'nacht_bis' => preg_match('/^\d{1,2}:\d{2}$/', (string) $db_lauf_cfg['nacht_bis'])
                   ? (string) $db_lauf_cfg['nacht_bis'] : '',
    'nacht_hell' => max(0, min(100, (int) $db_lauf_cfg['nacht_helligkeit'])),
    'verlauf'   => !empty($db_lauf_cfg['verlauf']) ? 1 : 0,
    'haptik'    => !empty($db_lauf_cfg['haptik']) ? 1 : 0,
    'vollbild'  => !empty($db_lauf_cfg['vollbild']) ? 1 : 0,
    'wach'      => !empty($db_lauf_cfg['wach']) ? 1 : 0,
    /* 0.9.40: Ansagen. Die Stimme folgt der Sprache des LoxBerry, in der die Plugins ihre Saetze bauen. */
    'ansage_ein'  => !empty($db_lauf_cfg['ansage_ein']) ? 1 : 0,
    'ansage_gong' => !empty($db_lauf_cfg['ansage_gong']) ? 1 : 0,
    'ansage_lang' => $db_lang === 'en' ? 'en-US' : 'de-DE',
    'melde_s'   => DB_TAFEL_MELDE_S,
    /* Das Ruhebild. Grenzen stehen hier UND im Speicher-Handler der
     * Oberflaeche - beide lesen dieselben Konstanten aus db_lib.php, damit
     * nicht wieder eine Grenze an zwei Stellen mit zwei Zahlen steht. */
    'ruhe_nach'    => ((int) $db_lauf_cfg['ruhe_nach'] <= 0) ? 0
                      : max(DB_RUHE_NACH_MIN, min(DB_RUHE_NACH_MAX, (int) $db_lauf_cfg['ruhe_nach'])),
    'ruhe_uhr'     => !empty($db_lauf_cfg['ruhe_uhr']) ? 1 : 0,
    'ruhe_wetter'  => !empty($db_lauf_cfg['ruhe_wetter']) ? 1 : 0,
    'ruhe_kacheln' => max(0, min(DB_RUHE_KACHELN_MAX, (int) $db_lauf_cfg['ruhe_kacheln'])),
    'ruhe_seite'   => preg_match('/^[a-z0-9-]{1,60}$/', (string) $db_lauf_cfg['ruhe_seite'])
                      ? (string) $db_lauf_cfg['ruhe_seite'] : '',
    'ruhe_hell'    => max(DB_RUHE_HELL_MIN, min(DB_RUHE_HELL_MAX, (int) $db_lauf_cfg['ruhe_hell'])),
    /* Nur die Tatsache, dass eines hinterlegt ist - der Dateiname geht die
     * Anzeigeseite nichts an, sie holt es ueber aktion=ruhebild. */
    'ruhe_bild'    => ((string) $db_lauf_cfg['ruhe_bild'] !== '' && is_file(db_paths()['ruhebild'])) ? 1 : 0,
    /* Der Ambient-Modus: Uhr, Datum und Wetter dauerhaft ueber den Kacheln,
     * das Hintergrundbild dahinter. Die Kacheln bleiben stehen und bleiben
     * bedienbar - das ist der Unterschied zum Ruhebild. */
    'ambient'      => !empty($db_lauf_cfg['ambient']) ? 1 : 0,
    /* Der Eco-Modus: Absenkung nach Untaetigkeit, die Kacheln bleiben stehen.
     * 0 heisst nie - dann ruehrt die Anzeigeseite den Schleier gar nicht an. */
    'eco_nach'     => (int) $db_lauf_cfg['eco_nach'] > 0
                      ? max(DB_ECO_NACH_MIN, min(DB_ECO_NACH_MAX, (int) $db_lauf_cfg['eco_nach'])) : 0,
    'eco_hell'     => max(DB_ECO_HELL_MIN, min(DB_ECO_HELL_MAX, (int) $db_lauf_cfg['eco_hell'])),
);
/* O13 (Durchgang 29.09.2026): jeder Text der Anzeigeseite kommt aus den
 * Sprachdateien (Abschnitt TAFEL). Bis 0.9.25 rief die Tafel db_t() genau
 * einmal auf; eine englische Anlage bekam "Abbrechen", "Weiter", "Ein",
 * "Szene" und eine deutsche 403-Seite (gemessen, Befund 13 des
 * Oberflaechen-Pruefers). */
$db_tafeltexte = array();
foreach (array('ABBRECHEN', 'WEITER', 'PIN_TITEL', 'ANTWORT_UNLESBAR', 'OHNE_BESTAETIGUNG',
               'BEFEHL_FEHL', 'NICHT_ERREICHBAR', 'EIN', 'AUS', 'AKTIV', 'BEREIT', 'AUSLOESEN',
               'SZENE_NR', 'PROZENT_ZU', 'PROZENT_OFFEN', 'BESCHATTEN', 'AUTOMATIK', 'SOLL',
               'FENSTER_OFFEN', 'FAEHRT_AUF', 'FAEHRT_ZU', 'OFFEN', 'GESCHLOSSEN', 'AUF', 'STOPP',
               'ZU', 'DAUERND_AN', 'AUS_KLEIN', 'START', 'DAUER', 'NR', 'JA', 'NEIN', 'GESPERRT',
               'SUMME', 'HEUTE', 'WOCHE', 'ALARM', 'SCHARF', 'UNSCHARF', 'NOCH', 'QUITTIEREN',
               'UNSCHARF_SCHALTEN', 'SCHARF_SCHALTEN', 'TEST_LAEUFT', 'RUHIG', 'URSACHE', 'SIRENE',
               'NUR_QUITTIEREN', 'FARBE', 'SAETTIGUNG', 'HELL', 'WEISS', 'SCHRITTE',
               'KEINE_WETTERDATEN', 'LAGE', 'GEFUEHLT', 'RF', 'WIND', 'WIND_AUS', 'WINDROSE',
               'AKTIV_KLEIN', 'KEINE_EINTRAEGE', 'HANDBETRIEB', 'KEINE_WERTE', 'FEHLT',
               'NICHT_DARSTELLBAR', 'MARKE_GESICHERT', 'MARKE_NURLESEN', 'SCHUB_FEHL', 'ERSATZWEG',
               'LB_ANTWORTET_NICHT', 'BAND_LB', 'KEINE_MS', 'BAND_MS', 'WERTE_ALT', 'WERTE_ZU_ALT',
               'BAND_ALT', 'KEINE_WERTE_DA', 'BAND_KEINE', 'VERBUNDEN', 'UEBER_HTTP', 'WACH_HINWEIS',
               'NAME_FALSCH', 'TON_KNOPF', 'TON_HINWEIS', 'TON_GESPERRT', 'TON_AN',
               /* 0.9.49: Kachel Abfahrt */
               'ABFAHRT_AUS', 'ABFAHRT_NIE', 'ABFAHRT_LESER', 'ABFAHRT_SCHWEIGT', 'ABFAHRT_KEINE',
               'ABFAHRT_JETZT', 'ABFAHRT_MIN', 'ABFAHRT_STRECKE', 'ABFAHRT_BEDARF', 'ABFAHRT_OHNE',
               'ABFAHRT_REICHT', 'ABFAHRT_REICHT_NICHT', 'ABFAHRT_WARNUNG', 'ABFAHRT_UNLESBAR',
               /* 0.9.50: Kachel Textbefehl */
               'TB_AUS', 'TB_G_OK') as $db_k) {
    $db_tafeltexte[strtolower($db_k)] = db_t('TAFEL.' . $db_k);
}
$db_tafeltexte['sb_laedt'] = db_t('SBKACHEL.LAEDT');
$db_tafeltexte['sb_weg'] = db_t('SBKACHEL.WEG');

$seitenliste = array();
foreach ($seiten as $s) {
    if (!is_array($s)) { continue; }
    $seitenliste[] = array('schluessel' => (string) (isset($s['schluessel']) ? $s['schluessel'] : ''),
                           'name' => (string) (isset($s['name']) ? $s['name'] : ''));
}
?>
<!DOCTYPE html>
<html lang="<?= db_e($db_lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="theme-color" content="<?= $dunkel ? '#14171c' : '#f2f4f7' ?>">
<title><?= db_e($daten ? $daten['name'] : db_t('TAFEL.DOKUMENT_TITEL')) ?></title>
<style>
:root{
  --bg:<?= $dunkel ? '#14171c' : '#eef1f5' ?>;
  --kachel:<?= $dunkel ? '#1e232b' : '#ffffff' ?>;
  --kachel2:<?= $dunkel ? '#262d37' : '#f6f8fa' ?>;
  --text:<?= $dunkel ? '#e7ebf0' : '#1b2027' ?>;
  --leise:<?= $dunkel ? '#8b96a5' : '#66717f' ?>;
  --rand:<?= $dunkel ? '#2e3540' : '#dde3ea' ?>;
  --an:#6dac20; --anweich:<?= $dunkel ? '#2c4114' : '#e8f3d8' ?>;
  --aus:<?= $dunkel ? '#4a5361' : '#aab4c0' ?>;
  /* Kachelfarbe ueber einem Hintergrundbild: dieselbe Farbe, aber deckend
     genug zum Lesen. rgba statt einer zweiten Farbwahl - so bleibt es bei
     EINER Farbentscheidung weiter oben. */
  --kachelamb:<?= $dunkel ? 'rgba(30,35,43,.82)' : 'rgba(255,255,255,.86)' ?>;
  --warn:#e08a24; --fehl:#d0453c;
  --r:16px;
}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;padding:0;background:var(--bg);color:var(--text);
  font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
  -webkit-user-select:none;user-select:none;overscroll-behavior:none}
body{padding:env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left)}
header{display:flex;align-items:center;gap:14px;padding:14px 18px 6px;flex-wrap:wrap}
header h1{font-size:1.35rem;margin:0;font-weight:650;letter-spacing:-.01em}
.seiten{display:flex;gap:8px;flex-wrap:wrap;margin-left:auto}
.seiten a{display:block;padding:7px 14px;border-radius:999px;text-decoration:none;
  color:var(--leise);background:var(--kachel);border:1px solid var(--rand);font-size:.86rem}
.seiten a.hier{color:var(--text);border-color:var(--an);background:var(--anweich)}
.zeile{display:flex;align-items:center;gap:10px;padding:0 18px 10px;font-size:.8rem;color:var(--leise)}
.wachhinweis{flex:1 1 0;min-width:0;text-align:right;cursor:pointer;text-decoration:underline dotted}
/* Abdunkeln bei Verbindungsverlust.
   Auf einem Wandtablet sieht man einen neun Pixel grossen Punkt aus drei
   Metern nicht. Also wird das ganze Raster gedaempft und ein Band eingeblendet
   - erkennbar im Vorbeigehen, ohne dass die Seite unbrauchbar wird.
   pointer-events bleibt AN: wer trotzdem druecken will, darf das. Ein Befehl
   in einer Stoerung wird ohnehin sauber abgewiesen, und eine Kachel, die auf
   Beruehrung gar nicht mehr reagiert, haelt man fuer kaputt. */
#raster{transition:opacity .35s ease, filter .35s ease}
body.gestoert #raster{opacity:.45;filter:grayscale(.7)}
#stoerband{position:fixed;left:0;right:0;bottom:0;z-index:50;display:none;
  padding:10px 14px;background:var(--fehl);color:#fff;font-size:1.05em;
  text-align:center;box-shadow:0 -2px 10px rgba(0,0,0,.35)}
body.gestoert #stoerband{display:block}
/* Nachtabsenkung. Ein eigener Schleier statt CSS-filter auf dem Koerper:
   filter erzeugt einen neuen Bezugsrahmen, und die fest stehenden Elemente
   (PIN-Fenster, Stoerband) sprangen dadurch an die falsche Stelle. */
/* ---------- Ambient-Modus ----------
   Die Tafel selbst, gestaltet. Der Kopf traegt Uhrzeit, Datum und Wetter,
   dahinter liegt das Hintergrundbild; die Kacheln bleiben stehen und bleiben
   bedienbar. Nachempfunden dem Ambient-Modus der Loxone-App - nachgebaut ist
   das Verhalten, eine Schnittstelle dafuer gibt es nicht.

   Ueber dem Bild bekommen die Kacheln etwas Deckung, sonst ist auf einem
   hellen Foto nichts zu lesen. Ohne Bild bleibt alles wie bisher. */
body.ambient{background-size:cover;background-position:center;background-attachment:fixed}
body.ambient .k{background:var(--kachelamb);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
body.ambient header h1{text-shadow:0 1px 3px rgba(0,0,0,.35)}
#ambientkopf{display:none;padding:min(4vh,34px) min(5vw,44px) min(2vh,14px)}
body.ambient #ambientkopf.an{display:block}
#ambientkopf .datum{font-size:min(3vw,22px);opacity:.75;letter-spacing:.01em}
#ambientkopf .uhr{font-size:min(13vw,116px);font-weight:250;line-height:.98;
  letter-spacing:-.02em;font-variant-numeric:tabular-nums;margin-top:.06em}
#ambientkopf .wetter{font-size:min(3vw,22px);opacity:.82;margin-top:.5em;
  display:flex;flex-wrap:wrap;gap:0 1.1em;align-items:baseline}
#ambientkopf .wetter b{font-weight:600;font-size:1.35em}
/* Hochkant ist der grosse Kopf zu teuer - er wird kleiner, verschwindet aber
   nicht: Uhrzeit ist das, wofuer ein Wandtablet im Flur da ist. */
@media (orientation:portrait){ #ambientkopf .uhr{font-size:min(18vw,90px)} }

/* ---------- Ruhebild ----------
   Es liegt UNTER dem Nachtschleier (z-index 40): eine Nachtabsenkung gilt
   auch fuer das Ruhebild. Und ueber allem anderen, damit kein Knopf der
   Tafel versehentlich zu treffen ist, waehrend es aufliegt. */
#ruhe{position:fixed;inset:0;z-index:30;display:none;overflow:hidden;
  background:var(--bg);background-size:cover;background-position:center;
  color:var(--text);cursor:default;-webkit-user-select:none;user-select:none}
#ruhe.an{display:block}
/* Der Schleier liegt UEBER dem Inhalt (z 2 gegen z 1). Bis zu einem
   Zwischenstand von 0.9.13 stand er darunter und dunkelte nur den eigenen
   Grund: Uhr, Datum und Kacheln blieben voll hell. In der hellen Farbwahl
   war die Folge unlesbar - fast schwarze Flaeche, darauf die dunkle
   Schrift von --text und daneben reinweisse Kacheln. Die Beschriftung sagt
   "Helligkeit des Ruhebilds", also gilt sie fuer das ganze Ruhebild. */
#ruhe .dunst{position:absolute;inset:0;background:#000;pointer-events:none;z-index:2}
#ruhe .inhalt{position:relative;z-index:1;height:100%;box-sizing:border-box;
  padding:min(6vh,54px) min(6vw,64px);display:flex;flex-direction:column;gap:min(3vh,26px)}
#ruhe .uhr{font-size:min(16vw,150px);font-weight:250;line-height:.95;
  letter-spacing:-.02em;font-variant-numeric:tabular-nums}
#ruhe .datum{font-size:min(3.4vw,26px);opacity:.72;margin-top:.35em}
#ruhe .wetterzeile{font-size:min(3.4vw,26px);opacity:.82;display:flex;
  flex-wrap:wrap;gap:0 1.2em;align-items:baseline}
#ruhe .wetterzeile b{font-weight:600;font-size:1.5em}
#ruhe .kurz{margin-top:auto;display:flex;flex-wrap:wrap;gap:min(1.6vw,14px)}
#ruhe .kurz .kk{flex:1 1 auto;min-width:clamp(120px,13vw,190px);max-width:260px;
  background:var(--kachel);border:1px solid var(--rand);border-radius:14px;
  padding:12px 14px;display:flex;flex-direction:column;gap:3px;overflow:hidden}
#ruhe .kurz .kt{font-size:13px;opacity:.66;white-space:nowrap;
  overflow:hidden;text-overflow:ellipsis}
#ruhe .kurz .kw{font-size:22px;font-weight:600;white-space:nowrap;
  overflow:hidden;text-overflow:ellipsis}
#ruhe .kurz .kk.ein{border-color:var(--an)}
#ruhe .kurz .kk.ein .kw{color:var(--an)}
#ruhe .hinweis{position:absolute;z-index:1;right:min(6vw,64px);bottom:min(4vh,32px);
  font-size:13px;opacity:.4}
/* Hochkant ist zu schmal fuer Uhr und Verknuepfungen nebeneinander -
   die Verknuepfungen entfallen dann, die Uhr bleibt. Der Ambient Mode von
   Loxone verlangt aus demselben Grund Querformat. */
@media (orientation:portrait){ #ruhe .kurz{display:none} }
#nachtschleier{position:fixed;inset:0;z-index:40;background:#000;opacity:0;
  pointer-events:none;transition:opacity .8s ease}
@media (prefers-reduced-motion: reduce){#raster,#nachtschleier{transition:none}}
.punkt{width:9px;height:9px;border-radius:50%;background:var(--aus);flex:0 0 auto}
.punkt.gut{background:var(--an)}
.punkt.alt{background:var(--warn)}
.punkt.tot{background:var(--fehl)}
main{display:grid;gap:12px;padding:0 18px 24px;
  grid-template-columns:repeat(var(--spalten,6),minmax(0,1fr));
  grid-auto-rows:118px}
.k{background:var(--kachel);border:1px solid var(--rand);border-radius:var(--r);
  padding:13px 15px;display:flex;flex-direction:column;overflow:hidden;position:relative;
  transition:background .12s,border-color .12s}
.k.an{border-color:var(--an);background:var(--anweich)}
.k.alarm{border-color:var(--fehl)}
/* 0.9.49: Kachel Abfahrt, wenn keines der eingetragenen Fahrzeuge reicht (haus/abfahrt/ladewarnung = 1). */
.k.ladewarn{border-color:var(--warn);border-width:2px}
.k .t{font-size:.83rem;color:var(--leise);line-height:1.25;margin-bottom:auto;
  display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
/* S8 (0.9.26): das Symbol aus LoxoneIcons vor dem Titel, als <img> geladen.
   Die Symbole sind schwarz gezeichnet; auf dunklem Grund werden sie
   umgekehrt, damit man sie sieht. */
.k .t .sym{width:1.35em;height:1.35em;vertical-align:-.32em;margin-right:.35em;opacity:.9<?= $dunkel ? ';filter:invert(1)' : '' ?>}
.k .w{font-size:1.7rem;font-weight:650;letter-spacing:-.02em;line-height:1.1}
.k .w small{font-size:.9rem;font-weight:500;color:var(--leise);margin-left:2px}
.k .u{font-size:.78rem;color:var(--leise);margin-top:3px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.k.fehlt{border-style:dashed;opacity:.65}
<?php if ($db_sb_da) { echo str_replace('</', '<\\/', db_sb_stil()); ?>
.k .sbd{flex:1 1 auto;min-height:0;overflow:auto;scrollbar-width:thin;scrollbar-color:var(--rand) transparent}
.k .sb{--ink:var(--text);--karte:transparent;--grund:var(--kachel);margin:6px 0 0;font-size:.86rem}
.k .sb-teil{border:0;padding:0;background:none}
.k .sb :is(h3,.sb-text,details,.sb-hilfe){display:none}
.k .sb header{padding:0}
.k .sb :is(.sb-y,.sb-flaeche){height:var(--sbh,200px)}
.k .sb .sb-fluss{height:var(--sbh,380px)}
body.gestoert #raster{opacity:1;filter:none}
body.gestoert #raster .k:not(.sbk){opacity:.45;filter:grayscale(.7)}
.k.sbk :is(.t,.u){margin-bottom:0;flex:0 0 auto}
<?php } ?>
/* Schloss an gesicherten und Punkt an nur lesenden Bausteinen. Ein Knopf,
   der stumm scheitert, ist schlimmer als gar keiner - hier steht sichtbar,
   warum es keinen gibt. */
.k .marke{position:absolute;top:8px;right:10px;font-size:.8rem;color:var(--leise)}
.kurve{margin-top:6px;height:22px;width:100%;display:block;opacity:.85}
.knoepfe{display:flex;gap:7px;margin-top:8px;flex-wrap:wrap}
button{font:inherit;font-size:.83rem;padding:8px 13px;border-radius:10px;cursor:pointer;
  border:1px solid var(--rand);background:var(--kachel2);color:var(--text);min-height:38px}
button:active{transform:scale(.97)}
button.stark{background:var(--an);border-color:var(--an);color:#fff}
button.leise{color:var(--leise)}
button.warn{border-color:var(--warn);color:var(--warn)}
button:disabled{opacity:.45;cursor:not-allowed}
input[type=range]{width:100%;margin:8px 0 2px;accent-color:var(--an);height:30px}
.balken{height:7px;border-radius:4px;background:var(--kachel2);overflow:hidden;margin-top:8px}
.balken i{display:block;height:100%;background:var(--an)}
.rollo{display:flex;align-items:center;gap:9px;margin-top:6px}
.rollo .schacht{flex:1;height:44px;border-radius:8px;background:var(--kachel2);
  border:1px solid var(--rand);overflow:hidden;position:relative}
.rollo .schacht i{position:absolute;left:0;top:0;right:0;background:var(--aus);display:block}
.farbfeld{height:26px;border-radius:8px;border:1px solid var(--rand);margin-top:6px}
.farbregler{display:grid;grid-template-columns:auto 1fr;gap:2px 8px;align-items:center;
  margin-top:4px;font-size:.74rem;color:var(--leise)}
.farbregler input[type=range]{margin:2px 0}
.pin{position:fixed;inset:0;background:rgba(0,0,0,.72);display:flex;align-items:center;
  justify-content:center;z-index:60}
.pin div{background:var(--kachel);padding:26px;border-radius:var(--r);width:min(320px,88vw);
  border:1px solid var(--rand)}
.pin input{width:100%;font-size:1.5rem;text-align:center;letter-spacing:.4em;padding:12px;
  border-radius:10px;border:1px solid var(--rand);background:var(--kachel2);color:var(--text)}
/* 0.9.40: Ansage ueber allem, auch ueber Ruhebild und Nachtschleier; sie nimmt keine Beruehrung weg. */
#ansagetext{position:fixed;left:4vw;right:4vw;top:50%;transform:translateY(-50%);z-index:80;pointer-events:none;
  background:rgba(0,0,0,.86);color:#fff;border-radius:18px;padding:4vh 4vw;text-align:center;font-weight:700;
  font-size:clamp(1.8rem,6vw,4.5rem);line-height:1.2;overflow-wrap:anywhere}
#ansagetext.dringend{background:rgba(150,0,0,.94)}
#ansagetext[hidden],#ansagefeld[hidden]{display:none}
#ansagefeld{position:fixed;left:14px;bottom:60px;right:14px;z-index:85;display:flex;flex-wrap:wrap;align-items:center;gap:12px;
  background:var(--kachel);border:1px solid var(--rand);border-left:4px solid #e0a800;border-radius:12px;padding:10px 14px;color:var(--text);font-size:1rem}
#ton_knopf{font-size:1.2rem;font-weight:700;padding:14px 22px;min-height:48px;border:0;border-radius:10px;background:#6dac20;color:#fff;cursor:pointer}
#ton_satz{flex:1 1 14em}
.blase{position:fixed;left:50%;transform:translateX(-50%);bottom:26px;z-index:70;
  background:var(--kachel);border:1px solid var(--rand);border-left:4px solid var(--an);
  padding:11px 17px;border-radius:12px;font-size:.88rem;box-shadow:0 8px 28px rgba(0,0,0,.32);
  max-width:min(520px,90vw)}
.blase.fehl{border-left-color:var(--fehl)}
.leer{padding:60px 18px;color:var(--leise);text-align:center;line-height:1.6}
@media (max-width:900px){ main{grid-template-columns:repeat(4,minmax(0,1fr))} }
@media (max-width:560px){ main{grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:110px}
  header{padding:10px 12px 4px} main{padding:0 12px 18px} .zeile{padding:0 12px 8px} }
</style>
</head>
<body>

<?php if ($daten === null) { ?>
<div class="leer">
  <h1><?= db_e(db_t('TAFEL.LEER_TITEL')) ?></h1>
  <p><?= db_t('TAFEL.LEER_TEXT') ?></p>
</div>
<?php } else { ?>

<header>
  <h1><?= db_e($daten['name']) ?></h1>
  <?php if (count($seiten) > 1) { ?>
  <nav class="seiten">
    <?php foreach ($seiten as $s) {
        $k = (string) $s['schluessel']; ?>
      <a href="?token=<?= db_e($ist) ?>&amp;seite=<?= db_e($k) ?><?= db_e($db_tafel_anhang) ?>"<?= $k === $wunsch ? ' class="hier"' : '' ?>><?= db_e($s['name']) ?></a>
    <?php } ?>
  </nav>
  <?php } ?>
</header>

<div id="ambientkopf" aria-hidden="true">
  <div class="datum" id="amb_datum"></div>
  <div class="uhr" id="amb_uhr">--:--</div>
  <div class="wetter" id="amb_wetter"></div>
</div>

<div class="zeile">
  <span class="punkt" id="punkt"></span>
  <span id="stand">&nbsp;</span>
  <span class="wachhinweis" id="wachhinweis" role="status" hidden></span>
</div>

<main id="raster" style="--spalten:<?= (int) $daten['spalten'] ?>"></main>
<div id="ruhe" aria-hidden="true">
  <div class="dunst"></div>
  <div class="inhalt">
    <div id="ruhe_zeit">
      <div class="uhr" id="ruhe_uhr">--:--</div>
      <div class="datum" id="ruhe_datum"></div>
    </div>
    <div class="wetterzeile" id="ruhe_wetter"></div>
    <div class="kurz" id="ruhe_kurz"></div>
  </div>
  <div class="hinweis" id="ruhe_hinweis"></div>
</div>
<div id="nachtschleier"></div>
<?php if (!empty($db_lauf_cfg['ansage_ein'])) { ?>
<div id="ansagetext" role="alert" aria-live="assertive" hidden></div>
<div id="ansagefeld" hidden>
  <button type="button" id="ton_knopf"><?= db_e(db_t('TAFEL.TON_KNOPF')) ?></button>
  <span id="ton_satz"></span>
</div>
<?php } ?>

<script>
"use strict";
/* JSON_UNESCAPED_SLASHES ist hier bewusst NICHT gesetzt.
 *
 * Das Flag verhindert genau die Maskierung des schliessenden Skript-Tags,
 * die den Ausbruch aus diesem Block unmoeglich macht. Kacheltitel fallen auf
 * den Bausteinnamen aus Loxone Config zurueck, und der wird nirgends von
 * spitzen Klammern und Schraegstrichen befreit - ein Baustein, dessen Name
 * ein schliessendes Skript-Tag enthaelt, beendete bis 0.9.5 an dieser Stelle
 * das script-Element. In db_json_raus() darf das Flag bleiben: dort ist der
 * Inhaltstyp application/json, kein HTML.
 *
 * In diesem Kommentar steht die Zeichenfolge DESHALB NICHT ausgeschrieben.
 * Sie tat es beim ersten Anlauf - und beendete den Skriptblock genau so, wie
 * der Kommentar es beschreibt. Ein Beispiel, das den beschriebenen Fehler
 * selbst begeht, ist kein Beispiel. */
var BASIS = <?= json_encode($basis, $db_jf) ?>;
var ANHANG = <?= json_encode($db_tafel_anhang, $db_jf) ?>;
var NAME_FALSCH = <?= (int) $db_tafel_falsch ?>;
var SEITE = <?= json_encode($wunsch, $db_jf) ?>;
var DATEN = <?= json_encode($daten, $db_jf) ?>;
var KONF  = <?= json_encode($konf, $db_jf) ?>;
var LISTE = <?= json_encode($seitenliste, $db_jf) ?>;
var TAKT  = KONF.takt * 1000;
var WETTER = (DATEN && DATEN.wetter) || null;
/* 0.9.49: die Werte der Kachel Abfahrt - vom LoxBerry bei jeder Anfrage gerechnet (db_abfahrt_nutzlast). */
var ABFAHRT = (DATEN && DATEN.abfahrt) || null;
/* Der Text des Ruhebilds - aus der Sprachdatei. */
var RUHE_HINWEIS = <?= json_encode(db_t('ALLG.RUHE_BERUEHREN'), $db_jf) ?>;
/* O13: alle Texte der Tafel aus der Sprachdatei (Abschnitt TAFEL). */
var T = <?= json_encode($db_tafeltexte, $db_jf) ?>;
/* Platzhalter %s und %d der Reihe nach ersetzen. */
function tx(s){ var a = arguments, i = 1;
  return String(s).replace(/%[sd]/g, function(){ return i < a.length ? String(a[i++]) : ""; }); }
var PIN   = "";

/* ---------- Kleinteile ---------- */
/* Maskiert fuer Inhalt UND Attribut - siehe die ausfuehrliche Begruendung in
   webfrontend/htmlauth/index.php. Kurz: textContent -> innerHTML laesst das
   Anfuehrungszeichen stehen, und e() steht hier in data-b="..." (Szenen,
   Lichtstimmungen, Radioausgaenge). Bis 0.9.12 haette ein Wert mit einem
   Anfuehrungszeichen das Attribut aufgerissen. */
function e(t){ var d=document.createElement("div"); d.textContent=t==null?"":String(t);
               return d.innerHTML.replace(/"/g,"&quot;").replace(/'/g,"&#39;"); }
function zahl(v,n){ if(v==null||v==="")return "–";
  var f=parseFloat(v); if(isNaN(f))return String(v);
  return f.toFixed(n===undefined?(Math.abs(f)>=100?0:1):n).replace(".",","); }
function an(v){ return v!=null && parseFloat(v)>0; }
function zahl_oder(v, ersatz){ var f=parseFloat(v); return isNaN(f)?ersatz:f; }

function blase(text, fehl){
  var alt=document.querySelector(".blase"); if(alt) alt.remove();
  var d=document.createElement("div"); d.className="blase"+(fehl?" fehl":"");
  d.textContent=text; document.body.appendChild(d);
  setTimeout(function(){ if(d.parentNode) d.remove(); }, fehl?6000:2600);
}

/* ---------- PIN ----------
   Die PIN wird nur im Arbeitsspeicher gehalten, nicht gespeichert: wer das
   Tablet neu startet, gibt sie neu ein. Genau das ist der Sinn einer PIN. */
function pin_fragen(){
  return new Promise(function(fertig){
    var d = document.createElement("div");
    d.className = "pin";
    d.innerHTML = '<div><p style="margin:0 0 14px">'+e(tx(T.pin_titel, DATEN.name))+'</p>'+
      '<input type="password" inputmode="numeric" pattern="[0-9]*" maxlength="10" autofocus>'+
      '<div style="display:flex;gap:9px;margin-top:16px">'+
      '<button style="flex:1" data-ab="1">'+e(T.abbrechen)+'</button>'+
      '<button style="flex:1" class="stark" data-ok="1">'+e(T.weiter)+'</button></div></div>';
    document.body.appendChild(d);
    var feld = d.querySelector("input");
    feld.focus();
    function schliessen(wert){ d.remove(); fertig(wert); }
    d.querySelector("[data-ab]").onclick = function(){ schliessen(null); };
    d.querySelector("[data-ok]").onclick = function(){ schliessen(feld.value); };
    feld.addEventListener("keydown", function(ev){
      if(ev.key==="Enter"){ schliessen(feld.value); }
      if(ev.key==="Escape"){ schliessen(null); }
    });
  });
}

/* ---------- Absenden ---------- */
function absenden(pfad){
  if (DATEN.pin && !PIN) {
    return pin_fragen().then(function(p){
      if(p === null){ return; }
      PIN = p;
      return absenden(pfad);
    });
  }
  var u = BASIS + pfad + "&seite=" + encodeURIComponent(SEITE)
        + (PIN ? "&pin=" + encodeURIComponent(PIN) : "");
  return fetch(u,{cache:"no-store"}).then(function(a){ return a.json().catch(function(){
      return {ok:0,meldung:T.antwort_unlesbar}; }); })
    .then(function(d){
      if(d.ok===1){ setTimeout(werte_holen, 250); }
      else if(d.ok===2){ blase(d.meldung||T.ohne_bestaetigung); }
      else {
        /* Falsche PIN: den gemerkten Wert verwerfen, sonst fragt die Seite
           nie wieder nach und jeder weitere Druck geht ins Leere. Ebenso bei
           einer gesperrten PIN (C6). */
        if(d.grund === "PIN" || d.grund === "PIN_GESPERRT"){ PIN = ""; }
        blase(d.meldung||T.befehl_fehl, true);
      }
      return d;
    })
    .catch(function(){ blase(T.nicht_erreichbar, true); });
}

/* &seite= ist Pflicht. Die PIN haengt an der SEITE, nicht am Baustein:
   liegt ein Tuerschloss auf einer ungeschuetzten und zusaetzlich auf einer
   geschuetzten Seite, muss der Endpunkt wissen, von welcher der Druck kam. */
function senden(uuid, befehl){
  return absenden("&aktion=befehl&uuid=" + encodeURIComponent(uuid)
                  + "&befehl=" + encodeURIComponent(befehl));
}
function szene_ausloesen(nr){
  return absenden("&aktion=szene&kachel=" + encodeURIComponent(nr));
}
/* 0.9.50: Textbefehl ueber Alexa NG. Der LoxBerry sendet; die Tafel sieht nur die Antwort ({ok, grund, meldung}), nie
   das Token von Alexa NG. Solange die Antwort aussteht, nimmt die Kachel keinen zweiten Druck an (Doppeltippen); der
   LoxBerry sperrt ausserdem selbst (LAEUFT, DOPPELT). "Ausgefuehrt" sagt die Blase ausdruecklich - ein Textbefehl hat
   keinen Zustand, an dem man es sonst saehe. */
var TB_LAEUFT = {};
function textbefehl_ausloesen(nr, knopf){
  if (TB_LAEUFT[nr]) { return; }
  TB_LAEUFT[nr] = 1;
  if (knopf) { knopf.disabled = true; }
  function fertig(){ delete TB_LAEUFT[nr]; if (knopf) { knopf.disabled = false; } }
  return Promise.resolve(absenden("&aktion=textbefehl&kachel=" + encodeURIComponent(nr))).then(function(d){
    if (d && d.ok === 1) { blase(d.meldung || T.tb_g_ok); }
    fertig();
  }, fertig);
}

/* ---------- Verlaufskurve ----------
   Ein <svg> aus einem einzigen Polygonzug, ohne Achsen und ohne Zahlen. Sie
   soll die Richtung zeigen, nicht abgelesen werden - dafuer steht der Wert
   gross darueber. */
function kurve(werte){
  if(!KONF.verlauf || !werte || werte.length < 3){ return ""; }
  var min = Math.min.apply(null, werte), max = Math.max.apply(null, werte);
  var spanne = (max - min) || 1;
  var n = werte.length;
  var punkte = werte.map(function(w, i){
    var x = (i / (n - 1)) * 100;
    var y = 20 - ((w - min) / spanne) * 18;
    return x.toFixed(1) + "," + y.toFixed(1);
  }).join(" ");
  return '<svg class="kurve" viewBox="0 0 100 22" preserveAspectRatio="none" aria-hidden="true">'+
         '<polyline points="'+punkte+'" fill="none" stroke="currentColor" '+
         'stroke-width="1.2" vector-effect="non-scaling-stroke" opacity=".55"/></svg>';
}

/* ---------- Kacheln ---------- */
var BAUER = {};

BAUER.schalter = function(k, w){
  var ein = an(w.active);
  return {klasse: ein?"an":"", inhalt:
    '<div class="w">'+e(ein?T.ein:T.aus)+'</div>'+
    '<div class="knoepfe"><button data-b="on" class="'+(ein?"stark":"")+'">'+e(T.ein)+'</button>'+
    '<button data-b="off" class="'+(ein?"":"stark")+'">'+e(T.aus)+'</button></div>'};
};

BAUER.taster = function(k, w){
  return {klasse: an(w.active)?"an":"", inhalt:
    '<div class="w">'+e(an(w.active)?T.aktiv:T.bereit)+'</div>'+
    '<div class="knoepfe"><button data-b="pulse" class="stark">'+e(T.ausloesen)+'</button></div>'};
};

BAUER.dimmer = function(k, w){
  /* Grenzen aus dem Baustein, wenn der Miniserver sie mitschickt. Bis 0.9.5
     waren 0..100 fest verdrahtet, obwohl min/max/step abonniert werden. */
  var lo = zahl_oder(k.min, 0), hi = zahl_oder(k.max, 100), st = zahl_oder(k.step, 1);
  if (hi <= lo) { lo = 0; hi = 100; }
  var p = w.position==null?lo:Math.round(parseFloat(w.position));
  return {klasse: p>lo?"an":"", inhalt:
    '<div class="w">'+p+'<small>%</small></div>'+ kurve(k.verlauf) +
    '<input type="range" min="'+lo+'" max="'+hi+'" step="'+(st>0?st:1)+'" value="'+p+'" data-w="1">'+
    '<div class="knoepfe"><button data-b="on">'+e(T.ein)+'</button><button data-b="off">'+e(T.aus)+'</button></div>'};
};

BAUER.schieber = function(k, w){
  var lo = zahl_oder(k.min, 0), hi = zahl_oder(k.max, 100), st = zahl_oder(k.step, 1);
  if (hi <= lo) { lo = 0; hi = 100; }
  var v = w.value==null?lo:parseFloat(w.value);
  if (isNaN(v)) { v = lo; }
  return {klasse:"", inhalt:
    '<div class="w">'+e(zahl(v))+'<small>'+e(k.einheit_kurz||"")+'</small></div>'+ kurve(k.verlauf) +
    '<input type="range" min="'+lo+'" max="'+hi+'" step="'+(st>0?st:1)+'" value="'+
      Math.max(lo,Math.min(hi,v))+'" data-w="1">'};
};

BAUER.licht = function(k, w){
  var moods = [];
  try { moods = JSON.parse(w.moodList||"[]"); } catch(x){ moods = []; }
  var aktiv = [];
  try { aktiv = JSON.parse(w.activeMoods||"[]"); } catch(x){ aktiv = []; }
  var kn = '<div class="knoepfe">';
  var gezeigt = 0;
  for (var i=0;i<moods.length && gezeigt<4;i++){
    var m = moods[i]; if(!m || m.id===undefined) continue;
    var ist = aktiv.indexOf(m.id)>=0 || aktiv.indexOf(String(m.id))>=0;
    kn += '<button data-b="changeTo/'+e(m.id)+'" class="'+(ist?"stark":"")+'">'+e(m.name||m.id)+'</button>';
    gezeigt++;
  }
  if(!gezeigt){ kn += '<button data-b="on" class="stark">'+e(T.ein)+'</button>'; }
  kn += '<button data-b="changeTo/0" class="leise">'+e(T.aus)+'</button></div>';
  var text = aktiv.length ? (moods.filter(function(m){return aktiv.indexOf(m.id)>=0;})
                                  .map(function(m){return m.name;}).join(", ") || T.ein) : T.aus;
  return {klasse: (aktiv.length && !(aktiv.length===1 && (aktiv[0]===0||aktiv[0]==="0")))?"an":"",
          inhalt:'<div class="w" style="font-size:1.05rem">'+e(text)+'</div>'+kn};
};

/* Die aeltere Lichtsteuerung (LightController ohne V2).
   Sie kennt keine Stimmungsliste, sondern Szenennummern: activescene und
   sceneList. Bis 0.9.5 lief sie ueber dieselbe Kachel wie V2 und griff damit
   auf moodList/activeMoods zu - Felder, die V1 nie sendet. Die Kachel stand
   deshalb dauerhaft auf "Aus", und ihr einziger Knopf schickte changeTo/0,
   was die Befehlsliste von V1 gar nicht kennt. */
BAUER.lichtszene = function(k, w){
  var szenen = [];
  var roh = w.sceneList;
  if (typeof roh === "string" && roh !== "") {
    /* sceneList kommt als Text. Zwei Formen sind im Umlauf: eine
       JSON-Liste und eine Aufzaehlung "0=Aus,1=Hell,...". Beide werden
       gelesen; was zu keiner passt, wird uebergangen statt geraten. */
    try {
      var j = JSON.parse(roh);
      if (Array.isArray(j)) {
        szenen = j.map(function(x, i){
          return (x && typeof x === "object")
            ? {nr: (x.id!==undefined?x.id:i), name: x.name||String(i)}
            : {nr: i, name: String(x)};
        });
      }
    } catch(x) {
      roh.split(",").forEach(function(teil){
        var t = teil.split("=");
        if (t.length === 2 && /^\d+$/.test(t[0].trim())) {
          szenen.push({nr: parseInt(t[0],10), name: t[1].trim()});
        }
      });
    }
  }
  var jetzt = w.activescene;
  var kn = '<div class="knoepfe">';
  var gezeigt = 0;
  for (var i=0;i<szenen.length && gezeigt<4;i++){
    var s = szenen[i];
    var ist = String(s.nr) === String(jetzt);
    kn += '<button data-b="'+e(s.nr)+'" class="'+(ist?"stark":"")+'">'+e(s.name)+'</button>';
    gezeigt++;
  }
  if(!gezeigt){
    kn += '<button data-b="on" class="stark">'+e(T.ein)+'</button>'+
          '<button data-b="off">'+e(T.aus)+'</button>';
  }
  kn += '<button data-b="plus" class="leise">+</button>'+
        '<button data-b="minus" class="leise">&minus;</button></div>';
  var text = szenen.length
      ? (szenen.filter(function(s){return String(s.nr)===String(jetzt);})
               .map(function(s){return s.name;})[0] || tx(T.szene_nr, (jetzt==null?"–":jetzt)))
      : (jetzt==null ? "–" : tx(T.szene_nr, jetzt));
  return {klasse: (jetzt!=null && String(jetzt)!=="0")?"an":"",
          inhalt:'<div class="w" style="font-size:1.05rem">'+e(text)+'</div>'+kn};
};

BAUER.jalousie = function(k, w){
  /* position: 0 = ganz oben, 1 = ganz unten  [Structure File, Jalousie] */
  var p = w.position==null?0:Math.round(parseFloat(w.position)*100);
  var auto = an(w.autoActive);
  return {klasse:"", inhalt:
    '<div class="w">'+p+'<small>'+e(T.prozent_zu)+'</small></div>'+
    '<div class="rollo"><div class="schacht"><i style="height:'+p+'%"></i></div></div>'+
    /* Der Schieberegler fehlte bis 0.9.5, obwohl manualPosition/$wert in der
       Befehlsliste stand und der Regler-Handler ihn behandelte - der Zweig
       konnte nie ausloesen. */
    '<input type="range" min="0" max="100" step="1" value="'+p+'" data-w="1" data-art="jalousie">'+
    '<div class="knoepfe"><button data-b="FullUp">&uarr;</button>'+
    '<button data-b="stop">&#9632;</button>'+
    '<button data-b="FullDown">&darr;</button>'+
    '<button data-b="shade" class="leise">'+e(T.beschatten)+'</button>'+
    '<button data-b="'+(auto?"NoAuto":"auto")+'" class="'+(auto?"stark":"leise")+'">'+e(T.automatik)+'</button></div>'+
    (w.infoText?'<div class="u">'+e(w.infoText)+'</div>':'')};
};

BAUER.raumregler = function(k, w){
  var ist = w.tempActual, soll = w.tempTarget;
  var offen = an(w.openWindow);
  return {klasse:"", inhalt:
    '<div class="w">'+e(zahl(ist))+'<small>&deg;C</small></div>'+ kurve(k.verlauf) +
    '<div class="u">'+e(T.soll)+' '+e(zahl(soll))+'&nbsp;&deg;C'+(offen?' &middot; '+e(T.fenster_offen):'')+'</div>'+
    '<div class="knoepfe">'+
      '<button data-b="setComfortTemperature/'+(Math.round((parseFloat(soll)||20)*2-1)/2)+'">&minus;</button>'+
      '<button data-b="setComfortTemperature/'+(Math.round((parseFloat(soll)||20)*2+1)/2)+'">+</button>'+
    '</div>'};
};

BAUER.tor = function(k, w){
  /* position: 1 = offen, 0 = zu; active: -1 zu, 0 steht, 1 auf  [Structure File, Gate] */
  var p = w.position==null?0:Math.round(parseFloat(w.position)*100);
  var b = parseFloat(w.active)||0;
  var text = b>0?T.faehrt_auf:(b<0?T.faehrt_zu:(p>95?T.offen:(p<5?T.geschlossen:p+T.prozent_offen)));
  return {klasse: p>5?"an":"", inhalt:
    '<div class="w" style="font-size:1.2rem">'+e(text)+'</div>'+
    '<div class="balken"><i style="width:'+p+'%"></i></div>'+
    '<div class="knoepfe"><button data-b="open">'+e(T.auf)+'</button>'+
    '<button data-b="stop">'+e(T.stopp)+'</button><button data-b="close">'+e(T.zu)+'</button></div>'};
};

BAUER.treppenlicht = function(k, w){
  var rest = parseFloat(w.deactivationDelay);
  var text = rest===-1?T.dauernd_an:(rest>0?Math.round(rest)+" s":T.aus_klein);
  return {klasse: (rest!==0)?"an":"", inhalt:
    '<div class="w" style="font-size:1.3rem">'+e(text)+'</div>'+
    '<div class="knoepfe"><button data-b="pulse" class="stark">'+e(T.start)+'</button>'+
    '<button data-b="on">'+e(T.dauer)+'</button><button data-b="off">'+e(T.aus)+'</button></div>'};
};

/* Auswahl (Radio buttons). Die Namen der Ausgaenge stehen in den Details des
   Bausteins unter 'outputs', die Beschriftung fuer "nichts gewaehlt" unter
   'allOff' - [S] Radio, Details. Bis 0.9.5 standen hier fest die Knoepfe
   1, 2 und 3: bei einem Baustein mit acht Ausgaengen waren fuenf davon nicht
   erreichbar, und bei einem mit den IDs 1,2,5,8 zeigten zwei ins Leere.
   'next' und 'prev' gibt es seit 13.3.1.10. */
BAUER.auswahl = function(k, w){
  var a = parseInt(w.activeOutput||0,10);
  var ausg = k.ausgaenge || {};
  var ids = Object.keys(ausg);
  var kn = '<div class="knoepfe">';
  if (ids.length) {
    ids.slice(0, 6).forEach(function(id){
      kn += '<button data-b="'+e(id)+'" class="'+(String(a)===String(id)?"stark":"")+'">'+
            e(ausg[id])+'</button>';
    });
    if (ids.length > 6) {
      kn += '<button data-b="prev" class="leise">&larr;</button>'+
            '<button data-b="next" class="leise">&rarr;</button>';
    }
  } else {
    /* Ohne Namen wird NICHT geraten, wie viele Ausgaenge es gibt - dann
       bleiben nur die beiden Blaetterknoepfe und das Abwaehlen. */
    kn += '<button data-b="prev" class="leise">&larr;</button>'+
          '<button data-b="next" class="leise">&rarr;</button>';
  }
  kn += '<button data-b="reset" class="leise">'+e(k.allesaus || T.aus)+'</button></div>';
  var text = a>0 ? (ausg[String(a)] || tx(T.nr, a)) : (k.allesaus || T.aus);
  return {klasse: a>0?"an":"", inhalt:
    '<div class="w" style="font-size:1.15rem">'+e(text)+'</div>'+kn};
};

BAUER.wert = function(k, w){
  /* C9 (Durchgang 29.09.2026): zahl() gibt einen Wert, der keine Zahl ist,
     unveraendert zurueck - er ging bis 0.9.25 roh in innerHTML (gemessen:
     ein onerror lief). Jetzt ueberall e(zahl(...)), wie die Wetterzeile. */
  return {klasse:"", inhalt:'<div class="w">'+e(zahl(w.value))+
    '<small>'+e(k.einheit_kurz||"")+'</small></div>'+ kurve(k.verlauf)};
};

BAUER.zustand = function(k, w){
  var ein = an(w.active);
  /* Ein gesperrter Praesenzmelder meldet nichts mehr - das gehoert auf die
     Kachel, sonst haelt man ihn fuer defekt ([S] PresenceDetector, States
     locked und infoText). */
  var gesperrt = an(w.locked);
  return {klasse: ein?"an":"", inhalt:'<div class="w">'+e(ein?T.ja:T.nein)+'</div>'+
    (gesperrt ? '<div class="u">'+e(T.gesperrt)+(w.infoText?' · '+e(w.infoText):'')+'</div>' : '')};
};

BAUER.text = function(k, w){
  var t = w.text!=null?w.text:(w.textAndIcon!=null?w.textAndIcon:"");
  return {klasse:"", inhalt:'<div class="w" style="font-size:1.05rem;line-height:1.3">'+e(t||"–")+'</div>'};
};

/* Zaehler. totalDay und totalWeek gibt es seit Config 13.01 ([S] Meter,
   States); aeltere Bausteine liefern sie nicht - dann steht die Zeile nicht
   da, statt eine Null vorzutaeuschen. */
BAUER.zaehler = function(k, w){
  var unten = [];
  if (w.total != null && w.actual != null) { unten.push(T.summe+" "+zahl(w.total)); }
  if (w.totalDay != null) { unten.push(T.heute+" "+zahl(w.totalDay)); }
  if (w.totalWeek != null) { unten.push(T.woche+" "+zahl(w.totalWeek)); }
  return {klasse:"", inhalt:'<div class="w">'+e(zahl(w.actual!=null?w.actual:w.total))+
    '<small>'+e(k.einheit_kurz||"")+'</small></div>'+ kurve(k.verlauf) +
    (unten.length ? '<div class="u">'+e(unten.join(" · "))+'</div>' : '')};
};

BAUER.alarm = function(k, w){
  var scharf = an(w.armed);
  var stufe = parseFloat(w.level)||0;
  /* armedAt und nextLevelAt sind Unix-Zeitstempel und ersetzen seit Config
     13.0 die abgekuendigten armedDelay/nextLevelDelay ([S] Alarm, States).
     Ist der Zeitpunkt in der Zukunft, laeuft gerade eine Verzoegerung. */
  var jetzt = Math.floor(Date.now()/1000);
  var rest = 0;
  if (!scharf && w.armedAt > jetzt) { rest = w.armedAt - jetzt; }
  else if (stufe === 0 && w.nextLevelAt > jetzt) { rest = w.nextLevelAt - jetzt; }
  /* Bis 0.9.5 stand hier stufe>0?"":"" - beide Zweige leer, die Kachel bekam
     ihre Hervorhebung also nie. */
  return {klasse: stufe>0?"alarm":(scharf?"an":""), inhalt:
    '<div class="w" style="font-size:1.2rem;'+(stufe>0?"color:var(--fehl)":"")+'">'+
      e(stufe>0?T.alarm:(scharf?T.scharf:T.unscharf))+'</div>'+
    (rest>0 ? '<div class="u">'+e(tx(T.noch, Math.round(rest)))+'</div>' : '')+
    '<div class="knoepfe">'+
      (stufe>0?'<button data-b="quit" class="warn">'+e(T.quittieren)+'</button>':
        (scharf?'<button data-b="off" class="warn">'+e(T.unscharf_schalten)+'</button>':
                '<button data-b="on" class="warn">'+e(T.scharf_schalten)+'</button>'))+
    '</div>'};
};

/* Brandmelder - eine EIGENE Kachel.
   Er liefert kein 'armed'. Bis 0.9.5 lief er ueber die Alarm-Kachel, die
   genau das liest: die Kachel eines Brandmelders zeigte deshalb dauerhaft
   "unscharf" und bot einen Knopf "Scharf schalten" an, den die Befehlsliste
   (nur "quit") abwies. Falsche Beschriftung und toter Knopf an einem
   Sicherheitsgeraet. */
BAUER.brandmelder = function(k, w){
  var stufe = parseFloat(w.level)||0;
  var ursache = w.alarmCause;
  var akustisch = an(w.acousticAlarm), test = an(w.testAlarm);
  var text = stufe>0 ? T.alarm : (test ? T.test_laeuft : T.ruhig);
  var unten = [];
  if (stufe>0 && ursache!=null && ursache!=="") { unten.push(tx(T.ursache, ursache)); }
  if (akustisch) { unten.push(T.sirene); }
  return {klasse: stufe>0?"alarm":"", inhalt:
    '<div class="w" style="font-size:1.2rem;'+(stufe>0?"color:var(--fehl)":"")+'">'+e(text)+'</div>'+
    (unten.length?'<div class="u">'+e(unten.join(" · "))+'</div>':'')+
    '<div class="knoepfe">'+
      (stufe>0||akustisch
        ? '<button data-b="quit" class="warn">'+e(T.quittieren)+'</button>'
        : '<button disabled title="'+e(T.nur_quittieren)+'">'+e(T.quittieren)+'</button>')+
    '</div>'};
};

/* Farbwahl. Bis 0.9.5 stand hier "Farbwahl: bitte in der Loxone-App" - der
   Baustein war also gelistet, aber nicht bedienbar. Zwei Dinge fehlten: die
   Bedienelemente und, unbemerkt, der passende Eintrag in der Befehlsliste
   ($wert laesst nur Zahlen durch, hsv(...) waere abgewiesen worden).

   Alles hier ist aus [S] belegt, nichts geraten:
     ColorPickerV2  color = "hsv(h,s,v)" oder "temp(Helligkeit,Kelvin)"
                    Befehle hsv(...), temp(...), setBrightness/{value}
                    Details TWMin/TWMax (Vorgabe 2700/6500), pickerType
     ColorPicker    color = "hsv(...)" oder "lumitech(Helligkeit,Kelvin)"
                    Befehle hsv(...), lumitech(...), on, off

   'on'/'off' stehen nur beim aelteren ColorPicker. Beim V2 gibt es sie laut
   Dokument nicht - dort wird ueber die Helligkeit 0 ausgeschaltet. */
BAUER.farbe = function(k, w){
  var roh = String(w.color||"");
  var bef = k.befehle || [];
  var weissbefehl = bef.indexOf("$lumitech") >= 0 ? "lumitech" : "temp";
  var kannFarbe = String(k.pickertyp||"").toLowerCase() !== "tunablewhite";
  var twmin = k.twmin || 2700, twmax = k.twmax || 6500;

  var h=0, s=0, v=0, kelvin=twmin, art="";
  var m = roh.match(/^hsv\((\d+),(\d+),(\d+)\)$/i);
  if (m) { art="hsv"; h=+m[1]; s=+m[2]; v=+m[3]; }
  else {
    var t = roh.match(/^(?:temp|lumitech)\((\d+),(\d+)\)$/i);
    if (t) { art="weiss"; v=+t[1]; kelvin=+t[2]; }
  }
  /* Vorschau. Beim Weisston wird die Kelvinzahl grob in einen Farbton
     uebersetzt - warm ist gelblich, kalt blaeulich. Das ist eine Anzeige,
     keine Messung, deshalb bewusst grob. */
  var anteil = Math.max(0, Math.min(1, (kelvin - twmin) / Math.max(1, twmax - twmin)));
  var vorschau = art==="hsv"
      ? "hsl("+h+","+s+"%,"+Math.max(10,Math.min(90,v/2+10))+"%)"
      : (art==="weiss"
         ? "hsl("+Math.round(40 - anteil*20)+",100%,"+Math.max(20,Math.min(92,v/2+45))+"%)"
         : "var(--kachel2)");
  var kopf = art==="weiss" ? (kelvin+" K · "+v+"%")
           : (art==="hsv" ? (v+"%") : (roh||"–"));

  var regler = '';
  if (kannFarbe) {
    regler += '<span>'+e(T.farbe)+'</span><input type="range" min="0" max="360" step="1" value="'+h+'" data-farbe="h">'+
              '<span>'+e(T.saettigung)+'</span><input type="range" min="0" max="100" step="1" value="'+s+'" data-farbe="s">';
  }
  regler += '<span>'+e(T.hell)+'</span><input type="range" min="0" max="100" step="1" value="'+v+'" data-farbe="v">'+
            '<span>'+e(T.weiss)+'</span><input type="range" min="'+twmin+'" max="'+twmax+'" step="50" value="'+kelvin+'" data-weiss="1">';

  var kn = '<div class="knoepfe">';
  if (bef.indexOf("off") >= 0) { kn += '<button data-b="off">'+e(T.aus)+'</button>'; }
  else { kn += '<button data-dunkel="1">'+e(T.aus)+'</button>'; }
  if (bef.indexOf("on") >= 0) { kn += '<button data-b="on">'+e(T.ein)+'</button>'; }
  kn += '</div>';

  return {klasse: v>0?"an":"", inhalt:
    '<div class="w" style="font-size:1.2rem">'+e(kopf)+'</div>'+
    '<div class="farbfeld" style="background:'+vorschau+'"></div>'+
    '<div class="farbregler" data-weissbefehl="'+e(weissbefehl)+'">'+regler+'</div>'+ kn};
};

/* Szene: mehrere Befehle auf einen Druck. Sie haengt an keinem Baustein,
   deshalb hat sie keine UUID - der Endpunkt findet sie ueber die laufende
   Nummer der Kachel auf dieser Seite und prueft JEDEN Schritt einzeln. */
BAUER.szene = function(k, w){
  return {klasse:"", inhalt:
    '<div class="w" style="font-size:1.05rem">'+e(tx(T.schritte, (k.schritte||0)))+'</div>'+
    ((k.beschreibung&&k.beschreibung.length)
      ? '<div class="u">'+e(k.beschreibung.slice(0,2).join(" · "))+'</div>' : '')+
    '<div class="knoepfe"><button data-szene="1" class="stark">'+e(T.ausloesen)+'</button></div>'};
};

/* Wetter. Die Werte kommen als eigene Ereignistabelle (Kennung 7), nicht als
   Zahlenwert - deshalb steht unter w.actual kein Wert, sondern ein Objekt
   mit 'stand' und 'eintraege'. Feldnamen und Reihenfolge stammen aus
   [K] "Event-Table of Weather-States". Der Klartext zur Wetterlage kommt aus
   [S] weatherTypeTexts; fehlt er, steht die Zahl da - erfunden wird nichts. */
BAUER.wetter = function(k, w){
  var jetzt = (w.actual && w.actual.eintraege && w.actual.eintraege[0]) || null;
  var vor = (w.forecast && w.forecast.eintraege) || [];
  if (!jetzt && vor.length) { jetzt = vor[0]; }
  if (!jetzt) {
    return {klasse:"", inhalt:'<div class="u" style="margin-top:auto">'+
      e(T.keine_wetterdaten)+'</div>'};
  }
  function lage(nr){
    var t = k.wettertexte || {};
    if (t[nr] != null) { return String(t[nr]); }
    if (t[String(nr)] != null) { return String(t[String(nr)]); }
    return tx(T.lage, nr);
  }
  function windrose(grad){
    var r = String(T.windrose).split(",");
    if (r.length !== 8) { r = ["N","NO","O","SO","S","SW","W","NW"]; }
    return r[Math.round(((parseFloat(grad)||0) % 360) / 45) % 8];
  }
  /* Die Vorhersage als Reihe kleiner Saeulen: Temperatur als Hoehe,
     Niederschlag als Farbe. Keine Achsen, keine Zahlen - dafuer steht der
     aktuelle Wert gross darueber. */
  var reihe = "";
  if (vor.length > 1) {
    var temps = vor.map(function(x){ return x.temperatur; });
    var lo = Math.min.apply(null, temps), hi = Math.max.apply(null, temps);
    var spanne = (hi - lo) || 1;
    reihe = '<div style="display:flex;gap:1px;align-items:flex-end;height:26px;margin-top:6px">'+
      vor.slice(0, 24).map(function(x){
        var hoehe = 20 * (x.temperatur - lo) / spanne + 4;
        var nass = (x.niederschlag || 0) > 0.05;
        return '<div title="'+e(zahl(x.temperatur)+" °C")+'" style="flex:1;height:'+
               hoehe.toFixed(0)+'px;background:'+(nass?"var(--warn)":"var(--an)")+
               ';opacity:.75;border-radius:1px"></div>';
      }).join("") + '</div>';
  }
  return {klasse:"", inhalt:
    '<div class="w">'+e(zahl(jetzt.temperatur))+'<small>&deg;C</small></div>'+
    '<div class="u">'+e(lage(jetzt.art))+
      ' &middot; '+e(tx(T.gefuehlt, zahl(jetzt.gefuehlt)))+'&nbsp;&deg;C'+
      ' &middot; '+e(tx(T.rf, zahl(jetzt.feuchte,0)))+'</div>'+
    '<div class="u">'+e(tx(T.wind, zahl(jetzt.wind)))+' '+e(tx(T.wind_aus, windrose(jetzt.windrichtung)))+
      ' &middot; '+e(zahl(jetzt.niederschlag))+'&nbsp;mm'+
      ' &middot; '+e(zahl(jetzt.druck,0))+'&nbsp;hPa</div>'+ reihe};
};

/* Zeitschaltuhr. Die Eintraege kommen als Tageszeit-Ereignistabelle
   (Kennung 4) unter 'entriesAndDefaultValue'; nFrom und nTo sind Minuten
   seit Mitternacht [K] "Event-Table of Daytimer-States". */
BAUER.tageszeit = function(k, w){
  var d = w.entriesAndDefaultValue || {};
  var eintraege = d.eintraege || [];
  function uhr(min){
    var m = Math.max(0, parseInt(min, 10) || 0);
    return ("0"+Math.floor(m/60)).slice(-2)+":"+("0"+(m%60)).slice(-2);
  }
  var jetzt = new Date().getHours()*60 + new Date().getMinutes();
  var aktiv = eintraege.some(function(x){ return jetzt >= x.von && jetzt < x.bis; });
  /* Ein Tagesbalken: 24 Stunden von links nach rechts, die Eintraege als
     Abschnitte. Das ist auf einen Blick lesbar, eine Liste von Uhrzeiten
     nicht. */
  var balken = eintraege.slice(0, 12).map(function(x){
    var l = 100 * x.von / 1440, b = 100 * Math.max(0, x.bis - x.von) / 1440;
    return '<i style="position:absolute;left:'+l.toFixed(2)+'%;width:'+b.toFixed(2)+
           '%;top:0;bottom:0;background:var(--an);opacity:.65"></i>';
  }).join("");
  var wert = w.value;
  return {klasse: aktiv?"an":"", inhalt:
    '<div class="w" style="font-size:1.2rem">'+
      e(wert==null ? (aktiv?T.aktiv_klein:T.aus_klein) : zahl(wert))+'</div>'+
    '<div style="position:relative;height:12px;border-radius:4px;background:var(--kachel2);'+
      'overflow:hidden;margin-top:6px">'+balken+
      '<i style="position:absolute;left:'+(100*jetzt/1440).toFixed(2)+
      '%;top:0;bottom:0;width:2px;background:var(--text);opacity:.8"></i></div>'+
    '<div class="u">'+(eintraege.length
        ? e(eintraege.slice(0,2).map(function(x){ return uhr(x.von)+"–"+uhr(x.bis); }).join(", ")
            + (eintraege.length>2 ? " …" : ""))
        : e(T.keine_eintraege))+'</div>'+
    (w.override ? '<div class="u">'+e(tx(T.handbetrieb, zahl(w.override,0)))+'</div>' : '')};
};

/* 0.9.49: Abfahrt. Die Kachel haengt an keinem Baustein; ihre Werte kommen aus den Haus-Themen des
   Abfahrts-Assistenten (ABFAHRT, einmal je Seite). Ob sie frisch sind, entscheidet der LoxBerry mit seiner
   Uhr, nicht dieses Tablet: "schweigt" kommt ohne Werte, damit nie ein alter Wert als frischer dasteht. */
BAUER.abfahrt = function(k, w){
  var a = ABFAHRT || {lage: "nie"};
  function leise(t){ return {klasse:"", inhalt:'<div class="u" style="margin-top:auto">'+e(t)+'</div>'}; }
  if (a.lage === "aus") { return leise(T.abfahrt_aus); }
  if (a.lage === "schweigt") {
    return {klasse:"fehlt", inhalt:'<div class="u" style="margin-top:auto">'+
      e(tx(T.abfahrt_schweigt, a.seit || "?"))+'</div>'};
  }
  if (a.lage !== "frisch") { return leise(a.leser === "aus" ? T.abfahrt_leser : T.abfahrt_nie); }
  var m = parseInt(a.in_min, 10);
  var gross = (isNaN(m) || m < 0)
    ? '<div class="w" style="font-size:1.05rem">'+e(T.abfahrt_keine)+'</div>'
    : (m === 0 ? '<div class="w" style="font-size:1.2rem">'+e(T.abfahrt_jetzt)+'</div>'
               : '<div class="w">'+e(String(m))+'<small>'+e(T.abfahrt_min)+'</small></div>');
  function km(v){ var z = parseInt(v, 10); return (isNaN(z) || z < 0) ? T.abfahrt_ohne : z + " km"; }
  var zeilen = '<div class="u">'+e(tx(T.abfahrt_strecke, km(a.strecke_km)))+' &middot; '+
               e(tx(T.abfahrt_bedarf, km(a.bedarf_km)))+'</div>';
  (a.fahrzeuge || []).slice(0, 4).forEach(function(f){
    var teile = [String(f.name)];
    if (f.km !== null && f.km !== undefined) { teile.push(f.km + " km"); }
    teile.push(f.reicht === 1 ? T.abfahrt_reicht : (f.reicht === 0 ? T.abfahrt_reicht_nicht : T.abfahrt_ohne));
    zeilen += '<div class="u">'+e(teile.join(" \u2013 "))+'</div>';
  });
  var warn = a.ladewarnung === 1;
  if (warn) { zeilen += '<div class="u"><b>'+e(T.abfahrt_warnung)+'</b></div>'; }
  if (a.unlesbar && a.unlesbar.length) {
    zeilen += '<div class="u">'+e(tx(T.abfahrt_unlesbar, a.unlesbar.join(", ")))+'</div>';
  }
  return {klasse: warn ? "ladewarn" : "", inhalt: gross + zeilen};
};

/* 0.9.50: Textbefehl. Die Kachel haengt an keinem Baustein und hat keinen Zustand; sie zeigt den Namen des
   freigegebenen Textbefehls und den Echo (leer = Standardgeraet von Alexa NG). Ohne den Haken im Reiter Einstellungen
   steht statt des Knopfes ein Satz. */
BAUER.textbefehl = function(k, w){
  if (!k.bereit) { return {klasse:"", inhalt:'<div class="u" style="margin-top:auto">'+e(T.tb_aus)+'</div>'}; }
  return {klasse:"", inhalt:
    '<div class="u">'+e((k.textbefehl||"")+(k.geraet ? " · "+k.geraet : ""))+'</div>'+
    '<div class="knoepfe"><button data-textbefehl="1" class="stark">'+e(T.ausloesen)+'</button></div>'};
};

var SB = {};
BAUER.schaubild = function(k, w){
  var s = SB[k.quelle+"/"+k.teil];
  if (!s) { return {klasse:"sbk", inhalt:'<div class="u" style="margin-top:auto">'+e(T.sb_laedt)+'</div>'}; }
  if (!s.ok) { return {klasse:"sbk", inhalt:'<div class="u" style="margin-top:auto;white-space:normal">'+e(s.meldung||T.sb_weg)+'</div>'}; }
  return {klasse:"sbk", inhalt:(s.stand ? '<div class="u">'+e(s.stand)+'</div>' : '')+
    '<div class="sbd<?= $dunkel ? ' theme-dark' : '' ?>"><div class="sb'+(s.alt ? ' sb-alt' : '')+'">'+s.html+'</div></div>'};
};
function sb_holen(){
  if (document.visibilityState !== "visible") { return; }
  DATEN.kacheln.forEach(function(k, i){
    if (k.kachel !== "schaubild") { return; }
    fetch(BASIS+"&aktion=schaubild&seite="+encodeURIComponent(SEITE)+"&kachel="+i, {cache:"no-store"})
    .then(function(a){ return a.json(); })
    .catch(function(){ var s = SB[k.quelle+"/"+k.teil]; if (s) { s.alt = 1; } return s || {ok:0}; })
    .then(function(d){ if (d) { SB[k.quelle+"/"+k.teil] = d; zeichnen(); } });
  });
}

/* Bild so hoch wie die Kachel, nie unter 90 Punkte; reicht das nicht, laesst sich blaettern. */
function sb_passen(d){
  var a = d.querySelector(".sbd"), s = a && a.firstChild, f = s && s.querySelectorAll(".sb-flaeche,.sb-fluss");
  if (!f || f.length !== 1) { return; }
  var h = f[0].offsetHeight + a.clientHeight - s.offsetHeight - 14;
  s.style.setProperty("--sbh", Math.max(90, h)+"px");
  if (h > 90 && a.scrollHeight > a.clientHeight) { s.style.setProperty("--sbh", Math.max(90, h + a.clientHeight - a.scrollHeight)+"px"); }
}

BAUER.generisch = function(k, w){
  var zeilen = [];
  for (var n in w) { if(Object.prototype.hasOwnProperty.call(w,n)) {
    zeilen.push('<div class="u">'+e(n)+': <b>'+e(typeof w[n]==="number"?zahl(w[n]):w[n])+'</b></div>');
  } }
  if (!zeilen.length) zeilen.push('<div class="u">'+e(T.keine_werte)+'</div>');
  return {klasse:"", inhalt:'<div style="margin-top:auto">'+zeilen.slice(0,4).join("")+'</div>'};
};

BAUER.fehlt = function(k, w){
  return {klasse:"fehlt", inhalt:
    '<div class="u" style="margin-top:auto">'+e(T.fehlt)+'</div>'};
};

/* ---------- Zeichnen ---------- */
/* Aus der Loxone-Formatangabe die reine Einheit machen.
 *
 * Loxone schreibt das Format eines Analogwerts als printf-Angabe: "%.1f kWh",
 * "%.0f Liter", "%.1f %%". Auf der Kachel steht die Zahl schon formatiert
 * daneben - hier wird nur der Rest gebraucht.
 *
 * Am Geraet gemessen (07.09.2026, 196 Kacheln mit Einheit an einer echten
 * Anlage) hatte die erste Fassung zwei Luecken:
 *
 *   "%.1f %%"  ->  "%%"      falsch, 8 Kacheln: auf dem Tablet stand
 *                            "64,0 %%" statt "64,0 %". '%%' ist die
 *                            printf-Maskierung EINES Prozentzeichens.
 *   "<v.u>"    ->  "<v.u>"   falsch, 1 Kachel: das ist Loxones Platzhalter
 *                            fuer die Einheit, kein Text zum Anzeigen.
 *
 * Beides fiel nicht auf, weil es keine Formatangabe ohne Einheit betrifft
 * und die Zeichenkette kurz genug fuer die Laengenschranke unten ist.
 * Die Schranke faengt nur Ueberlanges ab, nicht Falsches.
 */
function einheit_kurz(f){
  if(!f) return "";
  var m = String(f)
    .replace(/<v[^>]*>/g, "")          /* Platzhalter <v>, <v.1>, <v.u> */
    .replace(/%[\d.]*[a-zA-Z]/g, "")   /* Formatangabe %.1f, %.0f, %d   */
    .replace(/%%/g, "%")               /* maskiertes Prozentzeichen     */
    .replace(/&deg;/g, "°")
    .trim();
  return m.length>6?"":m;
}

function zeichnen(){
  var raster = document.getElementById("raster"), rollen = {};
  raster.querySelectorAll(".sbd").forEach(function(x){ rollen[x.closest(".k").dataset.i] = x.scrollTop; });
  raster.innerHTML = "";
  DATEN.kacheln.forEach(function(k, i){
    k.einheit_kurz = einheit_kurz(k.einheit);
    var f = BAUER[k.kachel] || BAUER.generisch;
    var r;
    try { r = f(k, k.werte||{}); }
    catch(x){ r = {klasse:"", inhalt:'<div class="u">'+e(T.nicht_darstellbar)+'</div>'}; }
    var g = (k.groesse||"1x1").split("x");
    var d = document.createElement("div");
    d.className = "k "+(r.klasse||"");
    d.style.gridColumn = "span "+Math.max(1,Math.min(6,parseInt(g[0],10)||1));
    d.style.gridRow = "span "+Math.max(1,Math.min(3,parseInt(g[1],10)||1));
    d.dataset.i = i;
    /* Gesichert und nur-lesend werden SICHTBAR gemacht und die Knoepfe
       abgeschaltet. Bis 0.9.5 lieferte der Endpunkt beide Merkmale mit, und
       die Anzeige wertete keines aus: ein gesicherter Baustein bekam volle
       Knoepfe, die dann am Miniserver scheiterten. */
    var marke = "";
    if (k.gesichert) { marke = '<span class="marke" title="'+e(T.marke_gesichert)+'">&#128274;</span>'; }
    else if (k.nurlesen) { marke = '<span class="marke" title="'+e(T.marke_nurlesen)+'">&#128065;</span>'; }
    d.innerHTML = '<div class="t">'+e(k.titel)+'</div>'+ marke + r.inhalt;
    /* S8 (0.9.26): das Symbol als <img>, NIE inline ins DOM - ein SVG mit
       Skript fuehrt in einem img nichts aus. Die Adresse ist der Endpunkt
       hinter demselben Token (aktion=symbol). Laedt es nicht, verschwindet
       es wieder, statt als kaputtes Bild dazustehen. */
    if (k.symbol) {
      var sy = document.createElement("img");
      sy.className = "sym";
      sy.alt = "";
      sy.setAttribute("aria-hidden", "true");
      sy.onerror = function(){ if (this.parentNode) { this.parentNode.removeChild(this); } };
      sy.src = BASIS + "&aktion=symbol&name=" + encodeURIComponent(k.symbol);
      var tt = d.querySelector(".t");
      if (tt) { tt.insertBefore(sy, tt.firstChild); }
    }
    /* Das Schloss bleibt stehen, auch wenn geschaltet werden darf - man soll
       sehen, dass der Baustein gesichert ist. Gesperrt wird nur, was wirklich
       nicht geht. */
    if (k.gesperrt) {
      d.querySelectorAll("button[data-b],button[data-szene],button[data-textbefehl],button[data-dunkel],input[type=range]")
       .forEach(function(el){ el.disabled = true; });
    }
    raster.appendChild(d);
    sb_passen(d);
    if (rollen[i]) { d.querySelector(".sbd") && (d.querySelector(".sbd").scrollTop = rollen[i]); }
  });
}

/* Kurzes Ruetteln beim Antippen.
   Auf einem Tablet ohne Tastenklick fehlt die Rueckmeldung, dass ein Druck
   angekommen ist - und wer nichts spuert, drueckt ein zweites Mal. 40 ms sind
   ein Antippen, kein Alarm.
   navigator.vibrate gibt es nur auf Android und nur nach einer Nutzeraktion;
   fehlt es, passiert einfach nichts. Wer es nicht will, schaltet es in den
   Einstellungen ab. */
function ruetteln(){
  if (!KONF.haptik) { return; }
  try { if (navigator.vibrate) { navigator.vibrate(40); } } catch(e){}
}

function kachel_von(el){
  var kachel = el.closest ? el.closest(".k") : null;
  if(!kachel) return null;
  var i = parseInt(kachel.dataset.i,10);
  return isNaN(i) ? null : {i:i, k:DATEN.kacheln[i], el:kachel};
}

document.addEventListener("click", function(ev){
  /* Die Beruehrung, die das Ruhebild weggenommen hat, schaltet nicht mit.
     Die Sperre steht HIER und nicht als eigener Zuhoerer in der einfangenden
     Phase: ein stopPropagation() am document haelt auch die Blasenphase
     desselben Objekts an und traf damit den Vollbild-Zuhoerer und den
     PIN-Dialog gleich mit. Ein Wandtablet brauchte dann zwei Beruehrungen,
     bis es in den Vollbildmodus ging. */
  if (Date.now() < ruhe_sperre_bis) { return; }
  var ziel = ev.target;
  var b = ziel.closest ? ziel.closest("button") : null;
  if(!b || b.disabled) return;
  var kk = kachel_von(b);
  if(!kk || !kk.k) return;
  if (b.dataset.szene) { ruetteln(); szene_ausloesen(kk.i); return; }
  if (b.dataset.textbefehl) { ruetteln(); textbefehl_ausloesen(kk.i, b); return; }
  if (b.dataset.dunkel) {
    /* Der ColorPickerV2 kennt laut Dokument kein 'off' - ausgeschaltet wird
       ueber die Helligkeit 0, Farbton und Saettigung bleiben stehen. */
    ruetteln();
    var fh = kk.el.querySelector('[data-farbe="h"]');
    var fs = kk.el.querySelector('[data-farbe="s"]');
    senden(kk.k.uuid, "hsv("+(fh?fh.value:0)+","+(fs?fs.value:0)+",0)");
    return;
  }
  if (b.dataset.b === undefined) return;
  ruetteln();
  senden(kk.k.uuid, b.dataset.b);
});

document.addEventListener("change", function(ev){
  /* Dieselbe Sperre wie beim Klick - siehe dort. */
  if (Date.now() < ruhe_sperre_bis) { return; }
  var s = ev.target;
  if(!s || s.type!=="range" || s.disabled) return;
  var kk = kachel_von(s);
  if(!kk || !kk.k) return;

  /* Farbregler. Farbton, Saettigung und Helligkeit gehoeren zusammen und
     ergeben EINEN hsv-Befehl. Der Weissregler ist ein eigener Befehl -
     temp(...) beim ColorPickerV2, lumitech(...) beim aelteren ColorPicker;
     welcher, sagt die Befehlsliste des Bausteins, nicht eine Vermutung. */
  if (s.dataset.weiss) {
    var vv = kk.el.querySelector('[data-farbe="v"]');
    var kasten = kk.el.querySelector('.farbregler');
    var wort = (kasten && kasten.dataset.weissbefehl) || "temp";
    senden(kk.k.uuid, wort+"("+(vv?vv.value:100)+","+s.value+")");
    return;
  }
  if (s.dataset.farbe) {
    var h = kk.el.querySelector('[data-farbe="h"]');
    var sa = kk.el.querySelector('[data-farbe="s"]');
    var v = kk.el.querySelector('[data-farbe="v"]');
    /* Nur-Weisston-Bausteine (pickerType TunableWhite) haben keinen
       Farbregler - dort bedeutet der Helligkeitsregler den Weissbefehl. */
    if (!h) {
      var kasten2 = kk.el.querySelector('.farbregler');
      var wort2 = (kasten2 && kasten2.dataset.weissbefehl) || "temp";
      var kw = kk.el.querySelector('[data-weiss="1"]');
      senden(kk.k.uuid, wort2+"("+(v?v.value:0)+","+(kw?kw.value:2700)+")");
      return;
    }
    senden(kk.k.uuid, "hsv("+h.value+","+(sa?sa.value:0)+","+(v?v.value:0)+")");
    return;
  }
  if (!s.dataset.w) return;

  /* Was der Wert genau bedeutet, haengt am Typ. Deshalb wird hier NICHT
     geraten, sondern die Befehlsliste des Bausteins befragt. */
  var bef = kk.k.befehle || [];
  if (s.dataset.art === "jalousie" || kk.k.kachel === "jalousie") {
    senden(kk.k.uuid, "manualPosition/"+s.value);
  } else if (bef.indexOf("$wert")>=0) {
    senden(kk.k.uuid, s.value);
  } else {
    senden(kk.k.uuid, s.value);
  }
});

/* ---------- Stoerungsband ---------- */
(function(){
  var band = document.createElement("div");
  band.id = "stoerband";
  band.setAttribute("role", "status");
  document.body.appendChild(band);
})();

/* ---------- Werte holen ---------- */
var fehlversuche = 0;
var letzte_tafel_nr = (DATEN.tafel && DATEN.tafel.nr) || 0;
var letzte_ziel_nr = (DATEN.tafel_ziel && DATEN.tafel_ziel.nr) || 0;

function uebernehmen(d){
  fehlversuche = 0;
  DATEN.kacheln.forEach(function(k){
    if(d.werte && d.werte[k.uuid]) k.werte = d.werte[k.uuid];
    if(d.verlauf && d.verlauf[k.uuid]) k.verlauf = d.verlauf[k.uuid];
  });
  /* 'wetter' steht nur in der Nutzlast, wenn das Ruhebild es braucht. Ist es
     nicht dabei, bleibt der letzte Stand stehen - er waere sonst bei jedem
     Takt weg und das Ruhebild fluechtig leer. */
  if (d.wetter !== undefined && d.wetter !== null) { WETTER = d.wetter; }
  /* 0.9.49: die Kachel Abfahrt - steht nur in der Nutzlast, wenn die Seite eine traegt. */
  if (d.abfahrt !== undefined && d.abfahrt !== null) { ABFAHRT = d.abfahrt; }
  zeichnen();
  stand_zeigen(d);
  if (d.tafel) { tafel_befolgen(d.tafel); }
  /* Der Befehl an genau diese Tafel nach dem an alle: das Genauere gewinnt. */
  if (d.tafel_ziel) { ziel_befolgen(d.tafel_ziel); }
  if (d.ansage) { ans_annehmen(d.ansage); }
  if (ruhe_an) { ruhe_fuellen(); }
}

function werte_holen(){
  fetch(BASIS+"&aktion=werte&seite="+encodeURIComponent(SEITE), {cache:"no-store"})
  .then(function(a){ return a.json(); })
  .then(uebernehmen)
  .catch(function(){
    fehlversuche++;
    stand_zeigen(null);
  });
}

/* Werte geschoben statt abgefragt.
   Faellt der Strom aus (kein EventSource, Zwischenstation puffert, Endpunkt
   antwortet nicht), wird auf die Abfrage im Takt zurueckgefallen UND das
   angezeigt - sonst wird aus dem Ersatz unbemerkt der Normalfall. */
var strom = null, taktgeber = null, ersatzweg = false;

function abfrage_starten(){
  if (taktgeber) { return; }
  taktgeber = setInterval(werte_holen, TAKT);
  werte_holen();
}

function strom_starten(){
  if (!("EventSource" in window)) { ersatzweg = true; abfrage_starten(); return; }
  try {
    strom = new EventSource(BASIS+"&aktion=strom&seite="+encodeURIComponent(SEITE));
  } catch(x) { ersatzweg = true; abfrage_starten(); return; }
  strom.onmessage = function(ev){
    try { uebernehmen(JSON.parse(ev.data)); } catch(x){}
  };
  strom.onerror = function(){
    /* EventSource verbindet von selbst neu; der Endpunkt beendet den Lauf
       ohnehin nach fuenf Minuten. Erst wenn das mehrfach scheitert, wird
       umgeschaltet. */
    fehlversuche++;
    stand_zeigen(null);
    if (fehlversuche >= 3 && !ersatzweg) {
      ersatzweg = true;
      try { strom.close(); } catch(x){}
      strom = null;
      blase(T.schub_fehl, true);
      abfrage_starten();
    }
  };
}

function stoerung(an, text){
  document.body.classList.toggle("gestoert", !!an);
  var band = document.getElementById("stoerband");
  if(band) band.textContent = text || "";
}

function stand_zeigen(d){
  var p = document.getElementById("punkt");
  var t = document.getElementById("stand");
  var weg = ersatzweg ? " – "+T.ersatzweg : "";
  if(!d){
    p.className = "punkt tot";
    t.textContent = tx(T.lb_antwortet_nicht, fehlversuche)+weg;
    /* Erst nach dem ZWEITEN Fehlversuch abdunkeln. Ein einzelner Aussetzer
       - ein WLAN-Paket, das verloren geht - ist Alltag; das Tablet soll
       deswegen nicht bei jedem Takt aufblinken. */
    stoerung(fehlversuche >= 2, T.band_lb);
    return;
  }
  /* O11 (Durchgang 29.09.2026): ueber der Frist aus Entscheidung 4 dunkelt
     die Tafel ab und zeigt das Stoerband. Bis 0.9.25 stand dann nur die
     kleine Zeile "Die Werte sind 7205 Sekunden alt", und die Kachel "Ein"
     leuchtete in voller Farbe (gemessen, Befund 11 des Oberflaechen-
     Pruefers). Ohne Abbild (Alter -1) ebenso. */
  var frist = (d.frist > 0) ? d.frist : 90;
  if(d.alter == null || d.alter < 0){
    p.className = "punkt tot";
    t.textContent = T.keine_werte_da+weg;
    stoerung(true, T.band_keine);
    return;
  }
  if(d.alter > frist){
    p.className = "punkt tot";
    t.textContent = tx(T.werte_zu_alt, d.alter, frist)+weg;
    stoerung(true, tx(T.band_alt, d.alter));
    return;
  }
  if(!d.ok){
    p.className = "punkt tot";
    t.textContent = T.keine_ms;
    stoerung(true, T.band_ms);
    return;
  }
  if(d.alter > 60){
    p.className = "punkt alt";
    t.textContent = tx(T.werte_alt, d.alter)+weg;
    /* Alte Werte innerhalb der Frist sind noch keine Stoerung - sie werden
       nur benannt. */
    stoerung(false);
    return;
  }
  p.className = "punkt gut";
  t.textContent = T.verbunden+(d.weg==="http"?" – "+T.ueber_http:"")+"."+weg;
  stoerung(false);
}

/* ---------- Steuerung durch Loxone ----------
   Der Miniserver legt seinen Wunsch ueber den Endpunkt ab; hier wird er beim
   naechsten Takt befolgt. Nur eine NEUE laufende Nummer loest etwas aus -
   sonst spraenge die Seite bei jedem Takt erneut um und waere nicht mehr
   bedienbar. */
var hand_hell = null;
/* Zwei sehr verschiedene Dinge stehen in hand_hell: eine ANSAGE aus Loxone
   und die Fuenf-Minuten-Gnade nach einer Beruehrung. Der Eco-Modus darf die
   Gnade beenden, die Ansage nicht - also wird vermerkt, woher der Wert kam. */
var hand_von_beruehrung = false;
/* 0.9.42 (DB-1): ein Seitenwechsel laedt die Seite neu. Das nimmt eine laufende Ansage und die Warteschlange mit, und sie
   kaemen nie wieder (ans_gesehen). Bis 0.9.41 schaltete die Tafel trotzdem sofort. Jetzt wartet der Wechsel, bis die
   Ansagen durch sind, hoechstens zwei Minuten. Die Tonfreigabe rettet das nicht: der Browser verlangt auf jeder neu
   geladenen Seite ein neues Tippen. */
var seite_wunsch = "", seite_wunsch_seit = 0;
function ans_beschaeftigt(){ return !!(ans_q && (ans_laeuft || ans_q.length)); }
function seite_aufrufen(ziel){
  location.href = "?token="+encodeURIComponent(<?= json_encode($ist, $db_jf) ?>)
                + "&seite="+encodeURIComponent(ziel) + ANHANG;
}
function seite_wechseln(ziel){
  if (ans_beschaeftigt()) {
    if (!seite_wunsch) { seite_wunsch_seit = Date.now(); }
    seite_wunsch = ziel;
    return;
  }
  seite_aufrufen(ziel);
}
setInterval(function(){
  if (seite_wunsch && (!ans_beschaeftigt() || Date.now() - seite_wunsch_seit > 120000)) {
    var ziel = seite_wunsch;
    seite_wunsch = "";
    seite_aufrufen(ziel);
  }
}, 1000);
function tafel_befolgen(t){
  if (!t || !t.nr || t.nr <= letzte_tafel_nr) { return; }
  letzte_tafel_nr = t.nr;
  tafel_anwenden(t);
}
function ziel_befolgen(t){
  if (!t || !t.nr || t.nr <= letzte_ziel_nr) { return; }
  letzte_ziel_nr = t.nr;
  tafel_anwenden(t);
}
function tafel_anwenden(t){
  if (t.hell >= 0) { hand_hell = t.hell; hand_von_beruehrung = false; schleier_setzen(); }
  /* "wach" heisst wach: das hebt auch den Eco-Modus auf, und seine Frist
     laeuft von vorn an - sonst kaeme er eine Sekunde spaeter zurueck. */
  if (t.wach === 1) {
    hand_hell = null; hand_von_beruehrung = false; wach();
    eco_wegnehmen(); eco_frist_neu(); schleier_setzen();
  }
  /* -1 heisst "nichts gesagt" - nur 0 und 1 schalten. Nach dem Wegnehmen
     laeuft die Frist wieder an: sonst waere das Ruhebild nach einem einzigen
     '&ruhe=0' aus Loxone stillgelegt, bis ein Mensch das Tablet beruehrt -
     die Vorlage verspricht daneben "Ohne diesen Befehl kommt es von selbst".
     Die 700-ms-Klicksperre gilt hier nicht: es war keine Beruehrung im
     Spiel, und der naechste Druck soll sofort schalten koennen. */
  if (t.ruhe === 1) { ruhe_zeigen(); }
  if (t.ruhe === 0) { ruhe_sperre_bis = 0; ruhe_wegnehmen(); ruhe_frist_neu(); }
  if (t.seite && t.seite !== SEITE) { seite_wechseln(t.seite); }
  else if (t.seite) { seite_wunsch = ""; }
}

/* ---------- Nachtabsenkung ---------- */
function minuten(hhmm){
  var m = String(hhmm||"").match(/^(\d{1,2}):(\d{2})$/);
  return m ? (parseInt(m[1],10)*60 + parseInt(m[2],10)) : -1;
}
function ist_nacht(){
  var von = minuten(KONF.nacht_von), bis = minuten(KONF.nacht_bis);
  if (von < 0 || bis < 0 || von === bis) { return false; }
  var jetzt = new Date().getHours()*60 + new Date().getMinutes();
  /* Ueber Mitternacht hinweg: 22:30 bis 06:00 heisst "spaet ODER frueh". */
  return (von < bis) ? (jetzt >= von && jetzt < bis) : (jetzt >= von || jetzt < bis);
}
function schleier_setzen(){
  var el = document.getElementById("nachtschleier");
  if (!el) { return; }
  /* Drei Quellen, und die Reihenfolge ist eine Entscheidung:
       - Eine Ansage aus Loxone (oder die Gnade nach einer Beruehrung) steht
         ueber allem. Wer ausdruecklich etwas sagt, wird nicht ueberstimmt.
       - Sonst gilt der DUNKLERE von Nacht und Eco. Beide sagen "jetzt soll es
         dunkel sein"; die schaerfere Aussage gewinnt. Der hellere zu nehmen
         hiesse, die Nacht durch Untaetigkeit aufzuhellen. */
  var hell;
  if (hand_hell !== null) {
    hell = hand_hell;
  } else {
    hell = 100;
    if (ist_nacht()) { hell = Math.min(hell, KONF.nacht_hell); }
    if (eco_an)      { hell = Math.min(hell, KONF.eco_hell); }
  }
  el.style.opacity = String(Math.max(0, Math.min(1, (100 - hell) / 100)));
  el.style.pointerEvents = hell <= 0 ? "auto" : "none";
}
/* Eine Beruehrung hebt die Absenkung fuer fuenf Minuten auf - wer nachts vor
   dem Tablet steht, will es lesen koennen. */
document.addEventListener("pointerdown", function(){
  if (hand_hell === null && !ist_nacht()) { return; }
  hand_hell = 100;
  hand_von_beruehrung = true;
  schleier_setzen();
  clearTimeout(window._nachtfrist);
  window._nachtfrist = setTimeout(function(){
    hand_hell = null; hand_von_beruehrung = false; schleier_setzen();
  }, 300000);
}, true);
setInterval(schleier_setzen, 30000);

/* ---------- Eco-Modus ----------

   Die dritte Absenkung - und die einzige, die nach der BERUEHRUNG geht statt
   nach der Uhr. Die Loxone-App trennt dieselben drei Dinge: der Ambient-Modus
   gestaltet die Tafel, der Bildschirmschoner tritt an ihre Stelle, und Eco
   senkt sie ab, wenn niemand da ist. Die Kacheln bleiben dabei STEHEN und
   bleiben ablesbar - das ist der Unterschied zum Ruhebild.

   Beide koennen nebeneinander laufen: das Ruhebild liegt unter dem Schleier,
   ein abgesenktes Ruhebild ist also kein Widerspruch, sondern der Fall
   "lange niemand da". */
var eco_an = false, eco_frist = null;
function eco_moeglich(){ return KONF.eco_nach > 0; }
function eco_zeigen(){
  if (!eco_moeglich() || eco_an) { return; }
  eco_an = true;
  /* Die Gnade nach einer Beruehrung ist jetzt vorbei. Ohne das haette eine
     Beruehrung um Mitternacht den Eco-Modus fuer fuenf Minuten stillgelegt -
     bei einer Eco-Frist von 60 s waere die Gnade die laengere Aussage
     gewesen, und der Eco-Modus haette nachts nie gegriffen. Eine Ansage aus
     Loxone bleibt unangetastet. */
  if (hand_von_beruehrung) { hand_hell = null; hand_von_beruehrung = false; }
  schleier_setzen();
}
function eco_wegnehmen(){
  if (!eco_an) { return; }
  eco_an = false;
  schleier_setzen();
}
function eco_frist_neu(){
  if (!eco_moeglich()) { return; }
  clearTimeout(eco_frist);
  eco_frist = setTimeout(eco_zeigen, KONF.eco_nach * 1000);
}
if (eco_moeglich()) {
  /* Eigene Lauscher statt eines Eingriffs in die bestehenden. Das ist hier
     erlaubt: stopPropagation des Ruhebilds haelt Lauscher auf ANDEREN Knoten
     auf, nicht die auf demselben - dieser laeuft also auch bei der
     Beruehrung, die das Ruhebild wegnimmt. */
  document.addEventListener("pointerdown", function(){ eco_wegnehmen(); eco_frist_neu(); }, true);
  document.addEventListener("keydown",     function(){ eco_wegnehmen(); eco_frist_neu(); }, true);
  document.addEventListener("visibilitychange", function(){
    if (document.visibilityState === "visible") { eco_wegnehmen(); eco_frist_neu(); }
  });
  eco_frist_neu();
}

/* ---------- Seitenrotation ---------- */
var letzte_beruehrung = 0;
document.addEventListener("pointerdown", function(){ letzte_beruehrung = Date.now(); }, true);
if (KONF.rotation > 0 && LISTE.length > 1) {
  setInterval(function(){
    /* Nicht weiterblaettern, solange jemand bedient: das Tablet unter der
       Hand umzuschalten ist der sicherste Weg zu einem Fehlgriff. */
    if (Date.now() - letzte_beruehrung < 60000) { return; }
    /* Und nicht, solange das Ruhebild aufliegt: ein Seitenwechsel laedt die
       Seite neu, das Ruhebild waere weg und kaeme nach der Wartezeit wieder -
       ein Tablet, das sich nachts von selbst hell schaltet. */
    if (ruhe_an) { return; }
    /* 0.9.42 (DB-1): und nicht, solange eine Ansage laeuft oder wartet. */
    if (ans_beschaeftigt() || seite_wunsch) { return; }
    var i = 0;
    for (var n=0; n<LISTE.length; n++) { if (LISTE[n].schluessel === SEITE) { i = n; break; } }
    var naechste = LISTE[(i+1) % LISTE.length].schluessel;
    if (naechste && naechste !== SEITE) {
      location.href = "?token="+encodeURIComponent(<?= json_encode($ist, $db_jf) ?>)
                    + "&seite="+encodeURIComponent(naechste) + ANHANG;
    }
  }, KONF.rotation * 1000);
}

/* ---------- Wandtablet-Kleinigkeiten ---------- */
var sperre = null;
/* 0.9.40: Ton und letzte Ansage reisen mit melden(); die Werte stehen im Block Ansagen weiter unten. */
/* 0.9.39: bis 0.9.38 brach wach() ohne navigator.wakeLock still ab. Browser geben den Wake Lock nur in einer sicheren
   Umgebung (HTTPS oder localhost); am iPad 10. Generation ueber http:// gemessen: wakeLock fehlt, isSecureContext false.
   Jetzt kennt die Tafel ihren Stand: "aus" (Einstellung), "offen" (noch keine Antwort), "ok", "fehlt", "abgelehnt". */
var wl_lage = KONF.wach ? "offen" : "aus";
var melde_bereit = false;
var hinweis_weg = false;
try { hinweis_weg = localStorage.getItem("db_tafel_wachhinweis") === "weg"; } catch(x){}
function wl_setzen(lage){
  if (wl_lage === lage) { return; }
  wl_lage = lage;
  wach_hinweis();
  melden();
}
function wach(){
  if(!KONF.wach) return;
  if(!("wakeLock" in navigator)) { wl_setzen("fehlt"); return; }
  navigator.wakeLock.request("screen").then(function(s){ sperre=s; wl_setzen("ok"); }).catch(function(){ wl_setzen("abgelehnt"); });
}
function wach_hinweis(){
  var el = document.getElementById("wachhinweis");
  if (!el) { return; }
  var text = "";
  if (NAME_FALSCH) { text = T.name_falsch; }
  else if (!hinweis_weg && (wl_lage === "fehlt" || wl_lage === "abgelehnt")) { text = T.wach_hinweis; }
  el.textContent = text;
  el.hidden = (text === "");
}
(function(){
  var el = document.getElementById("wachhinweis");
  if (!el) { return; }
  el.addEventListener("click", function(){
    if (NAME_FALSCH) { return; }
    hinweis_weg = true;
    try { localStorage.setItem("db_tafel_wachhinweis", "weg"); } catch(x){}
    wach_hinweis();
  });
})();
/* Die Kennung unterscheidet Tafeln ohne Namen. Fehlt der Speicher (privates Fenster), gilt sie bis zum naechsten Laden. */
var KENNUNG = (function(){
  var k = "";
  try { k = localStorage.getItem("db_tafel_kennung") || ""; } catch(x){}
  if (!/^[a-z0-9]{4,12}$/.test(k)) {
    k = (Math.random().toString(36).slice(2, 10) + "abcd").slice(0, 8);
    try { localStorage.setItem("db_tafel_kennung", k); } catch(x){}
  }
  return k;
})();
function melden(){
  if (!melde_bereit) { return; }
  fetch(BASIS + "&aktion=melden&kennung=" + KENNUNG + "&seite=" + encodeURIComponent(SEITE) + "&wl=" + wl_lage
        + "&api=" + (("wakeLock" in navigator) ? 1 : 0) + "&sc=" + (window.isSecureContext ? 1 : 0)
        + "&falsch=" + NAME_FALSCH + "&ton=" + ans_ton + "&an=" + ans_an + "&ae=" + ans_ae, {cache:"no-store"}).catch(function(){});
}
/* Der erste Bericht nach 3 s: bis dahin hat der Browser auf den Wake Lock geantwortet. */
setTimeout(function(){
  melde_bereit = true;
  melden();
  setInterval(melden, KONF.melde_s * 1000);
}, 3000);
document.addEventListener("visibilitychange", function(){
  if (document.visibilityState === "visible") { melden(); }
});
wach_hinweis();
if (KONF.wach) {
  document.addEventListener("visibilitychange", function(){
    if(document.visibilityState==="visible"){ wach(); werte_holen(); }
  });
  wach();
  document.addEventListener("click", wach, {once:true});
}

if (KONF.vollbild) {
  /* Vollbild erst nach der ersten Beruehrung - Browser lassen es anders nicht zu. */
  document.addEventListener("click", function ersteBeruehrung(){
    document.removeEventListener("click", ersteBeruehrung);
    var el = document.documentElement;
    if(el.requestFullscreen) el.requestFullscreen().catch(function(){});
  }, {once:true});
}

/* ---------- Ansagen auf der Tafel (0.9.40) ----------

   Gemessen am iPad 10. Generation, iPadOS 27.0.1, Chrome, ueber http:// (02.11.2026):
   - Ton und Sprache gehen nach EINEM Tippen, auch 4 Stunden spaeter ohne Beruehrung.
   - Die Stimmenliste ist beim ersten Tippen leer, deutsch spricht trotzdem: lang setzen, auf die Liste nicht verlassen.
   - Bildschirm dunkel oder Seite verborgen: nichts kommt an. Der Ablauf gilt deshalb auch hier, gerechnet aus der Restzeit vom Server.
   - App-Wechsel waehrend einer Ansage: speaking bleibt wahr. Vor der naechsten Ansage cancel(), resume(), 300 ms warten.
     Eine laufende Ansage bricht nichts ab: die Warteschlange reicht die naechste erst nach dem Ende weiter.
   - Der Anfang der ersten Ausgabe war vielleicht abgeschnitten: stille Vorlaufzeit vor dem Gong. */
var ANS_VORLAUF_MS = 600, ANS_GONG_MS = 1800, ANS_RUHE_MS = 300, ANS_START_MS = 5000, ANS_ANZEIGE_MS = 8000, ANS_Q_MAX = 20;
var ans_ctx = null, ans_getippt = false, ans_gesehen = null, ans_q = [], ans_laeuft = false;
var ans_ton = KONF.ansage_ein ? "gesperrt" : "aus", ans_an = 0, ans_ae = "", ans_rede = null, ans_ruhe_bis = 0, ans_sprache_gesperrt = false;
var ans_text_seit = 0, ans_text_frist = null, ans_log_liste = [];
function ans_log(t, w){
  ans_log_liste.push({t:t, w:w === undefined ? "" : w, z:Date.now()});
  if (ans_log_liste.length > 200) { ans_log_liste.shift(); }
}
/* Nur lesen: Lage fuer den Pruefstand und die Fehlersuche am Tablet. Kein Ansagetext. */
window.db_ansage_lage = function(){
  var s = window.speechSynthesis;
  return {ton:ans_ton, getippt:ans_getippt, ctx:ans_ctx ? ans_ctx.state : "-", gesehen:ans_gesehen, warten:ans_q.length, laeuft:ans_laeuft, an:ans_an, ae:ans_ae,
          spricht:s ? s.speaking : null, sprache_da:!!s, stimmen:s ? s.getVoices().length : 0, sichtbar:document.visibilityState, sicher:!!window.isSecureContext,
          wakelock:("wakeLock" in navigator), log:ans_log_liste.slice()};
};
function ans_feld_zeigen(){
  var f = document.getElementById("ansagefeld");
  if (!f) { return; }
  f.hidden = !(KONF.ansage_ein && ans_ton !== "frei");
  document.getElementById("ton_satz").textContent = ans_getippt ? T.ton_gesperrt : T.ton_hinweis;
}
function ans_ton_setzen(l){
  if (ans_ton === l) { return; }
  ans_ton = l;
  ans_log("ton", l);
  ans_feld_zeigen();
  melden();
}
function ans_lage_pruefen(){
  if (!KONF.ansage_ein) { return; }
  if (!ans_getippt || ans_sprache_gesperrt) { ans_ton_setzen("gesperrt"); return; }
  if (!ans_ctx) { ans_ton_setzen(window.speechSynthesis ? "frei" : "gesperrt"); return; }
  if (ans_ctx.state === "running") { ans_ton_setzen("frei"); return; }
  /* suspended oder interrupted (iOS, etwa nach einem Anruf): erst aufwecken, dann urteilen. Eine verborgene Seite sagt nichts. */
  ans_aufwecken(function(ok){
    if (document.visibilityState === "visible") { ans_ton_setzen(ok ? "frei" : "gesperrt"); }
  });
}
function ans_aufwecken(fertig){
  if (!ans_ctx) { fertig(true); return; }
  if (ans_ctx.state === "running") { fertig(true); return; }
  ans_log("ctx", ans_ctx.state);
  var fertig_einmal = function(){ var f = fertig; fertig = null; if (f) { f(ans_ctx.state === "running"); } };
  var p = null;
  try { p = ans_ctx.resume(); } catch(x) { ans_log("resume_fehler", String(x)); }
  if (p && p.then) { p.then(fertig_einmal, function(x){ ans_log("resume_fehler", String(x)); fertig_einmal(); }); }
  setTimeout(fertig_einmal, 1000);
}
/* Vorlauf: ein Ton mit der Lautstaerke fast null weckt den Ausgang; der eigentliche Gong kommt danach. */
function ans_gong(vorlauf_s, laut){
  if (!ans_ctx) { return; }
  var n = ans_ctx.currentTime, v = (laut >= 1 ? laut / 100 : 1) * 0.5;
  if (vorlauf_s > 0) {
    var s = ans_ctx.createOscillator(), sg = ans_ctx.createGain();
    sg.gain.value = 0.0001;
    s.connect(sg); sg.connect(ans_ctx.destination);
    s.start(n); s.stop(n + vorlauf_s);
  }
  [[660, 0], [495, 0.45]].forEach(function(f){
    var o = ans_ctx.createOscillator(), g = ans_ctx.createGain(), t = n + vorlauf_s + f[1];
    o.frequency.value = f[0];
    o.connect(g); g.connect(ans_ctx.destination);
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(v, t + 0.02);
    g.gain.exponentialRampToValueAtTime(0.0001, t + 1.2);
    o.start(t); o.stop(t + 1.3);
  });
  ans_log("gong", vorlauf_s);
}
function ans_haengt_beheben(warum){
  ans_log("haengt", warum);
  try { speechSynthesis.cancel(); speechSynthesis.resume(); } catch(x) {}
  ans_ruhe_bis = Date.now() + ANS_RUHE_MS;
}
function ans_sprechen(text, laut, fertig){
  var s = window.speechSynthesis;
  if (!s || !window.SpeechSynthesisUtterance) { ans_log("sprache_fehlt"); fertig("fehler"); return; }
  /* Unsere eigene Ansage ist hier zu Ende; steht speaking noch auf wahr, haengt es. */
  if (s.speaking || s.pending || s.paused) { ans_haengt_beheben("vorher"); }
  var warte = Math.max(0, ans_ruhe_bis - Date.now());
  setTimeout(function(){
    var u = new SpeechSynthesisUtterance(text), gestartet = false, fertig_ist = false, t0 = null, t1 = null;
    u.lang = KONF.ansage_lang;
    var v = s.getVoices().filter(function(x){ return x.lang && x.lang.indexOf(KONF.ansage_lang.slice(0, 2)) === 0; });
    if (v.length) { u.voice = v[0]; }
    if (laut >= 1) { u.volume = laut / 100; }
    var ab = function(erg){
      if (fertig_ist) { return; }
      fertig_ist = true;
      clearTimeout(t0); clearTimeout(t1);
      ans_rede = null;
      ans_log("sprache_ende", erg);
      fertig(erg);
    };
    u.onstart = function(){ gestartet = true; ans_log("sprache_start"); };
    u.onend = function(){ ab("gesprochen"); };
    u.onerror = function(e){
      ans_log("sprache_fehler", e.error);
      if (e.error === "not-allowed") { ans_sprache_gesperrt = true; ans_lage_pruefen(); }
      ab("fehler");
    };
    ans_rede = {u:u, ab:ab, verborgen:document.visibilityState !== "visible"};   /* die Referenz haelt u gegen die Muellabfuhr */
    t0 = setTimeout(function(){ if (!gestartet) { ans_haengt_beheben("kein_start"); ab("fehler"); } }, ANS_START_MS);
    t1 = setTimeout(function(){ ans_haengt_beheben("zu_lang"); ab("fehler"); }, Math.max(30000, text.length * 200));
    s.speak(u);
    ans_log("sprache_los", text.length);
  }, warte);
}
function ans_text_zeigen(text, dringend){
  var el = document.getElementById("ansagetext");
  clearTimeout(ans_text_frist);
  el.textContent = text;
  el.className = dringend ? "dringend" : "";
  el.hidden = false;
  ans_text_seit = Date.now();
}
function ans_text_weg(){ document.getElementById("ansagetext").hidden = true; }
function ans_ergebnis(e, erg){
  ans_an = e.nr;
  ans_ae = erg;
  ans_log("ergebnis", e.nr + ":" + erg);
  melden();
}
function ans_zu_ende(){
  /* Der Text bleibt wenigstens kurz stehen; danach die naechste Ansage. */
  var rest = Math.max(0, (ans_q.length ? 1500 : ANS_ANZEIGE_MS) - (Date.now() - ans_text_seit));
  ans_text_frist = setTimeout(function(){
    ans_laeuft = false;
    ans_text_weg();
    ans_weiter();
  }, rest);
}
/* Eine Ansage, die beim Warten zu alt wurde oder in eine verborgene Phase fiel, wird neu bewertet: frisch genug zurueck in die Reihe, sonst verfallen. */
function ans_zurueck(e){
  ans_laeuft = false;
  ans_text_weg();
  ans_q.unshift(e);
  ans_weiter();
}
function ans_weiter(){
  if (ans_laeuft || document.visibilityState !== "visible") { return; }
  var e = null;
  while (ans_q.length) {
    e = ans_q.shift();
    if (Date.now() < e.ablauf) { break; }
    ans_ergebnis(e, "verfallen");
    e = null;
  }
  if (!e) { return; }
  ans_laeuft = true;
  ans_log("start", e.nr);
  ans_text_zeigen(e.text, e.dringend);
  if (ans_ton !== "frei") {
    ans_ergebnis(e, "text");
    ans_zu_ende();
    return;
  }
  ans_aufwecken(function(ctx_ok){
    if (!ctx_ok) { ans_log("ctx_nicht_bereit"); }
    var gong = ctx_ok && (e.art === "gong" || (e.art === "beides" && KONF.ansage_gong));
    if (gong) { ans_gong(ANS_VORLAUF_MS / 1000, e.laut); }
    setTimeout(function(){
      if (document.visibilityState !== "visible") { ans_zurueck(e); return; }
      if (e.art === "gong") { ans_ergebnis(e, "gong"); ans_zu_ende(); return; }
      if (Date.now() >= e.ablauf) { ans_ergebnis(e, "verfallen"); ans_zu_ende(); return; }
      ans_sprechen(e.text, e.laut, function(erg){ ans_ergebnis(e, erg); ans_zu_ende(); });
    }, gong ? ANS_VORLAUF_MS + ANS_GONG_MS : ANS_VORLAUF_MS);
  });
}
/* Der Block aus den Werten. Beim ersten Mal (auch nach dem Neuladen) gilt nur die Nummer: Altes kommt nicht noch einmal. */
function ans_annehmen(b){
  if (!KONF.ansage_ein || !b || typeof b.nr !== "number") { return; }
  if (ans_gesehen === null) { ans_gesehen = b.nr; return; }
  if (b.nr < ans_gesehen) { ans_log("nr_neu", b.nr); ans_gesehen = 0; }   /* ansagen.json ist neu entstanden */
  var lokal = Date.now();
  if (b.neu && b.neu.length) {
    b.neu.forEach(function(e){
      if (e.nr <= ans_gesehen) { return; }
      ans_log("neu", e.nr);
      var rest = (e.ablauf - b.jetzt) * 1000;
      if (rest <= 0) { return; }
      var ein = {nr:e.nr, text:e.text, art:e.art, dringend:!!e.dringend, laut:e.laut, ablauf:lokal + rest};
      /* Dringendes vor Gewoehnlichem, sonst der Reihe nach. Eine laufende Ansage bleibt unberuehrt. */
      var i = ans_q.length;
      if (ein.dringend) { i = 0; while (i < ans_q.length && ans_q[i].dringend) { i++; } }
      ans_q.splice(i, 0, ein);
    });
    if (ans_q.length > ANS_Q_MAX) { ans_q.length = ANS_Q_MAX; }
  }
  if (b.nr > ans_gesehen) { ans_gesehen = b.nr; }
  ans_weiter();
}
if (KONF.ansage_ein) {
  /* Am Fenster, im Einfangen: das Ruhebild verbraucht sonst die Beruehrung, bevor sie den Knopf erreicht. Ein Tippen muss genuegen. */
  window.addEventListener("click", function(ev){
    if (!ev.target || ev.target.id !== "ton_knopf") { return; }
    var C = window.AudioContext || window.webkitAudioContext;
    ans_getippt = true;
    ans_sprache_gesperrt = false;
    ans_log("tipp");
    if (C) {
      try {
        ans_ctx = ans_ctx || new C();
        ans_ctx.onstatechange = function(){ ans_log("ctx", ans_ctx.state); ans_lage_pruefen(); };
        ans_ctx.resume();
        ans_gong(0, -1);
      } catch(x) { ans_log("ctx_fehler", String(x)); }
    }
    /* Innerhalb derselben Beruehrung sprechen: so am iPad gemessen. Nur wenn nichts laeuft; eine laufende Ansage bleibt. */
    if (window.speechSynthesis && window.SpeechSynthesisUtterance && !ans_laeuft) {
      var u = new SpeechSynthesisUtterance(T.ton_an);
      u.lang = KONF.ansage_lang;
      u.onerror = function(e){ ans_log("sprache_fehler", e.error); };
      window._ans_u = u;
      speechSynthesis.speak(u);
    }
    ans_ton = "gesperrt";
    ans_lage_pruefen();
    setTimeout(ans_lage_pruefen, 500);
  }, true);
  document.addEventListener("visibilitychange", function(){
    if (document.visibilityState !== "visible") {
      if (ans_rede) { ans_rede.verborgen = true; }
      return;
    }
    /* App-Wechsel oder dunkler Bildschirm mitten in der Sprache: sie haengt. Weg damit, die Warteschlange geht weiter. */
    if (ans_rede && ans_rede.verborgen) {
      ans_haengt_beheben("verborgen");
      ans_rede.ab("fehler");
    }
    ans_lage_pruefen();
    ans_weiter();
  });
  setInterval(ans_lage_pruefen, 30000);
  if (window.speechSynthesis) { speechSynthesis.getVoices(); }
  ans_feld_zeigen();
  if (DATEN.ansage) { ans_annehmen(DATEN.ansage); }
}

/* ---------- Ambient-Modus ----------

   Uhrzeit, Datum und Wetter dauerhaft ueber den Kacheln, das Hintergrundbild
   dahinter. Kein Zeitablauf, kein Zurueckziehen der Bedienung - das
   unterscheidet ihn vom Ruhebild darunter.

   Die Uhr und die Wetterzeile teilen sich die Bausteine mit dem Ruhebild;
   zwei Kopien derselben Formatierung liefen auseinander. */
function ambient_datum(j){
  try {
    return j.toLocaleDateString(undefined,
      {weekday:"long", day:"numeric", month:"long"});
  } catch(x) { return j.getDate()+"."+(j.getMonth()+1)+"."+j.getFullYear(); }
}

function ambient_stellen(){
  if (!KONF.ambient) { return; }
  var j = new Date();
  document.getElementById("amb_uhr").textContent =
      String(j.getHours()).padStart(2,"0") + ":" + String(j.getMinutes()).padStart(2,"0");
  document.getElementById("amb_datum").textContent = ambient_datum(j);
  wetterzeile_fuellen(document.getElementById("amb_wetter"));
}

if (KONF.ambient) {
  document.body.classList.add("ambient");
  document.getElementById("ambientkopf").classList.add("an");
  document.getElementById("ambientkopf").setAttribute("aria-hidden", "false");
  if (KONF.ruhe_bild) {
    document.body.style.backgroundImage = 'url("' + BASIS + '&aktion=ruhebild")';
  }
  ambient_stellen();
  setInterval(ambient_stellen, 1000);
  document.addEventListener("visibilitychange", function(){
    if (document.visibilityState === "visible") { ambient_stellen(); }
  });
}

/* ---------- Ruhebild ----------

   Dem Bildschirmschoner der Loxone-App nachempfunden: nach einer Weile ohne
   Beruehrung tritt die Bedienung zurueck und es bleibt, was man aus drei
   Metern Entfernung lesen will - Uhrzeit, Datum, Wetter und ein paar Werte.
   Jede Beruehrung holt die Tafel zurueck.

   Nachgebaut ist das VERHALTEN. Der Ambient Mode ist eine Betriebsart der
   Loxone-App (ab App und Config 14.x, nur Querformat, mindestens 1024x700);
   eine Schnittstelle dafuer gibt es nicht, und dieses Plugin spricht auch
   keine an. Es benutzt ausschliesslich die eigenen Werte. */
var ruhe_an = false;
var ruhe_frist = null;
var ruhe_ticker = null;
/* Bis wann ein Klick verschluckt wird. Die Beruehrung, die das Ruhebild
   wegnimmt, darf NICHT zusaetzlich schalten - sonst macht ein Griff im
   Vorbeigehen das Licht an. 'preventDefault' auf pointerdown unterdrueckt den
   folgenden Klick nur MEISTENS; darauf ist bei einem Tablet an der Wand kein
   Verlass, deshalb hier ein eigenes Zeitfenster. */
var ruhe_sperre_bis = 0;

function ruhe_moeglich(){ return KONF.ruhe_nach > 0; }

function ruhe_uhr_stellen(){
  /* Ohne Haken wird der Block AUSGEBLENDET. Bis zu einem Zwischenstand von
     0.9.13 kehrte die Funktion hier nur um - und dann blieb der Platzhalter
     "--:--" aus dem HTML stehen, in min(16vw,150px). Statt "keine Uhr" stand
     dort eine riesige kaputte Uhr. */
  var block = document.getElementById("ruhe_zeit");
  if (!KONF.ruhe_uhr) { block.hidden = true; return; }
  block.hidden = false;
  var j = new Date();
  var hh = String(j.getHours()).padStart(2, "0");
  var mm = String(j.getMinutes()).padStart(2, "0");
  document.getElementById("ruhe_uhr").textContent = hh + ":" + mm;
  /* Datum aus der Spracheinstellung des Geraets. Faellt die aus, steht ein
     schlichtes Datum da statt einer Ausnahme. */
  var d = "";
  try {
    d = j.toLocaleDateString(undefined,
        {weekday:"long", day:"numeric", month:"long", year:"numeric"});
  } catch(x) { d = j.getDate()+"."+(j.getMonth()+1)+"."+j.getFullYear(); }
  document.getElementById("ruhe_datum").textContent = d;
}

function ruhe_wetterzeile(){
  var el = document.getElementById("ruhe_wetter");
  if (!KONF.ruhe_wetter) { el.textContent = ""; return; }
  wetterzeile_fuellen(el);
}

/* EINE Wetterzeile fuer beide Abnehmer - Ambient-Kopf und Ruhebild. Zwei
   Kopien derselben Formatierung laufen auseinander, und die Regel, dass eine
   fehlende Wetterlage als ZAHL dasteht statt als erfundener Text, soll an
   beiden Stellen gleich gelten. */
function wetterzeile_fuellen(el){
  if (!el) { return; }
  if (!WETTER) { el.textContent = ""; return; }
  var stuecke = (WETTER.quelle === "bausteine")
                ? wetterzeile_bausteine() : wetterzeile_dienst();
  el.innerHTML = stuecke.map(function(x){ return "<span>"+x+"</span>"; }).join("");
}

/* Loxones eigener Wetterdienst (Ereignistabelle Kennung 7). */
function wetterzeile_dienst(){
  var t = WETTER.texte || {};
  var nr = WETTER.art;
  /* Fehlt der Klartext in der Anlage, steht die ZAHL da - keine erfundene
     Beschreibung. Dieselbe Regel wie in der Wetterkachel. */
  var lage = (nr == null) ? "" :
             (t[nr] != null ? String(t[nr])
              : (t[String(nr)] != null ? String(t[String(nr)]) : tx(T.lage, nr)));
  var stuecke = [];
  if (WETTER.temperatur != null) {
    stuecke.push("<b>" + e(zahl(WETTER.temperatur)) + "&nbsp;&deg;C</b>");
  }
  if (lage !== "") { stuecke.push(e(lage)); }
  if (WETTER.gefuehlt != null) {
    stuecke.push(e(tx(T.gefuehlt, zahl(WETTER.gefuehlt))) + "&nbsp;&deg;C");
  }
  if (WETTER.feuchte != null) { stuecke.push(e(tx(T.rf, zahl(WETTER.feuchte,0)))); }
  if (WETTER.wind != null) { stuecke.push(e(tx(T.wind, zahl(WETTER.wind)))); }
  return stuecke;
}

/* Selbst gewaehlte Bausteine - eine eigene Wetterstation, Weather4Loxone,
   ein Fuehler am Haus. Die Reihenfolge ist dieselbe wie beim Wetterdienst
   darueber (Temperatur fett zuerst, dann die Lage), damit die Zeile nicht je
   nach Quelle anders aussieht.

   Die Einheit kommt aus der Formatangabe der ANLAGE und geht durch
   einheit_kurz() - dieselbe Funktion, die auch die Kacheln benutzen, samt
   der %%-Falle aus 0.9.16. Eine zweite Auswertung waere eine zweite Regel. */
function wetterzeile_bausteine(){
  var stuecke = [];
  if (WETTER.temperatur != null) {
    stuecke.push("<b>" + e(zahl(WETTER.temperatur)) + "&nbsp;&deg;C</b>");
  } else if (WETTER.temptext) {
    /* Ein Textbaustein als Temperaturquelle: sein Text steht da, wie er ist.
       Weather4Loxone liefert genau das ("19.9 °C - Frisch [19|28]"). */
    stuecke.push("<b>" + e(WETTER.temptext) + "</b>");
  }
  if (WETTER.lage) { stuecke.push(e(WETTER.lage)); }
  var z = WETTER.zusatz;
  if (z) {
    if (z.wert != null) {
      var eh = einheit_kurz(z.einheit);
      stuecke.push(e(zahl(z.wert)) + (eh ? "&nbsp;" + e(eh) : ""));
    } else if (z.text) {
      stuecke.push(e(z.text));
    }
  }
  return stuecke;
}

/* Die Verknuepfungen: bis zu zwoelf Kacheln, nur ANSEHEN - keine Knoepfe.
   Wer etwas schalten will, beruehrt das Tablet, und dann ist die Tafel da.
   Ein Schaltknopf im Ruhebild waere genau der Fehlgriff, den ein Tablet an
   der Wand im Vorbeigehen macht. */
function ruhe_fuellen(){
  ruhe_uhr_stellen();
  ruhe_wetterzeile();
  var ziel = document.getElementById("ruhe_kurz");
  var n = KONF.ruhe_kacheln;
  if (n <= 0 || !DATEN || !DATEN.kacheln) { ziel.innerHTML = ""; return; }
  var aus = "";
  var gezeigt = 0;
  for (var i = 0; i < DATEN.kacheln.length && gezeigt < n; i++) {
    var k = DATEN.kacheln[i];
    if (k.kachel === "szene") { continue; }
    var w = k.werte || {};
    var wert = ruhe_kurzwert(k, w);
    if (wert === null) { continue; }
    aus += '<div class="kk'+(wert.ein?" ein":"")+'">'+
           '<div class="kt">'+e(k.titel||"")+'</div>'+
           '<div class="kw">'+e(wert.text)+'</div></div>';
    gezeigt++;
  }
  ziel.innerHTML = aus;
}

/* Ein Wert je Kachel, in EINER Zeile - je Kachelart AUSGESCHRIEBEN.
 *
 * Die erste Fassung hatte fuenf Sonderfaelle und liess alles Uebrige durch
 * zahl(). Das ging fuer die Haelfte der Arten schief, und zwar sichtbar
 * falsch statt sichtbar leer:
 *
 *     wetter        -> "[object Object]"   (actual ist die Ereignistabelle)
 *     licht         -> "[778]"             (activeMoods ist ein JSON-Text)
 *     farbe         -> "hsv(30,60,80)"     (color ist der Rohbefehl)
 *     alarm         -> "1,0"               statt "ALARM"
 *     brandmelder   -> "1,0"               statt "ALARM"
 *     auswahl       -> "2,0"               statt des Ausgangsnamens
 *     treppenlicht  -> "180,0"             ohne Einheit
 *
 * Ein ausgeloester Brandmelder als "1,0" - an genau der Stelle, die aus drei
 * Metern lesbar sein soll. Dazu prueft ein Zweig auf die Kachelart "melder",
 * die es gar nicht gibt (sie heisst brandmelder).
 *
 * Deshalb steht hier jetzt je Art ein Eintrag, und was fehlt, faellt auf
 * NICHTS zurueck, nicht auf eine Zahl. Der Reiter Test vergleicht diese
 * Tabelle mit templates/kacheln.json und meldet jede Art, die weder hier
 * noch in RUHE_OHNE steht - sonst faellt beim naechsten neuen Bausteintyp
 * wieder etwas stumm heraus.
 *
 * Die Woerter sind dieselben wie auf der Tafel. Zwei Kopien derselben
 * Formulierung laufen auseinander; das ist der Preis dafuer, dass die
 * Kachelbauer HTML samt Knoepfen liefern und hier eine nackte Zeile
 * gebraucht wird. Der Test haelt wenigstens die LISTE zusammen. */

/* Arten, die bewusst KEINEN Kurzwert bekommen - mit Grund. */
var RUHE_OHNE = {
  farbe:     "eine Farbe ist keine Zeile",
  wetter:    "steht schon oben als Wetterzeile",
  tageszeit: "ein Tagesbalken laesst sich nicht auf einen Wert bringen",
  generisch: "unbekannter Typ - hier wird nicht geraten",
  fehlt:     "der Baustein ist weg",
  szene:     "eine Szene hat keinen Zustand",
  abfahrt:   "haengt an keinem Baustein; die Werte stehen auf der Kachel selbst",
  textbefehl: "loest nur aus und hat keinen Zustand",
  schaubild: "ein Bild laesst sich nicht auf einen Wert bringen"
};

var RUHE_KURZ = {
  schalter:     function(k, w){ var e2 = an(w.active);
                                return {text: e2 ? T.ein : T.aus, ein: e2}; },
  taster:       function(k, w){ var e2 = an(w.active);
                                return {text: e2 ? T.aktiv : T.bereit, ein: e2}; },
  zustand:      function(k, w){ var e2 = an(w.active);
                                return {text: e2 ? T.ja : T.nein, ein: e2}; },
  dimmer:       function(k, w){ var p2 = parseFloat(w.position);
                                if (isNaN(p2)) { return null; }
                                return {text: Math.round(p2) + " %", ein: p2 > 0}; },
  jalousie:     function(k, w){ var p2 = parseFloat(w.position);
                                if (isNaN(p2)) { return null; }
                                p2 = Math.round(p2 * 100);
                                return {text: p2 > 95 ? T.geschlossen
                                              : (p2 < 5 ? T.offen : p2 + " " + T.prozent_zu),
                                        ein: p2 < 5}; },
  tor:          function(k, w){ var p2 = parseFloat(w.position);
                                if (isNaN(p2)) { return null; }
                                p2 = Math.round(p2 * 100);
                                return {text: p2 > 95 ? T.offen
                                              : (p2 < 5 ? T.geschlossen : p2 + " " + T.prozent_offen),
                                        ein: p2 > 95}; },
  treppenlicht: function(k, w){ var r = parseFloat(w.deactivationDelay);
                                if (isNaN(r)) { return null; }
                                return {text: r === -1 ? T.dauernd_an
                                              : (r > 0 ? Math.round(r) + " s" : T.aus),
                                        ein: r !== 0}; },
  alarm:        function(k, w){ var st = parseFloat(w.level) || 0;
                                if (st > 0) { return {text: T.alarm, ein: true}; }
                                var sch = an(w.armed);
                                return {text: sch ? T.scharf : T.unscharf, ein: sch}; },
  brandmelder:  function(k, w){ var st = parseFloat(w.level) || 0;
                                return {text: st > 0 ? T.alarm : T.ruhig, ein: st > 0}; },
  auswahl:      function(k, w){ var a2 = parseInt(w.activeOutput || 0, 10);
                                var g = k.ausgaenge || {};
                                if (!a2) { return {text: k.allesaus || T.aus, ein: false}; }
                                return {text: g[String(a2)] || tx(T.nr, a2), ein: true}; },
  lichtszene:   function(k, w){ var j = w.activescene;
                                if (j == null || j === "") { return null; }
                                var nm = ruhe_szenenname(w, j);
                                return {text: nm, ein: String(j) !== "778"}; },
  licht:        function(k, w){ var nm = ruhe_stimmungen(w);
                                if (nm === null) { return null; }
                                return {text: nm, ein: nm !== T.aus}; },
  raumregler:   function(k, w){ var t2 = parseFloat(w.tempActual);
                                if (isNaN(t2)) { return null; }
                                return {text: zahl(t2) + " \u00b0C", ein: false}; },
  schieber:     function(k, w){ return ruhe_zahlwert(k, w.value); },
  wert:         function(k, w){ return ruhe_zahlwert(k, w.value); },
  zaehler:      function(k, w){ return ruhe_zahlwert(k, w.actual != null ? w.actual : w.total); },
  text:         function(k, w){ var t2 = w.text != null ? w.text
                                          : (w.textAndIcon != null ? w.textAndIcon : "");
                                t2 = String(t2);
                                if (t2 === "") { return null; }
                                return {text: t2, ein: false}; }
};

/* Zahl mit Einheit - der einzige Fall, in dem zahl() richtig ist. */
function ruhe_zahlwert(k, v){
  if (v == null || v === "") { return null; }
  var t = zahl(v);
  if (t === "\u2013") { return null; }
  var eh = k.einheit_kurz != null ? k.einheit_kurz : einheit_kurz(k.einheit);
  return {text: t + (eh ? " " + eh : ""), ein: false};
}

/* Der Name der laufenden Szene - dieselbe Quelle wie BAUER.lichtszene. */
function ruhe_szenenname(w, jetzt){
  var roh = w.sceneList, liste = [];
  try {
    if (typeof roh === "string" && roh.charAt(0) === "[") { liste = JSON.parse(roh); }
    else if (Array.isArray(roh)) { liste = roh; }
    else if (typeof roh === "string" && roh !== "") {
      liste = roh.split(",").map(function(x, i){ return {id: i, name: x}; });
    }
  } catch(x) { liste = []; }
  for (var i = 0; i < liste.length; i++) {
    var s2 = liste[i];
    if (s2 && String(s2.id != null ? s2.id : i) === String(jetzt)) {
      return String(s2.name != null ? s2.name : jetzt);
    }
  }
  return String(jetzt) === "778" ? T.aus : tx(T.nr, jetzt);
}

/* Die laufenden Stimmungen - dieselbe Quelle wie BAUER.licht. */
function ruhe_stimmungen(w){
  var aktiv = [], moods = [];
  try { aktiv = JSON.parse(w.activeMoods || "[]"); } catch(x) { return null; }
  try { moods = JSON.parse(w.moodList || "[]"); } catch(x) { moods = []; }
  if (!Array.isArray(aktiv)) { return null; }
  var namen = [];
  for (var i = 0; i < aktiv.length; i++) {
    var gefunden = null;
    for (var j = 0; j < moods.length; j++) {
      if (moods[j] && String(moods[j].id) === String(aktiv[i])) {
        gefunden = String(moods[j].name); break;
      }
    }
    namen.push(gefunden !== null ? gefunden : tx(T.nr, aktiv[i]));
  }
  return namen.length ? namen.join(", ") : T.aus;
}

/* Ein Wert je Kachel - oder null, dann wird die Kachel uebergangen. */
function ruhe_kurzwert(k, w){
  var f = RUHE_KURZ[k.kachel];
  if (!f) { return null; }
  try { return f(k, w); } catch(x) { return null; }
}

/* Steht gerade ein Dialog offen, kommt das Ruhebild NICHT. Der PIN-Dialog
   liegt auf z 60, das Ruhebild auf z 30 - es legte sich also unsichtbar
   darunter, blieb aber aktiv, und die Beruehrung auf "Weiter" wurde als
   "Ruhebild wegnehmen" verbraucht. Der Knopf tat sichtbar nichts, und der
   wartende Befehl war verloren. */
function ruhe_dialog_offen(){
  return !!document.querySelector(".pin");
}

function ruhe_zeigen(){
  if (!ruhe_moeglich() || ruhe_an) { return; }
  if (ruhe_dialog_offen()) { ruhe_frist_neu(); return; }
  var el = document.getElementById("ruhe");
  /* Der Dunst macht das Ruhebild dunkler als die Tafel - "unaufdringlich"
     ist der Sinn der Sache. Er liegt IM Ruhebild, nicht darueber: der
     Nachtschleier bleibt davon unberuehrt und wirkt zusaetzlich. */
  el.querySelector(".dunst").style.opacity =
      String(Math.max(0, Math.min(1, (100 - KONF.ruhe_hell) / 100)));
  if (KONF.ruhe_bild) {
    el.style.backgroundImage = 'url("' + BASIS + '&aktion=ruhebild")';
  }
  document.getElementById("ruhe_hinweis").textContent = RUHE_HINWEIS;
  /* ERST aufbauen und einblenden, DANN 'ruhe_an' setzen. Andersherum
     hinterlaesst eine Ausnahme in ruhe_fuellen() den Zustand "liegt auf" bei
     unsichtbarer Schicht: die Seitenrotation waere dauerhaft gesperrt und die
     naechste Beruehrung verbraucht, ohne dass etwas zu sehen war. */
  try { ruhe_fuellen(); } catch(x) { }
  el.classList.add("an");
  el.setAttribute("aria-hidden", "false");
  ruhe_an = true;
  if (!ruhe_ticker) { ruhe_ticker = setInterval(ruhe_uhr_stellen, 1000); }
}

function ruhe_wegnehmen(){
  if (!ruhe_an) { return; }
  ruhe_an = false;
  ruhe_sperre_bis = Date.now() + 700;
  var el = document.getElementById("ruhe");
  el.classList.remove("an");
  el.setAttribute("aria-hidden", "true");
  if (ruhe_ticker) { clearInterval(ruhe_ticker); ruhe_ticker = null; }
}

function ruhe_frist_neu(){
  if (!ruhe_moeglich()) { return; }
  clearTimeout(ruhe_frist);
  ruhe_frist = setTimeout(ruhe_zeigen, KONF.ruhe_nach * 1000);
}

if (ruhe_moeglich()) {
  /* Ist eine andere Seite eingestellt als die offene, fuehrt die Beruehrung
     dorthin - das ist die "Navigation zum Standard-Screen" des Vorbilds.
     Sonst bleibt die Tafel einfach stehen.

     Nur zu einer Seite, die es WIRKLICH GIBT. Die Oberflaeche weist beim
     Speichern einen unbekannten Schluessel ab, aber die Seite kann danach
     geloescht worden sein. Gemessen, was dann geschah: die Beruehrung fuehrte
     auf "Noch kein Dashboard" - und dort wird das Ruhebild gar nicht erst
     ausgeliefert, das Tablet sass also fest, bis jemand die Adresse von Hand
     berichtigte. Lieber stehen bleiben als in eine Sackgasse fuehren. */
  var ruhe_ziel = "";
  if (KONF.ruhe_seite && KONF.ruhe_seite !== SEITE) {
    for (var rz = 0; rz < LISTE.length; rz++) {
      if (LISTE[rz].schluessel === KONF.ruhe_seite) { ruhe_ziel = KONF.ruhe_seite; break; }
    }
  }
  document.addEventListener("pointerdown", function(ev){
    if (ruhe_an) {
      /* Die Beruehrung, die das Ruhebild wegnimmt, darf NICHT auch noch
         etwas schalten. Sie wird hier verbraucht. */
      ev.preventDefault();
      ev.stopPropagation();
      ruhe_wegnehmen();
      if (ruhe_ziel) {
        seite_wechseln(ruhe_ziel);
        return;
      }
    }
    ruhe_frist_neu();
  }, true);
  document.addEventListener("keydown", function(){
    /* Ein Tastendruck loest keinen Klick aus - die Sperre waere hier nur
       laestig und wird deshalb sofort wieder aufgehoben. */
    if (ruhe_an) { ruhe_wegnehmen(); ruhe_sperre_bis = 0; }
    ruhe_frist_neu();
  }, true);
  /* Kommt der Bildschirm zurueck, laeuft die Frist neu und die Uhr stimmt
     sofort - ohne das stuende dort bis zu eine Sekunde lang die alte Zeit,
     und die Frist waere waehrend der Abwesenheit abgelaufen. */
  document.addEventListener("visibilitychange", function(){
    if (document.visibilityState !== "visible") { return; }
    if (ruhe_an) { ruhe_uhr_stellen(); } else { ruhe_frist_neu(); }
  });
  ruhe_frist_neu();
}

zeichnen();
if (DATEN.kacheln.some(function(k){ return k.kachel === "schaubild"; })) {
  sb_holen();
  setInterval(sb_holen, 30000);
  document.addEventListener("visibilitychange", sb_holen);
}
stand_zeigen({ok:DATEN.ok, weg:DATEN.weg, alter:DATEN.alter, frist:DATEN.frist});
schleier_setzen();
if (KONF.sse) { strom_starten(); } else { abfrage_starten(); }
</script>

<?php } ?>
</body>
</html>
