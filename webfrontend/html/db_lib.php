<?php
/**
 * Dashboard-Designer - gemeinsame Bibliothek
 *
 * Liegt unter webfrontend/html/, weil der Endpunkt und die Anzeigeseite sie
 * ebenso brauchen wie die Oberflaeche. So gibt es EINE Datei statt dreier
 * Kopien, die auseinanderlaufen.
 *
 * Diese Bibliothek spricht NIE selbst mit dem Miniserver. Das tut allein
 * bin/dashboard_dienst.py. Hier wird der Zwischenspeicher gelesen und werden
 * Befehle in einer Warteschlange abgelegt.
 *
 * Praefix 'db_', weil LBWeb::lbheader() SDK-Globale setzt.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

if (!function_exists('db_e')) {
    function db_e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}

/* 0.9.45: Das gemeinsame Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn
 * 12.11.2026): Einstellungen sichern und zurueckspielen nach denselben Regeln wie in den anderen Linien. Es legt beim
 * Laden nur Funktionen an und antwortet bei direktem Aufruf mit 403. Die Beschreibung dieser Linie steht in
 * db_sicherung_beschreibung(). */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 0.9.52)
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 0.9.52, Regeln/07)
require_once __DIR__ . '/ms_tls.php';
require_once __DIR__ . '/gesund.php';

/* Die Obergrenze der Wartezeit steht GENAU EINMAL: hier. Das Formular in der
 * Oberflaeche liest sie von hier, db_befehl_absetzen() kappt danach. Bis
 * 0.9.5 standen zwei verschiedene Zahlen an zwei Stellen. */
if (!defined('DB_WARTEZEIT_MAX')) { define('DB_WARTEZEIT_MAX', 30); }
if (!defined('DB_WARTEZEIT_MIN')) { define('DB_WARTEZEIT_MIN', 1); }
/* Grenzen des Ruhebilds. Sie stehen hier, weil drei Stellen sie brauchen:
 * der Speicher-Handler der Oberflaeche, die Anzeigeseite und die Hilfe. Eine
 * Grenze steht genau einmal - sonst laesst das Formular zu, was der Handler
 * kappt, und niemand sieht es. */
if (!defined('DB_RUHE_NACH_MAX')) { define('DB_RUHE_NACH_MAX', 3600); }
/* Unter zehn Sekunden ist das Ruhebild keine Ruhe, sondern eine Sperre:
 * die Klicksperre nach dem Wegnehmen laeuft 700 ms, und was danach an
 * Bedienzeit bliebe, waere kuerzer als ein Handgriff. 0 bleibt erlaubt -
 * das heisst 'aus'. */
if (!defined('DB_RUHE_NACH_MIN')) { define('DB_RUHE_NACH_MIN', 10); }
/* Der Eco-Modus. Dieselbe Untergrenze wie beim Ruhebild und aus demselben
 * Grund: kuerzer waere keine Ruhe, sondern eine Sperre. */
if (!defined('DB_ECO_NACH_MIN')) { define('DB_ECO_NACH_MIN', 10); }
if (!defined('DB_ECO_NACH_MAX')) { define('DB_ECO_NACH_MAX', 3600); }
if (!defined('DB_ECO_HELL_MIN')) { define('DB_ECO_HELL_MIN', 0); }
if (!defined('DB_ECO_HELL_MAX')) { define('DB_ECO_HELL_MAX', 100); }
if (!defined('DB_RUHE_KACHELN_MAX')) { define('DB_RUHE_KACHELN_MAX', 12); }
if (!defined('DB_RUHE_BILD_MAX')) { define('DB_RUHE_BILD_MAX', 4194304); }  // 4 MB
if (!defined('DB_RUHE_BILD_KANTE')) { define('DB_RUHE_BILD_KANTE', 4096); }  // Punkte je Kante
/* Die Helligkeit des Ruhebilds - dieselbe Grenze an zwei Stellen war der
 * Befund, gegen den der Kommentar darueber geschrieben ist. */
if (!defined('DB_RUHE_HELL_MIN')) { define('DB_RUHE_HELL_MIN', 5); }
if (!defined('DB_RUHE_HELL_MAX')) { define('DB_RUHE_HELL_MAX', 100); }
/* C6 (Durchgang 29.09.2026): die PIN einer Seite. Nach DB_PIN_VERSUCHE
 * Fehlversuchen ist sie DB_PIN_SPERRE Sekunden gesperrt, jede weitere Sperre
 * dauert doppelt so lang, hoechstens DB_PIN_SPERRE_MAX. Bis 0.9.25 gab es
 * weder Sperre noch Bremse: alle 10.000 vierstelligen PINs in 122,6 s
 * (gemessen, Befund 6 des Code-Pruefers). */
if (!defined('DB_PIN_VERSUCHE')) { define('DB_PIN_VERSUCHE', 5); }
if (!defined('DB_PIN_SPERRE')) { define('DB_PIN_SPERRE', 300); }
if (!defined('DB_PIN_SPERRE_MAX')) { define('DB_PIN_SPERRE_MAX', 86400); }
/* b1 (Verbesserungsbau 30.09.2026): hoechstens so viele PIN-freie Absender. */
if (!defined('DB_PIN_FREI_MAX')) { define('DB_PIN_FREI_MAX', 32); }
/* C13: dieselbe Abweisung vom selben Absender steht hoechstens einmal je
 * DB_ABWEISUNG_BREMSE Sekunden im Protokoll. */
if (!defined('DB_ABWEISUNG_BREMSE')) { define('DB_ABWEISUNG_BREMSE', 60); }
/* S1 (0.9.26): so viele selbst angelegte Sicherungen behaelt der
 * Sicherungsverlauf; beim naechsten faellt die aelteste weg. */
if (!defined('DB_SICHERUNGEN_MAX')) { define('DB_SICHERUNGEN_MAX', 20); }
/* Dieselbe Groessengrenze wie beim Hochladen einer Sicherung. */
if (!defined('DB_SICHERUNG_MAX_BYTE')) { define('DB_SICHERUNG_MAX_BYTE', 262144); }
/* 0.9.49: Kachel Abfahrt. Werte einer Haus-Quelle gelten nur, solange ihr Zaehler sich binnen DB_HAUS_FRIST
 * Sekunden live geaendert hat (Regeln/07, Haus-Themen); je Kachel hoechstens DB_ABFAHRT_FAHRZEUGE_MAX Fahrzeuge
 * (so viele nennt haus/abfahrt/fahrzeuge hoechstens). */
if (!defined('DB_HAUS_FRIST')) { define('DB_HAUS_FRIST', 120); }
if (!defined('DB_ABFAHRT_FAHRZEUGE_MAX')) { define('DB_ABFAHRT_FAHRZEUGE_MAX', 4); }
/* 0.9.50: Kachel Textbefehl (Alexa NG). Derselbe Textbefehl an denselben Echo binnen DB_TB_DOPPELT_S Sekunden gilt als
 * Doppeltippen und geht nicht hinaus; so lange wartet die Seite hoechstens auf die Antwort von Alexa NG (DB_TB_ZEIT_S);
 * so viele Eintraege traegt die Freigabeliste von Alexa NG hoechstens (AX_TEXTBEFEHLE_MAX in Alexa NG 1.0.21). */
if (!defined('DB_TB_DOPPELT_S')) { define('DB_TB_DOPPELT_S', 5); }
if (!defined('DB_TB_ZEIT_S')) { define('DB_TB_ZEIT_S', 25); }
if (!defined('DB_TB_FREI_MAX')) { define('DB_TB_FREI_MAX', 20); }
/* S8 (0.9.26): Obergrenze einer ausgelieferten Symboldatei. Ein Symbol von
 * LoxoneIcons hat wenige Kilobyte; groesser ist keins. */
if (!defined('DB_SYMBOL_MAX_BYTE')) { define('DB_SYMBOL_MAX_BYTE', 262144); }


/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
 * config/plugins, webfrontend UND config/system/general.json enthaelt. Das
 * trifft die uebliche Installation genauso wie eine an einem anderen Ort -
 * und es trifft auch den Fall, dass das Plugin noch als entpacktes Archiv
 * daliegt (dann findet es nichts und gibt einen Leerstring zurueck, was der
 * Aufrufer ohnehin abfangen muss).
 *
 * general.json unterscheidet einen LoxBerry von einem Rest aus Pruefstaenden:
 * ein LoxBerry hat sie immer, ein solcher Rest nie (Regeln/06). Ohne sie galt
 * ein fremder Baum mit config/plugins und webfrontend als Wurzel, und
 * db_paths() las dessen Konfiguration (gemessen am 18.09.2026 in WSL,
 * Pruefung-Dashboard-0.9.24, Fall F8).
 *
 * Der Name traegt kein Plugin-Kuerzel und ist deshalb abgesichert: zwei
 * Bibliotheken landen nie im selben Prozess, aber die Pruefung kostet nichts.
 */
if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/webfrontend')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

/* D8 (Gruppe 12, 0.9.37; Bauform Sprachsteuerung 0.12.7 sp_lbhome()/sp_paths()): die Wurzel. $LBHOMEDIR gilt nur,
 * wenn darunter config/plugins liegt (die Attrappe Werkzeuge/lb traegt keine general.json), sonst die Suche vom eigenen
 * Ablageort aufwaerts. Der feste Pfad /home/loxberry/loxberry ist gestrichen (Regeln/06, harte Systempfade): bis 0.9.36
 * griff am Geraet JEDE Archivkopie ueber ihn auf die Konfiguration der Anlage zu (Pruefbericht D8, gemessen unter
 * PHP 7.4/8.4/8.5: "Archiv liest Token der Anlage: JA"). */
function db_lbhome()
{
    $home = getenv('LBHOMEDIR');
    if ($home && is_dir($home . '/config/plugins')) {
        return $home;
    }
    return lb_wurzel_ermitteln();
}

function db_paths()
{
    static $p = null;
    if ($p !== null) { return $p; }
    $home = db_lbhome();
    // Der Pluginordner ergibt sich aus dem Ablageort DIESER Datei. Der
    // MD5-Schluessel aus der plugindatabase.json wird bewusst NICHT benutzt -
    // er wird aus Autorenname, E-Mail und Plugin-Name gebildet und aendert
    // sich bei jedem Fork.
    $dir = basename(dirname(__FILE__));
    /* D8: LBPPLUGINDIR ist die Auskunft von LoxBerry selbst. Der feste Name 'dashboard' greift nur noch dort, wo der
     * ermittelte nachweislich kein Plugin-Ordner sein kann: aus dem ausgepackten Archiv heraus heisst er "html". */
    $lbp = basename(rtrim((string) getenv('LBPPLUGINDIR'), '/'));
    $lbp_gilt = ($lbp !== '' && !in_array($lbp, array('.', '/', 'html', 'bin', 'plugins'), true));
    if ($lbp_gilt) {
        $dir = $lbp;
    } elseif ($dir === '' || $dir === '.' || $dir === '/' || $dir === 'html') {
        $dir = 'dashboard';
    }
    /* D8: Archivmodus. Die Pfade DER ANLAGE gelten nur, wenn diese Bibliothek dort installiert liegt
     * (<Wurzel>/webfrontend/html/plugins/<ordner>, physisch verglichen) oder der Aufrufer Wurzel UND Ordner
     * ausdruecklich nennt ($LBHOMEDIR und $LBPPLUGINDIR - so arbeiten die Pruefwerkzeuge mit ihrer Attrappe). Sonst
     * ist das ein ausgepacktes Archiv oder ein Pruefordner, und alles bleibt in dessen eigenem Ordner. Die
     * Befehlsbruecke laedt die Bibliothek aus webfrontend/html/plugins/<ordner>/ - "installiert" greift dort ohne
     * Umgebung (cron). */
    if ($home) {
        $soll = @realpath($home . '/webfrontend/html/plugins/' . basename(__DIR__));
        $ist = @realpath(__DIR__);
        $installiert = ($soll !== false && $ist !== false && $soll === $ist);
        $ausdruecklich = $lbp_gilt
            && rtrim((string) $home, '/') === rtrim((string) getenv('LBHOMEDIR'), '/');
        if (!$installiert && !$ausdruecklich) { $home = ''; }
    }
    if ($home) {
        $p = array(
            'home'      => $home,
            'plugin'    => $dir,
            'configdir' => $home . '/config/plugins/' . $dir,
            'config'    => $home . '/config/plugins/' . $dir . '/dashboard.json',
            'geheim'    => $home . '/config/plugins/' . $dir . '/zugang.json',
            'seiten'    => $home . '/config/plugins/' . $dir . '/seiten.json',
            'datadir'   => $home . '/data/plugins/' . $dir,
            'bindir'    => $home . '/bin/plugins/' . $dir,
            'logdir'    => $home . '/log/plugins/' . $dir,
            'log'       => $home . '/log/plugins/' . $dir . '/dashboard.log',
            'kacheln'   => $home . '/templates/plugins/' . $dir . '/kacheln.json',
        );
    } else {
        $basis = dirname(dirname(__DIR__));
        $p = array(
            'home' => '', 'plugin' => $dir,
            'configdir' => $basis . '/config',
            'config'    => $basis . '/config/dashboard.json',
            'geheim'    => $basis . '/config/zugang.json',
            'seiten'    => $basis . '/config/seiten.json',
            'datadir'   => $basis . '/data',
            'bindir'    => $basis . '/bin',
            'logdir'    => $basis . '/log',
            'log'       => $basis . '/log/dashboard.log',
            'kacheln'   => $basis . '/templates/kacheln.json',
        );
    }
    $p['verlauf'] = $p['datadir'] . '/verlauf.json';
    /* S1 (0.9.26): der Sicherungsverlauf liegt NEBEN dem Konfigurationsordner
     * (config/plugins/<ordner>.sicherungen/). purge_installation raeumt beim
     * Update config/plugins/<ordner>/ ab; der Nachbar mit dem Punkt bleibt. */
    $p['sicherungen'] = $p['configdir'] . '.sicherungen';
    $p['tafel']   = $p['datadir'] . '/tafel.json';
    // Das Hintergrundbild des Ruhebilds. Es liegt im DATENordner, nicht im
    // Konfigurationsordner: es ist kein Einstellwert, sondern Beiwerk, und es
    // darf ein Update ruhig verlieren. Der Name traegt keine Endung - die
    // steht in der Konfiguration, damit der Inhaltstyp nicht aus dem
    // Dateinamen geraten werden muss.
    $p['ruhebild'] = $p['datadir'] . '/ruhebild';
    return $p;
}

/** Voreinstellungen. Muessen zu VORGABEN in bin/dashboard_dienst.py passen.
 *
 * Die Uebereinstimmung prueft der Reiter Test - ein Kommentar, der sie nur
 * behauptet, ist eine Absichtserklaerung. Bis 0.9.5 fehlte 'haptik' auf der
 * Python-Seite, obwohl genau hier Gleichheit zugesichert war.
 */
function db_vorgaben()
{
    return array(
        'miniserver'     => '1',
        /* Seit 0.9.44 (Punkt G1): 'auto' = wie LoxBerry (Entscheidung des Hausherrn 11.11.2026), daneben 0 und 1.
         * Eine dashboard.json mit Aktionstoken traegt tls schon (db_token() und das Formular schreiben alle
         * Vorgaben); ein dort stehendes 0 bleibt 0 (G3) - gemeldet wird der Widerspruch, umgedeutet wird nichts. */
        'tls'            => 'auto',
        'takt'           => 2,
        'http_rueckfall' => 1,
        'http_takt'      => 10,
        'steuerung_ein'  => 1,
        'aktionstoken'   => '',
        'wartezeit'      => 8,
        'vollbild'       => 1,
        'wach'           => 1,
        /* Ansagen auf den Tafeln (0.9.40): nie gesetzt = an; ein bewusstes AUS bleibt. */
        'ansage_ein'     => 1,
        'ansage_frist'   => 60,
        'ansage_gong'    => 1,
        'meldung'        => meld_vorgaben(db_meld_anlaesse(), db_meld_haken_vorgabe()),     // 0.9.52: Meldungen an SignalBot, ab Werk aus
        'schaubild'      => schaubild_vorgaben(),
        // Kurzes Ruetteln beim Antippen. Nur Android kann das; wo nicht,
        // passiert nichts.
        'haptik'         => 1,
        'farbe'          => 'dunkel',
        /* Neu in 0.9.6. Alle ab Werk AUS: eine bestehende dashboard.json
         * kennt die Schluessel nicht, also greift die Vorgabe auf JEDER
         * Anlage beim ersten Aufruf nach dem Update, ohne dass jemand etwas
         * angeklickt hat. Ein Vorgabewert, der dabei etwas veraendert, ist
         * ein Fehler (Hausregel). */
        'rotation'         => 0,    // Sekunden bis zur naechsten Seite, 0 = aus
        'nacht_von'        => '',   // "22:30", leer = kein Zeitplan
        'nacht_bis'        => '',
        'nacht_helligkeit' => 15,   // Prozent, 0 = Bildschirm schwarz
        'verlauf'          => 0,    // Verlaufskurve je Kachel
        'verlauf_punkte'   => 60,   // ein Punkt je Minute
        'sse'              => 0,    // Werte werden geschoben statt abgefragt
        'tafelsteuerung'   => 0,    // Loxone darf die Anzeigeseite umschalten
        /* Gesicherte Bausteine schalten. Ab Werk AUS, und das ist keine
         * Bequemlichkeit: wer in Loxone Config ein Visualisierungs-Passwort
         * setzt, will bei jedem Schaltvorgang gefragt werden. Steht das
         * Passwort hier hinterlegt, faellt genau diese Rueckfrage weg -
         * dafuer gibt es die PIN je Seite. Der Reiter Einstellungen sagt
         * das ausdruecklich. */
        'gesichert_schalten' => 0,
        /* Das Ruhebild - neu in 0.9.13, und ebenfalls ab Werk AUS. Es ist dem
         * Ambient Mode der Loxone-App nachempfunden (dort ab App und Config
         * 14.x, nur Querformat). Nachgebaut ist das VERHALTEN; eine
         * Schnittstelle dafuer gibt es bei Loxone nicht, und das Plugin
         * spricht auch keine an. */
        'ruhe_nach'      => 0,    // Sekunden ohne Beruehrung, 0 = aus
        'ruhe_uhr'       => 1,    // Uhrzeit und Datum gross
        'ruhe_wetter'    => 1,    // Wetterzeile, wenn ein Wetterdienst da ist
        'ruhe_kacheln'   => 6,    // Verknuepfungen, 0 bis 12
        'ruhe_seite'     => '',   // leer = die Seite, die gerade offen ist
        'ruhe_hell'      => 60,   // Prozent - "unaufdringlich" heisst dunkler
        'ruhe_bild'      => '',   // Endung des Hintergrundbilds, leer = keines
        /* Der Ambient-Modus - neu in 0.9.17, ebenfalls ab Werk AUS.
         *
         * Er ist etwas ANDERES als das Ruhebild, und die Loxone-App trennt
         * beides genauso: der Ambient-Modus ist die Tafel SELBST, gestaltet -
         * Uhrzeit, Datum und Wetter stehen dauerhaft ueber den Kacheln, das
         * Hintergrundbild liegt dahinter, und alles bleibt bedienbar. Das
         * Ruhebild dagegen tritt an die STELLE der Tafel, wenn niemand sie
         * beruehrt (bei Loxone heisst das Bildschirmschoner).
         *
         * Beide benutzen dasselbe Hintergrundbild ('ruhe_bild') und dieselbe
         * Wetterquelle - ein zweites Bild waere zwei Wahrheiten. */
        'ambient'        => 0,    // Uhr, Datum und Wetter dauerhaft ueber den Kacheln
        /* Der Eco-Modus - neu in 0.9.18, ab Werk AUS.
         *
         * Er senkt die Anzeige ab, wenn niemand das Tablet beruehrt - und
         * laesst dabei die Kacheln STEHEN. Das unterscheidet ihn vom
         * Ruhebild, das an ihre Stelle tritt, und von der Nachtabsenkung,
         * die nach der UHR geht statt nach der Beruehrung. Die Loxone-App
         * trennt die drei genauso.
         *
         * Nacht und Eco koennen zusammentreffen; dann gilt der DUNKLERE
         * von beiden - beide sagen 'jetzt soll es dunkel sein', und die
         * schaerfere Aussage gewinnt. */
        'eco_nach'       => 0,    // Sekunden ohne Beruehrung, 0 = nie
        'eco_hell'       => 30,   // Prozent, 0 = Bildschirm schwarz
        /* Die Wetterzeile aus eigenen Bausteinen - neu in 0.9.19, ab Werk leer.
         *
         * Loxones Wetterdienst ist nicht die einzige Wetterquelle einer Anlage.
         * Wer eine eigene Station hat (Ecowitt, Weather4Loxone, ein Fuehler am
         * Haus), hat die Werte laengst als gewoehnliche Bausteine in Loxone -
         * und die liest dieses Plugin ohnehin schon. Es braucht dafuer KEIN
         * MQTT und keine zweite Schnittstelle.
         *
         * Leer heisst: Loxones Wetterdienst, wie bisher. Sobald HIER etwas
         * steht, gilt ausschliesslich das - nie beides gemischt, das waeren
         * zwei Wahrheiten in einer Zeile. */
        'wetter_lage'    => '',   // Baustein-UUID, Text: "wolkenlos"
        'wetter_temp'    => '',   // Baustein-UUID, Zahl: Temperatur in °C
        'wetter_zusatz'  => '',   // Baustein-UUID, frei: Wind, Regen, Feuchte
        /* b1 (Verbesserungsbau 30.09.2026): Absender-Adressen (Tablets), die
         * fuer Seiten mit PIN keine PIN brauchen. Ab Werk leer - dann gilt
         * die PIN fuer jeden, wie bisher. Normalform: Adressen mit ", "
         * getrennt (db_pin_frei_lesen). */
        'pin_frei'       => '',
        /* Tafel-1 (Verbesserungsbau 30.09.2026): Tafeln zusaetzlich ueber
         * MQTT steuern (<praefix>/tafel/alle/seite, .../wecken). Ab Werk AUS;
         * der virtuelle Ausgang wirkt unabhaengig davon wie bisher. */
        'tafel_mqtt'         => 0,
        'tafel_mqtt_praefix' => 'dashboard',
        /* Gruppe 12 (0.9.37): Zustand ueber MQTT senden (ab Werk AN, auch beim Update - E5; bin/status_mqtt.py),
         * Befehle ueber MQTT annehmen (Befehlsbruecke, ab Werk AUS), Loxone-Abruf ueber HTTP (aktion=status und
         * aktion=tafel, ab Werk AUS; postinstall.sh setzt ihn beim Update auf 1, wenn ein gueltiges Aktionstoken
         * steht - E6). Der Tablet-Weg haengt an keinem der drei. */
        'mqtt_ein'           => 1,
        'befehle_mqtt_ein'   => 0,
        'endpunkt_ein'       => 0,
        /* 0.9.49: Haus-Themen fuer die Kachel Abfahrt lesen (bin/haus_mqtt.py) - ab Werk AUS. Ohne Haken laeuft
         * kein Leser, und die Kachel sagt "Haus-Themen sind ausgeschaltet". */
        'haus_abfahrt_ein'   => 0,
        /* 0.9.50: Kacheln duerfen Textbefehle von Alexa NG ausloesen (Kachelart textbefehl) - ab Werk AUS. Ohne Haken
         * geht kein Aufruf an Alexa NG, und die Kachel sagt "Textbefehle sind ausgeschaltet". */
        'alexa_textbefehl_ein' => 0,
    );
}

function db_json_lesen($pfad)
{
    if (!is_file($pfad)) { return array(); }
    $d = json_decode((string) @file_get_contents($pfad), true);
    return is_array($d) ? $d : array();
}

/* ---------------- Dateien lesen und schreiben ----------------
 *
 * C3, C4 und C12 (Durchgang 29.09.2026) sind eine Bauart:
 *   - Die Nebendatei hiess '<ziel>.tmp', ohne Prozessnummer. Oberflaeche und
 *     Dienst schrieben zugang.json gleichzeitig in DIESELBE Nebendatei:
 *     gemessen 1478 bis 2397 ungueltige Lesungen in drei Runden, danach
 *     fehlten Miniserver-Kennwort und Visualisierungs-Passwort.
 *   - Die Rechte kamen NACH dem Inhalt; zugang.json.tmp stand waehrend des
 *     Schreibens mit 0644 und lesbarem Kennwort da.
 *   - Ungueltiges JSON wurde als leere Datei gelesen. Der naechste Schreiber
 *     schrieb nur seine eigenen Schluessel zurueck, und db_token() wuerfelte
 *     bei einer beschaedigten dashboard.json ein neues Aktionstoken.
 * Jetzt: Nebendatei mit Prozessnummer, Rechte vor dem Inhalt, Laenge
 * pruefen, rename (Regeln/03, "Atomares Schreiben"). Die drei
 * Einrichtungsdateien werden STRENG gelesen: unlesbar ist ein Befund
 * ('kaputt'), keine leere Datei. */

/** Erst leer anlegen und schuetzen, dann fuellen, dann umbenennen.
 * true nur, wenn die Datei vollstaendig dasteht. */
function db_datei_schreiben($pfad, $inhalt, $rechte = null)
{
    $inhalt = (string) $inhalt;
    $ordner = dirname($pfad);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) { return false; }
    $tmp = $pfad . '.tmp.' . getmypid();
    $fh = @fopen($tmp, 'c');
    if ($fh === false) { return false; }
    if ($rechte !== null) { @chmod($tmp, $rechte); }
    $n = @ftruncate($fh, 0) ? @fwrite($fh, $inhalt) : false;
    @fflush($fh);
    @fclose($fh);
    if ($n !== strlen($inhalt)) { @unlink($tmp); return false; }
    if (!@rename($tmp, $pfad)) { @unlink($tmp); return false; }
    return true;
}

/** Erst kodieren, Rueckgabe pruefen, dann schreiben (Regeln/03). */
function db_json_schreiben($pfad, $daten, $rechte = null)
{
    $json = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { return false; }
    return db_datei_schreiben($pfad, $json, $rechte);
}

/** Streng lesen. $lage: 'ok', 'fehlt', 'kaputt' (kein JSON-Objekt) oder
 * 'unlesbar'. Rueckgabe das Feld, array() bei 'fehlt', sonst null. */
function db_json_lesen_streng($pfad, &$lage = null)
{
    clearstatcache(true, $pfad);
    if (!is_file($pfad)) {
        $lage = 'fehlt';
        return array();
    }
    $roh = @file_get_contents($pfad);
    if (!is_string($roh)) {
        $lage = 'unlesbar';
        return null;
    }
    $d = json_decode($roh, true);
    if (!is_array($d)) {
        $lage = 'kaputt';
        db_kaputt_melden($pfad, $roh);
        return null;
    }
    $lage = 'ok';
    return $d;
}

/** Eine beschaedigte Datei: Abschrift '<datei>.kaputt' und EINE Protokollzeile
 * je Stunde. Die Datei selbst bleibt liegen - wer sie ersetzt, entscheidet. */
function db_kaputt_melden($pfad, $roh)
{
    static $gemeldet = array();
    if (isset($gemeldet[$pfad]) || db_nur_lesen()) { return; }
    $gemeldet[$pfad] = 1;
    $ziel = $pfad . '.kaputt';
    if (!is_file($ziel) || (string) @file_get_contents($ziel) !== (string) $roh) {
        db_datei_schreiben($ziel, (string) $roh, 0600);
    }
    db_log_gebremst('kaputt_' . basename($pfad), basename($pfad) . ' ist beschaedigt (kein gueltiges JSON). '
        . 'Abschrift: ' . $ziel . '. Darueber wird nichts geschrieben, bis sie ersetzt ist.');
}

/** Eine Arbeit unter einer Sperrdatei (flock). Dieselbe Sperrdatei nimmt der
 * Dienst fuer zugang.json (bin/dashboard_dienst.py, zugang_sperre()). Laesst
 * sich die Sperrdatei nicht oeffnen, wird ohne Sperre gearbeitet - wie der
 * Dienst, wenn fcntl fehlt. */
function db_mit_sperre($sperrdatei, $arbeit)
{
    $ordner = dirname($sperrdatei);
    if (!is_dir($ordner)) { @mkdir($ordner, 0775, true); }
    $fh = @fopen($sperrdatei, 'c');
    if ($fh === false) {
        return call_user_func($arbeit);
    }
    @chmod($sperrdatei, 0600);
    @flock($fh, LOCK_EX);
    try {
        return call_user_func($arbeit);
    } finally {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
}

/* Es gibt bewusst nur EIN Sicherungsverfahren.
 *
 * Bis 0.9.5 liefen zwei nebeneinander: preupgrade.sh schrieb
 * <ordner>.backup.dashboard.json / .seiten.json / .zugang.json, und diese
 * Bibliothek zusaetzlich <ordner>.backup.json. Vier aehnlich heissende
 * Dateien flach nebeneinander, von denen die eine wie die Kurzform der
 * anderen aussah - und die PHP-Sicherung deckte ausgerechnet seiten.json
 * nicht ab, also gerade die Handarbeit.
 *
 * Schlimmer war die Wiederherstellung: sie sprang an, sobald dashboard.json
 * leer oder "{}" war. Nach einer Deinstallation und Neuinstallation holte
 * sie damit stillschweigend die alte Konfiguration samt altem Aktionstoken
 * zurueck. Eine saubere Neuinstallation war keine.
 *
 * Zustaendig sind jetzt preupgrade.sh (sichern), postinstall.sh
 * (wiederherstellen und die Sicherung wegraeumen) und uninstall/uninstall.
 * Bis 0.9.24 stand hier "uninstall.sh": die Datei im Wurzelordner ruft der
 * Installer nie auf (plugininstall.pl liest nur uninstall/uninstall, am
 * Geraet am 18.09.2026 gemessen). Sie ist seit 0.9.25 entfernt (I7).
 *
 * Der Sicherungsverlauf (0.9.26, weiter unten) ist kein zweites Verfahren
 * dieser Art: nichts liest ihn von selbst, und zurueckgespielt wird aus ihm
 * nur auf Knopfdruck - durch dieselbe Pruefung wie eine hochgeladene Datei.
 */

function db_config()
{
    $roh = db_json_lesen_streng(db_paths()['config'], $lage);
    return array_merge(db_vorgaben(), is_array($roh) ? $roh : array());
}

/** 'ok', 'fehlt', 'kaputt' oder 'unlesbar' (C12). */
function db_config_lage()
{
    db_json_lesen_streng(db_paths()['config'], $lage);
    return $lage;
}

/** C11 (Durchgang 29.09.2026): 0600 statt 0644 - die Datei traegt das
 * Aktionstoken (Regeln/05). C12: eine beschaedigte Datei wird nicht still
 * ueberschrieben; nur wer sie ausdruecklich ersetzt (Zurueckspielen, "Neues
 * Token erzeugen"), darf das - die Abschrift .kaputt bleibt daneben. */
function db_config_speichern($cfg, $trotz_kaputt = false)
{
    if (!$trotz_kaputt) {
        $lage = db_config_lage();
        if ($lage === 'kaputt' || $lage === 'unlesbar') { return false; }
    }
    return db_json_schreiben(db_paths()['config'], $cfg, 0600);
}

/** Leere Objekte des Rohtextes ($o, json_decode ohne true) im Feld $a wieder als Objekt fuehren (seit 0.9.43),
 *  damit json_encode() sie als {} und nicht als [] schreibt. Nur fuer db_config_vervollstaendigen(). */
function db_json_leere_objekte($a, $o)
{
    if (!is_array($a)) { return $a; }
    if (is_object($o)) {
        if (!get_object_vars($o) && $a === array()) { return new stdClass(); }
        foreach ($a as $k => $v) {
            $ks = (string) $k;
            if (is_array($v) && property_exists($o, $ks)) { $a[$k] = db_json_leere_objekte($v, $o->$ks); }
        }
    } elseif (is_array($o)) {
        foreach ($a as $k => $v) {
            if (is_array($v) && array_key_exists($k, $o)) { $a[$k] = db_json_leere_objekte($v, $o[$k]); }
        }
    }
    return $a;
}

/**
 * Fehlende Vorgaben EINMAL in dashboard.json schreiben (seit 0.9.43, Regeln/05).
 *
 * Bis 0.9.42 ergaenzten db_config() und der Dienst (VORGABEN in bin/dashboard_dienst.py) fehlende Schluessel nur
 * im Speicher; in die Datei kamen sie erst mit dem naechsten Speichern im Formular. Am Geraet fehlten am
 * 11.11.2026 ansage_ein, ansage_frist und ansage_gong. Aufgerufen ueber bin/db_vervollstaendigen.php beim
 * Dienststart (main() in bin/dashboard_dienst.py, vor dem ersten Lesen der Konfiguration) und aus postupgrade.sh
 * (dort ist die Marke schon fort; den Dienst startet postinstall.sh bei einer Aktualisierung noch MIT Marke, und
 * dann schreibt diese Funktion nichts).
 *
 * - Nur mit LoxBerry-Wurzel, nicht waehrend einer Aktualisierung (gueltige Marke, db_upgrade_marke()), und nur,
 *   wenn dashboard.json ein Objekt ist und ein gueltiges Aktionstoken traegt (db_token_gueltig(), das Merkwort).
 *   Eine fehlende, kaputte oder tokenlose Datei bleibt, wie sie ist (db_token() und das Speichern sind dafuer
 *   zustaendig); es entsteht auch keine Abschrift .kaputt.
 * - Geschrieben werden die WERTE AUS DER DATEI plus die fehlenden Vorgaben, nicht die von db_config()
 *   zusammengefuehrten; fremde Schluessel bleiben stehen. db_config() kennt keine Lese-Regel fuer Bestandsdateien
 *   (ein fehlender Schluessel liest die Vorgabe; fuer ansage_ein heisst das "an"), deshalb ist die Vorgabe hier
 *   auch der geschriebene Wert. Den Uebergang von endpunkt_ein beim Update (E6) macht postinstall.sh vorher.
 *   Nur die Schluessel aus db_vorgaben() - genau die, die das Speichern im Formular ohnehin schreibt.
 * - Geschrieben wird ueber db_config_speichern() (0600, unteilbar). Eine Zweitschrift hat diese Linie nicht.
 * - Genau eine Protokollzeile mit den Namen, nie mit Werten.
 *
 * Rueckgabe: array('stand' => ruht|ohne_datei|ohne_merkwort|vollstaendig|ergaenzt|fehler, 'schluessel' => array())
 */
function db_config_vervollstaendigen()
{
    $p = db_paths();
    $marke = db_upgrade_marke();
    if ($p['home'] === '' || $marke[1]) {
        return array('stand' => 'ruht', 'schluessel' => array());
    }
    clearstatcache(true, $p['config']);
    if (!is_file($p['config'])) {
        return array('stand' => 'ohne_datei', 'schluessel' => array());
    }
    $roh = @file_get_contents($p['config']);
    $datei = is_string($roh) ? json_decode($roh, true) : null;
    if (!is_array($datei) || !isset($datei['aktionstoken']) || !db_token_gueltig($datei['aktionstoken'])) {
        return array('stand' => 'ohne_merkwort', 'schluessel' => array());
    }
    $fehlend = array();
    foreach (db_vorgaben() as $k => $w) {
        if (!array_key_exists($k, $datei)) {
            $datei[$k] = $w;
            $fehlend[] = $k;
        }
    }
    if (!$fehlend) {
        return array('stand' => 'vollstaendig', 'schluessel' => array());
    }
    // Ein leeres Objekt der Datei ({}) bliebe nach json_decode(..., true) ein leeres Feld und kaeme als []
    // zurueck - der Rohwert wird erhalten.
    $datei = db_json_leere_objekte($datei, json_decode($roh));
    if (!db_config_speichern($datei)) {
        db_log('Konfiguration NICHT vervollstaendigt: dashboard.json liess sich nicht schreiben ('
            . count($fehlend) . ' fehlende Schluessel).');
        return array('stand' => 'fehler', 'schluessel' => $fehlend);
    }
    db_log('Konfiguration vervollstaendigt - ' . count($fehlend)
        . ' fehlende Vorgaben in dashboard.json geschrieben: ' . implode(', ', $fehlend));
    return array('stand' => 'ergaenzt', 'schluessel' => $fehlend);
}

/* ---------------- Zugangsdaten ----------------
 *
 * Zugangsdaten stehen NIE in der Konfiguration, die die Oberflaeche anzeigt,
 * sondern in einer eigenen Datei mit Rechten 0600. Angezeigt wird nie ihr
 * Wert - nur, ob einer da ist.
 */

function db_zugang()
{
    return db_json_lesen(db_paths()['geheim']);
}

function db_zugang_speichern($adresse, $port, $benutzer, $passwort)
{
    return db_zugang_aendern(function ($alt) use ($adresse, $port, $benutzer, $passwort) {
        if ($adresse === '') {
            // Leere Adresse heisst: wieder die LoxBerry-Zugangsdaten benutzen.
            unset($alt['adresse'], $alt['port'], $alt['benutzer'], $alt['passwort']);
        } else {
            $alt['adresse']  = $adresse;
            $alt['port']     = (int) $port;
            $alt['benutzer'] = $benutzer;
            // Leeres Kennwort heisst: das bisherige behalten.
            if ($passwort !== '') { $alt['passwort'] = $passwort; }
        }
        return $alt;
    });
}

/** Lesen, aendern, schreiben - unter der gemeinsamen Sperre mit dem Dienst
 * (C3, Durchgang 29.09.2026; Gegenstueck zugang_sperre() in
 * bin/dashboard_dienst.py). Bis 0.9.25 las jeder Schreiber ohne Sperre und
 * schrieb nur seine eigenen Schluessel zurueck - was der andere dazwischen
 * geschrieben hatte, war weg. Eine beschaedigte Datei wird nicht still ueber-
 * schrieben ($trotz_kaputt nur beim ausdruecklichen Zurueckspielen).
 * $aenderung bekommt den bisherigen Inhalt und gibt den neuen zurueck; gibt
 * sie keine Liste zurueck, wird nichts geschrieben. */
function db_zugang_aendern($aenderung, $trotz_kaputt = false)
{
    $p = db_paths();
    return db_mit_sperre($p['configdir'] . '/zugang.sperre',
        function () use ($p, $aenderung, $trotz_kaputt) {
            $alt = db_json_lesen_streng($p['geheim'], $lage);
            if (($lage === 'kaputt' || $lage === 'unlesbar') && !$trotz_kaputt) {
                return false;
            }
            $neu = call_user_func($aenderung, is_array($alt) ? $alt : array());
            if (!is_array($neu)) { return true; }
            return db_json_schreiben($p['geheim'], $neu, 0600);
        });
}

/** Das Visualisierungs-Passwort - eigene Datei, Rechte 0600.
 *
 * Es steht NIE in dashboard.json: die zeigt die Oberflaeche an. Angezeigt
 * wird auch hier nur, OB eines hinterlegt ist - nie sein Wert, auch nicht
 * verkuerzt. Es verlaesst den LoxBerry nicht: allein der Dienst bildet daraus
 * den Hash und schickt den an den Miniserver.
 *
 * '--' als Eingabe loescht es. Ein leeres Feld behaelt das bisherige - sonst
 * loescht jedes Speichern der Einstellungen es unbemerkt weg.
 */
function db_visu_speichern($pw)
{
    if ($pw === '') { return true; }
    return db_zugang_aendern(function ($alt) use ($pw) {
        if ($pw === '--') {
            unset($alt['visu_pw']);
        } else {
            $alt['visu_pw'] = $pw;
        }
        return $alt;
    });
}

function db_visu_da()
{
    $z = db_zugang();
    return !empty($z['visu_pw']) ? 1 : 0;
}

/** Der LoxBerry-Eintrag des gewaehlten Miniservers aus general.json (dieselbe Wahl wie der Dienst: die Nummer,
 * sonst der erste Eintrag), oder null. */
function db_ms_eintrag($cfg)
{
    $g = db_paths()['home'] !== '' ? db_json_lesen(db_paths()['home'] . '/config/system/general.json') : array();
    $alle = isset($g['Miniserver']) && is_array($g['Miniserver']) ? $g['Miniserver'] : array();
    $nr = isset($cfg['miniserver']) ? (string) $cfg['miniserver'] : '1';
    $ms = isset($alle[$nr]) ? $alle[$nr] : (count($alle) ? reset($alle) : null);
    return is_array($ms) ? $ms : null;
}

/** Ist tls ein erlaubter Wert? '' oder der Grund (seit 0.9.44, Punkt G1). Nur genau 'auto', 0, 1 und 2 - kein
 * true, kein "1", kein 1.0 (dieselbe Regel wie verbindungsart() in bin/dashboard_dienst.py). */
function db_wert_tls($w)
{
    return ($w === 'auto' || $w === 0 || $w === 1 || $w === 2) ? '' : db_t('EINST.FEHLER_TLS');
}

/** Die Verbindung zum Miniserver, wie der Dienst sie waehlt (seit 0.9.44, Punkt G; dieselbe Regel wie
 * verbindungsart() in bin/dashboard_dienst.py, der Selbsttest des Dienstes eicht sie dort). general.json
 * Miniserver.<nr>: Preferhttps "1" oder Transport "https" heisst, der LoxBerry fuehrt den Miniserver
 * verschluesselt (am Geraet 11.11.2026: Transport https, Preferhttps 1, Porthttps 443, Port 80). Port bei TLS
 * Porthttps (fehlt oder ungueltig: 443), sonst Port (fehlt: 80); beim eigenen Zugang der eingetragene Port.
 * Rueckgabe: wahl, lb_https, tls (null bei ungueltiger Wahl), port, widerspruch (tls=0, der LoxBerry sagt
 * aber https). */
function db_ms_verbindung($cfg, $eigen_port = null)
{
    $ms = db_ms_eintrag($cfg);
    $ms = is_array($ms) ? $ms : array();
    $pref = isset($ms['Preferhttps']) ? $ms['Preferhttps'] : null;
    $lb_https = ($pref === true || (is_scalar($pref) && !is_bool($pref) && trim((string) $pref) === '1'))
        || (isset($ms['Transport']) && is_string($ms['Transport']) && strtolower(trim($ms['Transport'])) === 'https');
    $wahl = array_key_exists('tls', $cfg) ? $cfg['tls'] : 'auto';
    $aus = array('wahl' => $wahl, 'lb_https' => $lb_https, 'tls' => null, 'port' => 0, 'widerspruch' => false);
    if (db_wert_tls($wahl) !== '') { return $aus; }
    $aus['tls'] = $wahl === 'auto' ? $lb_https : ($wahl === 1 || $wahl === 2);
    if ($eigen_port !== null) {
        $aus['port'] = (int) $eigen_port > 0 ? (int) $eigen_port : 80;
    } elseif ($aus['tls']) {
        $roh = isset($ms['Porthttps']) && is_scalar($ms['Porthttps']) ? trim((string) $ms['Porthttps']) : '';
        $n = preg_match('/^\d{1,5}$/', $roh) ? (int) $roh : 0;
        $aus['port'] = ($n >= 1 && $n <= 65535) ? $n : 443;
    } else {
        $roh = isset($ms['Port']) && is_scalar($ms['Port']) ? trim((string) $ms['Port']) : '';
        $aus['port'] = ($roh !== '' && preg_match('/^\d{1,5}$/', $roh)) ? (int) $roh : 80;
    }
    $aus['widerspruch'] = ($wahl === 0 && $lb_https);
    return $aus;
}

/** Die Miniserver-Daten so, wie der Dienst sie sieht - ohne das Kennwort. Seit 0.9.44 (Punkt G1) ist 'port' der
 * Port, mit dem der Dienst verbindet (bei TLS Porthttps), 'verbindung' das Ergebnis von db_ms_verbindung(). */
function db_miniserver()
{
    $z = db_zugang();
    $cfg = db_config();
    if (!empty($z['adresse']) && !empty($z['benutzer'])) {
        $vb = db_ms_verbindung($cfg, (int) $z['port']);
        return array('quelle' => 'eigen', 'name' => 'eigener Zugang',
                     'adresse' => (string) $z['adresse'], 'port' => (int) $z['port'],
                     'verbindung' => $vb,
                     'benutzer' => (string) $z['benutzer'],
                     'passwort_da' => !empty($z['passwort']) ? 1 : 0);
    }
    $nr = (string) $cfg['miniserver'];
    $ms = db_ms_eintrag($cfg);
    if (!is_array($ms)) { return array(); }
    $ip = isset($ms['Ipaddress']) ? $ms['Ipaddress'] : (isset($ms['IPAddress']) ? $ms['IPAddress'] : '');
    if ($ip === '') { return array(); }
    $vb = db_ms_verbindung($cfg);
    return array('quelle' => 'loxberry',
                 'name' => isset($ms['Name']) ? $ms['Name'] : ('Miniserver ' . $nr),
                 'adresse' => (string) $ip,
                 'port' => $vb['tls'] !== null ? (int) $vb['port'] : (int) (isset($ms['Port']) ? $ms['Port'] : 80),
                 'verbindung' => $vb,
                 /* D9 + E1: Admin_raw ist der Klartext (LoxBerry miniserver.cgi, migrate_generalcfg); Admin traegt
                  * ihn uri_escape-kodiert. rawurldecode, nicht urldecode: ein "+" im Namen bleibt "+". */
                 'benutzer' => (string) (isset($ms['Admin_raw']) && $ms['Admin_raw'] !== '' ? $ms['Admin_raw']
                     : rawurldecode((string) (isset($ms['Admin']) ? $ms['Admin'] : ''))),
                 'passwort_da' => (!empty($ms['Pass_raw']) || !empty($ms['Pass'])) ? 1 : 0);
}

/** Liste aller Miniserver aus der LoxBerry-Konfiguration. */
function db_miniserver_liste()
{
    $g = db_paths()['home'] !== '' ? db_json_lesen(db_paths()['home'] . '/config/system/general.json') : array();
    $alle = isset($g['Miniserver']) && is_array($g['Miniserver']) ? $g['Miniserver'] : array();
    $out = array();
    foreach ($alle as $nr => $ms) {
        if (!is_array($ms)) { continue; }
        $ip = isset($ms['Ipaddress']) ? $ms['Ipaddress'] : (isset($ms['IPAddress']) ? $ms['IPAddress'] : '');
        $out[(string) $nr] = (isset($ms['Name']) ? $ms['Name'] : ('Miniserver ' . $nr))
                           . ' (' . $ip . ')';
    }
    return $out;
}

/* ---------------- Kacheltabelle, Struktur, Dashboard ---------------- */

function db_kacheltabelle()
{
    static $t = null;
    if ($t !== null) { return $t; }
    // Nur EIN Pfad. Bis 0.9.5 stand daneben ein zweiter, der als Rueckfall
    // fuer das ausgepackte Archiv gedacht war: installiert zeigte er ins
    // Leere (<home>/webfrontend/html/templates/...), und im Archiv war er
    // Zeichen fuer Zeichen derselbe, den db_paths() ohnehin liefert. Er
    // konnte in keiner der beiden Lagen greifen und liess einen zweiten
    // Fundort vermuten, den es nicht gibt.
    $d = db_json_lesen(db_paths()['kacheln']);
    if (!empty($d['typen'])) { $t = $d; return $t; }
    $t = array('typen' => array(), 'generisch' => array('kachel' => 'generisch'),
               'groessen' => array(), 'vorgabegroesse' => array());
    return $t;
}

/** Die Zeile der Kacheltabelle zu einem Loxone-Typ, oder die generische. */
function db_typzeile($loxtyp)
{
    $t = db_kacheltabelle();
    $typen = isset($t['typen']) && is_array($t['typen']) ? $t['typen'] : array();
    if ($loxtyp !== '' && isset($typen[$loxtyp]) && is_array($typen[$loxtyp])) {
        return $typen[$loxtyp];
    }
    return isset($t['generisch']) && is_array($t['generisch']) ? $t['generisch'] : array();
}

function db_struktur()  { return db_json_lesen(db_paths()['datadir'] . '/struktur.json'); }
function db_abbild()    { return db_json_lesen(db_paths()['datadir'] . '/abbild.json'); }
function db_zustand()   { return db_json_lesen(db_paths()['datadir'] . '/zustand.json'); }

/** Die Verlaufsreihen des Dienstes - ein Punkt je Minute, nur Zahlenwerte. */
function db_verlauf()
{
    $d = db_json_lesen(db_paths()['verlauf']);
    return isset($d['reihen']) && is_array($d['reihen']) ? $d['reihen'] : array();
}

/* ---------------- Steuerung der Anzeigeseite durch Loxone ----------------
 *
 * Ein Wandtablet soll bei Alarm auf die Sicherheitsseite springen und nachts
 * dunkel werden koennen - beides weiss nur Loxone. Der Miniserver legt den
 * Wunsch ueber einen virtuellen Ausgang im Endpunkt ab, die Anzeigeseite
 * holt ihn beim naechsten Takt ab.
 *
 * Bewusst eine Datei und kein Push: die Anzeigeseite fragt ohnehin im Takt,
 * und ein zweiter Uebertragungsweg waere eine zweite Fehlerquelle.
 */

/** EIN Tafelbefehl - genau die Felder, die dieser Aufruf nennt.
 *
 * Bis 0.9.12 hiess die Funktion db_tafel_setzen() und schrieb ein einzelnes
 * Feld in die vorhandene Datei. Damit war tafel.json kein Befehl, sondern ein
 * Sack mit den letzten Werten - und weil die Anzeigeseite auf jede NEUE
 * laufende Nummer alle Felder erneut anwendet, wirkte jeder frueher gesetzte
 * Wert bei jedem spaeteren Befehl wieder mit.
 *
 * Der Ablauf, der schiefging: abends '&hell=20', am naechsten Tag '&seite=flur'.
 * Der zweite Aufruf erhoeht nur die Nummer; 'hell' steht weiter auf 20, die
 * Tafel liest 't.hell >= 0' und legt den Nachtschleier wieder auf. Ein
 * Befehl, der laut Kopfzeile nur die Seite umschaltet, dunkelte den
 * Bildschirm ab - und weil die Seite dieselbe blieb, loeste ihn auch kein
 * Neuaufbau wieder auf. Dasselbe mit '&wach=1', das danach jeden Befehl
 * begleitete.
 *
 * Jetzt gilt: was dieser Aufruf nicht nennt, steht ausdruecklich auf 'nichts
 * gesagt' (seite '', wach 0, hell -1). Und ein Aufruf, der drei Felder
 * setzt, erhoeht die Nummer EINMAL, nicht dreimal.
 */
function db_tafel_befehl($felder)
{
    /* C8 (Durchgang 29.09.2026): Befehle, die kurz nacheinander kommen,
     * werden ZUSAMMENGEFUEHRT. Bis 0.9.25 ersetzte jeder Befehl die ganze
     * Datei, und die Anzeigeseite sieht nur die neueste Nummer: kamen
     * '&seite=b' und '&wach=1' innerhalb eines Takts, ging die Seite verloren
     * (gemessen, E7 des Code-Pruefers). Innerhalb von zwei Anzeigetakten
     * (mindestens 2 s) bleiben die Felder des vorigen Befehls stehen, soweit
     * der neue sie nicht selbst nennt. Danach gilt wieder "nichts gesagt" -
     * der Fehler aus 0.9.12 (ein alter Wert wirkt bei jedem spaeteren Befehl
     * mit) kehrt damit nicht zurueck.
     * Rueckgabe true nur, wenn tafel.json vollstaendig geschrieben ist - der
     * Endpunkt antwortet sonst mit 500. */
    $p = db_paths();
    $cfg = db_config();
    $fenster = max(2, 2 * max(1, min(30, (int) $cfg['takt'])));
    return db_mit_sperre($p['datadir'] . '/tafel.sperre', function () use ($p, $felder, $fenster) {
        $alt = db_json_lesen($p['tafel']);
        $d = array('seite' => '', 'wach' => 0, 'hell' => -1, 'ruhe' => -1);
        $ts = isset($alt['ts']) && is_numeric($alt['ts']) ? (int) $alt['ts'] : 0;
        $abstand = time() - $ts;
        if ($ts > 0 && $abstand >= 0 && $abstand < $fenster) {
            foreach (array_keys($d) as $f) {
                if (array_key_exists($f, $alt)) { $d[$f] = $alt[$f]; }
            }
        }
        foreach (array('seite', 'wach', 'hell', 'ruhe') as $f) {
            if (array_key_exists($f, (array) $felder)) { $d[$f] = $felder[$f]; }
        }
        $d['ts'] = time();
        // Jede Aenderung bekommt eine laufende Nummer. Die Anzeigeseite fuehrt
        // sie mit und reagiert nur auf eine NEUE.
        $d['nr'] = (int) (isset($alt['nr']) ? $alt['nr'] : 0) + 1;
        return db_json_schreiben($p['tafel'], $d);
    });
}

function db_tafel_lesen()
{
    $d = db_json_lesen(db_paths()['tafel']);
    return array(
        'nr'      => (int) (isset($d['nr']) ? $d['nr'] : 0),
        'seite'   => (string) (isset($d['seite']) ? $d['seite'] : ''),
        'wach'    => (int) (isset($d['wach']) ? $d['wach'] : 0),
        'hell'    => (int) (isset($d['hell']) ? $d['hell'] : -1),
        // -1 heisst "nichts gesagt". Ein Tafelbefehl, der 'ruhe' nicht nennt,
        // schaltet das Ruhebild weder ein noch aus.
        'ruhe'    => (int) (isset($d['ruhe']) ? $d['ruhe'] : -1),
        'ts'      => (int) (isset($d['ts']) ? $d['ts'] : 0),
    );
}

/* ---------------- Tafeln einzeln ansprechen und Tafelliste (0.9.39, Entscheidung Hausherr 02.11.2026) ----
 *
 * Name: vergibt der Anwender in der Adresse der Tafel (tafel.php?...&tafel=flur). Bewusst kein Schluessel im Browser
 * des Tablets: der kann verschwinden (Safari raeumt Seitendaten ab), die Adresse bleibt, und ein fremdes Plugin wie
 * LOXi2DO oeffnet genau sie. Erlaubt: kleiner Buchstabe vorn, dann a-z, 0-9, _ , hoechstens 24 Zeichen - keine
 * MQTT-Sonderzeichen, und jede Ebene passt in die Regel der Befehlsbruecke (bb_ebene_gueltig: kein Bindestrich).
 *
 * Befehl an eine Tafel: liegt NICHT in tafel.json. Das ist die Datei der Befehle an alle, mit eigener laufender Nummer,
 * und der alte Weg bin/tafel_mqtt.py schreibt sie als Ganzes neu. tafel_ziele.json haelt je Name einen Befehl mit eigener
 * Nummer, unter derselben Sperre und nach derselben Zusammenfuehrung; ein Befehl an Tafel A kann so den an Tafel B nicht
 * verdraengen, auch wenn beide in einen Anzeigetakt fallen. Wer keinen Namen traegt, liest diese Datei nie.
 *
 * Tafelliste: jede offene Tafel meldet sich mit aktion=melden (alle 60 s). tafeln.json traegt Name oder Kennung, letzte
 * Meldung, aktive Seite und den Stand des Wake Lock - nie eine IP-Adresse. Laenge begrenzt: hoechstens DB_TAFEL_MAX_NAMEN
 * benannte und DB_TAFEL_MAX_UNBENANNT unbenannte; unbenannte fallen nach DB_TAFEL_UNBENANNT_S von selbst heraus.
 * Ausgefallen ist eine benannte Tafel nach DB_TAFEL_AUS_S ohne Meldung; tragen mehrere Geraete den Namen (db_tafel_geraete()),
 * zaehlt das stillste. Dieselbe Regel rechnet bin/status_mqtt.py. */
if (!defined('DB_TAFEL_AUS_S')) { define('DB_TAFEL_AUS_S', 300); }
if (!defined('DB_TAFEL_MELDE_S')) { define('DB_TAFEL_MELDE_S', 60); }
if (!defined('DB_TAFEL_MAX_NAMEN')) { define('DB_TAFEL_MAX_NAMEN', 24); }
if (!defined('DB_TAFEL_MAX_UNBENANNT')) { define('DB_TAFEL_MAX_UNBENANNT', 16); }
if (!defined('DB_TAFEL_UNBENANNT_S')) { define('DB_TAFEL_UNBENANNT_S', 3600); }
if (!defined('DB_TAFEL_WEG_S')) { define('DB_TAFEL_WEG_S', 3600); }
if (!defined('DB_TAFEL_NEBEN_S')) { define('DB_TAFEL_NEBEN_S', 1800); }

/** Ein Tafelname: streng, VOR jeder Umwandlung. "alle" und "unbenannt" sind vergeben. */
function db_tafel_name_gueltig($n)
{
    return is_string($n) && preg_match('/^[a-z][a-z0-9_]{0,23}\z/', $n) === 1
        && !in_array($n, array('alle', 'unbenannt'), true);
}

function db_tafeln_datei()
{
    return db_paths()['datadir'] . '/tafeln.json';
}

/** tafeln.json in fester Form; was nicht passt, faellt beim Lesen heraus. */
function db_tafeln_lesen()
{
    $d = db_json_lesen(db_tafeln_datei());
    $aus = array('namen' => array(), 'unbenannt' => array(), 'weg' => array());
    foreach (array('namen', 'unbenannt') as $art) {
        foreach ((isset($d[$art]) && is_array($d[$art])) ? $d[$art] : array() as $k => $e) {
            $k = (string) $k;
            $gut = $art === 'namen' ? db_tafel_name_gueltig($k) : preg_match('/^[a-z0-9]{4,12}\z/', $k) === 1;
            if ($gut && is_array($e) && isset($e['ts']) && is_numeric($e['ts'])) {
                $aus[$art][$k] = $e;
            }
        }
    }
    foreach ((isset($d['weg']) && is_array($d['weg'])) ? $d['weg'] : array() as $k => $t) {
        if (db_tafel_name_gueltig((string) $k) && is_numeric($t) && !isset($aus['namen'][(string) $k])) {
            $aus['weg'][(string) $k] = (int) $t;
        }
    }
    return $aus;
}

/** Abgelaufene Eintraege heraus: unbenannte nach einer Stunde Stille, die Merker "aus der Liste genommen" ebenso. */
function db_tafeln_kuerzen(array $d, $jetzt)
{
    foreach ($d['unbenannt'] as $k => $e) {
        if ($jetzt - (int) $e['ts'] > DB_TAFEL_UNBENANNT_S) { unset($d['unbenannt'][$k]); }
    }
    foreach ($d['weg'] as $k => $t) {
        if ($jetzt - (int) $t > DB_TAFEL_WEG_S) { unset($d['weg'][$k]); }
    }
    return $d;
}

/**
 * Die Geraete eines Namens: Kennung => letzte Meldung. Als mehrere (zahl) gelten sie, wenn sie DB_TAFEL_NEBEN_S lang zugleich
 * senden - ein kurz geoeffnetes Telefon oder ein ausgetauschtes Tablet zaehlt nicht. stillste: letzte Meldung des stillsten.
 */
function db_tafel_geraete(array $e, $jetzt)
{
    arsort($e['geraete']);
    $da = count(array_filter($e['geraete'], function ($t) use ($jetzt) { return $jetzt - (int) $t <= DB_TAFEL_AUS_S; }));
    if ($da <= $e['zahl']) {
        unset($e['seit']);
    } elseif (!isset($e['seit'])) {
        $e['seit'] = $jetzt;
    } elseif ($jetzt - (int) $e['seit'] >= DB_TAFEL_NEBEN_S) {
        $e['zahl'] = $da;
        unset($e['seit']);
    }
    $e['geraete'] = array_slice($e['geraete'], 0, max($da, $e['zahl']), true);
    unset($e['stillste']);
    if ($e['zahl'] > 1) { $e['stillste'] = (int) min(array_slice($e['geraete'], 0, $e['zahl'])); }
    return $e;
}

/**
 * Die Meldung einer Tafel (aktion=melden). Rueckgabe array(HTTP-Code, Antwort). Nimmt nur, was den Mustern genuegt; keine
 * IP-Adresse, kein Browsername. Unveraendert und juenger als 20 s: kein Schreiben (eine Tafel, die neu laedt, meldet
 * sich sofort wieder).
 */
function db_tafel_melden($tafel, $kennung, $seite, $wl, $api, $sc, $falsch, $jetzt = null, $ton = null, $an = null, $ae = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $name = '';
    if ($tafel !== null && $tafel !== '') {
        if (!db_tafel_name_gueltig($tafel)) {
            return array(400, array('ok' => 0, 'grund' => 'TAFEL_UNGUELTIG', 'meldung' => db_t('EP.TAFEL_NAME')));
        }
        $name = $tafel;
    }
    $k = (is_string($kennung) && preg_match('/^[a-z0-9]{4,12}\z/', $kennung)) ? $kennung : '';
    if ($name === '' && $k === '') {
        return array(400, array('ok' => 0, 'grund' => 'KENNUNG_UNGUELTIG', 'meldung' => db_t('EP.TAFEL_KENNUNG')));
    }
    if (!is_dir(db_paths()['datadir'])) {
        return array(503, array('ok' => 0, 'grund' => 'KEIN_DATENORDNER', 'meldung' => db_t('EP.SCHREIBFEHLER')));
    }
    $e = array('ts' => $jetzt,
               'seite' => (is_string($seite) && preg_match('/^[a-z0-9-]{1,60}\z/', $seite)) ? $seite : '',
               'wl' => (is_string($wl) && in_array($wl, array('ok', 'fehlt', 'abgelehnt', 'aus', 'offen'), true)) ? $wl : 'offen',
               'api' => $api === '1' ? 1 : 0, 'sc' => $sc === '1' ? 1 : 0,
               // 0.9.40: Ton und letzte Ansage, nur nach Muster.
               'ton' => (is_string($ton) && in_array($ton, array('frei', 'gesperrt', 'aus'), true)) ? $ton : 'offen',
               'an' => (is_string($an) && preg_match('/^[0-9]{1,9}\z/', $an)) ? (int) $an : 0,
               'ae' => (is_string($ae) && in_array($ae, array('gesprochen', 'gong', 'text', 'verfallen', 'fehler'), true)) ? $ae : '');
    $datei = db_tafeln_datei();
    return db_mit_sperre(db_paths()['datadir'] . '/tafeln.sperre', function () use ($name, $k, $e, $falsch, $jetzt, $datei) {
        $d = db_tafeln_kuerzen(db_tafeln_lesen(), $jetzt);
        foreach ($d['namen'] as $n => $x) {     // umbenannt: das Geraet zaehlt unter dem alten Namen nicht mehr mit
            if ($n !== $name && $k !== '' && isset($x['geraete'][$k], $x['zahl']) && $x['zahl'] > 1) {
                unset($x['geraete'][$k]);
                $x['zahl']--;
                $d['namen'][$n] = db_tafel_geraete($x, $jetzt);
            }
        }
        if ($name !== '') {
            $alt = isset($d['namen'][$name]) ? $d['namen'][$name] : null;
            if ($alt === null && count($d['namen']) >= DB_TAFEL_MAX_NAMEN) {
                return array(409, array('ok' => 0, 'grund' => 'TAFEL_VOLL', 'meldung' => sprintf(db_t('EP.TAFEL_VOLL'), DB_TAFEL_MAX_NAMEN)));
            }
            $e['kennung'] = $k;
            /* Zwei Geraete mit demselben Namen: jedes bekaeme jeden Befehl, und die Liste zeigte abwechselnd beide. */
            if ($alt !== null && $k !== '' && isset($alt['kennung']) && $alt['kennung'] !== '' && $alt['kennung'] !== $k
                    && $jetzt - (int) $alt['ts'] <= 2 * DB_TAFEL_MELDE_S) {
                $e['doppelt'] = $jetzt;
            } elseif ($alt !== null && isset($alt['doppelt']) && $jetzt - (int) $alt['doppelt'] <= DB_TAFEL_AUS_S) {
                $e['doppelt'] = (int) $alt['doppelt'];
            }
            $e['geraete'] = isset($alt['geraete']) && is_array($alt['geraete']) ? $alt['geraete'] : array();
            $e['zahl'] = isset($alt['zahl']) ? max(1, (int) $alt['zahl']) : 1;
            if (isset($alt['seit'])) { $e['seit'] = (int) $alt['seit']; }
            if ($k !== '') { $e['geraete'][$k] = $jetzt; }
            $e = db_tafel_geraete($e, $jetzt);
            if ($alt !== null && $jetzt - (int) $alt['ts'] < 20 && !isset($d['weg'][$name])) {
                $vgl = $alt;
                unset($vgl['ts'], $vgl['geraete'], $vgl['stillste']);
                $neu = $e;
                unset($neu['ts'], $neu['geraete'], $neu['stillste']);
                if ($vgl == $neu) { return array(200, array('ok' => 1)); }
            }
            $d['namen'][$name] = $e;
            unset($d['weg'][$name]);
            if ($k !== '') { unset($d['unbenannt'][$k]); }
        } else {
            $alt = isset($d['unbenannt'][$k]) ? $d['unbenannt'][$k] : null;
            $e['falsch'] = $falsch === '1' ? 1 : 0;
            if ($alt !== null && $jetzt - (int) $alt['ts'] < 20) {
                $vgl = $alt;
                unset($vgl['ts']);
                $neu = $e;
                unset($neu['ts']);
                if ($vgl == $neu) { return array(200, array('ok' => 1)); }
            }
            if ($alt === null && count($d['unbenannt']) >= DB_TAFEL_MAX_UNBENANNT) {
                /* Laenge begrenzt: die am laengsten stille unbenannte Tafel geht. */
                $aeltester = null;
                foreach ($d['unbenannt'] as $u => $x) {
                    if ($aeltester === null || (int) $x['ts'] < (int) $d['unbenannt'][$aeltester]['ts']) { $aeltester = $u; }
                }
                unset($d['unbenannt'][$aeltester]);
            }
            $d['unbenannt'][$k] = $e;
        }
        if (!db_json_schreiben($datei, $d)) {
            return array(500, array('ok' => 0, 'grund' => 'SCHREIBFEHLER', 'meldung' => db_t('EP.SCHREIBFEHLER')));
        }
        return array(200, array('ok' => 1));
    });
}

/**
 * Eine Tafel aus der Liste nehmen (Reiter Dashboards). $wer: "n:<name>" oder "u:<kennung>". Eine benannte bleibt eine
 * Stunde als Merker stehen: so lange sendet der Dienst -1 auf ihr ok (Regeln/07, Wachliste: ein verschwundener Eintrag
 * bekommt einen eigenen Wert, nicht gar keinen). Rueckgabe true/false, null = kein gueltiger Eintrag.
 */
function db_tafel_vergessen($wer, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    if (!is_string($wer) || !preg_match('/^(n|u):([a-z0-9_]{1,24})\z/', $wer, $m)) { return null; }
    $datei = db_tafeln_datei();
    return db_mit_sperre(db_paths()['datadir'] . '/tafeln.sperre', function () use ($m, $jetzt, $datei) {
        $d = db_tafeln_kuerzen(db_tafeln_lesen(), $jetzt);
        if ($m[1] === 'n') {
            if (!isset($d['namen'][$m[2]])) { return null; }
            unset($d['namen'][$m[2]]);
            $d['weg'][$m[2]] = $jetzt;
        } else {
            if (!isset($d['unbenannt'][$m[2]])) { return null; }
            unset($d['unbenannt'][$m[2]]);
        }
        return db_json_schreiben($datei, $d);
    });
}

/**
 * Die Lage aller Tafeln - EINE Regel fuer Liste, Reiter Test und Hakenliste (bin/status_mqtt.py rechnet dieselbe):
 * zahl (benannte), aus (davon ausgefallen), je (Name => 1 meldet sich, 0 ausgefallen, -1 aus der Liste genommen),
 * zeilen (benannte, dann unbenannte, je Name/Kennung geordnet). $d und $jetzt nur fuer den Pruefstand.
 */
function db_tafeln_lage($d = null, $jetzt = null)
{
    if (!is_array($d)) { $d = db_tafeln_lesen(); }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $d = db_tafeln_kuerzen($d, $jetzt);
    $aus = array('zahl' => 0, 'aus' => 0, 'je' => array(), 'zeilen' => array());
    ksort($d['namen'], SORT_STRING);
    ksort($d['unbenannt'], SORT_STRING);
    foreach (array('namen', 'unbenannt') as $art) {
        foreach ($d[$art] as $k => $e) {
            $k = (string) $k;
            $ts = isset($e['stillste']) ? (int) $e['stillste'] : (int) $e['ts'];
            $alter = max(0, $jetzt - $ts);
            $still = $alter > DB_TAFEL_AUS_S;
            $aus['zeilen'][] = array(
                'name' => $art === 'namen' ? $k : '', 'kennung' => $art === 'namen' ? '' : $k,
                'ts' => $ts, 'alter' => $alter, 'aus' => $still, 'offen' => $jetzt - (int) $e['ts'] <= DB_TAFEL_AUS_S,
                'seite' => isset($e['seite']) ? (string) $e['seite'] : '',
                'wl' => isset($e['wl']) ? (string) $e['wl'] : 'offen',
                'api' => !empty($e['api']), 'sc' => !empty($e['sc']),
                'falsch' => !empty($e['falsch']), 'doppelt' => !empty($e['doppelt']),
                'ton' => isset($e['ton']) ? (string) $e['ton'] : 'offen', 'an' => isset($e['an']) ? (int) $e['an'] : 0,
                'ae' => isset($e['ae']) ? (string) $e['ae'] : '');
            if ($art === 'namen') {
                $aus['zahl']++;
                $aus['aus'] += $still ? 1 : 0;
                $aus['je'][$k] = $still ? 0 : 1;
            }
        }
    }
    foreach ($d['weg'] as $k => $t) {
        $aus['je'][(string) $k] = -1;
    }
    return $aus;
}

/** Die Namen, die Befehle bekommen duerfen: gemeldet und nicht aus der Liste genommen. */
function db_tafeln_namen()
{
    return array_keys(db_tafeln_lesen()['namen']);
}

/** Der Befehl an EINE Tafel - Regeln wie db_tafel_befehl(), eigene Datei und eigene laufende Nummer (Kopf oben). */
function db_tafel_ziel_befehl($name, $felder)
{
    $p = db_paths();
    $cfg = db_config();
    $fenster = max(2, 2 * max(1, min(30, (int) $cfg['takt'])));
    $bekannt = db_tafeln_namen();
    return db_mit_sperre($p['datadir'] . '/tafel.sperre', function () use ($p, $name, $felder, $fenster, $bekannt) {
        $datei = $p['datadir'] . '/tafel_ziele.json';
        $alle = array_intersect_key(db_json_lesen($datei), array_flip($bekannt));
        $alt = (isset($alle[$name]) && is_array($alle[$name])) ? $alle[$name] : array();
        $d = array('seite' => '', 'wach' => 0, 'hell' => -1, 'ruhe' => -1);
        $ts = isset($alt['ts']) && is_numeric($alt['ts']) ? (int) $alt['ts'] : 0;
        $abstand = time() - $ts;
        if ($ts > 0 && $abstand >= 0 && $abstand < $fenster) {
            foreach (array_keys($d) as $f) {
                if (array_key_exists($f, $alt)) { $d[$f] = $alt[$f]; }
            }
        }
        foreach (array('seite', 'wach', 'hell', 'ruhe') as $f) {
            if (array_key_exists($f, (array) $felder)) { $d[$f] = $felder[$f]; }
        }
        $d['ts'] = time();
        $d['nr'] = (int) (isset($alt['nr']) ? $alt['nr'] : 0) + 1;
        $alle[$name] = $d;
        return db_json_schreiben($datei, $alle);
    });
}

/** Der letzte Befehl an diese Tafel, Form wie db_tafel_lesen(). */
function db_tafel_ziel_lesen($name)
{
    $alle = db_json_lesen(db_paths()['datadir'] . '/tafel_ziele.json');
    $d = (isset($alle[$name]) && is_array($alle[$name])) ? $alle[$name] : array();
    return array('nr' => (int) (isset($d['nr']) ? $d['nr'] : 0),
                 'seite' => (string) (isset($d['seite']) ? $d['seite'] : ''),
                 'wach' => (int) (isset($d['wach']) ? $d['wach'] : 0),
                 'hell' => (int) (isset($d['hell']) ? $d['hell'] : -1),
                 'ruhe' => (int) (isset($d['ruhe']) ? $d['ruhe'] : -1),
                 'ts' => (int) (isset($d['ts']) ? $d['ts'] : 0));
}

/** Die Nutzlast fuer die Tafel um ihren eigenen Befehl ergaenzen; ohne Namen unveraendert. */
function db_tafel_ziel_anhaengen($daten, $name)
{
    if (is_array($daten) && $name !== '') { $daten['tafel_ziel'] = db_tafel_ziel_lesen($name); }
    if (is_array($daten)) {
        $db_ab = db_ansage_block($name);        // 0.9.40
        if ($db_ab !== null) { $daten['ansage'] = $db_ab; }
    }
    return $daten;
}

/** Sekunden als kurze Angabe fuer die Liste. */
function db_tafel_alter_text($s)
{
    $s = (int) $s;
    if ($s < 120) { return sprintf(db_t('BOARD.ALTER_S'), $s); }
    if ($s < 7200) { return sprintf(db_t('BOARD.ALTER_MIN'), (int) floor($s / 60)); }
    return sprintf(db_t('BOARD.ALTER_H'), (int) floor($s / 3600));
}

/** Der Stand "Bildschirm wach halten" einer Tafel als Text fuer Liste und Reiter Test (ohne Markup). */
function db_tafel_wl_text(array $z)
{
    switch ($z['wl']) {
        case 'ok':
            return db_t('BOARD.WL_OK');
        case 'fehlt':
            return db_t('BOARD.WL_FEHLT');
        case 'abgelehnt':
            return db_t('BOARD.WL_ABGELEHNT');
        case 'aus':
            return db_t('BOARD.WL_AUS');
    }
    return db_t('BOARD.WL_OFFEN');
}

/** Name fuer die Anzeige: der vergebene, sonst "unbenannt (Kennung)". Ohne Markup. */
function db_tafel_anzeigename(array $z)
{
    return $z['name'] !== '' ? $z['name'] : sprintf(db_t('BOARD.UNBENANNT'), $z['kennung']);
}

/** Pruefzeile: melden sich die Tafeln? Grau ohne Tafel, rot bei Ausfall oder doppeltem Namen. array(stand, HTML). */
function db_pruef_tafeln()
{
    $l = db_tafeln_lage();
    if (!$l['zeilen']) {
        return array(-1, db_e(db_t('TEST.A_TAFELN_KEINE')));
    }
    $weg = array();
    $doppelt = array();
    $unbenannt = 0;
    foreach ($l['zeilen'] as $z) {
        if ($z['name'] === '') { $unbenannt++; continue; }
        if ($z['aus']) { $weg[] = $z['name'] . ' (' . db_tafel_alter_text($z['alter']) . ')'; }
        if ($z['doppelt']) { $doppelt[] = $z['name']; }
    }
    if ($weg) {
        return array(0, db_e(sprintf(db_t('TEST.A_TAFELN_AUS'), implode(', ', $weg))));
    }
    if ($doppelt) {
        return array(0, db_e(sprintf(db_t('TEST.A_TAFELN_DOPPELT'), implode(', ', $doppelt))));
    }
    return array(1, db_e(sprintf(db_t('TEST.A_TAFELN'), (int) $l['zahl'], $unbenannt)));
}

/**
 * Pruefzeile: bleibt der Bildschirm wach? Grau, nicht rot: ohne HTTPS kann die Tafel es nicht selbst, das ist kein Fehler
 * der Anlage - die Zeile nennt die Tafeln und sagt, was zu tun ist. array(stand, HTML).
 */
function db_pruef_wachhalten()
{
    $l = db_tafeln_lage();
    if (!$l['zeilen']) {
        return array(-1, db_e(db_t('TEST.A_WACH_KEINE')));
    }
    $ohne = array();
    $offen = 0;
    foreach ($l['zeilen'] as $z) {
        if ($z['wl'] === 'fehlt' || $z['wl'] === 'abgelehnt') {
            $ohne[] = db_tafel_anzeigename($z);
        } elseif ($z['wl'] !== 'ok') {
            $offen++;
        }
    }
    if ($ohne) {
        return array(-1, db_e(sprintf(db_t('TEST.A_WACH_FEHLT'), implode(', ', $ohne))) . ' ' . db_t('TEST.WACH_TUN'));
    }
    if ($offen) {
        return array(-1, db_e(db_t('TEST.A_WACH_OFFEN')));
    }
    return array(1, db_e(db_t('TEST.A_WACH_OK')));
}

/* ---------------- Ansagen auf den Tafeln (0.9.40, Auftrag des Hausherrn 02./03.11.2026) ----
 *
 * Plugins mit Sprachmodul ab 1.4.0 geben hier Text ab (aktion=ansage, POST an 127.0.0.1, Token wie beim Melden). ansagen.json haelt die
 * letzten DB_ANSAGE_MAX Eintraege mit Ablauf, unter Sperre, 0600. Die Tafeln holen sie mit ihren Werten ab (db_tafel_ziel_anhaengen()) und
 * sprechen im Browser; gemessen am iPad 10. Generation am 02.11.2026 (Ton nach einem Tippen, auch 4 Stunden spaeter).
 *
 * Haltbarkeit (ansage_frist, ab Werk 60 s): Bildschirm dunkel heisst, die Seite laeuft nicht. Eine liegen gebliebene Ansage darf beim Aufwachen
 * nicht nachtraeglich kommen. Der Ablauf wird hier gefiltert und in der Tafel noch einmal, mit der Restzeit statt der Uhr des Tablets.
 * Nachtruhe, Sperre und der Schalter haus/ansage/ruhe gelten im Stamm der sendenden Linie; hier gibt es keine zweite Regel. Kein Text im Protokoll.
 * Kein neues MQTT-Thema: Ton und letzte Ansage stehen in tafeln.json und im Reiter Test. */
if (!defined('DB_ANSAGE_MAX')) { define('DB_ANSAGE_MAX', 20); }
if (!defined('DB_ANSAGE_TEXT_MAX')) { define('DB_ANSAGE_TEXT_MAX', 1000); }
if (!defined('DB_ANSAGE_FRIST_MIN')) { define('DB_ANSAGE_FRIST_MIN', 10); }
if (!defined('DB_ANSAGE_FRIST_MAX')) { define('DB_ANSAGE_FRIST_MAX', 300); }

function db_ansagen_datei()
{
    return db_paths()['datadir'] . '/ansagen.json';
}

/** ansagen.json in fester Form; was nicht passt, faellt beim Lesen heraus. */
function db_ansagen_lesen()
{
    $d = db_json_lesen(db_ansagen_datei());
    $aus = array('nr' => (isset($d['nr']) && is_int($d['nr']) && $d['nr'] >= 0) ? $d['nr'] : 0, 'liste' => array());
    foreach ((isset($d['liste']) && is_array($d['liste'])) ? $d['liste'] : array() as $e) {
        if (is_array($e) && isset($e['nr'], $e['ablauf'], $e['text'], $e['art']) && is_int($e['nr']) && is_int($e['ablauf']) && is_string($e['text'])
                && is_string($e['art'])) {
            $aus['liste'][] = $e;
        }
    }
    return $aus;
}

/** Die Ziele einer Ansage: '' und 'alle' heissen alle Tafeln. Rueckgabe die Liste der Namen (leer = alle) oder null, wenn ein Name nicht passt. */
function db_ansage_ziele($w)
{
    if ($w === null || $w === '' || $w === 'alle') { return array(); }
    if (!is_string($w) || strlen($w) > 400) { return null; }
    $l = explode(',', $w);
    foreach ($l as $n) {
        if (!db_tafel_name_gueltig($n)) { return null; }
    }
    return array_values(array_unique($l));
}

/** Wie viele der genannten Tafeln (leer = alle, auch unbenannte) haben sich innerhalb der Frist gemeldet? */
function db_ansage_offene(array $ziele, $jetzt)
{
    $n = 0;
    foreach (db_tafeln_lage(null, $jetzt)['zeilen'] as $z) {
        if (!$z['offen']) { continue; }
        if ($ziele && !in_array($z['name'], $ziele, true)) { continue; }
        $n++;
    }
    return $n;
}

/**
 * Eine Ansage annehmen. Rueckgabe array(HTTP-Code, Felder fuer die Antwortzeile). Alles wird geprueft, bevor geschrieben wird. Antwort: ANSAGE;OK=1;NR=..;TAFELN=..;FRIST=..
 * art: 'beides' (Gong und Sprache, ab Werk), 'sprache', 'gong' (Signal: Gong und Text, nichts Gesprochenes).
 */
function db_ansage_annehmen($text, $tafel, $laut, $dringend, $art, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $cfg = db_config();
    if (empty($cfg['ansage_ein'])) { return array(403, array('OK' => 0, 'GRUND' => 'ANSAGE_AUS')); }
    if ($art === null || $art === '') { $art = 'beides'; }
    if (!is_string($art) || !in_array($art, array('beides', 'sprache', 'gong'), true)) { return array(400, array('OK' => 0, 'GRUND' => 'ART_UNGUELTIG')); }
    if (!is_string($text) || preg_match('//u', $text) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $text)) { return array(400, array('OK' => 0, 'GRUND' => 'TEXT_UNGUELTIG')); }
    if (trim($text) === '' && $art !== 'gong') { return array(400, array('OK' => 0, 'GRUND' => 'TEXT_LEER')); }
    if (preg_match_all('/./us', $text) > DB_ANSAGE_TEXT_MAX) { return array(400, array('OK' => 0, 'GRUND' => 'TEXT_ZU_LANG')); }
    $ziele = db_ansage_ziele($tafel);
    if ($ziele === null) { return array(400, array('OK' => 0, 'GRUND' => 'TAFEL_UNGUELTIG')); }
    $l = -1;
    if ($laut !== null && $laut !== '') {
        if (!is_string($laut) || !preg_match('/^[0-9]{1,3}\z/', $laut) || (int) $laut < 1 || (int) $laut > 100) {
            return array(400, array('OK' => 0, 'GRUND' => 'LAUT_UNGUELTIG'));
        }
        $l = (int) $laut;
    }
    if (!is_dir(db_paths()['datadir'])) { return array(503, array('OK' => 0, 'GRUND' => 'KEIN_DATENORDNER')); }
    $offen = db_ansage_offene($ziele, $jetzt);
    if ($offen < 1) { return array(409, array('OK' => 0, 'GRUND' => 'KEINE_TAFEL')); }
    $frist = max(DB_ANSAGE_FRIST_MIN, min(DB_ANSAGE_FRIST_MAX, (int) $cfg['ansage_frist']));
    $e = array('ts' => $jetzt, 'ablauf' => $jetzt + $frist, 'text' => $text, 'art' => $art, 'dringend' => $dringend === '1' ? 1 : 0, 'laut' => $l, 'ziele' => $ziele);
    $datei = db_ansagen_datei();
    return db_mit_sperre(db_paths()['datadir'] . '/ansagen.sperre', function () use ($e, $datei, $jetzt, $offen, $frist) {
        $d = db_ansagen_lesen();
        $d['liste'] = array_values(array_filter($d['liste'], function ($x) use ($jetzt) { return $x['ablauf'] > $jetzt; }));
        $d['nr']++;
        $e['nr'] = $d['nr'];
        $d['liste'][] = $e;
        if (count($d['liste']) > DB_ANSAGE_MAX) { $d['liste'] = array_slice($d['liste'], -DB_ANSAGE_MAX); }
        if (!db_json_schreiben($datei, $d, 0600)) { return array(500, array('OK' => 0, 'GRUND' => 'SCHREIBFEHLER')); }
        return array(200, array('OK' => 1, 'NR' => $e['nr'], 'TAFELN' => $offen, 'FRIST' => $frist));
    });
}

/** Die Felder als Antwortzeile: ANSAGE;OK=1;NR=7. Nur Zahlen und Kennungen, nie Text oder Token. */
function db_ansage_zeile(array $f)
{
    $t = array('ANSAGE');
    foreach ($f as $s => $w) { $t[] = $s . '=' . $w; }
    return implode(';', $t);
}

/**
 * Was eine Tafel mit den Werten bekommt: 'nr' immer; 'neu' und 'jetzt' nur, solange etwas fuer sie gilt. So bleibt die Zeile des Stroms ohne Ansage
 * gleich und wird nicht jeden Takt neu geschickt. Die Tafel rechnet mit ablauf - jetzt; die Uhr des Tablets zaehlt nicht. Ohne Einstellung: null.
 */
function db_ansage_block($name, $jetzt = null)
{
    if (empty(db_config()['ansage_ein'])) { return null; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $d = db_ansagen_lesen();
    $aus = array('nr' => $d['nr']);
    $neu = array();
    foreach ($d['liste'] as $e) {
        if ($e['ablauf'] <= $jetzt) { continue; }
        $ziele = (isset($e['ziele']) && is_array($e['ziele'])) ? $e['ziele'] : array();
        if ($ziele && !in_array($name, $ziele, true)) { continue; }
        $neu[] = array('nr' => $e['nr'], 'ablauf' => $e['ablauf'], 'text' => $e['text'], 'art' => $e['art'],
                       'dringend' => empty($e['dringend']) ? 0 : 1, 'laut' => isset($e['laut']) ? (int) $e['laut'] : -1);
    }
    if ($neu) {
        $aus['neu'] = $neu;
        $aus['jetzt'] = $jetzt;
    }
    return $aus;
}

/** Der Stand "Ton" einer Tafel als Text fuer Liste und Reiter Test (ohne Markup). */
function db_tafel_ton_text(array $z)
{
    switch (isset($z['ton']) ? $z['ton'] : '') {
        case 'frei':
            return db_t('BOARD.TON_FREI');
        case 'gesperrt':
            return db_t('BOARD.TON_GESPERRT');
        case 'aus':
            return db_t('BOARD.TON_AUS');
    }
    return db_t('BOARD.TON_OFFEN');
}

/** Die letzte Ansage einer Tafel als kurzer Text oder ''. */
function db_tafel_ansage_text(array $z)
{
    if (empty($z['an'])) { return ''; }
    $e = in_array($z['ae'], array('gesprochen', 'gong', 'text', 'verfallen', 'fehler'), true) ? $z['ae'] : 'offen';
    return sprintf(db_t('BOARD.AN_LETZTE'), (int) $z['an'], db_t('BOARD.AN_' . strtoupper($e)));
}

/** Pruefzeile: je offene Tafel "Ton frei" oder "Ton gesperrt". Grau, wenn eine gesperrt ist oder keine offen: das ist kein Fehler der Anlage. array(stand, HTML). */
function db_pruef_ansagen()
{
    if (empty(db_config()['ansage_ein'])) { return array(-1, db_e(db_t('TEST.A_ANSAGE_AUS'))); }
    $teile = array();
    $alle = true;
    foreach (db_tafeln_lage()['zeilen'] as $z) {
        if (!$z['offen']) { continue; }
        $a = db_tafel_ansage_text($z);
        $teile[] = db_tafel_anzeigename($z) . ': ' . db_tafel_ton_text($z) . ($a !== '' ? ' (' . $a . ')' : '');
        if ($z['ton'] !== 'frei') { $alle = false; }
    }
    if (!$teile) { return array(-1, db_e(db_t('TEST.A_ANSAGE_KEINE'))); }
    return array($alle ? 1 : -1, db_e(sprintf(db_t('TEST.A_ANSAGE'), implode('; ', $teile))) . ($alle ? '' : ' ' . db_e(db_t('TEST.A_ANSAGE_TIPPEN'))));
}

/* ---------------- Tafel-1: Tafeln ueber MQTT (Verbesserungsbau 30.09.2026) ----
 *
 * Das Abo haelt der Dienst (bin/tafel_mqtt.py); er schreibt den Befehl auf
 * DEMSELBEN Weg wie db_tafel_befehl() nach tafel.json und seinen Stand nach
 * data/plugins/<ordner>/tafel_mqtt.json. Hier stehen nur die Regel fuer den
 * Praefix (dieselbe wie MUSTER_PRAEFIX dort), die Themen und das Lesen des
 * Stands. */

/** Ein Praefix: 1 bis 4 Stufen aus [A-Za-z0-9_-], je hoechstens 32 Zeichen,
 * ohne + und # (sonst abonnierte der Dienst fremde Themen mit). */
function db_tafel_mqtt_praefix_gueltig($p)
{
    return is_string($p)
        && preg_match('#^[A-Za-z0-9_\-]{1,32}(/[A-Za-z0-9_\-]{1,32}){0,3}\z#', $p) === 1;
}

/** Die Themen, die der Dienst abonniert - fuer Oberflaeche und Reiter Test. */
function db_tafel_mqtt_themen($praefix)
{
    return array($praefix . '/tafel/alle/seite', $praefix . '/tafel/alle/wecken');
}

/** Der Stand, den der Dienst zuletzt geschrieben hat (oder array()). */
function db_tafel_mqtt_stand()
{
    return db_json_lesen(db_paths()['datadir'] . '/tafel_mqtt.json');
}

function db_bausteine()
{
    $s = db_struktur();
    return isset($s['bausteine']) && is_array($s['bausteine']) ? $s['bausteine'] : array();
}

/** Einen Baustein anhand seiner UUID finden. */
function db_baustein($uuid)
{
    foreach (db_bausteine() as $b) {
        if (isset($b['uuid']) && $b['uuid'] === $uuid) { return $b; }
    }
    return null;
}

function db_seiten()
{
    $d = db_json_lesen(db_paths()['seiten']);
    $s = isset($d['seiten']) && is_array($d['seiten']) ? $d['seiten'] : array();
    if (db_pins_im_klartext($s)) {
        $s = db_pins_umstellen($s);
    }
    return $s;
}

/** C11 (Durchgang 29.09.2026): seiten.json mit 0600 - sie traegt die
 * PIN-Pruefwerte; bis 0.9.25 stand die PIN im Klartext in einer 0644-Datei.
 * Eine beschaedigte Datei wird nicht still ueberschrieben (Bauart C12);
 * das Zurueckspielen ersetzt sie ausdruecklich ($trotz_kaputt). */
function db_seiten_speichern($seiten, $trotz_kaputt = false)
{
    $p = db_paths();
    return db_mit_sperre($p['configdir'] . '/seiten.sperre',
        function () use ($p, $seiten, $trotz_kaputt) {
            $d = db_json_lesen_streng($p['seiten'], $lage);
            if ($lage === 'kaputt' || $lage === 'unlesbar') {
                if (!$trotz_kaputt) { return false; }
                $d = array();
            }
            $d['seiten'] = array_values($seiten);
            $d['geaendert'] = time();
            return db_json_schreiben($p['seiten'], $d, 0600);
        });
}

/** Ist $s ein PIN-Pruefwert aus password_hash()? */
function db_pin_ist_hash($s)
{
    if (!is_string($s) || strlen($s) < 20) { return false; }
    $i = password_get_info($s);
    return !empty($i['algo']);
}

/** Der Pruefwert einer PIN - oder false. */
function db_pin_hash($pin)
{
    $h = password_hash((string) $pin, PASSWORD_DEFAULT);
    return is_string($h) && db_pin_ist_hash($h) ? $h : false;
}

function db_pins_im_klartext($seiten)
{
    foreach ($seiten as $s) {
        if (!is_array($s) || !isset($s['pin'])) { continue; }
        $pin = is_int($s['pin']) ? (string) $s['pin'] : $s['pin'];
        if (is_string($pin) && $pin !== '' && !db_pin_ist_hash($pin)) { return true; }
    }
    return false;
}

/** Eine Klartext-PIN wird beim ersten Lesen in einen Pruefwert umgewandelt
 * (Bauliste, "PIN als Hash"). Die PIN gilt danach unveraendert - verglichen
 * wird mit password_verify(). Einmal je Anfrage; misslingt das Schreiben,
 * bleibt der Klartext stehen, und db_pin_pruefen() vergleicht weiter damit. */
function db_pins_umstellen($seiten)
{
    static $versucht = false;
    if ($versucht) { return $seiten; }
    $versucht = true;
    $p = db_paths();
    $erg = db_mit_sperre($p['configdir'] . '/seiten.sperre', function () use ($p) {
        $d = db_json_lesen_streng($p['seiten'], $lage);
        if ($lage !== 'ok' || !isset($d['seiten']) || !is_array($d['seiten'])) { return null; }
        $n = 0;
        foreach ($d['seiten'] as $i => $s) {
            if (!is_array($s) || !isset($s['pin'])) { continue; }
            $pin = is_int($s['pin']) ? (string) $s['pin'] : $s['pin'];
            if (!is_string($pin) || $pin === '' || db_pin_ist_hash($pin)) { continue; }
            $h = db_pin_hash($pin);
            if ($h === false) { continue; }
            $d['seiten'][$i]['pin'] = $h;
            $n++;
        }
        if ($n === 0) { return $d['seiten']; }
        if (!db_json_schreiben($p['seiten'], $d, 0600)) { return null; }
        db_log(sprintf('Die PIN von %d Seite(n) steht jetzt als Pruefwert in seiten.json, nicht mehr im Klartext.', $n));
        return $d['seiten'];
    });
    return is_array($erg) ? $erg : $seiten;
}

function db_seite($schluessel)
{
    foreach (db_seiten() as $s) {
        if (isset($s['schluessel']) && $s['schluessel'] === $schluessel) { return $s; }
    }
    return null;
}

/** Alter des Abbilds in Sekunden, oder -1.
 *
 * C7 (Durchgang 29.09.2026, Entscheidung 4): -1 heisst "kein Abbild" ODER
 * "Zeitstempel unbrauchbar" - 0, fehlend oder in der Zukunft. Bis 0.9.25
 * machte max(0, ...) aus einem Zeitstempel in der Zukunft (Uhrsprung beim
 * Booten) ein frisches Abbild mit ALTER=0, und ts=0 ergab ein Alter von
 * 1.790.741.789 s (gemessen, E4/E5 des Code-Pruefers). */
function db_alter($a = null)
{
    if ($a === null) { $a = db_abbild(); }
    if (!isset($a['ts']) || !is_numeric($a['ts']) || (int) $a['ts'] <= 0) { return -1; }
    $d = time() - (int) $a['ts'];
    return $d < 0 ? -1 : $d;
}

/** Die Frist, bis zu der das Abbild als frisch gilt (Entscheidung 4).
 *
 * Der Dienst schreibt das Abbild bei stehender Verbindung mindestens alle
 * 30 s (dashboard_dienst.py, laufen()), im HTTP-Notnagel einmal je Runde im
 * Takt http_takt. Die Frist ist das Dreifache: 3 x max(takt, 30 s), im
 * Notnagel 3 x http_takt. */
function db_frist($a = null, $cfg = null)
{
    if ($a === null) { $a = db_abbild(); }
    if ($cfg === null) { $cfg = db_config(); }
    if (isset($a['weg']) && $a['weg'] === 'http') {
        return 3 * max(5, min(120, (int) $cfg['http_takt']));
    }
    return 3 * max(max(1, min(30, (int) $cfg['takt'])), 30);
}

/** Die Werte der Zustandszeile - EINE Stelle fuer Endpunkt und Reiter Test
 * (H8). OK ist 1 nur bei ok=1 im Abbild UND einem Alter innerhalb der Frist;
 * ALTER bleibt unveraendert daneben (Entscheidung 4). */
function db_status_werte()
{
    /* Gruppe 12 (0.9.37): die Rechnung steht in db_status_werte_bei() - dieselben Eingaben wie bisher, dasselbe
     * Ergebnis (die Zeile des Endpunkts bleibt byte-gleich); der Reiter Test rechnet damit die Werte des Dienstes
     * (bin/status_mqtt.py) nach. */
    $seiten = db_seiten();
    $w = db_status_werte_bei(db_abbild(), db_config(), $seiten, count(db_bausteine()), time());
    /* ZEIT (0.9.32, Entwurf Welle 13 db, Entscheidung 2): die Zeit der Antwort in Unix-Sekunden, das
     * Lebenszeichen. Sie aendert sich bei JEDER Abfrage - auch wenn Dienst und Abbild stehen. Steht
     * der LoxBerry selbst (aus, Netz weg, Apache tot), behaelt der Virtuelle HTTP-Eingang in Loxone
     * seine letzten Werte: OK bleibt 1, ALTER bleibt klein, und nichts meldet. Eine
     * Analogwertvalidierung auf ZEIT meldet genau das. ALTER taugt dafuer nicht: es steht beim Abruf
     * meist auf 0, 1 oder 2 und wiederholt sich. Ueber MQTT leistet das status/zaehler (Gruppe 12). */
    $w['ZEIT'] = time();
    return $w;
}

/** Die Werte der Zustandszeile aus gegebenen Eingaben (ohne ZEIT) - EINE Regel fuer Endpunkt, Reiter Test und die
 * Gegenrechnung der MQTT-Werte (bin/status_mqtt.py rechnet dieselbe in Python). $jetzt ist der Zeitpunkt, zu dem das
 * Alter gilt; $frist_versatz nur fuer die Gegenprobe im Pruefstand (sonst 0). */
function db_status_werte_bei($a, $cfg, $seiten, $bausteine, $jetzt, $frist_versatz = 0)
{
    $a = is_array($a) ? $a : array();
    $kacheln = 0;
    foreach ((array) $seiten as $s) {
        $kacheln += count(is_array($s) && isset($s['kacheln']) && is_array($s['kacheln']) ? $s['kacheln'] : array());
    }
    if (!isset($a['ts']) || !is_numeric($a['ts']) || (int) $a['ts'] <= 0) {
        $alter = -1;
    } else {
        $alter = (int) $jetzt - (int) $a['ts'];
        if ($alter < 0) { $alter = -1; }
    }
    $ok = (!empty($a['ok']) && $alter >= 0 && $alter <= db_frist($a, $cfg) + (int) $frist_versatz) ? 1 : 0;
    return array('OK' => $ok, 'BAUSTEINE' => (int) $bausteine, 'SEITEN' => count((array) $seiten),
                 'KACHELN' => $kacheln, 'ALTER' => $alter);
}

/** Die Zustandszeile, gebaut AUS db_status_felder() (H8, Regeln/07). Bis
 * 0.9.25 stand sie dreimal im Code: im Endpunkt, im Reiter Test und als
 * Feldliste der Vorlage. */
function db_status_zeile($werte = null)
{
    if ($werte === null) { $werte = db_status_werte(); }
    $teile = array('DASHBOARD');
    foreach (array_keys(db_status_felder()) as $f) {
        $teile[] = $f . '=' . (int) (isset($werte[$f]) ? $werte[$f] : 0);
    }
    return implode(';', $teile);
}

/* ---------------- Token ---------------- */

function db_token_erzeugen($laenge = 24)
{
    $zeichen = 'abcdefghijkmnpqrstuvwxyz23456789';
    $t = '';
    for ($i = 0; $i < $laenge; $i++) { $t .= $zeichen[random_int(0, strlen($zeichen) - 1)]; }
    return $t;
}

/** Taugt $t als Aktionstoken? (Regeln/05: [A-Za-z0-9_.-], 1 bis 64 Zeichen.)
 *
 * C5 (Durchgang 29.09.2026): nur eine Zeichenkette. Bis 0.9.25 machte
 * (string) aus einem Token, das als Liste in einer Sicherung stand, das Wort
 * "Array" - und ?token=Array wie ?token[]=x kamen durch (gemessen). Das Wort
 * "Array" selbst wird deshalb auch als Zeichenkette nicht angenommen: es ist
 * genau die Spur dieser Umwandlung und kein gewolltes Token. */
function db_token_gueltig($t)
{
    return is_string($t) && $t !== 'Array'
        && preg_match('/^[A-Za-z0-9_.\-]{1,64}\z/', $t) === 1;
}

/** Das geltende Token fuer Endpunkt und Anzeigeseite - '' wenn keins taugt. */
function db_token_soll($cfg)
{
    $t = isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : '';
    return db_token_gueltig($t) ? $t : '';
}

/** Eine Angabe aus der Adresse, VOR jeder Umwandlung auf ihre Art geprueft
 * (C5). null = nicht angegeben, false = keine Zeichenkette (Liste). */
function db_get($name)
{
    if (!isset($_GET[$name])) { return null; }
    return is_string($_GET[$name]) ? $_GET[$name] : false;
}

function db_token()
{
    /* C12 (Durchgang 29.09.2026): ein neues Token entsteht NUR, wenn der
     * Schluessel fehlt - array_key_exists, nicht empty (Hausregeln, 9). Bis
     * 0.9.25 genuegte ein leerer Wert, und eine beschaedigte dashboard.json
     * las sich als leer: ein einziger Seitenaufruf machte daraus
     * Werkseinstellungen samt neuem Token (gemessen, kaputt.php).
     * Jetzt: Datei beschaedigt -> kein Token, es wird nichts geschrieben;
     * Schluessel da, Wert untauglich -> kein Token, die Oberflaeche sagt es;
     * nur ein FEHLENDER Schluessel wird einmal angelegt. */
    $p = db_paths();
    $roh = db_json_lesen_streng($p['config'], $lage);
    if ($lage === 'kaputt' || $lage === 'unlesbar') { return ''; }
    if ($lage === 'ok' && array_key_exists('aktionstoken', $roh)) {
        return db_token_gueltig($roh['aktionstoken']) ? $roh['aktionstoken'] : '';
    }
    $cfg = array_merge(db_vorgaben(), $lage === 'ok' ? $roh : array());
    $cfg['aktionstoken'] = db_token_erzeugen();
    if (!db_config_speichern($cfg)) { return ''; }
    return $cfg['aktionstoken'];
}

/* ---------------- Pruefung eines Befehls ----------------
 *
 * Dieselbe Regel wie im Dienst, nur frueher: erlaubt ist ausschliesslich, was
 * die Kacheltabelle fuer genau diesen Bausteintyp nennt. Der Dienst prueft es
 * ein zweites Mal - eine zweite Pruefung an der Stelle, wo es wirklich
 * hinausgeht, kostet nichts.
 */

function db_befehl_erlaubt($uuid, $befehl)
{
    $b = db_baustein($uuid);
    if ($b === null) {
        return array(false, db_t('BEFEHL.UNBEKANNT'));
    }
    if (!empty($b['nurlesen'])) {
        return array(false, db_t('BEFEHL.NUR_LESEN'));
    }
    $erlaubt = isset($b['befehle']) && is_array($b['befehle']) ? $b['befehle'] : array();
    if (!$erlaubt) {
        return array(false, sprintf(db_t('BEFEHL.KEIN_BEFEHL'), db_e((string) $b['loxtyp'])));
    }
    foreach ($erlaubt as $e) {
        if ($e === $befehl) { return array(true, ''); }
        /* Benannte Formen. Sie stehen HIER und nicht als Ausdruck in der
         * kacheln.json: ein regulaerer Ausdruck aus einer Konfigurationsdatei,
         * der in zwei Sprachen ausgewertet wird, laeuft frueher oder spaeter
         * auseinander. In der Tabelle steht nur der Name.
         *
         * '$hsv' und '$temp' kamen mit 0.9.7 dazu. Bis dahin trug der
         * ColorPickerV2 nur '$wert', und '$wert' laesst ausschliesslich
         * Zahlen durch - hsv(240,100,80) waere also selbst dann abgewiesen
         * worden, wenn die Kachel es angeboten haette. Der Zeichenvorrat im
         * Endpunkt war seit 0.9.1 erweitert, die Positivliste nicht.
         */
        if ($e === '$hsv') {
            if (preg_match('/^hsv\((\d{1,3}),(\d{1,3}),(\d{1,3})\)$/', $befehl, $m)
                    && (int) $m[1] <= 360 && (int) $m[2] <= 100 && (int) $m[3] <= 100) {
                return array(true, '');
            }
            continue;
        }
        // temp(Helligkeit,Kelvin) und lumitech(Helligkeit,Kelvin) - dieselbe
        // Form, zwei Namen: der ColorPickerV2 nimmt temp, der aeltere
        // ColorPicker lumitech. Beides ist belegt in [S], Abschnitte
        // "ColorPickerV2" und "ColorPicker", Commands.
        if ($e === '$temp' || $e === '$lumitech') {
            $wort = ($e === '$temp') ? 'temp' : 'lumitech';
            if (preg_match('/^' . $wort . '\((\d{1,3}),(\d{4,5})\)$/', $befehl, $m)
                    && (int) $m[1] <= 100
                    && (int) $m[2] >= 1000 && (int) $m[2] <= 12000) {
                return array(true, '');
            }
            continue;
        }
        if ($e === '$wert' && is_numeric($befehl)) { return array(true, ''); }
        if (substr($e, 0, 1) === '$' && is_numeric($befehl)) { return array(true, ''); }
        if (substr($e, -6) === '/$wert') {
            $kopf = substr($e, 0, -5);
            if (strpos($befehl, $kopf) === 0 && is_numeric(substr($befehl, strlen($kopf)))) {
                return array(true, '');
            }
        }
    }
    return array(false, sprintf(db_t('BEFEHL.NICHT_VORGESEHEN'), db_e($befehl),
                                db_e((string) $b['loxtyp'])));
}


function db_log($text)
{
    $p = db_paths();
    if (!is_dir($p['logdir'])) {
        @mkdir($p['logdir'], 0775, true);
    }
    /* NUR ANHAENGEN. Bis 0.9.12 stand hier eine zweite Rotation: bei ueber
     * 512.000 Byte wurde die Datei mit ihren letzten 400 Zeilen
     * UEBERSCHRIEBEN. Genau das darf die Oberflaeche nicht - der Dienst
     * haelt auf dieselbe Datei einen offenen Deskriptor (RotatingFileHandler,
     * ebenfalls 512.000 Byte). Nach dem Ueberschreiben schreibt er an seinem
     * ALTEN Byte-Versatz weiter: es entsteht eine Datei mit einem Loch aus
     * Null-Bytes, und alles, was die Oberflaeche gerade behalten wollte, ist
     * beim naechsten Schreibvorgang des Dienstes wieder ueberdeckt.
     *
     * Es rotiert deshalb genau EINER, und das ist der Dienst. Die Oberflaeche
     * haengt nur an (O_APPEND, zeilenweise, und ueber db_log_gebremst()
     * hoechstens einmal je Stunde und Schluessel) - das vertraegt sich mit
     * einem zweiten Schreiber, ein Ueberschreiben nicht. */
    @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n", FILE_APPEND);
}

/** Dieselbe Meldung hoechstens einmal je Zeitfenster - sonst wird die
 *  Logdatei durch eine Dauerstoerung unlesbar. */
function db_log_gebremst($schluessel, $text, $sekunden = 3600)
{
    $f = db_paths()['datadir'] . '/.meld_' . preg_replace('/[^a-z0-9_]/i', '', $schluessel);
    $letzte = is_file($f) ? (int) @file_get_contents($f) : 0;
    if (time() - $letzte >= $sekunden) {
        @file_put_contents($f, (string) time());
        db_log($text);
    }
}

/** Die Adresse des Anrufers, auf zulaessige Zeichen beschraenkt. */
function db_absender()
{
    $a = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    $a = substr((string) preg_replace('/[^0-9A-Fa-f.:]/', '', $a), 0, 45);
    return $a !== '' ? $a : 'unbekannt';
}

/** C13 (Durchgang 29.09.2026): jeder abgewiesene Weg von Endpunkt und
 * Anzeigeseite schreibt eine Zeile mit Absender und Grund, gebremst je Ort,
 * Grund und Absender (Regeln/03). Nie mit Token oder PIN. Bis 0.9.25 gab es
 * eine einzige Zeile, ohne Absender und hoechstens einmal je Stunde; 9999
 * falsche PINs hinterliessen keine Protokolldatei (gemessen).
 * Nur in einer eingerichteten Anlage: der unangemeldete Weg legt keine
 * Ordner an (fehlt der Protokoll- oder Datenordner, entfaellt die Zeile). */
function db_abweisung($ort, $grund)
{
    $p = db_paths();
    if (!is_dir($p['logdir']) || !is_dir($p['datadir'])) { return; }
    $grund = (string) preg_replace('/[^A-Z0-9_]/', '', strtoupper((string) $grund));
    $wer = db_absender();
    db_log_gebremst('ab_' . $ort . '_' . $grund . '_' . str_replace(array('.', ':'), '_', $wer),
        sprintf('%s: Anfrage abgewiesen, Grund %s, Absender %s.', $ort, $grund !== '' ? $grund : '?', $wer),
        DB_ABWEISUNG_BREMSE);
}

/** Nimmt der Miniserver TCP-Verbindungen an? Hoechstens einmal je Minute.
 *
 * Rueckgabe: array(true|false, Alter des Messwerts in Sekunden).
 *
 * Warum gepuffert: der Reiter Test wird bei JEDEM Seitenaufruf serverseitig
 * mitgebaut, auch wenn der Bediener in den Einstellungen steht - die Reiter
 * schaltet erst der Browser um. Ein nicht erreichbarer Miniserver kostete
 * damit gemessene 2,007 s je Klick und je Speichervorgang.
 *
 * Der Puffer liegt im Datenordner und uebersteht ein Update ausdruecklich
 * NICHT - er soll es auch nicht: nach einem Update ist jede alte Messung
 * wertlos.
 */
function db_erreichbarkeit($adresse, $port, $frist = 60)
{
    $f = db_paths()['datadir'] . '/.erreichbar';
    clearstatcache(true, $f);
    if (is_file($f)) {
        $d = @json_decode((string) @file_get_contents($f), true);
        if (is_array($d) && isset($d['ts'], $d['ok'], $d['ziel'])
                && $d['ziel'] === $adresse . ':' . $port
                && time() - (int) $d['ts'] < $frist) {
            return array((bool) $d['ok'], time() - (int) $d['ts']);
        }
    }
    // Eine Sekunde reicht im eigenen Netz. Zwei waren nur die Vorgabe von
    // frueher und verdoppelten die Wartezeit im Fehlerfall.
    $auf = @fsockopen($adresse, $port, $en, $es, 1);
    $ok = false;
    if ($auf) { fclose($auf); $ok = true; }
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    @file_put_contents($f, json_encode(array(
        'ts' => time(), 'ok' => $ok ? 1 : 0, 'ziel' => $adresse . ':' . $port)));
    return array($ok, 0);
}

/* ---------------- Dienst ---------------- */


/**
 * Ist die Prozessnummer $pid der Dienst DIESES Plugins?
 *
 * Argumentweise (Regeln/03, "Prozesse argumentweise erkennen"), nicht ueber
 * eine Teilzeichenkette. Bis 0.9.21 stand hier
 *     strpos($cmd, 'dashboard_dienst.py') !== false
 * und das hielt jeden Prozess fuer den Dienst, in dessen Befehlszeile der Name
 * irgendwo vorkommt: einen Editor mit der Datei offen, ein Sicherungsskript,
 * das den Ordner durchsucht, den Einmallauf der eigenen Oberflaeche. In WSL
 * gemessen (Pruefung-Dashboard-0.9.21, Fall 9): fuer einen fremden Prozess
 * "tail -f <dienstpfad>", dessen Nummer in der PID-Datei stand, gab
 * db_dienst_pid() dessen Nummer zurueck - die Kachel meldete "Dienst laeuft",
 * und der Knopf "Logdatei leeren" verweigerte sich mit LOG.LEEREN_LAEUFT.
 *
 * Ein Treffer hat GENAU zwei Argumente: argv[0] ist ein Python, argv[1] ist
 * genau der eigene Dienstpfad. bin/dienst.sh startet den Dauerlaeufer an genau
 * einer Stelle als  <bindir>/venv/bin/python3 <bindir>/dashboard_dienst.py;
 * die Einmallaeufe (--selbsttest, --einmal, --entwurf, --anmeldeprobe,
 * --httpprobe, --visuprobe) haben ein drittes Argument und sind kein
 * laufender Dienst.
 *
 * Der zweite Vergleich ueber realpath() deckt den Fall ab, dass der Dienst
 * ueber einen anderen Pfad auf dieselbe Datei gestartet wurde: bin/dienst.sh
 * loest seinen Ablageort mit readlink -f auf, db_paths() baut ihn aus
 * LBHOMEDIR. Ohne ihn meldete die Oberflaeche "gestoppt", waehrend der Dienst
 * laeuft.
 */
function db_ist_dienst($pid)
{
    $pid = (int) $pid;
    if ($pid <= 0) {
        return false;
    }
    $roh = @file_get_contents('/proc/' . $pid . '/cmdline');
    if (!is_string($roh) || $roh === '') {
        return false;
    }
    // Die Befehlszeile ist eine Folge von Argumenten, jedes mit einem Nullbyte
    // abgeschlossen; das letzte Stueck nach dem Trennen ist deshalb leer.
    $teile = explode("\0", $roh);
    if ($teile[count($teile) - 1] === '') {
        array_pop($teile);
    }
    if (count($teile) !== 2) {
        return false;
    }
    $a0 = basename($teile[0]);
    if ($a0 !== 'python' && strpos($a0, 'python3') !== 0) {
        return false;
    }
    $soll = db_paths()['bindir'] . '/dashboard_dienst.py';
    if ($teile[1] === $soll) {
        return true;
    }
    $r1 = @realpath($teile[1]);
    $r2 = @realpath($soll);
    return $r1 !== false && $r2 !== false && $r1 === $r2;
}

function db_dienst_pid()
{
    $f = db_paths()['datadir'] . '/dienst.pid';
    if (!is_file($f)) {
        return 0;
    }
    $pid = (int) trim((string) @file_get_contents($f));
    if ($pid <= 0 || !is_dir('/proc/' . $pid)) {
        return 0;
    }
    // Nummernrecycling und fremde Prozesse ausschliessen.
    return db_ist_dienst($pid) ? $pid : 0;
}

/** ALLE laufenden Dienste dieses Plugins, argumentweise ueber /proc - wie
 * dienste() in bin/dienst.sh (O8, Durchgang 29.09.2026). Die PID-Datei nennt
 * nur einen; bei einem Doppelstart zeigte der Reiter Test "Ja, PID 15202",
 * waehrend zwei liefen (gemessen, Befund 8 des Oberflaechen-Pruefers). */
function db_dienst_pids()
{
    $aus = array();
    $liste = @glob('/proc/[0-9]*', GLOB_ONLYDIR);
    foreach (is_array($liste) ? $liste : array() as $d) {
        $n = (int) basename($d);
        if ($n > 0 && db_ist_dienst($n)) { $aus[$n] = $n; }
    }
    $pf = db_dienst_pid();
    if ($pf > 0) { $aus[$pf] = $pf; }
    ksort($aus);
    return array_values($aus);
}

/** 1 = soll laufen; auch nach einem gescheiterten Start (bin/dienst.sh nimmt soll_laufen dann zurueck). */
function db_dienst_soll()
{
    $d = db_paths()['datadir'];
    return is_file($d . '/soll_laufen') || is_file($d . '/start_gescheitert') ? 1 : 0;
}

/**
 * Liegt die Marke "Aktualisierung laeuft", und gilt sie?
 *
 * Rueckgabe array(liegt, gilt, seit, pfad). "liegt" und "gilt" getrennt, weil
 * eine liegengebliebene Marke ein anderer Befund ist als eine laufende
 * Aktualisierung - die eine sperrt die Seite, die andere nennt der Reiter Test.
 *
 * Die Datei liegt NEBEN dem Datenordner (data/plugins/<ordner>.upgrade_laeuft),
 * weil purge_installation den Ordner beim Upgrade abraeumt. preupgrade.sh legt
 * sie an, postinstall.sh entfernt sie. Die Regel ist dieselbe wie in
 * bin/dienst.sh, marke_sperrt(): gilt, solange sie hoechstens 3600 s alt ist;
 * aelter, aus der Zukunft oder unlesbar gilt sie nicht. Wer eine der beiden
 * Stellen aendert, aendert beide.
 *
 * ctype_digit waere hier falsch: ctype ist eine Erweiterung, die nicht
 * garantiert geladen ist. Deshalb preg_match.
 */
function db_upgrade_marke()
{
    $d = db_paths()['datadir'];
    $f = dirname($d) . '/' . basename($d) . '.upgrade_laeuft';
    if (!@is_file($f)) {
        return array(0, 0, -1, $f);
    }
    $roh = trim((string) @file_get_contents($f));
    if (!preg_match('/^[0-9]{1,12}$/', $roh)) {
        return array(1, 0, -1, $f);
    }
    $alter = time() - (int) $roh;
    return array(1, ($alter >= -300 && $alter <= 3600) ? 1 : 0, (int) $roh, $f);
}

/** $befehl ist 'start', 'stop' oder 'restart'. Rueckgabe: array(ok, Ausgabe) */
function db_dienst($befehl)
{
    if (!in_array($befehl, array('start', 'stop', 'restart'), true)) {
        return array(0, 'Unbekannter Befehl.');
    }
    $skript = db_paths()['bindir'] . '/dienst.sh';
    if (!is_file($skript)) {
        return array(0, 'dienst.sh nicht gefunden: ' . $skript);
    }
    $ausgabe = array();
    $code = 0;
    // escapeshellarg auch fuer den Pfad: escapeshellcmd maskiert keine
    // Leerzeichen. Ausnutzbar ist das hier nicht (der Pfad entsteht aus dem
    // eigenen Ablageort), aber der richtige Aufruf kostet nichts.
    @exec(escapeshellarg($skript) . ' ' . escapeshellarg($befehl) . ' 2>&1', $ausgabe, $code);
    db_log('Dienst ' . $befehl . ': Rueckgabewert ' . (int) $code);
    if ($befehl === 'stop' && $code === 0) {     // angehalten: keine Stoerung gilt mehr als gemeldet
        foreach (array('miniserver', 'tafel') as $w) {
            $f = db_paths()['datadir'] . '/meld_' . $w . '.json';
            $m = json_decode(meld_merker_lesen($f), true);
            if (is_array($m)) { meld_merker_schreiben($f, json_encode((object) array_map(function () { return 1; }, $m))); }
        }
    }
    return array($code === 0 ? 1 : 0, implode("\n", $ausgabe));
}

/** Die messenden Knoepfe des Reiters Test. Rueckgabe: array(ok, Ausgabe). */
function db_probe($was)
{
    $erlaubt = array('anmeldeprobe', 'httpprobe', 'visuprobe', 'selbsttest');
    if (!in_array($was, $erlaubt, true)) {
        return array(0, 'Unbekannte Probe.');
    }
    $skript = db_paths()['bindir'] . '/dienst.sh';
    if (!is_file($skript)) {
        return array(0, 'dienst.sh nicht gefunden: ' . $skript);
    }
    $a = array(); $c = 0;
    @exec(escapeshellarg($skript) . ' ' . escapeshellarg($was) . ' 2>&1', $a, $c);
    return array($c === 0 ? 1 : 0, implode("\n", $a));
}

/* ---------------- Befehlswarteschlange ----------------
 *
 * Sowohl der Miniserver-Endpunkt als auch der Reiter Test setzen Befehle ueber
 * diese eine Funktion ab. Zwei Kopien derselben Logik laufen zwangslaeufig
 * auseinander.
 *
 * Rueckgabe: array(ok, Meldung). ok = 1 erledigt, 0 abgelehnt,
 * 2 eingereiht, aber ohne Antwort in der Wartezeit - Ergebnis unbekannt.
 * Es wird nie ein Erfolg gemeldet, den niemand geprueft hat.
 */

function db_befehl_absetzen($befehl, $wartezeit = null)
{
    $p = db_paths();
    $cfg = db_config();
    if ($wartezeit === null) {
        $wartezeit = (int) $cfg['wartezeit'];
    }
    // Die Grenze muss zu der im Formular passen. Bis 0.9.5 liess das
    // Formular 1 bis 60 zu und hier wurde bei 20 gekappt - jeder Wert
    // darueber war wirkungslos, ohne dass es irgendwo stand.
    $wartezeit = max(DB_WARTEZEIT_MIN, min(DB_WARTEZEIT_MAX, (int) $wartezeit));

    $ordner = $p['datadir'] . '/befehle';
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) {
        db_log('Warteschlange nicht anlegbar: ' . $ordner);
        return array(0, sprintf(db_t('EP.WARTESCHLANGE_ORDNER'), $ordner));
    }
    $uhr = explode(' ', microtime());
    $kennung = sprintf('%08x%05x%03x', (int) $uhr[1], min(999999, (int) ((float) $uhr[0] * 1000000)), random_int(0, 4095));
    $datei = $ordner . '/' . $kennung . '.json';
    $tmp = $datei . '.tmp';
    if (@file_put_contents($tmp, json_encode($befehl)) === false || !@rename($tmp, $datei)) {
        @unlink($tmp);
        return array(0, sprintf(db_t('EP.BEFEHL_NICHT_ABGELEGT'), $datei));
    }
    $antwort = $p['datadir'] . '/antworten/' . $kennung . '.json';
    for ($i = 0; $i < $wartezeit * 10; $i++) {
        if (is_file($antwort)) {
            $a = db_json_lesen($antwort);
            // Gleich wegraeumen. Der Dienst kehrt sie zwar nach 120 s selbst
            // aus, aber solange sie liegt, belegt sie einen Namen, und bei
            // einem Wandtablet mit Dauerbetrieb sind das viele Namen.
            @unlink($antwort);
            return array((int) (isset($a['ok']) ? $a['ok'] : 0),
                         (string) (isset($a['meldung']) ? $a['meldung'] : ''));
        }
        usleep(100000);
    }
    return array(2, sprintf(db_t('EP.KEINE_ANTWORT'), $wartezeit));
}

/* ==================================================================
 * MQTT (seit 0.9.37, Gruppe 12): Zustandswerte ueber das Gateway, Tafelbefehle ueber die Befehlsbruecke
 * ==================================================================
 *
 * Bis 0.9.36 stand hier "Es gibt bewusst KEINE MQTT-Funktionen mehr" (tote db_mqtt_* bis 0.9.0). Seit 0.9.37:
 *   - die Zustandswerte (ok, bausteine, seiten, kacheln, alter, status/zaehler) sendet der DIENST jede Minute ueber
 *     den UDP-Eingang des Gateways (bin/status_mqtt.py, Haken mqtt_ein, ab Werk an); hier stehen Namenstabelle,
 *     V2-Hakenliste, Abo-Datei und die Pruefzeilen;
 *   - die Tafelbefehle seite/wecken/hell/ruhe nimmt die gemeinsame Befehlsbruecke an (bin/befehlsbruecke.php,
 *     Stammfassung; bin/befehle_zuordnung.php) und reicht sie an db_bb_tun() -> db_tafel_steuern() - dieselbe
 *     Pruefung wie aktion=tafel des Endpunkts;
 *   - der alte Weg <praefix>/tafel/alle/... (bin/tafel_mqtt.py) bleibt hinter seinem Haken tafel_mqtt (E7).
 * EIN Praefix fuer alles: tafel_mqtt_praefix (E4, im Reiter "MQTT-Praefix"). */

/**
 * Die Steuerung der Anzeigeseite - EINE Pruefung fuer den HTTP-Endpunkt (aktion=tafel) und die Befehlsbruecke.
 * Bis 0.9.36 stand sie im tafel-Zweig von html/index.php; Felder, Reihenfolge, Gruende, Meldungen und Codes sind
 * dieselben (Pruefstand: Antworten byte-gleich). $roh: 'seite' (Schluessel, schon nach Muster geprueft, '' = keine),
 * 'wach', 'hell', 'ruhe' (Zeichenketten wie aus der Adresse, null = nicht genannt). ERST alles pruefen, DANN einmal
 * schreiben (0.9.12). Rueckgabe array(HTTP-Code, array(ok, grund, meldung)).
 * 0.9.39: 'tafel' nennt das Ziel. null, '' und 'alle' heissen alle Tafeln, unveraendert auf tafel.json und mit derselben
 * Antwort wie bisher. Ein Name muss gueltig sein und sich gemeldet haben (TAFEL_UNGUELTIG, TAFEL_UNBEKANNT); die Erlaubnis
 * steht davor, alle uebrigen Pruefungen gelten gleich.
 */
function db_tafel_steuern(array $roh, $cfg = null)
{
    if (!is_array($cfg)) { $cfg = db_config(); }
    if (empty($cfg['tafelsteuerung'])) {
        return array(403, array('ok' => 0, 'grund' => 'GESPERRT', 'meldung' => db_t('EP.TAFEL_GESPERRT')));
    }
    $getan = array();
    $felder = array();
    $ziel = array_key_exists('tafel', $roh) ? $roh['tafel'] : null;
    if ($ziel === '' || $ziel === 'alle') { $ziel = null; }
    if ($ziel !== null) {
        if (!db_tafel_name_gueltig($ziel)) {
            return array(400, array('ok' => 0, 'grund' => 'TAFEL_UNGUELTIG', 'meldung' => db_t('EP.TAFEL_NAME')));
        }
        if (!in_array($ziel, db_tafeln_namen(), true)) {
            return array(404, array('ok' => 0, 'grund' => 'TAFEL_UNBEKANNT', 'meldung' => db_t('EP.TAFEL_UNBEKANNT')));
        }
    }
    $seite = isset($roh['seite']) ? $roh['seite'] : '';
    if ($seite !== '' && $seite !== null) {
        if (db_seite($seite) === null) {
            return array(404, array('ok' => 0, 'grund' => 'SEITE_UNBEKANNT', 'meldung' => db_t('EP.SEITE_UNBEKANNT')));
        }
        $felder['seite'] = $seite;
        $getan[] = 'seite=' . $seite;
    }
    // C5: jede Angabe VOR der Umwandlung auf ihre Art geprueft.
    $v = array_key_exists('wach', $roh) ? $roh['wach'] : null;
    if ($v !== null) {
        if (!is_string($v) || !preg_match('/^[01]$/', $v)) {
            return array(400, array('ok' => 0, 'grund' => 'WERT_UNGUELTIG', 'meldung' => db_t('EP.WACH')));
        }
        $felder['wach'] = (int) $v;
        $getan[] = 'wach=' . (int) $v;
    }
    $h = array_key_exists('hell', $roh) ? $roh['hell'] : null;
    if ($h !== null) {
        if (!is_string($h) || !preg_match('/^[0-9]{1,3}$/', $h) || (int) $h > 100) {
            return array(400, array('ok' => 0, 'grund' => 'WERT_UNGUELTIG', 'meldung' => db_t('EP.HELL')));
        }
        $felder['hell'] = (int) $h;
        $getan[] = 'hell=' . (int) $h;
    }
    $r = array_key_exists('ruhe', $roh) ? $roh['ruhe'] : null;
    if ($r !== null) {
        if (!is_string($r) || !preg_match('/^[01]$/', $r)) {
            return array(400, array('ok' => 0, 'grund' => 'WERT_UNGUELTIG', 'meldung' => db_t('EP.RUHE')));
        }
        if (empty($cfg['ruhe_nach'])) {
            /* Nicht stillschweigend nichts tun: wer das Ruhebild aus Loxone schaltet und es ist gar nicht
             * eingerichtet, sucht sonst am falschen Ende. */
            return array(409, array('ok' => 0, 'grund' => 'RUHE_AUS', 'meldung' => db_t('EP.RUHE_AUS')));
        }
        $felder['ruhe'] = (int) $r;
        $getan[] = 'ruhe=' . (int) $r;
    }
    if (!$getan) {
        return array(400, array('ok' => 0, 'grund' => 'NICHTS_ANGEGEBEN', 'meldung' => db_t('EP.NICHTS')));
    }
    /* C8 (Durchgang 29.09.2026): ein misslungenes Schreiben ist ein Fehler. Bis 0.9.25 wurde der Rueckgabewert
     * verworfen und {"ok":1} gemeldet, obwohl tafel.json unveraendert blieb (gemessen, E8). */
    if (!($ziel !== null ? db_tafel_ziel_befehl($ziel, $felder) : db_tafel_befehl($felder))) {
        return array(500, array('ok' => 0, 'grund' => 'SCHREIBFEHLER', 'meldung' => db_t('EP.SCHREIBFEHLER')));
    }
    if ($ziel !== null) { array_unshift($getan, 'tafel=' . $ziel); }
    return array(200, array('ok' => 1, 'meldung' => implode(', ', $getan)));
}

/** Das MQTT-Praefix (E4: tafel_mqtt_praefix), gueltig nach db_tafel_mqtt_praefix_gueltig(), sonst 'dashboard'. */
function db_mqtt_praefix($cfg = null)
{
    if (!is_array($cfg)) { $cfg = db_config(); }
    $p = isset($cfg['tafel_mqtt_praefix']) ? $cfg['tafel_mqtt_praefix'] : '';
    return db_tafel_mqtt_praefix_gueltig($p) ? $p : 'dashboard';
}

/* ---------------- Befehlsbruecke: die Seite der Linie ---------------- */

/** Einstellungen fuer die Bruecke (frisch je Aufruf - db_config() liest jedes Mal; ein Haken wirkt ohne Neustart). */
function db_bb_einstellungen()
{
    $c = db_config();
    return array('praefix' => db_mqtt_praefix($c),
                 'annehmen' => (int) $c['befehle_mqtt_ein'] === 1,
                 'eingreifend' => false,
                 'mqtt_ein' => (int) $c['mqtt_ein'] === 1);
}

/** Protokoll der Befehlsbruecke: die Logdatei des Plugins (db_log), mit Stufe. */
function db_bb_protokoll($stufe, $text)
{
    db_log('[' . (string) $stufe . '] ' . (string) $text);
}

/**
 * Seite aus der Nutzlast: der Schluessel einer Seite, sonst ihre Nummer (1 = erste Seite; "2" oder "2.0" wie
 * MUSTER_NUMMER in tafel_mqtt.py). Erst der Schluessel: eine Seite, die "2" heisst, gewinnt vor der zweiten Seite.
 * Rueckgabe array(seite, grund): eine aufgeloeste Nummer gibt den Schluessel; ein Text nach dem Muster
 * [a-z0-9-]{1,60} geht unveraendert weiter (db_tafel_steuern() prueft erst die Erlaubnis, dann ob es die Seite gibt);
 * alles andere SEITE_UNGUELTIG.
 */
function db_bb_seite_aufloesen($text)
{
    $w = trim((string) $text);
    $schluessel = array();
    foreach (db_seiten() as $s) {
        $schluessel[] = (string) (is_array($s) && isset($s['schluessel']) ? $s['schluessel'] : '');
    }
    $muster = (bool) preg_match('/^[a-z0-9-]{1,60}\z/', $w);
    if ($muster && in_array($w, $schluessel, true)) {
        return array($w, '');
    }
    if (preg_match('/^([0-9]{1,3})(\.0+)?\z/', $w, $m)) {
        $n = (int) $m[1];
        if ($n >= 1 && $n <= count($schluessel) && $schluessel[$n - 1] !== '') {
            return array($schluessel[$n - 1], '');
        }
    }
    return $muster ? array($w, '') : array('', 'SEITE_UNGUELTIG');
}

/**
 * Ein Befehl der Befehlsbruecke (tun() in bin/befehle_zuordnung.php). $name seite | wecken | hell | ruhe, $wert der
 * von der Bruecke gepruefte Wert (Text bis 60 Byte, 1, 0..100, 0/1). Upgrade-Marke -> AKTUALISIERUNG (gilt 3600 s, E5);
 * dann db_tafel_steuern() - also auch "Loxone darf die Anzeigeseite umschalten" (GESPERRT, E3) und das Ruhebild
 * (RUHE_AUS) wie beim HTTP-Endpunkt. Kein Dienst, kein HTTP, kein Kindprozess. Rueckgabe array(bool ok, grund ASCII).
 * $ziel (0.9.39): der Tafelname aus dem Thema tafel/<name>/..., '' = alle.
 */
function db_bb_tun($name, $wert, $ziel = '')
{
    $name = (string) $name;
    $wert = trim((string) $wert);
    $marke = db_upgrade_marke();
    if (!empty($marke[1])) {
        return array(false, 'AKTUALISIERUNG');
    }
    $roh = array();
    if ($name === 'seite') {
        list($seite, $grund) = db_bb_seite_aufloesen($wert);
        if ($grund !== '') {
            return array(false, $grund);
        }
        $roh['seite'] = $seite;
    } elseif ($name === 'wecken') {
        $roh['wach'] = '1';
    } elseif ($name === 'hell') {
        $roh['hell'] = $wert;
    } elseif ($name === 'ruhe') {
        $roh['ruhe'] = $wert;
    } else {
        return array(false, 'UNBEKANNT');
    }
    if ((string) $ziel !== '') { $roh['tafel'] = (string) $ziel; }
    list(, $d) = db_tafel_steuern($roh);
    if (!empty($d['ok'])) {
        return array(true, '');
    }
    return array(false, isset($d['grund']) && $d['grund'] !== '' ? (string) $d['grund'] : 'ABGELEHNT');
}

/** Wo liegt eine Datei unter bin/? Installiert bin/plugins/<ordner>/, im Archiv <wurzel>/bin/. '' = fehlt. */
function db_bin_datei($name)
{
    foreach (array(db_paths()['bindir'] . '/' . $name, dirname(dirname(__DIR__)) . '/bin/' . $name) as $k) {
        if (@is_file($k)) {
            return $k;
        }
    }
    return '';
}

/** Die Bruecke als Bibliothek laden (BB_NUR_LADEN: kein Hauptteil). */
function db_bruecke_laden()
{
    if (function_exists('bb_waechter')) {
        return true;
    }
    $f = db_bin_datei('befehlsbruecke.php');
    if ($f === '') {
        return false;
    }
    if (!defined('BB_NUR_LADEN')) {
        define('BB_NUR_LADEN', true);
    }
    require_once $f;
    return function_exists('bb_waechter');
}

/** Taugt das Praefix fuer die Befehlsbruecke? db_tafel_mqtt_praefix_gueltig (4 x 32) ist eine Teilmenge davon. */
function db_bb_praefix_ok($p)
{
    if (db_bruecke_laden() && function_exists('bb_praefix_gueltig')) {
        return bb_praefix_gueltig((string) $p);
    }
    return strlen((string) $p) <= 100 && (bool) preg_match('#^[A-Za-z0-9_\-]{1,40}(/[A-Za-z0-9_\-]{1,40}){0,4}\z#', (string) $p);
}

/**
 * Direktstart bzw. -stopp der Bruecke nach dem Speichern (Entwurf 3.5, Bauart sp_bruecke_schalten):
 * befehlsbruecke.sh start startet nur nach --soll, nie als root, nie waehrend eines Updates, nie doppelt; der Waechter
 * in cron.01min startet hoechstens alle 600 s neu. $neustart: Praefix gewechselt (stop, dann start).
 * Rueckgabe array(''|'ein'|'aus'|'start_fehl'|'stop_fehl', Ausgabe).
 */
function db_bruecke_schalten($neustart = false)
{
    if (DIRECTORY_SEPARATOR === '\\' || db_paths()['home'] === '' || !db_bruecke_laden()) {
        return array('', '');
    }
    $p = bb_pfade();
    if (!$p) {
        return array('', '');
    }
    $e = db_bb_einstellungen();
    $laeuft = (bool) bb_dienste();
    if ($e['annehmen']) {
        if ($laeuft && !$neustart) {
            return array('', '');
        }
        if ($laeuft) {
            bb_sh($p, 'stop');
        }
        list($rc, $aus) = bb_sh($p, 'start');
        return array(($rc === 0 && bb_dienste()) ? 'ein' : 'start_fehl', $aus);
    }
    if (!$laeuft) {
        return array('', '');
    }
    list($rc, $aus) = bb_sh($p, 'stop');
    return array(($rc === 0 && !bb_dienste()) ? 'aus' : 'stop_fehl', $aus);
}

/** Ein Satz zum Ergebnis von db_bruecke_schalten() ('' = nichts zu sagen), maskiert. */
function db_bruecke_satz(array $r)
{
    $a = $r[1] !== '' ? trim((string) $r[1]) : '-';
    switch ($r[0]) {
        case 'ein':
            return db_e(sprintf(db_t('BEFEHL.M_GESTARTET'), $a));
        case 'aus':
            return db_e(sprintf(db_t('BEFEHL.M_ANGEHALTEN'), $a));
        case 'start_fehl':
            return db_e(sprintf(db_t('BEFEHL.M_START_FEHL'), $a));
        case 'stop_fehl':
            return db_e(sprintf(db_t('BEFEHL.M_STOP_FEHL'), $a));
    }
    return '';
}

/* ---------------- Abo-Datei fuer das Gateway V1 (Entwurf 2.4) ---------------- */

function db_mqtt_abo_datei()
{
    return db_paths()['configdir'] . '/mqtt_subscriptions.cfg';
}

/** Der Soll-Inhalt: das Praefix mit '#', eine Zeile. */
function db_mqtt_abo_inhalt($cfg = null)
{
    return db_mqtt_praefix($cfg) . "/#\n";
}

/** array(zustand, inhalt): 'fehlt' | 'passt' | 'anders' | 'unlesbar'. */
function db_mqtt_abo_lage($cfg = null)
{
    $datei = db_mqtt_abo_datei();
    if (!is_file($datei)) { return array('fehlt', ''); }
    $roh = @file_get_contents($datei);
    if ($roh === false) { return array('unlesbar', ''); }
    return array(str_replace("\r\n", "\n", (string) $roh) === db_mqtt_abo_inhalt($cfg) ? 'passt' : 'anders', (string) $roh);
}

/** Schreiben, wenn sie fehlt oder nicht passt - atomar, 0644 (nichts Geheimes). NUR beim Speichern des Praefixes,
 * nie beim Seitenaufbau (ein GET schreibt nicht). Rueckgabe array(ok, geschrieben). */
function db_mqtt_abo_schreiben($cfg = null)
{
    list($lage) = db_mqtt_abo_lage($cfg);
    if ($lage === 'passt') { return array(true, false); }
    $datei = db_mqtt_abo_datei();
    $ordner = dirname($datei);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) { return array(false, false); }
    $inhalt = db_mqtt_abo_inhalt($cfg);
    $tmp = $datei . '.tmp.' . getmypid();
    if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return array(false, false); }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $datei)) { @unlink($tmp); return array(false, false); }
    db_log('Abo-Datei fuer das MQTT-Gateway geschrieben: ' . $datei . ' (' . trim($inhalt) . ').');
    return array(true, true);
}

/* ---------------- Befehle fuer Loxone (Entwurf 3.8, Musterprojekt Abschnitt 6) ---------------- */

/** Der UDP-Eingang des MQTT-Gateways (general.json Mqtt.Udpinport), sonst 11884. */
function db_udp_eingang()
{
    $h = db_paths()['home'];
    $g = $h !== '' ? db_json_lesen($h . '/config/system/general.json') : array();
    $m = isset($g['Mqtt']) && is_array($g['Mqtt']) ? $g['Mqtt'] : array();
    $port = isset($m['Udpinport']) && is_numeric($m['Udpinport']) ? (int) $m['Udpinport'] : 0;
    return ($port >= 1 && $port <= 65535) ? $port : 11884;
}

/** "publish <praefix>/befehl/<name> <wert>" - nie retain (Regeln/07). */
function db_mqtt_befehl_text($praefix, $name, $wert)
{
    return 'publish ' . $praefix . '/befehl/' . $name . ' ' . $wert;
}

/**
 * Die Befehle fuer Loxone - EINE Quelle fuer die Tabelle im Reiter Einbindung und die Vorlage MQTT-Befehle. Je Seite
 * aus db_tafel_befehle() "Dashboard: Tablets auf <Name>", dazu wecken, Helligkeit (analog) und - nur mit Ruhebild -
 * Ruhebild (wie db_vorlage_out). Je Zeile: titel, name (Bruecke), ein, aus ('' = keiner), analog.
 * Kein Titel gleicht einem Gateway-Eingang (die heissen <praefix>_..., hier "Dashboard: ...").
 */
function db_mqtt_befehle($cfg = null)
{
    if (!is_array($cfg)) { $cfg = db_config(); }
    $aus = array();
    foreach (db_tafel_befehle() as $b) {
        $aus[] = array('titel' => 'Dashboard: Tablets auf ' . $b['name'], 'name' => 'seite',
                       'ein' => $b['wert'], 'aus' => '', 'analog' => false);
    }
    $aus[] = array('titel' => 'Dashboard: Tablets wecken', 'name' => 'wecken', 'ein' => '1', 'aus' => '', 'analog' => false);
    $aus[] = array('titel' => 'Dashboard: Tablet-Helligkeit', 'name' => 'hell', 'ein' => '<v.0>', 'aus' => '',
                   'analog' => true);
    if (!empty($cfg['ruhe_nach'])) {
        $aus[] = array('titel' => 'Dashboard: Ruhebild', 'name' => 'ruhe', 'ein' => '1', 'aus' => '0', 'analog' => false);
    }
    /* 0.9.39: je benannte Tafel dieselben Befehle einzeln - HINTER den bestehenden Zeilen, deren Titel und Reihenfolge
     * sich nicht aendern. Die Titel beginnen mit dem Tafelnamen in Kleinschrift, "Tablets" kann keiner sein. */
    foreach (db_tafeln_namen() as $t) {
        $v = 'tafel/' . $t . '/';
        foreach (db_tafel_befehle() as $b) {
            $aus[] = array('titel' => 'Dashboard: ' . $t . ' auf ' . $b['name'], 'name' => $v . 'seite',
                           'ein' => $b['wert'], 'aus' => '', 'analog' => false);
        }
        $aus[] = array('titel' => 'Dashboard: ' . $t . ' wecken', 'name' => $v . 'wecken', 'ein' => '1', 'aus' => '', 'analog' => false);
        $aus[] = array('titel' => 'Dashboard: ' . $t . ' Helligkeit', 'name' => $v . 'hell', 'ein' => '<v.0>', 'aus' => '',
                       'analog' => true);
        if (!empty($cfg['ruhe_nach'])) {
            $aus[] = array('titel' => 'Dashboard: ' . $t . ' Ruhebild', 'name' => $v . 'ruhe', 'ein' => '1', 'aus' => '0', 'analog' => false);
        }
    }
    return $aus;
}

/**
 * Vorlage "MQTT-Befehle" (Entwurf 3.8): ein Virtueller Ausgang an /dev/udp/<LoxBerry>/<UDP-Eingang des Gateways>,
 * CloseAfterSend, je Zeile aus db_mqtt_befehle() ein Befehl "publish <praefix>/befehl/<name> <wert>" (nie retain).
 * Rueckgabe array(Dateiname, Inhalt).
 */
function db_vorlage_mqtt_out($cfg = null)
{
    if (!is_array($cfg)) { $cfg = db_config(); }
    $praefix = db_mqtt_praefix($cfg);
    $cmds = array();
    foreach (db_mqtt_befehle($cfg) as $b) {
        $c = array('title' => $b['titel'],
                   'comment' => db_kuerzen(substr($b['titel'], strlen('Dashboard: ')), 40),
                   'on' => db_mqtt_befehl_text($praefix, $b['name'], $b['ein']),
                   'off' => $b['aus'] === '' ? '' : db_mqtt_befehl_text($praefix, $b['name'], $b['aus']));
        if ($b['analog']) {
            $c['analog'] = 1;
            $c['min'] = 0;
            $c['max'] = 100;
        }
        $cmds[] = $c;
    }
    return array('VQ_Dashboard_MQTT.xml', db_xml_virtual_out(array(
        'title'   => 'Dashboard Befehle (MQTT)',
        'address' => '/dev/udp/' . db_host() . '/' . db_udp_eingang(),
        'comment' => db_kuerzen(sprintf(db_t('VORLAGE.KOPF'), date('d.m.Y')), 40),
        'close'   => true,
    ), $cmds));
}

/* ---------------- Namenstabelle und V2-Hakenliste (Entwurf 2.4, E9) ---------------- */

/** Der Name, den das MQTT-Gateway einem Thema gibt: Praefix und Thema, "/", "%" und Leerzeichen als "_". EINE Stelle. */
function db_vi_name($thema, $cfg = null)
{
    return str_replace(array('/', '%', ' '), '_', db_mqtt_praefix($cfg) . '/' . trim((string) $thema, '/'));
}

/**
 * Die Themen, die der Dienst sendet, mit V2-Kennzeichen (Musterprojekt, 6 Haken, 5 Noncached), Grenzen und Bedeutung.
 * Nichts ist retained (Entwurf 2.2). Je Zeile: thema, n (Noncached), min, max, bedeutung (Sprachschluessel).
 * 0.9.39: tafeln/zahl, tafeln/aus und je benannte Tafel tafel/<name>/ok (bin/status_mqtt.py); -1 auf ok geht nach dem
 * Herausnehmen aus der Liste noch eine Stunde hinaus, steht aber nicht mehr in der Hakenliste.
 */
function db_mqtt_themen()
{
    $aus = array(
        array('thema' => 'ok', 'n' => true, 'min' => 0, 'max' => 1, 'bedeutung' => 'MQTT.B_OK'),
        array('thema' => 'bausteine', 'n' => true, 'min' => 0, 'max' => 65535, 'bedeutung' => 'MQTT.B_BAUSTEINE'),
        array('thema' => 'seiten', 'n' => true, 'min' => 0, 'max' => 255, 'bedeutung' => 'MQTT.B_SEITEN'),
        array('thema' => 'kacheln', 'n' => true, 'min' => 0, 'max' => 65535, 'bedeutung' => 'MQTT.B_KACHELN'),
        array('thema' => 'alter', 'n' => true, 'min' => -1, 'max' => 2147483647, 'bedeutung' => 'MQTT.B_ALTER'),
        array('thema' => 'status/zaehler', 'n' => false, 'min' => 0, 'max' => 999, 'bedeutung' => 'MQTT.B_ZAEHLER'),
        array('thema' => 'tafeln/zahl', 'n' => true, 'min' => 0, 'max' => DB_TAFEL_MAX_NAMEN, 'bedeutung' => 'MQTT.B_TAFELN_ZAHL'),
        array('thema' => 'tafeln/aus', 'n' => true, 'min' => 0, 'max' => DB_TAFEL_MAX_NAMEN, 'bedeutung' => 'MQTT.B_TAFELN_AUS'),
    );
    foreach (db_tafeln_namen() as $t) {
        $aus[] = array('thema' => 'tafel/' . $t . '/ok', 'n' => true, 'min' => -1, 'max' => 1, 'bedeutung' => 'MQTT.B_TAFEL_OK');
    }
    return $aus;
}

/**
 * Die Namenstabelle - EINE Quelle fuer Reiter Einbindung und Pruefzeile: thema, voll, name (db_vi_name), v2 (N|''),
 * min, max, bedeutung; alle Musterprojekt-Seite "Dashboard".
 */
function db_mqtt_namen($cfg = null)
{
    $p = db_mqtt_praefix($cfg);
    $aus = array();
    foreach (db_mqtt_themen() as $t) {
        $aus[] = array('thema' => $t['thema'], 'voll' => $p . '/' . $t['thema'], 'name' => db_vi_name($t['thema'], $cfg),
                       'v2' => $t['n'] ? 'N' : '', 'min' => $t['min'], 'max' => $t['max'],
                       'bedeutung' => $t['bedeutung']);
    }
    return $aus;
}

/** Der Stand des Senders (bin/status_mqtt.py) oder array(). */
function db_status_mqtt_stand()
{
    return db_json_lesen(db_paths()['datadir'] . '/status_mqtt.json');
}

/* ---------------- Pruefzeilen der Umstellung (Reiter Test; Entwurf 3.5) ----------------
 * Rueckgabe je array(stand, HTML): 1 in Ordnung, 0 Befund, -1 Hinweis bzw. nicht feststellbar. Alle lesen nur. */

/** Laeuft die Befehlsbruecke? status und letzte Quittung aus ihrer zustand.json. Haken aus ist grau. */
function db_pruef_bruecke($cfg)
{
    if (!db_bruecke_laden()) {
        return array(0, db_e(db_t('BEFEHL.T_FEHLT')));
    }
    list($z, $fehler) = bb_zuordnung_laden(db_bin_datei('befehle_zuordnung.php'));
    if ($z === null) {
        return array(0, db_e(sprintf(db_t('BEFEHL.T_DEFEKT'), $fehler)));
    }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) {
        return array(0, db_e(sprintf(db_t('BEFEHL.T_DEFEKT'), $f[0])));
    }
    if ((int) $cfg['befehle_mqtt_ein'] !== 1) {
        return array(-1, db_e(db_t('BEFEHL.T_AUS')));
    }
    if (DIRECTORY_SEPARATOR === '\\' || db_paths()['home'] === '' || !bb_pfade()) {
        return array(-1, db_e(db_t('BEFEHL.T_ARCHIV')));
    }
    $zu = bb_zustand_lesen();
    $alter = ($zu && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if (!bb_dienste()) {
        return array(0, db_e(db_t('BEFEHL.T_STEHT')));
    }
    if ($alter === null || $alter > BB_WACHE_GRENZE) {
        return array(0, db_e(sprintf(db_t('BEFEHL.T_HAENGT'), (int) $alter)));
    }
    if (empty($zu['abo'])) {
        return array(0, db_e(sprintf(db_t('BEFEHL.T_OHNE_ABO'), isset($zu['fehler']) ? (string) $zu['fehler'] : '')));
    }
    $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
    $letzte = (!empty($zu['letzter']) && is_array($zu['letzter']))
        ? (string) $zu['letzter']['name'] . ': ' . (string) $zu['letzter']['ergebnis'] . ' (vor '
          . max(0, time() - (int) $zu['letzter']['zeit']) . ' s)' : '-';
    return array(1, db_e(sprintf(db_t('BEFEHL.T_LAEUFT'),
        date('d.m.Y H:i', isset($zu['start']) ? (int) $zu['start'] : time()),
        isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0,
        isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0, $letzte)));
}

/** "befehlsbruecke.php --pruefen" (mosquitto_sub/_pub = mosquitto-clients, Zuordnung) als EINE Zeile. */
function db_pruef_bruecke_einrichtung($cfg)
{
    if (!db_bruecke_laden()) {
        return array(0, db_e(db_t('BEFEHL.T_FEHLT')));
    }
    ob_start();
    bb_pruefen();
    $aus = array_values(array_filter(explode("\n", (string) ob_get_clean()), 'strlen'));
    if (!$aus) {
        return array(-1, db_e(db_t('BEFEHL.T_UNKLAR')));
    }
    $fehl = array_values(preg_grep('/^\[FEHL\]/', $aus));
    if ($fehl) {
        // Fehlende mosquitto-clients bei ausgeschaltetem Haken: ein Hinweis, kein Kreuz.
        return array((int) $cfg['befehle_mqtt_ein'] === 1 ? 0 : -1,
                     db_e(implode(' | ', $fehl) . ' ' . db_t('BEFEHL.T_EINRICHTUNG')));
    }
    return array(1, db_e(implode(' | ', array($aus[0], end($aus)))));
}

/** Praefix in der Grenze der Bruecke (und der eigenen Regel)? */
function db_pruef_praefix($cfg)
{
    $roh = isset($cfg['tafel_mqtt_praefix']) ? $cfg['tafel_mqtt_praefix'] : '';
    if (!db_tafel_mqtt_praefix_gueltig($roh)) {
        return array(0, db_e(sprintf(db_t('MQTT.T_PRAEFIX_FALSCH'), is_scalar($roh) ? (string) $roh : '?')));
    }
    if (!db_bb_praefix_ok($roh)) {
        return array(0, db_e(sprintf(db_t('MQTT.T_PRAEFIX_BRUECKE'), $roh)));
    }
    return array(1, db_e(sprintf(db_t('MQTT.T_PRAEFIX'), $roh)));
}

/** F1: nimmt der Dienst nur Auftraege mit der Kennung ^[0-9a-f]{16}$? (gelesen am Quelltext des Dienstes) */
function db_pruef_namensfilter()
{
    $f = db_bin_datei('dashboard_dienst.py');
    $roh = $f !== '' ? (string) @file_get_contents($f) : '';
    if ($roh === '') {
        return array(-1, db_e(db_t('MQTT.T_FILTER_UNKLAR')));
    }
    $ok = strpos($roh, 'KENNUNG = re.compile(r"^[0-9a-f]{16}$")') !== false
        && strpos($roh, 'not KENNUNG.match(name[:-5])') !== false;
    return array($ok ? 1 : 0, db_e(db_t($ok ? 'MQTT.T_FILTER' : 'MQTT.T_FILTER_FEHLT')));
}

/** Zustand ueber MQTT: sendet der Dienst, zaehlt das Lebenszeichen, ist der Stand frisch (hoechstens 2 Takte)? */
function db_pruef_status_mqtt($cfg)
{
    if ((int) $cfg['mqtt_ein'] !== 1) {
        return array(-1, db_e(db_t('MQTT.T_WERTE_AUS')));
    }
    $st = db_status_mqtt_stand();
    if (!$st || !isset($st['ts'], $st['lage'])) {
        return array(db_dienst_pids() ? 0 : -1, db_e(db_t('MQTT.T_WERTE_NOCH_NICHT')));
    }
    $alter = time() - (int) $st['ts'];
    if ($st['lage'] === 'fehler') {
        return array(0, db_e(sprintf(db_t('MQTT.T_WERTE_FEHLER'), isset($st['fehler']) ? (string) $st['fehler'] : '')));
    }
    if ($st['lage'] !== 'gesendet' || $alter < 0 || $alter > 130) {
        return array(db_dienst_pids() ? 0 : -1, db_e(sprintf(db_t('MQTT.T_WERTE_ALT'), (int) $alter)));
    }
    return array(1, db_e(sprintf(db_t('MQTT.T_WERTE'), isset($st['zaehler']) ? (int) $st['zaehler'] : 0, (int) $alter,
        isset($st['port']) ? (int) $st['port'] : 0, isset($st['praefix']) ? (string) $st['praefix'] : '')));
}

/**
 * Dieselbe Regel in zwei Sprachen (Entwurf 2.1): die Werte des Senders (status_mqtt.json) gegen db_status_werte_bei()
 * mit DENSELBEN Eingaben (Abbild-Zeitstempel und -weg aus dem Stand, Sendezeitpunkt als "jetzt"). Ist das Abbild
 * seither neu geschrieben, werden nur die Zahlen verglichen. $frist_versatz nur fuer die Gegenprobe (verfaelschte Frist).
 */
function db_pruef_status_gleich($cfg, $frist_versatz = 0)
{
    $st = db_status_mqtt_stand();
    if (!isset($st['werte']) || !is_array($st['werte']) || !isset($st['ts'])) {
        return array(-1, db_e(db_t('MQTT.T_GLEICH_UNKLAR')));
    }
    $a = db_abbild();
    $ab_ts = isset($st['abbild']['ts']) ? $st['abbild']['ts'] : null;
    $gleiches_abbild = isset($a['ts']) && $ab_ts !== null && (string) $a['ts'] === (string) $ab_ts
        && (isset($a['weg']) ? (string) $a['weg'] : '') === (isset($st['abbild']['weg']) ? (string) $st['abbild']['weg'] : '')
        && (!empty($a['ok'])) === (!empty($st['abbild']['ok']));
    $php = db_status_werte_bei($a, $cfg, db_seiten(), count(db_bausteine()), (int) $st['ts'], $frist_versatz);
    $felder = $gleiches_abbild ? array('OK' => 'ok', 'BAUSTEINE' => 'bausteine', 'SEITEN' => 'seiten',
                                       'KACHELN' => 'kacheln', 'ALTER' => 'alter')
                               : array('BAUSTEINE' => 'bausteine', 'SEITEN' => 'seiten', 'KACHELN' => 'kacheln');
    $abw = array();
    foreach ($felder as $pf => $py) {
        $w = isset($st['werte'][$py]) ? (int) $st['werte'][$py] : null;
        if ($w !== (int) $php[$pf]) { $abw[] = $py . ' ' . var_export($w, true) . '/' . (int) $php[$pf]; }
    }
    if ($abw) {
        return array(0, db_e(sprintf(db_t('MQTT.T_GLEICH_FEHL'), implode(', ', $abw))));
    }
    return array(1, db_e($gleiches_abbild ? sprintf(db_t('MQTT.T_GLEICH'), count($felder))
                                          : sprintf(db_t('MQTT.T_GLEICH_ZAHLEN'), count($felder))));
}

/** Jeder Name der Tabelle entsteht aus einem gesendeten Thema nach der Gateway-Regel (verdrehter Name -> rot). */
function db_pruef_namen($cfg, $namen = null)
{
    if (!is_array($namen)) { $namen = db_mqtt_namen($cfg); }
    $p = db_mqtt_praefix($cfg);
    $gesendet = array();
    foreach (db_mqtt_themen() as $t) { $gesendet[] = $t['thema']; }
    $fehl = array();
    foreach ($namen as $z) {
        $soll = str_replace(array('/', '%', ' '), '_', $p . '/' . $z['thema']);
        if (!in_array($z['thema'], $gesendet, true) || $z['name'] !== $soll || $z['voll'] !== $p . '/' . $z['thema']) {
            $fehl[] = $z['name'];
        }
    }
    if ($fehl || count($namen) !== count($gesendet)) {
        return array(0, db_e(sprintf(db_t('MQTT.T_NAMEN_FEHL'), implode(', ', $fehl))));
    }
    return array(1, db_e(sprintf(db_t('MQTT.T_NAMEN'), count($namen))));
}

/* ---------------- Gateway V2: Selbsttest der Haken (Nachtwelle N8, 0.9.38) ---------------- */

/**
 * Die Fassung des MQTT-Gateways (config/system/general.json Mqtt.Gatewayversion), 0 = nicht feststellbar. Frisch
 * gelesen fuer db_v2_haken_lage() (bis 0.9.37 las das Plugin die Fassung nirgends).
 */
function db_v2_gateway_fassung($home)
{
    $g = @json_decode((string) @file_get_contents($home . '/config/system/general.json'), true);
    foreach (array('Mqtt', 'mqtt') as $a) {
        if (is_array($g) && isset($g[$a]) && is_array($g[$a])) {
            foreach (array('Gatewayversion', 'gatewayversion') as $b) {
                if (isset($g[$a][$b]) && is_scalar($g[$a][$b]) && (string) $g[$a][$b] !== '') {
                    return (int) $g[$a][$b];
                }
            }
        }
    }
    return 0;
}

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function db_v2_abos($daten)
{
    return gesund_abos($daten);
}

/** Soll gegen Ist (gesund.php): array(1|0, fehlt, noncached_fehlt, noncached_zu_viel, angehakt, soll). */
function db_v2_haken_abgleich(array $soll, array $abo)
{
    return gesund_haken_abgleich($soll, $abo);
}

/**
 * Das Soll fuer den Selbsttest: db_mqtt_namen() - DIESELBE Funktion wie Namenstabelle und Hakenliste im Reiter
 * Einbindung (Regeln/07; 8 feste Haken und einer je benannte Tafel, alle Zahlen). Noncached wie in der Liste: alle ausser
 * status/zaehler.
 */
function db_v2_haken_soll($cfg)
{
    $aus = array();
    foreach (db_mqtt_namen($cfg) as $z) {
        $aus[] = array('thema' => $z['voll'], 'name' => $z['name'], 'noncached' => $z['v2'] === 'N');
    }
    return $aus;
}

/**
 * Selbsttestzeile "Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?" (Nachtwelle N8, Vorschrift Punkt 4):
 * array(1|0|2, Text ohne Markup). 1 alle Haken da und Noncached wie in der Hakenliste; 0 es fehlt ein Haken oder
 * Noncached stimmt nicht (mit Namen); 2 trifft nicht zu (MQTT dieses Plugins aus, Gateway V1) oder nicht
 * feststellbar (Fassung 0, keine Wurzel, subscriptions.json nicht lesbar). Liest nur.
 */
function db_v2_haken_lage($cfg = null)
{
    if (!is_array($cfg)) {
        $cfg = db_config();
    }
    if ((int) $cfg['mqtt_ein'] !== 1) {
        return array(2, db_t('MQTT.V2_AUS'));
    }
    $home = (string) db_paths()['home'];
    $fassung = $home === '' ? 0 : db_v2_gateway_fassung($home);
    if ($fassung === 0 || $home === '') {
        return array(2, db_t('MQTT.V2_UNKLAR'));
    }
    if ($fassung < 2) {
        return array(2, db_t('MQTT.V2_V1'));
    }
    $abo = db_v2_abos(@json_decode((string) @file_get_contents($home . '/config/system/subscriptions.json'), true));
    if ($abo === null) {
        return array(2, db_t('MQTT.V2_UNKLAR'));
    }
    $liste = db_v2_haken_soll($cfg);
    if (!$liste) {
        return array(2, db_t('MQTT.V2_LEER'));   // leere Hakenliste: kein Urteil (Hausform wie N7)
    }
    list($ok, $fehlt, $nc_fehlt, $nc_zuviel, $da, $soll) = db_v2_haken_abgleich($liste, $abo);
    $txt = sprintf(db_t('MQTT.V2_ZAHL'), $da, $soll);
    if ($fehlt) {
        $txt .= ' ' . sprintf(db_t('MQTT.V2_FEHLT'), implode(', ', array_slice($fehlt, 0, 12))
            . (count($fehlt) > 12 ? ' …' : ''));
    }
    if ($nc_fehlt) {
        $txt .= ' ' . sprintf(db_t('MQTT.V2_NC_FEHLT'), implode(', ', $nc_fehlt));
    }
    if ($nc_zuviel) {
        $txt .= ' ' . sprintf(db_t('MQTT.V2_NC_ZUVIEL'), implode(', ', $nc_zuviel));
    }
    return array($ok, $txt);
}

/** Die Pruefzeile fuer db_test.php: array(1|0|-1, HTML) wie die uebrigen db_pruef_*(). */
function db_v2_haken_zeile($cfg)
{
    list($s, $t) = db_v2_haken_lage($cfg);
    return array($s === 2 ? -1 : $s, db_e($t));
}

/** true: in diesem Aufruf legt das Lesen einer beschaedigten Datei keine Abschrift an (Healthcheck). */
function db_nur_lesen($setzen = null)
{
    static $an = false;
    if ($setzen !== null) { $an = (bool) $setzen; }
    return $an;
}

/** Die Fakten fuer den Healthcheck (gesund.php); schreibt nichts. */
function db_gesund_lage()
{
    $p = db_paths();
    $cfg = db_config();
    $laeuft = (bool) db_dienst_pids();
    $soll = db_dienst_soll() === 1;
    $ms = db_miniserver();
    $a = db_abbild();
    $alter = db_alter($a);
    $b = array(gesund_b_konfig(in_array(db_config_lage(), array('kaputt', 'unlesbar'), true)), gesund_b_dienst($soll, $laeuft));
    if ($soll || $laeuft) {
        $b[] = gesund_b_miniserver((bool) $ms);
        if ($ms) {
            $b[] = gesund_b_fehlt(array_filter(array($ms['benutzer'] === '' ? db_t('EINST.L_ZBENUTZER') : '',
                $ms['passwort_da'] ? '' : db_t('EINST.L_ZPASSWORT'))));
        }
        if ($laeuft) {
            // Beim Wechsel zwischen WebSocket und HTTP pausiert der Dienst bis zu zwei Minuten.
            $werte = gesund_b_alter('WERTE', $alter, max(600, db_frist($a, $cfg)), null, gesund_dateialter($p['datadir'] . '/dienst.pid'));
            $b[] = $werte;
            if ($werte === null && isset($a['weg']) && $a['weg'] === 'http') { $b[] = array(6, db_t('GESUND.HTTP')); }
        }
    }
    $mqtt = (int) $cfg['mqtt_ein'] === 1;
    return array('bereit' => $soll || $laeuft, 'befunde' => $b, 'gut' => gesund_gut('WERTE', $alter),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt ? db_v2_haken_soll($cfg) : null);
}

/** Abo-Datei fuer das Gateway V1: liegt sie und passt sie zum Praefix? */
function db_pruef_abo($cfg)
{
    list($lage, $roh) = db_mqtt_abo_lage($cfg);
    if ($lage === 'passt') {
        return array(1, db_e(sprintf(db_t('MQTT.T_ABO'), trim($roh))));
    }
    $soll = trim(db_mqtt_abo_inhalt($cfg));
    /* ausgeschriebene sprintf-Aufrufe, damit der Platzhalter-Pruefer sie sieht */
    if ($lage === 'fehlt') {
        $text = sprintf(db_t('MQTT.T_ABO_FEHLT'), $soll);
    } elseif ($lage === 'anders') {
        $text = sprintf(db_t('MQTT.T_ABO_ANDERS'), $soll);
    } else {
        $text = sprintf(db_t('MQTT.T_ABO_UNLESBAR'), $soll);
    }
    return array($lage === 'fehlt' && db_paths()['home'] === '' ? -1 : 0, db_e($text));
}

/** Kein Befehlstitel der Vorlage MQTT-Befehle gleicht einem Gateway-Namen; die Vorlage laedt als XML. */
function db_pruef_vorlage_mqtt($cfg)
{
    list(, $xml) = db_vorlage_mqtt_out($cfg);
    $namen = array();
    foreach (db_mqtt_namen($cfg) as $z) { $namen[] = $z['name']; }
    $gleich = array();
    foreach (db_mqtt_befehle($cfg) as $b) {
        if (in_array($b['titel'], $namen, true)) { $gleich[] = $b['titel']; }
    }
    if ($gleich) {
        return array(0, db_e(sprintf(db_t('MQTT.T_VORLAGE_GLEICH'), implode(', ', $gleich))));
    }
    if (!function_exists('simplexml_load_string')) {
        return array(-1, db_e(db_t('MQTT.T_VORLAGE_OHNE_XML')));
    }
    $alt = libxml_use_internal_errors(true);
    $x = simplexml_load_string((string) $xml);
    libxml_use_internal_errors($alt);
    if ($x === false) {
        return array(0, db_e(db_t('MQTT.T_VORLAGE_KAPUTT')));
    }
    return array(1, db_e(sprintf(db_t('MQTT.T_VORLAGE'), count(db_mqtt_befehle($cfg)))));
}

/** Loxone-Abruf ueber HTTP (endpunkt_ein): an, oder aus (gewollt - das Musterprojekt nimmt MQTT). */
function db_pruef_loxone_abruf($cfg)
{
    return (int) $cfg['endpunkt_ein'] === 1
        ? array(1, db_e(db_t('MQTT.T_ABRUF_AN')))
        : array(-1, db_e(db_t('MQTT.T_ABRUF_AUS')));
}

/* ==================================================================
 * Loxone-Vorlagen
 *
 * Nachbau der Bausteine aus LoxBerry::LoxoneTemplateBuilder; das Modul gibt es
 * nur in Perl. Attributreihenfolge, CRLF als Zeilenende und der Tabulator vor
 * den Kindelementen entsprechen dem Original. Wortgleich uebernommen aus
 * LoxBerry-Plugin-APC-UPS-1.0.0 (ap_xml_virtual_in_http) - nicht neu
 * geschrieben, weil die Fassung dort geprueft ist.
 * ================================================================== */


function db_x($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function db_xml_virtual_in_http($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    // Reihenfolge und Felder GEMESSEN an der massgeblichen Ausfuhr aus Loxone
    // Config vom 12.08.2026 (VI_Marstek Speicher (LoxBerry-Plugin)_Test.xml).
    // HintText steht VORN, und als erstes Kindelement folgt <Info>. Beides
    // fehlte bis 0.9.12: der Nachbau war aus APC-UPS uebernommen, und zwar
    // der Stand VOR dem Nachtrag vom 20.08.2026.
    $o .= '<VirtualInHttp ';
    $o .= 'HintText="" ';
    $o .= 'Title="' . db_x($kopf['title']) . '" ';
    $o .= 'Comment="' . db_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . db_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . db_x(isset($kopf['polling']) ? $kopf['polling'] : '60') . '"';
    $o .= '>' . $crlf;
    // templateType: 1 = UDP-Eingang, 2 = HTTP-Eingang, 3 = Ausgang.
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        // Grenzen je Feld, nicht pauschal +/-2147483647. Loxone zieht daraus
        // die Reglergrenzen und die Plausibilitaetspruefung; wer alles offen
        // laesst, verschenkt beides (Hausregel). Bis 0.9.5 stand hier fuer
        // JEDES Feld dieselbe Zahl - auch fuer OK, das nur 0 oder 1 wird.
        $min = isset($c['min']) ? (int) $c['min'] : 0;
        $max = isset($c['max']) ? (int) $c['max'] : 2147483647;
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . db_x($c['title']) . '" ';
        $o .= 'Comment="' . db_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'Check="' . db_x(isset($c['check']) ? $c['check'] : ' ') . '" ';
        $o .= 'Signed="' . ($min < 0 ? 'true' : 'false') . '" ';
        $o .= 'Analog="' . (!empty($c['analog']) ? 'true' : 'false') . '" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . $min . '" ';
        $o .= 'MaxVal="' . $max . '" ';
        // Unit ist mehr als Kosmetik: ohne das Attribut steht am virtuellen
        // Eingang eine nackte Zahl, und die Einheit findet nur, wer den
        // Kommentar aufklappt. Config legt sie beim Import als Kindelement
        // <Display Type="2" Unit="..." StateOnly="true"/> ab.
        // H9 (Durchgang 29.09.2026): ganzzahlige Zaehler tragen '<v>' - mit
        // '<v.1>' zeigte Loxone "638,0" Bausteine.
        $o .= 'Unit="' . db_x(isset($c['unit']) && $c['unit'] !== '' ? $c['unit']
                              : ('<v.1>' . (isset($c['einheit']) && $c['einheit'] !== ''
                                            ? ' ' . $c['einheit'] : ''))) . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/** Virtueller Ausgang: Loxone schickt Befehle an die Anzeigeseite.
 *
 * Aufbau nach dem Hausstandard: Wurzel VirtualOut mit Title, Comment,
 * Address, CloseAfterSend und CmdSep, darunter VirtualOutCmd. Die Adresse
 * ist hier ein Rechnername (HTTP), kein Geraetepfad - der gilt fuer UDP.
 */
function db_xml_virtual_out($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    // Reihenfolge und Felder GEMESSEN an der massgeblichen Ausfuhr aus Loxone
    // Config vom 12.08.2026 (VO_Rasenmaeher steuern (LoxBerry-Plugin)_Test.xml).
    $o .= '<VirtualOut ';
    $o .= 'HintText="" ';
    $o .= 'Title="' . db_x($kopf['title']) . '" ';
    $o .= 'Comment="' . db_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . db_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'CmdInit="" ';
    $o .= 'CloseAfterSend="' . (!empty($kopf['close']) ? 'true' : 'false') . '" ';
    $o .= 'CmdSep="' . db_x(isset($kopf['cmdsep']) ? $kopf['cmdsep'] : ';') . '"';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        // Volle Reihenfolge: Title, Comment, CmdOnMethod, CmdOffMethod, CmdOn,
        // CmdOnHTTP, CmdOnPost, CmdOff, CmdOffHTTP, CmdOffPost, CmdAnswer,
        // Analog, Repeat, RepeatRate [, die vier Analogfelder], HintText.
        // Bis 0.9.12 fehlten sechs davon, und die beiden Method-Attribute
        // standen an der falschen Stelle.
        $analog = !empty($c['analog']);
        $o .= "\t" . '<VirtualOutCmd ';
        $o .= 'Title="' . db_x($c['title']) . '" ';
        $o .= 'Comment="' . db_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'CmdOnMethod="' . db_x(isset($c['method']) ? $c['method'] : 'GET') . '" ';
        $o .= 'CmdOffMethod="' . db_x(isset($c['method']) ? $c['method'] : 'GET') . '" ';
        $o .= 'CmdOn="' . db_x(isset($c['on']) ? $c['on'] : '') . '" ';
        $o .= 'CmdOnHTTP="" ';
        $o .= 'CmdOnPost="" ';
        $o .= 'CmdOff="' . db_x(isset($c['off']) ? $c['off'] : '') . '" ';
        $o .= 'CmdOffHTTP="" ';
        $o .= 'CmdOffPost="" ';
        $o .= 'CmdAnswer="" ';
        $o .= 'Analog="' . ($analog ? 'true' : 'false') . '" ';
        $o .= 'Repeat="0" ';
        $o .= 'RepeatRate="0" ';
        if ($analog) {
            // Ein ANALOGER VirtualOutCmd traegt vier Attribute mehr; der
            // digitale traegt sie nicht. Gemessen am 20.08.2026 an einer
            // eigenen Ausfuhr - ein analoger Befehl wird getrennt vom
            // digitalen gemessen, sie sind nicht dasselbe Element mit einem
            // anderen Haken.
            $o .= 'SourceValLow="' . (int) (isset($c['min']) ? $c['min'] : 0) . '" ';
            $o .= 'DestValLow="' . (int) (isset($c['min']) ? $c['min'] : 0) . '" ';
            $o .= 'SourceValHigh="' . (int) (isset($c['max']) ? $c['max'] : 100) . '" ';
            $o .= 'DestValHigh="' . (int) (isset($c['max']) ? $c['max'] : 100) . '" ';
        }
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return $o;
}

/* ==================================================================
 * Sprache (Pflicht: Deutsch und Englisch)
 *
 * Englisch ist die Rueckfallebene, nicht Deutsch: wer eine dritte Sprache
 * eingestellt hat, versteht eher Englisch. Deshalb muss language_en.ini immer
 * vollstaendig sein.
 *
 * Die Funktion setzt kein db_paths() voraus, damit derselbe Block in jedes
 * Plugin passt. Der Pfad wird zweistufig gesucht:
 *   installiert: <home>/templates/plugins/<ordner>/lang
 *   Archiv:      <pluginwurzel>/templates/lang
 * ================================================================== */


function db_sprache()
{
    $sprache = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $sprache = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $sprache = getenv('LBLANG');
    } else {
        /* O13 (Durchgang 29.09.2026): Endpunkt und Anzeigeseite laden
         * LBSystem nicht, und Apache reicht LBLANG nicht durch (Regeln/03).
         * Bis 0.9.25 war die Anzeigeseite deshalb auf jeder Anlage deutsch.
         * Die dritte Quelle ist Base.Lang in config/system/general.json. */
        $home = db_paths()['home'];     // D8: dieselbe Wurzel wie alle Pfade (leer im Archiv)
        if ($home) {
            $g = @json_decode((string) @file_get_contents($home . '/config/system/general.json'), true);
            if (is_array($g) && isset($g['Base']['Lang']) && is_string($g['Base']['Lang'])) {
                $sprache = $g['Base']['Lang'];
            }
        }
    }
    $sprache = strtolower(substr((string) $sprache, 0, 2));
    return in_array($sprache, array('de', 'en'), true) ? $sprache : 'en';
}

function db_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        /* D8: dieselbe Wurzel und derselbe Ordner wie db_paths(); leere Wurzel (Archiv) -> Archivtexte, nicht
         * '/templates/plugins/html/lang' ab /. Der feste /home/loxberry/loxberry ist gestrichen. */
        $dbp = db_paths();
        $pfad = $dbp['home'] !== '' ? $dbp['home'] . '/templates/plugins/' . $dbp['plugin'] . '/lang' : '';
        if ($pfad === '' || !is_dir($pfad)) {
            $pfad = dirname(dirname(dirname(__FILE__))) . '/templates/lang';
        }
        $texte = @parse_ini_file($pfad . '/language_' . db_sprache() . '.ini', true, INI_SCANNER_RAW);
        if (!is_array($texte)) {
            $texte = array();
        }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) {
            $texte = array_replace_recursive($rueck, $texte);
        }
        // INI_SCANNER_RAW liefert die Werte samt der Anfuehrungszeichen
        // zurueck, in die sie in der Datei stehen muessen. Die gehoeren nicht
        // in die Ausgabe.
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) {
                continue;
            }
            foreach ($paare as $s => $w) {
                $texte[$ab][$s] = trim((string) $w, '"');
            }
        }
    }
    $teile = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$teile[0]][$teile[1]]) ? $texte[$teile[0]][$teile[1]] : $schluessel;
}

/* ==================================================================
 * Dashboard-eigene Teile
 * ================================================================== */

/** Die Adresse, die auf das Wandtablet gehoert. */
function db_tafel_adresse($seite = '')
{
    $p = db_paths();
    return 'http://' . db_host() . '/plugins/' . $p['plugin'] . '/tafel.php'
         . '?token=' . db_token() . ($seite !== '' ? '&seite=' . rawurlencode($seite) : '');
}

/** Kacheltypen, die es gibt - fuer die Auswahlliste im Designer.
 *
 * Die Beschriftung kommt aus 'kacheltexte' und gehoert zur KACHEL, nicht zum
 * Bausteintyp. Bis 0.9.5 wurde sie aus den Typen abgeleitet, und weil
 * mehrere Typen dieselbe Kachel benutzen, gewann der zuletzt gelesene: aus
 * "Alarmanlage" wurde "Brandmelder", aus "Zaehler" wurde "Betriebsstunden".
 * Bei sieben von siebzehn Kacheln stand der falsche Klartext in der Liste.
 */
function db_kacheltypen()
{
    $t = db_kacheltabelle();
    $texte = isset($t['kacheltexte']) && is_array($t['kacheltexte']) ? $t['kacheltexte'] : array();
    $aus = array();
    foreach ((isset($t['typen']) ? $t['typen'] : array()) as $lox => $z) {
        $k = isset($z['kachel']) ? $z['kachel'] : 'generisch';
        $aus[$k] = db_kacheltext($k, isset($texte[$k]) ? $texte[$k] : (isset($z['text']) ? $z['text'] : $k));
    }
    // 0.9.49: 'abfahrt' haengt wie 'szene' an keinem Bausteintyp; 0.9.50 ebenso 'textbefehl'.
    foreach (array('generisch', 'szene', 'abfahrt', 'textbefehl', 'schaubild') as $k) {
        if (!isset($aus[$k])) {
            $aus[$k] = db_kacheltext($k, isset($texte[$k]) ? $texte[$k] : $k);
        }
    }
    ksort($aus);
    return $aus;
}

function db_groessen()
{
    $t = db_kacheltabelle();
    return isset($t['groessen']) && is_array($t['groessen']) ? $t['groessen'] : array();
}

/** Die Schritte einer Szenen-Kachel, geprueft und in Form gebracht. */
function db_szene_schritte($k)
{
    $aus = array();
    $roh = isset($k['schritte']) && is_array($k['schritte']) ? $k['schritte'] : array();
    foreach ($roh as $s) {
        if (!is_array($s)) { continue; }
        $u = (string) (isset($s['uuid']) ? $s['uuid'] : '');
        $b = (string) (isset($s['befehl']) ? $s['befehl'] : '');
        if ($u === '' || $b === '') { continue; }
        $aus[] = array('uuid' => $u, 'befehl' => $b);
    }
    return $aus;
}

/* ---------------- 0.9.49: Kachel "Abfahrt" (Haus-Themen) ----------------
 *
 * Die Kachel haengt an keinem Loxone-Baustein (uuid '', wie die Szene). Ihre Werte liest der Dienst
 * (bin/haus_mqtt.py) aus haus/abfahrt/... und haus/fahrzeug/<name>/... (Regeln/07) - nur mit dem Haken
 * haus_abfahrt_ein, ab Werk aus - und legt sie in data/plugins/<ordner>/haus.json (0600) ab. Ob sie frisch sind,
 * rechnet erst diese Seite, bei jeder Anfrage, mit der Uhr des LoxBerry: frisch heisst, der Zaehler der Quelle kam
 * vor hoechstens DB_HAUS_FRIST Sekunden live mit einem neuen Wert. Die Uhr des Tablets zaehlt nicht. Schweigt die
 * Quelle, traegt die Nutzlast keine Werte, nur "schweigt" und seit wann - ein alter Wert erscheint nie als frischer.
 * Einen Termintitel gibt es in den Haus-Themen nicht. */

/** Der Stand des Lesers (bin/haus_mqtt.py) oder array(). */
function db_haus_stand()
{
    return db_json_lesen(db_paths()['datadir'] . '/haus.json');
}

/** Lage einer Quelle aus haus.json: array(lage, Alter in s). lage: 'nie' (Zaehler kam nie live), 'frisch'
 * (0 <= Alter <= DB_HAUS_FRIST) oder 'schweigt' (aelter, oder "seit" liegt in der Zukunft). Dieselbe Regel wie
 * frisch() in bin/haus_mqtt.py. */
function db_haus_lage($q, $jetzt)
{
    if (!is_array($q) || !isset($q['seit']) || !(is_int($q['seit']) || is_float($q['seit'])) || $q['seit'] <= 0) {
        return array('nie', -1);
    }
    $alter = (int) ($jetzt - $q['seit']);
    if ($alter >= 0 && $alter <= DB_HAUS_FRIST) { return array('frisch', $alter); }
    return array('schweigt', $alter);
}

/** Eine Uhrzeit fuer "seit ...": heute HH:MM, sonst TT.MM. HH:MM (Uhr des LoxBerry). */
function db_haus_zeit($ts, $jetzt)
{
    return date('Y-m-d', $ts) === date('Y-m-d', $jetzt) ? date('H:i', $ts) : date('d.m. H:i', $ts);
}

/** Eine ganze Zahl aus einem Haus-Thema (Text), sonst null - auch fuer "-", leer, Komma oder Text. */
function db_haus_ganz($w, $min, $max)
{
    if (!is_string($w) || !preg_match('/^-?[0-9]{1,6}\z/', $w)) { return null; }
    $z = (int) $w;
    return ($z >= $min && $z <= $max) ? $z : null;
}

/** haus/abfahrt/fahrzeuge lesen: "name=1,name=0,name=-1", "-" = Pruefung aus oder ohne Aussage.
 * Rueckgabe array(Liste von array(name, reicht), unlesbar?). Ein Eintrag ausserhalb der Namensregel oder des
 * Wertebereichs und jeder Eintrag ueber DB_ABFAHRT_FAHRZEUGE_MAX hinaus faellt weg und wird als unlesbar gemeldet. */
function db_abfahrt_fahrzeuge_lesen($w)
{
    if (!is_string($w)) { return array(array(), true); }
    $w = trim($w);
    if ($w === '' || $w === '-') { return array(array(), false); }
    $aus = array();
    $fehl = false;
    foreach (explode(',', $w) as $teil) {
        if (!preg_match('/^([a-z0-9_-]{1,40})=(1|0|-1)\z/', trim($teil), $m)
                || count($aus) >= DB_ABFAHRT_FAHRZEUGE_MAX) {
            $fehl = true;
            continue;
        }
        $aus[] = array('name' => $m[1], 'reicht' => (int) $m[2]);
    }
    return array($aus, $fehl);
}

/** Die Nutzlast der Kachel Abfahrt, bei jeder Anfrage neu gerechnet. lage: 'aus' (Haken aus), 'nie', 'schweigt'
 * (mit seit) oder 'frisch' (mit den Werten). 'leser' ist die Lage des Lesers aus haus.json ('aus' heisst: der
 * Dienst laeuft noch ohne Leser). */
function db_abfahrt_nutzlast($cfg)
{
    if (empty($cfg['haus_abfahrt_ein'])) { return array('lage' => 'aus'); }
    $st = db_haus_stand();
    $jetzt = time();
    $leser = isset($st['lage']) && is_string($st['lage']) ? $st['lage'] : '';
    $quellen = isset($st['quellen']) && is_array($st['quellen']) ? $st['quellen'] : array();
    $q = isset($quellen['abfahrt']) ? $quellen['abfahrt'] : null;
    list($lage) = db_haus_lage($q, $jetzt);
    if ($lage === 'nie') { return array('lage' => 'nie', 'leser' => $leser); }
    if ($lage === 'schweigt') {
        return array('lage' => 'schweigt', 'seit' => db_haus_zeit((int) $q['seit'], $jetzt), 'leser' => $leser);
    }
    $w = isset($q['werte']) && is_array($q['werte']) ? $q['werte'] : array();
    $unlesbar = array();
    $zahl = function ($k, $min, $max) use ($w, &$unlesbar) {
        if (!array_key_exists($k, $w)) { return -1; }   // noch nicht gemeldet = ohne Aussage
        $z = db_haus_ganz($w[$k], $min, $max);
        if ($z === null) { $unlesbar[] = $k; return -1; }
        return $z;
    };
    $in_min = $zahl('in_min', -1, 999999);
    $strecke = $zahl('strecke_km', -1, 999999);
    $bedarf = $zahl('bedarf_km', -1, 999999);
    $warnung = $zahl('ladewarnung', -1, 1);
    list($liste, $fehl) = db_abfahrt_fahrzeuge_lesen(array_key_exists('fahrzeuge', $w) ? $w['fahrzeuge'] : '-');
    if ($fehl) { $unlesbar[] = 'fahrzeuge'; }
    $fz = isset($quellen['fahrzeug']) && is_array($quellen['fahrzeug']) ? $quellen['fahrzeug'] : array();
    $zeilen = array();
    foreach ($liste as $f) {
        $fq = isset($fz[$f['name']]) ? $fz[$f['name']] : null;
        list($fl) = db_haus_lage($fq, $jetzt);
        $km = null;
        $r = ($fl === 'frisch' && isset($fq['werte']['reichweite_km'])) ? $fq['werte']['reichweite_km'] : null;
        if (is_string($r) && preg_match('/^[0-9]{1,5}(\.[0-9]{1,3})?\z/', $r)) { $km = (int) round((float) $r); }
        $zeilen[] = array('name' => $f['name'], 'reicht' => $f['reicht'], 'km' => $km, 'lage' => $fl);
    }
    return array('lage' => 'frisch', 'in_min' => $in_min, 'strecke_km' => $strecke, 'bedarf_km' => $bedarf,
                 'ladewarnung' => $warnung, 'fahrzeuge' => $zeilen, 'unlesbar' => $unlesbar);
}

/* ---------------- Kachel "Schaubild": ein Bild aus dem Reiter Schaubild eines Plugins auf diesem LoxBerry ----------------
 * Die Beschreibung liefert das Plugin selbst (schaubild.php --beschreibung, eigener Kindprozess, nur lesend, ohne Regler
 * und Token); gezeichnet wird mit dem Modul des Dashboards. */
if (!defined('DB_SB_ALTER')) {
    define('DB_SB_ALTER', 15);
    define('DB_SB_FRIST', 8);
    define('DB_SB_MAX_BYTE', 524288);
    define('DB_SB_TEIL_MAX', 20);
}

function db_sb_ordner_gueltig($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,59}\z/', $s) === 1;
}

/** array(Modul, Beschreibung) eines Plugin-Ordners oder array('', ''). */
function db_sb_dateien($o)
{
    $h = db_paths()['home'];
    if (!$h || !db_sb_ordner_gueltig($o)) { return array('', ''); }
    $linie = $h . '/webfrontend/htmlauth/plugins/' . $o . '/schaubild_linie.php';
    if (!is_file($linie)) { return array('', ''); }
    foreach (array('html', 'htmlauth') as $b) {
        $m = $h . '/webfrontend/' . $b . '/plugins/' . $o . '/schaubild.php';
        if (is_file($m)) { return array($m, $linie); }
    }
    return array('', '');
}

/** Ordner => Titel aller Plugins, die ein Schaubild mitbringen, nach Titel geordnet. */
function db_sb_quellen()
{
    $h = db_paths()['home'];
    if (!$h) { return array(); }
    $titel = array();
    $pdb = db_json_lesen($h . '/data/system/plugindatabase.json');
    foreach (isset($pdb['plugins']) && is_array($pdb['plugins']) ? $pdb['plugins'] : array() as $e) {
        if (is_array($e) && isset($e['folder'], $e['title']) && is_string($e['folder']) && is_string($e['title']) && $e['title'] !== '') { $titel[$e['folder']] = $e['title']; }
    }
    $aus = array();
    foreach ((array) glob($h . '/webfrontend/htmlauth/plugins/*/schaubild_linie.php') as $f) {
        $o = basename(dirname((string) $f));
        if (db_sb_dateien($o)[0] !== '') { $aus[$o] = isset($titel[$o]) ? $titel[$o] : $o; }
    }
    asort($aus, SORT_NATURAL | SORT_FLAG_CASE);
    return $aus;
}

/** Der Stil des Moduls fuer die Anzeigeseite; die Datei liegt nur im angemeldeten Baum. */
function db_sb_stil()
{
    $h = db_paths()['home'];
    foreach (array($h ? $h . '/webfrontend/htmlauth/plugins/' . db_paths()['plugin'] . '/schaubild.css' : '', dirname(__DIR__) . '/htmlauth/schaubild.css') as $f) {
        if ($f !== '' && is_file($f)) { return (string) @file_get_contents($f); }
    }
    return '';
}

function db_sb_php()
{
    if (in_array(PHP_SAPI, array('cli', 'cli-server'), true) && PHP_BINARY !== '') { return PHP_BINARY; }
    foreach (array(PHP_BINDIR . '/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, PHP_BINDIR . '/php', '/usr/bin/php') as $x) {
        if (@is_executable($x)) { return $x; }
    }
    return '';
}

/** Die Beschreibung im Kindprozess holen: array(Feld|null, Grund). */
function db_sb_ausfuehren($o)
{
    list($modul, $linie) = db_sb_dateien($o);
    if ($modul === '') { return array(null, 'NICHT_DA'); }
    $php = db_sb_php();
    $aus = @tempnam(is_dir(db_paths()['logdir']) ? db_paths()['logdir'] : sys_get_temp_dir(), 'sb_');
    if ($php === '' || $aus === false || !function_exists('proc_open')) { return array(null, 'STARTET_NICHT'); }
    $nichts = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $um = array_merge(getenv(), array('LBHOMEDIR' => db_paths()['home'], 'LBPPLUGINDIR' => $o, 'LBLANG' => db_sprache()));
    $rohre = array();
    $p = @proc_open(array($php, $modul, '--beschreibung', $linie), array(array('file', $nichts, 'r'), array('file', $aus, 'w'), array('file', $nichts, 'w')), $rohre, dirname($linie), $um);
    if (!is_resource($p)) { @unlink($aus); return array(null, 'STARTET_NICHT'); }
    $ende = microtime(true) + DB_SB_FRIST;
    $code = -1;
    while (true) {
        $s = proc_get_status($p);
        if (!$s['running']) { $code = (int) $s['exitcode']; break; }
        if (microtime(true) > $ende) { proc_terminate($p, 9); break; }
        usleep(20000);
    }
    $frist = $s['running'];
    proc_close($p);
    clearstatcache(true, $aus);
    $roh = (int) @filesize($aus) <= DB_SB_MAX_BYTE ? (string) @file_get_contents($aus) : '';
    @unlink($aus);
    if ($frist) { return array(null, 'FRIST'); }
    $d = json_decode($roh, true);
    if ($code !== 0 || !is_array($d) || !isset($d['bild']['teile']) || !is_array($d['bild']['teile'])) { return array(null, 'ABBRUCH'); }
    return array($d, '');
}

/** Beschreibung eines Plugins, hoechstens DB_SB_ALTER Sekunden alt; Ablage neben dem Protokoll (Arbeitsspeicher). */
function db_sb_beschreibung($o)
{
    if (db_sb_dateien($o)[0] === '') { return array('ok' => 0, 'grund' => 'NICHT_DA'); }
    $datei = db_paths()['logdir'] . '/schaubild_' . $o . '.json';
    $frisch = function () use ($datei) {
        clearstatcache(true, $datei);
        $d = db_json_lesen($datei);
        return isset($d['ts'], $d['ok']) && is_int($d['ts']) && abs(time() - $d['ts']) <= DB_SB_ALTER ? $d : null;
    };
    $d = $frisch();
    if ($d !== null) { return $d; }
    return db_mit_sperre($datei . '.sperre', function () use ($o, $datei, $frisch) {
        $d = $frisch();
        if ($d !== null) { return $d; }
        list($b, $grund) = db_sb_ausfuehren($o);
        $d = $b === null ? array('ts' => time(), 'ok' => 0, 'grund' => $grund)
                         : array('ts' => time(), 'ok' => 1, 'titel' => isset($b['titel']) && is_string($b['titel']) ? $b['titel'] : $o, 'bild' => $b['bild']);
        db_datei_schreiben($datei, (string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0600);
        return $d;
    });
}

function db_sb_grund($g)
{
    return db_t('SBKACHEL.G_' . (in_array($g, array('NICHT_DA', 'STARTET_NICHT', 'FRIST', 'TEIL_FEHLT'), true) ? $g : 'ABBRUCH'));
}

/** Die Bilder eines Plugins fuer die Auswahl im Designer: Liste von array(nr, titel). */
function db_sb_teile($o)
{
    $d = db_sb_beschreibung($o);
    if (empty($d['ok'])) { return array('ok' => 0, 'meldung' => db_sb_grund($d['grund'])); }
    $aus = array();
    foreach (array_slice(array_values($d['bild']['teile']), 0, DB_SB_TEIL_MAX) as $i => $t) {
        $aus[] = array('nr' => $i + 1, 'titel' => is_array($t) && isset($t['titel']) && is_string($t['titel']) ? $t['titel'] : '#' . ($i + 1));
    }
    return array('ok' => 1, 'teile' => $aus);
}

/** Die Nutzlast einer Kachel Schaubild: array(HTTP-Code, Daten). */
function db_sb_kachel($k)
{
    $o = isset($k['quelle']) ? $k['quelle'] : '';
    $d = db_sb_beschreibung($o);
    if (empty($d['ok'])) { return array(200, array('ok' => 0, 'grund' => $d['grund'], 'meldung' => db_sb_grund($d['grund']))); }
    $b = $d['bild'];
    $nr = isset($k['teil']) ? (int) $k['teil'] : 1;
    $teile = array_values($b['teile']);
    if (!isset($teile[$nr - 1]) || !is_array($teile[$nr - 1])) {
        return array(200, array('ok' => 0, 'grund' => 'TEIL_FEHLT', 'meldung' => isset($b['hinweis']) && is_string($b['hinweis']) && $b['hinweis'] !== '' ? $b['hinweis'] : db_sb_grund('TEIL_FEHLT')));
    }
    $L = array('t' => 'db_t', 'titel' => $d['titel']);
    $alter = isset($b['stand']) && is_int($b['stand']) ? max(0, time() - $b['stand']) : null;
    $alt = $alter !== null && isset($b['alt_ab']) && is_int($b['alt_ab']) && $alter > $b['alt_ab'];
    try {
        $html = schaubild_teil_html($teile[$nr - 1] + array('titel' => ''), 0, $L);
    } catch (Throwable $e) {
        db_log('Kachel Schaubild ' . $o . ': ' . get_class($e) . ' ' . $e->getMessage());
        return array(200, array('ok' => 0, 'grund' => 'ABBRUCH', 'meldung' => db_sb_grund('ABBRUCH')));
    }
    return array(200, array('ok' => 1, 'html' => $html, 'alt' => $alt ? 1 : 0,
        'stand' => $alt ? sprintf(schaubild_t('ALT', $L), schaubild_dauer($alter, $L)) : ''));
}

/** Die Kacheln einer Seite in genau der Reihenfolge, in der die Anzeige sie
 * nummeriert - der EINE Ort, an dem entschieden wird, was die Tafel sieht.
 *
 * Bis 0.9.12 stand dieser Filter nur in db_seite_daten(). Die Anzeigeseite
 * numeriert ihre Kacheln ueber die GEFILTERTE Liste (tafel.php: forEach(k, i),
 * d.dataset.i = i) und schickt diese Nummer als '&kachel='; der Endpunkt griff
 * damit aber in die UNGEFILTERTE Rohliste aus seiten.json. Jede unsichtbare
 * oder fehlerhafte Kachel VOR einer Szene verschob die Nummer um eins - und
 * weil an der verschobenen Stelle meist wieder eine Szene stand, griff auch
 * die Abweisung 'KEINE_SZENE' nicht: es lief stillschweigend die FALSCHE
 * Szene. Gemessen an drei Kacheln (unsichtbarer Schalter, 'Alles aus',
 * 'Kino'): der Druck auf 'Kino' fuehrte 'Alles aus' aus.
 *
 * Deshalb steht die Regel jetzt genau einmal, und beide Seiten lesen sie
 * hier. Wer sie aendert, aendert sie fuer Anzeige und Endpunkt zugleich.
 */
function db_kacheln_sichtbar($seite)
{
    $aus = array();
    if (!is_array($seite)) { return $aus; }
    foreach ((isset($seite['kacheln']) ? $seite['kacheln'] : array()) as $k) {
        if (!is_array($k)) { continue; }
        if (isset($k['sichtbar']) && !$k['sichtbar']) { continue; }
        $aus[] = $k;
    }
    return $aus;
}

/** Das Wetter fuer die Nutzlast - oder null, wenn es niemand braucht.
 *
 * Die Bedingung steht hier genau einmal, damit die beiden Nutzlasten
 * (aktion=seite und aktion=werte) nicht auseinanderlaufen koennen. Ohne
 * eingeschaltetes Ruhebild kostet der Aufruf nichts: er sieht nur in die
 * Konfiguration und kehrt um.
 */
function db_wetter_fuer_nutzlast($cfg, $mit_texten = true)
{
    /* Zwei Abnehmer, eine Bedingung: das Ruhebild (wenn es ueberhaupt kommen
     * kann UND die Wetterzeile gewuenscht ist) und der Ambient-Kopf. Steht
     * die Bedingung an zwei Stellen, laeuft sie auseinander - deshalb hier. */
    $fuer_ruhe    = !empty($cfg['ruhe_nach']) && !empty($cfg['ruhe_wetter']);
    $fuer_ambient = !empty($cfg['ambient']);
    if (!$fuer_ruhe && !$fuer_ambient) { return null; }
    /* Zwei Quellen, NIE gemischt: entweder die selbst gewaehlten Bausteine
     * oder Loxones Wetterdienst. Gemischt stuenden zwei Messungen
     * nebeneinander in einer Zeile, ohne dass jemand sieht, welche woher
     * kommt - eine Temperatur vom Dach neben einer aus der Wolke. */
    if (db_wetter_eigene_gewaehlt($cfg)) { return db_wetter_aus_bausteinen($cfg); }
    $w = db_wetter_jetzt();
    // Die Klartexte zu den Wetterlagen aendern sich nicht. Sie gehoeren in
    // die Struktur-Nutzlast (aktion=seite), nicht in jeden Takt - das ist
    // derselbe Grundsatz, nach dem abbild_bauen() nur Werte schickt und die
    // Struktur einmal. Die Anzeigeseite behaelt den ersten Stand.
    if ($w !== null && !$mit_texten) { unset($w['texte']); }
    return $w;
}

/** Wert und Text EINES Bausteins aus dem Abbild - egal, auf welcher Seite er
 * liegt oder ob er ueberhaupt auf einer liegt.
 *
 * Das Abbild traegt alle Bausteine der Anlage, nicht nur die der offenen
 * Seite (an der Anlage nachgemessen: 664 Bausteine, 3611 Zustaende). Der
 * Griff geht ueber die BAUSTEIN-UUID und darunter ueber den Rollennamen -
 * so baut es abbild_bauen() im Dienst. Der Griff ueber die Zustands-UUID
 * geht ins Leere, und zwar lautlos; genau daran ist die Wetterkachel in
 * 0.9.16 schon einmal gescheitert.
 *
 * Rueckgabe null, wenn es den Baustein nicht gibt oder noch kein Wert da
 * ist. Eine leere Zeile ist besser als eine erfundene Angabe.
 */
function db_baustein_wert($uuid)
{
    $uuid = (string) $uuid;
    if ($uuid === '') { return null; }
    $b = db_baustein($uuid);
    if ($b === null) { return null; }
    $abbild = db_abbild();
    $werte = isset($abbild['werte']) && is_array($abbild['werte']) ? $abbild['werte'] : array();
    if (!isset($werte[$uuid]) || !is_array($werte[$uuid])) { return null; }
    $w = $werte[$uuid];
    /* Der Hauptzustand, mit Rueckfall auf den ersten - derselbe Griff wie
     * _haupt_zustand() im Dienst, und aus demselben Grund an einer Stelle. */
    $rolle = (string) (isset($b['haupt']) ? $b['haupt'] : '');
    if ($rolle === '' || !array_key_exists($rolle, $w)) {
        $vorhanden = array_keys($w);
        if (!count($vorhanden)) { return null; }
        $rolle = (string) $vorhanden[0];
    }
    $roh = $w[$rolle];
    // Tabellen (Wetterdienst, Zeitschaltuhr) sind hier nichts zum Anzeigen.
    if (is_array($roh) || $roh === null) { return null; }
    return array(
        'name'    => (string) (isset($b['name']) ? $b['name'] : ''),
        'wert'    => is_numeric($roh) ? (float) $roh : null,
        'text'    => is_string($roh) ? $roh : (string) $roh,
        // Die Formatangabe der ANLAGE. Ausgewertet wird sie auf der
        // Anzeigeseite mit einheit_kurz() - dort steht die Regel schon, samt
        // der %%-Falle aus 0.9.16. Zweimal waere einmal zu viel.
        'einheit' => (string) (isset($b['format']) ? $b['format'] : ''),
    );
}

/** Sind eigene Wetter-Bausteine gewaehlt? Steht an EINER Stelle, weil die
 * Frage an drei Stellen gestellt wird und sonst auseinanderliefe. */
function db_wetter_eigene_gewaehlt($cfg)
{
    foreach (array('wetter_lage', 'wetter_temp', 'wetter_zusatz') as $f) {
        if ((string) (isset($cfg[$f]) ? $cfg[$f] : '') !== '') { return true; }
    }
    return false;
}

/** Die Wetterzeile aus den selbst gewaehlten Bausteinen.
 *
 * Rueckgabe null, wenn KEINER der gewaehlten Bausteine einen Wert liefert -
 * dann bleibt die Zeile leer, statt eine halbe Wahrheit zu zeigen.
 */
function db_wetter_aus_bausteinen($cfg)
{
    $lage   = db_baustein_wert(isset($cfg['wetter_lage'])   ? $cfg['wetter_lage']   : '');
    $temp   = db_baustein_wert(isset($cfg['wetter_temp'])   ? $cfg['wetter_temp']   : '');
    $zusatz = db_baustein_wert(isset($cfg['wetter_zusatz']) ? $cfg['wetter_zusatz'] : '');
    if ($lage === null && $temp === null && $zusatz === null) { return null; }
    return array(
        'quelle'     => 'bausteine',
        'lage'       => $lage !== null ? $lage['text'] : null,
        /* Ist der Temperatur-Baustein ein Textbaustein ("19.9 °C - Frisch"),
         * steht sein Text da statt einer Zahl. Das kommt an echten Anlagen
         * vor - nachgemessen an Weather4Loxone, dessen Tagesbausteine Text
         * liefern und dessen Baustein 'Wetter aktuell' leer ist. */
        'temperatur' => ($temp !== null) ? $temp['wert'] : null,
        'temptext'   => ($temp !== null && $temp['wert'] === null) ? $temp['text'] : null,
        'zusatz'     => ($zusatz !== null) ? array(
            'wert'    => $zusatz['wert'],
            'text'    => $zusatz['text'],
            'einheit' => $zusatz['einheit'],
        ) : null,
    );
}

/** Die aktuelle Wetterlage - unabhaengig davon, welche Seite gerade offen ist.
 *
 * Das Ruhebild zeigt Wetter, Uhrzeit und Datum. Die Wetterkachel liegt aber
 * vielleicht auf einer ganz anderen Seite, und der Wetterdienst steht in der
 * Strukturdatei ohnehin NICHT unter 'controls', sondern als eigener Abschnitt
 * [S, weatherServer] - das Plugin baut daraus einen eigenen Eintrag.
 * Deshalb wird er hier ueber die Kachelart gesucht, nicht ueber die Seite.
 *
 * Rueckgabe: null, wenn es keinen Wetterdienst gibt oder noch keine Werte da
 * sind. Dann zeigt das Ruhebild schlicht keine Wetterzeile - eine erfundene
 * Angabe waere schlimmer als keine.
 */
function db_wetter_jetzt()
{
    $struktur = db_struktur();
    $abbild = db_abbild();
    $werte = isset($abbild['werte']) && is_array($abbild['werte']) ? $abbild['werte'] : array();
    foreach ((isset($struktur['bausteine']) && is_array($struktur['bausteine'])
              ? $struktur['bausteine'] : array()) as $b) {
        if (!is_array($b) || (string) (isset($b['kachel']) ? $b['kachel'] : '') !== 'wetter') {
            continue;
        }
        /* Das Abbild ist nach BAUSTEIN-UUID geschluesselt und traegt darunter
         * die Rollennamen ('actual', 'forecast') - so baut es abbild_bauen()
         * ueber zustands_index(). NICHT nach Zustands-UUID: der Griff ueber
         * $b['zustaende'] geht ins Leere, und zwar lautlos, weil eine leere
         * Wetterzeile aussieht wie "noch keine Daten". Genau so stand es hier
         * im ersten Anlauf, und gefunden hat es erst eine Messung gegen eine
         * nachgebaute Nutzlast. */
        $bu = (string) (isset($b['uuid']) ? $b['uuid'] : '');
        $w = ($bu !== '' && isset($werte[$bu]) && is_array($werte[$bu]))
             ? $werte[$bu] : array();
        $jetzt = null;
        if (isset($w['actual']['eintraege'][0])) {
            $jetzt = $w['actual']['eintraege'][0];
        } elseif (isset($w['forecast']['eintraege'][0])) {
            $jetzt = $w['forecast']['eintraege'][0];
        }
        // 'continue', nicht 'return': gibt es mehrere Wetterdienste, darf der
        // erste ohne Werte die uebrigen nicht verdecken.
        if (!is_array($jetzt)) { continue; }
        return array(
            'temperatur'   => isset($jetzt['temperatur']) ? $jetzt['temperatur'] : null,
            'gefuehlt'     => isset($jetzt['gefuehlt']) ? $jetzt['gefuehlt'] : null,
            'feuchte'      => isset($jetzt['feuchte']) ? $jetzt['feuchte'] : null,
            'wind'         => isset($jetzt['wind']) ? $jetzt['wind'] : null,
            'art'          => isset($jetzt['art']) ? $jetzt['art'] : null,
            // Die Klartexte kommen aus der Anlage. Fehlt dort einer, steht die
            // Zahl da und keine erfundene Beschreibung.
            'texte'        => isset($struktur['wettertexte']) && is_array($struktur['wettertexte'])
                              ? $struktur['wettertexte'] : array(),
        );
    }
    return null;
}

/** Struktur und Werte fuer EINE Seite - genau das, was die Anzeige braucht. */
function db_seite_daten($schluessel)
{
    $seite = db_seite($schluessel);
    if ($seite === null) { return null; }
    $cfg = db_config();
    $abbild = db_abbild();
    $werte = isset($abbild['werte']) && is_array($abbild['werte']) ? $abbild['werte'] : array();
    $verlauf = !empty($cfg['verlauf']) ? db_verlauf() : array();
    $kacheln = array();
    $mit_abfahrt = false;
    foreach (db_kacheln_sichtbar($seite) as $k) {
        $uuid = (string) (isset($k['uuid']) ? $k['uuid'] : '');
        // Alle Schluessel mit isset() lesen. Der Zweig 'fehlt' tat das bis
        // 0.9.5 nicht; bei einer handgepflegten seiten.json ohne 'titel' gab
        // PHP 8 eine Warnung aus - und die steht dann VOR dem JSON, worauf
        // das Tablet "keine lesbare Antwort" meldet.
        $titel = (string) (isset($k['titel']) ? $k['titel'] : '');
        $groesse = (string) (isset($k['groesse']) ? $k['groesse'] : '1x1');
        // S8: das Symbol aus LoxoneIcons, nur wenn die Datei da ist.
        $db_sym = db_symbol_kachel($k);

        // 0.9.49: Abfahrt - haengt an keinem Baustein, die Werte stehen einmal je Seite unter 'abfahrt'.
        if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'abfahrt') {
            $mit_abfahrt = true;
            $kacheln[] = array(
                'uuid' => '', 'titel' => $titel !== '' ? $titel : db_t('TAFEL.ABFAHRT_TITEL'),
                'kachel' => 'abfahrt', 'groesse' => $groesse,
                'werte' => array(), 'befehle' => array(),
                'nurlesen' => 0, 'gesichert' => 0, 'warnung' => 0,
                'symbol' => $db_sym,
            );
            continue;
        }

        // 0.9.50: Textbefehl - haengt an keinem Baustein. Die Tafel sieht Name und Echo, nie das Token von Alexa NG.
        if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'textbefehl') {
            $kacheln[] = array(
                'uuid' => '', 'titel' => $titel !== '' ? $titel : db_t('TAFEL.TB_TITEL'),
                'kachel' => 'textbefehl', 'groesse' => $groesse,
                'textbefehl' => (isset($k['textbefehl']) && is_string($k['textbefehl'])) ? $k['textbefehl'] : '',
                'geraet' => (isset($k['geraet']) && is_string($k['geraet'])) ? $k['geraet'] : '',
                'bereit' => !empty($cfg['alexa_textbefehl_ein']) ? 1 : 0,
                'werte' => array(), 'befehle' => array(),
                'nurlesen' => 0, 'gesichert' => 0, 'warnung' => 0,
                'symbol' => $db_sym,
            );
            continue;
        }

        if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'schaubild') {
            $kacheln[] = array(
                'uuid' => '', 'titel' => $titel !== '' ? $titel : db_t('SBKACHEL.TITEL'),
                'kachel' => 'schaubild', 'groesse' => $groesse,
                'quelle' => isset($k['quelle']) && is_string($k['quelle']) ? $k['quelle'] : '',
                'teil' => isset($k['teil']) ? (int) $k['teil'] : 1,
                'werte' => array(), 'befehle' => array(),
                'nurlesen' => 0, 'gesichert' => 0, 'warnung' => 0,
                'symbol' => $db_sym,
            );
            continue;
        }

        // Szene: mehrere Befehle auf einen Druck. Sie haengt an keinem
        // einzelnen Baustein, deshalb VOR der Bausteinsuche.
        if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'szene') {
            $schritte = db_szene_schritte($k);
            $namen = array();
            foreach ($schritte as $s) {
                $b = db_baustein($s['uuid']);
                $namen[] = ($b !== null ? (string) $b['name'] : $s['uuid']) . ' → ' . $s['befehl'];
            }
            $kacheln[] = array(
                'uuid' => '', 'titel' => $titel !== '' ? $titel : db_t('TAFEL.SZENE_TITEL'),
                'kachel' => 'szene', 'groesse' => $groesse,
                'schritte' => count($schritte), 'beschreibung' => $namen,
                'werte' => array(), 'befehle' => array(),
                'nurlesen' => 0, 'gesichert' => 0, 'warnung' => 0,
                'symbol' => $db_sym,
            );
            continue;
        }

        $b = db_baustein($uuid);
        if ($b === null) {
            // Der Baustein steht nicht mehr in der Struktur. Er wird NICHT
            // stillschweigend ausgelassen - sonst sucht jemand vergeblich.
            $kacheln[] = array('uuid' => $uuid, 'titel' => $titel,
                               'kachel' => 'fehlt', 'groesse' => $groesse,
                               'werte' => array(), 'befehle' => array(),
                               'nurlesen' => 1, 'gesichert' => 0, 'warnung' => 0,
                               'symbol' => $db_sym);
            continue;
        }
        $zeile = db_typzeile((string) $b['loxtyp']);
        $eintrag = array(
            'uuid'     => $uuid,
            'titel'    => ($titel !== '' ? $titel : (string) $b['name']),
            'kachel'   => (string) (isset($k['kachel']) ? $k['kachel'] : $b['kachel']),
            'groesse'  => $groesse,
            'loxtyp'   => (string) $b['loxtyp'],
            'einheit'  => (string) $b['format'],
            'befehle'  => isset($b['befehle']) ? $b['befehle'] : array(),
            'nurlesen' => (int) (isset($b['nurlesen']) ? $b['nurlesen'] : 0),
            'gesichert' => (int) (isset($b['gesichert']) ? $b['gesichert'] : 0),
            /* 'gesperrt' sagt der Anzeigeseite, ob sie die Knoepfe abschalten
             * soll. Das Schloss bleibt bei einem gesicherten Baustein IMMER
             * stehen - man soll sehen, dass er gesichert ist, auch wenn er
             * gerade bedienbar ist. */
            'gesperrt' => (int) (
                (isset($b['nurlesen']) && $b['nurlesen'])
                || (isset($b['gesichert']) && $b['gesichert']
                    && (empty($cfg['gesichert_schalten']) || !db_visu_da()))),
            // 'warnung' steht in der Kacheltabelle an Alarmanlage und
            // Brandmelder und wurde bis 0.9.5 von nichts gelesen. Die Kachel
            // faerbt damit ihre schaltenden Knoepfe.
            'warnung'  => (int) (isset($zeile['warnung']) ? $zeile['warnung'] : 0),
            /* Der Name des Hauptzustands. Die Anzeige braucht ihn fuer das
             * Ruhebild: dort steht je Kachel EIN Wert, und welcher der
             * gemeinte ist, weiss allein die Kacheltabelle. Ohne ihn muesste
             * die Anzeige raten - und ein geratener Wert auf einem Tablet an
             * der Wand ist schlimmer als gar keiner. */
            'haupt'    => (string) (isset($b['haupt']) ? $b['haupt'] : ''),
            'werte'    => isset($werte[$uuid]) ? $werte[$uuid] : array(),
            'symbol'   => $db_sym,
        );
        // Grenzen des Bausteins, falls der Miniserver sie mitschickt. Ohne
        // sie klemmte die Anzeige jeden Schieberegler auf 0..100 - bei einem
        // Slider mit anderem Bereich wich sie damit vom echten Wert ab.
        foreach (array('min', 'max', 'step') as $g) {
            if (isset($eintrag['werte'][$g]) && is_numeric($eintrag['werte'][$g])) {
                $eintrag[$g] = 0 + $eintrag['werte'][$g];
            }
        }
        // Grenzen der Farbtemperatur. Sie stehen NICHT in den Zustaenden,
        // sondern in den Details des Bausteins: [S] ColorPickerV2, Details
        // TWMin/TWMax, Vorgabe 2700 und 6500. 'pickerType' sagt, ob der
        // Baustein ueberhaupt Farbe kann (Rgb/Lumitech) oder nur Weisston
        // (TunableWhite) - danach richtet sich, welche Regler die Kachel zeigt.
        $det = isset($b['details']) && is_array($b['details']) ? $b['details'] : array();
        /* D11 (0.9.37): beim Slider stehen min/max/step NICHT in den Zustaenden, sondern in den Details
         * (Structure-File V17.0 S. 120). Rueckfall nach den Zustaenden - der ValueSelector liefert sie als States
         * (S. 135, kacheln.json abonniert sie seit 0.9.37). Bis 0.9.36 zeigte die Tafel 0..100/1. */
        foreach (array('min', 'max', 'step') as $g) {
            if (!isset($eintrag[$g]) && isset($det[$g]) && is_numeric($det[$g])) {
                $eintrag[$g] = 0 + $det[$g];
            }
        }
        if ($eintrag['kachel'] === 'farbe') {
            $eintrag['twmin'] = (int) (isset($det['TWMin']) && is_numeric($det['TWMin'])
                                       ? $det['TWMin'] : 2700);
            $eintrag['twmax'] = (int) (isset($det['TWMax']) && is_numeric($det['TWMax'])
                                       ? $det['TWMax'] : 6500);
            $eintrag['pickertyp'] = (string) (isset($det['pickerType']) ? $det['pickerType'] : '');
        }
        if (isset($verlauf[$uuid]) && is_array($verlauf[$uuid])) {
            $eintrag['verlauf'] = array_values($verlauf[$uuid]);
        }
        // Namen der Ausgaenge einer Auswahl. Sie stehen in den Details des
        // Bausteins ([S] Radio, Details outputs und allOff). Ohne sie musste
        // die Kachel die Anzahl der Ausgaenge raten - bis 0.9.5 waren es fest
        // drei, obwohl der Baustein bis zu sechzehn haben kann.
        if ($eintrag['kachel'] === 'auswahl') {
            $eintrag['ausgaenge'] = isset($det['outputs']) && is_array($det['outputs'])
                ? $det['outputs'] : array();
            $eintrag['allesaus'] = (string) (isset($det['allOff']) ? $det['allOff'] : '');
        }
        // Klartexte zu den Wetterlagen - nur fuer die Wetterkachel, und nur
        // einmal. Sie stehen in der Strukturdatei ([S] weatherTypeTexts) und
        // ersparen der Kachel eine nackte Zahl.
        if ($eintrag['kachel'] === 'wetter') {
            $st = db_struktur();
            $eintrag['wettertexte'] = isset($st['wettertexte']) && is_array($st['wettertexte'])
                ? $st['wettertexte'] : array();
        }
        $kacheln[] = $eintrag;
    }
    return array(
        'schluessel' => $schluessel,
        'name'       => (string) (isset($seite['name']) ? $seite['name'] : $schluessel),
        // Nur die Tatsache, dass eine PIN gesetzt ist - nie ihr Wert.
        // b1: auf einem PIN-freien Tablet (REMOTE_ADDR in der Liste) fragt
        // die Anzeigeseite nicht; der Endpunkt verlangt sie dort ebenso nicht.
        'pin'        => (!empty($seite['pin']) && !db_pin_frei($cfg)) ? 1 : 0,
        'spalten'    => (int) (isset($seite['spalten']) ? $seite['spalten'] : 6),
        'kacheln'    => $kacheln,
        'ok'         => (int) (isset($abbild['ok']) ? $abbild['ok'] : 0),
        'weg'        => (string) (isset($abbild['weg']) ? $abbild['weg'] : ''),
        'alter'      => db_alter($abbild),
        // O11: die Frist aus Entscheidung 4 - darueber dunkelt die Tafel ab.
        'frist'      => db_frist($abbild, $cfg),
        'tafel'      => db_tafel_lesen(),
        'wetter'     => db_wetter_fuer_nutzlast($cfg),
        // 0.9.49: nur, wenn die Seite eine sichtbare Kachel Abfahrt traegt.
        'abfahrt'    => $mit_abfahrt ? db_abfahrt_nutzlast($cfg) : null,
    );
}

/** Nur die Werte - das, was der Takt der Anzeigeseite holt. */
function db_seite_werte($schluessel)
{
    $seite = db_seite($schluessel);
    if ($seite === null) { return null; }
    $cfg = db_config();
    $abbild = db_abbild();
    $alle = isset($abbild['werte']) && is_array($abbild['werte']) ? $abbild['werte'] : array();
    $verlauf = !empty($cfg['verlauf']) ? db_verlauf() : array();
    $aus = array();
    $kurven = array();
    // Ueber db_kacheln_sichtbar(), damit die Regel wirklich an EINER Stelle
    // steht. Folgenlos fuer die Nummerierung - diese Nutzlast ist nach UUID
    // geschluesselt -, aber die Werte unsichtbarer Kacheln wanderten sonst
    // bei jedem Takt mit.
    $mit_abfahrt = false;
    foreach (db_kacheln_sichtbar($seite) as $k) {
        if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'abfahrt') { $mit_abfahrt = true; }
        $u = (string) (isset($k['uuid']) ? $k['uuid'] : '');
        if ($u === '') { continue; }
        if (isset($alle[$u])) { $aus[$u] = $alle[$u]; }
        if (isset($verlauf[$u])) { $kurven[$u] = array_values($verlauf[$u]); }
    }
    return array('ok' => (int) (isset($abbild['ok']) ? $abbild['ok'] : 0),
                 'weg' => (string) (isset($abbild['weg']) ? $abbild['weg'] : ''),
                 'alter' => db_alter($abbild), 'frist' => db_frist($abbild, $cfg), 'werte' => $aus,
                 'verlauf' => $kurven, 'tafel' => db_tafel_lesen(),
                 'wetter' => db_wetter_fuer_nutzlast($cfg, false),
                 'abfahrt' => $mit_abfahrt ? db_abfahrt_nutzlast($cfg) : null);
}

/** PIN einer Seite pruefen.
 *
 * Diese Funktion ist die EINZIGE Stelle, an der eine PIN verglichen wird.
 *
 * C6 (Durchgang 29.09.2026): nach DB_PIN_VERSUCHE Fehlversuchen ist die PIN
 * der Seite gesperrt - fuer DB_PIN_SPERRE Sekunden, jede weitere Sperre
 * doppelt so lang (hoechstens DB_PIN_SPERRE_MAX). Waehrend der Sperre wird
 * gar nicht verglichen, auch nicht die richtige PIN (fail closed). Eine
 * richtige PIN setzt Zaehler und Stufe zurueck. Jeder Fehlversuch geht ueber
 * den Endpunkt gebremst ins Protokoll (db_abweisung), die Sperre selbst
 * ungebremst - beides mit Absender, nie mit der PIN.
 * C11: verglichen wird mit password_verify(); eine Klartext-PIN, die sich
 * noch nicht umwandeln liess, weiter mit hash_equals().
 * Rueckgabe array(ok, Grund 'PIN'|'PIN_GESPERRT'|'SEITE_UNBEKANNT', Sekunden). */
function db_pin_pruefen($schluessel, $eingabe)
{
    $s = db_seite($schluessel);
    if ($s === null) { return array(false, 'SEITE_UNBEKANNT', 0); }
    $soll = isset($s['pin']) ? $s['pin'] : '';
    if (is_int($soll)) { $soll = (string) $soll; }
    if (!is_string($soll)) { return array(false, 'PIN', 0); }
    if ($soll === '') { return array(true, '', 0); }
    /* b1 (Verbesserungsbau 30.09.2026): ein freigegebener Absender braucht
     * keine PIN - auch nicht waehrend einer Sperre der Seite; die Sperre trifft
     * damit nur noch die anderen. Entschieden wird ueber REMOTE_ADDR
     * (db_pin_frei), nie ueber eine Kopfzeile. */
    if (db_pin_frei()) { return array(true, '', 0); }
    $eingabe = is_string($eingabe) ? $eingabe : '';
    $p = db_paths();
    $datei = $p['datadir'] . '/pin_sperre.json';
    return db_mit_sperre($p['datadir'] . '/pin_sperre.sperre',
        function () use ($schluessel, $eingabe, $soll, $datei) {
            $st = db_json_lesen($datei);
            $e = isset($st[$schluessel]) && is_array($st[$schluessel]) ? $st[$schluessel] : array();
            $fehl  = isset($e['fehl'])  ? (int) $e['fehl']  : 0;
            $stufe = isset($e['stufe']) ? (int) $e['stufe'] : 0;
            $bis   = isset($e['bis'])   ? (int) $e['bis']   : 0;
            $jetzt = time();
            if ($bis > $jetzt) {
                return array(false, 'PIN_GESPERRT', $bis - $jetzt);
            }
            $ok = db_pin_ist_hash($soll) ? password_verify($eingabe, $soll)
                                          : ($eingabe !== '' && hash_equals($soll, $eingabe));
            if ($ok) {
                if ($fehl || $stufe || $bis) {
                    unset($st[$schluessel]);
                    db_json_schreiben($datei, $st, 0600);
                }
                return array(true, '', 0);
            }
            $fehl++;
            if ($fehl >= DB_PIN_VERSUCHE) {
                $dauer = (int) min(DB_PIN_SPERRE_MAX, DB_PIN_SPERRE * pow(2, min($stufe, 20)));
                $st[$schluessel] = array('fehl' => 0, 'stufe' => $stufe + 1, 'bis' => $jetzt + $dauer);
                db_json_schreiben($datei, $st, 0600);
                db_log(sprintf('PIN der Seite %s nach %d Fehlversuchen fuer %d s gesperrt (Sperre Nr. %d, zuletzt von %s).',
                               $schluessel, DB_PIN_VERSUCHE, $dauer, $stufe + 1, db_absender()));
                return array(false, 'PIN_GESPERRT', $dauer);
            }
            $st[$schluessel] = array('fehl' => $fehl, 'stufe' => $stufe, 'bis' => 0);
            db_json_schreiben($datei, $st, 0600);
            return array(false, 'PIN', 0);
        });
}

/* ---------------- b1: PIN-freie Absender (Verbesserungsbau 30.09.2026) ----
 *
 * Bis 0.9.27 galt die PIN-Sperre je Seite: wer das Token kannte, konnte mit
 * fuenf falschen PINs eine Seite sperren - und damit auch die Tablets an der
 * Wand. Jetzt gibt es eine Liste von Absender-Adressen, die fuer Seiten mit
 * PIN gar keine PIN brauchen. Ab Werk ist sie leer.
 *
 * Entschieden wird allein ueber REMOTE_ADDR, also die Adresse, von der die
 * Verbindung zum LoxBerry kommt. Kopfzeilen wie X-Forwarded-For, Forwarded
 * oder X-Real-IP schreibt der Absender selbst; sie werden nie gelesen. Steht
 * ein Reverse Proxy davor, sieht der LoxBerry nur ihn - dann gilt eine
 * Freigabe seiner Adresse fuer jeden, der ueber ihn kommt (Hilfe und README
 * sagen das). */

/** Eine IP-Adresse in Normalform: IPv4 als a.b.c.d, IPv6 kanonisch; eine
 * IPv4-gemappte IPv6-Adresse (::ffff:a.b.c.d, so meldet ein Webserver auf
 * einem IPv6-Sockel IPv4-Absender) als IPv4. '' = keine Adresse. */
function db_adresse_normal($a)
{
    if (!is_string($a)) { return ''; }
    $a = trim($a);
    if ($a === '' || filter_var($a, FILTER_VALIDATE_IP) === false) { return ''; }
    $bin = @inet_pton($a);
    if (!is_string($bin)) { return ''; }
    if (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
        $bin = substr($bin, 12);
    }
    $n = @inet_ntop($bin);
    return is_string($n) ? $n : '';
}

/** Die Liste aus einer Eingabe (getrennt durch Komma, Semikolon, Leerzeichen
 * oder Zeilenende). Rueckgabe array(normierte Liste | null, ungueltige
 * Eintraege). null heisst abgewiesen: ein Eintrag ist keine IP-Adresse, die
 * Liste ist zu lang, oder die Eingabe ist keine Zeichenkette. */
function db_pin_frei_lesen($roh)
{
    if (!is_string($roh) || strlen($roh) > 2000 || db_steuerzeichen(str_replace(array("\r", "\n", "\t"), ' ', $roh))) {
        return array(null, array());
    }
    $aus = array();
    $falsch = array();
    foreach (preg_split('/[\s,;]+/', trim($roh), -1, PREG_SPLIT_NO_EMPTY) as $e) {
        $n = db_adresse_normal($e);
        if ($n === '') { $falsch[] = $e; continue; }
        if (!in_array($n, $aus, true)) { $aus[] = $n; }
    }
    if ($falsch || count($aus) > DB_PIN_FREI_MAX) { return array(null, $falsch); }
    return array($aus, array());
}

/** Ist der Absender DIESER Anfrage PIN-frei? Nur REMOTE_ADDR. Eine Liste, die
 * sich nicht lesen laesst, gibt niemanden frei (fail closed). */
function db_pin_frei($cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    $roh = isset($cfg['pin_frei']) ? $cfg['pin_frei'] : '';
    if (!is_string($roh) || trim($roh) === '') { return false; }
    list($liste) = db_pin_frei_lesen($roh);
    if (!$liste) { return false; }
    $wer = db_adresse_normal(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
    return $wer !== '' && in_array($wer, $liste, true);
}

/** Schluessel, die eine Sicherung aus 0.9.27 oder frueher nicht kennen kann
 * (Verbesserungsbau 30.09.2026). Fehlen sie, gilt ihre Vorgabe, und die Seite
 * nennt sie; jeder andere fehlende Schluessel bleibt eine Beanstandung. */
function db_sicherung_nachgezogen()
{
    // 0.9.49: haus_abfahrt_ein kennt keine Sicherung bis 0.9.48 - fehlt es, behaelt es seinen geltenden Wert.
    // 0.9.50: ebenso alexa_textbefehl_ein (keine Sicherung bis 0.9.49 kennt es).
    return array('pin_frei', 'tafel_mqtt', 'tafel_mqtt_praefix', 'mqtt_ein', 'befehle_mqtt_ein', 'endpunkt_ein', 'ansage_ein', 'ansage_frist', 'ansage_gong',
                 'haus_abfahrt_ein', 'alexa_textbefehl_ein');
}

/** Felder, die der Endpunkt als Zustandszeile liefert.
 *
 * Je Feld: Einheit, Sprachschluessel, Untergrenze, Obergrenze, analog.
 * Die Grenzen wandern in die Loxone-Vorlage - OK kann nur 0 oder 1 werden,
 * und das soll Loxone auch wissen.
 */
function db_status_felder()
{
    /* Je Feld: Einheit, Sprachschluessel (Bedeutung im Reiter), Untergrenze,
     * Obergrenze, analog, Unit der Vorlage ('' = <v.1> mit Einheit),
     * Kommentar der Vorlage (hoechstens 40 Zeichen).
     * H9 (Durchgang 29.09.2026): alle fuenf analog - Analog="false" gehoert
     * nicht an VirtualInHttpCmd (Regeln/07:358); die Zaehler kamen als 0/1
     * an. Ganzzahlige Zaehler mit Unit '<v>'.
     * H2: ALTER mit Untergrenze -1 (Signed) und weiter Obergrenze - mit
     * MinVal=0 und MaxVal=86400 kamen "kein Abbild" und "ueber 24 h alt" in
     * Loxone als 0 an, also als "frisch" (Regeln/07).
     * ZEIT (0.9.32, Entwurf Welle 13 db, Entscheidung 2): Lebenszeichen, Unix-Sekunden der Antwort;
     * Obergrenze 2147483647 reicht bis 2038 (wie Heimkino, Kodi, APC). Reine Erweiterung der
     * Zustandszeile - die Kennung der Vorlage aendert sich, der Reiter sagt "Vorlage neu importieren",
     * der Kasten nennt den Handweg (ein Befehl von Hand). */
    return array(
        'OK'         => array('',  'DB_FELD.OK',        0,  1,          1, '<v>', 'VORLAGE.K_OK'),
        'BAUSTEINE'  => array('',  'DB_FELD.BAUSTEINE', 0,  65535,      1, '<v>', 'VORLAGE.K_BAUSTEINE'),
        'SEITEN'     => array('',  'DB_FELD.SEITEN',    0,  255,        1, '<v>', 'VORLAGE.K_SEITEN'),
        'KACHELN'    => array('',  'DB_FELD.KACHELN',   0,  65535,      1, '<v>', 'VORLAGE.K_KACHELN'),
        'ALTER'      => array('s', 'DB_FELD.ALTER',     -1, 2147483647, 1, '',    'VORLAGE.K_ALTER'),
        'ZEIT'       => array('',  'DB_FELD.ZEIT',      0,  2147483647, 1, '<v>', 'VORLAGE.K_ZEIT'),
    );
}

/** Suchtext eines Feldes mit Trennzeichen (H7, Regeln/07): '\i;NAME=\i\v' -
 * ohne das Semikolon traefe '\iALTER=' spaeter auch 'SEITENALTER='. */
function db_check($feld)
{
    return '\i;' . $feld . '=\i\v';
}

/** Der Hostname, unter dem der Miniserver den LoxBerry erreicht.
 *
 * Ein Vorschlag, kein Beleg: gethostname() liefert nicht zwingend den Namen,
 * unter dem der Miniserver das Geraet findet. Der Reiter sagt das dazu.
 */
function db_host()
{
    return isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
}

function db_selbsttest_ausgabe()
{
    list($ok, $text) = db_probe('selbsttest');
    return $text;
}

/** $neutral (a1, Verbesserungsbau 30.09.2026): ohne Datum im Kommentar und
 * mit festem Rechnernamen - nur fuer die Kennung (db_vorlage_kennung). Das
 * Datum aendert sich taeglich und der Rechnername mit der Adresszeile des
 * Browsers; beides macht die Vorlage fuer Loxone nicht zu einer anderen. */
function db_vorlage($neutral = false)
{
    $p = db_paths();
    $token = db_token();
    $host = $neutral ? 'loxberry' : db_host();
    $datum = $neutral ? '' : date('d.m.Y');
    $cmds = array();
    foreach (db_status_felder() as $feld => $info) {
        $cmds[] = array(
            'title'   => 'DASHBOARD_' . $feld,
            // Kommentare hoechstens 40 Zeichen (Hinweis der Bauliste,
            // Regeln/07): der Kommentar wird zum Kachelnamen.
            'comment' => db_kuerzen(db_t($info[6]), 40),
            'check'   => db_check($feld),
            'min'     => $info[2],
            'max'     => $info[3],
            'analog'  => $info[4],
            'einheit' => $info[0],
            'unit'    => $info[5],
        );
    }
    return array('VI_DASHBOARD_STATUS.xml', db_xml_virtual_in_http(array(
        'title'   => 'Dashboard-Designer',
        'address' => 'http://' . $host . '/plugins/' . $p['plugin']
                   . '/index.php?token=' . $token . '&aktion=status',
        'polling' => '60',
        'comment' => db_kuerzen(sprintf(db_t('VORLAGE.KOPF'), $datum), 40),
    ), $cmds));
}

/** Die Befehle, mit denen Loxone die Anzeigeseite steuern kann. */
function db_tafel_befehle()
{
    $aus = array();
    foreach (db_seiten() as $s) {
        $k = (string) (isset($s['schluessel']) ? $s['schluessel'] : '');
        if ($k === '') { continue; }
        $aus[] = array('art' => 'seite', 'wert' => $k,
                       'name' => (string) (isset($s['name']) ? $s['name'] : $k));
    }
    return $aus;
}

/** Vorlage der Steuerbefehle (virtueller Ausgang). */
function db_vorlage_out($neutral = false)
{
    $p = db_paths();
    $token = db_token();
    $cfg = db_config();
    $kopf = array(
        'title'   => 'Dashboard-Designer Steuerung',
        // a1: neutral ohne Rechnername und Datum (siehe db_vorlage).
        'address' => 'http://' . ($neutral ? 'loxberry' : db_host()),
        'comment' => db_kuerzen(sprintf(db_t('VORLAGE.KOPF'), $neutral ? '' : date('d.m.Y')), 40),
    );
    /* H5 (Durchgang 29.09.2026): Ist die Tafelsteuerung aus, stehen KEINE
     * Befehle in der Vorlage, und der Kopf sagt es - wie beim Ruhebild
     * weiter unten. Bis 0.9.25 standen alle Befehle darin, und jeder
     * Ausgang bekam 403 GESPERRT, ohne dass Loxone es zeigt (gemessen, B6
     * des MQTT-Pruefers). */
    if (empty($cfg['tafelsteuerung'])) {
        $kopf['comment'] = db_kuerzen(db_t('VORLAGE.OUT_AUS'), 40);
        return array('VQ_DASHBOARD_STEUERUNG.xml', db_xml_virtual_out($kopf, array()));
    }
    /* CmdOn traegt nur den Pfad, die Adresse steht am Ausgang (Hinweis der
     * Bauliste; so fuehrt es die massgebliche Ausfuhr VQ_weissware_*). */
    $basis = '/plugins/' . $p['plugin'] . '/index.php?token=' . $token . '&aktion=tafel';
    $cmds = array();
    foreach (db_tafel_befehle() as $b) {
        $cmds[] = array(
            'title'   => 'DASHBOARD_SEITE_' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '_', $b['wert'])),
            'comment' => db_kuerzen(sprintf(db_t('VORLAGE.K_SEITE'), $b['name']), 40),
            'on'      => $basis . '&seite=' . rawurlencode($b['wert']),
            'off'     => '',
        );
    }
    $cmds[] = array(
        'title'   => 'DASHBOARD_WECKEN',
        'comment' => db_kuerzen(db_t('VORLAGE.K_WECKEN'), 40),
        'on'      => $basis . '&wach=1',
        'off'     => $basis . '&wach=0',
    );
    $cmds[] = array(
        'title'   => 'DASHBOARD_HELLIGKEIT',
        'comment' => db_kuerzen(db_t('VORLAGE.K_HELL'), 40),
        'on'      => $basis . '&hell=<v.0>',
        'off'     => '',
        'analog'  => 1,
        'min'     => 0,
        'max'     => 100,
    );
    /* Das Ruhebild nur anbieten, wenn es auch eingerichtet ist. Ein Befehl in
     * der Vorlage, den der Endpunkt mit 409 abweist, waere ein Versprechen,
     * das die Anlage nicht halten kann - und der Anwender sucht den Fehler
     * dann in Loxone Config. */
    if (!empty($cfg['ruhe_nach'])) {
        $cmds[] = array(
            'title'   => 'DASHBOARD_RUHEBILD',
            'comment' => db_kuerzen(db_t('VORLAGE.K_RUHE'), 40),
            'on'      => $basis . '&ruhe=1',
            'off'     => $basis . '&ruhe=0',
        );
    }
    return array('VQ_DASHBOARD_STEUERUNG.xml', db_xml_virtual_out($kopf, $cmds));
}


/* ---------------- a1: Vorlage neu importieren? (Verbesserungsbau 30.09.2026)
 *
 * Loxone Config liest eine Vorlage einmal ein und weiss danach nichts mehr
 * von ihr. Aendert sich die Vorlage - neue Fassung des Plugins, neues Token,
 * eine Seite mehr, die Tafelsteuerung an -, arbeitet Loxone mit der alten
 * weiter, und nichts sagt es. Deshalb haelt das Plugin beim Herunterladen die
 * KENNUNG der Vorlage fest; der Reiter "Einbindung in Loxone" vergleicht sie
 * mit der Kennung der Vorlage, die es jetzt erzeugen wuerde.
 *
 * Die Kennung ist sha256 ueber die Vorlage OHNE Datum und OHNE den
 * Rechnernamen aus der Adresszeile (db_vorlage(true)). Die Sprache der
 * Oberflaeche gehoert dazu: die Kommentare in Loxone wechseln mit ihr.
 * Gemerkt wird in dashboard.json unter 'vorlagen' (kein Einstellwert, nicht
 * in db_vorgaben und nicht in der Sicherung): die Datei uebersteht ein Update
 * ueber die Zweitschrift, und nach dem Update zeigt der Vergleich, ob die
 * neue Fassung eine andere Vorlage erzeugt. Der Merker sagt, was
 * heruntergeladen wurde - ob es in Loxone importiert wurde, weiss das Plugin
 * nicht. */

/** Die Kennung der Vorlage, die das Plugin JETZT erzeugen wuerde.
 * $art 'vi' (virtuelle Eingaenge) oder 'vq' (virtueller Ausgang). */
function db_vorlage_kennung($art)
{
    list(, $xml) = ($art === 'vq') ? db_vorlage_out(true) : db_vorlage(true);
    return substr(hash('sha256', (string) $xml), 0, 16);
}

/** Den Merker nach dem Herunterladen setzen. Eine beschaedigte
 * dashboard.json wird nicht angefasst (C12) - der Download kommt trotzdem. */
function db_vorlage_merken($art, $kennung)
{
    $p = db_paths();
    $roh = db_json_lesen_streng($p['config'], $lage);
    if ($lage !== 'ok' && $lage !== 'fehlt') { return false; }
    $cfg = array_merge(db_vorgaben(), is_array($roh) ? $roh : array());
    $m = (isset($cfg['vorlagen']) && is_array($cfg['vorlagen'])) ? $cfg['vorlagen'] : array();
    $m[$art] = array('kennung' => (string) $kennung, 'zeit' => time());
    $cfg['vorlagen'] = $m;
    return db_config_speichern($cfg);
}

/** array(Lage, Zeitpunkt des Merkers): 'aktuell', 'veraltet' oder
 * 'unbekannt' (noch nie ueber diese Seite heruntergeladen, oder vor 0.9.28). */
function db_vorlage_lage($art, $cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    $m = (isset($cfg['vorlagen']) && is_array($cfg['vorlagen']) && isset($cfg['vorlagen'][$art])
          && is_array($cfg['vorlagen'][$art])) ? $cfg['vorlagen'][$art] : null;
    if ($m === null || !isset($m['kennung']) || !is_string($m['kennung']) || $m['kennung'] === '') {
        return array('unbekannt', 0);
    }
    $zeit = (isset($m['zeit']) && is_numeric($m['zeit'])) ? (int) $m['zeit'] : 0;
    return array(hash_equals(db_vorlage_kennung($art), $m['kennung']) ? 'aktuell' : 'veraltet', $zeit);
}

/**
 * Die Sicherungsdatei bauen (O3, Durchgang 29.09.2026).
 *
 * Hausstandard (Hausregeln, 9): die Datei traegt die GANZE Einrichtung - bis
 * 0.9.25 nur dashboard.json (34 Schluessel); es fehlten alle Seiten samt
 * Kacheln und PINs und der eigene Zugang, obwohl der Text am Knopf "alle
 * Einstellungen" und "Ihre Zugangsdaten" zusagte (gemessen, Befund 3 des
 * Oberflaechen-Pruefers). Jetzt:
 *   _         lesbarer Kopf (Plugin, Inhalt, Zeitpunkt, Hinweis)
 *   <34 Schluessel der Konfiguration, samt Aktionstoken>
 *   _seiten   seiten.json (Seiten, Kacheln, PIN-Pruefwerte)
 *   _zugang   eigener Zugang: adresse, port, benutzer, passwort, visu_pw
 * Das Formularmerkwort gehoert nicht hinein; Miniserver-Token und Kennung
 * auch nicht - der Dienst holt sie nach dem Zurueckspielen neu.
 * Nur Schluessel aus den Vorgaben: ein fremder Schluessel in dashboard.json
 * liesse sonst die eigene Sicherung scheitern.
 */
function db_sicherung_bauen()
{
    /* 0.9.45: Kopf und Inhalt baut das gemeinsame Sicherungsmodul (sicherung_bauen(), Beschreibung
     * db_sicherung_beschreibung()). Seit 0.9.45 traegt der Kopf _hinweis, _plugin = dashboard, _fassung und _stand
     * (bis 0.9.44 ein Feld "_" mit plugin, inhalt, erstellt, hinweis), und die beiden Teile heissen seiten und zugang
     * (bis 0.9.44 _seiten und _zugang). Wuerde das eigene Zurueckspielen die Datei abweisen, sagt es _warnung. */
    $z = db_zugang();
    $zt = array();
    foreach (array('adresse', 'port', 'benutzer', 'passwort', 'visu_pw') as $k) {
        if (array_key_exists($k, $z)) { $zt[$k] = $z[$k]; }
    }
    return sicherung_bauen(db_sicherung_beschreibung(), db_config(),
                           array('seiten' => array('seiten' => db_seiten()), 'zugang' => $zt));
}

/**
 * 0.9.45: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul (sicherung.php).
 *
 * Kennzeichen 'dashboard': so steht es seit 0.9.25 im Kopf "_" der Sicherung (Feld plugin; gemessen 12.11.2026 an
 * 0.9.25 bis 0.9.44). Seit 0.9.45 steht es als _plugin im Kopf. Eine Sicherung von 0.9.25 bis 0.9.44 erkennt
 * db_sicherung_alt_erkennen() an ihrem Kopf "_" und uebersetzt sie. Eine Sicherung bis 0.9.24 hatte gar keinen Kopf;
 * sie laesst sich von einer fremden Datei nicht sicher unterscheiden und wird seit 0.9.45 abgewiesen (Entscheidung
 * des Hausherrn 12.11.2026; bis 0.9.44 wurde sie angenommen und liess Seiten und Zugang stehen).
 *
 * Inhalt wie bis 0.9.44: alle Schluessel von db_vorgaben() samt Aktionstoken, der Teil seiten (Seiten samt Kacheln
 * und PIN-Pruefwerten, geprueft wie im Designer mit db_seiten_pruefen()) und der Teil zugang (eigener Zugang samt
 * Kennwort und Visualisierungs-Passwort, geprueft wie im Formular). Das Formularmerkwort gehoert nicht hinein,
 * Miniserver-Token und Kennung auch nicht. Beide Teile muessen in der Datei stehen. Was eine Sicherung aus 0.9.27
 * oder frueher nicht kennen kann (db_sicherung_nachgezogen()), behaelt seinen geltenden Wert und wird genannt
 * (bis Modul 1.2.0: seine Vorgabe; Entscheidung des Hausherrn 12.11.2026 "Ja, behalten", einheitlich mit den
 * uebrigen Linien); jeder andere fehlende Schluessel ist eine Beanstandung.
 */
/* ---------------- Statusmeldungen an SignalBot (0.9.52, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23./24.11.2026: dieselben Anlaesse wie die Ansage, eigener Haken je
 * Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Eine Ansage gibt es zu diesen Anlaessen nicht.
 */

/** Die meldbaren Anlaesse: Name => Beschriftung (dieselben wie die Ansage). */
function db_meld_anlaesse()
{
    return array('miniserver_weg' => db_t('DB_MELD.L_MINISERVER_WEG'), 'miniserver_wieder' => db_t('DB_MELD.L_MINISERVER_WIEDER'), 'tafel_weg' => db_t('DB_MELD.L_TAFEL_WEG'), 'tafel_wieder' => db_t('DB_MELD.L_TAFEL_WIEDER'));
}

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function db_meld_haken_vorgabe()
{
    return array('miniserver_weg' => 1, 'miniserver_wieder' => 1, 'tafel_weg' => 1, 'tafel_wieder' => 1);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function db_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    list($b) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, db_meld_anlaesse(), db_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function db_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    list(, $f) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, db_meld_anlaesse(), db_meld_haken_vorgabe());
    return $f;
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function db_meld_k()
{
    return array('plugin' => (string) db_paths()['plugin'], 'ordner' => (string) db_paths()['datadir'], 'home' => (string) db_paths()['home'], 'name' => 'Dashboard', 't' => function ($s) { return db_t($s); });
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function db_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    $b = db_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, db_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        db_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function db_meld_test()
{
    $r = meld_testmeldung(db_meld_k());
    db_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}

/** Der Block im Einstellungsformular (unter den Ansage-Regeln, im selben Formular), mit Lage und Knopf. */
function db_meld_form_html($cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $k = db_meld_k();
    $o = array();
    /* 0.9.52: unsichtbarer Doppel des Speicherknopfs VOR dem Knopf Testmeldung - die Eingabetaste in einem Textfeld
     * loest den ersten Absendeknopf des Formulars aus; sie soll speichern wie bisher, nicht die Testmeldung senden. */
    $o[] = '<button data-role="none" type="submit" name="meld_speichern" value="1" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"></button>';
    $o[] = '<h3>' . $e(meld_t('TITEL', $k)) . '</h3>';
    $o[] = meld_formular_html(db_meld_block($cfg), db_meld_anlaesse(), array(), $k);
    list(, $lage) = meld_pruefzeile(db_meld_block($cfg), db_meld_bean($cfg), $k);
    $o[] = '<div class="sm-hilfe">' . $e(meld_t('F_TEST', $k) . ' ' . $lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">'
         . $e(meld_t('K_TEST', $k)) . '</button></div>';
    return implode("\n", $o) . "\n";
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function db_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = db_paths()['datadir'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d) {
        return array('block' => db_meld_block(), 'm' => db_meld_block()['sperre_min']);
    });
}

/**
 * Die Flanken fuer die Meldung (0.9.52, Entscheidung des Hausherrn 24.11.2026, F2). $was: 'miniserver' oder 'tafel';
 * $stand: Name => 1 (da), 0 (weg) oder -1 (keine Aussage, der Merker bleibt); $grund: Klartext fuer "Miniserver weg".
 * Merker meld_<was>.json im Datenordner: je Name der letzte Stand; ein Name ohne Merker gilt als da, ein fehlender
 * faellt heraus. "Wieder da" nur nach einer gesendeten Stoerung. Faellt eine Stoerung in die Sperre und haelt an, kommt sie
 * nach deren Ende (db_meld_nachholen()); dafuer ruft der Dienst weiter, solange eine wartet. Block oder Haken der Stoerung
 * aus: nichts senden, Merker verwerfen; nach dem Einschalten wartet der Dienst die Frist neu ab.
 * Rueckgabe aus, nichts, die Regel des Moduls oder die Lage der Quittung.
 */
function db_meld_flanke($was, array $stand, $grund = '', $cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    if (!in_array($was, array('miniserver', 'tafel'), true)) { return 'aufruf'; }
    $f = db_paths()['datadir'] . '/meld_' . $was . '.json';
    $vor = json_decode(meld_merker_lesen($f), true);
    $vor = is_array($vor) ? $vor : array();
    $jetzt = time();
    $aktiv = meld_anlass_an(db_meld_block($cfg), $was . '_weg');
    foreach ($aktiv ? array_diff_key($vor, $stand) : $vor as $n => $x) { db_meld_nachholen($was . '_weg|' . $n, 0, $jetzt); }
    if (!$aktiv) { if ($vor) { meld_merker_schreiben($f, ''); } return 'aus'; }
    $neu = array();
    $l = array();
    foreach ($stand as $n => $ok) {
        $n = (string) $n;
        if (($was === 'tafel' && !db_tafel_name_gueltig($n)) || ($was === 'miniserver' && $n !== 'miniserver') || !in_array($ok, array(-1, 0, 1), true)) {
            continue;
        }
        if ($ok === -1) {
            if (array_key_exists($n, $vor)) { $neu[$n] = (int) $vor[$n]; }
            continue;
        }
        $neu[$n] = $ok;
        $flanke = (array_key_exists($n, $vor) ? (int) $vor[$n] : 1) !== $ok;
        $weg = db_meld_nachholen($was . '_weg|' . $n, $ok ? 0 : ($flanke ? 2 : 1), $jetzt);
        if (!$flanke && $weg === '') { continue; }
        if ($was === 'miniserver') {
            $a = $ok ? 'miniserver_wieder' : 'miniserver_weg';
            $t = $ok ? db_t('DB_MELD.MS_WIEDER') : sprintf(db_t('DB_MELD.MS_WEG'), (string) $grund !== '' ? (string) $grund : '-');
        } else {
            $a = $ok ? 'tafel_wieder' : 'tafel_weg';
            $t = sprintf(db_t($ok ? 'DB_MELD.TAFEL_WIEDER' : 'DB_MELD.TAFEL_WEG'), $n);
        }
        $l[] = array('schluessel' => $a . '|' . $n, 'anlass' => $a, 'text' => $t) + ($ok ? array('nur_nach' => $was . '_weg|' . $n) : array()) + ($weg !== '' ? array('weg' => $weg) : array());
    }
    if ($neu !== $vor) { meld_merker_schreiben($f, json_encode((object) $neu)); }
    db_meld_nachholen('', 0, $jetzt);     // auch ohne Tafel: eine wartende Entwarnung geht hinaus
    if (!$l) { return 'nichts'; }
    $r = db_meld_senden($l, $cfg);
    if (!is_array($r)) { return 'aus'; }
    if ($r['regel'] !== '') { return $r['regel']; }
    return (is_array($r['q']) && isset($r['q']['lage'])) ? (string) $r['q']['lage'] : 'gesendet';
}

/** Der Eingang des Dienstes (php -r aus bin/dashboard_dienst.py): {"was", "stand", "grund"} auf der Standardeingabe.
 *  Ausgabe EINE Zeile MELDUNG;ERGEBNIS=<r>, Rueckgabe 0 (2 bei einem unbrauchbaren Auftrag). */
function db_meld_bruecke()
{
    $d = json_decode((string) stream_get_contents(STDIN), true);
    if (!is_array($d) || !isset($d['was'], $d['stand']) || !is_string($d['was']) || !is_array($d['stand'])) {
        echo "MELDUNG;ERGEBNIS=AUFRUF\n";
        return 2;
    }
    $r = db_meld_flanke($d['was'], $d['stand'], (isset($d['grund']) && is_string($d['grund'])) ? meld_kuerzen($d['grund'], 300) : '');
    echo 'MELDUNG;ERGEBNIS=' . preg_replace('/[^A-Za-z_-]/', '', (string) $r) . "\n";
    return $r === 'aufruf' ? 2 : 0;
}

function db_sicherung_beschreibung()
{
    $p = db_paths();
    $schluessel = array(
        'seiten' => sicherung_block(array('seiten')),
        'zugang' => sicherung_block(array('adresse', 'port', 'benutzer', 'passwort', 'visu_pw')),
    );
    foreach (db_sicherung_nachgezogen() as $k) {
        $schluessel[$k] = array('fehlt' => 'behalten');
    }
    $schluessel['meldung'] = meld_sicherung_knoten(db_meld_anlaesse(), db_meld_k());     // 0.9.52: fehlt -> behalten
    $schluessel['schaubild'] = schaubild_sicherung_knoten(array('t' => 'db_t'));
    return array(
        'kennzeichen' => 'dashboard',
        'hinweis' => html_entity_decode(strip_tags(db_t('EINST.SICH_KOPF')), ENT_QUOTES, 'UTF-8'),
        'vorgaben' => db_vorgaben(),
        'schluessel' => $schluessel,
        'teile' => array('seiten' => 'db_sicherung_seiten_lesen', 'zugang' => 'db_sicherung_zugang_lesen'),
        'teile_jetzt' => array('seiten' => function () { return array('seiten' => db_seiten()); }, 'zugang' => 'db_zugang'),
        'pruefen' => function ($k, $w) {
            $g = db_sicherung_wert_pruefen($k, $w);
            /* 0.9.52: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular. */
            if ($g === '' && $k === 'tafel_mqtt_praefix' && is_string($w) && hb_bereich($w) !== '') {
                $g = db_e(sprintf(db_t('HAUSBEREICH.SICH_W'), hb_bereich($w)));
            }
            return $g === '' ? '' : sprintf(db_t('EINST.SICH_WERT'), db_e($k), $g);
        },
        'quer' => 'db_sicherung_quer',
        'uebersetzer' => 'db_sicherung_alt_erkennen',
        'umbenennen' => array('_seiten' => 'seiten', '_zugang' => 'zugang'),     // 0.9.25 bis 0.9.44
        'jetzt' => 'db_config',
        'log' => 'db_log',
        't' => 'db_t',
        'e' => 'db_e',
        'home' => $p['home'],
        'ordner' => $p['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
    );
}

/**
 * 0.9.45: Eine Sicherung dieser Linie von 0.9.25 bis 0.9.44 traegt den Kopf "_" (ein Feld mit plugin = dashboard),
 * den nur der Sichern-Knopf dieser Linie schreibt; daran wird sie erkannt. Der alte Kopf faellt weg; die Teile
 * _seiten und _zugang benennt seit Modul 1.2.0 das Modul um ('umbenennen'). Alles andere: null (die Datei wird abgewiesen).
 */
function db_sicherung_alt_erkennen($d)
{
    if (!is_array($d) || !isset($d['_']) || !is_array($d['_']) || !isset($d['_']['plugin']) || $d['_']['plugin'] !== 'dashboard') {
        return null;
    }
    $aus = array();
    foreach ($d as $k => $w) {
        $k = (string) $k;
        if ($k === '_') { continue; }
        $aus[$k] = $w;
    }
    return $aus;
}

/** Der Teil seiten: dieselbe Pruefung wie im Designer (db_seiten_pruefen()). Rueckgabe fuer das Modul. */
function db_sicherung_seiten_lesen($w)
{
    if (!is_array($w) || !array_key_exists('seiten', $w) || !is_array($w['seiten'])) {
        return array(null, array(db_t('EINST.SICH_SEITEN_FORM')));
    }
    list($seiten, $f, $h) = db_seiten_pruefen($w['seiten'], 'sicherung');
    // Die Hinweise der Seitenpruefung (keine Beanstandungen) nennt das Modul seit 1.2.0 in seiner Meldung.
    return ($seiten === null || $f) ? array(null, $f ? $f : array(db_t('EINST.SICH_SEITEN_FORM'))) : array($seiten, array(), $h);
}

/** Der Teil zugang: dieselben Regeln wie im Formular (db_sicherung_zugang_pruefen()). Rueckgabe fuer das Modul. */
function db_sicherung_zugang_lesen($w)
{
    list($z, $f) = db_sicherung_zugang_pruefen($w);
    return $f ? array(null, $f) : array($z, array());
}

/** Was nur im Zusammenspiel falsch sein kann, wie bis 0.9.44. Rueckgabe fuer das Modul: Liste von array(Name, Text). */
function db_sicherung_quer($neu, $r)
{
    $aus = array();
    $bean = array();
    foreach ($r['beanstandet'] as $x) { $bean[] = $x['name']; }
    // Beide Teile muessen in der Datei stehen (seit 0.9.25).
    foreach (array('seiten', 'zugang') as $t) {
        if (!array_key_exists($t, $r['teile']) && !in_array($t, $bean, true)) {
            $aus[] = array($t, db_t('EINST.SICH_TEIL_FEHLT'));
            break;
        }
    }
    // Nachtabsenkung: beide Zeiten oder keine, und nicht gleich - wie im Formular.
    if (is_string($neu['nacht_von']) && is_string($neu['nacht_bis'])
            && ((($neu['nacht_von'] === '') !== ($neu['nacht_bis'] === ''))
                || ($neu['nacht_von'] !== '' && $neu['nacht_von'] === $neu['nacht_bis']))) {
        $aus[] = array('nacht_von', db_t('EINST.FEHLER_NACHTZEIT'));
    }
    // Die Seite des Ruhebilds muss es nach dem Zurueckspielen geben (aus der Datei oder, ohne Teil, die geltenden).
    $seiten = isset($r['teile']['seiten']) && is_array($r['teile']['seiten']) ? $r['teile']['seiten'] : db_seiten();
    if (is_string($neu['ruhe_seite']) && $neu['ruhe_seite'] !== '') {
        $da = false;
        foreach ($seiten as $s2) {
            if (is_array($s2) && isset($s2['schluessel']) && $s2['schluessel'] === $neu['ruhe_seite']) { $da = true; }
        }
        if (!$da) { $aus[] = array('ruhe_seite', db_t('EINST.FEHLER_RUHE_SEITE')); }
    }
    return $aus;
}

/**
 * Einen Wert der Sicherung pruefen - dieselbe Regel wie im Formular (C5,
 * Bauart E, Durchgang 29.09.2026). Rueckgabe '' oder der Grund.
 *
 * Bis 0.9.25 stand hier $neu[$k] = $w ohne jede Pruefung: ein Token als
 * Liste oeffnete den Endpunkt fuer token=Array, ein leeres Token wurde noch
 * in derselben Anfrage neu gewuerfelt, und takt="abc", farbe=["x"],
 * miniserver="../x" standen danach in dashboard.json (gemessen unter 7.4 und
 * 8.5). Ein Schluessel ohne Regel wird abgewiesen (fail closed).
 */
function db_sicherung_wert_pruefen($k, $w)
{
    $ganz = array(
        'takt' => array(1, 30), 'http_takt' => array(5, 120),
        'wartezeit' => array(DB_WARTEZEIT_MIN, DB_WARTEZEIT_MAX),
        'rotation' => array(0, 3600), 'nacht_helligkeit' => array(0, 100),
        'verlauf_punkte' => array(10, 240), 'ruhe_kacheln' => array(0, DB_RUHE_KACHELN_MAX),
        'ruhe_hell' => array(DB_RUHE_HELL_MIN, DB_RUHE_HELL_MAX),
        'eco_hell' => array(DB_ECO_HELL_MIN, DB_ECO_HELL_MAX),
        'ansage_frist' => array(DB_ANSAGE_FRIST_MIN, DB_ANSAGE_FRIST_MAX),
    );
    /* Seit 0.9.44 (Punkt G1) ist tls kein Haken mehr, sondern 'auto', 0 oder 1 (Zweig unten). */
    $haken = array('http_rueckfall', 'steuerung_ein', 'vollbild', 'wach', 'haptik', 'ansage_ein', 'ansage_gong',
                   'verlauf', 'sse', 'tafelsteuerung', 'gesichert_schalten', 'ruhe_uhr',
                   'ruhe_wetter', 'ambient', 'tafel_mqtt', 'mqtt_ein', 'befehle_mqtt_ein', 'endpunkt_ein',
                   'haus_abfahrt_ein', 'alexa_textbefehl_ein');
    if (isset($ganz[$k])) {
        return (is_int($w) && $w >= $ganz[$k][0] && $w <= $ganz[$k][1]) ? ''
            : sprintf(db_t('EINST.SICH_GRUND_BEREICH'), $ganz[$k][0], $ganz[$k][1]);
    }
    if (in_array($k, $haken, true)) {
        return ($w === 0 || $w === 1) ? '' : db_t('EINST.SICH_GRUND_HAKEN');
    }
    switch ($k) {
        case 'tls':
            /* Seit 0.9.44: dieselbe Regel wie im Formular. Eine Sicherung aus 0.9.43 und frueher traegt 0 oder 1
             * und bleibt gueltig; ein dort gesichertes 0 wird nicht umgedeutet. */
            return db_wert_tls($w);
        case 'aktionstoken':
            if (!is_string($w)) { return db_t('EINST.SICH_GRUND_TOKEN_LISTE'); }
            return ($w === '' || db_token_gueltig($w)) ? '' : db_t('EINST.SICH_GRUND_TOKEN_MUSTER');
        case 'miniserver':
            return (is_string($w) && preg_match('/^[0-9]{1,3}\z/', $w)) ? '' : db_t('EINST.SICH_GRUND_MS');
        case 'farbe':
            return (is_string($w) && in_array($w, array('dunkel', 'hell'), true)) ? '' : db_t('EINST.FEHLER_FARBE');
        case 'nacht_von':
        case 'nacht_bis':
            return (is_string($w) && ($w === '' || preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]\z/', $w)))
                ? '' : db_t('EINST.SICH_GRUND_ZEIT');
        case 'ruhe_nach':
            return (is_int($w) && ($w === 0 || ($w >= DB_RUHE_NACH_MIN && $w <= DB_RUHE_NACH_MAX)))
                ? '' : sprintf(db_t('EINST.FEHLER_RUHE_NACH'), DB_RUHE_NACH_MIN, DB_RUHE_NACH_MAX);
        case 'eco_nach':
            return (is_int($w) && ($w === 0 || ($w >= DB_ECO_NACH_MIN && $w <= DB_ECO_NACH_MAX)))
                ? '' : sprintf(db_t('EINST.FEHLER_ECO_NACH'), DB_ECO_NACH_MIN, DB_ECO_NACH_MAX);
        case 'ruhe_seite':
            return (is_string($w) && ($w === '' || preg_match('/^[a-z0-9-]{1,60}\z/', $w)))
                ? '' : db_t('EINST.SICH_GRUND_SEITE');
        case 'ruhe_bild':
            return (is_string($w) && in_array($w, array('', 'jpg', 'png', 'webp'), true))
                ? '' : db_t('EINST.SICH_GRUND_BILD');
        case 'tafel_mqtt_praefix':
            // Tafel-1: dieselbe Regel wie im Formular.
            return db_tafel_mqtt_praefix_gueltig($w) ? '' : db_t('EINST.SICH_GRUND_TAFEL_MQTT_PRAEFIX');
        case 'pin_frei':
            // b1: dieselbe Regel wie im Formular (db_pin_frei_lesen).
            if (!is_string($w)) { return db_t('EINST.SICH_GRUND_PIN_FREI'); }
            list($pf_liste) = db_pin_frei_lesen($w);
            return $pf_liste !== null ? '' : db_t('EINST.SICH_GRUND_PIN_FREI');
        case 'wetter_lage':
        case 'wetter_temp':
        case 'wetter_zusatz':
            if (!is_string($w)) { return db_t('EINST.SICH_GRUND_WETTER'); }
            if ($w === '') { return ''; }
            if (db_bausteine()) {
                // Dieselbe Regel wie beim Speichern: den Baustein gibt es, und
                // er traegt eine Zahl oder einen Text.
                $b = db_baustein($w);
                $art = ($b !== null && isset($b['kachel'])) ? (string) $b['kachel'] : '';
                return ($art === 'wert' || $art === 'text') ? '' : db_t('EINST.SICH_GRUND_WETTER');
            }
            // Noch keine Struktur (Umzug auf einen zweiten LoxBerry): nur die Form.
            return (strlen($w) <= 100 && !db_steuerzeichen($w)) ? '' : db_t('EINST.SICH_GRUND_WETTER');
    }
    return db_t('EINST.SICH_GRUND_UNBEKANNT');
}

/** Den Zugangsteil der Sicherung pruefen - dieselben Regeln wie im Formular. */
function db_sicherung_zugang_pruefen($z)
{
    if (!is_array($z) || ($z && array_keys($z) === range(0, count($z) - 1))) {
        return array(null, array(db_t('EINST.SICH_ZUGANG_FORM')));
    }
    $f = array();
    $aus = array();
    foreach ($z as $k => $w) {
        switch ((string) $k) {
            case 'adresse':
                if (!is_string($w) || ($w !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9\.\-]{0,80}\z/', $w))) {
                    $f[] = db_t('EINST.FEHLER_ZADRESSE');
                    continue 2;
                }
                break;
            case 'port':
                if (!is_int($w) || $w < 1 || $w > 65535) {
                    $f[] = db_t('EINST.FEHLER_ZPORT');
                    continue 2;
                }
                break;
            case 'benutzer':
                if (!is_string($w) || db_steuerzeichen($w) || strpbrk($w, "\"'") !== false || strlen($w) > 100) {
                    $f[] = db_t('EINST.FEHLER_ZBENUTZER');
                    continue 2;
                }
                break;
            case 'passwort':
            case 'visu_pw':
                if (!is_string($w) || strlen($w) > 256 || strpos($w, "\0") !== false) {
                    $f[] = sprintf(db_t('EINST.SICH_ZUGANG_WERT'), db_e((string) $k));
                    continue 2;
                }
                break;
            default:
                $f[] = sprintf(db_t('EINST.SICH_FREMD'), db_e((string) $k));
                continue 2;
        }
        $aus[$k] = $w;
    }
    return array($f ? null : $aus, $f);
}

/**
 * 0.9.45: Lesen und Pruefen macht das gemeinsame Sicherungsmodul (sicherung_lesen(), Beschreibung
 * db_sicherung_beschreibung()); bis 0.9.44 stand hier db_sicherung_lesen() mit eigener Schleife. Was sich
 * aendert (Entscheidungen des Hausherrn 12.11.2026): ein unbekannter Schluessel wird verworfen und mit Namen
 * gemeldet, statt die ganze Datei abzuweisen; ein leerer Wert ueberschreibt keinen bestehenden (bis 0.9.44 nur
 * beim Token); eine Datei ohne Kopf (bis 0.9.24) wird abgewiesen. Wie bisher: jeder Wert geht durch
 * db_sicherung_wert_pruefen(), Seiten und Kacheln durch db_seiten_pruefen(), der Zugang durch
 * db_sicherung_zugang_pruefen(); eine halb gueltige Datei aendert nichts, alle Beanstandungen werden gesammelt.
 */

/* ---------------- X-3: bestuende die eigene Sicherung? (Verbesserungsbau 30.09.2026)
 *
 * Ein Wert kann in dashboard.json, seiten.json oder zugang.json stehen, den das
 * Zurueckspielen abweist: von Hand eingetragen, aus einer aelteren Fassung
 * uebernommen, oder ein Baustein der Wetterzeile, den es in Loxone nicht mehr
 * gibt. Seit 0.9.45 prueft das gemeinsame Modul die eigene Sicherung mit
 * derselben Pruefung wie beim Zurueckspielen und schreibt _warnung in ihren Kopf. */

/** Die Sicherungsdatei, wie "Einstellungen sichern" sie liefert - mit der
 * Warnung im Kopf, falls das Zurueckspielen sie abwiese. false nur, wenn
 * sich nichts kodieren laesst. */
function db_sicherung_mit_warnung()
{
    $js = sicherung_json(db_sicherung_bauen());
    return $js === '' ? false : $js;
}

/** Fuer den Knopf: die Beanstandungen gegen die Sicherung des JETZIGEN
 * Stands, als Text ohne HTML und ohne Werte. null = nicht zu pruefen (eine
 * Datei ist beschaedigt - dann liefert der Knopf ohnehin nichts und die Seite
 * sagt es oben). */
function db_sicherung_altwerte()
{
    $p = db_paths();
    foreach (array('config', 'seiten', 'geheim') as $d) {
        db_json_lesen_streng($p[$d], $lage);
        if ($lage === 'kaputt' || $lage === 'unlesbar') { return null; }
    }
    $daten = db_sicherung_bauen();
    unset($daten['_warnung']);
    $js = json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($js)) { return array(db_t('EINST.SICH_SCHREIBFEHLER')); }
    $r = sicherung_lesen(db_sicherung_beschreibung(), $js, db_config());
    $aus = array();
    foreach ($r['ok'] ? array() : $r['beanstandet'] as $x) {
        $t = trim(html_entity_decode(strip_tags($x['text'] !== '' ? $x['text'] : $x['name']), ENT_QUOTES, 'UTF-8'));
        if ($t !== '') { $aus[] = $t; }
    }
    return $aus;
}

/** Die gepruefte Sicherung einspielen: Konfiguration, Seiten, Zugang. Geht
 * ein Schreibschritt schief, werden die schon geschriebenen Dateien auf den
 * Stand davor zurueckgesetzt - eine halb eingespielte Sicherung gibt es
 * nicht. Rueckgabe true/false. */
function db_sicherung_einspielen($neu, $teile)
{
    $p = db_paths();
    $vorher = array();
    foreach (array('config', 'seiten', 'geheim') as $z) {
        clearstatcache(true, $p[$z]);
        $vorher[$z] = is_file($p[$z]) ? @file_get_contents($p[$z]) : null;
    }
    $getan = array();
    /* a1: der Merker der heruntergeladenen Vorlagen beschreibt, was Loxone
     * kennt - nicht die Sicherung. Er bleibt stehen; bringt die Sicherung ein
     * anderes Token mit, zeigt der Reiter danach "neu importieren". */
    $db_alt = db_json_lesen_streng($p['config'], $db_alt_lage);
    if ($db_alt_lage === 'ok' && isset($db_alt['vorlagen']) && is_array($db_alt['vorlagen'])) {
        $neu['vorlagen'] = $db_alt['vorlagen'];
    }
    $ok = db_config_speichern($neu, true);
    if ($ok) { $getan[] = 'config'; }
    if ($ok && is_array($teile) && isset($teile['seiten'])) {
        $ok = db_seiten_speichern($teile['seiten'], true);
        if ($ok) { $getan[] = 'seiten'; }
    }
    if ($ok && is_array($teile) && isset($teile['zugang'])) {
        $zneu = $teile['zugang'];
        $ok = db_zugang_aendern(function ($alt) use ($zneu) {
            foreach (array('adresse', 'port', 'benutzer', 'passwort', 'visu_pw') as $k) {
                unset($alt[$k]);
            }
            foreach ($zneu as $k => $w) { $alt[$k] = $w; }
            return $alt;
        }, true);
        if ($ok) { $getan[] = 'geheim'; }
    }
    if ($ok) { return true; }
    foreach ($getan as $z) {
        if ($vorher[$z] === null) {
            @unlink($p[$z]);
        } elseif (is_string($vorher[$z])) {
            db_datei_schreiben($p[$z], $vorher[$z], 0600);
        }
    }
    return false;
}


/* ==================================================================
 * SYMBOLE AUS LOXONEICONS (0.9.26, Bauliste S8)
 * ==================================================================
 *
 * Ist das eigene Plugin LoxoneIcons installiert, zeigen Designer und Tafel
 * dessen SVG-Symbole - NUR LESEND, hier wird dort nichts angelegt.
 *
 * Wo sie liegen, steht im Quelltext von LoxoneIcons 2.0.11:
 * bin/download_icons.sh legt sie unter
 *   <LoxBerry>/data/plugins/<ordner von LoxoneIcons>/loxone_icons/svg/filled/
 * ab (daneben svg/outlined, dem sieben Symbole fehlen). Den Ordnernamen nennt
 * LoxBerry in data/system/plugindatabase.json (Eintrag name=loxoneicons);
 * bei einem gleichnamigen zweiten Plugin haengt LoxBerry 01, 02 ... an
 * (Regeln/06), geraten wird er deshalb nicht.
 *
 * In seiten.json steht je Kachel nur der Dateiname ('symbol'), gepruft mit
 * db_symbol_name_gueltig() - im Designer UND beim Zurueckspielen (Weg ueber
 * db_seiten_pruefen). Ausgeliefert wird ueber den Endpunkt (aktion=symbol)
 * hinter dem Token, mit einer CSP, die Skripte im SVG verbietet; die Tafel
 * bindet es als <img> ein, nie inline.
 * ================================================================== */

/** Ein Dateiname fuer ein Symbol: Muster mit \z (Regeln/05). */
function db_symbol_name_gueltig($n)
{
    return is_string($n) && preg_match('/^[A-Za-z0-9_.\-]{1,100}\.svg\z/', $n) === 1;
}

/** Der Symbolordner: array(realer Pfad|'', Lage). Lage 'ok', 'kein_plugin'
 * (LoxoneIcons nicht installiert) oder 'keine_symbole' (installiert, aber
 * noch keine Symbole geladen). Ergebnis gilt fuer den Aufruf. */
function db_symbol_ordner()
{
    static $erg = null;
    if ($erg !== null) { return $erg; }
    $home = db_paths()['home'];
    if ($home === '') { return $erg = array('', 'kein_plugin'); }
    $ordner = '';
    $pdb = db_json_lesen($home . '/data/system/plugindatabase.json');
    $liste = (isset($pdb['plugins']) && is_array($pdb['plugins'])) ? $pdb['plugins'] : array();
    foreach ($liste as $e) {
        if (is_array($e) && isset($e['name'], $e['folder']) && $e['name'] === 'loxoneicons'
                && is_string($e['folder']) && preg_match('/^[a-z0-9_-]{1,64}\z/', $e['folder'])) {
            $ordner = $e['folder'];
            break;
        }
    }
    /* Ohne Eintrag der vorgesehene Ordnername - aber nur mit Beleg, dass dort
     * wirklich LoxoneIcons liegt: sein Ladeskript (Regeln/06, Rueckfall auf
     * einen Ordnernamen nur, wenn dort das eigene Merkmal liegt). */
    if ($ordner === '') { $ordner = 'loxoneicons'; }
    if (!is_file($home . '/bin/plugins/' . $ordner . '/download_icons.sh')) {
        return $erg = array('', 'kein_plugin');
    }
    $real = @realpath($home . '/data/plugins/' . $ordner . '/loxone_icons/svg/filled');
    if ($real === false || !is_dir($real)) { return $erg = array('', 'keine_symbole'); }
    return $erg = array($real, 'ok');
}

/** Der Pfad einer Symboldatei oder null. Erst das Muster, dann realpath: es
 * muss eine regulaere Datei GENAU in diesem Ordner sein - kein ../, kein
 * Verweis hinaus. */
function db_symbol_pfad($n)
{
    if (!db_symbol_name_gueltig($n)) { return null; }
    list($o) = db_symbol_ordner();
    if ($o === '') { return null; }
    $r = @realpath($o . DIRECTORY_SEPARATOR . $n);
    if ($r === false || !is_file($r) || dirname($r) !== $o) { return null; }
    return $r;
}

/** Alle Symbole, nach Namen sortiert. Leer, wenn es keine gibt. */
function db_symbol_liste()
{
    static $aus = null;
    if ($aus !== null) { return $aus; }
    $aus = array();
    list($o) = db_symbol_ordner();
    if ($o === '') { return $aus; }
    $namen = @scandir($o);
    foreach (is_array($namen) ? $namen : array() as $n) {
        if (db_symbol_pfad($n) !== null) { $aus[] = $n; }
    }
    sort($aus, SORT_STRING);
    return $aus;
}

/** Das Symbol einer Kachel fuer die Tafel: nur, wenn die Datei da ist. */
function db_symbol_kachel($k)
{
    $s = (is_array($k) && isset($k['symbol'])) ? $k['symbol'] : '';
    return (is_string($s) && $s !== '' && db_symbol_pfad($s) !== null) ? $s : '';
}

/* ==================================================================
 * SICHERUNGSVERLAUF (0.9.26, Bauliste S1-S4)
 * ==================================================================
 *
 * Das Plugin behaelt die letzten DB_SICHERUNGEN_MAX Sicherungen, die es
 * selbst angelegt hat: beim Knopf "Einstellungen sichern" (Anlass hand) und
 * automatisch vor jedem Zurueckspielen (Anlass vor_zurueckspielen).
 *
 * Ort: config/plugins/<ordner>.sicherungen/ (db_paths()['sicherungen']).
 * Ein Update laesst ihn stehen; eine Neuinstallation ohne Upgrade-Marke legt
 * ihn nach .alt (preinstall.sh, Entscheidung 1), uninstall/uninstall
 * entfernt beide.
 *
 * Ordner 0700, Dateien 0600: jede Sicherung traegt Aktionstoken und
 * Zugangsdaten. Geschrieben wird ueber db_datei_schreiben() - Nebendatei mit
 * Prozessnummer, Rechte vor dem Inhalt, Laengenpruefung, rename.
 *
 * Dateiname JJJJMMTT-hhmmss_<anlass>.json. Faellt eine zweite Sicherung mit
 * demselben Anlass in dieselbe Sekunde, bekommt sie eine Folgenummer
 * (JJJJMMTT-hhmmss_hand-2.json); ueberschrieben wird nie.
 *
 * Ein Name aus dem Formular gilt nur, wenn er dem Muster folgt UND in der
 * Liste steht, die dieser Ordner wirklich fuehrt (db_sicherungen_pfad) -
 * damit fallen '../', absolute Pfade, fremde Dateien und Verweise heraus.
 * ================================================================== */

/** Ein Name des Verlaufs, zerlegt - oder null. \z statt $ (Regeln/05). */
function db_sicherungen_name($name)
{
    if (!is_string($name) || !preg_match(
            '/^([0-9]{8})-([0-9]{6})_(hand|vor_zurueckspielen)(?:-([2-9]|[1-9][0-9]))?\.json\z/', $name, $m)) {
        return null;
    }
    return array('stamp' => $m[1] . $m[2], 'anlass' => $m[3],
                 'nr' => (isset($m[4]) && $m[4] !== '') ? (int) $m[4] : 1);
}

/** Zeitpunkt eines Eintrags zum Anzeigen (aus dem Namen, nicht aus der
 * Aenderungszeit - die aendert ein Kopieren). */
function db_sicherungen_zeit($z)
{
    $s = (string) $z['stamp'];
    return substr($s, 6, 2) . '.' . substr($s, 4, 2) . '.' . substr($s, 0, 4) . ' '
         . substr($s, 8, 2) . ':' . substr($s, 10, 2) . ':' . substr($s, 12, 2)
         . ($z['nr'] > 1 ? ' (' . (int) $z['nr'] . ')' : '');
}

/** Der Anlass zum Anzeigen. */
function db_sicherungen_anlass($z)
{
    return $z['anlass'] === 'hand' ? db_t('EINST.SVL_ANLASS_HAND') : db_t('EINST.SVL_ANLASS_VOR');
}

/** Alle Eintraege, die juengsten zuerst. Nur regulaere Dateien nach dem
 * Muster; Verweise, Unterordner, Nebendateien (.tmp.<pid>), die Sperrdatei
 * und Fremdes zaehlen nicht. Liegt statt des Ordners ein Verweis da, gilt
 * der Verlauf als leer. */
function db_sicherungen_liste()
{
    $o = db_paths()['sicherungen'];
    /* MIT dem realpath-Zwischenspeicher: er lebt ueber die Anfrage hinaus im
     * Prozess (mod_php, php -S). Gemessen unter PHP 7.4 (proben_verlauf.py,
     * Fall V7c): stand an Stelle des Ordners einmal eine Datei, war die
     * Liste danach leer, obwohl die Eintraege wieder dalagen. */
    clearstatcache(true);
    if (is_link($o) || !is_dir($o)) { return array(); }
    $aus = array();
    $namen = @scandir($o);
    foreach (is_array($namen) ? $namen : array() as $n) {
        $z = db_sicherungen_name($n);
        if ($z === null) { continue; }
        $f = $o . '/' . $n;
        if (is_link($f) || !is_file($f)) { continue; }
        $z['name'] = $n;
        $z['groesse'] = (int) @filesize($f);
        $z['rechte'] = (int) @fileperms($f) & 0777;
        $aus[] = $z;
    }
    usort($aus, function ($a, $b) {
        if ($a['stamp'] !== $b['stamp']) { return strcmp($b['stamp'], $a['stamp']); }
        if ($a['nr'] !== $b['nr']) { return $b['nr'] - $a['nr']; }
        return strcmp($b['anlass'], $a['anlass']);
    });
    return $aus;
}

/** Den Ordner anlegen bzw. auf 0700 bringen. Rueckgabe '' oder der Grund
 * (fertiges HTML, Pfade maskiert). */
function db_sicherungen_ordner_bereit()
{
    $o = db_paths()['sicherungen'];
    clearstatcache(true);
    if (is_link($o)) {
        return sprintf(db_t('EINST.SVL_GRUND_VERWEIS'), db_e($o));
    }
    if (!is_dir($o)) {
        // Nicht rekursiv: fehlt schon config/plugins, ist das kein LoxBerry.
        if (file_exists($o) || !@mkdir($o, 0700)) {
            clearstatcache(true);
            if (!is_dir($o)) { return sprintf(db_t('EINST.SVL_GRUND_ORDNER'), db_e($o)); }
        }
    }
    @chmod($o, 0700);
    if (!is_writable($o)) {
        return sprintf(db_t('EINST.SVL_GRUND_ORDNER'), db_e($o));
    }
    return '';
}

/**
 * Eine Sicherung in den Verlauf legen. $js ist der fertige Inhalt - beim
 * Knopf "Einstellungen sichern" derselbe, der heruntergeladen wird; null
 * heisst: jetzt bauen (db_sicherung_bauen). Rueckgabe
 * array(Name|null, Grund (HTML), weggefallene Namen[]).
 *
 * Aus einer beschaedigten Datei wird nichts gesichert - die Sicherung waere
 * eine Sicherung der Vorgaben (dieselbe Regel wie beim Knopf).
 */
function db_sicherungen_ablegen($anlass, $js = null)
{
    if (!in_array($anlass, array('hand', 'vor_zurueckspielen'), true)) {
        return array(null, db_t('EINST.SVL_GRUND_KODIEREN'), array());
    }
    $p = db_paths();
    foreach (array('config', 'seiten', 'geheim') as $d) {
        db_json_lesen_streng($p[$d], $lage);
        if ($lage === 'kaputt' || $lage === 'unlesbar') {
            return array(null, sprintf(db_t('EINST.SVL_GRUND_KAPUTT'), db_e($p[$d]), db_e($p[$d] . '.kaputt')),
                         array());
        }
    }
    if ($js === null) {
        $js = json_encode(db_sicherung_bauen(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if (!is_string($js) || $js === '') {
        return array(null, db_t('EINST.SVL_GRUND_KODIEREN'), array());
    }
    $grund = db_sicherungen_ordner_bereit();
    if ($grund !== '') { return array(null, $grund, array()); }
    $o = $p['sicherungen'];
    return db_mit_sperre($o . '/.sperre', function () use ($o, $anlass, $js) {
        $basis = date('Ymd-His') . '_' . $anlass;
        $name = $basis . '.json';
        $i = 1;
        while (file_exists($o . '/' . $name) || is_link($o . '/' . $name)) {
            $i++;
            if ($i > 99) { return array(null, sprintf(db_t('EINST.SVL_GRUND_SCHREIBEN'), db_e($o . '/' . $name)), array()); }
            $name = $basis . '-' . $i . '.json';
        }
        $f = $o . '/' . $name;
        if (!db_datei_schreiben($f, $js, 0600)) {
            return array(null, sprintf(db_t('EINST.SVL_GRUND_SCHREIBEN'), db_e($f)), array());
        }
        // Wirkung pruefen, nicht den Rueckgabewert: liegt die Datei ganz da?
        clearstatcache(true, $f);
        if (!is_file($f) || (int) @filesize($f) !== strlen($js)) {
            return array(null, sprintf(db_t('EINST.SVL_GRUND_SCHREIBEN'), db_e($f)), array());
        }
        // Kappen: die aeltesten ueber der Grenze fallen weg. Die eben
        // geschriebene nie - auch nicht, wenn die Uhr zurueckgestellt wurde.
        $andere = array();
        foreach (db_sicherungen_liste() as $z) {
            if ($z['name'] !== $name) { $andere[] = $z; }
        }
        $weg = array();
        while (count($andere) + 1 > DB_SICHERUNGEN_MAX) {
            $alt = array_pop($andere);
            if (!@unlink($o . '/' . $alt['name'])) {
                db_log_gebremst('verlauf_kappen', 'Sicherungsverlauf: ' . $alt['name'] . ' liess sich nicht loeschen.');
                break;
            }
            $weg[] = $alt['name'];
        }
        return array($name, '', $weg);
    });
}

/** Einen Namen aus dem Formular aufloesen: Pfad oder null. Gilt nur, was dem
 * Muster folgt UND in der Liste des Ordners steht (S3, Pfadangriffe). */
function db_sicherungen_pfad($name)
{
    if (db_sicherungen_name($name) === null) { return null; }
    foreach (db_sicherungen_liste() as $z) {
        if ($z['name'] === $name) { return db_paths()['sicherungen'] . '/' . $name; }
    }
    return null;
}

/** Einen Eintrag lesen. Rueckgabe array(Inhalt|null, Grund (HTML)). */
function db_sicherungen_lesen($name)
{
    $f = db_sicherungen_pfad($name);
    if ($f === null) {
        return array(null, sprintf(db_t('EINST.SVL_NAME_UNGUELTIG'), db_sicherungen_name_zeigen($name)));
    }
    clearstatcache(true, $f);
    if ((int) @filesize($f) > DB_SICHERUNG_MAX_BYTE) {
        return array(null, db_t('EINST.SICH_ZU_GROSS'));
    }
    $roh = @file_get_contents($f);
    if (!is_string($roh)) {
        return array(null, sprintf(db_t('EINST.SVL_NAME_UNGUELTIG'), db_sicherungen_name_zeigen($name)));
    }
    return array($roh, '');
}

/** Einen Eintrag loeschen. Rueckgabe null (unbekannter Name), true, false. */
function db_sicherungen_loeschen($name)
{
    $f = db_sicherungen_pfad($name);
    if ($f === null) { return null; }
    $o = db_paths()['sicherungen'];
    return db_mit_sperre($o . '/.sperre', function () use ($f) {
        @unlink($f);
        clearstatcache(true, $f);
        return !file_exists($f) && !is_link($f);
    });
}

/** Ein Name aus dem Formular fuer eine Meldung: maskiert und gekuerzt; eine
 * Liste oder ein fehlender Wert wird benannt, nicht umgewandelt. */
function db_sicherungen_name_zeigen($name)
{
    if (!is_string($name)) { return db_e(db_t('EINST.SVL_KEIN_NAME')); }
    return db_e(db_kuerzen(preg_replace('/[\x00-\x1F\x7F]/', '?', $name), 80));
}

/**
 * Eine Sicherung zurueckspielen - S2 und S4. Die hochgeladene Datei und ein
 * Eintrag des Verlaufs gehen durch DIESELBE Strecke:
 *   1. db_sicherung_lesen() prueft jeden Wert (Bauart E). Eine abgewiesene
 *      Datei aendert nichts und legt auch keinen Verlaufseintrag an.
 *   2. Der Ist-Stand wird in den Verlauf gesichert (Anlass
 *      vor_zurueckspielen). Scheitert das, wird NICHT zurueckgespielt.
 *      Ausnahme (Entscheidung 30.09.2026 auf Rueckfrage): ist eine der drei
 *      Einrichtungsdateien beschaedigt, waere der Eintrag eine Sicherung der
 *      Werkseinstellungen. Dann wird OHNE Verlaufseintrag zurueckgespielt -
 *      aber nur, wenn jede beschaedigte Datei als <datei>.kaputt daneben
 *      liegt (db_kaputt_melden legt sie beim strengen Lesen an; eine
 *      vorhandene mit gleichem Inhalt bleibt unberuehrt). Eine unlesbare
 *      Datei hat keine Abschrift und wird deshalb nicht ueberschrieben.
 *      Jeder andere Grund (Ordner nicht beschreibbar) bleibt eine Abweisung.
 *   3. db_sicherung_einspielen() schreibt; geht dabei etwas schief, setzt es
 *      die schon geschriebenen Dateien zurueck.
 * Rueckgabe array(eingespielt, Meldungen[], Fehler[]) - fertiges HTML.
 */
function db_sicherung_zurueckspielen($roh)
{
    /* 0.9.45: Schritt 1 macht das gemeinsame Sicherungsmodul (sicherung_zurueckspielen()); die Schritte 2 und 3
     * stehen wortgleich in seinem Rueckruf 'speichern', danach zieht 'nachziehen' den Dienst nach und sagt, was mit
     * ihm geschah (bis 0.9.44 im Handler, O17). Eine Zweitschrift fuehrt diese Linie bewusst nicht (ein
     * Sicherungsverfahren: preupgrade.sh und postinstall.sh, siehe oben), deshalb kein Rueckruf 'zweitschrift'. */
    $meld = array();
    $fehl = array();
    $b = db_sicherung_beschreibung();
    $b['vorbereiten'] = function ($neu) {
        // Ein leeres Token heisst "keins gesichert"; ist auch das geltende leer, gilt wie bis 0.9.44 db_token_soll().
        if ($neu['aktionstoken'] === '') { $neu['aktionstoken'] = db_token_soll(db_config()); }
        return $neu;
    };
    /* Seit Modul 1.2.0 stehen die Schritte vor dem Schreiben (beschaedigte Einrichtungsdateien, der Eintrag im
     * Verlauf) im Rueckruf 'vorbedingung': scheitert einer, sagt die Meldung nur den Grund - bis dahin stand
     * daneben "Die Einstellungen liessen sich nicht schreiben", obwohl nichts geschrieben werden sollte. */
    $kaputt = array();
    $vorher = null;
    $weg = array();
    $b['vorbedingung'] = function () use (&$kaputt, &$vorher, &$weg) {
        $p = db_paths();
        foreach (array('config', 'seiten', 'geheim') as $d) {
            db_json_lesen_streng($p[$d], $lage);
            if ($lage === 'unlesbar') {
                return array(sprintf(db_t('EINST.SVL_VORHER_FEHL'),
                                     sprintf(db_t('EINST.SVL_GRUND_UNLESBAR'), db_e($p[$d]))));
            }
            if ($lage === 'kaputt') {
                $ab = $p[$d] . '.kaputt';
                clearstatcache(true, $ab);
                if (!is_file($ab)) {
                    return array(sprintf(db_t('EINST.SVL_VORHER_FEHL'),
                                         sprintf(db_t('EINST.SVL_GRUND_KEINE_ABSCHRIFT'), db_e($p[$d]), db_e($ab))));
                }
                $kaputt[] = $ab;
            }
        }
        if (!$kaputt) {
            list($vorher, $grund, $weg) = db_sicherungen_ablegen('vor_zurueckspielen');
            if ($vorher === null) {
                return array(sprintf(db_t('EINST.SVL_VORHER_FEHL'), $grund));
            }
        }
        return array();
    };
    $b['speichern'] = function ($neu, $jetzt, $r) use (&$meld, &$fehl, &$kaputt, &$vorher, &$weg) {
        $teile = $r['teile'];
        if (!db_sicherung_einspielen($neu, $teile)) {
            if ($vorher !== null) { $fehl[] = sprintf(db_t('EINST.SVL_VORHER'), db_e($vorher)); }
            return false;
        }
        if (isset($teile['seiten'])) {
            $meld[] = sprintf(db_t('EINST.SICH_SEITEN_UEBERNOMMEN'), count($teile['seiten']));
        }
        if (isset($teile['zugang'])) {
            $meld[] = db_t('EINST.SICH_ZUGANG_UEBERNOMMEN');
        }
        if ($kaputt) {
            $meld[] = sprintf(db_t('EINST.SVL_VORHER_KAPUTT'), db_e(implode(', ', $kaputt)));
        } else {
            $meld[] = sprintf(db_t('EINST.SVL_VORHER'), db_e($vorher));
        }
        if ($weg) {
            $meld[] = sprintf(db_t('EINST.SVL_GEKUERZT'), db_e(implode(', ', $weg)), DB_SICHERUNGEN_MAX);
        }
        return true;
    };
    $b['nachziehen'] = function () use (&$fehl) {
        list($m, $f) = db_dienst_nachziehen();
        foreach ($f as $x) { $fehl[] = $x; }
        return $m;
    };
    $r = sicherung_zurueckspielen($b, (string) $roh);
    $m = sicherung_meldungen($b, $r);
    if (!$r['ok'] || !$r['gespeichert']) {
        return array(false, array(), array_merge($m['fehler'], $fehl));
    }
    // Zuerst "zurueckgespielt", dann die Teile und der Verlauf, zuletzt der Dienst (aus 'nachziehen').
    $kopf = $m['hinweise'] ? array(array_shift($m['hinweise'])) : array();
    return array(true, array_merge($kopf, $meld, $m['hinweise']), array_merge($m['fehler'], $fehl));
}

/** Den Dienst nachziehen und sagen, was mit ihm geschah (O17). Rueckgabe array(Meldungen[], Fehler[]) - fertiges HTML. */
function db_dienst_nachziehen()
{
    if (db_dienst_pid() > 0 || db_dienst_pids()) {
        list($ok, $aus) = db_dienst('restart');
        return $ok ? array(array(sprintf(db_t('EINST.DIENST_NACHGEZOGEN'), db_e($aus))), array())
                   : array(array(), array(sprintf(db_t('EINST.DIENST_NACHZIEHEN_FEHL'), db_e($aus))));
    }
    return array(array(db_t('EINST.DIENST_NICHT_NACHGEZOGEN')), array());
}


/* ==================================================================
 * WACHPOSTEN GEGEN FREMDE FORMULARE
 * ==================================================================
 *
 * htmlauth/ schuetzt gegen den UNANGEMELDETEN Aufruf. Es schuetzt nicht
 * dagegen, dass der Browser eines angemeldeten Bedieners ein Formular
 * abschickt, das auf einer fremden Seite steht - die Anmeldung schickt er
 * automatisch mit.
 *
 * Gemessen an Schwesterlinien (Skoda Connect 0.9.12, Midea 4.2.12, beide
 * am 27.08.2026): ein einziger fremder POST genuegte, um das Aktionstoken
 * neu zu wuerfeln. Danach beantwortet der Endpunkt jeden Virtuellen Eingang
 * mit 403 - und ein Virtueller Eingang wertet die Antwort NICHT aus. Der
 * Ausfall bleibt still.
 *
 * Der leere Fall wird eigens abgefangen: hash_equals('', '') ist in PHP
 * TRUE. Wer das Feld nicht vor dem Vergleich auf leer prueft, hat einen
 * Posten gebaut, den jeder passiert, der das Feld leer laesst.
 *
 * Das Merkmal wird aus $_POST und $_GET gelesen, nie aus $_REQUEST:
 * $_REQUEST enthaelt je nach variables_order auch Cookies.
 * ================================================================== */

function db_merkwort()
{
    static $wort = null;
    if ($wort !== null) {
        return $wort;
    }
    $pfade = db_paths();
    $verz  = isset($pfade['datadir']) ? $pfade['datadir'] : '';
    if ($verz === '') {
        return '';
    }
    $datei = $verz . '/formmerkwort';
    if (is_readable($datei)) {
        $roh = trim((string) @file_get_contents($datei));
        if (preg_match('/^[0-9a-f]{32,64}$/', $roh)) {
            $wort = $roh;
            return $wort;
        }
    }
    if (function_exists('random_bytes')) {
        $neu = bin2hex(random_bytes(24));
    } else {
        $neu = substr(hash('sha256', uniqid((string) mt_rand(), true) . microtime(true)), 0, 48);
    }
    if (!is_dir($verz)) {
        @mkdir($verz, 0775, true);
    }
    /* Rechte VOR dem Inhalt. Bis 0.9.25 sagte dieser Kommentar das schon -
     * und darunter stand chmod NACH file_put_contents. Jetzt ueber
     * db_datei_schreiben() (C4, Durchgang 29.09.2026). */
    db_datei_schreiben($datei, $neu, 0600);
    $wort = $neu;
    return $wort;
}

function db_formtoken()
{
    $grund = db_merkwort();
    return $grund === '' ? '' : hash_hmac('sha256', 'formular-v1', $grund);
}

/* Das versteckte Feld. Bewusst OHNE den Escape-Helfer des Plugins: der
 * steht bei einigen Linien in index.php und waere von hier aus nicht da.
 * Der Wert ist hexadezimal. */
function db_fmt()
{
    return '<input data-role="none" type="hidden" name="fmt" value="'
         . htmlspecialchars(db_formtoken(), ENT_QUOTES, 'UTF-8') . '">';
}

/** Rueckgabe: '' wenn die Anfrage durchgelassen wird, sonst der Grund. */
function db_wachposten()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        return '';
    }
    $soll = db_formtoken();
    $ist = isset($_POST['fmt']) ? $_POST['fmt']
         : (isset($_GET['fmt']) ? $_GET['fmt'] : null);
    if (!is_string($ist) || $ist === '' || $soll === '') {
        return db_t('WACHE.FEHLT');
    }
    if (!hash_equals($soll, $ist)) {
        return db_t('WACHE.FALSCH');
    }
    return '';
}


/* ==================================================================
 * Ergaenzungen 0.9.25 (Durchgang 29.09.2026)
 * ================================================================== */

/** Traegt $s ein Steuerzeichen? */
function db_steuerzeichen($s)
{
    return preg_match('/[\x00-\x1F\x7F]/', (string) $s) === 1;
}

/** Auf hoechstens $n Zeichen kuerzen - ohne mbstring (nicht garantiert
 * geladen, Regeln/01). Kommentare der Vorlagen: hoechstens 40 Zeichen. */
function db_kuerzen($s, $n)
{
    $s = (string) $s;
    if (preg_match('/^.{0,' . (int) $n . '}\z/us', $s)) { return $s; }
    if (preg_match('/^.{0,' . ((int) $n - 1) . '}/us', $s, $m)) { return $m[0] . "\xE2\x80\xA6"; }
    return substr($s, 0, (int) $n);
}

/** Die Beschriftung einer Kachelart in der Sprache der Oberflaeche (O13).
 * Fehlt der Schluessel, gilt der Text aus kacheln.json. */
function db_kacheltext($art, $rueckfall)
{
    $t = db_t('KACHEL.' . strtoupper((string) $art));
    return $t !== 'KACHEL.' . strtoupper((string) $art) ? $t : (string) $rueckfall;
}

/**
 * Eine Seitenliste pruefen - EINE Regel fuer den Designer, den Reiter
 * Dashboards und das Zurueckspielen (O7 und C5, Durchgang 29.09.2026).
 *
 * Bis 0.9.25 bog der Designer still zurecht: '9x9' wurde 1x1, 'Schalter1'
 * wurde 'chalter' (eine Kachelart, die es nicht gibt), 99 Spalten wurden 12,
 * und ein Anfuehrungszeichen verschwand aus dem Namen - gemeldet wurde
 * "gespeichert" (gemessen, Befund 7 des Oberflaechen-Pruefers). Jetzt wird
 * abgewiesen und gemeldet, mit denselben Saetzen wie im Reiter Dashboards.
 * Anfuehrungszeichen sind erlaubt: jede Ausgabe maskiert sie, und der
 * Erstentwurf uebernimmt Raum- und Bausteinnamen aus Loxone Config
 * unveraendert - eine Regel, die sie abwiese, wiese die eigene Sicherung ab.
 * Steuerzeichen werden abgewiesen.
 *
 * $quelle: 'designer' - die PIN kommt aus der gespeicherten Seite, nie aus
 * dem Formular; 'sicherung' - die PIN kommt aus der Datei und muss leer, ein
 * Pruefwert oder eine Klartext-PIN aus 4 bis 10 Ziffern sein (sie wird dann
 * umgewandelt). Ohne Struktur (Umzug auf einen zweiten LoxBerry) werden die
 * Schritte einer Szene nur nach ihrer Form geprueft; der Endpunkt und der
 * Dienst pruefen jeden Schritt beim Ausloesen ohnehin noch zweimal.
 * Rueckgabe array(Seiten|null, Beanstandungen[], Hinweise[]).
 */
function db_seiten_pruefen($roh, $quelle, &$orte = null)
{
    $fehler = array();
    $hinweise = array();
    /* X2D (Welle E, 30.09.2026): zu jedem Fehler sein Ort - array(Seite ab 1,
     * Kachel ab 1 oder 0 fuer die Seite selbst, Feld). Der Designer umrandet
     * danach im Entwurf genau diese Stellen. Wer nur zwei Argumente gibt,
     * merkt davon nichts. */
    $orte = array();
    if (!is_array($roh)) {
        return array(null, array(db_t('DESIGN.FEHLER_JSON')), array());
    }
    $arten = array_keys(db_kacheltypen());
    $bausteine = db_bausteine();
    $bekannt = array();
    foreach ($bausteine as $b) {
        if (is_array($b) && isset($b['uuid']) && is_string($b['uuid'])) { $bekannt[$b['uuid']] = 1; }
    }
    $uuid_muster = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{16}\z/';
    $aus = array();
    $schluessel = array();
    $nr = 0;
    $ungeprueft = false;
    $verworfen = array();     // 0.9.50: fremde Kachelschluessel, je Kachel 'Ort: Namen'
    $tb_alexa = null;         // 0.9.50: Lage von Alexa NG, erst bei der ersten Kachel Textbefehl gelesen
    $tb_hinweis = array();    // 0.9.50: je Lage die Orte der Kacheln Textbefehl - je Lage EIN Satz
    foreach ($roh as $s) {
        $nr++;
        if (!is_array($s)) {
            $fehler[] = sprintf(db_t('DESIGN.FEHLER_FORM'), $nr);
            $orte[] = array($nr, 0, 'seite');
            continue;
        }
        $k = isset($s['schluessel']) ? $s['schluessel'] : '';
        if (!is_string($k) || !preg_match('/^[a-z0-9-]{1,60}\z/', $k)) {
            $fehler[] = sprintf(db_t('DESIGN.FEHLER_SCHLUESSEL'), $nr);
            $orte[] = array($nr, 0, 'schluessel');
            continue;
        }
        if (isset($schluessel[$k])) {
            $fehler[] = sprintf(db_t('DESIGN.FEHLER_DOPPELT'), db_e($k));
            $orte[] = array($nr, 0, 'schluessel');
            continue;
        }
        $schluessel[$k] = 1;
        $name = array_key_exists('name', $s) ? $s['name'] : $k;
        $name = is_string($name) ? trim($name) : '';
        if ($name === '') {
            $fehler[] = sprintf(db_t('BOARD.FEHLER_NAME'), $nr);
            $orte[] = array($nr, 0, 'name');
            continue;
        }
        if (db_steuerzeichen($name)) {
            $fehler[] = sprintf(db_t('DESIGN.FEHLER_ZEICHEN'), db_e($k));
            $orte[] = array($nr, 0, 'name');
            continue;
        }
        $sp = array_key_exists('spalten', $s) ? $s['spalten'] : 6;
        if (is_string($sp) && preg_match('/^[0-9]{1,2}\z/', $sp)) { $sp = (int) $sp; }
        if (!is_int($sp) || $sp < 2 || $sp > 12) {
            $fehler[] = sprintf(db_t('BOARD.FEHLER_SPALTEN'), db_e($name));
            $orte[] = array($nr, 0, 'spalten');
            continue;
        }
        /* 0.9.50 (Auftrag B, Entscheidung des Hausherrn 21.11.2026: "fuer alle einheitlich melden"): ein Schluessel der
         * Seite selbst, den diese Fassung nicht kennt (db_seite_schluessel()), wird verworfen und in DERSELBEN Meldung
         * genannt wie ein fremder Kachelschluessel. Bis hier fiel er still weg - die Seite wird unten aus den bekannten
         * Feldern neu gebaut (gemessen: Pruefung-Dashboard-0.9.50/probe_rest.txt). */
        $sfremd = array();
        foreach (array_keys($s) as $schl) {
            if (!in_array((string) $schl, db_seite_schluessel(), true)) { $sfremd[] = db_kachel_schluessel_name($schl); }
        }
        if ($sfremd) { $verworfen[] = sprintf(db_t('DESIGN.SEITE_ORT'), db_e($name)) . ': ' . db_e(implode(', ', $sfremd)); }
        if ($quelle === 'designer') {
            $alt = db_seite($k);
            $pin = ($alt !== null && isset($alt['pin'])) ? $alt['pin'] : '';
            if (is_int($pin)) { $pin = (string) $pin; }
            if (!is_string($pin)) { $pin = ''; }
        } else {
            $pin = array_key_exists('pin', $s) ? $s['pin'] : '';
            if (is_int($pin)) { $pin = (string) $pin; }
            if (!is_string($pin)
                    || ($pin !== '' && !db_pin_ist_hash($pin) && !preg_match('/^[0-9]{4,10}\z/', $pin))) {
                $fehler[] = sprintf(db_t('BOARD.FEHLER_PIN'), db_e($name));
                $orte[] = array($nr, 0, 'pin');
                continue;
            }
            if ($pin !== '' && !db_pin_ist_hash($pin)) {
                $h = db_pin_hash($pin);
                if ($h === false) {
                    $fehler[] = sprintf(db_t('BOARD.FEHLER_PIN'), db_e($name));
                    $orte[] = array($nr, 0, 'pin');
                    continue;
                }
                $pin = $h;
            }
        }
        $kroh = array_key_exists('kacheln', $s) ? $s['kacheln'] : array();
        if (!is_array($kroh)) {
            $fehler[] = sprintf(db_t('DESIGN.FEHLER_FORM'), $nr);
            $orte[] = array($nr, 0, 'kacheln');
            continue;
        }
        $kacheln = array();
        $kn = 0;
        foreach ($kroh as $kk) {
            $kn++;
            $wo = sprintf(db_t('DESIGN.KACHEL_ORT'), db_e($name), $kn);
            if (!is_array($kk)) {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_KACHEL_FORM'), $wo);
                $orte[] = array($nr, $kn, 'form');
                continue;
            }
            $u   = array_key_exists('uuid', $kk) ? $kk['uuid'] : '';
            $t   = array_key_exists('titel', $kk) ? $kk['titel'] : '';
            $art = array_key_exists('kachel', $kk) ? $kk['kachel'] : '';
            $g   = array_key_exists('groesse', $kk) ? $kk['groesse'] : '1x1';
            $sb  = array_key_exists('sichtbar', $kk) ? $kk['sichtbar'] : 0;
            if (!is_string($u) || strlen($u) > 100 || db_steuerzeichen($u)
                    || !is_string($t) || !is_string($art) || !is_string($g)) {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_KACHEL_FORM'), $wo);
                $orte[] = array($nr, $kn, 'form');
                continue;
            }
            $t = trim($t);
            if (db_steuerzeichen($t)) {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_TITEL'), $wo);
                $orte[] = array($nr, $kn, 'titel');
                continue;
            }
            if (!in_array($art, $arten, true)) {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_ART'), $wo, db_e($art));
                $orte[] = array($nr, $kn, 'kachel');
                continue;
            }
            if (!preg_match('/^[1-6]x[1-3]\z/', $g)) {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_GROESSE'), $wo, db_e($g));
                $orte[] = array($nr, $kn, 'groesse');
                continue;
            }
            if ($sb === true || $sb === 1 || $sb === '1') {
                $sb = 1;
            } elseif ($sb === false || $sb === 0 || $sb === '0' || $sb === null) {
                $sb = 0;
            } else {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_KACHEL_FORM'), $wo);
                $orte[] = array($nr, $kn, 'sichtbar');
                continue;
            }
            /* 0.9.50 (Entscheidung des Hausherrn 21.11.2026): ein Schluessel, den diese Fassung fuer die Kachelart
             * nicht kennt (db_kachel_schluessel()), wird verworfen und mit Seite, Kachel und Namen genannt - fuer
             * jede Kachelart gleich. Die Kachel und der Rest werden gespeichert, damit eine aeltere seiten.json und
             * die Sicherung einer Vorfassung speicherbar bleiben. Bis 0.9.49 fiel er still weg (die Kachel wird
             * unten aus den bekannten Feldern neu gebaut); nur die Kachel Abfahrt wies ihn ab und speicherte
             * nichts. Ein ungueltiger Wert eines bekannten Schluessels wird weiter abgewiesen. Genannt wird in EINER
             * Zeile je Pruefung (am Ende), nie ein Wert. */
            $kbekannt = db_kachel_schluessel($art);
            $fremd = array();
            foreach (array_keys($kk) as $schl) {
                if (!in_array((string) $schl, $kbekannt, true)) { $fremd[] = db_kachel_schluessel_name($schl); }
            }
            if ($fremd) { $verworfen[] = $wo . ': ' . db_e(implode(', ', $fremd)); }
            /* 0.9.49: die Kachel Abfahrt haengt an keinem Baustein und traegt keine UUID; eine UUID wird
             * abgewiesen und genannt, nichts gespeichert. Seit 0.9.50 nur noch sie - fremde Schluessel verwerfen
             * die Zeilen oben wie bei jeder Kachelart. */
            if ($art === 'abfahrt') {
                $falsch = array();
                if ($u !== '') { $falsch[] = 'uuid'; }
                if ($falsch) {
                    $fehler[] = sprintf(db_t('DESIGN.FEHLER_ABFAHRT'), $wo, db_e(implode(', ', $falsch)));
                    $orte[] = array($nr, $kn, 'kachel');
                    continue;
                }
            }
            if ($art !== 'szene' && $u !== '' && $bausteine && !isset($bekannt[$u])) {
                // Der Baustein steht nicht mehr in der Struktur. Die Kachel
                // bleibt erhalten und wird auf dem Tablet als fehlend gezeigt.
                $hinweise[] = sprintf(db_t('DESIGN.UNBEKANNT'), db_e($u));
            }
            /* S8 (0.9.26): das Symbol - nur der Dateiname, dieselbe Regel im
             * Designer und beim Zurueckspielen. Fehlt der Schluessel (Seiten
             * aus 0.9.25 und frueher), gilt "kein Symbol". Dass die Datei da
             * ist, verlangt die Pruefung nicht: auf einem zweiten LoxBerry
             * kommt LoxoneIcons oft erst nach dem Zurueckspielen. */
            $sy = array_key_exists('symbol', $kk) ? $kk['symbol'] : '';
            if ($sy === null) { $sy = ''; }
            if (!is_string($sy) || ($sy !== '' && !db_symbol_name_gueltig($sy))) {
                $fehler[] = sprintf(db_t('DESIGN.FEHLER_SYMBOL'), $wo);
                $orte[] = array($nr, $kn, 'symbol');
                continue;
            }
            if ($sy !== '' && db_symbol_ordner()[1] === 'ok' && db_symbol_pfad($sy) === null) {
                $hinweise[] = sprintf(db_t('DESIGN.SYMBOL_FEHLT'), $wo, db_e($sy));
            }
            /* 0.9.50: die Kachel Textbefehl haengt an keinem Baustein (uuid ''). Sie traegt den Namen eines Eintrags der
             * Freigabeliste von Alexa NG (textbefehl) und wahlfrei einen Echo (geraet; leer = Standardgeraet von Alexa
             * NG). Ist Alexa NG da und nimmt Textbefehle an, muss der Name freigegeben sein und ein Echo in der
             * Geraeteliste stehen - sonst abgewiesen, Feld markiert, nichts gespeichert. Fehlt Alexa NG, ist sie
             * unlesbar, nimmt sie keine Textbefehle an, fehlt ihr Aktionstoken oder ist der Haken hier aus: gespeichert,
             * und je Lage EIN Satz nennt alle betroffenen Orte. Steht nach allen anderen Pruefungen der Kachel, und die
             * Hinweise kommen erst, wenn die Kachel ganz angenommen ist. */
            $tb_name = '';
            $tb_geraet = '';
            if ($art === 'textbefehl') {
                if ($u !== '') {
                    $fehler[] = sprintf(db_t('DESIGN.FEHLER_TB_UUID'), $wo);
                    $orte[] = array($nr, $kn, 'kachel');
                    continue;
                }
                $tb_name = array_key_exists('textbefehl', $kk) ? $kk['textbefehl'] : '';
                if (!db_tb_name_gueltig($tb_name)) {
                    $fehler[] = sprintf(db_t('DESIGN.FEHLER_TB_NAME'), $wo);
                    $orte[] = array($nr, $kn, 'textbefehl');
                    continue;
                }
                $tb_geraet = array_key_exists('geraet', $kk) ? $kk['geraet'] : '';
                if ($tb_geraet === null) { $tb_geraet = ''; }
                if (!is_string($tb_geraet) || ($tb_geraet !== '' && (!db_tb_name_gueltig($tb_geraet) || $tb_geraet === 'alle'))) {
                    $fehler[] = sprintf(db_t('DESIGN.FEHLER_TB_GERAET'), $wo,
                                        db_e(is_string($tb_geraet) ? db_kachel_schluessel_name($tb_geraet) : '?'));
                    $orte[] = array($nr, $kn, 'geraet');
                    continue;
                }
                if ($tb_alexa === null) { $tb_alexa = db_alexa_lage(); }
                $tb_h = array();
                if ($tb_alexa['lage'] !== 'ok') {
                    $tb_h[] = $tb_alexa['lage'];
                } elseif (!$tb_alexa['ein']) {
                    $tb_h[] = 'alexa_aus';
                } elseif (!isset($tb_alexa['frei'][$tb_name])) {
                    $fehler[] = sprintf(db_t('DESIGN.FEHLER_TB_NICHT_FREI'), $wo, db_e($tb_name));
                    $orte[] = array($nr, $kn, 'textbefehl');
                    continue;
                }
                if ($tb_geraet !== '' && $tb_alexa['lage'] === 'ok') {
                    if ($tb_alexa['geraete'] === null) {
                        $tb_h[] = 'geraete';
                    } elseif (!in_array($tb_geraet, $tb_alexa['geraete'], true)) {
                        $fehler[] = sprintf(db_t('DESIGN.FEHLER_TB_GERAET_UNBEKANNT'), $wo, db_e($tb_geraet));
                        $orte[] = array($nr, $kn, 'geraet');
                        continue;
                    }
                }
                if ($tb_alexa['lage'] === 'ok' && $tb_alexa['token'] === '') { $tb_h[] = 'token'; }
                if (empty(db_config()['alexa_textbefehl_ein'])) { $tb_h[] = 'dashboard'; }
                foreach ($tb_h as $tbx) { $tb_hinweis[$tbx][] = $wo; }
            }
            $sbq = '';
            $sbt = 1;
            if ($art === 'schaubild') {
                $sbq = array_key_exists('quelle', $kk) ? $kk['quelle'] : '';
                $sbt = array_key_exists('teil', $kk) ? $kk['teil'] : 1;
                if (is_string($sbt) && preg_match('/^[0-9]{1,2}\z/', $sbt) === 1) { $sbt = (int) $sbt; }
                foreach (array(array('kachel', $u === '', 'UUID'), array('quelle', db_sb_ordner_gueltig($sbq), 'QUELLE'),
                               array('teil', is_int($sbt) && $sbt >= 1 && $sbt <= DB_SB_TEIL_MAX, 'TEIL')) as $sbx) {
                    if (!$sbx[1]) {
                        $fehler[] = sprintf(db_t('SBKACHEL.F_' . $sbx[2]), $wo, DB_SB_TEIL_MAX);
                        $orte[] = array($nr, $kn, $sbx[0]);
                        continue 2;
                    }
                }
                if (db_sb_dateien($sbq)[0] === '') { $hinweise[] = sprintf(db_t('SBKACHEL.H_FEHLT'), $wo, db_e($sbq)); }
            }
            $neu = array('uuid' => $u, 'titel' => $t, 'kachel' => $art, 'groesse' => $g, 'sichtbar' => $sb);
            if ($sy !== '') { $neu['symbol'] = $sy; }
            if ($art === 'schaubild') { $neu['quelle'] = $sbq; $neu['teil'] = $sbt; }
            if ($art === 'textbefehl') {
                $neu['textbefehl'] = $tb_name;
                if ($tb_geraet !== '') { $neu['geraet'] = $tb_geraet; }
            }
            if ($art === 'szene') {
                $sroh = array_key_exists('schritte', $kk) ? $kk['schritte'] : array();
                if (!is_array($sroh)) {
                    $fehler[] = sprintf(db_t('DESIGN.FEHLER_KACHEL_FORM'), $wo);
                    $orte[] = array($nr, $kn, 'schritte');
                    continue;
                }
                $schritte = array();
                $snr = 0;
                foreach ($sroh as $sch) {
                    $snr++;
                    /* 0.9.50 (Auftrag B): ein fremder Schluessel eines Schritts (db_schritt_schluessel()) wird verworfen
                     * und in derselben Meldung genannt; bis hier fiel er still weg (Beleg probe_rest.txt). */
                    if (is_array($sch)) {
                        $schfremd = array();
                        foreach (array_keys($sch) as $schl) {
                            if (!in_array((string) $schl, db_schritt_schluessel(), true)) { $schfremd[] = db_kachel_schluessel_name($schl); }
                        }
                        if ($schfremd) {
                            $verworfen[] = sprintf(db_t('DESIGN.SCHRITT_ORT'), $wo, $snr) . ': ' . db_e(implode(', ', $schfremd));
                        }
                    }
                    $su = is_array($sch) && isset($sch['uuid']) ? $sch['uuid'] : null;
                    $sbf = is_array($sch) && isset($sch['befehl']) ? $sch['befehl'] : null;
                    if (!is_string($su) || !is_string($sbf)) {
                        $fehler[] = sprintf(db_t('DESIGN.FEHLER_SCHRITT'), db_e($t), db_t('DESIGN.SCHRITT_FORM'));
                        $orte[] = array($nr, $kn, 'schritte');
                        continue;
                    }
                    if ($bausteine) {
                        list($sok, $sgrund) = db_befehl_erlaubt($su, $sbf);
                    } else {
                        $sok = preg_match($uuid_muster, $su) === 1
                            && preg_match('#^[A-Za-z0-9_./+:(),-]{1,120}\z#', $sbf) === 1;
                        $sgrund = db_t('DESIGN.SCHRITT_FORM');
                        $ungeprueft = true;
                    }
                    if (!$sok) {
                        $fehler[] = sprintf(db_t('DESIGN.FEHLER_SCHRITT'), db_e($t), $sgrund);
                        $orte[] = array($nr, $kn, 'schritte');
                        continue;
                    }
                    $schritte[] = array('uuid' => $su, 'befehl' => $sbf);
                }
                $neu['schritte'] = $schritte;
                $neu['uuid'] = '';
            }
            $kacheln[] = $neu;
        }
        $aus[] = array('schluessel' => $k, 'name' => $name, 'spalten' => $sp,
                       'pin' => $pin, 'kacheln' => $kacheln);
    }
    if ($verworfen) {
        // 0.9.50: eine Zeile fuer alle Seiten, Kacheln und Schritte dieser Pruefung - keine Flut bei einer alten Datei.
        $hinweise[] = sprintf(db_t('DESIGN.KACHEL_VERWORFEN'), implode('; ', $verworfen));
    }
    /* 0.9.50: je Lage von Alexa NG EIN Satz fuer alle Kacheln Textbefehl dieser Pruefung. */
    foreach (array('fehlt' => 'TB_H_FEHLT', 'kaputt' => 'TB_H_KAPUTT', 'alexa_aus' => 'TB_H_ALEXA_AUS',
                   'token' => 'TB_H_KEIN_TOKEN', 'geraete' => 'TB_H_GERAETE', 'dashboard' => 'TB_H_DASHBOARD_AUS') as $tbl => $tbt) {
        if (!empty($tb_hinweis[$tbl])) { $hinweise[] = sprintf(db_t('DESIGN.' . $tbt), implode('; ', $tb_hinweis[$tbl])); }
    }
    if ($ungeprueft) {
        $hinweise[] = db_t('DESIGN.SCHRITTE_UNGEPRUEFT');
    }
    return array($fehler ? null : $aus, $fehler, $hinweise);
}

/** 0.9.50: die Schluessel, die eine Kachel dieser Art tragen darf - genau die, aus denen db_seiten_pruefen() sie
 * neu baut. Jeder andere wird verworfen und genannt. */
function db_kachel_schluessel($art)
{
    $b = array('uuid', 'titel', 'kachel', 'groesse', 'sichtbar', 'symbol');
    if ($art === 'szene') { $b[] = 'schritte'; }
    if ($art === 'textbefehl') { $b[] = 'textbefehl'; $b[] = 'geraet'; }     // 0.9.50
    if ($art === 'schaubild') { $b[] = 'quelle'; $b[] = 'teil'; }
    return $b;
}

/** 0.9.50 (Auftrag B): die Schluessel einer Seite - genau die, aus denen db_seiten_pruefen() sie neu baut. */
function db_seite_schluessel()
{
    return array('schluessel', 'name', 'spalten', 'pin', 'kacheln');
}

/** 0.9.50 (Auftrag B): die Schluessel eines Schritts einer Szene - ebenso. */
function db_schritt_schluessel()
{
    return array('uuid', 'befehl');
}

/** 0.9.50: der Name eines fremden Kachelschluessels fuer die Meldung - Steuerzeichen als ?, hoechstens 60 Zeichen,
 * nie ein Wert. Maskiert wird beim Einsetzen (db_e). */
function db_kachel_schluessel_name($s)
{
    $s = (string) preg_replace('/[\x00-\x1F\x7F]/', '?', (string) $s);
    if (preg_match('/^.{61}/su', $s) === 1 && preg_match('/^.{0,60}/su', $s, $m) === 1) { return $m[0] . '...'; }
    return $s;
}

/* ---------------- 0.9.50: Kachel "Textbefehl" (Alexa NG) ----------------
 *
 * Entscheidung des Hausherrn 21.11.2026 ("moeglichst viele Funktionen"): eine Kachel ohne Loxone-Baustein (uuid ''),
 * deren Tippen in Alexa NG einen dort freigegebenen Textbefehl ausloest (aktion=textbefehl, Alexa NG ab 1.0.20: nur mit
 * dem Aktionstoken, nur mit dem Haken "Textbefehle aus Loxone annehmen", nur ein Name aus der Liste "Freigegebene
 * Textbefehle", nie ein Satz). Ab Werk AUS ueber den Haken alexa_textbefehl_ein im Reiter Einstellungen.
 *
 * Gefunden wird Alexa NG nach derselben Bauart, mit der sich die Plugins mit Sprachmodul finden (ansage_nachbar() und
 * ansage_plugin_ordner_aus() in sprachausgabe.php): der Ordner aus data/system/plugindatabase.json (name oder orig_name
 * "alexang"), sonst "alexang"; die Datei config/plugins/<ordner>/alexang.json; gelesen werden nur aktionstoken,
 * textbefehl_ein, textbefehle_frei, aktiv und standardgeraet, die Echos aus data/plugins/<ordner>/geraete.json. Bei
 * jedem Aufruf neu, nie zwischengespeichert. Das Aktionstoken bleibt im Speicher des einen Aufrufs: nie in der Antwort
 * an die Tafel, in einer Nutzlast, in den Daten des Designers, im Protokoll, in seiten.json oder in der Sicherung.
 *
 * Gesendet wird serverseitig wie auf dem Ansageweg des Sprachmoduls: POST an
 * http://127.0.0.1:<Webport>/plugins/<ordner>/index.php, das Token im Rumpf, nie in einer Adresse. Ausgeloest ueber den
 * Befehlsweg der Tafel (index.php aktion=textbefehl&seite=..&kachel=<Nr>: Tafel-Token, Schalten erlaubt, PIN der Seite -
 * wie die Szene). Leitet der LoxBerry-Webserver auf https um, folgt diese Fassung nicht und sagt es (ALEXA_UMLEITUNG).
 */

/** Name eines Textbefehls und Normalname eines Echos: dieselbe Regel wie in Alexa NG ([a-z0-9_], 1 bis 40). */
function db_tb_name_gueltig($n)
{
    return is_string($n) && preg_match('/^[a-z0-9_]{1,40}\z/', $n) === 1;
}

/** Der Ordner von Alexa NG aus dem Inhalt der plugindatabase.json - Bauart ansage_plugin_ordner_aus() (Sprachmodul):
 * name oder orig_name "alexang" (gross/klein egal), Ordner nach Muster; mehrere Treffer: der feste Ordner gewinnt,
 * sonst der erste; kein Treffer oder eine kaputte Datei: "alexang". */
function db_alexa_ordner_aus($json)
{
    $fest = 'alexang';
    $d = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($d)) { return $fest; }
    $liste = (isset($d['plugins']) && is_array($d['plugins'])) ? $d['plugins'] : $d;
    $treffer = array();
    foreach ($liste as $e) {
        if (!is_array($e) || !isset($e['folder']) || !is_string($e['folder'])
                || !preg_match('/^[A-Za-z0-9_\-]{1,64}\z/', $e['folder'])) {
            continue;
        }
        foreach (array('name', 'orig_name') as $f) {
            if (isset($e[$f]) && is_string($e[$f]) && strtolower($e[$f]) === 'alexang') { $treffer[] = $e['folder']; break; }
        }
    }
    if (!$treffer) { return $fest; }
    return in_array($fest, $treffer, true) ? $fest : $treffer[0];
}

/** textbefehle_frei nach der Regel von Alexa NG 1.0.21 (ax_wert_pruefen()): eine Liste mit hoechstens DB_TB_FREI_MAX
 * Eintraegen, je Eintrag genau name und text, der Name nach Muster und eindeutig, der Satz 1 bis 200 Zeichen ohne
 * Steuerzeichen und ohne Leerraum am Rand. Verletzt ein Eintrag die Regel, verwirft Alexa NG die GANZE Liste und nimmt
 * keinen Textbefehl an - dann gilt sie auch hier als leer. Rueckgabe array(name => satz, gueltig?). */
function db_alexa_frei_lesen($w)
{
    if (!is_array($w) || count($w) > DB_TB_FREI_MAX) { return array(array(), false); }
    $aus = array();
    foreach ($w as $z) {
        if (!is_array($z) || count($z) !== 2 || !isset($z['name'], $z['text']) || !is_string($z['text'])
                || !db_tb_name_gueltig($z['name']) || isset($aus[$z['name']])) {
            return array(array(), false);
        }
        $n = preg_match_all('/./su', $z['text']);
        if (!$n || $n > 200 || trim($z['text']) !== $z['text'] || preg_match('/[\x00-\x1F\x7F]/', $z['text'])) {
            return array(array(), false);
        }
        $aus[$z['name']] = $z['text'];
    }
    return array($aus, true);
}

/** Was Alexa NG auf diesem LoxBerry ueber sich sagt - bei jedem Aufruf neu gelesen, nichts geschrieben.
 * lage: 'fehlt' (keine LoxBerry-Wurzel oder keine alexang.json), 'kaputt' (unlesbar, groesser als 1 MB oder kein
 * JSON-Objekt) oder 'ok'. Ein Schalter, den Alexa NG verwerfen wuerde, liest ihre Vorgabe (textbefehl_ein 0, aktiv 1).
 * geraete: die Normalnamen aus geraete.json oder null (Liste noch nicht geholt oder unlesbar). Das Token gibt nur diese
 * Funktion heraus; wer es nicht zum Senden braucht, nimmt db_textbefehl_auswahl(). */
function db_alexa_lage()
{
    $aus = array('lage' => 'fehlt', 'ordner' => '', 'token' => '', 'ein' => false, 'aktiv' => true,
                 'frei' => array(), 'frei_gut' => true, 'standard' => '', 'geraete' => null);
    $home = db_paths()['home'];
    if ($home === '') { return $aus; }
    $pdb = $home . '/data/system/plugindatabase.json';
    $roh = is_file($pdb) ? @file_get_contents($pdb) : '';
    $o = db_alexa_ordner_aus(is_string($roh) ? $roh : '');
    $aus['ordner'] = $o;
    $f = $home . '/config/plugins/' . $o . '/alexang.json';
    clearstatcache(true, $f);
    if (!is_file($f)) { return $aus; }
    $aus['lage'] = 'kaputt';
    if (!is_readable($f) || (int) @filesize($f) > 1048576) { return $aus; }
    $r = @file_get_contents($f);
    $d = is_string($r) ? json_decode($r, true) : null;
    if (!is_array($d) || ($d !== array() && array_keys($d) === range(0, count($d) - 1))) { return $aus; }
    $aus['lage'] = 'ok';
    if (isset($d['aktionstoken']) && is_string($d['aktionstoken'])
            && preg_match('/^[A-Za-z0-9_.\-]{8,64}\z/', $d['aktionstoken'])) {
        $aus['token'] = $d['aktionstoken'];
    }
    $schalter = function ($k, $vorgabe) use ($d) {
        if (!array_key_exists($k, $d)) { return $vorgabe; }
        $w = $d[$k];
        if ($w === true || $w === 1 || $w === '1') { return true; }
        if ($w === false || $w === 0 || $w === '0' || $w === '') { return false; }
        return $vorgabe;
    };
    $aus['ein'] = $schalter('textbefehl_ein', false);
    $aus['aktiv'] = $schalter('aktiv', true);
    if (array_key_exists('textbefehle_frei', $d)) {
        list($aus['frei'], $aus['frei_gut']) = db_alexa_frei_lesen($d['textbefehle_frei']);
    }
    if (isset($d['standardgeraet']) && db_tb_name_gueltig($d['standardgeraet'])) { $aus['standard'] = $d['standardgeraet']; }
    $gf = $home . '/data/plugins/' . $o . '/geraete.json';
    $g = is_file($gf) ? json_decode((string) @file_get_contents($gf), true) : null;
    if (is_array($g) && isset($g['liste']) && is_array($g['liste'])) {
        $aus['geraete'] = array();
        foreach ($g['liste'] as $e) {
            if (is_array($e) && isset($e['normal']) && db_tb_name_gueltig($e['normal'])
                    && !in_array($e['normal'], $aus['geraete'], true)) {
                $aus['geraete'][] = $e['normal'];
            }
        }
    }
    return $aus;
}

/** Fuer den Designer: was Alexa NG anbietet - OHNE Token und ohne Pfad. saetze: Klartext zur Lage (ohne Auszeichnung). */
function db_textbefehl_auswahl()
{
    $al = db_alexa_lage();
    $cfg = db_config();
    $frei = array();
    foreach ($al['frei'] as $n => $t) { $frei[] = array('name' => (string) $n, 'text' => $t); }
    $saetze = array();
    if ($al['lage'] === 'fehlt') {
        $saetze[] = db_t('DESIGN.TB_OHNE_ALEXA');
    } elseif ($al['lage'] !== 'ok') {
        $saetze[] = db_t('DESIGN.TB_ALEXA_KAPUTT');
    } else {
        if (!$al['ein']) { $saetze[] = db_t('DESIGN.TB_ALEXA_AUS'); }
        if ($al['token'] === '') { $saetze[] = db_t('DESIGN.TB_KEIN_TOKEN'); }
        if (!$al['frei']) { $saetze[] = db_t($al['frei_gut'] ? 'DESIGN.TB_KEINE_FREIGABE' : 'DESIGN.TB_FREIGABE_KAPUTT'); }
        if ($al['geraete'] === null) { $saetze[] = db_t('DESIGN.TB_KEINE_GERAETE'); }
    }
    if (empty($cfg['alexa_textbefehl_ein'])) { $saetze[] = db_t('DESIGN.TB_DASHBOARD_AUS'); }
    $aus = array();
    foreach ($saetze as $s) { $aus[] = strip_tags(html_entity_decode($s, ENT_QUOTES, 'UTF-8')); }
    return array('lage' => $al['lage'], 'ein' => $al['ein'] ? 1 : 0, 'frei' => $frei,
                 'geraete' => $al['geraete'] === null ? array() : $al['geraete'], 'standard' => $al['standard'],
                 'saetze' => $aus);
}

/** Die Meldung an die Tafel: Klartext aus TAFEL.TB_G_<GRUND>; ein Grund ohne eigenen Text ueber TB_G_ANDERE. */
function db_tb_meldung($grund)
{
    $grund = (string) $grund;
    $t = db_t('TAFEL.TB_G_' . $grund);
    if ($grund === '' || $t === 'TAFEL.TB_G_' . $grund) {
        $t = sprintf(db_t('TAFEL.TB_G_ANDERE'), $grund !== '' ? $grund : '?');
    }
    return $t;
}

/** Der Webport des LoxBerry aus config/system/general.json (Webserver.Port oder WEBSERVER.Port, 1 bis 65535), sonst 80 -
 * die Regel von ansage_webport_aus() im Sprachmodul (enge Form). Gelesen wird nur der Port. */
function db_tb_webport()
{
    $home = db_paths()['home'];
    $g = $home !== '' ? db_json_lesen($home . '/config/system/general.json') : array();
    foreach (array('Webserver', 'WEBSERVER') as $ab) {
        if (!isset($g[$ab]) || !is_array($g[$ab]) || !isset($g[$ab]['Port']) || !is_scalar($g[$ab]['Port'])) { continue; }
        $w = trim((string) $g[$ab]['Port']);
        if (preg_match('/^\d{1,5}\z/', $w) && (int) $w >= 1 && (int) $w <= 65535) { return (int) $w; }
    }
    return 80;
}

/** Ein POST an 127.0.0.1 ohne curl (Bauart db_endpunkt_probe()). Rueckgabe array(HTTP-Code, Rumpf): 0 = keine
 * Verbindung, -1 = keine lesbare HTTP-Antwort, -2 = Zeitueberschreitung beim Warten auf die Antwort. */
function db_tb_post($port, $pfad, array $felder)
{
    $rumpf = http_build_query($felder, '', '&', PHP_QUERY_RFC3986);
    $en = 0;
    $es = '';
    $s = @stream_socket_client('tcp://127.0.0.1:' . (int) $port, $en, $es, 3);
    if (!$s) { return array(0, ''); }
    stream_set_timeout($s, DB_TB_ZEIT_S);
    $anfrage = 'POST ' . $pfad . " HTTP/1.0\r\nHost: 127.0.0.1\r\nContent-Type: application/x-www-form-urlencoded\r\n"
             . 'Content-Length: ' . strlen($rumpf) . "\r\nConnection: close\r\n\r\n" . $rumpf;
    $rumpf = '';
    $soll = strlen($anfrage);
    $gesendet = @fwrite($s, $anfrage);
    $anfrage = '';
    if ($gesendet !== $soll) { @fclose($s); return array(0, ''); }
    $antwort = '';
    $zeit = false;
    while (!feof($s) && strlen($antwort) < 65536) {
        $teil = @fread($s, 8192);
        $i = stream_get_meta_data($s);
        if (!empty($i['timed_out'])) { $zeit = true; break; }
        if ($teil === false) { break; }
        $antwort .= $teil;
    }
    @fclose($s);
    if ($zeit) { return array(-2, ''); }
    if (!preg_match('#^HTTP/\d\.\d (\d{3})#', $antwort, $m)) { return array(-1, ''); }
    $pos = strpos($antwort, "\r\n\r\n");
    return array((int) $m[1], $pos !== false ? substr($antwort, $pos + 4) : '');
}

/** Die Antwortzeile von Alexa NG lesen: array(ok, grund). ok 1 = ausgefuehrt, 2 = UNVERAENDERT (Alexa NG hat denselben
 * Befehl binnen ihres Fensters nicht wiederholt), 0 = nicht ausgefuehrt. Ein Grund kommt nur nach Muster durch. */
function db_tb_antwort($http, $koerper)
{
    if ($http === 0) { return array(0, 'ALEXA_NICHT_ERREICHBAR'); }
    if ($http === -2) { return array(0, 'ALEXA_ZEIT'); }
    if ($http >= 300 && $http < 400) { return array(0, 'ALEXA_UMLEITUNG'); }
    $z = trim((string) preg_replace('/\r?\n.*\z/s', '', ltrim((string) $koerper)));
    if (!preg_match('/^(TEXTBEFEHL|ALEXANG);/', $z)) { return array(0, 'ALEXA_ANTWORT'); }
    $f = array();
    foreach (array_slice(explode(';', $z), 1) as $teil) {
        $kv = explode('=', $teil, 2);
        if (count($kv) === 2) { $f[$kv[0]] = $kv[1]; }
    }
    $grund = (isset($f['GRUND']) && preg_match('/^[A-Z0-9_]{1,40}\z/', $f['GRUND'])) ? $f['GRUND'] : '';
    if ($http === 200 && isset($f['OK']) && $f['OK'] === '1') {
        return $grund === 'UNVERAENDERT' ? array(2, 'UNVERAENDERT') : array(1, 'OK');
    }
    if (isset($f['OK']) && $f['OK'] === '0' && $grund !== '') { return array(0, $grund); }
    return array(0, 'ALEXA_ANTWORT');
}

/** Einen Textbefehl ausloesen ($k: die Kachel aus seiten.json). Rueckgabe array(HTTP-Code, array(ok, grund, meldung))
 * fuer die Tafel - nie mit dem Token. Vor dem Aufruf, jeweils ohne Aufruf: Haken hier aus (DASHBOARD_AUS), Kachel
 * verbogen (KACHEL_UNGUELTIG), Aktualisierung, Alexa NG fehlt, unlesbar, ohne Aktionstoken, Textbefehle dort aus, Name
 * nicht freigegeben, ein anderer Textbefehl laeuft gerade (LAEUFT), derselbe Name an denselben Echo binnen
 * DB_TB_DOPPELT_S Sekunden (DOPPELT). Eine Antwort von Alexa NG kommt mit 200 zur Tafel, ihr Grund in Klartext; ins
 * Protokoll eine Zeile mit Name, Echo und Grund. */
function db_textbefehl_ausloesen($k, $cfg = null)
{
    if ($cfg === null) { $cfg = db_config(); }
    $raus = function ($code, $ok, $grund) {
        return array($code, array('ok' => $ok, 'grund' => $grund, 'meldung' => db_tb_meldung($grund)));
    };
    if (empty($cfg['alexa_textbefehl_ein'])) { return $raus(403, 0, 'DASHBOARD_AUS'); }
    $name = (is_array($k) && isset($k['textbefehl'])) ? $k['textbefehl'] : '';
    $geraet = (is_array($k) && isset($k['geraet'])) ? $k['geraet'] : '';
    if (!db_tb_name_gueltig($name) || ($geraet !== '' && (!db_tb_name_gueltig($geraet) || $geraet === 'alle'))) {
        return $raus(400, 0, 'KACHEL_UNGUELTIG');
    }
    $mk = db_upgrade_marke();
    if (!empty($mk[1])) { return $raus(503, 0, 'AKTUALISIERUNG'); }
    $al = db_alexa_lage();
    if ($al['lage'] === 'fehlt') { return $raus(503, 0, 'ALEXA_FEHLT'); }
    if ($al['lage'] !== 'ok') { return $raus(503, 0, 'ALEXA_KAPUTT'); }
    if ($al['token'] === '') { return $raus(503, 0, 'ALEXA_KEIN_TOKEN'); }
    if (!$al['ein']) { return $raus(409, 0, 'ALEXA_TEXTBEFEHL_AUS'); }
    if (!isset($al['frei'][$name])) { return $raus(409, 0, 'TEXTBEFEHL_NICHT_FREIGEGEBEN'); }
    $p = db_paths();
    $sp = is_dir($p['datadir']) ? @fopen($p['datadir'] . '/textbefehl.sperre', 'c') : false;
    if ($sp === false) { return $raus(503, 0, 'SPERRE_FEHLT'); }
    if (!flock($sp, LOCK_EX | LOCK_NB)) { fclose($sp); return $raus(429, 0, 'LAEUFT'); }
    @chmod($p['datadir'] . '/textbefehl.sperre', 0600);
    $jetzt = time();
    $schl = $name . '|' . $geraet;
    $stand = array();
    foreach (db_json_lesen($p['datadir'] . '/textbefehl.json') as $a => $t) {
        if (is_string($a) && is_int($t) && $jetzt - $t >= 0 && $jetzt - $t < 60) { $stand[$a] = $t; }
    }
    if (isset($stand[$schl]) && $jetzt - $stand[$schl] < DB_TB_DOPPELT_S) {
        flock($sp, LOCK_UN);
        fclose($sp);
        return $raus(429, 0, 'DOPPELT');
    }
    $stand[$schl] = $jetzt;
    db_json_schreiben($p['datadir'] . '/textbefehl.json', $stand, 0600);
    $felder = array('aktion' => 'textbefehl', 'token' => $al['token'], 'name' => $name,
                    'absender' => preg_match('/^[a-z0-9_\-]{1,32}\z/', $p['plugin']) ? $p['plugin'] : 'dashboard');
    if ($geraet !== '') { $felder['geraet'] = $geraet; }
    $t0 = microtime(true);
    list($http, $koerper) = db_tb_post(db_tb_webport(), '/plugins/' . $al['ordner'] . '/index.php', $felder);
    $felder = array();
    $al = array();
    flock($sp, LOCK_UN);
    fclose($sp);
    list($ok, $grund) = db_tb_antwort($http, $koerper);
    db_log(sprintf('Textbefehl %s an %s: %s (Alexa NG HTTP %d, %d ms).', $name, $geraet !== '' ? $geraet : 'Standardgeraet',
                   $grund, $http, (int) round((microtime(true) - $t0) * 1000)));
    return $raus(200, $ok, $grund);
}

/* ---------------- O1: Einmalmeldung nach der Umleitung ----------------
 * Jeder POST endet mit 303 (Regeln/04); das Ergebnis reist als Datei
 * einmalmeldung.json im Datenordner (0600) zur naechsten Seite und wird dort
 * gelesen und geloescht. Der Name ist der, den Werkzeuge/wirkungstest.py als
 * fluechtig kennt. Bauart AudiConnect 0.9.22. */
function db_einmal_schreiben($daten)
{
    $p = db_paths();
    if (!is_dir($p['datadir']) && !@mkdir($p['datadir'], 0775, true) && !is_dir($p['datadir'])) {
        return false;
    }
    $daten['zeit'] = time();
    $js = json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    return $js !== false && db_datei_schreiben($p['datadir'] . '/einmalmeldung.json', $js, 0600);
}

function db_einmal_lesen()
{
    $f = db_paths()['datadir'] . '/einmalmeldung.json';
    if (!is_file($f)) { return null; }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    if (!is_array($d) || !isset($d['zeit']) || abs(time() - (int) $d['zeit']) > 120) { return null; }
    $aus = array('meldungen' => array(), 'fehler' => array(), 'ausgabe' => '');
    foreach (array('meldungen', 'fehler') as $k) {
        if (isset($d[$k]) && is_array($d[$k])) {
            foreach ($d[$k] as $m) {
                if (is_string($m)) { $aus[$k][] = $m; }
            }
        }
    }
    if (isset($d['ausgabe']) && is_string($d['ausgabe'])) { $aus['ausgabe'] = $d['ausgabe']; }
    // X-2: die Eingaben eines beanstandeten Formulars - nur, was die Liste kennt.
    $aus['eingaben'] = db_eingaben_pruefen(isset($d['eingaben']) ? $d['eingaben'] : null);
    return $aus;
}

/* ==================================================================
 * X-2: Eingaben nach einer Beanstandung (Regeln/04, Hausregel 30.09.2026)
 * ==================================================================
 *
 * Seit der Umleitung nach jedem POST (O1, 0.9.25) zeigte der GET nach einer
 * Abweisung die GESPEICHERTEN Werte: wer im Reiter Einstellungen drei Felder
 * richtig und eines falsch eingab, tippte alle vier neu. Jetzt reisen die
 * Eingaben des beanstandeten Formulars mit der Einmalmeldung (0600,
 * Datenordner, 120 s, beim GET gelesen und geloescht) - nur die Felder DIESES
 * Formulars aus der Liste unten. Nie ein Geheimnis: Kennwoerter und PINs
 * stehen als 'geheim' darin, damit sie markiert werden koennen; ihr Wert
 * reist nie mit, das Feld bleibt leer und zeigt den Platzhalter. Ein
 * gewaehltes Bild ('datei') kann kein Browser wieder einsetzen; das sagt
 * EINST.RUHE_BILD_VERWORFEN. Das Feld zum Entfernen des Bildes ('--') ist
 * ein Befehl und kein Wert; es kommt bewusst leer zurueck.
 * Nur nach einer Beanstandung: nach erfolgreichem Speichern zeigt der GET die
 * gespeicherten Werte. */

/** Die Felder je Formular (Name des Knopfes), mit ihrer Art. 'liste' und
 * 'haken_liste' sind Felder je Seite (s_name[<nr>]); sie reisen je
 * Seitenschluessel, nicht je Nummer. */
function db_eingabe_felder()
{
    return array(
        'speichern' => array(
            'miniserver' => 'text', 'tls' => 'text', 'z_adresse' => 'text', 'z_port' => 'text',
            'z_benutzer' => 'text', 'z_passwort' => 'geheim', 'visu_pw' => 'geheim',
            'gesichert_schalten' => 'haken', 'takt' => 'text', 'http_rueckfall' => 'haken',
            'http_takt' => 'text', 'wartezeit' => 'text', 'sse' => 'haken', 'farbe' => 'text',
            'vollbild' => 'haken', 'wach' => 'haken', 'haptik' => 'haken', 'ansage_ein' => 'haken', 'ansage_frist' => 'text', 'ansage_gong' => 'haken',
            'steuerung_ein' => 'haken', 'rotation' => 'text', 'nacht_von' => 'text',
            'nacht_bis' => 'text', 'nacht_helligkeit' => 'text', 'verlauf' => 'haken',
            'verlauf_punkte' => 'text', 'tafelsteuerung' => 'haken', 'tafel_mqtt' => 'haken',
            'tafel_mqtt_praefix' => 'text', 'pin_frei' => 'text', 'ambient' => 'haken',
            'mqtt_ein' => 'haken', 'befehle_mqtt_ein' => 'haken', 'haus_abfahrt_ein' => 'haken',
            'alexa_textbefehl_ein' => 'haken',
            'ruhe_nach' => 'text', 'ruhe_uhr' => 'haken', 'ruhe_wetter' => 'haken',
            'ruhe_kacheln' => 'text', 'ruhe_seite' => 'text', 'ruhe_hell' => 'text',
            'ruhe_bild' => 'datei', 'eco_nach' => 'text', 'eco_hell' => 'text',
            'wetter_lage' => 'text', 'wetter_temp' => 'text', 'wetter_zusatz' => 'text'),
        'seiten_speichern' => array(
            's_name' => 'liste', 's_spalten' => 'liste', 's_pin' => 'geheim',
            's_pinweg' => 'haken_liste', 's_weg' => 'haken_liste'),
    );
}

/** Die Eingaben eines abgewiesenen POST fuer die Einmalmeldung.
 * $beanstandet: Feldnamen, bei Feldern je Seite 'feld:schluessel'.
 * $zeilen: Nummer im Formular => Seitenschluessel (nur seiten_speichern). */
function db_eingaben_sammeln($formular, $beanstandet, $zeilen = array())
{
    $liste = db_eingabe_felder();
    if (!isset($liste[$formular])) { return array(); }
    $werte = array();
    foreach ($liste[$formular] as $k => $art) {
        if ($art === 'text') {
            $werte[$k] = (isset($_POST[$k]) && is_string($_POST[$k])) ? meld_kuerzen($_POST[$k], 2000) : '';
        } elseif ($art === 'haken') {
            $werte[$k] = isset($_POST[$k]) ? 1 : 0;
        } elseif ($art === 'liste' || $art === 'haken_liste') {
            $roh = (isset($_POST[$k]) && is_array($_POST[$k])) ? $_POST[$k] : array();
            $werte[$k] = array();
            foreach ((array) $zeilen as $i => $s) {
                if (!is_string($s) || $s === '') { continue; }
                if ($art === 'liste') {
                    $werte[$k][$s] = (isset($roh[$i]) && is_string($roh[$i])) ? meld_kuerzen($roh[$i], 2000) : '';
                } else {
                    $werte[$k][$s] = !empty($roh[$i]) ? 1 : 0;
                }
            }
        }
        // 'geheim' und 'datei': nie mitnehmen.
    }
    $felder = array();
    foreach ((array) $beanstandet as $b) {
        if (!is_string($b)) { continue; }
        $k = strpos($b, ':') !== false ? substr($b, 0, strpos($b, ':')) : $b;
        if (isset($liste[$formular][$k]) && !in_array($b, $felder, true)) { $felder[] = $b; }
    }
    return array('formular' => $formular, 'werte' => $werte, 'felder' => $felder);
}

/** Die Eingaben aus der Einmalmeldung - nur, was die Liste kennt, in der Art,
 * die sie nennt. Alles andere faellt weg. */
function db_eingaben_pruefen($e)
{
    // X2D: der Entwurf des Designers hat seine eigene Form und Pruefung.
    if (is_array($e) && isset($e['formular']) && $e['formular'] === 'designer') {
        return db_entwurf_pruefen($e);
    }
    $liste = db_eingabe_felder();
    if (!is_array($e) || !isset($e['formular']) || !is_string($e['formular'])
        || !isset($liste[$e['formular']])) {
        return array();
    }
    $f = $e['formular'];
    $werte = array();
    $roh = (isset($e['werte']) && is_array($e['werte'])) ? $e['werte'] : array();
    foreach ($liste[$f] as $k => $art) {
        if (!array_key_exists($k, $roh)) { continue; }
        $w = $roh[$k];
        if ($art === 'text' && is_string($w)) {
            $werte[$k] = $w;
        } elseif ($art === 'haken') {
            $werte[$k] = empty($w) ? 0 : 1;
        } elseif (($art === 'liste' || $art === 'haken_liste') && is_array($w)) {
            $werte[$k] = array();
            foreach ($w as $s => $x) {
                // Ein Schluessel aus Ziffern kommt aus json_decode als Zahl.
                $s = (string) $s;
                if (!preg_match('/^[a-z0-9-]{1,60}\z/', $s)) { continue; }
                if ($art === 'liste' && is_string($x)) { $werte[$k][$s] = $x; }
                if ($art === 'haken_liste') { $werte[$k][$s] = empty($x) ? 0 : 1; }
            }
        }
    }
    $felder = array();
    if (isset($e['felder']) && is_array($e['felder'])) {
        foreach ($e['felder'] as $b) {
            if (!is_string($b)) { continue; }
            $teile = explode(':', $b, 2);
            if (!isset($liste[$f][$teile[0]])) { continue; }
            if (isset($teile[1]) && !preg_match('/^[a-z0-9-]{1,60}\z/', $teile[1])) { continue; }
            $felder[] = $b;
        }
    }
    return array('formular' => $f, 'werte' => $werte, 'felder' => $felder);
}

/* ==================================================================
 * X2D: ein abgewiesener Aufbau des Designers geht nicht verloren
 * (Welle E, 30.09.2026; Regeln/04 "Nach einer Beanstandung stehen die
 * eingetippten Werte wieder im Formular", hier fuer ein JSON statt Feldern)
 * ==================================================================
 *
 * Der Designer schickt keine Felder, sondern den ganzen Aufbau ('aufbau').
 * Bis 0.9.28 zeigte der GET nach einer Abweisung den GESPEICHERTEN Aufbau:
 * jede Aenderung seit dem letzten Speichern war weg, auch wenn nur ein Titel
 * einen Tabulator aus einer Tabelle trug. Jetzt reist der abgewiesene Aufbau
 * als Entwurf mit der Einmalmeldung (0600, Datenordner, 120 s, beim GET
 * gelesen und geloescht) und steht danach im Designer, die beanstandeten
 * Stellen rot umrandet (Orte aus db_seiten_pruefen). Gespeichert bleibt der
 * alte Stand; ein zweiter Aufruf zeigt ihn. Nie im Seitenordner, nie eine
 * PIN: sie steht im Entwurf immer leer (der Designer speichert sie ohnehin
 * aus der gespeicherten Seite). Mitgenommen werden nur die Schluessel, die
 * der Designer selbst schreibt, in der Form, die er darstellen kann. Passt
 * etwas nicht (von Hand gebaute Anfrage) oder ist der Aufbau groesser als
 * db_entwurf_grenze(), gibt es keinen Entwurf, und die Seite sagt es
 * (DESIGN.ENTWURF_NICHT). */

/** Hoechstens so viele Byte Aufbau reisen als Entwurf mit. */
function db_entwurf_grenze()
{
    return 1048576;
}

/** Der Entwurf in der Form, die das Skript des Designers darstellen kann,
 * oder null. Nichts wird zurechtgebogen: was nicht passt, macht den ganzen
 * Entwurf unbrauchbar, statt still zu verschwinden. */
function db_entwurf_form($d)
{
    if (!is_array($d) || !isset($d['seiten']) || !is_array($d['seiten'])) { return null; }
    $seiten = array();
    foreach ($d['seiten'] as $s) {
        if (!is_array($s)) { return null; }
        $neu = array();
        foreach (array('schluessel', 'name') as $f) {
            if (!array_key_exists($f, $s)) { continue; }
            if (!is_string($s[$f])) { return null; }
            $neu[$f] = $s[$f];
        }
        if (array_key_exists('spalten', $s)) {
            if (!is_int($s['spalten']) && !is_string($s['spalten'])) { return null; }
            $neu['spalten'] = $s['spalten'];
        }
        // Die PIN reist nie mit - auch nicht, wenn eine Anfrage eine traegt.
        $neu['pin'] = '';
        $kroh = array_key_exists('kacheln', $s) ? $s['kacheln'] : array();
        if (!is_array($kroh)) { return null; }
        $kacheln = array();
        foreach ($kroh as $k) {
            if (!is_array($k)) { return null; }
            $kn = array();
            // 0.9.50: dazu textbefehl und geraet der Kachel Textbefehl.
            foreach (array('uuid', 'titel', 'kachel', 'groesse', 'symbol', 'textbefehl', 'geraet', 'quelle') as $f) {
                if (!array_key_exists($f, $k) || (($f === 'symbol' || $f === 'geraet') && $k[$f] === null)) { continue; }
                if (!is_string($k[$f])) { return null; }
                $kn[$f] = $k[$f];
            }
            if (array_key_exists('teil', $k)) {
                if (!is_int($k['teil']) && !is_string($k['teil'])) { return null; }
                $kn['teil'] = $k['teil'];
            }
            if (array_key_exists('sichtbar', $k)) {
                $sb = $k['sichtbar'];
                if ($sb !== null && !is_int($sb) && !is_bool($sb) && !is_string($sb)) { return null; }
                $kn['sichtbar'] = $sb;
            }
            if (array_key_exists('schritte', $k)) {
                if (!is_array($k['schritte'])) { return null; }
                $kn['schritte'] = array();
                foreach ($k['schritte'] as $sch) {
                    if (!is_array($sch) || !isset($sch['uuid'], $sch['befehl'])
                            || !is_string($sch['uuid']) || !is_string($sch['befehl'])) {
                        return null;
                    }
                    $kn['schritte'][] = array('uuid' => $sch['uuid'], 'befehl' => $sch['befehl']);
                }
            }
            $kacheln[] = $kn;
        }
        $neu['kacheln'] = $kacheln;
        $seiten[] = $neu;
    }
    return array('seiten' => $seiten);
}

/** Die Orte, die zum Entwurf passen: array(Seite ab 0, Kachel ab 0 oder -1
 * fuer die Seite selbst, Feld aus der Liste). Alles andere faellt weg. */
function db_entwurf_orte($orte, $entwurf)
{
    $felder = array('seite', 'schluessel', 'name', 'spalten', 'pin', 'kacheln', 'form',
                    'titel', 'kachel', 'groesse', 'sichtbar', 'symbol', 'schritte', 'textbefehl', 'geraet', 'quelle', 'teil');
    $aus = array();
    foreach ((array) $orte as $o) {
        if (!is_array($o) || count($o) !== 3 || !isset($o[0], $o[1], $o[2])
                || !is_int($o[0]) || !is_int($o[1]) || !is_string($o[2])) {
            continue;
        }
        if (!in_array($o[2], $felder, true) || $o[0] < 0 || $o[0] >= count($entwurf['seiten'])) { continue; }
        if ($o[1] < -1 || $o[1] >= count($entwurf['seiten'][$o[0]]['kacheln'])) { continue; }
        $o = array($o[0], $o[1], $o[2]);
        if (!in_array($o, $aus, true)) { $aus[] = $o; }
    }
    return $aus;
}

/** Der Entwurf fuer die Einmalmeldung, oder array(), wenn es keinen gibt.
 * $roh: das abgeschickte JSON, $d: sein Inhalt, $orte: aus db_seiten_pruefen. */
function db_entwurf_sammeln($roh, $d, $orte)
{
    if (!is_string($roh) || strlen($roh) > db_entwurf_grenze()) { return array(); }
    $e = db_entwurf_form($d);
    if ($e === null) { return array(); }
    $o = array();
    foreach ((array) $orte as $x) {
        if (is_array($x) && count($x) === 3 && is_int($x[0]) && is_int($x[1])) {
            $o[] = array($x[0] - 1, $x[1] - 1, $x[2]);
        }
    }
    return array('formular' => 'designer', 'werte' => array(), 'felder' => array(),
                 'entwurf' => $e, 'orte' => db_entwurf_orte($o, $e));
}

/** Der Entwurf aus der Einmalmeldung - noch einmal dieselbe Form und dieselben
 * Orte wie beim Schreiben; sonst kein Entwurf. */
function db_entwurf_pruefen($e)
{
    $f = db_entwurf_form(isset($e['entwurf']) ? $e['entwurf'] : null);
    if ($f === null) { return array(); }
    return array('formular' => 'designer', 'werte' => array(), 'felder' => array(),
                 'entwurf' => $f, 'orte' => db_entwurf_orte(isset($e['orte']) ? $e['orte'] : array(), $f));
}

/** Traegt die Seite gerade die Eingaben dieses Formulars? */
function db_eingaben_aktiv($formular)
{
    $e = isset($GLOBALS['db_eingaben']) ? $GLOBALS['db_eingaben'] : array();
    return is_array($e) && isset($e['formular']) && $e['formular'] === $formular;
}

/** Der anzuzeigende Wert: die Eingabe nach einer Beanstandung, sonst der
 * gespeicherte. $zeile: Seitenschluessel bei Feldern je Seite. */
function db_eingabe($formular, $feld, $gespeichert, $zeile = null)
{
    if (!db_eingaben_aktiv($formular)) { return $gespeichert; }
    $w = $GLOBALS['db_eingaben']['werte'];
    if (!array_key_exists($feld, $w)) { return $gespeichert; }
    if ($zeile === null) { return $w[$feld]; }
    return (is_array($w[$feld]) && array_key_exists($zeile, $w[$feld])) ? $w[$feld][$zeile] : $gespeichert;
}

/** Die Markierung der beanstandeten Felder als Stilregel. Einstellungen: die
 * id des Feldes (gleich seinem Namen). Seiten: name="feld[<nr>]" mit der
 * Nummer, unter der die Seite JETZT im Formular steht. Namen und Schluessel
 * kommen nur aus der Liste bzw. nach Muster - nichts Fremdes gelangt in die
 * Regel. */
function db_beanstandet_stil($formular, $seiten = array())
{
    if (!db_eingaben_aktiv($formular)) { return ''; }
    $wahl = array();
    foreach ($GLOBALS['db_eingaben']['felder'] as $b) {
        $teile = explode(':', $b, 2);
        if (!isset($teile[1])) {
            $wahl[] = '.sm-wrap #' . $teile[0];
            continue;
        }
        foreach ((array) $seiten as $i => $s) {
            if (is_array($s) && isset($s['schluessel']) && $s['schluessel'] === $teile[1]) {
                $wahl[] = '.sm-wrap input[name="' . $teile[0] . '[' . (int) $i . ']"]';
            }
        }
    }
    if (!$wahl) { return ''; }
    return '<style>' . implode(', ', array_unique($wahl))
         . ' { border: 2px solid #c62828 !important; background: #fff5f5 !important; }</style>';
}

/** X-2 (Nachzug G2, 02.10.2026): die Markierung AM FELD - Klasse und
 * aria-invalid, nur fuer das Formular, dessen Eingaben gerade zurueckkamen.
 * $feld wie in db_eingaben_sammeln(): Feldname, bei Feldern je Seite mit dem
 * Seitenschluessel ($zeile). Die Felder tragen sonst kein class-Attribut. */
function db_beanstandet_attr($formular, $feld, $zeile = null)
{
    if (!db_eingaben_aktiv($formular)) { return ''; }
    $soll = ($zeile === null) ? (string) $feld : ((string) $feld . ':' . (string) $zeile);
    $felder = isset($GLOBALS['db_eingaben']['felder']) ? (array) $GLOBALS['db_eingaben']['felder'] : array();
    return in_array($soll, $felder, true) ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

/* ---------------- O9: Pflichtzeilen des Reiters Test ---------------- */

/** Tragen alle POST-Formulare das Merkmal? Gemessen am GERENDERTEN HTML
 * (Klasse 12). Rueckgabe array(Stand, Text); eine leere Menge ist ein Kreuz
 * (Klasse 8). */
function db_formmerkmal_pruefen($html)
{
    $soll = db_formtoken();
    $n = 0;
    $ohne = 0;
    if (preg_match_all('#<form\b([^>]*)>(.*?)</form>#is', (string) $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $f) {
            if (!preg_match('/method\s*=\s*["\']?post/i', $f[1])) { continue; }
            $n++;
            if ($soll === '' || strpos($f[2], 'name="fmt" value="' . $soll . '"') === false) { $ohne++; }
        }
    }
    if ($n === 0) { return array(0, db_t('TEST.A_FORMMERKMAL_LEER')); }
    if ($ohne > 0) { return array(0, sprintf(db_t('TEST.A_FORMMERKMAL_FEHL'), $ohne, $n)); }
    return array(1, sprintf(db_t('TEST.A_FORMMERKMAL'), $n));
}

/** Antwortet der eigene Endpunkt? Ein echter Aufruf ueber 127.0.0.1 mit
 * ?selftest=1 - drei Ausgaenge: gut (1), falsch (0), nicht messbar (-1).
 * Das Ergebnis gilt 60 s (der Reiter wird bei jedem Seitenaufruf gebaut).
 * Ohne curl und ohne $http_response_header (Fehlerklasse 2). */
function db_endpunkt_probe($token)
{
    if (!db_token_gueltig($token)) {
        return array(0, db_t('TEST.A_ENDPUNKT_KEIN_TOKEN'));
    }
    $p = db_paths();
    $puffer = $p['datadir'] . '/.endpunkt';
    $d = @json_decode((string) @file_get_contents($puffer), true);
    if (is_array($d) && isset($d['ts'], $d['stand'], $d['text']) && time() - (int) $d['ts'] >= 0
            && time() - (int) $d['ts'] < 60 && is_string($d['text'])) {
        return array((int) $d['stand'], $d['text']);
    }
    $port = isset($_SERVER['SERVER_PORT']) && preg_match('/^[0-9]{1,5}\z/', (string) $_SERVER['SERVER_PORT'])
          ? (int) $_SERVER['SERVER_PORT'] : 80;
    $tls = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $kontext = stream_context_create(array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false)));
    $en = 0;
    $es = '';
    $s = @stream_socket_client(($tls ? 'ssl' : 'tcp') . '://127.0.0.1:' . $port, $en, $es, 2,
                               STREAM_CLIENT_CONNECT, $kontext);
    $erg = null;
    if (!$s) {
        $erg = array(-1, sprintf(db_t('TEST.A_ENDPUNKT_NICHT_MESSBAR'), '127.0.0.1:' . $port, db_e((string) $es)));
    } else {
        stream_set_timeout($s, 3);
        $pfad = '/plugins/' . rawurlencode($p['plugin']) . '/index.php?selftest=1&token=' . rawurlencode($token);
        @fwrite($s, 'GET ' . $pfad . " HTTP/1.0\r\nHost: 127.0.0.1\r\nConnection: close\r\n\r\n");
        $antwort = '';
        while (!feof($s) && strlen($antwort) < 65536) {
            $teil = @fread($s, 8192);
            if ($teil === false || $teil === '') {
                $i = stream_get_meta_data($s);
                if ($teil === false || !empty($i['timed_out'])) { break; }
                continue;
            }
            $antwort .= $teil;
        }
        @fclose($s);
        if ($antwort === '') {
            $erg = array(-1, sprintf(db_t('TEST.A_ENDPUNKT_NICHT_MESSBAR'), '127.0.0.1:' . $port, db_t('TEST.A_ENDPUNKT_LEER')));
        } elseif (!preg_match('#^HTTP/\d\.\d (\d{3})#', $antwort, $m)) {
            $erg = array(0, sprintf(db_t('TEST.A_ENDPUNKT_FALSCH'), 0, db_e(meld_kuerzen($antwort, 80))));
        } else {
            $pos = strpos($antwort, "\r\n\r\n");
            $koerper = $pos !== false ? substr($antwort, $pos + 4) : '';
            if ((int) $m[1] === 200 && strpos($koerper, 'SELFTEST;OK=1') === 0) {
                $erg = array(1, sprintf(db_t('TEST.A_ENDPUNKT'), '127.0.0.1:' . $port));
            } else {
                $erg = array(0, sprintf(db_t('TEST.A_ENDPUNKT_FALSCH'), (int) $m[1],
                                        db_e(meld_kuerzen(trim($koerper), 120))));
            }
        }
    }
    if (is_dir($p['datadir'])) {
        @file_put_contents($puffer, json_encode(array('ts' => time(), 'stand' => $erg[0], 'text' => $erg[1])));
    }
    return $erg;
}

/** Die Cron-Eintraege dieses Plugins: glob ueber ALLE cron.*min (Regeln/04,
 * Raumklima 0.11.8). null = nicht pruefbar (keine LoxBerry-Wurzel). */
function db_cron_eintraege()
{
    $p = db_paths();
    if ($p['home'] === '') { return null; }
    $aus = array();
    $treffer = @glob($p['home'] . '/system/cron/cron.*min/' . $p['plugin']);
    foreach (is_array($treffer) ? $treffer : array() as $f) {
        if (is_dir($f) || (is_file($f) && filesize($f) > 0)) {
            $aus[] = basename(dirname($f)) . '/' . basename($f);
        }
    }
    return $aus;
}

/**
 * 0.9.52 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot.
 * Dazu der Vergleich der Liste mit der, die der Dienst in seinen Zustand schreibt (haus_bereiche).
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function db_pruef_praefix_haus($cfg)
{
    $p = db_mqtt_praefix($cfg);
    $b = hb_bereich($p);
    if ($b !== '') {
        return array(0, sprintf(db_t('HAUSBEREICH.A_NEIN'), db_e($p), db_e($b)));
    }
    $z = (is_array(db_status_mqtt_stand()) && isset(db_status_mqtt_stand()['haus_bereiche'])) ? db_status_mqtt_stand()['haus_bereiche'] : null;
    if (!is_array($z)) {
        return array(-1, sprintf(db_t('HAUSBEREICH.A_UNBEKANNT'), db_e($p)));
    }
    if ($z !== hb_bereiche()) {
        return array(0, sprintf(db_t('HAUSBEREICH.A_LISTE'), db_e(implode(', ', hb_bereiche())),
            db_e(implode(', ', array_map('strval', $z)))));
    }
    return array(1, sprintf(db_t('HAUSBEREICH.A_JA'), db_e($p)));
}
