params ["_name", ["_channel", -2]];

private _shape = markerShape _name;
if !(_shape in ["ICON", "RECTANGLE", "ELLIPSE", "POLYLINE"]) exitWith {[]};
private _type = markerType _name;
if (_shape == "ICON" && {_type in ["", "Empty"]}) exitWith {[]};
private _path = if (_shape == "POLYLINE") then {markerPolyline _name} else {[]};
if (_shape == "POLYLINE" && {count _path < 4}) exitWith {[]};

if (_channel == -2) then {_channel = markerChannel _name};
if (_channel == -1 && {(_name select [0, 15]) == "_USER_DEFINED #"}) then {
    private _parts = (_name select [15]) splitString "/";
    if (count _parts >= 3) then {_channel = parseNumber (_parts select 2)};
};
private _class = markerColor _name;
private _rgba = getArray (configFile >> "CfgMarkerColors" >> _class >> "color");
private _color = if (count _rgba == 4 && {_rgba findIf {!(_x isEqualType 0)} < 0}) then {_rgba} else {_class select [0, 80]};
private _title = toString ((toArray ((markerText _name) select [0, 96])) apply {if (_x < 32) then {32} else {_x}});
private _style = [
    _channel, _shape, (markerPos _name) select [0, 2], markerSize _name,
    markerDir _name, _color, markerAlpha _name, _title,
    _type select [0, 60], (markerBrush _name) select [0, 36]
];
[_style, _path]
