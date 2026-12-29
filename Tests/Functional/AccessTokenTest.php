<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs in its own process, as Mautic's own test of API tokens does.
 */
#[PreserveGlobalState(false)]
#[RunTestsInSeparateProcesses]
final class AccessTokenTest extends AbstractCredentialTestCase
{
    /**
     * Turns off the rollback after each test, because the test signs in with a new client.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->useCleanupRollback = false;
        parent::setUp();
    }

    /**
     * A credential works from the start with its chosen role. After a change of role the same keys and the same token work with the new one.
     *
     * @return void
     */
    public function testCredentialKeepsWorkingAfterItsRoleChanges(): void
    {
        $contactRole = $this->createRole('Read contacts', ['api:access' => ['full'], 'lead:leads' => ['viewown', 'viewother']]);
        $userRole    = $this->createRole('Read users', ['api:access' => ['full'], 'user:users' => ['view']]);
        $page        = $this->submitForm(self::NEW_CREDENTIAL, ['name' => 'Partner', 'redirectUris' => 'https://example.com', 'role' => (string) $contactRole->getId()]);
        $keys        = ['client_id' => $page->filter('#client_publicId')->attr('value'), 'client_secret' => $page->filter('#client_secret')->attr('value')];
        $editUrl     = (string) $page->filter('form[name="client"]')->attr('action');

        $this->startApiClient();
        $token = $this->newToken($keys);
        self::assertSame([Response::HTTP_OK, Response::HTTP_FORBIDDEN], $this->statusCodes($token));

        $this->setUpSymfony($this->configParams);
        $this->loginUser($this->findUser('admin'));
        $this->submitForm($editUrl, ['role' => (string) $userRole->getId()]);
        self::assertSame('Read users', $this->storedRoleName('Partner'));

        $this->startApiClient();
        self::assertSame([Response::HTTP_FORBIDDEN, Response::HTTP_OK], $this->statusCodes($token));
        self::assertSame([Response::HTTP_FORBIDDEN, Response::HTTP_OK], $this->statusCodes($this->newToken($keys)));
    }

    /**
     * Starts a client without a signed-in user, with a new kernel for every request.
     *
     * @return void
     */
    private function startApiClient(): void
    {
        $this->clientServer = [];
        $this->setUpSymfony($this->configParams);
        $this->client->enableReboot();
    }

    /**
     * Gets a token with a credential's own keys.
     *
     * @param array{client_id: string|null, client_secret: string|null} $keys the credential's keys
     *
     * @return string the token
     */
    private function newToken(array $keys): string
    {
        $this->client->request(Request::METHOD_POST, '/oauth/v2/token', ['grant_type' => 'client_credentials', ...$keys]);
        self::assertResponseIsSuccessful();
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);
        self::assertIsString($answer['access_token']);

        return $answer['access_token'];
    }

    /**
     * Asks the API for contacts and for users.
     *
     * @param string $token the token
     *
     * @return list<int> the status of each answer
     */
    private function statusCodes(string $token): array
    {
        $statusCodes = [];

        foreach (['/api/contacts', '/api/users'] as $url) {
            $this->client->request(Request::METHOD_GET, $url, [], [], ['HTTP_Authorization' => 'Bearer '.$token]);
            $statusCodes[] = $this->client->getResponse()->getStatusCode();
        }

        return $statusCodes;
    }
}
