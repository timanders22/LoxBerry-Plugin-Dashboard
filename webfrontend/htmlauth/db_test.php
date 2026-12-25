<?php
/**
 * Dashboard-Designer - die Pruefungen des Reiters Test.
 *
 * Getrennt von der Oberflaeche, damit index.php nur Darstellung ist. Jede
 * Zeile beantwortet eine Frage und nennt bei einem Kreuz die Abhilfe mit -
 * ein "Fehler" ohne Hinweis, was zu tun ist, hilft niemandem.
 */

function db_pruefzeile($stand, $frage, $befund)
{
    $z = array(1 => array('&#10003;', '#1a7f1a'), 0 => array('&#10007;', '#b00000'),
               -1 => array('&#8226;', '#888'));
    $s = isset($z[$stand]) ? $z[$stand] : $z[-1];
    return '<tr><td style="color:' . $s[1] . ';font-weight:700;width:22px;text-align:center">'
         . $s[0] . '</td><td>' . $frage . '</td><td>' . $befund . '</td></tr>';
}

function db_pruefungen()
{
    $zeilen = array();
    $cfg = db_config();

    /* O8 (Durchgang 29.09.2026): ALLE Dienste, argumentweise ueber /proc
     * (db_dienst_pids), ein Kreuz bei mehr als einem. Bis 0.9.25 nannte die
     * Zeile nur die Nummer aus der PID-Datei: "Ja, PID 15202", waehrend zwei
     * liefen (gemessen, Befund 8 des Oberflaechen-Pruefers). */
    $pids = db_dienst_pids();
    $soll = db_dienst_soll();
    if (count($pids) > 1) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_DIENST'),
            sprintf(db_t('TEST.A_DIENST_MEHRERE'), count($pids), db_e(implode(', ', $pids))));
    } elseif ($pids) {
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_DIENST'),
            db_e(db_t('TEST.A_DIENST_LAEUFT')) . ' ' . (int) $pids[0]);
    } elseif ($soll) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_DIENST'), db_t('TEST.A_DIENST_SOLL_TOT'));
    } else {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_DIENST'), db_t('TEST.A_DIENST_GESTOPPT'));
    }

    /* O9: steht der Cron-Eintrag des Waechters? glob ueber ALLE cron.*min
     * (Regeln/04, Raumklima 0.11.8); findet sich nichts, ist das ein Kreuz. */
    $cron = db_cron_eintraege();
    if ($cron === null) {
        $zeilen[] = db_pruefzeile(-1, db_t('TEST.F_CRON'), db_t('TEST.A_CRON_NICHT_PRUEFBAR'));
    } elseif (!$cron) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_CRON'),
            sprintf(db_t('TEST.A_CRON_FEHLT'), db_e(db_paths()['home'] . '/system/cron/cron.*min/' . db_paths()['plugin'])));
    } else {
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_CRON'),
            sprintf(db_t('TEST.A_CRON'), db_e(implode(', ', $cron))));
    }

    // Die Marke "Aktualisierung laeuft". Zu jeder Regel gehoert das Werkzeug,
    // das sie findet (Hausregeln, 6): eine liegengebliebene Marke haelt den
    // Dienststart bis zu einer Stunde an, und ohne diese Zeile stuende
    // nirgends, warum. Erreichbar ist der Reiter nur, solange sie NICHT gilt -
    // sonst haelt die Seite schon am Eingang an (index.php). Uebrig bleiben
    // "keine" und "liegt noch da, gilt aber nicht".
    list($mk_liegt, $mk_gilt, $mk_seit, $mk_pfad) = db_upgrade_marke();
    if (!$mk_liegt) {
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_UPGRADE_MARKE'), db_t('TEST.A_UPGRADE_MARKE_KEINE'));
    } elseif ($mk_seit < 0) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_UPGRADE_MARKE'),
            sprintf(db_t('TEST.A_UPGRADE_MARKE_UNLESBAR'), db_e($mk_pfad)));
    } else {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_UPGRADE_MARKE'),
            sprintf(db_t('TEST.A_UPGRADE_MARKE_ALT'), date('d.m.Y H:i:s', $mk_seit), db_e($mk_pfad)));
    }

    $ms = db_miniserver();
    if (!$ms) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_MS'), db_t('TEST.A_KEIN_MS'));
    } else {
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_MS'),
            db_e($ms['name'] . ' - ' . $ms['adresse'] . ':' . $ms['port']) . ' &mdash; '
            . db_e($ms['quelle'] === 'loxberry' ? db_t('TEST.A_MS_LOXBERRY') : db_t('TEST.A_MS_EIGEN')));
        $zeilen[] = db_pruefzeile($ms['benutzer'] !== '' ? 1 : 0, db_t('TEST.F_BENUTZER'),
            $ms['benutzer'] !== '' ? db_e($ms['benutzer']) : db_t('TEST.A_KEIN_BENUTZER'));
        // Der Wert des Kennworts wird NIE angezeigt - nur, ob eines da ist.
        $zeilen[] = db_pruefzeile(!empty($ms['passwort_da']) ? 1 : -1, db_t('TEST.F_KENNWORT'),
            !empty($ms['passwort_da']) ? db_t('TEST.A_KENNWORT_DA') : db_t('TEST.A_KENNWORT_LEER'));
        /* Verbindungsart (seit 0.9.44, Punkt G3): tls=0, der LoxBerry fuehrt den Miniserver aber mit https -
         * rot, mit dem Rat; der Wert wird nicht umgedeutet. Ein ungueltiger Wert ist ebenfalls rot. Der Port
         * der Erreichbarkeit darunter ist derselbe, mit dem der Dienst verbindet. */
        $vb = $ms['verbindung'];
        if ($vb['tls'] === null) {
            $zeilen[] = db_pruefzeile(0, db_t('TEST.F_VERBINDUNG'), db_e(db_t('EINST.FEHLER_TLS')));
        } elseif ($vb['widerspruch']) {
            $zeilen[] = db_pruefzeile(0, db_t('TEST.F_VERBINDUNG'), db_e(db_t('TEST.A_VB_WIDERSPRUCH')));
        } else {
            $zeilen[] = db_pruefzeile(1, db_t('TEST.F_VERBINDUNG'), db_e(sprintf(db_t('TEST.A_VB_OK'),
                $vb['wahl'] === 'auto' ? 'auto' : (string) (int) $vb['wahl'], $vb['lb_https'] ? 'https' : 'http',
                $vb['tls'] ? 'wss/https' : 'ws/http', (int) $vb['port'])));
        }
        // Erreichbarkeit: nur der TCP-Port, kein Anmeldeversuch. Ein
        // fehlgeschlagener Anmeldeversuch je Seitenaufruf wuerde den
        // Miniserver irgendwann sperren.
        //
        // HOECHSTENS EINMAL JE MINUTE. Bis 0.9.12 lief dieser Aufruf bei JEDEM
        // Seitenaufruf: die Reiter werden alle serverseitig gebaut und erst im
        // Browser umgeschaltet, der Reiter Test also auch dann, wenn der
        // Bediener in den Einstellungen steht. Bei nicht erreichbarem
        // Miniserver kostete das gemessene 2,007 s - je Klick und je
        // Speichervorgang, und ausgerechnet dann, wenn jemand gerade die
        // falsche Adresse berichtigen will.
        //
        // Gemessen wird weiter, nur nicht sechzigmal in der Minute dasselbe.
        // Wie alt der Messwert ist, steht in der Antwort - eine Anzeige, die
        // ihr Alter verschweigt, ist eine Behauptung.
        // Die beiden Schluessel stehen AUSGESCHRIEBEN in je einem eigenen
        // sprintf. Als Ternaer im ersten Argument waren sie fuer
        // sprachplatzhalter_pruefen.py unsichtbar, und das Werkzeug meldete
        // zu Recht "traegt Platzhalter, wird aber nirgends durch sprintf
        // gereicht". Sauberer Code, der eine Pruefung blind macht, ist keiner.
        list($db_erreichbar, $db_alter_s) = db_erreichbarkeit($ms['adresse'], (int) $ms['port']);
        if ($db_erreichbar) {
            $zeilen[] = db_pruefzeile(1, db_t('TEST.F_ERREICHBAR'),
                sprintf(db_t('TEST.A_ERREICHBAR'),
                        db_e($ms['adresse']), (int) $ms['port'], (int) $db_alter_s));
            if ($vb['tls'] !== null) {
                list($db_zs, $db_zt) = mstls_pruefzeile($ms['adresse'], $ms['port'], $vb['tls'], $vb['wahl'] === 2, 'db_t');
                $zeilen[] = db_pruefzeile($db_zs, db_t('MSTLS.PRUEF'), db_e($db_zt));
            }
        } else {
            $zeilen[] = db_pruefzeile(0, db_t('TEST.F_ERREICHBAR'),
                sprintf(db_t('TEST.A_NICHT_ERREICHBAR'),
                        db_e($ms['adresse']), (int) $ms['port'], (int) $db_alter_s));
        }
    }

    $b = db_bausteine();
    $s = db_struktur();
    if (!$b) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_STRUKTUR'), db_t('TEST.A_KEINE_STRUKTUR'));
    } else {
        $eigen = 0;
        foreach ($b as $x) { if (!empty($x['bekannt'])) { $eigen++; } }
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_STRUKTUR'),
            sprintf(db_t('TEST.A_STRUKTUR'), count($b), $eigen, count($b) - $eigen,
                    db_e((string) (isset($s['lastModified']) ? $s['lastModified'] : '?'))));
    }

    /* O10 (Durchgang 29.09.2026, Klasse 8): ist der Dienst BEWUSST
     * angehalten (kein Dienst, kein Sollmerker), sind alte Werte kein Befund -
     * die Zeile ist grau. Bis 0.9.25 stand dann ein zweites Kreuz "Dienst hat
     * wohl die Verbindung verloren". Die Grenze ist die Frist aus
     * Entscheidung 4, nicht mehr fest 120 s. */
    $alter = db_alter();
    $frist = db_frist();
    $angehalten = !$pids && !$soll;
    if ($alter < 0) {
        $zeilen[] = db_pruefzeile($angehalten ? -1 : 0, db_t('TEST.F_WERTE'), db_t('TEST.A_KEINE_WERTE'));
    } elseif ($alter > $frist && $angehalten) {
        $zeilen[] = db_pruefzeile(-1, db_t('TEST.F_WERTE'), sprintf(db_t('TEST.A_WERTE_ANGEHALTEN'), $alter));
    } elseif ($alter > $frist) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_WERTE'), sprintf(db_t('TEST.A_WERTE_ALT'), $alter, $frist));
    } else {
        $a = db_abbild();
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_WERTE'),
            sprintf(db_t('TEST.A_WERTE'), $alter,
                    db_e((string) (isset($a['weg']) ? $a['weg'] : '?'))));
        if (isset($a['weg']) && $a['weg'] === 'http') {
            $zeilen[] = db_pruefzeile(-1, db_t('TEST.F_WEG'), db_t('TEST.A_WEG_HTTP'));
        }
    }
    /* G4 (seit 0.9.44): hat der letzte Verbindungsversuch eine Umleitung auf https getroffen? Der Dienst schreibt
     * dann UMLEITUNG_TEXT aus bin/dashboard_dienst.py nach zustand.json; die Zeile steht nur in diesem Fall. */
    $zst = db_zustand();
    if (isset($zst['ok'], $zst['fehler']) && (int) $zst['ok'] === 0 && is_string($zst['fehler'])
            && strpos($zst['fehler'], '(Umleitung auf https)') !== false) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_UMLEITUNG'), db_e(db_t('TEST.A_UMLEITUNG')));
    }

    $seiten = db_seiten();
    $kacheln = 0;
    foreach ($seiten as $x) { $kacheln += count(isset($x['kacheln']) ? $x['kacheln'] : array()); }
    if (!$seiten) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_SEITEN'), db_t('TEST.A_KEINE_SEITEN'));
    } else {
        $zeilen[] = db_pruefzeile($kacheln > 0 ? 1 : 0, db_t('TEST.F_SEITEN'),
            sprintf(db_t('TEST.A_SEITEN'), count($seiten), $kacheln));
    }

    // Kacheln, deren Baustein nicht mehr existiert
    $bekannt = array();
    foreach ($b as $x) { $bekannt[$x['uuid']] = 1; }
    $verwaist = 0;
    foreach ($seiten as $x) {
        foreach ((isset($x['kacheln']) ? $x['kacheln'] : array()) as $k) {
            if (!is_array($k)) { continue; }
            // Eine Szene haengt an keinem einzelnen Baustein und traegt
            // deshalb bewusst KEINE UUID (htmlauth/index.php legt sie mit
            // uuid: '' an und erzwingt das beim Speichern noch einmal). Bis
            // 0.9.12 fehlte diese Zeile: jede Szene zaehlte als verwaist,
            // und der Reiter Test meldete "n Kacheln zeigen ins Leere.
            // Meist wurde der Baustein in Loxone Config umbenannt oder
            // geloescht" - bei vier Szenen viermal, ohne dass eine einzige
            // davon defekt war. Der Designer wusste es besser als die
            // Pruefung, die ihn pruefen soll.
            if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'szene') { continue; }
            // 0.9.49: die Kachel Abfahrt haengt ebenso an keinem Baustein (uuid '').
            if ((string) (isset($k['kachel']) ? $k['kachel'] : '') === 'abfahrt') { continue; }
            // 0.9.50: die Kachel Textbefehl ebenso.
            if (in_array((string) (isset($k['kachel']) ? $k['kachel'] : ''), array('textbefehl', 'schaubild'), true)) { continue; }
            $uuid = (string) (isset($k['uuid']) ? $k['uuid'] : '');
            if ($uuid === '' || !isset($bekannt[$uuid])) { $verwaist++; }
        }
    }
    if ($b) {
        $zeilen[] = db_pruefzeile($verwaist === 0 ? 1 : 0, db_t('TEST.F_VERWAIST'),
            $verwaist === 0 ? db_t('TEST.A_KEINE_VERWAIST')
                            : sprintf(db_t('TEST.A_VERWAIST'), $verwaist));
    }

    $zeilen[] = db_pruefzeile(!empty($cfg['steuerung_ein']) ? 1 : -1, db_t('TEST.F_STEUERUNG'),
        !empty($cfg['steuerung_ein']) ? db_t('TEST.A_STEUERUNG_EIN') : db_t('TEST.A_STEUERUNG_AUS'));

    // Der Miniserver selbst - Seriennummer und Projektname stehen in der
    // Struktur und wurden bis 0.9.5 nirgends gezeigt.
    $z = db_zustand();
    $msinfo = isset($z['msinfo']) && is_array($z['msinfo']) ? $z['msinfo']
            : (isset($s['msinfo']) && is_array($s['msinfo']) ? $s['msinfo'] : array());
    if ($msinfo) {
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_MSINFO'),
            db_e(trim((isset($msinfo['msName']) ? $msinfo['msName'] : '?')
                 . ' · ' . (isset($msinfo['projectName']) ? $msinfo['projectName'] : '?')
                 . ' · ' . (isset($msinfo['serialNr']) ? $msinfo['serialNr'] : '?'))));
    }

    // Welche Ereignistabellen ankommen. Sie zu verschweigen waere ein blinder
    // Fleck - deshalb steht die Zeile da, sobald der Dienst einmal lief,
    // auch mit lauter Nullen. Vor dem ersten Lauf (oder bei einer
    // zustand.json aus 0.9.12) fehlt das Feld und die Zeile entfaellt -
    // nichts zu sagen ist besser, als eine Null zu behaupten.
    //
    // Bis 0.9.12 hing sie an 'wetter oder tageszeit' aus einem Feld namens
    // 'uebergangen', dessen beide Zaehler seit 0.9.6 nie mehr erhoeht wurden
    // (die Tabellen werden seither ausgewertet). Die Zeile war damit
    // unerreichbar, und ihr Text behauptete, Wetter und Tageszeit wuerden
    // "bewusst nicht ausgewertet" - waehrend zwei Kacheln genau daraus leben.
    $tab = isset($z['tabellen']) && is_array($z['tabellen']) ? $z['tabellen'] : array();
    if ($tab) {
        $zeilen[] = db_pruefzeile(-1, db_t('TEST.F_TABELLEN'),
            sprintf(db_t('TEST.A_TABELLEN'),
                    (int) (isset($tab['wetter']) ? $tab['wetter'] : 0),
                    (int) (isset($tab['tageszeit']) ? $tab['tageszeit'] : 0),
                    (int) (isset($tab['bindatei']) ? $tab['bindatei'] : 0)));
    }

    // Die Vorgabewerte der Oberflaeche und die des Dienstes muessen
    // uebereinstimmen. Ein Kommentar, der das nur behauptet, ist eine
    // Absichtserklaerung - bis 0.9.5 fehlte 'haptik' auf der Python-Seite.
    $py = db_paths()['bindir'] . '/dashboard_dienst.py';
    if (is_file($py)) {
        $roh = (string) @file_get_contents($py);
        if (preg_match('/VORGABEN\s*=\s*\{(.*?)\n\}/s', $roh, $m)) {
            preg_match_all('/"([a-z_]+)"\s*:/', $m[1], $t);
            $dort = array_values($t[1]);
            $hier = array_keys(db_vorgaben());
            $fehlt = array_merge(array_diff($hier, $dort), array_diff($dort, $hier));
            $zeilen[] = db_pruefzeile($fehlt ? 0 : 1, db_t('TEST.F_VORGABEN'),
                $fehlt ? sprintf(db_t('TEST.A_VORGABEN_FEHL'), db_e(implode(', ', $fehlt)))
                       : sprintf(db_t('TEST.A_VORGABEN'), count($hier)));
        } else {
            $zeilen[] = db_pruefzeile(0, db_t('TEST.F_VORGABEN'),
                sprintf(db_t('TEST.A_DATEI_UNLESBAR'), db_e($py)));
        }
    } else {
        /* O10: eine fehlende Datei nennt sich selbst - bis 0.9.25 entfiel die
         * Zeile dann spurlos (14 statt 15 Zeilen, gemessen). */
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_VORGABEN'), sprintf(db_t('TEST.A_DATEI_FEHLT'), db_e($py)));
    }

    // Jede Kachel, die eine Seite benutzt, muss es in tafel.php auch geben -
    // sonst faellt sie stumm auf die generische Liste zurueck.
    $tafel = dirname(__DIR__) . '/html/tafel.php';
    if (!is_file($tafel)) { $tafel = db_paths()['home'] . '/webfrontend/html/plugins/'
                                   . db_paths()['plugin'] . '/tafel.php'; }
    if (is_file($tafel)) {
        $roh = (string) @file_get_contents($tafel);
        preg_match_all('/BAUER\.([a-z]+)\s*=/', $roh, $m);
        $gebaut = array_flip($m[1]);
        $gebraucht = array();
        foreach (db_kacheltabelle()['typen'] as $z2) {
            $gebraucht[isset($z2['kachel']) ? $z2['kachel'] : 'generisch'] = 1;
        }
        $ohne = array_keys(array_diff_key($gebraucht, $gebaut));
        if (!$gebraucht) {
            /* O10 (Klasse 8): eine leere Menge ist kein Haken - bis 0.9.25
             * stand ohne kacheln.json "Alle 0 Kachelarten sind gebaut". */
            $zeilen[] = db_pruefzeile(0, db_t('TEST.F_KACHELN'),
                sprintf(db_t('TEST.A_KACHELN_LEER'), db_e(db_paths()['kacheln'])));
        } else {
            $zeilen[] = db_pruefzeile($ohne ? 0 : 1, db_t('TEST.F_KACHELN'),
                $ohne ? sprintf(db_t('TEST.A_KACHELN_FEHL'), db_e(implode(', ', $ohne)))
                      : sprintf(db_t('TEST.A_KACHELN'), count($gebraucht)));
        }

        /* Dasselbe fuer das Ruhebild: jede Kachelart braucht dort entweder
         * einen Kurzwert (RUHE_KURZ) oder einen ausdruecklichen Grund, warum
         * sie keinen hat (RUHE_OHNE). Ohne diese Zeile faellt beim naechsten
         * neuen Bausteintyp wieder etwas stumm heraus - und im Ruhebild
         * heisst "stumm" nicht "leer", sondern eine falsche Zahl.
         *
         * Die erste Fassung von 0.9.13 hatte fuenf Sonderfaelle und liess
         * alles Uebrige durch zahl(): ein ausgeloester Brandmelder stand als
         * "1,0" da, ein Wetterdienst als "[object Object]". */
        $ruhe_kurz = array();
        if (preg_match('/var RUHE_KURZ = \{(.*?)
\};/s', $roh, $mk)) {
            preg_match_all('/^\s{2}([a-z]+):\s*function/m', $mk[1], $m2);
            $ruhe_kurz = array_flip($m2[1]);
        }
        $ruhe_ohne = array();
        if (preg_match('/var RUHE_OHNE = \{(.*?)
\};/s', $roh, $mo)) {
            preg_match_all('/^\s{2}([a-z]+):/m', $mo[1], $m3);
            $ruhe_ohne = array_flip($m3[1]);
        }
        $ruhe_fehlt = array_keys(array_diff_key($gebraucht,
                                                $ruhe_kurz + $ruhe_ohne));
        if (!$gebraucht || !$ruhe_kurz) {
            // O10 (Klasse 8): nichts verglichen ist kein Haken.
            $zeilen[] = db_pruefzeile(0, db_t('TEST.F_RUHE_KACHELN'),
                sprintf(db_t('TEST.A_KACHELN_LEER'), db_e(!$gebraucht ? db_paths()['kacheln'] : $tafel)));
        } else {
            $zeilen[] = db_pruefzeile($ruhe_fehlt ? 0 : 1, db_t('TEST.F_RUHE_KACHELN'),
                $ruhe_fehlt
                    ? sprintf(db_t('TEST.A_RUHE_KACHELN_FEHL'), db_e(implode(', ', $ruhe_fehlt)))
                    : sprintf(db_t('TEST.A_RUHE_KACHELN'),
                              count($ruhe_kurz), count($ruhe_ohne)));
        }
    } else {
        // O10: eine fehlende Datei nennt sich selbst.
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_KACHELN'), sprintf(db_t('TEST.A_DATEI_FEHLT'), db_e($tafel)));
    }

    // Reiterleiste, Bereiche und Positivliste muessen dieselben Namen
    // fuehren. Die Leiste steht ausgeschrieben im Rumpf, damit
    // hausstandard_pruefen.py sie findet - dafuer prueft diese Zeile, dass
    // sie nicht auseinanderlaeuft. Fehlt ein Name in der Positivliste, ist
    // der Reiter sichtbar und anklickbar, springt aber nach jedem Absenden
    // zurueck auf Einstellungen.
    $ui = __DIR__ . '/index.php';
    if (is_file($ui)) {
        $roh = (string) @file_get_contents($ui);
        preg_match_all('/data-ziel="(tab-[a-z0-9]+)"/', $roh, $m1);
        preg_match_all('/id="(tab-[a-z0-9]+)"/', $roh, $m2);
        preg_match_all("/'([a-z0-9]+)'\s*=>\s*'(?:REITER\.|SCHAUBILD\.REITER)/", $roh, $m3);
        preg_match('/\^tab-\(([a-z0-9|]+)\)/', $roh, $m4);
        $leiste = array_unique($m1[1]);
        $bereiche = array_unique($m2[1]);
        $liste = array_map(function ($k) { return 'tab-' . $k; }, $m3[1]);
        $muster = isset($m4[1]) ? array_map(function ($k) { return 'tab-' . $k; },
                                            explode('|', $m4[1])) : array();
        sort($leiste); sort($bereiche); sort($liste); sort($muster);
        $gleich = ($leiste === $bereiche && $leiste === $liste && $leiste === $muster
                   && count($leiste) > 0);
        $zeilen[] = db_pruefzeile($gleich ? 1 : 0, db_t('TEST.F_REITER'),
            $gleich ? sprintf(db_t('TEST.A_REITER'), count($leiste))
                    : sprintf(db_t('TEST.A_REITER_FEHL'),
                              db_e(implode(', ', $leiste)),
                              db_e(implode(', ', $bereiche)),
                              db_e(implode(', ', $liste))));
    }

    /* O9 (Durchgang 29.09.2026): Pflichtzeilen, jede mit Kreuz, Haken oder
     * grau "nicht pruefbar". */
    // Ist die Konfiguration heil? Drei Dateien, jede streng gelesen (C12).
    $kaputt = array();
    $fehlt = array();
    foreach (array('config', 'seiten', 'geheim') as $d) {
        db_json_lesen_streng(db_paths()[$d], $lage);
        if ($lage === 'kaputt' || $lage === 'unlesbar') { $kaputt[] = db_paths()[$d]; }
        if ($lage === 'fehlt') { $fehlt[] = db_paths()[$d]; }
    }
    if ($kaputt) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_KONFIG'),
            sprintf(db_t('TEST.A_KONFIG_KAPUTT'), db_e(implode(', ', $kaputt))));
    } elseif ($fehlt) {
        $zeilen[] = db_pruefzeile(0, db_t('TEST.F_KONFIG'),
            sprintf(db_t('TEST.A_KONFIG_FEHLT'), db_e(implode(', ', $fehlt))));
    } else {
        $zeilen[] = db_pruefzeile(1, db_t('TEST.F_KONFIG'), db_t('TEST.A_KONFIG'));
    }
    /* S6 (0.9.26): der Sicherungsverlauf - Anzahl, juengster Eintrag und die
     * Rechte (Ordner 0700, Dateien 0600). Ein leerer Verlauf ist grau, kein
     * Haken (Klasse 8). */
    $zeilen[] = db_sicherungen_pruefzeile();
    /* S8 (0.9.26): Symbole aus LoxoneIcons - Quelle, Anzahl, und ob jede
     * Kachel mit Symbol ihre Datei findet. */
    $zeilen[] = db_symbole_pruefzeile();
    /* Tafel-1 (Verbesserungsbau 30.09.2026): Tafeln ueber MQTT - verbunden,
     * getrennt, still, oder aus. Faellt der Weg aus, sagt die Zeile, dass
     * der virtuelle Ausgang weiter wirkt (Rahmen, D-Punkte). */
    $zeilen[] = db_tafel_mqtt_pruefzeile();
    /* 0.9.49: Haus-Themen fuer die Kachel Abfahrt - aus, frisch, schweigt oder nie, mit Lage der Sitzung und
     * Alter des Zaehlers. */
    $zeilen[] = db_haus_pruefzeile();
    /* 0.9.50: Textbefehle ueber Alexa NG - aus, Alexa NG fehlt, Token fehlt, ausgeschaltet oder n freigegeben; loest
     * nichts aus. */
    $zeilen[] = db_textbefehl_pruefzeile();
    $zeilen[] = db_sbkachel_pruefzeile();
    list($sb_ok, $sb_satz) = schaubild_pruefzeile(require __DIR__ . '/schaubild_linie.php');
    $zeilen[] = db_pruefzeile($sb_ok ? 1 : 0, db_t('SCHAUBILD.PRUEFUNG'), db_e($sb_satz));
    /* Gruppe 12 (0.9.37, Entwurf 3.5): Zustand ueber MQTT, Regel PHP = Python, Namen, Abo-Datei, Praefix,
     * Befehlsbruecke (laeuft? eingerichtet?), Namensfilter, Vorlage MQTT-Befehle, Loxone-Abruf ueber HTTP. */
    foreach (array(array('MQTT.F_WERTE', db_pruef_status_mqtt($cfg)),
                   array('MQTT.F_GLEICH', db_pruef_status_gleich($cfg)),
                   array('MQTT.F_NAMEN', db_pruef_namen($cfg)),
                   array('MQTT.F_ABO', db_pruef_abo($cfg)),
                   array('MQTT.F_V2_HAKEN', db_v2_haken_zeile($cfg)),  // Nachtwelle N8 (0.9.38)
                   array('MQTT.F_PRAEFIX', db_pruef_praefix($cfg)),
                   array('HAUSBEREICH.F_TEST', db_pruef_praefix_haus($cfg)),   // 0.9.52, Regeln/07
                   array('BEFEHL.F_BRUECKE', db_pruef_bruecke($cfg)),
                   array('BEFEHL.F_EINRICHTUNG', db_pruef_bruecke_einrichtung($cfg)),
                   array('MQTT.F_FILTER', db_pruef_namensfilter()),
                   array('MQTT.F_VORLAGE', db_pruef_vorlage_mqtt($cfg)),
                   array('MQTT.F_ABRUF', db_pruef_loxone_abruf($cfg)),
                   array('TEST.F_TAFELN', db_pruef_tafeln()),  // 0.9.39
                   array('TEST.F_WACH', db_pruef_wachhalten()),
                   array('TEST.F_ANSAGE', db_pruef_ansagen())) as $db_pz) {     // 0.9.40
        $zeilen[] = db_pruefzeile($db_pz[1][0], db_t($db_pz[0]), $db_pz[1][1]);
    }
    // Antwortet der eigene Endpunkt? Ein echter Aufruf, drei Ausgaenge.
    list($st, $text) = db_endpunkt_probe(db_token_soll(db_config()));
    $zeilen[] = db_pruefzeile($st, db_t('TEST.F_ENDPUNKT'), $text);
    // Tragen alle POST-Formulare das Merkmal? Gezaehlt am gerenderten HTML;
    // index.php ersetzt diesen Platzhalter, sobald die Seite fertig ist.
    $zeilen[] = '<!--DB_FORMMERKMAL-->';

    return $zeilen;
}

/** S6 (0.9.26): die Pruefzeile "Sicherungsverlauf".
 * Haken: Eintraege da, hoechstens DB_SICHERUNGEN_MAX, Ordner 0700 und jede
 * Datei 0600. Kreuz: zu viele Eintraege, falsche Rechte (mit Namen), ein
 * Verweis statt des Ordners. Grau: noch nichts da, oder die Rechte sind auf
 * diesem System nicht messbar (Windows, NTFS). Alle Maengel stehen
 * zusammen in der Zeile, nicht nur der erste. */
function db_sicherungen_pruefzeile()
{
    $o = db_paths()['sicherungen'];
    $frage = db_t('TEST.F_SVL');
    clearstatcache(true);
    if (is_link($o)) {
        return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_SVL_VERWEIS'), db_e($o)));
    }
    if (!is_dir($o)) {
        return db_pruefzeile(-1, $frage, sprintf(db_t('TEST.A_SVL_KEIN_ORDNER'), db_e($o)));
    }
    $liste = db_sicherungen_liste();
    // Was sonst im Ordner liegt (ausser Eintraegen und der Sperrdatei), wird
    // gezaehlt und genannt, aber nicht angefasst.
    $bekannt = array('.' => 1, '..' => 1, '.sperre' => 1);
    foreach ($liste as $z) { $bekannt[$z['name']] = 1; }
    $fremd = 0;
    $namen = @scandir($o);
    foreach (is_array($namen) ? $namen : array() as $n) {
        if (!isset($bekannt[$n])) { $fremd++; }
    }
    $zusatz = $fremd ? ' ' . sprintf(db_t('TEST.A_SVL_FREMD'), $fremd) : '';
    if (!$liste) {
        return db_pruefzeile(-1, $frage, sprintf(db_t('TEST.A_SVL_LEER'), db_e($o)) . $zusatz);
    }
    $j = $liste[0];
    $jung = db_e(db_sicherungen_zeit($j) . ', ' . db_sicherungen_anlass($j));
    $maengel = array();
    if (count($liste) > DB_SICHERUNGEN_MAX) {
        $maengel[] = sprintf(db_t('TEST.A_SVL_ZUVIEL'), count($liste), DB_SICHERUNGEN_MAX);
    }
    if (DIRECTORY_SEPARATOR === '\\') {
        if ($maengel) {
            return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_SVL_STAND'), count($liste), DB_SICHERUNGEN_MAX, $jung)
                                            . ' ' . implode(' ', $maengel) . $zusatz);
        }
        return db_pruefzeile(-1, $frage, sprintf(db_t('TEST.A_SVL_RECHTE_NICHT_MESSBAR'),
                                                 count($liste), DB_SICHERUNGEN_MAX, $jung) . $zusatz);
    }
    $falsch = array();
    $ro = (int) @fileperms($o) & 0777;
    if ($ro !== 0700) { $falsch[] = basename($o) . '/ ' . sprintf('%04o', $ro); }
    foreach ($liste as $z) {
        if ($z['rechte'] !== 0600) { $falsch[] = $z['name'] . ' ' . sprintf('%04o', $z['rechte']); }
    }
    if ($falsch) {
        $maengel[] = sprintf(db_t('TEST.A_SVL_RECHTE'), db_e(implode(', ', $falsch)));
    }
    if ($maengel) {
        return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_SVL_STAND'), count($liste), DB_SICHERUNGEN_MAX, $jung)
                                        . ' ' . implode(' ', $maengel) . $zusatz);
    }
    return db_pruefzeile(1, $frage, sprintf(db_t('TEST.A_SVL'), count($liste), DB_SICHERUNGEN_MAX, $jung) . $zusatz);
}

/** S8 (0.9.26): Pruefzeile "Symbole aus LoxoneIcons". Haken: Symbole da, und
 * jede Kachel mit Symbol findet ihre Datei. Kreuz: eine Kachel traegt ein
 * Symbol, das es nicht (mehr) gibt - die Tafel zeigt dort keines. Grau:
 * LoxoneIcons fehlt oder hat noch nichts geladen, und keine Kachel braucht
 * ein Symbol. */
function db_symbole_pruefzeile()
{
    $frage = db_t('TEST.F_SYMBOLE');
    list($o, $lage) = db_symbol_ordner();
    $mit = 0;
    $fehlt = array();
    foreach (db_seiten() as $s) {
        foreach ((is_array($s) && isset($s['kacheln']) && is_array($s['kacheln'])) ? $s['kacheln'] : array() as $k) {
            $sy = (is_array($k) && isset($k['symbol']) && is_string($k['symbol'])) ? $k['symbol'] : '';
            if ($sy === '') { continue; }
            $mit++;
            if (db_symbol_pfad($sy) === null) { $fehlt[$sy] = 1; }
        }
    }
    $liste = db_symbol_liste();
    if ($lage !== 'ok' || !$liste) {
        $text = db_t($lage === 'kein_plugin' ? 'TEST.A_SYMBOLE_KEIN_PLUGIN' : 'TEST.A_SYMBOLE_KEINE');
        if ($mit) {
            return db_pruefzeile(0, $frage, $text . ' ' . sprintf(db_t('TEST.A_SYMBOLE_OHNE_QUELLE'), $mit));
        }
        return db_pruefzeile(-1, $frage, $text);
    }
    if ($fehlt) {
        return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_SYMBOLE_FEHLEN'), count($fehlt),
                                                db_e(implode(', ', array_keys($fehlt)))));
    }
    return db_pruefzeile(1, $frage, sprintf(db_t('TEST.A_SYMBOLE'), count($liste), db_e($o), $mit));
}

/** Tafel-1: die Pruefzeile "Tafeln ueber MQTT". Grau: aus. Haken: der
 * Dienst meldet vor hoechstens 180 s "verbunden" mit dem eingestellten
 * Praefix. Kreuz: Dienst angehalten, Stand fehlt oder ist alt, der Dienst
 * arbeitet noch mit anderen Einstellungen, oder der Broker ist nicht zu
 * erreichen - jeweils mit dem Satz, dass der virtuelle Ausgang weiter wirkt. */
function db_tafel_mqtt_pruefzeile()
{
    $frage = db_t('TEST.F_TAFEL_MQTT');
    $cfg = db_config();
    if (empty($cfg['tafel_mqtt'])) {
        return db_pruefzeile(-1, $frage, db_t('TEST.A_TAFEL_MQTT_AUS'));
    }
    $rueck = ' ' . db_t('TEST.A_TAFEL_MQTT_RUECKFALL');
    if (db_dienst_pid() <= 0) {
        return db_pruefzeile(0, $frage, db_t('TEST.A_TAFEL_MQTT_KEIN_DIENST') . $rueck);
    }
    $st = db_tafel_mqtt_stand();
    $ts = (isset($st['ts']) && is_numeric($st['ts'])) ? (int) $st['ts'] : 0;
    $alter = time() - $ts;
    if ($ts <= 0 || $alter < 0 || $alter > 180) {
        return db_pruefzeile(0, $frage, db_t('TEST.A_TAFEL_MQTT_STILL') . $rueck);
    }
    $lage = isset($st['lage']) && is_string($st['lage']) ? $st['lage'] : '';
    $praefix = isset($st['praefix']) && is_string($st['praefix']) ? $st['praefix'] : '';
    if ($lage === 'aus' || $praefix !== (string) $cfg['tafel_mqtt_praefix']) {
        return db_pruefzeile(0, $frage, db_t('TEST.A_TAFEL_MQTT_NEUSTART') . $rueck);
    }
    $zahl = function ($k) use ($st) { return (isset($st[$k]) && is_numeric($st[$k])) ? (int) $st[$k] : 0; };
    if ($lage === 'verbunden') {
        return db_pruefzeile(1, $frage, sprintf(db_t('TEST.A_TAFEL_MQTT'),
            db_e(isset($st['broker']) ? (string) $st['broker'] : '?'),
            db_e(implode(', ', db_tafel_mqtt_themen($praefix))),
            $zahl('befehle'), $zahl('verworfen'), $zahl('retained')));
    }
    return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_TAFEL_MQTT_GETRENNT'), db_e($lage),
        db_e(isset($st['grund']) && is_string($st['grund']) ? $st['grund'] : '')) . $rueck);
}

/** 0.9.49: Pruefzeile "Haus-Themen fuer die Abfahrts-Kachel". Grau: aus (es laeuft kein Leser). Haken: der Leser
 * ist verbunden, und der Zaehler des Abfahrts-Assistenten kam vor hoechstens DB_HAUS_FRIST s live mit neuem Wert.
 * Kreuz: Dienst laeuft nicht, Stand fehlt oder ist aelter als 180 s, der Dienst laeuft noch ohne Leser (Neustart),
 * keine Verbindung zum Broker, oder die Quelle schweigt bzw. kam nie live. Die Frische rechnet db_haus_lage() mit
 * der Uhr des LoxBerry, dieselbe Regel wie die Kachel. */
function db_haus_pruefzeile()
{
    $frage = db_t('TEST.F_HAUS');
    $cfg = db_config();
    if (empty($cfg['haus_abfahrt_ein'])) {
        return db_pruefzeile(-1, $frage, db_t('TEST.A_HAUS_AUS'));
    }
    if (db_dienst_pid() <= 0) {
        return db_pruefzeile(0, $frage, db_t('TEST.A_HAUS_KEIN_DIENST'));
    }
    $st = db_haus_stand();
    $jetzt = time();
    $ts = (isset($st['ts']) && is_int($st['ts'])) ? $st['ts'] : 0;
    $alter = $jetzt - $ts;
    if ($ts <= 0 || $alter < 0 || $alter > 180) {
        return db_pruefzeile(0, $frage, db_t('TEST.A_HAUS_STILL'));
    }
    $lage = isset($st['lage']) && is_string($st['lage']) ? $st['lage'] : '';
    if ($lage === 'aus') {
        return db_pruefzeile(0, $frage, db_t('TEST.A_HAUS_NEUSTART'));
    }
    $broker = db_e(isset($st['broker']) && is_string($st['broker']) ? $st['broker'] : '?');
    if ($lage !== 'verbunden') {
        return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_HAUS_GETRENNT'), db_e($lage),
            db_e(isset($st['grund']) && is_string($st['grund']) ? $st['grund'] : '')));
    }
    $quellen = isset($st['quellen']) && is_array($st['quellen']) ? $st['quellen'] : array();
    $fz = isset($quellen['fahrzeug']) && is_array($quellen['fahrzeug']) ? $quellen['fahrzeug'] : array();
    $fzt = array();
    foreach ($fz as $name => $fq) {
        list($fl, $fa) = db_haus_lage($fq, $jetzt);
        $fzt[] = db_e((string) $name) . ' ' . db_e(db_t('TEST.A_HAUS_FZ_' . strtoupper($fl)))
               . ($fl === 'nie' ? '' : ' (' . (int) $fa . ' s)');
    }
    $fztext = $fzt ? sprintf(db_t('TEST.A_HAUS_FAHRZEUGE'), implode(', ', $fzt)) : db_t('TEST.A_HAUS_KEINE_FAHRZEUGE');
    $q = isset($quellen['abfahrt']) ? $quellen['abfahrt'] : null;
    list($ql, $qa) = db_haus_lage($q, $jetzt);
    if ($ql === 'frisch') {
        return db_pruefzeile(1, $frage, sprintf(db_t('TEST.A_HAUS_FRISCH'), $broker,
            db_e(isset($q['zaehler']) && is_string($q['zaehler']) ? $q['zaehler'] : '?'), $qa, DB_HAUS_FRIST) . ' ' . $fztext);
    }
    if ($ql === 'schweigt') {
        return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_HAUS_SCHWEIGT'), $broker,
            db_e(db_haus_zeit((int) $q['seit'], $jetzt)), $qa, DB_HAUS_FRIST) . ' ' . $fztext);
    }
    return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_HAUS_NIE'), $broker) . ' ' . $fztext);
}

/** 0.9.50: Pruefzeile "Textbefehle ueber Alexa NG". Grau: der Haken hier ist aus. Kreuz: Alexa NG fehlt, ist unlesbar,
 * hat kein Aktionstoken, ist ausgeschaltet, nimmt keine Textbefehle an, gibt keinen frei, oder eine gespeicherte Kachel
 * nennt einen Namen, den Alexa NG nicht freigibt. Haken: n freigegeben. Loest nichts aus und sendet nichts - sie liest
 * nur die Dateien von Alexa NG (db_alexa_lage()); das Token erscheint nie. */
function db_textbefehl_pruefzeile()
{
    $frage = db_t('TEST.F_TEXTBEFEHL');
    if (empty(db_config()['alexa_textbefehl_ein'])) { return db_pruefzeile(-1, $frage, db_t('TEST.A_TB_AUS')); }
    $al = db_alexa_lage();
    if ($al['lage'] === 'fehlt') { return db_pruefzeile(0, $frage, db_t('TEST.A_TB_FEHLT')); }
    if ($al['lage'] !== 'ok') { return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_TB_KAPUTT'), db_e($al['ordner']))); }
    if ($al['token'] === '') { return db_pruefzeile(0, $frage, db_t('TEST.A_TB_KEIN_TOKEN')); }
    if (!$al['aktiv']) { return db_pruefzeile(0, $frage, db_t('TEST.A_TB_PLUGIN_AUS')); }
    if (!$al['ein']) { return db_pruefzeile(0, $frage, db_t('TEST.A_TB_ALEXA_AUS')); }
    if (!$al['frei']) {
        return db_pruefzeile(0, $frage, db_t($al['frei_gut'] ? 'TEST.A_TB_KEINE_FREIGABE' : 'TEST.A_TB_FREIGABE_KAPUTT'));
    }
    $n = 0;
    $fremd = array();
    foreach (db_seiten() as $s) {
        if (!is_array($s) || !isset($s['kacheln']) || !is_array($s['kacheln'])) { continue; }
        foreach ($s['kacheln'] as $k) {
            if (!is_array($k) || (string) (isset($k['kachel']) ? $k['kachel'] : '') !== 'textbefehl') { continue; }
            $n++;
            $nm = (isset($k['textbefehl']) && is_string($k['textbefehl'])) ? $k['textbefehl'] : '';
            if (!isset($al['frei'][$nm]) && !in_array($nm, $fremd, true)) { $fremd[] = $nm; }
        }
    }
    if ($fremd) {
        return db_pruefzeile(0, $frage, sprintf(db_t('TEST.A_TB_KACHEL_NICHT_FREI'), db_e(implode(', ', $fremd))));
    }
    return db_pruefzeile(1, $frage, sprintf(db_t('TEST.A_TB_OK'), count($al['frei']), db_e($al['ordner']), $n,
        $al['geraete'] === null ? db_t('TEST.A_TB_OHNE_GERAETE') : sprintf(db_t('TEST.A_TB_GERAETE'), count($al['geraete'])),
        db_e($al['standard'] !== '' ? $al['standard'] : '–')));
}

/** Jede Kachel Schaubild: ist das Plugin da, antwortet es, gibt es das gewaehlte Bild? */
function db_sbkachel_pruefzeile()
{
    $n = 0;
    $fehl = array();
    foreach (db_seiten() as $s) {
        foreach (is_array($s) && isset($s['kacheln']) && is_array($s['kacheln']) ? $s['kacheln'] : array() as $k) {
            if (!is_array($k) || !isset($k['kachel']) || $k['kachel'] !== 'schaubild') { continue; }
            $n++;
            $d = db_sb_kachel($k)[1];
            if (empty($d['ok'])) { $fehl[] = (isset($k['quelle']) && is_string($k['quelle']) ? $k['quelle'] : '?') . ' (' . $d['meldung'] . ')'; }
        }
    }
    $q = count(db_sb_quellen());
    if ($n === 0) { return db_pruefzeile(-1, db_t('SBKACHEL.F_TEST'), sprintf(db_t('SBKACHEL.A_KEINE'), $q)); }
    return db_pruefzeile($fehl ? 0 : 1, db_t('SBKACHEL.F_TEST'), $fehl ? sprintf(db_t('SBKACHEL.A_FEHL'), db_e(implode('; ', $fehl))) : sprintf(db_t('SBKACHEL.A_OK'), $n, $q));
}

function db_pruefungen_html()
{
    $zeilen = db_pruefungen();
    // Eine Pruefung ohne Fundstellen ist kein Nachweis, sondern ein blinder
    // Fleck. Deshalb sagt die Tabelle, WIE VIELE Stellen sie angesehen hat.
    return '<table class="sm-tabelle"><tr><th>&nbsp;</th><th>' . db_e(db_t('TEST.T_FRAGE'))
         . '</th><th>' . db_e(db_t('TEST.T_BEFUND')) . '</th></tr>'
         . implode('', $zeilen) . '</table>'
         . '<p class="sm-hilfe">' . sprintf(db_e(db_t('TEST.ANZAHL')), count($zeilen)) . '</p>';
}

/** Die Knoepfe des Reiters Test. Rueckgabe: array(stand, Text). */
function db_test_aktion($was)
{
    if ($was === 'status') {
        // H8 (Durchgang 29.09.2026): dieselbe Zeile wie der Endpunkt, aus
        // db_status_felder() - bis 0.9.25 eine eigene Abschrift.
        return array(1, db_status_zeile());
    }
    if ($was === 'roh') {
        $a = db_abbild();
        if (!$a) { return array(0, db_t('TEST.M_KEIN_ABBILD')); }
        return array(1, json_encode($a, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    return array(0, db_t('TEST.M_UNBEKANNT'));
}
