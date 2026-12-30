namespace ContiSign.Agent.Services;

/// <summary>
/// Shared control flags set by the heartbeat response and read by the submitter.
/// Lets the server pause/disable an agent between heartbeats.
/// </summary>
public sealed class AgentState
{
    private volatile bool _enabled = true;
    private volatile bool _paused;
    private volatile bool _receptionOpen = true;

    public bool Enabled { get => _enabled; set => _enabled = value; }
    public bool Paused { get => _paused; set => _paused = value; }
    public bool ReceptionOpen { get => _receptionOpen; set => _receptionOpen = value; }

    /// <summary>Whether the submitter may send documents right now.</summary>
    public bool CanSubmit => _enabled && !_paused && _receptionOpen;
}
