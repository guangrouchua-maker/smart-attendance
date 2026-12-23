"""Loading, scoring and explaining with the trained Isolation Forest (used by app.py and evaluate.py)."""
import joblib
import numpy as np
import pandas as pd

MODEL_PATH = "models/isolation_forest.joblib"

def load(path: str = MODEL_PATH) -> dict:
    return joblib.load(path)

def anomaly_scores(bundle: dict, X: pd.DataFrame) -> np.ndarray:
    """Isolation Forest anomaly score s(x) in (0, 1): ~0.5 = ordinary, close to 1 = very unusual."""
    return -bundle["model"].score_samples(X[bundle["features"]])

def explain(bundle: dict, row: dict, top: int = 3) -> list[dict]:
    """Perturbation-based attribution: how much the anomaly score drops when one feature is replaced by its typical (median) value."""
    feats = bundle["features"]
    base = pd.DataFrame([row])[feats]
    s0 = anomaly_scores(bundle, base)[0]
    variants = pd.concat([base] * len(feats), ignore_index=True)
    for i, f in enumerate(feats):
        variants.loc[i, f] = bundle["medians"][f]
    drops = s0 - anomaly_scores(bundle, variants)
    order = np.argsort(-drops)
    return [
        {"feature": feats[i], "value": float(base.iloc[0][feats[i]]),
         "typical": float(bundle["medians"][feats[i]]), "contribution": round(float(drops[i]), 4)}
        for i in order[:top] if drops[i] > 0.005
    ]
