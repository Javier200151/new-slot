/*
 * Server-only global telemetry. This is supplementary to ODIN CONTACTS.
 * We emit state changes only, not a full map on every tick; each batch stays
 * comfortably below the Arma RPT diag_log line limit.
 * No checkVisibility, reveal or AI simulation changes are performed.
 */
if (!isServer || {ODIN_sessionId isEqualTo ""}) exitWith {};
private _stamp = diag_tickTime - ODIN_startedAt;
private _humans = allPlayers select {isPlayer _x && {!(_x isKindOf "HeadlessClient_F")}};
private _friendlySide = if (_humans isEqualTo []) then {west} else {side (group (_humans select 0))};
private _current = createHashMap;
private _changed = [];
{
    private _entity = _x;
    if (!isNull _entity && {!(isPlayer _entity)} && {
        _entity isKindOf "CAManBase" || {_entity isKindOf "LandVehicle"} ||
        {_entity isKindOf "Air"} || {_entity isKindOf "Ship"}
    }) then {
        private _id = _entity call ODIN_fnc_contactId;
        private _person = _entity isKindOf "CAManBase";
        private _kind = if (_person) then {"ai"} else {
            if ((crew _entity) findIf {alive _x} < 0) then {"emptyVehicle"} else {"vehicle"}
        };
        private _pos = getPosASL _entity;
        private _alive = alive _entity;
        private _otherSide = if (_person) then {side (group _entity)} else {
            private _commander = effectiveCommander _entity;
            if (isNull _commander) then {side _entity} else {side (group _commander)}
        };
        private _relation = if (_otherSide == civilian) then {"civilian"} else {
            if !(_otherSide in [west,east,independent]) then {"unknown"} else {
                if (_friendlySide getFriend _otherSide < 0.6) then {"hostile"} else {"friendly"}
            }
        };
        private _old = ODIN_globalRows getOrDefault [_id, []];
        // Remember the faction of a wreck even if its surviving crew left it.
        if (_relation == "unknown" && {_old isNotEqualTo []}) then {_relation = _old param [8,"unknown"]};
        private _class = typeOf _entity;
        private _type = "";
        private _label = "";
        private _course = -1;
        if (!_person) then {
            private _details = _entity call ODIN_fnc_vehicleDetails;
            _type = _details param [1,""];
            _label = _details param [2,""];
            _course = _entity call ODIN_fnc_vehicleCourse;
        };
        private _heading = round (getDir _entity);
        private _row = [_id,_class,_kind,_pos,_alive,_relation=="hostile",_type,_label,_relation,_heading,_course];
        _current set [_id,_row];
        private _positionChanged = _old isEqualTo [] || {(_pos distance (_old select 3)) >= 1.5};
        private _otherChanged = _old isEqualTo [] || {
            _kind != (_old select 2) || {_alive != (_old select 4)} ||
            {_relation != (_old select 8)} ||
            {abs (_heading - (_old select 9)) > 8 && {abs (_heading - (_old select 9)) < 352}}
        };
        if (_positionChanged || {_otherChanged}) then {_changed pushBack _row};
    };
} forEach ODIN_candidates;
// Disappearing objects are explicitly retired, so icons never linger forever.
{
    if !(_x in _current) then {
        _changed pushBack [_x,"","removed",[0,0],false,false,"","","unknown",0,-1];
    };
} forEach (keys ODIN_globalRows);
ODIN_globalRows = _current;
private _batch = [];
private _length = 0;
{
    private _size = count (toArray (str _x)) + 8;
    if (_length + _size > 660 && {!(_batch isEqualTo [])}) then {
        diag_log format ["ODIN GLOBAL %1 %2", ODIN_sessionId, [_stamp,_batch]];
        _batch = [];
        _length = 0;
    };
    _batch pushBack _x;
    _length = _length + _size;
} forEach _changed;
if !(_batch isEqualTo []) then {
    diag_log format ["ODIN GLOBAL %1 %2", ODIN_sessionId, [_stamp,_batch]];
};
