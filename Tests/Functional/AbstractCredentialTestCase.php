<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates the roles, users and API credentials of a test, and reads what the database holds.
 */
abstract class AbstractCredentialTestCase extends MauticMysqlTestCase
{
    protected const NEW_CREDENTIAL = '/s/credentials/new';

    /**
     * Creates a role.
     *
     * @param string                       $name        the role's name
     * @param array<string, array<string>> $permissions its permissions
     * @param bool                         $isPublished whether it is published
     *
     * @return Role the saved role
     */
    protected function createRole(string $name, array $permissions = [], bool $isPublished = true): Role
    {
        $role = new Role();
        $role->setName($name);
        $role->setIsAdmin(false);
        $role->setIsPublished($isPublished);

        $roleModel = static::getContainer()->get(RoleModel::class);
        $roleModel->setRolePermissions($role, $permissions);
        $roleModel->saveEntity($role);

        return $role;
    }

    /**
     * Creates a user.
     *
     * @param string $firstName   the user's first name, also their user name
     * @param Role   $role        the user's role
     * @param bool   $isPublished whether the user is published
     *
     * @return User the saved user
     */
    protected function createUser(string $firstName, Role $role, bool $isPublished = true): User
    {
        $user = new User();
        $user->setUsername(strtolower($firstName));
        $user->setFirstName($firstName);
        $user->setLastName('Tester');
        $user->setEmail(strtolower($firstName).'@example.com');
        $user->setPassword('not a password hash');
        $user->setRole($role);
        $user->setIsPublished($isPublished);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /**
     * Creates a user who manages credentials without being an Administrator.
     *
     * @return User the saved user
     */
    protected function createCredentialManager(): User
    {
        return $this->createUser('Mara', $this->createRole('Manage credentials', ['api:clients' => ['full']]));
    }

    /**
     * Creates an API credential without Mautic's screens.
     *
     * @param string    $name  the credential's name
     * @param Role|null $role  its role
     * @param User|null $owner its owner
     *
     * @return Client the saved credential
     */
    protected function createCredential(string $name, ?Role $role, ?User $owner = null): Client
    {
        $client = new Client();
        $client->setName($name);
        $client->setRedirectUris(['https://example.com/callback']);

        if (null !== $role) {
            $client->setRole($role);
        }

        $this->em->persist($client);
        $this->em->flush();

        if (null !== $owner) {
            $this->em->persist(new ClientOwner($client, $owner));
            $this->em->flush();
        }

        return $client;
    }

    /**
     * Finds a user of Mautic's own test data.
     *
     * @param string $username the user name
     *
     * @return User the user
     */
    protected function findUser(string $username): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * Finds a role.
     *
     * @param string $name the role's name
     *
     * @return Role the role
     */
    protected function findRole(string $name): Role
    {
        $role = $this->em->getRepository(Role::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Role::class, $role);

        return $role;
    }

    /**
     * Gets the edit page of a credential.
     *
     * @param Client $client the credential
     *
     * @return string the page's address
     */
    protected function editUrl(Client $client): string
    {
        return '/s/credentials/edit/'.$client->getId();
    }

    /**
     * Opens a credential's form, fills it in and presses a button.
     *
     * @param string                $url    the form's address
     * @param array<string, string> $values the values by field
     * @param string                $button the button, apply or save
     *
     * @return Crawler the page Mautic answers with
     */
    protected function submitForm(string $url, array $values, string $button = 'apply'): Crawler
    {
        $crawler = $this->client->request(Request::METHOD_GET, $url);
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('client[buttons]['.$button.']')->form();

        foreach ($values as $field => $value) {
            $form['client['.$field.']'] = $value;
        }

        $page = $this->client->submit($form);
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * Reads the role a credential has in the database.
     *
     * @param string $clientName the credential's name
     *
     * @return string|null the role's name, null when it has none
     */
    protected function storedRoleName(string $clientName): ?string
    {
        return $this->storedText(
            'SELECT r.name FROM '.$this->tableOf(Client::class).' c LEFT JOIN '.$this->tableOf(Role::class).' r ON r.id = c.role_id WHERE c.name = ?',
            $clientName
        );
    }

    /**
     * Reads the owner a credential has in the database.
     *
     * @param string $clientName the credential's name
     *
     * @return string|null the owner's user name, null when it has none
     */
    protected function storedOwnerName(string $clientName): ?string
    {
        return $this->storedText(
            'SELECT u.username FROM '.$this->tableOf(Client::class).' c JOIN '.$this->tableOf(ClientOwner::class).' o ON o.client_id = c.id JOIN '.$this->tableOf(User::class).' u ON u.id = o.user_id WHERE c.name = ?',
            $clientName
        );
    }

    /**
     * Counts the credentials with a name.
     *
     * @param string $clientName the name
     *
     * @return int how many there are
     */
    protected function storedClientCount(string $clientName): int
    {
        return (int) $this->storedText('SELECT COUNT(*) FROM '.$this->tableOf(Client::class).' WHERE name = ?', $clientName);
    }

    /**
     * Gets the table of an entity.
     *
     * @param class-string $entityClass the entity's class
     *
     * @return string the table's name
     */
    protected function tableOf(string $entityClass): string
    {
        return $this->em->getClassMetadata($entityClass)->getTableName();
    }

    /**
     * Reads one text from the database.
     *
     * @param string $sql       the query, with one placeholder
     * @param string $parameter the placeholder's value
     *
     * @return string|null the text, null when there is none
     */
    private function storedText(string $sql, string $parameter): ?string
    {
        $value = $this->connection->fetchOne($sql, [$parameter]);

        return is_scalar($value) && false !== $value ? (string) $value : null;
    }
}
