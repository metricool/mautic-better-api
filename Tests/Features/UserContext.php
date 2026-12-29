<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Features;

use Codeception\Attribute\Given;
use Codeception\Attribute\When;
use Mautic\UserBundle\Entity\User;

final class UserContext
{
    /**
     * Sets up the steps about users.
     *
     * @param MauticPages $pages opens Mautic's pages
     */
    public function __construct(private readonly MauticPages $pages)
    {
    }

    /**
     * Creates a user with a role that manages credentials.
     *
     * @param string $username the user name
     *
     * @return void
     */
    #[Given('a user :username who manages credentials')]
    public function createCredentialManager(string $username): void
    {
        $this->createUser($username, 'Manage credentials', ['api:clients' => ['full']]);
    }

    /**
     * Creates a user with a role that manages roles.
     *
     * @param string $username the user name
     *
     * @return void
     */
    #[Given('a user :username who manages roles')]
    public function createRoleManager(string $username): void
    {
        $this->createUser($username, 'Manage roles', ['user:roles' => ['full']]);
    }

    /**
     * Signs a user in.
     *
     * @param string $username the user name
     *
     * @return void
     */
    #[Given('I am signed in as :username')]
    public function signIn(string $username): void
    {
        $this->pages->signIn($username);
    }

    /**
     * Deletes a user.
     *
     * @param string $username the user name
     *
     * @return void
     */
    #[When('I delete the user :username')]
    public function deleteUser(string $username): void
    {
        $this->pages->deleteWithoutList('/s/users/delete/'.$this->pages->user($username)->getId());
    }

    /**
     * Creates a user with a role of their own.
     *
     * @param string                       $username    the user name, also the first name
     * @param string                       $roleName    the role's name
     * @param array<string, array<string>> $permissions the role's permissions
     *
     * @return void
     */
    private function createUser(string $username, string $roleName, array $permissions): void
    {
        $this->pages->createRole($roleName, $permissions);
        $entityManager = $this->pages->entityManager();

        $user = new User();
        $user->setUsername($username);
        $user->setFirstName(ucfirst($username));
        $user->setLastName('Tester');
        $user->setEmail($username.'@example.com');
        $user->setPassword('not a password hash');
        $user->setRole($this->pages->role($roleName));
        $entityManager->persist($user);
        $entityManager->flush();
    }
}
