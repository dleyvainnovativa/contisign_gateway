namespace ContiSign.Agent.Data;

/// <summary>
/// Local tracking state machine (mirrors the server's LocalTrackingStatus enum).
/// The server owns the authoritative DocumentStatus; this is the agent's view.
/// </summary>
public enum LocalDocumentState
{
    Detected,       // file seen and confirmed complete
    Submitting,     // upload to the Gateway in progress
    Submitted,      // Gateway acknowledged reception
    AwaitingResult, // polling for the ContiSign outcome
    Archived,       // moved to successful/error folder
    ArchiveFailed   // move failed, needs recovery
}
