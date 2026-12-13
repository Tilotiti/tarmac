<?php

namespace App\Entity\Enum;

/**
 * Un fournisseur d'identité : Google ou Microsoft. « Provider » seul désigne déjà le user provider de Symfony.
 */
enum IdentityProvider: string
{
    case Google = 'google';
    case Microsoft = 'microsoft';
}
