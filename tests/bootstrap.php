<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// Les tests signent et vérifient leurs propres pass du broker. La paire naît ici, à chaque lancement :
// aucune clé privée ne vit dans le dépôt. Dotenv ne remplace pas une variable déjà posée.
$brokerKeys = sodium_crypto_sign_keypair();
foreach ([
    'OAUTH_BROKER_PRIVATE_KEY' => base64_encode(sodium_crypto_sign_secretkey($brokerKeys)),
    'OAUTH_BROKER_PUBLIC_KEYS' => base64_encode(sodium_crypto_sign_publickey($brokerKeys)),
] as $name => $value) {
    $_ENV[$name] = $_SERVER[$name] = $value;
    putenv($name.'='.$value);
}

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
