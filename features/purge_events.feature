Feature: Remove old events
  In order not to keep everything for ever
  As the journal's worker, once a day
  I want events older than 30 days removed

  Rules:
    - An event is kept for 30 days from when it was recorded.

  Scenario: Only old events are removed
    Given mail announced "mail.message.received" about "old" 31 days ago
    And mail announced "mail.message.received" about "recent" 29 days ago
    When the old events are removed
    Then 1 event is removed
    And the journal holds "mail.message.received" from mail about "recent"
    And the journal holds 1 event
