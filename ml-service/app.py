"""ML anomaly detection service for the Smart Attendance System."""
import os

import pandas as pd
from flask import Flask, jsonify, request

from model import MODEL_PATH, anomaly_scores, explain, load

app = Flask(__name__)
BUNDLE = None

def bundle():
    global BUNDLE
    if BUNDLE is None:
        if not os.path.exists(MODEL_PATH):
            raise FileNotFoundError("Model not trained yet. Run: python generate_dataset.py && python train.py")
        BUNDLE = load()
    return BUNDLE

@app.get("/health")
def health():
    try:
        b = bundle()
    except FileNotFoundError as e:
        return jsonify({"status": "no_model", "error": str(e)}), 503
    return jsonify({"status": "ok", "model_version": b["version"], "threshold": b["threshold"],
                    "trained_rows": b["trained_rows"], "features": b["features"]})

@app.post("/score")
def score():
    payload = request.get_json(silent=True) or {}
    feats = payload.get("features") or {}
    expected = bundle()["features"]
    missing = [f for f in expected if f not in feats]
    if missing:
        return jsonify({"error": "missing features", "missing": missing}), 422
    try:
        row = {f: float(feats[f]) for f in expected}
    except (TypeError, ValueError):
        return jsonify({"error": "features must be numbers"}), 422

    b = bundle()
    s = float(anomaly_scores(b, pd.DataFrame([row]))[0])
    anomaly = s >= b["threshold"]
    return jsonify({
        "score": round(s, 4),
        "threshold": b["threshold"],
        "anomaly": bool(anomaly),
        "top_features": explain(b, row) if anomaly else [],
        "model_version": b["version"],
    })

if __name__ == "__main__":
    port = int(os.environ.get("ML_PORT", 5001))
    try:
        b = bundle()
        print(f"Model loaded: {b['version']} (alert threshold {b['threshold']})")
    except FileNotFoundError as e:
        print(f"WARNING: {e}")
    print(f"ML anomaly service on http://127.0.0.1:{port}  (Ctrl+C to stop)")
    app.run(host="127.0.0.1", port=port, threaded=True)
