<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Features;

use Codeception\Attribute\Given;
use Codeception\Attribute\Then;
use Codeception\Attribute\When;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;
use PHPUnit\Framework\Assert;
use Symfony\Component\DomCrawler\Crawler;

final class CredentialContext
{
    /**
     * Sets up the steps about API credentials.
     *
     * @param MauticPages $pages opens Mautic's pages
     */
    public function __construct(private readonly MauticPages $pages)
    {
    }

    /**
     * Creates a credential without Mautic's pages.
     *
     * @param string $name     the credential's name
     * @param string $roleName its role
     *
     * @return void
     */
    #[Given('a credential :name with the role :roleName')]
    public function addCredential(string $name, string $roleName): void
    {
        $entityManager = $this->pages->entityManager();
        $client        = new Client();
        $client->setName($name);
        $client->setRedirectUris(['https://example.com']);
        $client->setRole($this->pages->role($roleName));
        $entityManager->persist($client);
        $entityManager->flush();
    }

    /**
     * Creates a credential on Mautic's page, with a role.
     *
     * @param string $name     the credential's name
     * @param string $roleName the chosen role
     *
     * @return void
     */
    #[When('I create the credential :name with the role :roleName')]
    public function createCredentialWithRole(string $name, string $roleName): void
    {
        $this->sendForm('/s/credentials/new', ['name' => $name, 'redirectUris' => 'https://example.com', 'role' => (string) $this->pages->role($roleName)->getId()]);
    }

    /**
     * Creates a credential on Mautic's page, without touching the role.
     *
     * @param string $name the credential's name
     *
     * @return void
     */
    #[When('I create the credential :name without choosing a role')]
    public function createCredential(string $name): void
    {
        $this->sendForm('/s/credentials/new', ['name' => $name, 'redirectUris' => 'https://example.com']);
    }

    /**
     * Changes the role of a credential on Mautic's page.
     *
     * @param string $name     the credential's name
     * @param string $roleName the new role
     *
     * @return void
     */
    #[When('I give the credential :name the role :roleName')]
    public function changeRole(string $name, string $roleName): void
    {
        $this->sendForm($this->editUrl($name), ['role' => (string) $this->pages->role($roleName)->getId()]);
    }

    /**
     * Changes the owner of a credential on Mautic's page.
     *
     * @param string $name     the credential's name
     * @param string $username the user name of the new owner
     *
     * @return void
     */
    #[When('I give the credential :name to :username')]
    public function changeOwner(string $name, string $username): void
    {
        $this->sendForm($this->editUrl($name), ['owner' => (string) $this->pages->user($username)->getId()]);
    }

    /**
     * Opens the form of a new credential.
     *
     * @return void
     */
    #[When('I open the form of a new credential')]
    public function openNewForm(): void
    {
        $this->pages->open('/s/credentials/new');
    }

    /**
     * Opens the list of credentials.
     *
     * @return void
     */
    #[When('I open the list of credentials')]
    public function openList(): void
    {
        $this->pages->open('/s/credentials');
    }

    /**
     * Checks the role a credential has in the database.
     *
     * @param string $name     the credential's name
     * @param string $roleName the expected role
     *
     * @return void
     */
    #[Then('the credential :name has the role :roleName')]
    public function checkRole(string $name, string $roleName): void
    {
        Assert::assertSame($roleName, $this->credential($name)->getRole()->getName());
    }

    /**
     * Checks that a credential was not saved.
     *
     * @param string $name the credential's name
     *
     * @return void
     */
    #[Then('there is no credential :name')]
    public function checkCredentialIsMissing(string $name): void
    {
        Assert::assertSame(0, $this->pages->entityManager()->getRepository(Client::class)->count(['name' => $name]));
    }

    /**
     * Checks who owns a credential.
     *
     * @param string $username the user name of the expected owner
     * @param string $name     the credential's name
     *
     * @return void
     */
    #[Then(':username owns the credential :name')]
    public function checkOwner(string $username, string $name): void
    {
        Assert::assertSame($username, $this->ownerEntry($name)?->getUser()->getUserIdentifier());
    }

    /**
     * Checks that a credential has no owner.
     *
     * @param string $name the credential's name
     *
     * @return void
     */
    #[Then('nobody owns the credential :name')]
    public function checkNoOwner(string $name): void
    {
        Assert::assertNull($this->ownerEntry($name));
    }

    /**
     * Checks that the form does not have a field.
     *
     * @param string $field the field
     *
     * @return void
     */
    #[Then('the form has no :field field')]
    public function checkFieldIsMissing(string $field): void
    {
        Assert::assertCount(1, $this->pages->lastPage()->filter('#client_name'));
        Assert::assertCount(0, $this->pages->lastPage()->filter('#client_'.$field));
    }

    /**
     * Checks the role and the owner the list shows for a credential.
     *
     * @param string $roleName  the expected role
     * @param string $ownerName the expected owner
     * @param string $name      the credential's name
     *
     * @return void
     */
    #[Then('the list shows :roleName and :ownerName for the credential :name')]
    public function checkListedRoleAndOwner(string $roleName, string $ownerName, string $name): void
    {
        Assert::assertSame([$name, $roleName, $ownerName], \array_slice($this->listedTexts($name), 1, 3));
    }

    /**
     * Checks the owner the list shows for a credential, right after its name.
     *
     * @param string $ownerName the expected owner
     * @param string $name      the credential's name
     *
     * @return void
     */
    #[Then('the list shows :ownerName for the credential :name')]
    public function checkListedOwner(string $ownerName, string $name): void
    {
        Assert::assertSame([$name, $ownerName], \array_slice($this->listedTexts($name), 1, 2));
    }

    /**
     * Checks that the page shows a message.
     *
     * @param string $message the message
     *
     * @return void
     */
    #[Then('Mautic says :message')]
    public function checkMessage(string $message): void
    {
        Assert::assertStringContainsString($message, $this->pages->lastPage()->text());
    }

    /**
     * Checks that the page does not show a text.
     *
     * @param string $text the text
     *
     * @return void
     */
    #[Then('the page does not show :text')]
    public function checkTextIsMissing(string $text): void
    {
        Assert::assertStringNotContainsString($text, $this->pages->lastPage()->html());
    }

    /**
     * Opens a credential's form, fills it in and saves it.
     *
     * @param string                $url    the form's address
     * @param array<string, string> $values the values by field
     *
     * @return void
     */
    private function sendForm(string $url, array $values): void
    {
        $form = $this->pages->open($url)->selectButton('client[buttons][save]')->form();

        foreach ($values as $field => $value) {
            $form['client['.$field.']'] = $value;
        }

        $this->pages->submit($form);
    }

    /**
     * Finds a credential.
     *
     * @param string $name the credential's name
     *
     * @return Client the credential
     */
    private function credential(string $name): Client
    {
        $client = $this->pages->entityManager()->getRepository(Client::class)->findOneBy(['name' => $name]);
        Assert::assertInstanceOf(Client::class, $client, 'There is no credential "'.$name.'".');

        return $client;
    }

    /**
     * Gets the address of a credential's edit page.
     *
     * @param string $name the credential's name
     *
     * @return string the address
     */
    private function editUrl(string $name): string
    {
        return '/s/credentials/edit/'.$this->credential($name)->getId();
    }

    /**
     * Finds the owner entry of a credential.
     *
     * @param string $name the credential's name
     *
     * @return ClientOwner|null the entry, null when nobody owns it
     */
    private function ownerEntry(string $name): ?ClientOwner
    {
        $client = $this->credential($name);

        return $this->pages->entityManager()->getRepository(ClientOwner::class)->findOneBy(['client' => $client->getId()]);
    }

    /**
     * Gets the texts of a credential's row in the list.
     *
     * @param string $name the credential's name
     *
     * @return list<string> the texts by column
     */
    private function listedTexts(string $name): array
    {
        $rows = $this->pages->lastPage()->filter('table.client-list tbody tr')->each(
            static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text()))
        );

        foreach ($rows as $texts) {
            if ($name === ($texts[1] ?? null)) {
                return $texts;
            }
        }

        Assert::fail('The list does not show the credential "'.$name.'".');
    }
}
