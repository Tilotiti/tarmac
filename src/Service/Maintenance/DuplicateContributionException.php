<?php

namespace App\Service\Maintenance;

use App\Entity\Membership;

/**
 * Deux lignes de temps pour un même membre sur une sous-tâche.
 */
class DuplicateContributionException extends \RuntimeException
{
    public function __construct(public readonly Membership $membership)
    {
        parent::__construct(sprintf('Two contributions for membership %d.', $membership->getId()));
    }
}
