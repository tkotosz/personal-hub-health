Feature: List the nights
  In order to see how I slept
  As the owner
  I want my nights, the newest first

  Rules:
    - A night belongs to the day of waking up.
    - A page has the newest first, and says whether more follow and how many there are.
    - A day to start from belongs to the list, a day to end at does not.

  Background:
    Given it is the morning of "2026-12-16"
    And Garmin has a night of 7.5 hours on "2026-12-13"
    And Garmin has a night of 6.0 hours on "2026-12-14"
    And Garmin has a night of 8.0 hours on "2026-12-15"
    And the hub has followed Garmin before

  Scenario: A page and the one after it
    When the owner lists 2 nights
    Then the nights are "2026-12-15, 2026-12-14" of 3, and more follow
    When the owner lists the 2 nights after them
    Then the nights are "2026-12-13" of 3, and no more follow

  Scenario: Only some days
    When the owner lists the nights from "2026-12-14" to "2026-12-15"
    Then the nights are "2026-12-14" of 1, and no more follow
