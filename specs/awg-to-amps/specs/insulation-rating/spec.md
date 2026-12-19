# Insulation rating

## Purpose

A global selector sets the conductor temperature rating, which is the only thing
insulation contributes to ampacity here.

## Requirements

### Requirement: Rating drives the high-temperature columns only

The selector SHALL drive the high-temperature column pair; the conservative
60 °C pair SHALL stay fixed.

NEC 110.14(C) caps a circuit at the termination's rating — usually 60 or 75 °C —
so a 200 °C column is margin against a hot environment, not permission to push
more current through the same lug. The page makes this point in prose.

#### Scenario: Switching to a 260 °C insulation
- **WHEN** PTFE / PFA is selected
- **THEN** the high-temperature columns rise and the 60 °C columns are unchanged

### Requirement: One derating formula

Ampacity SHALL follow

```
I/I_200 = sqrt((T-30)/(1+alpha*(T-20))) / sqrt(170/(1+alpha*180))
```

Heat leaves as ΔT, heat arrives as I²R, and R climbs with T — which is why a
hotter rating buys less than it looks. Against NEC 310.16 this predicts the
90/60 °C ratio as 1.347 where the published columns give 1.333–1.360 for 10 AWG
and larger. Silicone 200 °C is the reference at exactly 1.000.

This one formula replaced two hardcoded ambient-correction lookup tables, which
turned out to be exactly `sqrt((T-Ta)/(T-30))` — the published 60 °C factors of
0.82 and 0.58 come out as 0.816 and 0.577.

#### Scenario: Ambient correction at any rating
- **WHEN** an ambient temperature is entered for a rating with no published
  correction table
- **THEN** the same formula covers it, instead of falling back to a lookup

### Requirement: Insulation table

The selector SHALL offer these ratings, plus a custom °C entry.

| | °C | ampacity |
|---|---|---|
| PVC | 70 | ×0.579 |
| PVC/nylon THHN, XLPE/EPR | 90 | ×0.687 |
| PVC, heat-resistant | 105 | ×0.751 |
| ETFE, silicone | 150 | ×0.893 |
| Silicone | 180 | ×0.962 |
| Silicone, FEP | 200 | ×1.000 |
| PTFE / PFA | 260 | ×1.090 |

### Requirement: Stated non-goals

The page text SHALL call out what is not modelled: wall thickness, which makes
two 90 °C cables of different construction carry different current, and voltage
rating, which is an unrelated property.
