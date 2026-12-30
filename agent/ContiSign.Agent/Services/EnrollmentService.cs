using System.Reflection;
using System.Runtime.Versioning;
using ContiSign.Agent.Api;
using ContiSign.Agent.Configuration;
using ContiSign.Agent.Security;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;

namespace ContiSign.Agent.Services;

/// <summary>
/// First-run enrollment: exchange the single-use code for a permanent token,
/// store it (DPAPI), and cache the initial config. Idempotent — does nothing if
/// already enrolled.
/// </summary>
[SupportedOSPlatform("windows")]
public sealed class EnrollmentService
{
    private readonly GatewayClient _api;
    private readonly CredentialStore _creds;
    private readonly ConfigService _config;
    private readonly AgentOptions _opts;
    private readonly ILogger<EnrollmentService> _log;

    public EnrollmentService(GatewayClient api, CredentialStore creds, ConfigService config,
        IOptions<AgentOptions> options, ILogger<EnrollmentService> log)
    {
        _api = api;
        _creds = creds;
        _config = config;
        _opts = options.Value;
        _log = log;
    }

    public static string AgentVersion =>
        Assembly.GetExecutingAssembly().GetName().Version?.ToString() ?? "0.1.0";

    public async Task<bool> EnsureEnrolledAsync(CancellationToken ct)
    {
        if (_creds.IsEnrolled) return true;

        if (string.IsNullOrWhiteSpace(_opts.EnrollmentCode))
        {
            _log.LogError("Not enrolled and no enrollment code configured. Set Agent:EnrollmentCode and restart.");
            return false;
        }

        var resp = await _api.EnrollAsync(
            _opts.EnrollmentCode, _opts.Name, Environment.MachineName, AgentVersion, ct);

        if (resp is null || string.IsNullOrEmpty(resp.Token))
        {
            _log.LogError("Enrollment failed. Check the code (single-use, expiring) and server URL.");
            return false;
        }

        _creds.Save(new LocalConfig
        {
            ServerUrl = _opts.ServerUrl,
            AgentUuid = resp.AgentUuid,
            Token = resp.Token,
        });
        if (resp.Config is not null) _config.Set(resp.Config);

        _log.LogInformation("Enrolled successfully as agent {Uuid}.", resp.AgentUuid);
        return true;
    }
}
