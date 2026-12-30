using System.Runtime.Versioning;
using System.Text.Json;
using ContiSign.Agent.Configuration;
using Microsoft.Extensions.Options;

namespace ContiSign.Agent.Security;

/// <summary>
/// Loads/saves the DPAPI-protected local credentials (server url, agent uuid,
/// token). The plaintext never touches disk unencrypted and is never logged.
/// </summary>
[SupportedOSPlatform("windows")]
public sealed class CredentialStore
{
    private readonly DpapiProtector _protector;
    private readonly string _path;
    private readonly object _gate = new();

    public LocalConfig? Current { get; private set; }

    public CredentialStore(DpapiProtector protector, IOptions<AgentOptions> options)
    {
        _protector = protector;
        var dir = options.Value.DataDirectory;
        Directory.CreateDirectory(dir);
        _path = Path.Combine(dir, "credentials.bin");
        TryLoad();
    }

    public bool IsEnrolled => Current is { Token.Length: > 0, AgentUuid.Length: > 0 };

    public string? Token => Current?.Token;

    public void Save(LocalConfig config)
    {
        lock (_gate)
        {
            var json = JsonSerializer.Serialize(config);
            File.WriteAllBytes(_path, _protector.Protect(json));
            Current = config;
        }
    }

    /// <summary>Replace just the token (e.g. after a re-issue), keeping the rest.</summary>
    public void UpdateToken(string token)
    {
        lock (_gate)
        {
            if (Current is null) return;
            Current.Token = token;
            Save(Current);
        }
    }

    private void TryLoad()
    {
        try
        {
            if (!File.Exists(_path)) return;
            var json = _protector.Unprotect(File.ReadAllBytes(_path));
            Current = JsonSerializer.Deserialize<LocalConfig>(json);
        }
        catch
        {
            // Corrupt/unreadable → treat as not enrolled; re-enrollment will fix it.
            Current = null;
        }
    }
}
