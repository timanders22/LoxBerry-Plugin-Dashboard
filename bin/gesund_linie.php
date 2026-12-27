<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Dashboard',
    'bibliothek' => 'html/db_lib.php',
    'lage' => 'db_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('dashboard.json' => ''),
    'vorher' => function () { db_nur_lesen(true); },
);
