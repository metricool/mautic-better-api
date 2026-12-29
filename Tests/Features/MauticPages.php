<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Features;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * Opens Mautic's pages the way a browser does, and holds the records and the last page of a scenario.
 */
final class MauticPages
{
    private readonly \AppTestKernel $kernel;

    private readonly KernelBrowser $browser;

    private ?Crawler $lastPage = null;

    /**
     * Starts a scenario on the database of a new install.
     */
    public function __construct()
    {
        $this->kernel  = TestInstall::bootKernel();
        $this->browser = $this->kernel->getContainer()->get('test.client');
        $this->browser->disableReboot();
        $this->browser->followRedirects();
        $this->browser->setServerParameter('HTTPS', '1');
    }

    /**
     * Signs a user in.
     *
     * @param string $username the user name
     *
     * @return void
     */
    public function signIn(string $username): void
    {
        $this->browser->loginUser($this->user($username), 'mautic');
    }

    /**
     * Opens a page.
     *
     * @param string $url the page's address
     *
     * @return Crawler the page
     */
    public function open(string $url): Crawler
    {
        return $this->storeLastPage($this->browser->request('GET', $url));
    }

    /**
     * Sends a filled-in form.
     *
     * @param Form $form the form
     *
     * @return void
     */
    public function submit(Form $form): void
    {
        $this->storeLastPage($this->browser->submit($form));
    }

    /**
     * Confirms a delete, as the button in Mautic's question does.
     *
     * @param string $url the address of the delete
     *
     * @return void
     */
    public function delete(string $url): void
    {
        $this->storeLastPage($this->browser->request('POST', $url));
    }

    /**
     * Confirms a delete without opening the list Mautic goes to afterwards.
     *
     * @param string $url the address of the delete
     *
     * @return void
     */
    public function deleteWithoutList(string $url): void
    {
        $this->browser->followRedirects(false);
        $this->browser->request('POST', $url);
        $this->browser->followRedirects();
        Assert::assertTrue($this->browser->getResponse()->isRedirection());
    }

    /**
     * Gets the last page.
     *
     * @return Crawler the page
     */
    public function lastPage(): Crawler
    {
        Assert::assertNotNull($this->lastPage, 'The scenario has not opened a page yet.');

        return $this->lastPage;
    }

    /**
     * Gets the entity manager, which reads the database again.
     *
     * @return EntityManagerInterface the entity manager
     */
    public function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->kernel->getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->clear();

        return $entityManager;
    }

    /**
     * Creates a role.
     *
     * @param string                       $name        the role's name
     * @param array<string, array<string>> $permissions its permissions
     *
     * @return void
     */
    public function createRole(string $name, array $permissions = []): void
    {
        $role = new Role();
        $role->setName($name);
        $role->setIsAdmin(false);

        $roleModel = $this->kernel->getContainer()->get(RoleModel::class);
        $roleModel->setRolePermissions($role, $permissions);
        $roleModel->saveEntity($role);
    }

    /**
     * Finds a role.
     *
     * @param string $name the role's name
     *
     * @return Role the role
     */
    public function role(string $name): Role
    {
        $role = $this->entityManager()->getRepository(Role::class)->findOneBy(['name' => $name]);
        Assert::assertInstanceOf(Role::class, $role, 'There is no role "'.$name.'".');

        return $role;
    }

    /**
     * Finds a user.
     *
     * @param string $username the user name
     *
     * @return User the user
     */
    public function user(string $username): User
    {
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => $username]);
        Assert::assertInstanceOf(User::class, $user, 'There is no user "'.$username.'".');

        return $user;
    }

    /**
     * Checks that Mautic answered with a page, and stores it as the last one.
     *
     * @param Crawler $page the page
     *
     * @return Crawler the same page
     */
    private function storeLastPage(Crawler $page): Crawler
    {
        Assert::assertSame(200, $this->browser->getResponse()->getStatusCode(), $page->filter('title')->text(''));
        $this->lastPage = $page;

        return $page;
    }
}
