params ["_report", "_sender"];
_report params [
    ["_session", "", [""]], ["_kind", "", [""]], ["_shooter", objNull, [objNull]],
    ["_shot", "", [""]], ["_point", [], [[]]], ["_target", objNull, [objNull]],
    ["_origin", [], [[]]], ["_observers", [], [[]]], ["_ordnance", [], [[]]], ["_firingVehicle", objNull, [objNull]]
];
if (!isServer || {_session == ""} || {_session != (missionNamespace getVariable ["ODIN_sessionId", ""])}) exitWith {};
if (isNull _shooter || {!(_shooter isKindOf "CAManBase")} || {_shooter isKindOf "HeadlessClient_F"}) exitWith {};
if (_sender != owner _shooter) exitWith {};
if (_shot == "" || {count _shot > 40}) exitWith {};
private _positionValid = {
    count _this == 3 && {_this findIf {isNil "_x" || {!(_x isEqualType 0)} || {!finite _x}} == -1}
};
if !(_point call _positionValid) exitWith {};

switch (_kind) do {
    case "shot": {
        [_shooter, "shot", "Disparo registrado", _point, [], _shot] call ODIN_fnc_logEvent;
    };
    case "hit": {
        if (isNull _target || {_target == _shooter} || {!(_target isKindOf "AllVehicles")}) exitWith {};
        private _shooterId = _shooter call ODIN_fnc_playerId;
        private _victimId = _target call ODIN_fnc_playerId;
        if (_shooterId == 0 && {_victimId == 0}) exitWith {};

        [_shooter, "hit", "Impacto de proyectil", _point, [], _shot] call ODIN_fnc_logEvent;
        private _friendly = (_target isKindOf "CAManBase") && {([_shooter, _target] call ODIN_fnc_relation) == "friendly"};
        private _hit = [_session, diag_tickTime, _shooter];
        if (!isNull _firingVehicle && {_firingVehicle isKindOf "AllVehicles"} && {!(_firingVehicle isKindOf "CAManBase")}) then {
            private _vehicleHits = _target getVariable ["ODIN_vehicleHits", createHashMap];
            private _vehicleId = _firingVehicle call ODIN_fnc_contactId;
            private _recent = (_vehicleHits getOrDefault [_vehicleId, []]) select {
                _x params ["_hitSession", "_hitTime", "_hitShooter"];
                _hitSession == _session && {diag_tickTime - _hitTime <= 1.5} && {_hitShooter != _shooter}
            };
            _recent pushBack _hit;
            _vehicleHits set [_vehicleId, _recent];
            _target setVariable ["ODIN_vehicleHits", _vehicleHits];
        };
        if (_victimId > 0) then {
            _target setVariable ["ODIN_lastCombatHit", _hit];
            [_target, "received", "Impacto recibido", _point] call ODIN_fnc_logEvent;
        };
        if (!_friendly) exitWith {};

        private _victim = if (_victimId == 0) then {_target call ODIN_fnc_contactId} else {str _victimId};
        private _shooterName = _shooter getVariable ["ODIN_lastPlayerName", name _shooter];
        private _victimName = _target getVariable ["ODIN_lastPlayerName", name _target];
        private _label = format ["Blue on Blue: %1 > %2", _shooterName, _victimName];
        private _actor = [_shooter, _target] select (_shooterId == 0);
        [_actor, "blueOnBlue", _label, _point, [], [_victimName, _victim, _shooterName, _shooterId]] call ODIN_fnc_logEvent;
    };
    case "trace": {
        if !(_origin call _positionValid) exitWith {};
        if (isPlayer _shooter) exitWith {
            [_shooter, "trace", "", _origin, _point, _shot] call ODIN_fnc_logEvent;
        };
        {
            if (!isNil "_x" && {_x isEqualType objNull} && {isPlayer _x} && {(eyePos _x) vectorDistance _origin <= 875}) then {
                private _relation = [_x, _shooter] call ODIN_fnc_relation;
                if (_relation in ["hostile", "friendly"]) then {
                    private _type = ["enemyTrace", "friendlyTrace"] select (_relation == "friendly");
                    [_x, _type, "", _origin, _point, _shot] call ODIN_fnc_logEvent;
                };
            };
        } forEach (_observers arrayIntersect _observers);
    };
    case "launch";
    case "ordnance": {
        if !(_origin call _positionValid) exitWith {};
        _ordnance params [["_category", "", [""]], ["_label", "", [""]], ["_tint", "white", [""]], ["_source", "", [""]],
            ["_estimated", false, [false]]];
        if !(_category in ["smoke", "huntir", "illum", "stun", "frag", "he", "hedp", "het", "heat", "ap", "special", "atRocket", "atMissile", "aaMissile", "rocket", "missile"]) exitWith {};
        if !(_tint in ["white","red","green","blue","yellow","orange","purple","pink","black"]) then {_tint = "white"};
        private _id = _shooter call ODIN_fnc_playerId;
        private _visible = [];
        private _hostile = [];
        {
            if (!isNil "_x" && {_x isEqualType objNull} && {isPlayer _x} && {(eyePos _x) distance _point <= 900}) then {
                private _observerId = _x call ODIN_fnc_playerId;
                if (_observerId > 0) then {
                    _visible pushBackUnique _observerId;
                    if (([_x, _shooter] call ODIN_fnc_relation) == "hostile") then {_hostile pushBackUnique _observerId};
                };
            };
        } forEach (_observers arrayIntersect _observers);
        if (_id == 0 && {_visible isEqualTo []}) exitWith {};
        private _actor = if (_id == 0) then {_visible select 0} else {_id};
        [_actor, _kind, _label select [0,64], _origin, _point,
            [_category, _tint, _shot, _id, _visible, _source select [0,12], _hostile,
                side (group _shooter) == civilian, _estimated]] call ODIN_fnc_logEvent;
    };
};
