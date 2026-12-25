Feature: Follow Garmin
  In order to have my weight, sleep and heart rate in the hub without typing them in
  As the owner
  I want the hub to have what Garmin has

  Rules:
    - The first time everything Garmin has is brought in, and nothing is announced: it is history.
    - After that the last 30 days are looked at. A new weigh-in is added, one corrected in Garmin is
      corrected, one deleted there is removed; each is announced.
    - An older weigh-in is only looked at again when the owner asks for the whole history.
    - A weigh-in imported from somewhere else is never changed or removed: Garmin does not know it.
    - Nothing is removed when Garmin gives no weigh-in at all, or one that is not understood: then its
      answer may not be whole.
    - Nights, heart rates and calories burned are followed the same way, with two differences: only a new night is
      announced, and nothing older than 30 days is removed, as Garmin may drop what is old.
    - One kind that Garmin has trouble with leaves the others alone; the problem names it.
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

  Scenario: An imported weigh-in stays when the whole history is followed
    Given a weigh-in of 84.5 kg on "2023-05-10" was imported
    And Garmin has a weigh-in of 82.4 kg on "2024-03-02"
    And the hub has followed Garmin before
    When the owner asks for the whole history
    And the hub follows Garmin
    And the owner lists 20 weigh-ins
    Then the list has "82.4, 84.5" of 2, and no more follow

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

  Scenario: The first time brings in every night and heart rate, silently
    Given Garmin has a night of 7.5 hours on "2025-10-02"
    And Garmin has a night of 6.0 hours on "2026-12-16"
    And Garmin has a resting heart rate of 52 and a variability of 61 ms on "2025-10-02"
    When the hub follows Garmin
    Then the hub has the nights:
      | day        | asleep |
      | 2025-10-02 | 7.5    |
      | 2026-12-16 | 6.0    |
    And the hub has the heart rates:
      | day        | resting | variability |
      | 2025-10-02 | 52      | 61          |
    And nothing is announced

  Scenario: A new night is announced
    Given the hub has followed Garmin before
    And Garmin has a night of 7.5 hours on "2026-12-16"
    When the hub follows Garmin
    Then the night of "2026-12-16" is announced

  Scenario: A night and a heart rate that Garmin works out again are changed
    Given Garmin has a night of 6.0 hours on "2026-12-16"
    And Garmin has a resting heart rate of 58 and a variability of 61 ms on "2026-12-16"
    And the hub has followed Garmin before
    And the night of "2026-12-16" is corrected in Garmin to 7.0 hours
    And Garmin has a resting heart rate of 53 and a variability of 64 ms on "2026-12-16"
    When the hub follows Garmin
    Then the hub has the nights:
      | day        | asleep |
      | 2026-12-16 | 7.0    |
    And the hub has the heart rates:
      | day        | resting | variability |
      | 2026-12-16 | 53      | 64          |
    And nothing is announced

  Scenario: A night deleted in Garmin is removed, one Garmin no longer keeps stays
    Given Garmin has a night of 7.5 hours on "2026-01-10"
    And Garmin has a night of 7.0 hours on "2026-12-14"
    And Garmin has a night of 2.0 hours on "2026-12-15"
    And the hub has followed Garmin before
    And the night of "2026-01-10" is gone from Garmin
    And the night of "2026-12-15" is gone from Garmin
    When the owner asks for the whole history
    And the hub follows Garmin
    Then the hub has the nights:
      | day        | asleep |
      | 2026-01-10 | 7.5    |
      | 2026-12-14 | 7.0    |

  Scenario: Trouble with one kind leaves the others alone
    Given Garmin has trouble with sleep
    And Garmin has a night of 7.5 hours on "2025-10-02"
    And Garmin has a weigh-in of 80.1 kg on "2026-12-15"
    And Garmin has a resting heart rate of 52 and a variability of 61 ms on "2026-12-15"
    When the hub follows Garmin
    Then the hub has the weigh-ins:
      | day        | weight |
      | 2026-12-15 | 80.1   |
    And the hub has the heart rates:
      | day        | resting | variability |
      | 2026-12-15 | 52      | 61          |
    And the problem names "sleep"
    And the owner was told 0 times
    When Garmin works again
    And the hub follows Garmin
    Then the hub has the nights:
      | day        | asleep |
      | 2025-10-02 | 7.5    |
    And nothing is announced
    And there is no problem
