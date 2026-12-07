params ["_vehicle", "_stamp", "_playerId", "_vehicleId", "_driving", "_turretPath"];

private _parts = [];
private _partCount = -1;
if (_driving) then {
    (getAllHitPointsDamage _vehicle) params [["_names", []], ["_selections", []], ["_values", []]];
    {
        if (_x > 0) then {
            private _part = _names param [_forEachIndex, ""];
            if (_part isEqualTo "") then {_part = _selections param [_forEachIndex, ""]};
            if (_part isEqualTo "") then {_part = format ["#%1", _forEachIndex + 1]};
            _parts pushBack [_part select [0, 100], ceil (1000 * (_x min 1)) / 10];
        };
    } forEach _values;
    if (_values isNotEqualTo []) then {_partCount = count _parts};
};

private _isAircraft = _vehicle isKindOf "Air";
private _paths = [_turretPath];
if (_driving) then {_paths pushBackUnique [-1]};
private _magazineTotals = createHashMap;
private _pylonIds = [];
private _pylons = [];
{
    _x params ["_index", "_pylon", "_assignedPath", "_magazine", "_rounds", "_detail"];
    if (_assignedPath isEqualTo []) then {_assignedPath = [-1]};
    if (_magazine != "") then {
        private _idParts = (_detail splitString ":") apply {parseNumber _x};
        if (count _idParts == 2) then {_pylonIds pushBack _idParts};
    };
    if (_assignedPath in _paths) then {
        if (_magazine != "") then {
            _magazineTotals set [_magazine, (_magazineTotals getOrDefault [_magazine, 0]) + _rounds];
        };
        private _magConfig = configFile >> "CfgMagazines" >> _magazine;
        private _label = getText (_magConfig >> "displayName");
        _pylons pushBack [_index, _pylon select [0, 40], _magazine select [0, 100],
            _label select [0, 80], _rounds, getNumber (_magConfig >> "count")];
    };
} forEach (getAllPylonsInfo _vehicle);
{
    _x params ["_magazine", "_assignedPath", "_rounds", "_magazineId", "_creator"];
    // Pylon magazines can also be listed under their assigned turret.
    if (_magazine != "" && {_assignedPath in _paths} && {!([_creator, _magazineId] in _pylonIds)}) then {
        _magazineTotals set [_magazine, (_magazineTotals getOrDefault [_magazine, 0]) + _rounds];
    };
} forEach (magazinesAllTurrets _vehicle);
private _ammo = [];
{
    private _label = getText (configFile >> "CfgMagazines" >> _x >> "displayName");
    _ammo pushBack [_x select [0, 100], _label select [0, 80], _y];
} forEach _magazineTotals;

private _altitude = [];
if (_driving && {_isAircraft}) then {
    private _config = configOf _vehicle;
    private _position = getPosASL _vehicle;
    private _seaLevel = _position select 2;
    _altitude pushBack round _seaLevel;
    private _height = _seaLevel - (0 max (getTerrainHeightASL _position));
    (velocity _vehicle) params ["_east", "_north", "_up"];
    private _groundSpeed = round (3.6 * sqrt (_east * _east + _north * _north));
    (_vehicle call BIS_fnc_getPitchBank) params ["_pitch", "_bank"];
    private _gear = [];
    if (getNumber (_config >> "gearRetracting") > 0) then {
        private _phase = _vehicle animationSourcePhase "gear";
        if (_phase >= 0 && {_phase <= 1}) then {_gear pushBack round (100 * (1 - _phase))};
    };
    private _flaps = [];
    if (getNumber (_config >> "flaps") > 0) then {
        private _phase = _vehicle animationSourcePhase "flap";
        if (_phase >= 0 && {_phase <= 1}) then {_flaps pushBack round (100 * _phase)};
    };
    private _radar = [];
    if ((listVehicleSensors _vehicle) findIf {(_x select 1) isEqualTo "ActiveRadarSensorComponent"} >= 0) then {
        _radar pushBack (isVehicleRadarOn _vehicle);
    };
    private _hover = [];
    if (_vehicle isKindOf "Helicopter") then {_hover pushBack (isAutoHoverOn _vehicle)};
    private _cargo = getSlingLoad _vehicle;
    private _sling = if (isNull _cargo) then {""} else {
        private _label = getText (configOf _cargo >> "displayName");
        if (_label != "") then {_label select [0, 80]} else {typeOf _cargo}
    };
    private _flight = [
        round _height, _groundSpeed, round (10 * _up) / 10, (round (getDir _vehicle)) mod 360,
        _vehicle call ODIN_fnc_vehicleCourse, round _pitch, round _bank,
        _gear, _flaps, _radar, isLightOn _vehicle, isCollisionLightOn _vehicle, _hover, _sling, count _pylons
    ];
    diag_log format ["ODIN VEHICLE %1 %2", ODIN_sessionId, [_stamp, _playerId, _vehicleId, "flight", _flight]];
};
if (_driving) then {
    private _status = [
        round (1000 * (fuel _vehicle)) / 10,
        round (1000 * ((damage _vehicle) min 1)) / 10,
        round (abs (speed _vehicle)),
        isEngineOn _vehicle, canMove _vehicle,
        count ((crew _vehicle) select {alive _x}), _altitude, _partCount, count _ammo
    ];
    diag_log format ["ODIN VEHICLE %1 %2", ODIN_sessionId, [_stamp, _playerId, _vehicleId, "status", _status]];
} else {
    private _weapon = _vehicle currentWeaponTurret _turretPath;
    private _label = getText (configFile >> "CfgWeapons" >> _weapon >> "displayName");
    if (_label isEqualTo "") then {_label = _weapon};
    private _turret = [count _ammo, count _pylons, _label select [0, 80]];
    diag_log format ["ODIN VEHICLE %1 %2", ODIN_sessionId, [_stamp, _playerId, _vehicleId, "turret", _turret]];
};

{
    _x params ["_kind", "_rows"];
    private _batch = [];
    private _length = 0;
    {
        // Leave room for the session, player and vehicle identifiers in the RPT line.
        private _size = count (toArray (str _x)) + 8;
        if (_length + _size > 600 && {!(_batch isEqualTo [])}) then {
            diag_log format ["ODIN VEHICLE %1 %2", ODIN_sessionId, [_stamp, _playerId, _vehicleId, _kind, _batch]];
            _batch = [];
            _length = 0;
        };
        _batch pushBack _x;
        _length = _length + _size;
    } forEach _rows;
    if !(_batch isEqualTo []) then {
        diag_log format ["ODIN VEHICLE %1 %2", ODIN_sessionId, [_stamp, _playerId, _vehicleId, _kind, _batch]];
    };
} forEach [["parts", _parts], ["ammo", _ammo], ["pylons", _pylons]];
