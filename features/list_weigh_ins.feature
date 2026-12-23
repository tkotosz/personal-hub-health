Feature: List the weigh-ins
  In order to look back
  As the owner
  I want my weigh-ins, the newest first

  Rules:
    - A page has the newest first, and says whether more follow and how many there are.
    - A time to start from belongs to the list, a time to end at does not.

  Background:
    Given it is the morning of "2026-12-16"
    And Garmin has a weigh-in of 80.5 kg on "2026-12-13"
    And Garmin has a weigh-in of 80.3 kg on "2026-12-14"
    And Garmin has a weigh-in of 80.1 kg on "2026-12-15"
    And the hub has followed Garmin before

  Scenario: A page and the one after it
    When the owner lists 2 weigh-ins
    Then the list has "80.1, 80.3" of 3, and more follow
    When the owner lists the 2 after them
    Then the list has "80.5" of 3, and no more follow

  Scenario: Only some days
    When the owner lists the weigh-ins from "2026-12-14" to "2026-12-15"
    Then the list has "80.3" of 1, and no more follow
