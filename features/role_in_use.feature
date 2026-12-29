Feature: The delete of a role that API credentials use
  In order not to leave an API credential without a role
  As a user who manages roles
  I want Mautic to keep the role and tell me which credentials use it

  Background:
    Given a role "Read contacts"
    And a role "Unused"
    And a credential "Partner" with the role "Read contacts"

  Scenario: A role in use is not deleted
    Given I am signed in as "admin"
    When I delete the role "Read contacts"
    Then Mautic says "Read contacts cannot be deleted because these API credentials use it: Partner. Give them another role first."
    And there is a role "Read contacts"

  Scenario: A delete of several roles keeps the one in use
    Given I am signed in as "admin"
    When I delete the roles "Read contacts" and "Unused"
    Then Mautic says "Read contacts cannot be deleted because these API credentials use it: Partner. Give them another role first."
    And there is a role "Read contacts"
    And there is no role "Unused"

  Scenario: A user who may not see credentials learns only how many there are
    Given a user "rita" who manages roles
    And I am signed in as "rita"
    When I delete the role "Read contacts"
    Then Mautic says "Read contacts cannot be deleted because API credentials use it (1). Ask an Administrator to give them another role first."
    And the page does not show "Partner"

  Scenario: A role is deleted once its credentials have another one
    Given I am signed in as "admin"
    And I give the credential "Partner" the role "Unused"
    When I delete the role "Read contacts"
    Then Mautic says "Read contacts has been deleted!"
    And there is no role "Read contacts"
