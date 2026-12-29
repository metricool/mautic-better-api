<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

final class ClientFormTest extends AbstractCredentialTestCase
{
    /**
     * A new credential asks for its role and its owner right after its name. No role is chosen yet, and the owner is the creator.
     *
     * @return void
     */
    public function testNewCredentialAsksForRoleAndOwner(): void
    {
        $this->createRole('Read contacts');
        $this->createRole('Old role', [], false);
        $crawler = $this->client->request(Request::METHOD_GET, self::NEW_CREDENTIAL);

        self::assertSame(['api_mode', 'name', 'role', 'owner', 'redirectUris'], $this->fieldNames($crawler));
        self::assertSame(['Choose a role', 'Administrator', 'Read contacts', 'Sales Team'], $this->choicesOf($crawler, 'role'));
        self::assertSame('Choose a role', $this->selectedChoiceOf($crawler, 'role'));
        self::assertSame(['No owner', 'Admin User', 'Sales User'], $this->choicesOf($crawler, 'owner'));
        self::assertSame('Admin User', $this->selectedChoiceOf($crawler, 'owner'));
        self::assertSame('required', $crawler->filter('#client_role')->attr('required'));
        self::assertNull($crawler->filter('#client_owner')->attr('required'));
    }

    /**
     * The two fields carry a label in the style of Mautic's own fields and a help text.
     *
     * @return void
     */
    public function testFieldsLookLikeMauticsOwn(): void
    {
        $crawler    = $this->client->request(Request::METHOD_GET, self::NEW_CREDENTIAL);
        $labelClass = (string) $crawler->filter('label[for="client_name"]')->attr('class');
        self::assertStringEndsWith(' required', $labelClass);

        foreach (['role' => ['Role', $labelClass], 'owner' => ['Owner', substr($labelClass, 0, -strlen(' required'))]] as $field => [$title, $class]) {
            $label = $crawler->filter('label[for="client_'.$field.'"]');
            self::assertSame($title, trim($label->text()));
            self::assertSame($class, $label->attr('class'));
            self::assertSame('form-control', $crawler->filter('#client_'.$field)->attr('class'));
        }

        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('What this credential can do when it signs in with its own keys.', $page);
        self::assertStringContainsString('The Mautic user who answers for this credential.', $page);
    }

    /**
     * A credential shows the role and the owner it has, also when they are not published any more.
     *
     * @return void
     */
    public function testExistingCredentialShowsItsRoleAndOwner(): void
    {
        $role    = $this->createRole('Old role', [], false);
        $owner   = $this->createUser('Olga', $role, false);
        $crawler = $this->client->request(Request::METHOD_GET, $this->editUrl($this->createCredential('Partner', $role, $owner)));

        self::assertSame(['name', 'role', 'owner', 'redirectUris', 'publicId', 'secret'], $this->fieldNames($crawler));
        self::assertSame('Old role', $this->selectedChoiceOf($crawler, 'role'));
        self::assertSame('Olga Tester', $this->selectedChoiceOf($crawler, 'owner'));
    }

    /**
     * A user who is not published is no choice for another credential.
     *
     * @return void
     */
    public function testUnpublishedUserIsNoChoice(): void
    {
        $this->createUser('Olga', $this->createRole('Read contacts'), false);
        $crawler = $this->client->request(Request::METHOD_GET, self::NEW_CREDENTIAL);

        self::assertNotContains('Olga Tester', $this->choicesOf($crawler, 'owner'));
    }

    /**
     * A credential without a role and an owner opens without a choice, so that nobody mistakes it for one that has them.
     *
     * @return void
     */
    public function testCredentialWithoutRoleShowsNoChoice(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, $this->editUrl($this->createCredential('Partner', null)));

        self::assertResponseIsSuccessful();
        self::assertSame('Choose a role', $this->selectedChoiceOf($crawler, 'role'));
        self::assertSame('No owner', $this->selectedChoiceOf($crawler, 'owner'));
    }

    /**
     * A new credential is not saved until it has a role.
     *
     * @return void
     */
    public function testNewCredentialNeedsRole(): void
    {
        $page = $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com']);

        self::assertStringContainsString('Choose the role of this credential.', $page->text());
        self::assertSame(0, $this->storedClientCount('Partner'));
    }

    /**
     * A form with an error anywhere changes neither the role nor the owner.
     *
     * @return void
     */
    public function testFormWithErrorChangesNothing(): void
    {
        $role      = $this->createRole('Read contacts');
        $otherRole = $this->createRole('Write contacts');
        $owner     = $this->createUser('Olga', $role);
        $client    = $this->createCredential('Partner', $role, $owner);

        $this->submitForm($this->editUrl($client), ['role' => (string) $otherRole->getId(), 'owner' => '', 'redirectUris' => 'not an address']);

        self::assertSame($role, $client->getRole());
        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
        self::assertSame('olga', $this->storedOwnerName('Partner'));
    }

    /**
     * A user who manages credentials without being an Administrator gets Mautic's own form, on a new and on an existing credential.
     *
     * @return void
     */
    public function testOtherUsersGetMauticsOwnForm(): void
    {
        $client = $this->createCredential('Partner', $this->createRole('Secret role name'));
        $this->loginUser($this->createCredentialManager());

        $newPage = $this->client->request(Request::METHOD_GET, self::NEW_CREDENTIAL);
        self::assertSame(['api_mode', 'name', 'redirectUris'], $this->fieldNames($newPage));

        $editPage = $this->client->request(Request::METHOD_GET, $this->editUrl($client));
        self::assertSame(['name', 'redirectUris', 'publicId', 'secret'], $this->fieldNames($editPage));
        self::assertStringNotContainsString('Secret role name', $editPage->html());
    }

    /**
     * A role or an owner that such a user adds to the request by hand is rejected, and nothing is saved.
     *
     * @param string $field the field added by hand
     *
     * @return void
     */
    #[TestWith(['role'])]
    #[TestWith(['owner'])]
    public function testFieldAddedByHandIsRejected(string $field): void
    {
        $role   = $this->createRole('Read contacts');
        $client = $this->createCredential('Partner', $role);
        $values = ['role' => $this->findRole('Administrator')->getId(), 'owner' => $this->findUser('admin')->getId()];
        $this->loginUser($this->createCredentialManager());

        foreach ([self::NEW_CREDENTIAL => 'New partner', $this->editUrl($client) => 'Renamed partner'] as $url => $name) {
            $form                         = $this->client->request(Request::METHOD_GET, $url)->selectButton('client[buttons][save]')->form();
            $form['client[name]']         = $name;
            $form['client[redirectUris]'] = 'https://example.com';
            $request                      = array_replace_recursive($form->getPhpValues(), ['client' => [$field => $values[$field]]]);

            $page = $this->client->request(Request::METHOD_POST, $url, $request);

            self::assertStringContainsString('This form should not contain extra fields.', $page->text());
            self::assertSame(0, $this->storedClientCount($name));
        }

        self::assertSame('Read contacts', $this->storedRoleName('Partner'));
        self::assertNull($this->storedOwnerName('Partner'));
    }

    /**
     * Gets the names of the form's visible fields, in order.
     *
     * @param Crawler $crawler the page
     *
     * @return list<string> the names
     */
    private function fieldNames(Crawler $crawler): array
    {
        return $crawler->filter('form[name="client"]')->filter('input:not([type="hidden"]), select')->each(
            static fn (Crawler $field): string => substr((string) $field->attr('name'), strlen('client['), -1)
        );
    }

    /**
     * Gets the choices of a field, in order.
     *
     * @param Crawler $crawler the page
     * @param string  $field   the field
     *
     * @return list<string> the choices
     */
    private function choicesOf(Crawler $crawler, string $field): array
    {
        return $crawler->filter('#client_'.$field.' option')->each(static fn (Crawler $option): string => $option->text());
    }

    /**
     * Gets the chosen text of a field, as the browser shows it.
     *
     * @param Crawler $crawler the page
     * @param string  $field   the field
     *
     * @return string the text
     */
    private function selectedChoiceOf(Crawler $crawler, string $field): string
    {
        $selectedOptions = $crawler->filter('#client_'.$field.' option[selected]');

        return (0 === $selectedOptions->count() ? $crawler->filter('#client_'.$field.' option') : $selectedOptions)->first()->text();
    }
}
