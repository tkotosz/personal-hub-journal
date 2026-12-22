Feature: Record an event
  In order to see later what happened in the hub
  As the hub's journal
  I want every event any service announces kept, without its content

  Rules:
    - Every event is kept once: a repeat changes nothing.
    - What is kept is what happened, who announced it, who did it, when, and which thing it was
      about. What the event says beyond that is not kept.
    - An event tells of a failure when what happened is "failed", or when it announces the end of a
      run that failed or ran out of time.
    - Who did it is kept as the event says. When it names nobody, nobody is guessed.
    - An event that does not name itself properly is refused, and nothing is kept.

  Scenario: An event is kept
    When files announces "files.file.created" about "report"
    Then the event is new
    And the journal holds "files.file.created" from files about "report"

  Scenario: A repeat changes nothing
    Given files announced "files.file.created" about "report"
    When the same event arrives again
    Then the event was there already
    And the journal holds 1 event

  Scenario Outline: A failure is told apart
    When <service> announces "<what>" with the status "<status>"
    Then the event is kept as <outcome>

    Examples:
      | service     | what                         | status    | outcome    |
      | notifier    | notifier.notification.failed |           | a failure  |
      | notifier    | notifier.notification.sent   |           | no failure |
      | automations | automations.run.finished     | FAILED    | a failure  |
      | automations | automations.run.finished     | TIMED_OUT | a failure  |
      | automations | automations.run.finished     | SUCCEEDED | no failure |
      | automations | automations.run.finished     | CANCELLED | no failure |

  Scenario: Who did it is kept
    When brain announces "brain.memory.changed" done by "claude"
    And the owner lists 1 events
    Then it was done by "claude"

  Scenario: Nobody is guessed
    When files announces "files.file.created" about "report"
    And the owner lists 1 events
    Then nobody is named

  Scenario: An event without a proper name is refused
    When files announces "created" about "report"
    Then the event is refused
    And the journal holds 0 events
