Feature: Show how the services are
  In order to see at a glance whether anything needs me
  As the owner
  I want each service judged by its problems

  Rules:
    - A service fails while an alert says so, and needs attention while one says that.
    - Failing counts more than needing attention.
    - Every running service is there, and a part of the platform while it has a problem.
    - Nothing is all right because nobody looked: without an answer for 10 minutes, or while nothing is
      measured, a service is unknown.

  Background:
    Given bills does not listen to anything
    And mail does not listen to anything

  Scenario: All right, needing attention, failing
    Given files does not listen to anything
    And the alert "Connection failing" asks for attention to mail since 20 minutes
    And the alert "Container not answering" fires for files since 5 minutes
    And the alert "Failed messages" asks for attention to files since 40 minutes
    And the services are checked
    When the owner asks how the services are
    Then bills is all right
    And mail needs attention since 20 minutes
    And files is failing since 5 minutes
    And files has 2 problems

  Scenario: A part of the platform is there while it has a problem
    Given the alert "Backup missing" fires for backup since 5 minutes
    And the services are checked
    When the owner asks how the services are
    Then backup is failing since 5 minutes
    When the alert "Backup missing" no longer fires for backup
    And the services are checked
    And the owner asks how the services are
    Then backup is not there

  Scenario: Never checked
    When the owner asks how the services are
    Then bills is unknown

  Scenario: The last answer holds for ten minutes
    Given the services are checked
    And the alerts do not answer: "Grafana answered 503"
    When 10 minutes pass
    And the services are checked
    And the owner asks how the services are
    Then bills is all right
    When 1 minute passes
    And the services are checked
    And the owner asks how the services are
    Then bills is unknown since 11 minutes

  Scenario: Nothing is measured
    Given the alert "Something broke" fires for mail since 9 minutes
    And nothing is measured since 5 minutes
    And the services are checked
    When the owner asks how the services are
    Then bills is unknown since 5 minutes
    And mail is unknown since 5 minutes
    And "telemetry-collector" is failing since 5 minutes
