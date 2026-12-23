Feature: See where the sleep goes
  In order to see past single bad nights
  As the owner
  I want my sleep summed up by day, week or month

  Rules:
    - A period has the average, the shortest and the longest of its nights.
    - A week starts on Monday. A period without a night is left out.

  Scenario: By week
    Given it is the morning of "2026-12-16"
    And Garmin has a night of 8.0 hours on "2026-11-30"
    And Garmin has a night of 7.0 hours on "2026-12-06"
    And Garmin has a night of 6.0 hours on "2026-12-14"
    And the hub has followed Garmin before
    When the owner looks at the sleep by week
    Then the sleep is:
      | from       | average | shortest | longest | nights |
      | 2026-11-30 | 7.5     | 7.0      | 8.0     | 2      |
      | 2026-12-14 | 6.0     | 6.0      | 6.0     | 1      |
