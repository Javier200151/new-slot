params ["_key", ["_author", 0], ["_style", []], ["_viewers", []], ["_path", []]];
// Keep each set and its scope/path fragments together even during a scheduled scan.
isNil {
    if (ODIN_sessionId == "") exitWith {};
    private _previous = ODIN_mapMarkerSnapshots getOrDefault [_key, []];
    private _stamp = diag_tickTime - ODIN_startedAt;
    if (_style isEqualTo []) exitWith {
        if (_previous isNotEqualTo []) then {
            _previous params ["_id", "_lastAuthor"];
            diag_log format ["ODIN EVENT %1 %2", ODIN_sessionId,
                [_stamp, _lastAuthor, "mapMarker", "", [], [], ["delete", _id]]];
            ODIN_mapMarkerSnapshots deleteAt _key;
        };
    };

    private _id = _previous param [0, 0];
    if (_id == 0) then {
        ODIN_mapMarkerSequence = ODIN_mapMarkerSequence + 1;
        _id = ODIN_mapMarkerSequence;
    };
    _viewers sort true;
    private _snapshot = [_id, _author, _style, _viewers, _path];
    if (_snapshot isEqualTo _previous) exitWith {};
    ODIN_mapMarkerSnapshots set [_key, _snapshot];

    private _emit = {
        diag_log format ["ODIN EVENT %1 %2", ODIN_sessionId, [_stamp, _author, "mapMarker", "", [], [], _this]];
    };
    ["set", _id, _style, count _viewers, count _path] call _emit;
    for "_offset" from 0 to (count _viewers - 1) step 60 do {
        ["scope", _id, _viewers select [_offset, 60]] call _emit;
    };
    for "_offset" from 0 to (count _path - 1) step 36 do {
        ["path", _id, _path select [_offset, 36]] call _emit;
    };
};
