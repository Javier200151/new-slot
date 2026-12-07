params ["_session", "_shooter", "_shot", "_weapon", "_ammo", "_magazine", "_projectile", "_origin", "_possibleObservers", ["_released", true]];
if (!isNil {_projectile getVariable "ODIN_ordnance"}) exitWith {};
private _cfg = configFile >> "CfgAmmo" >> _ammo;
private _simulation = toLower getText (_cfg >> "simulation");
private _label = getText (configFile >> "CfgMagazines" >> _magazine >> "displayName");
if (_label == "") then {_label = getText (_cfg >> "displayName")};
if (_label == "") then {_label = _ammo};
private _name = toLower (_ammo + " " + _magazine + " " + _label);
private _hand = _weapon == "Throw";
if (_hand && {"chemlight" in _name}) exitWith {};
private _rocket = _simulation in ["shotrocket", "shotmissile"];
private _category = "";
if ("huntir" in _name) then {_category = "huntir"} else {
    if ("smoke" in _name || {"shotsmoke" in _simulation} ||
        {_ammo isKindOf ["SmokeShell", configFile >> "CfgAmmo"]}) then {_category = "smoke"} else {
        if ("shotilluminating" == _simulation || {"flare" in _name} || {"illum" in _name}) then {_category = "illum"} else {
            if ("flashbang" in _name || {"stun" in _name} || {"m84" in _name}) then {_category = "stun"} else {
                if (_rocket) then {
                    if ("_aa" in _name || {"anti-air" in _name} || {"stinger" in _name} || {"igla" in _name}) then {_category = "aaMissile"} else {
                        if (_weapon == secondaryWeapon _shooter || {"anti-tank" in _name} || {"atgm" in _name}) then {
                            _category = ["atRocket", "atMissile"] select (_simulation == "shotmissile");
                        } else {_category = ["rocket", "missile"] select (_simulation == "shotmissile")};
                    };
                } else {
                    if (_hand || {_simulation in ["shotgrenade", "shotshell", "shotsubmunitions"]}) then {
                        _category = if ("hedp" in _name) then {"hedp"} else {
                            if ("_het" in _name || {" het" in _name}) then {"het"} else {
                                if ("heat" in _name) then {"heat"} else {
                                    if ("apfsds" in _name || {"sabot" in _name}) then {"ap"} else {
                                        if ("buckshot" in _name || {"flechette" in _name}) then {"special"} else {
                                            ["he", "frag"] select _hand
                                        }
                                    }
                                }
                            }
                        };
                    };
                };
            };
        };
    };
};
if (_category == "") exitWith {};

private _tint = "white";
if (_category == "smoke") then {
    {
        _x params ["_tag", "_color"];
        if (_tag in _name) exitWith {_tint = _color};
    } forEach [["green","green"],["red","red"],["blue","blue"],["yellow","yellow"],["orange","orange"],
        ["purple","purple"],["violet","purple"],["pink","pink"],["black","black"],["m18g","green"],["m18r","red"],["m18y","yellow"],["m18p","purple"]];
};
private _source = ["weapon", "thrown"] select _hand;
if (_rocket) then {_source = ["rocket", "launcher"] select (_category in ["atRocket", "atMissile"])};
private _descriptor = [_category, _label select [0, 64], _tint, _source];
_projectile setVariable ["ODIN_ordnance", [_session, _shooter, _shot, _origin, _descriptor, _possibleObservers]];
_projectile setVariable ["ODIN_effectSent", false];
_projectile setVariable ["ODIN_launchSent", false];
if (_released) then {
    [_projectile, _origin] call ODIN_fnc_sendOrdnanceLaunch;
};

_projectile addEventHandler ["Explode", {
    params ["_projectile", "_point"];
    [_projectile, _point] call ODIN_fnc_sendOrdnance;
}];
if !(_category in ["smoke", "huntir", "illum"]) then {
    _projectile addEventHandler ["HitExplosion", {
        params ["_projectile"];
        [_projectile, getPosASL _projectile] call ODIN_fnc_sendOrdnance;
    }];
    _projectile addEventHandler ["HitPart", {
        params ["_projectile", "", "", "_point"];
        if (_point isEqualTypeArray [0,0,0] && {!(_point isEqualTo [0,0,0])}) then {
            _projectile setVariable ["ODIN_ordnanceImpact", _point];
        };
    }];
};
if (_category in ["smoke", "huntir", "illum"]) then {
    _projectile addEventHandler ["SubmunitionCreated", {
        params ["_projectile", "", "_point"];
        [_projectile, _point] call ODIN_fnc_sendOrdnance;
    }];
};

private _smoke = _category == "smoke";
private _fuse = getNumber (_cfg >> "explosionTime");
if (_smoke && {_fuse <= 0}) then {_fuse = 1.5};
if (_hand || {_smoke}) then {
    private _fallbackAt = time + ((_fuse - 0.35) max 0.2);
    _projectile setVariable ["ODIN_ordnanceFallbackAt", _fallbackAt];
    [_projectile, _smoke, time + _fuse + 0.12] spawn {
        params ["_projectile", "_smoke", "_fuseAt"];
        private _deadline = time + 30;
        while {!isNull _projectile && {!(_projectile getVariable ["ODIN_effectSent", true])} && {time <= _deadline}} do {
            private _point = getPosASL _projectile;
            if !(_point isEqualTo [0,0,0]) then {
                _projectile setVariable ["ODIN_ordnanceLast", _point];
                if (_smoke && {time >= _fuseAt}) then {[_projectile, _point, true] call ODIN_fnc_sendOrdnance};
            };
            sleep 0.08;
        };
    };
};

// Timed grenades can disappear without collision data. Use the last sampled
// position near the fuse; for other ammunition require a known impact.
_projectile addEventHandler ["Deleted", {
    params ["_projectile"];
    if (_projectile getVariable ["ODIN_effectSent", true]) exitWith {};
    private _point = _projectile getVariable ["ODIN_ordnanceImpact", []];
    if (_point isEqualTo [] && {time >= (_projectile getVariable ["ODIN_ordnanceFallbackAt", 1e10])}) then {
        _point = getPosASL _projectile;
        if (_point isEqualTo [0,0,0]) then {_point = _projectile getVariable ["ODIN_ordnanceLast", []]};
    };
    if !(_point isEqualTo []) then {[_projectile, _point, true] call ODIN_fnc_sendOrdnance};
}];
