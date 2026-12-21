<?php
/** Chaos router: the database is unreachable. No scratch guard needed — nothing can be written. */
foreach (['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_DATABASE' => 'unreachable',
          'DB_USERNAME' => 'nobody', 'DB_PASSWORD' => 'chaos-secret-value'] as $k => $v) { $_ENV[$k] = $v; putenv("$k=$v"); }
require __DIR__ . '/../../public/index.php';
