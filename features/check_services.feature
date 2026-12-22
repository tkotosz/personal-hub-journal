Feature: Check how the services are
  In order to know what is wrong without looking for it
  As the journal's worker, once a minute
  I want the platform's alerts read, and each problem kept from its start to its end

  Rules:
    - A problem begins when an alert fires for a service, and is over when it no longer does.
    - A service has one problem for each alert, however often the alert fires.
    - No answer changes nothing: nobody knows whether anything is over.
    - While nothing is measured, no problem is over: the alerts are silent, not solved.

  Scenario: A problem begins, goes on and is over
    Given the alert "Something broke" fires for mail since 5 minutes
    When the services are checked
    Then 1 problem goes on
    And mail has the problem "Something broke" since 5 minutes
    When 3 minutes pass
    And the services are checked
    Then 1 problem goes on
    And mail has the problem "Something broke" since 8 minutes
    When the alert "Something broke" no longer fires for mail
    And the services are checked
    Then 0 problems go on
    And the problem "Something broke" of mail ended just now

  Scenario: The most times it fired at once are kept
    Given the alert "Something broke" fires for sync 30 times
    And the services are checked
    And the alert "Something broke" fires for sync 2 times
    When the services are checked
    Then 1 problem goes on
    And the problem "Something broke" of sync fired 30 times

  Scenario: A problem that comes back is another one
    Given the alert "Something broke" fires for mail since 5 minutes
    And the services are checked
    And the alert "Something broke" no longer fires for mail
    And the services are checked
    And the alert "Something broke" fires for mail since 0 minutes
    When the services are checked
    Then 1 problem goes on
    And the problem "Something broke" of mail ended just now
    And mail has the problem "Something broke" since 0 minutes

  Scenario: Without an answer nothing changes
    Given the alert "Something broke" fires for mail since 5 minutes
    And the services are checked
    And the alerts do not answer: "Grafana answered 503"
    When the services are checked
    Then the alerts did not answer: "Grafana answered 503"
    And mail has the problem "Something broke" since 5 minutes

  Scenario: While nothing is measured no problem is over
    Given the alert "Events stuck" fires for mail since 5 minutes
    And the services are checked
    And the alert "Events stuck" no longer fires for mail
    And nothing is measured since 6 minutes
    When the services are checked
    Then 2 problems go on
    And mail has the problem "Events stuck" since 5 minutes
    When everything is measured again
    And the services are checked
    Then 0 problems go on
