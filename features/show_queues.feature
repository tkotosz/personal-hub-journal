Feature: Show how busy the queues are
  In order to see at a glance where messages pile up
  As the owner
  I want every queue of the message broker with what waits in it

  Rules:
    - Each queue has the messages waiting, those in progress, and those handled since the broker started.
    - A queue is read by the running service of its name, when that listens to something.
    - What waits in a queue nobody reads waits forever, so it is told apart.
    - When the broker does not answer, nobody knows: the queues are not shown as empty.

  Scenario: The queues with their numbers
    Given search listens to "*.searchDocument.updated"
    And 12 messages wait in the queue search, with 3 in progress and 400 handled
    And 0 messages wait in the queue notifier, with 0 in progress and 7 handled
    When the owner asks how busy the queues are
    Then the queues are "notifier, search"
    And the queue search has 12 waiting, 3 in progress and 400 handled
    And somebody reads the queue search

  Scenario: A queue nobody reads
    Given shares does not listen to anything
    And 135 messages wait in the queue rentals, with 0 in progress and 0 handled
    And 1 messages wait in the queue shares, with 0 in progress and 0 handled
    When the owner asks how busy the queues are
    Then nobody reads the queue rentals
    And nobody reads the queue shares

  Scenario: The broker does not answer
    Given the message broker does not answer
    When the owner asks how busy the queues are
    Then nobody knows how busy the queues are
