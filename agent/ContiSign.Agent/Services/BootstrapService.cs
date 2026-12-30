using System.Runtime.Versioning;
using ContiSign.Agent.Data;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;

namespace ContiSign.Agent.Services;

/// <summary>
/// Runs before the worker loops: enrolls if needed (retrying in the background so
/// host startup isn't blocked), performs crash recovery (any mid-upload document
/// returns to Detected — re-submit is idempotent server-side), and refreshes
/// config. The loop services guard on enrollment until this completes.
/// </summary>
[SupportedOSPlatform("windows")]
public sealed class BootstrapService : BackgroundService
{
    private readonly EnrollmentService _enrollment;
    private readonly ConfigService _config;
    private readonly DocumentRepository _repo;
    private readonly ILogger<BootstrapService> _log;

    public BootstrapService(EnrollmentService enrollment, ConfigService config,
        DocumentRepository repo, ILogger<BootstrapService> log)
    {
        _enrollment = enrollment;
        _config = config;
        _repo = repo;
        _log = log;
    }

    protected override async Task ExecuteAsync(CancellationToken ct)
    {
        // Crash recovery first — nothing lost, pending work is all in SQLite.
        var reset = _repo.ResetSubmitting();
        if (reset > 0) _log.LogInformation("Recovery: reset {Count} in-flight document(s) to Detected.", reset);

        // Enroll (retry until successful or the code is rejected).
        while (!ct.IsCancellationRequested)
        {
            if (await _enrollment.EnsureEnrolledAsync(ct)) break;
            await Task.Delay(TimeSpan.FromSeconds(30), ct);
        }

        // Pull the latest config now that we're authenticated.
        try { await _config.RefreshAsync(ct); }
        catch (Exception e) { _log.LogWarning(e, "Initial config refresh failed; using cached config."); }
    }
}
