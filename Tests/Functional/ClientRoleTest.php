<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\ApiBundle\Model\ClientModel;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class ClientRoleTest extends AbstractCredentialTestCase
{
    /**
     * A new credential has the chosen role from its very first row in the database, and never the role of its creator.
     *
     * @param string $button the button that saves the form
     *
     * @return void
     */
    #[TestWith(['apply'])]
    #[TestWith(['save'])]
    public function testNewCredentialIsInsertedWithTheChosenRole(string $button): void
    {
        $role          = $this->createRole('Read contacts');
        $insertedRoles = $this->recordInsertedRoles();

        $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com', 'role' => (string) $role->getId()], $button);

        self::assertSame(['Read contacts'], $insertedRoles->getArrayCopy());
        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
    }

    /**
     * An Administrator can still create a credential with the Administrator role, by choosing it.
     *
     * @return void
     */
    public function testAdministratorRoleIsAChoice(): void
    {
        $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com', 'role' => (string) $this->findRole('Administrator')->getId()]);

        self::assertSame('Administrator', $this->storedRoleName('Partner'));
    }

    /**
     * The page after "Save" shows the chosen role, and saving it again keeps it.
     *
     * @return void
     */
    public function testPageAfterSaveShowsTheChosenRole(): void
    {
        $role = $this->createRole('Read contacts');
        $page = $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com', 'role' => (string) $role->getId()]);

        self::assertSame('Read contacts', $page->filter('#client_role option[selected]')->text());

        $this->client->submit($page->selectButton('client[buttons][save]')->form());

        self::assertResponseIsSuccessful();
        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
    }

    /**
     * Mautic gives a new credential of any other user the role of that user, as without the plugin.
     *
     * @return void
     */
    public function testCredentialOfOtherUserGetsTheirRole(): void
    {
        $this->loginUser($this->createCredentialManager());
        $insertedRoles = $this->recordInsertedRoles();

        $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com']);

        self::assertSame(['Manage credentials'], $insertedRoles->getArrayCopy());
        self::assertSame('Manage credentials', $this->storedRoleName('Partner'));
    }

    /**
     * An edit changes the role and nothing else, so the credential's keys and ways to sign in stay the same.
     *
     * @return void
     */
    public function testEditChangesOnlyTheRole(): void
    {
        $client      = $this->createCredential('Partner', $this->createRole('Read contacts'));
        $previousRow = $this->storedClient($client);

        $this->submitForm($this->editUrl($client), ['role' => (string) $this->createRole('Write contacts')->getId()]);

        $newRow = $this->storedClient($client);
        self::assertSame('Write contacts', $this->storedRoleName('Partner'));
        self::assertNotSame($previousRow['role_id'], $newRow['role_id']);
        unset($previousRow['role_id'], $newRow['role_id']);
        self::assertSame($previousRow, $newRow);
    }

    /**
     * An edit of the name by a user who is not an Administrator keeps the role.
     *
     * @return void
     */
    public function testEditByOtherUserKeepsTheRole(): void
    {
        $client = $this->createCredential('Partner', $this->createRole('Read contacts'));
        $this->loginUser($this->createCredentialManager());

        $this->submitForm($this->editUrl($client), ['name' => 'Renamed partner']);

        self::assertSame('Read contacts', $this->storedRoleName('Renamed partner'));
    }

    /**
     * A credential without a role gets one with an edit.
     *
     * @return void
     */
    public function testCredentialWithoutRoleGetsOne(): void
    {
        $client = $this->createCredential('Partner', null);

        $this->submitForm($this->editUrl($client), ['role' => (string) $this->createRole('Read contacts')->getId()]);

        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
    }

    /**
     * A credential that other code creates without a signed-in user keeps the role that code gives it, and has no owner.
     *
     * @return void
     */
    public function testCredentialOfOtherCodeKeepsItsRole(): void
    {
        $client = new Client();
        $client->setName('Partner');
        $client->setRedirectUris(['https://example.com']);
        $client->setRole($this->createRole('Read contacts'));
        static::getContainer()->get(TokenStorageInterface::class)->setToken(null);

        static::getContainer()->get(ClientModel::class)->saveEntity($client);

        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
        self::assertNull($this->storedOwnerName('Partner'));
    }

    /**
     * The choice of one save is not used again by a later save of the same credential.
     *
     * @return void
     */
    public function testLaterSaveDoesNotUseTheChoiceAgain(): void
    {
        $client = $this->createCredential('Partner', $this->createRole('Read contacts'));
        $this->submitForm($this->editUrl($client), ['owner' => (string) $this->findUser('sales')->getId()]);
        $this->connection->executeStatement('UPDATE '.$this->tableOf(ClientOwner::class).' SET user_id = ?', [$this->findUser('admin')->getId()]);

        static::getContainer()->get(ClientModel::class)->saveEntity($client);

        self::assertSame('admin', $this->storedOwnerName('Partner'));
    }

    /**
     * Records the role every new credential has in the database right after its row is written.
     *
     * @return \ArrayObject<int, string|null> the role names, filled in as credentials are saved
     */
    private function recordInsertedRoles(): \ArrayObject
    {
        /** @var \ArrayObject<int, string|null> $insertedRoles */
        $insertedRoles = new \ArrayObject();
        $readRole      = fn (Client $client): ?string => $this->storedRoleName((string) $client->getName());
        $recorder      = new class($insertedRoles, $readRole) {
            /**
             * Sets up the recorder.
             *
             * @param \ArrayObject<int, string|null> $insertedRoles the list to fill in
             * @param \Closure(Client): ?string      $readRole      reads the role of a credential from the database
             */
            public function __construct(
                private readonly \ArrayObject $insertedRoles,
                private readonly \Closure $readRole,
            ) {
            }

            /**
             * Records the role of a new credential.
             *
             * @param PostPersistEventArgs $event the entity just written
             *
             * @return void
             */
            public function postPersist(PostPersistEventArgs $event): void
            {
                $entity = $event->getObject();

                if ($entity instanceof Client) {
                    $this->insertedRoles->append(($this->readRole)($entity));
                }
            }
        };
        $this->em->getEventManager()->addEventListener(Events::postPersist, $recorder);

        return $insertedRoles;
    }

    /**
     * Reads a credential's row.
     *
     * @param Client $client the credential
     *
     * @return array<string, mixed> the row
     */
    private function storedClient(Client $client): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.$this->tableOf(Client::class).' WHERE id = ?', [$client->getId()]);
        self::assertIsArray($row);

        return $row;
    }
}
