using System.Text.Json.Serialization;

namespace ContiSign.Agent.Configuration;

/// <summary>Centrally-managed configuration, downloaded when its version changes.</summary>
public sealed class RemoteConfig
{
    [JsonPropertyName("config_version")] public int ConfigVersion { get; set; }
    [JsonPropertyName("folders")] public RemoteFolders Folders { get; set; } = new();
    [JsonPropertyName("intervals")] public RemoteIntervals Intervals { get; set; } = new();
    [JsonPropertyName("limits")] public RemoteLimits Limits { get; set; } = new();
}

public sealed class RemoteFolders
{
    [JsonPropertyName("pending")] public string? Pending { get; set; }
    [JsonPropertyName("processing")] public string? Processing { get; set; }
    [JsonPropertyName("successful")] public string? Successful { get; set; }
    [JsonPropertyName("error")] public string? Error { get; set; }
}

public sealed class RemoteIntervals
{
    [JsonPropertyName("scan_seconds")] public int ScanSeconds { get; set; } = 30;
    [JsonPropertyName("status_check_seconds")] public int StatusCheckSeconds { get; set; } = 60;
    [JsonPropertyName("heartbeat_seconds")] public int HeartbeatSeconds { get; set; } = 30;
}

public sealed class RemoteLimits
{
    [JsonPropertyName("max_concurrent_submissions")] public int MaxConcurrentSubmissions { get; set; } = 2;
    [JsonPropertyName("allowed_extensions")] public List<string> AllowedExtensions { get; set; } = new() { "pdf" };
    [JsonPropertyName("max_file_mb")] public int MaxFileMb { get; set; } = 15;
}
