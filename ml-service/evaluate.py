"""Compares rule-based detection, ML anomaly detection and both combined on the held-back test period."""
import json
import os

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
from sklearn.metrics import roc_auc_score

from features import FEATURES, LABELS
from model import anomaly_scores, explain, load
from train import fit, split

# Reference palette (validated categorical slots 1-3, light surface)
BLUE, ORANGE, AQUA = "#2a78d6", "#eb6834", "#1baf7a"
SURFACE, INK, MUTED, GRID = "#fcfcfb", "#0b0b0b", "#52514e", "#e4e3df"
TYPE_LABELS = {
    "proxy_shared_device": "Proxy, same phone",
    "proxy_second_device": "Proxy, second phone",
    "relayed_qr": "QR relayed off-site",
    "gps_spoofing": "GPS spoofing",
    "late_only": "Late-only check-in",
}

def metrics(y, pred) -> dict:
    tp = int(((pred == 1) & (y == 1)).sum()); fp = int(((pred == 1) & (y == 0)).sum())
    fn = int(((pred == 0) & (y == 1)).sum()); tn = int(((pred == 0) & (y == 0)).sum())
    p = tp / (tp + fp) if tp + fp else 0.0
    r = tp / (tp + fn) if tp + fn else 0.0
    f1 = 2 * p * r / (p + r) if p + r else 0.0
    return {"flagged": tp + fp, "TP": tp, "FP": fp, "FN": fn, "TN": tn,
            "precision": round(p, 3), "recall": round(r, 3), "f1": round(f1, 3),
            "false_positive_rate": round(fp / (fp + tn), 4) if fp + tn else 0.0}

def style(ax):
    ax.set_facecolor(SURFACE)
    for s in ("top", "right"):
        ax.spines[s].set_visible(False)
    for s in ("left", "bottom"):
        ax.spines[s].set_color(GRID)
    ax.tick_params(colors=MUTED, labelsize=9)
    ax.yaxis.grid(True, color=GRID, linewidth=0.8)
    ax.set_axisbelow(True)

def bar_chart(categories, series, title, path, ylabel):
    fig, ax = plt.subplots(figsize=(8, 4.2), facecolor=SURFACE)
    style(ax)
    n = len(series)
    width = 0.8 / n
    x = np.arange(len(categories))
    for i, (name, values, color) in enumerate(series):
        pos = x - 0.4 + width * (i + 0.5)
        bars = ax.bar(pos, values, width * 0.92, color=color, label=name, zorder=2)
        for b, v in zip(bars, values):
            ax.text(b.get_x() + b.get_width() / 2, v + 0.015, f"{v:.0%}", ha="center", va="bottom",
                    fontsize=8, color=INK)
    ax.set_xticks(x, categories, color=INK)
    ax.set_ylim(0, 1.12)
    ax.yaxis.set_major_formatter(matplotlib.ticker.PercentFormatter(1.0))
    ax.set_ylabel(ylabel, color=MUTED, fontsize=9)
    ax.set_title(title, loc="left", color=INK, fontsize=12, fontweight="bold")
    ax.legend(frameon=False, fontsize=9, loc="upper left", bbox_to_anchor=(0, -0.12), ncol=n)
    fig.tight_layout()
    fig.savefig(path, dpi=200)
    plt.close(fig)

if __name__ == "__main__":
    from features import ORIGINAL_FEATURES

    df = pd.read_csv("data/dataset.csv")
    train, test = split(df)
    test = test.copy()
    y = test["label"].to_numpy()

    bundle = load()                                                       # revised model (train.py)
    original = fit(train, bundle["contamination"], features=ORIGINAL_FEATURES)  # first design's model

    test["ml_score"] = anomaly_scores(bundle, test)
    test["ml_flag"] = (test["ml_score"] >= bundle["threshold"]).astype(int)
    test["ml_flag_original"] = (anomaly_scores(original, test) >= original["threshold"]).astype(int)

    # Rules: revised = current indicators only; history (repeat_flagged) is context
    test["rule_flag_original"] = test["rule_flag"]
    test["rule_flag"] = ((test["rule_device_reuse"] == 1) | (test["rule_late_pattern"] == 1)).astype(int)
    test["combined_flag"] = ((test["rule_flag"] == 1) | (test["ml_flag"] == 1)).astype(int)
    test["combined_original"] = ((test["rule_flag_original"] == 1) | (test["ml_flag_original"] == 1)).astype(int)
    # Severity of a revised flag: high when there is history context (or a shared identifier, a 'high' rule)
    test["severity"] = np.where(test["combined_flag"] == 0, "",
                                np.where((test["rule_repeat_flagged"] == 1) | (test["rule_device_reuse"] == 1),
                                         "high", "review"))

    os.makedirs("results", exist_ok=True)
    approaches = {"Rules only": "rule_flag", "ML only": "ml_flag", "Rules + ML": "combined_flag"}
    table = {name: metrics(y, test[col].to_numpy()) for name, col in approaches.items()}
    auc = round(float(roc_auc_score(y, test["ml_score"])), 3)

    design = {
        "Original - rules only": metrics(y, test["rule_flag_original"].to_numpy()),
        "Revised - rules only": table["Rules only"],
        "Original - rules + ML": metrics(y, test["combined_original"].to_numpy()),
        "Revised - rules + ML": table["Rules + ML"],
    }
    pd.DataFrame(design).T.to_csv("results/design_comparison.csv")

    sev = test[test.combined_flag == 1].groupby("severity").label.agg(["count", "sum"])
    sev.columns = ["flagged", "real_fraud"]
    sev["precision"] = (sev.real_fraud / sev.flagged).round(3)
    sev.to_csv("results/severity.csv")

    summary = {
        "test_checkins": int(len(test)), "test_fraudulent": int(y.sum()),
        "train_checkins": bundle["trained_rows"], "threshold": bundle["threshold"],
        "contamination": bundle["contamination"], "ml_roc_auc": auc, "model_version": bundle["version"],
        "features": bundle["features"],
        "approaches": table,
        "design_comparison": design,
        "fraud_caught_only_by_ml": int(((test.ml_flag == 1) & (test.rule_flag == 0) & (test.label == 1)).sum()),
        "fraud_caught_only_by_rules": int(((test.ml_flag == 0) & (test.rule_flag == 1) & (test.label == 1)).sum()),
        "ml_flags_on_history_only_original": int(((test.ml_flag_original == 1) & (test.label == 0)
                                                  & (test.prev_flags >= 2) & (test.rule_flag == 0)).sum()),
        "ml_flags_on_history_only_revised": int(((test.ml_flag == 1) & (test.label == 0)
                                                 & (test.prev_flags >= 2) & (test.rule_flag == 0)).sum()),
    }
    pd.DataFrame(table).T.to_csv("results/metrics.csv")
    with open("results/metrics.json", "w") as fh:
        json.dump(summary, fh, indent=2)

    rules = {"Shared identifier (device_reuse)": "rule_device_reuse",
             "Late pattern (late_checkin_pattern)": "rule_late_pattern",
             "Repeated flags as a stand-alone trigger (original design)": "rule_repeat_flagged"}
    pd.DataFrame({name: metrics(y, test[col].to_numpy()) for name, col in rules.items()}).T \
        .to_csv("results/rule_breakdown.csv")

    frauds = test[test.label == 1]
    by_type = pd.DataFrame({name: frauds.groupby("fraud_type")[col].mean() for name, col in approaches.items()})
    by_type["count"] = frauds.groupby("fraud_type").size()
    by_type = by_type.reindex([t for t in TYPE_LABELS if t in by_type.index])
    by_type.round(3).to_csv("results/recall_by_type.csv")

    sens = []
    for c in [0.01, 0.02, 0.03, 0.04, 0.05, 0.08, 0.10]:
        b = fit(train, c)
        mf = (anomaly_scores(b, test) >= b["threshold"]).astype(int)
        m_ml = metrics(y, mf)
        m_comb = metrics(y, ((test["rule_flag"] == 1) | (mf == 1)).astype(int).to_numpy())
        sens.append({"contamination": c, "threshold": b["threshold"],
                     "ml_precision": m_ml["precision"], "ml_recall": m_ml["recall"], "ml_f1": m_ml["f1"],
                     "combined_flagged": m_comb["flagged"], "combined_precision": m_comb["precision"],
                     "combined_recall": m_comb["recall"], "combined_f1": m_comb["f1"],
                     "combined_fpr": m_comb["false_positive_rate"]})
    pd.DataFrame(sens).to_csv("results/sensitivity.csv", index=False)

    # ---- Charts ----
    colors = [BLUE, ORANGE, AQUA]
    bar_chart(["Precision", "Recall", "F1 score"],
              [(name, [table[name]["precision"], table[name]["recall"], table[name]["f1"]], c)
               for name, c in zip(approaches, colors)],
              "Detection performance on the test period (revised design)", "results/fig_metrics.png", "")
    bar_chart([TYPE_LABELS[t] for t in by_type.index],
              [(name, by_type[name].tolist(), c) for name, c in zip(approaches, colors)],
              "Share of each fraud type detected (recall)", "results/fig_recall_by_type.png", "")
    o, r = design["Original - rules + ML"], design["Revised - rules + ML"]
    bar_chart(["Precision", "Recall", "F1 score"],
              [(f"Original design ({o['FP']} false alarms)", [o["precision"], o["recall"], o["f1"]], BLUE),
               (f"Revised design ({r['FP']} false alarms)", [r["precision"], r["recall"], r["f1"]], ORANGE)],
              "Rules + ML: original vs revised design", "results/fig_design_comparison.png", "")

    fig, ax = plt.subplots(figsize=(8, 4), facecolor=SURFACE)
    style(ax)
    bins = np.linspace(test.ml_score.min(), test.ml_score.max(), 45)
    ax.hist(test[test.label == 0].ml_score, bins=bins, color=BLUE, alpha=0.85, label="Genuine", density=True)
    ax.hist(test[test.label == 1].ml_score, bins=bins, color=ORANGE, alpha=0.75, label="Fraudulent", density=True)
    ax.axvline(bundle["threshold"], color=INK, linewidth=1.2, linestyle="--")
    ax.text(bundle["threshold"], ax.get_ylim()[1] * 0.95, f"alert threshold {bundle['threshold']:.3f}  ",
            color=INK, fontsize=8, va="top", ha="right")
    ax.set_xlabel("Anomaly score", color=MUTED, fontsize=9)
    ax.set_ylabel("Density", color=MUTED, fontsize=9)
    ax.set_title(f"Anomaly scores: genuine vs fraudulent check-ins (ROC AUC {auc})", loc="left",
                 color=INK, fontsize=12, fontweight="bold")
    ax.legend(frameon=False, fontsize=9)
    fig.tight_layout(); fig.savefig("results/fig_score_distribution.png", dpi=200); plt.close(fig)

    flagged = test[test.ml_flag == 1]
    feats = bundle["features"]
    contrib = {f: 0.0 for f in feats}
    for _, row in flagged.iterrows():
        for e in explain(bundle, row[feats].to_dict(), top=len(feats)):
            contrib[e["feature"]] += e["contribution"]
    contrib = (pd.Series(contrib) / max(len(flagged), 1)).sort_values()
    contrib.round(4).to_csv("results/feature_contribution.csv", header=["avg_contribution"])
    fig, ax = plt.subplots(figsize=(8, 4), facecolor=SURFACE)
    style(ax); ax.yaxis.grid(False); ax.xaxis.grid(True, color=GRID, linewidth=0.8)
    ax.barh([LABELS[f] for f in contrib.index], contrib.values, color=BLUE, height=0.6, zorder=2)
    ax.set_xlabel("Average increase in anomaly score", color=MUTED, fontsize=9)
    ax.set_title("What makes flagged check-ins look unusual", loc="left", color=INK, fontsize=12, fontweight="bold")
    fig.tight_layout(); fig.savefig("results/fig_feature_importance.png", dpi=200); plt.close(fig)

    print(json.dumps({k: v for k, v in summary.items() if k != "design_comparison"}, indent=2))
    print("\nOriginal vs revised design:\n", pd.DataFrame(design).T[["flagged", "TP", "FP", "precision", "recall", "f1"]].to_string())
    print("\nSeverity (revised):\n", sev.to_string())
    print("\nRecall by fraud type:\n", by_type.round(2).to_string())
    print("\nThreshold sensitivity:\n", pd.DataFrame(sens).to_string(index=False))
