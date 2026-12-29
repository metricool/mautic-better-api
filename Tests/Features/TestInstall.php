<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Features;

use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\Test\EnvLoader;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Gives each scenario a new kernel on the database of a new Mautic install.
 */
final class TestInstall
{
    private static ?\AppTestKernel $kernel = null;

    /**
     * @var list<string>|null
     */
    private static ?array $installTables = null;

    /**
     * @var array<string, list<array<string, mixed>>>
     */
    private static array $installRows = [];

    /**
     * Boots a new test kernel for a scenario, on the database as it was right after the install, and installs it on the first call.
     *
     * @return \AppTestKernel the booted kernel
     */
    public static function bootKernel(): \AppTestKernel
    {
        if (null === self::$kernel) {
            self::loadEnvironment();
        } else {
            self::$kernel->shutdown();
        }

        $kernel = new \AppTestKernel('test', false);
        $kernel->boot();
        self::$kernel = $kernel;
        $connection   = $kernel->getContainer()->get('doctrine.dbal.default_connection');

        if (null === self::$installTables) {
            self::install($kernel, $connection);
            self::$installTables = self::baseTables($connection);
            self::$installRows   = self::rowsOf($connection, self::$installTables);
        }

        self::restore($connection, self::$installTables, self::$installRows);

        return $kernel;
    }

    /**
     * Sets the test environment, the table prefix that Mautic's PHPUnit setup sets, and Mautic's settings with the API on.
     *
     * @return void
     */
    private static function loadEnvironment(): void
    {
        $_SERVER['APP_ENV']   = $_ENV['APP_ENV'] = 'test';
        $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '0';
        putenv('APP_ENV=test');
        putenv('APP_DEBUG=0');
        putenv('SYMFONY_DEPRECATIONS_HELPER=weak');
        putenv('MAUTIC_CONFIG_PARAMETERS='.json_encode(['api_enabled' => true, 'site_url' => 'https://localhost', 'mailer_dsn' => 'null://null'], JSON_THROW_ON_ERROR));
        EnvLoader::load();

        $prefix = getenv('MAUTIC_DB_PREFIX');
        \defined('MAUTIC_TABLE_PREFIX') || \define('MAUTIC_TABLE_PREFIX', false === $prefix ? 'test_' : $prefix);
    }

    /**
     * Creates the database, its schema and the test data of a new Mautic install, so Mautic's PHPUnit tests prepare it again afterwards.
     *
     * @param \AppTestKernel $kernel     the booted kernel
     * @param Connection     $connection its database connection
     *
     * @return void
     */
    private static function install(\AppTestKernel $kernel, Connection $connection): void
    {
        self::removePreparedMarker($kernel, $connection);

        $application = new Application($kernel);
        $application->setAutoExit(false);

        $commands = [
            ['command' => 'doctrine:database:drop', '--if-exists' => true, '--force' => true],
            ['command' => 'doctrine:database:create'],
            ['command' => 'doctrine:schema:create'],
            ['command' => 'doctrine:fixtures:load', '--group' => ['group_mautic_install_data'], '--append' => true],
        ];

        foreach ($commands as $command) {
            $output = new BufferedOutput();
            $input  = new ArrayInput($command);
            $input->setInteractive(false);

            if (0 !== $application->run($input, $output)) {
                throw new \RuntimeException(\sprintf('%s failed: %s', $command['command'], $output->fetch()));
            }
        }
    }

    /**
     * Removes the file by which Mautic's PHPUnit tests skip their own install of the test database.
     *
     * @param \AppTestKernel $kernel     the booted kernel
     * @param Connection     $connection its database connection
     *
     * @return void
     */
    private static function removePreparedMarker(\AppTestKernel $kernel, Connection $connection): void
    {
        $databaseName   = $connection->getParams()['dbname'] ?? null;
        $preparedMarker = \sprintf('%s/prepared-%s.sql', $kernel->getCacheDir(), \is_string($databaseName) ? $databaseName : '');

        if (is_file($preparedMarker) && !unlink($preparedMarker)) {
            throw new \RuntimeException('Cannot remove '.$preparedMarker.', so Mautic\'s PHPUnit tests would trust a database the features replace.');
        }
    }

    /**
     * Returns the names of the database's base tables.
     *
     * @param Connection $connection the database connection
     *
     * @return list<string> the table names
     */
    private static function baseTables(Connection $connection): array
    {
        $tables = $connection->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'");

        return array_values(array_filter($tables, 'is_string'));
    }

    /**
     * Returns the rows of every table that has some.
     *
     * @param Connection   $connection the database connection
     * @param list<string> $tables     the table names
     *
     * @return array<string, list<array<string, mixed>>> the rows by table
     */
    private static function rowsOf(Connection $connection, array $tables): array
    {
        $rows = [];

        foreach ($tables as $table) {
            $tableRows = $connection->fetchAllAssociative('SELECT * FROM '.$connection->quoteIdentifier($table));

            if ([] !== $tableRows) {
                $rows[$table] = $tableRows;
            }
        }

        return $rows;
    }

    /**
     * Puts the database back to the rows it had right after the install.
     *
     * @param Connection                                $connection the database connection
     * @param list<string>                              $tables     the tables of the install
     * @param array<string, list<array<string, mixed>>> $rows       the rows of the install by table
     *
     * @return void
     */
    private static function restore(Connection $connection, array $tables, array $rows): void
    {
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');

        foreach ($tables as $table) {
            $connection->executeStatement('DELETE FROM '.$connection->quoteIdentifier($table));
        }

        foreach ($rows as $table => $tableRows) {
            foreach ($tableRows as $row) {
                self::insertRow($connection, $table, $row);
            }
        }

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Inserts one row into a table, whatever its column names.
     *
     * @param Connection           $connection the database connection
     * @param string               $table      the table name
     * @param array<string, mixed> $row        the row by column name
     *
     * @return void
     */
    private static function insertRow(Connection $connection, string $table, array $row): void
    {
        $columns = array_map(static fn (string $column): string => $connection->quoteIdentifier($column), array_keys($row));

        $connection->executeStatement(
            \sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                $connection->quoteIdentifier($table),
                implode(', ', $columns),
                implode(', ', array_fill(0, \count($row), '?')),
            ),
            array_values($row),
        );
    }
}
