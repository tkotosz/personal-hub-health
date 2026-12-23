Feature: Ask for a sync
  In order to see this morning's weight now
  As the owner
  I want to ask the hub to follow Garmin at once

  Rules:
    - Garmin is followed once an hour, a quarter of an hour after a problem, and at once when asked.
    - Asking for the whole history stays asked for, also when a usual sync is asked for after it.

  Background:
    Given it is the morning of "2026-12-16"
    And the hub has followed Garmin before

  Scenario: Nothing is due right after a sync
    When 59 minutes pass
    Then no sync is due

  Scenario: An hour later one is due
    When 60 minutes pass
    Then a sync is due

  Scenario: After a problem it is tried again sooner
    Given Garmin does not answer
    And the hub follows Garmin
    When 15 minutes pass
    Then a sync is due

  Scenario: Asked for, it is due at once, and done once
    When the owner asks for a sync
    Then a sync is due
    When the hub follows Garmin
    Then no sync is due

  Scenario: The whole history stays asked for
    When the owner asks for the whole history
    And the owner asks for a sync
    Then the whole history is due
