.assembly extern mscorlib {}
.assembly odin_launch {}
.module odin_launch_x64.dll
.corflags 0x00000000
.mresource private 'odin_launch_core.dll' {}

.class private abstract sealed auto ansi OdinBridge extends [mscorlib]System.Object
{
    .field private static initonly class [mscorlib]System.Action`3<native int, int32, native int> Handler

    .method private static specialname rtspecialname void .cctor() cil managed
    {
        .maxstack 3
        .locals init ([0] class [mscorlib]System.IO.Stream V_0,
                      [1] class [mscorlib]System.Reflection.MethodInfo V_1)

        // Embed the managed implementation so Arma only has to load one DLL.
        call class [mscorlib]System.Reflection.Assembly [mscorlib]System.Reflection.Assembly::GetExecutingAssembly()
        ldstr "odin_launch_core.dll"
        callvirt instance class [mscorlib]System.IO.Stream [mscorlib]System.Reflection.Assembly::GetManifestResourceStream(string)
        stloc.0
        ldloc.0
        newobj instance void [mscorlib]System.IO.BinaryReader::.ctor(class [mscorlib]System.IO.Stream)
        ldloc.0
        callvirt instance int64 [mscorlib]System.IO.Stream::get_Length()
        conv.i4
        callvirt instance uint8[] [mscorlib]System.IO.BinaryReader::ReadBytes(int32)
        call class [mscorlib]System.Reflection.Assembly [mscorlib]System.Reflection.Assembly::Load(uint8[])
        ldstr "OdinLaunchPolicy"
        callvirt instance class [mscorlib]System.Type [mscorlib]System.Reflection.Assembly::GetType(string)
        ldstr "Read"
        callvirt instance class [mscorlib]System.Reflection.MethodInfo [mscorlib]System.Type::GetMethod(string)
        stloc.1
        ldloc.0
        callvirt instance void [mscorlib]System.IO.Stream::Dispose()

        ldtoken class [mscorlib]System.Action`3<native int, int32, native int>
        call class [mscorlib]System.Type [mscorlib]System.Type::GetTypeFromHandle(valuetype [mscorlib]System.RuntimeTypeHandle)
        ldloc.1
        call class [mscorlib]System.Delegate [mscorlib]System.Delegate::CreateDelegate(class [mscorlib]System.Type, class [mscorlib]System.Reflection.MethodInfo)
        castclass class [mscorlib]System.Action`3<native int, int32, native int>
        stsfld class [mscorlib]System.Action`3<native int, int32, native int> OdinBridge::Handler
        ret
    }

    .method public static void Read(native int outputPtr, int32 outputSize, native int inputPtr) cil managed
    {
        .maxstack 4
        ldsfld class [mscorlib]System.Action`3<native int, int32, native int> OdinBridge::Handler
        ldarg.0
        ldarg.1
        ldarg.2
        callvirt instance void class [mscorlib]System.Action`3<native int, int32, native int>::Invoke(!0, !1, !2)
        ret
    }
}

.method public static void modopt([mscorlib]System.Runtime.CompilerServices.CallConvStdcall)
RVExtension(native int outputPtr, int32 outputSize, native int inputPtr) cil managed
{
    .export [1] as RVExtension
    .maxstack 3
    ldarg.1
    ldc.i4.0
    ble.s Done
    ldarg.0
    brfalse.s Done
    .try
    {
        ldarg.0
        ldarg.1
        ldarg.2
        call void OdinBridge::Read(native int, int32, native int)
        leave.s Done
    }
    catch [mscorlib]System.Exception
    {
        pop
        ldarg.0
        ldc.i4.0
        call void [mscorlib]System.Runtime.InteropServices.Marshal::WriteByte(native int, uint8)
        leave.s Done
    }
Done:
    ret
}

.method public static void modopt([mscorlib]System.Runtime.CompilerServices.CallConvStdcall)
RVExtensionVersion(native int outputPtr, int32 outputSize) cil managed
{
    .export [2] as RVExtensionVersion
    .maxstack 3
    ldarg.0
    ldarg.1
    ldc.i4.0
    conv.i
    call void modopt([mscorlib]System.Runtime.CompilerServices.CallConvStdcall) RVExtension(native int, int32, native int)
    ret
}
