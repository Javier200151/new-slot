params ["_unit"];
if (isNull _unit || {!(_unit isKindOf "CAManBase")} || {_unit isKindOf "HeadlessClient_F"}) exitWith {};
if (((_unit getVariable ["ODIN_combatHandler", []]) param [0, objNull]) == _unit) exitWith {};

private _handler = _unit addEventHandler ["FiredMan", {
    params ["_unit", "_weapon", "_muzzle", "_mode", "_ammo", "_magazine", "_projectile", ["_firingVehicle", objNull]];
    private _session = missionNamespace getVariable ["ODIN_sessionId", ""];
    private _watch = _unit getVariable ["ODIN_combatHandler", []];
    if (!local _unit || {!(_watch isEqualTo [_unit, _thisEventHandler])}
        || {_session == ""} || {_weapon == "Put"}) exitWith {};

    private _shooter = _unit;
    if (!isNull _projectile) then {
        (getShotParents _projectile) params [["_platform", objNull], ["_instigator", objNull]];
        if (_platform isKindOf "AllVehicles" && {!(_platform isKindOf "CAManBase")}) then {_firingVehicle = _platform};
        if (!isNull _firingVehicle && {_instigator isKindOf "CAManBase"}) then {_shooter = _instigator};
    };
    if (!local _shooter || {!isNull _projectile && {!isNil {_projectile getVariable "ODIN_projectile"}}}) exitWith {};

    private _origin = if (isNull _projectile) then {eyePos _shooter} else {getPosASL _projectile};
    private _isPlayer = isPlayer _shooter;
    private _bullet = toLower (getText (configFile >> "CfgAmmo" >> _ammo >> "simulation")) == "shotbullet";
    private _nearby = [];
    if (!_isPlayer) then {
        _nearby = allPlayers select {
            isPlayer _x && {alive _x} && {!(_x isKindOf "HeadlessClient_F")} && {_x distance _shooter <= 850}
        };
    };
    if (!_isPlayer && {_nearby isEqualTo []}) exitWith {};

    ODIN_localShotSequence = ODIN_localShotSequence + 1;
    private _shot = format ["%1-%2", clientOwner, ODIN_localShotSequence];
    if (_isPlayer && {_weapon != "Throw"}) then {
        [_session, "shot", _shooter, _shot, _origin] call ODIN_fnc_sendCombat;
    };
    if (isNull _projectile) exitWith {};

    private _observers = [];
    if (!_isPlayer) then {
        private _shooterSide = side (group _shooter);
        _observers = _nearby select {
            private _eyes = eyePos _x;
            private _offset = _origin vectorDiff _eyes;
            private _side = side (group _x);
            _side in [west,east,independent] && {_shooterSide in [west,east,independent]} &&
            {!(_x getVariable ["ACE_isUnconscious", false]) && {lifeState _x != "INCAPACITATED"}} &&
            {vectorMagnitude _offset > 0} && {vectorMagnitude _offset <= 850} &&
            {(eyeDirection _x) vectorDotProduct (vectorNormalized _offset) >= 0.5} &&
            {[vehicle _x, "VIEW", vehicle _shooter] checkVisibility [_eyes, _origin] > 0.5}
        };
    };

    if (!_bullet) then {
        [_session, _shooter, _shot, _weapon, _ammo, _magazine, _projectile, _origin,
            (if (_isPlayer) then {allPlayers select {isPlayer _x && {!(_x isKindOf "HeadlessClient_F")}}} else {_nearby})]
            call ODIN_fnc_watchOrdnance;
    };
    _projectile setVariable ["ODIN_projectile", [_session, _shooter, _shot, _origin, _observers, _isPlayer, [], _firingVehicle]];
    _projectile addEventHandler ["HitPart", {
        params ["_projectile", "_target", "_owner", "_impact"];
        (_projectile getVariable "ODIN_projectile") params ["_session", "_shooter", "_shot", "", "", "_isPlayer", "_targets", "_firingVehicle"];
        _projectile setVariable ["ODIN_lastImpact", _impact];
        if (isNull _target || {_target == _shooter} || {_target in _targets}
            || {!(_target isKindOf "AllVehicles")} || {!_isPlayer && {!isPlayer _target}}) exitWith {};
        _targets pushBack _target;
        [_session, "hit", _shooter, _shot, _impact, _target, [], [], [], _firingVehicle] call ODIN_fnc_sendCombat;
    }];

    if (_bullet && {_isPlayer || {!(_observers isEqualTo [])}}) then {
        _projectile addEventHandler ["Deleted", {
            params ["_projectile"];
            (_projectile getVariable "ODIN_projectile") params ["_session", "_shooter", "_shot", "_origin", "_observers"];
            private _end = _projectile getVariable ["ODIN_lastImpact", getPosASL _projectile];
            if (_end isEqualTo [0,0,0] || {_origin distance _end < 1}) exitWith {};
            [_session, "trace", _shooter, _shot, _end, objNull, _origin, _observers] call ODIN_fnc_sendCombat;
        }];
    };
}];
_unit setVariable ["ODIN_combatHandler", [_unit, _handler]];
