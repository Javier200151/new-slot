using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.Net;
using System.Net.Http;
using System.Net.Http.Headers;
using System.Runtime.InteropServices;
using System.Security.Authentication;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Threading.Tasks;
using System.Web.Script.Serialization;

public static class OdinLaunchPolicy
{
    private const int BodyLimit = 4096;
    private static readonly UTF8Encoding Utf8 = new UTF8Encoding(false, true);
    private static readonly object Sync = new object();
    private static Pending active;
    private static readonly HttpClient Client = new HttpClient(new HttpClientHandler
    {
        AllowAutoRedirect = false,
        UseCookies = false,
        SslProtocols = SslProtocols.Tls12
    });

    private sealed class Pending
    {
        internal readonly string Id = Guid.NewGuid().ToString("D");
        internal readonly CancellationTokenSource Cancellation = new CancellationTokenSource(TimeSpan.FromSeconds(5));
        internal volatile string Result = "pending";
    }

    public static void Read(IntPtr output, int size, IntPtr input)
    {
        string reply;
        try
        {
            if (input == IntPtr.Zero)
            {
                reply = "ODIN Launch Policy 1.0";
            }
            else
            {
                int length = 0;
                while (length < BodyLimit && Marshal.ReadByte(input, length) != 0) length++;
                if (length == BodyLimit) throw new InvalidDataException();
                var bytes = new byte[length];
                Marshal.Copy(input, bytes, 0, length);
                reply = Dispatch(Utf8.GetString(bytes));
            }
        }
        catch (Exception)
        {
            reply = "invalid " + Fallback();
        }

        byte[] result = Encoding.ASCII.GetBytes(reply);
        int count = Math.Min(result.Length, size - 1);
        Marshal.Copy(result, 0, output, count);
        Marshal.WriteByte(output, count, 0);
    }

    private static string Dispatch(string command)
    {
        if (command.StartsWith("poll ", StringComparison.Ordinal))
        {
            lock (Sync)
            {
                return active != null && command.Substring(5) == active.Id ? active.Result : "failed";
            }
        }

        string fallback = Fallback();
        string url = Environment.GetEnvironmentVariable("ODIN_LAUNCH_URL");
        string token = Environment.GetEnvironmentVariable("ODIN_LAUNCH_TOKEN");
        string server = Environment.GetEnvironmentVariable("ODIN_LAUNCH_SERVER_ID");
        if (string.IsNullOrEmpty(url) && string.IsNullOrEmpty(token) && string.IsNullOrEmpty(server))
            return "unconfigured";

        string[] fields = command.Split('\n');
        Uri endpoint;
        if (fields.Length != 5 || fields[0] != "start"
            || !Uri.TryCreate(url, UriKind.Absolute, out endpoint) || endpoint.Scheme != Uri.UriSchemeHttps
            || endpoint.UserInfo.Length != 0 || endpoint.Fragment.Length != 0 || endpoint.Query.Length != 0
            || !Regex.IsMatch(token ?? "", @"\A[A-Za-z0-9._~+/-]{32,512}={0,2}\z")
            || !Regex.IsMatch(server ?? "", @"\A[A-Za-z0-9._-]{1,80}\z"))
            return "invalid " + fallback;

        string profile = Environment.GetEnvironmentVariable("ODIN_LAUNCH_PROFILE") ?? fields[1];
        if (!IsLabel(profile, 160, false) || !IsLabel(fields[2], 255, false)
            || !IsLabel(fields[3], 255, true) || !IsLabel(fields[4], 100, false))
            return "invalid " + fallback;

        var pending = new Pending();
        var payload = new Dictionary<string, object>
        {
            { "instance_id", pending.Id },
            { "server_id", server },
            { "profile", profile },
            { "mission_name", fields[2] },
            { "mission_source", fields[3] },
            { "world_name", fields[4] },
            { "observed_at", DateTime.UtcNow.ToString("o", CultureInfo.InvariantCulture) }
        };

        lock (Sync)
        {
            active = pending;
        }
        Task.Run(async delegate
        {
            using (pending.Cancellation)
            {
                pending.Result = await Resolve(Client, endpoint, token, payload, pending.Cancellation.Token)
                    .ConfigureAwait(false);
            }
        });
        return "pending " + pending.Id + " " + fallback;
    }

    private static bool IsLabel(string value, int limit, bool emptyAllowed)
    {
        return (emptyAllowed || !string.IsNullOrWhiteSpace(value)) && value.Length <= limit
            && !Array.Exists(value.ToCharArray(), char.IsControl);
    }

    private static string Fallback()
    {
        return string.Equals(Environment.GetEnvironmentVariable("ODIN_LAUNCH_ON_ERROR"), "skip", StringComparison.OrdinalIgnoreCase)
            ? "skip" : "record";
    }

    internal static async Task<string> Resolve(HttpClient client, Uri endpoint, string token,
        Dictionary<string, object> payload, CancellationToken cancellation)
    {
        try
        {
            var json = new JavaScriptSerializer { MaxJsonLength = BodyLimit, RecursionLimit = 8 };
            using (var request = new HttpRequestMessage(HttpMethod.Post, endpoint))
            {
                request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", token);
                request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
                request.Content = new StringContent(json.Serialize(payload), Utf8, "application/json");
                using (HttpResponseMessage response = await client.SendAsync(request, HttpCompletionOption.ResponseHeadersRead, cancellation)
                    .ConfigureAwait(false))
                {
                    if (response.StatusCode == HttpStatusCode.NoContent) return "unmanaged";
                    var type = response.Content == null ? null : response.Content.Headers.ContentType;
                    if (response.StatusCode != HttpStatusCode.OK || type == null
                        || !string.Equals(type.MediaType, "application/json", StringComparison.OrdinalIgnoreCase))
                        return "failed";

                    using (Stream stream = await response.Content.ReadAsStreamAsync().ConfigureAwait(false))
                    {
                        var bytes = new byte[BodyLimit + 1];
                        int size = 0;
                        while (size < bytes.Length)
                        {
                            int count = await stream.ReadAsync(bytes, size, bytes.Length - size, cancellation).ConfigureAwait(false);
                            if (count == 0) break;
                            size += count;
                        }
                        if (size > BodyLimit) return "failed";
                        var data = json.DeserializeObject(Utf8.GetString(bytes, 0, size)) as Dictionary<string, object>;
                        object instance, launch, enabled;
                        Guid id;
                        if (data == null || !data.TryGetValue("instance_id", out instance)
                            || !string.Equals(instance as string, (string)payload["instance_id"], StringComparison.Ordinal)
                            || !data.TryGetValue("launch_id", out launch) || !Guid.TryParseExact(launch as string, "D", out id) || id == Guid.Empty
                            || !data.TryGetValue("enabled", out enabled) || !(enabled is bool))
                            return "failed";
                        return ((bool)enabled ? "record " : "skip ") + id.ToString("D");
                    }
                }
            }
        }
        catch (Exception)
        {
            // Return a fixed status across the extension boundary. No credentials or response body enter the RPT.
            return "failed";
        }
    }
}
