Feature: The role of an API credential
  In order to give every API credential only the rights it needs
  As an Administrator
  I want to choose its role when I create it and when I edit it

  Background:
    Given a role "Read contacts"
    And a role "Write contacts"

  Scenario: A new credential has the chosen role
    Given I am signed in as "admin"
    When I create the credential "Partner" with the role "Read contacts"
    Then the credential "Partner" has the role "Read contacts"

  Scenario: A new credential is not saved without a role
    Given I am signed in as "admin"
    When I create the credential "Partner" without choosing a role
    Then Mautic says "Choose the role of this credential."
    And there is no credential "Partner"

  Scenario: An edit changes the role
    Given I am signed in as "admin"
    And a credential "Partner" with the role "Read contacts"
    When I give the credential "Partner" the role "Write contacts"
    Then the credential "Partner" has the role "Write contacts"

  Scenario: A user who is not an Administrator does not choose a role
    Given a user "mara" who manages credentials
    And I am signed in as "mara"
    When I open the form of a new credential
    Then the form has no "role" field
    And the form has no "owner" field

  Scenario: A credential of a user who is not an Administrator has the role of that user
    Given a user "mara" who manages credentials
    And I am signed in as "mara"
    When I create the credential "Partner" without choosing a role
    Then the credential "Partner" has the role "Manage credentials"
