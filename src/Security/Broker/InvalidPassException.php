<?php

namespace App\Security\Broker;

/** Un pass mal formé, mal signé, expiré, ou destiné à une autre origine. */
final class InvalidPassException extends \RuntimeException
{
}
