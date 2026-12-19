# Conductor material

## Purpose

A global selector sets the conductor metal. AWG is a geometric size, so the
cross-section never changes — ampacity, resistance, maximum run and maximum load
all do.

## Requirements

### Requirement: Everything derives from conductivity

Material behaviour SHALL derive from one number, conductivity on the IACS scale
where annealed copper is 100 %:

```
rho    = 0.0175 * 100/iacs         # copper stays exactly where it was
I/I_Cu = sqrt(iacs/100)            # same geometry, same rise, so I²R is fixed
```

The square-root law is not a rule of thumb. Against NEC 310.16 the
aluminium-to-copper ratio averages 0.774 from 6 AWG to 4/0, where sqrt(0.612)
predicts 0.782 — agreement to about 1 %.

#### Scenario: Cross-section is unaffected
- **WHEN** the material is switched on a given AWG row
- **THEN** the cross-section is unchanged while ampacity, resistance, maximum
  run and maximum load are recomputed

### Requirement: Material table

The selector SHALL offer these materials with these factors, plus a custom
% IACS entry, which is the honest way to take a figure straight off a datasheet.

| | % IACS | ampacity |
|---|---|---|
| Silver | 105 | ×1.025 |
| Copper, annealed | 100 | ×1.000 |
| Copper, silver-plated | 100 | ×1.000 |
| Copper, tinned | 96 | ×0.980 |
| Copper, nickel-plated | 95 | ×0.975 |
| Copper-clad aluminium | 61.5 | ×0.784 |
| Aluminium 1350 | 61.2 | ×0.782 |
| Aluminium alloy 8000 | 61 | ×0.781 |
| Copper-clad steel | 30 | ×0.548 |

The plated coppers are approximate — the penalty depends on coating thickness
relative to strand diameter, and 96 % for tin assumes about a micron on a
0.08 mm strand.

### Requirement: Copper reference resistivity

Copper SHALL be defined as ρ = 0.0175 Ω·mm²/m, which is what the page always
used: about 1.5 % above the 0.017241 solid-wire IACS reference, the usual
allowance for the helical lay of a stranded conductor.

#### Scenario: Selecting copper
- **WHEN** annealed copper is selected
- **THEN** every previously published number on the page is unchanged

### Requirement: Tinned copper is the default

The selector SHALL start on tinned copper, because that is what fine-stranded
silicone lead wire actually is, and the server-rendered table SHALL be computed
for it.

#### Scenario: Default view of 0 AWG
- **WHEN** the page is opened without a material chosen
- **THEN** 0 AWG opens at 109.7 A rather than 112 A, carrying the 96 % penalty

### Requirement: No resistivity temperature correction

All figures SHALL be quoted at 20 °C with no temperature correction of
resistivity, and the materials section SHALL say so explicitly.

Correcting it would need a conductor temperature rather than the ambient the
calculator asks for.
