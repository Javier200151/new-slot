params ["_observer"];
private _uid = getPlayerUID _observer;
if (_uid isEqualTo "") exitWith {};
private _id = ODIN_playerIds getOrDefault [_uid, count ODIN_playerIds + 1, true];
private _eye = eyePos _observer;
private _direction = eyeDirection _observer;
private _observerVehicle = vehicle _observer;
private _unconscious = (_observer getVariable ["ACE_isUnconscious", false]) || {lifeState _observer == "INCAPACITATED"};
private _contacts = [];
private _stamp = diag_tickTime - ODIN_startedAt;
if (!_unconscious) then {
{
    private _entity = _x;
    if (!isNull _entity && {_entity != _observer} && {!isPlayer _entity}) then {
        private _isPerson = _entity isKindOf "CAManBase";
        private _target = if (_isPerson) then {eyePos _entity} else {getPosASLVisual _entity vectorAdd [0, 0, 0.25]};
        private _offset = _target vectorDiff _eye;
        private _distance = vectorMagnitude _offset;
        if (_distance > 0 && {_distance <= 850} &&
            {_direction vectorDotProduct (vectorNormalized _offset) >= 0.5} &&
            {[_observerVehicle, "VIEW", vehicle _entity] checkVisibility [_eye, _target] > 0.5 ||
                {_isPerson && {[_observerVehicle, "VIEW", vehicle _entity] checkVisibility [_eye, aimPos _entity] > 0.5}}}) then {
            private _kind = if (_isPerson) then {"ai"} else {
                if ((crew _entity) findIf {alive _x} < 0) then {"emptyVehicle"} else {"vehicle"}
            };
            private _relation = [_observer, _entity] call ODIN_fnc_relation;
            private _labels = if (_kind in ["vehicle", "emptyVehicle"]) then {
                (_entity call ODIN_fnc_vehicleDetails) select [1, 2]
            } else {["", ""]};
            private _contact = [
                _entity call ODIN_fnc_contactId, typeOf _entity, _kind, getPosASL _entity,
                alive _entity, _relation == "hostile", _labels select 0, _labels select 1, _relation, round (getDir _entity)
            ];
            if (!_isPerson) then {_contact pushBack (_entity call ODIN_fnc_vehicleCourse)};
            _contacts pushBack _contact;
        };
    };
} forEach ODIN_candidates;
};


// A polar grid records representative ground-level sight lines independently of contacts.
private _visibility = "";
if (!_unconscious) then {
    private _heading = (_direction select 0) atan2 (_direction select 1);
    private _bits = [];
    for "_sector" from 0 to 23 do {
        private _bearing = _heading - 60 + (_sector + 0.5) * 5;
        private _dx = sin _bearing;
        private _dy = cos _bearing;
        for "_ring" from 0 to 9 do {
            private _range = (_ring + 0.5) * 85;
            private _point = [(_eye select 0) + _dx * _range, (_eye select 1) + _dy * _range];
            private _target = _point + [1.7 + (0 max (getTerrainHeightASL _point))];
            private _clear = [_observerVehicle, "VIEW", objNull] checkVisibility [_eye, _target] > 0.5;
            _bits pushBack ([48,49] select _clear);
        };
    };
    _visibility = toString _bits;
};

private _loadout = getUnitLoadout _observer;
private _reserve = magazinesAmmoFull _observer select {!(_x select 2)};
private _describeAmmo = {
    params ["_weapon", "_muzzles", "_loaded"];
    private _compatible = [];
    {_compatible append (compatibleMagazines [_weapon, _x])} forEach _muzzles;
    if (count _loaded >= 2) then {_compatible pushBackUnique (_loaded select 0)};
    private _rounds = 0;
    private _count = 0;
    {
        if ((_x select 0) in _compatible) then {
            _rounds = _rounds + (_x select 1);
            _count = _count + 1;
        };
    } forEach _reserve;
    format ["%1 cargados / %2 en reserva (%3 carg.)", _loaded param [1, 0], _rounds, _count]
};
private _gear = [];
{
    _x params ["_index", "_name", "_ammoLabel"];
    private _slot = _loadout param [_index, []];
    private _weapon = _slot param [0, ""];
    if (_weapon != "") then {
        private _config = configFile >> "CfgWeapons" >> _weapon;
        private _label = getText (_config >> "displayName");
        if (_label == "") then {_label = _weapon};
        _gear pushBack (_name + (_label select [0,80]));
        _gear pushBack (_ammoLabel + ([_weapon, ["this"], _slot param [4, []]] call _describeAmmo));
        if (_index == 0) then {
            private _secondaryMuzzles = getArray (_config >> "muzzles") select {toLower _x != "this"};
            if !(_secondaryMuzzles isEqualTo []) then {
                _gear pushBack ("Lanzagranadas: " + ([_weapon, _secondaryMuzzles, _slot param [5, []]] call _describeAmmo));
            };
        };
    };
} forEach [
    [0, "Principal: ", "Municion principal: "],
    [2, "Secundaria: ", "Municion secundaria: "],
    [1, "Lanzador: ", "Municion lanzador: "]
];

private _medical = [
    if (_unconscious) then {"Inconsciente"} else {"Consciente"},
    -1, [], [], [], []
];
if (isClass (configFile >> "CfgPatches" >> "ace_medical_engine")) then {
    private _open = _observer getVariable ["ace_medical_openWounds", createHashMap];
    private _bandaged = _observer getVariable ["ace_medical_bandagedWounds", createHashMap];
    private _stitched = _observer getVariable ["ace_medical_stitchedWounds", createHashMap];
    if (_open isEqualType createHashMap && {_bandaged isEqualType createHashMap} && {_stitched isEqualType createHashMap}) then {
        private _zones = [];
        private _inventory = createHashMap;
        {
            private _part = _x;
            private _openCount = 0;
            private _severity = 0;
            {
                _x params ["_class", "_count"];
                if (_count > 0) then {
                    _openCount = _openCount + _count;
                    _severity = _severity max (1 + ((_class mod 10) min 2));
                };
            } forEach (_open getOrDefault [_part, []]);
            _zones pushBack [ceil (_openCount - 0.0001), _severity];
            {
                {
                    _x params ["_class", "_count"];
                    if (_count > 0) then {
                        private _key = format ["%1:%2", _part, _class];
                        _inventory set [_key, (_inventory getOrDefault [_key, 0]) + _count];
                    };
                } forEach (_x getOrDefault [_part, []]);
            } forEach [_open, _bandaged, _stitched];
        } forEach ["head", "body", "rightarm", "leftarm", "rightleg", "leftleg"];
        private _state = ODIN_wounds getOrDefault [_uid, [objNull, createHashMap, 0]];
        _state params ["_unit", "_previous", "_sum"];
        if (_unit != _observer) then {_previous = createHashMap};
        {
            private _delta = _y - (_previous getOrDefault [_x, 0]);
            if (_delta > 0.001) then {_sum = _sum + _delta};
        } forEach _inventory;
        ODIN_wounds set [_uid, [_observer, _inventory, _sum]];
        _medical append [_zones, floor (_sum + 0.01)];
    };
};

private _playerVehicle = [];
private _isDriver = false;
private _gunnerStation = [];
private _turretPath = [];
if (_observerVehicle != _observer) then {
    (_observerVehicle call ODIN_fnc_vehicleDetails) params ["_class", "_type", "_label"];
    private _controller = if (_observerVehicle isKindOf "Air") then {
        currentPilot _observerVehicle
    } else {
        objNull
    };
    if (isNull _controller) then {_controller = driver _observerVehicle};
    _isDriver = _controller isEqualTo _observer;
    _turretPath = _observerVehicle unitTurret _observer;
    if (!_isDriver && {(_turretPath param [0, -1]) >= 0}
        && {(_observerVehicle turretUnit _turretPath) isEqualTo _observer}
        && {(_observerVehicle weaponsTurret _turretPath) isNotEqualTo []}) then {
        private _turretConfig = [_observerVehicle, _turretPath] call BIS_fnc_turretConfig;
        private _seatName = getText (_turretConfig >> "gunnerName");
        _gunnerStation = ["gunner", _seatName select [0, 64], _turretPath];
    };
    _playerVehicle = [
        _observerVehicle call ODIN_fnc_contactId, _class, _type, round (getDir _observerVehicle),
        _isDriver, getPosASL _observerVehicle, _label, _observerVehicle call ODIN_fnc_vehicleCourse, _gunnerStation
    ];
};

// Keep each line below the RPT logger's truncation threshold.
diag_log format ["ODIN PLAYER %1 %2", ODIN_sessionId, [
    _stamp, _id, name _observer, groupId (group _observer), getPosASL _observer, _direction, [], [], _medical, _visibility, _playerVehicle
]];
diag_log format ["ODIN DETAIL %1 %2", ODIN_sessionId, [_stamp, _id, _gear]];
if (_isDriver || {_gunnerStation isNotEqualTo []}) then {
    [_observerVehicle, _stamp, _id, _playerVehicle select 0, _isDriver, _turretPath] call ODIN_fnc_recordVehicle;
};
if (isClass (configFile >> "CfgPatches" >> "ace_medical_engine")) then {
    diag_log format ["ODIN MEDICAL %1 %2", ODIN_sessionId, [_stamp, _id, [_observer] call ODIN_fnc_medical]];
};
private _batch = [];
private _length = 0;
{
    private _size = (count (toArray (str _x))) + 8;
    if (_length + _size > 700 && {!(_batch isEqualTo [])}) then {
        diag_log format ["ODIN CONTACTS %1 %2", ODIN_sessionId, [_stamp, _id, _batch]];
        _batch = [];
        _length = 0;
    };
    _batch pushBack _x;
    _length = _length + _size;
} forEach _contacts;
if !(_batch isEqualTo []) then {
    diag_log format ["ODIN CONTACTS %1 %2", ODIN_sessionId, [_stamp, _id, _batch]];
};
