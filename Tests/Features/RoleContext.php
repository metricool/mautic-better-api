<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Features;

use Codeception\Attribute\Given;
use Codeception\Attribute\Then;
use Codeception\Attribute\When;
use Mautic\UserBundle\Entity\Role;
use PHPUnit\Framework\Assert;

final class RoleContext
{
    /**
     * Sets up the steps about roles.
     *
     * @param MauticPages $pages opens Mautic's pages
     */
    public function __construct(private readonly MauticPages $pages)
    {
    }

    /**
     * Creates a role.
     *
     * @param string $name the role's name
     *
     * @return void
     */
    #[Given('a role :name')]
    public function createRole(string $name): void
    {
        $this->pages->createRole($name);
    }

    /**
     * Deletes a role.
     *
     * @param string $name the role's name
     *
     * @return void
     */
    #[When('I delete the role :name')]
    public function deleteRole(string $name): void
    {
        $this->pages->delete('/s/roles/delete/'.$this->pages->role($name)->getId());
    }

    /**
     * Deletes two roles at once.
     *
     * @param string $firstName  the name of one role
     * @param string $secondName the name of the other role
     *
     * @return void
     */
    #[When('I delete the roles :firstName and :secondName')]
    public function deleteRoles(string $firstName, string $secondName): void
    {
        $roleIds = [$this->pages->role($firstName)->getId(), $this->pages->role($secondName)->getId()];

        $this->pages->delete('/s/roles/batchDelete/0?ids='.rawurlencode(json_encode($roleIds, JSON_THROW_ON_ERROR)));
    }

    /**
     * Checks that a role exists.
     *
     * @param string $name the role's name
     *
     * @return void
     */
    #[Then('there is a role :name')]
    public function checkRoleExists(string $name): void
    {
        Assert::assertSame(1, $this->roleCount($name));
    }

    /**
     * Checks that a role does not exist.
     *
     * @param string $name the role's name
     *
     * @return void
     */
    #[Then('there is no role :name')]
    public function checkRoleIsGone(string $name): void
    {
        Assert::assertSame(0, $this->roleCount($name));
    }

    /**
     * Counts the roles with a name.
     *
     * @param string $name the name
     *
     * @return int how many there are
     */
    private function roleCount(string $name): int
    {
        return $this->pages->entityManager()->getRepository(Role::class)->count(['name' => $name]);
    }
}
