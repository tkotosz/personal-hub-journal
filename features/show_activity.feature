Feature: Show how busy the services are
  In order to see at a glance where something is going on
  As the owner
  I want each service's events of the last minutes added up

  Rules:
    - A service sent the events it announced, and received the ones of the types it listens to.
    - Every running service is there, a quiet one with zeros.
    - A service that listens to every event does not count them as received.
    - A service no longer running is there while the events it sent are recent.

  Background:
    Given notifier listens to "*.notification.requested"
    And shares does not listen to anything

  Scenario: Sent, received and quiet
    Given bills announced "bills.notification.requested" about "b1" 3 minutes ago
    And notifier announced "notifier.notification.failed" about "b1" 2 minutes ago
    And journal listens to "#"
    When the owner asks for the last 10 minutes
    Then journal sent 0, received 0 and failed 0
    And bills sent 1, received 0 and failed 0
    And notifier sent 1, received 1 and failed 1
    And shares sent 0, received 0 and failed 0

  Scenario: Only the minutes asked for count
    Given notifier announced "notifier.notification.sent" about "n1" 12 minutes ago
    When the owner asks for the last 10 minutes
    Then notifier sent 0, received 0 and failed 0
