<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Service\FlashBag;
use Mautic\UserBundle\Entity\Role;
use MauticPlugin\BetterApiBundle\Service\RoleInUseMessage;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Leaves the roles that API credentials use out of a delete of several roles, with a message for each. The other roles are deleted.
 */
final readonly class RoleBatchDeleteSubscriber implements EventSubscriberInterface
{
    /**
     * Sets up the subscriber.
     *
     * @param RoleInUseMessage       $roleInUseMessage says which credentials use a role
     * @param EntityManagerInterface $entityManager    reads the roles
     * @param CorePermissions        $security         tells whether the user may delete roles
     * @param FlashBag               $flashBag         shows the messages
     */
    public function __construct(
        private RoleInUseMessage $roleInUseMessage,
        private EntityManagerInterface $entityManager,
        private CorePermissions $security,
        private FlashBag $flashBag,
    ) {
    }

    /**
     * Listens to requests right before Mautic handles them.
     *
     * @return array<string, string> the listener by event
     */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'leaveOutRolesInUse'];
    }

    /**
     * Takes the roles in use out of the request.
     *
     * @param ControllerEvent $event the request
     *
     * @return void
     */
    public function leaveOutRolesInUse(ControllerEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$this->isRoleBatchDelete($request) || true !== $this->security->isGranted('user:roles:delete')) {
            return;
        }

        $roleIds = json_decode($request->query->getString('ids'), true);

        if (!is_array($roleIds)) {
            return;
        }

        $deletableIds = [];

        foreach ($roleIds as $roleId) {
            $message = $this->messageOf($roleId);

            if (null === $message) {
                $deletableIds[] = $roleId;
            } else {
                $this->flashBag->add($message, [], FlashBag::LEVEL_ERROR);
            }
        }

        $request->query->set('ids', json_encode($deletableIds, JSON_THROW_ON_ERROR));
    }

    /**
     * Tells whether the request deletes several roles.
     *
     * @param Request $request the request
     *
     * @return bool true when it does
     */
    private function isRoleBatchDelete(Request $request): bool
    {
        return $request->isMethod(Request::METHOD_POST)
            && 'mautic_role_action' === $request->attributes->get('_route')
            && 'batchDelete' === $request->attributes->get('objectAction');
    }

    /**
     * Says why a role cannot be deleted.
     *
     * @param mixed $roleId the role's ID, as the request sent it
     *
     * @return string|null the message, null when no credential uses the role
     */
    private function messageOf(mixed $roleId): ?string
    {
        $role = is_numeric($roleId) ? $this->entityManager->find(Role::class, (int) $roleId) : null;

        return null === $role ? null : $this->roleInUseMessage->messageOf($role);
    }
}
