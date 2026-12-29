Feature: The owner of an API credential
  In order to know who answers for an API credential
  As an Administrator
  I want every credential to have an owner, who is a Mautic user

  Background:
    Given a role "Read contacts"

  Scenario: The creator owns a new credential
    Given I am signed in as "admin"
    When I create the credential "Partner" with the role "Read contacts"
    Then "admin" owns the credential "Partner"

  Scenario: An Administrator gives a credential to another user
    Given I am signed in as "admin"
    And a credential "Partner" with the role "Read contacts"
    When I give the credential "Partner" to "sales"
    Then "sales" owns the credential "Partner"
    And the credential "Partner" has the role "Read contacts"

  Scenario: The credential of a deleted user stays, without an owner
    Given a user "mara" who manages credentials
    And a credential "Partner" with the role "Read contacts"
    And I am signed in as "admin"
    And I give the credential "Partner" to "mara"
    When I delete the user "mara"
    Then nobody owns the credential "Partner"
    And the credential "Partner" has the role "Read contacts"
