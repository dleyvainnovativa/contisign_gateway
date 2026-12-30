namespace ContiSign.Agent.Data;

public sealed class TrackedDocument
{
    public string Uuid { get; set; } = "";
    public string SourcePath { get; set; } = "";   // where it was first detected (pending)
    public string OriginalFilename { get; set; } = "";
    public string RelativePath { get; set; } = "";  // relative to the pending root
    public string CurrentPath { get; set; } = "";   // where the file is right now
    public string? Sha256 { get; set; }
    public long FileSize { get; set; }
    public string Extension { get; set; } = "pdf";
    public LocalDocumentState State { get; set; } = LocalDocumentState.Detected;
    public string? ServerStatus { get; set; }
    public string? ExternalDocumentId { get; set; }
    public int Attempts { get; set; }
    public string? LastError { get; set; }
    public DateTime CreatedAt { get; set; } = DateTime.UtcNow;
    public DateTime UpdatedAt { get; set; } = DateTime.UtcNow;
}
