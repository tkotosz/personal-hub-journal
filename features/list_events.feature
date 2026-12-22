Feature: List the events
  In order to see what happened, and what is happening now
  As the owner
  I want to page through the journal and follow it

  Rules:
    - Events are listed in the order they arrived, newest first unless asked the other way.
    - Oldest first, going on from an event gives what came since: how the journal is followed live.
    - Each event names the services that listen to it now, but not one that listens to every event.
    - Each event says who did it, when its sender named someone.
    - A type may be asked for with "*" for any one word and "#" for any number of words.

  Background:
    Given notifier listens to "*.notification.requested"
    And automations listens to "*.*.*"
    And mail announced "mail.message.received" about "m1"
    And bills announced "bills.notification.requested" about "b1"
    And notifier announced "notifier.notification.failed" about "n1"

  Scenario: Newest first, a page at a time
    When the owner lists 2 events
    Then the events are "notifier.notification.failed, bills.notification.requested"
    And there are more
    When the owner goes on from there
    Then the events are "mail.message.received"
    And there are no more

  Scenario: Following the journal
    Given the owner has seen everything
    And files announced "files.file.created" about "f1"
    When the owner asks what came since
    Then the events are "files.file.created"

  Scenario: Each event names who listens
    Given search listens to "mail.message.*"
    And journal listens to "#"
    When the owner lists 3 events
    Then "bills.notification.requested" went to "notifier"
    And "mail.message.received" went to "search"

  Scenario: Only one service's events
    When the owner lists the events of bills
    Then the events are "bills.notification.requested"

  Scenario: Only some types
    When the owner lists the events of type "*.notification.*"
    Then the events are "notifier.notification.failed, bills.notification.requested"

  Scenario: Some types left out
    When the owner lists the events without type "*.notification.#"
    Then the events are "mail.message.received"

  Scenario: Only failures
    When the owner lists the failures
    Then the events are "notifier.notification.failed"

  Scenario: One chain of events
    Given activities announced "activities.activity.imported" in the chain "c1"
    And wornways announced "wornways.video.rendered" in the chain "c1"
    When the owner lists the chain "c1"
    Then the events are "wornways.video.rendered, activities.activity.imported"

  Scenario: What one of them did
    Given brain announced "brain.memory.changed" done by "claude"
    And brain announced "brain.memory.deleted" done by "owner"
    When the owner lists what "claude" did
    Then the events are "brain.memory.changed"
    And it was done by "claude"
