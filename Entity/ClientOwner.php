<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\UserBundle\Entity\User;

/**
 * The Mautic user who owns an API credential. A credential without a row has no owner.
 */
class ClientOwner
{
    public const TABLE = 'better_api_client_owners';

    /**
     * Gives the credential its owner.
     *
     * @param Client $client the API credential
     * @param User   $user   its owner
     */
    public function __construct(
        private Client $client,
        private User $user,
    ) {
    }

    /**
     * Maps the entity to its table, one row per credential. The database deletes the row with its credential or its user.
     *
     * @param ORM\ClassMetadata<self> $metadata the entity's metadata
     *
     * @return void
     */
    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable(self::TABLE);
        $builder->createOneToOne('client', Client::class)
            ->addJoinColumn('client_id', 'id', false, false, 'CASCADE')
            ->makePrimaryKey()
            ->build();
        $builder->createManyToOne('user', User::class)
            ->addJoinColumn('user_id', 'id', false, false, 'CASCADE')
            ->build();
    }

    /**
     * Gets the API credential.
     *
     * @return Client the credential
     */
    public function getClient(): Client
    {
        return $this->client;
    }

    /**
     * Gets the credential's owner.
     *
     * @return User the owner
     */
    public function getUser(): User
    {
        return $this->user;
    }
}
