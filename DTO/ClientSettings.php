<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\DTO;

use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;

/**
 * The role and the owner an API credential is saved with.
 */
final readonly class ClientSettings
{
    /**
     * Keeps the settings of one save.
     *
     * @param Role|null $previousRole the role before the save, null when the credential had none
     * @param Role|null $role         the role it is saved with, null when it has none
     * @param User|null $owner        the owner it is saved with, null for no owner
     */
    public function __construct(
        public ?Role $previousRole,
        public ?Role $role,
        public ?User $owner,
    ) {
    }
}
