params ["_marker", ["_creator", objNull], ["_createdChannel", -2]];

private _identity = ODIN_mapMarkers getOrDefault [_marker, []];
if (_identity isEqualTo []) then {
    private _userMarker = (_marker select [0, 15]) == "_USER_DEFINED #";
    if (isNull _creator && {_userMarker}) then {
        private _ownerId = ((_marker select [15]) splitString "/") param [0, ""];
        private _index = allPlayers findIf {getPlayerID _x == _ownerId};
        if (_index >= 0) then {_creator = allPlayers select _index};
    };
    private _uid = if (isNull _creator) then {""} else {getPlayerUID _creator};
    if (_uid != "" || {_userMarker}) then {
        ODIN_mapMarkerSequence = ODIN_mapMarkerSequence + 1;
        private _group = if (isNull _creator) then {grpNull} else {group _creator};
        private _vehicle = if (isNull _creator) then {objNull} else {vehicle _creator};
        _identity = [ODIN_mapMarkerSequence, _uid, side _group, _group, _vehicle];
        ODIN_mapMarkers set [_marker, _identity];
    };
};
if (ODIN_sessionId == "" || {_identity isEqualTo []}) exitWith {};

_identity params ["_id", "_uid", "_side", "_group", "_vehicle"];
private _channel = if (_createdChannel >= -1) then {_createdChannel} else {markerChannel _marker};
if (_channel > 0 && {_uid == ""}) exitWith {};
private _shape = markerShape _marker;
if !(_shape in ["ICON", "RECTANGLE", "ELLIPSE", "POLYLINE"]) exitWith {};
private _polyline = if (_shape == "POLYLINE") then {markerPolyline _marker} else {[]};
if (_shape == "POLYLINE" && {count _polyline < 4}) exitWith {};

private _author = if (_uid != "") then {ODIN_playerIds getOrDefault [_uid, count ODIN_playerIds + 1, true]} else {0};
private _viewers = [];
if (_channel > 0) then {
    if (_author > 0) then {_viewers pushBack _author};
    private _members = switch (_channel) do {
        case 1: {allPlayers select {side (group _x) == _side}};
        case 2: {allPlayers select {side (group _x) == _side && {leader (group _x) == _x}}};
        case 3: {units _group};
        case 4: {if (isNull _vehicle || {_vehicle isKindOf "CAManBase"}) then {[]} else {crew _vehicle}};
        default {
            private _radioId = if (_channel >= 6 && {_channel <= 15}) then {_channel - 5} else {
                if (_channel >= 26 && {_channel <= 65}) then {_channel - 15} else {0}
            };
            if (_radioId == 0) then {[]} else {
                private _radio = radioChannelInfo _radioId;
                if (_radio param [5, false]) then {_radio param [3, []]} else {[]}
            }
        };
    };
    {
        private _viewer = _x call ODIN_fnc_playerId;
        if (_viewer > 0) then {_viewers pushBackUnique _viewer};
    } forEach _members;
    _viewers sort true;
};

private _class = markerColor _marker;
private _rgba = getArray (configFile >> "CfgMarkerColors" >> _class >> "color");
private _color = if (count _rgba == 4 && {_rgba findIf {!(_x isEqualType 0)} < 0}) then {_rgba} else {_class select [0, 80]};
private _title = toString ((toArray ((markerText _marker) select [0, 96])) apply {if (_x < 32) then {32} else {_x}});
private _style = [
    _channel, _shape, (markerPos _marker) select [0, 2], markerSize _marker,
    markerDir _marker, _color, markerAlpha _marker, _title,
    (markerType _marker) select [0, 60], (markerBrush _marker) select [0, 36]
];
private _snapshot = [_id, _author, _style, _viewers, _polyline];
if (_snapshot isEqualTo (ODIN_mapMarkerSnapshots getOrDefault [_marker, []])) exitWith {};
ODIN_mapMarkerSnapshots set [_marker, _snapshot];

private _stamp = diag_tickTime - ODIN_startedAt;
private _emit = {
    diag_log format ["ODIN EVENT %1 %2", ODIN_sessionId, [_stamp, _author, "mapMarker", "", [], [], _this]];
};
["set", _id, _style, count _viewers, count _polyline] call _emit;
for "_offset" from 0 to (count _viewers - 1) step 60 do {
    ["scope", _id, _viewers select [_offset, 60]] call _emit;
};
for "_offset" from 0 to (count _polyline - 1) step 36 do {
    ["path", _id, _polyline select [_offset, 36]] call _emit;
};
