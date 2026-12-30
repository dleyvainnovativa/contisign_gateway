using System.Runtime.Versioning;
using System.Text.Json;
using ContiSign.Agent.Api;
using ContiSign.Agent.Configuration;
using ContiSign.Agent.Security;
using Microsoft.Extensions.Options;

namespace ContiSign.Agent.Services;

/// <summary>
/// Holds the current RemoteConfig and keeps an encrypted local cache of the last
/// valid one, so the agent keeps working (with its last-known folders/intervals)
/// if the server is unreachable at startup.
/// </summary>
[SupportedOSPlatform("windows")]
public sealed class ConfigService
{
    private readonly DpapiProtector _protector;
    private readonly GatewayClient _api;
    private readonly AgentOptions _opts;
    private readonly string _cachePath;
    private readonly object _gate = new();

    public RemoteConfig Current { get; private set; } = new();

    public ConfigService(DpapiProtector protector, GatewayClient api, IOptions<AgentOptions> options)
    {
        _protector = protector;
        _api = api;
        _opts = options.Value;
        _cachePath = Path.Combine(_opts.DataDirectory, "config.bin");
        LoadCache();
    }

    public void Set(RemoteConfig config)
    {
        lock (_gate)
        {
            Current = config;
            try
            {
                File.WriteAllBytes(_cachePath, _protector.Protect(JsonSerializer.Serialize(config)));
            }
            catch { /* cache is best-effort */ }
        }
    }

    /// <summary>Fetch the full config from the server (on version change / startup).</summary>
    public async Task RefreshAsync(CancellationToken ct)
    {
        var fresh = await _api.GetConfigurationAsync(ct);
        if (fresh is not null) Set(fresh);
    }

    public int Version => Current.ConfigVersion;

    public string? PendingFolder => Current.Folders.Pending;
    public string? ProcessingFolder => Current.Folders.Processing;
    public string? SuccessfulFolder => Current.Folders.Successful;
    public string? ErrorFolder => Current.Folders.Error;

    public int ScanSeconds => Nz(Current.Intervals.ScanSeconds, _opts.ScanIntervalSeconds);
    public int StatusSeconds => Nz(Current.Intervals.StatusCheckSeconds, _opts.StatusCheckIntervalSeconds);
    public int HeartbeatSeconds => Nz(Current.Intervals.HeartbeatSeconds, _opts.HeartbeatIntervalSeconds);
    public int MaxConcurrentSubmissions => Nz(Current.Limits.MaxConcurrentSubmissions, _opts.MaxConcurrentSubmissions);

    public bool FoldersAccessible()
    {
        foreach (var f in new[] { PendingFolder, ProcessingFolder, SuccessfulFolder, ErrorFolder })
            if (!string.IsNullOrEmpty(f) && !Directory.Exists(f)) return false;
        return true;
    }

    private void LoadCache()
    {
        try
        {
            if (!File.Exists(_cachePath)) return;
            var json = _protector.Unprotect(File.ReadAllBytes(_cachePath));
            Current = JsonSerializer.Deserialize<RemoteConfig>(json) ?? new RemoteConfig();
        }
        catch { Current = new RemoteConfig(); }
    }

    private static int Nz(int value, int fallback) => value > 0 ? value : fallback;
}
