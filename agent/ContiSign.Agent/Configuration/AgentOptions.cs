namespace ContiSign.Agent.Configuration;

/// <summary>
/// Minimal bootstrap options from appsettings.json. Everything operational
/// (folders, intervals, limits) is managed centrally and arrives as RemoteConfig.
/// </summary>
public sealed class AgentOptions
{
    public string ServerUrl { get; set; } = "";
    public string EnrollmentCode { get; set; } = "";
    public string Name { get; set; } = "Agente";
    public string DataDirectory { get; set; } = @"C:\ProgramData\ContiSign\Agent";

    // Fallbacks used until the first RemoteConfig arrives.
    public int MaxConcurrentSubmissions { get; set; } = 2;
    public int ScanIntervalSeconds { get; set; } = 30;
    public int StatusCheckIntervalSeconds { get; set; } = 60;
    public int HeartbeatIntervalSeconds { get; set; } = 30;
    public int FileStableSeconds { get; set; } = 5;
    public int StatusBatchSize { get; set; } = 200;
}
