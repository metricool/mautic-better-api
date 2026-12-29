<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Service;

use Mautic\ApiBundle\Entity\oAuth2\Client;
use MauticPlugin\BetterApiBundle\DTO\ClientSettings;

/**
 * Keeps the settings an Administrator submitted for a credential, from the check of the form until the credential is saved.
 */
final class SubmittedClientSettings
{
    /**
     * @var \WeakMap<Client, ClientSettings>
     */
    private \WeakMap $settingsByClient;

    /**
     * Starts without any settings.
     */
    public function __construct()
    {
        $this->settingsByClient = new \WeakMap();
    }

    /**
     * Keeps the settings of a credential.
     *
     * @param Client         $client   the credential
     * @param ClientSettings $settings its settings
     *
     * @return void
     */
    public function set(Client $client, ClientSettings $settings): void
    {
        $this->settingsByClient[$client] = $settings;
    }

    /**
     * Gets the settings of a credential.
     *
     * @param Client $client the credential
     *
     * @return ClientSettings|null its settings, null when none were submitted
     */
    public function get(Client $client): ?ClientSettings
    {
        return $this->settingsByClient[$client] ?? null;
    }

    /**
     * Forgets the settings of a credential, so a second save does not use them again.
     *
     * @param Client $client the credential
     *
     * @return void
     */
    public function remove(Client $client): void
    {
        unset($this->settingsByClient[$client]);
    }
}
