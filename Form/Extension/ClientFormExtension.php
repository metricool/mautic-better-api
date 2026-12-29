<?php

declare(strict_types=1);

namespace MauticPlugin\BetterApiBundle\Form\Extension;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\ApiBundle\Form\Type\ClientType;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\BetterApiBundle\DTO\ClientSettings;
use MauticPlugin\BetterApiBundle\Service\ClientOwners;
use MauticPlugin\BetterApiBundle\Service\ClientRoles;
use MauticPlugin\BetterApiBundle\Service\SubmittedClientSettings;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Adds the role and the owner to the form of an API credential, for Administrators only.
 */
final class ClientFormExtension extends AbstractTypeExtension
{
    private const AFTER_VALIDATION = -900;

    /**
     * Sets up the two fields.
     *
     * @param CorePermissions         $security                tells whether the user is an Administrator
     * @param UserHelper              $userHelper              gets the user who fills in the form
     * @param ClientRoles             $clientRoles             reads the credential's role
     * @param ClientOwners            $clientOwners            reads the credential's owner
     * @param SubmittedClientSettings $submittedClientSettings keeps the choice until the credential is saved
     */
    public function __construct(
        private readonly CorePermissions $security,
        private readonly UserHelper $userHelper,
        private readonly ClientRoles $clientRoles,
        private readonly ClientOwners $clientOwners,
        private readonly SubmittedClientSettings $submittedClientSettings,
    ) {
    }

    /**
     * Names the form it extends.
     *
     * @return iterable<class-string> the form of an API credential
     */
    public static function getExtendedTypes(): iterable
    {
        return [ClientType::class];
    }

    /**
     * Adds the fields, and gives the credential its role once the whole form is valid.
     *
     * @param FormBuilderInterface<mixed> $builder the form
     * @param array<string, mixed>        $options the form's options, the credential among them
     *
     * @return void
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $client = $options['data'];

        if (!$client instanceof Client || !$this->security->isAdmin()) {
            return;
        }

        $currentRole = $this->clientRoles->roleOf($client);
        $this->addRoleField($builder, $currentRole);

        if ($this->clientOwners->hasTable()) {
            $this->addOwnerField($builder, $client->getId() ? $this->clientOwners->ownerOf($client) : $this->userHelper->getUser());
        }

        $builder->addEventListener(
            FormEvents::POST_SUBMIT,
            function (PostSubmitEvent $event) use ($client, $currentRole): void {
                $this->useSubmittedSettings($event->getForm(), $client, $currentRole);
            },
            self::AFTER_VALIDATION
        );
    }

    /**
     * Shows the two fields right after the credential's name.
     *
     * @param FormView             $view    the form's view
     * @param FormInterface<mixed> $form    the form
     * @param array<string, mixed> $options the form's options
     *
     * @return void
     */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $addedFields = array_intersect_key($view->children, array_flip(['role', 'owner']));
        $position    = 1 + (int) array_search('name', array_keys($view->children), true);

        $view->children = array_slice($view->children, 0, $position) + $addedFields + $view->children;
    }

    /**
     * Adds the role, which has no default on a new credential, so the choice is always made on purpose.
     *
     * @param FormBuilderInterface<mixed> $builder     the form
     * @param Role|null                   $currentRole the credential's role, a choice even when it is not published
     *
     * @return void
     */
    private function addRoleField(FormBuilderInterface $builder, ?Role $currentRole): void
    {
        $builder->add(
            'role',
            EntityType::class,
            [
                'mapped'        => false,
                'class'         => Role::class,
                'choice_label'  => 'name',
                'query_builder' => static fn (EntityRepository $roles): QueryBuilder => $roles->createQueryBuilder('r')
                    ->where('r.isPublished = true OR r.id = :currentId')
                    ->setParameter('currentId', $currentRole?->getId())
                    ->orderBy('r.name'),
                'data'        => $currentRole,
                'placeholder' => 'mautic.betterapi.client.role.choose',
                'label'       => 'mautic.user.role',
                'label_attr'  => $builder->get('name')->getOption('label_attr'),
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.betterapi.client.role.help',
                ],
                'constraints' => [new NotNull(message: 'mautic.betterapi.client.role.required')],
            ]
        );
    }

    /**
     * Adds the owner, a Mautic user or nobody.
     *
     * @param FormBuilderInterface<mixed> $builder      the form
     * @param User|null                   $currentOwner the owner to start with, a choice even when it is not published
     *
     * @return void
     */
    private function addOwnerField(FormBuilderInterface $builder, ?User $currentOwner): void
    {
        $builder->add(
            'owner',
            EntityType::class,
            [
                'mapped'        => false,
                'required'      => false,
                'class'         => User::class,
                'choice_label'  => 'name',
                'query_builder' => static fn (EntityRepository $users): QueryBuilder => $users->createQueryBuilder('u')
                    ->where('u.isPublished = true OR u.id = :currentId')
                    ->setParameter('currentId', $currentOwner?->getId())
                    ->orderBy('u.firstName')
                    ->addOrderBy('u.lastName'),
                'data'        => $currentOwner,
                'placeholder' => 'mautic.betterapi.client.owner.none',
                'label'       => 'mautic.betterapi.client.owner',
                'label_attr'  => $builder->get('name')->getOption('label_attr'),
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.betterapi.client.owner.help',
                ],
            ]
        );
    }

    /**
     * Gives the credential the chosen role and keeps the choice for the save. A form with an error changes nothing.
     *
     * @param FormInterface<mixed> $form        the submitted form
     * @param Client               $client      the credential
     * @param Role|null            $currentRole the role it had
     *
     * @return void
     */
    private function useSubmittedSettings(FormInterface $form, Client $client, ?Role $currentRole): void
    {
        $role = $form->get('role')->getData();

        if (!$role instanceof Role || !$form->isValid()) {
            return;
        }

        $owner = $form->has('owner') ? $form->get('owner')->getData() : null;
        $client->setRole($role);
        $this->submittedClientSettings->set($client, new ClientSettings($currentRole, $role, $owner instanceof User ? $owner : null));
    }
}
