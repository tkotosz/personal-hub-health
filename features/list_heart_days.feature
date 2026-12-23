Feature: List the heart rates of the days
  In order to see how rested my heart is
  As the owner
  I want the heart rate of each day with the variability of its night, the newest first

  Rules:
    - A day without a measured night has no variability.

  Background:
    Given it is the morning of "2026-12-16"
    And Garmin has a resting heart rate of 52 and a variability of 61 ms on "2026-12-13"
    And Garmin has a resting heart rate of 55 and a variability of 48 ms on "2026-12-14"
    And Garmin has a resting heart rate of 53 on "2026-12-15", without a night
    And the hub has followed Garmin before

  Scenario: A page and the one after it
    When the owner lists 2 days
    Then the days are:
      | day        | resting | variability |
      | 2026-12-15 | 53      |             |
      | 2026-12-14 | 55      | 48          |
    And there are 3 days, and more follow
    When the owner lists the 2 days after them
    Then the days are:
      | day        | resting | variability |
      | 2026-12-13 | 52      | 61          |
    And there are 3 days, and no more follow
