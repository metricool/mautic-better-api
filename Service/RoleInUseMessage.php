<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Service;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Says why a role that API credentials use cannot be deleted.
 */
final readonly class RoleInUseMessage
{
    /**
     * Sets up the message.
     *
     * @param ClientRoles         $clientRoles finds the credentials that use the role
     * @param CorePermissions     $security    tells whether the user may see the credentials
     * @param TranslatorInterface $translator  writes the message
     */
    public function __construct(
        private ClientRoles $clientRoles,
        private CorePermissions $security,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Writes the message for a role. It names the credentials only for a user who may see them, and counts them for anybody else.
     *
     * @param Role $role the role about to be deleted
     *
     * @return string|null the message, null when no credential uses the role
     */
    public function messageOf(Role $role): ?string
    {
        $clientNames = $this->clientRoles->clientNamesOf($role);

        if ([] === $clientNames) {
            return null;
        }

        return $this->translator->trans(
            true === $this->security->isGranted('api:clients:view') ? 'mautic.betterapi.role.in_use' : 'mautic.betterapi.role.in_use_count',
            ['%role%' => $role->getName(), '%credentials%' => implode(', ', $clientNames), '%count%' => count($clientNames)],
            'flashes'
        );
    }
}
