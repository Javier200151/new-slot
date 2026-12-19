params ["_launchId"];

ODIN_sessionId = "";
ODIN_fnc_finishRecording = {
    params ["_reason"];
    if (ODIN_sessionId isEqualTo "") exitWith {};
    diag_log format ["ODIN END %1 %2 %3", ODIN_sessionId, diag_tickTime - ODIN_startedAt, _reason];
    ODIN_sessionId = "";
    publicVariable "ODIN_sessionId";
};

ODIN_fnc_playerId = {
    if (!isPlayer _this || {_this isKindOf "HeadlessClient_F"}) exitWith {0};
    private _uid = getPlayerUID _this;
    if (_uid == "") exitWith {0};
    ODIN_playerIds getOrDefault [_uid, count ODIN_playerIds + 1, true]
};

ODIN_fnc_logEvent = {
    params ["_player", "_kind", "_label", "_position", ["_end", []], ["_meta", ""], ["_stamp", -1]];
    if (ODIN_sessionId == "") exitWith {};
    private _id = if (_player isEqualType 0) then {_player} else {_player call ODIN_fnc_playerId};
    if (_id == 0) exitWith {};
    if (_stamp < 0) then {_stamp = diag_tickTime - ODIN_startedAt};
    diag_log format ["ODIN EVENT %1 %2", ODIN_sessionId, [_stamp, _id, _kind, _label, _position, _end, _meta]];
};


ODIN_fnc_contactId = {
    private _id = _this getVariable ["ODIN_contactId", ""];
    if (_id != "") exitWith {_id};
    _id = netId _this;
    if (_id != "" && {_id != "0:0"}) exitWith {_id};
    ODIN_contactSequence = ODIN_contactSequence + 1;
    _id = format ["local:%1", ODIN_contactSequence];
    _this setVariable ["ODIN_contactId", _id];
    _id
};
ODIN_contactSequence = 0;

ODIN_vehicleTypes = createHashMap;
ODIN_fnc_vehicleCourse = {
    (velocity _this) params ["_east", "_north"];
    if (_east * _east + _north * _north < 0.25) exitWith {-1};
    round (((_east atan2 _north) + 360) mod 360)
};

ODIN_fnc_vehicleDetails = {
    private _class = typeOf _this;
    private _details = ODIN_vehicleTypes getOrDefault [_class, []];
    if !(_details isEqualTo []) exitWith {_details};

    private _config = configFile >> "CfgVehicles" >> _class;
    private _type = (_class call BIS_fnc_objectType) param [1, ""];
    if (_this isKindOf "Truck_F" || {toLower (getText (_config >> "editorSubcategory")) == "edsubcat_trucks"}) then {
        _type = "Truck";
    };
    private _label = getText (_config >> "displayName");
    _details = [_class, _type, _label select [0, 64]];
    ODIN_vehicleTypes set [_class, _details];
    _details
};

ODIN_fnc_relation = {
    params ["_observer", "_target"];
    if (!(_target isKindOf "CAManBase")) then {_target = effectiveCommander _target};
    if (isNull _target) exitWith {"unknown"};
    private _side = side (group _target);
    if (_side == civilian) exitWith {"civilian"};
    if !(_side in [west, east, independent]) exitWith {"unknown"};
    private _observerSide = side (group _observer);
    if !(_observerSide in [west, east, independent]) exitWith {"unknown"};
    if (_observerSide getFriend _side < 0.6) then {"hostile"} else {"friendly"}
};

ODIN_fnc_recordDeath = {
    params ["_victim", "_victimId", "_attacker", "_stamp"];
    private _hasAttacker = !isNull _attacker && {_attacker != _victim};
    private _relation = if (_hasAttacker) then {[_attacker, _victim] call ODIN_fnc_relation} else {"unknown"};
    private _attackerId = if (_hasAttacker) then {_attacker call ODIN_fnc_playerId} else {0};
    private _victimName = _victim getVariable ["ODIN_lastPlayerName", name _victim];
    private _attackerName = if (_hasAttacker) then {_attacker getVariable ["ODIN_lastPlayerName", name _attacker]} else {""};

    if (_attackerId > 0) then {
        private _label = switch (_relation) do {
            case "hostile": {"Enemigo eliminado"};
            case "friendly": {format ["Aliado eliminado: %1 > %2", _attackerName, _victimName]};
            case "civilian": {"Civil eliminado"};
            default {"Baja registrada"};
        };
        [_attackerId, "kill", _label, [], [], _relation, _stamp] call ODIN_fnc_logEvent;
    };
    if (_victimId > 0) then {
        private _label = if (_relation == "friendly") then {
            format ["Muerte por fuego aliado: %1 > %2", _attackerName, _victimName]
        } else {"Muerte del jugador"};
        [_victimId, "death", _label, getPosASL _victim, [], [_relation, _attackerName, _attackerId], _stamp] call ODIN_fnc_logEvent;
    };
};

addMissionEventHandler ["EntityKilled", {
    params ["_victim", "_killer", "_instigator"];
    if (ODIN_sessionId == "") exitWith {};
    private _victimId = _victim call ODIN_fnc_playerId;
    private _stamp = diag_tickTime - ODIN_startedAt;
    if (!isPlayer _victim) then {[_victim] call ODIN_fnc_globalDeath};
    private _attacker = if (_instigator isKindOf "CAManBase") then {_instigator} else {objNull};
    if (isNull _attacker && {_killer isKindOf "CAManBase"}) then {_attacker = _killer};
    if (!isNull _attacker) exitWith {
        [_victim, _victimId, _attacker, _stamp] call ODIN_fnc_recordDeath;
    };
    private _vehicle = if (_killer isKindOf "AllVehicles") then {_killer} else {_instigator};
    private _vehicleId = if (_vehicle isKindOf "AllVehicles") then {_vehicle call ODIN_fnc_contactId} else {""};
    if (_victimId == 0 && {_vehicleId isEqualTo ""}) exitWith {};

    // The report may arrive just after EntityKilled. Match the firing vehicle if the engine supplied it.
    [_victim, _victimId, _stamp, ODIN_sessionId, _vehicleId] spawn {
        params ["_victim", "_victimId", "_stamp", "_session", "_vehicleId"];
        sleep 0.4;
        if (_session != ODIN_sessionId) exitWith {};
        private _hit = if (_vehicleId isEqualTo "") then {
            _victim getVariable ["ODIN_lastCombatHit", []]
        } else {
            private _vehicleHits = (_victim getVariable ["ODIN_vehicleHits", createHashMap]) getOrDefault [_vehicleId, []];
            private _recent = _vehicleHits select {(_x select 0) == _session && {diag_tickTime - (_x select 1) <= 1.5}};
            if (count _recent == 1) then {_recent select 0} else {[]}
        };
        _hit params [
            ["_hitSession", ""], ["_hitTime", -1], ["_attacker", objNull]
        ];
        private _maxAge = if (_vehicleId isEqualTo "") then {5} else {1.5};
        if (_hitSession != _session || {diag_tickTime - _hitTime > _maxAge}) then {_attacker = objNull};
        [_victim, _victimId, _attacker, _stamp] call ODIN_fnc_recordDeath;
    };
}];

ODIN_mapMarkers = createHashMap;
ODIN_mapMarkerSnapshots = createHashMap;
ODIN_markerObservations = createHashMap;
ODIN_markerNativeDeletes = createHashMap;
ODIN_localMarkerNames = createHashMap;
ODIN_mapMarkerSequence = 0;
addMissionEventHandler ["MarkerCreated", {
    params ["_marker", "_channel", "_creator"];
    ODIN_markerNativeDeletes deleteAt _marker;
    {
        private _i = _y find _marker;
        if (_i >= 0) then {
            [[_x, _marker]] call ODIN_fnc_emitMarker;
            _y deleteAt _i;
        };
    } forEach ODIN_localMarkerNames;
    [_marker, _creator, _channel] call ODIN_fnc_recordMarker;
}];
addMissionEventHandler ["MarkerUpdated", {
    [_this select 0] call ODIN_fnc_recordMarker;
}];
addMissionEventHandler ["MarkerDeleted", {
    params ["_marker"];
    if ((_marker select [0, 15]) == "_USER_DEFINED #") then {
        ODIN_markerNativeDeletes set [_marker, true];
    };
    ODIN_markerObservations deleteAt _marker;
    [_marker] call ODIN_fnc_emitMarker;
    ODIN_mapMarkers deleteAt _marker;
}];

[] call ODIN_fnc_installCombat;
if (isNil "CBA_fnc_addEventHandler") then {
    diag_log "[ODIN] CBA is unavailable. Only the server can capture combat and markers.";
} else {
    ODIN_combatPeers = createHashMap;
    ["ODIN_combatHello", {
        params [["_peer", -1, [0]]];
        if (_peer <= 2 || {_peer != floor _peer}) exitWith {};
        if (allUsers findIf {((getUserInfo _x) param [1, -1]) == _peer} < 0) exitWith {};

        private _state = ODIN_combatPeers getOrDefault [_peer, []];
        if (_state isEqualTo []) then {
            private _key = [floor random 100000000, floor random 100000000, floor random 100000000];
            _state = [_key, false];
            ODIN_combatPeers set [_peer, _state];
        };
        // A CBA server event carries no verified sender. Give the key only to its owner.
        ODIN_combatKey = _state select 0;
        _peer publicVariableClient "ODIN_combatKey";
        ODIN_combatKey = nil;
    }] call CBA_fnc_addEventHandler;
    ["ODIN_combatBatch", ODIN_fnc_receiveCombat] call CBA_fnc_addEventHandler;
    ["ODIN_markerBatch", ODIN_fnc_receiveMarkers] call CBA_fnc_addEventHandler;
    addMissionEventHandler ["PlayerDisconnected", {
        params ["", "", "", "", "_peer"];
        ODIN_combatPeers deleteAt _peer;
        [_peer] call ODIN_fnc_clearMarkerPeer;
    }];

    // Keep both pieces in one JIP message so late joiners cannot initialize out of order.
    private _bootstrap = [[ODIN_fnc_watchCombat, ODIN_fnc_watchOrdnance, ODIN_fnc_installCombat,
        ODIN_fnc_markerData, ODIN_fnc_installMarkers], {
        if (isServer || {!isRemoteExecuted} || {remoteExecutedOwner != 2}) exitWith {};
        params ["_watchCombat", "_watchOrdnance", "_installCombat", "_markerData", "_installMarkers"];
        if (isNil "ODIN_fnc_watchCombat") then {ODIN_fnc_watchCombat = _watchCombat};
        if (isNil "ODIN_fnc_watchOrdnance") then {ODIN_fnc_watchOrdnance = _watchOrdnance};
        [] call _installCombat;
        ODIN_fnc_markerData = _markerData;
        [] call _installMarkers;
    }] remoteExec ["call", -2, "ODIN_combatBootstrap"];
    if (isNil "_bootstrap") then {
        diag_log "[ODIN] Remote combat bootstrap rejected. Check mission remote execution restrictions.";
    } else {
        diag_log "[ODIN] Server-only combat bootstrap registered.";
    };
};

[_launchId] spawn {
    params ["_launchId"];
    private _emptySince = -1;
    private _sequence = 0;


    while {!ODIN_missionEnded} do {
        // Include dead connected players for session lifetime, but sample only living units.
        private _players = allPlayers select {isPlayer _x && {!(_x isKindOf "HeadlessClient_F")}};
        if (_players isEqualTo []) then {
            if (ODIN_sessionId != "") then {
                if (_emptySince < 0) then {_emptySince = diag_tickTime};
                if (diag_tickTime - _emptySince >= 300) then {
                    ["empty-server"] call ODIN_fnc_finishRecording;
                };
            };
            sleep 1;
        } else {
            _emptySince = -1;
            if (ODIN_sessionId isEqualTo "") then {
                _sequence = _sequence + 1;
                ODIN_sessionId = format ["%1-%2-%3", (systemTimeUTC apply {str _x}) joinString "-", floor (random 1000000), _sequence];
                ODIN_startedAt = diag_tickTime;
                ODIN_playerIds = createHashMap;
                ODIN_wounds = createHashMap;
                ODIN_globalRows = createHashMap;
                ODIN_globalLastSample = -1;
                ODIN_mapMarkerSnapshots = createHashMap;
                ODIN_markerObservations = createHashMap;
                ODIN_localMarkerNames = createHashMap;
                private _line = format ["ODIN START %1 %2 850 combat odin2 bob1 combat3 serverOnly1 medical2 ordnance2 vehicle1 flight1 turret1 markers1 global1 size=%3", ODIN_sessionId, worldName, worldSize];
                if (_launchId isNotEqualTo "") then { _line = _line + " launch_id=" + _launchId };
                diag_log _line;
                publicVariable "ODIN_sessionId";
                {[_x] call ODIN_fnc_recordMarker} forEach allMapMarkers;
            } else {
                // Refresh marker audiences as players join or change seats or groups.
                private _markers = allMapMarkers + (keys ODIN_markerObservations);
                {[_x] call ODIN_fnc_recordMarker} forEach (_markers arrayIntersect _markers);
            };
            private _candidates = allUnits + allDeadMen + agents + (vehicles select {
                _x isKindOf "LandVehicle" || {_x isKindOf "Air"} || {_x isKindOf "Ship"}
            });
            ODIN_candidates = _candidates arrayIntersect _candidates;
            // Low-overhead global world pass, independent from contacts/visibility.
            if (ODIN_globalLastSample < 0 || {diag_tickTime - ODIN_globalLastSample >= 3}) then {
                ODIN_globalLastSample = diag_tickTime;
                [] call ODIN_fnc_sampleGlobal;
            };
            private _interval = 2 / count _players;
            {
                if (ODIN_sessionId isEqualTo "") exitWith {};
                if (!isNull _x && {isPlayer _x} && {alive _x}) then {
                    _x setVariable ["ODIN_lastPlayerName", name _x];
                    [_x] call ODIN_fnc_sample;
                };
                sleep _interval;
            } forEach _players;
        };
    };
};

