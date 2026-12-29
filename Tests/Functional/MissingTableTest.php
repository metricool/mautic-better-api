<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use Mautic\CoreBundle\Entity\AuditLog;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;
use Symfony\Component\HttpFoundation\Request;

/**
 * Mautic creates the plugin's table when it reloads its plugins. The credentials must work before that too.
 */
final class MissingTableTest extends AbstractCredentialTestCase
{
    /**
     * Hides the table. A changed table cannot be rolled back, so the rollback after each test is off.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->useCleanupRollback = false;
        parent::setUp();
        $table = $this->tableOf(ClientOwner::class);
        $this->connection->executeStatement('RENAME TABLE '.$table.' TO '.$table.'_hidden');
    }

    /**
     * Puts the table back before Mautic cleans the database.
     *
     * @return void
     */
    protected function beforeTearDown(): void
    {
        $table = $this->tableOf(ClientOwner::class);
        $this->connection->executeStatement('RENAME TABLE '.$table.'_hidden TO '.$table);
    }

    /**
     * An Administrator still chooses the role of a new and of an existing credential, without an owner.
     *
     * @return void
     */
    public function testRoleWorksWithoutTheTable(): void
    {
        $role    = $this->createRole('Read contacts');
        $newRole = $this->createRole('Write contacts');

        $page = $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com', 'role' => (string) $role->getId()]);
        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
        self::assertCount(0, $page->filter('#client_owner'));

        $form                 = $page->selectButton('client[buttons][save]')->form();
        $form['client[role]'] = (string) $newRole->getId();
        $crawler              = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSame('Write contacts', $this->storedRoleName('Partner'));
        self::assertStringContainsString('Write contacts', $crawler->filter('table.client-list')->text());
        self::assertStringNotContainsString('Owner', $crawler->filter('table.client-list')->text());

        $details = array_map(static fn (AuditLog $entry): array => array_keys((array) $entry->getDetails()), $this->em->getRepository(AuditLog::class)->findBy(['object' => 'client']));
        self::assertContains(['role'], $details);
    }

    /**
     * The list opens for a user who sees none of the plugin's columns.
     *
     * @return void
     */
    public function testListOpensWithoutAnyColumn(): void
    {
        $this->createCredential('Partner', $this->createRole('Read contacts'));
        $this->loginUser($this->createCredentialManager());

        $crawler = $this->client->request(Request::METHOD_GET, '/s/credentials');

        self::assertResponseIsSuccessful();
        self::assertCount(5, $crawler->filter('table.client-list thead th'));
        self::assertCount(5, $crawler->filter('table.client-list tbody td'));
    }
}
