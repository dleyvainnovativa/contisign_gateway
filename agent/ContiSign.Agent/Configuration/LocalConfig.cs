namespace ContiSign.Agent.Configuration;

/// <summary>
/// The minimal, sensitive local state kept on disk — DPAPI-protected under the
/// service account. Contains only what the agent needs to reach the server and
/// authenticate; all operational config is managed centrally.
/// </summary>
public sealed class LocalConfig
{
    public string ServerUrl { get; set; } = "";
    public string AgentUuid { get; set; } = "";
    public string Token { get; set; } = "";
}
