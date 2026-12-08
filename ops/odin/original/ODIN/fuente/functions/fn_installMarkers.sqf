if (!hasInterface || {missionNamespace getVariable ["ODIN_markersInstalled", false]}) exitWith {};
ODIN_markersInstalled = true;
ODIN_markerClientSession = "";
ODIN_markerClientCache = createHashMap;
ODIN_markerOutbox = [];
ODIN_fnc_queueMarker = {
    params ["_name", ["_deleted", false], ["_channel", -2]];
    if (ODIN_markerClientSession == "" || {ODIN_markerClientSession != (missionNamespace getVariable ["ODIN_sessionId", ""])}
        || {count ODIN_markerOutbox >= 1024}) exitWith {};

    private _data = if (_deleted) then {[]} else {[_name, _channel] call ODIN_fnc_markerData};
    private _previous = ODIN_markerClientCache getOrDefault [_name, []];
    if (_data isEqualTo _previous) exitWith {};
    if (_data isEqualTo []) exitWith {
        ODIN_markerClientCache deleteAt _name;
        ODIN_markerOutbox pushBack [_name, [], []];
    };
    _data params ["_style", "_path"];
    if (count _path > 2048) then {
        // Keep both ends of a long drawing and distribute the intermediate samples.
        private _last = count _path / 2 - 1;
        private _points = [];
        for "_i" from 0 to 1023 do {
            _points append (_path select [2 * round (_i * _last / 1023), 2]);
        };
        _path = _points;
    };
    ODIN_markerClientCache set [_name, _data];
    ODIN_markerOutbox pushBack [_name, _style, _path];
};

addMissionEventHandler ["MarkerCreated", {
    params ["_name", "_channel"];
    [_name, false, _channel] call ODIN_fnc_queueMarker;
}];
addMissionEventHandler ["MarkerUpdated", {[_this select 0] call ODIN_fnc_queueMarker}];
addMissionEventHandler ["MarkerDeleted", {[_this select 0, true] call ODIN_fnc_queueMarker}];

[] spawn {
    private _nextScan = 0;
    while {true} do {
        sleep 0.25;
        private _session = missionNamespace getVariable ["ODIN_sessionId", ""];
        private _key = missionNamespace getVariable ["ODIN_combatKey", []];
        private _reports = [];
        isNil {
            if (_session != ODIN_markerClientSession) then {
                ODIN_markerClientSession = _session;
                ODIN_markerClientCache = createHashMap;
                ODIN_markerOutbox = [];
                _nextScan = 0;
            };
            if (_session != "" && {_key isNotEqualTo []} && {!isNull player}) then {
                if (diag_tickTime >= _nextScan) then {
                    private _markers = allMapMarkers;
                    {[_x] call ODIN_fnc_queueMarker} forEach _markers;
                    {if !(_x in _markers) then {[_x, true] call ODIN_fnc_queueMarker}} forEach (keys ODIN_markerClientCache);
                    _nextScan = diag_tickTime + 2;
                };
                _reports = ODIN_markerOutbox;
                ODIN_markerOutbox = [];
            };
        };
        private _batch = [];
        private _points = 0;
        {
            private _length = count (_x select 2);
            if (count _batch == 24 || {_points + _length > 2048}) then {
                ["ODIN_markerBatch", [clientOwner, _key, _session, _batch]] call CBA_fnc_serverEvent;
                _batch = [];
                _points = 0;
            };
            _batch pushBack _x;
            _points = _points + _length;
        } forEach _reports;
        if (_batch isNotEqualTo []) then {
            ["ODIN_markerBatch", [clientOwner, _key, _session, _batch]] call CBA_fnc_serverEvent;
        };
    };
};
