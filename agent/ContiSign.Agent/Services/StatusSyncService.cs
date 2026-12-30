using ContiSign.Agent.Api;
using ContiSign.Agent.Data;
using ContiSign.Agent.Security;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;
using ContiSign.Agent.Configuration;

namespace ContiSign.Agent.Services;

/// <summary>
/// Polls the Gateway (in bounded batches) for the outcome of submitted documents
/// and moves each original file to its final folder once ContiSign has confirmed:
/// successful → successful folder; failed/requires_review/cancelled → error
/// folder. Then acknowledges the archival so the server knows the loop is closed.
/// </summary>
public sealed class StatusSyncService : BackgroundService
{
    private static readonly HashSet<string> NegativeTerminal = new() { "failed", "requires_review", "cancelled" };

    private readonly DocumentRepository _repo;
    private readonly GatewayClient _api;
    private readonly ConfigService _config;
    private readonly CredentialStore _creds;
    private readonly FileMover _mover;
    private readonly AgentOptions _opts;
    private readonly ILogger<StatusSyncService> _log;

    public StatusSyncService(DocumentRepository repo, GatewayClient api, ConfigService config,
        CredentialStore creds, FileMover mover, IOptions<AgentOptions> options, ILogger<StatusSyncService> log)
    {
        _repo = repo; _api = api; _config = config; _creds = creds;
        _mover = mover; _opts = options.Value; _log = log;
    }

    protected override async Task ExecuteAsync(CancellationToken ct)
    {
        while (!ct.IsCancellationRequested)
        {
            if (_creds.IsEnrolled)
            {
                try { await SyncAsync(ct); }
                catch (Exception e) { _log.LogError(e, "Status sync failed."); }
            }
            await Delay(TimeSpan.FromSeconds(_config.StatusSeconds), ct);
        }
    }

    private async Task SyncAsync(CancellationToken ct)
    {
        var docs = _repo.GetForStatusCheck(_opts.StatusBatchSize);
        if (docs.Count == 0) return;

        var resp = await _api.StatusAsync(docs.Select(d => d.Uuid), ct);
        if (resp is null) return;

        var byUuid = resp.Results.ToDictionary(r => r.Uuid, StringComparer.Ordinal);
        var acks = new List<Acknowledgement>();

        foreach (var doc in docs)
        {
            if (!byUuid.TryGetValue(doc.Uuid, out var r)) continue;
            doc.ServerStatus = r.Status;
            doc.ExternalDocumentId = r.ExternalDocumentId ?? doc.ExternalDocumentId;

            if (r.Status == "successful")
                acks.Add(Finalize(doc, _config.SuccessfulFolder, reason: null));
            else if (NegativeTerminal.Contains(r.Status))
                acks.Add(Finalize(doc, _config.ErrorFolder, reason: r.RejectedReason ?? r.ErrorCode ?? r.Status));
            else
            {
                doc.State = LocalDocumentState.AwaitingResult; // still in progress
                _repo.Update(doc);
            }
        }

        if (acks.Count > 0)
        {
            try { await _api.AcknowledgeAsync(acks, ct); }
            catch (Exception e) { _log.LogWarning(e, "Acknowledge call failed; will re-ack next cycle."); }
        }
    }

    private Acknowledgement Finalize(TrackedDocument doc, string? targetFolder, string? reason)
    {
        try
        {
            if (!string.IsNullOrEmpty(targetFolder))
                doc.CurrentPath = reason is null
                    ? _mover.MoveToSuccessful(doc, targetFolder)
                    : _mover.MoveToError(doc, targetFolder);

            doc.State = LocalDocumentState.Archived;
            doc.LastError = reason;
            _repo.Update(doc);
            return new Acknowledgement { Uuid = doc.Uuid, Result = "archived" };
        }
        catch (Exception e)
        {
            doc.State = LocalDocumentState.ArchiveFailed;
            doc.LastError = e.Message;
            _repo.Update(doc);
            _log.LogError(e, "Failed to archive {File}.", doc.OriginalFilename);
            return new Acknowledgement { Uuid = doc.Uuid, Result = "archive_failed", Detail = e.Message };
        }
    }

    private static async Task Delay(TimeSpan t, CancellationToken ct)
    {
        try { await Task.Delay(t, ct); } catch (OperationCanceledException) { }
    }
}
