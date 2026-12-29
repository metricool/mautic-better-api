<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

final class ClientListTest extends AbstractCredentialTestCase
{
    /**
     * An Administrator sees the role and the owner of each credential between its name and its public key.
     *
     * @param string $url the list's address, for the whole page and for the table alone
     *
     * @return void
     */
    #[TestWith(['/s/credentials'])]
    #[TestWith(['/s/credentials?tmpl=list'])]
    public function testAdministratorSeesRoleAndOwner(string $url): void
    {
        $this->createCredential('Alpha', $this->createRole('Read contacts'), $this->findUser('sales'));
        $this->createCredential('Beta', $this->createRole('Research & <b>Test</b>'));
        $this->createCredential('Gamma', null, $this->findUser('admin'));

        $crawler = $this->client->request(Request::METHOD_GET, $url);

        self::assertSame(['', 'Name', 'Role', 'Owner', 'Public Key', 'Secret Key', 'ID'], $this->columnTitles($crawler));
        self::assertSame([
            ['Alpha', 'Read contacts', 'Sales User'],
            ['Beta', 'Research & <b>Test</b>', ''],
            ['Gamma', '', 'Admin User'],
        ], $this->rowTexts($crawler, 3));
    }

    /**
     * Any other user who may open the list sees the owners, and no role.
     *
     * @return void
     */
    public function testOtherUsersSeeNoRole(): void
    {
        $this->createCredential('Alpha', $this->createRole('Secret role name'), $this->findUser('sales'));
        $this->loginUser($this->createCredentialManager());

        $crawler = $this->client->request(Request::METHOD_GET, '/s/credentials');

        self::assertSame(['', 'Name', 'Owner', 'Public Key', 'Secret Key', 'ID'], $this->columnTitles($crawler));
        self::assertSame([['Alpha', 'Sales User']], $this->rowTexts($crawler, 2));
        self::assertStringNotContainsString('Secret role name', $crawler->html());
    }

    /**
     * The keys stay on the row of their credential.
     *
     * @return void
     */
    public function testKeysStayOnTheirRow(): void
    {
        $clients = [
            $this->createCredential('Alpha', $this->createRole('Read contacts')),
            $this->createCredential('Beta', $this->createRole('Write contacts')),
        ];
        $rows = $this->client->request(Request::METHOD_GET, '/s/credentials')->filter('table.client-list tbody tr');

        foreach ($clients as $index => $client) {
            self::assertSame([$client->getPublicId(), $client->getSecret()], $rows->eq($index)->filter('td input[readonly]')->extract(['value']));
        }
    }

    /**
     * The list opens when a search finds no credential.
     *
     * @return void
     */
    public function testListWithoutResultsOpens(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/s/credentials?search=nothing');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('table.client-list'));
        self::assertStringContainsString('No Results Found', $crawler->text());
    }

    /**
     * Gets the titles of the table's columns.
     *
     * @param Crawler $crawler the page
     *
     * @return list<string> the titles
     */
    private function columnTitles(Crawler $crawler): array
    {
        self::assertResponseIsSuccessful();

        return $crawler->filter('table.client-list thead th')->each(static fn (Crawler $title): string => trim($title->text()));
    }

    /**
     * Gets the first columns of each credential, from its name on.
     *
     * @param Crawler $crawler     the page
     * @param int     $columnCount how many columns
     *
     * @return list<list<string>> the texts by row
     */
    private function rowTexts(Crawler $crawler, int $columnCount): array
    {
        return $crawler->filter('table.client-list tbody tr')->each(
            static fn (Crawler $row): array => array_slice($row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())), 1, $columnCount)
        );
    }
}
