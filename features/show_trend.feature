Feature: See where the weight goes
  In order to see past the ups and downs of single days
  As the owner
  I want my weight summed up by day, week or month

  Rules:
    - A period has the average, the lowest and the highest of all its weigh-ins.
    - A week starts on Monday. A period without a weigh-in is left out.

  Background:
    Given it is the morning of "2026-12-16"
    And Garmin has a weigh-in of 82.0 kg on "2026-11-30"
    And Garmin has a weigh-in of 81.0 kg on "2026-12-06"
    And Garmin has a weigh-in of 80.0 kg on "2026-12-14"
    And Garmin has a weigh-in of 79.0 kg on "2026-12-15"
    And the hub has followed Garmin before

  Scenario: By week
    When the owner looks at the weight by week
    Then the periods are:
      | from       | average | lowest | highest | weigh-ins |
      | 2026-11-30 | 81.5    | 81.0   | 82.0    | 2         |
      | 2026-12-14 | 79.5    | 79.0   | 80.0    | 2         |

  Scenario: By month
    When the owner looks at the weight by month
    Then the periods are:
      | from       | average | lowest | highest | weigh-ins |
      | 2026-11-01 | 82.0    | 82.0   | 82.0    | 1         |
      | 2026-12-01 | 80.0    | 79.0   | 81.0    | 3         |
