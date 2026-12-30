using ContiSign.Agent.Api;
using ContiSign.Agent.Data;
using ContiSign.Agent.Security;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;

namespace ContiSign.Agent.Services;

/// <summary>
/// Uploads Detected documents to the Gateway, with a concurrency cap. Reception
/// is idempotent on the document uuid, so a retried upload never double-registers.
/// On acceptance the file moves to the processing folder; status sync takes it
/// from there to successful/error.
/// </summary>
public sealed class SubmissionService : BackgroundService
{
    private readonly DocumentRepository _repo;
    private readonly GatewayClient _api;
    private readonly ConfigService _config;
    private readonly CredentialStore _creds;
    private readonly AgentState _state;
    private readonly FileMover _mover;
    private readonly ILogger<SubmissionService> _log;

    public SubmissionService(DocumentRepository repo, GatewayClient api, ConfigService config,
        CredentialStore creds, AgentState state, FileMover mover, ILogger<SubmissionService> log)
    {
        _repo = repo; _api = api; _config = config; _creds = creds;
        _state = state; _mover = mover; _log = log;
    }

    protected override async Task ExecuteAsync(CancellationToken ct)
    {
        while (!ct.IsCancellationRequested)
        {
            if (_creds.IsEnrolled && _state.CanSubmit)
            {
                try { await SubmitBatchAsync(ct); }
                catch (Exception e) { _log.LogError(e, "Submission batch failed."); }
            }
            await Delay(TimeSpan.FromSeconds(5), ct);
        }
    }

    private async Task SubmitBatchAsync(CancellationToken ct)
    {
        var docs = _repo.GetByState(LocalDocumentState.Detected, 100);
        if (docs.Count == 0) return;

        using var gate = new SemaphoreSlim(Math.Max(1, _config.MaxConcurrentSubmissions));
        var tasks = docs.Select(async doc =>
        {
            await gate.WaitAsync(ct);
            try { await SubmitOneAsync(doc, ct); }
            finally { gate.Release(); }
        });
        await Task.WhenAll(tasks);
    }

    private async Task SubmitOneAsync(TrackedDocument doc, CancellationToken ct)
    {
        doc.State = LocalDocumentState.Submitting;
        doc.Attempts++;
        _repo.Update(doc);

        var (outcome, resp) = await _api.UploadAsync(doc, ct);

        switch (outcome)
        {
            case GatewayClient.UploadOutcome.Accepted:
                TryMoveToProcessing(doc);
                doc.State = LocalDocumentState.Submitted;
                doc.ServerStatus = resp?.Status;
                doc.ExternalDocumentId = resp?.ExternalDocumentId;
                _repo.Update(doc);
                break;

            case GatewayClient.UploadOutcome.Retryable:
                doc.State = LocalDocumentState.Detected;   // try again next loop
                doc.LastError = "upload_retryable";
                _repo.Update(doc);
                break;

            case GatewayClient.UploadOutcome.Rejected:
                doc.LastError = "upload_rejected";
                ArchiveToError(doc, "La solicitud de carga fue rechazada por el servidor.");
                break;
        }
    }

    private void TryMoveToProcessing(TrackedDocument doc)
    {
        var processing = _config.ProcessingFolder;
        if (string.IsNullOrEmpty(processing)) return;
        try
        {
            doc.CurrentPath = _mover.MoveToProcessing(doc, processing);
        }
        catch (Exception e)
        {
            // Non-fatal: the file stays where it is; status sync moves it later.
            _log.LogWarning(e, "Could not move {File} to processing.", doc.OriginalFilename);
        }
    }

    private void ArchiveToError(TrackedDocument doc, string reason)
    {
        var errorFolder = _config.ErrorFolder;
        try
        {
            if (!string.IsNullOrEmpty(errorFolder))
                doc.CurrentPath = _mover.MoveToError(doc, errorFolder);
            doc.State = LocalDocumentState.Archived;
            doc.ServerStatus = "rejected";
            doc.LastError = reason;
        }
        catch (Exception e)
        {
            doc.State = LocalDocumentState.ArchiveFailed;
            doc.LastError = e.Message;
        }
        _repo.Update(doc);
    }

    private static async Task Delay(TimeSpan t, CancellationToken ct)
    {
        try { await Task.Delay(t, ct); } catch (OperationCanceledException) { }
    }
}
