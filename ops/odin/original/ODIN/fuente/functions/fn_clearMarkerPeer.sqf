params ["_sender"];
{
    [[_sender, _x]] call ODIN_fnc_emitMarker;
} forEach (ODIN_localMarkerNames getOrDefault [_sender, []]);
ODIN_localMarkerNames deleteAt _sender;
{
    private _observations = ODIN_markerObservations get _x;
    private _index = _observations findIf {(_x select 0) == _sender};
    if (_index >= 0) then {
        _observations deleteAt _index;
        if (_observations isEqualTo []) then {ODIN_markerObservations deleteAt _x};
        [_x] call ODIN_fnc_recordMarker;
    };
} forEach (keys ODIN_markerObservations);
