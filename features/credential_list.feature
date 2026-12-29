Feature: The list of API credentials
  In order to see at a glance what each API credential is for
  As a user who manages credentials
  I want the list to show who owns each one, and its role to an Administrator

  Background:
    Given a role "Read contacts"
    And a credential "Partner" with the role "Read contacts"

  Scenario: The list shows the role and the owner to an Administrator
    Given I am signed in as "admin"
    And I give the credential "Partner" to "sales"
    When I open the list of credentials
    Then the list shows "Read contacts" and "Sales User" for the credential "Partner"

  Scenario: The list shows only the owner to any other user
    Given a user "mara" who manages credentials
    And I am signed in as "mara"
    When I create the credential "Reports" without choosing a role
    And I open the list of credentials
    Then the list shows "Mara Tester" for the credential "Reports"
    And the page does not show "Read contacts"
