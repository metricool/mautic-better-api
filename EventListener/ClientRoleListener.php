<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use MauticPlugin\BetterApiBundle\Service\SubmittedClientSettings;

/**
 * Gives a new API credential the chosen role before its first save. Mautic gives it the role of its creator after the check of the form.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final readonly class ClientRoleListener
{
    /**
     * Sets up the listener.
     *
     * @param SubmittedClientSettings $submittedClientSettings holds the chosen role
     */
    public function __construct(private SubmittedClientSettings $submittedClientSettings)
    {
    }

    /**
     * Sets the chosen role. A credential without a choice keeps the role Mautic gave it.
     *
     * @param PrePersistEventArgs $args the entity about to be saved for the first time
     *
     * @return void
     */
    public function prePersist(PrePersistEventArgs $args): void
    {
        $client = $args->getObject();
        $role   = $client instanceof Client ? $this->submittedClientSettings->get($client)?->role : null;

        if (null !== $role) {
            $client->setRole($role);
        }
    }
}
