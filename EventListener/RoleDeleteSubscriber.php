<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\EventListener;

use Mautic\UserBundle\Event\RoleEvent;
use Mautic\UserBundle\UserEvents;
use MauticPlugin\BetterApiBundle\Service\RoleInUseMessage;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Exception\PreconditionRequiredHttpException;

/**
 * Stops the delete of a role that API credentials use, the way Mautic does for a role that users have.
 */
final readonly class RoleDeleteSubscriber implements EventSubscriberInterface
{
    /**
     * Sets up the subscriber.
     *
     * @param RoleInUseMessage $roleInUseMessage says which credentials use the role
     */
    public function __construct(private RoleInUseMessage $roleInUseMessage)
    {
    }

    /**
     * Listens to roles about to be deleted.
     *
     * @return array<string, string> the listener by event
     */
    public static function getSubscribedEvents(): array
    {
        return [UserEvents::ROLE_PRE_DELETE => 'stopDeleteOfRoleInUse'];
    }

    /**
     * Stops the delete with a message. Mautic shows it to the user.
     *
     * @param RoleEvent $event the role about to be deleted
     *
     * @return void
     *
     * @throws PreconditionRequiredHttpException when a credential uses the role
     */
    public function stopDeleteOfRoleInUse(RoleEvent $event): void
    {
        $message = $this->roleInUseMessage->messageOf($event->getRole());

        if (null !== $message) {
            throw new PreconditionRequiredHttpException($message);
        }
    }
}
