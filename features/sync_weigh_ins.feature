Feature: Follow the weigh-ins in Garmin
  In order to have my weight in the hub without typing it in
  As the owner
  I want the hub to have the weigh-ins Garmin has

  Rules:
    - The first time everything Garmin has is brought in, and nothing is announced: it is history.
    - After that the last 30 days are looked at. A new weigh-in is added, one corrected in Garmin is
      corrected, one deleted there is removed; each is announced.
    - An older weigh-in is only looked at again when the owner asks for the whole history.
    - Nothing is removed when Garmin gives no weigh-in at all, or one that is not understood: then its
      answer may not be whole.
    - When Garmin gives nothing because of a problem, the weigh-ins stay as they are and the problem is
      kept. One that only the owner can solve is told to them, once for as long as it lasts.

  Background:
    Given it is the morning of "2026-12-16"

  Scenario: The first time brings in everything, silently
    Given Garmin has a weigh-in of 82.4 kg on "2024-03-02"
    And Garmin has a weigh-in of 80.1 kg on "2026-12-15"
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2024-03-02 | 82.4   |
      | 2026-12-15 | 80.1   |
    And nothing is announced

  Scenario: A new weigh-in is added and announced
    Given the hub has followed Garmin before
    And Garmin has a weigh-in of 80.1 kg on "2026-12-16"
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-16 | 80.1   |
    And a weigh-in is announced as "recorded"

  Scenario: One corrected in Garmin is corrected
    Given Garmin has a weigh-in of 80.1 kg on "2026-12-15"
    And the hub has followed Garmin before
    And the weigh-in of "2026-12-15" is corrected in Garmin to 79.9 kg
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-15 | 79.9   |
    And a weigh-in is announced as "changed"

  Scenario: One deleted in Garmin is removed
    Given Garmin has a weigh-in of 80.1 kg on "2026-12-14"
    And Garmin has a weigh-in of 45.0 kg on "2026-12-15"
    And the hub has followed Garmin before
    And the weigh-in of "2026-12-15" is deleted in Garmin
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-14 | 80.1   |
    And a weigh-in is announced as "removed"

  Scenario: Garmin suddenly without any weigh-in removes nothing
    Given Garmin has a weigh-in of 80.1 kg on "2026-12-15"
    And the hub has followed Garmin before
    And the weigh-in of "2026-12-15" is deleted in Garmin
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-15 | 80.1   |

  Scenario: An answer that is not all understood removes nothing
    Given Garmin has a weigh-in of 80.1 kg on "2026-12-14"
    And Garmin has a weigh-in of 80.3 kg on "2026-12-15"
    And the hub has followed Garmin before
    And the weigh-in of "2026-12-15" is deleted in Garmin
    And Garmin has a weigh-in that is not understood
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-14 | 80.1   |
      | 2026-12-15 | 80.3   |

  Scenario: An old correction is found when the owner asks for the whole history
    Given Garmin has a weigh-in of 82.4 kg on "2024-03-02"
    And the hub has followed Garmin before
    And the weigh-in of "2024-03-02" is corrected in Garmin to 81.0 kg
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2024-03-02 | 82.4   |
    When the owner asks for the whole history
    And the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2024-03-02 | 81.0   |

  Scenario: A problem only the owner can solve is told once
    Given Garmin has a weigh-in of 80.1 kg on "2026-12-15"
    And the hub has followed Garmin before
    And Garmin refuses the key
    When the hub follows Garmin
    And an hour later the hub follows Garmin again
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-15 | 80.1   |
    And the problem is kept
    And the owner was told 1 time

  Scenario: A problem that may pass is not told
    Given Garmin does not answer
    When the hub follows Garmin
    Then the problem is kept
    And the owner was told 0 times

  Scenario: What was a problem is over once Garmin answers
    Given Garmin refuses the key
    When the hub follows Garmin
    And Garmin works again
    And the hub follows Garmin
    Then there is no problem
