<?php

// Routeur du serveur intégré de PHP pour app:guide:screenshot : un fichier de public/ passe tel quel, le reste va au
// contrôleur frontal.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', \PHP_URL_PATH);
if (is_string($path) && '/' !== $path && is_file(__DIR__.'/../public'.$path)) {
    return false;
}

// Le serveur intégré laisse l'environnement du processus hors de $_SERVER, et Dotenv ne garde une variable que s'il l'y
// trouve : sans cette copie, .env.local remettrait la base locale à la place de tarmac_guide.
foreach (getenv() as $name => $value) {
    $_SERVER[$name] ??= $value;
    $_ENV[$name] ??= $value;
}

require __DIR__.'/../public/index.php';
