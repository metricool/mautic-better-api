<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\EventListener;

use Mautic\ApiBundle\ApiEvents;
use Mautic\ApiBundle\Event\ClientEvent;
use Mautic\CoreBundle\Helper\IpLookupHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\BetterApiBundle\DTO\ClientSettings;
use MauticPlugin\BetterApiBundle\Service\ClientOwners;
use MauticPlugin\BetterApiBundle\Service\ClientRoles;
use MauticPlugin\BetterApiBundle\Service\SubmittedClientSettings;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Saves the owner of an API credential, and writes a new role or owner to the audit log.
 */
final readonly class ClientSaveSubscriber implements EventSubscriberInterface
{
    /**
     * Sets up the subscriber.
     *
     * @param SubmittedClientSettings $submittedClientSettings holds what an Administrator chose
     * @param ClientRoles             $clientRoles             reads the credential's role
     * @param ClientOwners            $clientOwners            saves the credential's owner
     * @param UserHelper              $userHelper              gets the user who saves the credential
     * @param AuditLogModel           $auditLogModel           writes the audit log
     * @param IpLookupHelper          $ipLookupHelper          gets the user's IP address
     */
    public function __construct(
        private SubmittedClientSettings $submittedClientSettings,
        private ClientRoles $clientRoles,
        private ClientOwners $clientOwners,
        private UserHelper $userHelper,
        private AuditLogModel $auditLogModel,
        private IpLookupHelper $ipLookupHelper,
    ) {
    }

    /**
     * Listens to saved credentials.
     *
     * @return array<string, string> the listener by event
     */
    public static function getSubscribedEvents(): array
    {
        return [ApiEvents::CLIENT_POST_SAVE => 'saveSettings'];
    }

    /**
     * Saves the chosen settings. A new credential without a choice belongs to its creator, any other save changes nothing.
     *
     * @param ClientEvent $event the saved credential
     *
     * @return void
     */
    public function saveSettings(ClientEvent $event): void
    {
        $client   = $event->getClient();
        $settings = $this->submittedClientSettings->get($client);
        $this->submittedClientSettings->remove($client);

        if (null === $settings && $event->isNew()) {
            $settings = new ClientSettings(null, $this->clientRoles->roleOf($client), $this->userHelper->getUser(true));
        }

        if (null === $settings) {
            return;
        }

        $changes = $this->auditLogChange('role', $this->roleLabel($settings->previousRole), $this->roleLabel($settings->role));

        if ($this->clientOwners->hasTable()) {
            $changes += $this->auditLogChange('owner', $this->userLabel($this->clientOwners->ownerOf($client)), $this->userLabel($settings->owner));
            $this->clientOwners->save($client, $settings->owner);
        }

        if ([] !== $changes) {
            $this->auditLogModel->writeToLog([
                'bundle'    => 'api',
                'object'    => 'client',
                'objectId'  => $client->getId(),
                'action'    => $event->isNew() ? 'create' : 'update',
                'details'   => $changes,
                'ipAddress' => $this->ipLookupHelper->getIpAddressFromRequest(),
            ]);
        }
    }

    /**
     * Describes one change the way Mautic's audit log does, as the value before and the value after.
     *
     * @param string      $settingName   the setting's name
     * @param string|null $previousValue its value before the save
     * @param string|null $newValue      its value after the save
     *
     * @return array<string, array{string|null, string|null}> the change, empty when both values are the same
     */
    private function auditLogChange(string $settingName, ?string $previousValue, ?string $newValue): array
    {
        return $previousValue === $newValue ? [] : [$settingName => [$previousValue, $newValue]];
    }

    /**
     * Names a role in the audit log.
     *
     * @param Role|null $role the role
     *
     * @return string|null its name and ID, null for no role
     */
    private function roleLabel(?Role $role): ?string
    {
        return null === $role ? null : sprintf('%s (%d)', $role->getName(), $role->getId());
    }

    /**
     * Names a user in the audit log.
     *
     * @param User|null $user the user
     *
     * @return string|null their name and ID, null for no user
     */
    private function userLabel(?User $user): ?string
    {
        return null === $user ? null : sprintf('%s (%d)', $user->getName(), $user->getId());
    }
}
