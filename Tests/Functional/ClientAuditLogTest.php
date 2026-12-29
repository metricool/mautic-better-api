<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Entity\AuditLog;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;

final class ClientAuditLogTest extends AbstractCredentialTestCase
{
    /**
     * The audit log says which role and owner a new credential got, and who created it.
     *
     * @return void
     */
    public function testNewCredentialIsInTheAuditLog(): void
    {
        $role  = $this->createRole('Read contacts');
        $owner = $this->findUser('sales');

        $this->submitForm(self::NEW_CREDENTIAL, [
            'name'         => 'Partner',
            'redirectUris' => 'https://example.com',
            'role'         => (string) $role->getId(),
            'owner'        => (string) $owner->getId(),
        ]);

        $entries = $this->settingEntries();
        self::assertCount(1, $entries);
        self::assertSame('create', $entries[0]->getAction());
        self::assertSame(['role' => [null, $this->roleLabel($role)], 'owner' => [null, $this->userLabel($owner)]], $entries[0]->getDetails());
        self::assertSame('Admin User', $entries[0]->getUserName());
        self::assertSame($this->clientId('Partner'), (int) $entries[0]->getObjectId());
        self::assertSame('127.0.0.1', $entries[0]->getIpAddress());
    }

    /**
     * The audit log also says so for a credential of a user who cannot choose them.
     *
     * @return void
     */
    public function testNewCredentialOfOtherUserIsInTheAuditLog(): void
    {
        $manager = $this->createCredentialManager();
        $this->loginUser($manager);

        $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com']);

        $entries = $this->settingEntries();
        self::assertCount(1, $entries);
        self::assertSame(['role' => [null, $this->roleLabel($this->findRole('Manage credentials'))], 'owner' => [null, $this->userLabel($manager)]], $entries[0]->getDetails());
    }

    /**
     * An edit writes only what it changed, with the value before and after.
     *
     * @return void
     */
    public function testEditIsInTheAuditLog(): void
    {
        $previousRole = $this->createRole('Read contacts');
        $newRole      = $this->createRole('Write contacts');
        $owner        = $this->findUser('sales');
        $client       = $this->createCredential('Partner', $previousRole, $owner);

        $this->submitForm($this->editUrl($client), ['role' => (string) $newRole->getId()]);
        $this->submitForm($this->editUrl($client), ['owner' => '']);
        $this->submitForm($this->editUrl($client), ['name' => 'Renamed partner']);

        $entries = $this->settingEntries();
        self::assertCount(2, $entries);
        self::assertSame(['update', 'update'], array_map(static fn (AuditLog $entry): ?string => $entry->getAction(), $entries));
        self::assertSame(['role' => [$this->roleLabel($previousRole), $this->roleLabel($newRole)]], $entries[0]->getDetails());
        self::assertSame(['owner' => [$this->userLabel($owner), null]], $entries[1]->getDetails());
    }

    /**
     * Gets the plugin's entries in the audit log, oldest first. Mautic writes the credential's name and addresses in entries of its own.
     *
     * @return list<AuditLog> the entries
     */
    private function settingEntries(): array
    {
        $entries = $this->em->getRepository(AuditLog::class)->findBy(['bundle' => 'api', 'object' => 'client'], ['id' => 'ASC']);

        return array_values(array_filter(
            $entries,
            static fn (AuditLog $entry): bool => [] !== array_intersect(['role', 'owner'], array_keys((array) $entry->getDetails()))
        ));
    }

    /**
     * Gets the ID of a credential.
     *
     * @param string $name the credential's name
     *
     * @return int|null the ID
     */
    private function clientId(string $name): ?int
    {
        return $this->em->getRepository(Client::class)->findOneBy(['name' => $name])?->getId();
    }

    /**
     * Writes a role the way the audit log names it.
     *
     * @param Role $role the role
     *
     * @return string its name and ID
     */
    private function roleLabel(Role $role): string
    {
        return $role->getName().' ('.$role->getId().')';
    }

    /**
     * Writes a user the way the audit log names them.
     *
     * @param User $user the user
     *
     * @return string their name and ID
     */
    private function userLabel(User $user): string
    {
        return $user->getName().' ('.$user->getId().')';
    }
}
