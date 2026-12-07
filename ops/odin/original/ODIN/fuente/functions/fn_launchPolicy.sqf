private _request = ["start", profileName, missionName, missionNameSource, worldName] joinString (toString [10]);
private _reply = "odin_launch" callExtension _request;
if (_reply isEqualTo "unconfigured") exitWith { [true, ""] };
if (_reply isEqualTo "") exitWith {
    diag_log "[ODIN] Launch policy extension unavailable. Recording in standalone mode.";
    [true, ""]
};

private _parts = _reply splitString " ";
private _status = _parts param [0, ""];
if (_status isEqualTo "invalid") exitWith {
    private _record = (_parts param [1, "record"]) isEqualTo "record";
    diag_log format ["[ODIN] Invalid launch policy configuration. Recording enabled: %1.", _record];
    [_record, ""]
};
if (_status isNotEqualTo "pending" || {count _parts isNotEqualTo 3}) exitWith {
    diag_log "[ODIN] Invalid launch policy extension reply. Recording in standalone mode.";
    [true, ""]
};

private _poll = "poll " + (_parts select 1);
private _fallback = (_parts select 2) isEqualTo "record";
private _deadline = diag_tickTime + 7;
_reply = "pending";
waitUntil {
    uiSleep 0.1;
    _reply = "odin_launch" callExtension _poll;
    _reply isNotEqualTo "pending" || {diag_tickTime >= _deadline} || {ODIN_missionEnded}
};
if (ODIN_missionEnded) exitWith { [false, ""] };
if (_reply isEqualTo "unmanaged") exitWith {
    diag_log "[ODIN] No web launch matched. Recording in standalone mode.";
    [true, ""]
};

_parts = _reply splitString " ";
_status = _parts param [0, ""];
private _launchId = _parts param [1, ""];
if (count _parts isEqualTo 2 && {_status in ["record", "skip"]} && {count _launchId isEqualTo 36}) exitWith {
    diag_log format ["[ODIN] Launch %1 recording policy: %2.", _launchId, _status];
    [_status isEqualTo "record", _launchId]
};

diag_log format ["[ODIN] Launch policy unavailable. Recording enabled: %1.", _fallback];
[_fallback, ""]
