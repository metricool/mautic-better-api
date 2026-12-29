<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Unit\Twig;

use MauticPlugin\BetterApiBundle\Twig\Extension\ClientListExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class ClientListExtensionTest extends TestCase
{
    private const HEADER = '<tr><th>Name</th><th class="visible-md visible-lg col-client-publicid">Public Key</th></tr>';

    private const ROW = '<tr><td>Partner</td><td class="visible-md visible-lg"><input type="text" value="7_abc"/></td></tr>';

    /**
     * The columns go before the public key, in the header and in each row, as plain text.
     *
     * @return void
     */
    public function testColumnsGoBeforeThePublicKey(): void
    {
        $columns = ['Role' => [7 => 'A & "B" <i>'], 'Owner' => [8 => 'Somebody else']];

        self::assertSame(
            '<tr><th>Name</th><th class="visible-md visible-lg">Role</th><th class="visible-md visible-lg">Owner</th><th class="visible-md visible-lg col-client-publicid">Public Key</th></tr>'
            .'<tr><td>Partner</td><td class="visible-md visible-lg">A &amp; &quot;B&quot; &lt;i&gt;</td><td class="visible-md visible-lg"></td><td class="visible-md visible-lg"><input type="text" value="7_abc"/></td></tr>',
            $this->extension()->addColumns(self::HEADER.self::ROW, $columns)
        );
    }

    /**
     * A table with another header or other rows stays as it is, so its titles always match its cells.
     *
     * @param string $table the table's HTML
     *
     * @return void
     */
    #[TestWith([self::HEADER])]
    #[TestWith([self::ROW])]
    #[TestWith([self::HEADER.self::HEADER.self::ROW])]
    #[TestWith([''])]
    public function testUnknownTableStaysAsItIs(string $table): void
    {
        self::assertSame($table, $this->extension()->addColumns($table, ['Role' => [7 => 'Read contacts']]));
    }

    /**
     * Builds the extension with a translator that returns every text as it is.
     *
     * @return ClientListExtension the extension
     */
    private function extension(): ClientListExtension
    {
        return new ClientListExtension(new IdentityTranslator());
    }
}
