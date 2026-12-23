# ML anomaly detection service

An **additional** behavioural indicator for the Smart Attendance System. It runs next to
the rule-based Behaviour Analysis Module and does not replace it. An Isolation Forest model
(scikit-learn) gives every recorded QR check-in an anomaly score. A score at or above the
alert threshold flags the check-in for lecturer review, labelled *"Unusual check-in pattern
(ML anomaly detection)"*. The lecturer always makes the final decision, and students are
never told.

```
Student check-in ─► Verification (hard checks) ─► recorded ─► Rules ─► ML service ─► lecturer review
                                                                         │
                                         Laravel ── POST /score (8 numbers) ──► Flask + Isolation Forest
                                                 ◄── score, anomaly?, top features ──
```

* The service receives only eight numbers per check-in — no names, IDs or coordinates.
* If the service is stopped, check-ins still work. They are left unscored and
  `php artisan ml:score-pending` scores them later.

## Features (`features.py`, mirrored in `app/Services/MlAnomalyService.php`)

| Feature | Meaning |
|---|---|
| qr_age_ratio | how far through its refresh period the QR code was when scanned |
| submit_lag_s | seconds from scanning to submitting (location step) |
| start_offset_ratio | when in the class the check-in happened (0 = start, 1 = end) |
| habit_deviation_min | minutes away from the student's usual check-in time |
| distance_ratio | distance from venue ÷ allowed radius |
| gps_accuracy_m | accuracy reported by the phone |
| shared_accounts | other accounts that already used this browser/device identifier in the session |
| new_device | first check-in from this identifier for a student with ≥ 3 earlier check-ins |

**Previous flags are deliberately not a model input.** A student's history must never
make a check-in look suspicious on its own. In the system, history is context only: if
another indicator (shared identifier, late pattern or ML) flags a check-in and the student
has ≥ 2 earlier flags not marked normal, *"Repeated suspicious attendance pattern"* is added
to that same review item and makes it high severity. All indicators for a check-in stay on
one record, so the lecturer sees one item with several pieces of evidence, not separate incidents.

## Setup (Windows, once)

Install Python 3.10+ from python.org and tick **"Add python.exe to PATH"**. Then:

```
cd C:\laragon\www\smart-attendance\ml-service
setup.bat        (creates .venv, installs packages, generates data, trains, evaluates)
start.bat        (starts the service on http://127.0.0.1:5001 — keep this window open)
```

In the Laravel terminal:

```
php artisan migrate
php artisan ml:status          (checks the service is reachable)
php artisan ml:score-pending   (scores check-ins made while the service was off)
php artisan ml:export          (exports real check-in features to data/real_checkins.csv)
```

To switch ML off, set `ML_ENABLED=false` in `.env`. A different address can be set with `ML_SERVICE_URL`.

## Training and evaluation

| Script | What it does |
|---|---|
| `generate_dataset.py` | simulates a 14-week semester (420 students, 14 classes, ~15,600 check-ins, 2.3% fraudulent) |
| `train.py` | fits the Isolation Forest on the first 70% of the semester; labels are **not** used (unsupervised) |
| `evaluate.py` | compares rules, ML and rules + ML on the last 30%; writes `results/` |

Threshold: `--contamination 0.03` treats the most unusual 3% of training check-ins as
alerts. `results/sensitivity.csv` shows the trade-off for 1–10%.

### Fairness of the evaluation

* Every approach and both designs are scored on the **same** test check-ins and labels.
* The model is trained without labels, on the first 70% of the semester only.
* Each feature uses only information available at the moment of the check-in (earlier
  history, earlier check-ins in the same session). No lecturer decision about the current
  check-in is used.
* Alert threshold: the 3% most unusual training check-ins (`--contamination 0.03`).
  `results/sensitivity.csv` shows 1–10%. Precision, recall, F1 and false-alarm counts all
  come from one `metrics()` function.

### Design refinement (`results/design_comparison.csv`)

The first design let repeated history flag a check-in on its own, and gave the ML model
previous flags as an input. The evaluation showed this mostly flagged honest check-ins of
students with earlier confirmed fraud: 207 of the history rule's 229 flags were genuine
check-ins, and ML raised 26 alerts on history alone. In the revised design, history is
context only and ML no longer uses previous flags.

| Design | Flagged | Fraud caught (of 104) | False alarms | Precision | Recall | F1 |
|---|---|---|---|---|---|---|
| Original – rules only | 327 | 26 | 301 | 8.0% | 25.0% | 12.1% |
| Revised – rules only | 123 | 25 | 98 | 20.3% | 24.0% | 22.0% |
| Original – rules + ML | 372 | 53 | 319 | 14.2% | 51.0% | 22.3% |
| **Revised – rules + ML (as built)** | **180** | **55** | **125** | **30.6%** | **52.9%** | **38.7%** |

With ML on, false alarms fell by 61% (319 → 125) while slightly more fraud was caught.
Rules-only mode misses 1 more case (26 → 25). ML alerts based on history alone fell from 26 to 0.

In the revised design, flags with history context or a shared identifier are high severity.
36% of high-severity flags were real fraud, against 28% of the others (`results/severity.csv`).

### Results of the revised design (test period: 4,659 check-ins, 104 fraudulent)

| Approach | Flagged | Precision | Recall | F1 | False-positive rate |
|---|---|---|---|---|---|
| Rules only | 123 | 20.3% | 24.0% | 22.0% | 2.2% |
| ML only | 128 | 34.4% | 42.3% | 37.9% | 1.8% |
| Rules + ML (as built) | 180 | 30.6% | 52.9% | 38.7% | 2.7% |

ML ROC AUC 0.852. ML caught 30 fraudulent check-ins that no rule caught; the rules caught
11 that ML missed. The two approaches complement each other.

| Fraud type (test count) | Rules | ML | Rules + ML |
|---|---|---|---|
| Proxy on the same phone (10) | 100% | 80% | 100% |
| Proxy on a second phone (35) | 0% | 0% | 0% |
| Live QR relayed off-site (21) | 5% | 81% | 81% |
| GPS spoofing (23) | 0% | 57% | 57% |
| Late-only check-in (15) | 93% | 40% | 100% |

Findings:

* ML adds detection of location/timing frauds the rules cannot see: relayed QR codes and spoofed GPS.
* The rules remain essential for shared-identifier proxies and late-only check-ins, and are easy to explain.
* Proxy attendance from a second phone is not detected by either approach, because the
  check-in looks normal. This is a limitation of browser-based identification.

Figures: `results/fig_design_comparison.png`, `fig_metrics.png`, `fig_recall_by_type.png`,
`fig_score_distribution.png`, `fig_feature_importance.png`.

## Limitations

* The evaluation uses **simulated** data. The fraud behaviours were designed from known
  fraud types, so the results show what the approach can detect, not measured
  real-world rates. Real check-ins can be added with `ml:export` and `train.py --extra`.
* Isolation Forest flags *unusual* behaviour, not fraud. Honest unusual cases (e.g. a
  new phone, poor indoor GPS, arriving late once) can be flagged, which is why every
  flag goes to the lecturer.
* In the simulation, earlier flags count only rule-confirmed fraud. In the system, history
  counts any earlier flag not marked normal.
* An Isolation Forest score measures how unusual a check-in is, not the probability of
  fraud. The threshold is a documented choice (3%), not a learned decision rule.
