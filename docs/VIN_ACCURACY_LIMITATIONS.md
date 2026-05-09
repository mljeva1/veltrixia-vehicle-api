# VIN Decode Accuracy — Known Limitations

This document describes the current accuracy characteristics of the Veltrixia
offline VIN decode engine (`CatalogVinService`). It is intended for developers
integrating VIN decode into applications where accuracy matters — such as
insurance pre-fill, parts matching, or fleet management.

---

## How the decode engine works

VIN decoding is performed entirely offline against the `main_new_v2.sqlite`
vehicle catalog. No external API (NHTSA, DVSA, manufacturer databases) is
called at runtime.

The pipeline:
1. **Parse** — extract WMI (positions 1–3), VDS (positions 4–9), model year code
   (position 10), plant code (position 11), and serial (positions 12–17).
2. **Checksum validation** — the North American check-digit algorithm is applied.
   EU VINs frequently have a non-standard check digit and will show
   `checksum_valid: false`; this does not prevent decode.
3. **WMI lookup** — the 3-character WMI is matched against 130+ manufacturer
   mappings in the engine. Identifies make (e.g. `WVW` → Volkswagen).
4. **Pattern rule matching** — 130 `vin_pattern_rule` rows are matched by WMI and
   region. Rules are heuristic, built from observed production data, not sourced
   from OEM type-approval databases. All current rules have `rule_source = HEURISTIC`.
5. **Candidate scoring** — up to 150 catalog rows (`catalog_vehicle`, 55,884 active
   entries) are scored against VDS tokens, model year, VDS generation map hints,
   drivetrain/fuel hints, and market region. Candidates are ranked by confidence score.
6. **Status assignment** — based on the top candidate's score and separation from
   runner-up (see thresholds below).

---

## Status values and what they mean

Every VIN decode response includes `data.meta.status` and a numeric
`data.best_match.confidence` score (0.0–1.0 floating point).

| Status | Meaning | Typical score | Make accuracy | Model accuracy |
|---|---|---|---|---|
| `high_confidence` | Top candidate scored ≥ 0.65, or ≥ 0.60 with gap ≥ 0.08 from runner-up | 0.65–0.85 | Very high | High for well-represented families |
| `candidates` | Multiple matches exist with similar scores; ranked list returned | 0.34–0.65 | High (make always in `decoded.make`) | Variable — top candidate may differ from actual trim |
| `unresolved` | WMI unknown, or no catalog rows scored above minimum threshold | n/a | Low / none | None |

### `exact` status
The `exact` status **is currently unreachable**. It requires `confidence ≥ 0.85`
and a `vehicle_id`-pinned rule. All 130 pattern rules in the current database have
`vehicle_id = NULL` (HEURISTIC rules). Do not rely on or advertise `exact` status
in integrations. It may become reachable in a future catalog update.

---

## Make accuracy

Make resolution is strong across all status levels. The engine uses a static
WMI-to-make mapping covering 130+ manufacturer codes. The following makes were
validated and pass 100% in live testing:

Volkswagen, Audi, BMW, Mercedes-Benz, Ford (EU + NA), Renault, Hyundai, Kia,
Toyota, Honda, Tesla, Lamborghini, Seat, Volvo, Skoda.

Make is always present in `data.decoded.make` even when `status = unresolved`,
as long as the WMI is known.

---

## Model accuracy — known weak families

The following manufacturer families return correct make but frequently incorrect
model in the `best_match` / top candidate. They are reliably identified at make
level, but should not be used for model-level matching without user confirmation.

### BMW
- **Root cause**: BMW VDS positions (chars 4–9) encode engine/trim codes that
  overlap heavily across generations and model lines. The scoring algorithm
  correctly identifies the WMI as BMW but cannot discriminate between 3 Series,
  5 Series, and newer models (iX1, i4) from VDS alone.
- **Observed behaviour**: BMW VINs return `status: candidates` with score ≈ 0.34.
  The top candidate is often a 2026+ model when year-based filtering is
  insufficient.
- **Workaround**: Use the `decoded.year` field to filter candidates by production
  year. Present the top 3 candidates to the user for confirmation.

### Mercedes-Benz Sprinter (WDB / WDF)
- **Root cause**: Sprinter VINs (WDB/WDF WMI) score at ≈ 0.59 against A-Class
  as the top candidate because A-Class is the highest-frequency Mercedes model
  in the catalog for those WMI codes.
- **Observed behaviour**: `status: candidates`, model shows A-Class instead of
  Sprinter.
- **Workaround**: If your use-case focuses on commercial vehicles, filter
  candidates by `body_type = VAN` before presenting to the user.

### Renault (VF1)
- **Root cause**: The VF1 WMI covers a large portion of the Renault range. VDS
  positions encode body/trim without a consistent generation code across all
  model lines.
- **Observed behaviour**: Megane VINs frequently show Clio as the top candidate.
  Score ≈ 0.59.
- **Workaround**: Present candidates list; filter by `year_from` matching
  position-10 year decode.

### Skoda (TMB)
- **Root cause**: Skoda and VW share platform codes (MQB) and the TMB WMI has
  fewer pattern rules than the VW WVW WMI. Octavia has the highest row count
  in the catalog for TMB, leading to Fabia and Rapid VINs scoring against it.
- **Observed behaviour**: Non-Octavia VINs show Octavia as top candidate.
- **Workaround**: Same as Renault — use candidates list and year filter.

---

## European masked VINs

EU regulations (GDPR + Regulation 2018/858) permit masking positions 12–17
of a VIN in service records and type-approval documents. Masked VINs use `Z`
or `*` as filler in those positions.

- The engine decodes WMI and VDS normally from positions 1–11.
- `checksum_valid` will be `false` for masked VINs (expected and benign).
- Masked VINs from well-indexed families (VW, Audi) still return
  `high_confidence` based on VDS platform codes.
- Serial and plant code fields in `decoded` are not meaningful for masked VINs.

---

## Scoring thresholds (current values)

| Threshold | Value | Consequence |
|---|---|---|
| `exact` requires | score ≥ 0.85 AND `rule.vehicle_id` not null | Currently unreachable |
| `high_confidence` primary | score ≥ 0.65 | Strong match |
| `high_confidence` secondary | score ≥ 0.60 AND gap ≥ 0.08 | Separated leader |
| `candidates` maximum score | < 0.65 (or gap too small) | Ranked list |
| Fallback path (no rules) | Always `candidates` | Score capped at 0.60 |

---

## Candidate pool size

The engine pulls up to 150 candidates per decode (`MAX_CANDS = 150`) before
scoring. Returned to callers: up to 5 (private API) or 3 (public demo).
The 30-day decode cache (`vin_decode_cache`) serves repeated VINs without
re-scoring.

---

## Improvement path

1. **Add `vehicle_id`-pinned rules** for the most common VDS patterns in BMW,
   Sprinter, Renault, and Skoda. Each pinned rule can be promoted from
   HEURISTIC to EXACT, unlocking the `exact` status for those VINs.
2. **Expand VDS_GENERATION_MAP** in `CatalogVinService` with BMW chassis codes
   (E46, E90, F30, G20) to improve year-based discrimination.
3. **Raise pattern rule count** beyond 130. Each additional HEURISTIC rule narrows
   the candidate pool for common WMIs.
4. **Regional rule sets** — EU-specific VDS patterns differ from NA for the same
   model. Adding region-scoped rules for EU VINs improves accuracy for the
   primary user base.

---

## What VIN decode should NOT be used for

- **Regulatory compliance or type approval** — use official national vehicle
  registers or manufacturer lookup services.
- **Safety-critical recall identification** — NHTSA VPIC or manufacturer recall
  databases are the authoritative source.
- **Insurance underwriting without human verification** — always verify the
  `high_confidence` result against the physical vehicle or V5C/registration
  document for high-stakes decisions.
- **Exact trim / variant identification** — the catalog has trim-level rows but
  VIN alone is rarely sufficient to resolve trim without an OEM decoder.

---

*Last updated: April 2026. Reflects `CatalogVinService` as deployed post Phase-3
reliability pass (MAX_CANDS=150, score-separation `high_confidence` logic,
4X4/AWD normalisation).*
