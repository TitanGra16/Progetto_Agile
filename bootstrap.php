<?php

declare(strict_types=1);

/**
 * Carica l'autoloader di Composer e le variabili di ambiente dal file .env.
 */

require_once __DIR__ . '/vendor/autoload.php';

$variabiliAmbiente = Dotenv\Dotenv::createImmutable(__DIR__);
$variabiliAmbiente->safeLoad();
