# Mode toggle — DC / AC 1-phase / AC 3-phase

## Purpose

The toggle above the table is deliberately honest about what it does and does
not change. Every data cell is recomputed when the mode changes, but not every
column moves by the same amount, and that is deliberate.

## Requirements

### Requirement: Conductor-count derate on three-phase

The in-cable ampacity columns SHALL be multiplied by **0.915** in three-phase
mode and left unchanged on DC and single-phase. The free-air columns SHALL NOT
move in any mode.

A three-phase circuit puts three current-carrying conductors in the cable where
DC and single-phase put two; three conductors dissipating I²R make half again as
much heat in the same bundle. IEC 60364-5-52 publishes this as separate
"2 loaded conductors" and "3 loaded conductors" columns, and across its copper
tables the ratio averages 0.915. The free-air columns describe one isolated
conductor — the same object in every mode.

#### Scenario: 0 AWG in-cable ampacity across modes
- **WHEN** the reader switches between DC/1-phase and 3-phase
- **THEN** 0 AWG reads 112 A on DC and single-phase and 102 A on three-phase,
  while its free-air figure is identical in all three modes

### Requirement: Frequency-dependent resistance

Resistance SHALL switch between the DC value and the AC value at the chosen
frequency, computed per IEC 60287-1-1 skin and proximity effect. Ampacity SHALL
be printed to one decimal place so the difference is visible where it exists.

DC and single-phase both have two loaded conductors, so no conductor-count
derate applies, and unarmoured low-voltage wire has neither sheath nor
dielectric losses. That leaves skin and proximity alone: 0.30 % at 50 Hz on
0 AWG, 0.05 % at 4 AWG, nothing measurable below. Integer display made the
toggle look inert between those two modes.

#### Scenario: DC to single-phase at 50 Hz
- **WHEN** 0 AWG is switched from DC to AC single-phase at 50 Hz
- **THEN** the ampacity reads 111.8 A rather than 112.0 A

#### Scenario: Elevated frequency
- **WHEN** the frequency is raised to 400 Hz on 0 AWG
- **THEN** the ampacity drops about 8 %, and resistance picks up 4.7 %

#### Scenario: Beyond the validated fit
- **WHEN** the frequency puts the conductor above xs = 2.8 (~1 kHz on the
  largest gauge)
- **THEN** the calculator flags its own output as indicative rather than
  silently extrapolating

### Requirement: Maximum-load column

The table SHALL carry a maximum-load column derived from the mode's own system
voltage, because that is the honest answer to "the current is different on AC".

Amperes are amperes — copper does not care where the heat came from — but what
those amperes are worth changes completely. Read backwards: for a given load the
current that must be carried differs by a factor of twenty-nine between these
systems, and the copper follows the current, not the watts.

#### Scenario: The same conductor across systems
- **WHEN** 0 AWG at 112 A is read on 24 V DC, 230 V single-phase and 400 V
  three-phase
- **THEN** the maximum load reads 2.7 kW, 26 kW and 78 kW respectively

### Requirement: Voltage-drop formula per mode

Maximum run SHALL be the longest one-way length holding the drop within 3 % at
the row's rated current, using the mode's own drop formula.

| | drop | I²R conductors |
|---|---|---|
| DC | `2·I·R·L` | 2 |
| AC 1-phase | `2·I·R·L·cos φ` | 2 |
| AC 3-phase | `√3·I·R·L·cos φ` | 3 |

The three-phase run comes out *longer* despite the √3, because the current it
has to hold is lower.

| 0 AWG | in-cable 60 °C | voltage | max run @3 % | max load |
|---|---|---|---|---|
| DC | 112 A | 24 V | 9.8 m | 2.7 kW |
| AC 1-phase | 112 A | 120 / 230 V | 49 / 94 m | 13 / 26 kW |
| AC 3-phase | 102 A | 208 / 400 V | 107 / 207 m | 37 / 71 kW |

#### Scenario: Three-phase run length
- **WHEN** 0 AWG at 400 V three-phase is compared with the same conductor at
  230 V single-phase
- **THEN** the maximum run is longer, 207 m against 94 m

### Requirement: Reactance is neglected

Reactance SHALL be neglected throughout, and the page SHALL state where that
assumption breaks.

At these cross-sections and run lengths it is below the uncertainty in the
resistance, but the assumption breaks on long three-phase runs in conduit.

### Requirement: Regional voltage defaults

The system voltage SHALL follow the mode unless the reader has typed their own,
which SHALL never be overwritten. Defaults are per language, set in
`build.php`.

| | DC | 1-phase | 3-phase | frequency |
|---|---|---|---|---|
| English | 24 V | 120 V | 208 V | 60 Hz |
| Ukrainian | 24 V | 230 V | 400 V | 50 Hz |

Both sets are the standards-current nominals rather than the colloquial older
ones — 120 V per ANSI C84.1 rather than "110", and 230/400 V per IEC 60038
rather than "220/380". Each pair is internally consistent: the three-phase
figure is √3 times the single-phase one. The prose in each language quotes
numbers worked out at its own defaults, and the tests carry a regional
expectation set for the same reason.

#### Scenario: Reader-entered voltage survives a mode change
- **WHEN** the reader types a voltage and then switches mode
- **THEN** their value is kept, not replaced by the mode default

#### Scenario: AC-only inputs
- **WHEN** the mode is DC
- **THEN** the frequency and power-factor inputs are not in play; they are
  exposed in the AC modes only
