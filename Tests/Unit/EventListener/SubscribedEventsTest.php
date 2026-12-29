<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Tests\Unit\EventListener;

use Mautic\ApiBundle\ApiEvents;
use Mautic\CoreBundle\CoreEvents;
use Mautic\UserBundle\UserEvents;
use MauticPlugin\BetterApiBundle\EventListener\ClientListSubscriber;
use MauticPlugin\BetterApiBundle\EventListener\ClientSaveSubscriber;
use MauticPlugin\BetterApiBundle\EventListener\RoleBatchDeleteSubscriber;
use MauticPlugin\BetterApiBundle\EventListener\RoleDeleteSubscriber;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class SubscribedEventsTest extends TestCase
{
    /**
     * Each subscriber listens to its event with an existing method.
     *
     * @param class-string<EventSubscriberInterface> $subscriberClass the subscriber
     * @param string                                 $eventName       the event
     * @param string                                 $method          the method
     *
     * @return void
     */
    #[TestWith([ClientListSubscriber::class, CoreEvents::VIEW_INJECT_CUSTOM_TEMPLATE, 'addColumns'])]
    #[TestWith([ClientSaveSubscriber::class, ApiEvents::CLIENT_POST_SAVE, 'saveSettings'])]
    #[TestWith([RoleBatchDeleteSubscriber::class, KernelEvents::CONTROLLER, 'leaveOutRolesInUse'])]
    #[TestWith([RoleDeleteSubscriber::class, UserEvents::ROLE_PRE_DELETE, 'stopDeleteOfRoleInUse'])]
    public function testSubscriberListensToItsEvent(string $subscriberClass, string $eventName, string $method): void
    {
        self::assertSame([$eventName => $method], $subscriberClass::getSubscribedEvents());
        self::assertTrue((new \ReflectionClass($subscriberClass))->hasMethod($method));
    }
}
