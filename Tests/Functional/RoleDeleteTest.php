<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use Mautic\UserBundle\Entity\Role;
use MauticPlugin\BetterApiBundle\EventListener\RoleBatchDeleteSubscriber;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RoleDeleteTest extends AbstractCredentialTestCase
{
    private const NAMED_MESSAGE = 'Read contacts cannot be deleted because these API credentials use it: Alpha, Beta. Give them another role first.';

    /**
     * A role that credentials use stays, and the message names them in alphabetical order.
     *
     * @return void
     */
    public function testRoleInUseIsNotDeleted(): void
    {
        $role = $this->createRoleInUse();

        $page = $this->deleteRole($role);

        self::assertStringContainsString(self::NAMED_MESSAGE, $page);
        self::assertTrue($this->isStored('Read contacts'));
        self::assertSame('Read contacts', $this->storedRoleName('Alpha'));
    }

    /**
     * A user who may delete roles but not see credentials learns how many there are, and not their names.
     *
     * @return void
     */
    public function testMessageCountsCredentialsForOtherUsers(): void
    {
        $role = $this->createRoleInUse();
        $this->loginUser($this->createUser('Rita', $this->createRole('Manage roles', ['user:roles' => ['full']])));

        $page = $this->deleteRole($role);

        self::assertStringContainsString('Read contacts cannot be deleted because API credentials use it (2). Ask an Administrator to give them another role first.', $page);
        self::assertStringNotContainsString('Alpha', $page);
        self::assertTrue($this->isStored('Read contacts'));
    }

    /**
     * A role that no credential uses is deleted, also right after its last credential got another role.
     *
     * @return void
     */
    public function testRoleIsDeletedOnceNoCredentialUsesIt(): void
    {
        $role   = $this->createRole('Read contacts');
        $client = $this->createCredential('Partner', $role);
        $this->submitForm($this->editUrl($client), ['role' => (string) $this->createRole('Write contacts')->getId()]);

        $page = $this->deleteRole($role);

        self::assertStringContainsString('Read contacts has been deleted!', $page);
        self::assertFalse($this->isStored('Read contacts'));
    }

    /**
     * A delete of several roles leaves out the ones in use with the same message, and deletes the others.
     *
     * @return void
     */
    public function testDeleteOfSeveralRolesLeavesOutTheOnesInUse(): void
    {
        $roleInUse  = $this->createRoleInUse();
        $unusedRole = $this->createRole('Unused');

        $page = $this->deleteRoles([$roleInUse->getId(), $unusedRole->getId(), 999999]);

        self::assertSame(1, substr_count($page, self::NAMED_MESSAGE));
        self::assertStringContainsString('1 roles have been deleted!', $page);
        self::assertTrue($this->isStored('Read contacts'));
        self::assertFalse($this->isStored('Unused'));
    }

    /**
     * A user who may not delete roles gets Mautic's own answer, without a word about credentials.
     *
     * @return void
     */
    public function testUserWithoutTheRightLearnsNothing(): void
    {
        $role = $this->createRoleInUse();
        $this->loginUser($this->createUser('Rita', $this->createRole('View roles', ['user:roles' => ['view'], 'api:clients' => ['full']])));

        $page = $this->deleteRoles([$role->getId()]);

        self::assertStringNotContainsString('API credentials', $page);
        self::assertTrue($this->isStored('Read contacts'));
    }

    /**
     * Every other request stays as it is.
     *
     * @param string $method       the request's method
     * @param string $route        its route
     * @param string $objectAction its action
     * @param int    $requestType  whether it is the main request
     * @param string $ids          the role IDs, with ROLE for the role in use
     *
     * @return void
     */
    #[TestWith(['GET', 'mautic_role_action', 'batchDelete', HttpKernelInterface::MAIN_REQUEST, '[ROLE]'])]
    #[TestWith(['POST', 'mautic_user_action', 'batchDelete', HttpKernelInterface::MAIN_REQUEST, '[ROLE]'])]
    #[TestWith(['POST', 'mautic_role_action', 'edit', HttpKernelInterface::MAIN_REQUEST, '[ROLE]'])]
    #[TestWith(['POST', 'mautic_role_action', 'batchDelete', HttpKernelInterface::SUB_REQUEST, '[ROLE]'])]
    #[TestWith(['POST', 'mautic_role_action', 'batchDelete', HttpKernelInterface::MAIN_REQUEST, 'ROLE'])]
    #[TestWith(['POST', 'mautic_role_action', 'batchDelete', HttpKernelInterface::MAIN_REQUEST, '["x",null]'])]
    public function testOtherRequestsStayAsTheyAre(string $method, string $route, string $objectAction, int $requestType, string $ids): void
    {
        $ids   = str_replace('ROLE', (string) $this->createRoleInUse()->getId(), $ids);
        $event = $this->controllerEvent($method, $route, $objectAction, $requestType, $ids);

        $this->subscriber()->leaveOutRolesInUse($event);

        self::assertSame($ids, $event->getRequest()->query->get('ids'));
    }

    /**
     * The role in use is taken out of the request, and the other IDs stay a list.
     *
     * @return void
     */
    public function testRoleInUseIsTakenOutOfTheRequest(): void
    {
        $roleId = $this->createRoleInUse()->getId();
        $event  = $this->controllerEvent('POST', 'mautic_role_action', 'batchDelete', HttpKernelInterface::MAIN_REQUEST, '["'.$roleId.'",999999]');
        $session = new Session(new MockArraySessionStorage());
        $event->getRequest()->setSession($session);
        static::getContainer()->get(RequestStack::class)->push($event->getRequest());

        $this->subscriber()->leaveOutRolesInUse($event);

        self::assertSame('[999999]', $event->getRequest()->query->get('ids'));
        self::assertSame(['error' => [self::NAMED_MESSAGE]], $session->getFlashBag()->all());
    }

    /**
     * Creates a role that two credentials use.
     *
     * @return Role the role
     */
    private function createRoleInUse(): Role
    {
        $role = $this->createRole('Read contacts');
        $this->createCredential('Beta', $role);
        $this->createCredential('Alpha', $role);

        return $role;
    }

    /**
     * Deletes a role through Mautic's own page.
     *
     * @param Role $role the role
     *
     * @return string the text of the page Mautic answers with
     */
    private function deleteRole(Role $role): string
    {
        $crawler = $this->client->request(Request::METHOD_POST, '/s/roles/delete/'.$role->getId());
        self::assertResponseIsSuccessful();

        return $crawler->text();
    }

    /**
     * Deletes several roles through Mautic's own page.
     *
     * @param list<int|null> $roleIds the roles' IDs
     *
     * @return string the text of the page Mautic answers with
     */
    private function deleteRoles(array $roleIds): string
    {
        $crawler = $this->client->request(Request::METHOD_POST, '/s/roles/batchDelete/0?ids='.rawurlencode((string) json_encode($roleIds)));
        self::assertResponseIsSuccessful();

        return $crawler->text();
    }

    /**
     * Tells whether the database holds a role.
     *
     * @param string $name the role's name
     *
     * @return bool true when it does
     */
    private function isStored(string $name): bool
    {
        return false !== $this->connection->fetchOne('SELECT id FROM '.$this->tableOf(Role::class).' WHERE name = ?', [$name]);
    }

    /**
     * Builds the event Symfony sends before Mautic handles a request.
     *
     * @param string $method       the request's method
     * @param string $route        its route
     * @param string $objectAction its action
     * @param int    $requestType  whether it is the main request
     * @param string $ids          the role IDs
     *
     * @return ControllerEvent the event
     */
    private function controllerEvent(string $method, string $route, string $objectAction, int $requestType, string $ids): ControllerEvent
    {
        $request = Request::create('/s/roles?'.http_build_query(['ids' => $ids]), $method);
        $request->attributes->add(['_route' => $route, 'objectAction' => $objectAction]);
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new ControllerEvent($kernel, static fn (): string => '', $request, $requestType);
    }

    /**
     * Gets the plugin's subscriber.
     *
     * @return RoleBatchDeleteSubscriber the subscriber
     */
    private function subscriber(): RoleBatchDeleteSubscriber
    {
        return static::getContainer()->get(RoleBatchDeleteSubscriber::class);
    }
}
