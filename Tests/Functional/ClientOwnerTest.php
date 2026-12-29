<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use Mautic\ApiBundle\Model\ClientModel;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;

final class ClientOwnerTest extends AbstractCredentialTestCase
{
    /**
     * A new credential belongs to the Administrator who creates it, unless they choose somebody else or nobody.
     *
     * @param string|null $chosenUser    the user name of the chosen owner, empty for nobody, null for no change
     * @param string|null $expectedOwner the user name of the owner afterwards
     *
     * @return void
     */
    #[TestWith([null, 'admin'])]
    #[TestWith(['sales', 'sales'])]
    #[TestWith(['', null])]
    public function testNewCredentialGetsItsOwner(?string $chosenUser, ?string $expectedOwner): void
    {
        $values = ['name' => 'Partner', 'redirectUris' => 'https://example.com', 'role' => (string) $this->createRole('Read contacts')->getId()];

        if (null !== $chosenUser) {
            $values['owner'] = '' === $chosenUser ? '' : (string) $this->findUser($chosenUser)->getId();
        }

        $this->submitForm(self::NEW_CREDENTIAL, $values);

        self::assertSame($expectedOwner, $this->storedOwnerName('Partner'));
    }

    /**
     * A new credential of any other user belongs to that user.
     *
     * @return void
     */
    public function testCredentialOfOtherUserBelongsToThem(): void
    {
        $this->loginUser($this->createCredentialManager());

        $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com']);

        self::assertSame('mara', $this->storedOwnerName('Partner'));
    }

    /**
     * An Administrator changes the owner, takes it away and gives one again.
     *
     * @return void
     */
    public function testEditChangesTheOwner(): void
    {
        $client = $this->createCredential('Partner', $this->createRole('Read contacts'), $this->findUser('admin'));

        foreach (['sales', null, 'admin'] as $username) {
            $page = $this->submitForm($this->editUrl($client), ['owner' => null === $username ? '' : (string) $this->findUser($username)->getId()]);

            self::assertSame($username, $this->storedOwnerName('Partner'));
            self::assertCount(null === $username ? 0 : 1, $page->filter('#client_owner option[selected]'));
        }
    }

    /**
     * An edit by any other user keeps the owner.
     *
     * @return void
     */
    public function testEditByOtherUserKeepsTheOwner(): void
    {
        $client = $this->createCredential('Partner', $this->createRole('Read contacts'), $this->findUser('sales'));
        $this->loginUser($this->createCredentialManager());

        $this->submitForm($this->editUrl($client), ['name' => 'Renamed partner']);

        self::assertSame('sales', $this->storedOwnerName('Renamed partner'));
    }

    /**
     * A user who takes back the access they gave to a credential does not change its role or its owner.
     *
     * @return void
     */
    public function testRevokedAccessKeepsRoleAndOwner(): void
    {
        $client = $this->createCredential('Partner', $this->createRole('Read contacts'), $this->findUser('sales'));

        static::getContainer()->get(ClientModel::class)->revokeAccess($client);

        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
        self::assertSame('sales', $this->storedOwnerName('Partner'));
    }

    /**
     * The delete of a user leaves their credentials without an owner, and the credentials stay.
     *
     * @return void
     */
    public function testCredentialStaysWhenItsOwnerIsDeleted(): void
    {
        $role  = $this->createRole('Read contacts');
        $owner = $this->createUser('Olga', $role);
        $this->createCredential('Partner', $role, $owner);
        $ownerId = $owner->getId();
        $this->em->clear();
        $this->client->followRedirects(false);

        $this->client->request(Request::METHOD_POST, '/s/users/delete/'.$ownerId);

        self::assertResponseRedirects();
        self::assertNull($this->em->find(User::class, $ownerId));
        self::assertSame(1, $this->storedClientCount('Partner'));
        self::assertNull($this->storedOwnerName('Partner'));
    }

    /**
     * The delete of a credential deletes its owner entry too.
     *
     * @return void
     */
    public function testOwnerEntryGoesWithItsCredential(): void
    {
        $role     = $this->createRole('Read contacts');
        $clientId = $this->createCredential('Partner', $role, $this->findUser('sales'))->getId();
        $this->createCredential('Other partner', $role, $this->findUser('admin'));
        $this->em->clear();

        $this->client->request(Request::METHOD_POST, '/s/credentials/delete/'.$clientId);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->storedClientCount('Partner'));
        self::assertSame(1, $this->em->getRepository(ClientOwner::class)->count([]));
        self::assertSame('admin', $this->storedOwnerName('Other partner'));
    }

    /**
     * An owner entry gives its credential and its user.
     *
     * @return void
     */
    public function testOwnerEntryHoldsCredentialAndUser(): void
    {
        $owner  = $this->findUser('sales');
        $client = $this->createCredential('Partner', $this->createRole('Read contacts'), $owner);
        $entry  = $this->em->getRepository(ClientOwner::class)->findOneBy(['client' => $client]);

        self::assertInstanceOf(ClientOwner::class, $entry);
        self::assertSame($client, $entry->getClient());
        self::assertSame($owner, $entry->getUser());
    }
}
