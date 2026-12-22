Feature: Remove old events
  In order not to keep everything for ever
  As the journal's worker, once a day
  I want old events removed, the routine ones sooner

  Rules:
    - An event is kept for 30 days from when it was recorded.
    - A routine event (a rule that ran, a search document sent) is kept for one day, unless it tells
      of a failure.
    - A problem of a service is kept for 30 days from when it was over.

  Scenario: Only old events are removed
    Given mail announced "mail.message.received" about "old" 31 days ago
    And mail announced "mail.message.received" about "recent" 29 days ago
    When the old events are removed
    Then 1 event is removed
    And the journal holds "mail.message.received" from mail about "recent"
    And the journal holds 1 event

  Scenario Outline: Routine events are removed after a day
    Given <service> announced "<type>" about "yesterday" 25 hours ago
    And <service> announced "<type>" about "today" 23 hours ago
    And mail announced "mail.message.received" about "letter" 25 hours ago
    When the old events are removed
    Then 1 event is removed
    And the journal holds "<type>" from <service> about "today"
    And the journal holds "mail.message.received" from mail about "letter"

    Examples:
      | service     | type                             |
      | automations | automations.run.finished         |
      | files       | files.searchDocument.updated     |
      | files       | files.searchReindex.completed    |
      | search      | search.reindex.requested         |

  Scenario: A routine event that tells of a failure stays
    Given automations announced "automations.run.finished" about "run" with the status "FAILED" 25 hours ago
    When the old events are removed
    Then 0 events are removed

  Scenario: Old problems are removed too
    Given the problem "Backup missing" of backup was over 31 days ago
    And the problem "Something broke" of mail was over 29 days ago
    When the old events are removed
    And the owner asks for the problems of the last 30 days
    Then there is 1 problem
