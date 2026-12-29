<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;

/**
 * Reads and saves the owners of API credentials.
 */
final readonly class ClientOwners
{
    /**
     * Sets up the owners on Mautic's database.
     *
     * @param EntityManagerInterface $entityManager reads and writes the owners
     */
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Tells whether the plugin's table exists. Mautic creates it when it reloads its plugins, so new code can run before that.
     *
     * @return bool true when the table exists
     */
    public function hasTable(): bool
    {
        return $this->entityManager->getConnection()->createSchemaManager()->tablesExist([$this->tableName()]);
    }

    /**
     * Gets the owner of a credential.
     *
     * @param Client $client the saved credential
     *
     * @return User|null its owner, null when it has none
     */
    public function ownerOf(Client $client): ?User
    {
        $owner = $this->entityManager
            ->createQuery('SELECT u FROM '.User::class.' u JOIN '.ClientOwner::class.' o WITH o.user = u WHERE o.client = :client')
            ->setParameter('client', $client)
            ->getOneOrNullResult();

        return $owner instanceof User ? $owner : null;
    }

    /**
     * Gets the name of every credential's owner. A credential without an owner is left out.
     *
     * @return array<int, string> the owner names by credential ID
     */
    public function ownerNames(): array
    {
        /** @var list<array{clientId: int, name: string}> $rows */
        $rows = $this->entityManager
            ->createQuery("SELECT IDENTITY(o.client) AS clientId, CONCAT(u.firstName, ' ', u.lastName) AS name FROM ".ClientOwner::class.' o JOIN o.user u')
            ->getArrayResult();

        return array_column($rows, 'name', 'clientId');
    }

    /**
     * Saves the owner of a credential in place of the one it had.
     *
     * @param Client    $client the saved credential
     * @param User|null $owner  its owner, null for no owner
     *
     * @return void
     */
    public function save(Client $client, ?User $owner): void
    {
        $connection = $this->entityManager->getConnection();

        if (null === $owner) {
            $connection->delete($this->tableName(), ['client_id' => $client->getId()]);

            return;
        }

        $connection->executeStatement(
            'INSERT INTO '.$this->tableName().' (client_id, user_id) VALUES (:client, :user) ON DUPLICATE KEY UPDATE user_id = :user',
            ['client' => $client->getId(), 'user' => $owner->getId()]
        );
    }

    /**
     * Gets the name of the plugin's table, with Mautic's prefix.
     *
     * @return string the table name
     */
    private function tableName(): string
    {
        return $this->entityManager->getClassMetadata(ClientOwner::class)->getTableName();
    }
}
