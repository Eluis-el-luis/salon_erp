<?php

// Exclusivamente CLI, sin php.ini, drivers PDO, .env o bootstrap de aplicación.
if (PHP_SAPI !== 'cli' || php_ini_loaded_file() !== false || PDO::getAvailableDrivers() !== []) {
    throw new LogicException('H04-F1a exige PHP -n sin drivers PDO.');
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
