<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Unit\Entity;

use Doctrine\ORM\Mapping\ClassMetadata;
use MauticPlugin\BetterApiBundle\Entity\ClientOwner;
use PHPUnit\Framework\TestCase;

final class ClientOwnerTest extends TestCase
{
    /**
     * The table holds one row per credential. A user can own several, and a row goes with its credential or its user.
     *
     * @return void
     */
    public function testTableHoldsOneOwnerPerCredential(): void
    {
        $metadata = new ClassMetadata(ClientOwner::class);
        ClientOwner::loadMetadata($metadata);

        self::assertSame('better_api_client_owners', $metadata->getTableName());
        self::assertSame(['client'], $metadata->getIdentifier());

        foreach (['client' => 'client_id', 'user' => 'user_id'] as $field => $columnName) {
            self::assertEquals(
                [['name' => $columnName, 'referencedColumnName' => 'id', 'nullable' => false, 'unique' => false, 'onDelete' => 'CASCADE', 'columnDefinition' => null]],
                $metadata->getAssociationMapping($field)['joinColumns'] ?? null
            );
        }
    }
}
