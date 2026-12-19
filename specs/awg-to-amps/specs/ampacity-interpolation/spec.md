# Ampacity between the gauges

## Purpose

The table is a set of 17 rows; a reader's wire is an arbitrary cross-section.
The calculator used to answer with the nearest row's rating outright, which was
wrong in both directions — 5000 strands of 0.08 mm is 25.13 mm² and read 4 AWG's
60.7 A while carrying 19 % more copper, and 29.15 mm² read 2 AWG's 79.4 A on
13 % less, which is the unsafe direction.

## Requirements

### Requirement: Power law in area between tabulated gauges

Between two tabulated gauges the current SHALL follow a power law in area, with
the exponent taken from that pair of rows rather than assumed:

```
k     = ln(I_high / I_low) / ln(A_high / A_low)
I(A)  = I_low * (A / A_low)^k
```

Across this table k lands between 0.5 and 0.7 — heat arrives through a section
and leaves through a surface, so current does not scale with area.

#### Scenario: Exactly at a tabulated area
- **WHEN** the entered construction gives exactly a tabulated cross-section
- **THEN** the published figure comes back unchanged, so the table stays the
  reference and the calculator agrees with it

#### Scenario: Between two rows
- **WHEN** 25.13 mm² is entered
- **THEN** the answer is above 4 AWG's 60.7 A, in proportion to the extra copper

### Requirement: Extrapolation above the table

Above the largest row the value SHALL keep climbing on the last pair's exponent
rather than flat-lining at 0 AWG's 112 A, and the equivalent-AWG readout SHALL
say the wire is larger than 0 AWG.

It degrades the further out you go: at 107 mm² it predicts 195 A against NEC
310.16's 195 A at 60 °C; at 253 mm² it is about 20 % high.

#### Scenario: Far above the table
- **WHEN** 253 mm² is entered
- **THEN** a value is still returned, and the readout reports "larger than
  0 AWG" rather than a gauge

### Requirement: Presets report their actual construction

A row's table preset is a *representative* construction, so it lands a fraction
off the nominal area. The calculator SHALL report what those strands actually
give.

10 strands of 0.08 mm is 0.0503 mm² against 30 AWG's 0.051, so a preset can read
0.1 A away from its own row. That is the honest answer, not a rounding bug.
