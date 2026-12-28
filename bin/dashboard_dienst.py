#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Dashboard-Designer - der Dienst.

Er haelt EINE Verbindung zum Miniserver und bedient damit beliebig viele
Tablets. Das ist der ganze Grund, warum es diesen Dienst gibt: der Miniserver
laesst nur 31 Clients gleichzeitig Zustaende empfangen
["Communicating with the Miniserver" 17.0, Seite 8], und jedes Tablet, das
selbst eine Verbindung aufmachte, wuerde einen dieser Plaetze verbrauchen.

Aufgabenteilung im Plugin:

    dieser Dienst      spricht mit dem Miniserver, sonst niemand
    webfrontend/html/index.php   liest den Zwischenspeicher, legt Befehle ab
    webfrontend/html/tafel.php   die Anzeigeseite fuer das Tablet
    webfrontend/htmlauth/        Einrichtung und Designer

Weder Oberflaeche noch Anzeigeseite sprechen je selbst mit dem Miniserver.

Aufrufe:
    dashboard_dienst.py                Dauerbetrieb
    dashboard_dienst.py --einmal       einmal verbinden, Abbild schreiben, Ende
    dashboard_dienst.py --selbsttest   Pruefungen ohne Miniserver
    dashboard_dienst.py --entwurf      Erstentwurf erzeugen und speichern
    dashboard_dienst.py --anmeldeprobe einmal anmelden und wieder abmelden
    dashboard_dienst.py --httpprobe    den HTTP-Notnagel an einem Baustein messen
    dashboard_dienst.py --visuprobe    das Visualisierungs-Passwort pruefen
"""

from __future__ import annotations

import asyncio
import contextlib
import errno
import json
import logging
import logging.handlers
import os
import re
import signal
import sys
import time
import urllib.parse
from pathlib import Path
from typing import Any

HIER = Path(__file__).resolve().parent
sys.path.insert(0, str(HIER))

from entwurf import entwurf_bauen, bausteine_sammeln          # noqa: E402
import ms_tls  # noqa: E402
from lox_client import Miniserver, LoxFehler, LoxZeit, selbstpruefung   # noqa: E402
import tafel_mqtt                                              # noqa: E402
import status_mqtt                                             # noqa: E402
import haus_mqtt                                               # noqa: E402
from meld_merker import merker_wartet                          # noqa: E402


def lb_wurzel_ermitteln():
    """Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.

    Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
    config/plugins, webfrontend UND config/system/general.json enthaelt.
    Trifft die uebliche Installation genauso wie eine an einem anderen Ort.

    general.json unterscheidet einen LoxBerry von einem Rest aus
    Pruefstaenden: ein LoxBerry hat sie immer, ein solcher Rest nie
    (Regeln/06). Ohne sie galt ein fremder Baum mit config/plugins und
    webfrontend als Wurzel (gemessen am 18.09.2026 in WSL,
    Pruefung-Dashboard-0.9.24, Fall F7).
    """
    d = os.path.dirname(os.path.abspath(__file__))
    for _ in range(8):
        if os.path.isdir(os.path.join(d, "config", "plugins")) \
                and os.path.isdir(os.path.join(d, "webfrontend")) \
                and os.path.isfile(os.path.join(d, "config", "system", "general.json")):
            return d
        eltern = os.path.dirname(d)
        if eltern == d:
            break
        d = eltern
    return ""



# ---------------------------------------------------------------------------
# Pfade - aus dem eigenen Ablageort, nicht ueber LoxBerry::System
# ---------------------------------------------------------------------------

def _home() -> str:
    """D2 (0.9.37): die gelesene Wurzel ($LBHOMEDIR), sonst die Suche vom eigenen Ablageort aufwaerts. Der feste
    Systempfad (Regeln/06, harte Systempfade) und der Rueckfall HIER.parent.parent sind gestrichen: aus einer
    Kopie ausserhalb legte --selbsttest darueber einen ganzen Fremdbaum an (Pruefbericht D2).
    Ohne Wurzel "" - dann ist nichts eine Anlage (_in_der_anlage)."""
    h = os.environ.get("LBHOMEDIR", "")
    if h and os.path.isdir(h):
        return h
    return lb_wurzel_ermitteln()


HOME = _home()
# bin/plugins/<ordner> -> <ordner>; ausdruecklich genannt ($LBPPLUGINDIR) gilt die Auskunft von LoxBerry, sonst
# im Archiv der Elternordner. D2: EINE Zuweisung (bis 0.9.36 standen zwei, die erste wurde sofort ueberschrieben).
_LBP = os.path.basename((os.environ.get("LBPPLUGINDIR") or "").rstrip("/"))
if _LBP and _LBP not in (".", "/", "html", "bin", "plugins"):
    ORDNER = _LBP
elif HIER.parent.name == "plugins":
    ORDNER = HIER.name
else:
    ORDNER = HIER.parent.name

CONFIGDIR = os.path.join(HOME, "config", "plugins", ORDNER)
DATADIR = os.path.join(HOME, "data", "plugins", ORDNER)
LOGDIR = os.path.join(HOME, "log", "plugins", ORDNER)
TEMPLATES = os.path.join(HOME, "templates", "plugins", ORDNER)

DATEI_CONFIG = os.path.join(CONFIGDIR, "dashboard.json")
DATEI_GEHEIM = os.path.join(CONFIGDIR, "zugang.json")      # Rechte 0600
DATEI_DASHBOARD = os.path.join(CONFIGDIR, "seiten.json")
DATEI_KACHELN = os.path.join(TEMPLATES, "kacheln.json")
# Der Rueckfallweg gilt dem ARCHIV, nicht der Installation.
#
# Installiert liegt die Tabelle unter <home>/templates/plugins/<ordner>/ -
# das ist DATEI_KACHELN. Im ausgepackten Archiv dagegen liegt bin/ neben
# templates/, und dann stimmt HIER.parent/"templates". Auf einem
# installierten System zeigt dieser Pfad ins Leere
# (<home>/bin/plugins/templates/) - das ist kein Fehler, sondern der
# Normalfall fuer einen zweiten Versuch, der nicht greift.
DATEI_KACHELN_ARCHIV = str(HIER.parent / "templates" / "kacheln.json")
DATEI_STRUKTUR = os.path.join(DATADIR, "struktur.json")
DATEI_ABBILD = os.path.join(DATADIR, "abbild.json")
DATEI_ZUSTAND = os.path.join(DATADIR, "zustand.json")
DATEI_VERLAUF = os.path.join(DATADIR, "verlauf.json")
DATEI_TAFEL = os.path.join(DATADIR, "tafel.json")
# Tafel-1 (Verbesserungsbau 30.09.2026): dieselbe Sperre wie db_tafel_befehl()
# in db_lib.php, und der Stand des MQTT-Abos fuer den Reiter Test.
DATEI_TAFEL_SPERRE = os.path.join(DATADIR, "tafel.sperre")
DATEI_TAFEL_MQTT = os.path.join(DATADIR, "tafel_mqtt.json")
# Gruppe 12 (0.9.37): der Stand des Senders der Zustandswerte (bin/status_mqtt.py) fuer den Reiter Test.
DATEI_STATUS_MQTT = os.path.join(DATADIR, "status_mqtt.json")
# 0.9.49: der Stand des Lesers der Haus-Themen fuer die Kachel Abfahrt (bin/haus_mqtt.py), 0600.
DATEI_HAUS = os.path.join(DATADIR, "haus.json")
# 0.9.39: die Tafelliste; sie schreibt der Endpunkt (aktion=melden), der Dienst liest nur.
DATEI_TAFELN = os.path.join(DATADIR, "tafeln.json")


def _in_der_anlage() -> bool:
    """D2 (0.9.37, Bauform Sprachsteuerung 0.12.7 _in_der_anlage): die Anlage gilt nur, wenn diese Datei in ihrem
    bin-Ordner liegt (<Wurzel>/bin/plugins/<ordner>, physisch verglichen) oder der Aufrufer Wurzel UND Ordner
    ausdruecklich nennt ($LBHOMEDIR und $LBPPLUGINDIR, und config/plugins/<ordner> ist dort eingerichtet) - dieselbe
    Regel wie db_paths() in db_lib.php und bin/dienst.sh. Bis 0.9.36 legte --selbsttest aus einem ausgepackten Archiv
    unter der Wurzel config/data/log/plugins/<Archivname> in der Anlage an (Pruefbericht D2)."""
    if not HOME:
        return False
    try:
        if Path(HOME, "bin", "plugins", ORDNER).resolve() == HIER:
            return True
    except OSError:
        pass
    umgebung = os.environ.get("LBHOMEDIR") or ""
    if not umgebung or not _LBP or _LBP in (".", "/", "html", "bin", "plugins"):
        return False
    try:
        return Path(umgebung).resolve() == Path(HOME).resolve() and os.path.isdir(CONFIGDIR)
    except OSError:
        return False


IN_DER_ANLAGE = _in_der_anlage()
DATEI_PID = os.path.join(DATADIR, "dienst.pid")
DATEI_SOLL = os.path.join(DATADIR, "soll_laufen")
ORDNER_BEFEHLE = os.path.join(DATADIR, "befehle")
ORDNER_ANTWORTEN = os.path.join(DATADIR, "antworten")
DATEI_LOG = os.path.join(LOGDIR, "dashboard.log")
# C1 (Durchgang 29.09.2026): die Einzelinstanz-Sperre. Der Dauerlaeufer haelt
# sie bis zum Ende; die Einmallaeufe, die den Miniserver fragen, nehmen
# dieselbe (Regeln/03, "Ein Dauerlaeufer nimmt eine Sperrdatei").
DATEI_SPERRE = os.path.join(DATADIR, "dienst.lock")
# C3: dieselben Sperrdateien nimmt die Oberflaeche (db_mit_sperre() in
# webfrontend/html/db_lib.php) - zugang.json und seiten.json werden auf
# beiden Seiten nur unter ihnen gelesen, geaendert und geschrieben.
DATEI_ZUGANG_SPERRE = os.path.join(CONFIGDIR, "zugang.sperre")
DATEI_SEITEN_SPERRE = os.path.join(CONFIGDIR, "seiten.sperre")

# Muessen zu db_vorgaben() in webfrontend/html/db_lib.php passen. Bis 0.9.5
# fehlte hier 'haptik', obwohl der Kommentar Gleichheit zusicherte.
VORGABEN = {
    "miniserver": "1",
    # Seit 0.9.44 (Punkt G1): "auto" = wie LoxBerry (Entscheidung des Hausherrn 11.11.2026), daneben 0 und 1.
    # Eine dashboard.json mit Aktionstoken traegt tls schon (db_token() und das Formular schreiben alle Vorgaben);
    # ein dort stehendes 0 bleibt 0 (G3) - gemeldet wird der Widerspruch, umgedeutet wird nichts.
    "tls": "auto",
    "takt": 2,               # Sekunden zwischen zwei Abbildern
    "http_rueckfall": 1,
    "http_takt": 10,
    "steuerung_ein": 1,
    "aktionstoken": "",
    "wartezeit": 8,
    "vollbild": 1,
    "wach": 1,
    "haptik": 1,
    "farbe": "dunkel",
    # Neu in 0.9.6. Alle ab Werk AUS beziehungsweise wirkungslos - eine neue
    # Funktion, die beim ersten Aufruf nach dem Update ungefragt etwas
    # aendert, ist ein Fehler (Hausregel).
    "rotation": 0,           # Sekunden bis zur naechsten Seite, 0 = aus
    "nacht_von": "",         # "22:30" - leer heisst: kein Zeitplan
    "nacht_bis": "",
    "nacht_helligkeit": 15,  # Prozent, 0 = Bildschirm schwarz
    "verlauf": 0,            # Verlaufskurve je Kachel
    "verlauf_punkte": 60,    # ein Punkt je Minute -> eine Stunde
    "sse": 0,                # Werte werden geschoben statt abgefragt
    "tafelsteuerung": 0,     # Loxone darf die Anzeigeseite umschalten
    "gesichert_schalten": 0, # gesicherte Bausteine mit Visu-Passwort schalten
    # Das Ruhebild - neu in 0.9.13, ebenfalls ab Werk AUS. Der Dienst benutzt
    # keinen dieser Werte; sie stehen hier, weil der Reiter Test die beiden
    # Vorgabetabellen gegeneinander haelt. Ein Schluessel, der nur auf einer
    # Seite steht, ist genau der Fehler, den diese Pruefung finden soll (bis
    # 0.9.5 fehlte 'haptik' hier).
    "ruhe_nach": 0,          # Sekunden ohne Beruehrung, 0 = aus
    "ruhe_uhr": 1,           # Uhrzeit und Datum gross
    "ruhe_wetter": 1,        # Wetterzeile, wenn ein Wetterdienst da ist
    # Ansagen auf den Tafeln (0.9.40). Der Dienst benutzt sie nicht; siehe oben.
    "ansage_ein": 1,
    "ansage_frist": 60,
    "ansage_gong": 1,
    # 0.9.52: Statusmeldungen an SignalBot (Block des gemeinsamen Moduls, ab Werk aus) - dieselbe Vorgabe wie
    # db_vorgaben(); als dict(...), damit der Reiter Test nur den Schluessel 'meldung' zaehlt.
    "meldung": dict(ein=0, haken=dict(miniserver_weg=1, miniserver_wieder=1, tafel_weg=1, tafel_wieder=1), sperre_min=60),
    "schaubild": dict(takt=10, steuern=0),
    "ruhe_kacheln": 6,       # Verknuepfungen, 0 bis 12
    "ruhe_seite": "",        # leer = die Seite, die gerade offen ist
    "ruhe_hell": 60,         # Prozent - "unaufdringlich" heisst dunkler
    "ruhe_bild": "",         # Endung des Hintergrundbilds, leer = keines
    # Der Ambient-Modus - neu in 0.9.17, ebenfalls ab Werk AUS. Etwas
    # anderes als das Ruhebild: er gestaltet die Tafel, statt an ihre
    # Stelle zu treten. Der Dienst benutzt ihn nicht; er steht hier, weil
    # der Reiter Test die beiden Vorgabetabellen gegeneinander haelt.
    "ambient": 0,            # Uhr, Datum und Wetter dauerhaft ueber den Kacheln
    # Der Eco-Modus - neu in 0.9.18, ab Werk AUS. Senkt die Anzeige nach
    # Untaetigkeit ab und laesst die Kacheln stehen. Der Dienst benutzt ihn
    # nicht; er steht hier, weil der Reiter Test die beiden Vorgabetabellen
    # gegeneinander haelt.
    "eco_nach": 0,           # Sekunden ohne Beruehrung, 0 = nie
    "eco_hell": 30,          # Prozent, 0 = Bildschirm schwarz
    # Die Wetterzeile aus eigenen Bausteinen - neu in 0.9.19, ab Werk leer.
    # Leer heisst: Loxones Wetterdienst. Der Dienst wertet sie nicht aus;
    # sie stehen hier, weil der Reiter Test beide Vorgabetabellen
    # gegeneinander haelt.
    "wetter_lage": "",
    "wetter_temp": "",
    "wetter_zusatz": "",
    # b1 (Verbesserungsbau 30.09.2026): PIN-freie Absender, ab Werk leer. Der
    # Dienst wertet sie nicht aus; sie stehen hier, weil der Reiter Test die
    # beiden Vorgabetabellen gegeneinander haelt.
    "pin_frei": "",
    # Tafel-1 (Verbesserungsbau 30.09.2026): Tafeln zusaetzlich ueber MQTT
    # steuern - ab Werk AUS (bin/tafel_mqtt.py).
    "tafel_mqtt": 0,
    "tafel_mqtt_praefix": "dashboard",
    # Gruppe 12 (0.9.37): Zustand ueber MQTT senden (ab Werk an, auch beim Update - E5), Befehle ueber MQTT
    # annehmen (Befehlsbruecke, ab Werk aus), Loxone-Abruf ueber HTTP (status/tafel, ab Werk aus; postinstall
    # setzt ihn beim Update auf 1, wenn ein gueltiges Aktionstoken steht - E6).
    "mqtt_ein": 1,
    "befehle_mqtt_ein": 0,
    "endpunkt_ein": 0,
    # 0.9.49: Haus-Themen fuer die Kachel Abfahrt lesen (bin/haus_mqtt.py) - ab Werk AUS.
    "haus_abfahrt_ein": 0,
    # 0.9.50: Kacheln duerfen Textbefehle von Alexa NG ausloesen - ab Werk AUS. Der Dienst benutzt ihn nicht; er
    # steht hier, weil der Reiter Test die beiden Vorgabetabellen gegeneinander haelt.
    "alexa_textbefehl_ein": 0,
}

_LOG = logging.getLogger("dashboard")


class WachsameRotation(logging.handlers.RotatingFileHandler):
    """Umlaufender Protokollhandler, der eine geloeschte Datei neu oeffnet.

    `log/plugins` liegt auf einer Ramdisk (zram). Wird sie geleert, raeumt
    LoxBerrys `log_maint` auf, oder loescht jemand die Datei von Hand, dann
    schreibt ein einmal geoeffneter Handler bis zum Prozessende in einen
    Inode, den es nicht mehr gibt - ohne Fehlermeldung, ohne Datei, ohne
    Hinweis. Am Geraet gemessen (06.09.2026, Python 3.13.5): FileHandler und
    RotatingFileHandler verlieren die Zeile, WatchedFileHandler nicht.

    Die Standardbibliothek hat den WatchedFileHandler, aber nicht zusammen
    mit dem Umlauf. Deshalb hier beides: vor jeder Zeile Geraetenummer und
    Inode vergleichen, bei Abweichung neu oeffnen, nach jedem Umlauf die
    Kennung nachfuehren.
    """

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self._kennung = self._kennung_lesen()

    def _kennung_lesen(self):
        """(Geraetenummer, Inode) der Datei - None, wenn es sie nicht gibt."""
        try:
            s = os.stat(self.baseFilename)
        except OSError:
            return None
        return (s.st_dev, s.st_ino)

    def _nachfassen(self):
        """Neu oeffnen, wenn unter dem offenen Deskriptor eine andere (oder
        gar keine) Datei mehr liegt."""
        if self._kennung_lesen() == self._kennung:
            return
        if self.stream is not None:
            try:
                self.stream.flush()
            finally:
                self.stream.close()
                self.stream = None
        self.stream = self._open()
        self._kennung = self._kennung_lesen()

    def emit(self, record):
        try:
            self._nachfassen()
        except Exception:
            # Ein Fehlschlag beim Nachfassen darf die Zeile nicht kosten:
            # lieber in den alten Deskriptor schreiben als gar nicht.
            pass
        super().emit(record)

    def doRollover(self):
        super().doRollover()
        self._kennung = self._kennung_lesen()


def log_einrichten(stufe=logging.INFO, nach_stdout: bool = False) -> None:
    """Protokoll einrichten.

    Der StreamHandler nach stdout gehoert AUSSCHLIESSLICH den einmaligen
    Betriebsarten (--selbsttest, --einmal, --entwurf, --anmeldeprobe): dort
    sammelt die Oberflaeche die Ausgabe per exec() ein.

    Im Dauerbetrieb darf er nicht gesetzt werden. dienst.sh leitet stdout mit
    'nohup ... >> dashboard.log' in DIESELBE Datei, in die auch der
    RotatingFileHandler schreibt. Bis 0.9.5 stand deshalb jede Zeile doppelt
    darin - und schlimmer: nach dem Umbenennen durch die Rotation schrieb der
    Shell-Deskriptor in die umbenannte Datei weiter. Nach zwei weiteren
    Rotationen loeschte backupCount=2 sie, der Deskriptor hielt sie am Leben,
    und der Platz auf der SD-Karte blieb belegt, ohne dass 'ls' etwas zeigte.
    """
    _LOG.setLevel(stufe)
    if _LOG.handlers:
        return
    # D2 (0.9.37): ausserhalb der Anlage kein Protokollordner und keine Protokolldatei - nur stdout.
    if IN_DER_ANLAGE:
        os.makedirs(LOGDIR, exist_ok=True)
        h = WachsameRotation(DATEI_LOG, maxBytes=512000, backupCount=2,
                                                 encoding="utf-8")
        h.setFormatter(logging.Formatter("[%(asctime)s] %(levelname)s %(message)s",
                                         "%Y-%m-%d %H:%M:%S"))
        _LOG.addHandler(h)
    if nach_stdout:
        k = logging.StreamHandler(sys.stdout)
        k.setFormatter(logging.Formatter("%(levelname)s %(message)s"))
        _LOG.addHandler(k)


# ---------------------------------------------------------------------------
# Dateien
# ---------------------------------------------------------------------------

def json_lesen(pfad: str) -> dict:
    try:
        with open(pfad, "r", encoding="utf-8") as fh:
            d = json.load(fh)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def datei_schreiben(pfad: str, inhalt: bytes, rechte: int | None = None) -> bool:
    """Erst leer anlegen und schuetzen, dann fuellen, Laenge pruefen, umbenennen.

    C3/C4 (Durchgang 29.09.2026, Regeln/03 "Atomares Schreiben"): bis 0.9.25
    hiess die Nebendatei '<ziel>.tmp' - dieselbe wie die der Oberflaeche. Beide
    schrieben zugang.json gleichzeitig hinein (gemessen: bis 2397 ungueltige
    Lesungen), und die Rechte kamen erst nach dem Inhalt (gemessen: 7177
    Beobachtungen einer lesbaren Nebendatei mit ms_token). Jetzt: Nebendatei
    mit Prozessnummer, Rechte beim Anlegen, volle Laenge, dann os.replace.
    Ohne 'rechte' gilt wie bisher die Vorgabe des Systems (umask).
    O_BINARY gibt es nur unter Windows (dort schriebe os.open sonst CRLF);
    unter Linux ist der Wert 0 und aendert nichts."""
    tmp = "%s.tmp.%d" % (pfad, os.getpid())
    try:
        os.makedirs(os.path.dirname(pfad), exist_ok=True)
        fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | getattr(os, "O_BINARY", 0),
                     0o666 if rechte is None else rechte)
        try:
            if rechte is not None:
                os.chmod(tmp, rechte)
            n = 0
            while n < len(inhalt):
                geschrieben = os.write(fd, inhalt[n:])
                if geschrieben <= 0:
                    raise OSError("kurze Schreibung")
                n += geschrieben
        finally:
            os.close(fd)
        if os.path.getsize(tmp) != len(inhalt):
            raise OSError("die Laenge der Nebendatei stimmt nicht")
        os.replace(tmp, pfad)
        return True
    except OSError as f:
        _LOG.error("Konnte %s nicht schreiben: %s", pfad, f)
        try:
            os.remove(tmp)
        except OSError:
            pass
        return False


def json_schreiben(pfad: str, daten: Any, rechte: int | None = None) -> bool:
    """Erst kodieren, dann ueber datei_schreiben() - sonst liest die
    Oberflaeche irgendwann eine halb geschriebene Datei."""
    try:
        roh = json.dumps(daten, ensure_ascii=False, indent=1).encode("utf-8")
    except (TypeError, ValueError) as f:
        _LOG.error("Konnte %s nicht kodieren: %s", pfad, f)
        return False
    return datei_schreiben(pfad, roh, rechte)


_KAPUTT_GEMELDET: set = set()


def kaputt_melden(pfad: str, roh: bytes) -> None:
    """Eine beschaedigte Datei: Abschrift '<datei>.kaputt' und eine Zeile ins
    Protokoll. Die Datei bleibt liegen - darueber schreibt niemand still."""
    if pfad in _KAPUTT_GEMELDET:
        return
    _KAPUTT_GEMELDET.add(pfad)
    ziel = pfad + ".kaputt"
    try:
        with open(ziel, "rb") as fh:
            alt = fh.read()
    except OSError:
        alt = None
    if alt != roh:
        datei_schreiben(ziel, roh, 0o600)
    _LOG.error("%s ist beschaedigt (kein gueltiges JSON). Abschrift: %s. Darueber "
               "wird nichts geschrieben, bis sie ersetzt ist.", pfad, ziel)


def json_lesen_streng(pfad: str):
    """(Inhalt, Lage) - Lage 'ok', 'fehlt', 'kaputt' oder 'unlesbar'.

    C3/C12 (Durchgang 29.09.2026): unlesbares JSON ist ein Befund, nie {}.
    Bis 0.9.25 machte json_lesen() daraus eine leere Datei, und
    token_merken() schrieb nur seine eigenen Schluessel zurueck - Kennwort
    und Visualisierungs-Passwort waren fort."""
    try:
        with open(pfad, "rb") as fh:
            roh = fh.read()
    except FileNotFoundError:
        return {}, "fehlt"
    except OSError:
        return None, "unlesbar"
    try:
        d = json.loads(roh.decode("utf-8"))
    except (ValueError, UnicodeDecodeError):
        d = None
    if d == []:
        d = {}
    if not isinstance(d, dict):
        kaputt_melden(pfad, roh)
        return None, "kaputt"
    return d, "ok"


@contextlib.contextmanager
def datei_sperre(sperrdatei: str):
    """Eine gemeinsame Sperre mit der Oberflaeche (fcntl.flock). Ohne fcntl
    (nicht Linux) oder wenn die Datei sich nicht oeffnen laesst, wird ohne
    Sperre gearbeitet - wie db_mit_sperre() in db_lib.php."""
    fh = None
    try:
        import fcntl
        os.makedirs(os.path.dirname(sperrdatei), exist_ok=True)
        fh = open(sperrdatei, "a")
        try:
            os.chmod(sperrdatei, 0o600)
        except OSError:
            pass
        fcntl.flock(fh.fileno(), fcntl.LOCK_EX)
    except ImportError:
        fh = None
    except OSError as f:
        _LOG.warning("Sperrdatei %s nicht zu nehmen (%s) - weiter ohne Sperre.", sperrdatei, f)
        if fh is not None:
            fh.close()
        fh = None
    try:
        yield
    finally:
        if fh is not None:
            fh.close()


def config() -> dict:
    c = dict(VORGABEN)
    # C12: eine beschaedigte dashboard.json wird gemeldet (Abschrift, Zeile im
    # Protokoll); der Dienst arbeitet dann mit den Vorgaben und schreibt nichts.
    d, _lage = json_lesen_streng(DATEI_CONFIG)
    if isinstance(d, dict):
        c.update(d)
    return c


def kacheltabelle() -> dict:
    for k in (DATEI_KACHELN, DATEI_KACHELN_ARCHIV):
        d = json_lesen(k)
        if d.get("typen"):
            return d
    return {"typen": {}, "generisch": {"kachel": "generisch", "zustaende": [], "befehle": []},
            "vorgabegroesse": {}}


# ---------------------------------------------------------------------------
# Zugangsdaten
# ---------------------------------------------------------------------------

def miniserver_daten(nummer: str = "1") -> dict:
    """Zugangsdaten aus der LoxBerry-Konfiguration.

    Der Anwender hat sie dort schon gepflegt - danach noch einmal zu fragen
    waere zumutbar, aber unnoetig. Wer einen anderen Zugang will, traegt ihn
    in zugang.json ein (Rechte 0600); der hat dann Vorrang.
    """
    eigen, lage = json_lesen_streng(DATEI_GEHEIM)
    if lage in ("kaputt", "unlesbar"):
        # C3 (Durchgang 29.09.2026): NICHT still auf den LoxBerry-Zugang
        # zurueckfallen - bis 0.9.25 meldete sich der Dienst dann mit anderen
        # Zugangsdaten an, ohne dass es irgendwo stand.
        raise LoxFehler("zugang.json ist beschaedigt (%s). Die Abschrift liegt als "
                        "zugang.json.kaputt daneben. Reiter Einstellungen: Einstellungen "
                        "zurueckspielen, oder die Datei entfernen - dann gelten die "
                        "LoxBerry-Zugangsdaten." % lage)
    d = json_lesen(os.path.join(HOME, "config", "system", "general.json"))
    alle = d.get("Miniserver") or {}
    ms = alle.get(str(nummer)) or (list(alle.values())[0] if alle else None)
    if eigen.get("adresse") and eigen.get("benutzer"):
        # Seit 0.9.44 (Punkt G1): auch beim eigenen Zugang sagt der LoxBerry-Eintrag des gewaehlten Miniservers,
        # was "wie LoxBerry" heisst; der Port bleibt der eingetragene (verbindungsart()).
        return {"quelle": "eigen", "name": eigen.get("name") or "eigener Zugang",
                "adresse": str(eigen["adresse"]), "port": int(eigen.get("port") or 80),
                "porthttps": None, "lb_https": lb_sagt_https(ms) if isinstance(ms, dict) else False,
                "benutzer": str(eigen["benutzer"]), "passwort": str(eigen.get("passwort") or "")}
    if not isinstance(ms, dict):
        return {}
    adresse = ms.get("Ipaddress") or ms.get("IPAddress") or ""
    if not adresse:
        return {}
    return {
        "quelle": "loxberry",
        "name": ms.get("Name") or ("Miniserver " + str(nummer)),
        "adresse": str(adresse),
        "port": int(ms.get("Port") or 80),
        # Seit 0.9.44 (Punkt G1): was der LoxBerry ueber die Verbindungsart sagt; die Wahl trifft
        # verbindungsart() aus diesen Angaben und dem Schalter tls.
        "porthttps": ms.get("Porthttps"),
        "lb_https": lb_sagt_https(ms),
        # D9: Admin_raw/Pass_raw (Klartext, LoxBerry 2.2-4.x), sonst Admin/Pass uri_escape-kodiert -> unquote.
        # Bauform Sprachsteuerung miniserver_aus_general(). Leerer *_raw faellt auf unquote(Admin) zurueck.
        "benutzer": str(ms.get("Admin_raw") or urllib.parse.unquote(str(ms.get("Admin") or ms.get("Username") or ""))),
        "passwort": str(ms.get("Pass_raw") or urllib.parse.unquote(str(ms.get("Pass") or ms.get("Password") or ""))),
    }


def lb_sagt_https(ms: dict) -> bool:
    """Fuehrt der LoxBerry diesen Miniserver verschluesselt? Gemessen am Geraet 11.11.2026: Transport "https",
    Preferhttps "1", Porthttps "443", Port "80" (general.json, Miniserver.1). Wahr bei Preferhttps 1 oder
    Transport https (seit 0.9.44, Bauart Hausansicht 0.1.2 Punkt G)."""
    pref = ms.get("Preferhttps")
    if pref is True or (not isinstance(pref, bool) and str(pref).strip() == "1"):
        return True
    return str(ms.get("Transport") or "").strip().lower() == "https"


TLS_ERLAUBT = ("auto", 0, 1, 2)


def verbindungsart(cfg: dict, d: dict) -> tuple[bool, int]:
    """(TLS ja/nein, Port) aus dem Schalter tls und den Angaben des LoxBerry (seit 0.9.44, Punkt G1).

    tls "auto": TLS genau dann, wenn der LoxBerry https sagt (lb_sagt_https); 1 und 2 immer, 0 nie. Ein anderer Wert
    wird nicht gedeutet: LoxFehler. Port bei TLS Porthttps (fehlt oder ungueltig: 443), sonst Port (fehlt: 80).
    Beim eigenen Zugang gilt in beiden Faellen der eingetragene Port. Eine bestehende tls=0 bleibt
    unverschluesselt - der Reiter Test, die Statustabelle und das Protokoll melden den Widerspruch (G3).
    Gilt fuer den WebSocket und fuer jede HTTP-Abfrage des Clients (Miniserver._http_basis): beide lesen tls und
    port desselben Objekts, das nur _bauen() anlegt."""
    wahl = cfg.get("tls", "auto")
    # Nur genau "auto", 0, 1 und 2 - kein True, kein 1.0, kein "1" (dieselbe Regel wie db_wert_tls() in db_lib.php).
    if isinstance(wahl, bool) or not isinstance(wahl, (str, int)) or wahl not in TLS_ERLAUBT:
        raise LoxFehler("Die Einstellung 'Verbindung zum Miniserver' (tls) hat den ungueltigen Wert %r; "
                        "erlaubt sind auto, 0, 1 und 2. Es wird nicht verbunden." % (wahl,))
    tls = bool(d.get("lb_https")) if wahl == "auto" else wahl in (1, 2)
    if d.get("quelle") == "eigen":
        return tls, int(d.get("port") or 80)
    if not tls:
        return False, int(d.get("port") or 80)
    roh = str(d.get("porthttps") if d.get("porthttps") is not None else "").strip()
    port = int(roh) if re.match(r"^\d{1,5}$", roh) else 443
    return True, (port if 1 <= port <= 65535 else 443)


def widerspruch_tls(cfg: dict, d: dict | None = None) -> str:
    """'' oder ein Satz, wenn tls=0 steht, der LoxBerry den Miniserver aber mit https fuehrt (seit 0.9.44,
    Punkt G3: der Wert wird nicht still umgedeutet, nur gemeldet)."""
    if type(cfg.get("tls")) is not int or cfg.get("tls") != 0:
        return ""
    if d is None:
        try:
            d = miniserver_daten(str(cfg.get("miniserver") or "1"))
        except LoxFehler:
            return ""
    if d and d.get("lb_https"):
        return ("Verbindungsart: eingestellt ist 'unverschluesselt' (tls=0), der LoxBerry fuehrt den Miniserver "
                "aber mit https. Rat: im Reiter Einstellungen 'Verbindung zum Miniserver' auf 'wie LoxBerry' "
                "stellen.")
    return ""


UMLEITUNG_TEXT = ("Der Miniserver verlangt eine verschluesselte Verbindung (Umleitung auf https). Im Reiter "
                  "Einstellungen 'Verbindung zum Miniserver' auf 'wie LoxBerry' oder 'verschluesselt (TLS)' stellen.")


def umleitung_erkannt(f: BaseException) -> bool:
    """Ist das die Umleitung von ws:// oder http:// auf https (seit 0.9.44, Punkt G4)? Gemessen am Geraet
    11.11.2026: websockets 15 folgt der Umleitung (308) des Miniservers und wirft "https://...dyndns.
    loxonecloud.com/ws/rfc6455 isn't a valid URI: scheme isn't ws or wss" (InvalidURI). Dazu, nicht gemessen:
    eine Antwort 301/302/307/308 mit einer Location auf https - InvalidStatus (websockets, .response) oder
    urllib.error.HTTPError (.code, .headers) auf dem HTTP-Weg."""
    text = str(f)
    if type(f).__name__ == "InvalidURI" or ("isn't a valid URI" in text and "https://" in text):
        return True
    antwort = getattr(f, "response", None)
    code = getattr(antwort, "status_code", None) or getattr(f, "status_code", None) or getattr(f, "code", None)
    if code in (301, 302, 307, 308):
        kopf = getattr(antwort, "headers", None) or getattr(f, "headers", None) or {}
        try:
            ort = str(kopf.get("Location") or kopf.get("location") or "")
        except AttributeError:
            ort = ""
        return ort.lower().startswith("https://")
    return False


def token_merken(token: str, kennung: str, hashalg: str = "") -> None:
    """Das Miniserver-Token gehoert nicht in die Konfiguration, die die
    Oberflaeche anzeigt. Eigene Datei, Rechte 0600.

    Mitgemerkt wird das Hashverfahren des Benutzers aus getkey2. Ohne das
    riet die Wiederanmeldung auf SHA256, scheiterte bei SHA1-Benutzern
    lautlos und liess sich bei jedem Dienststart ein neues Token ausstellen.
    """
    # C3 (Durchgang 29.09.2026): lesen, aendern, schreiben unter der
    # gemeinsamen Sperre mit der Oberflaeche; eine beschaedigte Datei wird
    # nicht ueberschrieben.
    with datei_sperre(DATEI_ZUGANG_SPERRE):
        d, lage = json_lesen_streng(DATEI_GEHEIM)
        if lage in ("kaputt", "unlesbar"):
            _LOG.error("Das Miniserver-Token wird nicht gemerkt: zugang.json ist %s.", lage)
            return
        d["ms_token"] = token
        d["ms_kennung"] = kennung
        if hashalg:
            d["ms_hashalg"] = hashalg
        json_schreiben(DATEI_GEHEIM, d, 0o600)


def token_holen() -> tuple[str, str, str]:
    d, _lage = json_lesen_streng(DATEI_GEHEIM)
    d = d or {}
    return (str(d.get("ms_token") or ""), str(d.get("ms_kennung") or ""),
            str(d.get("ms_hashalg") or ""))


def visu_passwort() -> str:
    """Das Visualisierungs-Passwort aus der Geheimnisdatei (Rechte 0600).

    Es steht NICHT in dashboard.json - die zeigt die Oberflaeche an. Es
    verlaesst den LoxBerry auch nicht: der Dienst bildet daraus den Hash und
    schickt nur den. Weder Endpunkt noch Anzeigeseite sehen es je.
    """
    d, _lage = json_lesen_streng(DATEI_GEHEIM)
    return str((d or {}).get("visu_pw") or "")


def baustein_finden(uuid: str, struktur: dict) -> dict:
    for b in (struktur.get("bausteine") or []):
        if b.get("uuid") == uuid:
            return b
    return {}


# ---------------------------------------------------------------------------
# Abbild fuer die Anzeigeseite
# ---------------------------------------------------------------------------

def zustands_index(struktur: dict) -> dict:
    """Zustands-UUID -> (Baustein-UUID, Name der Rolle).

    Wird EINMAL nach dem Holen der Struktur gebaut und danach wiederverwendet.
    Bis 0.9.5 lief abbild_bauen() bei jedem Takt (alle zwei Sekunden) ueber
    die volle Struktur und baute dabei jedes Baustein-Woerterbuch neu auf.
    Gemessen: 1,01 ms bei 500, 3,57 ms bei 1500, 8,24 ms bei 3000 Bausteinen
    je Aufruf, auf einem Rechner - auf einem Raspberry Pi ein Vielfaches
    davon, und alles sofort wieder weggeworfen.
    """
    index: dict[str, tuple] = {}
    for b in (struktur.get("bausteine") or []):
        for name, uuid in (b.get("zustaende") or {}).items():
            index[str(uuid)] = (str(b.get("uuid") or ""), str(name))
    return index


def abbild_bauen(ms: Miniserver, index: dict, ok: int | None = None) -> dict:
    """Aus dem Zwischenspeicher das, was die Kacheln brauchen - und nur das.

    Bewusst NICHT das ganze Rohabbild: eine Strukturdatei mit 1700 Bausteinen
    ueber die Leitung an ein Tablet zu schicken, alle zwei Sekunden, waere
    Verschwendung. Die Anzeigeseite bekommt Werte, die Struktur holt sie
    einmal.

    'ok' laesst sich uebersteuern: im HTTP-Notnagel steht 'verbunden' auf
    False (es gibt ja keinen WebSocket), die Werte sind aber frisch. Bis
    0.9.5 meldete sich der Notnagel dadurch selbst als tot, und das Tablet
    zeigte eine Stoerung, obwohl Werte ankamen.
    """
    werte: dict[str, Any] = {}
    for zuuid, wert in ms.zustaende.items():
        ziel = index.get(zuuid)
        if ziel is None:
            continue
        werte.setdefault(ziel[0], {})[ziel[1]] = wert
    return {
        "ok": (1 if ms.verbunden else 0) if ok is None else int(ok),
        "ts": int(time.time()),
        "weg": ms.weg,
        "fehler": ms.letzter_fehler,
        "werte": werte,
        "anzahl_bausteine": len(ms.struktur.get("controls") or {}),
        "anzahl_zustaende": len(ms.zustaende),
        "tabellen": dict(getattr(ms, "tabellen", {}) or {}),
    }


def abbild_gestoert(grund: str) -> None:
    """Das letzte Abbild bekommt ok=0 - Werte und Zeitstempel bleiben stehen.

    C7 (Durchgang 29.09.2026, Entscheidung 4): bis 0.9.25 ging ok=0 nur nach
    zustand.json, der Endpunkt liest aber abbild.json. Nach einem Abriss,
    einem Absturz oder einem Anhalten blieb dort ok=1 stehen, und der Eingang
    DASHBOARD_OK zeigte 1 (gemessen, M3 des MQTT-Pruefers: 40 s nach dem
    Abriss OK=1). Der Zeitstempel bleibt der der letzten Werte - er wird nur
    bei Erfolg aufgefrischt (Regeln/03), sonst waere ALTER eine Luege."""
    a = json_lesen(DATEI_ABBILD)
    if not a:
        return
    if int(a.get("ok") or 0) == 0 and a.get("fehler") == grund:
        return
    a["ok"] = 0
    a["fehler"] = grund
    json_schreiben(DATEI_ABBILD, a)


def notnagel_bausteine(struktur: dict, cfg: dict) -> set:
    """H4 (Durchgang 29.09.2026): die Bausteine, die der HTTP-Notnagel abfragt -
    die sichtbaren Kacheln der Seiten (ohne Szenen) und das Wetter: die
    gewaehlten Wetterbausteine und Loxones Wetterdienst."""
    aus = set()
    d, _lage = json_lesen_streng(DATEI_DASHBOARD)
    for s in ((d or {}).get("seiten") or []):
        if not isinstance(s, dict):
            continue
        for k in (s.get("kacheln") or []):
            if not isinstance(k, dict) or k.get("kachel") == "szene":
                continue
            # Dieselbe Regel wie db_kacheln_sichtbar() in db_lib.php.
            if "sichtbar" in k and not k.get("sichtbar"):
                continue
            if k.get("uuid"):
                aus.add(str(k.get("uuid")))
    for f in ("wetter_lage", "wetter_temp", "wetter_zusatz"):
        if cfg.get(f):
            aus.add(str(cfg.get(f)))
    for b in (struktur.get("bausteine") or []):
        if b.get("kachel") == "wetter" and b.get("uuid"):
            aus.add(str(b.get("uuid")))
    return aus


def _haupt_zustand(b: dict) -> str:
    """Die Zustands-UUID des Hauptzustands - mit Rueckfall auf den ersten.

    Steht an EINER Stelle, weil beide Aufrufer (HTTP-Notnagel und httpprobe)
    denselben Griff brauchen und er bis 0.9.12 an beiden Stellen derselbe
    falsche war.
    """
    z = b.get("zustaende") or {}
    haupt = str(b.get("haupt") or "")
    if haupt and z.get(haupt):
        return str(z[haupt])
    return str(list(z.values())[0])


def haupt_index(struktur: dict) -> dict:
    """Zustands-UUID -> Baustein-UUID, aber NUR fuer den Hauptzustand.

    Fuer die Verlaufskurve. Alle Zustaende mitzuschreiben waere Ballast: auf
    der Kachel steht ohnehin nur einer gross.
    """
    index: dict[str, str] = {}
    for b in (struktur.get("bausteine") or []):
        haupt = str(b.get("haupt") or "")
        if not haupt:
            continue
        uuid = (b.get("zustaende") or {}).get(haupt)
        if uuid:
            index[str(uuid)] = str(b.get("uuid") or "")
    return index


def verlauf_fortschreiben(ms: Miniserver, index: dict, punkte: int) -> None:
    """Je Baustein einen Zahlenwert anhaengen, aelteste verwerfen.

    Wird einmal je Minute aufgerufen, nicht je Takt: 1.440 Schreibvorgaenge am
    Tag statt 43.200. Nur Zahlen - eine Kurve aus Texten gibt es nicht.
    """
    punkte = max(10, min(240, int(punkte or 60)))
    d = json_lesen(DATEI_VERLAUF)
    reihen = d.get("reihen") if isinstance(d.get("reihen"), dict) else {}
    for zuuid, buuid in index.items():
        wert = ms.zustaende.get(zuuid)
        if not isinstance(wert, (int, float)) or isinstance(wert, bool):
            continue
        reihe = reihen.get(buuid)
        if not isinstance(reihe, list):
            reihe = []
        reihe.append(round(float(wert), 3))
        reihen[buuid] = reihe[-punkte:]
    json_schreiben(DATEI_VERLAUF, {"ts": int(time.time()), "punkte": punkte,
                                   "reihen": reihen})


def struktur_ablegen(ms: Miniserver, tabelle: dict) -> None:
    """Die aufbereitete Struktur - einmal geschrieben, oft gelesen."""
    b = bausteine_sammeln(ms.struktur, tabelle)
    json_schreiben(DATEI_STRUKTUR, {
        "ts": int(time.time()),
        "lastModified": str(ms.struktur.get("lastModified") or ""),
        "msinfo": ms.struktur.get("msInfo") or {},
        "raeume": {k: {"name": v.get("name"), "bewertung": v.get("defaultRating")}
                   for k, v in (ms.struktur.get("rooms") or {}).items()},
        "kategorien": {k: {"name": v.get("name"), "typ": v.get("type")}
                       for k, v in (ms.struktur.get("cats") or {}).items()},
        # Die Klartexte zu den Wetterlagen. [S, weatherTypeTexts]: "Each
        # forecast and the actual weather situation has a type that is
        # visualized differently. This section gives the user friendly texts
        # for each of this weather situations." Ohne sie stuende auf der
        # Kachel eine nackte Zahl.
        "wettertexte": ms.struktur.get("weatherTypeTexts") or {},
        "bausteine": b,
    })


# ---------------------------------------------------------------------------
# Befehlswarteschlange
# ---------------------------------------------------------------------------

def befehl_erlaubt(uuid: str, befehl: str, struktur: dict) -> tuple[bool, str]:
    """Zweite Pruefung - die erste macht der Endpunkt.

    Erlaubt ist nur, was die Kacheltabelle fuer genau diesen Bausteintyp
    nennt. Ein Befehl, der fuer einen Dimmer richtig waere, ist an einer
    Alarmanlage falsch, und ein geratener Befehl an eine Alarmanlage ist
    schlimmer als ein fehlender Knopf.
    """
    for b in struktur.get("bausteine") or []:
        if b.get("uuid") != uuid:
            continue
        if b.get("nurlesen"):
            return False, "Dieser Baustein ist in Loxone auf 'nur lesen' gesetzt."
        erlaubt = b.get("befehle") or []
        if not erlaubt:
            return False, ("Fuer den Typ %s kennt das Plugin keinen Befehl. "
                           "Geraten wird hier nicht." % b.get("loxtyp"))
        for e in erlaubt:
            if e == befehl:
                return True, ""
            # Benannte Formen - dieselben wie in db_lib.php, und aus demselben
            # Grund hier ausgeschrieben statt als Ausdruck in kacheln.json.
            if e == "$hsv":
                m = re.match(r"^hsv\((\d{1,3}),(\d{1,3}),(\d{1,3})\)$", befehl)
                if m and int(m.group(1)) <= 360 and int(m.group(2)) <= 100 \
                        and int(m.group(3)) <= 100:
                    return True, ""
                continue
            # temp(Helligkeit,Kelvin) und lumitech(Helligkeit,Kelvin) - dieselbe
            # Form, zwei Namen: ColorPickerV2 nimmt temp, der aeltere
            # ColorPicker lumitech. Beides belegt in [S].
            if e in ("$temp", "$lumitech"):
                wort = "temp" if e == "$temp" else "lumitech"
                m = re.match(r"^%s\((\d{1,3}),(\d{4,5})\)$" % wort, befehl)
                if m and int(m.group(1)) <= 100 \
                        and 1000 <= int(m.group(2)) <= 12000:
                    return True, ""
                continue
            if e.startswith("$"):
                # reiner Wert, etwa beim Dimmer
                try:
                    float(befehl)
                    return True, ""
                except ValueError:
                    continue
            if e.endswith("/$wert"):
                # Muster wie "jalousie/$wert": alles vor dem Platzhalter muss
                # woertlich stimmen, der Rest muss eine Zahl sein.
                #
                # Bis 0.9.0 stand hier e[:-5] und befehl[len(e)-5:]. Das ging
                # gut, aber nur zufaellig: '/$wert' ist SECHS Zeichen lang,
                # abgeschnitten wurden fuenf - der Schraegstrich blieb also
                # stehen und gehoerte zum Vergleichsstueck. Wer den Platzhalter
                # spaeter in '$w' oder '/$value' aendert, bekommt eine stille
                # Fehlfunktion. Jetzt wird geteilt statt gerechnet.
                vorspann = e[:-len("$wert")]
                if not befehl.startswith(vorspann):
                    continue
                rest = befehl[len(vorspann):]
                try:
                    float(rest)
                    return True, ""
                except ValueError:
                    continue
        return False, "Der Befehl '%s' ist fuer den Typ %s nicht vorgesehen." % (
            befehl, b.get("loxtyp"))
    return False, "Diesen Baustein gibt es in der Struktur nicht."


# F1 (0.9.37): die Kennung eines Auftrags (db_befehl_absetzen: bin2hex(random_bytes(8))).
KENNUNG = re.compile(r"^[0-9a-f]{16}$")


async def warteschlange(ms: Miniserver, struktur: dict) -> None:
    """Auftraege abarbeiten.

    Ein Auftrag ist entweder ein einzelner Befehl ({uuid, befehl}) oder eine
    Szene ({befehle: [{uuid, befehl}, ...]}) - mehrere Schaltbefehle auf einen
    Druck. Geprueft wird JEDER Einzelbefehl gegen dieselbe Positivliste; eine
    Szene ist keine Abkuerzung an der Pruefung vorbei.
    """
    try:
        namen = sorted(os.listdir(ORDNER_BEFEHLE))
    except OSError:
        return
    for name in namen:
        # F1 (0.9.37, E8): nur Auftraege der Oberflaeche - db_befehl_absetzen() schreibt seit jeher
        # bin2hex(random_bytes(8)).json. Die Befehlsbruecke legt zustand.json und waechter.json in DENSELBEN
        # Ordner (bb_pfade "daten"); ohne den Filter fraesse diese Schleife sie alle 2 s und schriebe eine Antwort.
        if not name.endswith(".json") or not KENNUNG.match(name[:-5]):
            continue
        pfad = os.path.join(ORDNER_BEFEHLE, name)
        # H3 (Durchgang 29.09.2026): den Auftrag ERST in Besitz nehmen, dann
        # lesen. Bis 0.9.25 hiess es "lesen, dann loeschen": ein zweiter Leser
        # fand die Datei noch, las nach dem Loeschen {} und schrieb "Diesen
        # Baustein gibt es in der Struktur nicht" in die Antwort - der
        # Endpunkt meldete eine Fehlschaltung, obwohl geschaltet wurde
        # (gemessen, B4 des MQTT-Pruefers: 5 von 6 Auftraegen). Wer das
        # Umbenennen verliert, ueberspringt den Auftrag.
        eigen = "%s.in.%d" % (pfad, os.getpid())
        try:
            os.rename(pfad, eigen)
        except OSError:
            continue
        auftrag = json_lesen(eigen)
        try:
            os.remove(eigen)
        except OSError:
            pass
        kennung = name[:-5]
        antwortdatei = os.path.join(ORDNER_ANTWORTEN, kennung + ".json")

        schritte = auftrag.get("befehle")
        if not isinstance(schritte, list) or not schritte:
            schritte = [{"uuid": auftrag.get("uuid"), "befehl": auftrag.get("befehl")}]

        cfg = config()
        erledigt, meldungen, gesamt_ok = 0, [], 1
        for schritt in schritte:
            uuid = str((schritt or {}).get("uuid") or "")
            befehl = str((schritt or {}).get("befehl") or "")
            ok, grund = befehl_erlaubt(uuid, befehl, struktur)
            if not ok:
                _LOG.warning("Befehl abgewiesen: %s %s - %s", uuid, befehl, grund)
                meldungen.append(grund)
                gesamt_ok = 0
                continue
            # Gesicherte Bausteine: nur mit ausdruecklich eingeschalteter
            # Erlaubnis UND hinterlegtem Visualisierungs-Passwort. Beides
            # fehlt ab Werk. Das ist die zweite Pruefung - der Endpunkt hat
            # dasselbe schon geprueft, aber hier geht es wirklich hinaus.
            visu = ""
            if baustein_finden(uuid, struktur).get("gesichert"):
                if not int(cfg.get("gesichert_schalten") or 0):
                    grund = ("Dieser Baustein ist gesichert. Das Schalten "
                             "gesicherter Bausteine ist im Reiter Einstellungen "
                             "abgeschaltet.")
                    _LOG.warning("Befehl abgewiesen: %s %s - %s", uuid, befehl, grund)
                    meldungen.append(grund)
                    gesamt_ok = 0
                    continue
                visu = visu_passwort()
                if not visu:
                    grund = ("Dieser Baustein ist gesichert, aber es ist kein "
                             "Visualisierungs-Passwort hinterlegt.")
                    _LOG.warning("Befehl abgewiesen: %s %s - %s", uuid, befehl, grund)
                    meldungen.append(grund)
                    gesamt_ok = 0
                    continue
            try:
                antwort = await ms.befehl_senden(uuid, befehl, visu_pw=visu)
                _LOG.info("Befehl ausgefuehrt: %s %s", uuid, befehl)
                erledigt += 1
                meldungen.append(str(antwort))
            except (LoxFehler, asyncio.TimeoutError, OSError) as f:
                _LOG.warning("Befehl misslungen: %s %s - %s", uuid, befehl, f)
                meldungen.append(str(f))
                gesamt_ok = 0
                if isinstance(f, LoxZeit):
                    # Dieselbe Begruendung wie bei der Versionsabfrage, und sie
                    # traegt hier genauso: nach einer Zeitueberschreitung ist
                    # die Zuordnung von Befehl und Antwort nicht mehr sicher.
                    # _befehl() erhoeht dabei _verwerfen, und abgebaut wird der
                    # Zaehler nur, wenn die verspaetete Antwort TATSAECHLICH
                    # noch kommt. Bleibt sie aus, verwirft die Sitzung ab da
                    # jede erste Antwort, laeuft in die naechste
                    # Zeitueberschreitung und vergiftet sich selbst. Bis 0.9.12
                    # wurde das nur protokolliert; jetzt wird neu verbunden.
                    _LOG.warning("Zeitueberschreitung beim Schalten - die Zuordnung von "
                                 "Befehl und Antwort ist nicht mehr sicher. Es wird neu "
                                 "verbunden.")
                    ms.verbunden = False

        if len(schritte) > 1:
            # Bei einer Szene wird gesagt, wie viele Schritte durchgingen -
            # "ok" oder "Fehler" allein waere bei 7 von 9 eine Falschaussage.
            text = "%d von %d Schritten ausgefuehrt. %s" % (
                erledigt, len(schritte), " | ".join(meldungen[:6]))
        else:
            text = meldungen[0] if meldungen else ""
        json_schreiben(antwortdatei, {"ok": gesamt_ok, "meldung": text,
                                      "erledigt": erledigt, "schritte": len(schritte)})


def antworten_aufraeumen(alter: int = 120) -> None:
    jetzt = time.time()
    try:
        for n in os.listdir(ORDNER_ANTWORTEN):
            p = os.path.join(ORDNER_ANTWORTEN, n)
            if jetzt - os.path.getmtime(p) > alter:
                os.remove(p)
    except OSError:
        pass
    # H3: ein in Besitz genommener Auftrag, dessen Leser mittendrin endete.
    try:
        for n in os.listdir(ORDNER_BEFEHLE):
            if ".json.in." not in n:
                continue
            p = os.path.join(ORDNER_BEFEHLE, n)
            if jetzt - os.path.getmtime(p) > alter:
                os.remove(p)
    except OSError:
        pass


# ---------------------------------------------------------------------------
# Dauerbetrieb
# ---------------------------------------------------------------------------

def tafel_mqtt_starten(cfg: dict, laeuft):
    """Tafel-1 (Verbesserungsbau 30.09.2026): das MQTT-Abo fuer die Tafeln als
    eigene Aufgabe neben der Miniserver-Verbindung - es haengt nicht an ihr.
    Ist die Einstellung aus, steht das in der Standdatei (der Reiter Test
    unterscheidet so "aus" von "noch nicht neu gestartet"), und es gibt keine
    Aufgabe. Rueckgabe die Aufgabe oder None."""
    try:
        an = int(cfg.get("tafel_mqtt") or 0) == 1
    except (TypeError, ValueError):
        an = False
    if not an:
        json_schreiben(DATEI_TAFEL_MQTT, {"ts": int(time.time()), "lage": "aus"})
        return None
    praefix = cfg.get("tafel_mqtt_praefix")
    if not tafel_mqtt.praefix_gueltig(praefix):
        _LOG.error("Tafel ueber MQTT: der Praefix ist ungueltig - kein Abo. Im Reiter "
                   "Einstellungen berichtigen.")
        json_schreiben(DATEI_TAFEL_MQTT, {"ts": int(time.time()), "lage": "praefix_ungueltig",
                                          "praefix": str(praefix)[:140],
                                          "grund": "Praefix ungueltig"})
        return None
    abo = tafel_mqtt.TafelMqtt(
        praefix, general_pfad=os.path.join(HOME, "config", "system", "general.json"),
        tafel_pfad=DATEI_TAFEL, sperre_pfad=DATEI_TAFEL_SPERRE, seiten_pfad=DATEI_DASHBOARD,
        status_pfad=DATEI_TAFEL_MQTT, config=config, json_lesen=json_lesen,
        json_schreiben=json_schreiben, sperre=datei_sperre, log=_LOG, laeuft=laeuft)
    return asyncio.ensure_future(abo.laufen_sicher())


def haus_mqtt_starten(cfg: dict, laeuft):
    """0.9.49: der Leser der Haus-Themen fuer die Kachel Abfahrt als eigene Aufgabe neben der
    Miniserver-Verbindung (Bauart tafel_mqtt_starten). Ist der Haken aus, steht das in der
    Standdatei, und es gibt keinen Leser. Gelesen wird der Haken nur hier, beim Start; ein
    Speichern mit geaendertem Haken startet den Dienst neu (O17 in htmlauth/index.php).
    Rueckgabe die Aufgabe oder None."""
    try:
        an = int(cfg.get("haus_abfahrt_ein") or 0) == 1
    except (TypeError, ValueError):
        an = False
    if not an:
        json_schreiben(DATEI_HAUS, {"ts": int(time.time()), "lage": "aus"}, 0o600)
        return None
    leser = haus_mqtt.HausMqtt(
        general_pfad=os.path.join(HOME, "config", "system", "general.json"),
        stand_pfad=DATEI_HAUS, json_lesen=json_lesen, json_schreiben=json_schreiben,
        log=_LOG, laeuft=laeuft)
    return asyncio.ensure_future(leser.laufen_sicher())


def abo_datei_anlegen(cfg: dict) -> bool:
    """Gruppe 12 (0.9.37, Entwurf 2.4): die Abo-Datei fuer das MQTT-Gateway V1 beim Dienststart anlegen, wenn sie
    fehlt - config/plugins/<ordner>/mqtt_subscriptions.cfg = "<praefix>/#", 0644, atomar (dieselbe Regel wie
    db_mqtt_abo_inhalt() und postinstall.sh). Der Seitenaufbau der Oberflaeche schreibt sie nicht (Sprachsteuerung-Bau,
    Abweichung 1). Rueckgabe: geschrieben."""
    datei = os.path.join(CONFIGDIR, "mqtt_subscriptions.cfg")
    if os.path.exists(datei) or not os.path.isdir(CONFIGDIR):
        return False
    p = cfg.get("tafel_mqtt_praefix")
    if not tafel_mqtt.praefix_gueltig(p):
        p = "dashboard"
    tmp = "%s.tmp.%d" % (datei, os.getpid())
    try:
        with open(tmp, "w", encoding="utf-8") as fh:
            fh.write(p + "/#\n")
        os.chmod(tmp, 0o644)
        os.replace(tmp, datei)
    except OSError as f:
        with contextlib.suppress(OSError):
            os.remove(tmp)
        _LOG.warning("Die Abo-Datei fuer das MQTT-Gateway liess sich nicht anlegen (%s).", f)
        return False
    _LOG.info("Abo-Datei fuer das MQTT-Gateway angelegt: %s (%s/#).", datei, p)
    return True


# ---------------------------------------------------------------------------
# 0.9.52: Statusmeldungen an SignalBot (Entscheidung des Hausherrn 24.11.2026, F2 "Ja, ab Werk aus")
#
# Der Dienst gibt nur den STAND weiter - Werte vom Miniserver (1/0) und je benannte Tafel (1/0, -1 keine Aussage) -,
# und nur, wenn er oder die Konfiguration sich geaendert hat oder eine Meldung auf das Ende der Sperre wartet, in einem
# eigenen Faden (die Quittung von SignalBot darf keine Schleife aufhalten). "Weg" heisst: seit MS_WEG_S keine Werte, gezaehlt
# fruehestens ab dem Start des Dienstes und dem Einschalten der Meldung.
# Merker, Block, Haken, Sperre, Bremse und Versand stehen in db_meld_flanke() (db_lib.php, gemeinsames Modul
# meldung.php). Ins Protokoll kommt nur das Ergebnis, nie ein Text.
# ---------------------------------------------------------------------------
_MELD_STAND: dict = {}
_MELD_ZULETZT: dict = {}
_MELD_OFFEN: dict = {}     # ohne Antwort: erster und letzter Versuch
MS_WEG_S = 600     # wie die Grenze fuer WERTE in db_gesund_lage()
_MELD_AB = dict.fromkeys(("miniserver", "tafel"), time.monotonic())     # eingeschaltet seit (anfangs der Start), None = aus
_MELD_CODE = ("putenv('LBHOMEDIR=' . $argv[2]); putenv('LBPPLUGINDIR=' . $argv[3]); require $argv[1]; "
              "exit(db_meld_bruecke());")


def meld_ausfuehren(auftrag: dict) -> str:
    """Den Auftrag an db_meld_bruecke() geben. Rueckgabe die Ausgabezeile oder ""."""
    import subprocess  # noqa: PLC0415
    lib = os.path.join(HOME, "webfrontend", "html", "plugins", ORDNER, "db_lib.php")
    if not os.path.isfile(lib):
        return ""
    php = "php"
    for k in ("/usr/bin/php", "/usr/local/bin/php"):
        if os.path.isfile(k):
            php = k
            break
    try:
        r = subprocess.run([php, "-r", _MELD_CODE, "--", lib, HOME, ORDNER],
                           input=json.dumps(auftrag, ensure_ascii=False).encode("utf-8"),
                           stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=20, check=False)
    except Exception as fehler:     # ein Nebenweg darf den Dienst nie anhalten
        _LOG.warning("Meldung an SignalBot: Aufruf scheiterte (%s).", type(fehler).__name__)
        return ""
    zeilen = r.stdout.decode("ascii", "replace").strip().splitlines()
    zeile = zeilen[-1] if zeilen else ""
    if r.returncode != 0 or not zeile.startswith("MELDUNG;"):
        _LOG.warning("Meldung an SignalBot: Rueckgabe %s, Ausgabe %r", r.returncode, zeile[:80])
    elif "ERGEBNIS=nichts" not in zeile and "ERGEBNIS=aus" not in zeile:
        _LOG.info("Meldung an SignalBot: %s", zeile[8:80])
    if zeile.startswith("MELDUNG;") and _MELD_STAND.get(auftrag["was"], ({},))[0] == auftrag["stand"]:
        _MELD_OFFEN.pop(auftrag["was"], None)
    if "ERGEBNIS=aus" in zeile:
        _MELD_AB[auftrag["was"]] = None
    elif _MELD_AB[auftrag["was"]] is None:
        _MELD_AB[auftrag["was"]] = time.monotonic()
    return zeile


def meld_wartet() -> bool:
    return bool(merker_wartet(DATADIR))


def noch_warten(seit: float, zuletzt: float, jetzt: float) -> bool:
    """Neuer Versuch nach einer Minute, dann verdoppeln sich die Abstaende bis 15 Minuten."""
    return 0 <= jetzt - zuletzt < min(900, max(60, zuletzt - seit))


def meld_flanke(was: str, stand: dict, grund: str = "", faden: bool = True) -> bool:
    """Den Stand weitergeben, wenn er oder die Konfiguration sich geaendert hat, jede Minute, solange eine Meldung auf
    das Ende der Sperre oder auf den Broker wartet, und erneut, wenn die Antwort ausblieb. Solange die Meldung kuerzer
    eingeschaltet ist als ihre Frist, gilt eine Stoerung als "keine Aussage".
    Rueckgabe: weitergegeben?"""
    ab, jetzt = _MELD_AB[was], time.monotonic()
    neu = ab is None or jetzt - ab < (MS_WEG_S if was == "miniserver" else status_mqtt.TAFEL_AUS_S)
    stand = {str(n): (w if w == 1 or (w == 0 and not neu) else -1) for n, w in stand.items()}
    try:
        cfg_zeit = os.stat(DATEI_CONFIG).st_mtime_ns
    except OSError:
        cfg_zeit = 0
    if _MELD_STAND.get(was) == (stand, cfg_zeit):
        if was in _MELD_OFFEN:
            if noch_warten(*_MELD_OFFEN[was], jetzt):
                return False
        elif ab is None or jetzt - _MELD_ZULETZT[was] < 50 or not meld_wartet():
            return False
    _MELD_STAND[was], _MELD_ZULETZT[was] = (stand, cfg_zeit), jetzt
    _MELD_OFFEN[was] = (_MELD_OFFEN.get(was, (jetzt, 0))[0], jetzt)
    auftrag = {"was": was, "stand": stand, "grund": str(grund or "")[:300]}
    if faden:
        import threading  # noqa: PLC0415
        threading.Thread(target=meld_ausfuehren, args=(auftrag,), name="meldung", daemon=True).start()
    else:
        meld_ausfuehren(auftrag)
    return True


def status_mqtt_starten(laeuft):
    """Gruppe 12 (0.9.37, Entwurf 2.1): die Zustandswerte jede Minute ueber den UDP-Eingang des Gateways - eigene
    Aufgabe neben der Miniserver-Verbindung (Bauart tafel_mqtt_starten), also auch im Notnagel und in der Wartezeit.
    Der Haken mqtt_ein wird je Takt gelesen (ein Speichern im Reiter wirkt ohne Neustart). Rueckgabe (Aufgabe,
    Sender)."""
    sender = status_mqtt.StatusMqtt(
        config=config, praefix_regel=tafel_mqtt.praefix_gueltig,
        general_pfad=os.path.join(HOME, "config", "system", "general.json"),
        abbild_pfad=DATEI_ABBILD, struktur_pfad=DATEI_STRUKTUR, seiten_pfad=DATEI_DASHBOARD,
        stand_pfad=DATEI_STATUS_MQTT, json_lesen=json_lesen, json_schreiben=json_schreiben, log=_LOG,
        laeuft=laeuft, tafeln_pfad=DATEI_TAFELN, meld=meld_flanke)     # 0.9.52: Tafeln an SignalBot
    return asyncio.ensure_future(sender.laufen()), sender


class Dienst:
    def __init__(self) -> None:
        self.laeuft = True
        self.ms: Miniserver | None = None
        self.umleitung_gemeldet = False      # G4 (0.9.44): die klare Zeile einmal je Lauf
        self._werte_seit = time.monotonic()  # letzte Werte vom Miniserver, anfangs der Start

    def anhalten(self, *_a) -> None:
        self.laeuft = False

    def _ms_weg(self, grund: str) -> None:
        """Ein Versuch ist gescheitert: melden erst, wenn seit MS_WEG_S keine Werte kamen."""
        if time.monotonic() - self._werte_seit >= MS_WEG_S:
            meld_flanke("miniserver", {"miniserver": 0}, grund)

    def _bauen(self, cfg: dict) -> tuple[Miniserver, str]:
        """Ein Client-Objekt aus der Konfiguration - ohne zu verbinden."""
        d = miniserver_daten(str(cfg.get("miniserver") or "1"))
        if not d:
            raise LoxFehler(
                "In der LoxBerry-Konfiguration steht kein Miniserver. "
                "Unter System, Miniserver eintragen - oder eigene Zugangsdaten "
                "im Reiter Einstellungen hinterlegen.")
        if not d.get("benutzer"):
            raise LoxFehler("Fuer den Miniserver '%s' ist kein Benutzer hinterlegt."
                            % d.get("name"))
        altes, kennung, alg = token_holen()
        # Seit 0.9.44 (Punkt G1): Verbindungsart und Port aus tls und dem LoxBerry. Bis 0.9.43 stand hier immer
        # Miniserver.Port (80) und tls aus der Konfiguration - ein Miniserver mit Pflicht zu https leitete ws://
        # auf eine https-Adresse um, und websockets lehnte sie ab (am Geraet gemessen 11.11.2026). Dieses Objekt
        # traegt den WebSocket UND jede HTTP-Abfrage (Strukturdatei, Befehle, Zustaende, HTTP-Notnagel).
        tls, port = verbindungsart(cfg, d)
        ms = Miniserver(d["adresse"], port, d["benutzer"], d["passwort"],
                        tls=tls, kennung=kennung, hashalg=alg, streng=cfg.get("tls") == 2)
        return ms, altes

    def _umleitung_melden(self, f: BaseException) -> bool:
        """G4 (seit 0.9.44): eine Umleitung auf https einmal je Lauf klar ins Protokoll. Rueckgabe: erkannt?"""
        if not umleitung_erkannt(f):
            return False
        if not self.umleitung_gemeldet:
            _LOG.error("%s", UMLEITUNG_TEXT)
            self.umleitung_gemeldet = True
        return True

    async def einmal_verbinden(self, cfg: dict, tabelle: dict) -> Miniserver:
        """Verbinden, anmelden, Struktur holen, Zustaende einschalten.

        JEDER Fehlerweg schliesst hinter sich zu. Bis 0.9.5 fehlte das: ein
        401 beim Token liess den WebSocket samt Leser-Task stehen, und die
        Warteschleife legte alle 5/10/20/40/80/120 s eine weitere Leiche an.
        Der Miniserver laesst nur 31 Clients gleichzeitig Zustaende empfangen.
        """
        ms, altes = self._bauen(cfg)
        try:
            await ms.verbinden(altes_token=altes)
            token_merken(str(ms.token.get("token") or altes), ms.kennung, ms.hashalg)
            await ms.struktur_holen()
            struktur_ablegen(ms, tabelle)
            await ms.zustaende_anfordern()
        except BaseException:
            await ms.schliessen()
            raise
        return ms

    async def laufen(self) -> int:
        cfg = config()
        tabelle = kacheltabelle()
        os.makedirs(ORDNER_BEFEHLE, exist_ok=True)
        os.makedirs(ORDNER_ANTWORTEN, exist_ok=True)
        # Tafel-1: das MQTT-Abo laeuft neben der Verbindung zum Miniserver.
        tafel_aufgabe = tafel_mqtt_starten(cfg, lambda: self.laeuft)
        # 0.9.49: der Leser der Haus-Themen (Kachel Abfahrt), nur mit Haken.
        haus_aufgabe = haus_mqtt_starten(cfg, lambda: self.laeuft)
        # Gruppe 12 (0.9.37): Abo-Datei fuer das Gateway V1, dann die Zustandswerte jede Minute ueber das Gateway.
        abo_datei_anlegen(cfg)
        status_aufgabe, status_sender = status_mqtt_starten(lambda: self.laeuft)
        takt = max(1, min(30, int(cfg.get("takt") or 2)))
        wartezeit = 5
        # G3 (0.9.44): tls=0 bei einem LoxBerry, der https fuehrt - einmal je Lauf melden, nicht umdeuten. Die
        # Konfiguration liest dieser Lauf nur hier; ein Speichern mit geaenderter Verbindung startet ihn neu.
        widerspruch = widerspruch_tls(cfg)
        if widerspruch:
            _LOG.warning("%s", widerspruch)

        while self.laeuft:
            ms = None
            try:
                ms = await self.einmal_verbinden(cfg, tabelle)
                self.ms = ms
                struktur = json_lesen(DATEI_STRUKTUR)
                index = zustands_index(struktur)
                hindex = haupt_index(struktur)
                letzter_verlauf = 0.0
                _LOG.info("Verbunden. %d Bausteine, %d Zustaende.",
                          len(struktur.get("bausteine") or []), len(ms.zustaende))
                wartezeit = 5
                letzte_pruefung = 0.0
                letztes_abbild = ""
                letztes_schreiben = 0.0
                letzter_zustand = 0.0
                while self.laeuft and ms.verbunden:
                    self._werte_seit = time.monotonic()
                    meld_flanke("miniserver", {"miniserver": 1})
                    await warteschlange(ms, struktur)
                    # Nur schreiben, wenn sich etwas geaendert hat. Bei einem
                    # Takt von 2 s waeren es sonst rund 86.000 Schreibvorgaenge
                    # am Tag auf die SD-Karte - fuer Werte, die sich nachts
                    # stundenlang nicht ruehren.
                    abbild = abbild_bauen(ms, index)
                    fingerabdruck = json.dumps(abbild["werte"], sort_keys=True)
                    # Alle 30 s einmal schreiben, auch ohne Aenderung - sonst
                    # haelt die Anzeigeseite die Werte fuer veraltet.
                    if fingerabdruck != letztes_abbild \
                            or time.time() - letztes_schreiben > 30:
                        letztes_abbild = fingerabdruck
                        letztes_schreiben = time.time()
                        json_schreiben(DATEI_ABBILD, abbild)
                    if int(cfg.get("verlauf") or 0) and time.time() - letzter_verlauf > 60:
                        letzter_verlauf = time.time()
                        verlauf_fortschreiben(ms, hindex, cfg.get("verlauf_punkte"))
                    if time.time() - letzter_zustand > 15:
                        letzter_zustand = time.time()
                        json_schreiben(DATEI_ZUSTAND, {
                            "ok": 1, "ts": int(time.time()), "weg": ms.weg,
                            "fehler": "", "miniserver": ms.host,
                            "bausteine": len(struktur.get("bausteine") or []),
                            "zustaende": len(ms.zustaende),
                            "msinfo": struktur.get("msinfo") or {},
                            "tabellen": dict(ms.tabellen)})
                    if time.time() - letzte_pruefung > 60:
                        letzte_pruefung = time.time()
                        try:
                            await ms.keepalive()
                        except Exception:
                            break
                        # Hat sich die Konfiguration im Miniserver geaendert?
                        try:
                            neu = await ms._befehl("jdev/sps/LoxAPPversion3")
                            alt = str(ms.struktur.get("lastModified") or "")
                            if neu and str(neu) != alt:
                                _LOG.info("Die Loxone-Konfiguration hat sich geaendert "
                                          "(%s -> %s). Struktur wird neu geholt.", alt, neu)
                                await ms.struktur_holen()
                                struktur_ablegen(ms, tabelle)
                                struktur = json_lesen(DATEI_STRUKTUR)
                                index = zustands_index(struktur)
                                # Bis 0.9.12 fehlte diese Zeile: 'index' wurde
                                # neu gebaut, 'hindex' nicht. Die Verlaufskurve
                                # schrieb danach fuer neue oder umgehaengte
                                # Bausteine nichts mehr fort und fuer geloeschte
                                # weiter - bis zum naechsten Neuverbinden.
                                hindex = haupt_index(struktur)
                        except Exception as f:
                            _LOG.info("Versionsabfrage misslungen: %s", f)
                            # Eine Zeitueberschreitung heisst: die Zuordnung
                            # von Befehl und Antwort ist nicht mehr sicher.
                            # Lieber neu verbinden als raten.
                            break
                    antworten_aufraeumen()
                    await asyncio.sleep(takt)
                # C7: die Schleife ist verlassen - Abriss, Zeitueberschreitung
                # oder Anhalten. Das Abbild sagt es, bevor es jemand liest.
                abbild_gestoert("Der Dienst wurde angehalten." if not self.laeuft
                                else "Die Verbindung zum Miniserver ist abgerissen.")
            except asyncio.CancelledError:
                if ms is not None:
                    await ms.schliessen()
                raise
            except Exception as f:
                _LOG.error("%s", f)
                # G4 (0.9.44): die Umleitung auf https sagt, was zu tun ist - einmal je Lauf im Protokoll, im
                # Zustand und im Abbild bei jedem Versuch.
                grund = UMLEITUNG_TEXT if self._umleitung_melden(f) else str(f)
                json_schreiben(DATEI_ZUSTAND, {"ok": 0, "ts": int(time.time()),
                                               "weg": "", "fehler": grund})
                abbild_gestoert(grund)
                self._ms_weg(grund)
                if int(cfg.get("http_rueckfall") or 0):
                    await self.http_weg(cfg, tabelle)
            finally:
                # Immer schliessen - auch nach einem Fehler. Sonst bleibt der
                # WebSocket offen und belegt einen der 31 Plaetze.
                if ms is not None:
                    await ms.schliessen()
                self.ms = None
            if not self.laeuft:
                break
            _LOG.info("Neuer Versuch in %d s.", wartezeit)
            for _ in range(wartezeit * 2):
                if not self.laeuft:
                    break
                await asyncio.sleep(0.5)
            wartezeit = min(120, wartezeit * 2)
        if tafel_aufgabe is not None:
            # Die Aufgabe sieht self.laeuft selbst und endet innerhalb einer
            # Sekunde; haengt sie, wird sie abgebrochen.
            try:
                await asyncio.wait_for(tafel_aufgabe, 5)
            except (asyncio.TimeoutError, asyncio.CancelledError):
                pass
        if haus_aufgabe is not None:
            # Wie die Tafel-Aufgabe: sie sieht self.laeuft und endet binnen einer Sekunde.
            try:
                await asyncio.wait_for(haus_aufgabe, 5)
            except (asyncio.TimeoutError, asyncio.CancelledError):
                pass
        # Gruppe 12 (0.9.37): die Werte-Aufgabe endet binnen 0,5 s; danach EINMAL ok 0 (Entwurf 2.1) - das
        # Abbild sagt "gestoert" schon (abbild_gestoert beim Verlassen der Schleife).
        try:
            await asyncio.wait_for(status_aufgabe, 5)
        except (asyncio.TimeoutError, asyncio.CancelledError):
            pass
        status_sender.abmelden()
        return 0

    async def http_weg(self, cfg: dict, tabelle: dict) -> None:
        """Notnagel: Zustaende einzeln ueber HTTP holen.

        Das belastet den Miniserver mit einer Anfrage je Baustein und Takt.
        Deshalb ist der Takt hier von Haus aus deutlich langsamer, und es wird
        laut ins Log geschrieben - damit niemand den Notnagel fuer den
        Regelbetrieb haelt.

        Vier Dinge waren bis 0.9.5 falsch:

        1. Der Weg setzte 'self.ms' voraus, das erst NACH einer erfolgreichen
           WebSocket-Verbindung gesetzt wird. In genau den Faellen, fuer die
           der Notnagel gedacht ist, griff er also nicht. Jetzt baut er sich
           seinen eigenen Client aus dem gespeicherten Token.
        2. Der Zaehler 'fehler' wurde nie zurueckgesetzt; sechs Bausteine ohne
           Zustaende brachen den ganzen Weg mit "Auch der HTTP-Weg antwortet
           nicht mehr" ab, obwohl der Miniserver einwandfrei antwortete.
        3. Die Aufrufe blockierten die Ereignisschleife. Jetzt laufen sie in
           einem Nebenlaeufer.
        4. Das Abbild meldete 'ok: 0', obwohl frische Werte ankamen - das
           Tablet zeigte eine Stoerung an, waehrend es Werte bekam.
        """
        token, kennung, alg = token_holen()
        if not token:
            _LOG.info("Kein gespeichertes Token - der HTTP-Notnagel entfaellt.")
            return
        try:
            ms, _ = self._bauen(cfg)
        except LoxFehler as f:
            _LOG.info("HTTP-Notnagel nicht moeglich: %s", f)
            return
        ms.token = {"token": token}
        ms.hashalg = alg or "SHA256"
        struktur = json_lesen(DATEI_STRUKTUR)
        index = zustands_index(struktur)
        # H4 (Durchgang 29.09.2026): nur die Bausteine, die auf einer Seite
        # stehen, dazu das Wetter. Bis 0.9.25 fragte der Notnagel JEDEN
        # Baustein der Anlage einzeln ab, ohne Pause zwischen den Runden - an
        # der Attrappe mit 638 Bausteinen 1276 Zustaende und 1278
        # TCP-Verbindungen in 113,7 s statt 60 s (gemessen, B5 des
        # MQTT-Pruefers). Das belastet genau den Miniserver, der gerade
        # schwaechelt.
        gebraucht = notnagel_bausteine(struktur, cfg)
        # Nur Bausteine, die ueberhaupt einen Zustand haben.
        # Der HAUPTzustand, nicht irgendeiner. Bis 0.9.12 stand hier
        # values()[0] - also der Zustand, den Loxone in 'states' zufaellig
        # zuerst nennt. Der Wert aus jdev/sps/io/<uuid>/state landete damit in
        # einem beliebigen Platz, und abbild_bauen() bildet ihn ueber
        # zustands_index() genau auf dessen Rolle ab. Bei einer Jalousie
        # (haupt = position) konnte so 'up' den Positionswert tragen. Bei
        # einem Switch mit dem einzigen Zustand 'active' faellt das nie auf -
        # deshalb konnte der Notnagel oberflaechlich funktionieren und
        # trotzdem falsch sein. 'haupt' steht in jedem Baustein bereit;
        # haupt_index() nutzt es zwanzig Zeilen weiter oben genau dafuer.
        paare = [(b["uuid"], _haupt_zustand(b))
                 for b in (struktur.get("bausteine") or [])
                 if (b.get("zustaende") or {}) and str(b.get("uuid") or "") in gebraucht]
        if not paare:
            _LOG.info("Kein Baustein einer Seite ist zwischengespeichert - der "
                      "HTTP-Notnagel entfaellt.")
            return
        takt = max(5, min(120, int(cfg.get("http_takt") or 10)))
        _LOG.warning("Der WebSocket steht nicht. Es wird auf HTTP-Abfrage "
                     "zurueckgefallen: %d Bausteine der Seiten alle %d s. Das ist der "
                     "Notnagel, nicht der Regelweg.", len(paare), takt)
        ms.weg = "http"
        schleife = asyncio.get_running_loop()
        ende = time.time() + 60
        while self.laeuft and time.time() < ende:
            try:
                marke = await schleife.run_in_executor(None, ms.http_marke)
            except Exception as f:
                _LOG.warning("Der HTTP-Weg bekommt keine Beglaubigung: %s", f)
                # G4 (0.9.44): auch der HTTP-Weg kann umgeleitet werden.
                abbild_gestoert(UMLEITUNG_TEXT if self._umleitung_melden(f)
                                else "Notnagel: keine Beglaubigung - %s" % f)
                return
            fehler = 0
            for buuid, zuuid in paare:
                # H4: die Frist gilt auch innerhalb einer Runde.
                if not self.laeuft or time.time() >= ende:
                    break
                try:
                    ms.zustaende[zuuid] = await schleife.run_in_executor(
                        None, ms.http_zustand, buuid, marke)
                except Exception as f_z:
                    fehler += 1
                    if fehler > 5:
                        _LOG.warning("Auch der HTTP-Weg antwortet nicht mehr "
                                     "(%d Fehlversuche hintereinander).", fehler)
                        abbild_gestoert(UMLEITUNG_TEXT if self._umleitung_melden(f_z)
                                        else "Notnagel: der HTTP-Weg antwortet nicht mehr.")
                        return
                else:
                    fehler = 0
            self._werte_seit = time.monotonic()
            meld_flanke("miniserver", {"miniserver": 1})
            json_schreiben(DATEI_ABBILD, abbild_bauen(ms, index, ok=1))
            json_schreiben(DATEI_ZUSTAND, {
                "ok": 1, "ts": int(time.time()), "weg": "http",
                "fehler": "Notnagel: der WebSocket steht nicht.",
                "miniserver": ms.host,
                "bausteine": len(paare), "zustaende": len(ms.zustaende)})
            # H4: ZWISCHEN den Runden pausieren - in kurzen Schritten, damit
            # ein Anhalten nicht einen ganzen Takt wartet, und nicht ueber
            # die Frist hinaus.
            pause_ende = min(ende, time.time() + takt)
            while self.laeuft and time.time() < pause_ende:
                await asyncio.sleep(min(0.5, max(0.01, pause_ende - time.time())))


# ---------------------------------------------------------------------------
# Betriebsarten
# ---------------------------------------------------------------------------

async def einmal() -> int:
    cfg, tabelle = config(), kacheltabelle()
    d = Dienst()
    ms = None
    try:
        ms = await d.einmal_verbinden(cfg, tabelle)
        await asyncio.sleep(2)          # den ersten Schwall Zustaende abwarten
        struktur = json_lesen(DATEI_STRUKTUR)
        json_schreiben(DATEI_ABBILD, abbild_bauen(ms, zustands_index(struktur)))
        json_schreiben(DATEI_ZUSTAND, {"ok": 1, "ts": int(time.time()), "weg": ms.weg,
                                       "fehler": "", "miniserver": ms.host,
                                       "bausteine": len(struktur.get("bausteine") or []),
                                       "zustaende": len(ms.zustaende),
                                       "msinfo": struktur.get("msinfo") or {},
                                       "tabellen": dict(ms.tabellen)})
        print("Struktur und Abbild geschrieben: %d Bausteine, %d Zustaende."
              % (len(struktur.get("bausteine") or []), len(ms.zustaende)))
        return 0
    except Exception as f:
        print("Fehlgeschlagen: %s" % f)
        grund = UMLEITUNG_TEXT if umleitung_erkannt(f) else str(f)     # G4 (0.9.44)
        if grund != str(f):
            print(grund)
        json_schreiben(DATEI_ZUSTAND, {"ok": 0, "ts": int(time.time()), "fehler": grund})
        return 1
    finally:
        if ms is not None:
            await ms.schliessen()


async def anmeldeprobe() -> int:
    """Einmal anmelden, das Ergebnis nennen, wieder abmelden.

    Der Knopf im Reiter Test. Er beantwortet genau eine Frage - kommen die
    Zugangsdaten durch? - ohne den Dienst zu starten und ohne etwas zu
    schalten. Er schliesst hinter sich zu; ein Prueflauf, der einen der 31
    Plaetze liegen laesst, waere schlimmer als keiner.
    """
    cfg = config()
    d = Dienst()
    ms = None
    t0 = time.time()
    try:
        ms, altes = d._bauen(cfg)
        print("Miniserver %s:%d, Benutzer '%s'" % (ms.host, ms.port, ms.benutzer))
        # G1/G3 (0.9.44): wie verbunden wird und warum.
        print("Verbindung: %s, Port %d (Einstellung tls=%s)" % ("wss/https" if ms.tls else "ws/http", ms.port,
                                                              cfg.get("tls")))
        w = widerspruch_tls(cfg)
        if w:
            print("[INFO] %s" % w)
        print("Gespeichertes Token: %s" % ("vorhanden" if altes else "keines"))
        await ms.verbinden(altes_token=altes)
        token_merken(str(ms.token.get("token") or altes), ms.kennung, ms.hashalg)
        print("[OK]   Anmeldung durchgegangen (%.1f s), Hashverfahren %s"
              % (time.time() - t0, ms.hashalg or "unbekannt"))
        try:
            stand = await ms._befehl("jdev/sps/LoxAPPversion3", zeit=15)
            print("[OK]   Stand der Loxone-Konfiguration: %s" % stand)
        except Exception as f:
            print("[FEHL] Die Versionsabfrage kam nicht durch: %s" % f)
            return 1
        return 0
    except Exception as f:
        print("[FEHL] %s" % f)
        if umleitung_erkannt(f):
            print("       %s" % UMLEITUNG_TEXT)       # G4 (0.9.44)
        return 1
    finally:
        if ms is not None:
            await ms.schliessen()
            print("Verbindung wieder geschlossen.")


async def visuprobe() -> int:
    """Das Visualisierungs-Passwort pruefen, ohne etwas zu schalten.

    Loxone bietet dafuer einen eigenen Dienst an
    ("jdev/sps/checkuservisupwd/{hash}", [K, Seite 15]) - deshalb muss hier
    nichts an einem echten Baustein ausprobiert werden. Kein Geraet bewegt
    sich, keine Alarmanlage wird scharf.
    """
    cfg = config()
    d = Dienst()
    ms = None
    pw = visu_passwort()
    if not pw:
        print("[FEHL] Es ist kein Visualisierungs-Passwort hinterlegt.")
        print("       Reiter Einstellungen, Abschnitt Miniserver.")
        return 1
    try:
        ms, altes = d._bauen(cfg)
        await ms.verbinden(altes_token=altes)
        token_merken(str(ms.token.get("token") or altes), ms.kennung, ms.hashalg)
        ok = await ms.visu_pruefen(pw)
        if ok:
            print("[OK]   Das Visualisierungs-Passwort stimmt.")
            print("       Gesicherte Bausteine lassen sich damit schalten, sobald")
            print("       der Haken im Reiter Einstellungen gesetzt ist.")
            return 0
        print("[FEHL] Der Miniserver weist das Visualisierungs-Passwort ab.")
        print("       Geprueft wurde ueber jdev/sps/checkuservisupwd - es wurde")
        print("       dabei nichts geschaltet.")
        return 1
    except Exception as f:
        print("[FEHL] %s" % f)
        return 1
    finally:
        if ms is not None:
            await ms.schliessen()


async def httpprobe() -> int:
    """Den HTTP-Notnagel EINMAL an einem Baustein ausprobieren.

    Grund: dass 'jdev/sps/io/{uuid}/state' ein gueltiger Befehl ist, steht in
    keinem der beiden Loxone-Dokumente. Statt das im Quelltext zu behaupten,
    wird es hier an der eigenen Anlage gemessen.
    """
    cfg = config()
    d = Dienst()
    token, kennung, alg = token_holen()
    if not token:
        print("[FEHL] Kein gespeichertes Token. Erst 'Anmeldung jetzt pruefen'.")
        return 1
    struktur = json_lesen(DATEI_STRUKTUR)
    # Derselbe Griff wie im Notnagel - siehe _haupt_zustand().
    paare = [(b["uuid"], b.get("name"), _haupt_zustand(b))
             for b in (struktur.get("bausteine") or []) if (b.get("zustaende") or {})]
    if not paare:
        print("[FEHL] Keine Struktur zwischengespeichert. Erst 'Struktur holen'.")
        return 1
    try:
        ms, _ = d._bauen(cfg)
    except LoxFehler as f:
        print("[FEHL] %s" % f)
        return 1
    ms.token = {"token": token}
    ms.hashalg = alg or "SHA256"
    buuid, name, _z = paare[0]
    try:
        marke = ms.http_marke()
        wert = ms.http_zustand(buuid, marke)
        print("[OK]   HTTP-Abfrage an '%s' beantwortet: %r" % (name, wert))
        print("       Der Notnagel traegt an dieser Anlage.")
        return 0
    except Exception as f:
        print("[FEHL] HTTP-Abfrage an '%s' misslungen: %s" % (name, f))
        if umleitung_erkannt(f):
            print("       %s" % UMLEITUNG_TEXT)       # G4 (0.9.44)
        print("       Der Notnagel traegt hier NICHT. Im Reiter Einstellungen")
        print("       abschalten, dann sucht der Dienst nicht vergeblich.")
        return 1


async def entwurf_erzeugen(von_vorn: bool = False) -> int:
    tabelle = kacheltabelle()
    struktur = json_lesen(DATEI_STRUKTUR)
    if not struktur.get("bausteine"):
        # Ohne Struktur laesst sich nichts entwerfen - dann erst verbinden.
        # C1: das ist ein Einmallauf gegen den Miniserver - er nimmt die Sperre.
        if not sperre_nehmen():
            print(SPERRE_BELEGT)
            return 3
        if await einmal() != 0:
            return 1
        struktur = json_lesen(DATEI_STRUKTUR)
    roh = {"controls": {}, "rooms": {}, "cats": {}, "lastModified": struktur.get("lastModified")}
    for b in struktur["bausteine"]:
        roh["controls"][b["uuid"]] = {
            "name": b["name"], "type": b["loxtyp"], "uuidAction": b["uuid"],
            "room": b["raum"], "cat": b["kategorie"], "defaultRating": b["bewertung"],
            "isFavorite": bool(b["favorit"]), "isSecured": bool(b["gesichert"]),
            "states": b["zustaende"], "details": b.get("details") or {}}
    for k, v in (struktur.get("raeume") or {}).items():
        roh["rooms"][k] = {"name": v.get("name"), "defaultRating": v.get("bewertung") or 0}
    for k, v in (struktur.get("kategorien") or {}).items():
        roh["cats"][k] = {"name": v.get("name")}
    # C11/C12 (Durchgang 29.09.2026): unter der gemeinsamen Sperre mit der
    # Oberflaeche, mit 0600 (die Datei traegt die PIN-Pruefwerte), und eine
    # beschaedigte seiten.json wird nicht still ueberschrieben - bis 0.9.25
    # las sie sich als leer, und "ergaenzen" machte einen neuen Entwurf daraus.
    with datei_sperre(DATEI_SEITEN_SPERRE):
        alt = None
        if not von_vorn:
            alt, lage = json_lesen_streng(DATEI_DASHBOARD)
            if lage in ("kaputt", "unlesbar"):
                print("Fehlgeschlagen: seiten.json ist beschaedigt (%s). Die Abschrift liegt "
                      "als seiten.json.kaputt daneben; es wurde nichts geschrieben. "
                      "'Von vorn anfangen' ersetzt die Datei ausdruecklich." % lage)
                return 1
        neu = entwurf_bauen(roh, tabelle, alt)
        if not json_schreiben(DATEI_DASHBOARD, neu, 0o600):
            print("Fehlgeschlagen: seiten.json liess sich nicht schreiben.")
            return 1
    print("Entwurf gespeichert: %d Seiten, %d Kacheln."
          % (len(neu["seiten"]), sum(len(s["kacheln"]) for s in neu["seiten"])))
    return 0


def verbindungsart_pruefungen() -> list[tuple[bool, str]]:
    """Seit 0.9.44 (Punkt G): die Wahl der Verbindungsart und die Erkennung der Umleitung, ohne Miniserver. Die
    LoxBerry-Angaben wie am Geraet gemessen (11.11.2026: Transport https, Preferhttps "1", Porthttps "443",
    Port "80"). Rueckgabe: (bestanden, Text) je Pruefung."""
    e: list[tuple[bool, str]] = []
    e.append((VORGABEN.get("tls") == "auto", "Vorgabe tls fuer neue Installationen: auto (gefunden %r)"
              % (VORGABEN.get("tls"),)))
    gemessen = {"Transport": "https", "Preferhttps": "1", "Porthttps": "443", "Port": "80"}
    lb_https = {"quelle": "loxberry", "port": 80, "porthttps": "443", "lb_https": lb_sagt_https(gemessen)}
    lb_http = {"quelle": "loxberry", "port": 80, "porthttps": None,
               "lb_https": lb_sagt_https({"Transport": "http", "Preferhttps": "0"})}
    eigen = {"quelle": "eigen", "port": 8080, "porthttps": None, "lb_https": True}
    faelle = [
        ({"tls": "auto"}, lb_https, (True, 443)),
        ({"tls": "auto"}, lb_http, (False, 80)),
        ({"tls": 0}, lb_https, (False, 80)),
        ({"tls": 1}, lb_http, (True, 443)),
        ({"tls": 2}, lb_http, (True, 443)),
        ({"tls": 1}, dict(lb_https, porthttps="8443"), (True, 8443)),
        ({"tls": 1}, dict(lb_https, porthttps="x"), (True, 443)),
        ({"tls": 1}, dict(lb_https, porthttps="70000"), (True, 443)),
        ({}, lb_https, (True, 443)),
        ({"tls": "auto"}, eigen, (True, 8080)),
        ({"tls": 0}, eigen, (False, 8080)),
    ]
    for cfg_v, d_v, soll in faelle:
        try:
            ist = verbindungsart(cfg_v, d_v)
        except LoxFehler as f:
            ist = ("FEHLER", str(f)[:40])
        e.append((ist == soll, "verbindungsart(tls=%r, %s, LoxBerry https=%s) -> %s (erwartet %s)"
                  % (cfg_v.get("tls", "fehlt"), d_v["quelle"], d_v["lb_https"], ist, soll)))
    for falsch in ("ja", "0", "1", "2", 3, 1.0, 2.0, True, None, [1]):
        try:
            verbindungsart({"tls": falsch}, lb_https)
            abgewiesen = False
        except LoxFehler:
            abgewiesen = True
        e.append((abgewiesen, "verbindungsart(tls=%r) wird abgewiesen, nicht gedeutet" % (falsch,)))
    e += [(gut, "ms_tls: " + text) for gut, text in ms_tls.selbsttest()]
    # Derselbe Weg wie in _bauen(): das Objekt traegt WebSocket und HTTP.
    tls, port = verbindungsart({"tls": "auto"}, lb_https)
    m = Miniserver("192.0.2.10", port, "pruef", "", tls=tls)
    e.append((m.tls and m.port == 443 and m._http_basis == "https://192.0.2.10:443",
              "auto bei LoxBerry https: Client mit TLS, Port %d, HTTP-Basis %s" % (m.port, m._http_basis)))
    tls, port = verbindungsart({"tls": 0}, lb_https)
    m = Miniserver("192.0.2.10", port, "pruef", "", tls=tls)
    e.append((not m.tls and m.port == 80 and m._http_basis == "http://192.0.2.10:80",
              "tls=0: Client ohne TLS, Port %d, HTTP-Basis %s" % (m.port, m._http_basis)))
    e.append((bool(widerspruch_tls({"tls": 0}, lb_https)) and not widerspruch_tls({"tls": "auto"}, lb_https)
              and not widerspruch_tls({"tls": 0}, lb_http) and not widerspruch_tls({"tls": 1}, lb_https),
              "Widerspruch nur bei tls=0 und LoxBerry https gemeldet"))

    class InvalidURI(Exception):
        pass

    class _Antwort:
        status_code = 302
        headers = {"Location": "https://x.dyndns.loxonecloud.com/ws/rfc6455"}

    class InvalidStatus(Exception):
        response = _Antwort()

    class HTTPError(Exception):
        code = 308
        headers = {"Location": "https://x.dyndns.loxonecloud.com/jdev/sys/getkey"}

    class NachHttp(Exception):
        code = 301
        headers = {"Location": "http://192.0.2.10/"}

    nachgebaut = InvalidURI("https://192-0-2-10.0000000000AA.dyndns.loxonecloud.com/ws/rfc6455 "
                            "isn't a valid URI: scheme isn't ws or wss")
    e.append((umleitung_erkannt(nachgebaut) and umleitung_erkannt(InvalidStatus("302"))
              and umleitung_erkannt(HTTPError("308"))
              and not umleitung_erkannt(NachHttp("301"))
              and not umleitung_erkannt(LoxFehler("Zeitueberschreitung"))
              and not umleitung_erkannt(OSError("Connection refused")),
              "Umleitung auf https erkannt (InvalidURI, 302 und 308 mit https), andere Fehler nicht"))
    return e


def selbsttest() -> int:
    zeilen: list[tuple[int, str]] = []
    zeilen.append((1, "Python %s" % sys.version.split()[0]))
    for paket in ("websockets", "cryptography"):
        try:
            __import__(paket)
            zeilen.append((1, "Paket %s geladen" % paket))
        except ImportError:
            zeilen.append((0, "Paket %s fehlt - ohne das geht nichts. "
                              "Plugin neu installieren." % paket))
    # D2 (0.9.37): Ordner nur in der Anlage anlegen; aus einem Archiv oder einer Kopie heraus nichts.
    if not IN_DER_ANLAGE:
        zeilen.append((0, "Kein eingerichtetes Plugin (ausgepacktes Archiv oder Pruefordner: %s) - nichts "
                          "angelegt. Den Selbsttest aus <LoxBerry-Wurzel>/bin/plugins/<ordner> aufrufen oder "
                          "LBHOMEDIR und LBPPLUGINDIR setzen." % HIER))
    for name, p in ((("Konfiguration", CONFIGDIR), ("Daten", DATADIR), ("Log", LOGDIR))
                    if IN_DER_ANLAGE else ()):
        os.makedirs(p, exist_ok=True)
        zeilen.append((1 if os.access(p, os.W_OK) else 0,
                       "Ordner %s beschreibbar: %s" % (name, p)))
    try:
        d = miniserver_daten(str(config().get("miniserver") or "1"))
        d_fehler = ""
    except LoxFehler as f:
        d, d_fehler = {}, str(f)
    if d_fehler:
        zeilen.append((0, d_fehler))
    elif not d:
        zeilen.append((0, "Kein Miniserver gefunden. Unter System, Miniserver eintragen."))
    else:
        zeilen.append((1, "Miniserver '%s' auf %s:%d, Zugangsdaten aus %s"
                       % (d["name"], d["adresse"], d["port"],
                          "der LoxBerry-Konfiguration" if d["quelle"] == "loxberry"
                          else "der eigenen Datei")))
        zeilen.append((1 if d.get("benutzer") else 0,
                       "Benutzername hinterlegt" if d.get("benutzer")
                       else "Kein Benutzername hinterlegt"))
        zeilen.append((1 if d.get("passwort") else -1,
                       "Kennwort hinterlegt" if d.get("passwort")
                       else "Kein Kennwort hinterlegt - das geht nur bei einem "
                            "Benutzer ohne Kennwort"))
        # G1/G3 (0.9.44): wie der Dienst mit DIESER Konfiguration verbinden wuerde.
        cfg_jetzt = config()
        try:
            v_tls, v_port = verbindungsart(cfg_jetzt, d)
            w = widerspruch_tls(cfg_jetzt, d)
            zeilen.append((0 if w else 1, w or "Verbindungsart: tls=%s, der LoxBerry sagt %s; verbunden wird mit "
                           "%s, Port %d" % (cfg_jetzt.get("tls"), "https" if d.get("lb_https") else "http",
                                            "wss/https" if v_tls else "ws/http", v_port)))
        except LoxFehler as f:
            zeilen.append((0, str(f)))
    t = kacheltabelle()
    zeilen.append((1 if t.get("typen") else 0,
                   "Kacheltabelle: %d eigene Typen" % len(t.get("typen") or {})))
    s = json_lesen(DATEI_STRUKTUR)
    zeilen.append((1 if s.get("bausteine") else -1,
                   "Struktur zwischengespeichert: %d Bausteine, Stand %s"
                   % (len(s.get("bausteine") or []), s.get("lastModified") or "-")
                   if s.get("bausteine") else
                   "Noch keine Struktur geholt - Dienst starten oder 'Jetzt holen'"))
    db = json_lesen(DATEI_DASHBOARD)
    zeilen.append((1 if db.get("seiten") else -1,
                   "Dashboard: %d Seiten, %d Kacheln"
                   % (len(db.get("seiten") or []),
                      sum(len(x.get("kacheln") or []) for x in (db.get("seiten") or [])))
                   if db.get("seiten") else "Noch kein Dashboard - Entwurf erzeugen"))

    z = json_lesen(DATEI_ZUSTAND)
    tab = z.get("tabellen") if isinstance(z.get("tabellen"), dict) else {}
    # Auch mit lauter Nullen zeigen: eine Pruefung, die bei 0 verschwindet,
    # beantwortet die Frage "kommt ueberhaupt etwas an?" gerade dann nicht,
    # wenn man sie stellt. Bis 0.9.12 hing die Zeile an zwei Zaehlern, die
    # nie erhoeht wurden, und war damit unerreichbar.
    #
    # Fehlt das Feld ganz (vor dem ersten Lauf dieser Fassung), entfaellt
    # die Zeile - dann ist nichts zu sagen, und nichts wird behauptet.
    if tab:
        zeilen.append((-1, "Ereignistabellen seit dem Verbindungsaufbau: "
                           "%d Wetter, %d Tageszeit (beide werden ausgewertet), "
                           "%d Binaerdatei abgefangen."
                       % (int(tab.get("wetter") or 0), int(tab.get("tageszeit") or 0),
                          int(tab.get("bindatei") or 0))))
    _t, _k, alg = token_holen()
    zeilen.append((1 if alg else -1,
                   "Hashverfahren des Benutzers gemerkt: %s" % alg if alg
                   else "Hashverfahren noch nicht gemerkt - beim ersten Anmelden "
                        "wird es aus getkey2 uebernommen"))

    print("Selbsttest des Dashboard-Dienstes")
    fehlt = 0
    for stand, text in zeilen:
        print({1: "[OK]   ", 0: "[FEHL] ", -1: "[INFO] "}[stand] + text)
        fehlt += 1 if stand == 0 else 0
    print()
    # Einmal aufrufen, nicht zweimal: die Pruefungen stellen einen
    # Verbindungsschluss und eine verspaetete Antwort nach und wuerden ihre
    # Protokollzeilen sonst doppelt schreiben. Waehrenddessen wird der
    # Protokollkanal des Clients stillgelegt - diese Meldungen gehoeren zum
    # Pruefaufbau, nicht zum Betrieb.
    _leise = logging.getLogger("dashboard.lox")
    _stufe = _leise.level
    _leise.setLevel(logging.WARNING)
    try:
        pruefungen = selbstpruefung()
    finally:
        _leise.setLevel(_stufe)
    print("Bausteine des Miniserver-Clients, einzeln geprueft (%d Pruefungen):"
          % len(pruefungen))
    for ok, text in pruefungen:
        print(("[OK]   " if ok else "[FEHL] ") + text)
        fehlt += 0 if ok else 1
    print()
    g_pruef = verbindungsart_pruefungen()
    print("Verbindungsart und Umleitung, einzeln geprueft (%d Pruefungen, seit 0.9.44):" % len(g_pruef))
    for ok, text in g_pruef:
        print(("[OK]   " if ok else "[FEHL] ") + text)
        fehlt += 0 if ok else 1
    print()
    print("An EINEM Miniserver gemessen (07.09.2026, Fassung 17.2.8.28):")
    print("  - Anmeldung, Hashverfahren des Benutzers SHA1")
    print("  - Wiederanmeldung mit gespeichertem Token")
    print("  - Strukturdatei: 666 Bausteine, 3610 Zustaende")
    print("  - 'jdev/sps/io/<uuid>/state' traegt als HTTP-Notnagel")
    print("  - die Kachel-Befehle wirken: an einer Steckdose ueber den Endpunkt")
    print("    geschaltet, im Abbild nach 1 s nachgezogen, Ausgangszustand")
    print("    wiederhergestellt; vier Gegenproben wurden abgewiesen")
    print("  Ob es auf IHRER Anlage ebenso ist, sagen die Knoepfe im Reiter Test.")
    print()
    print("Nicht geprueft, weil dafuer ein echter Miniserver noetig ist:")
    print("  - ob der Weg fuer gesicherte Bausteine traegt (es ist kein")
    print("    Visualisierungs-Passwort hinterlegt, an dem man es messen koennte)")
    print("  - wie schnell die Anzeige bei Ihrer Anzahl Bausteine nachzieht")
    return 1 if fehlt else 0


_SPERRE = None
SPERRE_BELEGT = (
    "Der Dienst laeuft und haelt die Verbindung zum Miniserver selbst. Dieser Einmallauf "
    "wuerde eine zweite Anmeldung oeffnen und das gemerkte Token ueberschreiben - er endet "
    "deshalb, ohne etwas zu tun (Rueckgabewert 3). Die Struktur holt der laufende Dienst "
    "von selbst neu, sobald sich die Loxone-Konfiguration aendert. Fuer eine Probe den "
    "Dienst kurz anhalten.")


def sperre_nehmen() -> bool:
    """C1 (Durchgang 29.09.2026): die Einzelinstanz-Sperre (fcntl.flock auf
    dienst.lock, ohne Warten). Das Handle bleibt bis zum Prozessende offen;
    faellt es, faellt die Sperre. Python-Dateien werden seit 3.4 nicht an
    Kindprozesse vererbt (PEP 446). Bauart BLE-Scanner NG 1.3.20.
    Rueckgabe False nur, wenn ein anderer sie haelt; ohne fcntl oder bei einem
    anderen Fehler wird ohne Sperre weitergearbeitet (mit Protokollzeile)."""
    global _SPERRE
    if _SPERRE is not None:
        return True
    try:
        import fcntl
    except ImportError:
        return True
    try:
        os.makedirs(DATADIR, exist_ok=True)
        fh = open(DATEI_SPERRE, "a")
    except OSError as f:
        _LOG.warning("Sperrdatei %s nicht zu oeffnen (%s) - weiter ohne Sperre.", DATEI_SPERRE, f)
        return True
    try:
        fcntl.flock(fh.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError as f:
        fh.close()
        if f.errno in (errno.EAGAIN, errno.EACCES, errno.EWOULDBLOCK):
            return False
        _LOG.warning("Sperrdatei %s nicht zu nehmen (%s) - weiter ohne Sperre.", DATEI_SPERRE, f)
        return True
    _SPERRE = fh
    return True


def einmallauf(lauf) -> int:
    """Ein Einmallauf gegen den Miniserver - nur mit der Sperre (C1)."""
    if not sperre_nehmen():
        print(SPERRE_BELEGT)
        return 3
    return asyncio.run(lauf())


def konfiguration_vervollstaendigen() -> str:
    """Seit 0.9.43 (Regeln/05): fehlende Vorgaben einmal in dashboard.json schreiben - beim Dienststart.

    Geschrieben wird ueber bin/db_vervollstaendigen.php und damit ueber db_config_vervollstaendigen() in
    db_lib.php, nicht von hier: ein Schreiber fuer ein Format. Am Geraet fehlten am 11.11.2026 ansage_ein,
    ansage_frist und ansage_gong. Die Protokollzeile mit den Namen schreibt db_lib.php in dieselbe Datei; hier
    steht eine Zeile nur, wenn der Aufruf scheiterte - nie ein Wert. Waehrend einer Aktualisierung (Marke)
    schreibt das PHP-Stueck nichts; dann holt es postupgrade.sh nach.
    Rueckgabe: die Ausgabezeile des Skripts oder "" (fuer die Pruefung)."""
    import subprocess  # noqa: PLC0415
    skript = os.path.join(str(HIER), "db_vervollstaendigen.php")
    if not os.path.isfile(skript):
        _LOG.warning("Konfiguration nicht vervollstaendigt: bin/db_vervollstaendigen.php fehlt.")
        return ""
    php = "php"
    for k in ("/usr/bin/php", "/usr/local/bin/php"):
        if os.path.isfile(k):
            php = k
            break
    umgebung = dict(os.environ, LBHOMEDIR=HOME, LBPPLUGINDIR=ORDNER)
    try:
        r = subprocess.run([php, skript, ORDNER], stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                           env=umgebung, timeout=20, check=False)
    except (OSError, subprocess.SubprocessError) as fehler:
        _LOG.warning("Konfiguration nicht vervollstaendigt: Aufruf von db_vervollstaendigen.php scheiterte (%s)",
                     type(fehler).__name__)
        return ""
    zeilen = r.stdout.decode("utf-8", "replace").strip().splitlines()
    zeile = zeilen[-1] if zeilen else ""
    if r.returncode != 0 or not zeile.startswith("VERVOLLSTAENDIGEN;"):
        _LOG.warning("Konfiguration nicht vervollstaendigt: Rueckgabe %s, Ausgabe %r", r.returncode, zeile[:200])
    return zeile


def main() -> int:
    einmalig =("--selbsttest", "--einmal", "--entwurf", "--anmeldeprobe",
                "--httpprobe", "--visuprobe")
    # 0.9.42 (K8a): ein unbekannter Schalter (Tippfehler --selbtest) startet nicht den Dauerdienst.
    fremd = [a for a in sys.argv[1:] if a not in einmalig and a != "--von-vorn"]
    if fremd:
        sys.stderr.write("FEHLER: unbekannter Schalter %s. Erlaubt sind: %s. Es wurde nichts gestartet.\n"
                         % (", ".join(fremd), ", ".join(einmalig + ("--von-vorn",))))
        return 2
    log_einrichten(nach_stdout=any(a in sys.argv for a in einmalig))
    if "--selbsttest" in sys.argv:
        return selbsttest()
    if "--einmal" in sys.argv:
        return einmallauf(einmal)
    if "--entwurf" in sys.argv:
        return asyncio.run(entwurf_erzeugen("--von-vorn" in sys.argv))
    if "--anmeldeprobe" in sys.argv:
        return einmallauf(anmeldeprobe)
    if "--httpprobe" in sys.argv:
        return einmallauf(httpprobe)
    if "--visuprobe" in sys.argv:
        return einmallauf(visuprobe)

    # D2 (0.9.37): der Dauerbetrieb nur in der Anlage - aus einem Archiv heraus legte er deren Ordner an.
    if not IN_DER_ANLAGE:
        sys.stderr.write("FEHLER: %s liegt nicht in der Installation unter %s (ausgepacktes Archiv oder "
                         "Pruefordner). Der Dienst startet nicht, es wurde nichts angelegt.\n" % (HIER, HOME or "-"))
        return 2
    os.makedirs(DATADIR, exist_ok=True)
    # C1: ein zweiter Dienst endet sofort mit 3 - er laeuft nicht daneben her.
    # Bis 0.9.25 gab es keine Sperre: zwei Waechter in derselben Sekunde
    # ergaben zwei Dienste mit zwei Sitzungen am Miniserver (gemessen).
    if not sperre_nehmen():
        msg = ("Der Dashboard-Dienst laeuft bereits (Sperre %s belegt) - dieser zweite "
               "Start endet." % DATEI_SPERRE)
        _LOG.warning("%s", msg)
        sys.stderr.write(msg + "\n")
        return 3
    with open(DATEI_PID, "w", encoding="utf-8") as fh:
        fh.write(str(os.getpid()))
    # 0.9.43: fehlende Vorgaben einmal in die Datei, bevor der Dienst die Konfiguration liest (Regeln/05).
    konfiguration_vervollstaendigen()
    d = Dienst()
    signal.signal(signal.SIGTERM, d.anhalten)
    signal.signal(signal.SIGINT, d.anhalten)
    _LOG.info("Dienst gestartet (PID %d).", os.getpid())
    try:
        return asyncio.run(d.laufen())
    finally:
        # C7: das Abbild sagt, dass niemand mehr schreibt.
        abbild_gestoert("Der Dienst wurde beendet.")
        _LOG.info("Dienst beendet.")
        # C2 (Durchgang 29.09.2026): die PID-Datei nur loeschen, wenn sie die
        # EIGENE Nummer traegt. Bis 0.9.25 loeschte ein beendeter zweiter
        # Dienst die Datei des ersten, und der Endpunkt wies danach jeden
        # Befehl mit 503 ab, obwohl ein Dienst lief (gemessen, pidfolge.sh).
        try:
            with open(DATEI_PID, encoding="utf-8") as fh:
                inhalt = fh.read().strip()
        except OSError:
            inhalt = ""
        if inhalt == str(os.getpid()):
            try:
                os.remove(DATEI_PID)
            except OSError:
                pass


if __name__ == "__main__":
    sys.exit(main())
