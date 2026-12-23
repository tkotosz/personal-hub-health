Feature: See where the resting heart rate goes
  In order to notice when I get fitter, or ill
  As the owner
  I want my resting heart rate and its variability summed up by day, week or month

  Rules:
    - Today is left out: its heart rate is not done yet.

  Scenario: By month, without today
    Given it is the morning of "2026-12-16"
    And Garmin has a resting heart rate of 56 and a variability of 50 ms on "2026-11-20"
    And Garmin has a resting heart rate of 54 and a variability of 60 ms on "2026-12-14"
    And Garmin has a resting heart rate of 51 and a variability of 63 ms on "2026-12-15"
    And Garmin has a resting heart rate of 70 and a variability of 20 ms on "2026-12-16"
    And the hub has followed Garmin before
    When the owner looks at the heart rate by month
    Then the heart rate is:
      | from       | average | lowest | highest | variability | days |
      | 2026-11-01 | 56.0    | 56     | 56      | 50.0        | 1    |
      | 2026-12-01 | 52.5    | 51     | 54      | 61.5        | 2    |
