Feature: See the calories burned
  In order to know how much I can eat
  As the owner
  I want the calories burned on each day, and how many are usual

  Rules:
    - A day Garmin does not know is shown without calories, never with a guess.
    - What is usual is the average of a day in the four full weeks (Monday to Sunday) before the day's
      week, so it is the same all week. The week itself does not count, and neither does today.
    - Days Garmin does not know are left out of the average. With fewer than seven days, nothing is usual.

  Background:
    Given it is the morning of "2026-12-16"

  Scenario: The days as Garmin has them, today as far as it has come
    Given Garmin has 2600 calories burned on "2026-12-14", 500 of them by moving
    And Garmin has 700 calories burned on "2026-12-16", 40 of them by moving
    And the hub has followed Garmin before
    When the owner looks at the calories burned from "2026-12-14" through "2026-12-16"
    Then the calories burned are:
      | day        | total | resting | active | usual |
      | 2026-12-14 | 2600  | 2100    | 500    |       |
      | 2026-12-15 |       |         |        |       |
      | 2026-12-16 | 700   | 660     | 40     |       |

  Scenario: What is usual changes with the week only
    Given Garmin has 9000 calories burned on each day from "2026-11-09" through "2026-11-15"
    And Garmin has 2000 calories burned on each day from "2026-11-16" through "2026-11-29"
    And Garmin has 3000 calories burned on each day from "2026-11-30" through "2026-12-13"
    And Garmin has 9000 calories burned on each day from "2026-12-14" through "2026-12-15"
    And the hub has followed Garmin before
    When the owner looks at the calories burned from "2026-12-13" through "2026-12-20"
    Then the usual calories are:
      | day        | usual |
      | 2026-12-13 | 4000  |
      | 2026-12-14 | 2500  |
      | 2026-12-16 | 2500  |
      | 2026-12-20 | 2500  |

  Scenario: Fewer than four weeks are enough from seven days on
    Given Garmin has 2400 calories burned on each day from "2026-12-07" through "2026-12-13"
    And the hub has followed Garmin before
    When the owner looks at the calories burned from "2026-12-07" through "2026-12-14"
    Then the usual calories are:
      | day        | usual |
      | 2026-12-07 |       |
      | 2026-12-14 | 2400  |

  Scenario: Six days say too little
    Given Garmin has 2400 calories burned on each day from "2026-12-08" through "2026-12-13"
    And the hub has followed Garmin before
    When the owner looks at the calories burned from "2026-12-14" through "2026-12-14"
    Then the usual calories are:
      | day        | usual |
      | 2026-12-14 |       |

  Scenario: In a week to come, today does not count yet
    Given Garmin has 2400 calories burned on each day from "2026-12-07" through "2026-12-15"
    And Garmin has 300 calories burned on "2026-12-16", 0 of them by moving
    And the hub has followed Garmin before
    When the owner looks at the calories burned from "2026-12-21" through "2026-12-21"
    Then the usual calories are:
      | day        | usual |
      | 2026-12-21 | 2400  |
