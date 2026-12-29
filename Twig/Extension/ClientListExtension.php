<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Twig\Extension;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Adds columns to the table of API credentials that Mautic renders, so the rest of the table stays Mautic's own.
 */
final class ClientListExtension extends AbstractExtension
{
    private const PUBLIC_KEY_HEADER = '~<th\b[^>]*\bcol-client-publicid\b~';

    private const PUBLIC_KEY_CELL = '~<td\b[^>]*>\s*<input\b[^>]*\bvalue="(\d+)_[^"]*"~';

    /**
     * Sets up the extension.
     *
     * @param TranslatorInterface $translator translates the column titles
     */
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * Gives Twig the function that adds the columns.
     *
     * @return list<TwigFunction> the function
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('add_client_columns', $this->addColumns(...), ['is_safe' => ['html']])];
    }

    /**
     * Puts the columns before the public key. A table it does not recognise stays as it is.
     *
     * @param string                            $table   the table's HTML
     * @param array<string, array<int, string>> $columns the values by credential ID, by column title
     *
     * @return string the table's HTML with the columns
     */
    public function addColumns(string $table, array $columns): string
    {
        if (1 !== preg_match_all(self::PUBLIC_KEY_HEADER, $table) || 0 === preg_match_all(self::PUBLIC_KEY_CELL, $table)) {
            return $table;
        }

        $headers = '';

        foreach (array_keys($columns) as $title) {
            $headers .= $this->cell('th', $this->translator->trans($title));
        }

        $table = (string) preg_replace_callback(self::PUBLIC_KEY_HEADER, static fn (array $match): string => $headers.$match[0], $table);

        return (string) preg_replace_callback(self::PUBLIC_KEY_CELL, fn (array $match): string => $this->cellsOf((int) $match[1], $columns).$match[0], $table);
    }

    /**
     * Writes the cells of one credential.
     *
     * @param int                               $clientId the credential's ID
     * @param array<string, array<int, string>> $columns  the values by credential ID, by column title
     *
     * @return string the cells' HTML
     */
    private function cellsOf(int $clientId, array $columns): string
    {
        $cells = '';

        foreach ($columns as $valuesByClient) {
            $cells .= $this->cell('td', $valuesByClient[$clientId] ?? '');
        }

        return $cells;
    }

    /**
     * Writes one cell, hidden on small screens like Mautic's own columns next to it.
     *
     * @param string $tag  the cell's HTML tag
     * @param string $text the cell's text
     *
     * @return string the cell's HTML
     */
    private function cell(string $tag, string $text): string
    {
        return sprintf('<%1$s class="visible-md visible-lg">%2$s</%1$s>', $tag, htmlspecialchars($text));
    }
}
