Feature: Count the events
  In order to know how much a list holds
  As the owner
  I want the events a list would give counted

  Rules:
    - Every event the same conditions let through counts, on whatever page it is.

  Scenario: Counting
    Given mail announced "mail.message.received" about "m1"
    And mail announced "mail.message.received" about "m2"
    And files announced "files.file.created" about "f1"
    When the events of mail are counted
    Then the count is 2
    When all events are counted
    Then the count is 3
