using System.Text.Json.Serialization;
using ContiSign.Agent.Configuration;

namespace ContiSign.Agent.Api;

public sealed class EnrollResponse
{
    [JsonPropertyName("agent_uuid")] public string AgentUuid { get; set; } = "";
    [JsonPropertyName("token")] public string Token { get; set; } = "";
    [JsonPropertyName("config")] public RemoteConfig? Config { get; set; }
}

public sealed class HeartbeatRequest
{
    [JsonPropertyName("hostname")] public string? Hostname { get; set; }
    [JsonPropertyName("app_version")] public string? AppVersion { get; set; }
    [JsonPropertyName("applied_config_version")] public int AppliedConfigVersion { get; set; }
    [JsonPropertyName("status")] public string? Status { get; set; }
    [JsonPropertyName("pending_local_files")] public int PendingLocalFiles { get; set; }
    [JsonPropertyName("awaiting_result_files")] public int AwaitingResultFiles { get; set; }
    [JsonPropertyName("available_disk_bytes")] public long? AvailableDiskBytes { get; set; }
    [JsonPropertyName("folders_accessible")] public bool FoldersAccessible { get; set; } = true;
    [JsonPropertyName("uptime_seconds")] public long UptimeSeconds { get; set; }
    [JsonPropertyName("recent_errors")] public List<string>? RecentErrors { get; set; }
}

public sealed class HeartbeatResponse
{
    [JsonPropertyName("enabled")] public bool Enabled { get; set; } = true;
    [JsonPropertyName("latest_config_version")] public int LatestConfigVersion { get; set; }
    [JsonPropertyName("needs_config_refresh")] public bool NeedsConfigRefresh { get; set; }
    [JsonPropertyName("reception_enabled")] public bool ReceptionEnabled { get; set; } = true;
    [JsonPropertyName("should_pause")] public bool ShouldPause { get; set; }
}

public sealed class DocumentStoreResponse
{
    [JsonPropertyName("uuid")] public string Uuid { get; set; } = "";
    [JsonPropertyName("status")] public string Status { get; set; } = "";
    [JsonPropertyName("duplicate")] public bool Duplicate { get; set; }
    [JsonPropertyName("external_document_id")] public string? ExternalDocumentId { get; set; }
    [JsonPropertyName("rejected_reason")] public string? RejectedReason { get; set; }
}

public sealed class StatusResponse
{
    [JsonPropertyName("results")] public List<StatusResult> Results { get; set; } = new();
}

public sealed class StatusResult
{
    [JsonPropertyName("uuid")] public string Uuid { get; set; } = "";
    [JsonPropertyName("status")] public string Status { get; set; } = "";
    [JsonPropertyName("external_document_id")] public string? ExternalDocumentId { get; set; }
    [JsonPropertyName("error_code")] public string? ErrorCode { get; set; }
    [JsonPropertyName("rejected_reason")] public string? RejectedReason { get; set; }
}

public sealed class Acknowledgement
{
    [JsonPropertyName("uuid")] public string Uuid { get; set; } = "";
    [JsonPropertyName("result")] public string Result { get; set; } = "archived"; // or archive_failed
    [JsonPropertyName("detail")] public string? Detail { get; set; }
}
