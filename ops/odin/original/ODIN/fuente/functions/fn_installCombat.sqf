if (missionNamespace getVariable ["ODIN_combatInstalled", false]) exitWith {};
ODIN_combatInstalled = true;
ODIN_localShotSequence = 0;
ODIN_combatOutbox = [];
ODIN_fnc_sendCombat = {
    if (isServer) exitWith {[_this, 2] call ODIN_fnc_reportCombat};
    // Keep the first reports while registration is in progress, with a bounded queue.
    if (count ODIN_combatOutbox < 1024) then {ODIN_combatOutbox pushBack _this};
};
ODIN_fnc_ordnanceObservers = {
    params ["_possibleObservers", "_point", "_ignored"];
    _possibleObservers select {
        private _eyes = eyePos _x;
        private _offset = _point vectorDiff _eyes;
        alive _x && {!(_x getVariable ["ACE_isUnconscious", false])}
        && {vectorMagnitude _offset <= 850}
        && {(eyeDirection _x) vectorDotProduct (vectorNormalized _offset) >= 0.5}
        && {[vehicle _x, "VIEW", _ignored] checkVisibility [_eyes, _point] > 0.4}
    }
};
ODIN_fnc_sendOrdnanceLaunch = {
    params ["_projectile", "_point"];
    if (_projectile getVariable ["ODIN_launchSent", true] || {_projectile getVariable ["ODIN_effectSent", true]}
        || {!(_point isEqualTypeArray [0,0,0])} || {_point isEqualTo [0,0,0]}) exitWith {};
    private _data = _projectile getVariable "ODIN_ordnance";
    _data params ["_session", "_shooter", "_shot", "", "_descriptor", "_possibleObservers"];
    _data set [3, _point];
    _projectile setVariable ["ODIN_ordnance", _data];
    _projectile setVariable ["ODIN_launchSent", true];
    private _visible = [_possibleObservers, _point, vehicle _shooter] call ODIN_fnc_ordnanceObservers;
    [_session, "launch", _shooter, _shot, _point, objNull, _point, _visible, _descriptor] call ODIN_fnc_sendCombat;
};
ODIN_fnc_sendOrdnance = {
    params ["_projectile", "_point", ["_estimated", false]];
    if (_projectile getVariable ["ODIN_effectSent", true] || {!(_point isEqualTypeArray [0,0,0])}
        || {_point isEqualTo [0,0,0]}) exitWith {};
    (_projectile getVariable "ODIN_ordnance") params ["_session", "_shooter", "_shot", "_origin", "_descriptor", "_possibleObservers"];
    _projectile setVariable ["ODIN_effectSent", true];
    private _visible = [_possibleObservers, _point vectorAdd [0,0,0.6], objNull] call ODIN_fnc_ordnanceObservers;
    [_session, "ordnance", _shooter, _shot, _point, objNull, _origin, _visible, _descriptor + [_estimated]] call ODIN_fnc_sendCombat;
};
ODIN_fnc_watchThrowable = {
    params ["_shooter", "_projectile", "_magazine", "_released"];
    private _session = missionNamespace getVariable ["ODIN_sessionId", ""];
    if (_session == "" || {isNull _projectile} || {!local _shooter} || {!local _projectile}) exitWith {};
    private _origin = getPosASL _projectile;
    if (!isNil {_projectile getVariable "ODIN_ordnance"}) exitWith {
        if (_released) then {[_projectile, _origin] call ODIN_fnc_sendOrdnanceLaunch};
    };
    private _players = allPlayers select {
        isPlayer _x && {alive _x} && {!(_x isKindOf "HeadlessClient_F")} && {_x distance _shooter <= 850}
    };
    if (!isPlayer _shooter && {_players isEqualTo []}) exitWith {};
    ODIN_localShotSequence = ODIN_localShotSequence + 1;
    private _shot = format ["%1-%2", clientOwner, ODIN_localShotSequence];
    [_session, _shooter, _shot, "Throw", typeOf _projectile, _magazine, _projectile, _origin, _players, _released]
        call ODIN_fnc_watchOrdnance;
};
private _watchAceThrowing = {
    if (isNil "CBA_fnc_addEventHandler") exitWith {};
    ["ace_advanced_throwing_throwFiredXEH", {
        params ["_shooter", "", "", "", "", "_magazine", "_projectile"];
        if (local _shooter && {!isNull _projectile}) then {_projectile setVariable ["ODIN_throwMagazine", _magazine]};
        [_shooter, _projectile, _magazine, false] call ODIN_fnc_watchThrowable;
    }] call CBA_fnc_addEventHandler;
    ["ace_throwableThrown", {
        params ["_shooter", "_projectile"];
        if (isNull _projectile) exitWith {};
        [_shooter, _projectile, _projectile getVariable ["ODIN_throwMagazine", ""], true] call ODIN_fnc_watchThrowable;
    }] call CBA_fnc_addEventHandler;
};

{[_x] call ODIN_fnc_watchCombat} forEach allUnits;
addMissionEventHandler ["EntityCreated", {
    params ["_unit"];
    if !(_unit isKindOf "CAManBase") exitWith {};
    if (local _unit) exitWith {[_unit] call ODIN_fnc_watchCombat};
    // Remote respawns receive the new object's variables after EntityCreated.
    [_unit] spawn {sleep 0.01; _this call ODIN_fnc_watchCombat};
}];
addMissionEventHandler ["EntityRespawned", {_this call ODIN_fnc_watchCombat}];

if (isServer) exitWith {[] call _watchAceThrowing};

[_watchAceThrowing] spawn {
    params ["_watchAceThrowing"];
    private _cbaDeadline = diag_tickTime + 30;
    waitUntil {
        sleep 0.1;
        !isNil "CBA_fnc_serverEvent" || {diag_tickTime >= _cbaDeadline}
    };
    if (isNil "CBA_fnc_serverEvent") exitWith {
        diag_log "[ODIN] Combat bootstrap received, but CBA is unavailable on this machine.";
    };
    [] call _watchAceThrowing;
    private _key = [];
    waitUntil {
        if (clientOwner > 2) then {
            ["ODIN_combatHello", [clientOwner]] call CBA_fnc_serverEvent;
        };
        sleep 1;
        _key = missionNamespace getVariable ["ODIN_combatKey", []];
        !(_key isEqualTo [])
    };
    ["ODIN_combatBatch", [clientOwner, _key, []]] call CBA_fnc_serverEvent;
    diag_log "[ODIN] Remote combat capture initialized.";

    while {true} do {
        sleep 0.12;
        private _reports = [];
        isNil {
            _reports = ODIN_combatOutbox;
            ODIN_combatOutbox = [];
        };
        for "_start" from 0 to (count _reports - 1) step 24 do {
            ["ODIN_combatBatch", [clientOwner, _key, _reports select [_start, 24]]] call CBA_fnc_serverEvent;
        };
    };
};
