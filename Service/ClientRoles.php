<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\UserBundle\Entity\Role;

/**
 * Reads the roles of API credentials.
 */
final readonly class ClientRoles
{
    /**
     * Sets up the reads on Mautic's database.
     *
     * @param EntityManagerInterface $entityManager reads the credentials
     */
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Gets the role of a credential, also when it has none, which Client::getRole() does not allow.
     *
     * @param Client $client the credential
     *
     * @return Role|null its role, null when it has none
     */
    public function roleOf(Client $client): ?Role
    {
        $role = $this->entityManager->getClassMetadata(Client::class)->getFieldValue($client, 'role');

        return $role instanceof Role ? $role : null;
    }

    /**
     * Gets the name of every credential's role. A credential without a role is left out.
     *
     * @return array<int, string> the role names by credential ID
     */
    public function roleNames(): array
    {
        /** @var list<array{id: int, name: string}> $rows */
        $rows = $this->entityManager->createQuery('SELECT c.id, r.name FROM '.Client::class.' c JOIN c.role r')->getArrayResult();

        return array_column($rows, 'name', 'id');
    }

    /**
     * Gets the names of the credentials that use a role.
     *
     * @param Role $role the role
     *
     * @return list<string> the credential names, in alphabetical order
     */
    public function clientNamesOf(Role $role): array
    {
        /** @var list<array{name: string}> $rows */
        $rows = $this->entityManager
            ->createQuery('SELECT c.name FROM '.Client::class.' c WHERE c.role = :role ORDER BY c.name')
            ->setParameter('role', $role)
            ->getArrayResult();

        return array_column($rows, 'name');
    }
}
