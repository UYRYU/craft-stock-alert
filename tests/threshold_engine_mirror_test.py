"""Mirror of StockThresholdEngine (PHP) for environments without PHP.

The VM has no PHP runtime, so this Python port validates the exact same
logic/cases as tests/StockThresholdEngineTest.php. Keep both in sync.
Run: python3 tests/threshold_engine_mirror_test.py
"""
ABOVE = "above"
BELOW = "below"
LOW = "low"
OUT = "out"


def evaluate(tracked: bool, current: int, threshold: int, prev_state):
    if not tracked:
        return {"notify": False, "kind": None, "newState": ABOVE}
    is_below = current <= threshold
    new_state = BELOW if is_below else ABOVE
    if prev_state is None:
        return {"notify": False, "kind": None, "newState": new_state}
    if prev_state == ABOVE and is_below:
        kind = OUT if current == 0 else LOW
        return {"notify": True, "kind": kind, "newState": new_state}
    return {"notify": False, "kind": None, "newState": new_state}


def effective_threshold(override, global_default: int) -> int:
    if override is not None and override >= 0:
        return override
    return max(0, global_default)


CASES = [
    ("cross_to_low", evaluate(True, 3, 5, ABOVE), {"notify": True, "kind": "low", "newState": "below"}),
    ("cross_to_out", evaluate(True, 0, 5, ABOVE), {"notify": True, "kind": "out", "newState": "below"}),
    ("stay_below_no_notify", evaluate(True, 2, 5, BELOW), {"notify": False, "kind": None, "newState": "below"}),
    ("stay_above_no_notify", evaluate(True, 9, 5, ABOVE), {"notify": False, "kind": None, "newState": "above"}),
    ("rearm_below_to_above", evaluate(True, 20, 5, BELOW), {"notify": False, "kind": None, "newState": "above"}),
    ("cross_after_rearm", evaluate(True, 5, 5, ABOVE), {"notify": True, "kind": "low", "newState": "below"}),
    ("untracked_never", evaluate(False, 0, 5, ABOVE), {"notify": False, "kind": None, "newState": "above"}),
    ("first_observation_below", evaluate(True, 1, 5, None), {"notify": False, "kind": None, "newState": "below"}),
    ("first_observation_above", evaluate(True, 50, 5, None), {"notify": False, "kind": None, "newState": "above"}),
    ("boundary_equal_threshold", evaluate(True, 5, 5, ABOVE), {"notify": True, "kind": "low", "newState": "below"}),
    ("override_wins", effective_threshold(2, 5), 2),
    ("fallback_global", effective_threshold(None, 5), 5),
    ("negative_override_ignored", effective_threshold(-1, 5), 5),
]

passed = failed = 0
for name, actual, expected in CASES:
    if actual == expected:
        passed += 1
        print(f"PASS {name}")
    else:
        failed += 1
        print(f"FAIL {name}: expected {expected}, got {actual}")
print(f"---\n{passed} passed, {failed} failed")
raise SystemExit(0 if failed == 0 else 1)
