"""Trains the Isolation Forest anomaly detector."""
import argparse
import json
import os
from datetime import datetime

import joblib
import numpy as np
import pandas as pd
from sklearn.ensemble import IsolationForest

from features import FEATURES

TRAIN_FRACTION = 0.7

def split(df: pd.DataFrame):
    cut = df["session"].quantile(TRAIN_FRACTION)
    return df[df["session"] <= cut], df[df["session"] > cut]

def fit(train: pd.DataFrame, contamination: float, seed: int = 42, features: list | None = None) -> dict:
    features = features or FEATURES
    model = IsolationForest(n_estimators=300, max_samples=256, contamination="auto", random_state=seed)
    model.fit(train[features])
    scores = -model.score_samples(train[features])
    threshold = float(np.quantile(scores, 1 - contamination))
    return {
        "model": model,
        "features": features,
        "threshold": round(threshold, 4),
        "contamination": contamination,
        "medians": train[features].median().to_dict(),
        "trained_rows": int(len(train)),
        "version": "iforest-" + datetime.now().strftime("%Y%m%d-%H%M"),
    }

if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--contamination", type=float, default=0.03,
                    help="share of training check-ins treated as unusual; sets the alert threshold")
    ap.add_argument("--extra", help="optional CSV of real check-ins exported by php artisan ml:export")
    args = ap.parse_args()

    df = pd.read_csv("data/dataset.csv")
    train, _ = split(df)
    if args.extra and os.path.exists(args.extra):
        extra = pd.read_csv(args.extra)
        train = pd.concat([train[FEATURES], extra[FEATURES]], ignore_index=True)
        print(f"Added {len(extra)} real check-ins")

    bundle = fit(train, args.contamination)
    os.makedirs("models", exist_ok=True)
    joblib.dump(bundle, "models/isolation_forest.joblib")
    meta = {k: v for k, v in bundle.items() if k != "model"}
    with open("models/model_info.json", "w") as fh:
        json.dump(meta, fh, indent=2)
    print(f"Saved models/isolation_forest.joblib ({bundle['version']}): trained on {bundle['trained_rows']} "
          f"check-ins, alert threshold {bundle['threshold']} (contamination {args.contamination})")
