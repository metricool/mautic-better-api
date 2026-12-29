<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Unit\DependencyInjection;

use MauticPlugin\BetterApiBundle\DependencyInjection\BetterApiExtension;
use MauticPlugin\BetterApiBundle\EventListener\ClientSaveSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BetterApiExtensionTest extends TestCase
{
    /**
     * Registers the plugin's classes as autowired, autoconfigured and public services.
     *
     * @return void
     */
    public function testRegistersThePluginClassesAsServices(): void
    {
        $container = new ContainerBuilder();

        (new BetterApiExtension())->load([], $container);

        $definition = $container->getDefinition(ClientSaveSubscriber::class);
        self::assertTrue($definition->isAutowired());
        self::assertTrue($definition->isAutoconfigured());
        self::assertTrue($definition->isPublic());
    }
}
