using ContiSign.Agent.Api;
using ContiSign.Agent.Data;
using ContiSign.Agent.Security;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;

namespace ContiSign.Agent.Services;

/// <summary>
/// Periodically reports status to the Gateway and applies the control response:
/// enabled/paused flags, reception state, and a config refresh when the version
/// changed. This is how the server pauses or reconfigures an agent remotely.
/// </summary>
public sealed class HeartbeatService : BackgroundService
{
    private readonly DocumentRepository _repo;
    private readonly GatewayClient _api;
    private readonly ConfigService _config;
    private readonly CredentialStore _creds;
    private readonly AgentState _state;
    private readonly ILogger<HeartbeatService> _log;
    private readonly DateTime _startedUtc = DateTime.UtcNow;

    public HeartbeatService(DocumentRepository repo, GatewayClient api, ConfigService config,
        CredentialStore creds, AgentState state, ILogger<HeartbeatService> log)
    {
        _repo = repo; _api = api; _config = config; _creds = creds; _state = state; _log = log;
    }

    protected override async Task ExecuteAsync(CancellationToken ct)
    {
        while (!ct.IsCancellationRequested)
        {
            if (_creds.IsEnrolled)
            {
                try { await BeatAsync(ct); }
                catch (Exception e) { _log.LogWarning(e, "Heartbeat failed; preserving local state."); }
            }
            await Delay(TimeSpan.FromSeconds(_config.HeartbeatSeconds), ct);
        }
    }

    private async Task BeatAsync(CancellationToken ct)
    {
        var (pending, awaiting) = _repo.Counts();

        var req = new HeartbeatRequest
        {
            Hostname = Environment.MachineName,
            AppVersion = EnrollmentService.AgentVersion,
            AppliedConfigVersion = _config.Version,
            Status = _state.Enabled ? (_state.Paused ? "paused" : "online") : "disabled",
            PendingLocalFiles = pending,
            AwaitingResultFiles = awaiting,
            AvailableDiskBytes = FreeDiskBytes(),
            FoldersAccessible = _config.FoldersAccessible(),
            UptimeSeconds = (long)(DateTime.UtcNow - _startedUtc).TotalSeconds,
        };

        var resp = await _api.HeartbeatAsync(req, ct);
        if (resp is null) return;

        _state.Enabled = resp.Enabled;
        _state.ReceptionOpen = resp.ReceptionEnabled;
        _state.Paused = resp.ShouldPause;

        if (resp.NeedsConfigRefresh)
        {
            _log.LogInformation("Config version changed (server {Latest}); refreshing.", resp.LatestConfigVersion);
            await _config.RefreshAsync(ct);
        }
    }

    private long? FreeDiskBytes()
    {
        try
        {
            var root = Path.GetPathRoot(_config.PendingFolder ?? "");
            return string.IsNullOrEmpty(root) ? null : new DriveInfo(root).AvailableFreeSpace;
        }
        catch { return null; }
    }

    private static async Task Delay(TimeSpan t, CancellationToken ct)
    {
        try { await Task.Delay(t, ct); } catch (OperationCanceledException) { }
    }
}
