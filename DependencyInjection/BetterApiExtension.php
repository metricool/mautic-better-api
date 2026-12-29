<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class BetterApiExtension extends Extension
{
    /**
     * Loads the plugin's services.
     *
     * @param mixed[]          $configs   the plugin's configuration, unused
     * @param ContainerBuilder $container the container to load them into
     *
     * @return void
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__.'/../Config'));
        $loader->load('services.php');
    }
}
