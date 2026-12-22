Feature: List the problems that are over
  In order to see in the evening what went wrong at noon
  As the owner
  I want the problems of the last days that are over, the last to end first

  Scenario: Those of the days asked for
    Given the problem "Backup missing" of backup was over 30 hours ago
    And the problem "Something broke" of mail was over 6 hours ago
    And the problem "Events stuck" of bills was over 2 hours ago
    And the alert "Failed messages" fires for files since 5 minutes
    And the services are checked
    When the owner asks for the problems of the last 1 day
    Then the problems are "Events stuck" of bills and "Something broke" of mail
    When the owner asks for the problems of the last 2 days
    Then there are 3 problems
