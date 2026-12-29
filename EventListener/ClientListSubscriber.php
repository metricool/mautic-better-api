<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomTemplateEvent;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\BetterApiBundle\Service\ClientOwners;
use MauticPlugin\BetterApiBundle\Service\ClientRoles;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the role and the owner to the list of API credentials.
 */
final readonly class ClientListSubscriber implements EventSubscriberInterface
{
    /**
     * Sets up the subscriber.
     *
     * @param CorePermissions $security     tells whether the user is an Administrator
     * @param ClientRoles     $clientRoles  reads the roles of the credentials
     * @param ClientOwners    $clientOwners reads the owners of the credentials
     */
    public function __construct(
        private CorePermissions $security,
        private ClientRoles $clientRoles,
        private ClientOwners $clientOwners,
    ) {
    }

    /**
     * Listens to the choice of a page's template.
     *
     * @return array<string, string> the listener by event
     */
    public static function getSubscribedEvents(): array
    {
        return [CoreEvents::VIEW_INJECT_CUSTOM_TEMPLATE => 'addColumns'];
    }

    /**
     * Shows the list with the plugin's columns. Only an Administrator sees the roles.
     *
     * @param CustomTemplateEvent $event the page's template and its values
     *
     * @return void
     */
    public function addColumns(CustomTemplateEvent $event): void
    {
        if ('@MauticApi/Client/list.html.twig' !== $event->getTemplate()) {
            return;
        }

        $columns = [];

        if ($this->security->isAdmin()) {
            $columns['mautic.user.role'] = $this->clientRoles->roleNames();
        }

        if ($this->clientOwners->hasTable()) {
            $columns['mautic.betterapi.client.owner'] = $this->clientOwners->ownerNames();
        }

        $event->setVars([...$event->getVars(), 'addedColumns' => $columns]);
        $event->setTemplate('@BetterApi/Client/list.html.twig');
    }
}
