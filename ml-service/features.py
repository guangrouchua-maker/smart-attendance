"""Shared definitions for the ML anomaly detection module."""

FEATURES = [
    "qr_age_ratio",
    "submit_lag_s",
    "start_offset_ratio",   # when in the class the student checked in (0 = start, 1 = end)
    "habit_deviation_min",
    "distance_ratio",       # distance from the venue / allowed radius
    "gps_accuracy_m",       # accuracy reported by the phone, capped at 150 m
    "shared_accounts",
    "new_device",
]
ORIGINAL_FEATURES = FEATURES + ["prev_flags"]   # first design, kept for the before/after comparison

# Human-readable names (used in charts and the README)
LABELS = {
    "qr_age_ratio": "QR age when scanned",
    "submit_lag_s": "Scan-to-submit time",
    "start_offset_ratio": "Time into class",
    "habit_deviation_min": "Deviation from usual time",
    "distance_ratio": "Distance / radius",
    "gps_accuracy_m": "GPS accuracy",
    "shared_accounts": "Accounts sharing identifier",
    "new_device": "New identifier",
    "prev_flags": "Previous flags",
}

# Rule thresholds — mirror config/attendance.php (behaviour.rules)
RULE_MIN_PREVIOUS_FLAGS = 2      # repeat_flagged.min_previous
RULE_LATE_WINDOW_MIN = 10        # late_checkin_pattern.late_window_minutes
RULE_LATE_MIN_PREVIOUS = 2       # late_checkin_pattern.min_previous
