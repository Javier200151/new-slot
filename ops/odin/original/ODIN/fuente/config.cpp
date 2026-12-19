class CfgPatches
{
    class ODIN_Recorder
    {
        name = "ODIN Recorder";
        requiredVersion = 2.10;
        requiredAddons[] = {"A3_Functions_F"};
        units[] = {};
        weapons[] = {};
    };
};

class CfgFunctions
{
    class ODIN
    {
        class Recorder
        {
            file = "\odin\functions";
            class recorder {postInit = 1;};
            class launchPolicy {};
            class startRecording {};
            class sample {};
            class sampleGlobal {};
            class globalDeath {};
            class recordVehicle {};
            class markerData {};
            class emitMarker {};
            class recordMarker {};
            class installMarkers {};
            class receiveMarkers {};
            class clearMarkerPeer {};
            class medical {};
            class installCombat {};
            class watchCombat {};
            class watchOrdnance {};
            class reportCombat {};
            class receiveCombat {};
        };
    };
};
