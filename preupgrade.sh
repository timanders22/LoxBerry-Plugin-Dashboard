#!/bin/bash
# Dashboard-Designer - preupgrade
# Aufruf: <ZUFALLSKENNUNG> <NAME> <FOLDER> <VERSION> <BASEFOLDER> <TEMPFOLDER>
# ACHTUNG: $1 ist NICHT der Arbeitsordner, sondern eine zehnstellige
# Zufallskennung. Gearbeitet wird deshalb mit $3 und $5. Bis 0.9.12 stand
# hier die falsche Reihenfolge - folgenlos, weil keines der Skripte $1
# benutzt, aber uninstall/uninstall schrieb es im selben Plugin richtig hin.
#
# Gesichert werden Konfiguration UND das gepflegte Dashboard. Die Kacheln von
# Hand zu ordnen kostet einen Abend - das darf eine Aktualisierung nicht
# kosten.
# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

ARGV3=$3
ARGV5=$5
PFOLDER="${ARGV3:-dashboard}"
# D6 (0.9.37): der Ordnername darf keinen Pfadtrenner und kein ".." tragen - dieselbe Schranke wie in
# preinstall.sh, direkt hinter der Ordnerbestimmung (plugininstall.pl laesst ohnehin nur [A-Za-z0-9_-] zu;
# ein Handaufruf mit "../<anderes>" traf bis 0.9.36 die Zweitschriften eines fremden Plugins).
case "$PFOLDER" in
    ''|*/*|*..*) echo "<FAIL> preupgrade: unzulaessiger Ordnername '$PFOLDER' - es wurde nichts gesichert."; exit 2 ;;
esac
BASE="${ARGV5:-$LBHOMEDIR}"

# Aufwaerts suchen, bis ein Verzeichnis gefunden ist, das nachweislich eine
# LoxBerry-Wurzel IST. Bis 0.9.12 fehlte diese Pruefung hier als einzigem der
# vier Skripte - und ausgerechnet preupgrade ist das EINZIGE Rettungsfenster:
# was hier nicht herausgetragen wird, loescht purge_installation gleich
# darauf. Eine Erfolgsmeldung ohne Wirkung ist hier teurer als anderswo.
#
# Drittes Merkmal ist config/system/general.json: ein LoxBerry hat sie immer,
# ein Rest aus Pruefstaenden nie (Regeln/06). Ohne sie legte dieses Skript in
# einem fremden Baum mit config/plugins und data/plugins die Marke und die
# Zweitschriften an und meldete Erfolg (gemessen am 18.09.2026 in WSL,
# Pruefung-Dashboard-0.9.24, Fall F3).
lb_wurzel_suchen() {
    v=$(cd "$(dirname "$(readlink -f "$0")")" 2>/dev/null && pwd)
    i=0
    while [ -n "$v" ] && [ "$v" != "/" ] && [ $i -lt 8 ]; do
        if [ -d "$v/config/plugins" ] && [ -d "$v/data/plugins" ] \
           && [ -f "$v/config/system/general.json" ]; then
            echo "$v"; return 0
        fi
        v=$(dirname "$v"); i=$((i + 1))
    done
    return 1
}
if [ -z "$BASE" ] || [ ! -d "$BASE" ]; then
    BASE=$(lb_wurzel_suchen)
fi
if [ -z "$BASE" ] || [ ! -d "$BASE" ]; then
    echo "<FAIL> Kein LoxBerry-Wurzelverzeichnis gefunden - es wurde NICHTS gesichert."
    echo "<FAIL> Konfiguration, Dashboards und Zugangsdaten gehen bei diesem Update"
    echo "<FAIL> verloren. Das Update wird abgebrochen."
    exit 2
fi

# ---------- Zuerst die Marke "Aktualisierung laeuft" ----------
#
# Sie steht VOR allem anderen, sobald die Wurzel feststeht, damit sie auch
# dann liegt, wenn weiter unten etwas schiefgeht. Zwischen diesem Skript und
# postinstall.sh liegt die Upgrade-Luecke: config/plugins/<ordner>/ und
# data/plugins/<ordner>/ sind abgeraeumt, die neuen Dateien liegen schon bereit
# (Regeln/06, am Geraet am 08.09.2026 knapp eine Minute gemessen).
#
# Gemessen am 18.09.2026 in WSL (Pruefung-Dashboard-0.9.23):
#   Fall L1  Der Minutentakt startet in der Luecke nichts - er verlangt
#            soll_laufen, und das ist mit dem Datenordner weg.
#   Fall L2  Ein Seitenaufruf der Oberflaeche in der Luecke legte
#            dashboard.json mit einem NEUEN Aktionstoken an; postinstall.sh
#            sah darin Inhalt, spielte die Sicherung nicht zurueck und loeschte
#            sie. Aktionstoken und Einstellungen waren danach fort.
#   Fall L3  Der Knopf "Dienst starten" startete in der Luecke einen Dienst,
#            der vor dem Update bewusst angehalten war - er lief danach weiter.
# Die Marke sperrt beides: bin/dienst.sh startet nicht, und die Oberflaeche
# zeigt nur einen Hinweis (webfrontend/htmlauth/index.php).
#
# Sie liegt NEBEN dem Datenordner - darin loeschte purge_installation sie mit.
# Inhalt ist die Unixzeit; sie gilt hoechstens eine Stunde.
mkdir -p "$BASE/data/plugins" 2>/dev/null
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
# I3 (Durchgang 29.09.2026, Entscheidung 1, letzter Satz): Liegt die Marke
# schon, wurde ein Update zwischen preupgrade und postinstall abgebrochen -
# dessen Sicherungen sind die einzige Abschrift und bleiben. Liegt sie NICHT,
# stammen vorhandene Sicherungen aus einem frueheren Vorgang und gehen vor dem
# neuen Sichern nach .alt. Gemessen vorher (Installer-Pruefer): Fall E2 spielte
# ein Token aus einem frueheren Vorgang ein; Fall E3 liess einen bewusst
# angehaltenen Dienst nach dem Update wieder laufen (lief_vorher von damals).
if [ ! -f "$MARKE" ]; then
    DB_ALT=""
    for ZIEL in "$BASE/config/plugins/$PFOLDER".backup.dashboard.json \
                "$BASE/config/plugins/$PFOLDER".backup.seiten.json \
                "$BASE/config/plugins/$PFOLDER".backup.zugang.json \
                "$BASE/data/plugins/$PFOLDER.upgrade_sicherung"; do
        [ -e "$ZIEL" ] || continue
        rm -rf "${ZIEL:?}.alt" 2>/dev/null
        mv -f "$ZIEL" "$ZIEL.alt" 2>/dev/null && DB_ALT="$DB_ALT $ZIEL.alt"
    done
    for A in "$BASE/config/plugins/$PFOLDER".backup.dashboard.json.alt \
             "$BASE/config/plugins/$PFOLDER".backup.seiten.json.alt \
             "$BASE/config/plugins/$PFOLDER".backup.zugang.json.alt; do
        [ -f "$A" ] && chmod 600 "$A" 2>/dev/null
    done
    [ -n "$DB_ALT" ] && echo "<WARNING> Sicherungen eines frueheren Vorgangs werden nicht eingespielt, beiseitegelegt:$DB_ALT"
fi
date +%s > "$MARKE" 2>/dev/null
if [ -s "$MARKE" ]; then
    echo "<OK> Dienststart und Oberflaeche bis zum Ende der Aktualisierung gesperrt."
else
    # 05.11.2026: ohne Marke haelt die Installation das Update fuer eine Neuinstallation und legt die Einstellungen beiseite; bis hierher nur eine Warnung.
    rm -f "$MARKE" 2>/dev/null
    echo "<FAIL> Die Marke $MARKE liess sich nicht anlegen - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt unveraendert installiert."
    exit 2
fi
# ---------- Update-Schutz (05.11.2026, Bauart Govee 0.9.34) ----------
# plugininstall.pl bricht nur bei Rueckgabewert >1 vor purge_installation ab. Die Kopie entsteht als <Ziel>.neu.<pid>, traegt 0600,
# BEVOR Inhalt hineinkommt, wird mit cmp verglichen und erst dann per mv an ihren Platz gestellt: eine heile Sicherung bleibt heil.
ZS_FEHL=""
zs_hinlegen() {   # $1 Quelle, $2 Ziel
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if { : > "$zs_neu"; } 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}
zs_sichere() {   # $1 Quelle, $2 Ziel: fehlt die Datei oder ist sie leer, ist ein Fehlschlag keiner
    [ -f "$1" ] || return 0
    zs_hinlegen "$1" "$2" && return 0
    [ -s "$1" ] || return 1
    echo "<WARNING> $(basename "$1") liess sich nicht sichern ($2)."
    ZS_FEHL="$ZS_FEHL $(basename "$1")"
    return 1
}
zs_schluss() {   # Fehlschlag gesammelt: Marke weg, Abbruch vor purge_installation
    [ -n "$ZS_FEHL" ] || return 0
    echo "<FAIL> Nicht gesichert:$ZS_FEHL - die Aktualisierung wird abgebrochen, damit der Purge die Originale nicht loescht."
    echo "<FAIL> Die bisherige Fassung bleibt installiert. Bitte Platz und Rechte unter config/plugins und data/plugins pruefen."
    rm -f "$MARKE" 2>/dev/null
    [ "$LIEF_VORHER" = "1" ] && : > "$BASE/data/plugins/$PFOLDER/soll_laufen"
    exit 2
}

# ---------- Die Befehlsbruecke anhalten (seit 0.9.37, Gruppe 12) ----------
# NACH der Marke: befehlsbruecke.sh start und der Waechter pruefen dieselbe Marke und starten nicht, solange sie
# liegt. Beim Umstieg von 0.9.36 und aelter gibt es die Bruecke noch nicht - dann nichts. Den Neustart besorgt der
# Waechter in cron.01min binnen einer Minute nach dem Update (nur mit "Befehle ueber MQTT annehmen").
DB_BB="$BASE/bin/plugins/$PFOLDER/befehlsbruecke.sh"
if [ -f "$DB_BB" ] && command -v bash >/dev/null 2>&1; then
    DB_BB_AUS=$(timeout 40 bash "$DB_BB" stop 2>&1 | head -n 1)
    echo "<INFO> Befehlsbruecke: ${DB_BB_AUS:-angehalten}"
fi

# Anhalten ueber dienst.sh, nicht mit einem eigenen kill.
#
# Der entscheidende Unterschied ist nicht die Geduld, sondern der Sollmerker:
# dienst.sh stop loescht 'soll_laufen'. Ohne das steht die Datei weiter da,
# und der minuetliche Waechter aus dem Cron startet den Dienst MITTEN im
# Update wieder - mit halb ausgetauschten Dateien.
#
# Zwei Sekunden waren ohnehin zu knapp: der Dienst haelt einen WebSocket
# offen und meldet sich beim Miniserver ordentlich ab.
DIENST="$BASE/bin/plugins/$PFOLDER/dienst.sh"
PID="$BASE/data/plugins/$PFOLDER/dienst.pid"

# ---------- Die eigenen Prozesse erkennen ----------
#
# Argumentweise (Regeln/03, "Prozesse argumentweise erkennen"): argv[0] ist ein
# Python, argv[1] ist genau der eigene Dienstpfad, ein drittes Argument gibt es
# nicht. Bis 0.9.21 stand im Rueckfallweg unten das erste Signal ganz ohne
# Pruefung und vor dem harten eine Teilzeichenkettensuche
# (grep -qa "dashboard_dienst.py"). In WSL gemessen
# (Pruefung-Dashboard-0.9.21, Fall 8): ein fremder Prozess
# "tail -f <dienstpfad>", dessen Nummer in der PID-Datei stand, war nach
# preupgrade.sh tot.
#
# Die zweite Schreibweise deckt den Fall ab, dass der Dienst ueber einen
# anderen Pfad auf dieselbe Datei gestartet wurde (bin/dienst.sh loest seinen
# Ablageort mit readlink -f auf, hier kommt er aus $5).
DB_SKRIPT="$BASE/bin/plugins/$PFOLDER/dashboard_dienst.py"
DB_SKRIPT_R=$(readlink -f "$DB_SKRIPT" 2>/dev/null)
[ -n "$DB_SKRIPT_R" ] || DB_SKRIPT_R="$DB_SKRIPT"
DB_UID=$(id -u loxberry 2>/dev/null || id -u)

db_ist_dienst() {
    [ -r "/proc/$1/cmdline" ] || return 1
    {
        IFS= read -r -d '' db_a0 || return 1
        IFS= read -r -d '' db_a1 || return 1
        case "${db_a0##*/}" in python|python3|python3.*) ;; *) return 1 ;; esac
        if [ "$db_a1" != "$DB_SKRIPT" ]; then
            [ "$(readlink -f "$db_a1" 2>/dev/null)" = "$DB_SKRIPT_R" ] || return 1
        fi
        IFS= read -r -d '' db_a2 && return 1
        return 0
    } < "/proc/$1/cmdline"
}

# Alle eigenen Dienste des eigenen Benutzers - auch die ohne PID-Datei.
db_dienste() {
    for db_d in /proc/[0-9]*; do
        db_ist_dienst "${db_d#/proc/}" || continue
        [ "$(stat -c %u "$db_d" 2>/dev/null)" = "$DB_UID" ] || continue
        echo "${db_d#/proc/}"
    done
    return 0
}

# Beendet sie: freundlich, bis zu zehn Sekunden Zeit, dann hart - und vor JEDEM
# Signal wird neu gesucht, auch vor dem kill -9. Gibt die Nummern aus, die beim
# ersten Signal gemeint waren.
db_dienste_beenden() {
    db_ziel=$(db_dienste)
    [ -n "$db_ziel" ] || return 0
    kill $db_ziel 2>/dev/null
    db_i=0
    while [ $db_i -lt 10 ] && [ -n "$(db_dienste)" ]; do
        sleep 1
        db_i=$((db_i + 1))
    done
    db_rest=$(db_dienste)
    [ -n "$db_rest" ] && kill -9 $db_rest 2>/dev/null
    echo $db_ziel
}

# ZUERST merken, ob der Dienst laufen SOLL - danach wird der Merker durch
# 'dienst.sh stop' geloescht, und was davon uebrig bliebe, raeumt gleich
# darauf purge_installation mit dem ganzen data/plugins/<x>/ weg.
#
# Ohne diese Zeilen war die Folge still und unangenehm: nach jedem Update
# stand das Plugin, der Cron-Waechter fand keinen Sollmerker und startete
# nichts, die Installation meldete Erfolg, und die Oberflaeche zeigte
# "gestoppt" - als haette der Betreiber ihn selbst angehalten.
LIEF_VORHER=0
[ -f "$BASE/data/plugins/$PFOLDER/soll_laufen" ] && LIEF_VORHER=1

# Die Meldung haengt an LIEF_VORHER, nicht am blossen Aufruf.
#
# LIEF_VORHER steht zwei Zeilen darueber und wurde fuer die Meldung nie
# benutzt: `anhalten()` in dienst.sh gibt auch ohne laufenden Dienst 0
# zurueck, und die Zeile stand ohnehin unbedingt da. Das Protokoll meldete
# damit bei jedem Update einen angehaltenen Dienst - auch bei einem, den
# der Betreiber laengst selbst gestoppt hatte. Gemessen 11.09.2026.
if [ -x "$DIENST" ]; then
    DB_GESCHEITERT=$(cat "$BASE/data/plugins/$PFOLDER/start_gescheitert" 2>/dev/null)
    "$DIENST" stop >/dev/null 2>&1
    [ -n "$DB_GESCHEITERT" ] && echo "$DB_GESCHEITERT" 2>/dev/null > "$BASE/data/plugins/$PFOLDER/start_gescheitert"
    if [ "$LIEF_VORHER" = "1" ]; then
        echo "<INFO> Laufender Dienst ueber dienst.sh angehalten (Sollmerker entfernt)."
    else
        echo "<INFO> Der Dienst lief nicht - es war nichts anzuhalten."
    fi
else
    # Rueckfallebene, falls das Dienstskript fehlt: dieselbe Sorgfalt von Hand.
    rm -f "$BASE/data/plugins/$PFOLDER/soll_laufen"
    if [ -f "$PID" ]; then
        P=$(cat "$PID" 2>/dev/null)
        # Geprueft wird VOR dem ersten Signal, nicht erst vor dem harten.
        # Prozessnummern werden wiederverwendet: liegt eine alte PID-Datei
        # herum und traegt ihre Zahl inzwischen einen fremden Vorgang, traf
        # das erste Signal genau den.
        if [ -n "$P" ] && kill -0 "$P" 2>/dev/null && db_ist_dienst "$P"; then
            kill "$P" 2>/dev/null || true
            i=0
            while [ $i -lt 15 ] && kill -0 "$P" 2>/dev/null && db_ist_dienst "$P"; do
                sleep 1
                i=$((i + 1))
            done
            # Vor dem harten Signal erneut pruefen - er kann inzwischen weg
            # und die Nummer neu vergeben sein.
            if kill -0 "$P" 2>/dev/null && db_ist_dienst "$P"; then
                kill -9 "$P" 2>/dev/null || true
            fi
            # Nur hier gemeldet: eine liegengebliebene PID-Datei allein ist
            # kein laufender Dienst.
            echo "<INFO> Laufender Dienst angehalten (Rueckfallebene ohne dienst.sh)."
        elif [ -n "$P" ] && kill -0 "$P" 2>/dev/null; then
            echo "<INFO> Die Nummer $P aus der PID-Datei gehoert einem fremden"
            echo "<INFO> Vorgang - es wurde nichts beendet, die Datei wird entfernt."
        fi
        rm -f "$PID"
    fi
    # Dazu jeder eigene Dienst OHNE PID-Datei. purge_installation raeumt
    # data/plugins/<ordner>/ bei jedem Upgrade ab (Regeln/06), der Minutentakt
    # kann in der Luecke einen zweiten starten. In WSL gemessen
    # (Pruefung-Dashboard-0.9.21, Fall 8): ohne diesen Schritt lief er durch
    # das ganze Upgrade weiter.
    WAISEN=$(db_dienste_beenden)
    if [ -n "$WAISEN" ]; then
        echo "<INFO> Ein Dienst ohne PID-Datei lief und wurde beendet (PID $WAISEN)."
    fi
fi

# ---------- Zweitschrift der Konfiguration ----------
#
# Bis 0.9.21 stand hier ein 'cp -p' ohne jede Pruefung. Das ist die Richtung
# "sichern" der Klasse C (Bestand-2026-09-18/klasse-C) in ihrer schwaechsten
# Form - schwaecher als das '[ -s ]', nach dem der Bestandslauf gesucht hat;
# deshalb steht diese Stelle in keiner seiner Listen.
#
# Der Schaden: bricht ein Update zwischen preupgrade und postinstall ab, liegt
# die heile Zweitschrift des vorigen Laufs noch da. Ein zweiter Anlauf kopierte
# dann die inzwischen abgeschnittene Konfiguration darueber, und der letzte
# heile Stand war fort - ohne eine Zeile im Protokoll. Gemessen am 18.09.2026
# (Pruefung-Dashboard-0.9.22, Fall 8).
#
# Gibt es noch GAR KEINE Zweitschrift, wird auch eine beschaedigte Datei
# kopiert: etwas ist besser als nichts, und es geht nichts verloren (Bauart
# GardenaSmartSystem-1.2.10/preupgrade.sh, json_heil()).
#
# Rueckgabe: 0 = traegt Inhalt, 1 = traegt keinen, 2 = nicht pruefbar. Die
# Funktion steht wortgleich in postinstall.sh - die Hakenskripte laufen
# einzeln, eine gemeinsame Bibliothek gibt es fuer sie nicht.
#
# D5 (0.9.37, Bauform Heimkino 1.3.30 H14): "Inhalt" heisst ein ANWENDERFELD. Fuer zugang zaehlen adresse, benutzer,
# passwort und visu_pw (nicht leer) und - als EIN Feld - ein vollstaendiger Token-Satz (ms_token UND ms_kennung nicht
# leer): mit den Zugangsdaten aus general.json traegt zugang.json nur die Token-Anmeldung des Dienstes (am Geraet
# gemessen 24.10.2026: ms_hashalg, ms_kennung, ms_token - der erste Bau meldete dort faelschlich "kein Inhalt"). Ein
# einzelnes ms_token ohne Kennung zaehlt nicht. Fuer
# dashboard zaehlt jeder Schluessel ausser aktionstoken, vorlagen, endpunkt_ein, mqtt_ein und befehle_mqtt_ein (Token,
# Merker und die Haken, die postinstall selbst setzt). Bis 0.9.36 genuegte ein beliebiger Schluessel: ein Stand nur mit
# Token bzw. ms_token verdraengte nach einem abgebrochenen Update die heile Zweitschrift (Pruefbericht D5, Faelle B/C).
# Mit $3 = zahl gibt die Funktion zusaetzlich die Zahl der Anwenderfelder aus (H14-Zaehlregel in preupgrade.sh).
db_inhalt() {      # $1 Datei  $2 Art: dashboard | seiten | zugang  [$3 zahl]
    if [ ! -s "$1" ]; then
        [ "${3:-}" = zahl ] && echo 0
        return 1
    fi
    if command -v php >/dev/null 2>&1; then
        php -r '
            $d = json_decode((string) @file_get_contents($argv[1]), true);
            $n = 0;
            if (is_array($d)) {
                if ($argv[2] === "seiten") {
                    $n = isset($d["seiten"]) && is_array($d["seiten"]) ? count($d["seiten"]) : 0;
                } elseif ($argv[2] === "zugang") {
                    foreach (array("adresse", "benutzer", "passwort", "visu_pw") as $k) {
                        if (isset($d[$k]) && is_scalar($d[$k]) && (string) $d[$k] !== "") { $n++; }
                    }
                    if (isset($d["ms_token"], $d["ms_kennung"]) && is_scalar($d["ms_token"]) && is_scalar($d["ms_kennung"])
                        && (string) $d["ms_token"] !== "" && (string) $d["ms_kennung"] !== "") { $n++; }
                } else {
                    foreach (array_keys($d) as $k) {
                        if (!in_array((string) $k, array("aktionstoken", "vorlagen", "endpunkt_ein", "mqtt_ein",
                                                          "befehle_mqtt_ein"), true)) { $n++; }
                    }
                }
            }
            if ($argv[3] === "zahl") { echo $n, "\n"; }
            exit($n > 0 ? 0 : 1);' -- "$1" "$2" "${3:-}" 2>/dev/null
    elif command -v python3 >/dev/null 2>&1; then
        python3 -c '
import json, sys
n = 0
try:
    d = json.load(open(sys.argv[1]))
except Exception:
    d = None
if isinstance(d, dict):
    if sys.argv[2] == "seiten":
        s = d.get("seiten")
        n = len(s) if isinstance(s, list) else 0
    elif sys.argv[2] == "zugang":
        n = sum(1 for k in ("adresse", "benutzer", "passwort", "visu_pw") if str(d.get(k) or "") != "")
        n += 1 if (str(d.get("ms_token") or "") != "" and str(d.get("ms_kennung") or "") != "") else 0
    else:
        n = sum(1 for k in d if k not in ("aktionstoken", "vorlagen", "endpunkt_ein", "mqtt_ein", "befehle_mqtt_ein"))
if sys.argv[3] == "zahl":
    print(n)
sys.exit(0 if n > 0 else 1)' "$1" "$2" "${3:-}" 2>/dev/null
    else
        return 2
    fi
    DB_RC=$?
    [ "$DB_RC" = 0 ] || [ "$DB_RC" = 1 ] || return 2
    return "$DB_RC"
}

for f in dashboard.json seiten.json zugang.json; do
    CF="$BASE/config/plugins/$PFOLDER/$f"
    ZWEIT="$BASE/config/plugins/$PFOLDER.backup.$f"
    [ -f "$CF" ] || continue
    case "$f" in
        seiten.json) ART=seiten ;;
        zugang.json) ART=zugang ;;
        *)           ART=dashboard ;;
    esac
    # Der Rueckgabewert wird SOFORT gemerkt: hinter dem naechsten Test waere
    # $? der des Tests (Hausregeln, "$? hinter einer &&-Kette").
    db_inhalt "$CF" "$ART"; RC_CF=$?
    if [ -f "$ZWEIT" ] && [ "$RC_CF" != 0 ]; then
        echo "<WARNING> $f traegt keinen lesbaren Inhalt. Die vorhandene"
        echo "<WARNING> Zweitschrift bleibt unveraendert - aus ihr werden die"
        echo "<WARNING> Einstellungen am Ende der Installation zurueckgeholt:"
        echo "<WARNING>   $ZWEIT"
        continue
    fi
    # D5 (0.9.37, H14-Zaehlregel, Bauform Heimkino 1.3.30): liegt schon eine Zweitschrift (ein voriger Lauf brach
    # zwischen preupgrade und postinstall ab), wird sie nur von einem Stand mit mindestens so vielen Anwenderfeldern
    # ueberschrieben. seiten.json hat ihre eigene, strenge Regel (Zahl der Seiten) und bleibt aussen vor - dort darf
    # ein Anwender Seiten loeschen. Nicht zaehlbar (kein php, kein python3) -> wie bisher.
    if [ -f "$ZWEIT" ] && [ "$ART" != seiten ]; then
        N_CF=$(db_inhalt "$CF" "$ART" zahl)
        N_ZW=$(db_inhalt "$ZWEIT" "$ART" zahl)
        case "$N_CF:$N_ZW" in
            *[!0-9:]*|:*|*:) ;;
            *)
                if [ "$N_CF" -lt "$N_ZW" ]; then
                    echo "<WARNING> $f traegt weniger Einstellungen ($N_CF) als die vorhandene Zweitschrift ($N_ZW)."
                    echo "<WARNING> Die Zweitschrift bleibt unveraendert - aus ihr werden die Einstellungen am"
                    echo "<WARNING> Ende der Installation zurueckgeholt:"
                    echo "<WARNING>   $ZWEIT"
                    continue
                fi ;;
        esac
    fi
    if zs_hinlegen "$CF" "$ZWEIT"; then
        echo "<INFO> $f gesichert."
    else
        echo "<WARNING> Die Zweitschrift von $f liess sich NICHT anlegen."
        ZS_FEHL="$ZS_FEHL $f"
    fi
done
# zugang.json enthaelt Zugangsdaten - die Sicherung ebenso schuetzen.
chmod 600 "$BASE/config/plugins/$PFOLDER.backup.zugang.json" 2>/dev/null
# C11/I6 (Durchgang 29.09.2026): dashboard.json traegt das Aktionstoken,
# seiten.json die PIN-Pruefwerte - beide Zweitschriften ebenso 0600.
chmod 600 "$BASE/config/plugins/$PFOLDER.backup.dashboard.json" 2>/dev/null
chmod 600 "$BASE/config/plugins/$PFOLDER.backup.seiten.json" 2>/dev/null
echo "<OK> preupgrade abgeschlossen."

# ---------- Altlast: Zweitschrift in der alten Namensform <ordner>.backup.json (Nachzug Geraetemessung 0.9.37) ----------
# Am Geraet gemessen (24.10.2026): config/plugins/dashboard.backup.json vom 15.08.2026, 0644, mit Aktionstoken. Bis 0.9.36
# legte sie nur preinstall.sh bei einer NEUINSTALLATION beiseite; beim Update blieb sie lesbar liegen. Jetzt auch hier:
# erst 0600, dann nach <name>.alt - wie preinstall.sh, aber ohne etwas zu loeschen: liegt schon eine .alt, bekommt die
# neue einen Zeitstempel. uninstall/uninstall raeumt <ordner>.backup.* ab.
DB_ALTFORM="$BASE/config/plugins/$PFOLDER.backup.json"
if [ -f "$DB_ALTFORM" ] && [ ! -L "$DB_ALTFORM" ]; then
    chmod 600 "$DB_ALTFORM" 2>/dev/null
    DB_ALTZIEL="$DB_ALTFORM.alt"
    [ -e "$DB_ALTZIEL" ] || [ -L "$DB_ALTZIEL" ] && DB_ALTZIEL="$DB_ALTFORM.alt.$(date +%Y%m%d%H%M%S)"
    if mv "$DB_ALTFORM" "$DB_ALTZIEL" 2>/dev/null; then
        chmod 600 "$DB_ALTZIEL" 2>/dev/null
        echo "<INFO> Alte Zweitschrift $(basename "$DB_ALTFORM") (Namensform bis 0.9.5) beiseitegelegt: $(basename "$DB_ALTZIEL") (0600)."
    else
        echo "<WARNING> Alte Zweitschrift $(basename "$DB_ALTFORM") liess sich nicht verschieben - Rechte auf 0600 gesetzt."
    fi
fi

# ---------- Langzeitwerte retten ----------
# der Verlauf, aus dem die Kurven der letzten Tage entstehen.
# Der Installer loescht data/plugins/<x>/ bei JEDEM Update - gemessen an
# sbin/plugininstall.pl (Zweig master, 23.08.2026): &purge_installation steht
# im Upgrade-Zweig (:886), und ihr Rumpf loescht ohne Bedingung (:1631).
# Deshalb NEBEN den Ordner: "rm -rf .../<x>/" trifft den Nachbarn mit dem
# Punkt nicht. postinstall.sh holt ihn zurueck und raeumt ihn weg.
LANG_SICHER="$BASE/data/plugins/$PFOLDER.upgrade_sicherung"
mkdir -p "$LANG_SICHER" 2>/dev/null
chmod 0700 "$LANG_SICHER" 2>/dev/null
# Der Sollmerker faehrt neben dem Ordner mit - derselbe Weg wie der Verlauf.
if [ "$LIEF_VORHER" = "1" ]; then
    : > "$LANG_SICHER/lief_vorher"
elif [ -f "$LANG_SICHER/lief_vorher" ] && [ -n "${upgd_heil:-}" ]; then
    rm -f "$LANG_SICHER/lief_vorher"
    echo "<INFO> Der Dienst wurde seit dem abgebrochenen Update angehalten - er bleibt aus."
fi
# 0.9.42 (DB-2): tafel.json und tafel_ziele.json tragen die laufenden Nummern der Tafelbefehle. Gingen sie verloren, zaehlte
# der Server ab 1, und eine offene Tafel verwarf jeden Befehl, bis die alte Nummer wieder erreicht war.
for LANG_F in verlauf.json tafeln.json ansagen.json tafel.json tafel_ziele.json; do
    zs_sichere "$BASE/data/plugins/$PFOLDER/$LANG_F" "$LANG_SICHER/$LANG_F"
done
# Die Wirkung pruefen, nicht den Rueckgabewert: liegt hinterher etwas da?
if [ -n "$(ls -A "$LANG_SICHER" 2>/dev/null)" ]; then
    echo "<OK> Langzeitwerte gesichert."
fi
zs_schluss
# befehle/ und antworten/ ueberleben das Update bewusst nicht: die Befehlsbruecke legt befehle/ samt
# Optionsdatei beim Start neu an, postinstall.sh beide Ordner leer (Regeln/06, Entscheidung des Hausherrn
# 15.11.2026). Alles andere im Datenordner traegt der Baustein unten ueber das Update.
UPGD_OHNE="befehle antworten"
# Fehlerweg fuer den gemeinsamen Baustein (unten): misslingt das Sichern des Datenordners, bricht das Update
# mit Rueckgabe 2 ab und die bisherige Fassung bleibt. "dienst.sh stop" oben hat den Merker soll_laufen
# entfernt; wie im eigenen Fehlerweg zs_schluss kommt er zurueck, wenn der Dienst lief, und der Minutenwaechter startet ihn wieder.
# Die Marke entfernt der Baustein selbst.
upgd_bei_fehler() {
    [ "$LIEF_VORHER" = "1" ] || return 0
    if : 2>/dev/null > "$BASE/data/plugins/$PFOLDER/soll_laufen"; then
        echo "<INFO> Der Dienst lief vorher - der Merker soll_laufen ist wieder angelegt, der Waechter startet ihn."
        return 0
    fi
    echo "<WARNING> Der Merker soll_laufen liess sich nicht wieder anlegen - den Dienst bitte im Reiter Einstellungen starten."
    return 1
}
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
