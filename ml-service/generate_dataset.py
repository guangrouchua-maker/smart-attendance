"""Generates a synthetic semester of attendance check-ins for training and evaluating the anomaly detection model."""
import argparse
import os

import numpy as np
import pandas as pd

from features import FEATURES, RULE_LATE_MIN_PREVIOUS, RULE_LATE_WINDOW_MIN, RULE_MIN_PREVIOUS_FLAGS

FRAUD_TYPES = ["proxy_shared_device", "proxy_second_device", "relayed_qr", "gps_spoofing", "late_only"]

def simulate(seed: int) -> pd.DataFrame:
    rng = np.random.default_rng(seed)

    # ---- Students (traits stay the same in every class they take) ----
    n_students = 420
    students = []
    for sid in range(n_students):
        fraudster = rng.random() < 0.15
        students.append({
            "id": sid,
            "rate": rng.uniform(0.65, 0.98),
            "habit": rng.uniform(1, 18),          # usual minutes after start
            "habit_sd": rng.uniform(1.5, 5),
            "late_habit": rng.random() < 0.06,    # honest student who often arrives near the end
            "acc_mean": rng.uniform(8, 30),       # typical GPS accuracy of their phone indoors
            "device": 0,                          # current browser/device identifier (per student)
            "fraud_prob": rng.uniform(0.5, 0.9) if fraudster else 0.0,
            "fraud_type": rng.choice(FRAUD_TYPES, p=[0.25, 0.25, 0.2, 0.15, 0.15]) if fraudster else None,
            "second_phone": None,                 # proxy_second_device reuses the same second phone
            # history
            "minutes": [], "tokens": [], "late_count": 0, "flags": 0,
        })

    # ---- Class groups and sessions ----
    groups = []
    for g in range(14):
        lecture = g < 5
        size = int(rng.integers(70, 121)) if lecture else int(rng.integers(20, 31))
        groups.append({
            "id": g,
            "members": rng.choice(n_students, size=size, replace=False),
            "duration": int(rng.choice([120, 90, 60], p=[0.5, 0.3, 0.2])),
            "radius": int(rng.choice([50, 100, 150], p=[0.2, 0.6, 0.2])),
            "qr": int(rng.choice([15, 30, 60], p=[0.2, 0.6, 0.2])),
        })

    sessions = [(week * 2 + slot, g) for week in range(14) for slot in range(2) for g in range(len(groups))]
    rows = []

    for order, (t, gidx) in enumerate(sessions):
        g = groups[gidx]
        dur, radius, qr = g["duration"], g["radius"], g["qr"]
        session_rows = []

        def accuracy_normal(st):
            if rng.random() < 0.05:                      # honest poor indoor GPS
                return float(rng.uniform(40, 120))
            return float(np.clip(rng.lognormal(np.log(st["acc_mean"]), 0.35), 3, 150))

        def distance_normal(acc):
            return float(abs(rng.normal(0, 15)) + abs(rng.normal(0, acc * 0.4)))

        def passes_location(dist, acc):
            return dist - min(acc, 50) <= radius

        present, absent = [], []
        for sid in g["members"]:
            (present if rng.random() < students[sid]["rate"] else absent).append(sid)

        # Genuine check-ins
        for sid in present:
            st = students[sid]
            if st["late_habit"] and rng.random() < 0.25:
                minute = rng.uniform(dur - 10, dur - 0.5)
            elif rng.random() < 0.02:
                minute = rng.uniform(15, dur - 0.5)
            else:
                minute = float(np.clip(rng.normal(st["habit"], st["habit_sd"]), 0, dur - 0.5))

            # honest identifier changes: new phone / cleared browser (permanent), other browser (once)
            token = (sid, st["device"])
            if rng.random() < 0.01:
                st["device"] += 1
                token = (sid, st["device"])
            elif rng.random() < 0.005:
                token = (sid, "other-browser", t)

            for _ in range(20):
                acc = accuracy_normal(st)
                dist = distance_normal(acc)
                if passes_location(dist, acc):
                    break
            session_rows.append(dict(student=sid, minute=minute, token=token, qr_age=rng.uniform(0, 0.98),
                                     lag=float(np.clip(rng.lognormal(np.log(6), 0.5), 1, 115)),
                                     dist=dist, acc=acc, label=0, fraud_type="none"))

        # Honest device sharing (flat battery, borrowed a friend's phone) — rare
        if len(session_rows) > 2 and rng.random() < 0.15:
            a, b = rng.choice(len(session_rows), size=2, replace=False)
            session_rows[b]["token"] = session_rows[a]["token"]
            session_rows[b]["minute"] = session_rows[a]["minute"] + rng.uniform(0.3, 2)

        # Fraudulent check-ins (only students who are actually absent)
        genuine = list(session_rows)
        for sid in absent:
            st = students[sid]
            if st["fraud_prob"] == 0 or rng.random() > st["fraud_prob"]:
                continue
            ftype = st["fraud_type"]
            row = dict(student=sid, label=1, fraud_type=ftype, qr_age=rng.uniform(0, 0.98),
                       lag=float(np.clip(rng.lognormal(np.log(6), 0.5), 1, 115)))

            if ftype in ("proxy_shared_device", "proxy_second_device"):
                if not genuine:
                    continue
                buddy = genuine[rng.integers(len(genuine))]
                row["minute"] = buddy["minute"] + rng.uniform(0.3, 1.5)
                row["dist"], row["acc"] = buddy["dist"] + rng.uniform(-3, 3), buddy["acc"]
                row["dist"] = abs(row["dist"])
                if ftype == "proxy_shared_device":
                    row["token"] = buddy["token"]
                    row["lag"] = float(np.clip(rng.lognormal(np.log(7), 0.5), 1, 115))
                else:
                    if st["second_phone"] is None:
                        st["second_phone"] = (sid, "second-phone")
                    row["token"] = st["second_phone"]
            elif ftype == "relayed_qr":
                # live QR photo sent to a student outside the room (carpark, next block)
                row["minute"] = rng.uniform(0, dur - 0.5)
                row["qr_age"] = float(np.clip(rng.beta(5, 1.5), 0, 0.98))
                row["lag"] = float(np.clip(rng.lognormal(np.log(12), 0.5), 1, 115))
                row["acc"] = float(rng.uniform(30, 90))
                row["dist"] = float(radius + min(row["acc"], 50) * rng.uniform(-0.6, 0.95))
                row["token"] = (sid, st["device"])
            elif ftype == "gps_spoofing":
                row["minute"] = rng.uniform(0, dur - 0.5)
                row["qr_age"] = float(rng.uniform(0.2, 0.98))
                row["lag"] = float(rng.uniform(25, 110))
                row["acc"] = float(rng.uniform(1, 5))
                row["dist"] = float(rng.uniform(0, 3))
                row["token"] = (sid, st["device"])
            else:  # late_only: skips class, turns up in the last minutes only to check in
                row["minute"] = rng.uniform(dur - 10, dur - 0.5)
                for _ in range(20):
                    row["acc"] = accuracy_normal(st)
                    row["dist"] = distance_normal(row["acc"])
                    if passes_location(row["dist"], row["acc"]):
                        break
                row["token"] = (sid, st["device"])

            if not passes_location(row["dist"], row["acc"]):
                continue  # would be rejected by the hard checks, never reaches analysis
            session_rows.append(row)

        # ---- Features, in check-in order (ML sees only what happened before) ----
        session_rows.sort(key=lambda r: r["minute"])
        seen_tokens = {}
        for r in session_rows:
            st = students[r["student"]]
            minute = r["minute"]
            hist = st["minutes"]
            habit_dev = abs(minute - float(np.median(hist))) if len(hist) >= 3 else 0.0
            new_device = int(len(st["tokens"]) >= 3 and r["token"] not in st["tokens"])
            shared_before = len(seen_tokens.get(r["token"], set()) - {r["student"]})
            seen_tokens.setdefault(r["token"], set()).add(r["student"])
            minutes_before_end = dur - minute
            r.update(
                session=order, week=t // 2, group=gidx, duration=dur, radius=radius, qr_refresh=qr,
                qr_age_ratio=round(r["qr_age"], 4),
                submit_lag_s=round(r["lag"], 2),
                start_offset_ratio=round(minute / dur, 4),
                habit_deviation_min=round(habit_dev, 2),
                distance_ratio=round(r["dist"] / radius, 4),
                gps_accuracy_m=round(min(r["acc"], 150), 1),
                shared_accounts=shared_before,
                new_device=new_device,
                prev_flags=st["flags"],
                late=int(minutes_before_end <= RULE_LATE_WINDOW_MIN),
                prev_late=st["late_count"],
            )

        # Rules (as in BehaviourAnalysisService), evaluated after the whole session
        token_users = {}
        for r in session_rows:
            token_users.setdefault(r["token"], set()).add(r["student"])
        for r in session_rows:
            st = students[r["student"]]
            r["rule_device_reuse"] = int(len(token_users[r["token"]]) > 1)
            r["rule_repeat_flagged"] = int(r["prev_flags"] >= RULE_MIN_PREVIOUS_FLAGS)
            r["rule_late_pattern"] = int(r["late"] == 1 and r["prev_late"] >= RULE_LATE_MIN_PREVIOUS)
            r["rule_flag"] = int(r["rule_device_reuse"] or r["rule_repeat_flagged"] or r["rule_late_pattern"])
            # update history
            st["minutes"].append(r["minute"])
            st["tokens"].append(r["token"])
            st["late_count"] += r["late"]
            # lecturer confirms rule-flagged fraud (honest flags are marked normal and not counted)
            if r["rule_flag"] and r["label"] == 1:
                st["flags"] += 1
            rows.append(r)

    df = pd.DataFrame(rows)
    keep = ["session", "week", "group", "student", "duration", "radius", "qr_refresh"] + FEATURES + \
           ["prev_flags", "late", "prev_late", "rule_device_reuse", "rule_repeat_flagged", "rule_late_pattern", "rule_flag",
            "label", "fraud_type"]
    return df[keep]

if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--seed", type=int, default=2026)
    args = ap.parse_args()
    df = simulate(args.seed)
    os.makedirs("data", exist_ok=True)
    df.to_csv("data/dataset.csv", index=False)
    print(f"Saved data/dataset.csv: {len(df)} check-ins, {int(df.label.sum())} fraudulent "
          f"({df.label.mean():.1%}), {df.session.nunique()} sessions")
    print(df[df.label == 1].fraud_type.value_counts().to_string())
